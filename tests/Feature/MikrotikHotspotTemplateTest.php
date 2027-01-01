<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Setting;
use App\Models\User;
use App\Models\VoucherProfile;
use App\Services\MikrotikHotspotTemplateService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MikrotikHotspotTemplateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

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

        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->decimal('price', 12, 2)->default(0);
            $t->string('duration')->default('24h');
            $t->string('limit_rate')->nullable();
            $t->integer('shared_users')->default(1);
            $t->boolean('is_customer_free')->default(false);
            $t->boolean('is_active')->default(true);
            $t->boolean('is_public_hotspot')->default(true);
            $t->boolean('is_reseller_sellable')->default(true);
            $t->timestamps();
        });

        $company = Company::create([
            'name' => 'PT VIRUZS GLOBAL CONNECTION',
            'brand_name' => 'VIRUZS',
            'tagline' => 'Internet Cepat, Stabil & Terjangkau',
            'phone' => '081234567890',
            'is_holding' => true,
            'status' => 'active',
        ]);

        VoucherProfile::create([
            'company_id' => $company->id,
            'name' => 'Paket 24 Jam',
            'price' => 5000,
            'duration' => '24h',
            'limit_rate' => '5M/5M',
            'shared_users' => 1,
            'is_customer_free' => false,
            'is_active' => true,
            'is_public_hotspot' => true,
            'is_reseller_sellable' => true,
        ]);
    }

    public function test_all_templates_build_valid_mikrotik_zip_with_required_routeros_variables(): void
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
            'hotspot/md5.js',
            'hotspot/PANDUAN_UPLOAD.txt',
        ];

        foreach (MikrotikHotspotTemplateService::VALID_TEMPLATES as $tpl) {
            $files = $service->buildPackageFiles(null, false, 'https://vizbill.viruzs.net', $tpl, false);

            foreach ($expectedFiles as $path) {
                $this->assertArrayHasKey($path, $files, "Template {$tpl} missing {$path}");
                $this->assertNotEmpty($files[$path]);
            }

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
            $this->assertStringContainsString('Paket 24 Jam', $login);
            $this->assertStringContainsString('Rp 5.000', $login);
            $this->assertStringNotContainsString('.toUpperCase()', $login, 'Voucher submit must preserve lowercase voucher codes');

            $status = $files['hotspot/status.html'];
            $this->assertStringContainsString('$(username)', $status);
            $this->assertStringContainsString('$(uptime)', $status);
            $this->assertStringContainsString('$(link-logout)', $status);

            $zipBinary = $service->buildZipArchive($files);
            $this->assertStringStartsWith("PK\x03\x04", $zipBinary);

            if (class_exists(\ZipArchive::class)) {
                $tmp = tempnam(sys_get_temp_dir(), 'test_hs_zip_');
                file_put_contents($tmp, $zipBinary);
                $zip = new \ZipArchive();
                $this->assertTrue($zip->open($tmp) === true);
                foreach ($expectedFiles as $path) {
                    $this->assertNotFalse($zip->locateName($path), "ZIP for {$tpl} missing {$path}");
                }
                $zip->close();
                @unlink($tmp);
            }
        }
    }

    public function test_logo_is_bundled_offline_in_zip_and_inlined_in_preview(): void
    {
        Storage::fake('public');
        $fakePng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        Storage::disk('public')->put('branding/test-logo.png', $fakePng);
        Setting::set('app_logo', 'branding/test-logo.png');

        $service = app(MikrotikHotspotTemplateService::class);

        // ZIP package: external relative logo file bundled inside hotspot/
        $zipFiles = $service->buildPackageFiles(null, false, 'https://vizbill.viruzs.net', 'luminous_obsidian', false);
        $this->assertArrayHasKey('hotspot/logo.png', $zipFiles);
        $this->assertSame($fakePng, $zipFiles['hotspot/logo.png']);
        $this->assertStringContainsString('src="logo.png"', $zipFiles['hotspot/login.html']);

        // Preview mode: data URI inline logo
        $previewHtml = $service->renderPreviewPageHtml('login', null, 'https://vizbill.viruzs.net', 'luminous_obsidian');
        $this->assertStringContainsString('data:image/png;base64,', $previewHtml);
        $this->assertStringNotContainsString('$(link-login-only)', $previewHtml);
    }

    public function test_preview_and_download_endpoints_work_for_admin(): void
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

        foreach (MikrotikHotspotTemplateService::VALID_PREVIEW_PAGES as $page) {
            $res = $this->actingAs($admin)->get("/settings/hotspot-template/preview?template=luminous_obsidian&page={$page}");
            $res->assertOk();
            $res->assertHeader('Content-Type', 'text/html; charset=utf-8');
        }

        $loginRes = $this->actingAs($admin)->get('/settings/hotspot-template/download?file=login&template=luminous_obsidian');
        $loginRes->assertOk();
        $this->assertStringContainsString('attachment; filename="login.html"', (string) $loginRes->headers->get('Content-Disposition'));
        $this->assertStringContainsString('$(link-login-only)', $loginRes->getContent());

        $zipRes = $this->actingAs($admin)->get('/settings/hotspot-template/download?template=luminous_obsidian');
        $zipRes->assertOk();
        $zipRes->assertHeader('Content-Type', 'application/zip');
        $this->assertStringContainsString('mikrotik-hotspot-luminous_obsidian.zip', (string) $zipRes->headers->get('Content-Disposition'));
        $this->assertStringStartsWith("PK\x03\x04", $zipRes->getContent());
    }
}
