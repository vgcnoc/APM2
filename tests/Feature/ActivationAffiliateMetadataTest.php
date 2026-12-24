<?php

namespace Tests\Feature;

use App\Models\AffiliateCommission;
use App\Models\AffiliateProfile;
use App\Models\Area;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Reseller;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ActivationAffiliateMetadataTest extends TestCase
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
        DB::purge('sqlite');

        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);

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
            $t->string('role')->default('admin');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->text('accessible_areas')->nullable();
            $t->string('address')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('is_on_duty')->default(false);
            $t->decimal('base_salary', 15, 2)->default(0);
            $t->decimal('booking_fee', 15, 2)->default(0);
            $t->decimal('installation_fee', 15, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('position')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('employment_status')->default('aktif');
            $t->timestamps();
        });

        Schema::create('payrolls', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id');
            $t->decimal('net_salary', 15, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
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
            $t->decimal('installation_fee', 15, 2)->default(200000);
            $t->string('access_mode')->default('pppoe');
            $t->boolean('is_active')->default(true);
            $t->boolean('is_visible_to_sales')->default(true);
            $t->timestamps();
        });

        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('name')->nullable();
            $t->string('tier')->default('regular');
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('active');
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
            $t->decimal('tax_ppn', 8, 2)->default(11);
            $t->decimal('tax_bhp', 8, 2)->default(0);
            $t->decimal('tax_uso', 8, 2)->default(0);
            $t->string('billing_type')->default('prabayar');
            $t->string('billing_cycle')->default('default');
            $t->integer('billing_day')->nullable();
            $t->string('service_status')->default('berbayar');
            $t->string('status')->default('booking');
            $t->boolean('is_audited')->default(false);
            $t->boolean('is_reseller')->default(false);
            $t->boolean('is_migrated')->default(false);
            $t->date('registration_date')->nullable();
            $t->date('activation_date')->nullable();
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->string('psb_payment_status')->nullable();
            $t->string('psb_payment_method')->nullable();
            $t->text('psb_notes')->nullable();
            $t->unsignedBigInteger('psb_received_by')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('affiliate_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->unique();
            $t->string('referral_code')->unique();
            $t->unsignedBigInteger('upline_id')->nullable();
            $t->string('whatsapp')->nullable();
            $t->string('address')->nullable();
            $t->string('bank_name')->nullable();
            $t->string('bank_account_number')->nullable();
            $t->string('bank_account_holder')->nullable();
            $t->bigInteger('balance')->default(0);
            $t->bigInteger('total_earned')->default(0);
            $t->bigInteger('total_withdrawn')->default(0);
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('affiliate_commissions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('affiliate_id');
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->unsignedBigInteger('source_user_id')->nullable();
            $t->string('type');
            $t->integer('tier_level')->default(0);
            $t->decimal('amount', 15, 2)->default(0);
            $t->text('description')->nullable();
            $t->string('status')->default('approved');
            $t->timestamp('paid_at')->nullable();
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

        Schema::create('odps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('odc_id')->nullable();
            $t->string('name');
            $t->string('status')->default('active');
            $t->integer('total_ports')->default(8);
            $t->integer('used_ports')->default(0);
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->timestamps();
        });

        Schema::create('odcs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('olt_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('olts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('odp_ports', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('odp_id');
            $t->integer('port_number');
            $t->string('status')->default('available');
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
            $t->string('pppoe_user')->nullable();
            $t->string('hotspot_user')->nullable();
            $t->string('ip_login')->nullable();
            $t->string('mac_address')->nullable();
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

        Schema::create('cbp_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id');
            $t->string('status')->default('closed');
            $t->timestamps();
        });

        Schema::create('pgk_tickets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('prepared_ont_id')->nullable();
            $t->string('status')->default('done');
            $t->timestamps();
        });

        Schema::create('pgs_tickets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('prepared_ont_id')->nullable();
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

        DB::table('settings')->insert([
            ['company_id' => 1, 'key' => 'affiliate_commission_booking', 'value' => '45000'],
            ['company_id' => 1, 'key' => 'affiliate_commission_monthly', 'value' => '6000'],
            ['company_id' => 1, 'key' => 'affiliate_commission_upline_1', 'value' => '2500'],
        ]);

        $this->area = Area::create(['company_id' => 1, 'name' => 'Sirnajaya']);
        $this->package = InternetPackage::create([
            'company_id' => 1,
            'name' => 'Paket Home 20M',
            'price' => 175000,
            'installation_fee' => 200000,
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

        DB::table('roles')->insert(['id' => 1, 'name' => 'admin', 'guard_name' => 'web']);
        DB::table('model_has_roles')->insert([
            'role_id' => 1,
            'model_type' => User::class,
            'model_id' => $this->admin->id,
        ]);
    }

    public function test_activation_exposes_accurate_affiliate_metadata_and_source_filters(): void
    {
        $upline = User::create([
            'company_id' => 1,
            'name' => 'Upline Master Budi',
            'email' => 'upline@test.local',
            'role' => 'affiliate',
            'is_active' => true,
        ]);

        $affiliateUser = User::create([
            'company_id' => 1,
            'name' => 'Agen Affiliator Andi',
            'email' => 'andi.aff@test.local',
            'role' => 'affiliate',
            'is_active' => true,
        ]);
        AffiliateProfile::create([
            'user_id' => $affiliateUser->id,
            'referral_code' => 'SL-ANDI-001',
            'upline_id' => $upline->id,
            'status' => 'active',
        ]);

        $resellerUser = User::create([
            'company_id' => 1,
            'name' => 'Warung Net Reseller',
            'email' => 'reseller@test.local',
            'role' => 'reseller',
            'is_active' => true,
        ]);
        Reseller::create([
            'company_id' => 1,
            'user_id' => $resellerUser->id,
            'name' => 'Warung Net Reseller',
            'tier' => 'regular',
            'is_active' => true,
            'status' => 'active',
        ]);
        AffiliateProfile::create([
            'user_id' => $resellerUser->id,
            'referral_code' => 'SL-RSL-002',
            'status' => 'active',
        ]);

        $staffCs = User::create([
            'company_id' => 1,
            'name' => 'Siti CS Kantor',
            'email' => 'cs@test.local',
            'role' => 'cs',
            'base_salary' => 3000000,
            'is_active' => true,
        ]);
        DB::table('employees')->insert([
            'company_id' => 1,
            'name' => 'Siti CS Kantor',
            'email' => 'cs@test.local',
            'position' => 'CS',
            'employment_status' => 'aktif',
        ]);
        AffiliateProfile::create([
            'user_id' => $staffCs->id,
            'referral_code' => 'SL-CS-003',
            'status' => 'active',
        ]);

        // 1. Booking via Mitra Affiliate luar
        $custAff = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-AFF-01',
            'name' => 'Pelanggan Via Affiliator',
            'phone' => '0811111111',
            'address' => 'Sirnajaya',
            'area_id' => $this->area->id,
            'area' => $this->area->name,
            'package_id' => $this->package->id,
            'base_amount' => 175000,
            'sales_id' => $affiliateUser->id,
            'referral_code' => 'SL-ANDI-001',
            'service_status' => 'berbayar',
            'status' => 'installing',
            'is_audited' => true,
            'registration_date' => '2026-12-10',
        ]);

        // 2. Booking via Reseller melalui Portal Affiliate
        $custResellerAff = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-RSL-02',
            'name' => 'Pelanggan Via Reseller Affiliate',
            'phone' => '0822222222',
            'address' => 'Sirnajaya',
            'area_id' => $this->area->id,
            'area' => $this->area->name,
            'package_id' => $this->package->id,
            'base_amount' => 175000,
            'sales_id' => $resellerUser->id,
            'referral_code' => 'SL-RSL-002',
            'service_status' => 'berbayar',
            'status' => 'installing',
            'is_audited' => true,
            'registration_date' => '2026-12-11',
        ]);

        // 3. Booking internal karyawan melalui Portal Affiliate (membawa referral_code)
        $custStaffPortalAff = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-EMP-03',
            'name' => 'Pelanggan Karyawan Portal Aff',
            'phone' => '0833333333',
            'address' => 'Sirnajaya',
            'area_id' => $this->area->id,
            'area' => $this->area->name,
            'package_id' => $this->package->id,
            'base_amount' => 175000,
            'sales_id' => $staffCs->id,
            'referral_code' => 'SL-CS-003',
            'service_status' => 'berbayar',
            'status' => 'installing',
            'is_audited' => true,
            'registration_date' => '2026-12-12',
        ]);

        // 4. Booking reguler karyawan biasa (tanpa referral_code)
        Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-REG-04',
            'name' => 'Pelanggan Reguler Kantor',
            'phone' => '0844444444',
            'address' => 'Sirnajaya',
            'area_id' => $this->area->id,
            'area' => $this->area->name,
            'package_id' => $this->package->id,
            'base_amount' => 175000,
            'sales_id' => $staffCs->id,
            'referral_code' => null,
            'service_status' => 'berbayar',
            'status' => 'installing',
            'is_audited' => true,
            'registration_date' => '2026-12-13',
        ]);

        // 5. Pelanggan aktif di Riwayat dengan komisi booking tercatat
        $custHistoryAff = Customer::create([
            'company_id' => 1,
            'customer_code' => 'CUS-HIS-05',
            'name' => 'Pelanggan Riwayat Affiliate',
            'phone' => '0855555555',
            'address' => 'Sirnajaya',
            'area_id' => $this->area->id,
            'area' => $this->area->name,
            'package_id' => $this->package->id,
            'base_amount' => 175000,
            'sales_id' => $affiliateUser->id,
            'referral_code' => 'SL-ANDI-001',
            'service_status' => 'berbayar',
            'status' => 'active',
            'is_audited' => true,
            'registration_date' => '2026-11-10',
            'activation_date' => '2026-11-12',
        ]);

        AffiliateCommission::create([
            'affiliate_id' => $affiliateUser->id,
            'customer_id' => $custHistoryAff->id,
            'source_user_id' => $affiliateUser->id,
            'type' => 'booking',
            'tier_level' => 0,
            'amount' => 45000,
            'description' => 'Komisi Booking',
            'status' => 'approved',
            'paid_at' => now(),
        ]);

        $this->actingAs($this->admin);
        $this->withoutExceptionHandling();

        // A. Tab Menunggu Aktivasi (semua sumber)
        $resAll = $this->get('/customers/activation?tab=menunggu');
        $resAll->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Customers/Activation')
            ->where('stats.aktivasi', 4)
            ->where('stats.menunggu_affiliate', 3)
            ->where('stats.riwayat', 1)
            ->where('stats.riwayat_affiliate', 1)
            ->has('customers.data', 4)
        );

        $props = $resAll->original->getData()['page']['props'];
        $rows = collect($props['customers']['data'])->keyBy('id');

        $affMeta = $rows[$custAff->id]['affiliate_info'];
        $this->assertTrue($affMeta['is_affiliate_booking']);
        $this->assertSame('SL-ANDI-001', $affMeta['referral_code']);
        $this->assertSame('Agen Affiliator Andi', $affMeta['referrer_name']);
        $this->assertSame('Mitra Afiliasi', $affMeta['referrer_role_label']);
        $this->assertSame('wallet', $affMeta['commission_destination']);
        $this->assertSame(45000.0, (float) $affMeta['booking_commission_rate']);
        $this->assertSame(6000.0, (float) $affMeta['monthly_commission_rate']);
        $this->assertSame('Upline Master Budi', $affMeta['upline_name']);
        $this->assertSame(2500.0, (float) $affMeta['upline_1_rate']);

        $resellerMeta = $rows[$custResellerAff->id]['affiliate_info'];
        $this->assertTrue($resellerMeta['is_affiliate_booking']);
        $this->assertSame('Reseller (Affiliate)', $resellerMeta['referrer_role_label']);
        $this->assertSame('wallet', $resellerMeta['commission_destination']);
        $this->assertSame(45000.0, (float) $resellerMeta['booking_commission_rate']);

        $staffPortalMeta = $rows[$custStaffPortalAff->id]['affiliate_info'];
        $this->assertTrue($staffPortalMeta['is_affiliate_booking']);
        $this->assertSame('Karyawan (Portal Affiliate)', $staffPortalMeta['referrer_role_label']);
        $this->assertSame('payroll', $staffPortalMeta['commission_destination']);

        $regRow = $rows->firstWhere('customer_code', 'CUS-REG-04');
        $this->assertFalse($regRow['affiliate_info']['is_affiliate_booking']);

        // B. Filter source=affiliate & source=internal
        $this->get('/customers/activation?tab=menunggu&source=affiliate')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('stats.aktivasi', 3)
                ->has('customers.data', 3)
            );

        $this->get('/customers/activation?tab=menunggu&source=internal')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('stats.aktivasi', 1)
                ->where('customers.data.0.customer_code', 'CUS-REG-04')
            );

        // C. Pencarian berdasarkan kode referral & nama affiliator
        $this->get('/customers/activation?tab=menunggu&search=SL-RSL-002')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('customers.data', 1)
                ->where('customers.data.0.customer_code', 'CUS-RSL-02')
            );

        $this->get('/customers/activation?tab=menunggu&search=Affiliator+Andi')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('customers.data', 1)
                ->where('customers.data.0.customer_code', 'CUS-AFF-01')
            );

        // D. Tab Riwayat memuat status komisi booking yang tercatat
        $this->get('/customers/activation?tab=riwayat')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('customers.data', 1)
                ->where('customers.data.0.affiliate_info.is_affiliate_booking', true)
                ->where('customers.data.0.affiliate_info.recorded_commission.amount', 45000)
                ->where('customers.data.0.affiliate_info.recorded_commission.status', 'approved')
            );
    }
}
