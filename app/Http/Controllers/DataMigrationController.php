<?php

namespace App\Http\Controllers;

use App\Services\DataMigrationService;
use App\Services\InstantExternalMigrationService;
use App\Services\RadiusService;
use App\Models\Area;
use App\Models\Company;
use App\Models\InternetPackage;
use App\Models\Router;
use App\Models\User;
use App\Models\Olt;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Inertia\Inertia;
use Inertia\Response;

class DataMigrationController extends Controller
{
    protected DataMigrationService $migrationService;
    protected InstantExternalMigrationService $instantService;

    public function __construct(
        DataMigrationService $migrationService,
        InstantExternalMigrationService $instantService
    ) {
        $this->migrationService = $migrationService;
        $this->instantService = $instantService;
    }

    /**
     * Cek apakah user yang login adalah Super Admin Holding Pusat asli.
     */
    protected function isHoldingSuperAdmin(?User $user = null): bool
    {
        $user = $user ?: auth()->user();
        if (!$user) {
            return false;
        }
        $homeCompanyId = (int) ($user->company_id ?: 1);
        $homeCompany = Company::findSafe($homeCompanyId);
        $isHomeHolding = $homeCompanyId === 1 || ($homeCompany && $homeCompany->is_holding);
        $isSuperAdmin = method_exists($user, 'isSuperAdmin')
            ? $user->isSuperAdmin()
            : (in_array(strtolower($user->role ?? ''), ['super admin', 'superadmin', 'super-admin'], true)
                || ($isHomeHolding && ($user->role === 'admin' || $user->hasRole('admin'))));

        return $isHomeHolding && $isSuperAdmin;
    }

    /**
     * Memastikan akses Data Migration Center:
     * - Super Admin Holding (Pusat): akses penuh lintas perusahaan.
     * - Admin/Operator Mitra (non-holding): boleh mengakses HANYA untuk perusahaannya sendiri apabila modul `data_migration` diaktifkan.
     */
    protected function ensureHoldingAccess(): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(401);
        }

        if ($this->isHoldingSuperAdmin($user)) {
            return;
        }

        $company = $user->company_id ? Company::findSafe((int) $user->company_id) : null;
        if (!$company || $company->is_holding) {
            abort(403, 'Fitur Data Migration Center hanya dapat diakses oleh Admin berwenang.');
        }

        if (!$company->hasModule('data_migration')) {
            abort(403, "Akses modul 'data_migration' belum diaktifkan untuk perusahaan Anda.");
        }

        $isMitraManager = $user->role === 'admin'
            || (method_exists($user, 'isAdmin') && $user->isAdmin())
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin']))
            || $user->can('menu_data_migration')
            || $user->can('menu_settings_roles');

        if (!$isMitraManager) {
            abort(403, 'Anda tidak memiliki hak akses ke Data Migration Center.');
        }
    }

    /**
     * Resolve perusahaan tujuan migrasi:
     * - Super Admin Holding: boleh memilih company mana pun (query/input > active switcher > Holding).
     * - Admin Mitra: dikunci ketat ke company_id miliknya sendiri (anti-cross-tenant).
     */
    protected function resolveTargetCompanyId(Request $request): int
    {
        $user = auth()->user();
        if (!$this->isHoldingSuperAdmin($user)) {
            return (int) ($user?->company_id ?: 1);
        }

        $explicit = $request->input('target_company_id') ?? $request->query('company_id');
        if ($explicit && is_numeric($explicit) && (int) $explicit > 0) {
            $exists = Company::where('id', (int) $explicit)->exists();
            if ($exists) {
                return (int) $explicit;
            }
        }

        $switchId = session('active_company_id');
        if ($switchId && $switchId !== 'all' && is_numeric($switchId) && (int) $switchId > 0) {
            return (int) $switchId;
        }

        return 1;
    }

    /**
     * Cek konsisten apakah user merupakan admin holding/mitra atau memiliki permission spesifik migrasi
     */
    protected function hasMigrationPermission(string $permission): bool
    {
        $user = auth()->user();
        if (!$user) {
            return false;
        }
        if ($this->isHoldingSuperAdmin($user)) {
            return true;
        }

        return $user->role === 'admin'
            || (method_exists($user, 'isAdmin') && $user->isAdmin())
            || $user->hasRole('admin')
            || $user->can($permission)
            || $user->can('menu_data_migration');
    }

    /**
     * Tampilan Antarmuka Data Migration Center
     */
    public function index(Request $request): Response
    {
        $this->ensureHoldingAccess();

        if (!$this->hasMigrationPermission('menu_data_migration')) {
            abort(403, 'Anda tidak memiliki hak akses ke Data Migration Center.');
        }

        $isHoldingSuperAdmin = $this->isHoldingSuperAdmin();
        $targetCompanyId = $this->resolveTargetCompanyId($request);
        $targetCompany = Company::findSafe($targetCompanyId);
        $presetProfile = DataMigrationService::resolvePresetProfile($targetCompany);
        $categories = DataMigrationService::getCategoryDefinitionsForProfile($presetProfile);
        $companiesQuery = Company::where('status', 'active')->orderBy('id', 'asc');
        if (!$isHoldingSuperAdmin) {
            $companiesQuery->where('id', $targetCompanyId);
        }
        $companies = $companiesQuery->get(['id', 'name', 'code', 'brand_name', 'is_holding']);

        $scopedData = Company::scoped($targetCompanyId, function () use ($presetProfile) {
            $logs = AuditLog::with('user:id,name')
                ->where(function ($q) {
                    $q->where('action', 'like', 'Data Migration%')
                      ->orWhere('action', 'like', 'Instant %Migration%');
                })
                ->latest()
                ->limit(20)
                ->get();

            $references = [
                'areas' => Area::select('id', 'name')->orderBy('name')->get(),
                'packages' => InternetPackage::select('id', 'name', 'price', 'rate_limit')->where('is_active', true)->orderBy('name')->get(),
                'sales' => User::forCurrentCompany()->select('id', 'name', 'email', 'role', 'phone')
                    ->where('is_active', true)
                    ->whereNotIn('role', ['customer'])
                    ->with(['employee:id,email,phone,name,position'])
                    ->orderBy('name')
                    ->get()
                    ->map(function ($u) {
                        $pos = $u->job_position;
                        $u->display_name = "{$u->name} ({$pos})";
                        return $u;
                    }),
                'technicians' => User::forCurrentCompany()->forAssignment()->select('id', 'name', 'email', 'role')->whereIn('role', ['admin', 'teknisi', 'teknisi-2', 'noc', 'maintenance'])->orderBy('name')->get(),
                'olts' => $presetProfile['network'] ? Olt::select('id', 'name', 'ip_address')->orderBy('name')->get() : collect(),
                'odcs' => $presetProfile['network'] ? Odc::select('id', 'name', 'olt_id', 'pon_port', 'splitter_ratio')->orderBy('name')->get() : collect(),
                'odps' => $presetProfile['network'] ? Odp::select('id', 'name', 'odc_id', 'area_id', 'total_ports', 'used_ports')->orderBy('name')->get() : collect(),
                'routers' => Router::with('nas:id,nasname,vpn_ip')->get(['id', 'name', 'nas_id', 'api_port']),
                'employees_count' => \App\Models\Employee::count(),
            ];

            return [$logs, $references];
        });

        [$logs, $references] = $scopedData;

        return Inertia::render('Settings/DataMigration/Index', [
            'categories' => $categories,
            'preset_profile' => $presetProfile,
            'references' => $references,
            'logs' => $logs,
            'companies' => $companies,
            'target_company_id' => $targetCompanyId,
            'is_holding_super_admin' => $isHoldingSuperAdmin,
        ]);
    }

    /**
     * Unduh Template CSV Resmi Ber-BOM UTF-8 (otomatis menyesuaikan Preset Profil Operasional target)
     */
    public function downloadTemplate(Request $request, string $category): StreamedResponse
    {
        $this->ensureHoldingAccess();

        if (!$this->hasMigrationPermission('data_migration_template_download')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengunduh template.');
        }

        $targetCompanyId = $this->resolveTargetCompanyId($request);
        $presetProfile = DataMigrationService::resolvePresetProfile(Company::findSafe($targetCompanyId));
        if ($denial = DataMigrationService::categoryDenialMessage($presetProfile, $category)) {
            abort(403, $denial);
        }

        $csvContent = Company::scoped($targetCompanyId, fn () => $this->migrationService->generateTemplateCsv($category));
        $fileName = "template_migrasi_{$category}_" . date('Ymd') . ".csv";

        return response()->streamDownload(function () use ($csvContent) {
            echo $csvContent;
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    /**
     * Jalankan Validasi & Dry-Run
     */
    public function dryRun(Request $request): JsonResponse
    {
        $this->ensureHoldingAccess();

        if (!$this->hasMigrationPermission('data_migration_dry_run')) {
            return response()->json(['error' => 'Akses ditolak.'], 403);
        }

        @set_time_limit(600);
        @ini_set('max_execution_time', '600');
        @ini_set('memory_limit', '512M');

        $request->validate([
            'category' => 'required|string',
            'target_company_id' => 'nullable|integer|exists:companies,id',
            'rows' => 'nullable|array',
            'file' => 'nullable|file|mimes:csv,txt|max:15360', // max 15MB
            'options' => 'nullable|array',
        ]);

        $category = $request->input('category');
        $targetCompanyId = $this->resolveTargetCompanyId($request);
        $presetProfile = DataMigrationService::resolvePresetProfile(Company::findSafe($targetCompanyId));
        if ($denial = DataMigrationService::categoryDenialMessage($presetProfile, $category)) {
            return response()->json(['success' => false, 'message' => $denial], 403);
        }
        $rows = $request->input('rows', []);
        $options = $request->input('options', []);

        // If file was uploaded directly via multipart form
        if ($request->hasFile('file')) {
            $content = file_get_contents($request->file('file')->getRealPath());
            $rows = $this->migrationService->parseCsv($content);
        }

        if (empty($rows)) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada baris data yang ditemukan untuk diproses.',
            ], 422);
        }

        $result = Company::scoped($targetCompanyId, fn () => $this->migrationService->dryRun($category, $rows, $options));

        return response()->json([
            'success' => true,
            'category' => $category,
            'target_company_id' => $targetCompanyId,
            'summary' => $result['summary'],
            'rows' => $result['rows'],
        ]);
    }

    /**
     * Eksekusi Impor Massal dengan Database Transaction
     */
    public function execute(Request $request): JsonResponse
    {
        $this->ensureHoldingAccess();

        if (!$this->hasMigrationPermission('data_migration_execute')) {
            return response()->json(['error' => 'Akses ditolak untuk eksekusi impor.'], 403);
        }

        @set_time_limit(600);
        @ini_set('max_execution_time', '600');
        @ini_set('memory_limit', '512M');

        $request->validate([
            'category' => 'required|string',
            'target_company_id' => 'nullable|integer|exists:companies,id',
            'rows' => 'required|array',
            'options' => 'nullable|array',
        ]);

        $category = $request->input('category');
        $targetCompanyId = $this->resolveTargetCompanyId($request);
        $presetProfile = DataMigrationService::resolvePresetProfile(Company::findSafe($targetCompanyId));
        if ($denial = DataMigrationService::categoryDenialMessage($presetProfile, $category)) {
            return response()->json(['success' => false, 'message' => $denial], 403);
        }
        $rows = $request->input('rows');
        $options = $request->input('options', []);

        $result = Company::scoped($targetCompanyId, fn () => $this->migrationService->execute($category, $rows, $options));

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * 1-Klik Scan MikroTik (PPPoE Secrets / Hotspot Users)
     */
    public function scanMikrotik(Request $request): JsonResponse
    {
        $this->ensureHoldingAccess();
        if (!$this->hasMigrationPermission('data_migration_dry_run')) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $validated = $request->validate([
            'target_company_id' => 'nullable|integer|exists:companies,id',
            'mode' => 'required|in:pppoe,hotspot',
            'router_id' => 'nullable|integer|exists:routers,id',
            'host' => 'nullable|string|max:120',
            'port' => 'nullable|integer|min:1|max:65535',
            'username' => 'nullable|string|max:100',
            'password' => 'nullable|string|max:150',
        ]);

        $targetCompanyId = $this->resolveTargetCompanyId($request);
        $presetProfile = DataMigrationService::resolvePresetProfile(Company::findSafe($targetCompanyId));
        if ($validated['mode'] === 'hotspot' && !$presetProfile['vouchers']) {
            return response()->json([
                'success' => false,
                'message' => "Mode Hotspot Users tidak tersedia untuk {$presetProfile['company_name']} (Preset {$presetProfile['label']} tanpa modul Voucher Hotspot).",
            ], 403);
        }
        if ($validated['mode'] === 'pppoe' && !$presetProfile['customers']) {
            return response()->json([
                'success' => false,
                'message' => "Mode PPPoE Secrets tidak tersedia untuk {$presetProfile['company_name']} (modul Pelanggan belum diaktifkan).",
            ], 403);
        }

        try {
            $result = $this->instantService->scanMikrotik($targetCompanyId, $validated, $validated['mode']);
            return response()->json(['success' => true, 'data' => $result]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * 1-Klik Impor Hasil Scan MikroTik ke Perusahaan Mitra Tujuan
     */
    public function importMikrotik(Request $request): JsonResponse
    {
        $this->ensureHoldingAccess();
        if (!$this->hasMigrationPermission('data_migration_execute')) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        @set_time_limit(600);
        $validated = $request->validate([
            'target_company_id' => 'nullable|integer|exists:companies,id',
            'mode' => 'required|in:pppoe,hotspot',
            'profiles' => 'required|array',
            'rows' => 'required|array',
            'options' => 'nullable|array',
        ]);

        $targetCompanyId = $this->resolveTargetCompanyId($request);
        $presetProfile = DataMigrationService::resolvePresetProfile(Company::findSafe($targetCompanyId));
        if ($validated['mode'] === 'hotspot' && !$presetProfile['vouchers']) {
            return response()->json([
                'success' => false,
                'message' => "Impor Hotspot Users ditolak: {$presetProfile['company_name']} (Preset {$presetProfile['label']}) tidak mengaktifkan modul Voucher Hotspot.",
            ], 403);
        }
        if ($validated['mode'] === 'pppoe' && !$presetProfile['customers']) {
            return response()->json([
                'success' => false,
                'message' => "Impor PPPoE Secrets ditolak: {$presetProfile['company_name']} tidak mengaktifkan modul Pelanggan.",
            ], 403);
        }

        $result = $this->instantService->importMikrotik(
            $targetCompanyId,
            $validated['mode'],
            $validated['profiles'],
            $validated['rows'],
            $validated['options'] ?? []
        );

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }

    /**
     * Parse FreeRADIUS dari SQL Dump atau Koneksi MySQL Read-Only Billing Sebelah
     */
    public function parseFreeRadius(Request $request): JsonResponse
    {
        $this->ensureHoldingAccess();
        if (!$this->hasMigrationPermission('data_migration_dry_run')) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $request->validate([
            'target_company_id' => 'nullable|integer|exists:companies,id',
            'source' => 'required|in:sql,mysql',
            'sql_file' => 'nullable|file|max:20480',
            'sql_content' => 'nullable|string',
            'db_host' => 'nullable|string|max:120',
            'db_port' => 'nullable|integer|min:1|max:65535',
            'db_name' => 'nullable|string|max:120',
            'db_user' => 'nullable|string|max:120',
            'db_pass' => 'nullable|string|max:200',
        ]);

        $targetCompanyId = $this->resolveTargetCompanyId($request);
        $presetProfile = DataMigrationService::resolvePresetProfile(Company::findSafe($targetCompanyId));
        if (!$presetProfile['customers']) {
            return response()->json([
                'success' => false,
                'message' => "Migrasi FreeRADIUS ditolak: {$presetProfile['company_name']} tidak mengaktifkan modul Pelanggan.",
            ], 403);
        }

        try {
            if ($request->input('source') === 'sql') {
                $sql = $request->hasFile('sql_file')
                    ? file_get_contents($request->file('sql_file')->getRealPath())
                    : (string) $request->input('sql_content', '');

                if (trim($sql) === '') {
                    return response()->json(['success' => false, 'message' => 'Berkas SQL atau isi SQL dump belum diberikan.'], 422);
                }

                $result = $this->instantService->parseFreeRadiusSql($targetCompanyId, $sql);
            } else {
                $result = $this->instantService->parseFreeRadiusMysql($targetCompanyId, $request->only(['db_host', 'db_port', 'db_name', 'db_user', 'db_pass']));
            }

            return response()->json(['success' => true, 'data' => $result]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Impor Hasil Scan FreeRADIUS ke Perusahaan Mitra Tujuan
     */
    public function importFreeRadius(Request $request): JsonResponse
    {
        $this->ensureHoldingAccess();
        if (!$this->hasMigrationPermission('data_migration_execute')) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        @set_time_limit(600);
        $validated = $request->validate([
            'target_company_id' => 'nullable|integer|exists:companies,id',
            'groups' => 'required|array',
            'rows' => 'required|array',
            'options' => 'nullable|array',
        ]);

        $targetCompanyId = $this->resolveTargetCompanyId($request);
        $presetProfile = DataMigrationService::resolvePresetProfile(Company::findSafe($targetCompanyId));
        if (!$presetProfile['customers']) {
            return response()->json([
                'success' => false,
                'message' => "Impor FreeRADIUS ditolak: {$presetProfile['company_name']} tidak mengaktifkan modul Pelanggan.",
            ], 403);
        }

        $result = $this->instantService->importFreeRadius(
            $targetCompanyId,
            $validated['groups'],
            $validated['rows'],
            $validated['options'] ?? []
        );

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }

    /**
     * 1-Klik Sync seluruh akun & paket perusahaan target ke tabel VizBillRadius saat siap cutover
     */
    public function syncRadius(Request $request, RadiusService $radius): JsonResponse
    {
        $this->ensureHoldingAccess();
        if (!$this->hasMigrationPermission('data_migration_execute')) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        @set_time_limit(600);
        $targetCompanyId = $this->resolveTargetCompanyId($request);
        $result = $radius->syncAllForCutover($targetCompanyId);

        return response()->json($result, ($result['success'] ?? false) ? 200 : 422);
    }

    /**
     * Unduh Laporan Kesalahan / Log Baris Gagal
     */
    public function downloadErrorReport(Request $request): StreamedResponse
    {
        $this->ensureHoldingAccess();

        if (!$this->hasMigrationPermission('data_migration_dry_run')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengunduh laporan error.');
        }

        $rows = $request->input('errors', []);
        $category = $request->input('category', 'data');
        $fileName = "laporan_error_migrasi_{$category}_" . date('YmdHis') . ".csv";

        return response()->streamDownload(function () use ($rows) {
            $output = fopen('php://output', 'w');
            fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // BOM

            fputcsv($output, ['Nomor Baris', 'Status', 'Daftar Kesalahan', 'Peringatan', 'Data Mentah']);

            foreach ($rows as $item) {
                fputcsv($output, [
                    $item['row_index'] ?? '-',
                    $item['status'] ?? 'error',
                    implode(' | ', $item['errors'] ?? []),
                    implode(' | ', $item['warnings'] ?? []),
                    json_encode($item['raw'] ?? [], JSON_UNESCAPED_UNICODE),
                ]);
            }

            fclose($output);
        }, $fileName, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
