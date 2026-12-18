<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Setting;
use App\Models\VoucherProfile;

class MikrotikHotspotTemplateService
{
    public const VALID_TEMPLATES = [
        'midnight_cyber',
        'clean_fintech',
        'emerald_aurora',
        'sunset_minimal',
    ];

    public static function resolveTemplateName(?string $template = null): string
    {
        $candidate = $template ?: (string) Setting::get('hotspot_login_template', 'midnight_cyber');
        return in_array($candidate, self::VALID_TEMPLATES, true) ? $candidate : 'midnight_cyber';
    }

    /**
     * Kumpulkan seluruh file template MikroTik Hotspot (folder hotspot/) siap upload.
     */
    public function buildPackageFiles(
        ?int $companyId = null,
        bool $forPreview = false,
        ?string $baseOrigin = null,
        ?string $template = null
    ): array {
        $resolvedTemplate = self::resolveTemplateName($template);
        $brand = $this->resolveBranding($companyId);
        $origin = rtrim($baseOrigin ?: url('/'), '/');
        $portalUrl = $origin . '/hotspot/beli';
        $profiles = VoucherProfile::query()
            ->publicHotspotSellable()
            ->orderBy('price')
            ->orderBy('name')
            ->get(['id', 'name', 'price', 'duration', 'limit_rate', 'shared_users']);

        $loginHtml = $this->buildLoginHtml($brand, $portalUrl, $profiles, $forPreview, $resolvedTemplate);
        $aloginHtml = $this->buildAloginHtml($brand, $portalUrl, $resolvedTemplate);
        $statusHtml = $this->buildStatusHtml($brand, $portalUrl, $resolvedTemplate);
        $logoutHtml = $this->buildLogoutHtml($brand, $portalUrl, $resolvedTemplate);
        $errorHtml = $this->buildErrorHtml($brand, $resolvedTemplate);
        $md5Js = $this->buildMd5Js();
        $guideTxt = $this->buildUploadGuide($brand['name'], $origin, $portalUrl);

        return [
            'hotspot/login.html' => $loginHtml,
            'hotspot/alogin.html' => $aloginHtml,
            'hotspot/status.html' => $statusHtml,
            'hotspot/logout.html' => $logoutHtml,
            'hotspot/error.html' => $errorHtml,
            'hotspot/md5.js' => $md5Js,
            'hotspot/PANDUAN_UPLOAD.txt' => $guideTxt,
        ];
    }

    /**
     * Render khusus file login.html (untuk download satuan maupun live preview di browser).
     */
    public function renderLoginHtml(
        ?int $companyId = null,
        bool $forPreview = false,
        ?string $baseOrigin = null,
        ?string $template = null
    ): string {
        $files = $this->buildPackageFiles($companyId, $forPreview, $baseOrigin, $template);
        return $files['hotspot/login.html'];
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
        $company = $companyId ? Company::find($companyId) : Company::orderBy('id')->first();
        $name = (string) ($company?->brand_name ?: $company?->name ?: Setting::get('company_name', 'WiFi Hotspot'));
        $tagline = (string) ($company?->tagline ?: 'Internet Cepat, Stabil & Terjangkau');
        $phone = preg_replace('/[^0-9]/', '', (string) ($company?->phone ?: Setting::get('company_phone', '')));
        if (str_starts_with($phone, '0')) {
            $phone = '62' . substr($phone, 1);
        } elseif (str_starts_with($phone, '8')) {
            $phone = '62' . $phone;
        }

        return [
            'name' => $name,
            'tagline' => $tagline,
            'phone' => $phone,
            'title' => (string) Setting::get('hotspot_portal_title', 'Beli Voucher WiFi Hotspot'),
        ];
    }

    protected function getThemeTokens(string $template): array
    {
        return match ($template) {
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
            ],
        };
    }

    protected function sharedStyles(string $template = 'midnight_cyber'): string
    {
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
.brand-badge {
  width: 44px; height: 44px; border-radius: 14px;
  background: {$t['badgeBg']};
  display: flex; align-items: center; justify-content: center;
  font-weight: 800; font-size: 20px; color: #fff; flex-shrink: 0;
}
.brand h1 { font-size: 17px; font-weight: 800; color: {$t['heroTitle']}; }
.brand p { font-size: 12px; color: {$t['heroSub']}; }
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
.input {
  width: 100%; background: {$t['inputBg']}; color: {$t['inputText']};
  border: 1px solid {$t['inputBorder']}; border-radius: 12px;
  padding: 11px 13px; font-size: 15px; font-weight: 600;
  outline: none;
}
.input.code-mode { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; letter-spacing: 1px; text-transform: uppercase; }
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
  border-bottom: 1px solid {$t['divider']}; font-size: 13px;
}
.stat-row span:first-child { color: {$t['textMuted']}; }
.stat-row span:last-child { font-weight: 700; color: {$t['heading']}; font-family: ui-monospace, monospace; }
.hidden { display: none; }
CSS;
    }

    protected function buildLoginHtml(array $brand, string $portalUrl, $profiles, bool $forPreview, string $template = 'midnight_cyber'): string
    {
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
        <div class="brand-badge">W</div>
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
          <input id="inp-user" class="input code-mode" name="username" type="text" value="{$esc($userVal)}" placeholder="Contoh: V-ABC123 / HS8K2M" autocomplete="off" autocapitalize="characters" required />
        </div>

        <div id="wrap-pass" class="field hidden">
          <label class="label" for="inp-pass">Password</label>
          <input id="inp-pass" class="input" name="password" type="password" placeholder="Masukkan password" autocomplete="off" />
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
    inpU.placeholder = 'Contoh: V-ABC123 / HS8K2M';
    wrapP.className = 'field hidden';
    inpP.required = false;
  } else {
    tabV.className = 'tab-btn';
    tabM.className = 'tab-btn active';
    lbl.textContent = 'Username';
    inpU.className = 'input';
    inpU.placeholder = 'Masukkan username';
    wrapP.className = 'field';
    inpP.required = true;
  }
}
function handleHotspotSubmit() {
  var inpU = document.getElementById('inp-user');
  var inpP = document.getElementById('inp-pass');
  var u = (inpU.value || '').trim();
  if (loginMode === 'voucher') {
    u = u.toUpperCase();
    inpU.value = u;
    inpP.value = u;
  }
  var p = inpP.value || '';
  if (typeof submitChap === 'function') {
    if (submitChap(u, p)) return false;
  }
  return true;
}
</script>
</body>
</html>
HTML;
    }

    protected function buildAloginHtml(array $brand, string $portalUrl, string $template = 'midnight_cyber'): string
    {
        $esc = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $css = $this->sharedStyles($template);

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta http-equiv="refresh" content="2; url=\$(link-redirect)">
<title>Terhubung - {$esc($brand['name'])}</title>
<style>{$css}</style>
</head>
<body>
<div class="page">
  <div class="wrap">
    <div class="card" style="text-align:center;">
      <div class="brand-badge" style="margin:0 auto 14px;">&#10003;</div>
      <h1 class="heading-main">Internet WiFi Terhubung!</h1>
      <p class="sub-muted">Halo <strong>\$(username)</strong>, Anda akan dialihkan otomatis dalam beberapa detik.</p>
      <a href="\$(link-redirect)" class="btn btn-buy">Mulai Browsing Sekarang &rarr;</a>
      <a href="\$(link-status)" class="btn btn-ghost">Lihat Status &amp; Sisa Waktu</a>
      <a href="{$esc($portalUrl)}?mac=\$(mac-esc)&ip=\$(ip-esc)" class="btn btn-ghost">Beli Voucher Lainnya</a>
    </div>
  </div>
</div>
</body>
</html>
HTML;
    }

    protected function buildStatusHtml(array $brand, string $portalUrl, string $template = 'midnight_cyber'): string
    {
        $esc = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $css = $this->sharedStyles($template);

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
\$(if refresh-timeout)<meta http-equiv="refresh" content="\$(refresh-timeout-secs)">\$(endif)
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

      <div class="stat-row"><span>Username / Kode</span><span>\$(username)</span></div>
      <div class="stat-row"><span>Alamat IP</span><span>\$(ip)</span></div>
      <div class="stat-row"><span>MAC Perangkat</span><span>\$(mac)</span></div>
      <div class="stat-row"><span>Durasi Terpakai</span><span>\$(uptime)</span></div>
      \$(if session-time-left)<div class="stat-row"><span>Sisa Waktu</span><span style="color:#34d399;">\$(session-time-left)</span></div>\$(endif)
      <div class="stat-row"><span>Upload / Download</span><span>\$(bytes-in-nice) / \$(bytes-out-nice)</span></div>
      \$(if remain-bytes-total-nice)<div class="stat-row"><span>Sisa Kuota</span><span>\$(remain-bytes-total-nice)</span></div>\$(endif)

      <form action="\$(link-logout)" name="logout" method="post" style="margin-top:16px;">
        <input type="hidden" name="erase-cookie" value="on" />
        <button type="submit" class="btn btn-primary" style="background:#e11d48;">Putuskan Koneksi (Logout)</button>
      </form>
      <a href="{$esc($portalUrl)}?mac=\$(mac-esc)&ip=\$(ip-esc)" class="btn btn-buy" style="margin-top:10px;">Beli Voucher Baru</a>
    </div>
  </div>
</div>
</body>
</html>
HTML;
    }

    protected function buildLogoutHtml(array $brand, string $portalUrl, string $template = 'midnight_cyber'): string
    {
        $esc = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $css = $this->sharedStyles($template);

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

      <div class="stat-row"><span>Username</span><span>\$(username)</span></div>
      <div class="stat-row"><span>Total Durasi</span><span>\$(uptime)</span></div>
      <div class="stat-row"><span>Upload / Download</span><span>\$(bytes-in-nice) / \$(bytes-out-nice)</span></div>

      <a href="\$(link-login)" class="btn btn-primary" style="margin-top:16px;">Login Kembali</a>
      <a href="{$esc($portalUrl)}?mac=\$(mac-esc)&ip=\$(ip-esc)" class="btn btn-buy" style="margin-top:10px;">Beli Voucher Baru</a>
    </div>
  </div>
</div>
</body>
</html>
HTML;
    }

    protected function buildErrorHtml(array $brand, string $template = 'midnight_cyber'): string
    {
        $esc = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $css = $this->sharedStyles($template);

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
      <div class="alert">\$(error)</div>
      <a href="\$(link-login)" class="btn btn-primary">Kembali ke Halaman Login</a>
    </div>
  </div>
</div>
</body>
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

    protected function buildUploadGuide(string $brandName, string $origin, string $portalUrl): string
    {
        $host = parse_url($origin, PHP_URL_HOST) ?: 'vizbill.viruzs.net';

        return <<<TXT
PANDUAN PEMASANGAN LOGIN PAGE MIKROTIK HOTSPOT ({$brandName})
================================================================

1. UPLOAD TEMPLATE KE MIKROTIK
   - Ekstrak file ZIP ini hingga terdapat folder bernama "hotspot".
   - Buka Winbox -> menu Files.
   - Upload seluruh isi folder "hotspot" (login.html, alogin.html, status.html, logout.html, error.html, md5.js)
     ke direktori hotspot/ pada MikroTik (menggantikan file lama).
   - Pastikan di IP -> Hotspot -> Server Profiles -> profil aktif Anda, kolom "HTML Directory" berisi "hotspot".

2. AKTIFKAN HTTP PAP & RADIUS
   - Pada Winbox -> IP -> Hotspot -> Server Profiles -> tab Login:
     Centang "HTTP PAP" (dan boleh tetap centang "HTTP CHAP").
     HTTP PAP diperlukan agar tombol auto-login 1 klik setelah pembeli selesai bayar di {$portalUrl} langsung masuk otomatis.
   - Pada tab RADIUS: Pastikan "Use RADIUS" tercentang.

3. PASANG WALLED GARDEN (WAJIB)
   Buka New Terminal di Winbox dan jalankan perintah berikut agar pembeli bisa mengakses portal pembayaran sebelum login:

   /ip hotspot walled-garden
   add dst-host={$host} comment="Portal Beli Voucher"
   add dst-host=*.duitku.com comment="Duitku Payment"
   add dst-host=passport.duitku.com comment="Duitku Payment"
   add dst-host=images.duitku.com comment="Icon Duitku"

4. SELESAI!
   Saat user terhubung ke WiFi Hotspot, halaman login.html otomatis tampil dengan mode Kode Voucher, Member, daftar harga paket,
   dan tombol "Beli Voucher WiFi Online".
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
