<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Employee;
use App\Models\Position;
use App\Models\RosterPattern;
use App\Models\Shift;
use App\Models\WorkSchedule;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class WorkScheduleController extends Controller
{
    /**
     * Status roster teknisi pada satu tanggal untuk penjadwalan PGK, PGS, dan PGJ.
     * Status tetap informatif: kepala teknisi masih dapat memilihnya saat kondisi darurat.
     */
    public function technicianAvailability(Request $request): JsonResponse
    {
        $user = $request->user();
        $canSchedule = $user && (
            $user->isAdmin()
            || $user->can('menu_pgk_jadwal')
            || $user->can('menu_pgs_jadwal')
            || $user->can('menu_pgj_jadwal')
            || $user->can('pgk_manage')
            || $user->can('pgs_manage')
            || $user->can('pgj_manage')
        );
        abort_unless($canSchedule, 403);

        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'technician_ids' => ['required', 'array', 'max:250'],
            'technician_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ]);

        $technicians = \App\Models\User::query()
            ->forCurrentCompany()
            ->with('employee:id,email')
            ->whereIn('id', $validated['technician_ids'])
            ->get(['id', 'email']);

        $employeeIds = $technicians->pluck('employee.id')->filter()->values();
        $schedulesByEmployee = WorkSchedule::query()
            ->whereDate('date', $validated['date'])
            ->whereIn('employee_id', $employeeIds)
            ->get(['employee_id', 'status'])
            ->keyBy('employee_id');

        $labels = [
            'off' => 'Libur',
            'leave' => 'Cuti',
            'sick' => 'Sakit',
            'sick_with_cert' => 'Sakit',
            'sick_no_cert' => 'Sakit',
            'permit' => 'Izin',
            'alpha' => 'Alpha',
        ];

        $availability = $technicians->mapWithKeys(function ($technician) use ($schedulesByEmployee, $labels) {
            $schedule = $technician->employee
                ? $schedulesByEmployee->get($technician->employee->id)
                : null;
            $status = strtolower((string) ($schedule?->status ?? ''));
            $isUnavailable = array_key_exists($status, $labels);

            return [(string) $technician->id => [
                'is_unavailable' => $isUnavailable,
                'status' => $status ?: null,
                'status_label' => $isUnavailable ? $labels[$status] : null,
            ]];
        });

        return response()->json([
            'date' => $validated['date'],
            'technicians' => $availability,
        ]);
    }

    /**
     * Halaman Utama Jadwal Kerja & Roster Shift
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        if ($user && !$user->hasRole('admin') && !$user->can('menu_work_schedules') && !$user->can('menu_shifts')) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuka Jadwal Kerja & Roster Shift.');
        }

        $month = $request->query('month', Carbon::now()->format('Y-m'));
        
        try {
            $currentMonth = Carbon::parse($month . '-01');
        } catch (\Exception $e) {
            $month = Carbon::now()->format('Y-m');
            $currentMonth = Carbon::parse($month . '-01');
        }

        $daysInMonth = $currentMonth->daysInMonth;
        $dayNamesIndo = [
            0 => 'MIN',
            1 => 'SEN',
            2 => 'SEL',
            3 => 'RAB',
            4 => 'KAM',
            5 => 'JUM',
            6 => 'SAB',
        ];

        $days = [];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $dateObj = $currentMonth->copy()->day($d);
            $dayOfWeek = $dateObj->dayOfWeek;
            $days[] = [
                'day' => $d,
                'date' => $dateObj->format('Y-m-d'),
                'day_name' => $dayNamesIndo[$dayOfWeek],
                'is_sunday' => $dayOfWeek === 0,
                'is_today' => $dateObj->isToday(),
            ];
        }

        // Query Employees dengan eager load area & shift (Hanya Karyawan Aktif)
        $employeeQuery = Employee::with(['area', 'shift'])->activeOnly();

        // Terapkan Scope Hak Akses Jadwal Roster (all, area, own)
        \App\Services\DataScopeService::applyWorkScheduleEmployeeScope($employeeQuery, $user);

        if ($request->filled('branch') || $request->filled('area')) {
            $branchVal = $request->branch ?? $request->area;
            if (is_numeric($branchVal)) {
                $employeeQuery->where('area_id', $branchVal);
            } else {
                $employeeQuery->where(function ($q) use ($branchVal) {
                    $q->where('branch', $branchVal)
                      ->orWhereHas('area', function ($sq) use ($branchVal) {
                          $sq->where('name', $branchVal);
                      });
                });
            }
        }

        if ($request->filled('position')) {
            $employeeQuery->where('position', $request->position);
        }

        if ($request->filled('search')) {
            $search = trim($request->search);
            $employeeQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('position', 'like', "%{$search}%")
                  ->orWhere('branch', 'like', "%{$search}%")
                  ->orWhereHas('area', function ($sq) use ($search) {
                      $sq->where('name', 'like', "%{$search}%");
                  });
            });
        }

        $employees = $employeeQuery->orderBy('name')->get();

        // Master Shifts Aktif
        $shifts = Shift::where('is_active', true)->orderBy('name')->get();

        // Roster Patterns
        $patterns = RosterPattern::orderBy('name')->get();

        // Jadwal pada bulan ini
        $startDateStr = $currentMonth->copy()->startOfMonth()->format('Y-m-d');
        $endDateStr = $currentMonth->copy()->endOfMonth()->format('Y-m-d');

        $schedules = WorkSchedule::with('shift')
            ->whereBetween('date', [$startDateStr, $endDateStr])
            ->whereIn('employee_id', $employees->pluck('id'))
            ->get();

        // Susun Map: [employee_id][date_string] = [shift_id, status, notes, shift_data]
        $schedulesMap = [];
        foreach ($schedules as $sched) {
            $dateStr = $sched->date->format('Y-m-d');
            $schedulesMap[$sched->employee_id][$dateStr] = [
                'id' => $sched->id,
                'employee_id' => $sched->employee_id,
                'shift_id' => $sched->shift_id,
                'shift_name' => $sched->shift?->name,
                'shift_color' => $sched->shift?->color,
                'status' => $sched->status,
                'notes' => $sched->notes,
            ];
        }

        // Statistik Cards
        $totalEmployees = $employees->count();
        $totalSchedules = 0;
        $totalOff = 0;
        $totalLeave = 0;
        $shiftCounts = [];

        foreach ($schedules as $sched) {
            $st = strtolower((string) ($sched->status ?? ''));
            if ($st === 'work' && !empty($sched->shift_id)) {
                $totalSchedules++;
                $shiftName = $sched->shift?->name ?: 'Shift Lain';
                $shiftCounts[$shiftName] = ($shiftCounts[$shiftName] ?? 0) + 1;
            } elseif ($st === 'flexible') {
                $totalSchedules++;
                $shiftCounts['Fleksibel'] = ($shiftCounts['Fleksibel'] ?? 0) + 1;
            } elseif ($st === 'off' || ($st === '' && empty($sched->shift_id))) {
                $totalOff++;
            } else {
                $totalLeave++;
            }
        }

        // Urutkan shift terbanyak menurun
        arsort($shiftCounts);

        // Ambil daftar Master Cabang (Area) dan Jabatan (Position)
        $scopeLevel = \App\Services\DataScopeService::getScopeLevel($user, 'work_schedules');
        $branchQuery = Area::orderBy('name');
        if ($user && ($scopeLevel === 'area' || $scopeLevel === 'own')) {
            $branchQuery->whereIn('id', $user->getAccessibleAreaIds());
        }
        $branches = $branchQuery->get(['id', 'name'])->map(function ($item) {
            return [
                'id' => $item->id,
                'name' => $item->name,
            ];
        });

        if ($scopeLevel === 'all') {
            // Tambahkan branch custom yang tercatat di tabel employees jika ada
            $extraBranches = Employee::whereNotNull('branch')
                ->where('branch', '!=', '')
                ->distinct()
                ->pluck('branch');
            foreach ($extraBranches as $eb) {
                if (!$branches->contains('name', $eb)) {
                    $branches->push(['id' => $eb, 'name' => $eb]);
                }
            }
        }

        // Master Jabatan (Position)
        $positions = Position::orderBy('name')->get(['id', 'name'])->map(function ($item) {
            return [
                'id' => $item->id,
                'name' => $item->name,
            ];
        });

        // Tambahkan position custom yang ada di karyawan jika belum terdaftar di master
        $extraPositions = Employee::whereNotNull('position')
            ->where('position', '!=', '')
            ->distinct()
            ->pluck('position');
        foreach ($extraPositions as $ep) {
            if (!$positions->contains('name', $ep)) {
                $positions->push(['id' => $ep, 'name' => $ep]);
            }
        }

        return Inertia::render('WorkSchedules/Index', [
            'month' => $month,
            'monthName' => $currentMonth->translatedFormat('F Y'),
            'days' => $days,
            'employees' => $employees,
            'shifts' => $shifts,
            'patterns' => $patterns,
            'schedulesMap' => $schedulesMap,
            'branches' => $branches,
            'areas' => $branches,
            'positions' => $positions,
            'scopeLevel' => $scopeLevel,
            'companyPolicy' => \App\Services\AttendanceCalculatorService::resolveCompanyAttendancePolicy(),
            'filters' => [
                'branch' => $request->branch ?? $request->area ?? '',
                'area' => $request->area ?? $request->branch ?? '',
                'position' => $request->position ?? '',
                'search' => $request->search ?? '',
            ],
            'stats' => [
                'totalEmployees' => $totalEmployees,
                'totalSchedules' => $totalSchedules,
                'totalOff' => $totalOff,
                'totalLeave' => $totalLeave,
                'shiftCounts' => $shiftCounts,
            ],
        ]);
    }

    /**
     * Helper terpadu membatasi query Employee sesuai scope Jadwal Roster (all, area, own).
     */
    protected function scopedEmployeeQuery(?\App\Models\User $user, bool $activeOnly = true)
    {
        $query = $activeOnly ? Employee::activeOnly() : Employee::query();
        return \App\Services\DataScopeService::applyWorkScheduleEmployeeScope($query, $user);
    }

    /**
     * Ambil daftar tanggal yang terkunci SK Mutasi agar tidak tertimpa generator / copy / lanjutan bulan.
     */
    protected function mutationLockedDatesMap(string $startStr, string $endStr): array
    {
        return WorkSchedule::whereBetween('date', [$startStr, $endStr])
            ->where('notes', 'like', 'SK Mutasi %')
            ->get(['employee_id', 'date'])
            ->groupBy('employee_id')
            ->map(fn ($rows) => $rows->map(fn ($r) => $r->date->format('Y-m-d'))->flip()->toArray())
            ->toArray();
    }

    /**
     * Ambil ID shift default yang valid & aktif (tanpa hardcode ID 1 yang bisa tidak ada).
     */
    protected function resolveFallbackShiftId(): ?int
    {
        return Shift::where('is_active', true)->orderBy('id')->value('id')
            ?? Shift::orderBy('id')->value('id');
    }

    /**
     * Batch simpan perubahan jadwal kalender
     */
    public function saveBatch(Request $request)
    {
        $user = auth()->user();
        if ($user && !$user->hasRole('admin') && !$user->can('work_schedules_manage')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah jadwal kerja.');
        }

        $request->validate([
            'month' => 'required|date_format:Y-m',
            'changes' => 'required|array',
            'changes.*.employee_id' => 'required|integer',
            'changes.*.date' => 'required|date_format:Y-m-d',
            'changes.*.shift_id' => 'nullable',
            'changes.*.status' => 'nullable|string|max:30',
            'changes.*.notes' => 'nullable|string|max:255',
        ]);

        $scopeLevel = \App\Services\DataScopeService::getScopeLevel($user, 'work_schedules');
        $allowedEmpLookup = array_flip(
            $this->scopedEmployeeQuery($user, false)->pluck('id')->toArray()
        );

        foreach ($request->changes as $change) {
            if (!isset($allowedEmpLookup[(int) $change['employee_id']])) {
                abort(
                    403,
                    $scopeLevel === 'own'
                        ? 'Anda hanya dapat mengubah jadwal kerja Anda sendiri.'
                        : 'Anda tidak berhak mengubah jadwal karyawan di luar area/cabang Anda.'
                );
            }
        }

        $validShifts = Shift::pluck('id')->flip()->toArray();
        $leaveOrOffStatuses = ['off', 'flexible', 'sick', 'sick_with_cert', 'sick_no_cert', 'permit', 'leave', 'alpha'];

        DB::transaction(function () use ($request, $validShifts, $leaveOrOffStatuses) {
            foreach ($request->changes as $change) {
                $employeeId = (int) $change['employee_id'];
                $date = $change['date'];
                $rawShiftId = $change['shift_id'] ?? null;
                $shiftId = (!empty($rawShiftId) && $rawShiftId !== 'OFF') ? (int) $rawShiftId : null;
                $status = strtolower(trim((string) ($change['status'] ?? '')));

                if ($rawShiftId === 'OFF') {
                    $shiftId = null;
                    $status = ($status !== '' && $status !== 'work') ? $status : 'off';
                }

                // Kosongkan cell
                if ($rawShiftId === null && $status === '') {
                    WorkSchedule::where('employee_id', $employeeId)->where('date', $date)->delete();
                    continue;
                }

                if (in_array($status, $leaveOrOffStatuses, true)) {
                    $shiftId = null;
                } else {
                    if (!$shiftId || !isset($validShifts[$shiftId])) {
                        continue;
                    }
                    $status = 'work';
                }

                $ws = WorkSchedule::updateOrCreate(
                    [
                        'employee_id' => $employeeId,
                        'date' => $date,
                    ],
                    [
                        'shift_id' => $shiftId,
                        'status' => $status,
                        'notes' => $change['notes'] ?? null,
                    ]
                );
                \App\Services\AttendanceCalculatorService::syncExistingAttendanceWithSchedule($employeeId, $date, $ws);
            }
        });

        return back()->with('success', 'Perubahan jadwal kerja berhasil disimpan!');
    }

    /**
     * Generator jadwal otomatis menggunakan pola shift
     */
    /**
     * Generator jadwal otomatis menggunakan pola shift dengan dukungan periode tanggal, fase awal absen, dan proteksi overwrite
     */
    public function generate(Request $request)
    {
        $user = auth()->user();
        if ($user && !$user->hasRole('admin') && !$user->can('work_schedules_manage')) {
            abort(403, 'Anda tidak memiliki hak akses untuk men-generate jadwal kerja.');
        }

        $request->validate([
            'month' => 'required|date_format:Y-m',
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d',
            'employee_ids' => 'required|array',
            'pattern_type' => 'nullable|string', // 'weekly_6_1', 'weekly_5_2', 'cycle'
            'pattern_days' => 'nullable|array', // e.g. [1, 1, 1, 1, 1, 1, 'OFF']
            'default_shift_id' => 'nullable|integer',
            'start_offset' => 'nullable|integer',
            'offset' => 'nullable|integer',
            'stagger' => 'nullable|boolean',
            'overwrite_mode' => 'nullable|string', // 'all', 'empty_only', 'preserve_off'
        ]);

        $scopeLevel = \App\Services\DataScopeService::getScopeLevel($user, 'work_schedules');
        $allowedEmpIds = $this->scopedEmployeeQuery($user, true)->pluck('id')->toArray();
        $filtered = array_values(array_intersect(array_map('intval', $request->employee_ids), $allowedEmpIds));
        if (empty($filtered)) {
            $msg = $scopeLevel === 'own'
                ? 'Anda hanya dapat meng-generate jadwal untuk diri Anda sendiri.'
                : 'Tidak ada karyawan aktif yang valid dalam area/scope Anda.';
            return back()->with('error', $msg);
        }

        $currentMonth = Carbon::createFromFormat('Y-m-d', $request->month . '-01');
        $startDate = $request->filled('start_date') ? Carbon::parse($request->start_date) : $currentMonth->copy()->startOfMonth();
        $endDate = $request->filled('end_date') ? Carbon::parse($request->end_date) : $currentMonth->copy()->endOfMonth();

        if ($startDate->gt($endDate)) {
            return back()->with('error', 'Tanggal mulai tidak boleh lebih besar dari tanggal selesai.');
        }

        $patternType = $request->pattern_type ?? 'cycle';
        $pattern = array_values($request->pattern_days ?? []);
        $patternLen = count($pattern);
        $startOffset = max(0, (int) ($request->start_offset ?? $request->offset ?? 0));
        $validShiftIds = Shift::pluck('id')->flip()->toArray();
        $fallbackShiftId = $this->resolveFallbackShiftId();

        $reqDefaultShift = !empty($request->default_shift_id) ? (int) $request->default_shift_id : null;
        $defaultShiftId = ($reqDefaultShift && isset($validShiftIds[$reqDefaultShift]))
            ? $reqDefaultShift
            : $fallbackShiftId;

        $isFlexiblePattern = in_array($patternType, ['flexible', 'flexible_6_1', 'flexible_5_2', 'flexible_all'], true);
        if (!$isFlexiblePattern && !$defaultShiftId) {
            return back()->with('error', 'Belum ada Master Shift aktif. Silakan gunakan Pola Fleksibel (Bebas Shift) atau tambah shift kerja terlebih dahulu.');
        }

        $isStagger = (bool) $request->stagger;
        $overwriteMode = $request->input('overwrite_mode', 'all'); // 'all', 'empty_only', 'preserve_off'

        if ($patternType === 'cycle' && $patternLen === 0) {
            return back()->with('error', 'Pola shift tidak boleh kosong.');
        }

        $startStr = $startDate->format('Y-m-d');
        $endStr = $endDate->format('Y-m-d');
        $mutationLockedDates = $this->mutationLockedDatesMap($startStr, $endStr);

        try {
            DB::transaction(function () use (
                $filtered,
                $startDate,
                $endDate,
                $startStr,
                $endStr,
                $patternType,
                $pattern,
                $patternLen,
                $startOffset,
                $defaultShiftId,
                $reqDefaultShift,
                $validShiftIds,
                $isStagger,
                $overwriteMode,
                $mutationLockedDates
            ) {
                $selectedEmployees = Employee::activeOnly()->whereIn('id', $filtered)->get()->keyBy('id');
                $employeeIds = $selectedEmployees->keys()->toArray();

                $existingMap = WorkSchedule::whereIn('employee_id', $employeeIds)
                    ->whereBetween('date', [$startStr, $endStr])
                    ->get(['employee_id', 'date', 'shift_id', 'status'])
                    ->groupBy('employee_id')
                    ->map(fn ($rows) => $rows->keyBy(fn ($r) => $r->date->format('Y-m-d')));

                foreach ($employeeIds as $empIdx => $empId) {
                    $curEmp = $selectedEmployees[$empId] ?? null;
                    $empShiftCandidate = ($reqDefaultShift && isset($validShiftIds[$reqDefaultShift]))
                        ? $reqDefaultShift
                        : (($curEmp?->shift_id && isset($validShiftIds[$curEmp->shift_id])) ? (int) $curEmp->shift_id : $defaultShiftId);

                    $empExisting = $existingMap->get($empId, collect());
                    $lockedForEmp = $mutationLockedDates[$empId] ?? [];

                    $curDate = $startDate->copy();
                    $dayIndex = 0;

                    $initialOffset = $startOffset + ($isStagger ? ($empIdx % ($patternLen ?: 7)) : 0);
                    if ($patternLen > 0) {
                        $initialOffset = $initialOffset % $patternLen;
                    }

                    while ($curDate->lte($endDate)) {
                        $dateStr = $curDate->format('Y-m-d');
                        $dayOfWeek = $curDate->dayOfWeek; // 0 = Sun ... 6 = Sat

                        if (isset($lockedForEmp[$dateStr])) {
                            $curDate->addDay();
                            $dayIndex++;
                            continue;
                        }

                        if ($overwriteMode !== 'all') {
                            $existing = $empExisting->get($dateStr);
                            if ($overwriteMode === 'empty_only' && $existing) {
                                $curDate->addDay();
                                $dayIndex++;
                                continue;
                            }
                            if ($overwriteMode === 'preserve_off' && $existing && ($existing->status !== 'work' || empty($existing->shift_id))) {
                                $curDate->addDay();
                                $dayIndex++;
                                continue;
                            }
                        }

                        if ($patternType === 'flexible_all' || $patternType === 'flexible') {
                            $targetShiftId = null;
                            $targetStatus = 'flexible';
                        } elseif ($patternType === 'flexible_6_1') {
                            $offDayOfWeek = $isStagger ? (($empIdx + $startOffset) % 7) : 0;
                            $isOff = ($dayOfWeek === $offDayOfWeek);
                            $targetShiftId = null;
                            $targetStatus = $isOff ? 'off' : 'flexible';
                        } elseif ($patternType === 'flexible_5_2') {
                            if ($isStagger) {
                                $firstOff = (($empIdx * 2) + $startOffset) % 7;
                                $secondOff = ($firstOff + 1) % 7;
                                $isOff = ($dayOfWeek === $firstOff || $dayOfWeek === $secondOff);
                            } else {
                                $isOff = ($dayOfWeek === 0 || $dayOfWeek === 6);
                            }
                            $targetShiftId = null;
                            $targetStatus = $isOff ? 'off' : 'flexible';
                        } elseif ($patternType === 'weekly_6_1') {
                            $offDayOfWeek = $isStagger ? (($empIdx + $startOffset) % 7) : 0;
                            $isOff = ($dayOfWeek === $offDayOfWeek);
                            $targetShiftId = $isOff ? null : $empShiftCandidate;
                            $targetStatus = $isOff ? 'off' : 'work';
                        } elseif ($patternType === 'weekly_5_2') {
                            if ($isStagger) {
                                $firstOff = (($empIdx * 2) + $startOffset) % 7;
                                $secondOff = ($firstOff + 1) % 7;
                                $isOff = ($dayOfWeek === $firstOff || $dayOfWeek === $secondOff);
                            } else {
                                $isOff = ($dayOfWeek === 0 || $dayOfWeek === 6);
                            }
                            $targetShiftId = $isOff ? null : $empShiftCandidate;
                            $targetStatus = $isOff ? 'off' : 'work';
                        } else {
                            $cycleIdx = ($initialOffset + $dayIndex) % $patternLen;
                            $val = $pattern[$cycleIdx];
                            if ($val === 'FLEXIBLE') {
                                $targetShiftId = null;
                                $targetStatus = 'flexible';
                            } else {
                                $isOff = ($val === 'OFF' || empty($val));
                                $targetShiftId = (!$isOff && is_numeric($val)) ? (int) $val : null;
                                $targetStatus = $isOff ? 'off' : 'work';
                            }
                        }

                        if ($targetStatus === 'work' && (!$targetShiftId || !isset($validShiftIds[$targetShiftId]))) {
                            $targetShiftId = $empShiftCandidate;
                        }

                        WorkSchedule::updateOrCreate(
                            [
                                'employee_id' => $empId,
                                'date' => $dateStr,
                            ],
                            [
                                'shift_id' => $targetShiftId,
                                'status' => $targetStatus,
                                'notes' => null,
                            ]
                        );

                        $curDate->addDay();
                        $dayIndex++;
                    }
                }
            });
        } catch (\Throwable $e) {
            \Log::error('Generate Schedule Error: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return back()->with('error', 'Gagal menerapkan jadwal: ' . $e->getMessage());
        }

        $daysCount = $startDate->diffInDays($endDate) + 1;
        return back()->with('success', "Jadwal kerja berhasil digenerate otomatis untuk {$daysCount} hari ({$startDate->translatedFormat('d M')} - {$endDate->translatedFormat('d M Y')})!");
    }

    /**
     * Lanjutkan pola jadwal dari akhir bulan lalu
     */
    public function continuePreviousMonth(Request $request)
    {
        $user = auth()->user();
        if ($user && !$user->hasRole('admin') && !$user->can('work_schedules_manage')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengelola jadwal roster.');
        }

        $request->validate([
            'month' => 'required|date_format:Y-m',
        ]);

        $targetMonth = Carbon::createFromFormat('Y-m-d', $request->month . '-01');
        $prevMonth = $targetMonth->copy()->subMonth();
        $daysInTarget = $targetMonth->daysInMonth;

        $startDatePrev = $prevMonth->copy()->startOfMonth()->format('Y-m-d');
        $endDatePrev = $prevMonth->copy()->endOfMonth()->format('Y-m-d');

        $activeEmployees = $this->scopedEmployeeQuery($user, true)->with('shift')->get();

        if ($activeEmployees->isEmpty()) {
            return back()->with('error', 'Tidak ditemukan karyawan aktif untuk dilanjutkan jadwalnya.');
        }

        $fallbackShiftId = $this->resolveFallbackShiftId();
        if (!$fallbackShiftId) {
            return back()->with('error', 'Belum ada Master Shift aktif. Silakan tambah shift kerja terlebih dahulu.');
        }

        $validShiftIds = Shift::pluck('id')->flip()->toArray();

        $prevSchedules = WorkSchedule::whereBetween('date', [$startDatePrev, $endDatePrev])
            ->whereIn('employee_id', $activeEmployees->pluck('id'))
            ->orderBy('date', 'asc')
            ->get()
            ->groupBy('employee_id');

        $targetStartStr = $targetMonth->copy()->startOfMonth()->format('Y-m-d');
        $targetEndStr = $targetMonth->copy()->endOfMonth()->format('Y-m-d');
        $mutationLockedDates = $this->mutationLockedDatesMap($targetStartStr, $targetEndStr);

        DB::transaction(function () use (
            $activeEmployees,
            $prevSchedules,
            $targetMonth,
            $prevMonth,
            $daysInTarget,
            $mutationLockedDates,
            $validShiftIds,
            $fallbackShiftId
        ) {
            $sundaysInPrevMonth = 0;
            $cur = $prevMonth->copy()->startOfMonth();
            $endPrev = $cur->copy()->endOfMonth();
            while ($cur->lte($endPrev)) {
                if ($cur->dayOfWeek === 0) {
                    $sundaysInPrevMonth++;
                }
                $cur->addDay();
            }

            foreach ($activeEmployees as $emp) {
                $empId = $emp->id;
                $schedList = $prevSchedules->get($empId);
                $lockedForEmp = $mutationLockedDates[$empId] ?? [];
                $empDefaultShiftId = ($emp->shift_id && isset($validShiftIds[$emp->shift_id]))
                    ? (int) $emp->shift_id
                    : $fallbackShiftId;

                if ($schedList && $schedList->isNotEmpty()) {
                    $sundayOffCount = 0;
                    $saturdayOffCount = 0;
                    $routineOffCount = 0;
                    $activeShifts = [];
                    $schedByDate = $schedList->keyBy(fn ($r) => $r->date->format('Y-m-d'));

                    foreach ($schedList as $sc) {
                        $dow = $sc->date->dayOfWeek;
                        $st = strtolower((string) ($sc->status ?? ''));
                        $isRoutineOff = ($st === 'off') || ($st === '' && empty($sc->shift_id));

                        if ($isRoutineOff) {
                            $routineOffCount++;
                            if ($dow === 0) $sundayOffCount++;
                            if ($dow === 6) $saturdayOffCount++;
                        } elseif (!empty($sc->shift_id) && isset($validShiftIds[$sc->shift_id])) {
                            $activeShifts[] = (int) $sc->shift_id;
                        }
                    }

                    $isWeekly5_2 = ($sundayOffCount >= ($sundaysInPrevMonth - 1)) && ($saturdayOffCount >= ($sundaysInPrevMonth - 1));
                    $isWeekly6_1 = ($sundayOffCount >= ($sundaysInPrevMonth - 1)) && ($routineOffCount <= ($sundaysInPrevMonth + 2));

                    $shiftFreq = !empty($activeShifts) ? array_count_values($activeShifts) : [];
                    $mostFrequentShiftId = !empty($shiftFreq)
                        ? (int) array_search(max($shiftFreq), $shiftFreq)
                        : $empDefaultShiftId;

                    if ($isWeekly5_2) {
                        for ($d = 1; $d <= $daysInTarget; $d++) {
                            $dateObj = $targetMonth->copy()->day($d);
                            $dateStr = $dateObj->format('Y-m-d');
                            if (isset($lockedForEmp[$dateStr])) {
                                continue;
                            }
                            $dow = $dateObj->dayOfWeek;
                            $isWeekend = ($dow === 0 || $dow === 6);

                            WorkSchedule::updateOrCreate(
                                ['employee_id' => $empId, 'date' => $dateStr],
                                [
                                    'shift_id' => $isWeekend ? null : $mostFrequentShiftId,
                                    'status' => $isWeekend ? 'off' : 'work',
                                    'notes' => null,
                                ]
                            );
                        }
                    } elseif ($isWeekly6_1) {
                        for ($d = 1; $d <= $daysInTarget; $d++) {
                            $dateObj = $targetMonth->copy()->day($d);
                            $dateStr = $dateObj->format('Y-m-d');
                            if (isset($lockedForEmp[$dateStr])) {
                                continue;
                            }
                            $isSunday = ($dateObj->dayOfWeek === 0);

                            WorkSchedule::updateOrCreate(
                                ['employee_id' => $empId, 'date' => $dateStr],
                                [
                                    'shift_id' => $isSunday ? null : $mostFrequentShiftId,
                                    'status' => $isSunday ? 'off' : 'work',
                                    'notes' => null,
                                ]
                            );
                        }
                    } else {
                        // Bangun urutan per hari kalender (tanpa mengubah sakit/izin tanpa shift menjadi OFF palsu)
                        $sequence = [];
                        $dCursor = $prevMonth->copy()->startOfMonth();
                        while ($dCursor->lte($endPrev)) {
                            $dStr = $dCursor->format('Y-m-d');
                            $sc = $schedByDate->get($dStr);
                            if ($sc) {
                                $st = strtolower((string) ($sc->status ?? ''));
                                if ($st === 'off' || ($st === '' && empty($sc->shift_id))) {
                                    $sequence[] = 'OFF';
                                } elseif (!empty($sc->shift_id) && isset($validShiftIds[$sc->shift_id])) {
                                    $sequence[] = (int) $sc->shift_id;
                                } else {
                                    // Sakit/Izin tanpa shift_id pada bulan lalu tidak memutus rotasi shift utama
                                    $sequence[] = $mostFrequentShiftId;
                                }
                            }
                            $dCursor->addDay();
                        }

                        $seqLen = count($sequence);
                        $detectedPeriod = null;

                        for ($p = 2; $p <= 10; $p++) {
                            if ($seqLen >= $p * 2) {
                                $matches = true;
                                for ($k = $seqLen - $p; $k < $seqLen; $k++) {
                                    if ($sequence[$k] !== $sequence[$k - $p]) {
                                        $matches = false;
                                        break;
                                    }
                                }
                                if ($matches) {
                                    $detectedPeriod = $p;
                                    break;
                                }
                            }
                        }

                        if ($detectedPeriod) {
                            $cyclePattern = array_slice($sequence, $seqLen - $detectedPeriod, $detectedPeriod);
                        } elseif ($seqLen > 0) {
                            $cyclePattern = array_slice($sequence, max(0, $seqLen - 7));
                        } else {
                            $cyclePattern = [$mostFrequentShiftId];
                        }

                        $pLen = count($cyclePattern);
                        $cIdx = 0;

                        for ($d = 1; $d <= $daysInTarget; $d++) {
                            $dateObj = $targetMonth->copy()->day($d);
                            $dateStr = $dateObj->format('Y-m-d');
                            $val = $cyclePattern[$cIdx % $pLen];
                            $cIdx++;
                            if (isset($lockedForEmp[$dateStr])) {
                                continue;
                            }
                            $isOff = ($val === 'OFF' || empty($val));
                            $resolvedShift = (!$isOff && isset($validShiftIds[(int) $val])) ? (int) $val : $mostFrequentShiftId;

                            WorkSchedule::updateOrCreate(
                                ['employee_id' => $empId, 'date' => $dateStr],
                                [
                                    'shift_id' => $isOff ? null : $resolvedShift,
                                    'status' => $isOff ? 'off' : 'work',
                                    'notes' => null,
                                ]
                            );
                        }
                    }
                } else {
                    $pos = strtolower(trim($emp->position ?? ''));
                    $is5_2 = str_contains($pos, 'admin') || str_contains($pos, 'finance') || str_contains($pos, 'manager');

                    for ($d = 1; $d <= $daysInTarget; $d++) {
                        $dateObj = $targetMonth->copy()->day($d);
                        $dateStr = $dateObj->format('Y-m-d');
                        if (isset($lockedForEmp[$dateStr])) {
                            continue;
                        }
                        $dow = $dateObj->dayOfWeek;
                        $isOff = $is5_2 ? ($dow === 0 || $dow === 6) : ($dow === 0);

                        WorkSchedule::updateOrCreate(
                            ['employee_id' => $empId, 'date' => $dateStr],
                            [
                                'shift_id' => $isOff ? null : $empDefaultShiftId,
                                'status' => $isOff ? 'off' : 'work',
                                'notes' => null,
                            ]
                        );
                    }
                }
            }
        });

        return back()->with('success', 'Jadwal kerja seluruh karyawan aktif berhasil dilanjutkan secara cerdas!');
    }

    /**
     * Salin jadwal dari bulan lain ke bulan saat ini
     */
    public function copyMonth(Request $request)
    {
        $user = auth()->user();
        if ($user && !$user->hasRole('admin') && !$user->can('work_schedules_manage')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengelola jadwal roster.');
        }

        $request->validate([
            'from_month' => 'required|date_format:Y-m',
            'to_month' => 'required|date_format:Y-m',
        ]);

        if ($request->from_month === $request->to_month) {
            return back()->with('error', 'Bulan sumber dan bulan tujuan tidak boleh sama.');
        }

        $fromMonth = Carbon::createFromFormat('Y-m-d', $request->from_month . '-01');
        $toMonth = Carbon::createFromFormat('Y-m-d', $request->to_month . '-01');

        $startFrom = $fromMonth->copy()->startOfMonth()->format('Y-m-d');
        $endFrom = $fromMonth->copy()->endOfMonth()->format('Y-m-d');

        $allowedEmpIds = $this->scopedEmployeeQuery($user, true)->pluck('id')->toArray();

        $sourceSchedules = WorkSchedule::whereBetween('date', [$startFrom, $endFrom])
            ->whereIn('employee_id', $allowedEmpIds)
            ->get();

        if ($sourceSchedules->isEmpty()) {
            return back()->with('error', 'Bulan sumber (' . $fromMonth->translatedFormat('F Y') . ') belum memiliki jadwal.');
        }

        $daysInTarget = $toMonth->daysInMonth;
        $toStartStr = $toMonth->copy()->startOfMonth()->format('Y-m-d');
        $toEndStr = $toMonth->copy()->endOfMonth()->format('Y-m-d');
        $mutationLockedDates = $this->mutationLockedDatesMap($toStartStr, $toEndStr);
        $validShiftIds = Shift::pluck('id')->flip()->toArray();
        $fallbackShiftId = $this->resolveFallbackShiftId();

        DB::transaction(function () use ($sourceSchedules, $toMonth, $daysInTarget, $mutationLockedDates, $validShiftIds, $fallbackShiftId) {
            foreach ($sourceSchedules as $source) {
                $dayNumber = (int) $source->date->format('j');
                if ($dayNumber <= $daysInTarget) {
                    $targetDate = $toMonth->copy()->day($dayNumber)->format('Y-m-d');
                    if (isset($mutationLockedDates[$source->employee_id][$targetDate])) {
                        continue;
                    }

                    // Jangan salin status sakit/izin/cuti/alpha masa lalu ke bulan baru
                    $isPastExcuse = in_array($source->status, ['sick', 'sick_with_cert', 'sick_no_cert', 'permit', 'leave', 'alpha'], true);
                    $sourceShiftValid = !empty($source->shift_id) && isset($validShiftIds[$source->shift_id]);
                    $resolvedShiftId = $sourceShiftValid ? (int) $source->shift_id : null;

                    if ($isPastExcuse) {
                        $status = $resolvedShiftId ? 'work' : 'off';
                        $notes = null;
                    } else {
                        $status = $source->status ?: ($resolvedShiftId ? 'work' : 'off');
                        if ($status === 'work' && !$resolvedShiftId) {
                            $resolvedShiftId = $fallbackShiftId;
                            if (!$resolvedShiftId) {
                                $status = 'off';
                            }
                        }
                        $notes = $source->notes;
                    }

                    WorkSchedule::updateOrCreate(
                        [
                            'employee_id' => $source->employee_id,
                            'date' => $targetDate,
                        ],
                        [
                            'shift_id' => $status === 'work' ? $resolvedShiftId : null,
                            'status' => $status,
                            'notes' => $notes,
                        ]
                    );
                }
            }
        });

        return back()->with('success', 'Jadwal kerja berhasil disalin dari ' . $fromMonth->translatedFormat('F Y') . '!');
    }

    /**
     * Reset / Kosongkan jadwal secara fleksibel & cerdas
     */
    public function resetMonth(Request $request)
    {
        $user = auth()->user();
        if ($user && !$user->hasRole('admin') && !$user->can('work_schedules_manage')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengosongkan jadwal roster.');
        }

        $request->validate([
            'month' => 'required|date_format:Y-m',
            'scope' => 'nullable|string|in:all,employee,date_range,single_day,branch,shift',
            'employee_ids' => 'nullable|array',
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d',
            'date' => 'nullable|date_format:Y-m-d',
            'shift_id' => 'nullable',
            'branch' => 'nullable',
        ]);

        $scope = $request->input('scope', 'all');

        if ($scope === 'employee' && empty($request->employee_ids)) {
            return back()->with('error', 'Pilih minimal 1 karyawan untuk dihapus jadwalnya.');
        }
        if ($scope === 'date_range') {
            if (!$request->filled('start_date') || !$request->filled('end_date')) {
                return back()->with('error', 'Rentang tanggal mulai dan selesai wajib diisi.');
            }
            if ($request->start_date > $request->end_date) {
                return back()->with('error', 'Tanggal mulai tidak boleh lebih besar dari tanggal selesai.');
            }
        }
        if ($scope === 'single_day' && !$request->filled('date')) {
            return back()->with('error', 'Tanggal wajib diisi untuk hapus jadwal harian.');
        }
        if ($scope === 'branch' && !$request->filled('branch')) {
            return back()->with('error', 'Cabang / Area wajib dipilih terlebih dahulu.');
        }
        if ($scope === 'shift' && !$request->filled('shift_id')) {
            return back()->with('error', 'Shift wajib dipilih terlebih dahulu.');
        }

        $targetMonth = Carbon::createFromFormat('Y-m-d', $request->month . '-01');
        $startDate = $targetMonth->copy()->startOfMonth()->format('Y-m-d');
        $endDate = $targetMonth->copy()->endOfMonth()->format('Y-m-d');

        $allowedEmpIds = $this->scopedEmployeeQuery($user, false)->pluck('id')->toArray();
        $query = WorkSchedule::query()->whereIn('employee_id', $allowedEmpIds);

        if ($scope === 'date_range') {
            $query->whereBetween('date', [$request->start_date, $request->end_date]);
        } elseif ($scope === 'single_day') {
            $query->where('date', $request->date);
        } else {
            $query->whereBetween('date', [$startDate, $endDate]);
        }

        if ($scope === 'employee' || !empty($request->employee_ids)) {
            $query->whereIn('employee_id', array_map('intval', $request->employee_ids));
        }

        if ($scope === 'branch' || $request->filled('branch')) {
            $branch = (string) $request->branch;
            $query->whereHas('employee', function ($eq) use ($branch) {
                if (is_numeric($branch)) {
                    $eq->where('area_id', (int) $branch);
                } else {
                    $eq->where('branch', $branch)
                       ->orWhereHas('area', function ($aq) use ($branch) {
                           $aq->where('name', $branch);
                       });
                }
            });
        }

        if ($scope === 'shift' || $request->filled('shift_id')) {
            if ($request->shift_id === 'OFF') {
                $query->where(function ($sq) {
                    $sq->where('status', 'off')
                       ->orWhere(function ($q2) {
                           $q2->whereNull('shift_id')
                              ->where(function ($q3) {
                                  $q3->whereNull('status')->orWhere('status', '');
                              });
                       });
                });
            } else {
                $query->where('shift_id', (int) $request->shift_id);
            }
        }

        $deletedCount = $query->delete();

        return back()->with('success', "Berhasil menghapus {$deletedCount} data jadwal kerja.");
    }

    /**
     * Simpan Master Pola Roster
     */
    public function storePattern(Request $request)
    {
        $user = auth()->user();
        if ($user && !$user->hasRole('admin') && !$user->can('work_schedules_manage')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengelola pola roster.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'pattern_data' => 'required|array|min:1',
            'description' => 'nullable|string|max:500',
        ]);

        $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();
        $validated['name'] = trim($validated['name']);
        $validated['company_id'] = $activeCompanyId;
        RosterPattern::create($validated);

        return back()->with('success', 'Pola roster baru berhasil disimpan!');
    }

    /**
     * Hapus Master Pola Roster
     */
    public function destroyPattern($id)
    {
        $user = auth()->user();
        if ($user && !$user->hasRole('admin') && !$user->can('work_schedules_manage')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus pola roster.');
        }

        $pattern = RosterPattern::findOrFail($id);
        $pattern->delete();

        return back()->with('success', 'Pola roster berhasil dihapus!');
    }

    /**
     * Quick Add Shift langsung dari halaman Jadwal Kerja
     */
    public function quickStoreShift(Request $request)
    {
        $user = auth()->user();
        if ($user && !$user->hasRole('admin') && !$user->can('work_schedules_manage') && !$user->can('shifts_manage')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menambah shift.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'start_time' => 'required|regex:/^\d{2}:\d{2}(:\d{2})?$/',
            'end_time' => 'required|regex:/^\d{2}:\d{2}(:\d{2})?$/',
            'color' => 'nullable|string|max:30',
            'description' => 'nullable|string',
        ]);

        $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();
        $start = substr($validated['start_time'], 0, 5);
        $end = substr($validated['end_time'], 0, 5);

        $validated['company_id'] = $activeCompanyId;
        $validated['name'] = trim($validated['name']);
        $validated['start_time'] = $start;
        $validated['end_time'] = $end;
        $validated['is_night_shift'] = $end < $start;
        $validated['color'] = $validated['color'] ?? 'blue';
        $validated['is_active'] = true;

        Shift::create($validated);

        return back()->with('success', 'Shift baru berhasil ditambahkan!');
    }
}
