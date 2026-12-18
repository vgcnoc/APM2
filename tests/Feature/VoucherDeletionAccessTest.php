<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Voucher;
use App\Services\VoucherDeletionAccess;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class VoucherDeletionAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite', 'database.connections.sqlite.database'=>':memory:', 'session.driver'=>'array']);
        DB::purge('sqlite');
        Schema::create('voucher_profiles', function (Blueprint $t) { $t->id(); $t->integer('company_id')->nullable(); $t->integer('price'); });
        Schema::create('vouchers', function (Blueprint $t) { $t->id(); $t->integer('company_id')->nullable(); $t->integer('reseller_id')->nullable(); $t->integer('voucher_profile_id')->nullable(); $t->boolean('is_free')->default(false); $t->string('payment_method')->nullable(); });
        Schema::create('resellers', function (Blueprint $t) { $t->id(); $t->integer('company_id')->nullable(); $t->integer('user_id')->nullable(); });
        DB::table('voucher_profiles')->insert([['id'=>1,'company_id'=>1,'price'=>10000],['id'=>2,'company_id'=>1,'price'=>0]]);
        DB::table('vouchers')->insert([
            ['id'=>1,'company_id'=>1,'reseller_id'=>9,'voucher_profile_id'=>1,'is_free'=>false,'payment_method'=>null],
            ['id'=>2,'company_id'=>1,'reseller_id'=>9,'voucher_profile_id'=>2,'is_free'=>false,'payment_method'=>null],
            ['id'=>3,'company_id'=>1,'reseller_id'=>10,'voucher_profile_id'=>1,'is_free'=>true,'payment_method'=>null],
            ['id'=>4,'company_id'=>2,'reseller_id'=>10,'voucher_profile_id'=>1,'is_free'=>false,'payment_method'=>null],
            ['id'=>5,'company_id'=>1,'reseller_id'=>10,'voucher_profile_id'=>1,'is_free'=>false,'payment_method'=>'free'],
        ]);
        DB::table('resellers')->insert(['id'=>9,'company_id'=>1,'user_id'=>77]);
        session()->start();
    }

    private function allowed(string $role, array $permissions, string $portal='', int $id=53): array
    {
        $user=\Mockery::mock(User::class)->makePartial();
        $user->id=$id; $user->company_id=1; $user->role=$role;
        $user->shouldReceive('isSuperAdmin')->andReturn(false);
        $user->shouldReceive('hasAnyRole')->andReturnUsing(fn($roles)=>in_array($role,$roles,true));
        $user->shouldReceive('can')->andReturnUsing(fn($p)=>in_array($p,$permissions,true));
        Auth::setUser($user);
        return app(VoucherDeletionAccess::class)->scope(Voucher::query(),$user,$portal)->orderBy('vouchers.id')->pluck('vouchers.id')->all();
    }

    public function test_staff_delete_rights_respect_paid_free_and_company(): void
    {
        $this->assertSame([],$this->allowed('cs',[]));
        $this->assertSame([1],$this->allowed('cs',['vouchers_delete']));
        $this->assertSame([2,3,5],$this->allowed('hrd & finance',['vouchers_free_delete']));
        $this->assertSame([1,2,3,5],$this->allowed('cs',['vouchers_delete','vouchers_free_delete']));
    }

    public function test_reseller_portal_always_limits_delete_to_owner(): void
    {
        $this->assertSame([1],$this->allowed('reseller',['vouchers_delete'],'',77));
        $this->assertSame([2],$this->allowed('reseller',['vouchers_free_delete'],'',77));
        $this->assertSame([1,2],$this->allowed('admin',['vouchers_delete','vouchers_free_delete'],'reseller',77));
    }
}
