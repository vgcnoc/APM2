<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\WaCampaign;
use App\Models\WaLog;
use App\Services\AutoInvoiceWhatsAppService;
use App\Services\WhatsAppGatewayService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AutoInvoiceWhatsAppTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.env' => 'testing',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'billing.timezone' => 'Asia/Jakarta',
        ]);
        DB::purge('sqlite');
        Setting::clearCache();

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('brand_name')->nullable();
            $t->string('domain')->nullable();
            $t->string('subdomain')->nullable();
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('address')->nullable();
            $t->boolean('is_holding')->default(false);
            $t->string('status')->default('active');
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
        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->decimal('price', 12, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password');
            $t->string('role')->default('customer');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->text('portal_initial_password')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('address')->nullable();
            $t->string('area')->nullable();
            $t->string('status')->default('active');
            $t->string('service_status')->default('paid');
            $t->date('registration_date')->nullable();
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('invoice_number')->nullable();
            $t->unsignedTinyInteger('period_month')->nullable();
            $t->unsignedSmallInteger('period_year')->nullable();
            $t->integer('amount')->default(0);
            $t->date('due_date')->nullable();
            $t->date('issued_date')->nullable();
            $t->timestamp('isolation_at')->nullable();
            $t->timestamp('wa_invoice_sent_at')->nullable();
            $t->unsignedTinyInteger('wa_invoice_attempts')->default(0);
            $t->string('wa_invoice_last_error', 255)->nullable();
            $t->timestamp('wa_paid_notified_at')->nullable();
            $t->unsignedTinyInteger('wa_paid_attempts')->default(0);
            $t->string('wa_paid_last_error', 255)->nullable();
            $t->string('status')->default('unpaid');
            $t->boolean('is_prorata')->default(false);
            $t->string('billing_type')->nullable();
            $t->string('billing_cycle')->nullable();
            $t->boolean('is_reseller_balance')->default(false);
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('invoice_id');
            $t->integer('amount')->default(0);
            $t->string('payment_method')->nullable();
            $t->string('payment_channel')->nullable();
            $t->string('status')->default('verified');
            $t->timestamp('verified_at')->nullable();
            $t->timestamps();
        });
        Schema::create('wa_campaigns', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('title');
            $t->string('target_type')->default('auto_invoice');
            $t->unsignedBigInteger('target_area_id')->nullable();
            $t->text('message');
            $t->string('media_url')->nullable();
            $t->integer('total_recipients')->default(0);
            $t->integer('sent_count')->default(0);
            $t->integer('failed_count')->default(0);
            $t->integer('delay_seconds')->default(5);
            $t->string('status')->default('completed');
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });
        Schema::create('wa_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('wa_campaign_id')->nullable();
            $t->string('recipient_name')->nullable();
            $t->string('recipient_phone')->nullable();
            $t->string('recipient_type')->nullable();
            $t->unsignedBigInteger('recipient_id')->nullable();
            $t->text('message_sent')->nullable();
            $t->string('status')->default('sent');
            $t->text('error_message')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
        });
    }

    private function makeFakeGateway(bool $connected = true, ?callable $onSend = null): WhatsAppGatewayService
    {
        return new class($connected, $onSend) extends WhatsAppGatewayService {
            public array $sent = [];
            public function __construct(private bool $connectedFlag, private $callback) {}
            public function getStatus(): array
            {
                return [
                    'status' => $this->connectedFlag ? 'connected' : 'offline',
                    'connected' => $this->connectedFlag,
                ];
            }
            public function sendMessage(string $phone, string $message, ?string $mediaUrl = null): array
            {
                if ($this->callback) {
                    return ($this->callback)($phone, $message);
                }
                $this->sent[] = ['phone' => $phone, 'message' => $message];
                return ['success' => true, 'messageId' => 'MSG-' . count($this->sent)];
            }
        };
    }

    public function test_dispatches_only_eligible_invoices_on_issue_date_and_prevents_double_send(): void
    {
        $holding = Company::create([
            'name' => 'PT VIRUZS GLOBAL CONNECTION',
            'brand_name' => 'VIRUZS.NET',
            'is_holding' => true,
            'status' => 'active',
        ]);
        $mitra = Company::create([
            'name' => 'CV Dania Network',
            'brand_name' => 'Dania Net',
            'is_holding' => false,
            'status' => 'active',
        ]);

        Setting::set('billing_cycle', 'calendar');
        Setting::set('invoice_issue_date', '1');
        Setting::set('wa_auto_invoice_enabled', '1');
        Setting::set('wa_auto_invoice_send_start', '08:00');
        Setting::set('wa_auto_invoice_send_end', '20:00');
        Setting::set('wa_auto_invoice_per_minute', '10');
        Setting::set('wa_auto_invoice_catchup_days', '0');
        Setting::set('wa_auto_invoice_template', 'Tagihan {nama} ({id_pelanggan}) periode {periode} terbit {tanggal_terbit} sebesar {tagihan} jatuh tempo {jatuh_tempo} via {perusahaan}');

        // Mitra sengaja nonaktif
        CompanySetting::create(['company_id' => $mitra->id, 'key' => 'wa_auto_invoice_enabled', 'value' => '0']);

        $area = Area::create(['company_id' => $holding->id, 'name' => 'BC 1']);
        $pkg = InternetPackage::create(['company_id' => $holding->id, 'name' => 'HEBAT 20M', 'price' => 166500]);

        $cEligible = Customer::create([
            'company_id' => $holding->id, 'package_id' => $pkg->id, 'area_id' => $area->id,
            'customer_code' => 'CUS-001', 'name' => 'Andi Pratama', 'phone' => '081234567890 / 08111111111',
            'status' => 'active', 'service_status' => 'paid',
        ]);
        $cPaid = Customer::create([
            'company_id' => $holding->id, 'package_id' => $pkg->id, 'area_id' => $area->id,
            'customer_code' => 'CUS-002', 'name' => 'Budi Lunas', 'phone' => '081299999999',
            'status' => 'active', 'service_status' => 'paid',
        ]);
        $cGratis = Customer::create([
            'company_id' => $holding->id, 'package_id' => $pkg->id, 'area_id' => $area->id,
            'customer_code' => 'CUS-003', 'name' => 'Gratis Crew', 'phone' => '081288888888',
            'status' => 'active', 'service_status' => 'gratis',
        ]);
        $cMitra = Customer::create([
            'company_id' => $mitra->id, 'package_id' => $pkg->id, 'area_id' => $area->id,
            'customer_code' => 'DN-001', 'name' => 'Pelanggan Mitra', 'phone' => '085780663340',
            'status' => 'active', 'service_status' => 'paid',
        ]);

        $issueDay = Carbon::create(2027, 1, 1, 9, 15, 0, 'Asia/Jakarta');

        // 1. Eligible invoice issued today
        $invEligible = Invoice::withoutGlobalScopes()->create([
            'company_id' => $holding->id, 'customer_id' => $cEligible->id,
            'invoice_number' => 'INV-202701-0001', 'period_month' => 1, 'period_year' => 2027,
            'amount' => 166500, 'issued_date' => '2027-01-01', 'due_date' => '2027-01-15',
            'status' => 'unpaid', 'is_reseller_balance' => false,
        ]);
        // 2. Paid invoice issued today -> MUST SKIP
        Invoice::withoutGlobalScopes()->create([
            'company_id' => $holding->id, 'customer_id' => $cPaid->id,
            'invoice_number' => 'INV-202701-0002', 'period_month' => 1, 'period_year' => 2027,
            'amount' => 166500, 'issued_date' => '2027-01-01', 'due_date' => '2027-01-15',
            'status' => 'paid', 'is_reseller_balance' => false,
        ]);
        // 3. Old invoice from previous month -> MUST SKIP (catchup_days=0)
        Invoice::withoutGlobalScopes()->create([
            'company_id' => $holding->id, 'customer_id' => $cEligible->id,
            'invoice_number' => 'INV-202612-0001', 'period_month' => 12, 'period_year' => 2026,
            'amount' => 166500, 'issued_date' => '2026-12-01', 'due_date' => '2026-12-15',
            'status' => 'overdue', 'is_reseller_balance' => false,
        ]);
        // 4. Gratis customer -> MUST SKIP
        Invoice::withoutGlobalScopes()->create([
            'company_id' => $holding->id, 'customer_id' => $cGratis->id,
            'invoice_number' => 'INV-202701-0003', 'period_month' => 1, 'period_year' => 2027,
            'amount' => 166500, 'issued_date' => '2027-01-01', 'due_date' => '2027-01-15',
            'status' => 'unpaid', 'is_reseller_balance' => false,
        ]);
        // 5. Reseller balance invoice -> MUST SKIP
        Invoice::withoutGlobalScopes()->create([
            'company_id' => $holding->id, 'customer_id' => $cEligible->id,
            'invoice_number' => 'INV-RSL-0001', 'period_month' => 1, 'period_year' => 2027,
            'amount' => 500000, 'issued_date' => '2027-01-01', 'due_date' => '2027-01-15',
            'status' => 'unpaid', 'is_reseller_balance' => true,
        ]);
        // 6. Mitra invoice while Mitra auto-invoice is OFF -> MUST SKIP
        Invoice::withoutGlobalScopes()->create([
            'company_id' => $mitra->id, 'customer_id' => $cMitra->id,
            'invoice_number' => 'INV-DN-0001', 'period_month' => 1, 'period_year' => 2027,
            'amount' => 125000, 'issued_date' => '2027-01-01', 'due_date' => '2027-01-15',
            'status' => 'unpaid', 'is_reseller_balance' => false,
        ]);

        $fakeGw = $this->makeFakeGateway(true);
        $service = new AutoInvoiceWhatsAppService($fakeGw);

        // Di luar jam kirim (00:15 WIB) -> tidak boleh mengirim sama sekali
        $earlyRes = $service->dispatchScheduledBatch(
            sleepBetweenMessages: false,
            now: Carbon::create(2027, 1, 1, 0, 15, 0, 'Asia/Jakarta')
        );
        $this->assertSame(0, $earlyRes['sent']);
        $this->assertCount(0, $fakeGw->sent);

        // Di dalam jam kirim (09:15 WIB) -> kirim tepat 1 invoice eligible
        $run1 = $service->dispatchScheduledBatch(sleepBetweenMessages: false, now: $issueDay);
        $this->assertSame(1, $run1['sent']);
        $this->assertSame(0, $run1['failed']);
        $this->assertCount(1, $fakeGw->sent);
        $this->assertSame('6281234567890', $fakeGw->sent[0]['phone']);
        $this->assertStringContainsString('Andi Pratama', $fakeGw->sent[0]['message']);
        $this->assertStringContainsString('Januari 2027', $fakeGw->sent[0]['message']);
        $this->assertStringContainsString('Rp 166.500', $fakeGw->sent[0]['message']);
        $this->assertStringNotContainsString('{nama}', $fakeGw->sent[0]['message']);

        $invEligible->refresh();
        $this->assertNotNull($invEligible->wa_invoice_sent_at);
        $this->assertSame(1, $invEligible->wa_invoice_attempts);
        $this->assertSame(1, WaCampaign::withoutGlobalScopes()->where('target_type', 'auto_invoice')->count());
        $this->assertSame(1, WaLog::count());

        // Jalankan lagi di menit berikutnya -> ZERO double-send!
        $run2 = $service->dispatchScheduledBatch(sleepBetweenMessages: false, now: $issueDay->copy()->addMinute());
        $this->assertSame(0, $run2['sent']);
        $this->assertCount(1, $fakeGw->sent);
    }

    public function test_gateway_offline_does_not_burn_attempts_and_catchup_recovers_next_day(): void
    {
        $holding = Company::create([
            'name' => 'PT VIRUZS GLOBAL CONNECTION',
            'brand_name' => 'VIRUZS.NET',
            'is_holding' => true,
            'status' => 'active',
        ]);
        Setting::set('wa_auto_invoice_enabled', '1');
        Setting::set('wa_auto_invoice_send_start', '08:00');
        Setting::set('wa_auto_invoice_send_end', '20:00');
        Setting::set('wa_auto_invoice_catchup_days', '1');

        $cust = Customer::create([
            'company_id' => $holding->id, 'customer_code' => 'CUS-010',
            'name' => 'Siti Nurhaliza', 'phone' => '085712345678',
            'status' => 'active', 'service_status' => 'paid',
        ]);
        $inv = Invoice::withoutGlobalScopes()->create([
            'company_id' => $holding->id, 'customer_id' => $cust->id,
            'invoice_number' => 'INV-202701-0010', 'period_month' => 1, 'period_year' => 2027,
            'amount' => 150000, 'issued_date' => '2027-01-01', 'due_date' => '2027-01-15',
            'status' => 'unpaid', 'is_reseller_balance' => false,
        ]);

        // Hari terbit: WA Gateway offline
        $offlineSvc = new AutoInvoiceWhatsAppService($this->makeFakeGateway(false));
        $resOffline = $offlineSvc->dispatchScheduledBatch(
            sleepBetweenMessages: false,
            now: Carbon::create(2027, 1, 1, 10, 0, 0, 'Asia/Jakarta')
        );
        $this->assertTrue($resOffline['skipped_gateway_offline']);
        $this->assertSame(0, $resOffline['sent']);
        $inv->refresh();
        $this->assertNull($inv->wa_invoice_sent_at);
        $this->assertSame(0, $inv->wa_invoice_attempts);

        // Keesokan hari (catchup_days = 1): WA Gateway online kembali -> otomatis menyusul terkirim!
        $onlineGw = $this->makeFakeGateway(true);
        $onlineSvc = new AutoInvoiceWhatsAppService($onlineGw);
        $resCatchup = $onlineSvc->dispatchScheduledBatch(
            sleepBetweenMessages: false,
            now: Carbon::create(2027, 1, 2, 9, 0, 0, 'Asia/Jakarta')
        );
        $this->assertSame(1, $resCatchup['sent']);
        $inv->refresh();
        $this->assertNotNull($inv->wa_invoice_sent_at);
    }

    public function test_auto_provisions_portal_login_and_includes_banks_and_cs_confirmation_in_default_template(): void
    {
        $holding = Company::create([
            'name' => 'PT VIRUZS GLOBAL CONNECTION',
            'brand_name' => 'VIRUZS.NET',
            'phone' => '0858 4637 6400',
            'is_holding' => true,
            'status' => 'active',
        ]);
        Setting::set('payment_banks', json_encode([
            ['bank_name' => 'BRI', 'account_number' => '410101025028534', 'account_name' => 'Deri Gantinayasa'],
            ['bank_name' => 'BNI', 'account_number' => '1724337707', 'account_name' => 'Deri Gantinayasa'],
        ]));
        Setting::set('wa_auto_invoice_enabled', '1');
        Setting::set('wa_auto_invoice_send_start', '08:00');
        Setting::set('wa_auto_invoice_send_end', '20:00');
        Setting::set('wa_auto_invoice_auto_create_portal', '1');
        Setting::set('wa_auto_invoice_confirm_phone', '0858 4637 6400');

        $cust = Customer::create([
            'company_id' => $holding->id,
            'customer_code' => 'CUS-007777',
            'name' => 'Dewi Lestari',
            'phone' => '081311223344',
            'status' => 'active',
            'service_status' => 'paid',
        ]);
        Invoice::withoutGlobalScopes()->create([
            'company_id' => $holding->id,
            'customer_id' => $cust->id,
            'invoice_number' => 'INV-202701-0777',
            'period_month' => 1,
            'period_year' => 2027,
            'amount' => 199800,
            'issued_date' => '2027-01-01',
            'due_date' => '2027-01-15',
            'status' => 'unpaid',
            'is_reseller_balance' => false,
        ]);

        $fakeGw = $this->makeFakeGateway(true);
        $svc = new AutoInvoiceWhatsAppService($fakeGw);
        $res = $svc->dispatchScheduledBatch(
            sleepBetweenMessages: false,
            now: Carbon::create(2027, 1, 1, 9, 0, 0, 'Asia/Jakarta')
        );

        $this->assertSame(1, $res['sent']);
        $this->assertCount(1, $fakeGw->sent);
        $msg = $fakeGw->sent[0]['message'];

        $cust->refresh();
        $this->assertNotNull($cust->user_id);
        $createdUser = \App\Models\User::find($cust->user_id);
        $this->assertNotNull($createdUser);
        $this->assertSame('cus007777@pelanggan.viruzs.net', $createdUser->email);

        // Pastikan username, password valid, rekening bank, dan konfirmasi WA terlampir dalam pesan
        $this->assertStringContainsString('cus007777@pelanggan.viruzs.net', $msg);
        $this->assertMatchesRegularExpression('/Password\s*:\s*`(vz\d{6})`/', $msg);
        preg_match('/Password\s*:\s*`(vz\d{6})`/', $msg, $m);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check($m[1], $createdUser->password));

        $this->assertStringContainsString('410101025028534', $msg);
        $this->assertStringContainsString('1724337707', $msg);
        $this->assertStringContainsString('0858 4637 6400', $msg);
        $this->assertStringContainsString('https://wa.me/6285846376400?text=', $msg);
        $this->assertStringNotContainsString('{user_login}', $msg);
        $this->assertStringNotContainsString('{pass_login}', $msg);
        $this->assertStringNotContainsString('{rekening_bank}', $msg);
        $this->assertStringNotContainsString('{no_konfirmasi}', $msg);
    }

    public function test_paid_receipt_sends_once_ignores_old_paid_invoices_and_catches_up_new_ones(): void
    {
        $holding = Company::create([
            'name' => 'PT VIRUZS GLOBAL CONNECTION',
            'brand_name' => 'VIRUZS.NET',
            'phone' => '0858 4637 6400',
            'is_holding' => true,
            'status' => 'active',
        ]);
        $enabledSince = Carbon::create(2027, 1, 5, 8, 0, 0, 'Asia/Jakarta');
        Setting::set('wa_auto_paid_enabled', '1');
        Setting::set('wa_auto_paid_enabled_since', $enabledSince->format('Y-m-d H:i:s'));
        Setting::set('wa_auto_invoice_confirm_phone', '0858 4637 6400');

        $pkg = InternetPackage::create(['company_id' => $holding->id, 'name' => 'HEBAT 20M', 'price' => 166500]);
        $cust = Customer::create([
            'company_id' => $holding->id,
            'package_id' => $pkg->id,
            'customer_code' => 'CUS-008888',
            'name' => 'Rahmat Hidayat',
            'phone' => '081399887766',
            'status' => 'active',
            'service_status' => 'paid',
        ]);

        // 1. Invoice lama yang sudah lunas SEBELUM fitur diaktifkan -> TIDAK BOLEH terkirim!
        $oldPaid = Invoice::withoutGlobalScopes()->create([
            'company_id' => $holding->id,
            'customer_id' => $cust->id,
            'invoice_number' => 'INV-202612-0001',
            'period_month' => 12,
            'period_year' => 2026,
            'amount' => 166500,
            'issued_date' => '2026-12-01',
            'due_date' => '2026-12-15',
            'status' => 'paid',
            'is_reseller_balance' => false,
        ]);
        DB::table('invoices')->where('id', $oldPaid->id)->update([
            'updated_at' => $enabledSince->copy()->subHours(2)->format('Y-m-d H:i:s'),
        ]);

        // 2. Invoice baru yang baru dilunaskan SETELAH fitur diaktifkan -> HARUS terkirim!
        $newPaid = Invoice::withoutGlobalScopes()->create([
            'company_id' => $holding->id,
            'customer_id' => $cust->id,
            'invoice_number' => 'INV-202701-0888',
            'period_month' => 1,
            'period_year' => 2027,
            'amount' => 166500,
            'issued_date' => '2027-01-01',
            'due_date' => '2027-01-15',
            'status' => 'paid',
            'is_reseller_balance' => false,
        ]);
        DB::table('invoices')->where('id', $newPaid->id)->update([
            'updated_at' => $enabledSince->copy()->addMinutes(15)->format('Y-m-d H:i:s'),
        ]);
        DB::table('payments')->insert([
            'invoice_id' => $newPaid->id,
            'amount' => 166500,
            'payment_method' => 'transfer',
            'payment_channel' => 'BRI',
            'status' => 'verified',
            'verified_at' => $enabledSince->copy()->addMinutes(15)->format('Y-m-d H:i:s'),
            'created_at' => $enabledSince->copy()->addMinutes(15)->format('Y-m-d H:i:s'),
            'updated_at' => $enabledSince->copy()->addMinutes(15)->format('Y-m-d H:i:s'),
        ]);

        $fakeGw = $this->makeFakeGateway(true);
        $svc = new AutoInvoiceWhatsAppService($fakeGw);

        $res1 = $svc->dispatchPendingPaidReceipts(
            onlyCompanyId: $holding->id,
            limitPerCompany: 10,
            sleepBetweenMessages: false,
            now: $enabledSince->copy()->addMinutes(20)
        );
        $this->assertSame(1, $res1['sent']);
        $this->assertSame(0, $res1['failed']);
        $this->assertCount(1, $fakeGw->sent);

        $msg = $fakeGw->sent[0]['message'];
        $this->assertSame('6281399887766', $fakeGw->sent[0]['phone']);
        $this->assertStringContainsString('KONFIRMASI PEMBAYARAN LUNAS', $msg);
        $this->assertStringContainsString('Rahmat Hidayat', $msg);
        $this->assertStringContainsString('INV-202701-0888', $msg);
        $this->assertStringContainsString('Rp 166.500', $msg);
        $this->assertStringContainsString('Transfer Bank (BRI)', $msg);
        $this->assertStringContainsString('0858 4637 6400', $msg);
        $this->assertStringNotContainsString('{nominal_bayar}', $msg);
        $this->assertStringNotContainsString('{metode_bayar}', $msg);

        $oldPaid->refresh();
        $newPaid->refresh();
        $this->assertNull($oldPaid->wa_paid_notified_at);
        $this->assertNotNull($newPaid->wa_paid_notified_at);
        $this->assertSame(1, WaCampaign::withoutGlobalScopes()->where('target_type', 'auto_paid_receipt')->count());

        // Jalankan lagi -> ZERO double-send!
        $res2 = $svc->dispatchPendingPaidReceipts(
            onlyCompanyId: $holding->id,
            limitPerCompany: 10,
            sleepBetweenMessages: false,
            now: $enabledSince->copy()->addMinutes(25)
        );
        $this->assertSame(0, $res2['sent']);
        $this->assertCount(1, $fakeGw->sent);
    }
}
