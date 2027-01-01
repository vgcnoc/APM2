<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

class MikrotikHotspotTemplateService
{
    public const VALID_TEMPLATES = [
        'luminous_obsidian',
        'carbon_gold',
        'nordic_slate',
        'jade_monolith',
        'titanium_noir',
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
     * Ambil banner aktif beserta payload offline terkompresi & live URL.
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
     * Standalone: Voucher & Member + Auto-Slide Banner Iklan Produk, ultra-ringan via style.css terpisah.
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
        $minifiedCss = $this->minifyCss($this->buildThemeStyles($resolvedTemplate));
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

    /**
     * 5 Tema Eksekutif Unik & Ultra-Ringan (semua menggunakan sistem arsitektur modern).
     */
    protected function getExecutiveThemeConfig(string $template): array
    {
        return match ($template) {
            'carbon_gold' => [
                'bodyBg' => '#09090b',
                'pageBg' => 'radial-gradient(circle at 18% 12%, rgba(212,162,76,0.16), transparent 44%), radial-gradient(circle at 86% 88%, rgba(245,158,11,0.1), transparent 46%), linear-gradient(155deg, #0b0b0e 0%, #09090b 60%, #111114 100%)',
                'pageBgSize' => '100% 100%',
                'shellBg' => 'rgba(20, 20, 24, 0.92)',
                'shellBorder' => 'rgba(212, 162, 76, 0.24)',
                'shellShadow' => '0 28px 70px rgba(0,0,0,0.65), 0 0 0 1px rgba(212,162,76,0.12)',
                'topRim' => 'linear-gradient(90deg, transparent, rgba(229,184,105,0.75), transparent)',
                'wingDarkBg' => 'radial-gradient(circle at 90% 8%, rgba(212,162,76,0.22), transparent 56%), linear-gradient(160deg, #141418 0%, #0c0c0f 100%)',
                'wingDarkBorder' => '1px solid rgba(212,162,76,0.16)',
                'wingLightBg' => '#111115',
                'wingLightBorder' => '1px solid rgba(255,255,255,0.06)',
                'logoBoxBg' => 'transparent',
                'logoBoxPad' => '0',
                'pillBg' => 'rgba(212,162,76,0.14)',
                'pillBorder' => 'rgba(229,184,105,0.34)',
                'pillText' => '#f3d08b',
                'dotColor' => '#e5b869',
                'kickerColor' => '#e5b869',
                'heroAccent' => 'linear-gradient(95deg, #fef0c7 0%, #e5b869 55%, #c9923b 100%)',
                'heroTitle' => '#fafafa',
                'heroSub' => '#a1a1aa',
                'hlBg' => 'rgba(255,255,255,0.03)',
                'hlBorder' => 'rgba(212,162,76,0.16)',
                'hlText' => '#e4e4e7',
                'hlTagBg' => 'rgba(212,162,76,0.12)',
                'hlTagColor' => '#f3d08b',
                'dockEyebrow' => '#e5b869',
                'dockTitle' => '#fafafa',
                'dockSub' => '#a1a1aa',
                'shieldBg' => 'rgba(212,162,76,0.12)',
                'shieldBorder' => 'rgba(229,184,105,0.3)',
                'shieldText' => '#f3d08b',
                'tabsBg' => '#09090b',
                'tabsBorder' => 'rgba(255,255,255,0.08)',
                'tabText' => '#a1a1aa',
                'tabActiveBg' => 'linear-gradient(135deg, #d4a24c 0%, #b8832c 100%)',
                'tabActiveText' => '#09090b',
                'labelColor' => '#d4d4d8',
                'inputBg' => '#09090b',
                'inputBorder' => '#27272a',
                'inputText' => '#fafafa',
                'inputFocusBg' => '#0e0e12',
                'focusBorder' => '#e5b869',
                'focusRing' => 'rgba(229,184,105,0.18)',
                'btnPrimaryBg' => 'linear-gradient(135deg, #e5b869 0%, #c69138 100%)',
                'btnPrimaryText' => '#09090b',
                'btnPrimaryShadow' => '0 10px 24px rgba(212,162,76,0.25)',
                'btnGhostBg' => '#1c1c21',
                'btnGhostText' => '#e4e4e7',
                'btnGhostBorder' => '#2e2e36',
                'alertBg' => 'rgba(244,63,94,0.14)',
                'alertBorder' => 'rgba(251,113,133,0.35)',
                'alertText' => '#fecdd3',
                'metaBorder' => 'rgba(255,255,255,0.08)',
                'metaText' => '#71717a',
                'waBg' => 'rgba(212,162,76,0.12)',
                'waBorder' => 'rgba(229,184,105,0.32)',
                'waText' => '#f3d08b',
                'statBg' => '#09090b',
                'statBorder' => '#27272a',
                'statLabel' => '#a1a1aa',
                'statVal' => '#fafafa',
                'statOk' => '#e5b869',
                'bannerBorder' => 'rgba(212,162,76,0.24)',
                'bannerBg' => '#09090b',
                'dotActive' => '#e5b869',
                'footColor' => '#71717a',
                'footStrong' => '#e4e4e7',
                'kickerText' => 'EXECUTIVE WIRELESS ACCESS',
                'heroLine1' => 'Koneksi eksklusif.',
                'heroLine2' => 'Performa tanpa kompromi.',
                'dockEyebrowText' => 'VIP ACCESS DOCK',
                'extraCss' => '.wing-dark{position:relative}.wing-dark:before{content:"";position:absolute;top:0;left:20px;right:20px;height:1px;background:linear-gradient(90deg,transparent,rgba(229,184,105,.7),transparent)}',
            ],
            'nordic_slate' => [
                'bodyBg' => '#f1f4f8',
                'pageBg' => 'linear-gradient(rgba(15,23,42,0.04) 1px, transparent 1px), linear-gradient(90deg, rgba(15,23,42,0.04) 1px, transparent 1px), linear-gradient(180deg, #f8fafc 0%, #eef2f7 100%)',
                'pageBgSize' => '32px 32px, 32px 32px, 100% 100%',
                'shellBg' => '#ffffff',
                'shellBorder' => '#dce3ec',
                'shellShadow' => '0 22px 54px rgba(15,23,42,0.08), 0 2px 8px rgba(15,23,42,0.04)',
                'topRim' => 'linear-gradient(90deg, #0284c7, #38bdf8, #0f172a)',
                'wingDarkBg' => 'linear-gradient(160deg, #f8fafc 0%, #edf2f8 100%)',
                'wingDarkBorder' => '1px solid #dce3ec',
                'wingLightBg' => '#ffffff',
                'wingLightBorder' => '1px solid transparent',
                'logoBoxBg' => '#0f172a',
                'logoBoxPad' => '7px 12px',
                'pillBg' => '#e0f2fe',
                'pillBorder' => '#bae6fd',
                'pillText' => '#0369a1',
                'dotColor' => '#0284c7',
                'kickerColor' => '#0284c7',
                'heroAccent' => 'linear-gradient(95deg, #0284c7 0%, #2563eb 100%)',
                'heroTitle' => '#0f172a',
                'heroSub' => '#475569',
                'hlBg' => '#ffffff',
                'hlBorder' => '#dce3ec',
                'hlText' => '#1e293b',
                'hlTagBg' => '#f1f5f9',
                'hlTagColor' => '#0284c7',
                'dockEyebrow' => '#0284c7',
                'dockTitle' => '#0f172a',
                'dockSub' => '#64748b',
                'shieldBg' => '#f0f9ff',
                'shieldBorder' => '#bae6fd',
                'shieldText' => '#0369a1',
                'tabsBg' => '#f1f5f9',
                'tabsBorder' => '#e2e8f0',
                'tabText' => '#475569',
                'tabActiveBg' => '#0284c7',
                'tabActiveText' => '#ffffff',
                'labelColor' => '#334155',
                'inputBg' => '#f8fafc',
                'inputBorder' => '#cbd5e1',
                'inputText' => '#0f172a',
                'inputFocusBg' => '#ffffff',
                'focusBorder' => '#0284c7',
                'focusRing' => 'rgba(2,132,199,0.16)',
                'btnPrimaryBg' => 'linear-gradient(135deg, #0284c7 0%, #0369a1 100%)',
                'btnPrimaryText' => '#ffffff',
                'btnPrimaryShadow' => '0 8px 20px rgba(2,132,199,0.22)',
                'btnGhostBg' => '#f1f5f9',
                'btnGhostText' => '#334155',
                'btnGhostBorder' => '#e2e8f0',
                'alertBg' => '#fff1f2',
                'alertBorder' => '#fecdd3',
                'alertText' => '#be123c',
                'metaBorder' => '#e2e8f0',
                'metaText' => '#64748b',
                'waBg' => '#f0f9ff',
                'waBorder' => '#bae6fd',
                'waText' => '#0369a1',
                'statBg' => '#f8fafc',
                'statBorder' => '#e2e8f0',
                'statLabel' => '#64748b',
                'statVal' => '#0f172a',
                'statOk' => '#0284c7',
                'bannerBorder' => '#dce3ec',
                'bannerBg' => '#0f172a',
                'dotActive' => '#38bdf8',
                'footColor' => '#64748b',
                'footStrong' => '#0f172a',
                'kickerText' => 'NORDIC PRECISION WIFI',
                'heroLine1' => 'Simpel, cepat,',
                'heroLine2' => 'terhubung seketika.',
                'dockEyebrowText' => 'AKSES HOTSPOT',
                'extraCss' => '.brand-id{background:#0f172a;padding:7px 12px;border-radius:11px}.brand-logo{max-height:24px}.wing-dark{border-left:3px solid #0284c7}',
            ],
            'jade_monolith' => [
                'bodyBg' => '#041210',
                'pageBg' => 'radial-gradient(circle at 15% 12%, rgba(16,185,129,0.24), transparent 46%), radial-gradient(circle at 88% 86%, rgba(6,182,212,0.16), transparent 46%), linear-gradient(rgba(52,211,153,0.045) 1px, transparent 1px), linear-gradient(90deg, rgba(52,211,153,0.045) 1px, transparent 1px), #041210',
                'pageBgSize' => '100% 100%, 100% 100%, 34px 34px, 34px 34px, 100% 100%',
                'shellBg' => 'rgba(7, 25, 22, 0.92)',
                'shellBorder' => 'rgba(52, 211, 153, 0.24)',
                'shellShadow' => '0 28px 70px rgba(0,0,0,0.6), 0 0 0 1px rgba(16,185,129,0.12)',
                'topRim' => 'linear-gradient(90deg, transparent, #34d399, #22d3ee, transparent)',
                'wingDarkBg' => 'radial-gradient(circle at 95% 5%, rgba(16,185,129,0.28), transparent 58%), linear-gradient(155deg, #07221d 0%, #041512 100%)',
                'wingDarkBorder' => '1px solid rgba(52,211,153,0.18)',
                'wingLightBg' => '#071b18',
                'wingLightBorder' => '1px solid rgba(52,211,153,0.12)',
                'logoBoxBg' => 'transparent',
                'logoBoxPad' => '0',
                'pillBg' => 'rgba(16,185,129,0.18)',
                'pillBorder' => 'rgba(52,211,153,0.36)',
                'pillText' => '#6ee7b7',
                'dotColor' => '#34d399',
                'kickerColor' => '#34d399',
                'heroAccent' => 'linear-gradient(95deg, #a7f3d0 0%, #34d399 55%, #22d3ee 100%)',
                'heroTitle' => '#ecfdf5',
                'heroSub' => '#94b8b0',
                'hlBg' => 'rgba(16,185,129,0.06)',
                'hlBorder' => 'rgba(52,211,153,0.16)',
                'hlText' => '#d1fae5',
                'hlTagBg' => 'rgba(4,18,16,0.75)',
                'hlTagColor' => '#34d399',
                'dockEyebrow' => '#34d399',
                'dockTitle' => '#f0fdf4',
                'dockSub' => '#8fb3ab',
                'shieldBg' => 'rgba(16,185,129,0.14)',
                'shieldBorder' => 'rgba(52,211,153,0.3)',
                'shieldText' => '#6ee7b7',
                'tabsBg' => '#041210',
                'tabsBorder' => 'rgba(52,211,153,0.18)',
                'tabText' => '#8fb3ab',
                'tabActiveBg' => 'linear-gradient(135deg, #10b981 0%, #0d9488 100%)',
                'tabActiveText' => '#031512',
                'labelColor' => '#a7f3d0',
                'inputBg' => '#041210',
                'inputBorder' => '#113a33',
                'inputText' => '#ecfdf5',
                'inputFocusBg' => '#051815',
                'focusBorder' => '#34d399',
                'focusRing' => 'rgba(52,211,153,0.2)',
                'btnPrimaryBg' => 'linear-gradient(135deg, #10b981 0%, #06b6d4 100%)',
                'btnPrimaryText' => '#031512',
                'btnPrimaryShadow' => '0 10px 24px rgba(16,185,129,0.28)',
                'btnGhostBg' => '#0b2a25',
                'btnGhostText' => '#d1fae5',
                'btnGhostBorder' => '#14473e',
                'alertBg' => 'rgba(244,63,94,0.16)',
                'alertBorder' => 'rgba(251,113,133,0.4)',
                'alertText' => '#ffe4e6',
                'metaBorder' => 'rgba(52,211,153,0.14)',
                'metaText' => '#6c928a',
                'waBg' => 'rgba(16,185,129,0.14)',
                'waBorder' => 'rgba(52,211,153,0.32)',
                'waText' => '#6ee7b7',
                'statBg' => '#041210',
                'statBorder' => '#113a33',
                'statLabel' => '#8fb3ab',
                'statVal' => '#ecfdf5',
                'statOk' => '#34d399',
                'bannerBorder' => 'rgba(52,211,153,0.25)',
                'bannerBg' => '#041210',
                'dotActive' => '#34d399',
                'footColor' => '#6c928a',
                'footStrong' => '#a7f3d0',
                'kickerText' => 'FIBER OPTIC HOTSPOT NODE',
                'heroLine1' => 'Sinyal optik cepat.',
                'heroLine2' => 'Stabil setiap saat.',
                'dockEyebrowText' => 'NODE ACCESS',
                'extraCss' => '.shell{border-top:2px solid #34d399}',
            ],
            'titanium_noir' => [
                'bodyBg' => '#e8eaef',
                'pageBg' => 'radial-gradient(circle at 15% 15%, rgba(99,102,241,0.16), transparent 45%), radial-gradient(circle at 85% 85%, rgba(15,23,42,0.12), transparent 45%), linear-gradient(145deg, #f3f4f6 0%, #e5e7eb 100%)',
                'pageBgSize' => '100% 100%',
                'shellBg' => '#181a20',
                'shellBorder' => 'rgba(255,255,255,0.12)',
                'shellShadow' => '0 28px 70px rgba(15,23,42,0.22), 0 6px 20px rgba(15,23,42,0.1)',
                'topRim' => 'linear-gradient(90deg, transparent, rgba(129,140,248,0.7), transparent)',
                'wingDarkBg' => 'radial-gradient(circle at 88% 12%, rgba(99,102,241,0.26), transparent 55%), linear-gradient(160deg, #1f222a 0%, #14161b 100%)',
                'wingDarkBorder' => '1px solid rgba(255,255,255,0.07)',
                'wingLightBg' => '#fcfcfb',
                'wingLightBorder' => '1px solid rgba(15,23,42,0.06)',
                'logoBoxBg' => 'transparent',
                'logoBoxPad' => '0',
                'pillBg' => 'rgba(129,140,248,0.16)',
                'pillBorder' => 'rgba(165,180,252,0.34)',
                'pillText' => '#c7d2fe',
                'dotColor' => '#818cf8',
                'kickerColor' => '#a5b4fc',
                'heroAccent' => 'linear-gradient(95deg, #e0e7ff 0%, #a5b4fc 55%, #818cf8 100%)',
                'heroTitle' => '#ffffff',
                'heroSub' => '#9ca3af',
                'hlBg' => 'rgba(255,255,255,0.04)',
                'hlBorder' => 'rgba(255,255,255,0.09)',
                'hlText' => '#e5e7eb',
                'hlTagBg' => 'rgba(99,102,241,0.18)',
                'hlTagColor' => '#c7d2fe',
                'dockEyebrow' => '#4f46e5',
                'dockTitle' => '#111827',
                'dockSub' => '#6b7280',
                'shieldBg' => '#eef2ff',
                'shieldBorder' => '#c7d2fe',
                'shieldText' => '#4338ca',
                'tabsBg' => '#f3f4f6',
                'tabsBorder' => '#e5e7eb',
                'tabText' => '#4b5563',
                'tabActiveBg' => '#181a20',
                'tabActiveText' => '#ffffff',
                'labelColor' => '#374151',
                'inputBg' => '#f9fafb',
                'inputBorder' => '#d1d5db',
                'inputText' => '#111827',
                'inputFocusBg' => '#ffffff',
                'focusBorder' => '#4f46e5',
                'focusRing' => 'rgba(79,70,229,0.15)',
                'btnPrimaryBg' => 'linear-gradient(135deg, #4f46e5 0%, #3730a3 100%)',
                'btnPrimaryText' => '#ffffff',
                'btnPrimaryShadow' => '0 9px 22px rgba(79,70,229,0.28)',
                'btnGhostBg' => '#f3f4f6',
                'btnGhostText' => '#374151',
                'btnGhostBorder' => '#e5e7eb',
                'alertBg' => '#fff1f2',
                'alertBorder' => '#fecdd3',
                'alertText' => '#be123c',
                'metaBorder' => '#e5e7eb',
                'metaText' => '#6b7280',
                'waBg' => '#eef2ff',
                'waBorder' => '#c7d2fe',
                'waText' => '#4338ca',
                'statBg' => '#f9fafb',
                'statBorder' => '#e5e7eb',
                'statLabel' => '#6b7280',
                'statVal' => '#111827',
                'statOk' => '#4f46e5',
                'bannerBorder' => '#e5e7eb',
                'bannerBg' => '#181a20',
                'dotActive' => '#818cf8',
                'footColor' => '#4b5563',
                'footStrong' => '#111827',
                'kickerText' => 'TITANIUM ACCESS PASS',
                'heroLine1' => 'Akses cerdas.',
                'heroLine2' => 'Pengalaman premium.',
                'dockEyebrowText' => 'BOARDING LOGIN',
                'extraCss' => '.wing-light{border-top:2px dashed rgba(99,102,241,.25)}@media(min-width:820px){.shell.shell-wide .wing-light{border-top:1px solid rgba(15,23,42,.06);border-left:2px dashed rgba(99,102,241,.25)}}',
            ],
            default => [ // luminous_obsidian
                'bodyBg' => '#eef3f9',
                'pageBg' => 'radial-gradient(circle at 12% 10%, rgba(56,189,248,0.2), transparent 45%), radial-gradient(circle at 88% 90%, rgba(16,185,129,0.16), transparent 45%), radial-gradient(rgba(15,23,42,0.065) 1px, transparent 1px), linear-gradient(145deg, #f6f9fd 0%, #edf3fa 52%, #e8f1f8 100%)',
                'pageBgSize' => '100% 100%, 100% 100%, 24px 24px, 100% 100%',
                'shellBg' => 'rgba(255, 255, 255, 0.92)',
                'shellBorder' => '#ffffff',
                'shellShadow' => '0 24px 60px rgba(15,23,42,0.11), 0 4px 16px rgba(15,23,42,0.05), 0 0 0 1px rgba(15,23,42,0.05)',
                'topRim' => 'linear-gradient(90deg, transparent, rgba(56,189,248,0.4), rgba(52,211,153,0.4), transparent)',
                'wingDarkBg' => 'radial-gradient(circle at 92% 6%, rgba(20,184,166,0.28), rgba(56,189,248,0.1) 42%, transparent 66%), linear-gradient(155deg, #0d1626 0%, #090f1b 55%, #070b14 100%)',
                'wingDarkBorder' => '1px solid rgba(255,255,255,0.06)',
                'wingLightBg' => '#ffffff',
                'wingLightBorder' => '1px solid transparent',
                'logoBoxBg' => 'transparent',
                'logoBoxPad' => '0',
                'pillBg' => 'rgba(16,185,129,0.15)',
                'pillBorder' => 'rgba(52,211,153,0.3)',
                'pillText' => '#6ee7b7',
                'dotColor' => '#34d399',
                'kickerColor' => '#5eead4',
                'heroAccent' => 'linear-gradient(95deg, #a5f3fc 0%, #5eead4 55%, #34d399 100%)',
                'heroTitle' => '#ffffff',
                'heroSub' => '#94a3b8',
                'hlBg' => 'rgba(255,255,255,0.04)',
                'hlBorder' => 'rgba(148,163,184,0.14)',
                'hlText' => '#e2e8f0',
                'hlTagBg' => 'rgba(15,23,42,0.7)',
                'hlTagColor' => '#5eead4',
                'dockEyebrow' => '#0d9488',
                'dockTitle' => '#0f172a',
                'dockSub' => '#64748b',
                'shieldBg' => '#ecfdf5',
                'shieldBorder' => '#a7f3d0',
                'shieldText' => '#047857',
                'tabsBg' => '#f1f5f9',
                'tabsBorder' => 'rgba(15,23,42,0.06)',
                'tabText' => '#475569',
                'tabActiveBg' => '#0f172a',
                'tabActiveText' => '#ffffff',
                'labelColor' => '#334155',
                'inputBg' => '#f8fafc',
                'inputBorder' => '#cbd5e1',
                'inputText' => '#0f172a',
                'inputFocusBg' => '#ffffff',
                'focusBorder' => '#0ea5e9',
                'focusRing' => 'rgba(14,165,233,0.15)',
                'btnPrimaryBg' => 'linear-gradient(135deg, #0f172a 0%, #1e293b 100%)',
                'btnPrimaryText' => '#ffffff',
                'btnPrimaryShadow' => '0 8px 20px rgba(15,23,42,0.18)',
                'btnGhostBg' => '#f1f5f9',
                'btnGhostText' => '#334155',
                'btnGhostBorder' => '#e2e8f0',
                'alertBg' => '#fff1f2',
                'alertBorder' => '#fecdd3',
                'alertText' => '#be123c',
                'metaBorder' => '#e2e8f0',
                'metaText' => '#64748b',
                'waBg' => '#ecfdf5',
                'waBorder' => '#a7f3d0',
                'waText' => '#047857',
                'statBg' => '#f8fafc',
                'statBorder' => '#e2e8f0',
                'statLabel' => '#64748b',
                'statVal' => '#0f172a',
                'statOk' => '#059669',
                'bannerBorder' => '#e2e8f0',
                'bannerBg' => '#0d1626',
                'dotActive' => '#34d399',
                'footColor' => '#64748b',
                'footStrong' => '#0f172a',
                'kickerText' => 'HOTSPOT WIFI TERPADU',
                'heroLine1' => 'Akses lebih mudah.',
                'heroLine2' => 'Koneksi lebih stabil.',
                'dockEyebrowText' => 'PORTAL HOTSPOT',
                'extraCss' => '',
            ],
        };
    }

    protected function buildThemeStyles(string $template): string
    {
        $t = $this->getExecutiveThemeConfig($template);

        return <<<CSS
* { box-sizing: border-box; margin: 0; padding: 0; }
html, body {
  min-height: 100%;
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
  background: {$t['bodyBg']};
  color: {$t['dockTitle']};
  line-height: 1.45;
  -webkit-font-smoothing: antialiased;
}
.page {
  min-height: 100vh;
  background: {$t['pageBg']};
  background-size: {$t['pageBgSize']};
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 16px 12px 24px;
}
.shell {
  position: relative;
  width: 100%;
  max-width: 460px;
  padding: 8px;
  border-radius: 26px;
  background: {$t['shellBg']};
  border: 1px solid {$t['shellBorder']};
  box-shadow: {$t['shellShadow']};
  overflow: hidden;
}
.shell:before {
  content: "";
  position: absolute;
  top: 0; left: 24px; right: 24px;
  height: 1.5px;
  background: {$t['topRim']};
  pointer-events: none;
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
  background: {$t['wingDarkBg']};
  border: {$t['wingDarkBorder']};
  color: {$t['heroTitle']};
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
  display: inline-flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
}
.brand-logo {
  max-height: 32px;
  max-width: 165px;
  width: auto;
  object-fit: contain;
  display: block;
  filter: brightness(0) invert(1);
}
.brand-fallback-icon {
  width: 32px;
  height: 32px;
  border-radius: 9px;
  background: {$t['btnPrimaryBg']};
  display: flex;
  align-items: center;
  justify-content: center;
  color: {$t['btnPrimaryText']};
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
  background: {$t['pillBg']};
  border: 1px solid {$t['pillBorder']};
  color: {$t['pillText']};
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
  background: {$t['dotColor']};
  box-shadow: 0 0 8px {$t['dotColor']};
}
.hero-kicker {
  display: inline-block;
  font-size: 9px;
  font-weight: 800;
  letter-spacing: 0.16em;
  color: {$t['kickerColor']};
  text-transform: uppercase;
}
.hero-title {
  margin: 6px 0 6px;
  font-size: 22px;
  font-weight: 800;
  line-height: 1.18;
  letter-spacing: -0.03em;
  color: {$t['heroTitle']};
}
.hero-accent {
  background: {$t['heroAccent']};
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
}
.hero-sub {
  font-size: 11.5px;
  line-height: 1.55;
  color: {$t['heroSub']};
}
.hl-list {
  display: none;
  list-style: none;
  padding: 5px 11px;
  border-radius: 13px;
  background: {$t['hlBg']};
  border: 1px solid {$t['hlBorder']};
}
.hl-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 7px 0;
  border-bottom: 1px solid {$t['hlBorder']};
  font-size: 11px;
  color: {$t['hlText']};
}
.hl-row:last-child { border-bottom: 0; }
.hl-tag {
  font-size: 9.5px;
  font-weight: 700;
  color: {$t['hlTagColor']};
  background: {$t['hlTagBg']};
  border: 1px solid {$t['hlBorder']};
  padding: 2px 7px;
  border-radius: 6px;
}

.wing-light {
  border-radius: 19px;
  padding: 18px 18px 16px;
  background: {$t['wingLightBg']};
  border: {$t['wingLightBorder']};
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
  color: {$t['dockEyebrow']};
  text-transform: uppercase;
}
.dock-title {
  margin: 3px 0 2px;
  font-size: 20px;
  font-weight: 800;
  letter-spacing: -0.03em;
  color: {$t['dockTitle']};
}
.dock-sub {
  font-size: 11.5px;
  color: {$t['dockSub']};
}
.shield-pill {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 4px 9px;
  border-radius: 999px;
  background: {$t['shieldBg']};
  border: 1px solid {$t['shieldBorder']};
  color: {$t['shieldText']};
  font-size: 10px;
  font-weight: 700;
  white-space: nowrap;
  flex-shrink: 0;
}
.alert {
  background: {$t['alertBg']};
  border: 1px solid {$t['alertBorder']};
  color: {$t['alertText']};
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
  background: {$t['tabsBg']};
  border: 1px solid {$t['tabsBorder']};
  margin-bottom: 13px;
}
.tab-btn {
  border: 0;
  background: transparent;
  color: {$t['tabText']};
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
  background: {$t['tabActiveBg']};
  color: {$t['tabActiveText']};
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.16);
}
.field { margin-bottom: 11px; }
.label {
  display: block;
  font-size: 11px;
  font-weight: 700;
  color: {$t['labelColor']};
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
  color: {$t['dockSub']};
  width: 34px;
  height: 34px;
  border-radius: 8px;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
}
.pass-toggle:hover { opacity: 0.8; }
.input {
  width: 100%;
  background: {$t['inputBg']};
  color: {$t['inputText']};
  border: 1px solid {$t['inputBorder']};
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
  background: {$t['inputFocusBg']};
  border-color: {$t['focusBorder']};
  box-shadow: 0 0 0 3px {$t['focusRing']};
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
  background: {$t['btnPrimaryBg']};
  color: {$t['btnPrimaryText']};
  box-shadow: {$t['btnPrimaryShadow']};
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
  background: {$t['btnGhostBg']};
  color: {$t['btnGhostText']};
  margin-top: 8px;
  font-size: 12px;
  border: 1px solid {$t['btnGhostBorder']};
}
.meta-bar {
  margin-top: 13px;
  padding-top: 11px;
  border-top: 1px solid {$t['metaBorder']};
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 8px;
  font-size: 10.5px;
  color: {$t['metaText']};
  flex-wrap: wrap;
}
.wa-link {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  color: {$t['waText']};
  background: {$t['waBg']};
  border: 1px solid {$t['waBorder']};
  padding: 4px 9px;
  border-radius: 8px;
  text-decoration: none;
  font-weight: 700;
  font-size: 10.5px;
}
.stat-list {
  background: {$t['statBg']};
  border: 1px solid {$t['statBorder']};
  border-radius: 13px;
  padding: 4px 13px;
  margin-bottom: 14px;
}
.stat-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 8px 0;
  border-bottom: 1px solid {$t['statBorder']};
  font-size: 12px;
  gap: 10px;
}
.stat-row:last-child { border-bottom: 0; }
.stat-row span:first-child { color: {$t['statLabel']}; }
.stat-row span:last-child { font-weight: 700; color: {$t['statVal']}; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; text-align: right; }
.stat-ok { color: {$t['statOk']} !important; }
.success-icon {
  width: 48px;
  height: 48px;
  border-radius: 14px;
  background: {$t['shieldBg']};
  border: 1px solid {$t['shieldBorder']};
  color: {$t['shieldText']};
  display: flex;
  align-items: center;
  justify-content: center;
  margin: 0 auto 12px;
}
.foot-copy {
  margin-top: 12px;
  font-size: 10.5px;
  color: {$t['footColor']};
  text-align: center;
}
.foot-copy strong { color: {$t['footStrong']}; }
.hidden { display: none; }

.banner-slider {
  margin-top: 14px;
  position: relative;
  border-radius: 14px;
  overflow: hidden;
  border: 1px solid {$t['bannerBorder']};
  background: {$t['bannerBg']};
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
  background: {$t['bannerBg']};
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
  background: {$t['dotActive']};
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

@media (min-width: 820px) {
  .shell.shell-wide { max-width: 860px; padding: 10px; }
  .shell.shell-wide .shell-grid { grid-template-columns: 340px 1fr; gap: 10px; }
  .shell.shell-wide .wing-dark { padding: 24px 22px 20px; }
  .shell.shell-wide .hero-title { font-size: 25px; }
  .shell.shell-wide .hl-list { display: block; }
  .shell.shell-wide .wing-light { padding: 22px 22px 18px; }
}
{$t['extraCss']}
CSS;
    }

    protected function renderBrandMarkHtml(array $brand, ?string $logoSrc): string
    {
        $esc = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        if ($logoSrc) {
            return "<img src=\"{$esc($logoSrc)}\" alt=\"{$esc($brand['name'])}\" class=\"brand-logo\" />";
        }

        $svgWifi = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.55a11 11 0 0 1 14.08 0"/><path d="M1.42 9a16 16 0 0 1 21.16 0"/><path d="M8.53 16.11a6 6 0 0 1 6.95 0"/><line x1="12" y1="20" x2="12.01" y2="20"/></svg>';
        return "<span class=\"brand-fallback-icon\">{$svgWifi}</span><span class=\"brand-fallback-name\">{$esc($brand['name'])}</span>";
    }

    protected function renderBannerSliderHtml(array $bannerCfg, array $activeSlides, bool $useDataUri, bool $forPreview): string
    {
        $esc = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $slidesHtml = '';
        $dotsHtml = '';
        $count = 0;

        foreach ($activeSlides as $slide) {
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

        if ($count === 0 && $forPreview && $bannerCfg['enabled']) {
            return <<<HTML
<div id="banner-slider" class="banner-slider">
  <span class="banner-badge">Ruang Iklan</span>
  <div id="banner-track" class="banner-track">
    <div class="banner-slide" style="display:flex;align-items:center;justify-content:center;padding:18px;text-align:center;background:linear-gradient(135deg,#0f172a 0%,#134e4a 55%,#0369a1 100%);color:#f8fafc;">
      <div>
        <div style="font-size:10px;font-weight:800;letter-spacing:0.14em;color:#5eead4;text-transform:uppercase;">RUANG BANNER SLIDE IKLAN PRODUK</div>
        <div style="font-size:14px;font-weight:800;margin-top:4px;">Upload Gambar Banner (960 &times; 420 px)</div>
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

  function stopAuto() { if (timer) { clearInterval(timer); timer = null; } }
  function startAuto() {
    stopAuto();
    if (total > 1) {
      timer = setInterval(function () {
        idx = (idx + 1) % total;
        applyTransform();
      }, Math.max(2000, intervalMs));
    }
  }

  window.bannerGo = function (n) { idx = n; applyTransform(); startAuto(); };
  window.bannerStep = function (d) { if (total <= 1) return; idx = (idx + d + total) % total; applyTransform(); startAuto(); };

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
        (function (tIdx) { dot.onclick = function () { window.bannerGo(tIdx); }; })(i);
        dotsWrap.appendChild(dot);
      }
    }
    total = slides.length;
    idx = 0;
    var show = total > 1 ? '' : 'none';
    if (prevBtn) prevBtn.style.display = show;
    if (nextBtn) nextBtn.style.display = show;
    if (dotsWrap) dotsWrap.style.display = show;
    slider.className = total > 0 ? 'banner-slider' : 'banner-slider is-empty';
    applyTransform();
    startAuto();
  }

  window.__apmHotspotBanners = function (payload) {
    if (!payload || !slider) return;
    if (payload.enabled === false) { stopAuto(); slider.className = 'banner-slider is-empty'; return; }
    if (payload.interval && payload.interval >= 2000) intervalMs = payload.interval;
    var incoming = Array.isArray(payload.slides) ? payload.slides : [];
    if (incoming.length === 0) { stopAuto(); slider.className = 'banner-slider is-empty'; return; }
    var loaded = [];
    var done = 0;
    for (var i = 0; i < incoming.length; i++) {
      (function (entry, order) {
        var probe = new Image();
        probe.onload = function () {
          loaded[order] = entry;
          if (++done === incoming.length) {
            var valid = loaded.filter(Boolean);
            if (valid.length > 0) renderSlides(valid);
          }
        };
        probe.onerror = function () {
          if (++done === incoming.length) {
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
        $cfg = $this->getExecutiveThemeConfig($template);
        $styleHtml = $styleTag ?? ('<style>' . $this->minifyCss($this->buildThemeStyles($template)) . '</style>');

        $actionUrl = $forPreview ? '#' : '$(link-login-only)';
        $dstUrl = $forPreview ? '' : '$(link-orig)';
        $macVal = $forPreview ? 'AA:BB:CC:DD:EE:FF' : '$(mac)';
        $ipVal = $forPreview ? '10.10.10.25' : '$(ip)';
        $userVal = $forPreview ? '' : '$(username)';
        $year = date('Y');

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
        $scriptJs = $this->buildLoginScript($forPreview);
        $brandMark = $this->renderBrandMarkHtml($brand, $logoSrc);

        $eyeSvg = '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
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
          <span class="hero-kicker">{$esc($cfg['kickerText'])}</span>
          <h1 class="hero-title">{$esc($cfg['heroLine1'])}<br><span class="hero-accent">{$esc($cfg['heroLine2'])}</span></h1>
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
              <span class="dock-eyebrow">{$esc($cfg['dockEyebrowText'])}</span>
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
        $styleHtml = $styleTag ?? ('<style>' . $this->minifyCss($this->buildThemeStyles($template)) . '</style>');
        $metaRefresh = $forPreview ? '' : '<meta http-equiv="refresh" content="2; url=$(link-redirect)">';
        $userVal = $forPreview ? 'V-8K2M9A' : '$(username)';
        $redirectHref = $forPreview ? '#' : '$(link-redirect)';
        $statusHref = $forPreview ? '#' : '$(link-status)';
        $brandMark = $this->renderBrandMarkHtml($brand, $logoSrc);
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
        <a href="{$esc($redirectHref)}" class="btn btn-primary">Mulai Browsing Sekarang &rarr;</a>
        <a href="{$esc($statusHref)}" class="btn btn-ghost">Lihat Status &amp; Sisa Waktu</a>
      </div>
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
        $styleHtml = $styleTag ?? ('<style>' . $this->minifyCss($this->buildThemeStyles($template)) . '</style>');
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
        $brandMark = $this->renderBrandMarkHtml($brand, $logoSrc);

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

    protected function buildLogoutHtml(
        array $brand,
        bool $forPreview = false,
        string $template = 'luminous_obsidian',
        ?string $logoSrc = null,
        ?string $styleTag = null
    ): string {
        $esc = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $styleHtml = $styleTag ?? ('<style>' . $this->minifyCss($this->buildThemeStyles($template)) . '</style>');
        $userVal = $forPreview ? 'V-8K2M9A' : '$(username)';
        $uptimeVal = $forPreview ? '01:24:10' : '$(uptime)';
        $trafficVal = $forPreview ? '48.2 MiB / 412.6 MiB' : '$(bytes-in-nice) / $(bytes-out-nice)';
        $loginHref = $forPreview ? '#' : '$(link-login)';
        $brandMark = $this->renderBrandMarkHtml($brand, $logoSrc);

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

    protected function buildErrorHtml(
        array $brand,
        bool $forPreview = false,
        string $template = 'luminous_obsidian',
        ?string $logoSrc = null,
        ?string $styleTag = null
    ): string {
        $esc = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $styleHtml = $styleTag ?? ('<style>' . $this->minifyCss($this->buildThemeStyles($template)) . '</style>');
        $errorText = $forPreview ? 'Contoh Pesan Error: Kode voucher tidak valid atau masa aktif sudah habis.' : '$(error)';
        $loginHref = $forPreview ? '#' : '$(link-login)';
        $brandMark = $this->renderBrandMarkHtml($brand, $logoSrc);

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
