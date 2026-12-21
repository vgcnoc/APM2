<?php

namespace Tests\Feature;

use App\Http\Middleware\AffiliatePortalSession;
use App\Models\Area;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Role;
use App\Models\User;
use App\Services\MitraRoleDefaultsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class MitraRoleDefaultsTest extends TestCase
{
    private Company $holding;
    private Company $existingMitra;
    private User $superAdmin;
    private User $mitraAdmin;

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

        $this->withoutMiddleware([
            ValidateCsrfToken::class,
            AffiliatePortalSession::class,
        ]);

        $this->buildSchema();
    }

    private function buildSchema(): void
    {
        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('brand_name')->nullable();
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->text('address')->nullable();
            $t->json('allowed_modules')->nullable();
            $t->boolean('is_holding')->default(false);
            $t->string('status')->default('active');
            $t->integer('max_customers')->nullable();
            $t->string('mitra_type')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('company_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('password')->nullable();
            $t->string('role')->nullable();
            $t->string('job_position')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->json('accessible_areas')->nullable();
            $t->decimal('base_salary', 15, 2)->default(0);
            $t->string('bank_name')->nullable();
            $t->string('bank_account_number')->nullable();
            $t->string('bank_account_holder')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('is_on_duty')->default(false);
            $t->boolean('is_gps_enabled')->default(false);
            $t->string('last_location_name')->nullable();
            $t->string('last_location_accuracy')->nullable();
            $t->timestamps();
        });
        Schema::create('employees', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('area_id')->nullable();
            $t->json('allowed_attendance_areas')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('position')->nullable();
            $t->string('iak_number')->nullable();
            $t->date('join_date')->nullable();
            $t->string('employee_type')->nullable();
            $t->decimal('base_salary', 15, 2)->default(0);
            $t->string('payment_method')->nullable();
            $t->string('bank_name')->nullable();
            $t->string('bank_account_number')->nullable();
            $t->string('bank_account_holder')->nullable();
            $t->text('address')->nullable();
            $t->string('photo')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
        });
        Schema::create('areas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('positions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->string('name');
            $t->string('department')->nullable();
            $t->text('description')->nullable();
            $t->timestamps();
        });
        Schema::create('resellers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('active');
            $t->timestamps();
        });
        Schema::create('affiliate_profiles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('status')->default('active');
            $t->timestamps();
            $t->softDeletes();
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

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        MitraRoleDefaultsService::syncMissingPermissions();

        $this->holding = Company::create([
            'id' => 1,
            'name' => 'VIRUZS Holding',
            'code' => 'VRS',
            'is_holding' => true,
            'status' => 'active',
        ]);
        $this->existingMitra = Company::create([
            'id' => 2,
            'name' => 'Mitra Lama Belum Seed',
            'code' => 'MLM',
            'is_holding' => false,
            'allowed_modules' => ['customers', 'billing', 'tickets', 'attendance'],
            'status' => 'active',
        ]);

        // Template Holding untuk teknisi (termasuk 1 izin holdingOnly untuk menguji sanitasi otomatis Mitra)
        $holdingTeknisi = Role::create(['company_id' => 1, 'name' => 'teknisi', 'guard_name' => 'web']);
        $holdingTeknisi->syncPermissions([
            'menu_dashboard',
            'menu_customers_survey',
            'menu_customers_installed',
            'customers_installed_report',
            'menu_data_migration', // harus otomatis dibersihkan ketika disalin ke Mitra
        ]);

        $holdingAdminRole = Role::create(['company_id' => 1, 'name' => 'admin', 'guard_name' => 'web']);
        $holdingAdminRole->syncPermissions(Permission::pluck('name')->all());

        $this->superAdmin = User::create([
            'company_id' => 1,
            'name' => 'Super Admin Pusat',
            'email' => 'super@holding.test',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->superAdmin->assignRole($holdingAdminRole);

        $mitraAdminRole = Role::create(['company_id' => $this->existingMitra->id, 'name' => 'admin', 'guard_name' => 'web']);
        $mitraAdminRole->syncPermissions(
            Permission::whereNotIn('name', MitraRoleDefaultsService::HOLDING_ONLY_PERMISSIONS)->pluck('name')->all()
        );
        $this->mitraAdmin = User::create([
            'company_id' => $this->existingMitra->id,
            'name' => 'Admin Mitra Lama',
            'email' => 'admin@mitralama.test',
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->mitraAdmin->assignRole($mitraAdminRole);
    }

    public function test_creating_new_mitra_automatically_provisions_all_default_employee_roles(): void
    {
        $res = $this->actingAs($this->superAdmin)->post('/settings/companies', [
            'name' => 'PT Mitra Auto Role',
            'code' => 'MAR',
            'allowed_modules' => ['customers', 'billing', 'tickets', 'attendance', 'payroll'],
            'admin_name' => 'Admin MAR',
            'admin_email' => 'admin@mar.test',
            'admin_password' => 'secret123',
            'mitra_type' => 'mitra_reseller',
        ]);
        $res->assertRedirect();
        $res->assertSessionHasNoErrors();

        $mitra = Company::where('code', 'MAR')->firstOrFail();

        // Admin terpasang otomatis dan bebas izin holdingOnly
        $adminRole = Role::where('company_id', $mitra->id)->where('name', 'admin')->first();
        $this->assertNotNull($adminRole);
        $this->assertTrue($adminRole->hasPermissionTo('menu_customers_activation'));
        foreach (MitraRoleDefaultsService::HOLDING_ONLY_PERMISSIONS as $holdingPerm) {
            $this->assertFalse($adminRole->hasPermissionTo($holdingPerm));
        }

        // 5 divisi/jabatan standar & role default langsung terbuat untuk Mitra baru
        foreach (['Admin / CS', 'Collector', 'Teknisi', 'NOC', 'Finance'] as $corePos) {
            $this->assertTrue(
                Position::withoutGlobalScopes()->where('company_id', $mitra->id)->where('name', $corePos)->exists(),
                "Jabatan standar '{$corePos}' harus langsung terbuat untuk Mitra baru"
            );
        }
        // 7 role standar Mitra ('owner mitra' + 'admin' + 5 divisi) langsung terbuat, tanpa menyalin 20+ role Holding
        $mitraRoleNames = Role::where('company_id', $mitra->id)->pluck('name')->sort()->values()->all();
        $this->assertSame(['admin', 'admin cs', 'collector', 'finance', 'noc', 'owner mitra', 'teknisi'], $mitraRoleNames);
        $ownerMitraRole = Role::where('company_id', $mitra->id)->where('name', 'owner mitra')->firstOrFail();
        $this->assertTrue($ownerMitraRole->hasPermissionTo('menu_settings_roles'));
        $this->assertFalse($ownerMitraRole->hasPermissionTo('menu_data_masking'));
        foreach (['admin cs', 'collector', 'teknisi', 'noc', 'finance'] as $empRole) {
            $r = Role::where('company_id', $mitra->id)->where('name', $empRole)->first();
            $this->assertNotNull($r, "Role {$empRole} harus langsung terbuat untuk Mitra baru");
            $this->assertGreaterThan(0, $r->permissions()->count(), "Role {$empRole} harus sudah memiliki izin default");
        }

        // Pastikan NOC juga bisa absen & lihat slip gaji sendiri, dan Collector punya izin tagihan
        $mitraNoc = Role::where('company_id', $mitra->id)->where('name', 'noc')->firstOrFail();
        $this->assertTrue($mitraNoc->hasPermissionTo('menu_attendances'));
        $this->assertTrue($mitraNoc->hasPermissionTo('payroll_view_own'));

        $mitraCollector = Role::where('company_id', $mitra->id)->where('name', 'collector')->firstOrFail();
        $this->assertTrue($mitraCollector->hasPermissionTo('customer_billing_collect'));
        $this->assertTrue($mitraCollector->hasPermissionTo('customer_billing_promise'));
        $this->assertTrue($mitraCollector->hasPermissionTo('invoices_pay'));
        $this->assertFalse($mitraCollector->hasPermissionTo('invoices_delete'));

        // Role teknisi mitra menyalin Holding teknisi tetapi membuang menu_data_migration
        $mitraTeknisi = Role::where('company_id', $mitra->id)->where('name', 'teknisi')->firstOrFail();
        $this->assertTrue($mitraTeknisi->hasPermissionTo('menu_customers_survey'));
        $this->assertFalse($mitraTeknisi->hasPermissionTo('menu_data_migration'));
    }

    public function test_creating_employee_and_user_in_existing_mitra_populates_default_role_permissions(): void
    {
        // Sebelum karyawan dibuat, Mitra Lama belum punya role cs atau teknisi sama sekali
        $this->assertNull(Role::where('company_id', $this->existingMitra->id)->where('name', 'teknisi')->first());

        $empRes = $this->actingAs($this->mitraAdmin)
            ->withSession(['active_company_id' => $this->existingMitra->id])
            ->post('/employees', [
                'name' => 'Budi Teknisi',
                'position' => 'Teknisi',
                'email' => 'budi@mitralama.test',
                'phone' => '08123456700',
            ]);
        $empRes->assertRedirect();
        $empRes->assertSessionHasNoErrors();

        $budiUser = User::where('email', 'budi@mitralama.test')->firstOrFail();
        $this->assertTrue($budiUser->hasRole('teknisi'));
        $this->assertTrue($budiUser->hasPermissionTo('menu_customers_survey'));
        $this->assertFalse($budiUser->hasPermissionTo('menu_data_migration'));

        // Uji Position "Admin / CS" -> role 'admin cs' (bukan 'admin'!)
        $csRes = $this->actingAs($this->mitraAdmin)
            ->withSession(['active_company_id' => $this->existingMitra->id])
            ->post('/employees', [
                'name' => 'Rina Admin CS',
                'position' => 'Admin / CS',
                'email' => 'rina@mitralama.test',
                'phone' => '08123456701',
            ]);
        $csRes->assertRedirect();
        $csRes->assertSessionHasNoErrors();

        $rina = User::where('email', 'rina@mitralama.test')->firstOrFail();
        $this->assertTrue($rina->hasRole('admin cs'));
        $this->assertFalse($rina->hasRole('admin'));
        $this->assertTrue($rina->hasPermissionTo('customers_activation_activate'));

        // Uji Position "Collector" -> role 'collector' lengkap dengan hak terima setoran
        $colRes = $this->actingAs($this->mitraAdmin)
            ->withSession(['active_company_id' => $this->existingMitra->id])
            ->post('/employees', [
                'name' => 'Dedi Collector',
                'position' => 'Collector',
                'email' => 'dedi@mitralama.test',
                'phone' => '08123456702',
            ]);
        $colRes->assertRedirect();
        $colRes->assertSessionHasNoErrors();

        $dedi = User::where('email', 'dedi@mitralama.test')->firstOrFail();
        $this->assertTrue($dedi->hasRole('collector'));
        $this->assertTrue($dedi->hasPermissionTo('customer_billing_collect'));
        $this->assertTrue($dedi->hasPermissionTo('invoices_pay'));
        $this->assertFalse($dedi->hasPermissionTo('menu_users'));

        // Uji UserController::store() dengan role gabungan "hrd & finance" + sinkron otomatis phone & Employee
        $userRes = $this->actingAs($this->mitraAdmin)
            ->withSession(['active_company_id' => $this->existingMitra->id])
            ->post('/users', [
                'name' => 'Siti HR Finance',
                'email' => 'siti@mitralama.test',
                'phone' => '0812-8888-9999',
                'password' => 'secret123',
                'role' => 'hrd & finance',
                'is_active' => true,
            ]);
        $userRes->assertRedirect();
        $userRes->assertSessionHasNoErrors();

        $siti = User::where('email', 'siti@mitralama.test')->firstOrFail();
        $this->assertSame('081288889999', $siti->phone);
        $this->assertTrue(
            Employee::withoutGlobalScopes()
                ->where('company_id', $this->existingMitra->id)
                ->where('email', 'siti@mitralama.test')
                ->where('phone', '081288889999')
                ->exists(),
            'User staf yang dibuat dari Manajemen User harus otomatis tersinkron ke Data Karyawan beserta nomor WA'
        );
        $this->assertTrue($siti->hasRole('hrd & finance'));
        $this->assertTrue($siti->hasPermissionTo('menu_hr_employees'));
        $this->assertTrue($siti->hasPermissionTo('menu_financial_reports'));
        $this->assertFalse($siti->hasPermissionTo('menu_data_migration'));

        // Uji PositionController::store() ikut membuat role dengan izin default
        $posRes = $this->actingAs($this->mitraAdmin)
            ->withSession(['active_company_id' => $this->existingMitra->id])
            ->post('/positions', [
                'name' => 'Finance',
                'department' => 'Keuangan',
            ]);
        $posRes->assertRedirect();
        $posRes->assertSessionHasNoErrors();

        $finRole = Role::where('company_id', $this->existingMitra->id)->where('name', 'finance')->first();
        $this->assertNotNull($finRole);
        $this->assertTrue($finRole->hasPermissionTo('menu_financial_reports'));
        $this->assertTrue($finRole->hasPermissionTo('menu_invoices'));
    }

    public function test_role_index_seeds_missing_roles_without_overwriting_customized_roles(): void
    {
        // Admin Mitra mengustomisasi role 'cs' hanya punya 1 izin khusus dan terkunci customized_at
        $customCs = Role::create([
            'company_id' => $this->existingMitra->id,
            'name' => 'cs',
            'guard_name' => 'web',
            'permissions_customized_at' => now(),
        ]);
        $customCs->syncPermissions(['menu_dashboard']);

        // Admin Mitra diblokir 403 mengakses Role & Akses (khusus Super Admin Holding Pusat)
        $mitraRes = $this->actingAs($this->mitraAdmin)
            ->withSession(['active_company_id' => $this->existingMitra->id])
            ->get('/settings/roles');
        $mitraRes->assertStatus(403);

        // Super Admin Holding Pusat yang switch ke Mitra tetap bisa mengelola Role & Akses Mitra
        $res = $this->actingAs($this->superAdmin)
            ->withSession(['active_company_id' => $this->existingMitra->id])
            ->get('/settings/roles');
        $res->assertStatus(200);

        // Role lain tetap di-seed, sedangkan 'cs' yang dikustomisasi tidak tertimpa preset
        $this->assertNotNull(Role::where('company_id', $this->existingMitra->id)->where('name', 'noc')->first());
        $freshCs = $customCs->fresh('permissions');
        $this->assertSame(['menu_dashboard'], $freshCs->permissions->pluck('name')->all());
        // Uji PositionController::index() auto-seed 5 jabatan inti jika perusahaan masih kosong jabatan
        $this->actingAs($this->mitraAdmin)
            ->withSession(['active_company_id' => $this->existingMitra->id])
            ->get('/positions')
            ->assertStatus(200);
        foreach (['Admin / CS', 'Collector', 'Teknisi', 'NOC', 'Finance'] as $corePos) {
            $this->assertSame(
                1,
                Position::withoutGlobalScopes()->where('company_id', $this->existingMitra->id)->where('name', $corePos)->count(),
                "Position '{$corePos}' harus ada tepat 1 tanpa duplikat"
            );
        }
    }

    public function test_mitra_roles_and_permission_groups_automatically_align_with_operational_preset_changes(): void
    {
        // 1. Daftarkan Mitra dengan preset "Mitra RT/RW Net Simpel" (rtrw_manual)
        $res = $this->actingAs($this->superAdmin)->post('/settings/companies', [
            'name' => 'PT Mitra Simpel RTRW',
            'code' => 'RTRW',
            'allowed_modules' => ['customers', 'billing', 'vouchers', 'customer_portal', 'data_migration'],
            'features' => [
                'psb_survey_required' => false,
                'fee_booking_enabled' => false,
                'fee_survey_enabled' => false,
                'fee_installation_enabled' => false,
                'material_tracking_enabled' => false,
                'ftth_required' => false,
                'cbp_dismantle_enabled' => false,
                'network_data_enabled' => false,
                'radar_tikor_enabled' => false,
                'dashboard_finance_enabled' => true,
                'dashboard_vouchers_enabled' => true,
                'dashboard_tickets_enabled' => false,
                'dashboard_ftth_enabled' => false,
                'dashboard_attendance_enabled' => false,
                'affiliate_customer_booking_enabled' => false,
                'mitra_self_manage_features' => true,
            ],
            'admin_name' => 'Admin RTRW',
            'admin_email' => 'admin@rtrw.test',
            'admin_password' => 'secret123',
            'mitra_type' => 'mitra_reseller',
        ]);
        $res->assertRedirect();
        $res->assertSessionHasNoErrors();

        $mitra = Company::where('code', 'RTRW')->firstOrFail();

        // Admin Mitra tidak pernah memiliki izin Data Migration, Role & Akses, maupun Data Masking (khusus Super Admin Pusat / Owner Mitra)
        $adminRole = Role::where('company_id', $mitra->id)->where('name', 'admin')->firstOrFail();
        $this->assertFalse($adminRole->hasPermissionTo('menu_data_migration'));
        $this->assertFalse($adminRole->hasPermissionTo('menu_settings_roles'));
        $this->assertFalse($adminRole->hasPermissionTo('menu_data_masking'));
        $this->assertTrue($adminRole->hasPermissionTo('menu_users'));

        // Owner / Full Mitra memiliki izin penuh sesuai preset (termasuk Role & Akses + Data Migration), tetapi TIDAK Data Masking
        $ownerRole = Role::where('company_id', $mitra->id)->where('name', 'owner mitra')->firstOrFail();
        $this->assertTrue($ownerRole->hasPermissionTo('menu_data_migration'));
        $this->assertTrue($ownerRole->hasPermissionTo('menu_settings_roles'));
        $this->assertFalse($ownerRole->hasPermissionTo('menu_data_masking'));
        $this->assertFalse($ownerRole->hasPermissionTo('menu_materials'));

        // Verifikasi akses HTTP Owner Mitra vs Admin Mitra biasa pada 3 menu khusus
        $ownerUser = User::create([
            'company_id' => $mitra->id,
            'name' => 'Owner RTRW',
            'email' => 'owner@rtrw.test',
            'password' => bcrypt('secret123'),
            'role' => 'owner mitra',
            'is_active' => true,
        ]);
        $ownerUser->assignRole($ownerRole);
        $this->actingAs($ownerUser)->withSession(['active_company_id' => $mitra->id])->get('/settings/roles')->assertStatus(200);

        $companyCtrl = new \App\Http\Controllers\CompanyController();
        $resolveCtx = new \ReflectionMethod($companyCtrl, 'resolveManagementContext');
        $resolveCtx->setAccessible(true);
        $ownerCtx = $resolveCtx->invoke($companyCtrl, $ownerUser);
        $this->assertTrue($ownerCtx['allowed']);
        $this->assertFalse($ownerCtx['is_holding_super_admin']);
        $this->assertSame($mitra->id, $ownerCtx['company_id']);

        \Illuminate\Support\Facades\Auth::login($ownerUser);
        $migCtrl = app(\App\Http\Controllers\DataMigrationController::class);
        $ensureMig = new \ReflectionMethod($migCtrl, 'ensureHoldingAccess');
        $ensureMig->setAccessible(true);
        $ensureMig->invoke($migCtrl); // Tidak boleh throw 403 untuk Owner Mitra saat modul data_migration aktif
        $this->assertTrue($ownerUser->isOwnerMitra());

        // Role divisi otomatis bersih dari modul yang mati di rtrw_manual
        $nocRole = Role::where('company_id', $mitra->id)->where('name', 'noc')->firstOrFail();
        $this->assertFalse($nocRole->hasPermissionTo('menu_materials'));
        $this->assertFalse($nocRole->hasPermissionTo('menu_attendances'));
        $this->assertFalse($nocRole->hasPermissionTo('menu_payroll'));
        $this->assertFalse($nocRole->hasPermissionTo('menu_network_odp'));
        $this->assertFalse($nocRole->hasPermissionTo('menu_network_map'));
        $this->assertFalse($nocRole->hasPermissionTo('menu_cbp'));
        $this->assertFalse($nocRole->hasPermissionTo('menu_customers_survey'));
        // Alur Pasang Teknisi Sederhana tetap aktif di preset Mitra walaupun Survey dimatikan
        $this->assertTrue($nocRole->hasPermissionTo('menu_customers_installed'));
        $teknisiRole = Role::where('company_id', $mitra->id)->where('name', 'teknisi')->firstOrFail();
        $this->assertFalse($teknisiRole->hasPermissionTo('menu_customers_survey'));
        $this->assertTrue($teknisiRole->hasPermissionTo('menu_customers_installed'));
        $this->assertTrue($nocRole->hasPermissionTo('menu_customers_activation'));
        $this->assertTrue($nocRole->hasPermissionTo('menu_vouchers_free'));

        // Grup UI Role & Akses hanya menampilkan modul & fitur yang aktif pada preset
        $uiGroups = \App\Http\Controllers\RoleController::getPermissionRegistry(true, $mitra);
        $groupNames = array_column($uiGroups, 'group');
        $this->assertNotContains('Data Migration Center', $groupNames);
        $this->assertContains('Billing & Invoice Pelanggan', $groupNames);
        $this->assertContains('Sistem Voucher Hotspot', $groupNames);
        $this->assertNotContains('Privasi & Target Omset', $groupNames);
        $this->assertNotContains('Data Material & Stok', $groupNames);
        $this->assertNotContains('Presensi & Absensi Karyawan', $groupNames);
        $this->assertNotContains('Penggajian & Insentif (Payroll)', $groupNames);
        $this->assertNotContains('Pemasangan Baru (PSB) - 2. Survey', $groupNames);
        $this->assertNotContains('Cabut Perangkat (CBP)', $groupNames);
        $this->assertNotContains('Marketing Afiliasi & Komisi', $groupNames);

        // 2. Ubah preset Mitra menjadi "ISP + Data Jaringan & Radar Tikor" (network_radar_isp) via CompanyController::update
        $updRes = $this->actingAs($this->superAdmin)->put("/settings/companies/{$mitra->id}", [
            'name' => 'PT Mitra Simpel RTRW',
            'code' => 'RTRW',
            'status' => 'active',
            'allowed_modules' => ['customers', 'billing', 'tickets', 'vouchers', 'resellers', 'customer_portal', 'network_data', 'radar_tikor', 'dashboard_realtime', 'data_migration'],
            'features' => [
                'psb_survey_required' => false,
                'fee_booking_enabled' => false,
                'fee_survey_enabled' => false,
                'fee_installation_enabled' => false,
                'material_tracking_enabled' => false,
                'ftth_required' => false,
                'cbp_dismantle_enabled' => false,
                'network_data_enabled' => true,
                'radar_tikor_enabled' => true,
                'dashboard_finance_enabled' => true,
                'dashboard_vouchers_enabled' => true,
                'dashboard_tickets_enabled' => true,
                'dashboard_ftth_enabled' => true,
                'dashboard_attendance_enabled' => false,
                'affiliate_customer_booking_enabled' => false,
                'mitra_self_manage_features' => true,
            ],
            'mitra_type' => 'mitra_reseller',
        ]);
        $updRes->assertRedirect();
        $updRes->assertSessionHasNoErrors();

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        // Role NOC yang belum dikustomisasi otomatis bertambah izin Data Jaringan, Radar, Realtime & PGJ
        $nocAfterUpgrade = Role::where('company_id', $mitra->id)->where('name', 'noc')->firstOrFail();
        $this->assertTrue($nocAfterUpgrade->hasPermissionTo('menu_network_odp'));
        $this->assertTrue($nocAfterUpgrade->hasPermissionTo('menu_network_ont'));
        $this->assertTrue($nocAfterUpgrade->hasPermissionTo('menu_network_radar'));
        $this->assertTrue($nocAfterUpgrade->hasPermissionTo('menu_network_map'));
        $this->assertTrue($nocAfterUpgrade->hasPermissionTo('menu_network_topology'));
        $this->assertTrue($nocAfterUpgrade->hasPermissionTo('menu_dashboard_realtime'));
        $this->assertTrue($nocAfterUpgrade->hasPermissionTo('menu_pgj'));
        // Modul penuh rollout network & materials/attendance tetap tertutup
        $this->assertFalse($nocAfterUpgrade->hasPermissionTo('menu_rollout_progress'));
        $this->assertFalse($nocAfterUpgrade->hasPermissionTo('menu_infrastructure_work_orders'));
        $this->assertFalse($nocAfterUpgrade->hasPermissionTo('menu_materials'));
        $this->assertFalse($nocAfterUpgrade->hasPermissionTo('menu_attendances'));

        // 3. Tandai role 'collector' sebagai kustomisasi manual + beri izin pgj, lalu downgrade kembali ke rtrw_manual
        $collectorRole = Role::where('company_id', $mitra->id)->where('name', 'collector')->firstOrFail();
        $collectorRole->update(['permissions_customized_at' => now()]);
        $collectorRole->givePermissionTo(['menu_pgj']);

        $downgradeRes = $this->actingAs($this->superAdmin)->put("/settings/companies/{$mitra->id}", [
            'name' => 'PT Mitra Simpel RTRW',
            'code' => 'RTRW',
            'status' => 'active',
            'allowed_modules' => ['customers', 'billing', 'vouchers', 'customer_portal', 'data_migration'],
            'features' => [
                'psb_survey_required' => false,
                'cbp_dismantle_enabled' => false,
                'network_data_enabled' => false,
                'radar_tikor_enabled' => false,
                'dashboard_tickets_enabled' => false,
                'dashboard_ftth_enabled' => false,
                'dashboard_attendance_enabled' => false,
            ],
            'mitra_type' => 'mitra_reseller',
        ]);
        $downgradeRes->assertRedirect();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        $collectorAfterDowngrade = $collectorRole->fresh('permissions');
        // Izin billing tetap terjaga, sedangkan izin modul yang dimatikan (tickets/pgj) bersih
        $this->assertTrue($collectorAfterDowngrade->hasPermissionTo('customer_billing_collect'));
        $this->assertFalse($collectorAfterDowngrade->hasPermissionTo('menu_pgj'));
    }

    public function test_mitra_users_page_shows_compact_core_roles_and_prunes_unused_holding_clones(): void
    {
        // Simulasikan Mitra lama yang terlanjur ketempelan role Holding Pusat tanpa user & tanpa kustomisasi
        Role::create(['company_id' => $this->existingMitra->id, 'name' => 'marcom', 'guard_name' => 'web']);
        Role::create(['company_id' => $this->existingMitra->id, 'name' => 'maintenance-1', 'guard_name' => 'web']);
        // Role custom yang memang dibuat/dikustomisasi admin Mitra tetap aman dipertahankan
        Role::create([
            'company_id' => $this->existingMitra->id,
            'name' => 'kepala operasional',
            'guard_name' => 'web',
            'permissions_customized_at' => now(),
        ]);

        $res = $this->actingAs($this->mitraAdmin)
            ->withSession(['active_company_id' => $this->existingMitra->id])
            ->get('/users');
        $res->assertStatus(200);

        $props = $res->original->getData()['page']['props'] ?? [];
        $rolesProp = $props['roles'] ?? [];

        $this->assertSame(
            ['admin', 'admin cs', 'collector', 'finance', 'kepala operasional', 'noc', 'teknisi'],
            $rolesProp
        );
        $this->assertNull(Role::where('company_id', $this->existingMitra->id)->where('name', 'marcom')->first());
        $this->assertNull(Role::where('company_id', $this->existingMitra->id)->where('name', 'maintenance-1')->first());
        $this->assertNotNull(Role::where('company_id', $this->existingMitra->id)->where('name', 'kepala operasional')->first());
    }

    public function test_owner_mitra_account_is_locked_from_all_mitra_users_and_editable_only_by_holding_super_admin(): void
    {
        MitraRoleDefaultsService::seedAllDefaultRolesForCompany($this->existingMitra->id, false);
        $ownerRole = Role::where('company_id', $this->existingMitra->id)->where('name', 'owner mitra')->firstOrFail();

        $ownerUser = User::create([
            'company_id' => $this->existingMitra->id,
            'name' => 'Owner Mitra Locked',
            'email' => 'owner.locked@mitralama.test',
            'password' => bcrypt('secret123'),
            'role' => 'owner mitra',
            'is_active' => true,
        ]);
        $ownerUser->assignRole($ownerRole);

        // 1. Admin Mitra biasa tidak melihat akun Owner Mitra di daftar /users & diblokir 403 saat edit/toggle/toggle-duty/hapus
        $adminIndexRes = $this->actingAs($this->mitraAdmin)
            ->withSession(['active_company_id' => $this->existingMitra->id])
            ->get('/users');
        $adminIndexRes->assertStatus(200);
        $adminIndexProps = $adminIndexRes->original->getData()['page']['props'] ?? [];
        $this->assertNull(collect($adminIndexProps['users']['data'] ?? [])->firstWhere('id', $ownerUser->id));
        $this->assertSame(1, (int) ($adminIndexProps['stats']['total'] ?? -1));

        $this->actingAs($this->mitraAdmin)
            ->withSession(['active_company_id' => $this->existingMitra->id])
            ->post("/users/{$ownerUser->id}/update", [
                'name' => 'Diubah Admin',
                'email' => 'owner.locked@mitralama.test',
                'role' => 'admin',
                'is_active' => true,
            ])->assertStatus(403);
        $this->actingAs($this->mitraAdmin)
            ->withSession(['active_company_id' => $this->existingMitra->id])
            ->post("/users/{$ownerUser->id}/toggle")
            ->assertStatus(403);
        $this->actingAs($this->mitraAdmin)
            ->withSession(['active_company_id' => $this->existingMitra->id])
            ->post("/users/{$ownerUser->id}/toggle-duty")
            ->assertStatus(403);
        $this->actingAs($this->mitraAdmin)
            ->withSession(['active_company_id' => $this->existingMitra->id])
            ->post("/users/{$ownerUser->id}/delete")
            ->assertStatus(403);

        // 2. Owner Mitra sendiri juga tidak melihat akun Owner Mitra di daftar staf & terkunci tidak bisa edit/toggle/hapus maupun buat Owner Mitra baru
        $ownerIndexRes = $this->actingAs($ownerUser)
            ->withSession(['active_company_id' => $this->existingMitra->id])
            ->get('/users');
        $ownerIndexRes->assertStatus(200);
        $ownerIndexProps = $ownerIndexRes->original->getData()['page']['props'] ?? [];
        $this->assertFalse($ownerIndexProps['isHoldingSuperAdmin'] ?? true);
        $this->assertNotContains('owner mitra', $ownerIndexProps['roles'] ?? []);
        $this->assertNull(collect($ownerIndexProps['users']['data'] ?? [])->firstWhere('id', $ownerUser->id));

        $this->actingAs($ownerUser)
            ->withSession(['active_company_id' => $this->existingMitra->id])
            ->post("/users/{$ownerUser->id}/update", [
                'name' => 'Diubah Owner Sendiri',
                'email' => 'owner.locked@mitralama.test',
                'role' => 'owner mitra',
                'is_active' => true,
            ])->assertStatus(403);
        $this->actingAs($ownerUser)
            ->withSession(['active_company_id' => $this->existingMitra->id])
            ->post("/users/{$ownerUser->id}/toggle-duty")
            ->assertStatus(403);
        $this->actingAs($ownerUser)
            ->withSession(['active_company_id' => $this->existingMitra->id])
            ->post('/users', [
                'name' => 'Owner Kloningan',
                'email' => 'owner2@mitralama.test',
                'password' => 'secret123',
                'role' => 'owner mitra',
                'is_active' => true,
            ])->assertStatus(403);

        // 3. Owner Mitra tetap bisa mengelola staf biasa (misal edit Admin Mitra biasa)
        $this->actingAs($ownerUser)
            ->withSession(['active_company_id' => $this->existingMitra->id])
            ->post("/users/{$this->mitraAdmin->id}/update", [
                'name' => 'Admin Mitra Updated By Owner',
                'email' => $this->mitraAdmin->email,
                'role' => 'admin',
                'is_active' => true,
            ])->assertRedirect('/users');

        // 4. Super Admin Holding Pusat tetap bisa melihat can_manage=true dan mengedit akun Owner Mitra
        $superIndexRes = $this->actingAs($this->superAdmin)
            ->withSession(['active_company_id' => $this->existingMitra->id])
            ->get('/users');
        $superIndexRes->assertStatus(200);
        $superIndexProps = $superIndexRes->original->getData()['page']['props'] ?? [];
        $this->assertTrue($superIndexProps['isHoldingSuperAdmin'] ?? false);
        $this->assertContains('owner mitra', $superIndexProps['roles'] ?? []);
        $ownerRowForSuper = collect($superIndexProps['users']['data'] ?? [])->firstWhere('id', $ownerUser->id);
        $this->assertTrue((bool) ($ownerRowForSuper['can_manage'] ?? false));

        $this->actingAs($this->superAdmin)
            ->withSession(['active_company_id' => $this->existingMitra->id])
            ->post("/users/{$ownerUser->id}/update", [
                'name' => 'Owner Mitra Updated By Pusat',
                'email' => 'owner.locked@mitralama.test',
                'role' => 'owner mitra',
                'is_active' => true,
            ])->assertRedirect('/users');
        $this->assertSame('Owner Mitra Updated By Pusat', $ownerUser->fresh()->name);
    }
}
