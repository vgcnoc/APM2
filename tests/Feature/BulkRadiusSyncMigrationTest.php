<?php

namespace Tests\Feature;

use App\Http\Controllers\DataMigrationController;
use App\Http\Controllers\Radius\NasController;
use App\Models\Company;
use App\Models\Customer;
use App\Models\InternetPackage;
use App\Models\Ont;
use App\Models\Radius\RadCheck;
use App\Models\Radius\RadGroupReply;
use App\Models\Radius\RadUserGroup;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherProfile;
use App\Services\RadiusService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class BulkRadiusSyncMigrationTest extends TestCase
{
    private Company $holding;
    private Company $boinet;
    private User $superAdmin;
    private User $csUser;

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
            'radius.enabled' => true,
            'radius.connection' => 'sqlite',
        ]);
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('brand_name')->nullable();
            $t->string('status')->default('active');
            $t->json('allowed_modules')->nullable();
            $t->boolean('is_holding')->default(false);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role')->default('cs');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });

        Schema::create('internet_packages', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->integer('speed_mbps')->default(10);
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
            $t->unsignedBigInteger('package_id')->nullable();
            $t->string('status')->default('active');
            $t->string('service_status')->default('berbayar');
            $t->boolean('connection_disabled')->default(false);
            $t->date('registration_date')->nullable();
            $t->date('activation_date')->nullable();
            $t->date('suspend_start')->nullable();
            $t->date('suspend_end')->nullable();
            $t->timestamps();
        });

        Schema::create('onts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('ont_id')->nullable();
            $t->string('serial_number')->nullable();
            $t->string('pppoe_user')->nullable();
            $t->string('pppoe_password')->nullable();
            $t->string('hotspot_user')->nullable();
            $t->string('hotspot_password')->nullable();
            $t->boolean('free_hotspot')->default(false);
            $t->string('access_mode')->default('PPPOE');
            $t->string('status')->default('active');
            $t->timestamps();
        });

        Schema::create('voucher_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('name');
            $t->integer('price')->default(5000);
            $t->string('duration')->nullable();
            $t->string('limit_rate')->nullable();
            $t->integer('shared_users')->default(1);
            $t->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('voucher_profile_id')->nullable();
            $t->string('code')->nullable();
            $t->string('username')->nullable();
            $t->string('password')->nullable();
            $t->string('status')->default('unused');
            $t->boolean('is_active')->default(true);
            $t->boolean('is_free')->default(false);
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
        });

        Schema::create('radcheck', function (Blueprint $t) {
            $t->id();
            $t->string('username')->index();
            $t->string('attribute');
            $t->string('op')->default(':=');
            $t->string('value');
        });

        Schema::create('radreply', function (Blueprint $t) {
            $t->id();
            $t->string('username')->index();
            $t->string('attribute');
            $t->string('op')->default(':=');
            $t->string('value');
        });

        Schema::create('radusergroup', function (Blueprint $t) {
            $t->id();
            $t->string('username')->index();
            $t->string('groupname')->index();
            $t->integer('priority')->default(1);
        });

        Schema::create('radgroupcheck', function (Blueprint $t) {
            $t->id();
            $t->string('groupname')->index();
            $t->string('attribute');
            $t->string('op')->default(':=');
            $t->string('value');
        });

        Schema::create('radgroupreply', function (Blueprint $t) {
            $t->id();
            $t->string('groupname')->index();
            $t->string('attribute');
            $t->string('op')->default(':=');
            $t->string('value');
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('action')->nullable();
            $t->string('model_type')->nullable();
            $t->unsignedBigInteger('model_id')->nullable();
            $t->string('event')->nullable();
            $t->text('description')->nullable();
            $t->json('old_values')->nullable();
            $t->json('new_values')->nullable();
            $t->string('ip_address')->nullable();
            $t->string('user_agent')->nullable();
            $t->timestamps();
        });

        Cache::flush();

        $this->holding = Company::create([
            'name' => 'VIRUZS Holding',
            'code' => 'PST',
            'is_holding' => true,
            'status' => 'active',
        ]);

        $this->boinet = Company::create([
            'name' => 'BOINET',
            'code' => 'BOI',
            'is_holding' => false,
            'allowed_modules' => ['customers', 'billing', 'network', 'vouchers'],
            'status' => 'active',
        ]);

        $this->superAdmin = User::create([
            'company_id' => $this->holding->id,
            'name' => 'Super Admin',
            'email' => 'super@viruzs.net',
            'password' => bcrypt('secret'),
            'role' => 'superadmin',
        ]);

        $this->csUser = User::create([
            'company_id' => $this->boinet->id,
            'name' => 'CS Biasa',
            'email' => 'cs@boinet.id',
            'password' => bcrypt('secret'),
            'role' => 'cs',
        ]);
    }

    public function test_bulk_radius_sync_from_migration_and_nas_controller_is_scoped_to_target_company(): void
    {
        $pkgHolding = InternetPackage::create([
            'company_id' => $this->holding->id,
            'name' => 'Paket Holding 20M',
            'speed_mbps' => 20,
            'price' => 200000,
            'rate_limit' => '20M/20M',
        ]);
        $custHolding = Customer::create([
            'company_id' => $this->holding->id,
            'name' => 'Pelanggan Holding',
            'package_id' => $pkgHolding->id,
            'status' => 'active',
        ]);
        Ont::create([
            'company_id' => $this->holding->id,
            'customer_id' => $custHolding->id,
            'ont_id' => 'VH01',
            'pppoe_user' => 'holding_user_1',
            'pppoe_password' => 'passH1',
        ]);

        $pkgBoinet = InternetPackage::create([
            'company_id' => $this->boinet->id,
            'name' => 'Paket Boinet 15M',
            'speed_mbps' => 15,
            'price' => 150000,
            'rate_limit' => '15M/15M',
        ]);
        $custBoinet = Customer::create([
            'company_id' => $this->boinet->id,
            'name' => 'Pelanggan Migrasi RLRadius',
            'package_id' => $pkgBoinet->id,
            'status' => 'active',
        ]);
        Ont::create([
            'company_id' => $this->boinet->id,
            'customer_id' => $custBoinet->id,
            'ont_id' => 'VB01',
            'pppoe_user' => 'boinet_pppoe_01',
            'pppoe_password' => 'rahasia01',
        ]);
        $vpBoinet = VoucherProfile::create([
            'company_id' => $this->boinet->id,
            'name' => 'VCR 5K',
            'price' => 5000,
            'duration' => '1d',
            'limit_rate' => '5M/5M',
        ]);
        Voucher::create([
            'company_id' => $this->boinet->id,
            'voucher_profile_id' => $vpBoinet->id,
            'code' => 'VCRBOI01',
            'username' => 'VCRBOI01',
            'password' => 'VCRBOI01',
            'status' => 'unused',
            'is_active' => true,
        ]);

        // Simulasi kondisi pasca-impor dengan "Tunda Sync RADIUS" (tabel radcheck masih kosong)
        RadCheck::query()->delete();
        RadUserGroup::query()->delete();
        RadGroupReply::query()->delete();

        Auth::login($this->superAdmin);

        // 1. Trigger from DataMigrationController::syncRadius targeting BOINET only
        $migController = app(DataMigrationController::class);
        $reqMig = Request::create('/settings/data-migration/sync-radius', 'POST', [
            'target_company_id' => $this->boinet->id,
        ]);
        $respMig = $migController->syncRadius($reqMig, app(RadiusService::class));
        $this->assertSame(200, $respMig->getStatusCode());
        $data = $respMig->getData(true);
        $this->assertTrue($data['success']);
        $this->assertSame(1, $data['stats']['packages']);
        $this->assertSame(1, $data['stats']['customers']);
        $this->assertSame(1, $data['stats']['vouchers']);

        // BOINET user & voucher & rate-limit are synced, Holding user was NOT touched
        $this->assertSame('rahasia01', RadCheck::where('username', 'boinet_pppoe_01')->value('value'));
        $this->assertSame('pkg_' . $pkgBoinet->id, RadUserGroup::where('username', 'boinet_pppoe_01')->value('groupname'));
        $this->assertSame('15M/15M', RadGroupReply::where('groupname', 'pkg_' . $pkgBoinet->id)->where('attribute', 'Mikrotik-Rate-Limit')->value('value'));
        $this->assertSame('VCRBOI01', RadCheck::where('username', 'VCRBOI01')->value('value'));
        $this->assertNull(RadCheck::where('username', 'holding_user_1')->first());

        // 2. Trigger from NasController::syncAll while switched to BOINET
        session(['active_company_id' => $this->boinet->id]);
        $nasController = app(NasController::class);
        $reqNas = Request::create('/radius/nas/sync-all', 'POST', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
        $respNas = $nasController->syncAll($reqNas, app(RadiusService::class));
        $this->assertSame(200, $respNas->getStatusCode());
        $this->assertTrue($respNas->getData(true)['success']);
    }

    public function test_bulk_radius_sync_returns_422_when_radius_disabled_and_403_for_unauthorized_user(): void
    {
        // Simulasi kondisi pasca-impor dengan "Tunda Sync RADIUS" (tabel radcheck masih kosong)
        RadCheck::query()->delete();
        RadUserGroup::query()->delete();
        RadGroupReply::query()->delete();

        Auth::login($this->superAdmin);
        config(['radius.enabled' => false]);

        $migController = app(DataMigrationController::class);
        $req = Request::create('/settings/data-migration/sync-radius', 'POST', [
            'target_company_id' => $this->boinet->id,
        ]);
        $resp = $migController->syncRadius($req, app(RadiusService::class));
        $this->assertSame(422, $resp->getStatusCode());

        // Unauthorized CS user blocked with 403 on NasController::syncAll
        config(['radius.enabled' => true]);
        Auth::login($this->csUser);
        $nasController = app(NasController::class);
        $this->expectException(HttpException::class);
        $nasController->syncAll(Request::create('/radius/nas/sync-all', 'POST'), app(RadiusService::class));
    }
}
