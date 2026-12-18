<?php

namespace Tests\Feature;

use App\Http\Controllers\VoucherController;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class VoucherReadAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite', 'database.connections.sqlite.database'=>':memory:', 'session.driver'=>'array']);
        DB::purge('sqlite');
        Schema::create('voucher_profiles', function (Blueprint $t) { $t->id(); $t->integer('company_id')->nullable(); $t->integer('price'); });
        Schema::create('vouchers', function (Blueprint $t) {
            $t->id(); $t->integer('company_id')->nullable(); $t->integer('reseller_id')->nullable();
            $t->integer('voucher_profile_id')->nullable(); $t->boolean('is_free')->nullable(); $t->string('payment_method')->nullable();
        });
        Schema::create('resellers', function (Blueprint $t) { $t->id(); $t->integer('company_id')->nullable(); $t->integer('user_id')->nullable(); });
        DB::table('vouchers')->insert([
            ['id'=>1,'company_id'=>1,'reseller_id'=>null],
            ['id'=>2,'company_id'=>1,'reseller_id'=>9],
            ['id'=>3,'company_id'=>2,'reseller_id'=>10],
        ]);
        DB::table('resellers')->insert(['id'=>9,'company_id'=>1,'user_id'=>77]);
        DB::table('voucher_profiles')->insert([['id'=>1,'company_id'=>1,'price'=>10000],['id'=>2,'company_id'=>1,'price'=>0]]);
        DB::table('vouchers')->where('id', 1)->update(['voucher_profile_id'=>1]);
        DB::table('vouchers')->where('id', 2)->update(['voucher_profile_id'=>2]);
        session()->start();
    }

    private function filteredIds(string $role, array $permissions, string $route, string $method='GET', ?string $portal=null, int $id=53): array
    {
        $user=\Mockery::mock(User::class)->makePartial();
        $user->id=$id; $user->company_id=1; $user->role=$role;
        $user->setRelation('customer', null);
        $user->shouldReceive('isSuperAdmin')->andReturn(false);
        $user->shouldReceive('isAdmin')->andReturn(false);
        $user->shouldReceive('hasRole')->andReturn(false);
        $user->shouldReceive('hasAnyRole')->andReturnUsing(fn($roles)=>in_array($role,$roles,true));
        $user->shouldReceive('can')->andReturnUsing(fn($p)=>in_array($p,$permissions,true));
        Auth::setUser($user);
        session()->forget('login_portal');
        if ($portal !== null) session()->put('login_portal',$portal);
        $request=Request::create('/vouchers',$method);
        $routeObject=new Route([$method],'/vouchers',fn()=>null);$routeObject->name($route);
        $request->setRouteResolver(fn()=>$routeObject);
        $this->app->instance('request',$request);
        $query=Voucher::query();
        $methodRef=new \ReflectionMethod(VoucherController::class,'applyResellerFilter');
        $methodRef->invoke(new VoucherController(),$query);
        return $query->orderBy('id')->pluck('id')->all();
    }

    public function test_staff_with_matching_menu_permission_sees_only_company_vouchers(): void
    {
        foreach (['hrd & finance','cs'] as $role) {
            $this->assertSame([1,2],$this->filteredIds($role,['menu_vouchers'],'vouchers.index'));
            $this->assertSame([1,2],$this->filteredIds($role,['menu_vouchers_monitoring'],'vouchers.online'));
            $this->assertSame([1,2],$this->filteredIds($role,['menu_vouchers'],'vouchers.expired'));
        }
    }

    public function test_staff_without_matching_permission_and_bulk_delete_remain_restricted(): void
    {
        $this->assertSame([],$this->filteredIds('cs',[],'vouchers.index'));
        $this->assertSame([],$this->filteredIds('cs',['menu_vouchers'],'vouchers.online'));
        $this->assertSame([],$this->filteredIds('cs',['menu_vouchers'],'vouchers.bulk-destroy','POST'));
        $this->assertSame([],$this->filteredIds('cs',['menu_vouchers'],'vouchers.print'));
    }

    public function test_reseller_and_reseller_portal_keep_owner_scope_even_with_menu_permission(): void
    {
        $this->assertSame([2],$this->filteredIds('reseller',['menu_vouchers'],'vouchers.index','GET',null,77));
        $this->assertSame([2],$this->filteredIds('cs',['menu_vouchers'],'vouchers.index','GET','reseller',77));
        $this->assertSame([2],$this->filteredIds('biller',['menu_vouchers_monitoring'],'vouchers.online','GET',null,77));
    }

    public function test_niken_and_cs_can_print_company_vouchers_with_print_permission(): void
    {
        foreach (['hrd & finance', 'cs', 'admin cs'] as $role) {
            $this->assertSame([1,2],$this->filteredIds($role,['vouchers_print','vouchers_free_print'],'vouchers.print'));
            $this->assertSame([1],$this->filteredIds($role,['vouchers_print'],'vouchers.print'));
            $this->assertSame([2],$this->filteredIds($role,['vouchers_free_print'],'vouchers.print'));
        }
        $this->assertSame([1,2],$this->filteredIds('admin',[],'vouchers.print'));
    }

    public function test_print_permission_respects_free_flags_null_values_and_company_isolation(): void
    {
        DB::table('vouchers')->insert([
            ['id'=>4,'company_id'=>1,'reseller_id'=>10,'voucher_profile_id'=>1,'is_free'=>true,'payment_method'=>null],
            ['id'=>5,'company_id'=>1,'reseller_id'=>10,'voucher_profile_id'=>1,'is_free'=>false,'payment_method'=>'free'],
            ['id'=>6,'company_id'=>2,'reseller_id'=>10,'voucher_profile_id'=>1,'is_free'=>false,'payment_method'=>null],
        ]);
        $this->assertSame([1],$this->filteredIds('cs',['vouchers_print'],'vouchers.print'));
        $this->assertSame([2,4,5],$this->filteredIds('cs',['vouchers_free_print'],'vouchers.print'));
        $this->assertSame([1,2,4,5],$this->filteredIds('cs',['vouchers_print','vouchers_free_print'],'vouchers.print'));
    }

    public function test_print_permissions_do_not_remove_reseller_ownership_or_grant_staff_mutations(): void
    {
        foreach (['reseller','biller'] as $role) {
            $this->assertSame([2],$this->filteredIds($role,['vouchers_print','vouchers_free_print'],'vouchers.print','GET',null,77));
        }
        $this->assertSame([2],$this->filteredIds('cs',['vouchers_print','vouchers_free_print'],'vouchers.print','GET','reseller',77));
        $this->assertSame([],$this->filteredIds('cs',['vouchers_print','vouchers_free_print'],'vouchers.bulk-destroy','POST'));
    }

    public function test_customer_card_print_requires_print_permission_not_only_menu_access(): void
    {
        $this->filteredIds('cs',['menu_vouchers_free','menu_customers_all'],'vouchers.print');
        $request = Request::create('/vouchers/print', 'GET', ['customer_ids'=>'1']);
        try {
            (new VoucherController())->print($request);
            $this->fail('Menu access alone must not authorize printing customer credentials.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
    }
}
