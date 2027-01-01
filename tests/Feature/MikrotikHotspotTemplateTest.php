<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Setting;
use App\Models\User;
use App\Services\MikrotikHotspotTemplateService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MikrotikHotspotTemplateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        ]);

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('brand_name')->nullable();
            $t->string('tagline')->nullable();
            $t->string('phone')->nullable();
            $t->string('logo_url')->nullable();
            $t->boolean('is_holding')->default(true);
            $t->string('status')->default('active');
            $t->json('settings')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role')->default('admin');
            $t->string('status')->default('active');
            $t->rememberToken();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });

        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });

        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Company::create([
            'name' => 'PT VIRUZS GLOBAL CONNECTION',
            'brand_name' => 'VIRUZS',
            'tagline' => 'Internet Cepat, Stabil & Terjangkau',
            'phone' => '081234567890',
            'is_holding' => true,
            'status' => 'active',
        ]);
    }

    protected function createSuperAdmin(): User
    {
        $roleId = DB::table('roles')->insertGetId([
            'name' => 'Super Admin',
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $admin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@viruzs.test',
            'password' => bcrypt('secret123'),
            'role' => 'admin',
            'status' => 'active',
        ]);

        DB::table('model_has_roles')->insert([
            'role_id' => $roleId,
            'model_type' => User::class,
            'model_id' => $admin->id,
        ]);

        return $admin;
    }

    public function test_all_templates_are_standalone_without_online_purchase_and_have_valid_routeros_variables(): void
    {
        $service = app(MikrotikHotspotTemplateService::class);

        $expectedFiles = [
            'hotspot/login.html',
            'hotspot/alogin.html',
            'hotspot/status.html',
            'hotspot/logout.html',
            'hotspot/error.html',
            'hotspot/redirect.html',
            'hotspot/rlogin.html',
            'hotspot/style.css',
            'hotspot/md5.js',
            'hotspot/PANDUAN_UPLOAD.txt',
        ];

        foreach (MikrotikHotspotTemplateService::VALID_TEMPLATES as $tpl) {
            $files = $service->buildPackageFiles(1, false, 'https://vizbill.viruzs.net', $tpl, false);

            foreach ($expectedFiles as $path) {
                $this->assertArrayHasKey($path, $files, "Template {$tpl} missing {$path}");
                $this->assertNotEmpty($files[$path]);
                $this->assertStringNotContainsString('/hotspot/beli', $files[$path], "Standalone {$tpl}:{$path} must not reference /hotspot/beli");
                $this->assertStringNotContainsString('Beli Voucher', $files[$path], "Standalone {$tpl}:{$path} must not contain Beli Voucher");
                $this->assertStringNotContainsString('duitku', strtolower($files[$path]), "Standalone {$tpl}:{$path} must not reference payment gateway");
            }

            $this->assertLessThan(14 * 1024, strlen($files['hotspot/login.html']), "login.html for {$tpl} should stay ultra-lightweight");
            $this->assertLessThan(12 * 1024, strlen($files['hotspot/style.css']), "style.css for {$tpl} should stay minified");
            $this->assertLessThan(3500, strlen($files['hotspot/status.html']), "status.html for {$tpl} should stay lightweight");
            $this->assertStringContainsString('href="style.css"', $files['hotspot/login.html']);

            $login = $files['hotspot/login.html'];
            $this->assertStringContainsString('$(link-login-only)', $login);
            $this->assertStringContainsString('$(link-orig)', $login);
            $this->assertStringContainsString('$(chap-id)', $login);
            $this->assertStringContainsString('$(chap-challenge)', $login);
            $this->assertStringContainsString('$(error)', $login);
            $this->assertStringContainsString('$(mac)', $login);
            $this->assertStringContainsString('$(ip)', $login);
            $this->assertStringContainsString("setMode('voucher')", $login);
            $this->assertStringContainsString("setMode('member')", $login);
            $this->assertStringContainsString('togglePass()', $login);
            $this->assertStringContainsString('/public/hotspot-banners.js?c=1', $login);
            $this->assertStringContainsString('__apmHotspotBanners', $login);
            $this->assertStringNotContainsString('.toUpperCase()', $login, 'Voucher submit must preserve lowercase voucher codes');

            $zipBinary = $service->buildZipArchive($files);
            $this->assertStringStartsWith("PK\x03\x04", $zipBinary);
        }
    }

    public function test_banner_crud_lifecycle_live_jsonp_feed_and_offline_zip_bundling(): void
    {
        Storage::fake('public');
        $admin = $this->createSuperAdmin();

        $fakePng1 = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $fakePng2 = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAYAAABytg0kAAAAEklEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

        Storage::disk('public')->put('branding/logo.png', $fakePng1);
        Setting::set('app_logo', 'branding/logo.png');

        // 1. Update standalone settings
        $this->actingAs($admin)->post('/settings/hotspot-login/settings', [
            'hotspot_login_template' => 'luminous_obsidian',
            'banner_enabled' => true,
            'banner_interval' => 5,
        ])->assertRedirect();

        // 2. Upload 2 promo banners
        $file1 = UploadedFile::fake()->createWithContent('promo1.png', $fakePng1);
        $file2 = UploadedFile::fake()->createWithContent('promo2.png', $fakePng2);

        $this->actingAs($admin)->post('/settings/hotspot-login/banners', [
            'image' => $file1,
            'title' => 'Promo Fiber 20 Mbps',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($admin)->post('/settings/hotspot-login/banners', [
            'image' => $file2,
            'title' => 'Gratis Biaya Pasang',
        ])->assertRedirect();

        $banners = MikrotikHotspotTemplateService::getAllBanners(1, 'https://vizbill.viruzs.net');
        $this->assertCount(2, $banners);
        $this->assertSame('Promo Fiber 20 Mbps', $banners[0]['title']);
        $this->assertSame('Gratis Biaya Pasang', $banners[1]['title']);

        // 3. Reorder banners
        $this->actingAs($admin)->post('/settings/hotspot-login/banners/reorder', [
            'order' => [$banners[1]['id'], $banners[0]['id']],
        ])->assertRedirect();

        $reordered = MikrotikHotspotTemplateService::getAllBanners(1, 'https://vizbill.viruzs.net');
        $this->assertSame('Gratis Biaya Pasang', $reordered[0]['title']);

        // 4. Replace image & title in-place
        $oldPath = $reordered[0]['path'];
        $replacementFile = UploadedFile::fake()->createWithContent('promo-new.png', $fakePng1);
        $this->actingAs($admin)->post("/settings/hotspot-login/banners/{$reordered[0]['id']}/replace", [
            'image' => $replacementFile,
            'title' => 'Promo Terbaru 50 Mbps',
        ])->assertRedirect();

        Storage::disk('public')->assertMissing($oldPath);
        $afterReplace = MikrotikHotspotTemplateService::getAllBanners(1, 'https://vizbill.viruzs.net');
        $this->assertSame('Promo Terbaru 50 Mbps', $afterReplace[0]['title']);

        // 5. Public unauthenticated JSONP feed returns active slides & 5000ms interval
        $jsonpRes = $this->get('/public/hotspot-banners.js?c=1');
        $jsonpRes->assertOk();
        $this->assertStringContainsString('application/javascript', (string) $jsonpRes->headers->get('Content-Type'));
        $body = $jsonpRes->getContent();
        $this->assertStringContainsString('window.__apmHotspotBanners', $body);
        $this->assertStringContainsString('"interval":5000', $body);
        $this->assertStringContainsString('Promo Terbaru 50 Mbps', $body);
        $this->assertStringContainsString('Promo Fiber 20 Mbps', $body);

        // 6. ZIP package bundles logo + offline banner fallback images
        $service = app(MikrotikHotspotTemplateService::class);
        $zipFiles = $service->buildPackageFiles(1, false, 'https://vizbill.viruzs.net', 'luminous_obsidian', false);
        $this->assertArrayHasKey('hotspot/logo.png', $zipFiles);
        $this->assertArrayHasKey('hotspot/banners/banner-1.png', $zipFiles);
        $this->assertArrayHasKey('hotspot/banners/banner-2.png', $zipFiles);
        $this->assertStringContainsString('src="banners/banner-1.png"', $zipFiles['hotspot/login.html']);

        // 7. Toggle banner off hides it from live feed
        $this->actingAs($admin)->post("/settings/hotspot-login/banners/{$afterReplace[0]['id']}/toggle")->assertRedirect();
        $jsonpAfterToggle = $this->get('/public/hotspot-banners.js?c=1')->getContent();
        $this->assertStringNotContainsString('Promo Terbaru 50 Mbps', $jsonpAfterToggle);
        $this->assertStringContainsString('Promo Fiber 20 Mbps', $jsonpAfterToggle);

        // 8. Delete banner removes record & file
        $pathToDelete = $afterReplace[0]['path'];
        $this->actingAs($admin)->post("/settings/hotspot-login/banners/{$afterReplace[0]['id']}/delete")->assertRedirect();
        Storage::disk('public')->assertMissing($pathToDelete);
        $this->assertCount(1, MikrotikHotspotTemplateService::getAllBanners(1, 'https://vizbill.viruzs.net'));
    }

    public function test_preview_and_download_endpoints_work_for_admin(): void
    {
        $admin = $this->createSuperAdmin();

        foreach (MikrotikHotspotTemplateService::VALID_PREVIEW_PAGES as $page) {
            $res = $this->actingAs($admin)->get("/settings/hotspot-template/preview?template=luminous_obsidian&page={$page}");
            $res->assertOk();
            $res->assertHeader('Content-Type', 'text/html; charset=utf-8');
            $this->assertStringNotContainsString('Beli Voucher', $res->getContent());
        }

        $loginRes = $this->actingAs($admin)->get('/settings/hotspot-template/download?file=login&template=luminous_obsidian');
        $loginRes->assertOk();
        $this->assertStringContainsString('$(link-login-only)', $loginRes->getContent());

        $zipRes = $this->actingAs($admin)->get('/settings/hotspot-template/download?template=luminous_obsidian');
        $zipRes->assertOk();
        $zipRes->assertHeader('Content-Type', 'application/zip');
        $this->assertStringStartsWith("PK\x03\x04", $zipRes->getContent());
    }
}
