<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Area;
use App\Models\Employee;
use App\Models\Customer;
use App\Models\AffiliateProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;

class UserController extends Controller
{
    /**
     * Display a listing of the users.
     */
    public function index(Request $request): Response
    {
        $search = $request->query('search');
        $role = $request->query('role');
        $status = $request->query('status'); // 'all', 'active', 'inactive', 'on_duty'
        $areaId = $request->query('area_id');
        $type = $request->query('type'); // 'all', 'staff', 'customer'

        $actor = auth()->user();
        $actorIsHoldingSuperAdmin = $actor && method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin();
        $hideOwnerMitra = !$actorIsHoldingSuperAdmin;
        $ownerMitraRoleName = \App\Services\MitraRoleDefaultsService::OWNER_MITRA_ROLE;

        $users = User::forCurrentCompany()
            ->with(['area', 'roles'])
            ->when($hideOwnerMitra, function ($query) use ($ownerMitraRoleName) {
                $query->where(function ($q) use ($ownerMitraRoleName) {
                    $q->whereNull('role')
                      ->orWhereRaw('LOWER(TRIM(role)) != ?', [$ownerMitraRoleName]);
                })->whereDoesntHave('roles', function ($rq) use ($ownerMitraRoleName) {
                    $rq->whereRaw('LOWER(TRIM(name)) = ?', [$ownerMitraRoleName]);
                });
            })
            ->when($search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%")
                      ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($role, function ($query, $role) {
                $query->where('role', $role);
            })
            ->when($areaId, function ($query, $areaId) {
                $query->where('area_id', $areaId);
            })
            ->when($status, function ($query, $status) {
                if ($status === 'active') {
                    $query->where('is_active', true);
                } elseif ($status === 'inactive') {
                    $query->where('is_active', false);
                } elseif ($status === 'on_duty') {
                    $query->where('is_on_duty', true);
                }
            })
            ->when($type === 'staff', function ($query) {
                $query->where('role', '!=', 'customer');
            })
            ->when($type === 'customer', function ($query) {
                $query->where('role', 'customer');
            })
            // Filter out corrupted users with empty name or '-'
            ->where(function ($q) {
                $q->where('name', '!=', '-')
                  ->where('email', 'not like', '@%');
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $baseStats = User::forCurrentCompany()
            ->when($hideOwnerMitra, function ($query) use ($ownerMitraRoleName) {
                $query->where(function ($q) use ($ownerMitraRoleName) {
                    $q->whereNull('role')
                      ->orWhereRaw('LOWER(TRIM(role)) != ?', [$ownerMitraRoleName]);
                })->whereDoesntHave('roles', function ($rq) use ($ownerMitraRoleName) {
                    $rq->whereRaw('LOWER(TRIM(name)) = ?', [$ownerMitraRoleName]);
                });
            })
            ->where('name', '!=', '-')
            ->where('email', 'not like', '@%');

        $stats = [
            'total' => (clone $baseStats)->count(),
            'active' => (clone $baseStats)->where('is_active', true)->count(),
            'inactive' => (clone $baseStats)->where('is_active', false)->count(),
            'on_duty' => (clone $baseStats)->where('is_on_duty', true)->count(),
            'teknisi' => (clone $baseStats)
                ->where(function ($q) {
                    $q->where('role', 'like', '%teknisi%')
                      ->orWhere('role', 'like', '%maintenance%')
                      ->orWhere('role', 'like', '%infrastruktur%');
                })->count(),
            'admin' => (clone $baseStats)
                ->where(function ($q) {
                    $q->where('role', 'like', '%admin%')
                      ->orWhere('role', 'like', '%manager%');
                })->count(),
        ];

        // Fetch roles isolated by Holding vs Mitra
        $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();
        $activeCompany = \App\Models\Company::find($activeCompanyId);
        $isMitra = $activeCompanyId > 1 || ($activeCompany && !$activeCompany->is_holding);

        if ($isMitra) {
            \App\Services\MitraRoleDefaultsService::seedAllDefaultRolesForCompany($activeCompanyId, false);
            $spatieRoles = \App\Models\Role::forCurrentCompany()
                ->orderBy('name')
                ->pluck('name')
                ->map(fn ($r) => strtolower(trim((string) $r)))
                ->all();
            $existingUserRoles = User::forCurrentCompany()
                ->whereNotNull('role')
                ->whereNotIn(DB::raw('LOWER(TRIM(role))'), ['customer', 'pelanggan', 'reseller'])
                ->pluck('role')
                ->map(fn ($r) => strtolower(trim((string) $r)))
                ->filter()
                ->all();
            $allRoles = array_values(array_unique(array_merge(
                \App\Services\MitraRoleDefaultsService::MITRA_CORE_ROLES,
                $spatieRoles,
                $existingUserRoles
            )));
            if (!$actorIsHoldingSuperAdmin) {
                $allRoles = array_values(array_filter(
                    $allRoles,
                    fn ($r) => strtolower(trim((string) $r)) !== \App\Services\MitraRoleDefaultsService::OWNER_MITRA_ROLE
                ));
            }
        } else {
            $spatieRoles = \App\Models\Role::forCurrentCompany()->orderBy('name')->pluck('name')->toArray();
            $presetRoles = ['admin', 'hrd & finance', 'hrd', 'finance', 'manager', 'noc', 'kepala teknisi', 'teknisi', 'teknisi-2', 'teknisi tim serbu', 'maintenance', 'maintenance-1', 'infrastruktur', 'cs', 'admin cs', 'staff administrasi', 'sales', 'collector', 'kolektor', 'kolektor & sales', 'affiliate', 'marketing', 'gudang', 'reseller', 'customer'];
            $allRoles = array_values(array_unique(array_merge($spatieRoles, $presetRoles)));
        }
        sort($allRoles);

        // Fetch active employees for easy selection / sync
        $employees = Employee::where(function ($q) {
                $q->where('status', '!=', 'resigned')->orWhereNull('status');
            })
            ->orderBy('name')
            ->get(['id', 'name', 'iak_number', 'email', 'phone', 'position', 'area_id', 'allowed_attendance_areas', 'base_salary']);

        $empByEmail = $employees->filter(fn($e) => !empty($e->email))
            ->keyBy(fn($e) => mb_strtolower(trim((string) $e->email)));
        $empByName = $employees->filter(fn($e) => !empty($e->name))
            ->keyBy(fn($e) => mb_strtolower(trim((string) $e->name)));

        $users->getCollection()->transform(function (User $u) use ($empByEmail, $empByName, $actorIsHoldingSuperAdmin) {
            $eKey = mb_strtolower(trim((string) $u->email));
            $nKey = mb_strtolower(trim((string) $u->name));
            $linkedEmp = ($eKey && isset($empByEmail[$eKey]))
                ? $empByEmail[$eKey]
                : (($nKey && isset($empByName[$nKey])) ? $empByName[$nKey] : null);

            $u->employee_id = $linkedEmp?->id;
            $u->employee_position = $linkedEmp?->position;
            $u->employee_iak = $linkedEmp?->iak_number;
            $isTargetOwnerMitra = method_exists($u, 'isOwnerMitra') && $u->isOwnerMitra();
            $u->is_owner_mitra = $isTargetOwnerMitra;
            $u->can_manage = $actorIsHoldingSuperAdmin || (!$isTargetOwnerMitra && (int) $u->id !== 1);
            if (empty($u->phone) && !empty($linkedEmp?->phone)) {
                $u->phone = $linkedEmp->phone;
            }
            if ((float) $u->base_salary <= 0 && $linkedEmp && (float) $linkedEmp->base_salary > 0) {
                $u->base_salary = (float) $linkedEmp->base_salary;
            }
            return $u;
        });

        return Inertia::render('Users/Index', [
            'users' => $users,
            'stats' => $stats,
            'areas' => Area::orderBy('name')->get(['id', 'name']),
            'roles' => $allRoles,
            'employees' => $employees,
            'filters' => $request->only(['search', 'role', 'status', 'area_id', 'type']),
            'isHoldingSuperAdmin' => $actorIsHoldingSuperAdmin,
        ]);
    }

    /**
     * Store a newly created user in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $targetCompanyId = (int) (session('active_company_id') && session('active_company_id') !== 'all'
            ? session('active_company_id')
            : (auth()->user()?->company_id ?: 1));
        $areaExistsRule = Rule::exists('areas', 'id')->where(function ($q) use ($targetCompanyId) {
            if ($targetCompanyId === 1) {
                $q->where(fn ($sub) => $sub->where('company_id', 1)->orWhereNull('company_id'));
            } else {
                $q->where('company_id', $targetCompanyId);
            }
        });

        $validated = $request->validate([
            'name' => 'required|string|min:2|max:255',
            'email' => 'required|string|email|max:255|unique:users,email',
            'phone' => 'nullable|string|max:30',
            'password' => 'required|string|min:8',
            'role' => 'required|string|max:50',
            'area_id' => ['nullable', $areaExistsRule],
            'is_active' => 'boolean',
            'accessible_areas' => 'nullable|array',
            'accessible_areas.*' => [$areaExistsRule],
        ]);

        $cleanPhone = User::sanitizePhone($validated['phone'] ?? null);
        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'phone')) {
            $validated['phone'] = $cleanPhone;
        } else {
            unset($validated['phone']);
        }

        $validated['name'] = trim($validated['name']);
        if ($validated['name'] === '-' || strlen($validated['name']) < 2) {
            return back()->withErrors(['name' => 'Nama pengguna tidak valid.']);
        }

        $validated['role'] = strtolower(trim($validated['role']));
        $actor = auth()->user();
        $actorIsAdmin = $actor && ($actor->isAdmin() || (method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin()));
        $actorIsHoldingSuperAdmin = $actor && method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin();
        if ($validated['role'] === \App\Services\MitraRoleDefaultsService::OWNER_MITRA_ROLE && !$actorIsHoldingSuperAdmin) {
            abort(403, 'Hanya Super Admin Holding Pusat yang diizinkan membuat akun Owner / Full Mitra.');
        }
        if (!$actorIsAdmin && in_array($validated['role'], ['admin', 'owner mitra', 'superadmin', 'super admin', 'super-admin'], true)) {
            abort(403, 'Hanya Administrator yang diizinkan membuat akun dengan role Administrator.');
        }

        $validated['password'] = Hash::make($validated['password']);
        $validated['is_active'] = $request->boolean('is_active', true);
        $validated['accessible_areas'] = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('accessible_areas', [])))));
        $validated['job_position'] = ucwords($validated['role']);

        if (empty($validated['company_id'])) {
            $switchCompanyId = session('active_company_id');
            if ($switchCompanyId && $switchCompanyId !== 'all') {
                $validated['company_id'] = (int) $switchCompanyId;
            } elseif (auth()->check() && auth()->user()->company_id) {
                $validated['company_id'] = (int) auth()->user()->company_id;
            } else {
                $validated['company_id'] = 1;
            }
        }

        $user = User::create($validated);

        // Sinkronisasi otomatis ke Data Karyawan (Employee) untuk akun staf internal
        if (!in_array($validated['role'], ['customer', 'pelanggan', 'reseller', 'biller', 'affiliate'], true)
            && \Illuminate\Support\Facades\Schema::hasTable('employees')) {
            try {
                $userCompanyId = (int) ($user->company_id ?: 1);
                $existingEmp = Employee::withoutGlobalScopes()
                    ->where(function ($q) use ($userCompanyId) {
                        if ($userCompanyId === 1) {
                            $q->where('company_id', 1)->orWhereNull('company_id');
                        } else {
                            $q->where('company_id', $userCompanyId);
                        }
                    })
                    ->where(function ($q) use ($user) {
                        $q->where('email', $user->email)
                          ->orWhereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim((string) $user->name))]);
                    })
                    ->first();

                $positionLabel = match ($validated['role']) {
                    'admin cs' => 'Admin / CS',
                    'noc' => 'NOC',
                    default => ucwords($validated['role']),
                };
                // Akses Multi-Area (users.accessible_areas) khusus untuk hak akses data aplikasi,
                // TERPISAH dari Kunci Lokasi Absen Reguler (employees.allowed_attendance_areas).
                $defaultAttendanceAreas = $user->area_id ? [(int) $user->area_id] : [];

                if ($existingEmp) {
                    $empPatch = [
                        'email' => $user->email,
                    ];
                    if (empty($existingEmp->area_id) && $user->area_id) {
                        $empPatch['area_id'] = $user->area_id;
                    }
                    if ($cleanPhone) {
                        $empPatch['phone'] = $cleanPhone;
                    }
                    $existingEmp->update($empPatch);
                } else {
                    Employee::withoutGlobalScopes()->create([
                        'company_id' => $userCompanyId,
                        'name' => $user->name,
                        'email' => $user->email,
                        'phone' => $cleanPhone,
                        'position' => $positionLabel,
                        'area_id' => $user->area_id,
                        'allowed_attendance_areas' => $defaultAttendanceAreas,
                        'status' => 'active',
                    ]);
                }
            } catch (\Throwable $empSyncEx) {
                Log::warning('Auto employee sync warning on user store: ' . $empSyncEx->getMessage());
            }
        }
        
        // Assign Spatie role & clear cache
        try {
            $userCompanyId = (int) ($user->company_id ?: 1);
            $roleModel = \App\Services\MitraRoleDefaultsService::findOrProvisionRole(
                $userCompanyId,
                (string) $validated['role'],
                true
            );

            $user->syncRoles([$roleModel]);
            app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
            \Illuminate\Support\Facades\Cache::put('inertia_rbac_ver', time(), 86400);
        } catch (\Throwable $e) {
            Log::warning('Spatie role sync warning on user store: ' . $e->getMessage());
        }

        return redirect()->route('users.index')->with('success', "User '{$user->name}' berhasil ditambahkan.");
    }

    /**
     * Update the specified user in storage.
     */
    public function update(Request $request, $id): RedirectResponse
    {
        $user = $id instanceof User ? $id : User::forCurrentCompany()->findOrFail($id);

        $userCompanyScopeId = (int) ($user->company_id ?: 1);
        $areaExistsRule = Rule::exists('areas', 'id')->where(function ($q) use ($userCompanyScopeId) {
            if ($userCompanyScopeId === 1) {
                $q->where(fn ($sub) => $sub->where('company_id', 1)->orWhereNull('company_id'));
            } else {
                $q->where('company_id', $userCompanyScopeId);
            }
        });

        $validated = $request->validate([
            'name' => 'required|string|min:2|max:255',
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'phone' => 'nullable|string|max:30',
            'password' => 'nullable|string|min:8',
            'role' => 'required|string|max:50',
            'area_id' => ['nullable', $areaExistsRule],
            'base_salary' => 'nullable|numeric|min:0',
            'is_active' => 'boolean',
            'accessible_areas' => 'nullable|array',
            'accessible_areas.*' => [$areaExistsRule],
        ]);

        $hasPhoneInput = $request->exists('phone');
        $cleanUpdatePhone = $hasPhoneInput ? User::sanitizePhone($validated['phone'] ?? null) : null;
        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'phone') && $hasPhoneInput) {
            $validated['phone'] = $cleanUpdatePhone;
        } else {
            unset($validated['phone']);
        }

        $oldEmail = $user->email;
        $oldName = $user->name;

        $validated['name'] = trim($validated['name']);
        if ($validated['name'] === '-' || strlen($validated['name']) < 2) {
            return back()->withErrors(['name' => 'Nama pengguna tidak valid.']);
        }

        $validated['role'] = strtolower(trim($validated['role']));
        $actor = auth()->user();
        $actorIsAdmin = $actor && ($actor->isAdmin() || (method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin()));
        $actorIsHoldingSuperAdmin = $actor && method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin();

        // Cegah non-Super Admin mengubah akun Super Admin utama (termasuk password & email)
        if ($user->id === 1 && !$actorIsHoldingSuperAdmin) {
            abort(403, 'Akun Super Admin utama hanya dapat diubah oleh Super Admin Holding.');
        }

        // Kunci akun Owner / Full Mitra agar hanya Super Admin Holding Pusat yang dapat mengedit atau menetapkan role Owner Mitra
        $targetIsOwnerMitra = method_exists($user, 'isOwnerMitra') && $user->isOwnerMitra();
        if (($targetIsOwnerMitra || $validated['role'] === \App\Services\MitraRoleDefaultsService::OWNER_MITRA_ROLE) && !$actorIsHoldingSuperAdmin) {
            abort(403, 'Akun Owner / Full Mitra terkunci dan hanya dapat diubah oleh Super Admin Holding Pusat.');
        }

        // Cegah non-admin mempromosikan diri sendiri/user lain menjadi Administrator atau mengubah akun Admin
        $targetIsAdmin = in_array(strtolower(trim((string) $user->role)), ['admin', 'owner mitra', 'superadmin', 'super admin', 'super-admin'], true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'owner mitra', 'super admin', 'superadmin', 'super-admin']));
        if (!$actorIsAdmin && ($targetIsAdmin || in_array($validated['role'], ['admin', 'owner mitra', 'superadmin', 'super admin', 'super-admin'], true))) {
            abort(403, 'Anda tidak memiliki hak untuk menetapkan atau mengubah akun Administrator.');
        }

        // Cegah admin menonaktifkan akun sendiri
        if (auth()->id() === $user->id && $request->has('is_active') && !$request->boolean('is_active')) {
            return back()->withErrors(['is_active' => 'Anda tidak dapat menonaktifkan akun yang sedang login.']);
        }

        // Cegah super admin utama diubah rolenya menjadi non-admin
        if ($user->id === 1 && $validated['role'] !== 'admin') {
            return back()->withErrors(['role' => 'Role Super Admin utama tidak dapat diubah.']);
        }

        if (!empty($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }

        $validated['is_active'] = $request->boolean('is_active', true);
        $validated['accessible_areas'] = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('accessible_areas', [])))));
        $validated['job_position'] = ucwords($validated['role']);
        if ($request->filled('base_salary')) {
            $validated['base_salary'] = (float) $request->input('base_salary', 0);
        } else {
            unset($validated['base_salary']);
        }

        $user->update($validated);

        // Sinkronisasi 2 arah ke Data Karyawan (Employee) jika user ini adalah staf/karyawan
        if ($validated['role'] !== 'customer') {
            $emp = Employee::where(function ($q) use ($oldEmail, $user, $oldName) {
                $q->where('email', $oldEmail)
                  ->orWhere('email', $user->email)
                  ->orWhereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim((string) $oldName))]);
            })->first();

            if ($emp) {
                // Sinkronisasi identitas dasar saja.
                // JANGAN menimpa area_id penempatan karyawan yang sudah ada atau allowed_attendance_areas (kunci lokasi absen)
                // karena Akses Multi-Area di Manajemen Pengguna khusus mengatur scope data aplikasi.
                $empUpdate = [
                    'name' => $user->name,
                    'email' => $user->email,
                ];
                if (empty($emp->area_id) && $user->area_id) {
                    $empUpdate['area_id'] = $user->area_id;
                }
                if ($hasPhoneInput) {
                    $empUpdate['phone'] = $cleanUpdatePhone;
                }
                if (isset($validated['base_salary'])) {
                    $empUpdate['base_salary'] = (float) $validated['base_salary'];
                }
                $emp->update($empUpdate);
            }
        }
        
        // Sync Spatie role & clear cache
        try {
            $userCompanyId = (int) ($user->company_id ?: 1);
            $roleModel = \App\Services\MitraRoleDefaultsService::findOrProvisionRole(
                $userCompanyId,
                (string) $validated['role'],
                true
            );

            $user->syncRoles([$roleModel]);
            app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
            \Illuminate\Support\Facades\Cache::put('inertia_rbac_ver', time(), 86400);
        } catch (\Throwable $e) {
            Log::warning('Spatie role sync warning on user update: ' . $e->getMessage());
        }

        return redirect()->route('users.index')->with('success', "Data user '{$user->name}' berhasil diperbarui.");
    }

    /**
     * Toggle status aktif user
     */
    public function toggleActive($id): RedirectResponse
    {
        $user = $id instanceof User ? $id : User::forCurrentCompany()->findOrFail($id);

        $actor = auth()->user();
        $actorIsAdmin = $actor && ($actor->isAdmin() || (method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin()));
        $actorIsHoldingSuperAdmin = $actor && method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin();
        $targetIsOwnerMitra = method_exists($user, 'isOwnerMitra') && $user->isOwnerMitra();
        if ($targetIsOwnerMitra && !$actorIsHoldingSuperAdmin) {
            abort(403, 'Akun Owner / Full Mitra terkunci dan hanya dapat diubah statusnya oleh Super Admin Holding Pusat.');
        }
        $targetIsAdmin = in_array(strtolower(trim((string) $user->role)), ['admin', 'owner mitra', 'superadmin', 'super admin', 'super-admin'], true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'owner mitra', 'super admin', 'superadmin', 'super-admin']));
        if (!$actorIsAdmin && $targetIsAdmin) {
            abort(403, 'Anda tidak memiliki hak untuk mengubah status akun Administrator.');
        }

        // Prevent deactivating own account
        if (auth()->id() === $user->id) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }

        // Prevent deactivating primary super admin
        if ($user->id === 1 || in_array(strtolower($user->email), ['admin@isp.local', 'administrator@apm.com'])) {
            return back()->with('error', 'Akun Super Admin utama tidak dapat dinonaktifkan.');
        }

        $user->is_active = !$user->is_active;
        $user->save();

        \Illuminate\Support\Facades\Cache::put('inertia_rbac_ver', time(), 86400);

        $statusText = $user->is_active ? 'diaktifkan' : 'dinonaktifkan';
        return back()->with('success', "User '{$user->name}' berhasil {$statusText}.");
    }

    /**
     * Toggle status on duty for a specific user (admin action)
     */
    public function toggleUserDuty($id): RedirectResponse
    {
        $user = $id instanceof User ? $id : User::forCurrentCompany()->findOrFail($id);

        $actor = auth()->user();
        $actorIsHoldingSuperAdmin = $actor && method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin();
        $targetIsOwnerMitra = method_exists($user, 'isOwnerMitra') && $user->isOwnerMitra();
        if (($targetIsOwnerMitra || (int) $user->id === 1) && !$actorIsHoldingSuperAdmin) {
            abort(403, 'Akun Owner / Full Mitra terkunci dan hanya dapat dikelola oleh Super Admin Holding Pusat.');
        }

        $user->is_on_duty = !$user->is_on_duty;
        $user->save();

        $statusText = $user->is_on_duty ? 'ON DUTY' : 'OFF DUTY';
        return back()->with('success', "Status tugas user '{$user->name}' diubah menjadi {$statusText}.");
    }

    /**
     * Remove the specified user from storage.
     */
    public function destroy($id): RedirectResponse
    {
        $user = $id instanceof User ? $id : User::forCurrentCompany()->findOrFail($id);

        $actor = auth()->user();
        $actorIsAdmin = $actor && ($actor->isAdmin() || (method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin()));
        $actorIsHoldingSuperAdmin = $actor && method_exists($actor, 'isSuperAdmin') && $actor->isSuperAdmin();
        $targetIsOwnerMitra = method_exists($user, 'isOwnerMitra') && $user->isOwnerMitra();
        if ($targetIsOwnerMitra && !$actorIsHoldingSuperAdmin) {
            abort(403, 'Akun Owner / Full Mitra terkunci dan hanya dapat dihapus oleh Super Admin Holding Pusat.');
        }
        $targetIsAdmin = in_array(strtolower(trim((string) $user->role)), ['admin', 'owner mitra', 'superadmin', 'super admin', 'super-admin'], true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'owner mitra', 'super admin', 'superadmin', 'super-admin']));
        if (!$actorIsAdmin && $targetIsAdmin) {
            abort(403, 'Anda tidak memiliki hak untuk menghapus akun Administrator.');
        }

        // 1. Cegah menghapus user sendiri
        if (auth()->id() === $user->id) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        // 2. Cegah menghapus Super Admin utama
        if ($user->id === 1 || in_array(strtolower($user->email), ['admin@isp.local', 'administrator@apm.com'])) {
            return back()->with('error', 'Akun Super Admin utama tidak dapat dihapus.');
        }

        // 3. Cegah menghapus admin terakhir di perusahaan aktif jika hanya tersisa 1 admin aktif
        if ($user->hasRole('admin') && User::forCurrentCompany()->role('admin')->count() <= 1) {
            return back()->with('error', 'Tidak dapat menghapus satu-satunya Administrator yang tersisa.');
        }

        $name = $user->name;

        try {
            DB::transaction(function () use ($user) {
                // Lepaskan relasi pelanggan sales jika ada
                Customer::where('sales_id', $user->id)->update(['sales_id' => null]);

                // Lepaskan relasi user pada customer portal jika ada
                Customer::where('user_id', $user->id)->update(['user_id' => null]);

                // Lepaskan relasi karyawan jika ada
                Employee::where('user_id', $user->id)->update(['user_id' => null]);

                // Lepaskan profil afiliasi jika ada
                AffiliateProfile::where('user_id', $user->id)->delete();

                // Lepaskan Spatie roles & permissions
                $user->roles()->detach();
                $user->permissions()->detach();

                // Hapus user
                $user->delete();
            });

            app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
            \Illuminate\Support\Facades\Cache::put('inertia_rbac_ver', time(), 86400);

            return back()->with('success', "User '{$name}' berhasil dihapus.");
        } catch (\Throwable $e) {
            Log::error("Gagal menghapus user {$user->id}: " . $e->getMessage());
            return back()->with('error', "User '{$name}' tidak dapat dihapus karena masih terhubung dengan riwayat operasional (tiket/transaksi/log). Disarankan untuk menonaktifkan status akun.");
        }
    }

    /**
     * Toggle status on duty for authenticated user
     */
    public function toggleDuty(Request $request)
    {
        $user = $request->user();
        if ($user) {
            $user->is_on_duty = !$user->is_on_duty;
            $user->save();
        }
        
        return back();
    }

    /**
     * Ambil preferensi polling NOC per akun agar sinkron di seluruh perangkat/browser.
     */
    public function getNocPreferences(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            abort(401);
        }

        return response()->json([
            'mitra_poll' => $user->getNocPollSyncMeta('mitra_poll_sec', 15),
            'realtime_poll' => $user->getNocPollSyncMeta('realtime_poll_sec', 30),
        ]);
    }

    /**
     * Simpan preferensi polling NOC per akun ke database (sinkron untuk semua sesi akun yang sama).
     */
    public function updateNocPreferences(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            abort(401);
        }

        $validated = $request->validate([
            'key' => ['required', 'string', 'in:mitra_poll_sec,realtime_poll_sec'],
            'value' => ['required', 'integer', 'in:0,5,15,30,60'],
        ]);

        $key = (string) $validated['key'];
        $val = (int) $validated['value'];
        $meta = $user->setNocPollInterval($key, $val);

        return response()->json([
            'success' => true,
            'key' => $key,
            'sync_poll' => $meta,
        ]);
    }

    /**
     * Ubah password login milik pengguna yang sedang login (Area Pelanggan & Client Area Reseller).
     */
    public function updateOwnPassword(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Sesi login tidak ditemukan. Silakan login kembali.',
            ], 401);
        }

        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:6', 'max:128', 'confirmed'],
        ], [
            'current_password.required' => 'Password saat ini wajib diisi.',
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password baru minimal 6 karakter.',
            'password.max' => 'Password baru maksimal 128 karakter.',
            'password.confirmed' => 'Konfirmasi password baru tidak cocok.',
        ]);

        if (!Hash::check($validated['current_password'], (string) $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Password saat ini tidak sesuai.',
                'errors' => [
                    'current_password' => ['Password saat ini tidak sesuai.'],
                ],
            ], 422);
        }

        if (Hash::check($validated['password'], (string) $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Password baru tidak boleh sama dengan password saat ini.',
                'errors' => [
                    'password' => ['Password baru tidak boleh sama dengan password saat ini.'],
                ],
            ], 422);
        }

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'remember_token' => \Illuminate\Support\Str::random(60),
        ])->save();

        if ($request->hasSession()) {
            $request->session()->put('password_hash_web', $user->getAuthPassword());
            $request->session()->regenerate();
        }

        try {
            \App\Models\AuditLog::createLog(
                'Ubah Password Login Mandiri',
                'User',
                ['user_id' => $user->id, 'email' => $user->email],
                ['password_updated' => true],
                "Pengguna {$user->name} ({$user->email}) mengubah password login akun secara mandiri."
            );
        } catch (\Throwable $e) {
            Log::warning('[UserController::updateOwnPassword] AuditLog error: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Password login akun Anda berhasil diperbarui. Gunakan password baru untuk login berikutnya.',
        ]);
    }
}
