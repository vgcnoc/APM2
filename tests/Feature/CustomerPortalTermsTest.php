<?php

namespace Tests\Feature;

use App\Http\Controllers\CustomerAreaController;
use App\Models\Area;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerAgreement;
use App\Models\InternetPackage;
use App\Models\SubscriptionTermsTemplate;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerPortalTermsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.env' => 'testing',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('brand_name')->nullable();
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('address')->nullable();
            $t->string('logo_url')->nullable();
            $t->boolean('is_holding')->default(false);
            $t->string('status')->default('active');
            $t->timestamps();
            $t->softDeletes();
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
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });
        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password')->nullable();
            $t->string('role')->nullable();
            $t->boolean('is_active')->default(true);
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
            $t->string('speed')->nullable();
            $t->integer('speed_mbps')->nullable();
            $t->decimal('price', 12, 2)->default(0);
            $t->decimal('installation_fee', 12, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('status')->nullable();
            $t->timestamps();
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('sales_id')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('address')->nullable();
            $t->string('nik')->nullable();
            $t->string('area')->nullable();
            $t->string('status')->default('active');
            $t->string('service_status')->default('paid');
            $t->decimal('base_amount', 12, 2)->nullable();
            $t->decimal('tax_ppn', 5, 2)->nullable();
            $t->decimal('installation_fee', 12, 2)->nullable();
            $t->string('psb_payment_status')->nullable();
            $t->date('registration_date')->nullable();
            $t->date('activation_date')->nullable();
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('subscription_terms_templates', function (Blueprint $t) {
            $t->id();
            $t->string('title');
            $t->string('type')->default('general');
            $t->longText('content');
            $t->boolean('requires_employee_signature')->default(true);
            $t->boolean('requires_customer_signature')->default(true);
            $t->boolean('is_active')->default(true);
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        Schema::create('customer_agreements', function (Blueprint $t) {
            $t->id();
            $t->string('agreement_number');
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('terms_template_id')->nullable();
            $t->string('stage')->default('booking');
            $t->string('title')->nullable();
            $t->longText('content_snapshot')->nullable();
            $t->string('customer_name')->nullable();
            $t->string('customer_phone')->nullable();
            $t->longText('customer_signature')->nullable();
            $t->timestamp('customer_signed_at')->nullable();
            $t->unsignedBigInteger('employee_id')->nullable();
            $t->string('employee_name')->nullable();
            $t->longText('employee_signature')->nullable();
            $t->timestamp('employee_signed_at')->nullable();
            $t->string('ip_address')->nullable();
            $t->string('user_agent')->nullable();
            $t->string('status')->default('signed');
            $t->text('notes')->nullable();
            $t->timestamps();
        });
    }

    public function test_authenticated_customer_receives_rendered_sanitized_terms_and_own_agreement(): void
    {
        $holding = Company::create([
            'name' => 'PT VIRUZS GLOBAL CONNECTION',
            'brand_name' => 'VIRUZS.NET',
            'address' => 'Desa Sirnajaya Warungkiara',
            'phone' => '088976397034',
            'email' => 'helpdesk@viruzs.net',
            'is_holding' => true,
            'status' => 'active',
        ]);

        $area = Area::create(['company_id' => $holding->id, 'name' => 'BC 1']);
        $pkg = InternetPackage::create([
            'company_id' => $holding->id,
            'name' => 'INTERNET HEBAT 20 MBPS',
            'speed' => '20 Mbps',
            'speed_mbps' => 20,
            'price' => 150000,
        ]);

        $userA = User::create([
            'company_id' => $holding->id,
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'role' => 'customer',
        ]);
        $userB = User::create([
            'company_id' => $holding->id,
            'name' => 'Pelanggan Lain',
            'email' => 'other@example.com',
            'role' => 'customer',
        ]);

        $customerA = Customer::create([
            'company_id' => $holding->id,
            'user_id' => $userA->id,
            'package_id' => $pkg->id,
            'area_id' => $area->id,
            'customer_code' => 'CUS-009911',
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'phone' => '081234567890',
            'address' => 'Kp. Cilandak RT 01',
            'status' => 'active',
            'service_status' => 'paid',
            'base_amount' => 150000,
            'tax_ppn' => 0,
        ]);
        $customerB = Customer::create([
            'company_id' => $holding->id,
            'user_id' => $userB->id,
            'package_id' => $pkg->id,
            'area_id' => $area->id,
            'customer_code' => 'CUS-009922',
            'name' => 'Pelanggan Lain',
            'status' => 'active',
            'service_status' => 'paid',
        ]);

        $template = SubscriptionTermsTemplate::create([
            'title' => 'Syarat & Ketentuan Resmi',
            'type' => 'general',
            'content' => '<h3>Identitas</h3><p>Nama: {nama_pelanggan} ({id_pelanggan}) - Paket {paket}</p><script>alert(1)</script><p><a href="javascript:alert(2)" onclick="evil()">Link Jahat</a> <a href="https://bill.viruzs.my.id">Portal Resmi</a></p><h3>Ketentuan Pembayaran</h3><ol><li>Jatuh tempo tanggal 15 setiap bulan.</li></ol>',
            'is_active' => true,
        ]);

        $agreementA = CustomerAgreement::create([
            'agreement_number' => 'SK-BKG-202612-0001',
            'customer_id' => $customerA->id,
            'terms_template_id' => $template->id,
            'stage' => 'booking',
            'title' => 'Perjanjian Budi',
            'content_snapshot' => '<p>Salinan perjanjian Budi</p><script>bad()</script>',
            'customer_name' => 'Budi Santoso',
            'customer_signature' => 'data:image/png;base64,AAA',
            'customer_signed_at' => now(),
            'employee_name' => 'Petugas A',
            'status' => 'signed',
        ]);

        CustomerAgreement::create([
            'agreement_number' => 'SK-BKG-202612-9999',
            'customer_id' => $customerB->id,
            'terms_template_id' => $template->id,
            'stage' => 'booking',
            'title' => 'Perjanjian Rahasia Lain',
            'content_snapshot' => '<p>Rahasia pelanggan B</p>',
            'customer_name' => 'Pelanggan Lain',
            'customer_signed_at' => now(),
            'status' => 'signed',
        ]);

        $this->actingAs($userA);

        $controller = app(CustomerAreaController::class);
        $response = $controller->subscriptionTerms(Request::create('/my/subscription-terms', 'GET'));
        $payload = $response->getData(true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Syarat & Ketentuan Resmi', $payload['title']);
        $this->assertStringContainsString('Budi Santoso', $payload['content_html']);
        $this->assertStringContainsString('CUS-009911', $payload['content_html']);
        $this->assertStringContainsString('INTERNET HEBAT 20 MBPS', $payload['content_html']);
        $this->assertStringNotContainsString('{nama_pelanggan}', $payload['content_html']);
        $this->assertStringNotContainsString('<script', $payload['content_html']);
        $this->assertStringNotContainsString('javascript:', $payload['content_html']);
        $this->assertStringNotContainsString('onclick', $payload['content_html']);
        $this->assertStringContainsString('https://bill.viruzs.my.id', $payload['content_html']);

        $this->assertCount(2, $payload['sections']);
        $this->assertSame('Identitas', $payload['sections'][0]['label']);
        $this->assertSame('Ketentuan Pembayaran', $payload['sections'][1]['label']);

        $this->assertNotNull($payload['agreement']);
        $this->assertSame('SK-BKG-202612-0001', $payload['agreement']['agreement_number']);
        $this->assertStringContainsString('/agreements/' . $agreementA->id . '/print', $payload['agreement']['print_url']);
        $this->assertStringNotContainsString('<script', (string) $payload['agreement']['content_snapshot_html']);
        $this->assertStringNotContainsString('SK-BKG-202612-9999', json_encode($payload));
    }

    public function test_mitra_customer_uses_mitra_branding_and_default_template_fallback(): void
    {
        $mitra = Company::create([
            'name' => 'CV Dania Network',
            'brand_name' => 'Dania Net',
            'address' => 'Jl. Barengkok No. 9',
            'phone' => '085780663340',
            'email' => 'cs@danianet.id',
            'is_holding' => false,
            'status' => 'active',
        ]);

        $user = User::create([
            'company_id' => $mitra->id,
            'name' => 'Siti Aminah',
            'email' => 'siti@danianet.id',
            'role' => 'customer',
        ]);

        Customer::create([
            'company_id' => $mitra->id,
            'user_id' => $user->id,
            'customer_code' => 'DN-0001',
            'name' => 'Siti Aminah',
            'address' => 'Kp. Barengkok',
            'status' => 'active',
            'service_status' => 'paid',
            'base_amount' => 125000,
        ]);

        $this->actingAs($user);

        $controller = app(CustomerAreaController::class);
        $response = $controller->subscriptionTerms(Request::create('/my/subscription-terms', 'GET'));
        $payload = $response->getData(true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($payload['fallback_used']);
        $this->assertSame('Dania Net', $payload['company']['name']);
        $this->assertSame('Jl. Barengkok No. 9', $payload['company']['address']);
        $this->assertStringContainsString('Dania Net', $payload['content_html']);
        $this->assertStringContainsString('Jl. Barengkok No. 9', $payload['content_html']);
        $this->assertStringContainsString('Siti Aminah', $payload['content_html']);
        $this->assertNull($payload['agreement']);
        // Fallback tidak boleh memutasi DB pada request GET read-only
        $this->assertSame(0, SubscriptionTermsTemplate::count());
    }

    public function test_guest_cannot_fetch_customer_portal_terms(): void
    {
        $controller = app(CustomerAreaController::class);
        $response = $controller->subscriptionTerms(Request::create('/my/subscription-terms', 'GET'));
        $this->assertSame(401, $response->getStatusCode());
    }
}
