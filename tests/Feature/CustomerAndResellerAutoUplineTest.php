<?php

namespace Tests\Feature;

use App\Models\AffiliateCommission;
use App\Models\AffiliateProfile;
use App\Models\Area;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Reseller;
use App\Models\User;
use App\Services\AffiliateService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerAndResellerAutoUplineTest extends TestCase
{
    private Area $area;
    private InternetPackage $package;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 24, 12, 0, 0, 'Asia/Jakarta'));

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

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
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
            $t->text('address')->nullable();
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
            $t->string('billing_type')->default('prabayar');
            $t->string('billing_cycle')->default('default');
            $t->string('service_status')->default('berbayar');
            $t->boolean('portal_affiliate_enabled')->default(true);
            $t->string('status')->default('active');
            $t->boolean('is_audited')->default(true);
            $t->boolean('is_reseller')->default(false);
            $t->boolean('is_migrated')->default(false);
            $t->date('registration_date')->nullable();
            $t->date('activation_date')->nullable();
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('parent_id')->nullable();
            $t->string('outlet_name')->nullable();
            $t->decimal('balance', 15, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('active');
            $t->string('tier')->default('regular');
            $t->boolean('can_sell_vouchers')->default(false);
            $t->boolean('can_pay_bills')->default(true);
            $t->text('allowed_voucher_profile_ids')->nullable();
            $t->string('referral_code')->nullable();
            $t->decimal('override_fee', 15, 2)->nullable();
            $t->timestamps();
        });

        Schema::create('reseller_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('reseller_id');
            $t->string('type');
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('description')->nullable();
            $t->string('reference_id')->nullable();
            $t->timestamps();
        });

        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('duration')->default('1 Hari');
            $t->decimal('price', 15, 2)->default(5000);
            $t->boolean('is_customer_free')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('reseller_voucher_profiles', function (Blueprint $t) {
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('voucher_profile_id');
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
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
            $t->string('status')->default('paid');
            $t->boolean('is_prorata')->default(false);
            $t->boolean('is_reseller_balance')->default(false);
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
            ['company_id' => 1, 'key' => 'affiliate_commission_booking', 'value' => '35000'],
            ['company_id' => 1, 'key' => 'affiliate_commission_monthly', 'value' => '5000'],
            ['company_id' => 1, 'key' => 'affiliate_commission_upline_1', 'value' => '2000'],
            ['company_id' => 1, 'key' => 'affiliate_commission_upline_2', 'value' => '1000'],
            ['company_id' => 1, 'key' => 'affiliate_program_start_date', 'value' => '2026-01-01'],
        ]);

        $this->area = Area::create(['company_id' => 1, 'name' => 'Sirnajaya']);
        $this->package = InternetPackage::create([
            'company_id' => 1,
            'name' => 'Paket Hebat',
            'price' => 150000,
            'is_active' => true,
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
            ['id' => 3, 'name' => 'reseller', 'guard_name' => 'web'],
        ]);
        DB::table('model_has_roles')->insert([
            'role_id' => 1,
            'model_type' => User::class,
            'model_id' => $this->admin->id,
        ]);
    }

    public function test_customer_portal_affiliate_inherits_sales_referrer_as_upline_and_pays_l1_commission(): void
    {
        $salesUser = User::create([
            'company_id' => 1,
            'name' => 'Mitra Sales Utama',
            'email' => 'sales@test.local',
            'password' => bcrypt('secret'),
            'role' => 'affiliate',
            'is_active' => true,
        ]);
        $salesProfile = AffiliateService::ensureAffiliateProfile($salesUser);

        $custUser = User::create([
            'company_id' => 1,
            'name' => 'Pelanggan A',
            'email' => 'pelanggan-a@test.local',
            'password' => bcrypt('secret'),
            'role' => 'customer',
            'is_active' => true,
        ]);

        $customerA = Customer::create([
            'company_id' => 1,
            'user_id' => $custUser->id,
            'sales_id' => $salesUser->id,
            'referral_code' => $salesProfile->referral_code,
            'customer_code' => 'CUS-AUTO-01',
            'name' => 'Pelanggan A',
            'area_id' => $this->area->id,
            'package_id' => $this->package->id,
            'base_amount' => 150000,
            'status' => 'active',
            'activation_date' => '2026-12-01',
        ]);

        // Saat ensureAffiliateProfile dipanggil (seperti di Portal Pelanggan), upline otomatis ke $salesUser
        $custAffProfile = AffiliateService::ensureAffiliateProfile($custUser);
        $this->assertSame($salesUser->id, (int) $custAffProfile->upline_id);

        // Pelanggan A kemudian membuking Pelanggan B -> komisi bulanan membayar langsung ke A + Upline L1 ke Sales
        $customerB = Customer::create([
            'company_id' => 1,
            'sales_id' => $custUser->id,
            'referral_code' => $custAffProfile->referral_code,
            'customer_code' => 'CUS-AUTO-02',
            'name' => 'Pelanggan B',
            'area_id' => $this->area->id,
            'package_id' => $this->package->id,
            'base_amount' => 150000,
            'status' => 'active',
            'activation_date' => '2026-12-01',
        ]);

        $invB = Invoice::create([
            'company_id' => 1,
            'customer_id' => $customerB->id,
            'invoice_number' => 'INV-B-01',
            'period_month' => 12,
            'period_year' => 2026,
            'amount' => 150000,
            'status' => 'paid',
        ]);

        AffiliateService::recordMonthlyCommission($invB);

        $this->assertDatabaseHas('affiliate_commissions', [
            'affiliate_id' => $custUser->id,
            'invoice_id' => $invB->id,
            'type' => 'monthly_direct',
            'amount' => 5000,
        ]);
        $this->assertDatabaseHas('affiliate_commissions', [
            'affiliate_id' => $salesUser->id,
            'invoice_id' => $invB->id,
            'type' => 'upline_tier_1',
            'amount' => 2000,
        ]);
    }

    public function test_reseller_under_master_biller_inherits_master_as_upline_and_prevents_cycles(): void
    {
        $this->withoutExceptionHandling();
        $masterUser = User::create([
            'company_id' => 1,
            'name' => 'Master Biller Agung',
            'email' => 'master@test.local',
            'password' => bcrypt('secret'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        DB::table('model_has_roles')->insert([
            'role_id' => 3,
            'model_type' => User::class,
            'model_id' => $masterUser->id,
        ]);

        $masterReseller = Reseller::create([
            'company_id' => 1,
            'user_id' => $masterUser->id,
            'outlet_name' => 'Master Agung',
            'balance' => 1000000,
            'is_active' => true,
            'status' => 'active',
            'tier' => 'master',
            'can_sell_vouchers' => true,
            'can_pay_bills' => true,
            'referral_code' => 'MBR-AGUNG',
        ]);

        // Master Biller mendaftarkan loket Biller binaan secara mandiri -> otomatis punya AffiliateProfile ber-upline ke Master
        $this->actingAs($masterUser)
            ->post('/client-area/register-downline', [
                'partner_type' => 'biller',
                'name' => 'Loket Budi',
                'store_name' => 'Budi Cell',
                'phone' => '081234567891',
                'email' => 'loket-budi@test.local',
                'password' => 'secret123',
                'address' => 'Jl. Raya Sirnajaya No. 10',
                'initial_balance' => 0,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $billerUser = User::where('email', 'loket-budi@test.local')->firstOrFail();
        $billerProfile = AffiliateProfile::where('user_id', $billerUser->id)->firstOrFail();
        $this->assertSame($masterUser->id, (int) $billerProfile->upline_id);

        // Proteksi anti-loop: Master tidak boleh dijadikan downline dari downline-nya sendiri
        $this->assertTrue(AffiliateService::wouldCreateUplineCycle($masterUser->id, $billerUser->id));
        $this->assertFalse(AffiliateService::wouldCreateUplineCycle($billerUser->id, $masterUser->id));

        // Ketika Loket Budi membuking pelanggan & invoice lunas, Master Biller langsung menerima komisi Upline L1
        $recruitedCust = Customer::create([
            'company_id' => 1,
            'sales_id' => $billerUser->id,
            'referral_code' => $billerProfile->referral_code,
            'customer_code' => 'CUS-RES-01',
            'name' => 'Pelanggan Loket Budi',
            'area_id' => $this->area->id,
            'package_id' => $this->package->id,
            'base_amount' => 150000,
            'status' => 'active',
            'activation_date' => '2026-12-01',
        ]);

        $inv = Invoice::create([
            'company_id' => 1,
            'customer_id' => $recruitedCust->id,
            'invoice_number' => 'INV-RES-01',
            'period_month' => 12,
            'period_year' => 2026,
            'amount' => 150000,
            'status' => 'paid',
        ]);

        AffiliateService::recordMonthlyCommission($inv);

        $this->assertDatabaseHas('affiliate_commissions', [
            'affiliate_id' => $billerUser->id,
            'invoice_id' => $inv->id,
            'type' => 'monthly_direct',
            'amount' => 5000,
        ]);
        $this->assertDatabaseHas('affiliate_commissions', [
            'affiliate_id' => $masterUser->id,
            'invoice_id' => $inv->id,
            'type' => 'upline_tier_1',
            'amount' => 2000,
        ]);

        // Backfill migration juga menautkan reseller legacy yang upline_id-nya masih null
        $legacyUser = User::create([
            'company_id' => 1,
            'name' => 'Loket Lama',
            'email' => 'loket-lama@test.local',
            'password' => bcrypt('secret'),
            'role' => 'reseller',
            'is_active' => true,
        ]);
        Reseller::create([
            'company_id' => 1,
            'user_id' => $legacyUser->id,
            'parent_id' => $masterReseller->id,
            'is_active' => true,
            'status' => 'active',
            'tier' => 'regular',
        ]);
        $legacyProfile = AffiliateProfile::create([
            'user_id' => $legacyUser->id,
            'referral_code' => 'AFF-LEGACY1',
            'upline_id' => null,
            'status' => 'active',
        ]);

        (require base_path('database/migrations/2026_12_24_180000_backfill_customer_and_reseller_affiliate_uplines.php'))->up();

        $this->assertSame($masterUser->id, (int) $legacyProfile->fresh()->upline_id);
    }
}
