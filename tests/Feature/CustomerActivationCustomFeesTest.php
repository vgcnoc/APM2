<?php

namespace Tests\Feature;

use App\Models\AffiliateCommission;
use App\Models\AffiliateProfile;
use App\Models\Area;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Incentive;
use App\Models\InternetPackage;
use App\Models\MasterFee;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerActivationCustomFeesTest extends TestCase
{
    private Area $area;
    private InternetPackage $package;
    private User $admin;
    private User $employeeSales;
    private User $externalAffiliate;
    private User $surveyor;
    private User $techA;
    private User $techB;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 5, 10, 0, 0, 'Asia/Jakarta'));

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        Config::set('session.driver', 'array');
        Config::set('cache.default', 'array');
        Config::set('radius.enabled', false);
        DB::purge('sqlite');

        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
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
            $t->string('role')->default('admin');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->text('accessible_areas')->nullable();
            $t->boolean('is_active')->default(true);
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
            $t->timestamps();
        });

        Schema::create('payrolls', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id');
            $t->decimal('amount', 15, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->decimal('balance', 15, 2)->default(0);
            $t->string('tier')->default('regular');
            $t->string('status')->default('active');
            $t->boolean('is_active')->default(true);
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
            $t->decimal('installation_fee', 15, 2)->default(0);
            $t->string('access_mode')->default('pppoe');
            $t->boolean('is_active')->default(true);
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
            $t->string('type');
            $t->decimal('nominal', 15, 2)->default(0);
            $t->string('mode')->default('Auto');
            $t->string('payout_mode', 20)->default('payroll');
            $t->string('description')->nullable();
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
            $t->string('status')->default('active');
            $t->integer('port_number')->nullable();
            $t->string('access_mode')->default('PPPOE');
            $t->timestamps();
        });

        Schema::create('odps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->integer('total_ports')->default(8);
            $t->integer('used_ports')->default(0);
            $t->timestamps();
        });

        Schema::create('odcs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('olts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('surveys', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('surveyor_id')->nullable();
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
            $t->unsignedBigInteger('payroll_id')->nullable();
            $t->unsignedBigInteger('expense_id')->nullable();
            $t->string('status')->default('pending');
            $t->string('payout_mode', 20)->default('payroll');
            $t->date('disbursed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('expense_categories', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('code')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->unsignedBigInteger('expense_category_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('area')->nullable();
            $t->text('description')->nullable();
            $t->date('expense_date')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
        });

        Schema::create('material_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('expense_id')->nullable();
            $t->timestamps();
        });

        Schema::create('affiliate_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->unique();
            $t->string('referral_code')->unique();
            $t->unsignedBigInteger('upline_id')->nullable();
            $t->string('whatsapp')->nullable();
            $t->text('address')->nullable();
            $t->string('bank_name')->nullable();
            $t->string('bank_account_number')->nullable();
            $t->string('bank_account_holder')->nullable();
            $t->decimal('balance', 15, 2)->default(0);
            $t->decimal('total_earned', 15, 2)->default(0);
            $t->decimal('total_withdrawn', 15, 2)->default(0);
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('affiliate_commissions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('affiliate_id');
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('source_user_id')->nullable();
            $t->string('type');
            $t->integer('tier_level')->default(0);
            $t->decimal('amount', 15, 2)->default(0);
            $t->text('description')->nullable();
            $t->string('status')->default('approved');
            $t->timestamp('paid_at')->nullable();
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

        DB::table('settings')->insert([
            ['company_id' => 1, 'key' => 'affiliate_commission_booking', 'value' => '35000'],
            ['company_id' => 1, 'key' => 'billing_type', 'value' => 'prabayar'],
        ]);

        DB::table('master_fees')->insert([
            [
                'company_id' => 1,
                'name' => 'FEE BOOKING',
                'type' => 'Fee Booking',
                'nominal' => 35000,
                'mode' => 'Auto',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'company_id' => 1,
                'name' => 'FEE SURVEY',
                'type' => 'Fee Survey',
                'nominal' => 15000,
                'mode' => 'Auto',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'company_id' => 1,
                'name' => 'FEE PASANG',
                'type' => 'Fee Pasang',
                'nominal' => 35000,
                'mode' => 'Auto',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'company_id' => 1,
                'name' => 'FEE PASANG KHUSUS',
                'type' => 'Fee Pasang',
                'nominal' => 50000,
                'mode' => 'Manual',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->area = Area::create(['company_id' => 1, 'name' => 'BC-FEE']);
        $this->package = InternetPackage::create([
            'company_id' => 1,
            'name' => 'Home 20M',
            'price' => 200000,
            'installation_fee' => 0,
            'access_mode' => 'pppoe',
            'is_active' => true,
        ]);

        $this->admin = User::create([
            'company_id' => 1,
            'name' => 'Admin Tester',
            'email' => 'admin@fee.test',
            'password' => bcrypt('secret'),
            'role' => 'super admin',
            'is_active' => true,
        ]);

        $this->employeeSales = User::create([
            'company_id' => 1,
            'name' => 'Sales Internal',
            'email' => 'sales@fee.test',
            'role' => 'teknisi',
            'is_active' => true,
        ]);

        $this->externalAffiliate = User::create([
            'company_id' => 1,
            'name' => 'Affiliate Luar',
            'email' => 'aff@fee.test',
            'role' => 'affiliate',
            'is_active' => true,
        ]);

        AffiliateProfile::create([
            'company_id' => 1,
            'user_id' => $this->externalAffiliate->id,
            'referral_code' => 'AFF-LUAR01',
            'balance' => 0,
            'total_earned' => 0,
            'status' => 'active',
        ]);

        $this->surveyor = User::create([
            'company_id' => 1,
            'name' => 'Surveyor Satu',
            'email' => 'survey@fee.test',
            'role' => 'teknisi',
            'is_active' => true,
        ]);

        $this->techA = User::create([
            'company_id' => 1,
            'name' => 'Teknisi A',
            'email' => 'techa@fee.test',
            'role' => 'teknisi',
            'is_active' => true,
        ]);

        $this->techB = User::create([
            'company_id' => 1,
            'name' => 'Teknisi B',
            'email' => 'techb@fee.test',
            'role' => 'teknisi',
            'is_active' => true,
        ]);
    }

    private function makePendingCustomer(string $code, ?int $salesId = null): Customer
    {
        $customer = Customer::create([
            'company_id' => 1,
            'sales_id' => $salesId,
            'customer_code' => $code,
            'name' => 'Pelanggan ' . $code,
            'area_id' => $this->area->id,
            'area' => $this->area->name,
            'package_id' => $this->package->id,
            'base_amount' => $this->package->price,
            'service_status' => 'berbayar',
            'status' => 'installing',
            'is_audited' => true,
            'registration_date' => '2026-12-01',
        ]);

        DB::table('surveys')->insert([
            'company_id' => 1,
            'customer_id' => $customer->id,
            'surveyor_id' => $this->surveyor->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('technician_schedules')->insert([
            [
                'company_id' => 1,
                'customer_id' => $customer->id,
                'technician_id' => $this->techA->id,
                'type' => 'installation',
                'status' => 'scheduled',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'company_id' => 1,
                'customer_id' => $customer->id,
                'technician_id' => $this->techB->id,
                'type' => 'installation',
                'status' => 'scheduled',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        return $customer;
    }

    public function test_master_fee_config_and_custom_overrides_at_activation(): void
    {
        $this->actingAs($this->admin);

        // 1. Default activation applies MasterFee nominals when no overrides provided
        $custDefault = $this->makePendingCustomer('FEE-DEF-1', $this->employeeSales->id);
        $this->post(route('customers.activate', $custDefault->id), [
            'activation_date' => '2026-12-05',
            'billing_type' => 'prabayar',
            'service_status' => 'berbayar',
            'psb_payment_status' => 'free',
        ])->assertRedirect();

        $this->assertEquals(35000.0, (float) Incentive::where('reference_id', 'booking_cust_' . $custDefault->id)->value('amount'));
        $this->assertEquals(15000.0, (float) Incentive::where('reference_id', 'survey_cust_' . $custDefault->id . '_user_' . $this->surveyor->id)->value('amount'));
        $this->assertEquals(35000.0, (float) Incentive::where('reference_id', 'install_cust_' . $custDefault->id . '_user_' . $this->techA->id)->value('amount'));
        $this->assertEquals(35000.0, (float) Incentive::where('reference_id', 'install_cust_' . $custDefault->id . '_user_' . $this->techB->id)->value('amount'));

        // 2. Custom overrides + selective toggle OFF (booking OFF, survey 25k, pasang 50k)
        $custCustom = $this->makePendingCustomer('FEE-CUS-2', $this->employeeSales->id);
        $this->post(route('customers.activate', $custCustom->id), [
            'activation_date' => '2026-12-05',
            'billing_type' => 'prabayar',
            'service_status' => 'berbayar',
            'psb_payment_status' => 'free',
            'apply_fee_booking' => false,
            'fee_booking_amount' => 35000,
            'apply_fee_survey' => true,
            'fee_survey_amount' => 25000,
            'apply_fee_pasang' => true,
            'fee_pasang_amount' => 50000,
        ])->assertRedirect();

        $this->assertNull(Incentive::where('reference_id', 'booking_cust_' . $custCustom->id)->first());
        $this->assertNull(AffiliateCommission::where('customer_id', $custCustom->id)->where('type', 'booking')->first());
        $this->assertEquals(25000.0, (float) Incentive::where('reference_id', 'survey_cust_' . $custCustom->id . '_user_' . $this->surveyor->id)->value('amount'));
        $this->assertEquals(50000.0, (float) Incentive::where('reference_id', 'install_cust_' . $custCustom->id . '_user_' . $this->techA->id)->value('amount'));
        $this->assertEquals(50000.0, (float) Incentive::where('reference_id', 'install_cust_' . $custCustom->id . '_user_' . $this->techB->id)->value('amount'));

        // 3. External affiliate booking fee override credits exact amount to Affiliate wallet, while survey & pasang toggled OFF
        $custAff = $this->makePendingCustomer('FEE-AFF-3', $this->externalAffiliate->id);
        $this->post(route('customers.activate', $custAff->id), [
            'activation_date' => '2026-12-05',
            'billing_type' => 'prabayar',
            'service_status' => 'berbayar',
            'psb_payment_status' => 'free',
            'apply_fee_booking' => true,
            'fee_booking_amount' => 45000,
            'apply_fee_survey' => false,
            'apply_fee_pasang' => false,
        ])->assertRedirect();

        $affComm = AffiliateCommission::where('customer_id', $custAff->id)->where('type', 'booking')->first();
        $this->assertNotNull($affComm);
        $this->assertEquals(45000.0, (float) $affComm->amount);
        $this->assertEquals(45000.0, (float) AffiliateProfile::where('user_id', $this->externalAffiliate->id)->value('balance'));
        $this->assertEquals(0, Incentive::where('reference_id', 'like', '%_cust_' . $custAff->id . '%')->count());

        // 4. Negative fee amounts rejected by validation
        $custInvalid = $this->makePendingCustomer('FEE-NEG-4', $this->employeeSales->id);
        $this->post(route('customers.activate', $custInvalid->id), [
            'activation_date' => '2026-12-05',
            'fee_booking_amount' => -5000,
        ])->assertSessionHasErrors(['fee_booking_amount']);

        // 5. MasterFee::getFeeNominal returns 0 when all rows of a type are deactivated (is_active = false)
        MasterFee::where('type', 'Fee Survey')->update(['is_active' => false]);
        $this->assertEquals(0.0, MasterFee::getFeeNominal('Fee Survey', 15000));
        $cfg = MasterFee::getActivationFeeConfig(1);
        $this->assertFalse($cfg['survey']['is_active']);
        $this->assertFalse($cfg['survey']['default_apply']);
        $this->assertCount(2, $cfg['pasang']['options']);
    }

    public function test_edit_activation_syncs_pending_fees_and_protects_paid_payroll(): void
    {
        $this->actingAs($this->admin);

        // Activate customer initially with default fees
        $cust = $this->makePendingCustomer('FEE-EDIT-1', $this->employeeSales->id);
        $this->post(route('customers.activate', $cust->id), [
            'activation_date' => '2026-12-05',
            'billing_type' => 'prabayar',
            'service_status' => 'berbayar',
            'psb_payment_status' => 'free',
        ])->assertRedirect();

        // Mark Fee Survey as already paid on payroll (must remain untouched!)
        Incentive::where('reference_id', 'survey_cust_' . $cust->id . '_user_' . $this->surveyor->id)
            ->update(['status' => 'paid']);

        // Edit activation: increase Fee Booking 35k -> 45k, toggle Fee Pasang OFF, try disabling paid Fee Survey (ignored)
        $this->post(route('customers.update-activation', $cust->id), [
            'activation_date' => '2026-12-05',
            'service_status' => 'berbayar',
            'billing_type' => 'prabayar',
            'sync_fees' => true,
            'apply_fee_booking' => true,
            'fee_booking_amount' => 45000,
            'apply_fee_survey' => false,
            'fee_survey_amount' => 0,
            'apply_fee_pasang' => false,
            'fee_pasang_amount' => 0,
        ])->assertRedirect();

        $this->assertEquals(45000.0, (float) Incentive::where('reference_id', 'booking_cust_' . $cust->id)->value('amount'));
        $this->assertEquals(45000.0, (float) AffiliateCommission::where('customer_id', $cust->id)->where('type', 'booking')->value('amount'));
        // Paid survey stays locked
        $this->assertEquals(15000.0, (float) Incentive::where('reference_id', 'survey_cust_' . $cust->id . '_user_' . $this->surveyor->id)->value('amount'));
        // Pending install incentives removed when toggled OFF
        $this->assertEquals(0, Incentive::where('reference_id', 'like', 'install_cust_' . $cust->id . '_user_%')->count());

        // External affiliate edit adjusts wallet balance cleanly
        $custAff = $this->makePendingCustomer('FEE-EDIT-AFF', $this->externalAffiliate->id);
        $this->post(route('customers.activate', $custAff->id), [
            'activation_date' => '2026-12-05',
            'billing_type' => 'prabayar',
            'service_status' => 'berbayar',
            'psb_payment_status' => 'free',
            'apply_fee_booking' => true,
            'fee_booking_amount' => 30000,
            'apply_fee_survey' => false,
            'apply_fee_pasang' => false,
        ])->assertRedirect();

        $this->assertEquals(30000.0, (float) AffiliateProfile::where('user_id', $this->externalAffiliate->id)->value('balance'));

        $this->post(route('customers.update-activation', $custAff->id), [
            'activation_date' => '2026-12-05',
            'service_status' => 'berbayar',
            'billing_type' => 'prabayar',
            'sync_fees' => true,
            'apply_fee_booking' => true,
            'fee_booking_amount' => 50000,
            'apply_fee_survey' => true,
            'fee_survey_amount' => 20000,
            'apply_fee_pasang' => true,
            'fee_pasang_amount' => 40000,
        ])->assertRedirect();

        $this->assertEquals(50000.0, (float) AffiliateProfile::where('user_id', $this->externalAffiliate->id)->value('balance'));
        $this->assertEquals(20000.0, (float) Incentive::where('reference_id', 'survey_cust_' . $custAff->id . '_user_' . $this->surveyor->id)->value('amount'));
        $this->assertEquals(40000.0, (float) Incentive::where('reference_id', 'install_cust_' . $custAff->id . '_user_' . $this->techA->id)->value('amount'));
    }

    public function test_payout_mode_immediate_vs_payroll_disbursement_and_revert(): void
    {
        $this->actingAs($this->admin);

        DB::table('expense_categories')->insert([
            'company_id' => 1,
            'name' => 'Insentif Teknisi & Sales',
            'code' => 'INS',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. Mixed payout at activation: Booking = payroll ('pending'), Survey & Pasang = immediate ('ready_to_disburse' - NO Expense until Finance validates!)
        $cust = $this->makePendingCustomer('PAYOUT-1', $this->employeeSales->id);
        $this->post(route('customers.activate', $cust->id), [
            'activation_date' => '2026-12-05',
            'billing_type' => 'prabayar',
            'service_status' => 'berbayar',
            'psb_payment_status' => 'free',
            'fee_booking_payout' => 'payroll',
            'fee_survey_payout' => 'immediate',
            'fee_pasang_payout' => 'immediate',
        ])->assertRedirect();

        $bookingInc = Incentive::where('reference_id', 'booking_cust_' . $cust->id)->first();
        $this->assertNotNull($bookingInc);
        $this->assertEquals('pending', $bookingInc->status);
        $this->assertEquals('payroll', $bookingInc->payout_mode);
        $this->assertNull($bookingInc->expense_id);
        $this->assertEquals('payroll', AffiliateCommission::where('customer_id', $cust->id)->where('type', 'booking')->value('status'));

        $surveyInc = Incentive::where('reference_id', 'survey_cust_' . $cust->id . '_user_' . $this->surveyor->id)->first();
        $this->assertNotNull($surveyInc);
        $this->assertEquals('ready_to_disburse', $surveyInc->status);
        $this->assertEquals('immediate', $surveyInc->payout_mode);
        $this->assertNull($surveyInc->expense_id);
        $this->assertNull($surveyInc->disbursed_at);

        $techAInc = Incentive::where('reference_id', 'install_cust_' . $cust->id . '_user_' . $this->techA->id)->first();
        $techBInc = Incentive::where('reference_id', 'install_cust_' . $cust->id . '_user_' . $this->techB->id)->first();
        $this->assertEquals('ready_to_disburse', $techAInc->status);
        $this->assertEquals('ready_to_disburse', $techBInc->status);

        // Zero expenses in Buku Kas Global yet before Finance validation!
        $this->assertEquals(0, Expense::count());

        // 2. While still unvalidated ('pending' / 'ready_to_disburse'), updateActivation can freely convert Booking 'pending' -> 'ready_to_disburse' & edit Survey nominal
        $this->post(route('customers.update-activation', $cust->id), [
            'activation_date' => '2026-12-05',
            'service_status' => 'berbayar',
            'billing_type' => 'prabayar',
            'sync_fees' => true,
            'apply_fee_booking' => true,
            'fee_booking_amount' => 40000,
            'fee_booking_payout' => 'immediate',
            'apply_fee_survey' => true,
            'fee_survey_amount' => 20000,
            'fee_survey_payout' => 'immediate',
            'apply_fee_pasang' => true,
            'fee_pasang_amount' => 35000,
            'fee_pasang_payout' => 'immediate',
        ])->assertRedirect();

        $bookingInc->refresh();
        $surveyInc->refresh();
        $this->assertEquals('ready_to_disburse', $bookingInc->status);
        $this->assertEquals('immediate', $bookingInc->payout_mode);
        $this->assertEquals(40000.0, (float) $bookingInc->amount);
        $this->assertEquals(20000.0, (float) $surveyInc->amount);
        $this->assertEquals(0, Expense::count());

        // 3. Finance validates & disburses all 4 'ready_to_disburse' incentives via Insentif & Potongan -> Buku Kas Umum!
        $this->post(route('insentif-potongan.disburse'), [
            'ids' => [
                'inc_' . $bookingInc->id,
                'inc_' . $surveyInc->id,
                'inc_' . $techAInc->id,
                'inc_' . $techBInc->id,
            ],
            'disburse_date' => '2026-12-06',
        ])->assertRedirect();

        $bookingInc->refresh();
        $surveyInc->refresh();
        $techAInc->refresh();
        $techBInc->refresh();

        $this->assertEquals('paid', $bookingInc->status);
        $this->assertEquals('paid', $surveyInc->status);
        $this->assertEquals('paid', $techAInc->status);
        $this->assertEquals('paid', $techBInc->status);
        $this->assertEquals('2026-12-06', $bookingInc->disbursed_at->toDateString());
        $this->assertNotNull($bookingInc->expense_id);
        $this->assertEquals('approved', AffiliateCommission::where('customer_id', $cust->id)->where('type', 'booking')->value('status'));

        // 4 expenses recorded (40k + 20k + 35k + 35k = 130k)
        $this->assertEquals(4, Expense::count());
        $this->assertEquals(130000.0, (float) Expense::sum('amount'));

        // Attempting to modify already-paid fees via updateActivation or re-disburse must NOT double-pay!
        $this->post(route('customers.update-activation', $cust->id), [
            'activation_date' => '2026-12-05',
            'service_status' => 'berbayar',
            'billing_type' => 'prabayar',
            'sync_fees' => true,
            'apply_fee_booking' => false,
            'apply_fee_survey' => false,
            'apply_fee_pasang' => false,
        ])->assertRedirect();

        $this->post(route('insentif-potongan.disburse'), [
            'ids' => ['inc_' . $bookingInc->id],
            'disburse_date' => '2026-12-07',
        ])->assertRedirect();

        $this->assertEquals(4, Expense::count());
        $this->assertEquals('paid', $bookingInc->fresh()->status);

        // 4. MasterFee default payout_mode = 'immediate' creates 'ready_to_disburse' automatically when fee_*_payout = 'default'
        MasterFee::where('type', 'Fee Survey')->update(['payout_mode' => 'immediate']);
        $custMaster = $this->makePendingCustomer('PAYOUT-MST-2', $this->employeeSales->id);
        $this->post(route('customers.activate', $custMaster->id), [
            'activation_date' => '2026-12-05',
            'billing_type' => 'prabayar',
            'service_status' => 'berbayar',
            'psb_payment_status' => 'free',
            'fee_booking_payout' => 'default',
            'fee_survey_payout' => 'default',
            'fee_pasang_payout' => 'default',
        ])->assertRedirect();

        $this->assertEquals('pending', Incentive::where('reference_id', 'booking_cust_' . $custMaster->id)->value('status'));
        $this->assertEquals('ready_to_disburse', Incentive::where('reference_id', 'survey_cust_' . $custMaster->id . '_user_' . $this->surveyor->id)->value('status'));
        $this->assertEquals('pending', Incentive::where('reference_id', 'install_cust_' . $custMaster->id . '_user_' . $this->techA->id)->value('status'));

        // 5. Deleting linked Expense reverts immediate incentive cleanly back to 'ready_to_disburse' (NOT monthly payroll!)
        $bookingExpense = Expense::find($bookingInc->expense_id);
        $this->delete(route('expenses.destroy', $bookingExpense->id))->assertRedirect();
        $bookingInc->refresh();
        $this->assertEquals('ready_to_disburse', $bookingInc->status);
        $this->assertEquals('immediate', $bookingInc->payout_mode);
        $this->assertNull($bookingInc->expense_id);
        $this->assertNull($bookingInc->disbursed_at);
        $this->assertEquals('payroll', AffiliateCommission::where('customer_id', $cust->id)->where('type', 'booking')->value('status'));
    }
}
