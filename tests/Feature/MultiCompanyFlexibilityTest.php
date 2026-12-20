<?php

namespace Tests\Feature;

use App\Http\Controllers\CustomerIsolationController;
use App\Http\Middleware\EnsureCompanyModule;
use App\Models\Company;
use App\Models\Setting;
use App\Models\User;
use App\Services\PaymentGatewayService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MultiCompanyFlexibilityTest extends TestCase
{
    private Company $holding;
    private Company $partner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance('env', 'testing');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'app.timezone' => 'Asia/Jakarta',
        ]);
        DB::purge('sqlite');

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('brand_name')->nullable();
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->text('address')->nullable();
            $t->integer('max_customers')->nullable();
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
            $t->string('password');
            $t->string('role')->default('admin');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Setting::clearCache();

        $this->holding = Company::create([
            'name' => 'VIRUZS HOLDING',
            'code' => 'PST',
            'is_holding' => true,
            'status' => 'active',
        ]);

        $this->partner = Company::create([
            'name' => 'Mitra Ringkas',
            'code' => 'MTR',
            'is_holding' => false,
            'status' => 'active',
            'allowed_modules' => ['customers', 'billing'],
        ]);

        Setting::set('pg_provider', 'duitku');
        Setting::set('pg_environment', 'production');
        Setting::set('pg_merchant_id', 'HOLDING_MERCH');
        Setting::set('pg_api_key', 'HOLDING_SECRET');
        Setting::set('payment_banks', json_encode([
            ['bank_name' => 'BCA', 'account_number' => '111222333', 'account_name' => 'PT HOLDING'],
        ]));
    }

    public function test_granular_features_and_module_couplings(): void
    {
        // Holding selalu aktif secara default
        $this->assertTrue($this->holding->hasFeature('psb_survey_required'));
        $this->assertTrue($this->holding->hasFeature('material_tracking_enabled'));
        $this->assertTrue($this->holding->hasFeature('ftth_required'));

        // Mitra tanpa modul materials/network otomatis mematikan feature terkait
        $this->assertFalse($this->partner->hasFeature('material_tracking_enabled'));
        $this->assertFalse($this->partner->hasFeature('ftth_required'));

        // Fitur lain dapat dimatikan secara eksplisit per perusahaan
        $this->partner->setSetting('feature_psb_survey_required', '0');
        $this->partner->setSetting('feature_cbp_dismantle_enabled', '0');
        $this->partner->setSetting('feature_fee_booking_enabled', '0');

        $this->assertFalse($this->partner->hasFeature('psb_survey_required'));
        $this->assertFalse($this->partner->hasFeature('cbp_dismantle_enabled'));
        $this->assertFalse($this->partner->hasFeature('fee_booking_enabled'));
        $this->assertTrue($this->partner->hasFeature('fee_survey_enabled'));
    }

    public function test_payment_gateway_modes_prevent_unwanted_holding_fallback(): void
    {
        $pg = app(PaymentGatewayService::class);

        // 1. Mode disabled: tidak boleh fallback ke Duitku milik Holding
        $this->partner->setSetting('pg_mode', 'disabled');
        $cfgDisabled = $pg->getConfig($this->partner->id);
        $this->assertSame('none', $cfgDisabled['provider']);
        $this->assertSame('', $cfgDisabled['api_key']);

        // 2. Mode inherit_holding: mengikuti konfigurasi PG Holding
        $this->partner->setSetting('pg_mode', 'inherit_holding');
        $cfgInherit = $pg->getConfig($this->partner->id);
        $this->assertSame('duitku', $cfgInherit['provider']);
        $this->assertSame('HOLDING_MERCH', $cfgInherit['merchant_id']);

        // 3. Mode custom: pakai provider & kredensial mandiri mitra (misal Tripay)
        $this->partner->setSetting('pg_mode', 'custom');
        $this->partner->setSetting('pg_provider', 'tripay');
        $this->partner->setSetting('pg_environment', 'sandbox');
        $this->partner->setSetting('pg_merchant_id', 'MTR_T123');
        $this->partner->setSetting('pg_api_key', 'MTR_API_KEY');
        $this->partner->setSetting('pg_private_key', 'MTR_PRIV_KEY');

        $cfgCustom = $pg->getConfig($this->partner->id);
        $this->assertSame('tripay', $cfgCustom['provider']);
        $this->assertSame('MTR_T123', $cfgCustom['merchant_id']);
        $this->assertSame('MTR_API_KEY', $cfgCustom['api_key']);
        $this->assertSame('MTR_PRIV_KEY', $cfgCustom['private_key']);
    }

    public function test_bank_modes_prevent_unwanted_holding_fallback(): void
    {
        // 1. Mode disabled: kosong (tunai/loket saja)
        $this->partner->setSetting('bank_mode', 'disabled');
        $this->assertSame([], CustomerIsolationController::resolveOfficialBanks($this->partner));

        // 2. Mode custom tanpa rekening terisi: tetap kosong, tidak bocor ke rekening Holding
        $this->partner->setSetting('bank_mode', 'custom');
        $this->partner->setSetting('payment_banks', '[]');
        $this->assertSame([], CustomerIsolationController::resolveOfficialBanks($this->partner));

        // 3. Mode custom dengan rekening sendiri
        $this->partner->setSetting('payment_banks', json_encode([
            ['bank_name' => 'BRI', 'account_number' => '999888777', 'account_name' => 'CV MITRA'],
        ]));
        $customBanks = CustomerIsolationController::resolveOfficialBanks($this->partner);
        $this->assertCount(1, $customBanks);
        $this->assertSame('BRI', $customBanks[0]['bank_name']);

        // 4. Mode inherit_holding dengan rekening mitra kosong -> pakai Holding
        $this->partner->setSetting('bank_mode', 'inherit_holding');
        $this->partner->setSetting('payment_banks', '[]');
        $inheritBanks = CustomerIsolationController::resolveOfficialBanks($this->partner);
        $this->assertCount(1, $inheritBanks);
        $this->assertSame('BCA', $inheritBanks[0]['bank_name']);
    }

    public function test_company_module_middleware_blocks_disabled_partner_modules(): void
    {
        $partnerUser = User::create([
            'company_id' => $this->partner->id,
            'name' => 'Admin Mitra',
            'email' => 'mitra@example.com',
            'password' => bcrypt('secret123'),
            'role' => 'admin',
        ]);

        $middleware = new EnsureCompanyModule();
        $req = Request::create('/materials', 'GET');
        $req->setUserResolver(fn () => $partnerUser);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $middleware->handle($req, fn () => response('OK'), 'materials');
    }
}
