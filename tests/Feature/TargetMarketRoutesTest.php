<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPermission;
use App\Http\Middleware\EnsureCompanyModule;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Tests\TestCase;

class TargetMarketRoutesTest extends TestCase
{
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

        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('domain')->nullable();
            $t->boolean('is_holding')->default(true);
            $t->boolean('is_active')->default(true);
            $t->json('enabled_modules')->nullable();
            $t->softDeletes();
            $t->timestamps();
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
            $t->decimal('price', 12, 2)->default(0);
            $t->integer('speed_mbps')->default(10);
            $t->timestamps();
        });

        Schema::create('target_market_programs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->string('title');
            $t->string('concept')->default('milestone_volume');
            $t->date('start_date')->nullable();
            $t->date('end_date')->nullable();
            $t->integer('period_month')->nullable();
            $t->integer('period_year')->nullable();
            $t->integer('target_quota')->default(15);
            $t->string('target_role')->nullable();
            $t->unsignedBigInteger('target_area_id')->nullable();
            $t->decimal('reward_flat', 12, 2)->default(0);
            $t->decimal('reward_bonus_target', 12, 2)->default(0);
            $t->json('rules')->nullable();
            $t->text('description')->nullable();
            $t->boolean('auto_disburse')->default(false);
            $t->boolean('is_active')->default(true);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });

        Schema::create('target_market_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->default(1);
            $t->unsignedBigInteger('program_id');
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('customer_id');
            $t->integer('period_month');
            $t->integer('period_year');
            $t->decimal('base_reward', 12, 2)->default(0);
            $t->decimal('tier_reward', 12, 2)->default(0);
            $t->decimal('area_reward', 12, 2)->default(0);
            $t->decimal('package_reward', 12, 2)->default(0);
            $t->decimal('target_achieved_reward', 12, 2)->default(0);
            $t->decimal('total_reward', 12, 2)->default(0);
            $t->string('status')->default('pending');
            $t->unsignedBigInteger('incentive_id')->nullable();
            $t->timestamps();
        });

        DB::table('companies')->insert(['id' => 1, 'name' => 'Pusat', 'is_holding' => true, 'is_active' => true]);
    }

    public function test_target_market_index_and_sidebar_routes_do_not_404(): void
    {
        $admin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin',
            'email' => 'admin@test.local',
            'password' => bcrypt('secret'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->withoutExceptionHandling()
            ->withoutMiddleware([
                EnsureCompanyModule::class,
                CheckPermission::class,
                HandleInertiaRequests::class,
                PermissionMiddleware::class,
            ])
            ->actingAs($admin)
            ->get('/bonus-target-market')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('TargetMarket/Index'));

        $router = app('router');
        $layout = file_get_contents(resource_path('js/Layouts/AppLayout.vue'));
        preg_match_all('/href:\s*[\'"]([^\'"]+)[\'"]/', $layout, $matches);
        foreach (array_unique($matches[1]) as $href) {
            if (str_starts_with($href, 'http') || str_contains($href, '$')) {
                continue;
            }
            $route = $router->getRoutes()->match(Request::create($href, 'GET'));
            $this->assertNotNull($route, "Sidebar link {$href} must resolve to a registered route.");
        }
    }
}
