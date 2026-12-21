<?php

namespace Tests\Feature;

use App\Http\Controllers\DataMigrationController;
use App\Models\Area;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\CustomerInstalledMaterial;
use App\Models\Employee;
use App\Models\Material;
use App\Models\MaterialTransaction;
use App\Models\Odp;
use App\Models\Ont;
use App\Models\Role;
use App\Models\Survey;
use App\Models\TechnicianSchedule;
use App\Models\User;
use App\Services\DataMigrationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DataMigrationOperationalPresetTest extends TestCase
{
    private Company $holding;
    private User $holdingSuper;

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
        Cache::flush();

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('brand_name')->nullable();
            $t->string('status')->default('active');
            $t->boolean('is_holding')->default(false);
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
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password');
            $t->string('role')->default('admin');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('bank_name')->nullable();
            $t->string('bank_account_number')->nullable();
            $t->string('bank_account_holder')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('guard_name')->default('web');
            $t->timestamp('permissions_customized_at')->nullable();
            $t->timestamps();
        });

        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });

        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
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

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->integer('speed_mbps')->default(20);
            $t->integer('price')->default(150000);
            $t->string('access_mode')->default('pppoe');
            $t->string('rate_limit')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->text('address')->nullable();
            $t->string('area')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->unsignedBigInteger('sales_id')->nullable();
            $t->decimal('base_amount', 12, 2)->default(0);
            $t->decimal('installation_fee', 12, 2)->default(0);
            $t->string('status')->default('active');
            $t->string('service_status')->default('berbayar');
            $t->string('billing_type')->default('prabayar');
            $t->string('billing_cycle')->default('calendar');
            $t->date('registration_date')->nullable();
            $t->date('activation_date')->nullable();
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->string('identity_photo')->nullable();
            $t->boolean('is_audited')->default(false);
            $t->boolean('is_migrated')->default(false);
            $t->boolean('connection_disabled')->default(false);
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->text('notes')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('olts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->string('ip_address')->nullable();
            $t->integer('total_pon_ports')->default(8);
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('odcs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('olt_id')->nullable();
            $t->unsignedBigInteger('pon_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->integer('pon_port')->default(1);
            $t->string('name');
            $t->integer('capacity')->default(48);
            $t->string('splitter_ratio')->default('1:8');
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('olt_pons', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('olt_id');
            $t->integer('pon_number')->default(1);
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('odps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('odc_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->integer('total_ports')->default(8);
            $t->integer('used_ports')->default(0);
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->string('status')->default('active');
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
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('ont_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->unsignedBigInteger('odp_port_id')->nullable();
            $t->integer('port_number')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('material_transaction_item_id')->nullable();
            $t->string('serial_number')->nullable();
            $t->string('mac_address')->nullable();
            $t->string('brand')->nullable();
            $t->string('model')->nullable();
            $t->decimal('rx_power', 6, 2)->nullable();
            $t->decimal('initial_rx_power', 6, 2)->nullable();
            $t->string('pppoe_user')->nullable();
            $t->string('pppoe_password')->nullable();
            $t->string('vlan_id')->nullable();
            $t->string('access_mode')->default('PPPOE');
            $t->string('ip_login')->nullable();
            $t->string('login_user')->nullable();
            $t->string('login_password')->nullable();
            $t->string('start_time')->nullable();
            $t->string('end_time')->nullable();
            $t->boolean('free_hotspot')->default(false);
            $t->string('hotspot_user')->nullable();
            $t->string('hotspot_password')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('surveys', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->integer('port_number')->nullable();
            $t->unsignedBigInteger('surveyor_id')->nullable();
            $t->string('feasibility')->default('feasible');
            $t->decimal('distance_meters', 8, 2)->default(0);
            $t->decimal('signal_loss', 6, 2)->nullable();
            $t->date('survey_date')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('technician_schedules', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('technician_id');
            $t->date('scheduled_date')->nullable();
            $t->string('scheduled_time')->nullable();
            $t->string('type');
            $t->string('status')->default('scheduled');
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('materials', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->string('category')->nullable();
            $t->string('unit')->default('unit');
            $t->decimal('stock', 12, 2)->default(0);
            $t->decimal('price_per_unit', 12, 2)->default(0);
            $t->decimal('selling_price', 12, 2)->default(0);
            $t->integer('meter_per_roll')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('is_migration')->default(false);
            $t->timestamps();
        });

        Schema::create('customer_installed_materials', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('material_id')->nullable();
            $t->string('item_name');
            $t->string('serial_number')->nullable();
            $t->decimal('quantity', 10, 2)->default(1);
            $t->string('unit')->default('unit');
            $t->timestamp('installed_at')->nullable();
            $t->string('installation_source')->nullable();
            $t->string('status')->default('installed');
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('material_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('transaction_number');
            $t->string('type')->default('out');
            $t->string('status')->default('approved');
            $t->date('date')->nullable();
            $t->string('technician_name')->nullable();
            $t->text('purpose')->nullable();
            $t->string('source_type')->nullable();
            $t->unsignedBigInteger('source_id')->nullable();
            $t->string('source_reference')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->text('notes')->nullable();
            $t->decimal('total_cost', 12, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('material_transaction_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('material_transaction_id');
            $t->unsignedBigInteger('material_id');
            $t->decimal('quantity', 10, 2)->default(1);
            $t->string('unit')->default('unit');
            $t->decimal('price_per_unit', 12, 2)->default(0);
            $t->decimal('total_price', 12, 2)->default(0);
            $t->decimal('stock_before', 12, 2)->default(0);
            $t->decimal('stock_after', 12, 2)->default(0);
            $t->string('condition')->nullable();
            $t->boolean('is_registered_to_ont')->default(false);
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('invoice_number')->nullable();
            $t->integer('period_month')->nullable();
            $t->integer('period_year')->nullable();
            $t->decimal('amount', 12, 2)->default(0);
            $t->date('issued_date')->nullable();
            $t->dateTime('due_date')->nullable();
            $t->string('status')->default('unpaid');
            $t->boolean('is_prorata')->default(false);
            $t->string('billing_type')->nullable();
            $t->string('billing_cycle')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->string('iak_number')->nullable();
            $t->string('position')->nullable();
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->date('join_date')->nullable();
            $t->string('employee_type')->nullable();
            $t->decimal('base_salary', 12, 2)->default(0);
            $t->string('payment_method')->nullable();
            $t->string('bank_name')->nullable();
            $t->string('bank_account_number')->nullable();
            $t->string('bank_account_holder')->nullable();
            $t->text('address')->nullable();
            $t->timestamps();
        });

        Schema::create('affiliates', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('referral_code')->nullable();
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('user_name')->nullable();
            $t->string('role')->nullable();
            $t->string('action');
            $t->string('entity_type')->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->string('status_before')->nullable();
            $t->string('status_after')->nullable();
            $t->text('notes')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });

        $this->holding = Company::create([
            'name' => 'VIRUZS PUSAT',
            'code' => 'PST',
            'is_holding' => true,
            'status' => 'active',
        ]);

        $this->holdingSuper = User::create([
            'company_id' => $this->holding->id,
            'name' => 'Super Holding',
            'email' => 'holding@vizbill.test',
            'password' => bcrypt('secret'),
            'role' => 'super admin',
        ]);
    }

    private function createMitraWithPreset(string $name, string $code, array $modules, array $features): Company
    {
        $company = Company::create([
            'name' => $name,
            'code' => $code,
            'is_holding' => false,
            'status' => 'active',
            'allowed_modules' => $modules,
        ]);

        foreach ($features as $key => $val) {
            $company->setSetting("feature_{$key}", $val ? '1' : '0');
        }

        return $company;
    }

    public function test_categories_and_customer_template_adapt_to_all_four_operational_presets(): void
    {
        $fullIsp = $this->createMitraWithPreset('Mitra Full', 'MFU', [
            'customers', 'billing', 'tickets', 'attendance', 'payroll', 'materials',
            'vouchers', 'resellers', 'affiliates', 'customer_portal', 'network',
            'network_data', 'radar_tikor', 'dashboard_realtime', 'data_migration',
        ], array_fill_keys(Company::FEATURE_KEYS, true));

        $networkRadar = $this->createMitraWithPreset('Mitra Radar', 'MRD', [
            'customers', 'billing', 'tickets', 'vouchers', 'resellers', 'customer_portal',
            'network_data', 'radar_tikor', 'dashboard_realtime', 'data_migration',
        ], [
            'psb_survey_required' => false,
            'psb_install_enabled' => true,
            'material_tracking_enabled' => false,
            'ftth_required' => false,
            'network_data_enabled' => true,
            'radar_tikor_enabled' => true,
        ]);

        $compactIsp = $this->createMitraWithPreset('Mitra Ringkas', 'MRG', [
            'customers', 'billing', 'tickets', 'vouchers', 'resellers', 'customer_portal',
            'dashboard_realtime', 'data_migration',
        ], [
            'psb_survey_required' => false,
            'psb_install_enabled' => true,
            'material_tracking_enabled' => false,
            'ftth_required' => false,
            'network_data_enabled' => false,
            'radar_tikor_enabled' => false,
        ]);

        $rtrwManual = $this->createMitraWithPreset('Mitra RTRW', 'MRT', [
            'customers', 'billing', 'vouchers', 'customer_portal', 'data_migration',
        ], [
            'psb_survey_required' => false,
            'psb_install_enabled' => true,
            'material_tracking_enabled' => false,
            'ftth_required' => false,
            'network_data_enabled' => false,
            'radar_tikor_enabled' => false,
        ]);

        // 1. ISP Lengkap: 9 kategori penuh & template 6 tahap
        $pFull = DataMigrationService::resolvePresetProfile($fullIsp);
        $catsFull = DataMigrationService::getCategoryDefinitionsForProfile($pFull);
        $this->assertSame('full_isp', $pFull['preset_key']);
        $this->assertCount(9, $catsFull);
        $this->assertArrayHasKey('nama_odp', $catsFull['customers']['headers']);
        $this->assertArrayHasKey('tgl_jadwal_survey', $catsFull['customers']['headers']);
        $this->assertArrayHasKey('jarak_tarikan_meter', $catsFull['customers']['headers']);
        $this->assertSame('MASTER 6-IN-1', $catsFull['customers']['badge']);

        // 2. ISP + Data Jaringan & Radar Tikor: tanpa booking_survey, tetap ada network & installation_activation
        $pRadar = DataMigrationService::resolvePresetProfile($networkRadar);
        $catsRadar = DataMigrationService::getCategoryDefinitionsForProfile($pRadar);
        $this->assertSame('network_radar_isp', $pRadar['preset_key']);
        $this->assertArrayNotHasKey('booking_survey', $catsRadar);
        $this->assertArrayHasKey('network', $catsRadar);
        $this->assertArrayHasKey('installation_activation', $catsRadar);
        $this->assertArrayHasKey('nama_odp', $catsRadar['customers']['headers']);
        $this->assertArrayNotHasKey('tgl_jadwal_survey', $catsRadar['customers']['headers']);
        $this->assertArrayNotHasKey('jarak_tarikan_meter', $catsRadar['customers']['headers']);
        $this->assertSame('MASTER 4-IN-1', $catsRadar['customers']['badge']);

        // 3. Mitra ISP Ringkas: tanpa network, booking_survey, installation_activation; tetap ada resellers & vouchers
        $pCompact = DataMigrationService::resolvePresetProfile($compactIsp);
        $catsCompact = DataMigrationService::getCategoryDefinitionsForProfile($pCompact);
        $this->assertSame('compact_isp', $pCompact['preset_key']);
        $this->assertArrayNotHasKey('network', $catsCompact);
        $this->assertArrayNotHasKey('booking_survey', $catsCompact);
        $this->assertArrayNotHasKey('installation_activation', $catsCompact);
        $this->assertArrayHasKey('resellers', $catsCompact);
        $this->assertArrayHasKey('vouchers', $catsCompact);
        $this->assertArrayNotHasKey('nama_odp', $catsCompact['customers']['headers']);
        $this->assertArrayNotHasKey('tgl_jadwal_survey', $catsCompact['customers']['headers']);
        $this->assertArrayHasKey('teknisi_pasang', $catsCompact['customers']['headers']);
        $this->assertSame('MASTER 4-IN-1', $catsCompact['customers']['badge']);

        // 4. Mitra RT/RW Net Simpel: juga tanpa resellers & kolom nama_reseller di voucher
        $pRtrw = DataMigrationService::resolvePresetProfile($rtrwManual);
        $catsRtrw = DataMigrationService::getCategoryDefinitionsForProfile($pRtrw);
        $this->assertSame('rtrw_manual', $pRtrw['preset_key']);
        $this->assertArrayNotHasKey('resellers', $catsRtrw);
        $this->assertArrayNotHasKey('network', $catsRtrw);
        $this->assertArrayHasKey('vouchers', $catsRtrw);
        $this->assertArrayNotHasKey('nama_reseller', $catsRtrw['vouchers']['headers']);
    }

    public function test_controller_blocks_disabled_categories_and_hotspot_mode_with_403(): void
    {
        $rtrw = $this->createMitraWithPreset('Mitra RT Net', 'MRN', [
            'customers', 'billing', 'customer_portal', 'data_migration', // tanpa vouchers, resellers, network
        ], [
            'psb_survey_required' => false,
            'psb_install_enabled' => true,
            'material_tracking_enabled' => false,
            'ftth_required' => false,
            'network_data_enabled' => false,
            'radar_tikor_enabled' => false,
        ]);

        Auth::login($this->holdingSuper);
        $controller = app(DataMigrationController::class);

        // dryRun kategori 'network' pada mitra tanpa network -> 403
        $reqDry = Request::create('/settings/data-migration/dry-run', 'POST', [
            'category' => 'network',
            'target_company_id' => $rtrw->id,
            'rows' => [['nama_olt' => 'OLT-1', 'nama_odc' => 'ODC-1', 'nama_odp' => 'ODP-1', 'total_port_odp' => 8, 'nama_area' => 'Pusat']],
        ]);
        $respDry = $controller->dryRun($reqDry);
        $this->assertSame(403, $respDry->getStatusCode());

        // execute kategori 'resellers' pada mitra tanpa resellers -> 403
        $reqExec = Request::create('/settings/data-migration/execute', 'POST', [
            'category' => 'resellers',
            'target_company_id' => $rtrw->id,
            'rows' => [['nama_outlet' => 'Konter X', 'nomor_wa' => '081200001111']],
        ]);
        $respExec = $controller->execute($reqExec);
        $this->assertSame(403, $respExec->getStatusCode());

        // scanMikrotik mode 'hotspot' pada mitra tanpa modul vouchers -> 403
        $reqMk = Request::create('/settings/data-migration/mikrotik/scan', 'POST', [
            'target_company_id' => $rtrw->id,
            'mode' => 'hotspot',
            'host' => '10.0.0.1',
            'username' => 'admin',
            'password' => 'pass',
        ]);
        $respMk = $controller->scanMikrotik($reqMk);
        $this->assertSame(403, $respMk->getStatusCode());

        // downloadTemplate kategori 'booking_survey' -> 403 HttpException
        $this->expectException(HttpException::class);
        $controller->downloadTemplate(
            Request::create('/settings/data-migration/template/booking_survey', 'GET', ['company_id' => $rtrw->id]),
            'booking_survey'
        );
    }

    public function test_compact_isp_customer_import_skips_material_survey_odp_and_auto_sales_user(): void
    {
        $compact = $this->createMitraWithPreset('Mitra Ringkas Ops', 'MRO', [
            'customers', 'billing', 'tickets', 'vouchers', 'resellers', 'customer_portal', 'data_migration',
        ], [
            'psb_survey_required' => false,
            'psb_install_enabled' => true,
            'material_tracking_enabled' => false,
            'ftth_required' => false,
            'network_data_enabled' => false,
            'radar_tikor_enabled' => false,
        ]);

        $service = app(DataMigrationService::class);

        $res = Company::scoped($compact->id, function () use ($service) {
            return $service->execute('customers', [[
                'nama_lengkap' => 'Dedi Kurniawan',
                'nomor_wa' => '081233445566',
                'nama_area' => 'Desa Maju',
                'alamat_jalan' => 'Jl. Raya No. 1',
                'username_sales' => 'Sales Luar Tidak Terdaftar',
                'nama_odp' => 'ODP-TEST-01',
                'nomor_port_odp' => '1',
                'jarak_tarikan_meter' => '80',
                'tgl_survey' => '10/01/2026',
                'sn_ont' => 'ZTEG11112222',
                'username_pppoe' => 'dedi_k',
                'password_pppoe' => 'rahasia123',
                'nama_paket' => 'Home 20 Mbps',
                'tarif_bulanan' => '150000',
                'status_pelanggan' => 'active',
                'tgl_aktivasi' => '12/01/2026',
            ]], [
                'duplicate_mode' => 'skip',
                'auto_create_areas' => true,
                'auto_create_odps' => true,
                'auto_create_sales' => true,
                'bypass_material_stock' => false,
                'bypass_radius' => true,
                'bypass_whatsapp' => true,
            ]);
        });

        $this->assertTrue($res['success'], json_encode($res));
        $this->assertSame(1, $res['created_count']);

        $cust = Customer::withoutGlobalScopes()->where('company_id', $compact->id)->first();
        $this->assertNotNull($cust);
        $this->assertSame('active', $cust->status);
        $this->assertStringContainsString('Sales/Pendaftar: Sales Luar Tidak Terdaftar', (string) $cust->notes);
        $this->assertNull($cust->sales_id);

        // Tidak boleh membuat user sales liar, ODP, Survey, atau Material/Transaksi Gudang
        $this->assertSame(0, User::withoutGlobalScopes()->where('company_id', $compact->id)->where('role', 'sales')->count());
        $this->assertSame(0, Odp::withoutGlobalScopes()->where('company_id', $compact->id)->count());
        $this->assertSame(0, Survey::withoutGlobalScopes()->where('customer_id', $cust->id)->count());
        $this->assertSame(0, Material::withoutGlobalScopes()->where('company_id', $compact->id)->count());
        $this->assertSame(0, CustomerInstalledMaterial::withoutGlobalScopes()->where('customer_id', $cust->id)->count());
        $this->assertSame(0, MaterialTransaction::withoutGlobalScopes()->where('customer_id', $cust->id)->count());

        // Akun PPPoE / ONT tetap tersimpan agar RADIUS berjalan normal
        $ont = Ont::withoutGlobalScopes()->where('customer_id', $cust->id)->first();
        $this->assertNotNull($ont);
        $this->assertSame('dedi_k', $ont->pppoe_user);
        $this->assertNull($ont->odp_id);
    }

    public function test_network_radar_isp_imports_odp_and_ont_without_survey_or_material(): void
    {
        $radar = $this->createMitraWithPreset('Mitra Radar Net', 'MRN2', [
            'customers', 'billing', 'tickets', 'vouchers', 'resellers', 'customer_portal',
            'network_data', 'radar_tikor', 'data_migration',
        ], [
            'psb_survey_required' => false,
            'psb_install_enabled' => true,
            'material_tracking_enabled' => false,
            'ftth_required' => false,
            'network_data_enabled' => true,
            'radar_tikor_enabled' => true,
        ]);

        $service = app(DataMigrationService::class);

        $res = Company::scoped($radar->id, function () use ($service) {
            return $service->execute('customers', [[
                'nama_lengkap' => 'Rudi Hartono',
                'nomor_wa' => '081277889900',
                'nama_area' => 'Blok A',
                'alamat_jalan' => 'Jl. Melati No. 5',
                'nama_odp' => 'ODP-BLOKA-01',
                'nomor_port_odp' => '2',
                'sn_ont' => 'HWTC55667788',
                'username_pppoe' => 'rudi_h',
                'password_pppoe' => 'rudi123',
                'nama_paket' => 'Home 30 Mbps',
                'tarif_bulanan' => '200000',
                'status_pelanggan' => 'survey', // otomatis disesuaikan ke 'booking' karena tanpa survey
            ]], [
                'duplicate_mode' => 'skip',
                'auto_create_areas' => true,
                'auto_create_odps' => true,
                'bypass_radius' => true,
                'bypass_whatsapp' => true,
            ]);
        });

        $this->assertTrue($res['success'], json_encode($res));

        $cust = Customer::withoutGlobalScopes()->where('company_id', $radar->id)->first();
        $this->assertNotNull($cust);
        $this->assertSame('booking', $cust->status);

        // ODP & ONT tercipta dan terhubung
        $odp = Odp::withoutGlobalScopes()->where('company_id', $radar->id)->where('name', 'ODP-BLOKA-01')->first();
        $this->assertNotNull($odp);
        $ont = Ont::withoutGlobalScopes()->where('customer_id', $cust->id)->first();
        $this->assertNotNull($ont);
        $this->assertSame($odp->id, (int) $ont->odp_id);

        // Tetapi tidak ada Survey & Material Gudang
        $this->assertSame(0, Survey::withoutGlobalScopes()->where('customer_id', $cust->id)->count());
        $this->assertSame(0, MaterialTransaction::withoutGlobalScopes()->where('customer_id', $cust->id)->count());
    }

    public function test_mitra_employee_csv_import_maps_to_six_core_roles_scoped_to_company(): void
    {
        $mitra = $this->createMitraWithPreset('Mitra Staf', 'MST', [
            'customers', 'billing', 'tickets', 'vouchers', 'resellers', 'data_migration',
        ], [
            'psb_survey_required' => false,
            'psb_install_enabled' => true,
            'material_tracking_enabled' => false,
            'network_data_enabled' => false,
            'radar_tikor_enabled' => false,
        ]);

        $service = app(DataMigrationService::class);

        $res = Company::scoped($mitra->id, function () use ($service) {
            return $service->execute('employees', [
                [
                    'nama_lengkap' => 'Andi Sales',
                    'posisi_jabatan' => 'Sales',
                    'email' => 'andi.sales@mitra.test',
                    'nomor_telepon' => '081200011122',
                    'buat_akun_login' => 'ya',
                ],
                [
                    'nama_lengkap' => 'Budi Teknisi',
                    'posisi_jabatan' => 'Teknisi Lapangan',
                    'email' => 'budi.teknisi@mitra.test',
                    'nomor_telepon' => '081200011133',
                    'buat_akun_login' => 'ya',
                ],
                [
                    'nama_lengkap' => 'Citra HRD',
                    'posisi_jabatan' => 'HRD & Finance',
                    'email' => 'citra.finance@mitra.test',
                    'nomor_telepon' => '081200011144',
                    'buat_akun_login' => 'ya',
                ],
            ], ['duplicate_mode' => 'skip']);
        });

        $this->assertTrue($res['success'], json_encode($res));
        $this->assertSame(3, $res['created_count']);

        $uAndi = User::where('email', 'andi.sales@mitra.test')->first();
        $uBudi = User::where('email', 'budi.teknisi@mitra.test')->first();
        $uCitra = User::where('email', 'citra.finance@mitra.test')->first();

        $this->assertSame('admin cs', $uAndi->role);
        $this->assertSame('teknisi', $uBudi->role);
        $this->assertSame('finance', $uCitra->role);

        // Semua role yang terpasang harus ber-company_id Mitra, bukan Holding
        foreach ([$uAndi, $uBudi, $uCitra] as $u) {
            $roleRow = DB::table('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('model_has_roles.model_id', $u->id)
                ->select('roles.company_id', 'roles.name')
                ->first();
            $this->assertNotNull($roleRow);
            $this->assertSame($mitra->id, (int) $roleRow->company_id);
            $this->assertSame($u->role, $roleRow->name);
        }
    }
}
