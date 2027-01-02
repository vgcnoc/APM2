<?php

namespace Tests\Feature;

use App\Http\Controllers\CustomerController;
use App\Models\Area;
use App\Models\Company;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Invoice;
use App\Models\User;
use App\Support\PermissionRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CustomerNominalPermissionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
        ]);

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.radius' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
            ],
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);
        DB::purge('sqlite');
        DB::purge('radius');

        Schema::connection('radius')->create('nas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('nasname')->nullable();
            $t->string('shortname')->nullable();
            $t->string('type')->nullable();
            $t->timestamps();
        });

        Schema::connection('radius')->create('radacct', function (Blueprint $t) {
            $t->id('radacctid');
            $t->string('username')->nullable();
            $t->string('framedipaddress')->nullable();
            $t->string('callingstationid')->nullable();
            $t->string('nasipaddress')->nullable();
            $t->timestamp('acctstarttime')->nullable();
            $t->timestamp('acctstoptime')->nullable();
            $t->integer('acctsessiontime')->nullable();
        });

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('brand_name')->nullable();
            $t->boolean('is_holding')->default(true);
            $t->string('status')->default('active');
            $t->json('settings')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
            $t->string('type')->default('string');
            $t->string('group')->default('general');
            $t->timestamps();
        });

        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('code')->nullable();
            $t->text('description')->nullable();
            $t->text('address')->nullable();
            $t->text('coverage_villages')->nullable();
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role')->default('admin');
            $t->string('status')->default('active');
            $t->boolean('is_on_duty')->default(false);
            $t->rememberToken();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('user_areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('area_id');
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

        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->integer('speed_mbps')->default(20);
            $t->decimal('price', 15, 2)->default(0);
            $t->decimal('installation_fee', 15, 2)->default(0);
            $t->string('access_mode')->default('PPPOE');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->unsignedBigInteger('package_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('sales_id')->nullable();
            $t->string('customer_code')->nullable();
            $t->string('name');
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->text('address')->nullable();
            $t->string('area')->nullable();
            $t->string('status')->default('active');
            $t->string('service_status')->default('berbayar');
            $t->decimal('base_amount', 15, 2)->default(0);
            $t->decimal('installation_fee', 15, 2)->default(0);
            $t->boolean('is_reseller')->default(false);
            $t->boolean('connection_disabled')->default(false);
            $t->date('registration_date')->nullable();
            $t->date('activation_date')->nullable();
            $t->date('cancel_date')->nullable();
            $t->string('cancel_reason')->nullable();
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->timestamp('billing_isolated_at')->nullable();
            $t->timestamp('billing_manual_active_at')->nullable();
            $t->boolean('billing_isolation_pending')->default(false);
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('odp_id')->nullable();
            $t->string('serial_number')->nullable();
            $t->string('pppoe_user')->nullable();
            $t->string('hotspot_user')->nullable();
            $t->string('status')->default('installed');
            $t->timestamps();
        });

        Schema::create('odps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->string('name');
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id');
            $t->string('invoice_number');
            $t->integer('period_month');
            $t->integer('period_year');
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('status')->default('unpaid');
            $t->date('issued_date')->nullable();
            $t->date('due_date')->nullable();
            $t->boolean('is_prorata')->default(false);
            $t->string('billing_type')->nullable();
            $t->text('notes')->nullable();
            $t->date('promise_date')->nullable();
            $t->boolean('is_reseller_balance')->default(false);
            $t->string('payment_channel')->nullable();
            $t->timestamp('isolation_at')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('invoice_id');
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('status')->default('verified');
            $t->date('payment_date')->nullable();
            $t->timestamps();
        });

        Schema::create('cbp_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('status')->default('pending');
            $t->timestamps();
        });

        Schema::create('cbp_tickets', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('status')->default('open');
            $t->timestamps();
        });

        Schema::create('affiliate_commissions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('affiliate_id')->nullable();
            $t->string('type')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('status')->default('pending');
            $t->timestamps();
        });

        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->boolean('is_active')->default(false);
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Company::create([
            'id' => 1,
            'name' => 'PT VIRUZS GLOBAL CONNECTION',
            'brand_name' => 'VNET',
            'is_holding' => true,
            'status' => 'active',
        ]);

        // Register TIMESTAMPDIFF for SQLite in-memory testing of terminated()
        $pdo = DB::connection('sqlite')->getPdo();
        if (method_exists($pdo, 'sqliteCreateFunction')) {
            $pdo->sqliteCreateFunction('TIMESTAMPDIFF', function ($unit, $start, $end) {
                if (!$start || !$end) {
                    return 0;
                }
                return (int) \Carbon\Carbon::parse($start)->diffInMonths(\Carbon\Carbon::parse($end), false);
            }, 3);
            $pdo->sqliteCreateFunction('NOW', fn () => now()->toDateTimeString(), 0);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_permission_is_registered_in_registry_and_role_presets(): void
    {
        $groups = PermissionRegistry::get();
        $found = null;
        foreach ($groups as $g) {
            if (($g['group'] ?? '') === 'Data Pelanggan (Semua & Status)') {
                foreach ($g['permissions'] as $p) {
                    if (($p['name'] ?? '') === 'customers_field_nominal') {
                        $found = $p;
                    }
                }
            }
        }

        $this->assertNotNull($found, 'Permission customers_field_nominal must be in Data Pelanggan group');
        $this->assertSame('field', $found['type']);
        $this->assertContains('customers_field_nominal', PermissionRegistry::allNames());

        $presets = PermissionRegistry::getDefaultRolePresets();
        $this->assertContains('customers_field_nominal', $presets['admin']);
        $this->assertContains('customers_field_nominal', $presets['cs']);
        $this->assertContains('customers_field_nominal', $presets['admin cs']);
        $this->assertContains('customers_field_nominal', $presets['finance']);
        $this->assertContains('customers_field_nominal', $presets['manager']);
        $this->assertContains('customers_field_nominal', $presets['kolektor']);
        $this->assertNotContains('customers_field_nominal', $presets['teknisi']);
        $this->assertNotContains('customers_field_nominal', $presets['noc']);
    }

    public function test_koordinator_wilayah_nominal_visibility_toggles_cleanly_with_zero_backend_leak(): void
    {
        $area = Area::create(['company_id' => 1, 'name' => 'BC 1']);
        $pkg = InternetPackage::create([
            'company_id' => 1,
            'name' => 'INTERNET HEBAT 20 MBPS',
            'speed_mbps' => 20,
            'price' => 150000,
            'installation_fee' => 100000,
            'access_mode' => 'PPPOE',
            'is_active' => true,
        ]);

        foreach (['menu_customers_active', 'menu_customers_all', 'customers_all_view_all', 'customers_field_nominal'] as $pName) {
            Permission::create(['name' => $pName, 'guard_name' => 'web']);
        }

        $koordinatorRole = Role::create(['name' => 'koordinator wilayah', 'guard_name' => 'web']);
        $koordinatorRole->syncPermissions(['menu_customers_active', 'menu_customers_all', 'customers_all_view_all']);

        $koordinator = User::create([
            'company_id' => 1,
            'area_id' => $area->id,
            'name' => 'Imalulhakim',
            'email' => 'imal@example.com',
            'password' => bcrypt('secret'),
            'role' => 'koordinator wilayah',
        ]);
        $koordinator->assignRole($koordinatorRole);

        $admin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@example.com',
            'password' => bcrypt('secret'),
            'role' => 'admin',
        ]);

        $customer = Customer::create([
            'company_id' => 1,
            'area_id' => $area->id,
            'area' => 'BC 1',
            'package_id' => $pkg->id,
            'customer_code' => 'VGC-0001',
            'name' => 'Budi Santoso',
            'phone' => '08123456789',
            'address' => 'Jl. Merdeka 1',
            'status' => 'active',
            'service_status' => 'berbayar',
            'base_amount' => 150000,
            'installation_fee' => 100000,
            'is_reseller' => false,
        ]);

        Invoice::create([
            'company_id' => 1,
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-202701-0001',
            'period_month' => (int) now()->month,
            'period_year' => (int) now()->year,
            'amount' => 150000,
            'status' => 'unpaid',
            'issued_date' => now()->startOfMonth()->toDateString(),
            'due_date' => now()->addDays(10)->toDateString(),
            'is_reseller_balance' => false,
        ]);

        // 1. Koordinator WITHOUT customers_field_nominal
        $this->assertFalse($koordinator->canViewCustomerNominal());
        $this->assertTrue($admin->canViewCustomerNominal());

        $this->actingAs($koordinator);
        $controller = app(CustomerController::class);
        $request = Request::create('/customers/paid', 'GET');
        $request->setUserResolver(fn () => $koordinator);

        $inertiaResp = $controller->paid($request);
        $props = $this->extractInertiaProps($inertiaResp);

        $this->assertFalse($props['canViewNominal']);
        $this->assertSame(1, $props['stats']['total']);
        $this->assertSame(1, $props['stats']['unpaid_count']);
        $this->assertNull($props['stats']['total_potential']);
        $this->assertNull($props['stats']['paid_amount']);
        $this->assertNull($props['stats']['unpaid_amount']);
        $this->assertNull($props['stats']['overdue_amount']);
        $this->assertNull($props['stats']['partial_amount']);

        $firstRow = $props['customers']->toArray()['data'][0];
        $this->assertNull($firstRow['payment_summary']['total_bill']);
        $this->assertNull($firstRow['payment_summary']['past_debt_amount']);
        $this->assertNull($firstRow['current_invoice']['amount']);
        $this->assertNull($firstRow['current_invoice']['remaining']);
        $this->assertArrayNotHasKey('base_amount', $firstRow);
        $this->assertArrayNotHasKey('price', $firstRow['package']);
        $this->assertArrayNotHasKey('price', $props['packages']->toArray()[0]);

        // 2. Admin grants customers_field_nominal to Koordinator Wilayah
        $koordinatorRole->givePermissionTo('customers_field_nominal');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $koordinator->refresh();

        $this->assertTrue($koordinator->canViewCustomerNominal());

        $requestAllowed = Request::create('/customers/paid', 'GET');
        $requestAllowed->setUserResolver(fn () => $koordinator);
        $propsAllowed = $this->extractInertiaProps($controller->paid($requestAllowed));

        $this->assertTrue($propsAllowed['canViewNominal']);
        $this->assertSame(150000.0, (float) $propsAllowed['stats']['total_potential']);
        $this->assertSame(150000.0, (float) $propsAllowed['stats']['unpaid_amount']);
        $firstRowAllowed = $propsAllowed['customers']->toArray()['data'][0];
        $this->assertSame(150000, $firstRowAllowed['payment_summary']['total_bill']);
        $this->assertSame(150000, $firstRowAllowed['current_invoice']['amount']);
        $this->assertSame(150000.0, (float) $firstRowAllowed['package']['price']);
    }

    public function test_gratis_and_terminated_also_hide_nominal_when_permission_missing(): void
    {
        $area = Area::create(['company_id' => 1, 'name' => 'BC 1']);
        $pkg = InternetPackage::create([
            'company_id' => 1,
            'name' => 'INTERNET 20M',
            'speed_mbps' => 20,
            'price' => 175000,
            'is_active' => true,
        ]);

        foreach (['menu_customers_all', 'customers_all_view_all', 'customers_field_nominal'] as $pName) {
            Permission::create(['name' => $pName, 'guard_name' => 'web']);
        }
        $role = Role::create(['name' => 'koordinator wilayah', 'guard_name' => 'web']);
        $role->syncPermissions(['menu_customers_all', 'customers_all_view_all']);

        $user = User::create([
            'company_id' => 1,
            'area_id' => $area->id,
            'name' => 'Koord Test',
            'email' => 'koord2@example.com',
            'password' => bcrypt('secret'),
            'role' => 'koordinator wilayah',
        ]);
        $user->assignRole($role);

        Customer::create([
            'company_id' => 1,
            'area_id' => $area->id,
            'package_id' => $pkg->id,
            'customer_code' => 'VGC-GRT-1',
            'name' => 'Pelanggan Gratis',
            'status' => 'active',
            'service_status' => 'gratis',
            'base_amount' => 0,
        ]);

        $termCust = Customer::create([
            'company_id' => 1,
            'area_id' => $area->id,
            'package_id' => $pkg->id,
            'customer_code' => 'VGC-TRM-1',
            'name' => 'Pelanggan Stop',
            'status' => 'terminated',
            'service_status' => 'berbayar',
            'base_amount' => 175000,
            'cancel_date' => now()->toDateString(),
        ]);

        Invoice::create([
            'company_id' => 1,
            'customer_id' => $termCust->id,
            'invoice_number' => 'INV-202701-9001',
            'period_month' => (int) now()->month,
            'period_year' => (int) now()->year,
            'amount' => 175000,
            'status' => 'unpaid',
            'is_reseller_balance' => false,
        ]);

        $this->actingAs($user);
        $controller = app(CustomerController::class);

        $gratisReq = Request::create('/customers/gratis', 'GET');
        $gratisReq->setUserResolver(fn () => $user);
        $gratisProps = $this->extractInertiaProps($controller->gratis($gratisReq));
        $this->assertFalse($gratisProps['canViewNominal']);
        $this->assertNull($gratisProps['stats']['monthly_csr_value']);

        $termReq = Request::create('/customers/terminated', 'GET');
        $termReq->setUserResolver(fn () => $user);
        $termProps = $this->extractInertiaProps($controller->terminated($termReq));
        $this->assertFalse($termProps['canViewNominal']);
        $this->assertNull($termProps['stats']['total_piutang']);
        $termRow = $termProps['customers']->toArray()['data'][0];
        $this->assertArrayNotHasKey('total_unpaid_amount', $termRow);
        $this->assertArrayNotHasKey('price', $termRow['package']);
    }

    public function test_paid_12_tabs_match_invoice_pelanggan_counts_and_filter_1_to_1(): void
    {
        $area = Area::create(['company_id' => 1, 'name' => 'BC 1']);
        $pkg = InternetPackage::create([
            'company_id' => 1,
            'name' => 'INTERNET 20M',
            'speed_mbps' => 20,
            'price' => 150000,
            'is_active' => true,
        ]);

        foreach (['menu_customers_active', 'menu_customers_all', 'customers_all_view_all', 'customers_field_nominal'] as $pName) {
            Permission::create(['name' => $pName, 'guard_name' => 'web']);
        }
        $role = Role::create(['name' => 'koordinator wilayah', 'guard_name' => 'web']);
        $role->syncPermissions(['menu_customers_active', 'menu_customers_all', 'customers_all_view_all']);

        $koordinator = User::create([
            'company_id' => 1,
            'area_id' => $area->id,
            'name' => 'Imalulhakim',
            'email' => 'imal12tab@example.com',
            'password' => bcrypt('secret'),
            'role' => 'koordinator wilayah',
        ]);
        $koordinator->assignRole($role);

        $localNow = now()->setTimezone(config('billing.timezone', 'Asia/Jakarta'));
        $curYear = (int) $localNow->year;
        $curMonth = (int) $localNow->month;
        $prevDate = $localNow->copy()->subMonthNoOverflow();
        $prevYear = (int) $prevDate->year;
        $prevMonth = (int) $prevDate->month;

        $mkCustomer = function (string $code, array $overrides = []) use ($area, $pkg) {
            return Customer::create(array_merge([
                'company_id' => 1,
                'area_id' => $area->id,
                'area' => 'BC 1',
                'package_id' => $pkg->id,
                'customer_code' => $code,
                'name' => 'Cust ' . $code,
                'status' => 'active',
                'service_status' => 'berbayar',
                'base_amount' => 150000,
                'is_reseller' => false,
            ], $overrides));
        };

        // 1. Regular unpaid (Daftar Tagihan)
        $cReg = $mkCustomer('REG-1');
        Invoice::create([
            'company_id' => 1, 'customer_id' => $cReg->id, 'invoice_number' => 'INV-REG-1',
            'period_month' => $curMonth, 'period_year' => $curYear, 'amount' => 150000,
            'status' => 'unpaid', 'issued_date' => $localNow->copy()->startOfMonth()->toDateString(),
            'due_date' => $localNow->copy()->addDays(10)->toDateString(),
        ]);

        // 2. Tunggakan Bulan Lalu (belum_lunas)
        $cArrears = $mkCustomer('ARR-1');
        Invoice::create([
            'company_id' => 1, 'customer_id' => $cArrears->id, 'invoice_number' => 'INV-ARR-1',
            'period_month' => $prevMonth, 'period_year' => $prevYear, 'amount' => 150000,
            'status' => 'unpaid', 'issued_date' => $prevDate->copy()->startOfMonth()->toDateString(),
            'due_date' => $prevDate->copy()->addDays(10)->toDateString(),
        ]);

        // 3. Lewat Jatuh Tempo Bulan Ini (jatuh_tempo)
        $cDue = $mkCustomer('DUE-1');
        $dueInv = Invoice::create([
            'company_id' => 1, 'customer_id' => $cDue->id, 'invoice_number' => 'INV-DUE-1',
            'period_month' => $curMonth, 'period_year' => $curYear, 'amount' => 150000,
            'status' => 'unpaid', 'issued_date' => $localNow->copy()->startOfMonth()->toDateString(),
            'due_date' => $localNow->copy()->subDays(1)->toDateString(),
        ]);
        DB::table('invoices')->where('id', $dueInv->id)->update([
            'isolation_at' => now()->copy()->setTimezone(config('app.timezone', 'UTC'))->subHours(2)->toDateTimeString(),
        ]);

        // 4. Piutang Bayar Sebagian (piutang)
        $cPartial = $mkCustomer('PRT-1');
        Invoice::create([
            'company_id' => 1, 'customer_id' => $cPartial->id, 'invoice_number' => 'INV-PRT-1',
            'period_month' => $curMonth, 'period_year' => $curYear, 'amount' => 150000,
            'status' => 'partial', 'issued_date' => $localNow->copy()->startOfMonth()->toDateString(),
            'due_date' => $localNow->copy()->addDays(10)->toDateString(),
        ]);

        // 5. Lunas (lunas)
        $cPaid = $mkCustomer('LNS-1');
        Invoice::create([
            'company_id' => 1, 'customer_id' => $cPaid->id, 'invoice_number' => 'INV-LNS-1',
            'period_month' => $curMonth, 'period_year' => $curYear, 'amount' => 150000,
            'status' => 'paid', 'issued_date' => $localNow->copy()->startOfMonth()->toDateString(),
        ]);

        // 6. Pelanggan Prorata + 7. Pasang Baru Bulan Ini
        $cProrataNew = $mkCustomer('PRN-1', ['activation_date' => $localNow->toDateString()]);
        Invoice::create([
            'company_id' => 1, 'customer_id' => $cProrataNew->id, 'invoice_number' => 'INV-PRN-1',
            'period_month' => $curMonth, 'period_year' => $curYear, 'amount' => 75000,
            'status' => 'unpaid', 'is_prorata' => true, 'billing_type' => 'prorata',
            'issued_date' => $localNow->copy()->addMonthNoOverflow()->startOfMonth()->toDateString(),
        ]);

        // 8. Upgrade / Downgrade
        $cUpgrade = $mkCustomer('UPG-1');
        Invoice::create([
            'company_id' => 1, 'customer_id' => $cUpgrade->id, 'invoice_number' => 'INV-UPG-1',
            'period_month' => $curMonth, 'period_year' => $curYear, 'amount' => 50000,
            'status' => 'unpaid', 'billing_type' => 'upgrade',
            'issued_date' => $localNow->copy()->startOfMonth()->toDateString(),
        ]);

        // 9. Janji Bayar
        $cPromise = $mkCustomer('JNB-1');
        Invoice::create([
            'company_id' => 1, 'customer_id' => $cPromise->id, 'invoice_number' => 'INV-JNB-1',
            'period_month' => $curMonth, 'period_year' => $curYear, 'amount' => 150000,
            'status' => 'unpaid', 'issued_date' => $localNow->copy()->startOfMonth()->toDateString(),
            'promise_date' => $localNow->copy()->addDays(5)->toDateString(),
        ]);

        // 10. Terisolir (suspended, suspend_end NULL)
        $mkCustomer('ISO-1', ['status' => 'suspended', 'suspend_end' => null]);

        // 11. Stop Sementara / Cuti (suspended, suspend_end NOT NULL)
        $mkCustomer('CTI-1', ['status' => 'suspended', 'suspend_end' => $localNow->copy()->addDays(20)->toDateString()]);

        // 12. Stop Permanen (terminated with invoice in period)
        $cStopPerm = $mkCustomer('STP-1', ['status' => 'terminated', 'cancel_date' => $localNow->toDateString()]);
        Invoice::create([
            'company_id' => 1, 'customer_id' => $cStopPerm->id, 'invoice_number' => 'INV-STP-1',
            'period_month' => $curMonth, 'period_year' => $curYear, 'amount' => 150000,
            'status' => 'unpaid', 'issued_date' => $localNow->copy()->startOfMonth()->toDateString(),
        ]);

        $this->actingAs($koordinator);
        $controller = app(CustomerController::class);

        $allTabs = [
            'semua', 'belum_lunas', 'jatuh_tempo', 'piutang', 'lunas',
            'prorata', 'pasang_baru', 'upgrade', 'janji_bayar',
            'terisolir', 'stop_sementara', 'stop_permanen',
        ];

        $req0 = Request::create('/customers/paid', 'GET');
        $req0->setUserResolver(fn () => $koordinator);
        $baseProps = $this->extractInertiaProps($controller->paid($req0));
        $stats = $baseProps['stats'];

        $this->assertSame(1, $stats['belum_lunas']);
        $this->assertSame(1, $stats['jatuh_tempo']);
        $this->assertSame(1, $stats['piutang']);
        $this->assertSame(1, $stats['lunas']);
        $this->assertSame(1, $stats['prorata']);
        $this->assertSame(1, $stats['pasang_baru']);
        $this->assertSame(1, $stats['upgrade']);
        $this->assertSame(1, $stats['janji_bayar']);
        $this->assertSame(1, $stats['terisolir']);
        $this->assertSame(1, $stats['stop_sementara']);
        $this->assertSame(1, $stats['stop_permanen']);
        $this->assertSame(6, $stats['semua']); // REG, DUE, PRT, LNS, UPG, JNB (excludes current-month prorata, arrears-only, terminated)
        $this->assertSame(5, $stats['unpaid_count']); // REG, DUE, PRT, UPG, JNB -> 5 + 1 (Lunas) = 6 (Daftar Tagihan)

        // Verify EVERY single tab returns exact 1:1 count and zero nominal leak
        foreach ($allTabs as $t) {
            $reqT = Request::create('/customers/paid', 'GET', ['tab' => $t]);
            $reqT->setUserResolver(fn () => $koordinator);
            $p = $this->extractInertiaProps($controller->paid($reqT));
            $this->assertSame($t, $p['filters']['tab']);
            $this->assertSame($stats[$t], $p['customers']->total(), "Tab {$t} total rows must match badge count");
            $this->assertFalse($p['canViewNominal']);
            $this->assertNull($p['stats']['total_potential']);
            $this->assertNull($p['stats']['total_paid_amount']);
        }

        // Verify Cuti customer flags (is_cuti=true, is_suspended=false) so Isolir button never misfires
        $cutiReq = Request::create('/customers/paid', 'GET', ['tab' => 'stop_sementara']);
        $cutiReq->setUserResolver(fn () => $koordinator);
        $cutiRow = $this->extractInertiaProps($controller->paid($cutiReq))['customers']->toArray()['data'][0];
        $this->assertTrue($cutiRow['is_cuti']);
        $this->assertFalse($cutiRow['is_suspended']);

        // Verify Admin monetary stats are 100% separated (overdue_amount != arrears_amount when different)
        $admin = User::create([
            'company_id' => 1,
            'name' => 'Admin Audit',
            'email' => 'adminaudit@example.com',
            'password' => bcrypt('secret'),
            'role' => 'admin',
        ]);
        $this->actingAs($admin);
        $reqAdmin = Request::create('/customers/paid', 'GET');
        $reqAdmin->setUserResolver(fn () => $admin);
        $adminStats = $this->extractInertiaProps($controller->paid($reqAdmin))['stats'];
        $this->assertSame(150000.0, (float) $adminStats['paid_amount']);
        $this->assertSame(150000.0, (float) $adminStats['overdue_amount']); // ONLY DUE-1 (not ARR-1!)
        $this->assertSame(150000.0, (float) $adminStats['total_arrears_amount']); // ONLY ARR-1!
        $this->assertSame(650000.0, (float) $adminStats['unpaid_amount']); // REG(150k)+DUE(150k)+PRT(150k)+UPG(50k)+JNB(150k)

        // Verify legacy payment_status=paid maps cleanly to tab=lunas
        $this->actingAs($koordinator);
        $legacyReq = Request::create('/customers/paid', 'GET', ['payment_status' => 'paid']);
        $legacyReq->setUserResolver(fn () => $koordinator);
        $legacyProps = $this->extractInertiaProps($controller->paid($legacyReq));
        $this->assertSame('lunas', $legacyProps['filters']['tab']);
        $this->assertSame(1, $legacyProps['customers']->total());
    }

    private function extractInertiaProps(\Inertia\Response $response): array
    {
        $ref = new \ReflectionProperty($response, 'props');
        $ref->setAccessible(true);
        $props = $ref->getValue($response);
        foreach ($props as $k => $v) {
            if ($v instanceof \Closure) {
                $props[$k] = $v();
            }
        }
        return $props;
    }
}
