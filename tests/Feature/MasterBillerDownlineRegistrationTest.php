<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureCompanyModule;
use App\Models\Reseller;
use App\Models\ResellerTransaction;
use App\Models\User;
use App\Models\VoucherProfile;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class MasterBillerDownlineRegistrationTest extends TestCase
{
    protected User $masterUser;
    protected Reseller $masterReseller;
    protected VoucherProfile $profileA;
    protected VoucherProfile $profileB;
    protected VoucherProfile $profileC;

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
            $t->json('enabled_modules')->nullable();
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

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone', 30)->nullable();
            $t->string('password');
            $t->string('role')->default('reseller');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->text('address')->nullable();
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
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->text('address')->nullable();
            $t->boolean('is_reseller')->default(false);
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
            $t->decimal('override_fee', 15, 2)->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('reseller_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('reseller_id');
            $t->string('type');
            $t->decimal('amount', 15, 2);
            $t->string('description')->nullable();
            $t->string('reference_id')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });

        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->decimal('price', 15, 2)->default(0);
            $t->decimal('fee_admin', 15, 2)->default(0);
            $t->decimal('fee_reseller', 15, 2)->default(0);
            $t->decimal('fee_partner', 15, 2)->default(0);
            $t->string('duration')->default('12h');
            $t->string('limit_rate')->nullable();
            $t->integer('shared_users')->default(1);
            $t->boolean('is_customer_free')->default(false);
            $t->boolean('is_public_hotspot')->default(true);
            $t->boolean('require_kasbon')->default(false);
            $t->text('description')->nullable();
            $t->timestamps();
        });

        Schema::create('reseller_voucher_profiles', function (Blueprint $t) {
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('voucher_profile_id');
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('action')->nullable();
            $t->string('auditable_type')->nullable();
            $t->unsignedBigInteger('auditable_id')->nullable();
            $t->text('old_values')->nullable();
            $t->text('new_values')->nullable();
            $t->text('description')->nullable();
            $t->string('ip_address')->nullable();
            $t->string('user_agent')->nullable();
            $t->timestamps();
        });

        DB::table('companies')->insert([
            'id' => 1,
            'name' => 'VIRUZS Pusat',
            'is_holding' => 1,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('areas')->insert([
            'id' => 1,
            'company_id' => 1,
            'name' => 'Desa Sirnajaya',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $resellerRoleId = DB::table('roles')->insertGetId([
            'company_id' => 1,
            'name' => 'reseller',
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->profileA = VoucherProfile::create([
            'name' => '5 JAM',
            'price' => 3000,
            'fee_reseller' => 1000,
            'duration' => '5h',
        ]);

        $this->profileB = VoucherProfile::create([
            'name' => '12 JAM',
            'price' => 5000,
            'fee_reseller' => 1000,
            'duration' => '12h',
        ]);

        $this->profileC = VoucherProfile::create([
            'name' => '30 HARI EKSKLUSIF KANTOR',
            'price' => 60000,
            'fee_reseller' => 10000,
            'duration' => '30d',
        ]);

        $this->masterUser = User::create([
            'company_id' => 1,
            'name' => 'Haji Deden (Master Sirnajaya)',
            'email' => 'master.deden@isp.local',
            'phone' => '081211112222',
            'password' => 'Master123',
            'role' => 'reseller',
            'area_id' => 1,
            'address' => 'Sirnajaya Pusat',
            'is_active' => true,
        ]);

        DB::table('model_has_roles')->insert([
            'role_id' => $resellerRoleId,
            'model_type' => User::class,
            'model_id' => $this->masterUser->id,
        ]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Master Biller hanya diizinkan menjual profileA dan profileB (profileC tidak termasuk)
        $restrictedIds = [$this->profileA->id, $this->profileB->id];
        $this->masterUser->voucherProfiles()->sync($restrictedIds);

        $this->masterReseller = Reseller::create([
            'company_id' => 1,
            'user_id' => $this->masterUser->id,
            'outlet_name' => 'Master Sirnajaya',
            'balance' => 500000,
            'is_active' => true,
            'tier' => 'master',
            'can_sell_vouchers' => true,
            'can_pay_bills' => true,
            'allowed_voucher_profile_ids' => $restrictedIds,
            'referral_code' => 'MSTR-TEST1',
            'status' => 'active',
        ]);

        $this->withoutMiddleware([
            EnsureCompanyModule::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class,
        ]);
    }

    public function test_master_biller_can_register_reseller_biller_reseller_and_biller_immediately_active_with_matching_voucher_profiles(): void
    {
        $this->withoutMiddleware(EnsureCompanyModule::class);

        $cases = [
            [
                'partner_type' => 'reseller',
                'email' => 'rina.voucher@isp.local',
                'store_name' => 'Warung Rina',
                'expected_sell' => true,
                'expected_pay' => false,
            ],
            [
                'partner_type' => 'biller_reseller',
                'email' => 'agus.komplit@isp.local',
                'store_name' => 'Agus Cell & Loket',
                'expected_sell' => true,
                'expected_pay' => true,
            ],
            [
                'partner_type' => 'biller',
                'email' => 'siti.loket@isp.local',
                'store_name' => 'Loket Pembayaran Siti',
                'expected_sell' => false,
                'expected_pay' => true,
            ],
        ];

        foreach ($cases as $idx => $case) {
            $response = $this->actingAs($this->masterUser)
                ->from('/client-area/dashboard')
                ->post('/client-area/register-downline', [
                    'partner_type' => $case['partner_type'],
                    'name' => 'Pemilik ' . ($idx + 1),
                    'store_name' => $case['store_name'],
                    'phone' => '08123333444' . $idx,
                    'area_id' => 1,
                    'email' => $case['email'],
                    'password' => 'Mitra1234',
                    'address' => 'Jl. Sirnajaya No. ' . ($idx + 1),
                    'initial_balance' => 0,
                ]);

            $response->assertRedirect('/client-area/dashboard');
            $response->assertSessionHasNoErrors();
            $response->assertSessionHas('created_downline');

            $downlineUser = User::where('email', $case['email'])->first();
            $this->assertNotNull($downlineUser);
            $this->assertTrue((bool) $downlineUser->is_active);
            $this->assertTrue(Hash::check('Mitra1234', $downlineUser->password));

            $downlineReseller = Reseller::withoutGlobalScopes()->where('user_id', $downlineUser->id)->first();
            $this->assertNotNull($downlineReseller);
            $this->assertTrue((bool) $downlineReseller->is_active);
            $this->assertSame('active', $downlineReseller->status);
            $this->assertSame('regular', $downlineReseller->tier);
            $this->assertSame((int) $this->masterReseller->id, (int) $downlineReseller->parent_id);
            $this->assertSame($case['expected_sell'], (bool) $downlineReseller->can_sell_vouchers);
            $this->assertSame($case['expected_pay'], (bool) $downlineReseller->can_pay_bills);

            // Profil voucher yang dijual 100% sama dengan Master Biller ([profileA, profileB], tanpa profileC)
            $expectedIds = [$this->profileA->id, $this->profileB->id];
            $this->assertSame($expectedIds, array_map('intval', $downlineReseller->allowed_voucher_profile_ids));

            $allowedProfiles = VoucherProfile::allowedForResellerUser($downlineUser);
            $this->assertSame($expectedIds, $allowedProfiles->pluck('id')->map(fn ($v) => (int) $v)->values()->all());
            $this->assertFalse(VoucherProfile::isAllowedForResellerUser($downlineUser, $this->profileC->id));
        }
    }

    public function test_optional_initial_balance_transfers_atomically_with_bonus_fee_and_rejects_insufficient_balance(): void
    {
        $this->withoutMiddleware(EnsureCompanyModule::class);

        // 1. Sukses dengan saldo awal Rp 100.000 (default fee bonus 1% = Rp 1.000)
        $resp = $this->actingAs($this->masterUser)
            ->from('/client-area/dashboard')
            ->post('/client-area/register-downline', [
                'partner_type' => 'biller_reseller',
                'name' => 'Ujang Konter',
                'store_name' => 'Ujang Reload',
                'phone' => '081299998888',
                'email' => 'ujang.reload@isp.local',
                'password' => 'Ujang123',
                'address' => 'Kampung Baru',
                'initial_balance' => 100000,
            ]);

        $resp->assertRedirect('/client-area/dashboard');
        $resp->assertSessionHasNoErrors();

        $this->masterReseller->refresh();
        $ujangUser = User::where('email', 'ujang.reload@isp.local')->firstOrFail();
        $ujangReseller = Reseller::withoutGlobalScopes()->where('user_id', $ujangUser->id)->firstOrFail();

        $this->assertEquals(100000.0, (float) $ujangReseller->balance);
        // 500.000 - 100.000 + 1.000 (1% bonus fee) = 401.000
        $this->assertEquals(401000.0, (float) $this->masterReseller->balance);
        $this->assertEquals(2, ResellerTransaction::where('reseller_id', $this->masterReseller->id)->count());
        $this->assertEquals(1, ResellerTransaction::where('reseller_id', $ujangReseller->id)->count());

        // 2. Gagal jika saldo awal melebihi sisa saldo Master Biller (tidak boleh membuat User yatim)
        $failResp = $this->actingAs($this->masterUser)
            ->from('/client-area/dashboard')
            ->post('/client-area/register-downline', [
                'partner_type' => 'reseller',
                'name' => 'Gagal Saldo',
                'store_name' => 'Konter Gagal',
                'phone' => '081277776666',
                'email' => 'gagal.saldo@isp.local',
                'password' => 'Gagal123',
                'address' => 'Kampung Lama',
                'initial_balance' => 900000,
            ]);

        $failResp->assertSessionHasErrors('initial_balance');
        $this->assertNull(User::where('email', 'gagal.saldo@isp.local')->first());
    }

    public function test_regular_reseller_cannot_register_downline_and_master_profile_updates_propagate_to_downlines(): void
    {
        $this->withoutMiddleware(EnsureCompanyModule::class);

        // Buat 1 downline lewat Master Biller
        $this->actingAs($this->masterUser)
            ->from('/client-area/dashboard')
            ->post('/client-area/register-downline', [
                'partner_type' => 'reseller',
                'name' => 'Deni Sub',
                'store_name' => 'Deni Hotspot',
                'phone' => '081255554444',
                'email' => 'deni.sub@isp.local',
                'password' => 'Deni1234',
                'address' => 'Blok C',
                'initial_balance' => 0,
            ])->assertSessionHasNoErrors();

        $deniUser = User::where('email', 'deni.sub@isp.local')->firstOrFail();

        // Downline (tier regular) mencoba mendaftarkan downline lain -> ditolak!
        $blockedResp = $this->actingAs($deniUser)
            ->from('/client-area/dashboard')
            ->post('/client-area/register-downline', [
                'partner_type' => 'reseller',
                'name' => 'Ilegal Sub',
                'phone' => '081200001111',
                'email' => 'ilegal@isp.local',
                'password' => 'Ilegal123',
                'address' => 'Blok Z',
            ]);

        $blockedResp->assertRedirect('/client-area/dashboard');
        $blockedResp->assertSessionHas('error');
        $this->assertNull(User::where('email', 'ilegal@isp.local')->first());

        // Ketika profil voucher Master Biller diubah oleh Admin (misal ditambah profileC), downline otomatis ikut sinkron
        $newMasterProfileIds = [$this->profileB->id, $this->profileC->id];
        $this->masterReseller->update(['allowed_voucher_profile_ids' => $newMasterProfileIds]);
        $this->masterUser->voucherProfiles()->sync($newMasterProfileIds);
        $this->masterReseller->syncDownlinesVoucherProfiles($newMasterProfileIds);

        $deniAllowed = VoucherProfile::allowedForResellerUser($deniUser->fresh())
            ->pluck('id')
            ->map(fn ($v) => (int) $v)
            ->values()
            ->all();

        $this->assertSame($newMasterProfileIds, $deniAllowed);
    }
}
