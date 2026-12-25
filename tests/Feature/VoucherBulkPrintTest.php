<?php

namespace Tests\Feature;

use App\Http\Controllers\VoucherController;
use App\Models\Setting;
use App\Models\User;
use App\Services\RadiusService;
use App\Services\RouterOsApiClient;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VoucherBulkPrintTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'radius.connection' => 'sqlite', 'session.driver' => 'array', 'cache.default' => 'array']);
        DB::purge('sqlite');
        Schema::create('settings', function (Blueprint $t) { $t->id(); $t->string('key'); $t->text('value')->nullable(); });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->integer('company_id'); $t->string('name'); });
        Schema::create('areas', function (Blueprint $t) { $t->id(); $t->integer('company_id'); $t->string('name'); });
        Schema::create('customers', function (Blueprint $t) {
            $t->id(); $t->integer('company_id'); $t->integer('user_id')->nullable(); $t->integer('area_id')->nullable();
            $t->string('name'); $t->string('customer_code')->nullable(); $t->string('area')->nullable(); $t->string('phone')->nullable();
        });
        Schema::create('resellers', function (Blueprint $t) {
            $t->id(); $t->integer('company_id'); $t->integer('user_id')->nullable(); $t->integer('customer_id')->nullable();
            $t->boolean('is_active')->default(true); $t->boolean('can_sell_vouchers')->default(true); $t->string('status')->default('approved');
            $t->string('outlet_name')->nullable(); $t->string('tier')->default('reseller');
        });
        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id(); $t->integer('company_id'); $t->string('name'); $t->string('duration')->default('5h');
            $t->integer('price')->default(5000); $t->boolean('is_customer_free')->default(false);
        });
        Schema::create('vouchers', function (Blueprint $t) {
            $t->id(); $t->integer('company_id'); $t->integer('voucher_profile_id'); $t->integer('reseller_id')->nullable();
            $t->integer('customer_id')->nullable(); $t->integer('created_by')->nullable();
            $t->string('code'); $t->string('username'); $t->string('password')->nullable();
            $t->string('buyer_name')->nullable(); $t->string('buyer_phone')->nullable();
            $t->string('status')->default('available'); $t->boolean('is_free')->default(false);
            $t->string('payment_method')->nullable(); $t->timestamp('kasbon_paid_at')->nullable();
            $t->timestamp('consignment_settled_at')->nullable(); $t->timestamp('used_at')->nullable(); $t->timestamps();
        });
        Schema::create('radacct', function (Blueprint $t) {
            $t->increments('radacctid'); $t->string('username'); $t->timestamp('acctstoptime')->nullable();
        });
        DB::table('areas')->insert(['id' => 1, 'company_id' => 1, 'name' => 'BC1']);
        DB::table('customers')->insert(['id' => 10, 'company_id' => 1, 'area_id' => 1, 'name' => 'Outlet Test', 'area' => 'BC1']);
        DB::table('resellers')->insert([
            ['id' => 5, 'company_id' => 1, 'user_id' => 77, 'customer_id' => 10],
            ['id' => 6, 'company_id' => 1, 'user_id' => 78, 'customer_id' => null],
        ]);
        DB::table('voucher_profiles')->insert([
            ['id' => 1, 'company_id' => 1, 'name' => '5 JAM', 'price' => 5000],
            ['id' => 2, 'company_id' => 1, 'name' => 'Gratis', 'price' => 0],
        ]);
        for ($i = 1; $i <= 35; $i++) $this->voucher($i);
        $this->voucher(101, ['reseller_id' => 5, 'payment_method' => 'balance']);
        $this->voucher(102, ['reseller_id' => 6, 'payment_method' => 'balance']);
        $this->voucher(103, ['reseller_id' => 5, 'payment_method' => 'consignment', 'status' => 'used', 'used_at' => '2026-12-01 12:00:00']);
        $this->voucher(104, ['reseller_id' => 5, 'payment_method' => 'consignment', 'consignment_settled_at' => '2026-12-02 12:00:00']);
        $this->voucher(201, ['company_id' => 2]);
        $this->voucher(202, ['is_free' => true]);
        $this->voucher(203, ['payment_method' => 'free']);
        $this->voucher(204, ['voucher_profile_id' => 2]);
        Setting::clearCache();
        session()->start();
        $this->actor();
        // Unexpected network/service calls fail: printing must never touch router/RADIUS configuration.
        $this->app->instance(RadiusService::class, \Mockery::mock(RadiusService::class));
        $this->app->instance(RouterOsApiClient::class, \Mockery::mock(RouterOsApiClient::class));
    }

    private function voucher(int $id, array $overrides = []): void
    {
        DB::table('vouchers')->insert(array_merge(['id' => $id, 'company_id' => 1, 'voucher_profile_id' => 1,
            'code' => 'BATCH-'.$id, 'username' => 'BATCH-'.$id, 'password' => 'test-only',
            'created_at' => '2026-12-01 10:00:00', 'updated_at' => '2026-12-01 10:00:00'], $overrides));
    }

    private function actor(string $role = 'admin', int $id = 1, array $permissions = ['menu_vouchers', 'vouchers_print']): void
    {
        $user = \Mockery::mock(User::class)->makePartial();
        $user->id = $id; $user->company_id = 1; $user->role = $role;
        $user->setRelation('customer', null);
        $user->shouldReceive('isSuperAdmin')->andReturn(false);
        $user->shouldReceive('isAdmin')->andReturn($role === 'admin');
        $user->shouldReceive('hasRole')->andReturn(false);
        $user->shouldReceive('hasAnyRole')->andReturnUsing(fn ($roles) => in_array($role, (array) $roles, true));
        $user->shouldReceive('can')->andReturnUsing(fn ($permission) => in_array($permission, $permissions, true));
        Auth::setUser($user);
    }

    private function printView(array $filters = [], bool $filtered = true)
    {
        $request = Request::create('/vouchers/print', 'GET', array_merge($filtered ? ['scope' => 'filtered'] : [], $filters));
        $route = new Route(['GET'], '/vouchers/print', fn () => null); $route->name('vouchers.print');
        $request->setRouteResolver(fn () => $route);
        $this->app->instance('request', $request);
        return (new VoucherController())->print($request);
    }

    private function printIds(array $filters = [], bool $filtered = true): array
    {
        return $this->printView($filters, $filtered)->getData()['vouchers']->pluck('id')->all();
    }

    public function test_prints_every_matching_page_and_leaves_vouchers_unchanged(): void
    {
        $before = DB::table('vouchers')->orderBy('id')->get()->toJson();
        $view = $this->printView(['category' => 'office', 'page' => 2, 'vouchers_page' => 2]);
        $this->assertSame(range(35, 1), $view->getData()['vouchers']->pluck('id')->all());
        $html = $view->render();
        $this->assertStringContainsString('35 Voucher', $html);
        $this->assertStringContainsString('BATCH-35', $html);
        $this->assertStringContainsString('BATCH-1', $html);
        $this->assertSame($before, DB::table('vouchers')->orderBy('id')->get()->toJson());
    }

    public function test_bulk_print_excludes_other_companies_and_free_vouchers(): void
    {
        $ids = $this->printIds();
        $this->assertCount(39, $ids);
        foreach ([201, 202, 203, 204] as $excluded) $this->assertNotContains($excluded, $ids);
        $this->assertSame([], $this->printIds(['profile_id' => 2]));
        $this->assertCount(39, $this->printIds(['company_id' => 2]));
    }

    public function test_channel_owner_area_search_profile_and_dates_match_list_filters(): void
    {
        $this->assertSame([104, 103], $this->printIds(['category' => 'consignment']));
        $this->assertSame([101], $this->printIds(['category' => 'reseller', 'reseller_id' => 5]));
        $this->assertSame([102, 101], $this->printIds(['category' => 'reseller', 'reseller_id' => 'system']));
        $this->assertSame(range(35, 1), $this->printIds(['category' => 'office', 'reseller_id' => 5]));
        $this->assertSame([104, 103, 101], $this->printIds(['area_id' => 1]));
        $this->assertSame([101], $this->printIds(['search' => 'BATCH-101', 'profile_id' => 1,
            'start_date' => '2026-12-01', 'end_date' => '2026-12-01']));
        $this->assertSame([], $this->printIds(['start_date' => '2026-12-02']));
        $this->assertSame([], $this->printIds(['end_date' => '2026-11-30']));
        $this->assertSame([], $this->printIds(['search' => 'nothing-matches']));
    }

    public function test_status_filters_include_kasbon_consignment_and_online_sessions(): void
    {
        $this->assertSame([104], $this->printIds(['status' => 'consignment_settled']));
        $this->assertSame([103], $this->printIds(['status' => 'consignment_unsettled']));
        DB::table('vouchers')->where('id', 1)->update(['payment_method' => 'kasbon']);
        DB::table('vouchers')->where('id', 2)->update(['payment_method' => 'kasbon', 'kasbon_paid_at' => now()]);
        $this->assertSame([1], $this->printIds(['status' => 'kasbon']));
        DB::table('radacct')->insert(['username' => 'batch-103@realm', 'acctstoptime' => null]);
        $this->assertSame([103], $this->printIds(['status' => 'online']));
        $this->assertSame([], $this->printIds(['status' => 'offline']));
        DB::table('radacct')->delete();
        $this->assertSame([], $this->printIds(['status' => 'online']));
        $this->assertSame([103], $this->printIds(['status' => 'offline']));
    }

    public function test_reseller_cannot_print_another_owner_even_with_forged_filters(): void
    {
        $this->actor('reseller', 77);
        session()->put('login_portal', 'reseller');
        $this->assertSame([104, 103, 101], $this->printIds());
        $this->assertSame([], $this->printIds(['reseller_id' => 6]));
        $this->assertSame([101], $this->printIds(['category' => 'reseller']));
    }

    public function test_staff_free_print_permission_does_not_grant_paid_bulk_printing(): void
    {
        $this->actor('cs', 1, ['menu_vouchers', 'vouchers_free_print']);
        $this->assertSame([], $this->printIds());
        $this->actor('cs', 1, ['menu_vouchers', 'vouchers_print']);
        $this->assertCount(39, $this->printIds());
    }

    public function test_existing_selected_print_keeps_exact_ids_and_free_vouchers(): void
    {
        $this->assertSame([202, 3, 1], $this->printIds(['ids' => [1, 3, 202]], false));
        $this->assertSame([3, 1], $this->printIds(['ids' => '1,3'], false));
    }

    public function test_filtered_print_rejects_mixed_selection_and_malformed_filters(): void
    {
        foreach ([['ids' => [1]], ['customer_ids' => '10'], ['search' => ['invalid']], ['start_date' => 'not-a-date'],
            ['area_id' => -1], ['reseller_id' => 'invalid'], ['status' => 'invalid'], ['category' => 'invalid']] as $filter) {
            try { $this->printIds($filter); $this->fail('Invalid filter must be rejected'); }
            catch (ValidationException $e) { $this->assertArrayHasKey(array_key_first($filter), $e->errors()); }
        }
    }

    public function test_too_many_results_are_rejected_instead_of_silently_truncated(): void
    {
        $rows = [];
        for ($i = 1000; $i < 1000 + VoucherController::MAX_FILTERED_PRINT + 1; $i++) {
            $rows[] = ['id' => $i, 'company_id' => 1, 'voucher_profile_id' => 1, 'code' => 'LIMIT-'.$i, 'username' => 'LIMIT-'.$i];
            if (count($rows) === 250) { DB::table('vouchers')->insert($rows); $rows = []; }
        }
        if ($rows) DB::table('vouchers')->insert($rows);
        try { $this->printIds(['search' => 'LIMIT-']); $this->fail('Oversized print must be rejected'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(422, $e->getStatusCode()); }
    }
}
