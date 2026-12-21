<?php

namespace Tests\Feature;

use App\Http\Middleware\AffiliatePortalSession;
use App\Http\Middleware\EnsureCompanyModule;
use App\Models\Area;
use App\Models\Company;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Ont;
use App\Models\Survey;
use App\Models\User;
use App\Services\RadiusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class MitraNetworkFlowFixesTest extends TestCase
{
    private Company $mitraCompact;
    private Company $mitraNetworkData;
    private User $compactAdmin;
    private User $netDataAdmin;
    private Area $area1;
    private InternetPackage $pkg;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance('env', 'testing');
        config([
            'app.env' => 'testing',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'app.timezone' => 'Asia/Jakarta',
        ]);
        DB::purge('sqlite');

        $this->withoutMiddleware([
            ValidateCsrfToken::class,
            AffiliatePortalSession::class,
        ]);

        $this->buildSchema();
    }

    private function buildSchema(): void
    {
        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('brand_name')->nullable();
            $t->json('allowed_modules')->nullable();
            $t->boolean('is_holding')->default(false);
            $t->string('status')->default('active');
            $t->integer('max_customers')->nullable();
            $t->string('mitra_type')->nullable();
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
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('role')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->json('accessible_areas')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('is_on_duty')->default(false);
            $t->boolean('is_gps_enabled')->default(false);
            $t->string('last_location_name')->nullable();
            $t->string('last_location_accuracy')->nullable();
            $t->timestamps();
        });
        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->decimal('balance', 15, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('active');
            $t->string('tier')->default('regular');
            $t->boolean('can_sell_vouchers')->default(true);
            $t->boolean('can_pay_bills')->default(true);
            $t->string('referral_code')->nullable();
            $t->timestamps();
        });
        Schema::create('affiliate_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('status')->default('active');
            $t->string('referral_code')->nullable();
            $t->timestamps();
        });
        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('role')->nullable();
            $t->string('status')->default('active');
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
            $t->text('coverage_villages')->nullable();
            $t->timestamps();
        });
        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->decimal('price', 15, 2)->default(150000);
            $t->integer('speed_mbps')->default(10);
            $t->string('access_mode')->default('PPPOE');
            $t->boolean('is_active')->default(true);
            $t->boolean('is_visible_to_sales')->default(true);
            $t->timestamps();
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('customer_code')->nullable()->unique();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->text('address')->nullable();
            $t->string('area')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->unsignedBigInteger('sales_id')->nullable();
            $t->string('referral_code')->nullable();
            $t->string('status')->default('booking');
            $t->string('service_status')->default('berbayar');
            $t->boolean('is_reseller')->default(false);
            $t->boolean('is_audited')->default(false);
            $t->decimal('base_amount', 15, 2)->default(150000);
            $t->decimal('installation_fee', 15, 2)->default(0);
            $t->string('billing_type')->default('prabayar');
            $t->string('billing_cycle')->default('default');
            $t->integer('billing_day')->nullable();
            $t->decimal('tax_ppn', 5, 2)->default(0);
            $t->decimal('tax_bhp', 5, 2)->default(0);
            $t->decimal('tax_uso', 5, 2)->default(0);
            $t->date('registration_date')->nullable();
            $t->date('activation_date')->nullable();
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->string('psb_payment_status')->nullable();
            $t->dateTime('psb_paid_at')->nullable();
            $t->string('psb_payment_method')->nullable();
            $t->unsignedBigInteger('psb_received_by')->nullable();
            $t->unsignedBigInteger('psb_income_id')->nullable();
            $t->text('psb_notes')->nullable();
            $t->string('identity_photo')->nullable();
            $t->string('house_photo')->nullable();
            $t->boolean('is_migrated')->default(false);
            $t->string('cancel_reason')->nullable();
            $t->string('cancel_stage')->nullable();
            $t->date('cancel_date')->nullable();
            $t->string('wifi_ssid')->nullable();
            $t->string('wifi_password')->nullable();
            $t->text('notes')->nullable();
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('odps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('odc_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->integer('total_ports')->default(8);
            $t->integer('used_ports')->default(0);
            $t->string('status')->default('active');
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->timestamps();
        });
        Schema::create('odp_ports', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('odp_id');
            $t->integer('port_number');
            $t->string('status')->default('available');
            $t->string('description')->nullable();
            $t->timestamps();
        });
        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->unsignedBigInteger('odp_port_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->integer('port_number')->nullable();
            $t->string('ont_id')->nullable();
            $t->string('serial_number')->nullable();
            $t->string('brand')->nullable();
            $t->string('model')->nullable();
            $t->string('rx_power')->nullable();
            $t->string('initial_rx_power')->nullable();
            $t->string('wifi_ssid')->nullable();
            $t->string('wifi_password')->nullable();
            $t->string('pppoe_user')->nullable();
            $t->string('pppoe_password')->nullable();
            $t->string('vlan_mode')->nullable();
            $t->string('vlan_id')->nullable();
            $t->string('access_mode')->nullable();
            $t->boolean('free_hotspot')->default(false);
            $t->string('hotspot_user')->nullable();
            $t->string('hotspot_password')->nullable();
            $t->string('hotspot_vlan_id')->nullable();
            $t->string('ip_login')->nullable();
            $t->string('login_user')->nullable();
            $t->string('login_password')->nullable();
            $t->string('start_time')->nullable();
            $t->string('end_time')->nullable();
            $t->string('photo_odp')->nullable();
            $t->string('photo_installation')->nullable();
            $t->string('photo_ont')->nullable();
            $t->string('photo_customer')->nullable();
            $t->string('photo_redaman')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
        });
        Schema::create('surveys', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->integer('port_number')->nullable();
            $t->unsignedBigInteger('surveyor_id')->nullable();
            $t->string('feasibility')->default('feasible');
            $t->date('survey_date')->nullable();
            $t->timestamp('rolled_back_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('technician_schedules', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('technician_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->date('scheduled_date')->nullable();
            $t->string('scheduled_time')->nullable();
            $t->string('type')->nullable();
            $t->string('status')->default('scheduled');
            $t->text('notes')->nullable();
            $t->timestamps();
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('reseller_id')->nullable();
            $t->string('invoice_number')->nullable();
            $t->integer('period_month')->nullable();
            $t->integer('period_year')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->date('due_date')->nullable();
            $t->date('issued_date')->nullable();
            $t->date('promise_date')->nullable();
            $t->dateTime('isolation_at')->nullable();
            $t->string('status')->default('unpaid');
            $t->boolean('is_prorata')->default(false);
            $t->string('billing_type')->nullable();
            $t->string('billing_cycle')->nullable();
            $t->boolean('is_reseller_balance')->default(false);
            $t->text('notes')->nullable();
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
            $t->text('status_before')->nullable();
            $t->text('status_after')->nullable();
            $t->text('notes')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });
        Schema::create('master_fees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->decimal('nominal', 15, 2)->default(0);
            $t->timestamps();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ([
            'menu_customers_booking',
            'customers_booking_create',
            'customers_booking_edit',
            'menu_customers_installed',
            'customers_installed_assign',
            'customers_installed_report',
            'customers_installed_view_all',
            'menu_customers_activation',
            'customers_activation_activate',
            'customers_activation_view_all',
            'customers_installed_audit',
            'menu_routers',
            'menu_network_odp',
            'menu_network_ont',
        ] as $perm) {
            Permission::create(['name' => $perm, 'guard_name' => 'web']);
        }

        Company::create(['id' => 1, 'name' => 'Holding', 'is_holding' => true, 'status' => 'active']);
        $this->mitraCompact = Company::create([
            'id' => 2,
            'name' => 'Mitra Ringkas',
            'code' => 'MRG',
            'allowed_modules' => ['customers', 'billing', 'vouchers'],
            'status' => 'active',
        ]);
        $this->mitraCompact->settings()->create(['key' => 'feature_psb_survey_required', 'value' => '0']);
        $this->mitraCompact->settings()->create(['key' => 'feature_ftth_required', 'value' => '0']);

        $this->mitraNetworkData = Company::create([
            'id' => 3,
            'name' => 'Mitra Data Jaringan',
            'code' => 'MDJ',
            'allowed_modules' => ['customers', 'billing', 'network_data', 'radar_tikor'],
            'status' => 'active',
        ]);
        $this->mitraNetworkData->settings()->create(['key' => 'feature_psb_survey_required', 'value' => '0']);
        $this->mitraNetworkData->settings()->create(['key' => 'feature_ftth_required', 'value' => '1']);
        $this->mitraNetworkData->settings()->create(['key' => 'feature_network_data_enabled', 'value' => '1']);

        $this->compactAdmin = User::create([
            'company_id' => $this->mitraCompact->id,
            'name' => 'Admin Ringkas',
            'email' => 'ringkas@example.com',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->compactAdmin->givePermissionTo([
            'menu_customers_booking', 'customers_booking_create', 'customers_booking_edit',
            'menu_customers_installed', 'customers_installed_assign', 'customers_installed_report', 'customers_installed_view_all',
            'menu_customers_activation', 'customers_activation_activate', 'customers_activation_view_all', 'customers_installed_audit', 'menu_routers',
        ]);

        $this->netDataAdmin = User::create([
            'company_id' => $this->mitraNetworkData->id,
            'name' => 'Admin NetData',
            'email' => 'netdata@example.com',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->netDataAdmin->givePermissionTo([
            'menu_customers_booking', 'customers_booking_create', 'customers_booking_edit',
            'menu_customers_installed', 'customers_installed_assign', 'customers_installed_report', 'customers_installed_view_all',
            'menu_customers_activation', 'customers_activation_activate', 'customers_activation_view_all', 'menu_network_odp', 'menu_network_ont', 'menu_routers',
        ]);

        $this->area1 = Area::create(['company_id' => $this->mitraNetworkData->id, 'name' => 'Area Mitra 1']);
        $this->pkg = InternetPackage::create([
            'company_id' => $this->mitraNetworkData->id,
            'name' => 'Paket 20 Mbps',
            'price' => 150000,
            'is_active' => true,
        ]);

        $radiusMock = \Mockery::mock(RadiusService::class)->shouldIgnoreMissing();
        $radiusMock->shouldReceive('syncCustomer')->andReturnNull();
        $radiusMock->shouldReceive('guard')->andReturnNull();
        $radiusMock->shouldReceive('enabled')->andReturn(false);
        $this->app->instance(RadiusService::class, $radiusMock);
    }

    public function test_pipe_delimited_company_module_middleware_allows_router_pppoe_and_odp_access_for_mitra(): void
    {
        $mw = new EnsureCompanyModule();

        $req = Request::create('/routers', 'GET');
        $req->setUserResolver(fn () => $this->compactAdmin);
        $resp = $mw->handle($req, fn () => response('OK', 200), 'network|customers|vouchers|network_data|dashboard_realtime');
        $this->assertSame(200, $resp->getStatusCode());

        $req2 = Request::create('/onts/generate-pppoe', 'GET');
        $req2->setUserResolver(fn () => $this->compactAdmin);
        $resp2 = $mw->handle($req2, fn () => response('OK', 200), 'customers|network|network_data|vouchers');
        $this->assertSame(200, $resp2->getStatusCode());

        $req3 = Request::create('/odps', 'GET');
        $req3->setUserResolver(fn () => $this->netDataAdmin);
        $resp3 = $mw->handle($req3, fn () => response('OK', 200), 'network|network_data|radar_tikor');
        $this->assertSame(200, $resp3->getStatusCode());

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $mw->handle($req, fn () => response('OK', 200), 'materials|payroll');
    }

    public function test_booking_without_survey_appears_in_activation_and_can_activate_directly_without_ftth(): void
    {
        $customer = Customer::create([
            'company_id' => $this->mitraCompact->id,
            'customer_code' => 'MRG-001',
            'name' => 'Pelanggan Tanpa Survey',
            'phone' => '08123456789',
            'area' => 'Area Mitra 1',
            'package_id' => $this->pkg->id,
            'status' => 'booking',
            'is_audited' => false,
            'base_amount' => 150000,
            'registration_date' => '2026-12-21',
        ]);

        // 1. Booking tampil di /customers/activation ketika psb_survey_required = false
        $indexRes = $this->actingAs($this->compactAdmin)
            ->withSession(['active_company_id' => $this->mitraCompact->id])
            ->get('/customers/activation');
        $indexRes->assertStatus(200);
        $this->assertStringContainsString('Pelanggan Tanpa Survey', $indexRes->getContent());

        // 2. Pelanggan status booking dapat langsung diaktivasi tanpa ODP/ONT karena ftth_required = false
        $actRes = $this->actingAs($this->compactAdmin)
            ->withSession(['active_company_id' => $this->mitraCompact->id])
            ->post("/customers/{$customer->id}/activate", [
                'activation_date' => '2026-12-21',
                'service_status' => 'berbayar',
                'billing_type' => 'prabayar',
                'pppoe_user' => 'tanpasurvey@mrg',
                'pppoe_password' => 'pass123',
                'psb_payment_status' => 'free',
            ]);
        $actRes->assertRedirect();
        $actRes->assertSessionHasNoErrors();

        $fresh = $customer->fresh();
        $this->assertSame('active', $fresh->status);
        $this->assertTrue((bool) $fresh->is_audited);
        $this->assertSame('tanpasurvey@mrg', $fresh->ont?->pppoe_user);
    }

    public function test_audit_allows_installing_customer_without_ont_when_ftth_required_is_disabled(): void
    {
        $customer = Customer::create([
            'company_id' => $this->mitraCompact->id,
            'customer_code' => 'MRG-002',
            'name' => 'Audit Tanpa ONT',
            'phone' => '08123456780',
            'status' => 'installing',
            'is_audited' => false,
            'registration_date' => '2026-12-21',
        ]);

        $res = $this->actingAs($this->compactAdmin)
            ->withSession(['active_company_id' => $this->mitraCompact->id])
            ->post("/customers/{$customer->id}/audit", ['notes' => 'Siap aktif non-FTTH']);

        $res->assertRedirect();
        $res->assertSessionHasNoErrors();
        $this->assertTrue((bool) $customer->fresh()->is_audited);
    }

    public function test_activation_and_direct_activate_attach_ont_odp_and_port_when_ftth_is_enabled(): void
    {
        $odp = Odp::create([
            'company_id' => $this->mitraNetworkData->id,
            'area_id' => $this->area1->id,
            'name' => 'ODP-MDJ-01',
            'total_ports' => 8,
            'used_ports' => 0,
            'status' => 'active',
        ]);

        $stockOnt1 = Ont::create([
            'company_id' => $this->mitraNetworkData->id,
            'area_id' => $this->area1->id,
            'serial_number' => 'ZTEG11112222',
            'brand' => 'ZTE',
            'model' => 'F609',
            'status' => 'Sudah Set',
        ]);

        // A. Direct activate tanpa ODP wajib ditolak ketika ftth_required = true
        $failDirect = $this->actingAs($this->netDataAdmin)
            ->withSession(['active_company_id' => $this->mitraNetworkData->id])
            ->post('/customers', [
                'name' => 'Direct Tanpa ODP',
                'phone' => '08120001111',
                'address' => 'Jl. Test 1',
                'area' => 'Area Mitra 1',
                'package_id' => $this->pkg->id,
                'registration_date' => '2026-12-21',
                'direct_activate' => true,
                'pppoe_user' => 'direct1@mdj',
            ]);
        $failDirect->assertStatus(302);
        $failDirect->assertSessionHasErrors('odp_id');
        $this->assertNull(Customer::where('name', 'Direct Tanpa ODP')->first());

        // B. Direct activate dengan ONT gudang, ODP, Port 2, & Redaman tersimpan utuh
        $okDirect = $this->actingAs($this->netDataAdmin)
            ->withSession(['active_company_id' => $this->mitraNetworkData->id])
            ->post('/customers', [
                'name' => 'Direct Dengan ODP',
                'phone' => '08120002222',
                'address' => 'Jl. Test 2',
                'area' => 'Area Mitra 1',
                'package_id' => $this->pkg->id,
                'registration_date' => '2026-12-21',
                'direct_activate' => true,
                'pppoe_user' => 'direct2@mdj',
                'pppoe_password' => 'secret123',
                'ont_id' => $stockOnt1->id,
                'odp_id' => $odp->id,
                'port_number' => 2,
                'rx_power' => '-19.25',
            ]);
        $okDirect->assertRedirect();
        $okDirect->assertSessionHasNoErrors();

        $custDirect = Customer::where('name', 'Direct Dengan ODP')->firstOrFail();
        $this->assertSame('active', $custDirect->status);
        $this->assertSame($stockOnt1->id, $custDirect->ont->id);
        $this->assertSame($odp->id, (int) $custDirect->ont->odp_id);
        $this->assertSame(2, (int) $custDirect->ont->port_number);
        $this->assertSame('-19.25', (string) $custDirect->ont->rx_power);
        $this->assertSame('direct2@mdj', $custDirect->ont->pppoe_user);
        $this->assertSame(1, (int) $odp->fresh()->used_ports);
        $this->assertSame('used', OdpPort::where('odp_id', $odp->id)->where('port_number', 2)->value('status'));

        // C. Aktivasi dari antrean booking pada mitra yang sama menggunakan Port 3 & SN manual
        $bookingCust = Customer::create([
            'company_id' => $this->mitraNetworkData->id,
            'customer_code' => 'MDJ-009',
            'name' => 'Booking Aktivasi ODP',
            'phone' => '08120003333',
            'area_id' => $this->area1->id,
            'area' => 'Area Mitra 1',
            'package_id' => $this->pkg->id,
            'status' => 'booking',
            'base_amount' => 150000,
            'registration_date' => '2026-12-21',
        ]);

        // Bentrok port 2 ditolak
        $conflictPort = $this->actingAs($this->netDataAdmin)
            ->withSession(['active_company_id' => $this->mitraNetworkData->id])
            ->post("/customers/{$bookingCust->id}/activate", [
                'activation_date' => '2026-12-21',
                'odp_id' => $odp->id,
                'port_number' => 2,
                'pppoe_user' => 'booking1@mdj',
                'psb_payment_status' => 'free',
            ]);
        $conflictPort->assertSessionHasErrors('port_number');

        // Port 3 berhasil
        $okAct = $this->actingAs($this->netDataAdmin)
            ->withSession(['active_company_id' => $this->mitraNetworkData->id])
            ->post("/customers/{$bookingCust->id}/activate", [
                'activation_date' => '2026-12-21',
                'odp_id' => $odp->id,
                'port_number' => 3,
                'ont_serial_number' => 'HWTC99887766',
                'rx_power' => '-20.10',
                'pppoe_user' => 'booking1@mdj',
                'pppoe_password' => 'pass999',
                'psb_payment_status' => 'free',
            ]);
        $okAct->assertRedirect();
        $okAct->assertSessionHasNoErrors();

        $freshBook = $bookingCust->fresh('ont');
        $this->assertSame('active', $freshBook->status);
        $this->assertSame('HWTC99887766', $freshBook->ont->serial_number);
        $this->assertSame($odp->id, (int) $freshBook->ont->odp_id);
        $this->assertSame(3, (int) $freshBook->ont->port_number);
        $this->assertSame(2, (int) $odp->fresh()->used_ports);
        $this->assertNotNull(Survey::where('customer_id', $freshBook->id)->where('odp_id', $odp->id)->where('port_number', 3)->first());
    }

    public function test_operational_preset_route_middleware_and_workflow_guards_are_enforced(): void
    {
        // 1. Verify critical preset routes carry expected company_module middleware in routes/web.php
        $routes = app('router')->getRoutes();
        $this->assertContains('company_module:tickets', $routes->getByName('pgk.index')->gatherMiddleware());
        $this->assertContains('company_module:tickets', $routes->getByName('cbp.index')->gatherMiddleware());
        $this->assertContains('company_module:tickets', $routes->getByName('tickets.index')->gatherMiddleware());
        $this->assertContains('company_module:tickets', $routes->getByName('operational.daily-progress.index')->gatherMiddleware());
        $this->assertContains('company_module:tickets|network|network_data', $routes->getByName('operational.network-maintenance.index')->gatherMiddleware());
        $this->assertContains('company_module:customers', $routes->getByName('customers.activation')->gatherMiddleware());
        $this->assertContains('company_module:billing', $routes->getByName('invoices.index')->gatherMiddleware());

        // 2. HTTP routes without tickets/network module return 403 for RT/RW-like preset
        foreach (['/pgk', '/cbp', '/operational/daily-progress', '/operational/network-maintenance'] as $blockedUrl) {
            $resp = $this->actingAs($this->compactAdmin)
                ->withSession(['active_company_id' => $this->mitraCompact->id])
                ->get($blockedUrl);
            $resp->assertForbidden();
        }

        // 3. EnsureCompanyModule allows network_data mitra for operational network maintenance
        $mw = new EnsureCompanyModule();
        $netMaintReq = Request::create('/operational/network-maintenance', 'GET');
        $netMaintReq->setUserResolver(fn () => $this->netDataAdmin);
        $netMaintResp = $mw->handle($netMaintReq, fn () => response('OK', 200), 'tickets|network|network_data');
        $this->assertSame(200, $netMaintResp->getStatusCode());

        // 4. Registering reseller when resellers module is disabled is rejected
        $pkgCompact = InternetPackage::create([
            'company_id' => $this->mitraCompact->id,
            'name' => 'Paket Hemat 10 Mbps',
            'price' => 100000,
            'is_active' => true,
        ]);

        $resellerDenied = $this->actingAs($this->compactAdmin)
            ->withSession(['active_company_id' => $this->mitraCompact->id])
            ->post('/customers', [
                'name' => 'Calon Reseller Ditolak',
                'phone' => '08120007777',
                'address' => 'Jl. Test 3',
                'area' => 'Area Mitra 1',
                'package_id' => $pkgCompact->id,
                'registration_date' => '2026-12-21',
                'is_reseller' => 1,
            ]);
        $resellerDenied->assertSessionHasErrors('is_reseller');

        // 5. Requesting survey when psb_survey_required = false redirects to activation cleanly without moving to survey
        $booking = Customer::create([
            'company_id' => $this->mitraCompact->id,
            'customer_code' => 'MRG-901',
            'name' => 'Booking Tanpa Survey',
            'phone' => '08120008888',
            'area' => 'Area Mitra 1',
            'package_id' => $pkgCompact->id,
            'status' => 'booking',
            'base_amount' => 100000,
            'registration_date' => '2026-12-21',
        ]);

        $surveyBypass = $this->actingAs($this->compactAdmin)
            ->withSession(['active_company_id' => $this->mitraCompact->id])
            ->post("/customers/{$booking->id}/request-survey");
        $surveyBypass->assertRedirect(route('customers.activation'));
        $surveyBypass->assertSessionHas('info');
        $this->assertSame('booking', $booking->fresh()->status);
    }

    public function test_simple_technician_psb_flow_works_end_to_end_for_compact_and_network_data_presets(): void
    {
        $compactTech = User::create([
            'company_id' => $this->mitraCompact->id,
            'name' => 'Teknisi Ringkas',
            'email' => 'tek.ringkas@example.com',
            'role' => 'teknisi',
            'is_active' => true,
        ]);
        $compactTech->givePermissionTo(['menu_customers_installed', 'customers_installed_report']);

        $pkgCompact = InternetPackage::create([
            'company_id' => $this->mitraCompact->id,
            'name' => 'Paket Ringkas 15M',
            'price' => 125000,
            'is_active' => true,
        ]);

        // 1. Pendaftaran pelanggan baru dengan opsi "Pasang Teknisi" (send_to_install = true) langsung masuk status installing
        $createRes = $this->actingAs($this->compactAdmin)
            ->withSession(['active_company_id' => $this->mitraCompact->id])
            ->post('/customers', [
                'name' => 'Pelanggan Pasang Teknisi',
                'phone' => '08129990001',
                'address' => 'Jl. Sederhana No. 1',
                'area' => 'Area Mitra 1',
                'package_id' => $pkgCompact->id,
                'registration_date' => '2026-12-21',
                'direct_activate' => false,
                'send_to_install' => true,
            ]);
        $createRes->assertRedirect();
        $createRes->assertSessionHasNoErrors();

        $cust = Customer::where('name', 'Pelanggan Pasang Teknisi')->firstOrFail();
        $this->assertSame('installing', $cust->status);
        $this->assertFalse((bool) $cust->is_audited);

        // Juga pastikan booking biasa bisa dikirim ke Pasang Teknisi lewat mark-installing
        $bookCust = Customer::create([
            'company_id' => $this->mitraCompact->id,
            'customer_code' => 'MRG-950',
            'name' => 'Booking Kirim Teknisi',
            'phone' => '08129990002',
            'area' => 'Area Mitra 1',
            'package_id' => $pkgCompact->id,
            'status' => 'booking',
            'base_amount' => 125000,
            'registration_date' => '2026-12-21',
        ]);
        $markRes = $this->actingAs($this->compactAdmin)
            ->withSession(['active_company_id' => $this->mitraCompact->id])
            ->post("/customers/{$bookCust->id}/mark-installing");
        $markRes->assertRedirect();
        $this->assertSame('installing', $bookCust->fresh()->status);

        // 2. Admin menjadwalkan teknisi (tanpa perlu material gudang / stok ONT)
        $assignRes = $this->actingAs($this->compactAdmin)
            ->withSession(['active_company_id' => $this->mitraCompact->id])
            ->post("/customers/{$cust->id}/assign-install", [
                'technician_ids' => [$compactTech->id],
                'scheduled_date' => '2026-12-21',
                'scheduled_time' => '10:30',
                'notes' => 'Pasang router rumah depan',
                'send_wa' => false,
            ]);
        $assignRes->assertRedirect();
        $assignRes->assertSessionHasNoErrors();
        $this->assertDatabaseHas('technician_schedules', [
            'customer_id' => $cust->id,
            'technician_id' => $compactTech->id,
            'type' => 'installation',
            'status' => 'scheduled',
        ]);

        // 3. Teknisi menyelesaikan laporan sederhana tanpa ODP/Port/Redaman & tanpa klik jam mulai/selesai manual -> otomatis is_audited = true!
        $reportRes = $this->actingAs($compactTech)
            ->withSession(['active_company_id' => $this->mitraCompact->id])
            ->post("/customers/{$cust->id}/assign-ont", [
                'serial_number' => 'TPLINK-RUMAH-01',
                'wifi_ssid' => 'WIFI_KELUARGA_01',
                'wifi_password' => 'sandiaman123',
            ]);
        $reportRes->assertRedirect();
        $reportRes->assertSessionHasNoErrors();

        $custAfterReport = $cust->fresh('ont');
        $this->assertTrue((bool) $custAfterReport->is_audited);
        $this->assertSame('WIFI_KELUARGA_01', $custAfterReport->wifi_ssid);
        $this->assertSame('TPLINK-RUMAH-01', $custAfterReport->ont?->serial_number);
        $this->assertDatabaseHas('technician_schedules', [
            'customer_id' => $cust->id,
            'technician_id' => $compactTech->id,
            'type' => 'installation',
            'status' => 'done',
        ]);

        // 4. Admin/NOC mengaktifkan layanan pelanggan
        $actRes = $this->actingAs($this->compactAdmin)
            ->withSession(['active_company_id' => $this->mitraCompact->id])
            ->post("/customers/{$cust->id}/activate", [
                'activation_date' => '2026-12-21',
                'service_status' => 'berbayar',
                'billing_type' => 'prabayar',
                'pppoe_user' => 'pasangteknisi@mrg',
                'pppoe_password' => '123456',
                'psb_payment_status' => 'free',
            ]);
        $actRes->assertRedirect();
        $actRes->assertSessionHasNoErrors();
        $this->assertSame('active', $cust->fresh()->status);
    }
}
