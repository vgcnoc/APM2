<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\Setting;
use App\Services\MikrotikHotspotTemplateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

class HotspotLoginTemplateController extends Controller
{
    public function index(Request $request)
    {
        $companyId = Role::resolveActiveCompanyId();
        $origin = $request->getSchemeAndHttpHost();
        $bannerCfg = MikrotikHotspotTemplateService::getBannerConfig($companyId);

        return Inertia::render('Settings/HotspotLogin', [
            'hotspot_login_template' => MikrotikHotspotTemplateService::resolveTemplateName(null, $companyId),
            'banner_enabled' => $bannerCfg['enabled'],
            'banner_interval' => $bannerCfg['interval_seconds'],
            'banners' => MikrotikHotspotTemplateService::getAllBanners($companyId, $origin),
            'max_banners' => MikrotikHotspotTemplateService::MAX_BANNERS,
            'company_id' => $companyId,
        ]);
    }

    public function updateSettings(Request $request)
    {
        $validated = $request->validate([
            'hotspot_login_template' => ['required', 'string', 'in:' . implode(',', MikrotikHotspotTemplateService::VALID_TEMPLATES)],
            'banner_enabled' => ['required', 'boolean'],
            'banner_interval' => ['required', 'integer', 'min:2', 'max:15'],
        ]);

        Setting::setForActiveCompany(
            'hotspot_login_template',
            MikrotikHotspotTemplateService::resolveTemplateName($validated['hotspot_login_template'])
        );
        Setting::setForActiveCompany('hotspot_banner_enabled', $validated['banner_enabled'] ? '1' : '0');
        Setting::setForActiveCompany('hotspot_banner_interval', (string) $validated['banner_interval']);

        return redirect()->back()->with('success', 'Pengaturan template login hotspot berhasil disimpan.');
    }

    public function uploadBanner(Request $request)
    {
        $validated = $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:2048'],
            'title' => ['nullable', 'string', 'max:80'],
        ]);

        $companyId = Role::resolveActiveCompanyId();
        $banners = $this->rawBannersForActiveCompany($companyId);

        if (count($banners) >= MikrotikHotspotTemplateService::MAX_BANNERS) {
            return redirect()->back()->with('error', 'Maksimal ' . MikrotikHotspotTemplateService::MAX_BANNERS . ' banner iklan. Hapus atau ganti banner yang ada terlebih dahulu.');
        }

        $path = $request->file('image')->store('hotspot-banners', 'public');
        $now = (string) time();

        $banners[] = [
            'id' => (string) Str::uuid(),
            'path' => $path,
            'title' => trim((string) ($validated['title'] ?? '')),
            'is_active' => true,
            'order' => count($banners),
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $this->persistBanners($banners);

        return redirect()->back()->with('success', 'Banner iklan berhasil diunggah dan langsung aktif di halaman login MikroTik.');
    }

    public function replaceBanner(Request $request, string $bannerId)
    {
        $validated = $request->validate([
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:2048'],
            'title' => ['nullable', 'string', 'max:80'],
        ]);

        $companyId = Role::resolveActiveCompanyId();
        $banners = $this->rawBannersForActiveCompany($companyId);
        $found = false;

        foreach ($banners as &$item) {
            if (($item['id'] ?? '') === $bannerId) {
                $found = true;
                if ($request->hasFile('image')) {
                    $oldPath = (string) ($item['path'] ?? '');
                    $newPath = $request->file('image')->store('hotspot-banners', 'public');
                    $item['path'] = $newPath;
                    if ($oldPath !== '' && $oldPath !== $newPath) {
                        Storage::disk('public')->delete($oldPath);
                    }
                }
                if ($request->has('title')) {
                    $item['title'] = trim((string) ($validated['title'] ?? ''));
                }
                $item['updated_at'] = (string) time();
                break;
            }
        }
        unset($item);

        if (!$found) {
            return redirect()->back()->with('error', 'Banner tidak ditemukan.');
        }

        $this->persistBanners($banners);

        return redirect()->back()->with('success', 'Banner iklan berhasil diperbarui.');
    }

    public function toggleBanner(Request $request, string $bannerId)
    {
        $companyId = Role::resolveActiveCompanyId();
        $banners = $this->rawBannersForActiveCompany($companyId);
        $found = false;

        foreach ($banners as &$item) {
            if (($item['id'] ?? '') === $bannerId) {
                $found = true;
                $item['is_active'] = !((bool) ($item['is_active'] ?? true));
                $item['updated_at'] = (string) time();
                break;
            }
        }
        unset($item);

        if (!$found) {
            return redirect()->back()->with('error', 'Banner tidak ditemukan.');
        }

        $this->persistBanners($banners);

        return redirect()->back()->with('success', 'Status tampilan banner berhasil diubah.');
    }

    public function reorderBanners(Request $request)
    {
        $validated = $request->validate([
            'order' => ['required', 'array', 'min:1'],
            'order.*' => ['required', 'string'],
        ]);

        $companyId = Role::resolveActiveCompanyId();
        $banners = $this->rawBannersForActiveCompany($companyId);
        $byId = [];
        foreach ($banners as $item) {
            if (!empty($item['id'])) {
                $byId[(string) $item['id']] = $item;
            }
        }

        $reordered = [];
        $seq = 0;
        foreach ($validated['order'] as $id) {
            if (isset($byId[$id])) {
                $entry = $byId[$id];
                $entry['order'] = $seq++;
                $reordered[] = $entry;
                unset($byId[$id]);
            }
        }
        foreach ($byId as $entry) {
            $entry['order'] = $seq++;
            $reordered[] = $entry;
        }

        $this->persistBanners($reordered);

        return redirect()->back()->with('success', 'Urutan slide banner berhasil diperbarui.');
    }

    public function deleteBanner(Request $request, string $bannerId)
    {
        $companyId = Role::resolveActiveCompanyId();
        $banners = $this->rawBannersForActiveCompany($companyId);
        $remaining = [];
        $deletedPath = null;

        foreach ($banners as $item) {
            if (($item['id'] ?? '') === $bannerId) {
                $deletedPath = (string) ($item['path'] ?? '');
                continue;
            }
            $item['order'] = count($remaining);
            $remaining[] = $item;
        }

        if ($deletedPath === null) {
            return redirect()->back()->with('error', 'Banner tidak ditemukan.');
        }

        if ($deletedPath !== '') {
            Storage::disk('public')->delete($deletedPath);
        }

        $this->persistBanners($remaining);

        return redirect()->back()->with('success', 'Banner iklan berhasil dihapus.');
    }

    /**
     * Endpoint publik JSONP ringan untuk sinkronisasi live banner di login.html MikroTik.
     * Cukup pasang 1 baris Walled Garden untuk domain ini — ganti gambar di Pengaturan langsung tampil!
     */
    public function publicBannersJs(Request $request, MikrotikHotspotTemplateService $service)
    {
        $companyId = (int) $request->query('c', 1);
        if ($companyId <= 0) {
            $companyId = 1;
        }

        $origin = $request->getSchemeAndHttpHost();
        $cfg = MikrotikHotspotTemplateService::getBannerConfig($companyId);
        $slides = [];

        if ($cfg['enabled']) {
            foreach ($service->getActiveBannerSlides($companyId, $origin) as $s) {
                $slides[] = [
                    'url' => $s['live_url'],
                    'title' => $s['title'],
                ];
            }
        }

        $payload = json_encode([
            'enabled' => $cfg['enabled'],
            'interval' => $cfg['interval_ms'],
            'slides' => $slides,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $js = "(function(){if(typeof window.__apmHotspotBanners==='function'){window.__apmHotspotBanners({$payload});}})();\n";

        return response($js, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Access-Control-Allow-Origin' => '*',
        ]);
    }

    protected function rawBannersForActiveCompany(?int $companyId): array
    {
        $raw = $companyId
            ? Setting::forCompany($companyId, 'hotspot_login_banners', '[]')
            : Setting::forActiveCompany('hotspot_login_banners', '[]');

        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
        return is_array($decoded) ? array_values($decoded) : [];
    }

    protected function persistBanners(array $banners): void
    {
        Setting::setForActiveCompany(
            'hotspot_login_banners',
            json_encode(array_values($banners), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }
}
