<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeMutation;
use App\Models\Payroll;
use App\Models\Position;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkSchedule;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Spatie\Permission\PermissionRegistrar;

class EmployeeMutationController extends Controller
{
    /**
     * Validasi akses: Hanya untuk akun yang memiliki permission Surat Mutasi (hrd & finance / admin).
     */
    private function authorizeAccess(array $permissions = ['menu_hr_mutations']): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(403, 'Silakan login terlebih dahulu.');
        }

        if ($user->hasRole('admin') || $user->isSuperAdmin()) {
            return;
        }

        foreach ($permissions as $perm) {
            if ($user->can($perm)) {
                return;
            }
        }

        abort(403, 'Akses ditolak. Modul Surat Mutasi, Pemindahan Area, Jadwal Kerja, Manajemen User & Perubahan Gaji hanya diizinkan untuk akun HRD & Finance.');
    }

    /**
     * Halaman Utama Daftar & Manajemen Surat Mutasi Pegawai
     */
    public function index(Request $request)
    {
        $this->authorizeAccess(['menu_hr_mutations', 'hr_mutations_create', 'hr_mutations_print']);

        $query = EmployeeMutation::query()
            ->with([
                'employee:id,name,iak_number,position,employee_type,email,phone,photo,area_id,allowed_attendance_areas,shift_id,base_salary,join_date,status',
                'employee.area:id,name',
                'employee.shift:id,name,start_time,end_time',
                'user:id,name,email,role,area_id,accessible_areas,is_active',
                'oldArea:id,name',
                'newArea:id,name',
                'oldShift:id,name,start_time,end_time',
                'newShift:id,name,start_time,end_time',
                'approver:id,name,role',
            ]);

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('mutation_number', 'like', "%{$search}%")
                  ->orWhere('reason', 'like', "%{$search}%")
                  ->orWhere('old_area_name', 'like', "%{$search}%")
                  ->orWhere('new_area_name', 'like', "%{$search}%")
                  ->orWhere('old_position', 'like', "%{$search}%")
                  ->orWhere('new_position', 'like', "%{$search}%")
                  ->orWhere('old_user_role', 'like', "%{$search}%")
                  ->orWhere('new_user_role', 'like', "%{$search}%")
                  ->orWhere('old_shift_name', 'like', "%{$search}%")
                  ->orWhere('new_shift_name', 'like', "%{$search}%")
                  ->orWhere('work_schedule_label', 'like', "%{$search}%")
                  ->orWhereHas('employee', function ($eq) use ($search) {
                      $eq->where('name', 'like', "%{$search}%")
                         ->orWhere('iak_number', 'like', "%{$search}%")
                         ->orWhere('email', 'like', "%{$search}%")
                         ->orWhere('phone', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('mutation_type')) {
            $query->where('mutation_type', $request->mutation_type);
        }

        if ($request->filled('area_id')) {
            $areaId = (int) $request->area_id;
            $query->where(function ($q) use ($areaId) {
                $q->where('old_area_id', $areaId)->orWhere('new_area_id', $areaId);
            });
        }

        if ($request->filled('employee_id')) {
            $query->where('employee_id', (int) $request->employee_id);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('effective_date', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('effective_date', '<=', $request->date_to);
        }

        $statusFilter = $request->input('status', 'all');
        if ($statusFilter && $statusFilter !== 'all') {
            $query->where('status', $statusFilter);
        }

        if ($request->filled('month')) {
            $query->whereMonth('effective_date', (int) $request->month);
        }

        if ($request->filled('year')) {
            $query->whereYear('effective_date', (int) $request->year);
        }

        $mutations = $query->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $areaMap = Area::pluck('name', 'id')->toArray();

        $mutations->getCollection()->transform(function (EmployeeMutation $m) use ($areaMap) {
            $oldAllowedIds = is_array($m->old_allowed_areas) ? array_map('intval', $m->old_allowed_areas) : [];
            $newAllowedIds = is_array($m->new_allowed_areas) ? array_map('intval', $m->new_allowed_areas) : [];

            $m->old_allowed_areas_names = !empty($oldAllowedIds)
                ? array_values(array_filter(array_map(fn($id) => $areaMap[$id] ?? null, $oldAllowedIds)))
                : [];
            $m->new_allowed_areas_names = !empty($newAllowedIds)
                ? array_values(array_filter(array_map(fn($id) => $areaMap[$id] ?? null, $newAllowedIds)))
                : [];

            return $m;
        });

        // Statistik KPI Ringkasan SK Mutasi
        $appliedQuery = EmployeeMutation::where('status', 'applied');
        $totalMutations = (clone $appliedQuery)->count();
        $areaMutations = (clone $appliedQuery)->whereRaw('COALESCE(old_area_id, 0) != COALESCE(new_area_id, 0)')->count();
        $salaryMutations = (clone $appliedQuery)->whereRaw('ROUND(COALESCE(old_base_salary, 0)) != ROUND(COALESCE(new_base_salary, 0))')->count();
        $positionMutations = (clone $appliedQuery)->where(function ($q) {
            $q->whereRaw('LOWER(TRIM(COALESCE(old_position, ""))) != LOWER(TRIM(COALESCE(new_position, "")))')
              ->orWhereRaw('LOWER(TRIM(COALESCE(old_user_role, ""))) != LOWER(TRIM(COALESCE(new_user_role, "")))');
        })->count();
        $scheduleMutations = (clone $appliedQuery)->where(function ($q) {
            $q->whereRaw('COALESCE(old_shift_id, 0) != COALESCE(new_shift_id, 0)')
              ->orWhereNotNull('work_schedule_label');
        })->count();
        $totalSalaryDelta = (float) (clone $appliedQuery)->sum('salary_diff');

        // Master Shifts Aktif
        $shifts = Shift::where('is_active', true)->orderBy('start_time')->get();
        if ($shifts->isEmpty()) {
            $shifts = Shift::withoutGlobalScopes()->where('is_active', true)->orderBy('start_time')->get();
        }
        $defaultShift = $shifts->first();
        $shiftsById = Shift::withoutGlobalScopes()->get()->keyBy('id');

        // Ambil jadwal kerja aktif (non-mutasi masa depan) bulan berjalan untuk mendeteksi shift & pola jadwal lama secara akurat
        $nowJkt = Carbon::now('Asia/Jakarta');
        $monthStartStr = $nowJkt->copy()->startOfMonth()->format('Y-m-d');
        $monthEndStr = $nowJkt->copy()->endOfMonth()->format('Y-m-d');
        $activeWorkSchedulesByEmp = WorkSchedule::withoutGlobalScopes()
            ->whereBetween('date', [$monthStartStr, $monthEndStr])
            ->where(function ($q) {
                $q->whereNull('notes')
                  ->orWhere('notes', 'not like', 'SK Mutasi %');
            })
            ->get()
            ->groupBy('employee_id');

        // Daftar seluruh user perusahaan untuk pencocokan cepat dengan Employee
        $companyUsers = User::forCurrentCompany()
            ->with('roles:id,name')
            ->select('id', 'name', 'email', 'phone', 'area_id', 'accessible_areas', 'base_salary', 'role', 'is_active')
            ->get();

        $usersByEmail = $companyUsers->filter(fn($u) => !empty($u->email))
            ->keyBy(fn($u) => mb_strtolower(trim((string) $u->email)));
        $usersByName = $companyUsers->filter(fn($u) => !empty($u->name))
            ->keyBy(fn($u) => mb_strtolower(trim((string) $u->name)));

        $employees = Employee::activeOnly()
            ->with(['area:id,name', 'shift:id,name,start_time,end_time'])
            ->orderBy('name')
            ->get()
            ->map(function (Employee $emp) use ($usersByEmail, $usersByName, $defaultShift, $shiftsById, $activeWorkSchedulesByEmp) {
                $emailKey = mb_strtolower(trim((string) $emp->email));
                $nameKey = mb_strtolower(trim((string) $emp->name));
                $linkedUser = ($emailKey && isset($usersByEmail[$emailKey]))
                    ? $usersByEmail[$emailKey]
                    : (($nameKey && isset($usersByName[$nameKey])) ? $usersByName[$nameKey] : null);

                $currentSalary = (float) $emp->base_salary;
                if ($currentSalary <= 0 && $linkedUser && (float) $linkedUser->base_salary > 0) {
                    $currentSalary = (float) $linkedUser->base_salary;
                }

                $currentUserRole = $linkedUser
                    ? ($linkedUser->roles->first()?->name ?: $linkedUser->role)
                    : EmployeeController::mapPositionToRole($emp->position);

                $prevSchedState = $this->detectEmployeeScheduleStateFromCollection(
                    $emp,
                    $activeWorkSchedulesByEmp->get($emp->id),
                    $shiftsById,
                    $defaultShift
                );

                return [
                    'id' => $emp->id,
                    'user_id' => $linkedUser?->id,
                    'has_user_account' => (bool) $linkedUser,
                    'user_email' => $linkedUser?->email ?: $emp->email,
                    'user_role' => strtolower(trim((string) $currentUserRole)),
                    'user_is_active' => $linkedUser ? (bool) $linkedUser->is_active : true,
                    'name' => $emp->name,
                    'iak_number' => $emp->iak_number,
                    'position' => $emp->position,
                    'employee_type' => $emp->employee_type ?: 'Tetap',
                    'email' => $emp->email,
                    'phone' => $emp->phone,
                    'photo' => $emp->photo,
                    'area_id' => $emp->area_id,
                    'area_name' => $emp->area?->name ?: 'Belum Ditempatkan',
                    'allowed_attendance_areas' => $emp->getAllowedAttendanceAreaIds(),
                    'allowed_attendance_areas_text' => $emp->allowed_attendance_areas_text,
                    'shift_id' => $prevSchedState['shift_id'],
                    'shift_name' => $prevSchedState['shift_label'],
                    'work_schedule_pattern' => $prevSchedState['pattern'],
                    'work_days' => $prevSchedState['work_days'],
                    'off_days' => $prevSchedState['off_days'],
                    'base_salary' => $currentSalary,
                    'join_date' => $emp->join_date ? $emp->join_date->format('Y-m-d') : null,
                    'lama_bekerja' => $emp->lama_bekerja,
                ];
            });

        $areas = Area::orderBy('name')->get(['id', 'name']);

        // Kumpulkan daftar Posisi / Jabatan lengkap dari Master Position + Posisi Karyawan Aktif + Preset Standar Operasional
        $masterPositions = Position::orderBy('name')->get(['id', 'name', 'department']);
        if ($masterPositions->isEmpty()) {
            $masterPositions = Position::withoutGlobalScopes()->orderBy('name')->get(['id', 'name', 'department']);
        }
        $employeePositions = Employee::whereNotNull('position')
            ->where('position', '!=', '')
            ->distinct()
            ->pluck('position')
            ->toArray();
        $presetPositions = [
            'Kepala Teknisi', 'Teknisi', 'Teknisi-2', 'Teknisi Tim Serbu',
            'Maintenance', 'Maintenance-1', 'Infrastruktur', 'NOC', 'Dispatcher',
            'CS', 'Admin CS', 'Customer Care', 'Staff Administrasi',
            'Sales', 'Kolektor', 'Kolektor & Sales',
            'Gudang', 'Kepala Gudang', 'Staff Gudang', 'Logistik',
            'Marketing', 'HRD & Finance', 'HRD', 'Finance', 'Manager', 'Manajer Operasional',
        ];

        $positionMap = [];
        foreach ($masterPositions as $mp) {
            $cleanName = trim((string) $mp->name);
            $key = mb_strtolower($cleanName);
            if ($cleanName !== '' && !in_array($key, ['toko', 'demo', 'customer', 'reseller'], true)) {
                $positionMap[$key] = [
                    'id' => $mp->id,
                    'name' => $cleanName,
                    'department' => $mp->department ?: null,
                ];
            }
        }
        foreach (array_merge($employeePositions, $presetPositions) as $pName) {
            $cleanName = trim((string) $pName);
            $key = mb_strtolower($cleanName);
            if ($cleanName !== '' && !isset($positionMap[$key]) && !in_array($key, ['toko', 'demo', 'customer', 'reseller'], true)) {
                $positionMap[$key] = [
                    'id' => $cleanName,
                    'name' => $cleanName,
                    'department' => null,
                ];
            }
        }
        $positions = collect(array_values($positionMap))->sortBy(fn($p) => mb_strtolower($p['name']))->values();

        // Daftar Role Manajemen User yang tersedia di perusahaan
        $spatieRoles = Role::forCurrentCompany()->orderBy('name')->pluck('name')->toArray();
        $presetRoles = [
            'admin', 'hrd & finance', 'hrd', 'finance', 'manager', 'manajer operasional',
            'noc', 'kepala teknisi', 'teknisi', 'teknisi-2', 'teknisi tim serbu',
            'maintenance', 'maintenance-1', 'infrastruktur', 'dispatcher',
            'cs', 'admin cs', 'staff administrasi', 'sales', 'kolektor', 'kolektor & sales',
            'marketing', 'gudang', 'kepala gudang', 'staff gudang', 'logistik',
        ];
        $allRoles = array_values(array_unique(array_filter(
            array_map(fn($r) => strtolower(trim((string) $r)), array_merge($spatieRoles, $presetRoles)),
            fn($r) => !in_array($r, ['customer', 'reseller', 'demo', 'toko'], true)
        )));
        sort($allRoles);

        $formattedShifts = $shifts->map(fn(Shift $s) => [
            'id' => $s->id,
            'name' => $s->name,
            'start_time' => substr((string) $s->start_time, 0, 5),
            'end_time' => substr((string) $s->end_time, 0, 5),
            'formatted_time' => $s->formatted_time,
            'duration_text' => $s->duration_text,
            'label' => "{$s->name} ({$s->formatted_time})",
            'color' => $s->color ?: 'blue',
        ])->values();

        return Inertia::render('Employees/Mutations', [
            'mutations' => $mutations,
            'employees' => $employees,
            'areas' => $areas,
            'positions' => $positions,
            'roles' => $allRoles,
            'shifts' => $formattedShifts,
            'next_mutation_number' => self::generateNextMutationNumber(),
            'default_approver' => [
                'name' => auth()->user()?->name ?: 'Niken Kusumawati',
                'title' => 'HRD & Finance',
            ],
            'stats' => [
                'total' => $totalMutations,
                'area_changed' => $areaMutations,
                'salary_changed' => $salaryMutations,
                'position_changed' => $positionMutations,
                'schedule_changed' => $scheduleMutations,
                'total_salary_delta' => $totalSalaryDelta,
            ],
            'filters' => $request->only([
                'search', 'mutation_type', 'area_id', 'employee_id',
                'status', 'month', 'year', 'date_from', 'date_to', 'create_for'
            ]),
        ]);
    }

    /**
     * Buat Surat Keputusan (SK) Mutasi Baru & Sinkronkan Area, Jadwal Kerja, Manajemen User + Gaji secara Otomatis
     */
    public function store(Request $request)
    {
        $this->authorizeAccess(['hr_mutations_create']);

        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'mutation_number' => 'nullable|string|max:100|unique:employee_mutations,mutation_number',
            'mutation_type' => 'required|in:area,salary,position,role,schedule,combined',
            'letter_date' => 'required|date',
            'effective_date' => 'required|date',
            'new_area_id' => 'nullable|exists:areas,id',
            'new_allowed_areas' => 'nullable|array',
            'new_allowed_areas.*' => 'nullable|integer|exists:areas,id',
            'new_position' => 'nullable|string|max:255',
            'new_employee_type' => 'nullable|string|max:60',
            'new_user_role' => 'nullable|string|max:60',
            'new_user_is_active' => 'nullable|boolean',
            'new_user_password' => 'nullable|string|min:6|max:100',
            'new_shift_id' => 'nullable|integer',
            'work_schedule_pattern' => 'nullable|string|in:weekly_6_1,weekly_5_2,full_work,custom_days,keep_existing',
            'work_days' => 'nullable|array',
            'work_days.*' => 'integer|min:0|max:6',
            'off_days' => 'nullable|array',
            'off_days.*' => 'integer|min:0|max:6',
            'sync_work_schedule' => 'nullable|boolean',
            'schedule_end_mode' => 'nullable|string|in:current_month,next_month',
            'new_base_salary' => 'required|numeric|min:0',
            'reason' => 'required|string|max:255',
            'considerations' => 'nullable|string|max:2000',
            'decisions_notes' => 'nullable|string|max:2000',
            'approver_name' => 'nullable|string|max:150',
            'approver_title' => 'nullable|string|max:150',
            'sync_to_employee' => 'nullable|boolean',
        ]);

        $employee = Employee::with(['area', 'shift'])->findOrFail($validated['employee_id']);
        $linkedUser = $this->findLinkedUser($employee);

        // Snapshot kondisi lama (sebelum mutasi)
        $oldAreaId = $employee->area_id;
        $oldAreaName = $employee->area?->name ?: 'Belum Ditempatkan';
        $oldAllowedAreas = $employee->getAllowedAttendanceAreaIds();
        $oldPosition = $employee->position;
        $oldEmployeeType = $employee->employee_type ?: 'Tetap';
        $oldUserRole = $linkedUser
            ? strtolower(trim((string) ($linkedUser->roles->first()?->name ?: $linkedUser->role)))
            : EmployeeController::mapPositionToRole($oldPosition);
        $oldUserIsActive = $linkedUser ? (bool) $linkedUser->is_active : true;

        $prevSchedState = $this->resolveEmployeePreviousScheduleState($employee, $validated['effective_date']);
        $oldShiftId = $prevSchedState['shift_id'];
        $oldShiftName = $prevSchedState['shift_label'];

        $oldBaseSalary = (float) $employee->base_salary;
        if ($oldBaseSalary <= 0 && $linkedUser && (float) $linkedUser->base_salary > 0) {
            $oldBaseSalary = (float) $linkedUser->base_salary;
        }

        // Kondisi baru
        $newAreaId = array_key_exists('new_area_id', $validated) && !empty($validated['new_area_id'])
            ? (int) $validated['new_area_id']
            : $oldAreaId;
        $newArea = $newAreaId ? Area::find($newAreaId) : null;
        $newAreaName = $newArea ? $newArea->name : 'Belum Ditempatkan';

        // Penanganan cerdas Area Presensi & Akses Multi-Area User
        if ($request->has('new_allowed_areas') && is_array($request->input('new_allowed_areas'))) {
            $newAllowedAreas = array_values(array_unique(array_filter(array_map('intval', $request->input('new_allowed_areas', [])))));
            if ($newAreaId && !empty($newAllowedAreas) && !in_array($newAreaId, $newAllowedAreas, true)) {
                $newAllowedAreas[] = $newAreaId;
            }
        } else {
            $newAllowedAreas = $oldAllowedAreas;
            if ($oldAreaId && $newAreaId && (int) $oldAreaId !== (int) $newAreaId) {
                $newAllowedAreas = array_values(array_unique(array_map(
                    fn($id) => ((int) $id === (int) $oldAreaId) ? (int) $newAreaId : (int) $id,
                    $oldAllowedAreas
                )));
                if (!in_array((int) $newAreaId, $newAllowedAreas, true)) {
                    $newAllowedAreas[] = (int) $newAreaId;
                }
            } elseif ($newAreaId && empty($newAllowedAreas)) {
                $newAllowedAreas = [(int) $newAreaId];
            }
        }

        $newPosition = !empty($validated['new_position']) ? trim($validated['new_position']) : $oldPosition;
        $newEmployeeType = !empty($validated['new_employee_type']) ? trim($validated['new_employee_type']) : $oldEmployeeType;
        $newUserRole = !empty($validated['new_user_role'])
            ? strtolower(trim($validated['new_user_role']))
            : $oldUserRole;
        $newUserIsActive = $request->has('new_user_is_active')
            ? $request->boolean('new_user_is_active', true)
            : $oldUserIsActive;
        $newUserPassword = !empty($validated['new_user_password']) ? $validated['new_user_password'] : null;

        $actor = auth()->user();
        $canSyncUser = $actor && ($actor->isAdmin() || $actor->isSuperAdmin() || $actor->can('hr_mutations_sync_user'));
        $isChangingUserAccount = ($newUserRole !== strtolower(trim((string) $oldUserRole)))
            || ($newUserIsActive !== $oldUserIsActive)
            || !empty($newUserPassword);
        if ($isChangingUserAccount && !$canSyncUser) {
            abort(403, 'Anda tidak memiliki izin hr_mutations_sync_user untuk mengubah akun/role/password login user.');
        }
        $privilegedRoles = ['admin', 'super admin', 'superadmin', 'super-admin'];
        if (in_array($newUserRole, $privilegedRoles, true) && $newUserRole !== strtolower(trim((string) $oldUserRole)) && (!$actor || !$actor->isSuperAdmin())) {
            abort(403, 'Hanya Super Admin Holding yang dapat menaikkan role menjadi Admin/Super Admin.');
        }
        if ($linkedUser && $actor && (int) $linkedUser->id === (int) $actor->id && $newUserRole !== strtolower(trim((string) $oldUserRole)) && !$actor->isSuperAdmin()) {
            abort(403, 'Anda tidak dapat mengubah role akun login Anda sendiri.');
        }

        // Shift & Pola Jadwal Kerja Baru
        $newShiftId = !empty($validated['new_shift_id']) ? (int) $validated['new_shift_id'] : $oldShiftId;
        $newShift = $newShiftId ? Shift::withoutGlobalScopes()->find($newShiftId) : null;
        $newShiftName = $newShift
            ? "{$newShift->name} ({$newShift->formatted_time})"
            : $oldShiftName;

        $schedulePattern = $validated['work_schedule_pattern'] ?? 'weekly_6_1';
        [$workDays, $offDays, $scheduleLabel] = $this->resolveScheduleDaysAndLabel(
            $schedulePattern,
            $request->input('work_days'),
            $request->input('off_days'),
            $newShiftName
        );
        $syncWorkSchedule = $request->boolean('sync_work_schedule', true);
        $scheduleEndMode = $request->input('schedule_end_mode', 'current_month');

        $newBaseSalary = (float) $validated['new_base_salary'];
        $salaryDiff = $newBaseSalary - $oldBaseSalary;

        // Klasifikasi cerdas jenis mutasi
        $areaChanged = (int) ($oldAreaId ?? 0) !== (int) ($newAreaId ?? 0) || $oldAllowedAreas !== $newAllowedAreas;
        $salaryChanged = round($oldBaseSalary) !== round($newBaseSalary);
        $posChanged = mb_strtolower(trim((string) $oldPosition)) !== mb_strtolower(trim((string) $newPosition))
            || mb_strtolower(trim((string) $oldEmployeeType)) !== mb_strtolower(trim((string) $newEmployeeType));
        $roleChanged = mb_strtolower(trim((string) $oldUserRole)) !== mb_strtolower(trim((string) $newUserRole))
            || $oldUserIsActive !== $newUserIsActive;
        $shiftChanged = (int) ($oldShiftId ?? 0) !== (int) ($newShiftId ?? 0);

        $changedDimensions = ($areaChanged ? 1 : 0) + ($salaryChanged ? 1 : 0) + (($posChanged || $roleChanged) ? 1 : 0) + ($shiftChanged ? 1 : 0);
        $mutationType = $validated['mutation_type'];
        if ($changedDimensions > 1) {
            $mutationType = 'combined';
        } elseif ($changedDimensions === 1) {
            if ($areaChanged) $mutationType = 'area';
            elseif ($salaryChanged) $mutationType = 'salary';
            elseif ($posChanged || $roleChanged) $mutationType = 'position';
            elseif ($shiftChanged) $mutationType = 'schedule';
        }

        $mutationNumber = !empty($validated['mutation_number'])
            ? trim($validated['mutation_number'])
            : self::generateNextMutationNumber($validated['letter_date']);

        $syncToEmployee = $request->boolean('sync_to_employee', true);

        DB::transaction(function () use (
            $employee,
            $linkedUser,
            $mutationNumber,
            $mutationType,
            $validated,
            $oldAreaId,
            $oldAreaName,
            $oldAllowedAreas,
            $oldPosition,
            $oldEmployeeType,
            $oldUserRole,
            $oldUserIsActive,
            $oldShiftId,
            $oldShiftName,
            $oldBaseSalary,
            $newAreaId,
            $newAreaName,
            $newAllowedAreas,
            $newPosition,
            $newEmployeeType,
            $newUserRole,
            $newUserIsActive,
            $newUserPassword,
            $newShiftId,
            $newShiftName,
            $schedulePattern,
            $workDays,
            $offDays,
            $scheduleLabel,
            $syncWorkSchedule,
            $scheduleEndMode,
            $newBaseSalary,
            $salaryDiff,
            $syncToEmployee
        ) {
            $mutation = EmployeeMutation::create([
                'company_id' => $employee->company_id ?: (auth()->user()?->company_id ?: 1),
                'mutation_number' => $mutationNumber,
                'employee_id' => $employee->id,
                'user_id' => $linkedUser?->id,
                'mutation_type' => $mutationType,
                'letter_date' => $validated['letter_date'],
                'effective_date' => $validated['effective_date'],
                'old_area_id' => $oldAreaId,
                'old_area_name' => $oldAreaName,
                'old_allowed_areas' => $oldAllowedAreas,
                'old_position' => $oldPosition,
                'old_employee_type' => $oldEmployeeType,
                'old_user_role' => $oldUserRole,
                'old_user_is_active' => $oldUserIsActive,
                'old_shift_id' => $oldShiftId,
                'old_shift_name' => $oldShiftName,
                'old_base_salary' => $oldBaseSalary,
                'new_area_id' => $newAreaId,
                'new_area_name' => $newAreaName,
                'new_allowed_areas' => $newAllowedAreas,
                'new_position' => $newPosition,
                'new_employee_type' => $newEmployeeType,
                'new_user_role' => $newUserRole,
                'new_user_is_active' => $newUserIsActive,
                'new_shift_id' => $newShiftId,
                'new_shift_name' => $newShiftName,
                'work_schedule_pattern' => $schedulePattern,
                'work_days' => $workDays,
                'off_days' => $offDays,
                'work_schedule_label' => $scheduleLabel,
                'sync_work_schedule' => $syncWorkSchedule,
                'new_base_salary' => $newBaseSalary,
                'salary_diff' => $salaryDiff,
                'reason' => $validated['reason'],
                'considerations' => $validated['considerations'] ?? null,
                'decisions_notes' => $validated['decisions_notes'] ?? null,
                'status' => 'applied',
                'sync_to_employee' => $syncToEmployee,
                'approved_by' => auth()->id(),
                'approver_name' => !empty($validated['approver_name']) ? $validated['approver_name'] : (auth()->user()?->name ?: 'Niken Kusumawati'),
                'approver_title' => !empty($validated['approver_title']) ? $validated['approver_title'] : 'HRD & Finance',
            ]);

            if ($syncToEmployee) {
                $this->syncMutationToEmployeeAndUser($mutation, $employee, $linkedUser, $newUserPassword, $scheduleEndMode);
            }
        });

        return redirect()->route('employee-mutations.index')
            ->with('success', "Surat Keputusan Mutasi ({$mutationNumber}) untuk {$employee->name} berhasil diterbitkan. Tanggal Mutasi, Wilayah Kerja, Jadwal Roster Shift, Gaji Pokok, serta Manajemen User telah tersinkron otomatis.");
    }

    /**
     * Update / Koreksi Data SK Mutasi & Sinkronkan Ulang ke Karyawan + Jadwal Kerja + Manajemen User
     */
    public function update(Request $request, EmployeeMutation $employeeMutation)
    {
        $this->authorizeAccess(['hr_mutations_edit']);

        $validated = $request->validate([
            'mutation_number' => 'required|string|max:100|unique:employee_mutations,mutation_number,' . $employeeMutation->id,
            'mutation_type' => 'required|in:area,salary,position,role,schedule,combined',
            'letter_date' => 'required|date',
            'effective_date' => 'required|date',
            'new_area_id' => 'nullable|exists:areas,id',
            'new_allowed_areas' => 'nullable|array',
            'new_allowed_areas.*' => 'nullable|integer|exists:areas,id',
            'new_position' => 'nullable|string|max:255',
            'new_employee_type' => 'nullable|string|max:60',
            'new_user_role' => 'nullable|string|max:60',
            'new_user_is_active' => 'nullable|boolean',
            'new_user_password' => 'nullable|string|min:6|max:100',
            'new_shift_id' => 'nullable|integer',
            'work_schedule_pattern' => 'nullable|string|in:weekly_6_1,weekly_5_2,full_work,custom_days,keep_existing',
            'work_days' => 'nullable|array',
            'work_days.*' => 'integer|min:0|max:6',
            'off_days' => 'nullable|array',
            'off_days.*' => 'integer|min:0|max:6',
            'sync_work_schedule' => 'nullable|boolean',
            'schedule_end_mode' => 'nullable|string|in:current_month,next_month',
            'new_base_salary' => 'required|numeric|min:0',
            'reason' => 'required|string|max:255',
            'considerations' => 'nullable|string|max:2000',
            'decisions_notes' => 'nullable|string|max:2000',
            'approver_name' => 'nullable|string|max:150',
            'approver_title' => 'nullable|string|max:150',
            'sync_to_employee' => 'nullable|boolean',
        ]);

        $employee = Employee::findOrFail($employeeMutation->employee_id);
        $linkedUser = $this->findLinkedUser($employee, $employeeMutation->user_id);

        $newAreaId = !empty($validated['new_area_id']) ? (int) $validated['new_area_id'] : $employeeMutation->old_area_id;
        $newArea = $newAreaId ? Area::find($newAreaId) : null;
        $newAreaName = $newArea ? $newArea->name : 'Belum Ditempatkan';

        $newAllowedAreas = $request->has('new_allowed_areas') && is_array($request->input('new_allowed_areas'))
            ? array_values(array_unique(array_filter(array_map('intval', $request->input('new_allowed_areas', [])))))
            : ($employeeMutation->new_allowed_areas ?: ($newAreaId ? [$newAreaId] : []));

        if ($newAreaId && !empty($newAllowedAreas) && !in_array($newAreaId, $newAllowedAreas, true)) {
            $newAllowedAreas[] = $newAreaId;
        }

        $newPosition = !empty($validated['new_position']) ? trim($validated['new_position']) : $employeeMutation->old_position;
        $newEmployeeType = !empty($validated['new_employee_type']) ? trim($validated['new_employee_type']) : $employeeMutation->old_employee_type;
        $newUserRole = !empty($validated['new_user_role'])
            ? strtolower(trim($validated['new_user_role']))
            : ($employeeMutation->new_user_role ?: $employeeMutation->old_user_role);
        $newUserIsActive = $request->has('new_user_is_active')
            ? $request->boolean('new_user_is_active', true)
            : ($employeeMutation->new_user_is_active ?? true);
        $newUserPassword = !empty($validated['new_user_password']) ? $validated['new_user_password'] : null;

        $actor = auth()->user();
        $canSyncUser = $actor && ($actor->isAdmin() || $actor->isSuperAdmin() || $actor->can('hr_mutations_sync_user'));
        $isChangingUserAccount = ($newUserRole !== strtolower(trim((string) ($employeeMutation->new_user_role ?: $employeeMutation->old_user_role))))
            || ($newUserIsActive !== (bool) ($employeeMutation->new_user_is_active ?? true))
            || !empty($newUserPassword);
        if ($isChangingUserAccount && !$canSyncUser) {
            abort(403, 'Anda tidak memiliki izin hr_mutations_sync_user untuk mengubah akun/role/password login user.');
        }
        $privilegedRoles = ['admin', 'super admin', 'superadmin', 'super-admin'];
        if (in_array($newUserRole, $privilegedRoles, true)
            && $newUserRole !== strtolower(trim((string) $employeeMutation->old_user_role))
            && (!$actor || !$actor->isSuperAdmin())) {
            abort(403, 'Hanya Super Admin Holding yang dapat menaikkan role menjadi Admin/Super Admin.');
        }
        if ($employeeMutation->user_id && $actor && (int) $employeeMutation->user_id === (int) $actor->id && $newUserRole !== strtolower(trim((string) $employeeMutation->old_user_role)) && !$actor->isSuperAdmin()) {
            abort(403, 'Anda tidak dapat mengubah role akun login Anda sendiri.');
        }

        $newShiftId = !empty($validated['new_shift_id']) ? (int) $validated['new_shift_id'] : ($employeeMutation->new_shift_id ?: $employeeMutation->old_shift_id);
        $newShift = $newShiftId ? Shift::withoutGlobalScopes()->find($newShiftId) : null;
        $newShiftName = $newShift
            ? "{$newShift->name} ({$newShift->formatted_time})"
            : ($employeeMutation->new_shift_name ?: $employeeMutation->old_shift_name ?: 'Reguler (08:00 - 17:00)');

        $schedulePattern = $validated['work_schedule_pattern'] ?? ($employeeMutation->work_schedule_pattern ?: 'weekly_6_1');
        [$workDays, $offDays, $scheduleLabel] = $this->resolveScheduleDaysAndLabel(
            $schedulePattern,
            $request->input('work_days'),
            $request->input('off_days'),
            $newShiftName
        );
        $syncWorkSchedule = $request->boolean('sync_work_schedule', true);
        $scheduleEndMode = $request->input('schedule_end_mode', 'current_month');

        $newBaseSalary = (float) $validated['new_base_salary'];
        $salaryDiff = $newBaseSalary - (float) $employeeMutation->old_base_salary;

        $oldAllowedAreas = is_array($employeeMutation->old_allowed_areas) ? array_map('intval', $employeeMutation->old_allowed_areas) : [];
        $areaChanged = (int) ($employeeMutation->old_area_id ?? 0) !== (int) ($newAreaId ?? 0) || $oldAllowedAreas !== $newAllowedAreas;
        $salaryChanged = round((float) $employeeMutation->old_base_salary) !== round($newBaseSalary);
        $posChanged = mb_strtolower(trim((string) $employeeMutation->old_position)) !== mb_strtolower(trim((string) $newPosition))
            || mb_strtolower(trim((string) $employeeMutation->old_employee_type)) !== mb_strtolower(trim((string) $newEmployeeType));
        $roleChanged = mb_strtolower(trim((string) $employeeMutation->old_user_role)) !== mb_strtolower(trim((string) $newUserRole))
            || (bool) ($employeeMutation->old_user_is_active ?? true) !== (bool) $newUserIsActive;
        $shiftChanged = (int) ($employeeMutation->old_shift_id ?? 0) !== (int) ($newShiftId ?? 0);

        $changedDimensions = ($areaChanged ? 1 : 0) + ($salaryChanged ? 1 : 0) + (($posChanged || $roleChanged) ? 1 : 0) + ($shiftChanged ? 1 : 0);
        $mutationType = $validated['mutation_type'];
        if ($changedDimensions > 1) {
            $mutationType = 'combined';
        } elseif ($changedDimensions === 1) {
            if ($areaChanged) $mutationType = 'area';
            elseif ($salaryChanged) $mutationType = 'salary';
            elseif ($posChanged || $roleChanged) $mutationType = 'position';
            elseif ($shiftChanged) $mutationType = 'schedule';
        }

        $syncToEmployee = $request->boolean('sync_to_employee', true);
        $previousMutationNumber = $employeeMutation->mutation_number;

        DB::transaction(function () use (
            $employeeMutation,
            $previousMutationNumber,
            $employee,
            $linkedUser,
            $validated,
            $mutationType,
            $newAreaId,
            $newAreaName,
            $newAllowedAreas,
            $newPosition,
            $newEmployeeType,
            $newUserRole,
            $newUserIsActive,
            $newUserPassword,
            $newShiftId,
            $newShiftName,
            $schedulePattern,
            $workDays,
            $offDays,
            $scheduleLabel,
            $syncWorkSchedule,
            $scheduleEndMode,
            $newBaseSalary,
            $salaryDiff,
            $syncToEmployee
        ) {
            $employeeMutation->update([
                'mutation_number' => trim($validated['mutation_number']),
                'mutation_type' => $mutationType,
                'letter_date' => $validated['letter_date'],
                'effective_date' => $validated['effective_date'],
                'new_area_id' => $newAreaId,
                'new_area_name' => $newAreaName,
                'new_allowed_areas' => $newAllowedAreas,
                'new_position' => $newPosition,
                'new_employee_type' => $newEmployeeType,
                'new_user_role' => $newUserRole,
                'new_user_is_active' => $newUserIsActive,
                'new_shift_id' => $newShiftId,
                'new_shift_name' => $newShiftName,
                'work_schedule_pattern' => $schedulePattern,
                'work_days' => $workDays,
                'off_days' => $offDays,
                'work_schedule_label' => $scheduleLabel,
                'sync_work_schedule' => $syncWorkSchedule,
                'new_base_salary' => $newBaseSalary,
                'salary_diff' => $salaryDiff,
                'reason' => $validated['reason'],
                'considerations' => $validated['considerations'] ?? null,
                'decisions_notes' => $validated['decisions_notes'] ?? null,
                'approver_name' => !empty($validated['approver_name']) ? $validated['approver_name'] : $employeeMutation->approver_name,
                'approver_title' => !empty($validated['approver_title']) ? $validated['approver_title'] : $employeeMutation->approver_title,
                'sync_to_employee' => $syncToEmployee,
                'status' => 'applied',
            ]);

            if ($syncToEmployee) {
                $this->syncMutationToEmployeeAndUser($employeeMutation, $employee, $linkedUser, $newUserPassword, $scheduleEndMode, $previousMutationNumber);
            }
        });

        return redirect()->back()
            ->with('success', "SK Mutasi {$employeeMutation->mutation_number} berhasil diperbarui dan disinkronkan ke Data Karyawan, Jadwal Roster Kerja, Payroll, serta Manajemen User.");
    }

    /**
     * Hapus / Batalkan SK Mutasi (dengan Opsi Rollback ke Area, Shift, Role Manajemen User & Gaji Semula)
     */
    public function destroy(Request $request, EmployeeMutation $employeeMutation)
    {
        $this->authorizeAccess(['hr_mutations_delete']);

        $rollback = $request->boolean('rollback', true);
        $mutationNum = $employeeMutation->mutation_number;
        $empName = $employeeMutation->employee?->name ?: 'Pegawai';

        DB::transaction(function () use ($employeeMutation, $rollback) {
            if ($rollback && $employeeMutation->status === 'applied') {
                $employee = Employee::find($employeeMutation->employee_id);
                if ($employee) {
                    $linkedUser = $this->findLinkedUser($employee, $employeeMutation->user_id);
                    $oldAllowed = is_array($employeeMutation->old_allowed_areas)
                        ? array_values(array_unique(array_filter(array_map('intval', $employeeMutation->old_allowed_areas))))
                        : ($employeeMutation->old_area_id ? [(int) $employeeMutation->old_area_id] : []);

                    $employee->update([
                        'area_id' => $employeeMutation->old_area_id,
                        'allowed_attendance_areas' => $oldAllowed,
                        'position' => $employeeMutation->old_position ?: $employee->position,
                        'employee_type' => $employeeMutation->old_employee_type ?: $employee->employee_type,
                        'shift_id' => $employeeMutation->old_shift_id ?: $employee->shift_id,
                        'base_salary' => (float) $employeeMutation->old_base_salary,
                    ]);

                    // Pulihkan atau hapus jadwal roster yang di-generate oleh SK Mutasi ini tanpa mengganggu jadwal sebelumnya
                    $this->restoreOrCleanupMutationSchedules($employeeMutation, $employee, null, null);
                    $this->syncEmployeeSpecialTeamMembership($employee, $employeeMutation->old_position, $employeeMutation->old_area_name);

                    if ($linkedUser) {
                        $restoreRole = !empty($employeeMutation->old_user_role)
                            ? strtolower(trim($employeeMutation->old_user_role))
                            : $linkedUser->role;

                        if ($linkedUser->id === 1) {
                            $restoreRole = 'admin';
                        }

                        $userUpdate = [
                            'base_salary' => (float) $employeeMutation->old_base_salary,
                            'role' => $restoreRole,
                            'job_position' => $employeeMutation->old_position ?: ucwords($restoreRole),
                        ];
                        // Jangan menimpa users.accessible_areas (akses data multi-area terpisah dari kunci lokasi absen).
                        if ((int) ($linkedUser->area_id ?? 0) === (int) ($employeeMutation->new_area_id ?? 0)) {
                            $userUpdate['area_id'] = $employeeMutation->old_area_id;
                        }
                        if ($linkedUser->id !== 1 && $linkedUser->id !== auth()->id() && $employeeMutation->old_user_is_active !== null) {
                            $userUpdate['is_active'] = (bool) $employeeMutation->old_user_is_active;
                        }
                        $linkedUser->update($userUpdate);

                        $this->assignSpatieRoleToUser($linkedUser, $restoreRole);
                        $this->syncUnpaidPayrollBaseSalary($linkedUser, (float) $employeeMutation->old_base_salary);
                    }
                }
            }

            $employeeMutation->delete();
        });

        $msg = $rollback
            ? "SK Mutasi {$mutationNum} dihapus dan data Area, Jadwal Shift, Gaji & Role Manajemen User {$empName} telah dikembalikan (rollback) ke kondisi semula."
            : "SK Mutasi {$mutationNum} berhasil dihapus dari riwayat.";

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Cetak / Download PDF Surat Keputusan (SK) Mutasi Pegawai Resmi (A4)
     */
    public function print(EmployeeMutation $employeeMutation, Request $request)
    {
        $this->authorizeAccess(['menu_hr_mutations', 'hr_mutations_print']);

        $employeeMutation->load(['employee.area', 'employee.shift', 'user', 'oldArea', 'newArea', 'oldShift', 'newShift', 'approver']);
        $employee = $employeeMutation->employee;

        $compModel = $employeeMutation->company_id ? Company::find($employeeMutation->company_id) : null;
        if ($compModel) {
            $isHoldingCompany = $compModel->is_holding || $compModel->id === 1;
            $resolvedCompanyName = $isHoldingCompany
                ? (Setting::get('company_name') ?: $compModel->name ?: $compModel->brand_name)
                : ($compModel->name ?: $compModel->brand_name);
            $company = [
                'name' => $resolvedCompanyName ?: 'VIRUZS',
                'legal_name' => $resolvedCompanyName ?: Setting::get('company_name', 'VIRUZS'),
                'address' => $compModel->address ?: Setting::get('company_address', 'Layanan Internet Cepat & Stabil'),
                'phone' => $compModel->phone ?: Setting::get('company_phone', ''),
                'email' => $compModel->email ?: Setting::get('company_email', ''),
                'website' => $compModel->website ?: Setting::get('company_website', ''),
                'logo' => $compModel->logo_url ?: Setting::get('company_logo', null),
            ];
        } else {
            $company = [
                'name' => Setting::get('company_name', config('app.name', 'VIRUZS')),
                'legal_name' => Setting::get('company_name', config('app.name', 'VIRUZS')),
                'address' => Setting::get('company_address', 'Layanan Internet Cepat & Stabil'),
                'phone' => Setting::get('company_phone', ''),
                'email' => Setting::get('company_email', ''),
                'website' => Setting::get('company_website', ''),
                'logo' => Setting::get('company_logo', null),
            ];
        }

        $areaMap = Area::pluck('name', 'id')->toArray();
        $oldAllowedIds = is_array($employeeMutation->old_allowed_areas) ? array_map('intval', $employeeMutation->old_allowed_areas) : [];
        $newAllowedIds = is_array($employeeMutation->new_allowed_areas) ? array_map('intval', $employeeMutation->new_allowed_areas) : [];

        $oldAllowedText = !empty($oldAllowedIds)
            ? implode(', ', array_filter(array_map(fn($id) => $areaMap[$id] ?? null, $oldAllowedIds)))
            : ($employeeMutation->old_area_name ?: 'Semua Area');

        $newAllowedText = !empty($newAllowedIds)
            ? implode(', ', array_filter(array_map(fn($id) => $areaMap[$id] ?? null, $newAllowedIds)))
            : ($employeeMutation->new_area_name ?: 'Semua Area');

        $logoBase64 = $this->resolveCompanyLogoBase64($company['logo'] ?? null);
        $isPdf = ($request->query('mode') === 'pdf');
        $mutation = $employeeMutation;

        if ($isPdf && class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $safeNo = preg_replace('/[^A-Za-z0-9\-_]/', '_', $mutation->mutation_number);
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('print.employee-mutation', compact(
                'mutation',
                'employee',
                'company',
                'logoBase64',
                'oldAllowedText',
                'newAllowedText',
                'isPdf'
            ))->setPaper('a4', 'portrait');

            return $pdf->download("SK_Mutasi_{$safeNo}.pdf");
        }

        return view('print.employee-mutation', compact(
            'mutation',
            'employee',
            'company',
            'logoBase64',
            'oldAllowedText',
            'newAllowedText',
            'isPdf'
        ));
    }

    /**
     * Simpan Tanda Tangan Digital pada SK Mutasi (Pejabat HRD & Finance maupun Pegawai)
     */
    public function saveSignature(Request $request, EmployeeMutation $employeeMutation)
    {
        $validated = $request->validate([
            'role' => 'required|in:approver,employee',
            'signature' => 'nullable|string',
            'signer_name' => 'nullable|string|max:150',
            'signer_title' => 'nullable|string|max:150',
        ]);

        if ($validated['role'] === 'approver') {
            $this->authorizeAccess(['hr_mutations_sign']);
        } else {
            $this->authorizeAccess(['menu_hr_mutations', 'hr_mutations_sign', 'hr_mutations_print']);
        }

        if ($validated['role'] === 'approver') {
            $updateData = [
                'approver_signature' => $validated['signature'] ?: null,
                'approver_signed_at' => !empty($validated['signature']) ? now() : null,
            ];
            if (!empty($validated['signer_name'])) {
                $updateData['approver_name'] = trim($validated['signer_name']);
            }
            if (!empty($validated['signer_title'])) {
                $updateData['approver_title'] = trim($validated['signer_title']);
            }
            $employeeMutation->update($updateData);
        } else {
            $employeeMutation->update([
                'employee_signature' => $validated['signature'] ?: null,
                'employee_signed_at' => !empty($validated['signature']) ? now() : null,
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Tanda tangan digital SK Mutasi berhasil disimpan.',
            ]);
        }

        return redirect()->back()->with('success', 'Tanda tangan digital SK Mutasi berhasil disimpan.');
    }

    /**
     * Susun array work_days, off_days, dan label deskriptif Jadwal Kerja
     */
    private function resolveScheduleDaysAndLabel(
        string $pattern,
        ?array $inputWorkDays,
        ?array $inputOffDays,
        ?string $shiftName = null
    ): array {
        $dayNames = [
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            0 => 'Minggu',
        ];
        $allDaysOrder = [1, 2, 3, 4, 5, 6, 0];

        if ($pattern === 'weekly_6_1') {
            $offDays = (is_array($inputOffDays) && count($inputOffDays) > 0)
                ? array_values(array_unique(array_map('intval', $inputOffDays)))
                : [0];
            $workDays = array_values(array_diff($allDaysOrder, $offDays));
        } elseif ($pattern === 'weekly_5_2') {
            $offDays = (is_array($inputOffDays) && count($inputOffDays) > 0)
                ? array_values(array_unique(array_map('intval', $inputOffDays)))
                : [6, 0];
            $workDays = array_values(array_diff($allDaysOrder, $offDays));
        } elseif ($pattern === 'full_work') {
            $workDays = $allDaysOrder;
            $offDays = [];
        } elseif ($pattern === 'custom_days') {
            if (is_array($inputWorkDays) && count($inputWorkDays) > 0) {
                $workDays = array_values(array_intersect($allDaysOrder, array_map('intval', $inputWorkDays)));
                $offDays = array_values(array_diff($allDaysOrder, $workDays));
            } elseif (is_array($inputOffDays)) {
                $offDays = array_values(array_intersect($allDaysOrder, array_map('intval', $inputOffDays)));
                $workDays = array_values(array_diff($allDaysOrder, $offDays));
            } else {
                $workDays = [1, 2, 3, 4, 5, 6];
                $offDays = [0];
            }
        } else {
            // keep_existing
            $workDays = [1, 2, 3, 4, 5, 6];
            $offDays = [0];
            return [$workDays, $offDays, 'Mengikuti Jadwal Roster Aktif'];
        }

        $offNames = array_map(fn($d) => $dayNames[$d] ?? '', $offDays);
        $workCount = count($workDays);

        if ($workCount === 7) {
            $label = '7 Hari Kerja Penuh (Senin – Minggu)';
        } elseif ($workDays === [1, 2, 3, 4, 5, 6] && $offDays === [0]) {
            $label = '6 Hari Kerja (Senin – Sabtu) • Libur: Minggu';
        } elseif ($workDays === [1, 2, 3, 4, 5] && empty(array_diff($offDays, [6, 0]))) {
            $label = '5 Hari Kerja (Senin – Jumat) • Libur: Sabtu & Minggu';
        } else {
            $offText = !empty($offNames) ? implode(', ', $offNames) : 'Tanpa Libur';
            $label = "{$workCount} Hari Kerja/Minggu • Libur: {$offText}";
        }

        return [$workDays, $offDays, $label];
    }

    /**
     * Sinkronisasi Atomik ke Tabel Employees, Jadwal Roster (WorkSchedule), Manajemen User, dan Draft Payroll
     */
    private function syncMutationToEmployeeAndUser(
        EmployeeMutation $mutation,
        Employee $employee,
        ?User $linkedUser = null,
        ?string $newUserPassword = null,
        string $scheduleEndMode = 'current_month',
        ?string $previousMutationNumber = null
    ): void {
        $allowedAreas = is_array($mutation->new_allowed_areas)
            ? array_values(array_unique(array_filter(array_map('intval', $mutation->new_allowed_areas))))
            : (!empty($mutation->new_area_id) ? [(int) $mutation->new_area_id] : []);

        $effectiveDate = Carbon::parse($mutation->effective_date)->startOfDay();
        $todayJkt = Carbon::today('Asia/Jakarta');
        $isEffectiveNow = $effectiveDate->lte($todayJkt);

        // Jika tanggal berlaku masih di masa depan, pertahankan shift_id lama pada master employee agar jadwal sebelum tanggal berlaku tidak terganggu
        $targetEmployeeShiftId = $isEffectiveNow
            ? ($mutation->new_shift_id ?: $employee->shift_id)
            : ($mutation->old_shift_id ?: $employee->shift_id);

        $employee->update([
            'area_id' => $mutation->new_area_id,
            'allowed_attendance_areas' => $allowedAreas,
            'position' => $mutation->new_position ?: $employee->position,
            'employee_type' => $mutation->new_employee_type ?: $employee->employee_type,
            'shift_id' => $targetEmployeeShiftId,
            'base_salary' => (float) $mutation->new_base_salary,
        ]);

        // Pastikan Posisi / Jabatan baru terdaftar di tabel Master Positions
        if (!empty($mutation->new_position)) {
            $posCompanyId = (int) ($employee->company_id ?: 1);
            $existsPos = Position::withoutGlobalScopes()
                ->where('company_id', $posCompanyId)
                ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($mutation->new_position))])
                ->exists();
            if (!$existsPos) {
                Position::create([
                    'company_id' => $posCompanyId,
                    'name' => trim($mutation->new_position),
                ]);
            }
        }

        // Sinkronisasi Otomatis ke Jadwal Kerja / Roster (WorkSchedule) mulai Tanggal Mutasi (effective_date)
        // Tanpa mengganggu jadwal kerja sebelum Tanggal Berlaku (effective_date)
        if ($mutation->sync_work_schedule && $mutation->work_schedule_pattern !== 'keep_existing') {
            $this->syncEmployeeWorkSchedule($mutation, $employee, $scheduleEndMode, $previousMutationNumber);
        } else {
            // Jika opsi sinkronisasi dimatikan atau diubah ke keep_existing, pulihkan jadwal yang pernah dibuat oleh SK ini
            $this->restoreOrCleanupMutationSchedules($mutation, $employee, $previousMutationNumber, null);
        }

        // Jika sudah mulai berlaku, sinkronkan juga keanggotaan Grup Tim Khusus (Tim Serbu / Tim Khusus / Tim BC-4) sesuai jabatan & area baru
        if ($isEffectiveNow) {
            $this->syncEmployeeSpecialTeamMembership($employee, $mutation->new_position ?: $employee->position, $mutation->new_area_name, $mutation->old_position);
        }

        $user = $linkedUser ?: $this->findLinkedUser($employee, $mutation->user_id);

        $targetRole = !empty($mutation->new_user_role)
            ? strtolower(trim($mutation->new_user_role))
            : ($user ? ($user->roles->first()?->name ?: $user->role) : EmployeeController::mapPositionToRole($mutation->new_position ?: $employee->position));

        if (!$user && !empty($employee->email)) {
            $user = User::create([
                'company_id' => $employee->company_id ?: 1,
                'name' => $employee->name,
                'email' => $employee->email,
                'phone' => $employee->phone,
                'password' => bcrypt($newUserPassword ?: 'password123'),
                'role' => $targetRole,
                'job_position' => $mutation->new_position ?: ucwords($targetRole),
                'area_id' => $mutation->new_area_id,
                'accessible_areas' => [],
                'base_salary' => (float) $mutation->new_base_salary,
                'is_active' => (bool) ($mutation->new_user_is_active ?? true),
                'bank_name' => $employee->bank_name,
                'bank_account_number' => $employee->bank_account_number,
                'bank_account_holder' => $employee->bank_account_holder,
            ]);
        }

        if ($user) {
            if (!$mutation->user_id) {
                $mutation->update(['user_id' => $user->id]);
            }

            if ($user->id === 1) {
                $targetRole = 'admin';
            }

            $userUpdate = [
                'name' => $employee->name,
                'base_salary' => (float) $mutation->new_base_salary,
                'role' => $targetRole,
                'job_position' => $mutation->new_position ?: ucwords($targetRole),
            ];
            // Akses data multi-area (accessible_areas) diatur terpisah di Manajemen Pengguna;
            // hanya sinkronkan area_id user jika sebelumnya selaras dengan area penempatan lama.
            if ((int) ($user->area_id ?? 0) === (int) ($mutation->old_area_id ?? 0)) {
                $userUpdate['area_id'] = $mutation->new_area_id;
            }

            if ($user->id !== 1 && $user->id !== auth()->id() && $mutation->new_user_is_active !== null) {
                $userUpdate['is_active'] = (bool) $mutation->new_user_is_active;
            }

            if (!empty($newUserPassword)) {
                $userUpdate['password'] = bcrypt($newUserPassword);
            }

            $user->update($userUpdate);

            $this->assignSpatieRoleToUser($user, $targetRole);
            $this->syncUnpaidPayrollBaseSalary($user, (float) $mutation->new_base_salary);
        }
    }

    /**
     * Generate / Perbarui Jadwal Kerja (WorkSchedule) Pegawai mulai Tanggal Mutasi (effective_date)
     * Menjamin 100% jadwal sebelum effective_date TIDAK terganggu/tertimpa.
     */
    private function syncEmployeeWorkSchedule(
        EmployeeMutation $mutation,
        Employee $employee,
        string $scheduleEndMode = 'current_month',
        ?string $previousMutationNumber = null
    ): void {
        $startDate = Carbon::parse($mutation->effective_date)->startOfDay();
        $endDate = $scheduleEndMode === 'next_month'
            ? $startDate->copy()->addMonthNoOverflow()->endOfMonth()
            : $startDate->copy()->endOfMonth();

        if ($endDate->lt($startDate)) {
            $endDate = $startDate->copy()->endOfMonth();
        }

        // 1. Jika Tanggal Berlaku (effective_date) diubah/dimundurkan saat Edit SK Mutasi,
        // pulihkan seluruh jadwal sebelum effective_date yang pernah ter-generate oleh SK Mutasi ini ke jadwal sebelumnya!
        $this->restoreOrCleanupMutationSchedules(
            $mutation,
            $employee,
            $previousMutationNumber,
            $startDate->format('Y-m-d')
        );

        // 2. Jika effective_date berada di pertengahan bulan ($startDate->day > 1),
        // pastikan tanggal-tanggal SEBELUM effective_date di bulan tersebut (tgl 1 s/d H-1 effective_date)
        // tetap terkunci menggunakan jadwal lama (jika belum ada baris WorkSchedule), dan JANGAN PERNAH menimpa jadwal lama yang sudah ada!
        if ($startDate->day > 1) {
            $monthStart = $startDate->copy()->startOfMonth();
            $preEnd = $startDate->copy()->subDay();
            $prevState = $this->resolveEmployeePreviousScheduleState($employee, $startDate->format('Y-m-d'));
            $oldShiftId = $mutation->old_shift_id ?: ($prevState['shift_id'] ?: ($employee->shift_id ?: Shift::withoutGlobalScopes()->value('id')));
            $oldOffDays = !empty($prevState['off_days']) && is_array($prevState['off_days']) ? $prevState['off_days'] : [0];

            $preCur = $monthStart->copy();
            while ($preCur->lte($preEnd)) {
                $preDateStr = $preCur->format('Y-m-d');
                $existsPre = WorkSchedule::withoutGlobalScopes()
                    ->where('employee_id', $employee->id)
                    ->whereDate('date', $preDateStr)
                    ->exists();

                // Hanya isi tanggal sebelum effective_date jika tanggal tersebut benar-benar kosong,
                // sehingga jadwal yang sudah ada sebelum effective_date TIDAK PERNAH tersentuh!
                if (!$existsPre) {
                    $isPreOff = in_array($preCur->dayOfWeek, $oldOffDays, true);
                    WorkSchedule::create([
                        'company_id' => $employee->company_id ?: 1,
                        'employee_id' => $employee->id,
                        'date' => $preDateStr,
                        'shift_id' => $isPreOff ? null : $oldShiftId,
                        'status' => $isPreOff ? 'off' : 'work',
                        'notes' => null,
                    ]);
                }
                $preCur->addDay();
            }
        }

        // 3. Terapkan jadwal baru HANYA mulai Tanggal Berlaku (date >= effective_date) s/d $endDate
        $shiftId = $mutation->new_shift_id ?: ($employee->shift_id ?: Shift::withoutGlobalScopes()->value('id'));
        $offDays = is_array($mutation->off_days) ? array_map('intval', $mutation->off_days) : [0];
        $noteTag = 'SK Mutasi ' . $mutation->mutation_number;

        $curDate = $startDate->copy();
        while ($curDate->lte($endDate)) {
            $dateStr = $curDate->format('Y-m-d');
            $dayOfWeek = $curDate->dayOfWeek; // 0 = Minggu ... 6 = Sabtu

            $existing = WorkSchedule::withoutGlobalScopes()
                ->where('employee_id', $employee->id)
                ->whereDate('date', $dateStr)
                ->first();

            // Jangan timpa jadwal cuti / izin / sakit yang sudah tercatat
            if ($existing && in_array($existing->status, ['leave', 'sick', 'sick_no_cert', 'permit'], true)) {
                $curDate->addDay();
                continue;
            }

            $isOffDay = in_array($dayOfWeek, $offDays, true);

            if ($existing) {
                $existing->update([
                    'company_id' => $employee->company_id ?: 1,
                    'shift_id' => $isOffDay ? null : $shiftId,
                    'status' => $isOffDay ? 'off' : 'work',
                    'notes' => $noteTag,
                ]);
            } else {
                WorkSchedule::create([
                    'company_id' => $employee->company_id ?: 1,
                    'employee_id' => $employee->id,
                    'date' => $dateStr,
                    'shift_id' => $isOffDay ? null : $shiftId,
                    'status' => $isOffDay ? 'off' : 'work',
                    'notes' => $noteTag,
                ]);
            }

            $curDate->addDay();
        }
    }

    /**
     * Pulihkan atau bersihkan jadwal yang di-generate oleh SK Mutasi pada tanggal < $beforeDateStr (atau seluruhnya saat rollback)
     * agar tidak pernah merusak jadwal yang sudah ada sebelum Tanggal Berlaku.
     */
    private function restoreOrCleanupMutationSchedules(
        EmployeeMutation $mutation,
        Employee $employee,
        ?string $previousMutationNumber = null,
        ?string $beforeDateStr = null
    ): void {
        $tags = array_values(array_unique(array_filter([
            'SK Mutasi ' . $mutation->mutation_number,
            $previousMutationNumber ? ('SK Mutasi ' . $previousMutationNumber) : null,
        ])));

        if (empty($tags)) {
            return;
        }

        $query = WorkSchedule::withoutGlobalScopes()
            ->where('employee_id', $employee->id)
            ->where(function ($q) use ($tags) {
                foreach ($tags as $tag) {
                    $q->orWhere('notes', 'like', '%' . $tag . '%');
                }
            });

        if ($beforeDateStr !== null) {
            $query->whereDate('date', '<', $beforeDateStr);
        }

        $affectedRows = $query->orderBy('date')->get();
        if ($affectedRows->isEmpty()) {
            return;
        }

        $prevState = $this->resolveEmployeePreviousScheduleState($employee, $beforeDateStr ?: $mutation->effective_date?->format('Y-m-d'));
        $oldShiftId = $mutation->old_shift_id ?: ($prevState['shift_id'] ?: ($employee->shift_id ?: Shift::withoutGlobalScopes()->value('id')));
        $oldOffDays = !empty($prevState['off_days']) && is_array($prevState['off_days']) ? $prevState['off_days'] : [0];

        // Kelompokkan per bulan (Y-m) untuk mengecek apakah bulan tersebut memang sudah memiliki jadwal aktif lainnya
        $byMonth = $affectedRows->groupBy(fn($r) => Carbon::parse($r->date)->format('Y-m'));

        foreach ($byMonth as $ym => $rows) {
            $mStart = Carbon::parse($ym . '-01')->startOfMonth()->format('Y-m-d');
            $mEnd = Carbon::parse($ym . '-01')->endOfMonth()->format('Y-m-d');

            $hasOtherNonMutationRowsInMonth = WorkSchedule::withoutGlobalScopes()
                ->where('employee_id', $employee->id)
                ->whereBetween('date', [$mStart, $mEnd])
                ->where(function ($q) use ($tags) {
                    $q->whereNull('notes');
                    foreach ($tags as $tag) {
                        $q->where('notes', 'not like', '%' . $tag . '%');
                    }
                })
                ->exists();

            // Atau apakah ada karyawan lain yang sudah dijadwalkan di bulan tersebut (bulan aktif)
            if (!$hasOtherNonMutationRowsInMonth) {
                $hasCompanyRosterInMonth = WorkSchedule::withoutGlobalScopes()
                    ->where('company_id', $employee->company_id ?: 1)
                    ->where('employee_id', '!=', $employee->id)
                    ->whereBetween('date', [$mStart, $mEnd])
                    ->exists();
            } else {
                $hasCompanyRosterInMonth = true;
            }

            foreach ($rows as $row) {
                if ($hasOtherNonMutationRowsInMonth || $hasCompanyRosterInMonth) {
                    // Pulihkan kembali ke jadwal lama pegawai pada bulan aktif tersebut
                    $dow = Carbon::parse($row->date)->dayOfWeek;
                    $isOff = in_array($dow, $oldOffDays, true);
                    $row->update([
                        'shift_id' => $isOff ? null : $oldShiftId,
                        'status' => $isOff ? 'off' : 'work',
                        'notes' => null,
                    ]);
                } else {
                    // Bulan masa depan yang belum memiliki jadwal roster umum: hapus baris mutasi
                    $row->delete();
                }
            }
        }
    }

    /**
     * Deteksi Shift & Pola Hari Kerja/Libur Sebelumnya dari Jadwal Roster Aktif Pegawai (sebelum Tanggal Berlaku)
     */
    private function resolveEmployeePreviousScheduleState(Employee $emp, ?string $beforeDateStr = null): array
    {
        $cutoffDate = $beforeDateStr
            ? Carbon::parse($beforeDateStr)->subDay()->format('Y-m-d')
            : Carbon::now('Asia/Jakarta')->endOfMonth()->format('Y-m-d');
        $lookbackStart = Carbon::parse($cutoffDate)->subDays(35)->format('Y-m-d');

        $recentSchedules = WorkSchedule::withoutGlobalScopes()
            ->where('employee_id', $emp->id)
            ->whereBetween('date', [$lookbackStart, $cutoffDate])
            ->where(function ($q) {
                $q->whereNull('notes')
                  ->orWhere('notes', 'not like', 'SK Mutasi %');
            })
            ->orderBy('date', 'desc')
            ->get();

        $shiftsById = Shift::withoutGlobalScopes()->get()->keyBy('id');
        $defaultShift = $shiftsById->first();

        return $this->detectEmployeeScheduleStateFromCollection($emp, $recentSchedules, $shiftsById, $defaultShift);
    }

    /**
     * Evaluasi shift dominan & pola hari kerja/libur dari koleksi WorkSchedule pegawai
     */
    private function detectEmployeeScheduleStateFromCollection(
        Employee $emp,
        ?Collection $schedules,
        Collection $shiftsById,
        ?Shift $defaultShift = null
    ): array {
        $detectedShiftId = null;
        $workDays = [1, 2, 3, 4, 5, 6];
        $offDays = [0];
        $pattern = 'weekly_6_1';

        if ($schedules && $schedules->isNotEmpty()) {
            $shiftCounts = [];
            $dowOffCounts = [0 => 0, 1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0];
            $dowTotalCounts = [0 => 0, 1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0];

            foreach ($schedules as $sc) {
                $dow = Carbon::parse($sc->date)->dayOfWeek;
                $dowTotalCounts[$dow]++;
                if ($sc->status === 'off' || empty($sc->shift_id)) {
                    $dowOffCounts[$dow]++;
                } else {
                    $sid = (int) $sc->shift_id;
                    $shiftCounts[$sid] = ($shiftCounts[$sid] ?? 0) + 1;
                }
            }

            if (!empty($shiftCounts)) {
                arsort($shiftCounts);
                $detectedShiftId = (int) array_key_first($shiftCounts);
            }

            // Deteksi hari libur rutin mingguan (jika >= 50% kemunculan hari tersebut adalah OFF)
            $detectedOffDays = [];
            foreach ([1, 2, 3, 4, 5, 6, 0] as $d) {
                if ($dowTotalCounts[$d] > 0 && ($dowOffCounts[$d] / $dowTotalCounts[$d]) >= 0.6) {
                    $detectedOffDays[] = $d;
                }
            }

            if (count($detectedOffDays) < 7) {
                $allOrder = [1, 2, 3, 4, 5, 6, 0];
                $offDays = $detectedOffDays;
                $workDays = array_values(array_diff($allOrder, $offDays));

                if (count($workDays) === 7) {
                    $pattern = 'full_work';
                } elseif ($workDays === [1, 2, 3, 4, 5, 6] && $offDays === [0]) {
                    $pattern = 'weekly_6_1';
                } elseif ($workDays === [1, 2, 3, 4, 5] && empty(array_diff($offDays, [6, 0]))) {
                    $pattern = 'weekly_5_2';
                } else {
                    $pattern = 'custom_days';
                }
            }
        }

        $finalShiftId = $detectedShiftId ?: ($emp->shift_id ?: $defaultShift?->id);
        $shiftObj = $finalShiftId ? ($shiftsById->get($finalShiftId) ?: $emp->shift ?: $defaultShift) : ($emp->shift ?: $defaultShift);
        $shiftLabel = $shiftObj
            ? ($shiftObj->name . ' (' . substr((string) $shiftObj->start_time, 0, 5) . ' - ' . substr((string) $shiftObj->end_time, 0, 5) . ')')
            : 'Reguler (08:00 - 17:00)';

        return [
            'shift_id' => $shiftObj?->id ?: $finalShiftId,
            'shift' => $shiftObj,
            'shift_label' => $shiftLabel,
            'pattern' => $pattern,
            'work_days' => $workDays,
            'off_days' => $offDays,
        ];
    }

    /**
     * Sinkronisasi Role Spatie pada Manajemen User & Reset Cache RBAC
     */
    private function assignSpatieRoleToUser(User $user, string $roleName): void
    {
        try {
            $roleName = strtolower(trim($roleName));
            if (empty($roleName)) {
                return;
            }

            $userCompanyId = (int) ($user->company_id ?: 1);
            $roleModel = Role::where('company_id', $userCompanyId)
                ->where('name', $roleName)
                ->first();

            if (!$roleModel) {
                $holdingRole = Role::where(function ($q) {
                    $q->where('company_id', 1)->orWhereNull('company_id');
                })->where('name', $roleName)->with('permissions')->first();

                $roleModel = Role::create([
                    'company_id' => $userCompanyId,
                    'name' => $roleName,
                    'guard_name' => 'web',
                ]);

                if ($holdingRole && $holdingRole->permissions->isNotEmpty()) {
                    $roleModel->syncPermissions($holdingRole->permissions->pluck('name')->toArray());
                }
            }

            $user->syncRoles([$roleModel]);
            app()[PermissionRegistrar::class]->forgetCachedPermissions();
            Cache::put('inertia_rbac_ver', time(), 86400);
        } catch (\Throwable $e) {
            Log::warning('Spatie role sync warning on employee mutation: ' . $e->getMessage());
        }
    }

    /**
     * Update gaji pokok pada draft Payroll yang belum dicairkan (unpaid) agar Payroll langsung sinkron
     */
    private function syncUnpaidPayrollBaseSalary(User $user, float $newBaseSalary): void
    {
        $unpaidPayrolls = Payroll::where('user_id', $user->id)
            ->where('status', '!=', 'paid')
            ->get();

        foreach ($unpaidPayrolls as $payroll) {
            $bpjs = PayrollController::calculateBpjs($user, $newBaseSalary);
            $netSalary = max(0, $newBaseSalary + (float) $payroll->total_incentive - (float) $payroll->total_deduction - (float) $bpjs['total_employee']);

            $payroll->update([
                'base_salary' => $newBaseSalary,
                'bpjs_kesehatan_employee' => $bpjs['kesehatan_employee'],
                'bpjs_kesehatan_company' => $bpjs['kesehatan_company'],
                'bpjs_tk_jht_employee' => $bpjs['tk_jht_employee'],
                'bpjs_tk_jht_company' => $bpjs['tk_jht_company'],
                'bpjs_tk_jp_employee' => $bpjs['tk_jp_employee'],
                'bpjs_tk_jp_company' => $bpjs['tk_jp_company'],
                'bpjs_tk_jkk_company' => $bpjs['tk_jkk_company'],
                'bpjs_tk_jkm_company' => $bpjs['tk_jkm_company'],
                'total_bpjs_employee' => $bpjs['total_employee'],
                'total_bpjs_company' => $bpjs['total_company'],
                'net_salary' => $netSalary,
            ]);
        }
    }

    /**
     * Cari akun User yang terhubung dengan Employee
     */
    private function findLinkedUser(Employee $employee, ?int $hintUserId = null): ?User
    {
        if ($hintUserId) {
            $u = User::with('roles')->find($hintUserId);
            if ($u) {
                return $u;
            }
        }

        if (!empty($employee->email)) {
            $u = User::with('roles')->where('email', $employee->email)->first();
            if ($u) {
                return $u;
            }
        }

        if (!empty($employee->phone)) {
            $u = User::with('roles')->where('phone', $employee->phone)->first();
            if ($u) {
                return $u;
            }
        }

        return User::with('roles')->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim((string) $employee->name))])->first();
    }

    /**
     * Generator Nomor SK Mutasi Resmi Otomatis: SK-MUT/{YYYY}/{ROMAN_MONTH}/{0001}
     */
    public static function generateNextMutationNumber(?string $date = null): string
    {
        $dt = $date ? Carbon::parse($date) : now();
        $year = $dt->format('Y');
        $romanMonths = [
            1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
            7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
        ];
        $roman = $romanMonths[(int) $dt->format('n')] ?? 'I';
        $prefix = "SK-MUT/{$year}/{$roman}/";

        $last = EmployeeMutation::withoutGlobalScopes()
            ->where('mutation_number', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->value('mutation_number');

        $nextSeq = 1;
        if ($last && preg_match('/(\d+)$/', $last, $matches)) {
            $nextSeq = ((int) $matches[1]) + 1;
        }

        do {
            $candidate = $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
            $exists = EmployeeMutation::withoutGlobalScopes()->where('mutation_number', $candidate)->exists();
            if ($exists) {
                $nextSeq++;
            }
        } while ($exists);

        return $candidate;
    }

    private function resolveCompanyLogoBase64(?string $logoPath): ?string
    {
        if (empty($logoPath)) {
            return null;
        }
        $clean = ltrim(preg_replace('#^/?storage/#', '', $logoPath), '/');
        $candidates = [
            storage_path('app/public/' . $clean),
            public_path('storage/' . $clean),
            public_path($logoPath),
        ];
        foreach ($candidates as $file) {
            if (is_file($file) && is_readable($file)) {
                $mime = @mime_content_type($file) ?: 'image/png';
                return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($file));
            }
        }
        return null;
    }

    /**
     * Sinkronisasi otomatis keanggotaan SpecialTeamMember (Tim Serbu / Tim Khusus) saat mutasi jabatan berlaku
     */
    private function syncEmployeeSpecialTeamMembership(
        Employee $employee,
        ?string $targetPosition,
        ?string $targetAreaName = null,
        ?string $oldPosition = null
    ): void {
        try {
            $posLower = mb_strtolower(trim((string) $targetPosition));
            $oldPosLower = mb_strtolower(trim((string) $oldPosition));

            if (str_contains($posLower, 'serbu')) {
                $serbuTeam = \App\Models\SpecialTeam::where('is_active', true)
                    ->where(function ($q) {
                        $q->where('name', 'like', '%serbu%')->orWhere('code', 'TS-01');
                    })->first();
                if ($serbuTeam) {
                    \App\Models\SpecialTeamMember::where('employee_id', $employee->id)
                        ->where('special_team_id', '!=', $serbuTeam->id)
                        ->delete();
                    \App\Models\SpecialTeamMember::firstOrCreate(
                        ['special_team_id' => $serbuTeam->id, 'employee_id' => $employee->id],
                        ['role' => 'Anggota', 'is_leader' => false]
                    );
                }
            } elseif (str_contains($posLower, 'tim khusus') || str_contains($posLower, 'khusus')) {
                $khususTeam = \App\Models\SpecialTeam::where('is_active', true)
                    ->where(function ($q) {
                        $q->where('name', 'like', '%khusus%')->orWhere('code', 'TK-01');
                    })->first();
                if ($khususTeam) {
                    \App\Models\SpecialTeamMember::where('employee_id', $employee->id)
                        ->where('special_team_id', '!=', $khususTeam->id)
                        ->delete();
                    \App\Models\SpecialTeamMember::firstOrCreate(
                        ['special_team_id' => $khususTeam->id, 'employee_id' => $employee->id],
                        ['role' => 'Anggota', 'is_leader' => false]
                    );
                }
            } elseif ($oldPosLower && (str_contains($oldPosLower, 'serbu') || str_contains($oldPosLower, 'khusus'))) {
                // Jika dimutasi keluar dari jabatan Tim Serbu / Tim Khusus ke jabatan reguler (dan bukan area BC 4)
                $areaLower = mb_strtolower(trim((string) $targetAreaName));
                if (!str_contains($areaLower, 'bc 4') && !str_contains($areaLower, 'bc-4') && !str_contains($areaLower, 'bc4')) {
                    \App\Models\SpecialTeamMember::where('employee_id', $employee->id)->delete();
                }
            }
        } catch (\Throwable $e) {
            Log::warning('SpecialTeamMember sync warning on employee mutation: ' . $e->getMessage());
        }
    }
}
