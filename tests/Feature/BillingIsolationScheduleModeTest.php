<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureCompanyModule;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\User;
use App\Services\BillingIsolationSchedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Tests\TestCase;

class BillingIsolationScheduleModeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
            'app.timezone' => 'Asia/Jakarta',
            'billing.timezone' => 'Asia/Jakarta',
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

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('company_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->index();
            $t->string('key')->index();
            $t->longText('value')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'key']);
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

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role')->default('admin');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('billing_type')->default('prabayar');
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('invoice_number')->nullable();
            $t->string('status')->default('unpaid');
            $t->boolean('is_reseller_balance')->default(false);
            $t->date('issued_date')->nullable();
            $t->date('due_date')->nullable();
            $t->dateTime('isolation_at')->nullable();
            $t->decimal('amount', 15, 2)->default(150000);
            $t->decimal('total_amount', 15, 2)->default(150000);
            $t->timestamps();
        });

        DB::table('companies')->insert([
            'id' => 1,
            'name' => 'VIRUZS Pusat',
            'is_holding' => true,
            'is_active' => true,
        ]);

        Setting::clearCache();
    }

    public function test_due_days_mode_uses_grace_days_even_when_isolate_day_exists(): void
    {
        Setting::set('isolate_mode', 'due_days');
        Setting::set('isolate_day', '12');
        Setting::set('isolate_days', '5');
        Setting::set('isolate_time', '23:59');

        $schedule = app(BillingIsolationSchedule::class);
        $settings = $schedule->settings(1);

        $this->assertSame('due_days', $settings['isolate_mode']);

        $deadlineH5 = $schedule->forIssueDate('2026-12-22', $settings);
        $this->assertSame('2026-12-27 23:59:00', $deadlineH5->format('Y-m-d H:i:s'));

        Setting::set('isolate_days', '0');
        $deadlineH0 = $schedule->forIssueDate('2026-12-22');
        $this->assertSame('2026-12-22 23:59:00', $deadlineH0->format('Y-m-d H:i:s'));
    }

    public function test_fixed_date_mode_rolls_to_next_month_when_isolate_day_is_earlier_than_issue_date(): void
    {
        Setting::set('isolate_mode', 'fixed_date');
        Setting::set('isolate_day', '12');
        Setting::set('isolate_days', '3');
        Setting::set('isolate_time', '23:59');

        $schedule = app(BillingIsolationSchedule::class);
        $deadline = $schedule->forIssueDate('2026-12-22');

        $this->assertSame('2027-01-12 23:59:00', $deadline->format('Y-m-d H:i:s'));
    }

    public function test_legacy_settings_without_isolate_mode_default_safely(): void
    {
        Setting::set('isolate_day', '12');
        $this->assertSame('fixed_date', app(BillingIsolationSchedule::class)->settings(1)['isolate_mode']);

        DB::table('settings')->where('key', 'isolate_day')->delete();
        Setting::clearCache();
        $this->assertSame('due_days', app(BillingIsolationSchedule::class)->settings(1)['isolate_mode']);
    }

    public function test_update_billing_persists_isolate_mode_and_refreshes_unpaid_invoices(): void
    {
        Setting::set('isolate_mode', 'fixed_date');
        Setting::set('isolate_day', '12');
        Setting::set('isolate_time', '23:59');

        $invoice = Invoice::create([
            'company_id' => 1,
            'customer_id' => 10,
            'invoice_number' => 'INV-TEST-01',
            'status' => 'unpaid',
            'is_reseller_balance' => false,
            'issued_date' => '2026-12-22',
            'due_date' => '2027-01-12',
            'isolation_at' => '2027-01-12 23:59:00',
            'amount' => 150000,
            'total_amount' => 150000,
        ]);

        $admin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->withSession(['active_company_id' => 1])
            ->withoutMiddleware([
                CheckPermission::class,
                EnsureCompanyModule::class,
                PermissionMiddleware::class,
                ValidateCsrfToken::class,
            ])
            ->withoutExceptionHandling()
            ->post('/settings/billing', [
                'isolate_mode' => 'due_days',
                'isolate_days' => 5,
                'isolate_time' => '18:30',
            ])
            ->assertRedirect();

        $this->assertSame('due_days', Setting::get('isolate_mode'));
        $this->assertSame('5', (string) Setting::get('isolate_days'));

        $invoice->refresh();
        $this->assertSame('2026-12-27 18:30:00', $invoice->isolation_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-27', $invoice->due_date->format('Y-m-d'));
    }

    public function test_refresh_outstanding_uses_each_company_isolation_mode_independently(): void
    {
        DB::table('companies')->insert([
            'id' => 2,
            'name' => 'Mitra Net',
            'is_holding' => false,
            'is_active' => true,
        ]);

        // Holding uses fixed_date day 12
        Setting::set('isolate_mode', 'fixed_date');
        Setting::set('isolate_day', '12');
        Setting::set('isolate_time', '23:59');

        // Mitra overrides to due_days H+3 at 10:00
        DB::table('company_settings')->insert([
            ['company_id' => 2, 'key' => 'isolate_mode', 'value' => 'due_days'],
            ['company_id' => 2, 'key' => 'isolate_days', 'value' => '3'],
            ['company_id' => 2, 'key' => 'isolate_time', 'value' => '10:00'],
        ]);

        $invHolding = Invoice::create([
            'company_id' => 1,
            'customer_id' => 1,
            'invoice_number' => 'INV-H-01',
            'status' => 'unpaid',
            'is_reseller_balance' => false,
            'issued_date' => '2026-12-22',
            'amount' => 150000,
            'total_amount' => 150000,
        ]);

        $invMitra = Invoice::create([
            'company_id' => 2,
            'customer_id' => 2,
            'invoice_number' => 'INV-M-01',
            'status' => 'unpaid',
            'is_reseller_balance' => false,
            'issued_date' => '2026-12-22',
            'amount' => 150000,
            'total_amount' => 150000,
        ]);

        app(BillingIsolationSchedule::class)->refreshOutstanding();

        $invHolding->refresh();
        $invMitra->refresh();

        $this->assertSame('2027-01-12 23:59:00', $invHolding->isolation_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-25 10:00:00', $invMitra->isolation_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-25', $invMitra->due_date->format('Y-m-d'));
    }
}
