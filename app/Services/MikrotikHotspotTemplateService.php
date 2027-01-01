<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Setting;
use App\Models\VoucherProfile;
use Illuminate\Support\Facades\Storage;

class MikrotikHotspotTemplateService
{
    public const VALID_TEMPLATES = [
        'luminous_obsidian',
        'midnight_cyber',
        'clean_fintech',
        'emerald_aurora',
        'sunset_minimal',
    ];

    public const VALID_PREVIEW_PAGES = [
        'login',
        'status',
        'alogin',
        'logout',
        'error',
    ];

    public static function resolveTemplateName(?string $template = null): string
    {
        $candidate = $template ?: (string) Setting::get('hotspot_login_template', 'luminous_obsidian');
        return in_array($candidate, self::VALID_TEMPLATES, true) ? $candidate : 'luminous_obsidian';
    }

    public static function resolvePreviewPage(?string $page = null): string
    {
        $candidate = strtolower(trim((string) $page));
        return in_array($candidate, self::VALID_PREVIEW_PAGES, true) ? $candidate : 'login';
    }

    /**
     * Kumpulkan seluruh file template MikroTik Hotspot (folder hotspot/) siap upload.
     */
    public function buildPackageFiles(
        ?int $companyId = null,
        bool $forPreview = false,
        ?string $baseOrigin = null,
        ?string $template = null,
        bool $inlineLogo = false
    ): array {
        $resolvedTemplate = self::resolveTemplateName($template);
        $brand = $this->resolveBranding($companyId);
        $origin = rtrim($baseOrigin ?: url('/'), '/');
        $portalUrl = $origin . '/hotspot/beli';

        $profilesQuery = VoucherProfile::query()
            ->publicHotspotSellable()
            ->orderBy('price')
            ->orderBy('name');

        if ($companyId) {
            $profilesQuery->where(function ($q) use ($companyId) {
                $q->where('company_id', $companyId)->orWhereNull('company_id');
            });
        }

        $profiles = $profilesQuery->get(['id', 'name', 'price', 'duration', 'limit_rate', 'shared_users']);

        $useDataUriLogo = $forPreview || $inlineLogo;
        $logoSrc = $useDataUriLogo ? $brand['logo_data_uri'] : $brand['logo_filename'];

        $loginHtml = $this->buildLoginHtml($brand, $portalUrl, $profiles, $forPreview, $resolvedTemplate, $logoSrc);
        $aloginHtml = $this->buildAloginHtml($brand, $portalUrl, $forPreview, $resolvedTemplate, $logoSrc);
        $statusHtml = $this->buildStatusHtml($brand, $portalUrl, $forPreview, $resolvedTemplate, $logoSrc);
        $logoutHtml = $this->buildLogoutHtml($brand, $portalUrl, $forPreview, $resolvedTemplate, $logoSrc);
        $errorHtml = $this->buildErrorHtml($brand, $forPreview, $resolvedTemplate, $logoSrc);
        $redirectHtml = $this->buildRedirectHtml();
        $rloginHtml = $this->buildRloginHtml();
        $md5Js = $this->buildMd5Js();
        $guideTxt = $this->buildUploadGuide($brand['name'], $origin, $portalUrl, $brand['logo_filename']);

        $files = [
            'hotspot/login.html' => $loginHtml,
            'hotspot/alogin.html' => $aloginHtml,
            'hotspot/status.html' => $statusHtml,
            'hotspot/logout.html' => $logoutHtml,
            'hotspot/error.html' => $errorHtml,
            'hotspot/redirect.html' => $redirectHtml,
            'hotspot/rlogin.html' => $rloginHtml,
            'hotspot/md5.js' => $md5Js,
            'hotspot/PANDUAN_UPLOAD.txt' => $guideTxt,
        ];

        if (!$useDataUriLogo && !empty($brand['logo_filename']) && !empty($brand['logo_binary'])) {
            $files['hotspot/' . $brand['logo_filename']] = $brand['logo_binary'];
        }

        return $files;
    }

    /**
     * Render khusus file login.html (untuk download satuan maupun live preview di browser).
     */
    public function renderLoginHtml(
        ?int $companyId = null,
        bool $forPreview = false,
        ?string $baseOrigin = null,
        ?string $template = null,
        bool $inlineLogo = true
    ): string {
        $files = $this->buildPackageFiles($companyId, $forPreview, $baseOrigin, $template, $inlineLogo);
        return $files['hotspot/login.html'];
    }

    /**
     * Render halaman spesifik untuk live preview di browser (login, status, alogin, logout, error).
     */
    public function renderPreviewPageHtml(
        string $page = 'login',
        ?int $companyId = null,
        ?string $baseOrigin = null,
        ?string $template = null
    ): string {
        $resolvedPage = self::resolvePreviewPage($page);
        $files = $this->buildPackageFiles($companyId, true, $baseOrigin, $template, true);

        return $files['hotspot/' . $resolvedPage . '.html'] ?? $files['hotspot/login.html'];
    }

    /**
     * Bangun file binary ZIP dari array ['path/in/zip' => 'content'].
     * Otomatis memakai ZipArchive bila tersedia, atau pure-PHP PKZIP builder sebagai fallback.
     */
    public function buildZipArchive(array $files): string
    {
        if (class_exists(\ZipArchive::class)) {
            $tmpFile = tempnam(sys_get_temp_dir(), 'mikrotik_hs_');
            if ($tmpFile !== false) {
                $zip = new \ZipArchive();
                if ($zip->open($tmpFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
                    foreach ($files as $path => $content) {
                        $zip->addFromString($path, $content);
                    }
                    $zip->close();
                    $binary = file_get_contents($tmpFile);
                    @unlink($tmpFile);
                    if ($binary !== false) {
                        return $binary;
                    }
                }
                @unlink($tmpFile);
            }
        }

        // Pure-PHP PKZIP (DEFLATE) builder agar bekerja bahkan tanpa php-zip
        $centralDir = '';
        $body = '';
        $offset = 0;
        $entries = 0;

        foreach ($files as $name => $data) {
            $nameBytes = str_replace('\\', '/', $name);
            $uncompressedLen = strlen($data);
            $crc = crc32($data);
            $compressed = function_exists('gzdeflate') ? gzdeflate($data, 6) : false;

            if ($compressed !== false) {
                $method = 8;
                $payload = $compressed;
            } else {
                $method = 0;
                $payload = $data;
            }
            $compressedLen = strlen($payload);
            $nameLen = strlen($nameBytes);

            $localHeader = "\x50\x4b\x03\x04"
                . pack('v', 20)
                . pack('v', 0)
                . pack('v', $method)
                . pack('v', 0)
                . pack('v', 0x5421)
                . pack('V', $crc)
                . pack('V', $compressedLen)
                . pack('V', $uncompressedLen)
                . pack('v', $nameLen)
                . pack('v', 0)
                . $nameBytes;

            $centralHeader = "\x50\x4b\x01\x02"
                . pack('v', 20)
                . pack('v', 20)
                . pack('v', 0)
                . pack('v', $method)
                . pack('v', 0)
                . pack('v', 0x5421)
                . pack('V', $crc)
                . pack('V', $compressedLen)
                . pack('V', $uncompressedLen)
                . pack('v', $nameLen)
                . pack('v', 0)
                . pack('v', 0)
                . pack('v', 0)
                . pack('v', 0)
                . pack('V', 32)
                . pack('V', $offset)
                . $nameBytes;

            $body .= $localHeader . $payload;
            $centralDir .= $centralHeader;
            $offset = strlen($body);
            $entries++;
        }

        $eocd = "\x50\x4b\x05\x06"
            . pack('v', 0)
            . pack('v', 0)
            . pack('v', $entries)
            . pack('v', $entries)
            . pack('V', strlen($centralDir))
            . pack('V', strlen($body))
            . pack('v', 0);

        return $body . $centralDir . $eocd;
    }

    protected function resolveBranding(?int $companyId): array
    {
        $company = $companyId
            ? Company::find($companyId)
            : (Company::resolveActiveCompany() ?: Company::orderBy('id')->first());

        $name = (string) ($company?->brand_name ?: $company?->name ?: Setting::get('company_name', 'WiFi Hotspot'));
        $tagline = (string) ($company?->tagline ?: 'Internet Cepat, Stabil & Terjangkau');
        $phone = preg_replace('/[^0-9]/', '', (string) ($company?->phone ?: Setting::get('company_phone', '')));
        if (str_starts_with($phone, '0')) {
            $phone = '62' . substr($phone, 1);
        } elseif (str_starts_with($phone, '8')) {
            $phone = '62' . $phone;
        }

        $logoCandidate = null;
        if ($company && !$company->is_holding && !empty($company->logo_url)) {
            $logoCandidate = $company->logo_url;
        } else {
            $logoCandidate = Setting::get('app_logo') ?: Setting::get('company_logo') ?: $company?->logo_url;
        }

        $logoAsset = $this->resolveLogoAsset(is_string($logoCandidate) ? $logoCandidate : null);

        return [
            'name' => $name,
            'tagline' => $tagline,
            'phone' => $phone,
            'title' => (string) Setting::get('hotspot_portal_title', 'Beli Voucher WiFi Hotspot'),
            'logo_filename' => $logoAsset['filename'],
            'logo_binary' => $logoAsset['binary'],
            'logo_data_uri' => $logoAsset['data_uri'],
        ];
    }

    protected function resolveLogoAsset(?string $relativePath): array
    {
        $empty = ['filename' => null, 'binary' => null, 'data_uri' => null];
        if (!$relativePath) {
            return $empty;
        }

        $clean = ltrim(str_replace(['\\', '..'], ['/', ''], $relativePath), '/');
        if ($clean === '') {
            return $empty;
        }

        try {
            $disk = Storage::disk('public');
            if (!$disk->exists($clean)) {
                return $empty;
            }
            $size = (int) $disk->size($clean);
            if ($size <= 0 || $size > 512 * 1024) {
                return $empty;
            }
            $ext = strtolower(pathinfo($clean, PATHINFO_EXTENSION));
            $mimeMap = [
                'png' => 'image/png',
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'webp' => 'image/webp',
                'gif' => 'image/gif',
                'svg' => 'image/svg+xml',
            ];
            if (!isset($mimeMap[$ext])) {
                return $empty;
            }
            $binary = $disk->get($clean);
            if (!is_string($binary) || $binary === '') {
                return $empty;
            }

            return [
                'filename' => 'logo.' . $ext,
                'binary' => $binary,
                'data_uri' => 'data:' . $mimeMap[$ext] . ';base64,' . base64_encode($binary),
            ];
        } catch (\Throwable $e) {
            return $empty;
        }
    }

    protected function isLuminousObsidian(string $template): bool
    {
        return $template === 'luminous_obsidian';
    }

    protected function getThemeTokens(string $template): array
    {
        return match ($template) {
            'luminous_obsidian' => [
                'bodyBg' => '#eef3f9',
                'pageBg' => 'linear-gradient(145deg, #f6f9fd 0%, #edf3fa 52%, #e8f1f8 100%)',
                'textMain' => '#0f172a',
                'heading' => '#0f172a',
                'textMuted' => '#64748b',
                'cardBg' => '#ffffff',
                'cardBorder' => 'rgba(15, 23, 42, 0.08)',
                'cardShadow' => '0 26px 64px rgba(15, 23, 42, 0.11), 0 4px 16px rgba(15, 23, 42, 0.05)',
                'heroBg' => 'linear-gradient(155deg, #0d1626 0%, #090f1b 55%, #070b14 100%)',
                'heroPadding' => '22px 22px 20px',
                'heroBorderRadius' => '18px',
                'heroTitle' => '#ffffff',
                'heroSub' => '#94a3b8',
                'badgeBg' => 'rgba(255,255,255,0.12)',
                'pillBg' => 'rgba(16, 185, 129, 0.15)',
                'pillText' => '#6ee7b7',
                'pillBorder' => 'rgba(52, 211, 153, 0.32)',
                'tabsBg' => '#f1f5f9',
                'tabsBorder' => 'rgba(15, 23, 42, 0.08)',
                'tabText' => '#475569',
                'tabActiveBg' => '#0f172a',
                'labelColor' => '#334155',
                'inputBg' => '#f8fafc',
                'inputBorder' => '#cbd5e1',
                'inputText' => '#0f172a',
                'focusBorder' => '#0ea5e9',
                'primaryBtn' => 'linear-gradient(135deg, #0f172a 0%, #1e293b 100%)',
                'buyBtn' => 'linear-gradient(135deg, #059669 0%, #0d9488 100%)',
                'ghostBg' => '#f1f5f9',
                'ghostText' => '#1e293b',
                'buyBoxBg' => '#f8fafc',
                'buyBoxBorder' => '#e2e8f0',
                'buyTitle' => '#0f172a',
                'buySub' => '#64748b',
                'pkgBg' => '#ffffff',
                'pkgBorder' => '#e2e8f0',
                'pkgName' => '#0f172a',
                'pkgMeta' => '#64748b',
                'pkgPrice' => '#059669',
                'alertBg' => '#fff1f2',
                'alertBorder' => '#fecdd3',
                'alertText' => '#be123c',
                'divider' => '#e2e8f0',
                'waColor' => '#059669',
                'okColor' => '#059669',
            ],
            'clean_fintech' => [
                'bodyBg' => '#f1f5f9',
                'pageBg' => 'linear-gradient(160deg, #eff6ff 0%, #f8fafc 50%, #ecfdf5 100%)',
                'textMain' => '#0f172a',
                'heading' => '#0f172a',
                'textMuted' => '#64748b',
                'cardBg' => '#ffffff',
                'cardBorder' => '#e2e8f0',
                'cardShadow' => '0 20px 45px rgba(15,23,42,0.08)',
                'heroBg' => 'linear-gradient(135deg, #1d4ed8 0%, #2563eb 55%, #0ea5e9 100%)',
                'heroPadding' => '18px 20px',
                'heroBorderRadius' => '14px',
                'heroTitle' => '#ffffff',
                'heroSub' => 'rgba(255,255,255,0.85)',
                'badgeBg' => 'rgba(255,255,255,0.2)',
                'pillBg' => 'rgba(255,255,255,0.2)',
                'pillText' => '#ffffff',
                'pillBorder' => 'rgba(255,255,255,0.35)',
                'tabsBg' => '#f1f5f9',
                'tabsBorder' => '#e2e8f0',
                'tabText' => '#475569',
                'tabActiveBg' => '#2563eb',
                'labelColor' => '#334155',
                'inputBg' => '#f8fafc',
                'inputBorder' => '#cbd5e1',
                'inputText' => '#0f172a',
                'focusBorder' => '#2563eb',
                'primaryBtn' => 'linear-gradient(135deg, #2563eb, #1d4ed8)',
                'buyBtn' => 'linear-gradient(135deg, #059669, #10b981)',
                'ghostBg' => '#e2e8f0',
                'ghostText' => '#1e293b',
                'buyBoxBg' => '#f0fdf4',
                'buyBoxBorder' => '#bbf7d0',
                'buyTitle' => '#065f46',
                'buySub' => '#047857',
                'pkgBg' => '#ffffff',
                'pkgBorder' => '#d1fae5',
                'pkgName' => '#0f172a',
                'pkgMeta' => '#64748b',
                'pkgPrice' => '#059669',
                'alertBg' => '#fff1f2',
                'alertBorder' => '#fecdd3',
                'alertText' => '#be123c',
                'divider' => '#e2e8f0',
                'waColor' => '#059669',
                'okColor' => '#059669',
            ],
            'emerald_aurora' => [
                'bodyBg' => '#042f2e',
                'pageBg' => 'radial-gradient(circle at 20% 0%, rgba(16,185,129,0.35), transparent 52%), radial-gradient(circle at 85% 90%, rgba(20,184,166,0.22), transparent 50%), #022c22',
                'textMain' => '#ecfdf5',
                'heading' => '#ffffff',
                'textMuted' => '#a7f3d0',
                'cardBg' => 'rgba(6, 40, 34, 0.92)',
                'cardBorder' => 'rgba(52, 211, 153, 0.25)',
                'cardShadow' => '0 24px 60px rgba(0,0,0,0.5)',
                'heroBg' => 'linear-gradient(135deg, #065f46 0%, #059669 50%, #0d9488 100%)',
                'heroPadding' => '18px 20px',
                'heroBorderRadius' => '14px',
                'heroTitle' => '#ffffff',
                'heroSub' => 'rgba(236,253,245,0.88)',
                'badgeBg' => 'rgba(255,255,255,0.18)',
                'pillBg' => 'rgba(255,255,255,0.18)',
                'pillText' => '#ffffff',
                'pillBorder' => 'rgba(255,255,255,0.3)',
                'tabsBg' => '#022c22',
                'tabsBorder' => 'rgba(52,211,153,0.25)',
                'tabText' => '#a7f3d0',
                'tabActiveBg' => '#10b981',
                'labelColor' => '#d1fae5',
                'inputBg' => '#022c22',
                'inputBorder' => '#065f46',
                'inputText' => '#ffffff',
                'focusBorder' => '#34d399',
                'primaryBtn' => 'linear-gradient(135deg, #10b981, #0d9488)',
                'buyBtn' => 'linear-gradient(135deg, #f59e0b, #ea580c)',
                'ghostBg' => '#064e3b',
                'ghostText' => '#ecfdf5',
                'buyBoxBg' => 'rgba(245,158,11,0.1)',
                'buyBoxBorder' => 'rgba(251,191,36,0.32)',
                'buyTitle' => '#fef3c7',
                'buySub' => '#fde68a',
                'pkgBg' => 'rgba(2,44,34,0.85)',
                'pkgBorder' => 'rgba(251,191,36,0.25)',
                'pkgName' => '#ffffff',
                'pkgMeta' => '#a7f3d0',
                'pkgPrice' => '#fbbf24',
                'alertBg' => 'rgba(244,63,94,0.18)',
                'alertBorder' => 'rgba(251,113,133,0.45)',
                'alertText' => '#ffe4e6',
                'divider' => 'rgba(52,211,153,0.2)',
                'waColor' => '#34d399',
                'okColor' => '#34d399',
            ],
            'sunset_minimal' => [
                'bodyBg' => '#fffbf5',
                'pageBg' => 'linear-gradient(180deg, #fff7ed 0%, #fef2f2 50%, #f8fafc 100%)',
                'textMain' => '#1c1917',
                'heading' => '#1c1917',
                'textMuted' => '#78716c',
                'cardBg' => '#ffffff',
                'cardBorder' => '#fed7aa',
                'cardShadow' => '0 18px 40px rgba(234,88,12,0.08)',
                'heroBg' => 'transparent',
                'heroPadding' => '0 0 14px 0',
                'heroBorderRadius' => '0px',
                'heroTitle' => '#1c1917',
                'heroSub' => '#78716c',
                'badgeBg' => 'linear-gradient(135deg, #f97316, #e11d48)',
                'pillBg' => '#ffedd5',
                'pillText' => '#c2410c',
                'pillBorder' => '#fdba74',
                'tabsBg' => '#f5f5f4',
                'tabsBorder' => '#e7e5e4',
                'tabText' => '#57534e',
                'tabActiveBg' => '#ea580c',
                'labelColor' => '#44403c',
                'inputBg' => '#fafaf9',
                'inputBorder' => '#d6d3d1',
                'inputText' => '#1c1917',
                'focusBorder' => '#ea580c',
                'primaryBtn' => 'linear-gradient(135deg, #ea580c, #e11d48)',
                'buyBtn' => 'linear-gradient(135deg, #4f46e5, #7c3aed)',
                'ghostBg' => '#f5f5f4',
                'ghostText' => '#292524',
                'buyBoxBg' => '#eef2ff',
                'buyBoxBorder' => '#c7d2fe',
                'buyTitle' => '#312e81',
                'buySub' => '#4338ca',
                'pkgBg' => '#ffffff',
                'pkgBorder' => '#e0e7ff',
                'pkgName' => '#1e1b4b',
                'pkgMeta' => '#6366f1',
                'pkgPrice' => '#4338ca',
                'alertBg' => '#fef2f2',
                'alertBorder' => '#fecaca',
                'alertText' => '#b91c1c',
                'divider' => '#e7e5e4',
                'waColor' => '#059669',
                'okColor' => '#059669',
            ],
            default => [ // midnight_cyber
                'bodyBg' => '#020617',
                'pageBg' => 'radial-gradient(circle at top center, rgba(79,70,229,0.22), transparent 55%), #020617',
                'textMain' => '#e2e8f0',
                'heading' => '#ffffff',
                'textMuted' => '#94a3b8',
                'cardBg' => '#0f172a',
                'cardBorder' => '#1e293b',
                'cardShadow' => '0 20px 50px rgba(0,0,0,0.45)',
                'heroBg' => 'transparent',
                'heroPadding' => '0 0 14px 0',
                'heroBorderRadius' => '0px',
                'heroTitle' => '#ffffff',
                'heroSub' => '#94a3b8',
                'badgeBg' => 'linear-gradient(135deg, #4f46e5, #059669)',
                'pillBg' => 'rgba(16,185,129,0.14)',
                'pillText' => '#34d399',
                'pillBorder' => 'rgba(16,185,129,0.3)',
                'tabsBg' => '#020617',
                'tabsBorder' => '#1e293b',
                'tabText' => '#94a3b8',
                'tabActiveBg' => '#4f46e5',
                'labelColor' => '#cbd5e1',
                'inputBg' => '#020617',
                'inputBorder' => '#334155',
                'inputText' => '#ffffff',
                'focusBorder' => '#6366f1',
                'primaryBtn' => '#4f46e5',
                'buyBtn' => 'linear-gradient(135deg, #059669, #10b981)',
                'ghostBg' => '#1e293b',
                'ghostText' => '#e2e8f0',
                'buyBoxBg' => 'rgba(16,185,129,0.08)',
                'buyBoxBorder' => 'rgba(16,185,129,0.28)',
                'buyTitle' => '#ffffff',
                'buySub' => '#cbd5e1',
                'pkgBg' => '#0f172a',
                'pkgBorder' => '#1e293b',
                'pkgName' => '#f8fafc',
                'pkgMeta' => '#94a3b8',
                'pkgPrice' => '#34d399',
                'alertBg' => 'rgba(244,63,94,0.14)',
                'alertBorder' => 'rgba(244,63,94,0.35)',
                'alertText' => '#fecdd3',
                'divider' => '#1e293b',
                'waColor' => '#34d399',
                'okColor' => '#34d399',
            ],
        };
    }

    protected function sharedStyles(string $template = 'luminous_obsidian'): string
    {
        if ($this->isLuminousObsidian($template)) {
            return $this->luminousObsidianStyles();
        }

        $t = $this->getThemeTokens($template);
        $heroMargin = $t['heroBg'] !== 'transparent' ? 'margin-bottom: 16px;' : 'margin-bottom: 2px;';

        return <<<CSS
* { box-sizing: border-box; margin: 0; padding: 0; }
html, body {
  min-height: 100%;
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
  background: {$t['bodyBg']};
  color: {$t['textMain']};
  line-height: 1.45;
  -webkit-font-smoothing: antialiased;
}
.page {
  min-height: 100vh;
  background: {$t['pageBg']};
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 18px 14px 28px;
}
.wrap { width: 100%; max-width: 440px; }
.card {
  background: {$t['cardBg']};
  border: 1px solid {$t['cardBorder']};
  border-radius: 20px;
  padding: 20px;
  box-shadow: {$t['cardShadow']};
}
.brand {
  display: flex; align-items: center; gap: 12px;
  background: {$t['heroBg']};
  padding: {$t['heroPadding']};
  border-radius: {$t['heroBorderRadius']};
  {$heroMargin}
}
.brand-logo { max-height: 36px; max-width: 150px; width: auto; object-fit: contain; display: block; }
.brand-logo-white { filter: brightness(0) invert(1); }
.brand-badge {
  width: 42px; height: 42px; border-radius: 13px;
  background: {$t['badgeBg']};
  display: flex; align-items: center; justify-content: center;
  font-weight: 800; font-size: 18px; color: #fff; flex-shrink: 0;
}
.brand h1 { font-size: 16px; font-weight: 800; color: {$t['heroTitle']}; }
.brand p { font-size: 11.5px; color: {$t['heroSub']}; }
.heading-main { font-size: 18px; font-weight: 800; color: {$t['heading']}; margin-bottom: 6px; }
.sub-muted { font-size: 12px; color: {$t['textMuted']}; margin-bottom: 14px; }
.pill-online {
  margin-left: auto; font-size: 10px; font-weight: 700;
  padding: 4px 9px; border-radius: 999px;
  background: {$t['pillBg']}; color: {$t['pillText']};
  border: 1px solid {$t['pillBorder']}; white-space: nowrap;
}
.alert {
  background: {$t['alertBg']}; border: 1px solid {$t['alertBorder']};
  color: {$t['alertText']}; font-size: 12px; font-weight: 600;
  padding: 10px 12px; border-radius: 12px; margin-bottom: 14px;
}
.tabs {
  display: grid; grid-template-columns: 1fr 1fr; gap: 6px;
  background: {$t['tabsBg']}; padding: 4px; border-radius: 12px;
  border: 1px solid {$t['tabsBorder']}; margin-bottom: 14px;
}
.tab-btn {
  border: 0; background: transparent; color: {$t['tabText']};
  font-size: 12px; font-weight: 700; padding: 8px 10px;
  border-radius: 9px; cursor: pointer; transition: 0.15s ease;
}
.tab-btn.active { background: {$t['tabActiveBg']}; color: #fff; }
.field { margin-bottom: 12px; }
.label { display: block; font-size: 11px; font-weight: 700; color: {$t['labelColor']}; margin-bottom: 5px; }
.pass-wrap { position: relative; }
.pass-wrap .input { padding-right: 44px; }
.pass-toggle {
  position: absolute; right: 6px; top: 50%; transform: translateY(-50%);
  border: 0; background: transparent; color: {$t['textMuted']};
  width: 34px; height: 34px; border-radius: 8px; cursor: pointer;
  display: flex; align-items: center; justify-content: center;
}
.input {
  width: 100%; background: {$t['inputBg']}; color: {$t['inputText']};
  border: 1px solid {$t['inputBorder']}; border-radius: 12px;
  padding: 11px 13px; font-size: 15px; font-weight: 600;
  outline: none;
}
.input.code-mode { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; letter-spacing: 0.8px; }
.input:focus { border-color: {$t['focusBorder']}; box-shadow: 0 0 0 3px rgba(99,102,241,0.18); }
.btn {
  display: block; width: 100%; border: 0; border-radius: 12px;
  padding: 12px 16px; font-size: 14px; font-weight: 800;
  text-align: center; text-decoration: none; cursor: pointer; transition: 0.15s ease;
}
.btn-primary { background: {$t['primaryBtn']}; color: #fff; }
.btn-primary:hover { opacity: 0.94; }
.btn-buy {
  background: {$t['buyBtn']};
  color: #fff; box-shadow: 0 10px 25px rgba(16,185,129,0.18);
}
.btn-ghost { background: {$t['ghostBg']}; color: {$t['ghostText']}; margin-top: 8px; font-size: 12px; }
.divider { height: 1px; background: {$t['divider']}; margin: 16px 0; }
.buy-box {
  background: {$t['buyBoxBg']};
  border: 1px solid {$t['buyBoxBorder']};
  border-radius: 16px; padding: 14px; margin-top: 14px;
}
.buy-box-title { font-size: 13px; font-weight: 800; color: {$t['buyTitle']}; margin-bottom: 4px; }
.buy-box-sub { font-size: 11px; color: {$t['buySub']}; margin-bottom: 10px; }
.pkg-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 7px; margin-top: 10px; }
.pkg-item {
  background: {$t['pkgBg']}; border: 1px solid {$t['pkgBorder']}; border-radius: 10px;
  padding: 8px 10px; text-decoration: none; color: inherit; display: block;
}
.pkg-name { font-size: 11px; font-weight: 800; color: {$t['pkgName']}; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pkg-meta { font-size: 10px; color: {$t['pkgMeta']}; margin-top: 2px; }
.pkg-price { font-size: 12px; font-weight: 800; color: {$t['pkgPrice']}; margin-top: 3px; }
.meta-bar {
  margin-top: 14px; padding-top: 12px; border-top: 1px solid {$t['divider']};
  display: flex; justify-content: space-between; align-items: center; gap: 8px;
  font-size: 11px; color: {$t['textMuted']}; flex-wrap: wrap;
}
.wa-link { color: {$t['waColor']}; text-decoration: none; font-weight: 700; }
.stat-row {
  display: flex; justify-content: space-between; padding: 9px 0;
  border-bottom: 1px solid {$t['divider']}; font-size: 13px; gap: 10px;
}
.stat-row span:first-child { color: {$t['textMuted']}; }
.stat-row span:last-child { font-weight: 700; color: {$t['heading']}; font-family: ui-monospace, monospace; text-align: right; }
.stat-ok { color: {$t['okColor']} !important; }
.hidden { display: none; }
CSS;
    }

    protected function luminousObsidianStyles(): string
    {
        return <<<'CSS'
* { box-sizing: border-box; margin: 0; padding: 0; }
html, body {
  min-height: 100%;
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
  background: #eef3f9;
  color: #0f172a;
  line-height: 1.45;
  -webkit-font-smoothing: antialiased;
}
.page {
  min-height: 100vh;
  background:
    radial-gradient(circle at 12% 10%, rgba(56, 189, 248, 0.2), transparent 45%),
    radial-gradient(circle at 88% 90%, rgba(16, 185, 129, 0.16), transparent 45%),
    radial-gradient(rgba(15, 23, 42, 0.065) 1px, transparent 1px),
    linear-gradient(145deg, #f6f9fd 0%, #edf3fa 52%, #e8f1f8 100%);
  background-size: 100% 100%, 100% 100%, 24px 24px, 100% 100%;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 16px 12px 24px;
}
.shell {
  width: 100%;
  max-width: 460px;
  padding: 8px;
  border-radius: 26px;
  background: rgba(255, 255, 255, 0.9);
  border: 1px solid #ffffff;
  box-shadow: 0 24px 60px rgba(15, 23, 42, 0.11), 0 4px 16px rgba(15, 23, 42, 0.05), 0 0 0 1px rgba(15, 23, 42, 0.05);
}
.shell-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 8px;
}
.wing-dark {
  position: relative;
  border-radius: 19px;
  padding: 20px 20px 18px;
  background:
    radial-gradient(circle at 92% 6%, rgba(20, 184, 166, 0.28), rgba(56, 189, 248, 0.1) 42%, transparent 66%),
    linear-gradient(155deg, #0d1626 0%, #090f1b 55%, #070b14 100%);
  color: #f8fafc;
  overflow: hidden;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  gap: 16px;
}
.wing-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}
.brand-id {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
}
.brand-logo {
  max-height: 34px;
  max-width: 170px;
  width: auto;
  object-fit: contain;
  display: block;
  filter: brightness(0) invert(1);
}
.brand-fallback-icon {
  width: 34px;
  height: 34px;
  border-radius: 10px;
  background: linear-gradient(135deg, #14b8a6, #0ea5e9);
  display: flex;
  align-items: center;
  justify-content: center;
  color: #ffffff;
  flex-shrink: 0;
}
.brand-fallback-name {
  font-size: 14px;
  font-weight: 800;
  letter-spacing: -0.02em;
  color: #ffffff;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.pill-online {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 10px;
  border-radius: 999px;
  background: rgba(16, 185, 129, 0.15);
  border: 1px solid rgba(52, 211, 153, 0.3);
  color: #6ee7b7;
  font-size: 9.5px;
  font-weight: 800;
  letter-spacing: 0.12em;
  white-space: nowrap;
  flex-shrink: 0;
}
.live-dot {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: #34d399;
  box-shadow: 0 0 8px rgba(52, 211, 153, 0.9);
}
.hero-kicker {
  display: inline-block;
  font-size: 9px;
  font-weight: 800;
  letter-spacing: 0.16em;
  color: #5eead4;
  text-transform: uppercase;
}
.hero-title {
  margin: 6px 0 6px;
  font-size: 22px;
  font-weight: 800;
  line-height: 1.18;
  letter-spacing: -0.03em;
  color: #ffffff;
}
.hero-accent {
  background: linear-gradient(95deg, #a5f3fc 0%, #5eead4 55%, #34d399 100%);
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
}
.hero-sub {
  font-size: 11.5px;
  line-height: 1.55;
  color: #94a3b8;
}
.hl-list {
  display: none;
  list-style: none;
  padding: 5px 11px;
  border-radius: 13px;
  background: rgba(255, 255, 255, 0.04);
  border: 1px solid rgba(148, 163, 184, 0.14);
}
.hl-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 7px 0;
  border-bottom: 1px solid rgba(148, 163, 184, 0.1);
  font-size: 11px;
  color: #e2e8f0;
}
.hl-row:last-child { border-bottom: 0; }
.hl-tag {
  font-size: 9.5px;
  font-weight: 700;
  color: #5eead4;
  background: rgba(15, 23, 42, 0.7);
  border: 1px solid rgba(148, 163, 184, 0.16);
  padding: 2px 7px;
  border-radius: 6px;
}

.wing-light {
  border-radius: 19px;
  padding: 18px 18px 16px;
  background: #ffffff;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
}
.dock-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
  margin-bottom: 14px;
}
.dock-eyebrow {
  display: block;
  font-size: 9.5px;
  font-weight: 800;
  letter-spacing: 0.15em;
  color: #0d9488;
  text-transform: uppercase;
}
.dock-title {
  margin: 3px 0 2px;
  font-size: 20px;
  font-weight: 800;
  letter-spacing: -0.03em;
  color: #0f172a;
}
.dock-sub {
  font-size: 11.5px;
  color: #64748b;
}
.shield-pill {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 4px 9px;
  border-radius: 999px;
  background: #ecfdf5;
  border: 1px solid #a7f3d0;
  color: #047857;
  font-size: 10px;
  font-weight: 700;
  white-space: nowrap;
  flex-shrink: 0;
}
.alert {
  background: #fff1f2;
  border: 1px solid #fecdd3;
  color: #be123c;
  font-size: 11.5px;
  font-weight: 600;
  padding: 9px 12px;
  border-radius: 11px;
  margin-bottom: 12px;
}
.tabs {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 5px;
  padding: 4px;
  border-radius: 12px;
  background: #f1f5f9;
  border: 1px solid rgba(15, 23, 42, 0.06);
  margin-bottom: 13px;
}
.tab-btn {
  border: 0;
  background: transparent;
  color: #475569;
  font-size: 12px;
  font-weight: 700;
  padding: 8px 10px;
  border-radius: 9px;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  transition: 0.15s ease;
}
.tab-btn.active {
  background: #0f172a;
  color: #ffffff;
  box-shadow: 0 4px 12px rgba(15, 23, 42, 0.18);
}
.field { margin-bottom: 11px; }
.label {
  display: block;
  font-size: 11px;
  font-weight: 700;
  color: #334155;
  margin-bottom: 5px;
}
.pass-wrap { position: relative; }
.pass-wrap .input { padding-right: 44px; }
.pass-toggle {
  position: absolute;
  right: 5px;
  top: 50%;
  transform: translateY(-50%);
  border: 0;
  background: transparent;
  color: #64748b;
  width: 34px;
  height: 34px;
  border-radius: 8px;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
}
.pass-toggle:hover { background: #e2e8f0; color: #0f172a; }
.input {
  width: 100%;
  background: #f8fafc;
  color: #0f172a;
  border: 1px solid #cbd5e1;
  border-radius: 11px;
  padding: 11px 13px;
  font-size: 14px;
  font-weight: 600;
  outline: none;
  transition: 0.15s ease;
}
.input.code-mode {
  font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
  letter-spacing: 0.8px;
}
.input:focus {
  background: #ffffff;
  border-color: #0ea5e9;
  box-shadow: 0 0 0 3px rgba(14, 165, 233, 0.15);
}
.btn {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  width: 100%;
  border: 0;
  border-radius: 11px;
  padding: 11px 15px;
  font-size: 13px;
  font-weight: 800;
  text-align: center;
  text-decoration: none;
  cursor: pointer;
  transition: 0.15s ease;
}
.btn-primary {
  background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
  color: #ffffff;
  box-shadow: 0 8px 20px rgba(15, 23, 42, 0.18);
}
.btn-primary:hover { opacity: 0.94; }
.btn-buy {
  background: linear-gradient(135deg, #059669 0%, #0d9488 100%);
  color: #ffffff;
  box-shadow: 0 8px 20px rgba(5, 150, 105, 0.2);
}
.btn-danger {
  background: linear-gradient(135deg, #e11d48 0%, #be123c 100%);
  color: #ffffff;
}
.btn-ghost {
  background: #f1f5f9;
  color: #334155;
  margin-top: 8px;
  font-size: 12px;
  border: 1px solid #e2e8f0;
}
.buy-box {
  margin-top: 14px;
  padding: 13px;
  border-radius: 14px;
  background: #f8fafc;
  border: 1px solid #e2e8f0;
}
.buy-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  margin-bottom: 4px;
}
.buy-box-title { font-size: 12px; font-weight: 800; color: #0f172a; }
.buy-tag {
  font-size: 9px;
  font-weight: 800;
  color: #047857;
  background: #d1fae5;
  padding: 2px 7px;
  border-radius: 999px;
}
.buy-box-sub { font-size: 10.5px; color: #64748b; margin-bottom: 9px; line-height: 1.45; }
.pkg-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 7px;
  margin-top: 9px;
}
.pkg-item {
  background: #ffffff;
  border: 1px solid #e2e8f0;
  border-radius: 10px;
  padding: 8px 10px;
  text-decoration: none;
  color: inherit;
  display: block;
  transition: 0.15s ease;
}
.pkg-item:hover { border-color: #6ee7b7; box-shadow: 0 4px 12px rgba(5, 150, 105, 0.1); }
.pkg-name { font-size: 11px; font-weight: 800; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.pkg-meta { font-size: 9.5px; color: #64748b; margin-top: 2px; }
.pkg-price { font-size: 12px; font-weight: 800; color: #059669; margin-top: 3px; }
.meta-bar {
  margin-top: 13px;
  padding-top: 11px;
  border-top: 1px solid #e2e8f0;
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 8px;
  font-size: 10.5px;
  color: #64748b;
  flex-wrap: wrap;
}
.wa-link {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  color: #047857;
  background: #ecfdf5;
  border: 1px solid #a7f3d0;
  padding: 4px 9px;
  border-radius: 8px;
  text-decoration: none;
  font-weight: 700;
  font-size: 10.5px;
}
.stat-list {
  background: #f8fafc;
  border: 1px solid #e2e8f0;
  border-radius: 13px;
  padding: 4px 13px;
  margin-bottom: 14px;
}
.stat-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 8px 0;
  border-bottom: 1px solid #e2e8f0;
  font-size: 12px;
  gap: 10px;
}
.stat-row:last-child { border-bottom: 0; }
.stat-row span:first-child { color: #64748b; }
.stat-row span:last-child { font-weight: 700; color: #0f172a; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; text-align: right; }
.stat-ok { color: #059669 !important; }
.success-icon {
  width: 48px;
  height: 48px;
  border-radius: 14px;
  background: #ecfdf5;
  border: 1px solid #a7f3d0;
  color: #059669;
  display: flex;
  align-items: center;
  justify-content: center;
  margin: 0 auto 12px;
}
.foot-copy {
  margin-top: 12px;
  font-size: 10.5px;
  color: #64748b;
  text-align: center;
}
.foot-copy strong { color: #0f172a; }
.hidden { display: none; }

@media (min-width: 820px) {
  .shell.shell-wide { max-width: 860px; padding: 10px; }
  .shell.shell-wide .shell-grid { grid-template-columns: 340px 1fr; gap: 10px; }
  .shell.shell-wide .wing-dark { padding: 24px 22px 20px; }
  .shell.shell-wide .hero-title { font-size: 25px; }
  .shell.shell-wide .hl-list { display: block; }
  .shell.shell-wide .wing-light { padding: 22px 22px 18px; }
}
CSS;
    }

    protected function renderBrandMarkHtml(array $brand, ?string $logoSrc, bool $darkSurface = true): string
    {
        $esc = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        if ($logoSrc) {
            $cls = $darkSurface ? 'brand-logo brand-logo-white' : 'brand-logo';
            return "<img src=\"{$esc($logoSrc)}\" alt=\"{$esc($brand['name'])}\" class=\"{$cls}\" />";
        }

        $svgWifi = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.55a11 11 0 0 1 14.08 0"/><path d="M1.42 9a16 16 0 0 1 21.16 0"/><path d="M8.53 16.11a6 6 0 0 1 6.95 0"/><line x1="12" y1="20" x2="12.01" y2="20"/></svg>';
        return "<span class=\"brand-fallback-icon\">{$svgWifi}</span><span class=\"brand-fallback-name\">{$esc($brand['name'])}</span>";
    }

    protected function buildLoginHtml(
        array $brand,
        string $portalUrl,
        $profiles,
        bool $forPreview,
        string $template = 'luminous_obsidian',
        ?string $logoSrc = null
    ): string {
        $esc = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $css = $this->sharedStyles($template);

        $actionUrl = $forPreview ? '#' : '$(link-login-only)';
        $dstUrl = $forPreview ? '' : '$(link-orig)';
        $macVal = $forPreview ? 'AA:BB:CC:DD:EE:FF' : '$(mac)';
        $ipVal = $forPreview ? '10.10.10.25' : '$(ip)';
        $userVal = $forPreview ? '' : '$(username)';

        $buyHref = $forPreview
            ? $portalUrl . '?mac=AA:BB:CC:DD:EE:FF&ip=10.10.10.25'
            : $portalUrl . '?link_login=$(link-login-only-esc)&link_orig=$(link-orig-esc)&mac=$(mac-esc)&ip=$(ip-esc)';

        $errorBlock = $forPreview
            ? ''
            : "\$(if error)<div class=\"alert\">\$(error)</div>\$(endif)";

        $chapInit = $forPreview
            ? ''
            : "\$(if chap-id)\n<form name=\"sendin\" action=\"\$(link-login-only)\" method=\"post\" style=\"display:none\">\n  <input type=\"hidden\" name=\"username\" />\n  <input type=\"hidden\" name=\"password\" />\n  <input type=\"hidden\" name=\"dst\" value=\"\$(link-orig)\" />\n  <input type=\"hidden\" name=\"popup\" value=\"true\" />\n</form>\n<script src=\"md5.js\"></script>\n<script>\nfunction submitChap(u, p) {\n  if (!document.sendin || typeof routerMd5Hex !== 'function') return false;\n  document.sendin.username.value = u;\n  document.sendin.password.value = routerMd5Hex('\$(chap-id)' + p + '\$(chap-challenge)');\n  document.sendin.submit();\n  return true;\n}\n</script>\n\$(endif)";

        $trialBlock = $forPreview
            ? ''
            : "\$(if trial == 'yes')<a href=\"\$(link-login-only)?dst=\$(link-orig-esc)&username=T-\$(mac-esc)\" class=\"btn btn-ghost\">Coba Internet Gratis (Trial)</a>\$(endif)";

        $pkgCardsHtml = '';
        foreach ($profiles->take(6) as $p) {
            $priceText = 'Rp ' . number_format((int) round((float) $p->price), 0, ',', '.');
            $durText = $this->humanizeDuration((string) $p->duration);
            $rateText = $p->limit_rate ?: 'Unlimited';
            $pkgCardsHtml .= "<a href=\"{$esc($buyHref)}\" class=\"pkg-item\">"
                . "<div class=\"pkg-name\">{$esc((string) $p->name)}</div>"
                . "<div class=\"pkg-meta\">{$esc($durText)} &bull; {$esc($rateText)}</div>"
                . "<div class=\"pkg-price\">{$esc($priceText)}</div>"
                . '</a>';
        }

        $waLink = $brand['phone'] !== ''
            ? "<a class=\"wa-link\" href=\"https://wa.me/{$esc($brand['phone'])}\" target=\"_blank\" rel=\"noopener\">Bantuan CS WhatsApp</a>"
            : '<span>Hotspot 24 Jam</span>';

        $pkgSection = $pkgCardsHtml !== ''
            ? "<div class=\"pkg-grid\">{$pkgCardsHtml}</div>"
            : '';

        $eyeSvg = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
        $scriptJs = $this->buildLoginScript($forPreview);

        if ($this->isLuminousObsidian($template)) {
            $brandMark = $this->renderBrandMarkHtml($brand, $logoSrc, true);
            $year = date('Y');
            $shieldSvg = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg>';
            $ticketSvg = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/></svg>';
            $userSvg = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>';

            return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
<meta http-equiv="pragma" content="no-cache">
<meta http-equiv="expires" content="-1">
<title>Login WiFi Hotspot - {$esc($brand['name'])}</title>
<style>{$css}</style>
</head>
<body>
{$chapInit}
<div class="page">
  <div class="shell shell-wide">
    <div class="shell-grid">
      <section class="wing-dark">
        <div class="wing-top">
          <div class="brand-id">{$brandMark}</div>
          <span class="pill-online"><span class="live-dot"></span>ONLINE</span>
        </div>

        <div>
          <span class="hero-kicker">HOTSPOT WIFI TERPADU</span>
          <h1 class="hero-title">Akses lebih mudah.<br><span class="hero-accent">Koneksi lebih stabil.</span></h1>
          <p class="hero-sub">{$esc($brand['tagline'])}</p>
        </div>

        <ul class="hl-list">
          <li class="hl-row"><span>Jaringan Fiber Stabil</span><span class="hl-tag">24/7</span></li>
          <li class="hl-row"><span>Login Voucher &amp; Member</span><span class="hl-tag">Instan</span></li>
          <li class="hl-row"><span>Beli Voucher Online</span><span class="hl-tag">Otomatis</span></li>
        </ul>
      </section>

      <section class="wing-light">
        <div>
          <div class="dock-head">
            <div>
              <span class="dock-eyebrow">PORTAL HOTSPOT</span>
              <h2 class="dock-title">Selamat datang.</h2>
              <p class="dock-sub">Masukkan kode voucher atau akun member untuk terhubung.</p>
            </div>
            <span class="shield-pill">{$shieldSvg}Aman</span>
          </div>

          {$errorBlock}

          <div class="tabs" role="tablist">
            <button type="button" id="tab-voucher" class="tab-btn active" onclick="setMode('voucher')">{$ticketSvg}<span>Voucher</span></button>
            <button type="button" id="tab-member" class="tab-btn" onclick="setMode('member')">{$userSvg}<span>Member</span></button>
          </div>

          <form name="login" action="{$esc($actionUrl)}" method="post" onsubmit="return handleHotspotSubmit();">
            <input type="hidden" name="dst" value="{$esc($dstUrl)}" />
            <input type="hidden" name="popup" value="true" />

            <div class="field">
              <label id="lbl-user" class="label" for="inp-user">Kode Voucher</label>
              <input id="inp-user" class="input code-mode" name="username" type="text" value="{$esc($userVal)}" placeholder="Masukkan kode voucher Anda" autocomplete="off" autocapitalize="off" autocorrect="off" spellcheck="false" required />
            </div>

            <div id="wrap-pass" class="field hidden">
              <label class="label" for="inp-pass">Password</label>
              <div class="pass-wrap">
                <input id="inp-pass" class="input" name="password" type="password" placeholder="Masukkan password member" autocomplete="off" />
                <button type="button" class="pass-toggle" aria-label="Tampilkan password" onclick="togglePass()">{$eyeSvg}</button>
              </div>
            </div>

            <button type="submit" class="btn btn-primary">Sambungkan WiFi &rarr;</button>
          </form>

          {$trialBlock}

          <div class="buy-box">
            <div class="buy-head">
              <div class="buy-box-title">Belum punya voucher WiFi?</div>
              <span class="buy-tag">24 Jam</span>
            </div>
            <div class="buy-box-sub">Beli voucher online praktis &mdash; kode langsung aktif dan otomatis terhubung.</div>
            <a href="{$esc($buyHref)}" class="btn btn-buy">Beli Voucher WiFi Online &rarr;</a>
            {$pkgSection}
          </div>
        </div>

        <div class="meta-bar">
          <span>MAC: {$esc($macVal)} &bull; IP: {$esc($ipVal)}</span>
          {$waLink}
        </div>
      </section>
    </div>
  </div>
  <div class="foot-copy">&copy; {$year} <strong>{$esc($brand['name'])}</strong> &mdash; Hotspot Service</div>
</div>
{$scriptJs}
</body>
</html>
HTML;
        }

        $legacyLogoHtml = $logoSrc
            ? "<img src=\"{$esc($logoSrc)}\" alt=\"{$esc($brand['name'])}\" class=\"brand-logo\" />"
            : '<div class="brand-badge">W</div>';

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
<meta http-equiv="pragma" content="no-cache">
<meta http-equiv="expires" content="-1">
<title>Login WiFi - {$esc($brand['name'])}</title>
<style>{$css}</style>
</head>
<body>
{$chapInit}
<div class="page">
  <div class="wrap">
    <div class="card">
      <div class="brand">
        {$legacyLogoHtml}
        <div>
          <h1>{$esc($brand['name'])}</h1>
          <p>{$esc($brand['tagline'])}</p>
        </div>
        <span class="pill-online">Hotspot</span>
      </div>

      {$errorBlock}

      <div class="tabs">
        <button type="button" id="tab-voucher" class="tab-btn active" onclick="setMode('voucher')">Kode Voucher</button>
        <button type="button" id="tab-member" class="tab-btn" onclick="setMode('member')">Member (User/Pass)</button>
      </div>

      <form name="login" action="{$esc($actionUrl)}" method="post" onsubmit="return handleHotspotSubmit();">
        <input type="hidden" name="dst" value="{$esc($dstUrl)}" />
        <input type="hidden" name="popup" value="true" />

        <div class="field">
          <label id="lbl-user" class="label" for="inp-user">Kode Voucher</label>
          <input id="inp-user" class="input code-mode" name="username" type="text" value="{$esc($userVal)}" placeholder="Masukkan kode voucher Anda" autocomplete="off" autocapitalize="off" autocorrect="off" spellcheck="false" required />
        </div>

        <div id="wrap-pass" class="field hidden">
          <label class="label" for="inp-pass">Password</label>
          <div class="pass-wrap">
            <input id="inp-pass" class="input" name="password" type="password" placeholder="Masukkan password" autocomplete="off" />
            <button type="button" class="pass-toggle" aria-label="Tampilkan password" onclick="togglePass()">{$eyeSvg}</button>
          </div>
        </div>

        <button type="submit" class="btn btn-primary">Sambungkan WiFi &rarr;</button>
      </form>

      {$trialBlock}

      <div class="buy-box">
        <div class="buy-box-title">Belum Punya Voucher WiFi?</div>
        <div class="buy-box-sub">Beli voucher langsung 24 jam via Payment Gateway (biaya admin ditanggung pembeli). Kode langsung muncul &amp; otomatis konek!</div>
        <a href="{$esc($buyHref)}" class="btn btn-buy">Beli Voucher WiFi Online</a>
        {$pkgSection}
      </div>

      <div class="meta-bar">
        <span>MAC: {$esc($macVal)} &bull; IP: {$esc($ipVal)}</span>
        {$waLink}
      </div>
    </div>
  </div>
</div>
{$scriptJs}
</body>
</html>
HTML;
    }

    protected function buildLoginScript(bool $forPreview): string
    {
        $previewGuard = $forPreview
            ? "  alert('Mode Pratinjau: Data siap dikirim ke MikroTik (' + loginMode.toUpperCase() + ': ' + u + ').');\n  return false;\n"
            : '';

        return <<<JS
<script>
var loginMode = 'voucher';
function setMode(mode) {
  loginMode = mode;
  var tabV = document.getElementById('tab-voucher');
  var tabM = document.getElementById('tab-member');
  var lbl = document.getElementById('lbl-user');
  var inpU = document.getElementById('inp-user');
  var wrapP = document.getElementById('wrap-pass');
  var inpP = document.getElementById('inp-pass');
  if (mode === 'voucher') {
    tabV.className = 'tab-btn active';
    tabM.className = 'tab-btn';
    lbl.textContent = 'Kode Voucher';
    inpU.className = 'input code-mode';
    inpU.placeholder = 'Masukkan kode voucher Anda';
    wrapP.className = 'field hidden';
    inpP.required = false;
  } else {
    tabV.className = 'tab-btn';
    tabM.className = 'tab-btn active';
    lbl.textContent = 'Username Member';
    inpU.className = 'input';
    inpU.placeholder = 'Masukkan username member';
    wrapP.className = 'field';
    inpP.required = true;
  }
  try { inpU.focus(); } catch (e) {}
}
function togglePass() {
  var inpP = document.getElementById('inp-pass');
  if (!inpP) return;
  inpP.type = inpP.type === 'password' ? 'text' : 'password';
}
function handleHotspotSubmit() {
  var inpU = document.getElementById('inp-user');
  var inpP = document.getElementById('inp-pass');
  var u = (inpU.value || '').trim();
  if (!u) return false;
  inpU.value = u;
  if (loginMode === 'voucher') {
    inpP.value = u;
  }
  var p = inpP.value || '';
{$previewGuard}  if (typeof submitChap === 'function') {
    if (submitChap(u, p)) return false;
  }
  return true;
}
</script>
JS;
    }

    protected function buildAloginHtml(
        array $brand,
        string $portalUrl,
        bool $forPreview = false,
        string $template = 'luminous_obsidian',
        ?string $logoSrc = null
    ): string {
        $esc = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $css = $this->sharedStyles($template);
        $metaRefresh = $forPreview ? '' : '<meta http-equiv="refresh" content="2; url=$(link-redirect)">';
        $userVal = $forPreview ? 'V-8K2M9A' : '$(username)';
        $redirectHref = $forPreview ? '#' : '$(link-redirect)';
        $statusHref = $forPreview ? '#' : '$(link-status)';
        $buyHref = $forPreview ? $portalUrl : $portalUrl . '?mac=$(mac-esc)&ip=$(ip-esc)';

        if ($this->isLuminousObsidian($template)) {
            $brandMark = $this->renderBrandMarkHtml($brand, $logoSrc, true);
            $checkSvg = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';

            return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
{$metaRefresh}
<title>Terhubung - {$esc($brand['name'])}</title>
<style>{$css}</style>
</head>
<body>
<div class="page">
  <div class="shell">
    <div class="shell-grid">
      <div class="wing-dark">
        <div class="wing-top">
          <div class="brand-id">{$brandMark}</div>
          <span class="pill-online"><span class="live-dot"></span>TERHUBUNG</span>
        </div>
      </div>
      <div class="wing-light" style="text-align:center;">
        <div class="success-icon">{$checkSvg}</div>
        <h1 class="dock-title" style="margin-bottom:6px;">Internet WiFi Terhubung!</h1>
        <p class="dock-sub" style="margin-bottom:16px;">Halo <strong>{$esc($userVal)}</strong>, Anda akan dialihkan otomatis dalam beberapa detik.</p>
        <a href="{$esc($redirectHref)}" class="btn btn-buy">Mulai Browsing Sekarang &rarr;</a>
        <a href="{$esc($statusHref)}" class="btn btn-ghost">Lihat Status &amp; Sisa Waktu</a>
        <a href="{$esc($buyHref)}" class="btn btn-ghost">Beli Voucher Lainnya</a>
      </div>
    </div>
  </div>
</div>
</body>
</html>
HTML;
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
{$metaRefresh}
<title>Terhubung - {$esc($brand['name'])}</title>
<style>{$css}</style>
</head>
<body>
<div class="page">
  <div class="wrap">
    <div class="card" style="text-align:center;">
      <div class="brand-badge" style="margin:0 auto 14px;">&#10003;</div>
      <h1 class="heading-main">Internet WiFi Terhubung!</h1>
      <p class="sub-muted">Halo <strong>{$esc($userVal)}</strong>, Anda akan dialihkan otomatis dalam beberapa detik.</p>
      <a href="{$esc($redirectHref)}" class="btn btn-buy">Mulai Browsing Sekarang &rarr;</a>
      <a href="{$esc($statusHref)}" class="btn btn-ghost">Lihat Status &amp; Sisa Waktu</a>
      <a href="{$esc($buyHref)}" class="btn btn-ghost">Beli Voucher Lainnya</a>
    </div>
  </div>
</div>
</body>
</html>
HTML;
    }

    protected function buildStatusHtml(
        array $brand,
        string $portalUrl,
        bool $forPreview = false,
        string $template = 'luminous_obsidian',
        ?string $logoSrc = null
    ): string {
        $esc = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $css = $this->sharedStyles($template);

        $refreshMeta = $forPreview ? '' : '$(if refresh-timeout)<meta http-equiv="refresh" content="$(refresh-timeout-secs)">$(endif)';
        $userVal = $forPreview ? 'V-8K2M9A' : '$(username)';
        $ipVal = $forPreview ? '10.10.10.25' : '$(ip)';
        $macVal = $forPreview ? 'AA:BB:CC:DD:EE:FF' : '$(mac)';
        $uptimeVal = $forPreview ? '01:24:10' : '$(uptime)';
        $timeLeftBlock = $forPreview
            ? '<div class="stat-row"><span>Sisa Waktu</span><span class="stat-ok">22h 35m 50s</span></div>'
            : '$(if session-time-left)<div class="stat-row"><span>Sisa Waktu</span><span class="stat-ok">$(session-time-left)</span></div>$(endif)';
        $trafficVal = $forPreview ? '48.2 MiB / 412.6 MiB' : '$(bytes-in-nice) / $(bytes-out-nice)';
        $quotaBlock = $forPreview
            ? '<div class="stat-row"><span>Sisa Kuota</span><span>Unlimited</span></div>'
            : '$(if remain-bytes-total-nice)<div class="stat-row"><span>Sisa Kuota</span><span>$(remain-bytes-total-nice)</span></div>$(endif)';
        $logoutAction = $forPreview ? '#' : '$(link-logout)';
        $buyHref = $forPreview ? $portalUrl : $portalUrl . '?mac=$(mac-esc)&ip=$(ip-esc)';

        if ($this->isLuminousObsidian($template)) {
            $brandMark = $this->renderBrandMarkHtml($brand, $logoSrc, true);

            return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
{$refreshMeta}
<title>Status WiFi - {$esc($brand['name'])}</title>
<style>{$css}</style>
</head>
<body>
<div class="page">
  <div class="shell">
    <div class="shell-grid">
      <div class="wing-dark">
        <div class="wing-top">
          <div class="brand-id">{$brandMark}</div>
          <span class="pill-online"><span class="live-dot"></span>ONLINE</span>
        </div>
        <div>
          <span class="hero-kicker">STATUS KONEKSI AKTIF</span>
          <h1 class="hero-title" style="font-size:20px;margin:4px 0 0;">{$esc($userVal)}</h1>
        </div>
      </div>

      <div class="wing-light">
        <div class="stat-list">
          <div class="stat-row"><span>Username / Kode</span><span>{$esc($userVal)}</span></div>
          <div class="stat-row"><span>Alamat IP</span><span>{$esc($ipVal)}</span></div>
          <div class="stat-row"><span>MAC Perangkat</span><span>{$esc($macVal)}</span></div>
          <div class="stat-row"><span>Durasi Terpakai</span><span>{$esc($uptimeVal)}</span></div>
          {$timeLeftBlock}
          <div class="stat-row"><span>Upload / Download</span><span>{$esc($trafficVal)}</span></div>
          {$quotaBlock}
        </div>

        <form action="{$esc($logoutAction)}" name="logout" method="post">
          <input type="hidden" name="erase-cookie" value="on" />
          <button type="submit" class="btn btn-danger">Putuskan Koneksi (Logout)</button>
        </form>
        <a href="{$esc($buyHref)}" class="btn btn-buy" style="margin-top:9px;">Beli Voucher Baru &rarr;</a>
      </div>
    </div>
  </div>
</div>
</body>
</html>
HTML;
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
{$refreshMeta}
<title>Status WiFi - {$esc($brand['name'])}</title>
<style>{$css}</style>
</head>
<body>
<div class="page">
  <div class="wrap">
    <div class="card">
      <div class="brand">
        <div class="brand-badge">W</div>
        <div>
          <h1>{$esc($brand['name'])}</h1>
          <p>Status Koneksi Aktif</p>
        </div>
        <span class="pill-online">Online</span>
      </div>

      <div class="stat-row"><span>Username / Kode</span><span>{$esc($userVal)}</span></div>
      <div class="stat-row"><span>Alamat IP</span><span>{$esc($ipVal)}</span></div>
      <div class="stat-row"><span>MAC Perangkat</span><span>{$esc($macVal)}</span></div>
      <div class="stat-row"><span>Durasi Terpakai</span><span>{$esc($uptimeVal)}</span></div>
      {$timeLeftBlock}
      <div class="stat-row"><span>Upload / Download</span><span>{$esc($trafficVal)}</span></div>
      {$quotaBlock}

      <form action="{$esc($logoutAction)}" name="logout" method="post" style="margin-top:16px;">
        <input type="hidden" name="erase-cookie" value="on" />
        <button type="submit" class="btn btn-primary" style="background:#e11d48;">Putuskan Koneksi (Logout)</button>
      </form>
      <a href="{$esc($buyHref)}" class="btn btn-buy" style="margin-top:10px;">Beli Voucher Baru</a>
    </div>
  </div>
</div>
</body>
</html>
HTML;
    }

    protected function buildLogoutHtml(
        array $brand,
        string $portalUrl,
        bool $forPreview = false,
        string $template = 'luminous_obsidian',
        ?string $logoSrc = null
    ): string {
        $esc = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $css = $this->sharedStyles($template);
        $userVal = $forPreview ? 'V-8K2M9A' : '$(username)';
        $uptimeVal = $forPreview ? '01:24:10' : '$(uptime)';
        $trafficVal = $forPreview ? '48.2 MiB / 412.6 MiB' : '$(bytes-in-nice) / $(bytes-out-nice)';
        $loginHref = $forPreview ? '#' : '$(link-login)';
        $buyHref = $forPreview ? $portalUrl : $portalUrl . '?mac=$(mac-esc)&ip=$(ip-esc)';

        if ($this->isLuminousObsidian($template)) {
            $brandMark = $this->renderBrandMarkHtml($brand, $logoSrc, true);

            return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Logout - {$esc($brand['name'])}</title>
<style>{$css}</style>
</head>
<body>
<div class="page">
  <div class="shell">
    <div class="shell-grid">
      <div class="wing-dark">
        <div class="wing-top">
          <div class="brand-id">{$brandMark}</div>
        </div>
        <div>
          <span class="hero-kicker">SESI SELESAI</span>
          <h1 class="hero-title" style="font-size:20px;margin:4px 0 0;">Sesi WiFi Berakhir</h1>
        </div>
      </div>

      <div class="wing-light">
        <div class="stat-list">
          <div class="stat-row"><span>Username</span><span>{$esc($userVal)}</span></div>
          <div class="stat-row"><span>Total Durasi</span><span>{$esc($uptimeVal)}</span></div>
          <div class="stat-row"><span>Upload / Download</span><span>{$esc($trafficVal)}</span></div>
        </div>

        <a href="{$esc($loginHref)}" class="btn btn-primary">Login Kembali &rarr;</a>
        <a href="{$esc($buyHref)}" class="btn btn-buy" style="margin-top:9px;">Beli Voucher Baru</a>
      </div>
    </div>
  </div>
</div>
</body>
</html>
HTML;
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Logout - {$esc($brand['name'])}</title>
<style>{$css}</style>
</head>
<body>
<div class="page">
  <div class="wrap">
    <div class="card">
      <div class="brand">
        <div class="brand-badge">W</div>
        <div>
          <h1>Sesi WiFi Berakhir</h1>
          <p>{$esc($brand['name'])}</p>
        </div>
      </div>

      <div class="stat-row"><span>Username</span><span>{$esc($userVal)}</span></div>
      <div class="stat-row"><span>Total Durasi</span><span>{$esc($uptimeVal)}</span></div>
      <div class="stat-row"><span>Upload / Download</span><span>{$esc($trafficVal)}</span></div>

      <a href="{$esc($loginHref)}" class="btn btn-primary" style="margin-top:16px;">Login Kembali</a>
      <a href="{$esc($buyHref)}" class="btn btn-buy" style="margin-top:10px;">Beli Voucher Baru</a>
    </div>
  </div>
</div>
</body>
</html>
HTML;
    }

    protected function buildErrorHtml(
        array $brand,
        bool $forPreview = false,
        string $template = 'luminous_obsidian',
        ?string $logoSrc = null
    ): string {
        $esc = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $css = $this->sharedStyles($template);
        $errorText = $forPreview ? 'Contoh Pesan Error: Kode voucher tidak valid atau masa aktif sudah habis.' : '$(error)';
        $loginHref = $forPreview ? '#' : '$(link-login)';

        if ($this->isLuminousObsidian($template)) {
            $brandMark = $this->renderBrandMarkHtml($brand, $logoSrc, true);

            return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Kesalahan Hotspot - {$esc($brand['name'])}</title>
<style>{$css}</style>
</head>
<body>
<div class="page">
  <div class="shell">
    <div class="shell-grid">
      <div class="wing-dark">
        <div class="wing-top">
          <div class="brand-id">{$brandMark}</div>
        </div>
        <div>
          <span class="hero-kicker">KENDALA KONEKSI</span>
          <h1 class="hero-title" style="font-size:20px;margin:4px 0 0;">Terjadi Kesalahan</h1>
        </div>
      </div>

      <div class="wing-light">
        <div class="alert">{$esc($errorText)}</div>
        <a href="{$esc($loginHref)}" class="btn btn-primary">Kembali ke Halaman Login &rarr;</a>
      </div>
    </div>
  </div>
</div>
</body>
</html>
HTML;
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Kesalahan Hotspot - {$esc($brand['name'])}</title>
<style>{$css}</style>
</head>
<body>
<div class="page">
  <div class="wrap">
    <div class="card">
      <h1 class="heading-main" style="margin-bottom:10px;">Terjadi Kendala Koneksi</h1>
      <div class="alert">{$esc($errorText)}</div>
      <a href="{$esc($loginHref)}" class="btn btn-primary">Kembali ke Halaman Login</a>
    </div>
  </div>
</div>
</body>
</html>
HTML;
    }

    protected function buildRedirectHtml(): string
    {
        return <<<'HTML'
$(if http-status == 302)Hotspot redirect$(endif)
$(if http-header == "Location")$(link-redirect)$(endif)
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta http-equiv="refresh" content="0; url=$(link-redirect)">
<meta http-equiv="pragma" content="no-cache">
<meta http-equiv="expires" content="-1">
<title>Mengalihkan...</title>
</head>
<body></body>
</html>
HTML;
    }

    protected function buildRloginHtml(): string
    {
        return <<<'HTML'
$(if http-status == 302)Hotspot login required$(endif)
$(if http-header == "Location")$(link-login-only)?dst=$(link-orig-esc)$(endif)
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta http-equiv="refresh" content="0; url=$(link-login-only)?dst=$(link-orig-esc)">
<meta http-equiv="pragma" content="no-cache">
<meta http-equiv="expires" content="-1">
<title>Login Diperlukan...</title>
</head>
<body></body>
</html>
HTML;
    }

    protected function buildMd5Js(): string
    {
        return <<<'JS'
/* Clean compact RFC 1321 MD5 helper for RouterOS CHAP login */
(function (global) {
  function rotl(x, n) { return (x << n) | (x >>> (32 - n)); }
  function add(a, b) { return (a + b) | 0; }
  function parseOctalString(str) {
    var out = [];
    for (var i = 0; i < str.length; i++) {
      if (str.charCodeAt(i) === 92 && i + 3 < str.length && /^[0-7]{3}$/.test(str.substr(i + 1, 3))) {
        out.push(parseInt(str.substr(i + 1, 3), 8));
        i += 3;
      } else {
        out.push(str.charCodeAt(i) & 0xff);
      }
    }
    return out;
  }
  var K = [];
  for (var idx = 0; idx < 64; idx++) {
    K[idx] = Math.floor(Math.abs(Math.sin(idx + 1)) * 4294967296) >>> 0;
  }
  var S = [
    7,12,17,22,7,12,17,22,7,12,17,22,7,12,17,22,
    5,9,14,20,5,9,14,20,5,9,14,20,5,9,14,20,
    4,11,16,23,4,11,16,23,4,11,16,23,4,11,16,23,
    6,10,15,21,6,10,15,21,6,10,15,21,6,10,15,21
  ];
  global.routerMd5Hex = function (rawInput) {
    var bytes = parseOctalString(String(rawInput || ''));
    var origBits = bytes.length * 8;
    bytes.push(0x80);
    while ((bytes.length % 64) !== 56) bytes.push(0);
    for (var b = 0; b < 4; b++) bytes.push((origBits >>> (b * 8)) & 0xff);
    for (var z = 0; z < 4; z++) bytes.push(0);

    var a0 = 0x67452301, b0 = 0xefcdab89, c0 = 0x98badcfe, d0 = 0x10325476;
    for (var offset = 0; offset < bytes.length; offset += 64) {
      var M = [];
      for (var j = 0; j < 16; j++) {
        var base = offset + j * 4;
        M[j] = bytes[base] | (bytes[base + 1] << 8) | (bytes[base + 2] << 16) | (bytes[base + 3] << 24);
      }
      var A = a0, B = b0, C = c0, D = d0;
      for (var i = 0; i < 64; i++) {
        var F, g;
        if (i < 16) { F = (B & C) | ((~B) & D); g = i; }
        else if (i < 32) { F = (D & B) | ((~D) & C); g = (5 * i + 1) % 16; }
        else if (i < 48) { F = B ^ C ^ D; g = (3 * i + 5) % 16; }
        else { F = C ^ (B | (~D)); g = (7 * i) % 16; }
        var temp = D;
        D = C;
        C = B;
        B = add(B, rotl(add(add(A, F), add(K[i], M[g])), S[i]));
        A = temp;
      }
      a0 = add(a0, A); b0 = add(b0, B); c0 = add(c0, C); d0 = add(d0, D);
    }
    function toHex(w) {
      var hex = '';
      for (var k = 0; k < 4; k++) hex += ('0' + ((w >>> (k * 8)) & 0xff).toString(16)).slice(-2);
      return hex;
    }
    return toHex(a0) + toHex(b0) + toHex(c0) + toHex(d0);
  };
})(window);
JS;
    }

    protected function buildUploadGuide(string $brandName, string $origin, string $portalUrl, ?string $logoFilename = null): string
    {
        $host = parse_url($origin, PHP_URL_HOST) ?: 'vizbill.viruzs.net';
        $fileList = 'login.html, alogin.html, status.html, logout.html, error.html, redirect.html, rlogin.html, md5.js';
        if ($logoFilename) {
            $fileList .= ', ' . $logoFilename;
        }

        return <<<TXT
PANDUAN PEMASANGAN LOGIN PAGE MIKROTIK HOTSPOT ({$brandName})
================================================================

1. UPLOAD TEMPLATE KE MIKROTIK (WINBOX / FTP)
   - Ekstrak file ZIP ini hingga terdapat folder bernama "hotspot".
   - Buka Winbox -> menu Files.
   - Drag & drop seluruh isi folder "hotspot" ({$fileList})
     ke direktori hotspot/ pada MikroTik (atau flash/hotspot/ untuk router dengan partisi flash).
   - Buka IP -> Hotspot -> Server Profiles -> profil aktif Anda, pastikan kolom "HTML Directory"
     mengarah ke "hotspot" (atau "flash/hotspot").

2. AKTIFKAN HTTP CHAP, HTTP PAP & RADIUS
   - Pada Winbox -> IP -> Hotspot -> Server Profiles -> tab Login:
     Centang "HTTP CHAP" dan "HTTP PAP".
     * HTTP CHAP mendukung login aman via md5.js (Voucher & Member).
     * HTTP PAP diperlukan agar tombol auto-login 1 klik setelah beli online di {$portalUrl} langsung konek otomatis.
   - Pada tab RADIUS: Pastikan "Use RADIUS" tercentang.

3. PASANG WALLED GARDEN (WAJIB UNTUK BELI VOUCHER ONLINE)
   Buka New Terminal di Winbox dan jalankan perintah berikut agar pembeli bisa mengakses portal pembayaran sebelum login:

   /ip hotspot walled-garden
   add dst-host={$host} comment="Portal Beli Voucher"
   add dst-host=*.duitku.com comment="Duitku Payment"
   add dst-host=passport.duitku.com comment="Duitku Payment"
   add dst-host=images.duitku.com comment="Icon Duitku"

4. SELESAI!
   - Halaman login mendukung 2 mode:
     * Mode Voucher: cukup masukkan kode voucher (mendukung huruf besar maupun kecil).
     * Mode Member: masukkan Username & Password (dilengkapi tombol tampil/sembunyikan password).
   - Logo perusahaan sudah dibundel offline di dalam paket sehingga langsung tampil cepat tanpa perlu internet.
TXT;
    }

    protected function humanizeDuration(string $d): string
    {
        if (preg_match('/^(\d+)\s*([mhdw])$/i', trim($d), $m)) {
            $unit = [
                'm' => 'Menit',
                'h' => 'Jam',
                'd' => 'Hari',
                'w' => 'Minggu',
            ][strtolower($m[2])] ?? $m[2];
            return $m[1] . ' ' . $unit;
        }
        return $d;
    }
}
