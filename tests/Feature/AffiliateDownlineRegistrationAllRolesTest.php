<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureCompanyModule;
use App\Models\AffiliateProfile;
use App\Models\Customer;
use App\Models\Reseller;
use App\Models\User;
use App\Services\AffiliateService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AffiliateDownlineRegistrationAllRolesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
            'app.timezone' => 'Asia/Jakarta',
        ]);
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->boolean('is_holding')->default(true);
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('active');
            $t->json('enabled_modules')->nullable();
            $t->json('allowed_modules')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('company_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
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

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('area_user', function (Blueprint $t) {
            $t->unsignedBigInteger('area_id');
            $t->unsignedBigInteger('user_id');
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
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

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone', 30)->nullable();
            $t->string('password');
            $t->string('role')->default('customer');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->text('address')->nullable();
            $t->decimal('base_salary', 15, 2)->default(0);
            $t->string('bank_name')->nullable();
            $t->string('bank_account_number')->nullable();
            $t->string('bank_account_holder')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('is_on_duty')->default(false);
            $t->json('accessible_areas')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('sales_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('area')->nullable();
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->text('address')->nullable();
            $t->string('status')->default('active');
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->timestamp('billing_isolated_at')->nullable();
            $t->timestamp('billing_manual_active_at')->nullable();
            $t->boolean('billing_isolation_pending')->default(false);
            $t->boolean('is_reseller')->default(false);
            $t->boolean('is_migrated')->default(false);
            $t->date('activation_date')->nullable();
            $t->date('registration_date')->nullable();
            $t->timestamps();
        });

        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('outlet_name')->nullable();
            $t->decimal('balance', 15, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->string('tier')->default('regular');
            $t->boolean('can_sell_vouchers')->nullable();
            $t->boolean('can_pay_bills')->nullable();
            $t->json('allowed_voucher_profile_ids')->nullable();
            $t->unsignedBigInteger('parent_id')->nullable();
            $t->string('referral_code')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('affiliate_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->unique();
            $t->string('referral_code')->unique();
            $t->unsignedBigInteger('upline_id')->nullable();
            $t->string('whatsapp')->nullable();
            $t->text('address')->nullable();
            $t->string('bank_name')->nullable();
            $t->string('bank_account_number')->nullable();
            $t->string('bank_account_holder')->nullable();
            $t->integer('balance')->default(0);
            $t->integer('total_earned')->default(0);
            $t->integer('total_withdrawn')->default(0);
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('user_name')->nullable();
            $t->string('role')->nullable();
            $t->string('action')->nullable();
            $t->string('entity_type')->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->text('status_before')->nullable();
            $t->text('status_after')->nullable();
            $t->text('notes')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });

        DB::table('companies')->insert([
            [
                'id' => 1,
                'name' => 'VIRUZS Pusat',
                'is_holding' => 1,
                'is_active' => 1,
                'status' => 'active',
                'allowed_modules' => json_encode(['affiliates', 'resellers', 'vouchers', 'customer_portal']),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 2,
                'name' => 'Mitra Net Cabang',
                'is_holding' => 0,
                'is_active' => 1,
                'status' => 'active',
                'allowed_modules' => json_encode(['affiliates', 'resellers', 'vouchers', 'customer_portal']),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        DB::table('company_settings')->insert([
            'company_id' => 2,
            'key' => 'affiliate_customer_booking_enabled',
            'value' => '1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('areas')->insert([
            [
                'id' => 1,
                'company_id' => 1,
                'name' => 'Desa Sirnajaya',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 2,
                'company_id' => 2,
                'name' => 'Cabang Barat',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->withoutMiddleware([
            EnsureCompanyModule::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class,
        ]);
    }

    public function test_all_six_account_types_can_register_affiliate_downline_independently_and_immediately_active(): void
    {
        // 1. Reseller Voucher
        $resellerUser = User::create([
            'company_id' => 1,
            'name' => 'Sponsor Reseller',
            'email' => 'reseller.sponsor@isp.local',
            'phone' => '081200000001',
            'password' => 'Pass1234',
            'role' => 'reseller',
            'area_id' => 1,
            'is_active' => true,
        ]);
        Reseller::create([
            'company_id' => 1,
            'user_id' => $resellerUser->id,
            'outlet_name' => 'Konter Reseller',
            'tier' => 'regular',
            'can_sell_vouchers' => true,
            'can_pay_bills' => false,
            'is_active' => true,
            'status' => 'active',
        ]);

        // 2. Loket Biller
        $billerUser = User::create([
            'company_id' => 1,
            'name' => 'Sponsor Biller',
            'email' => 'biller.sponsor@isp.local',
            'phone' => '081200000002',
            'password' => 'Pass1234',
            'role' => 'biller',
            'area_id' => 1,
            'is_active' => true,
        ]);
        Reseller::create([
            'company_id' => 1,
            'user_id' => $billerUser->id,
            'outlet_name' => 'Loket Biller',
            'tier' => 'regular',
            'can_sell_vouchers' => false,
            'can_pay_bills' => true,
            'is_active' => true,
            'status' => 'active',
        ]);

        // 3. Reseller + Biller
        $comboUser = User::create([
            'company_id' => 1,
            'name' => 'Sponsor Reseller Biller',
            'email' => 'combo.sponsor@isp.local',
            'phone' => '081200000003',
            'password' => 'Pass1234',
            'role' => 'reseller',
            'area_id' => 1,
            'is_active' => true,
        ]);
        Reseller::create([
            'company_id' => 1,
            'user_id' => $comboUser->id,
            'outlet_name' => 'Konter Combo',
            'tier' => 'regular',
            'can_sell_vouchers' => true,
            'can_pay_bills' => true,
            'is_active' => true,
            'status' => 'active',
        ]);

        // 4. Master Biller (di cabang Mitra company_id = 2 untuk sekalian uji isolasi tenant!)
        $masterUser = User::create([
            'company_id' => 2,
            'name' => 'Sponsor Master Biller',
            'email' => 'master.sponsor@isp.local',
            'phone' => '081200000004',
            'password' => 'Pass1234',
            'role' => 'reseller',
            'area_id' => 2,
            'is_active' => true,
        ]);
        Reseller::create([
            'company_id' => 2,
            'user_id' => $masterUser->id,
            'outlet_name' => 'Master Cabang',
            'tier' => 'master',
            'can_sell_vouchers' => true,
            'can_pay_bills' => true,
            'is_active' => true,
            'status' => 'active',
        ]);

        // 5. Portal Pelanggan (aktif di cabang Mitra company_id = 2)
        $customerUser = User::create([
            'company_id' => 2,
            'name' => 'Sponsor Pelanggan',
            'email' => 'pelanggan.sponsor@isp.local',
            'phone' => '081200000005',
            'password' => 'Pass1234',
            'role' => 'customer',
            'area_id' => 2,
            'is_active' => true,
        ]);
        Customer::create([
            'company_id' => 2,
            'user_id' => $customerUser->id,
            'area_id' => 2,
            'name' => 'Sponsor Pelanggan',
            'email' => 'pelanggan.sponsor@isp.local',
            'phone' => '081200000005',
            'status' => 'active',
        ]);

        // 6. Karyawan (Teknisi terdaftar di tabel employees)
        $employeeUser = User::create([
            'company_id' => 1,
            'name' => 'Sponsor Karyawan Teknisi',
            'email' => 'teknisi.sponsor@isp.local',
            'phone' => '081200000006',
            'password' => 'Pass1234',
            'role' => 'teknisi',
            'area_id' => 1,
            'base_salary' => 3000000,
            'is_active' => true,
        ]);
        DB::table('employees')->insert([
            'company_id' => 1,
            'name' => 'Sponsor Karyawan Teknisi',
            'email' => 'teknisi.sponsor@isp.local',
            'phone' => '081200000006',
            'position' => 'Teknisi',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $sponsors = [
            ['user' => $resellerUser, 'expected_company' => 1, 'expected_area' => 1, 'dl_email' => 'dl.reseller@isp.local', 'bank' => true],
            ['user' => $billerUser, 'expected_company' => 1, 'expected_area' => 1, 'dl_email' => 'dl.biller@isp.local', 'bank' => false],
            ['user' => $comboUser, 'expected_company' => 1, 'expected_area' => 1, 'dl_email' => 'dl.combo@isp.local', 'bank' => true],
            ['user' => $masterUser, 'expected_company' => 2, 'expected_area' => 2, 'dl_email' => 'dl.master@isp.local', 'bank' => false],
            ['user' => $customerUser, 'expected_company' => 2, 'expected_area' => 2, 'dl_email' => 'dl.customer@isp.local', 'bank' => true],
            ['user' => $employeeUser, 'expected_company' => 1, 'expected_area' => 1, 'dl_email' => 'dl.employee@isp.local', 'bank' => false],
        ];

        foreach ($sponsors as $idx => $item) {
            /** @var User $sponsor */
            $sponsor = $item['user'];
            $payload = [
                'name' => 'Downline Dari ' . $sponsor->name,
                'phone' => '08571234567' . $idx,
                'email' => strtoupper($item['dl_email']), // uji normalisasi lowercase
                'password' => 'Mitra7788',
                'address' => 'Jl. Test No. ' . ($idx + 1),
            ];
            if ($item['bank']) {
                $payload['bank_name'] = 'BCA';
                $payload['bank_account_number'] = '123456789' . $idx;
                $payload['bank_account_holder'] = 'Holder ' . $idx;
            }

            $resp = $this->actingAs($sponsor)
                ->from('/affiliate/dashboard?tab=downlines')
                ->post('/affiliate/register-downline', $payload);

            $resp->assertRedirect('/affiliate/dashboard?tab=downlines');
            $resp->assertSessionHasNoErrors();
            $resp->assertSessionHas('created_affiliate_downline');

            $dlUser = User::where('email', $item['dl_email'])->first();
            $this->assertNotNull($dlUser, "Downline untuk {$sponsor->email} gagal dibuat.");
            $this->assertTrue((bool) $dlUser->is_active);
            $this->assertSame('affiliate', $dlUser->role);
            $this->assertSame($item['expected_company'], (int) $dlUser->company_id);
            $this->assertSame($item['expected_area'], (int) $dlUser->area_id);
            $this->assertTrue(Hash::check('Mitra7788', $dlUser->password));

            $dlProfile = AffiliateProfile::where('user_id', $dlUser->id)->first();
            $this->assertNotNull($dlProfile);
            $this->assertSame('active', $dlProfile->status);
            $this->assertSame((int) $sponsor->id, (int) $dlProfile->upline_id);
            $this->assertNotEmpty($dlProfile->referral_code);

            // Pastikan sponsor summary akurat menghitung downline L1
            $summary = AffiliateService::getQuickDownlinesSummary($sponsor, $item['expected_company']);
            $this->assertSame(1, $summary['downlines_l1_count']);
            $this->assertSame(0, $summary['downlines_l2_count']);
            $this->assertSame(1, $summary['total_downlines']);
        }

        // Uji rantai Level 2: Downline milik Karyawan mendaftarkan downline sendiri
        $l1Downline = User::where('email', 'dl.employee@isp.local')->firstOrFail();
        $l2Resp = $this->actingAs($l1Downline)
            ->from('/affiliate/dashboard?tab=downlines')
            ->post('/affiliate/register-downline', [
                'name' => 'Downline Level 2',
                'phone' => '085700009999',
                'email' => 'dl.level2@isp.local',
                'password' => 'Level2Pass',
            ]);
        $l2Resp->assertSessionHasNoErrors();
        $l2User = User::where('email', 'dl.level2@isp.local')->firstOrFail();
        $l2Profile = AffiliateProfile::where('user_id', $l2User->id)->firstOrFail();
        $this->assertSame((int) $l1Downline->id, (int) $l2Profile->upline_id);

        $empSummary = AffiliateService::getQuickDownlinesSummary($employeeUser, 1);
        $this->assertSame(1, $empSummary['downlines_l1_count']);
        $this->assertSame(1, $empSummary['downlines_l2_count']);
        $this->assertSame(2, $empSummary['total_downlines']);
    }

    public function test_validation_guards_and_suspended_sponsor_are_enforced(): void
    {
        $terminatedCustomerUser = User::create([
            'company_id' => 1,
            'name' => 'Ex Pelanggan',
            'email' => 'terminated@isp.local',
            'phone' => '081200000099',
            'password' => 'Pass1234',
            'role' => 'customer',
            'is_active' => true,
        ]);
        Customer::create([
            'company_id' => 1,
            'user_id' => $terminatedCustomerUser->id,
            'name' => 'Ex Pelanggan',
            'email' => 'terminated@isp.local',
            'phone' => '081200000099',
            'status' => 'terminated',
        ]);

        // 1. Pelanggan terminated ditolak oleh EnsureAffiliatePortalAccess (403)
        $this->actingAs($terminatedCustomerUser)
            ->post('/affiliate/register-downline', [
                'name' => 'Ilegal DL',
                'phone' => '081211119999',
                'email' => 'ilegal.dl@isp.local',
                'password' => 'Pass1234',
            ])
            ->assertForbidden();

        $activeUser = User::create([
            'company_id' => 1,
            'name' => 'Active Reseller',
            'email' => 'active.res@isp.local',
            'phone' => '081200000077',
            'password' => 'Pass1234',
            'role' => 'reseller',
            'is_active' => true,
        ]);
        Reseller::create([
            'company_id' => 1,
            'user_id' => $activeUser->id,
            'tier' => 'regular',
            'is_active' => true,
            'status' => 'active',
        ]);

        // 2. Email duplikat ditolak
        $this->actingAs($activeUser)
            ->post('/affiliate/register-downline', [
                'name' => 'Dup Email',
                'phone' => '081211118888',
                'email' => 'active.res@isp.local',
                'password' => 'Pass1234',
            ])
            ->assertSessionHasErrors('email');

        // 3. Pilih Bank tanpa Nomor Rekening ditolak
        $this->actingAs($activeUser)
            ->post('/affiliate/register-downline', [
                'name' => 'Bank Missing Number',
                'phone' => '081211117777',
                'email' => 'missing.rek@isp.local',
                'password' => 'Pass1234',
                'bank_name' => 'BCA',
            ])
            ->assertSessionHasErrors('bank_account_number');

        // 4. Sponsor dengan AffiliateProfile suspended ditolak
        AffiliateService::ensureAffiliateProfile($activeUser)->update(['status' => 'suspended']);
        $this->actingAs($activeUser)
            ->post('/affiliate/register-downline', [
                'name' => 'Blocked Sponsor DL',
                'phone' => '081211116666',
                'email' => 'blocked.sponsor@isp.local',
                'password' => 'Pass1234',
            ])
            ->assertSessionHasErrors('name');
        $this->assertNull(User::where('email', 'blocked.sponsor@isp.local')->first());
    }
}
