<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Ont;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class CustomerAreaAuditTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance('env', 'testing');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'radius.connection' => 'sqlite',
            'radius.enabled' => false,
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);
        DB::purge('sqlite');

        $this->withoutMiddleware(HandleInertiaRequests::class);

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name')->default('Test ISP');
            $t->string('brand_name')->nullable();
            $t->string('code')->nullable();
            $t->string('phone')->nullable();
            $t->string('status')->default('active');
            $t->boolean('is_holding')->default(true);
            $t->json('settings')->nullable();
            $t->json('allowed_modules')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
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

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password')->nullable();
            $t->string('remember_token', 100)->nullable();
            $t->string('role')->default('customer');
            $t->boolean('is_active')->default(true);
            $t->boolean('is_on_duty')->default(false);
            $t->timestamps();
        });

        (require base_path('database/migrations/2026_09_29_182032_create_permission_tables.php'))->up();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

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
            $t->integer('speed_mbps')->default(20);
            $t->integer('price')->default(150000);
            $t->text('description')->nullable();
            $t->string('service_type')->default('pppoe');
            $t->integer('shared_device')->default(1);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('customer_code')->unique();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->text('address')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('area')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->integer('base_amount')->nullable();
            $t->string('status')->default('active');
            $t->string('service_status')->default('berbayar');
            $t->string('billing_type')->default('pascabayar');
            $t->boolean('connection_disabled')->default(false);
            $t->timestamp('billing_isolated_at')->nullable();
            $t->date('registration_date')->nullable();
            $t->date('activation_date')->nullable();
            $t->text('notes')->nullable();
            $t->text('cancel_reason')->nullable();
            $t->text('psb_notes')->nullable();
            $t->string('identity_photo')->nullable();
            $t->string('house_photo')->nullable();
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->boolean('is_reseller')->default(false);
            $t->timestamps();
        });

        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id');
            $t->string('ont_id')->nullable();
            $t->string('sn')->nullable();
            $t->string('merk_type')->nullable();
            $t->string('wifi_ssid')->nullable();
            $t->string('wifi_password')->nullable();
            $t->string('pppoe_user')->nullable();
            $t->string('pppoe_password')->nullable();
            $t->string('login_user')->nullable();
            $t->string('login_password')->nullable();
            $t->boolean('free_hotspot')->default(false);
            $t->string('hotspot_user')->nullable();
            $t->string('hotspot_password')->nullable();
            $t->string('status')->default('online');
            $t->timestamps();
        });

        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->string('name')->default('Free');
            $t->boolean('is_customer_free')->default(false);
            $t->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('voucher_profile_id')->nullable();
            $t->string('code')->nullable();
            $t->string('username')->nullable();
            $t->string('password')->nullable();
            $t->boolean('is_free')->default(false);
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('available');
            $t->timestamps();
        });

        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('outlet_name')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('reseller_id')->nullable();
            $t->string('invoice_number')->unique();
            $t->integer('period_month')->default(12);
            $t->integer('period_year')->default(2026);
            $t->integer('amount')->default(150000);
            $t->date('issued_date')->nullable();
            $t->date('due_date')->nullable();
            $t->timestamp('isolation_at')->nullable();
            $t->string('status')->default('unpaid');
            $t->boolean('is_prorata')->default(false);
            $t->boolean('is_reseller_balance')->default(false);
            $t->text('notes')->nullable();
            $t->string('payment_ref')->nullable();
            $t->string('payment_url')->nullable();
            $t->string('payment_channel')->nullable();
            $t->text('payment_gateway_payload')->nullable();
            $t->string('promise_proof_photo')->nullable();
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('invoice_id');
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->integer('amount');
            $t->string('payment_method')->default('qris');
            $t->string('payment_channel')->nullable();
            $t->string('status')->default('verified');
            $t->string('reference_number')->nullable();
            $t->text('notes')->nullable();
            $t->string('proof_image')->nullable();
            $t->unsignedBigInteger('collected_by')->nullable();
            $t->timestamp('payment_date')->nullable();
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
            $t->text('notes')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });

        DB::table('companies')->insert([
            'id' => 1,
            'name' => 'PT Viruzs Net',
            'brand_name' => 'VIRUZS',
            'phone' => '081299990000',
            'status' => 'active',
            'is_holding' => true,
        ]);

        DB::table('areas')->insert(['id' => 1, 'company_id' => 1, 'name' => 'BC 2']);
        DB::table('internet_packages')->insert([
            'id' => 1,
            'company_id' => 1,
            'name' => 'INTERNET HEBAT 20 MBPS',
            'speed_mbps' => 20,
            'price' => 200000,
        ]);
    }

    public function test_public_check_bill_prevents_fuzzy_enumeration_and_returns_signed_pay_url_without_dummy_banks(): void
    {
        $customer = Customer::forceCreate([
            'company_id' => 1,
            'customer_code' => 'CUS-001900',
            'name' => 'Riski Pelanggan',
            'phone' => '082121304028',
            'area_id' => 1,
            'package_id' => 1,
            'base_amount' => 175000,
            'status' => 'suspended',
            'service_status' => 'isolir',
        ]);

        $inv = Invoice::forceCreate([
            'company_id' => 1,
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-202612-0001',
            'period_month' => 12,
            'period_year' => 2026,
            'amount' => 175000,
            'due_date' => '2026-12-10',
            'status' => 'partial',
        ]);

        Payment::forceCreate([
            'company_id' => 1,
            'invoice_id' => $inv->id,
            'customer_id' => $customer->id,
            'amount' => 75000,
            'status' => 'verified',
            'payment_date' => now(),
        ]);

        // Potongan 3 karakter / substring tidak boleh mengekspor data pelanggan
        $this->getJson('/public/check-bill?q=CUS')->assertOk()->assertJson(['success' => false]);
        $this->getJson('/public/check-bill?q=0821')->assertOk()->assertJson(['success' => false]);

        // ID Pelanggan lengkap cocok
        $res = $this->getJson('/public/check-bill?q=cus-001900')->assertOk()->assertJson(['success' => true]);
        $this->assertSame('20 Mbps', $res->json('customer.package_speed')); // tidak boleh "20 Mbps Mbps"
        $this->assertSame(175000, (int) $res->json('customer.package_price')); // pakai base_amount bukan package->price
        $this->assertSame([], $res->json('banks')); // tidak boleh ada rekening dummy 1234567890
        $this->assertSame(100000, (int) $res->json('total_unpaid'));

        $payUrl = $res->json('invoices.0.pay_url');
        $this->assertNotEmpty($payUrl);

        // Guest dapat langsung membuka halaman bayar publik menggunakan signed URL
        $payRes = $this->getJson($payUrl, ['X-Inertia' => 'true'])->assertOk();
        $payRes->assertJsonPath('component', 'PaymentGateway/Pay')
            ->assertJsonPath('props.isPublicGuest', true)
            ->assertJsonPath('props.invoice.remaining', 100000)
            ->assertJsonPath('props.invoice.total_paid', 75000);

        // URL tanpa signature valid ditolak 403
        $this->get('/payment-gateway/public-pay/' . $inv->id)->assertForbidden();

        // Cocok dengan format nomor WA +62 / 628 lengkap
        $this->getJson('/public/check-bill?q=6282121304028')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('customer.customer_code', 'CUS-001900');
    }

    public function test_cancelled_and_reseller_invoices_are_blocked_on_payment_endpoints(): void
    {
        $user = User::forceCreate([
            'company_id' => 1,
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'customer',
        ]);
        $customer = Customer::forceCreate([
            'company_id' => 1,
            'user_id' => $user->id,
            'customer_code' => 'CUS-002000',
            'name' => 'Budi',
            'package_id' => 1,
            'status' => 'active',
        ]);

        $cancelledInv = Invoice::forceCreate([
            'company_id' => 1,
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-202612-CANC',
            'amount' => 150000,
            'status' => 'cancelled',
        ]);

        $this->actingAs($user)
            ->postJson('/payment-gateway/checkout', ['invoice_id' => $cancelledInv->id])
            ->assertStatus(422);

        $reseller = Reseller::forceCreate([
            'company_id' => 1,
            'user_id' => $user->id,
            'outlet_name' => 'Outlet Budi',
        ]);
        $resellerInv = Invoice::forceCreate([
            'company_id' => 1,
            'reseller_id' => $reseller->id,
            'invoice_number' => 'INV-RES-0001',
            'amount' => 500000,
            'status' => 'unpaid',
            'is_reseller_balance' => true,
        ]);

        $signedResellerUrl = URL::temporarySignedRoute('payment-gateway.public-pay', now()->addMinutes(30), ['invoice' => $resellerInv->id]);
        $this->get($signedResellerUrl)->assertForbidden();
    }

    public function test_dashboard_and_billing_hide_internal_fields_prevent_email_hijack_and_compute_full_summary(): void
    {
        $owner = User::forceCreate([
            'company_id' => 1,
            'name' => 'Owner Asli',
            'email' => 'owner@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'customer',
        ]);
        $attacker = User::forceCreate([
            'company_id' => 1,
            'name' => 'Akun Lain',
            'email' => 'shared@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'customer',
        ]);

        // Customer sudah tertaut ke $owner, tetapi email-nya kebetulan sama dengan $attacker
        $customer = Customer::forceCreate([
            'company_id' => 1,
            'user_id' => $owner->id,
            'customer_code' => 'CUS-003000',
            'name' => 'Owner Asli',
            'email' => 'shared@example.com',
            'package_id' => 1,
            'status' => 'active',
            'notes' => 'CATATAN RAHASIA ADMIN',
            'cancel_reason' => 'ALASAN INTERNAL',
            'identity_photo' => 'ktp-rahasia.jpg',
            'latitude' => -6.912345,
            'longitude' => 106.912345,
        ]);

        Ont::forceCreate([
            'company_id' => 1,
            'customer_id' => $customer->id,
            'ont_id' => 'V1',
            'sn' => 'ZTE123456',
            'pppoe_user' => '@VIRSECRET',
            'pppoe_password' => 'PASSSECRET',
            'login_user' => 'admin',
            'login_password' => 'ontpass',
        ]);

        // $attacker TIDAK boleh membajak user_id milik $owner!
        $this->actingAs($attacker)->getJson('/my/dashboard', ['X-Inertia' => 'true'])
            ->assertOk()
            ->assertJsonPath('component', 'CustomerArea/NoCustomer');
        $this->assertSame($owner->id, (int) $customer->fresh()->user_id);

        // Buat 12 invoice (10 lunas terbaru + 2 belum lunas lama di halaman 2)
        for ($m = 1; $m <= 12; $m++) {
            $isUnpaid = $m <= 2;
            $inv = Invoice::forceCreate([
                'company_id' => 1,
                'customer_id' => $customer->id,
                'invoice_number' => sprintf('INV-2026%02d-0001', $m),
                'period_month' => $m,
                'period_year' => 2026,
                'amount' => 100000,
                'due_date' => sprintf('2026-%02d-10', $m),
                'status' => $m === 1 ? 'partial' : ($m === 2 ? 'unpaid' : 'paid'),
            ]);
            if ($m === 1) {
                Payment::forceCreate([
                    'company_id' => 1,
                    'invoice_id' => $inv->id,
                    'customer_id' => $customer->id,
                    'amount' => 40000,
                    'status' => 'verified',
                ]);
            }
        }

        // Dashboard menampilkan tunggakan paling mendesak (bulan 1, sisa 60.000) & total 2 tunggakan (160.000) tanpa bocor field internal
        $dash = $this->actingAs($owner)->getJson('/my/dashboard', ['X-Inertia' => 'true'])->assertOk();
        $dash->assertJsonPath('props.latestInvoice.invoice_number', 'INV-202601-0001')
            ->assertJsonPath('props.latestInvoice.remaining', 60000)
            ->assertJsonPath('props.totalUnpaidAmount', 160000)
            ->assertJsonPath('props.unpaidCount', 2);

        $custPayload = $dash->json('props.customer');
        $this->assertArrayNotHasKey('notes', $custPayload);
        $this->assertArrayNotHasKey('cancel_reason', $custPayload);
        $this->assertArrayNotHasKey('identity_photo', $custPayload);
        $this->assertArrayNotHasKey('latitude', $custPayload);
        $this->assertArrayNotHasKey('pppoe_user', $custPayload['ont']);
        $this->assertArrayNotHasKey('pppoe_password', $custPayload['ont']);

        // Billing halaman 1 (berisi 10 invoice lunas terbaru) tetap melaporkan total tunggakan seluruh halaman = 160.000 (2 tagihan)
        $billing = $this->actingAs($owner)->getJson('/my/billing', ['X-Inertia' => 'true'])->assertOk();
        $billing->assertJsonPath('props.billingSummary.total_unpaid', 160000)
            ->assertJsonPath('props.billingSummary.unpaid_count', 2)
            ->assertJsonPath('props.billingSummary.paid_count', 10)
            ->assertJsonPath('props.billingSummary.total_count', 12);

        // Route tiket pengaduan sudah dinonaktifkan (404)
        $this->actingAs($owner)->get('/my/tickets')->assertNotFound();
    }

    public function test_terminated_customer_cannot_login_and_create_account_protects_staff_password(): void
    {
        $terminatedUser = User::forceCreate([
            'company_id' => 1,
            'name' => 'Ex Customer',
            'email' => 'ex@example.com',
            'password' => Hash::make('password123'),
            'role' => 'customer',
            'is_active' => true,
        ]);
        Customer::forceCreate([
            'company_id' => 1,
            'user_id' => $terminatedUser->id,
            'customer_code' => 'CUS-009999',
            'name' => 'Ex Customer',
            'email' => 'ex@example.com',
            'package_id' => 1,
            'status' => 'terminated',
        ]);

        $this->post('/login', [
            'email' => 'ex@example.com',
            'password' => 'password123',
            'portal' => 'customer',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Admin mencoba createAccount memakai email milik admin lain -> harus ditolak & password admin tetap utuh!
        $admin = User::forceCreate([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@viruzs.net',
            'password' => Hash::make('AdminRahasia99!'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $targetCustomer = Customer::forceCreate([
            'company_id' => 1,
            'customer_code' => 'CUS-004444',
            'name' => 'Pelanggan Baru',
            'phone' => '081234567890',
            'package_id' => 1,
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->post('/customers/' . $targetCustomer->id . '/create-account', [
                'email' => 'admin@viruzs.net',
                'password' => 'hacked123',
                'send_wa' => false,
            ])
            ->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('AdminRahasia99!', $admin->fresh()->password));

        // Buat akun pelanggan baru -> company_id & phone ikut terisi
        $this->actingAs($admin)
            ->post('/customers/' . $targetCustomer->id . '/create-account', [
                'email' => 'pelangganbaru@example.com',
                'password' => 'rahasia123',
                'send_wa' => false,
            ])
            ->assertSessionHasNoErrors();

        $createdUser = User::where('email', 'pelangganbaru@example.com')->firstOrFail();
        $this->assertSame(1, (int) $createdUser->company_id);
        $this->assertSame('081234567890', $createdUser->phone);
    }

    public function test_customer_login_succeeds_for_stale_isolir_uppercase_email_suspended_and_branch_accounts(): void
    {
        // 1. Akun hybrid teknisi + customer dengan stale billing_isolated_at (persis seperti kasus Riski CUS-001900)
        $hybridUser = User::forceCreate([
            'company_id' => 1,
            'name' => 'Riski Hybrid',
            'email' => 'riski@gmail.com',
            'password' => Hash::make('12345678'),
            'role' => 'teknisi',
            'is_active' => true,
        ]);
        $custRole = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'customer']);
        $hybridUser->assignRole($custRole);

        // Sisipkan langsung via DB::table untuk mensimulasikan stale billing_isolated_at yang sudah terlanjur ada di DB
        DB::table('customers')->insert([
            'company_id' => 1,
            'user_id' => $hybridUser->id,
            'customer_code' => 'CUS-001900',
            'name' => 'Riski',
            'email' => 'riski@gmail.com',
            'package_id' => 1,
            'status' => 'active',
            'service_status' => 'berbayar',
            'billing_isolated_at' => '2026-12-12 17:01:54',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Login dengan huruf kapital (simulasi auto-capitalize keyboard HP)
        $this->post('/login', [
            'email' => 'Riski@Gmail.com',
            'password' => '12345678',
            'portal' => 'customer',
        ])->assertRedirect(route('customer-area.dashboard'));

        $this->assertAuthenticatedAs($hybridUser);

        // Dashboard menampilkan status aktif (isIsolated = false), bukan salah deteksi isolir
        $this->getJson('/my/dashboard', ['X-Inertia' => 'true'])
            ->assertOk()
            ->assertJsonPath('component', 'CustomerArea/Dashboard')
            ->assertJsonPath('props.isIsolated', false)
            ->assertJsonPath('props.customer.customer_code', 'CUS-001900');

        // Mengunjungi '/' saat login_portal = customer tetap diarahkan ke dashboard pelanggan
        $this->get('/')->assertRedirect(route('customer-area.dashboard'));

        // Logout dari portal pelanggan mengarah kembali ke /login?portal=customer
        $this->post('/logout')->assertRedirect(route('login', ['portal' => 'customer']));
        $this->assertGuest();

        // 2. Pelanggan yang benar-benar terisolir (status=suspended) tetap bisa login langsung ke /my/dashboard dengan banner isolir
        $isoUser = User::forceCreate([
            'company_id' => null, // Simulasi akun lama tanpa company_id di cabang/mitra
            'name' => 'Pelanggan Cabang Isolir',
            'email' => 'isolir.cabang@example.com',
            'password' => Hash::make('12345678'),
            'role' => 'customer',
            'is_active' => true,
        ]);
        $isoUser->assignRole($custRole);

        DB::table('companies')->insert([
            'id' => 2,
            'name' => 'Mitra Cabang 2',
            'brand_name' => 'CABANG2',
            'status' => 'active',
            'is_holding' => false,
        ]);
        $isoCustomer = Customer::forceCreate([
            'company_id' => 2,
            'user_id' => $isoUser->id,
            'customer_code' => 'CUS-CAB2-001',
            'name' => 'Pelanggan Cabang Isolir',
            'email' => 'isolir.cabang@example.com',
            'package_id' => 1,
            'status' => 'suspended',
            'service_status' => 'isolir',
            'billing_isolated_at' => now(),
        ]);

        $this->post('/login', [
            'email' => 'isolir.cabang@example.com',
            'password' => '12345678',
            'portal' => 'customer',
        ])->assertRedirect(route('customer-area.dashboard'));

        $this->assertAuthenticatedAs($isoUser);
        $this->assertSame(2, (int) $isoUser->fresh()->company_id);

        $this->getJson('/my/dashboard', ['X-Inertia' => 'true'])
            ->assertOk()
            ->assertJsonPath('component', 'CustomerArea/Dashboard')
            ->assertJsonPath('props.isIsolated', true)
            ->assertJsonPath('props.customer.customer_code', 'CUS-CAB2-001');

        // 3. Saat pelanggan diaktifkan kembali (status=active), hook saving otomatis membersihkan billing_isolated_at
        $isoCustomer->update(['status' => 'active', 'service_status' => 'berbayar']);
        $this->assertNull($isoCustomer->fresh()->billing_isolated_at);

        // 4. Rekening transfer bank resmi dari setting tampil di Dashboard, Billing, dan Pay checkout
        DB::table('company_settings')->insert([
            'company_id' => 1,
            'key' => 'payment_banks',
            'value' => json_encode([
                ['bank_name' => 'BRI', 'account_name' => 'Deri Gantinayasa', 'account_number' => '410101025028534'],
                ['bank_name' => 'DANA', 'account_name' => 'Deri Gantinayasa', 'account_number' => '08152340186'],
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        \Illuminate\Support\Facades\Cache::flush();

        $this->actingAs($hybridUser)->getJson('/my/dashboard', ['X-Inertia' => 'true'])
            ->assertOk()
            ->assertJsonPath('props.paymentBanks.0.bank_name', 'BRI')
            ->assertJsonPath('props.paymentBanks.0.account_number', '410101025028534')
            ->assertJsonPath('props.paymentBanks.1.bank_name', 'DANA');

        $this->actingAs($hybridUser)->getJson('/my/billing', ['X-Inertia' => 'true'])
            ->assertOk()
            ->assertJsonPath('props.paymentBanks.0.bank_name', 'BRI')
            ->assertJsonPath('props.paymentBanks.1.account_number', '08152340186');
    }

    public function test_customer_can_upload_manual_transfer_proof_and_admin_can_verify_it(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $custUser = User::forceCreate([
            'company_id' => 1,
            'name' => 'Sandi Pelanggan',
            'email' => 'sandi@example.com',
            'password' => Hash::make('12345678'),
            'role' => 'customer',
            'is_active' => true,
        ]);
        $custRole = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'customer']);
        $custUser->assignRole($custRole);

        $customer = Customer::forceCreate([
            'company_id' => 1,
            'user_id' => $custUser->id,
            'customer_code' => 'CUS-001844',
            'name' => 'Sandi Pelanggan',
            'email' => 'sandi@example.com',
            'package_id' => 1,
            'status' => 'active',
        ]);

        $invoice = Invoice::forceCreate([
            'company_id' => 1,
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-202612-8844',
            'period_month' => 12,
            'period_year' => 2026,
            'amount' => 150000,
            'due_date' => '2026-12-20',
            'status' => 'unpaid',
        ]);

        // Invoice milik pelanggan lain (cek IDOR)
        $otherCustomer = Customer::forceCreate([
            'company_id' => 1,
            'customer_code' => 'CUS-009900',
            'name' => 'Pelanggan Lain',
            'package_id' => 1,
            'status' => 'active',
        ]);
        $otherInvoice = Invoice::forceCreate([
            'company_id' => 1,
            'customer_id' => $otherCustomer->id,
            'invoice_number' => 'INV-202612-9900',
            'amount' => 150000,
            'status' => 'unpaid',
        ]);

        // 1. Blokir upload ke invoice orang lain
        $this->actingAs($custUser)
            ->post('/my/billing/transfer-proof', [
                'invoice_id' => $otherInvoice->id,
                'bank_destination' => 'BRI - 410101025028534',
                'sender_name' => 'Sandi',
                'amount' => 150000,
                'transfer_date' => now()->toDateString(),
                'proof_image' => \Illuminate\Http\UploadedFile::fake()->create('struk.jpg', 200, 'image/jpeg'),
            ])
            ->assertSessionHas('error');

        $this->assertSame(0, Payment::count());

        // 2. Upload bukti transfer sah untuk invoice sendiri
        $this->actingAs($custUser)
            ->post('/my/billing/transfer-proof', [
                'invoice_id' => $invoice->id,
                'bank_destination' => 'BRI - 410101025028534 (a.n. Deri Gantinayasa)',
                'sender_name' => 'Sandi Permana',
                'amount' => 150000,
                'transfer_date' => now()->toDateString(),
                'reference_number' => 'REF-BRI-001',
                'notes' => 'Transfer via BRImo',
                'proof_image' => \Illuminate\Http\UploadedFile::fake()->create('struk-bri.jpg', 250, 'image/jpeg'),
            ])
            ->assertSessionHas('success');

        $payment = Payment::firstOrFail();
        $this->assertSame('pending', $payment->status);
        $this->assertSame('transfer', $payment->payment_method);
        $this->assertSame(150000, (int) $payment->amount);
        $this->assertNull($payment->collected_by);
        $this->assertNotEmpty($payment->proof_image);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($payment->proof_image);

        // Invoice masih unpaid sampai diverifikasi Admin, namun pending_amount = 150000 tampil di Dashboard
        $this->assertSame('unpaid', $invoice->fresh()->status);
        $this->actingAs($custUser)
            ->getJson('/my/dashboard', ['X-Inertia' => 'true'])
            ->assertOk()
            ->assertJsonPath('props.latestInvoice.pending_amount', 150000);

        // 3. Cegah upload ganda saat seluruh sisa sudah pending verifikasi
        $this->actingAs($custUser)
            ->post('/my/billing/transfer-proof', [
                'invoice_id' => $invoice->id,
                'bank_destination' => 'BRI - 410101025028534',
                'sender_name' => 'Sandi Permana',
                'amount' => 150000,
                'transfer_date' => now()->toDateString(),
                'proof_image' => \Illuminate\Http\UploadedFile::fake()->create('struk-dup.jpg', 100, 'image/jpeg'),
            ])
            ->assertSessionHas('info');
        $this->assertSame(1, Payment::count());

        // 4. Admin menyetujui bukti transfer di /customer-settlements/{payment}/approve -> Invoice otomatis LUNAS!
        $admin = User::forceCreate([
            'company_id' => 1,
            'name' => 'Admin Keuangan',
            'email' => 'keuangan@viruzs.net',
            'password' => Hash::make('secret123'),
            'role' => 'admin',
            'is_active' => true,
        ]);
        $perm = \Spatie\Permission\Models\Permission::findOrCreate('customer_settlements_approve', 'web');
        $admin->givePermissionTo($perm);

        $this->actingAs($admin)
            ->post('/customer-settlements/' . $payment->id . '/approve')
            ->assertSessionHas('success');

        $this->assertSame('verified', $payment->fresh()->status);
        $this->assertSame('paid', $invoice->fresh()->status);

        // 5. Pelanggan mencetak Kwitansi resmi (HTML & PDF) sesuai template VizBill + anti-IDOR
        $printHtml = $this->actingAs($custUser)
            ->get('/my/billing/' . $invoice->id . '/print')
            ->assertOk();
        $printHtml->assertSee('KWITANSI PEMBAYARAN')
            ->assertSee('INV-202612-8844')
            ->assertSee('Sandi Pelanggan')
            ->assertSee('Admin Billing')
            ->assertDontSee('class="tpl-switcher"', false);

        $printPdf = $this->actingAs($custUser)
            ->get('/my/billing/' . $invoice->id . '/print?mode=pdf')
            ->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $printPdf->headers->get('Content-Type'));

        // Anti-IDOR: pelanggan tidak boleh mencetak invoice milik pelanggan lain
        $this->actingAs($custUser)
            ->get('/my/billing/' . $otherInvoice->id . '/print')
            ->assertForbidden();
    }

    public function test_hybrid_staff_customer_can_login_and_access_my_dashboard_without_403_while_unlinked_staff_is_blocked(): void
    {
        // 1. Akun hybrid karyawan (role: maintenance) yang juga memiliki profil pelanggan (status: suspended/isolir)
        $hybridStaff = User::forceCreate([
            'company_id' => 1,
            'name' => 'Sandi Permana Majid',
            'email' => 'sandi.hybrid@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'maintenance',
            'is_active' => true,
        ]);
        $maintRole = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'maintenance']);
        $hybridStaff->assignRole($maintRole);

        $hybridCustomer = Customer::forceCreate([
            'company_id' => 1,
            'user_id' => $hybridStaff->id,
            'customer_code' => 'CUS-HYBRID-894',
            'name' => 'Sandi Permana Majid',
            'email' => 'sandi.hybrid@example.com',
            'package_id' => 1,
            'status' => 'suspended',
            'service_status' => 'isolir',
            'billing_isolated_at' => now(),
        ]);

        $hybridInvoice = Invoice::forceCreate([
            'company_id' => 1,
            'customer_id' => $hybridCustomer->id,
            'invoice_number' => 'INV-202612-8940',
            'period_month' => 12,
            'period_year' => 2026,
            'amount' => 150000,
            'due_date' => '2026-12-20',
            'status' => 'unpaid',
        ]);

        // Login via Portal Pelanggan -> redirect ke /my/dashboard -> HARUS 200 (tidak boleh 403)
        $this->post('/login', [
            'email' => 'sandi.hybrid@example.com',
            'password' => 'secret123',
            'portal' => 'customer',
        ])->assertRedirect('/my/dashboard');

        $this->getJson('/my/dashboard', ['X-Inertia' => 'true'])
            ->assertOk()
            ->assertJsonPath('component', 'CustomerArea/Dashboard')
            ->assertJsonPath('props.customer.customer_code', 'CUS-HYBRID-894')
            ->assertJsonPath('props.isIsolated', true);

        $this->getJson('/my/billing', ['X-Inertia' => 'true'])
            ->assertOk()
            ->assertJsonPath('component', 'CustomerArea/Billing')
            ->assertJsonPath('props.customer.customer_code', 'CUS-HYBRID-894');

        $this->get('/my/billing/' . $hybridInvoice->id . '/print')
            ->assertOk()
            ->assertSee('INV-202612-8940');

        // 2. Karyawan maintenance TANPA profil pelanggan tetap diblokir 403 di /my/dashboard
        $nonCustomerStaff = User::forceCreate([
            'company_id' => 1,
            'name' => 'Teknisi Non Pelanggan',
            'email' => 'teknisi.noncust@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'maintenance',
            'is_active' => true,
        ]);
        $nonCustomerStaff->assignRole($maintRole);

        $this->actingAs($nonCustomerStaff)
            ->get('/my/dashboard')
            ->assertForbidden();

        // 3. Karyawan dengan profil pelanggan berstatus terminated tetap diblokir 403 di /my/dashboard
        $terminatedStaff = User::forceCreate([
            'company_id' => 1,
            'name' => 'Mantap Berhenti',
            'email' => 'terminated.hybrid@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'teknisi',
            'is_active' => true,
        ]);
        Customer::forceCreate([
            'company_id' => 1,
            'user_id' => $terminatedStaff->id,
            'customer_code' => 'CUS-TERM-001',
            'name' => 'Mantap Berhenti',
            'email' => 'terminated.hybrid@example.com',
            'package_id' => 1,
            'status' => 'terminated',
        ]);

        $this->actingAs($terminatedStaff)
            ->get('/my/dashboard')
            ->assertForbidden();
    }
}
