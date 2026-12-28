<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmployeeController extends Controller
{
    public function index(Request $request)
    {
        if (auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->can('menu_hr_employees') && !auth()->user()->can('hr_employees_view')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengakses halaman data karyawan.');
        }

        $user = auth()->user();
        $query = \App\Models\Employee::query();

        // Scope Hak Akses Data Karyawan (all, area, own)
        \App\Services\DataScopeService::applyEmployeeScope($query, $user);
        $scopeLevel = \App\Services\DataScopeService::getScopeLevel($user, 'hr_employees');
        
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('iak_number', 'like', "%{$search}%")
                  ->orWhere('position', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  ->orWhereHas('area', fn($aq) => $aq->where('name', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('area_id')) {
            $query->where('area_id', $request->area_id);
        }

        if ($request->filled('employee_type')) {
            $query->where('employee_type', $request->employee_type);
        }

        // Filter Status: active (default), resigned, or all
        $statusFilter = $request->input('status', 'active');
        if ($statusFilter === 'active') {
            $query->where(function($q) {
                $q->where('status', 'active')->orWhereNull('status');
            });
        } elseif ($statusFilter === 'resigned') {
            $query->where('status', 'resigned');
        }

        if ($request->filled('tenure')) {
            $today = \Carbon\Carbon::now()->startOfDay();
            if ($request->tenure === 'senior') {
                $query->whereNotNull('join_date')->where('join_date', '<=', $today->copy()->subYears(3));
            } elseif ($request->tenure === 'middle') {
                $query->whereNotNull('join_date')->whereBetween('join_date', [$today->copy()->subYears(3), $today->copy()->subYear()]);
            } elseif ($request->tenure === 'junior') {
                $query->whereNotNull('join_date')->whereBetween('join_date', [$today->copy()->subYear(), $today->copy()->subMonths(3)]);
            } elseif ($request->tenure === 'new') {
                $query->whereNotNull('join_date')->where('join_date', '>=', $today->copy()->subMonths(3));
            } elseif ($request->tenure === 'unset') {
                $query->whereNull('join_date');
            }
        }

        // Sorting
        if ($request->sort === 'senior') {
            $query->orderByRaw('CASE WHEN join_date IS NULL THEN 1 ELSE 0 END, join_date ASC');
        } elseif ($request->sort === 'newest_joined') {
            $query->orderByRaw('CASE WHEN join_date IS NULL THEN 1 ELSE 0 END, join_date DESC');
        } elseif ($request->sort === 'name_asc') {
            $query->orderBy('name', 'asc');
        } else {
            $query->latest();
        }

        $employees = $query->with(['area', 'specialTeams'])->paginate(10)->withQueryString();

        // Isi data bank dari tabel users jika belum terisi di employees
        $employees->getCollection()->transform(function ($emp) {
            if (!$emp->bank_name || !$emp->bank_account_number) {
                $user = \App\Models\User::where('email', $emp->email)->first();
                if ($user) {
                    if (!$emp->bank_name) $emp->bank_name = $user->bank_name;
                    if (!$emp->bank_account_number) $emp->bank_account_number = $user->bank_account_number;
                    if (!$emp->bank_account_holder) $emp->bank_account_holder = $user->bank_account_holder;
                }
            }
            $activeTeam = $emp->specialTeams->first();
            $emp->special_team_id = $activeTeam ? $activeTeam->id : null;
            $emp->special_team_name = $activeTeam ? $activeTeam->name : null;
            return $emp;
        });
        
        $areaQuery = \App\Models\Area::orderBy('name');
        if ($user && ($scopeLevel === 'area' || $scopeLevel === 'own')) {
            $areaQuery->whereIn('id', $user->getAccessibleAreaIds());
        }
        $areas = $areaQuery->get();
        $positions = \App\Models\Position::orderBy('name')->get();
        $specialTeams = \App\Models\SpecialTeam::where('is_active', true)->select('id', 'name', 'code', 'without_radius')->orderBy('name')->get();

        // Hitung rata-rata masa kerja seluruh karyawan yang memiliki tanggal gabung
        $now = \Carbon\Carbon::now()->startOfDay();
        $joinDates = \App\Models\Employee::whereNotNull('join_date')->pluck('join_date');
        $avgTenureText = '-';
        if ($joinDates->count() > 0) {
            $totalDays = $joinDates->reduce(function ($carry, $date) use ($now) {
                $c = \Carbon\Carbon::parse($date)->startOfDay();
                return $carry + ($c->isPast() ? $c->diffInDays($now) : 0);
            }, 0);
            $avgDays = (int) round($totalDays / $joinDates->count());
            $years = floor($avgDays / 365);
            $months = floor(($avgDays % 365) / 30);
            if ($years > 0) {
                $avgTenureText = "{$years} Thn " . ($months > 0 ? "{$months} Bln" : "");
            } elseif ($months > 0) {
                $avgTenureText = "{$months} Bulan";
            } else {
                $avgTenureText = "{$avgDays} Hari";
            }
        }

        // Hitung total counts berdasarkan status (dalam scope akses user)
        $baseQuery = \App\Models\Employee::query();
        \App\Services\DataScopeService::applyEmployeeScope($baseQuery, $user);

        $totalActive = (clone $baseQuery)->where(function($q) { $q->where('status', 'active')->orWhereNull('status'); })->count();
        $totalResigned = (clone $baseQuery)->where('status', 'resigned')->count();
        $totalAll = (clone $baseQuery)->count();

        return \Inertia\Inertia::render('Employees/Index', [
            'employees' => $employees,
            'areas' => $areas,
            'positions' => $positions,
            'special_teams' => $specialTeams,
            'avg_tenure' => trim($avgTenureText),
            'counts' => [
                'active' => $totalActive,
                'resigned' => $totalResigned,
                'all' => $totalAll,
            ],
            'scopeLevel' => $scopeLevel,
            'filters' => array_filter($request->only(['search', 'area_id', 'employee_type', 'tenure', 'sort', 'status']), fn($v) => !is_null($v) && $v !== '')
        ]);
    }

    public function show(\App\Models\Employee $employee)
    {
        $user = auth()->user();
        if ($user && !$user->hasRole('admin') && !$user->can('hr_employees_view') && !$user->can('menu_hr_employees')) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat detail data karyawan.');
        }

        $scopeLevel = \App\Services\DataScopeService::getScopeLevel($user, 'hr_employees');
        if ($scopeLevel === 'area') {
            if ($employee->area_id && !in_array($employee->area_id, $user->getAccessibleAreaIds())) {
                abort(403, 'Anda tidak memiliki hak akses untuk melihat data karyawan di luar area Anda.');
            }
        } elseif ($scopeLevel === 'own') {
            $isOwn = ($employee->email === $user->email)
                || (!empty($user->phone) && $employee->phone === $user->phone)
                || (strcasecmp($employee->name, $user->name) === 0);
            if (!$isOwn) {
                abort(403, 'Anda hanya memiliki hak akses untuk melihat profil data diri Anda sendiri.');
            }
        }

        return response()->json($employee->load(['area', 'specialTeams']));
    }

    private function authorizeEmployeeScope(?\App\Models\Employee $employee = null, ?int $targetAreaId = null): void
    {
        $user = auth()->user();
        if (!$user) {
            return;
        }
        $scopeLevel = \App\Services\DataScopeService::getScopeLevel($user, 'hr_employees');
        if ($scopeLevel === 'all') {
            return;
        }
        if ($scopeLevel === 'area') {
            $accessibleAreas = array_map('intval', $user->getAccessibleAreaIds());
            if ($employee && $employee->area_id && !in_array((int) $employee->area_id, $accessibleAreas, true)) {
                abort(403, 'Anda tidak memiliki hak akses untuk mengubah data karyawan di luar area Anda.');
            }
            if ($targetAreaId && !in_array($targetAreaId, $accessibleAreas, true)) {
                abort(403, 'Anda tidak memiliki hak akses untuk menempatkan karyawan di luar area Anda.');
            }
        } elseif ($scopeLevel === 'own') {
            if (!$employee) {
                abort(403, 'Anda hanya dapat mengelola data diri Anda sendiri.');
            }
            $isOwn = ($employee->email === $user->email)
                || (!empty($user->phone) && $employee->phone === $user->phone)
                || (strcasecmp((string) $employee->name, (string) $user->name) === 0);
            if (!$isOwn) {
                abort(403, 'Anda hanya memiliki hak akses untuk data diri Anda sendiri.');
            }
        }
    }

    private function findLinkedUserForEmployee(\App\Models\Employee $employee): ?\App\Models\User
    {
        $email = strtolower(trim((string) ($employee->email ?? '')));
        if ($email !== '') {
            $user = \App\Models\User::forCurrentCompany()
                ->whereRaw('LOWER(TRIM(email)) = ?', [$email])
                ->first();
            if ($user) {
                return $user;
            }
        }
        $phone = trim((string) ($employee->phone ?? ''));
        if ($phone !== '') {
            $user = \App\Models\User::forCurrentCompany()
                ->where('phone', $phone)
                ->first();
            if ($user) {
                return $user;
            }
        }
        $name = strtolower(trim((string) ($employee->name ?? '')));
        if ($name !== '') {
            return \App\Models\User::forCurrentCompany()
                ->whereRaw('LOWER(TRIM(name)) = ?', [$name])
                ->first();
        }
        return null;
    }

    public function store(Request $request)
    {
        if (auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->can('hr_employees_create')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menambah data karyawan.');
        }
        $this->authorizeEmployeeScope(null, $request->filled('area_id') ? (int) $request->input('area_id') : null);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'iak_number' => 'nullable|string|max:255|unique:employees,iak_number',
            'position' => 'nullable|string|max:255',
            'email' => 'required|email|max:255|unique:employees,email|unique:users,email',
            'phone' => 'nullable|string|max:20',
            'area_id' => 'nullable|exists:areas,id',
            'special_team_id' => 'nullable|exists:special_teams,id',
            'allowed_attendance_areas' => 'nullable|array',
            'allowed_attendance_areas.*' => 'nullable|integer|exists:areas,id',
            'attendance_required' => 'nullable|boolean',
            'join_date' => 'nullable|date',
            'employee_type' => 'nullable|string|max:50',
            'base_salary' => 'nullable|numeric|min:0',
            'payment_method' => 'nullable|string|max:50',
            'bank_name' => 'nullable|string|max:50',
            'bank_account_number' => 'nullable|string|max:50',
            'bank_account_holder' => 'nullable|string|max:100',
            'address' => 'nullable|string',
            'photo' => 'nullable|image|max:2048',
        ]);

        if ($request->has('allowed_attendance_areas')) {
            $validated['allowed_attendance_areas'] = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('allowed_attendance_areas', [])))));
        } elseif (!empty($validated['area_id'])) {
            $validated['allowed_attendance_areas'] = [(int) $validated['area_id']];
        }

        if ($request->hasFile('photo')) {
            $path = $request->file('photo')->store('employees', 'public');
            $validated['photo'] = $path;
        }

        $specialTeamId = $validated['special_team_id'] ?? null;
        unset($validated['special_team_id']);
        $validated['attendance_required'] = $request->has('attendance_required') ? $request->boolean('attendance_required') : true;

        $employee = \App\Models\Employee::create($validated);

        if (!empty($specialTeamId)) {
            \App\Models\SpecialTeamMember::create([
                'special_team_id' => $specialTeamId,
                'employee_id' => $employee->id,
                'role' => 'Anggota',
                'is_leader' => false,
            ]);
        }

        // Auto-create user dengan company_id yang benar & cegah eskalasi role Admin/Super Admin oleh non-SuperAdmin
        $actor = auth()->user();
        $isHoldingSuperAdmin = $actor && method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin();
        $roleName = !empty($validated['position']) ? self::mapPositionToRole($validated['position']) : 'cs';
        if (!$isHoldingSuperAdmin && in_array(strtolower(trim($roleName)), ['admin', 'superadmin', 'super admin', 'super-admin'], true)) {
            $roleName = 'staff administrasi';
        }

        $targetCompanyId = (int) ($employee->company_id ?: ($actor?->company_id ?: 1));
        $user = \App\Models\User::create([
            'company_id' => $targetCompanyId,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $roleName,
            'password' => bcrypt('password123'), // Default password
            'area_id' => $validated['area_id'] ?? null,
            // Akses data multi-area (accessible_areas) diatur terpisah di Manajemen Pengguna,
            // tidak mengikuti Kunci Lokasi Absen Reguler (allowed_attendance_areas).
            'accessible_areas' => [],
            'base_salary' => (float) ($validated['base_salary'] ?? 0),
            'bank_name' => $validated['bank_name'] ?? null,
            'bank_account_number' => $validated['bank_account_number'] ?? null,
            'bank_account_holder' => $validated['bank_account_holder'] ?? null,
        ]);

        if (!empty($roleName)) {
            $roleModel = \App\Services\MitraRoleDefaultsService::findOrProvisionRole($targetCompanyId, $roleName, true);
            $user->syncRoles([$roleModel]);
        }

        return redirect()->route('employees.index')->with('success', 'Data karyawan berhasil ditambahkan.');
    }

    public function update(Request $request, \App\Models\Employee $employee)
    {
        if (auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->can('hr_employees_update') && !auth()->user()->can('hr_employees_edit')) {
            abort(403, 'Anda tidak memiliki hak akses untuk memperbarui data karyawan.');
        }
        $this->authorizeEmployeeScope($employee, $request->filled('area_id') ? (int) $request->input('area_id') : null);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'iak_number' => 'nullable|string|max:255|unique:employees,iak_number,' . $employee->id,
            'position' => 'nullable|string|max:255',
            'email' => 'required|email|max:255|unique:employees,email,' . $employee->id,
            'phone' => 'nullable|string|max:20',
            'area_id' => 'nullable|exists:areas,id',
            'special_team_id' => 'nullable|exists:special_teams,id',
            'allowed_attendance_areas' => 'nullable|array',
            'allowed_attendance_areas.*' => 'nullable|integer|exists:areas,id',
            'attendance_required' => 'nullable|boolean',
            'join_date' => 'nullable|date',
            'employee_type' => 'nullable|string|max:50',
            'base_salary' => 'nullable|numeric|min:0',
            'payment_method' => 'nullable|string|max:50',
            'bank_name' => 'nullable|string|max:50',
            'bank_account_number' => 'nullable|string|max:50',
            'bank_account_holder' => 'nullable|string|max:100',
            'address' => 'nullable|string',
            'photo' => 'nullable|image|max:2048',
        ]);

        // Validate uniqueness in users table except for the user that corresponds to this employee's old email
        $existingUser = \App\Models\User::where('email', $employee->email)->first();
        if ($existingUser) {
            $request->validate([
                'email' => 'unique:users,email,' . $existingUser->id,
            ]);
        } else {
            $request->validate([
                'email' => 'unique:users,email',
            ]);
        }

        if ($request->has('allowed_attendance_areas')) {
            $validated['allowed_attendance_areas'] = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('allowed_attendance_areas', [])))));
        }

        if ($request->hasFile('photo')) {
            if ($employee->photo && \Illuminate\Support\Facades\Storage::disk('public')->exists($employee->photo)) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($employee->photo);
            }
            $path = $request->file('photo')->store('employees', 'public');
            $validated['photo'] = $path;
        }

        $specialTeamProvided = $request->has('special_team_id');
        $targetTeamId = $request->input('special_team_id');
        unset($validated['special_team_id']);
        if ($request->has('attendance_required')) {
            $validated['attendance_required'] = $request->boolean('attendance_required');
        }

        $oldEmail = $employee->email;
        $oldAreaId = $employee->area_id;
        $employee->update($validated);

        if ($specialTeamProvided) {
            if (empty($targetTeamId)) {
                \App\Models\SpecialTeamMember::where('employee_id', $employee->id)->delete();
            } else {
                \App\Models\SpecialTeamMember::where('employee_id', $employee->id)
                    ->where('special_team_id', '!=', $targetTeamId)
                    ->delete();

                \App\Models\SpecialTeamMember::firstOrCreate(
                    [
                        'special_team_id' => $targetTeamId,
                        'employee_id' => $employee->id,
                    ],
                    [
                        'role' => 'Anggota',
                        'is_leader' => false,
                    ]
                );
            }
        }

        // Auto-update user
        if ($oldEmail) {
            $user = \App\Models\User::where('email', $oldEmail)->first();
            if ($user) {
                // Pertahankan role yang sudah diset manual di Manajemen Pengguna
                $currentRole = $user->roles->first()?->name ?? $user->role;
                $roleName = $currentRole ?: (!empty($validated['position']) ? self::mapPositionToRole($validated['position']) : 'cs');

                $userUpdate = [
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'role' => $roleName,
                    'bank_name' => $validated['bank_name'] ?? null,
                    'bank_account_number' => $validated['bank_account_number'] ?? null,
                    'bank_account_holder' => $validated['bank_account_holder'] ?? null,
                ];
                // Pertahankan users.accessible_areas (hak akses data multi-area) agar tidak tertimpa kunci absen.
                // Hanya perbarui users.area_id jika area penempatan karyawan benar-benar berubah DAN sebelumnya selaras dengan area user.
                $newAreaId = $validated['area_id'] ?? null;
                if ((int) ($oldAreaId ?? 0) !== (int) ($newAreaId ?? 0) && (int) ($user->area_id ?? 0) === (int) ($oldAreaId ?? 0)) {
                    $userUpdate['area_id'] = $newAreaId;
                }
                if (isset($validated['base_salary'])) {
                    $userUpdate['base_salary'] = (float) $validated['base_salary'];
                }
                $user->update($userUpdate);
                
                // Hanya assign role awal jika user belum memiliki role sama sekali
                if (empty($currentRole) && !empty($validated['position'])) {
                    $targetRole = self::mapPositionToRole($validated['position']);
                    $roleModel = \App\Services\MitraRoleDefaultsService::findOrProvisionRole(
                        (int) ($user->company_id ?: 1),
                        $targetRole,
                        true
                    );
                    $user->syncRoles([$roleModel]);
                }
            }
        }

        return redirect()->route('employees.index')->with('success', 'Data karyawan berhasil diperbarui.');
    }

    public function destroy(\App\Models\Employee $employee)
    {
        $user = auth()->user();
        if ($user && !$user->hasRole('admin') && !$user->can('hr_employees_delete') && !$user->can('hr_employees_delete_all')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus data karyawan.');
        }

        $scopeLevel = \App\Services\DataScopeService::getScopeLevel($user, 'hr_employees');
        if ($scopeLevel === 'area') {
            if ($employee->area_id && !in_array($employee->area_id, $user->getAccessibleAreaIds())) {
                abort(403, 'Anda tidak memiliki hak akses untuk menghapus karyawan di luar area Anda.');
            }
        } elseif ($scopeLevel === 'own') {
            abort(403, 'Anda tidak diperkenankan menghapus profil Anda sendiri.');
        }

        if ($employee->photo && \Illuminate\Support\Facades\Storage::disk('public')->exists($employee->photo)) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($employee->photo);
        }
        
        $employee->delete();
        
        return redirect()->route('employees.index')->with('success', 'Data karyawan berhasil dihapus.');
    }

    public function bulkDestroy(Request $request)
    {
        $user = auth()->user();
        if ($user && !$user->hasRole('admin') && !$user->can('hr_employees_delete') && !$user->can('hr_employees_delete_all')) {
            return redirect()->back()->with('error', 'Anda tidak memiliki hak akses untuk menghapus data karyawan.');
        }

        $query = \App\Models\Employee::query();
        \App\Services\DataScopeService::applyEmployeeScope($query, $user);

        $isAll = $request->boolean('all', false);
        $ids = $request->input('ids', []);

        if (!empty($ids) && is_array($ids)) {
            $query->whereIn('id', $ids);
        } elseif (!$isAll) {
            return redirect()->back()->with('error', 'Tidak ada data karyawan yang dipilih untuk dihapus.');
        }

        // Apply filters if deleting all filtered
        if ($isAll) {
            if ($request->filled('search')) {
                $search = strtolower($request->search);
                $query->where(function($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('iak_number', 'like', "%{$search}%")
                      ->orWhere('position', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%")
                      ->orWhere('phone', 'like', "%{$search}%");
                });
            }
            if ($request->filled('area_id')) {
                $query->where('area_id', $request->area_id);
            }
            if ($request->filled('employee_type')) {
                $query->where('employee_type', $request->employee_type);
            }
            $statusFilter = $request->input('status', 'active');
            if ($statusFilter === 'active') {
                $query->where(function ($q) {
                    $q->where('status', 'active')->orWhereNull('status');
                });
            } elseif ($statusFilter === 'resigned') {
                $query->where('status', 'resigned');
            }
            if ($request->filled('tenure')) {
                $today = \Carbon\Carbon::now()->startOfDay();
                if ($request->tenure === 'senior') {
                    $query->whereNotNull('join_date')->where('join_date', '<=', $today->copy()->subYears(3));
                } elseif ($request->tenure === 'middle') {
                    $query->whereNotNull('join_date')->whereBetween('join_date', [$today->copy()->subYears(3), $today->copy()->subYear()]);
                } elseif ($request->tenure === 'junior') {
                    $query->whereNotNull('join_date')->whereBetween('join_date', [$today->copy()->subYear(), $today->copy()->subMonths(3)]);
                } elseif ($request->tenure === 'new') {
                    $query->whereNotNull('join_date')->where('join_date', '>=', $today->copy()->subMonths(3));
                } elseif ($request->tenure === 'unset') {
                    $query->whereNull('join_date');
                }
            }
        }

        $employees = $query->get();
        $count = $employees->count();

        if ($count === 0) {
            return redirect()->back()->with('error', 'Tidak ada data karyawan yang cocok untuk dihapus.');
        }

        $deleteUsers = $request->boolean('delete_users', false);

        \DB::transaction(function () use ($employees, $deleteUsers) {
            foreach ($employees as $employee) {
                if ($employee->photo && \Illuminate\Support\Facades\Storage::disk('public')->exists($employee->photo)) {
                    \Illuminate\Support\Facades\Storage::disk('public')->delete($employee->photo);
                }

                if ($deleteUsers && !empty($employee->email)) {
                    $user = \App\Models\User::where('email', $employee->email)->first();
                    if ($user && $user->id !== auth()->id() && !$user->hasRole('admin')) {
                        $user->delete();
                    }
                }

                $employee->delete();
            }
        });

        return redirect()->route('employees.index')->with('success', "{$count} data karyawan berhasil dihapus.");
    }

    public function resign(\App\Models\Employee $employee, Request $request)
    {
        if (auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->can('hr_employees_resign') && !auth()->user()->can('hr_employees_update')) {
            return redirect()->back()->with('error', 'Anda tidak memiliki hak akses untuk memproses karyawan resign.');
        }
        $this->authorizeEmployeeScope($employee);

        $validated = $request->validate([
            'resign_date' => 'required|date',
            'resign_reason' => 'required|string|max:255',
            'resign_notes' => 'nullable|string|max:1000',
            'deactivate_user' => 'nullable|boolean',
            'clean_schedules' => 'nullable|boolean',
        ]);

        \DB::transaction(function () use ($employee, $validated) {
            $employee->update([
                'status' => 'resigned',
                'resign_date' => $validated['resign_date'],
                'resign_reason' => $validated['resign_reason'],
                'resign_notes' => $validated['resign_notes'] ?? null,
            ]);

            // Deactivate associated User login (match email case-insensitive, phone, atau nama)
            $deactivateUser = $validated['deactivate_user'] ?? true;
            if ($deactivateUser) {
                $user = $this->findLinkedUserForEmployee($employee);
                if ($user && $user->id !== auth()->id() && !$user->hasRole('admin')) {
                    $user->update([
                        'is_active' => false,
                        'is_on_duty' => false,
                    ]);
                }
            }

            // Lepas dari keanggotaan Tim Khusus agar tidak muncul di matriks presensi khusus
            \App\Models\SpecialTeamMember::where('employee_id', $employee->id)->delete();

            // Clean upcoming work schedules
            $cleanSchedules = $validated['clean_schedules'] ?? true;
            if ($cleanSchedules) {
                \App\Models\WorkSchedule::where('employee_id', $employee->id)
                    ->where('date', '>=', $validated['resign_date'])
                    ->delete();
            }
        });

        return redirect()->back()->with('success', "Karyawan {$employee->name} berhasil ditandai Resign. Akun login telah dinonaktifkan dan jadwal mendatang telah disesuaikan.");
    }

    public function reactivate(\App\Models\Employee $employee, Request $request)
    {
        if (auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->can('hr_employees_reactivate') && !auth()->user()->can('hr_employees_update')) {
            return redirect()->back()->with('error', 'Anda tidak memiliki hak akses untuk mengaktifkan kembali karyawan.');
        }
        $this->authorizeEmployeeScope($employee);

        \DB::transaction(function () use ($employee, $request) {
            $employee->update([
                'status' => 'active',
                'resign_date' => null,
                'resign_reason' => null,
                'resign_notes' => null,
            ]);

            // Reactivate user if exists
            $user = $this->findLinkedUserForEmployee($employee);
            if ($user) {
                $user->update([
                    'is_active' => true,
                ]);
            }
        });

        return redirect()->back()->with('success', "Karyawan {$employee->name} berhasil diaktifkan kembali.");
    }

    /**
     * Map posisi pekerjaan HR ke kode role sistem APM2
     */
    public static function mapPositionToRole(?string $pos): string
    {
        $p = strtolower(trim((string) $pos));
        if ($p === '') {
            return 'cs';
        }
        if ((str_contains($p, 'admin') && (str_contains($p, 'cs') || str_contains($p, 'customer'))) || $p === 'admin/cs' || $p === 'admin / cs') {
            return 'admin cs';
        }
        if (str_contains($p, 'collector') || str_contains($p, 'kolektor')) {
            return 'collector';
        }
        if (str_contains($p, 'teknisi') || str_contains($p, 'tim serbu') || str_contains($p, 'infrastruktur')) {
            return 'teknisi';
        }
        if (str_contains($p, 'maintenance')) {
            return 'maintenance';
        }
        if (str_contains($p, 'hrd') && (str_contains($p, 'finance') || str_contains($p, 'keuangan'))) {
            return 'hrd & finance';
        }
        if (str_contains($p, 'finance') || str_contains($p, 'keuangan') || str_contains($p, 'kasir')) {
            return 'finance';
        }
        if (str_contains($p, 'hrd')) {
            return 'hrd';
        }
        if (str_contains($p, 'noc')) {
            return 'noc';
        }
        if (str_contains($p, 'sales') || str_contains($p, 'marketing')) {
            return 'sales';
        }
        if (str_contains($p, 'manajer') || str_contains($p, 'manager')) {
            return 'manager';
        }
        if (str_contains($p, 'customer care') || $p === 'cs') {
            return 'cs';
        }
        if (str_contains($p, 'staff administrasi') || str_contains($p, 'administrasi')) {
            return 'staff administrasi';
        }
        if (str_contains($p, 'super admin') || $p === 'admin') {
            return 'admin';
        }
        return $p ?: 'karyawan';
    }
}
