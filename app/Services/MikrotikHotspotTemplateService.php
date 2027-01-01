<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Setting;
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

    public const MAX_BANNERS = 8;

    public static function resolveTemplateName(?string $template = null, ?int $companyId = null): string
    {
        $saved = $companyId
            ? (string) Setting::forCompany($companyId, 'hotspot_login_template', 'luminous_obsidian')
            : (string) Setting::forActiveCompany('hotspot_login_template', 'luminous_obsidian');

        $candidate = $template ?: $saved;
        return in_array($candidate, self::VALID_TEMPLATES, true) ? $candidate : 'luminous_obsidian';
    }

    public static function resolvePreviewPage(?string $page = null): string
    {
        $candidate = strtolower(trim((string) $page));
        return in_array($candidate, self::VALID_PREVIEW_PAGES, true) ? $candidate : 'login';
    }

    public static function getBannerConfig(?int $companyId = null): array
    {
        $enabledRaw = $companyId
            ? Setting::forCompany($companyId, 'hotspot_banner_enabled', '1')
            : Setting::forActiveCompany('hotspot_banner_enabled', '1');
        $intervalRaw = $companyId
            ? Setting::forCompany($companyId, 'hotspot_banner_interval', '4')
            : Setting::forActiveCompany('hotspot_banner_interval', '4');

        $enabled = !in_array(strtolower((string) $enabledRaw), ['0', 'false', 'off', 'no'], true);
        $intervalSeconds = max(2, min(15, (int) ($intervalRaw ?: 4)));

        return [
            'enabled' => $enabled,
            'interval_seconds' => $intervalSeconds,
            'interval_ms' => $intervalSeconds * 1000,
        ];
    }

    /**
     * Ambil daftar seluruh banner (aktif & nonaktif) untuk halaman Pengaturan.
     */
    public static function getAllBanners(?int $companyId = null, ?string $baseOrigin = null): array
    {
        $raw = $companyId
            ? Setting::forCompany($companyId, 'hotspot_login_banners', '[]')
            : Setting::forActiveCompany('hotspot_login_banners', '[]');

        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        $origin = rtrim($baseOrigin ?: url('/'), '/');
        $disk = Storage::disk('public');
        $items = [];

        foreach ($decoded as $idx => $item) {
            if (!is_array($item) || empty($item['id']) || empty($item['path'])) {
                continue;
            }
            $relPath = ltrim(str_replace(['\\', '..'], ['/', ''], (string) $item['path']), '/');
            if ($relPath === '' || !$disk->exists($relPath)) {
                continue;
            }

            $ver = (string) ($item['updated_at'] ?? $item['created_at'] ?? $idx);
            $items[] = [
                'id' => (string) $item['id'],
                'path' => $relPath,
                'url' => $origin . '/storage/' . $relPath . '?v=' . rawurlencode($ver),
                'title' => trim((string) ($item['title'] ?? '')),
                'is_active' => array_key_exists('is_active', $item) ? (bool) $item['is_active'] : true,
                'order' => (int) ($item['order'] ?? $idx),
                'updated_at' => $ver,
            ];
        }

        usort($items, static fn (array $a, array $b) => $a['order'] <=> $b['order']);

        return array_values($items);
    }

    /**
     * Ambil banner aktif beserta payload offline & live URL untuk template MikroTik dan endpoint JSONP.
     */
    public function getActiveBannerSlides(?int $companyId = null, ?string $baseOrigin = null): array
    {
        $all = self::getAllBanners($companyId, $baseOrigin);
        $disk = Storage::disk('public');
        $slides = [];
        $seq = 1;

        foreach ($all as $item) {
            if (!$item['is_active']) {
                continue;
            }
            $ext = strtolower(pathinfo($item['path'], PATHINFO_EXTENSION));
            $mimeMap = [
                'png' => 'image/png',
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'webp' => 'image/webp',
                'gif' => 'image/gif',
            ];
            if (!isset($mimeMap[$ext])) {
                continue;
            }

            $binary = null;
            $dataUri = null;
            $outExt = $ext;
            try {
                $size = (int) $disk->size($item['path']);
                if ($size > 0 && $size <= 2 * 1024 * 1024) {
                    $rawBinary = $disk->get($item['path']);
                    if (is_string($rawBinary) && $rawBinary !== '') {
                        $optimized = $this->optimizeImageBinary($rawBinary, $ext, 960, 420, false);
                        $binary = $optimized['binary'];
                        $outExt = $optimized['ext'];
                        $outMime = $mimeMap[$outExt] ?? $mimeMap[$ext];
                        $dataUri = 'data:' . $outMime . ';base64,' . base64_encode($binary);
                    }
                }
            } catch (\Throwable $e) {
                $binary = null;
            }

            $zipFilename = 'banners/banner-' . $seq . '.' . $outExt;
            $slides[] = [
                'id' => $item['id'],
                'title' => $item['title'],
                'live_url' => $item['url'],
                'zip_path' => $zipFilename,
                'binary' => $binary,
                'data_uri' => $dataUri,
            ];
            $seq++;
        }

        return $slides;
    }

    /**
     * Kumpulkan seluruh file template MikroTik Hotspot (folder hotspot/) siap upload.
     * Template berdiri sendiri (standalone): Voucher & Member + Auto-Slide Banner Iklan Produk,
     * TANPA fitur Beli Voucher Online / Payment Gateway.
     */
    public function buildPackageFiles(
        ?int $companyId = null,
        bool $forPreview = false,
        ?string $baseOrigin = null,
        ?string $template = null,
        bool $inlineLogo = false
    ): array {
        $resolvedCompanyId = $companyId ?: \App\Models\Role::resolveActiveCompanyId();
        $resolvedTemplate = self::resolveTemplateName($template, $resolvedCompanyId);
        $brand = $this->resolveBranding($resolvedCompanyId);
        $origin = rtrim($baseOrigin ?: url('/'), '/');
        $bannerCfg = self::getBannerConfig($resolvedCompanyId);
        $activeSlides = $bannerCfg['enabled']
            ? $this->getActiveBannerSlides($resolvedCompanyId, $origin)
            : [];

        $useDataUri = $forPreview || $inlineLogo;
        $useExternalCss = !$forPreview && !$inlineLogo;
        $logoSrc = $useDataUri ? $brand['logo_data_uri'] : $brand['logo_filename'];
        $liveFeedUrl = $origin . '/public/hotspot-banners.js?c=' . max(1, (int) $resolvedCompanyId);
        $minifiedCss = $this->minifyCss($this->sharedStyles($resolvedTemplate));
        $styleTag = $useExternalCss
            ? '<link rel="stylesheet" href="style.css">'
            : "<style>{$minifiedCss}</style>";

        $loginHtml = $this->buildLoginHtml(
            $brand,
            $forPreview,
            $resolvedTemplate,
            $logoSrc,
            $bannerCfg,
            $activeSlides,
            $liveFeedUrl,
            $useDataUri,
            $styleTag
        );
        $aloginHtml = $this->buildAloginHtml($brand, $forPreview, $resolvedTemplate, $logoSrc, $styleTag);
        $statusHtml = $this->buildStatusHtml($brand, $forPreview, $resolvedTemplate, $logoSrc, $styleTag);
        $logoutHtml = $this->buildLogoutHtml($brand, $forPreview, $resolvedTemplate, $logoSrc, $styleTag);
        $errorHtml = $this->buildErrorHtml($brand, $forPreview, $resolvedTemplate, $logoSrc, $styleTag);
        $redirectHtml = $this->buildRedirectHtml();
        $rloginHtml = $this->buildRloginHtml();
        $md5Js = $this->buildMd5Js();
        $guideTxt = $this->buildUploadGuide($brand['name'], $origin, $brand['logo_filename'], count($activeSlides));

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

        if ($useExternalCss) {
            $files['hotspot/style.css'] = $minifiedCss;
        }

        if (!$useDataUri && !empty($brand['logo_filename']) && !empty($brand['logo_binary'])) {
            $files['hotspot/' . $brand['logo_filename']] = $brand['logo_binary'];
        }

        if (!$useDataUri) {
            foreach ($activeSlides as $slide) {
                if (!empty($slide['zip_path']) && !empty($slide['binary'])) {
                    $files['hotspot/' . $slide['zip_path']] = $slide['binary'];
                }
            }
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

            $optimized = $this->optimizeImageBinary($binary, $ext, 360, 96, true);
            $outExt = $optimized['ext'];
            $outBinary = $optimized['binary'];
            $outMime = $mimeMap[$outExt] ?? $mimeMap[$ext];

            return [
                'filename' => 'logo.' . $outExt,
                'binary' => $outBinary,
                'data_uri' => 'data:' . $outMime . ';base64,' . base64_encode($outBinary),
            ];
        } catch (\Throwable $e) {
            return $empty;
        }
    }

    /**
     * Kompresi & resize gambar ringan via PHP GD agar ramah Flash MikroTik & cepat dibuka di HP.
     * Menjaga transparansi penuh untuk logo PNG dan hanya memakai hasil jika benar-benar lebih kecil.
     */
    protected function optimizeImageBinary(
        string $binary,
        string $ext,
        int $maxWidth,
        int $maxHeight,
        bool $preserveAlpha = true
    ): array {
        $fallback = ['binary' => $binary, 'ext' => $ext];
        if ($ext === 'svg' || $ext === 'gif' || !extension_loaded('gd') || !function_exists('imagecreatefromstring')) {
            return $fallback;
        }

        try {
            $src = @imagecreatefromstring($binary);
            if (!$src) {
                return $fallback;
            }

            $origW = imagesx($src);
            $origH = imagesy($src);
            if ($origW <= 0 || $origH <= 0) {
                imagedestroy($src);
                return $fallback;
            }

            $scale = min(1.0, $maxWidth / $origW, $maxHeight / $origH);
            $newW = max(1, (int) round($origW * $scale));
            $newH = max(1, (int) round($origH * $scale));

            $dst = imagecreatetruecolor($newW, $newH);
            if ($preserveAlpha) {
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
                imagefilledrectangle($dst, 0, 0, $newW, $newH, $transparent);
            } else {
                $bg = imagecolorallocate($dst, 13, 22, 38);
                imagefilledrectangle($dst, 0, 0, $newW, $newH, $bg);
            }

            imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);

            ob_start();
            if ($preserveAlpha) {
                // Konversi ke palette PNG 256 warna bila aman (sangat kecil untuk logo) atau PNG kompresi max
                imagepng($dst, null, 9);
                $outExt = 'png';
            } else {
                imagejpeg($dst, null, 78);
                $outExt = 'jpg';
            }
            $encoded = ob_get_clean();

            imagedestroy($dst);
            imagedestroy($src);

            if (is_string($encoded) && $encoded !== '' && strlen($encoded) < strlen($binary)) {
                return ['binary' => $encoded, 'ext' => $outExt];
            }
        } catch (\Throwable $e) {
            return $fallback;
        }

        return $fallback;
    }

    protected function minifyCss(string $css): string
    {
        $css = preg_replace('/\/\*.*?\*\//s', '', $css) ?? $css;
        $css = preg_replace('/\s+/', ' ', $css) ?? $css;
        $css = preg_replace('/\s*([{}:;,>+~])\s*/', '$1', $css) ?? $css;
        $css = str_replace(';}', '}', $css);
        return trim($css);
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
                'ghostBg' => '#f1f5f9',
                'ghostText' => '#1e293b',
                'alertBg' => '#fff1f2',
                'alertBorder' => '#fecdd3',
                'alertText' => '#be123c',
                'divider' => '#e2e8f0',
                'waColor' => '#059669',
                'okColor' => '#059669',
                'bannerBorder' => '#e2e8f0',
                'bannerBg' => '#0f172a',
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
                'ghostBg' => '#e2e8f0',
                'ghostText' => '#1e293b',
                'alertBg' => '#fff1f2',
                'alertBorder' => '#fecdd3',
                'alertText' => '#be123c',
                'divider' => '#e2e8f0',
                'waColor' => '#059669',
                'okColor' => '#059669',
                'bannerBorder' => '#cbd5e1',
                'bannerBg' => '#0f172a',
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
                'ghostBg' => '#064e3b',
                'ghostText' => '#ecfdf5',
                'alertBg' => 'rgba(244,63,94,0.18)',
                'alertBorder' => 'rgba(251,113,133,0.45)',
                'alertText' => '#ffe4e6',
                'divider' => 'rgba(52,211,153,0.2)',
                'waColor' => '#34d399',
                'okColor' => '#34d399',
                'bannerBorder' => 'rgba(52, 211, 153, 0.3)',
                'bannerBg' => '#022c22',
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
                'ghostBg' => '#f5f5f4',
                'ghostText' => '#292524',
                'alertBg' => '#fef2f2',
                'alertBorder' => '#fecaca',
                'alertText' => '#b91c1c',
                'divider' => '#e7e5e4',
                'waColor' => '#059669',
                'okColor' => '#059669',
                'bannerBorder' => '#fed7aa',
                'bannerBg' => '#1c1917',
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
                'ghostBg' => '#1e293b',
                'ghostText' => '#e2e8f0',
                'alertBg' => 'rgba(244,63,94,0.14)',
                'alertBorder' => 'rgba(244,63,94,0.35)',
                'alertText' => '#fecdd3',
                'divider' => '#1e293b',
                'waColor' => '#34d399',
                'okColor' => '#34d399',
                'bannerBorder' => '#334155',
                'bannerBg' => '#020617',
            ],
        };
    }

    protected function sharedBannerCss(string $borderColor, string $bgColor): string
    {
        return <<<CSS
.banner-slider {
  margin-top: 14px;
  position: relative;
  border-radius: 14px;
  overflow: hidden;
  border: 1px solid {$borderColor};
  background: {$bgColor};
}
.banner-slider.is-empty { display: none; }
.banner-track {
  display: flex;
  transition: transform 0.45s cubic-bezier(0.22, 1, 0.36, 1);
  will-change: transform;
}
.banner-slide {
  min-width: 100%;
  position: relative;
  aspect-ratio: 16 / 7;
  max-height: 210px;
  overflow: hidden;
  background: {$bgColor};
}
.banner-slide img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}
.banner-caption {
  position: absolute;
  left: 0; right: 0; bottom: 0;
  padding: 20px 12px 9px;
  background: linear-gradient(180deg, transparent 0%, rgba(7, 11, 20, 0.82) 100%);
  color: #ffffff;
  font-size: 11px;
  font-weight: 700;
  line-height: 1.3;
  letter-spacing: -0.01em;
}
.banner-nav {
  position: absolute;
  top: 50%;
  transform: translateY(-50%);
  width: 26px;
  height: 26px;
  border-radius: 999px;
  border: 1px solid rgba(255, 255, 255, 0.25);
  background: rgba(9, 15, 27, 0.55);
  color: #ffffff;
  font-size: 14px;
  line-height: 1;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 3;
}
.banner-nav:hover { background: rgba(9, 15, 27, 0.82); }
.banner-prev { left: 8px; }
.banner-next { right: 8px; }
.banner-dots {
  position: absolute;
  right: 10px;
  top: 9px;
  display: flex;
  align-items: center;
  gap: 5px;
  padding: 4px 7px;
  border-radius: 999px;
  background: rgba(9, 15, 27, 0.55);
  z-index: 3;
}
.banner-dot {
  width: 6px;
  height: 6px;
  border-radius: 999px;
  border: 0;
  padding: 0;
  background: rgba(255, 255, 255, 0.45);
  cursor: pointer;
  transition: width 0.2s ease, background 0.2s ease;
}
.banner-dot.active {
  width: 16px;
  background: #34d399;
}
.banner-badge {
  position: absolute;
  left: 9px;
  top: 9px;
  padding: 3px 8px;
  border-radius: 999px;
  background: rgba(9, 15, 27, 0.62);
  border: 1px solid rgba(255, 255, 255, 0.2);
  color: #f8fafc;
  font-size: 9px;
  font-weight: 700;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  z-index: 3;
}
CSS;
    }

    protected function sharedStyles(string $template = 'luminous_obsidian'): string
    {
        if ($this->isLuminousObsidian($template)) {
            return $this->luminousObsidianStyles();
        }

        $t = $this->getThemeTokens($template);
        $heroMargin = $t['heroBg'] !== 'transparent' ? 'margin-bottom: 16px;' : 'margin-bottom: 2px;';
        $bannerCss = $this->sharedBannerCss($t['bannerBorder'], $t['bannerBg']);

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
.btn-ghost { background: {$t['ghostBg']}; color: {$t['ghostText']}; margin-top: 8px; font-size: 12px; }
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
{$bannerCss}
CSS;
    }

    protected function luminousObsidianStyles(): string
    {
        $bannerCss = $this->sharedBannerCss('#e2e8f0', '#0d1626');

        return <<<CSS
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
.btn-emerald {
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
{$bannerCss}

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

    protected function renderBannerSliderHtml(array $bannerCfg, array $activeSlides, bool $useDataUri, bool $forPreview): string
    {
        $esc = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $slidesHtml = '';
        $dotsHtml = '';
        $count = 0;

        foreach ($activeSlides as $idx => $slide) {
            $src = $useDataUri ? ($slide['data_uri'] ?: $slide['live_url']) : ($slide['zip_path'] ?: $slide['live_url']);
            if (!$src) {
                continue;
            }
            $caption = $slide['title'] !== ''
                ? "<div class=\"banner-caption\">{$esc($slide['title'])}</div>"
                : '';
            $slidesHtml .= "<div class=\"banner-slide\"><img src=\"{$esc($src)}\" alt=\"{$esc($slide['title'] ?: 'Promo')}\" />{$caption}</div>";
            $activeCls = $count === 0 ? ' active' : '';
            $dotsHtml .= "<button type=\"button\" class=\"banner-dot{$activeCls}\" aria-label=\"Slide " . ($count + 1) . "\" onclick=\"bannerGo({$count})\"></button>";
            $count++;
        }

        // Di mode pratinjau tanpa banner terupload, tampilkan placeholder informatif agar admin tahu ruang bannernya
        if ($count === 0 && $forPreview && $bannerCfg['enabled']) {
            return <<<HTML
<div id="banner-slider" class="banner-slider">
  <span class="banner-badge">Ruang Iklan</span>
  <div id="banner-track" class="banner-track">
    <div class="banner-slide" style="display:flex;align-items:center;justify-content:center;padding:18px;text-align:center;background:linear-gradient(135deg,#0f172a 0%,#134e4a 55%,#0369a1 100%);color:#f8fafc;">
      <div>
        <div style="font-size:10px;font-weight:800;letter-spacing:0.14em;color:#5eead4;text-transform:uppercase;">RUANG BANNER SLIDE IKLAN PRODUK</div>
        <div style="font-size:14px;font-weight:800;margin-top:4px;">Upload Gambar Banner di Pengaturan</div>
        <div style="font-size:11px;color:#cbd5e1;margin-top:3px;">Slide berjalan otomatis &amp; bisa diganti kapan saja.</div>
      </div>
    </div>
  </div>
</div>
HTML;
        }

        $emptyCls = (!$bannerCfg['enabled'] || $count === 0) ? ' is-empty' : '';
        $navStyle = $count > 1 ? '' : ' style="display:none"';

        return <<<HTML
<div id="banner-slider" class="banner-slider{$emptyCls}">
  <span class="banner-badge">Promo</span>
  <div id="banner-track" class="banner-track">{$slidesHtml}</div>
  <button type="button" id="banner-prev" class="banner-nav banner-prev" aria-label="Slide sebelumnya" onclick="bannerStep(-1)"{$navStyle}>&lsaquo;</button>
  <button type="button" id="banner-next" class="banner-nav banner-next" aria-label="Slide berikutnya" onclick="bannerStep(1)"{$navStyle}>&rsaquo;</button>
  <div id="banner-dots" class="banner-dots"{$navStyle}>{$dotsHtml}</div>
</div>
HTML;
    }

    protected function buildBannerSliderScript(array $bannerCfg, string $liveFeedUrl, bool $forPreview): string
    {
        $intervalMs = (int) ($bannerCfg['interval_ms'] ?? 4000);
        $liveUrlJs = json_encode($liveFeedUrl, JSON_UNESCAPED_SLASHES);
        $liveSyncBlock = $forPreview
            ? ''
            : <<<JS
  (function loadLiveBanners() {
    var s = document.createElement('script');
    s.async = true;
    s.src = {$liveUrlJs} + '&t=' + Math.floor(Date.now() / 60000);
    s.onerror = function () {};
    (document.head || document.body).appendChild(s);
  })();
JS;

        return <<<JS
<script>
(function () {
  var slider = document.getElementById('banner-slider');
  var track = document.getElementById('banner-track');
  var dotsWrap = document.getElementById('banner-dots');
  var prevBtn = document.getElementById('banner-prev');
  var nextBtn = document.getElementById('banner-next');
  var idx = 0;
  var total = track ? track.children.length : 0;
  var intervalMs = {$intervalMs};
  var timer = null;
  var touchStartX = 0;

  function applyTransform() {
    if (!track || total <= 0) return;
    if (idx >= total) idx = 0;
    if (idx < 0) idx = total - 1;
    track.style.transform = 'translateX(-' + (idx * 100) + '%)';
    if (dotsWrap) {
      var dots = dotsWrap.children;
      for (var i = 0; i < dots.length; i++) {
        dots[i].className = i === idx ? 'banner-dot active' : 'banner-dot';
      }
    }
  }

  function stopAuto() {
    if (timer) { clearInterval(timer); timer = null; }
  }

  function startAuto() {
    stopAuto();
    if (total > 1) {
      timer = setInterval(function () {
        idx = (idx + 1) % total;
        applyTransform();
      }, Math.max(2000, intervalMs));
    }
  }

  window.bannerGo = function (n) {
    idx = n;
    applyTransform();
    startAuto();
  };

  window.bannerStep = function (delta) {
    if (total <= 1) return;
    idx = (idx + delta + total) % total;
    applyTransform();
    startAuto();
  };

  if (slider) {
    slider.addEventListener('mouseenter', stopAuto);
    slider.addEventListener('mouseleave', startAuto);
    slider.addEventListener('touchstart', function (e) {
      if (e.touches && e.touches[0]) touchStartX = e.touches[0].clientX;
      stopAuto();
    }, { passive: true });
    slider.addEventListener('touchend', function (e) {
      if (e.changedTouches && e.changedTouches[0]) {
        var dx = e.changedTouches[0].clientX - touchStartX;
        if (Math.abs(dx) > 36) window.bannerStep(dx < 0 ? 1 : -1);
      }
      startAuto();
    }, { passive: true });
  }

  function renderSlides(slides) {
    if (!slider || !track) return;
    track.innerHTML = '';
    if (dotsWrap) dotsWrap.innerHTML = '';
    for (var i = 0; i < slides.length; i++) {
      var item = slides[i];
      var slideEl = document.createElement('div');
      slideEl.className = 'banner-slide';
      var img = document.createElement('img');
      img.src = item.url;
      img.alt = item.title || 'Promo';
      slideEl.appendChild(img);
      if (item.title) {
        var cap = document.createElement('div');
        cap.className = 'banner-caption';
        cap.textContent = item.title;
        slideEl.appendChild(cap);
      }
      track.appendChild(slideEl);

      if (dotsWrap) {
        var dot = document.createElement('button');
        dot.type = 'button';
        dot.className = i === 0 ? 'banner-dot active' : 'banner-dot';
        dot.setAttribute('aria-label', 'Slide ' + (i + 1));
        (function (targetIdx) {
          dot.onclick = function () { window.bannerGo(targetIdx); };
        })(i);
        dotsWrap.appendChild(dot);
      }
    }
    total = slides.length;
    idx = 0;
    var showControls = total > 1 ? '' : 'none';
    if (prevBtn) prevBtn.style.display = showControls;
    if (nextBtn) nextBtn.style.display = showControls;
    if (dotsWrap) dotsWrap.style.display = showControls;
    slider.className = total > 0 ? 'banner-slider' : 'banner-slider is-empty';
    applyTransform();
    startAuto();
  }

  window.__apmHotspotBanners = function (payload) {
    if (!payload || !slider) return;
    if (payload.enabled === false) {
      stopAuto();
      slider.className = 'banner-slider is-empty';
      return;
    }
    if (payload.interval && payload.interval >= 2000) {
      intervalMs = payload.interval;
    }
    var incoming = Array.isArray(payload.slides) ? payload.slides : [];
    if (incoming.length === 0) {
      stopAuto();
      slider.className = 'banner-slider is-empty';
      return;
    }
    var loaded = [];
    var done = 0;
    for (var i = 0; i < incoming.length; i++) {
      (function (entry, order) {
        var probe = new Image();
        probe.onload = function () {
          loaded[order] = entry;
          done++;
          if (done === incoming.length) {
            var valid = loaded.filter(Boolean);
            if (valid.length > 0) renderSlides(valid);
          }
        };
        probe.onerror = function () {
          done++;
          if (done === incoming.length) {
            var valid = loaded.filter(Boolean);
            if (valid.length > 0) renderSlides(valid);
          }
        };
        probe.src = entry.url;
      })(incoming[i], i);
    }
  };

  startAuto();
{$liveSyncBlock}
})();
</script>
JS;
    }

    protected function buildLoginHtml(
        array $brand,
        bool $forPreview,
        string $template = 'luminous_obsidian',
        ?string $logoSrc = null,
        array $bannerCfg = ['enabled' => true, 'interval_ms' => 4000],
        array $activeSlides = [],
        string $liveFeedUrl = '',
        bool $useDataUri = false,
        ?string $styleTag = null
    ): string {
        $esc = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $styleHtml = $styleTag ?? ('<style>' . $this->minifyCss($this->sharedStyles($template)) . '</style>');

        $actionUrl = $forPreview ? '#' : '$(link-login-only)';
        $dstUrl = $forPreview ? '' : '$(link-orig)';
        $macVal = $forPreview ? 'AA:BB:CC:DD:EE:FF' : '$(mac)';
        $ipVal = $forPreview ? '10.10.10.25' : '$(ip)';
        $userVal = $forPreview ? '' : '$(username)';

        $errorBlock = $forPreview
            ? ''
            : "\$(if error)<div class=\"alert\">\$(error)</div>\$(endif)";

        $chapInit = $forPreview
            ? ''
            : "\$(if chap-id)\n<form name=\"sendin\" action=\"\$(link-login-only)\" method=\"post\" style=\"display:none\">\n  <input type=\"hidden\" name=\"username\" />\n  <input type=\"hidden\" name=\"password\" />\n  <input type=\"hidden\" name=\"dst\" value=\"\$(link-orig)\" />\n  <input type=\"hidden\" name=\"popup\" value=\"true\" />\n</form>\n<script src=\"md5.js\"></script>\n<script>\nfunction submitChap(u, p) {\n  if (!document.sendin || typeof routerMd5Hex !== 'function') return false;\n  document.sendin.username.value = u;\n  document.sendin.password.value = routerMd5Hex('\$(chap-id)' + p + '\$(chap-challenge)');\n  document.sendin.submit();\n  return true;\n}\n</script>\n\$(endif)";

        $trialBlock = $forPreview
            ? ''
            : "\$(if trial == 'yes')<a href=\"\$(link-login-only)?dst=\$(link-orig-esc)&username=T-\$(mac-esc)\" class=\"btn btn-ghost\">Coba Internet Gratis (Trial)</a>\$(endif)";

        $waLink = $brand['phone'] !== ''
            ? "<a class=\"wa-link\" href=\"https://wa.me/{$esc($brand['phone'])}\" target=\"_blank\" rel=\"noopener\">Bantuan CS WhatsApp</a>"
            : '<span>Hotspot 24 Jam</span>';

        $bannerHtml = $this->renderBannerSliderHtml($bannerCfg, $activeSlides, $useDataUri, $forPreview);
        $bannerJs = $this->buildBannerSliderScript($bannerCfg, $liveFeedUrl, $forPreview);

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
{$styleHtml}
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
          <li class="hl-row"><span>Akses Aman Terenkripsi</span><span class="hl-tag">CHAP</span></li>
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
          {$bannerHtml}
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
{$bannerJs}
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
{$styleHtml}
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
      {$bannerHtml}

      <div class="meta-bar">
        <span>MAC: {$esc($macVal)} &bull; IP: {$esc($ipVal)}</span>
        {$waLink}
      </div>
    </div>
  </div>
</div>
{$scriptJs}
{$bannerJs}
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
        bool $forPreview = false,
        string $template = 'luminous_obsidian',
        ?string $logoSrc = null,
        ?string $styleTag = null
    ): string {
        $esc = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $styleHtml = $styleTag ?? ('<style>' . $this->minifyCss($this->sharedStyles($template)) . '</style>');
        $metaRefresh = $forPreview ? '' : '<meta http-equiv="refresh" content="2; url=$(link-redirect)">';
        $userVal = $forPreview ? 'V-8K2M9A' : '$(username)';
        $redirectHref = $forPreview ? '#' : '$(link-redirect)';
        $statusHref = $forPreview ? '#' : '$(link-status)';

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
{$styleHtml}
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
        <a href="{$esc($redirectHref)}" class="btn btn-emerald">Mulai Browsing Sekarang &rarr;</a>
        <a href="{$esc($statusHref)}" class="btn btn-ghost">Lihat Status &amp; Sisa Waktu</a>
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
{$styleHtml}
</head>
<body>
<div class="page">
  <div class="wrap">
    <div class="card" style="text-align:center;">
      <div class="brand-badge" style="margin:0 auto 14px;">&#10003;</div>
      <h1 class="heading-main">Internet WiFi Terhubung!</h1>
      <p class="sub-muted">Halo <strong>{$esc($userVal)}</strong>, Anda akan dialihkan otomatis dalam beberapa detik.</p>
      <a href="{$esc($redirectHref)}" class="btn btn-primary">Mulai Browsing Sekarang &rarr;</a>
      <a href="{$esc($statusHref)}" class="btn btn-ghost">Lihat Status &amp; Sisa Waktu</a>
    </div>
  </div>
</div>
</body>
</html>
HTML;
    }

    protected function buildStatusHtml(
        array $brand,
        bool $forPreview = false,
        string $template = 'luminous_obsidian',
        ?string $logoSrc = null,
        ?string $styleTag = null
    ): string {
        $esc = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $styleHtml = $styleTag ?? ('<style>' . $this->minifyCss($this->sharedStyles($template)) . '</style>');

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
{$styleHtml}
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
{$styleHtml}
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
    </div>
  </div>
</div>
</body>
</html>
HTML;
    }

    protected function buildLogoutHtml(
        array $brand,
        bool $forPreview = false,
        string $template = 'luminous_obsidian',
        ?string $logoSrc = null,
        ?string $styleTag = null
    ): string {
        $esc = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $styleHtml = $styleTag ?? ('<style>' . $this->minifyCss($this->sharedStyles($template)) . '</style>');
        $userVal = $forPreview ? 'V-8K2M9A' : '$(username)';
        $uptimeVal = $forPreview ? '01:24:10' : '$(uptime)';
        $trafficVal = $forPreview ? '48.2 MiB / 412.6 MiB' : '$(bytes-in-nice) / $(bytes-out-nice)';
        $loginHref = $forPreview ? '#' : '$(link-login)';

        if ($this->isLuminousObsidian($template)) {
            $brandMark = $this->renderBrandMarkHtml($brand, $logoSrc, true);

            return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Logout - {$esc($brand['name'])}</title>
{$styleHtml}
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
{$styleHtml}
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
        ?string $logoSrc = null,
        ?string $styleTag = null
    ): string {
        $esc = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $styleHtml = $styleTag ?? ('<style>' . $this->minifyCss($this->sharedStyles($template)) . '</style>');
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
{$styleHtml}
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
{$styleHtml}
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

    protected function buildUploadGuide(string $brandName, string $origin, ?string $logoFilename = null, int $bannerCount = 0): string
    {
        $host = parse_url($origin, PHP_URL_HOST) ?: 'vizbill.viruzs.net';
        $fileList = 'login.html, alogin.html, status.html, logout.html, error.html, redirect.html, rlogin.html, style.css, md5.js';
        if ($logoFilename) {
            $fileList .= ', ' . $logoFilename;
        }
        if ($bannerCount > 0) {
            $fileList .= ', folder banners/ (' . $bannerCount . ' gambar cadangan offline)';
        }

        return <<<TXT
PANDUAN PEMASANGAN LOGIN PAGE MIKROTIK HOTSPOT STANDALONE ({$brandName})
===========================================================================

1. UPLOAD TEMPLATE KE MIKROTIK (WINBOX / FTP)
   - Ekstrak file ZIP ini hingga terdapat folder bernama "hotspot".
   - Buka Winbox -> menu Files.
   - Drag & drop folder "hotspot" ({$fileList}) ke MikroTik
     (atau ke flash/hotspot/ pada router yang memakai partisi flash).
   - Buka IP -> Hotspot -> Server Profiles -> profil aktif Anda, pastikan kolom "HTML Directory"
     berisi "hotspot" (atau "flash/hotspot").

2. AKTIFKAN HTTP CHAP & RADIUS
   - Pada Winbox -> IP -> Hotspot -> Server Profiles -> tab Login:
     Centang "HTTP CHAP" (dan boleh juga "HTTP PAP").
   - Pada tab RADIUS: Pastikan "Use RADIUS" tercentang.

3. AKTIFKAN GANTI BANNER IKLAN OTOMATIS DARI PENGATURAN (1 BARIS WALLED GARDEN)
   Agar setiap kali Anda menambah, mengganti, atau menghapus gambar banner iklan di menu
   Pengaturan -> Template Login Hotspot langsung tampil otomatis di MikroTik TANPA upload ulang ZIP,
   jalankan 1 perintah berikut di New Terminal Winbox:

   /ip hotspot walled-garden
   add dst-host={$host} comment="Banner Iklan Hotspot"

   Catatan: Meskipun belum memasang Walled Garden di atas, logo dan banner yang ada saat ZIP diunduh
   sudah dibundel offline di dalam folder hotspot/ sehingga tetap tampil lancar tanpa error.

4. SELESAI!
   - Template ini berdiri sendiri (standalone) khusus login Voucher & Member + Banner Iklan Berjalan,
     tanpa tombol pembelian voucher online.
   - Mode Voucher mendukung kode huruf besar maupun huruf kecil.
   - Mode Member dilengkapi tombol tampil/sembunyikan password.
TXT;
    }
}
