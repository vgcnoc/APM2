<?php

namespace Tests\Feature;

use App\Models\AffiliateProfile;
use App\Models\Area;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\User;
use App\Services\AffiliateService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerPortalAffiliateToggleTest extends TestCase
{
    private Area $area;
    private InternetPackage $package;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        Config::set('session.driver', 'array');
        Config::set('cache.default', 'array');
        Config::set('radius.enabled', false);
        DB::purge('sqlite');

        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        $this->withoutVite();
        $this->createSchema();
        $this->seedFixtures();
    }

    private function createSchema(): void
    {
        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('brand_name')->nullable();
            $t->string('status')->default('active');
            $t->text('allowed_modules')->nullable();
            $t->text('enabled_features')->nullable();
            $t->boolean('is_holding')->default(false);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password')->nullable();
            $t->string('role')->default('customer');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->text('accessible_areas')->nullable();
            $t->boolean('is_active')->default(true);
            $t->decimal('base_salary', 15, 2)->default(0);
            $t->decimal('booking_fee', 15, 2)->default(0);
            $t->decimal('installation_fee', 15, 2)->default(0);
            $t->string('bank_name')->nullable();
            $t->string('bank_account_number')->nullable();
            $t->string('bank_account_holder')->nullable();
            $t->text('address')->nullable();
            $t->boolean('is_on_duty')->default(false);
            $t->boolean('is_gps_enabled')->default(false);
            $t->string('last_location_name')->nullable();
            $t->string('last_location_accuracy')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('name')->nullable();
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('position')->nullable();
            $t->timestamps();
        });

        Schema::create('payrolls', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->timestamps();
        });

        (require base_path('database/migrations/2026_09_29_182032_create_permission_tables.php'))->up();
        (require base_path('database/migrations/2026_10_14_160000_create_affiliate_marketing_tables.php'))->up();

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->decimal('price', 15, 2)->default(150000);
            $t->decimal('installation_fee', 15, 2)->default(0);
            $t->string('access_mode')->default('pppoe');
            $t->boolean('is_active')->default(true);
            $t->boolean('is_visible_to_sales')->default(true);
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('sales_id')->nullable();
            $t->string('referral_code')->nullable();
            $t->string('customer_code')->unique();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->text('address')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('area')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->decimal('base_amount', 15, 2)->default(0);
            $t->decimal('installation_fee', 15, 2)->default(0);
            $t->decimal('tax_ppn', 8, 2)->default(0);
            $t->decimal('tax_bhp', 8, 2)->default(0);
            $t->decimal('tax_uso', 8, 2)->default(0);
            $t->string('billing_type')->default('prabayar');
            $t->string('billing_cycle')->default('default');
            $t->integer('billing_day')->nullable();
            $t->string('prorata_formula', 32)->nullable();
            $t->string('isolate_mode', 20)->nullable();
            $t->unsignedTinyInteger('isolate_days')->nullable();
            $t->unsignedTinyInteger('isolate_day')->nullable();
            $t->string('isolate_time', 5)->nullable();
            $t->string('service_status')->default('berbayar');
            $t->boolean('portal_affiliate_enabled')->default(true);
            $t->string('status')->default('installing');
            $t->boolean('is_audited')->default(true);
            $t->boolean('is_reseller')->default(false);
            $t->boolean('is_migrated')->default(false);
            $t->date('registration_date')->nullable();
            $t->date('activation_date')->nullable();
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->string('wifi_ssid')->nullable();
            $t->string('wifi_password')->nullable();
            $t->string('psb_payment_status')->nullable();
            $t->string('psb_payment_method')->nullable();
            $t->text('psb_notes')->nullable();
            $t->timestamp('psb_paid_at')->nullable();
            $t->unsignedBigInteger('psb_received_by')->nullable();
            $t->unsignedBigInteger('psb_income_id')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('active');
            $t->string('tier')->default('regular');
            $t->timestamps();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('company_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('master_fees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->decimal('amount', 15, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id');
            $t->string('invoice_number')->nullable();
            $t->integer('period_month')->nullable();
            $t->integer('period_year')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->date('due_date')->nullable();
            $t->date('issued_date')->nullable();
            $t->timestamp('isolation_at')->nullable();
            $t->string('status')->default('unpaid');
            $t->boolean('is_prorata')->default(false);
            $t->boolean('is_reseller_balance')->default(false);
            $t->string('billing_type')->nullable();
            $t->string('billing_cycle')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('ont_id')->nullable();
            $t->string('serial_number')->nullable();
            $t->string('brand')->nullable();
            $t->string('model')->nullable();
            $t->string('status')->default('active');
            $t->integer('port_number')->nullable();
            $t->string('wifi_ssid')->nullable();
            $t->string('wifi_password')->nullable();
            $t->string('pppoe_user')->nullable();
            $t->string('pppoe_password')->nullable();
            $t->string('vlan_mode')->nullable();
            $t->string('vlan_id')->nullable();
            $t->string('access_mode')->default('PPPOE');
            $t->boolean('free_hotspot')->default(false);
            $t->string('hotspot_user')->nullable();
            $t->string('hotspot_password')->nullable();
            $t->string('hotspot_vlan_id')->nullable();
            $t->string('ip_login')->nullable();
            $t->string('login_user')->nullable();
            $t->string('login_password')->nullable();
            $t->text('description')->nullable();
            $t->timestamps();
        });

        Schema::create('odps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('odc_id')->nullable();
            $t->string('name');
            $t->string('status')->default('active');
            $t->integer('total_ports')->default(8);
            $t->integer('used_ports')->default(0);
            $t->timestamps();
        });

        Schema::create('surveys', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('surveyor_id')->nullable();
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->integer('port_number')->nullable();
            $t->timestamp('rolled_back_at')->nullable();
            $t->timestamps();
        });

        Schema::create('technician_schedules', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('technician_id')->nullable();
            $t->string('type')->default('installation');
            $t->string('status')->default('done');
            $t->timestamps();
        });

        Schema::create('incentives', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id');
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('type')->default('auto');
            $t->text('description')->nullable();
            $t->string('reference_id')->nullable();
            $t->timestamp('incentive_date')->nullable();
            $t->string('status')->default('pending');
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('user_name')->nullable();
            $t->string('role')->nullable();
            $t->string('action')->nullable();
            $t->string('entity_type')->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->string('status_before')->nullable();
            $t->string('status_after')->nullable();
            $t->text('notes')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });

        Schema::create('pgk_tickets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('prepared_ont_id')->nullable();
            $t->string('status')->default('done');
            $t->timestamps();
        });

        Schema::create('pgs_tickets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('prepared_ont_id')->nullable();
            $t->string('status')->default('done');
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('invoice_id');
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('status')->default('verified');
            $t->timestamps();
        });

        Schema::create('customer_agreements', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id');
            $t->timestamps();
        });

        Schema::create('tickets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('status')->default('open');
            $t->timestamps();
        });
    }

    private function seedFixtures(): void
    {
        DB::table('companies')->insert([
            'id' => 1,
            'name' => 'VIRUZS',
            'code' => 'VRS',
            'is_holding' => true,
            'status' => 'active',
        ]);

        DB::table('company_settings')->insert([
            ['company_id' => 1, 'key' => 'feature_ftth_required', 'value' => '0'],
            ['company_id' => 1, 'key' => 'feature_psb_survey_required', 'value' => '0'],
        ]);

        $this->area = Area::create(['company_id' => 1, 'name' => 'Sirnajaya']);
        $this->package = InternetPackage::create([
            'company_id' => 1,
            'name' => 'Paket Hebat',
            'price' => 150000,
            'installation_fee' => 0,
            'access_mode' => 'pppoe',
            'is_active' => true,
            'is_visible_to_sales' => true,
        ]);

        $this->admin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        DB::table('roles')->insert([
            ['id' => 1, 'name' => 'admin', 'guard_name' => 'web'],
            ['id' => 2, 'name' => 'customer', 'guard_name' => 'web'],
        ]);
        DB::table('model_has_roles')->insert([
            'role_id' => 1,
            'model_type' => User::class,
            'model_id' => $this->admin->id,
        ]);
    }

    public function test_activation_and_edit_activation_can_toggle_customer_portal_affiliate_on_and_off(): void
    {
        $portalUser = User::create([
            'company_id' => 1,
            'name' => 'Pelanggan Portal Uji',
            'email' => 'pelanggan-aff@test.local',
            'phone' => '081234567890',
            'password' => bcrypt('secret'),
            'role' => 'customer',
            'is_active' => true,
        ]);
        DB::table('model_has_roles')->insert([
            'role_id' => 2,
            'model_type' => User::class,
            'model_id' => $portalUser->id,
        ]);

        $customer = Customer::create([
            'company_id' => 1,
            'user_id' => $portalUser->id,
            'customer_code' => 'CUS-AFF-01',
            'name' => 'Pelanggan Portal Uji',
            'email' => 'pelanggan-aff@test.local',
            'phone' => '081234567890',
            'area_id' => $this->area->id,
            'area' => $this->area->name,
            'package_id' => $this->package->id,
            'base_amount' => 150000,
            'installation_fee' => 0,
            'service_status' => 'berbayar',
            'status' => 'installing',
            'is_audited' => true,
            'registration_date' => '2026-12-20',
        ]);

        // 1. Aktivasi dengan Akun Affiliate Portal Pelanggan = OFF (false)
        $this->actingAs($this->admin)
            ->post("/customers/{$customer->id}/activate", [
                'activation_date' => '2026-12-24',
                'service_status' => 'berbayar',
                'billing_type' => 'prabayar',
                'portal_affiliate_enabled' => false,
                'psb_payment_status' => 'free',
            ])
            ->assertRedirect();

        $customer->refresh();
        $this->assertFalse($customer->isPortalAffiliateEnabled());
        $this->assertFalse(AffiliateService::isCustomerPartner($portalUser));
        $this->assertFalse(AffiliateService::canAccessPortal($portalUser));
        $this->assertFalse(AffiliateService::isAffiliateAccount($portalUser));

        // Portal Pelanggan (/my) tidak menampilkan program affiliate dan route /affiliate/* menolak akses (403)
        $this->actingAs($portalUser)
            ->get('/my/dashboard')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.is_affiliate', false)
                ->where('affiliateSummary', null)
            );

        $this->actingAs($portalUser)->get('/affiliate/dashboard')->assertStatus(403);
        $this->actingAs($portalUser)->get('/affiliate/booking/create')->assertStatus(403);

        // 2. Ubah lewat Edit Konfigurasi Aktivasi menjadi Akun Affiliate = ON (true)
        $this->actingAs($this->admin)
            ->post("/customers/{$customer->id}/update-activation", [
                'activation_date' => '2026-12-24',
                'service_status' => 'berbayar',
                'billing_type' => 'prabayar',
                'portal_affiliate_enabled' => true,
            ])
            ->assertRedirect();

        $customer->refresh();
        $this->assertTrue($customer->isPortalAffiliateEnabled());
        $this->assertTrue(AffiliateService::isCustomerPartner($portalUser));
        $this->assertTrue(AffiliateService::canAccessPortal($portalUser));
        $this->assertTrue(AffiliateService::isAffiliateAccount($portalUser));

        $this->actingAs($portalUser)
            ->get('/my/dashboard')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.is_affiliate', true)
                ->where('affiliateSummary.is_profile_active', true)
            );

        // Profil & saldo affiliate dibuat; tambahkan saldo dummy untuk memastikan saldo tetap aman saat di-OFF-kan
        $profile = AffiliateProfile::where('user_id', $portalUser->id)->firstOrFail();
        $profile->update(['balance' => 35000]);

        // 3. Matikan lagi lewat Edit Konfigurasi Aktivasi -> profil tersuspend, akses portal affiliate tertutup, namun saldo & kode tetap aman
        $this->actingAs($this->admin)
            ->post("/customers/{$customer->id}/update-activation", [
                'activation_date' => '2026-12-24',
                'service_status' => 'berbayar',
                'billing_type' => 'prabayar',
                'portal_affiliate_enabled' => false,
            ])
            ->assertRedirect();

        $customer->refresh();
        $profile->refresh();
        $this->assertFalse($customer->isPortalAffiliateEnabled());
        $this->assertSame('suspended', $profile->status);
        $this->assertEquals(35000.0, (float) $profile->balance);
        $this->assertFalse(AffiliateService::isCustomerPartner($portalUser));

        $this->actingAs($portalUser)
            ->get('/my/dashboard')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.is_affiliate', false)
                ->where('affiliateSummary', null)
            );

        // 4. Aktifkan kembali dari Manajemen Affiliate (toggleStatus) -> ikut menyalakan flag portal_affiliate_enabled pelanggan!
        $this->actingAs($this->admin)
            ->post("/marketing/affiliates/{$profile->id}/toggle-status")
            ->assertRedirect();

        $customer->refresh();
        $profile->refresh();
        $this->assertSame('active', $profile->status);
        $this->assertTrue($customer->isPortalAffiliateEnabled());
        $this->assertTrue(AffiliateService::isCustomerPartner($portalUser));

        $this->actingAs($portalUser)
            ->get('/my/dashboard')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.is_affiliate', true)
                ->where('affiliateSummary.is_profile_active', true)
                ->where('affiliateSummary.balance', fn ($val) => (float) $val === 35000.0)
            );
    }
}
