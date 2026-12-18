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
        Schema::create('vouchers', function (Blueprint $t) { $t->id(); $t->integer('company_id')->nullable(); $t->integer('reseller_id')->nullable(); });
        Schema::create('resellers', function (Blueprint $t) { $t->id(); $t->integer('company_id')->nullable(); $t->integer('user_id')->nullable(); });
        DB::table('vouchers')->insert([
            ['id'=>1,'company_id'=>1,'reseller_id'=>null],
            ['id'=>2,'company_id'=>1,'reseller_id'=>9],
            ['id'=>3,'company_id'=>2,'reseller_id'=>10],
        ]);
        DB::table('resellers')->insert(['id'=>9,'company_id'=>1,'user_id'=>77]);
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
}
