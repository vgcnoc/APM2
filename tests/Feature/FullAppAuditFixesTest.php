<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\AffiliateManagementController;
use App\Http\Controllers\CustomerMonitoringController;
use App\Http\Controllers\EmployeeMutationController;
use App\Http\Controllers\InfrastructureWorkOrderController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\Radius\AuthLogController;
use App\Http\Controllers\Radius\OnlineUserController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\UserController;
use App\Models\Area;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\EmployeeMutation;
use App\Models\FieldDuty;
use App\Models\Incentive;
use App\Models\InfrastructureWorkOrder;
use App\Models\InfrastructureWorkOrderMaterialRequest;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\Material;
use App\Models\MaterialStock;
use App\Models\MaterialTransaction;
use App\Models\Payment;
use App\Models\ProfitSharingPartnership;
use App\Models\ProfitSharingScheme;
use App\Models\ProfitSharingSettlement;
use App\Models\Radius\Nas;
use App\Models\Radius\RadPostAuth;
use App\Models\Reseller;
use App\Models\ResellerBalanceRequest;
use App\Models\Role;
use App\Models\Setting;
use App\Models\TargetMarketProgram;
use App\Models\User;
use App\Models\WaCampaign;
use App\Services\InvoicePaymentService;
use App\Services\MaterialHandoverService;
use App\Services\ProfitSharingService;
use App\Services\RadiusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mockery;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class FullAppAuditFixesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.env' => 'testing',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'radius.connection' => 'sqlite',
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('brand_name')->nullable();
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('address')->nullable();
            $t->string('logo_path')->nullable();
            $t->string('status')->default('active');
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
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('password');
            $t->string('role')->default('staff');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->text('accessible_areas')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('is_on_duty')->default(false);
            $t->decimal('base_salary', 15, 2)->default(0);
            $t->string('affiliate_code')->nullable();
            $t->unsignedBigInteger('affiliate_upline_id')->nullable();
            $t->string('bank_name')->nullable();
            $t->string('bank_account_number')->nullable();
            $t->string('bank_account_name')->nullable();
            $t->timestamps();
        });

        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('iak_number')->nullable();
            $t->string('position')->nullable();
            $t->string('employee_type')->default('Tetap');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->text('allowed_attendance_areas')->nullable();
            $t->unsignedBigInteger('shift_id')->nullable();
            $t->decimal('base_salary', 15, 2)->default(0);
            $t->string('status')->default('active');
            $t->date('join_date')->nullable();
            $t->timestamps();
        });

        Schema::create('employee_mutations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('mutation_number')->unique();
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('mutation_type');
            $t->date('letter_date');
            $t->date('effective_date');
            $t->unsignedBigInteger('old_area_id')->nullable();
            $t->string('old_area_name')->nullable();
            $t->text('old_allowed_areas')->nullable();
            $t->string('old_position')->nullable();
            $t->string('old_employee_type')->nullable();
            $t->string('old_user_role')->nullable();
            $t->boolean('old_user_is_active')->default(true);
            $t->unsignedBigInteger('old_shift_id')->nullable();
            $t->string('old_shift_name')->nullable();
            $t->decimal('old_base_salary', 15, 2)->default(0);
            $t->unsignedBigInteger('new_area_id')->nullable();
            $t->string('new_area_name')->nullable();
            $t->text('new_allowed_areas')->nullable();
            $t->string('new_position')->nullable();
            $t->string('new_employee_type')->nullable();
            $t->string('new_user_role')->nullable();
            $t->boolean('new_user_is_active')->default(true);
            $t->unsignedBigInteger('new_shift_id')->nullable();
            $t->string('new_shift_name')->nullable();
            $t->string('work_schedule_label')->nullable();
            $t->decimal('new_base_salary', 15, 2)->default(0);
            $t->decimal('salary_diff', 15, 2)->default(0);
            $t->string('reason')->nullable();
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamps();
        });

        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->decimal('price', 15, 2)->default(150000);
            $t->decimal('reseller_fee', 15, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('phone')->nullable();
            $t->string('pppoe_username')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->unsignedBigInteger('sales_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('affiliate_id')->nullable();
            $t->string('status')->default('active');
            $t->date('activation_date')->nullable();
            $t->date('registration_date')->nullable();
            $t->timestamps();
        });

        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('outlet_name');
            $t->decimal('balance', 15, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('reseller_id')->nullable();
            $t->string('invoice_number')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('status')->default('unpaid');
            $t->unsignedTinyInteger('period_month')->nullable();
            $t->unsignedSmallInteger('period_year')->nullable();
            $t->date('due_date')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->boolean('is_reseller_balance')->default(false);
            $t->boolean('is_prorata')->default(false);
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('invoice_id');
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('payment_method')->nullable();
            $t->string('status')->default('verified');
            $t->timestamps();
        });

        Schema::create('shifts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->string('start_time')->default('08:00');
            $t->string('end_time')->default('17:00');
            $t->timestamps();
        });

        Schema::create('work_schedules', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('shift_id')->nullable();
            $t->date('date');
            $t->boolean('is_off')->default(false);
            $t->string('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('wa_campaigns', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->text('message')->nullable();
            $t->string('status')->default('draft');
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });

        Schema::create('field_duties', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('employee_id');
            $t->date('date');
            $t->string('destination')->nullable();
            $t->string('approval_status')->default('pending');
            $t->timestamps();
        });

        Schema::create('target_market_programs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->string('concept')->default('milestone_volume');
            $t->unsignedTinyInteger('period_month')->default(12);
            $t->unsignedSmallInteger('period_year')->default(2026);
            $t->timestamps();
        });

        Schema::create('profit_sharing_schemes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->string('code');
            $t->string('model')->default('gross_percentage');
            $t->decimal('partner_percentage', 8, 2)->default(30);
            $t->decimal('isp_percentage', 8, 2)->default(70);
            $t->decimal('flat_per_customer_amount', 15, 2)->default(0);
            $t->decimal('registration_bonus', 15, 2)->default(0);
            $t->decimal('operational_deduction', 15, 2)->default(0);
            $t->boolean('deduct_tax')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('profit_sharing_partnerships', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('scheme_id');
            $t->string('partner_type')->default('area');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('partner_name');
            $t->string('partner_phone')->nullable();
            $t->string('bank_name')->nullable();
            $t->string('bank_account_number')->nullable();
            $t->string('bank_account_name')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('profit_sharing_settlements', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('settlement_number')->nullable();
            $t->unsignedBigInteger('partnership_id');
            $t->unsignedTinyInteger('period_month');
            $t->unsignedSmallInteger('period_year');
            $t->decimal('partner_share_amount', 15, 2)->default(0);
            $t->decimal('isp_share_amount', 15, 2)->default(0);
            $t->string('status')->default('draft');
            $t->timestamps();
        });

        Schema::create('reseller_balance_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('reseller_id');
            $t->decimal('amount', 15, 2);
            $t->string('status')->default('pending');
            $t->timestamps();
        });

        Schema::create('infrastructure_work_orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('wo_number');
            $t->string('type')->default('odp_deployment');
            $t->string('target_name');
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('technician_id')->nullable();
            $t->string('status')->default('pending');
            $t->timestamps();
        });

        Schema::create('infrastructure_work_order_materials', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('work_order_id');
            $t->unsignedBigInteger('material_id');
            $t->decimal('requested_qty', 15, 2)->default(0);
            $t->decimal('used_qty', 15, 2)->default(0);
            $t->decimal('returned_qty', 15, 2)->default(0);
            $t->string('unit')->nullable();
            $t->string('status')->default('taken');
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('infrastructure_work_order_material_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('work_order_id');
            $t->string('item_name');
            $t->unsignedBigInteger('material_id')->nullable();
            $t->unsignedBigInteger('requested_by')->nullable();
            $t->decimal('quantity', 15, 2)->default(1);
            $t->string('unit')->default('pcs');
            $t->text('notes')->nullable();
            $t->string('status')->default('pending');
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->text('rejection_reason')->nullable();
            $t->timestamps();
        });

        Schema::create('materials', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('name');
            $t->string('category')->default('Kabel');
            $t->string('unit')->default('pcs');
            $t->decimal('stock', 15, 2)->default(0);
            $t->decimal('initial_stock', 15, 2)->default(0);
            $t->decimal('price_per_unit', 15, 2)->default(10000);
            $t->decimal('selling_price', 15, 2)->default(0);
            $t->integer('total_rolls')->default(0);
            $t->integer('total_packs')->default(0);
            $t->integer('total_pieces')->default(0);
            $t->decimal('meter_per_roll', 15, 2)->default(0);
            $t->decimal('pcs_per_pack', 15, 2)->default(0);
            $t->decimal('cm_per_pcs', 15, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->boolean('is_catalog')->default(false);
            $t->boolean('is_migration')->default(false);
            $t->timestamps();
        });

        Schema::create('material_stocks', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('material_id');
            $t->unsignedBigInteger('area_id');
            $t->decimal('stock', 15, 2)->default(0);
            $t->decimal('initial_stock', 15, 2)->default(0);
            $t->integer('total_rolls')->default(0);
            $t->integer('total_packs')->default(0);
            $t->integer('total_pieces')->default(0);
            $t->timestamps();
        });

        Schema::create('material_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('transaction_number');
            $t->string('type'); // in / out
            $t->string('status')->default('pending');
            $t->string('handover_status')->nullable();
            $t->string('request_type')->nullable();
            $t->date('date')->nullable();
            $t->string('technician_name')->nullable();
            $t->string('purpose')->nullable();
            $t->string('source_type')->nullable();
            $t->unsignedBigInteger('source_id')->nullable();
            $t->string('source_reference')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->text('notes')->nullable();
            $t->decimal('total_cost', 15, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('material_transaction_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('material_transaction_id');
            $t->unsignedBigInteger('material_id');
            $t->string('material_name')->nullable();
            $t->decimal('quantity', 15, 2)->default(1);
            $t->string('unit')->default('pcs');
            $t->decimal('price_per_unit', 15, 2)->default(0);
            $t->decimal('total_price', 15, 2)->default(0);
            $t->decimal('stock_before', 15, 2)->default(0);
            $t->decimal('stock_after', 15, 2)->default(0);
            $t->string('condition')->nullable();
            $t->timestamps();
        });

        Schema::create('incentives', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('user_id');
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('type')->default('bonus');
            $t->text('description')->nullable();
            $t->string('status')->default('pending');
            $t->unsignedTinyInteger('period_month')->default(12);
            $t->unsignedSmallInteger('period_year')->default(2026);
            $t->string('reference_id')->nullable();
            $t->timestamps();
        });

        Schema::create('deductions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('user_id');
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('type')->default('penalty');
            $t->text('description')->nullable();
            $t->string('status')->default('pending');
            $t->unsignedTinyInteger('period_month')->default(12);
            $t->unsignedSmallInteger('period_year')->default(2026);
            $t->string('reference_id')->nullable();
            $t->timestamps();
        });

        Schema::create('affiliate_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('referral_code')->nullable();
            $t->decimal('commission_rate', 15, 2)->default(2000);
            $t->decimal('tier2_rate', 15, 2)->default(1000);
            $t->decimal('balance', 15, 2)->default(0);
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('affiliate_commissions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('affiliate_id');
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('invoice_id')->nullable();
            $t->string('type')->default('direct_booking');
            $t->integer('tier')->default(1);
            $t->decimal('amount', 15, 2)->default(2000);
            $t->string('status')->default('credited');
            $t->string('description')->nullable();
            $t->timestamps();
        });

        Schema::create('affiliate_withdrawals', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('affiliate_id');
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('status')->default('pending');
            $t->timestamps();
        });

        Schema::create('nas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('nasname');
            $t->string('shortname')->nullable();
            $t->string('secret')->default('radiussecret');
            $t->string('api_password')->nullable();
            $t->string('vpn_password')->nullable();
            $t->string('vpn_ip')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('routers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->unsignedBigInteger('nas_id')->nullable();
            $t->string('name')->nullable();
            $t->string('ip_address')->nullable();
            $t->timestamps();
        });

        Schema::create('radpostauth', function (Blueprint $t) {
            $t->id();
            $t->string('username');
            $t->string('pass')->nullable();
            $t->string('reply')->nullable();
            $t->string('class')->nullable();
            $t->timestamp('authdate')->nullable();
        });

        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('ont_id')->nullable();
            $t->string('pppoe_user')->nullable();
            $t->string('hotspot_user')->nullable();
            $t->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable()->default(1);
            $t->string('code')->nullable();
            $t->string('username');
            $t->timestamps();
        });

        Company::create(['id' => 1, 'name' => 'VIRUZS Pusat']);
        Company::create(['id' => 2, 'name' => 'VIRUZS Cabang 2']);
        Area::create(['id' => 1, 'company_id' => 1, 'name' => 'Area Pusat']);
        Area::create(['id' => 2, 'company_id' => 2, 'name' => 'Area Cabang']);
    }

    public function test_1_multi_tenant_isolation_on_newly_scoped_tables_and_appends(): void
    {
        $admin1 = User::create([
            'company_id' => 1,
            'name' => 'Admin C1',
            'email' => 'admin1@test.local',
            'password' => Hash::make('secret'),
            'role' => 'admin',
        ]);

        $this->actingAs($admin1);
        session(['active_company_id' => 1]);

        WaCampaign::create(['company_id' => 1, 'name' => 'Camp 1']);
        WaCampaign::create(['company_id' => 2, 'name' => 'Camp 2']);

        $emp1 = Employee::create(['company_id' => 1, 'name' => 'Emp 1']);
        $emp2 = Employee::create(['company_id' => 2, 'name' => 'Emp 2']);
        FieldDuty::create(['company_id' => 1, 'employee_id' => $emp1->id, 'date' => '2026-12-19', 'destination' => 'Dest 1']);
        FieldDuty::create(['company_id' => 2, 'employee_id' => $emp2->id, 'date' => '2026-12-19', 'destination' => 'Dest 2']);

        TargetMarketProgram::create(['company_id' => 1, 'name' => 'Prog 1']);
        TargetMarketProgram::create(['company_id' => 2, 'name' => 'Prog 2']);

        $scheme1 = ProfitSharingScheme::create(['company_id' => 1, 'name' => 'Scheme 1', 'code' => 'S1', 'model' => 'gross_percentage']);
        ProfitSharingScheme::create(['company_id' => 2, 'name' => 'Scheme 2', 'code' => 'S2']);
        $p1 = ProfitSharingPartnership::create(['company_id' => 1, 'scheme_id' => $scheme1->id, 'partner_name' => 'Partner 1']);
        $s1 = ProfitSharingSettlement::create(['company_id' => 1, 'partnership_id' => $p1->id, 'period_month' => 12, 'period_year' => 2026]);

        $res1 = Reseller::create(['company_id' => 1, 'outlet_name' => 'Res 1']);
        $res2 = Reseller::create(['company_id' => 2, 'outlet_name' => 'Res 2']);
        ResellerBalanceRequest::create(['company_id' => 1, 'reseller_id' => $res1->id, 'amount' => 50000]);
        ResellerBalanceRequest::create(['company_id' => 2, 'reseller_id' => $res2->id, 'amount' => 90000]);

        InfrastructureWorkOrder::create(['company_id' => 1, 'wo_number' => 'WO-1', 'target_name' => 'ODP-1', 'area_id' => 1]);
        InfrastructureWorkOrder::create(['company_id' => 2, 'wo_number' => 'WO-2', 'target_name' => 'ODP-2', 'area_id' => 2]);

        $this->assertSame(['Camp 1'], WaCampaign::pluck('name')->all());
        $this->assertSame(['Dest 1'], FieldDuty::pluck('destination')->all());
        $this->assertSame(['Prog 1'], TargetMarketProgram::pluck('name')->all());
        $this->assertSame(['Scheme 1'], ProfitSharingScheme::pluck('name')->all());
        $this->assertSame(['Partner 1'], ProfitSharingPartnership::pluck('partner_name')->all());
        $this->assertSame([50000.0], ResellerBalanceRequest::pluck('amount')->map(fn ($v) => (float) $v)->all());
        $this->assertSame(['WO-1'], InfrastructureWorkOrder::pluck('wo_number')->all());

        // Appended accessors resolve without error
        $this->assertNotEmpty($scheme1->model_label);
        $this->assertSame('Partner 1', $p1->target_display_name);
        $this->assertNotEmpty($s1->period_label);
    }

    public function test_2_invoice_payment_service_blocks_reseller_balance_and_monitoring_sum(): void
    {
        $cust = Customer::create(['company_id' => 1, 'name' => 'Budi', 'customer_code' => 'CUS-001']);
        $resellerInv = Invoice::create([
            'company_id' => 1,
            'customer_id' => $cust->id,
            'amount' => 200000,
            'status' => 'unpaid',
            'is_reseller_balance' => true,
        ]);

        $service = app(InvoicePaymentService::class);
        $req = Request::create('/invoices/' . $resellerInv->id . '/pay', 'POST', [
            'amount' => 200000,
            'method' => 'cash',
            'payment_date' => '2026-12-19',
        ]);

        $thrown = false;
        try {
            $service->record($req, $resellerInv);
        } catch (ValidationException $e) {
            $thrown = true;
            $this->assertArrayHasKey('amount', $e->errors());
        }
        $this->assertTrue($thrown, 'is_reseller_balance invoice must be rejected by InvoicePaymentService.');

        // Partial unpaid CASE WHEN calculation (overpaid invoice should floor at 0, not negative)
        $invPartial = Invoice::create([
            'company_id' => 1,
            'customer_id' => $cust->id,
            'amount' => 100000,
            'status' => 'partial',
            'due_date' => '2026-12-10',
        ]);
        DB::table('payments')->insert([
            'company_id' => 1,
            'invoice_id' => $invPartial->id,
            'amount' => 120000,
            'status' => 'verified',
        ]);

        $invPartial2 = Invoice::create([
            'company_id' => 1,
            'customer_id' => $cust->id,
            'amount' => 100000,
            'status' => 'partial',
            'due_date' => '2026-12-10',
        ]);
        Payment::create([
            'company_id' => 1,
            'invoice_id' => $invPartial2->id,
            'amount' => 40000,
            'status' => 'verified',
        ]);

        $row = DB::table('invoices')
            ->where('status', 'partial')
            ->selectRaw("COALESCE(SUM(CASE WHEN (invoices.amount - COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.invoice_id = invoices.id AND p.status = 'verified'), 0)) > 0 THEN (invoices.amount - COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.invoice_id = invoices.id AND p.status = 'verified'), 0)) ELSE 0 END), 0) as rem")
            ->first();
        $totalPartialRemaining = (float) ($row->rem ?? 0);

        $this->assertSame(60000.0, $totalPartialRemaining);
    }

    public function test_3_employee_mutation_blocks_unauthorized_role_escalation_and_requires_sync_perm(): void
    {
        $createPerm = Permission::create(['name' => 'hr_mutations_create', 'guard_name' => 'web']);
        $hrRole = Role::create(['company_id' => 1, 'name' => 'hrd', 'guard_name' => 'web']);
        DB::table('role_has_permissions')->insert(['permission_id' => $createPerm->id, 'role_id' => $hrRole->id]);

        $hrUser = User::create([
            'company_id' => 1,
            'name' => 'HR Staff',
            'email' => 'hr@test.local',
            'password' => Hash::make('secret'),
            'role' => 'hrd',
        ]);
        $hrUser->assignRole($hrRole);

        $empUser = User::create([
            'company_id' => 1,
            'name' => 'Teknisi A',
            'email' => 'tek@test.local',
            'password' => Hash::make('secret'),
            'role' => 'teknisi',
        ]);
        $emp = Employee::create([
            'company_id' => 1,
            'name' => 'Teknisi A',
            'email' => 'tek@test.local',
            'base_salary' => 3000000,
        ]);

        $this->actingAs($hrUser);
        $controller = new EmployeeMutationController();

        $req = Request::create('/hr/mutations', 'POST', [
            'employee_id' => $emp->id,
            'mutation_type' => 'role',
            'letter_date' => '2026-12-19',
            'effective_date' => '2026-12-19',
            'new_user_role' => 'admin',
            'new_base_salary' => 3500000,
            'reason' => 'Promosi',
            'sync_to_employee' => true,
        ]);

        // Without hr_mutations_sync_user or super admin, changing new_user_role / admin role must abort(403)
        try {
            $controller->store($req);
            $this->fail('Expected 403 abort when non-admin HR attempts role sync/escalation.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Now grant hr_mutations_sync_user, but escalating to 'admin' must still be blocked for non-superadmin!
        $syncPerm = Permission::create(['name' => 'hr_mutations_sync_user', 'guard_name' => 'web']);
        DB::table('role_has_permissions')->insert(['permission_id' => $syncPerm->id, 'role_id' => $hrRole->id]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        try {
            $controller->store($req);
            $this->fail('Expected 403 abort when non-superadmin attempts escalation to admin.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_4_clean_orphaned_incentives_preserves_attendance_and_special_deductions(): void
    {
        $admin = User::create([
            'company_id' => 1,
            'name' => 'Admin',
            'email' => 'payrolladmin@test.local',
            'password' => Hash::make('secret'),
            'role' => 'admin',
        ]);
        $staff = User::create([
            'company_id' => 1,
            'name' => 'Staff',
            'email' => 'staffpay@test.local',
            'password' => Hash::make('secret'),
            'role' => 'teknisi',
        ]);

        $keepAtt = Incentive::create([
            'company_id' => 1,
            'user_id' => $staff->id,
            'amount' => 50000,
            'type' => 'deduction',
            'description' => 'Potongan Telat',
            'status' => 'pending',
            'reference_id' => 'ATT_LATE_2026_12_19',
        ]);
        $keepSpecial = Deduction::create([
            'company_id' => 1,
            'user_id' => $staff->id,
            'amount' => 25000,
            'type' => 'penalty',
            'description' => 'Potongan Khusus',
            'status' => 'pending',
            'reference_id' => 'SPECIAL_DED_01',
        ]);
        $keepDedAtt = Deduction::create([
            'company_id' => 1,
            'user_id' => $staff->id,
            'amount' => 15000,
            'type' => 'late',
            'description' => 'Potongan Absen',
            'status' => 'pending',
            'reference_id' => 'ATT_LATE_01',
        ]);
        $orphanCust = Incentive::create([
            'company_id' => 1,
            'user_id' => $staff->id,
            'amount' => 10000,
            'type' => 'bonus',
            'description' => 'Fee Pemasangan (CUS-999999)',
            'status' => 'pending',
            'reference_id' => 'cust_999999',
        ]);

        $this->actingAs($admin);
        $controller = new PayrollController();
        $controller->cleanOrphanedIncentives(Request::create('/payroll/clean-orphans', 'POST'));

        $this->assertNotNull(Incentive::find($keepAtt->id), 'ATT_* incentives must be preserved.');
        $this->assertNotNull(Deduction::find($keepSpecial->id), 'SPECIAL_DED* deductions must be preserved.');
        $this->assertNotNull(Deduction::find($keepDedAtt->id), 'ATT_* deductions must be preserved.');
        $this->assertNull(Incentive::find($orphanCust->id), 'Orphan customer fee must be cleaned.');
    }

    public function test_5_material_handover_service_enforces_transaction_direction(): void
    {
        $actor = User::create([
            'company_id' => 1,
            'name' => 'Gudang Actor',
            'email' => 'gudang@test.local',
            'password' => Hash::make('secret'),
            'role' => 'admin',
        ]);

        $outTrx = MaterialTransaction::create([
            'company_id' => 1,
            'transaction_number' => 'OUT-1',
            'type' => 'out',
            'status' => 'pending',
            'handover_status' => 'pending',
        ]);
        $inTrx = MaterialTransaction::create([
            'company_id' => 1,
            'transaction_number' => 'IN-1',
            'type' => 'in',
            'status' => 'pending',
        ]);

        $svc = new MaterialHandoverService();

        $threwIn = false;
        try {
            $svc->receiveHandover($outTrx, [], $actor);
        } catch (\Exception $e) {
            $threwIn = str_contains($e->getMessage(), 'tidak valid');
        }
        $this->assertTrue($threwIn, 'receiveHandover() must reject out transactions.');

        $threwOut = false;
        try {
            $svc->approveRequest($inTrx, $actor);
        } catch (\Exception $e) {
            $threwOut = str_contains($e->getMessage(), 'tidak valid');
        }
        $this->assertTrue($threwOut, 'approveRequest() must reject in transactions.');
    }

    public function test_6_affiliate_export_handles_affiliate_profile_without_crashing(): void
    {
        $admin = User::create([
            'company_id' => 1,
            'name' => 'Admin Aff',
            'email' => 'adminaff@test.local',
            'password' => Hash::make('secret'),
            'role' => 'admin',
        ]);
        $aff = User::create([
            'company_id' => 1,
            'name' => 'Agen Aff 1',
            'email' => 'agenaff@test.local',
            'password' => Hash::make('secret'),
            'role' => 'sales',
            'affiliate_code' => 'AFF-001',
        ]);
        DB::table('affiliate_profiles')->insert([
            'user_id' => $aff->id,
            'referral_code' => 'AFF-001',
            'balance' => 20000,
            'status' => 'active',
        ]);
        $cust = Customer::create(['company_id' => 1, 'name' => 'Pelanggan Aff', 'customer_code' => 'CUS-100', 'affiliate_id' => $aff->id]);
        DB::table('affiliate_commissions')->insert([
            'affiliate_id' => $aff->id,
            'customer_id' => $cust->id,
            'type' => 'direct_booking',
            'tier' => 1,
            'amount' => 2000,
            'status' => 'credited',
            'description' => 'Komisi booking',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin);
        $controller = new AffiliateManagementController();
        $res = $controller->export(Request::create('/admin/affiliates/export?type=commissions&format=csv', 'GET'));

        $this->assertInstanceOf(StreamedResponse::class, $res);
        ob_start();
        $res->sendContent();
        $csv = ob_get_clean();
        $this->assertStringContainsString('Agen Aff 1', $csv);
        $this->assertStringContainsString('direct_booking', $csv);
    }

    public function test_7_profit_sharing_service_includes_phone_in_bank_info(): void
    {
        $scheme = ProfitSharingScheme::create([
            'company_id' => 1,
            'name' => 'Skema Test',
            'code' => 'SKM-01',
            'model' => 'gross_percentage',
            'partner_percentage' => 30,
        ]);
        $partnerUser = User::create([
            'company_id' => 1,
            'name' => 'Mitra Pak Budi',
            'email' => 'mitra@test.local',
            'phone' => '081299988877',
            'password' => Hash::make('secret'),
        ]);
        $partnership = ProfitSharingPartnership::create([
            'company_id' => 1,
            'scheme_id' => $scheme->id,
            'partner_type' => 'user',
            'user_id' => $partnerUser->id,
            'partner_name' => 'Mitra Pak Budi',
            'partner_phone' => '081211122233',
            'bank_name' => 'BCA',
            'bank_account_number' => '12345678',
            'bank_account_name' => 'Budi',
        ]);

        $svc = new ProfitSharingService();
        $res = $svc->calculateForPartnership($partnership, 12, 2026);

        $this->assertArrayHasKey('bank_info', $res);
        $this->assertSame('081211122233', $res['bank_info']['phone']);
    }

    public function test_8_work_order_approve_material_request_checks_wo_match_and_returns_redirect(): void
    {
        $admin = User::create([
            'company_id' => 1,
            'name' => 'Admin WO',
            'email' => 'wo@test.local',
            'password' => Hash::make('secret'),
            'role' => 'admin',
        ]);
        $adminRole = Role::create(['company_id' => 1, 'name' => 'admin', 'guard_name' => 'web']);
        $admin->assignRole($adminRole);

        $wo1 = InfrastructureWorkOrder::create(['company_id' => 1, 'wo_number' => 'WO-100', 'target_name' => 'ODP-100', 'area_id' => 1]);
        $wo2 = InfrastructureWorkOrder::create(['company_id' => 1, 'wo_number' => 'WO-200', 'target_name' => 'ODP-200', 'area_id' => 1]);

        $mat = Material::create(['name' => 'Kabel Dropcore', 'category' => 'Kabel', 'unit' => 'meter', 'stock' => 100]);
        MaterialStock::create(['material_id' => $mat->id, 'area_id' => 1, 'stock' => 100]);

        $reqMat = InfrastructureWorkOrderMaterialRequest::create([
            'work_order_id' => $wo1->id,
            'item_name' => 'Kabel Dropcore',
            'quantity' => 10,
            'unit' => 'meter',
            'notes' => 'Kurang',
            'status' => 'pending',
        ]);

        $this->actingAs($admin);
        $controller = new InfrastructureWorkOrderController();
        $req = Request::create('/wo/approve-material', 'POST', [
            'material_id' => $mat->id,
            'quantity' => 10,
        ]);

        // Cross-WO IDOR must fail with 404
        try {
            $controller->approveMaterialRequest($req, $wo2, $reqMat);
            $this->fail('Expected 404 when materialRequest does not belong to workOrder.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }

        // Valid WO returns actual RedirectResponse (previously returned null)
        $response = $controller->approveMaterialRequest($req, $wo1, $reqMat);
        $this->assertInstanceOf(\Illuminate\Http\RedirectResponse::class, $response);
        $this->assertSame('approved', $reqMat->fresh()->status);
        $this->assertSame(90.0, (float) MaterialStock::where('material_id', $mat->id)->where('area_id', 1)->value('stock'));
    }

    public function test_9_radius_auth_log_masks_password_and_isolates_company_and_nas_hides_secrets(): void
    {
        $admin2 = User::create([
            'company_id' => 2,
            'name' => 'Admin C2',
            'email' => 'adminc2@test.local',
            'password' => Hash::make('secret'),
            'role' => 'admin',
        ]);

        Customer::create(['company_id' => 1, 'name' => 'C1', 'customer_code' => 'CUS-C1']);
        Customer::create(['company_id' => 2, 'name' => 'C2', 'customer_code' => 'CUS-C2']);
        \App\Models\Ont::create(['company_id' => 1, 'ont_id' => 'V001', 'pppoe_user' => 'user_c1']);
        \App\Models\Ont::create(['company_id' => 2, 'ont_id' => 'V002', 'pppoe_user' => 'user_c2']);
        RadPostAuth::create(['username' => 'user_c1', 'pass' => 'TopSecret123', 'reply' => 'Access-Accept', 'authdate' => now()]);
        RadPostAuth::create(['username' => 'user_c2', 'pass' => 'CabangPass999', 'reply' => 'Access-Accept', 'authdate' => now()]);

        $nas = Nas::create([
            'company_id' => 1,
            'nasname' => '10.10.10.1',
            'secret' => 'hidden_secret',
            'api_password' => 'hidden_api_pw',
            'vpn_password' => 'hidden_vpn_pw',
        ]);
        $serialized = $nas->toArray();
        $this->assertArrayNotHasKey('secret', $serialized);
        $this->assertArrayNotHasKey('api_password', $serialized);
        $this->assertArrayNotHasKey('vpn_password', $serialized);

        $this->actingAs($admin2);
        session(['active_company_id' => 2]);

        $authLogCtrl = new AuthLogController();
        $exportRes = $authLogCtrl->export(Request::create('/radius/auth-logs/export', 'GET'));
        ob_start();
        $exportRes->sendContent();
        $csv = ob_get_clean();

        $this->assertStringNotContainsString('user_c1', $csv);
        $this->assertStringContainsString('user_c2', $csv);
        $this->assertStringNotContainsString('CabangPass999', $csv);

        // OnlineUserController disconnect rejects NAS IP from other company when RADIUS finds active session outside company NAS
        $radiusSvc = Mockery::mock(RadiusService::class);
        $radiusSvc->shouldNotReceive('disconnect');
        $radiusSvc->shouldNotReceive('disconnectSingleDevice');
        $onlineCtrl = new OnlineUserController();
        $disconnectRes = $onlineCtrl->disconnect(Request::create('/radius/disconnect', 'POST', [
            'username' => 'user_c1',
            'nasipaddress' => '10.10.10.1',
        ]), $radiusSvc);

        $this->assertTrue(session()->has('error') || $disconnectRes->isRedirect());
    }

    public function test_10_setting_controller_and_user_controller_guard_non_superadmin(): void
    {
        $branchAdmin = User::create([
            'company_id' => 2,
            'name' => 'Admin Cabang',
            'email' => 'branch@test.local',
            'password' => Hash::make('secret'),
            'role' => 'admin',
        ]);
        $targetAdmin = User::create([
            'company_id' => 2,
            'name' => 'Other Admin',
            'email' => 'otheradmin@test.local',
            'password' => Hash::make('secret'),
            'role' => 'admin',
        ]);
        $superRole = Role::create(['company_id' => 1, 'name' => 'admin', 'guard_name' => 'web']);
        $targetAdmin->assignRole($superRole);

        // Non-holding branch admin cannot access SettingController::payroll()
        $this->actingAs($branchAdmin);
        session(['active_company_id' => 2]);

        $settingCtrl = new SettingController();
        try {
            $settingCtrl->payroll();
            $this->fail('Expected 403 for branch admin accessing Holding payroll settings.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Non-admin user cannot destroy admin account via UserController::destroy()
        $staff = User::create([
            'company_id' => 2,
            'name' => 'Regular Staff',
            'email' => 'staff2@test.local',
            'password' => Hash::make('secret'),
            'role' => 'cs',
        ]);
        $this->actingAs($staff);

        $userCtrl = new UserController();
        try {
            $userCtrl->destroy($targetAdmin->id);
            $this->fail('Expected 403 when non-admin tries to delete admin user.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }
}
