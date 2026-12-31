<?php

namespace App\Http\Controllers;

use App\Models\Deduction;
use App\Models\Employee;
use App\Models\Incentive;
use App\Models\Setting;
use App\Models\SpecialAttendance;
use App\Models\SpecialTeam;
use App\Models\SpecialTeamMember;
use App\Models\User;
use App\Services\AttendanceCalculatorService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class SpecialAttendanceController extends Controller
{
    /**
     * Tampilan Utama Absen Khusus
     */
    public function index(Request $request)
    {
        $today = Carbon::today('Asia/Jakarta')->format('Y-m-d');
        $user = auth()->user();
        $isSpecialMember = false;
        if ($user) {
            $userEmp = AttendanceCalculatorService::resolveEmployeeForUser($user);
            if ($userEmp) {
                $isSpecialMember = SpecialTeamMember::where('employee_id', $userEmp->id)
                    ->whereHas('team', fn($q) => $q->where('is_active', true))
                    ->exists();
            }
        }

        if (!$user || (!AttendanceCalculatorService::isAttendanceAdmin($user) && !$user->can('attendance_tab_special') && !$isSpecialMember)) {
            abort(403, 'Anda tidak memiliki hak akses ke halaman Absen Tim Khusus.');
        }

        // 1. Pastikan Ke-3 Tim Khusus Utama terdaftar untuk perusahaan aktif (bungkus orWhere agar CompanyScope aman)
        $this->ensureDefaultSpecialTeams();

        $teams = SpecialTeam::withCount('members')->where('is_active', true)->get();

        // Scope Perizinan
        $canViewAll = $user && (AttendanceCalculatorService::isAttendanceAdmin($user) || $user->can('attendances_view_all'));
        $canViewArea = $user && !$canViewAll && $user->can('attendances_view_area');
        $canManageSpecial = $user && (AttendanceCalculatorService::isAttendanceAdmin($user) || $user->can('attendances_special_manage'));

        // 2. Karyawan Aktif (Login User / Switcher) — gunakan resolver kanonik (email / phone / nama) agar anggota non-email tidak null
        $currentEmployee = null;
        if ($user && !$user->isExemptFromAttendanceAndPayroll()) {
            $resolvedEmp = AttendanceCalculatorService::resolveEmployeeForUser($user);
            if ($resolvedEmp && $resolvedEmp->status !== 'resigned' && !$resolvedEmp->isExemptFromAttendanceAndPayroll()) {
                $resolvedEmp->loadMissing('area');
                $currentEmployee = $resolvedEmp;
            }
        }
        if (($canViewAll || $canViewArea) && $request->filled('employee_id')) {
            $selected = Employee::with(['area'])->activeOnly()->find($request->employee_id);
            if ($selected) {
                if ($canViewAll || in_array($selected->area_id, $user->getAccessibleAreaIds())) {
                    $currentEmployee = $selected;
                }
            }
        }
        if (!$currentEmployee && ($canViewAll || $canViewArea) && !($user && $user->isExemptFromAttendanceAndPayroll())) {
            $currentEmployee = Employee::with(['area'])->activeOnly()->first();
        }

        // Tentukan Tim Aktif
        $currentTeam = null;
        if ($request->filled('team_id')) {
            $currentTeam = SpecialTeam::with('employees')->find($request->team_id);
        }
        // Jika tidak ada parameter team_id dan karyawan ini merupakan anggota tim tertentu, utamakan timnya
        if (!$currentTeam && $currentEmployee) {
            $mySpecialMember = SpecialTeamMember::where('employee_id', $currentEmployee->id)
                ->whereHas('team', fn($q) => $q->where('is_active', true))
                ->first();
            if ($mySpecialMember) {
                $currentTeam = SpecialTeam::with('employees')->find($mySpecialMember->special_team_id);
            }
        }
        if (!$currentTeam) {
            $currentTeam = SpecialTeam::with('employees')->where('is_active', true)->first();
        }
        if (!$currentTeam) {
            $currentTeam = SpecialTeam::create([
                'name' => 'GRUP TIM KHUSUS',
                'code' => 'TK-01',
                'start_time' => '08:30:00',
                'end_time' => '18:00:00',
                'tolerance_minutes' => 15,
                'without_radius' => true,
                'late_deduction_amount' => 10000,
                'no_out_deduction_amount' => 10000,
                'alpha_deduction_amount' => 35000,
                'description' => 'Grup absensi tim khusus tanpa batasan radius kantor.',
                'is_active' => true,
            ]);
            $teams = SpecialTeam::withCount('members')->where('is_active', true)->get();
        }

        $isCurrentEmployeeMember = false;
        if ($currentEmployee && $currentTeam) {
            $isCurrentEmployeeMember = SpecialTeamMember::where('special_team_id', $currentTeam->id)
                ->where('employee_id', $currentEmployee->id)
                ->exists();
        }

        // 3. Absensi Hari Ini untuk Karyawan Aktif (mendukung sesi lintas hari jika grup khusus berakhir lewat 00:00)
        $now = Carbon::now('Asia/Jakarta');
        $yesterday = $now->copy()->subDay()->format('Y-m-d');
        $todayAttendance = null;
        $activeSpecialDate = $today;
        if ($currentEmployee && $currentTeam) {
            $todayAttendance = SpecialAttendance::where('special_team_id', $currentTeam->id)
                ->where('employee_id', $currentEmployee->id)
                ->where('date', $today)
                ->first();

            if (!$todayAttendance || !$todayAttendance->clock_in) {
                $yesterdayOpen = SpecialAttendance::where('special_team_id', $currentTeam->id)
                    ->where('employee_id', $currentEmployee->id)
                    ->where('date', $yesterday)
                    ->whereNotNull('clock_in')
                    ->whereNull('clock_out')
                    ->first();

                if ($yesterdayOpen) {
                    $yDeadline = AttendanceCalculatorService::resolveSpecialCheckoutDeadline($yesterday, $currentTeam);
                    $autoLockCheckout = Setting::forActiveCompany('attendance_checkout_auto_lock', '1') === '1';
                    if ($now->lessThanOrEqualTo($yDeadline) || (!$autoLockCheckout && $yDeadline->format('Y-m-d') === $today)) {
                        $todayAttendance = $yesterdayOpen;
                        $activeSpecialDate = $yesterday;
                    }
                } elseif ($currentTeam->start_time && $currentTeam->end_time && substr($currentTeam->end_time, 0, 5) < substr($currentTeam->start_time, 0, 5)) {
                    $yesterdayAnySpecial = SpecialAttendance::where('special_team_id', $currentTeam->id)
                        ->where('employee_id', $currentEmployee->id)
                        ->where('date', $yesterday)
                        ->first();
                    if (!$yesterdayAnySpecial) {
                        $yStart = Carbon::parse($yesterday . ' ' . $currentTeam->start_time, 'Asia/Jakarta');
                        $yEnd = Carbon::parse($yesterday . ' ' . $currentTeam->end_time, 'Asia/Jakarta')->addDay();
                        if ($now->greaterThanOrEqualTo($yStart) && $now->lessThanOrEqualTo($yEnd)) {
                            $activeSpecialDate = $yesterday;
                        }
                    }
                }
            }
        }

        $activeSpecialDeadline = AttendanceCalculatorService::resolveSpecialCheckoutDeadline($activeSpecialDate, $currentTeam);
        $checkoutDeadlineLabel = $activeSpecialDeadline->format('Y-m-d') !== $now->format('Y-m-d')
            ? $activeSpecialDeadline->translatedFormat('d M Y, H:i') . ' WIB (Lintas Hari)'
            : $activeSpecialDeadline->format('H:i') . ' WIB';

        // Jendela Waktu Buka Absen Masuk (Batas Jam Masuk Lebih Awal / Early Clock-in Limit)
        $clockInEarlyLimitEnabled = Setting::forActiveCompany('attendance_clock_in_early_limit_enabled', '1') === '1';
        $clockInEarlyLimitMinutes = max(1, (int) Setting::forActiveCompany('attendance_clock_in_early_limit_minutes', 60));
        $canBypassEarlyLimit = $user && (AttendanceCalculatorService::isAttendanceAdmin($user) || $user->can('attendance_bypass_early_restriction') || $user->can('attendances_manage'));

        $clockInWindowInfo = null;
        if ($currentTeam && !empty($currentTeam->start_time)) {
            $scheduledStart = Carbon::parse($activeSpecialDate . ' ' . $currentTeam->start_time, 'Asia/Jakarta');
            $earliestAllowed = $scheduledStart->copy()->subMinutes($clockInEarlyLimitMinutes);
            $isOpen = !$clockInEarlyLimitEnabled || $canBypassEarlyLimit || $now->greaterThanOrEqualTo($earliestAllowed);
            $minutesUntilOpen = $now->lessThan($earliestAllowed) ? (int) ceil($now->diffInRealMinutes($earliestAllowed, false)) : 0;

            $clockInWindowInfo = [
                'enabled' => $clockInEarlyLimitEnabled,
                'early_limit_minutes' => $clockInEarlyLimitMinutes,
                'is_restricted' => $clockInEarlyLimitEnabled && !$isOpen,
                'is_open' => $isOpen,
                'earliest_time' => $earliestAllowed->format('H:i'),
                'earliest_full_label' => $earliestAllowed->format('H:i') . ' WIB',
                'minutes_until_open' => max(0, $minutesUntilOpen),
                'shift_start' => substr($currentTeam->start_time, 0, 5),
                'shift_end' => substr($currentTeam->end_time, 0, 5),
            ];
        }

        // Jendela Waktu Buka Absen Pulang (Batas Jam Pulang Lebih Awal / Early Clock-Out Restriction)
        $clockOutEarlyRestrictionEnabled = Setting::forActiveCompany('attendance_clock_out_early_restriction_enabled', '1') === '1';
        $clockOutEarlyToleranceMinutes = (int) Setting::forActiveCompany('attendance_clock_out_early_tolerance_minutes', 0);
        $clockOutWindowInfo = null;
        if ($currentTeam && !empty($currentTeam->end_time)) {
            $scheduledEnd = Carbon::parse($activeSpecialDate . ' ' . $currentTeam->end_time, 'Asia/Jakarta');
            if ($currentTeam->start_time && $currentTeam->end_time && substr($currentTeam->end_time, 0, 5) < substr($currentTeam->start_time, 0, 5)) {
                $scheduledEnd->addDay();
            }
            $earliestAllowedOut = $scheduledEnd->copy()->subMinutes(max(0, $clockOutEarlyToleranceMinutes));
            $isOutOpen = !$clockOutEarlyRestrictionEnabled || $canBypassEarlyLimit || $now->greaterThanOrEqualTo($earliestAllowedOut);
            $minutesUntilOutOpen = $now->lessThan($earliestAllowedOut) ? (int) ceil($now->diffInRealMinutes($earliestAllowedOut, false)) : 0;

            $clockOutWindowInfo = [
                'enabled' => $clockOutEarlyRestrictionEnabled,
                'early_tolerance_minutes' => $clockOutEarlyToleranceMinutes,
                'is_restricted' => $clockOutEarlyRestrictionEnabled && !$isOutOpen && !$canBypassEarlyLimit,
                'is_open' => $isOutOpen,
                'earliest_time' => $earliestAllowedOut->format('H:i'),
                'earliest_full_label' => $earliestAllowedOut->format('H:i') . ' WIB',
                'minutes_until_open' => max(0, $minutesUntilOutOpen),
                'shift_start' => substr($currentTeam->start_time, 0, 5),
                'shift_end' => substr($currentTeam->end_time, 0, 5),
                'team_name' => $currentTeam->name,
            ];
        }

        // 4. Semua Absensi Hari Ini untuk Tim Aktif (Kolom Kanan, mendukung sesi lintas hari)
        $todayAttendancesQuery = SpecialAttendance::with('employee')
            ->where('special_team_id', $currentTeam->id)
            ->where('date', $activeSpecialDate);

        if ($canViewAll) {
            // Admin / View All: tanpa pembatasan area/karyawan
        } elseif ($canViewArea) {
            $accessibleAreaIds = $user->getAccessibleAreaIds();
            $todayAttendancesQuery->whereHas('employee', function ($q) use ($accessibleAreaIds) {
                $q->whereIn('area_id', $accessibleAreaIds);
            });
        } else {
            $todayAttendancesQuery->where('employee_id', $currentEmployee?->id ?? 0);
        }
        $todayAttendances = $todayAttendancesQuery->orderBy('clock_in', 'desc')->get();

        // 5. Anggota Tim Aktif
        $teamMembers = SpecialTeamMember::with('employee')
            ->where('special_team_id', $currentTeam->id)
            ->get();

        // 6. Data Riwayat (Tab 2): Menampilkan seluruh karyawan absen tim khusus
        $historyQuery = SpecialAttendance::with(['employee', 'team']);

        // Jika difilter per tim khusus tertentu di riwayat
        if ($request->filled('history_team_id') && $request->history_team_id !== 'all') {
            $historyQuery->where('special_team_id', $request->history_team_id);
        }

        if ($canViewAll) {
            // Admin / View All: tanpa pembatasan area/karyawan
        } elseif ($canViewArea) {
            $accessibleAreaIds = $user->getAccessibleAreaIds();
            $historyQuery->whereHas('employee', function ($q) use ($accessibleAreaIds) {
                $q->whereIn('area_id', $accessibleAreaIds);
            });
        } else {
            $historyQuery->where('employee_id', $currentEmployee?->id ?? 0);
        }

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $historyQuery->whereBetween('date', [$request->start_date, $request->end_date]);
        } else {
            // Default 30 hari terakhir
            $historyQuery->where('date', '>=', Carbon::today('Asia/Jakarta')->subDays(30)->format('Y-m-d'));
        }

        if ($request->filled('filter_employee_id') && $request->filter_employee_id !== 'all') {
            $historyQuery->where('employee_id', $request->filter_employee_id);
        }

        if ($request->filled('filter_status') && $request->filter_status !== 'all') {
            $historyQuery->where('status', $request->filter_status);
        }

        $history = $historyQuery->orderBy('date', 'desc')->orderBy('clock_in', 'desc')->paginate(20)->withQueryString();
        $history->through(function ($att) use ($now) {
            $att->is_missing_out = AttendanceCalculatorService::isSpecialMissingClockOut($att, $att->team, $now);
            return $att;
        });

        // 7. Rekap Data Admin Bulanan (Tab 3)
        $selectedMonth = $request->input('month', Carbon::now('Asia/Jakarta')->format('Y-m'));
        $monthStart = Carbon::parse($selectedMonth . '-01', 'Asia/Jakarta')->startOfMonth()->format('Y-m-d');
        $monthEnd = Carbon::parse($selectedMonth . '-01', 'Asia/Jakarta')->endOfMonth()->format('Y-m-d');
        $isMonthCompleted = Carbon::parse($selectedMonth . '-01', 'Asia/Jakarta')->endOfMonth()->endOfDay()->isPast();

        $adminAttendances = SpecialAttendance::with('employee')
            ->where('special_team_id', $currentTeam->id)
            ->whereBetween('date', [$monthStart, $monthEnd])
            ->get()
            ->groupBy('employee_id');

        $adminMatrix = [];
        foreach ($teamMembers as $member) {
            $emp = $member->employee;
            if (!$emp || $emp->status === 'resigned' || (method_exists($emp, 'isExemptFromAttendanceAndPayroll') && $emp->isExemptFromAttendanceAndPayroll())) {
                continue;
            }

            $memberAtts = $adminAttendances->get($emp->id, collect());
            $presentAtts = $memberAtts
                ->filter(fn($a) => !empty($a->clock_in) && !in_array(strtolower((string) ($a->status ?? '')), ['absent', 'alpha', 'sick', 'permit', 'excused', 'off'], true))
                ->unique(fn($a) => is_string($a->date) ? substr($a->date, 0, 10) : $a->date->format('Y-m-d'))
                ->values();

            $presents = $presentAtts->count();
            $lates = $presentAtts->filter(fn($a) => $a->status === 'late' || (int) ($a->late_minutes ?? 0) > 0)->count();
            $lateMinutes = (int) $presentAtts->sum('late_minutes');
            $noClockOut = $presentAtts->filter(fn($att) => AttendanceCalculatorService::isSpecialMissingClockOut($att, $currentTeam, $now))->count();

            $clockInSecs = [];
            $officialOpenSec = 0;
            if ($clockInEarlyLimitEnabled && !empty($currentTeam->start_time)) {
                $teamStart = Carbon::parse($currentTeam->start_time, 'Asia/Jakarta');
                $teamEarliest = $teamStart->copy()->subMinutes($clockInEarlyLimitMinutes);
                $officialOpenSec = ($teamEarliest->hour * 3600) + ($teamEarliest->minute * 60) + $teamEarliest->second;
            }
            foreach ($presentAtts as $a) {
                $t = Carbon::parse($a->clock_in, 'Asia/Jakarta');
                $actualSec = ($t->hour * 3600) + ($t->minute * 60) + $t->second;
                $clockInSecs[] = ($officialOpenSec > 0 && $actualSec < $officialOpenSec) ? $officialOpenSec : $actualSec;
            }
            $avgClockIn = !empty($clockInSecs) ? (array_sum($clockInSecs) / count($clockInSecs)) : 86400;
            $avgClockInFormatted = !empty($clockInSecs)
                ? sprintf("%02d:%02d WIB", (int) floor($avgClockIn / 3600), (int) floor(((int) $avgClockIn % 3600) / 60))
                : '-';

            $latePenalty = (int) $presentAtts->sum(fn($rec) => min(100, (int) ($rec->late_minutes ?? 0) * 2));
            $score = ($presents > 0) ? max(0, ($presents * 100) - $latePenalty - ($noClockOut * 50)) : 0;

            $adminMatrix[] = [
                'employee_id' => $emp->id,
                'name' => $emp->name,
                'position' => $emp->position ?? 'Staff',
                'team_id' => $currentTeam->id,
                'team_name' => $currentTeam->name,
                'role' => $member->role,
                'presents' => $presents,
                'lates' => $lates,
                'late_minutes' => $lateMinutes,
                'no_clock_out' => $noClockOut,
                'avg_clock_in' => $avgClockIn,
                'avg_clock_in_formatted' => $avgClockInFormatted,
                'score' => $score,
            ];
        }

        usort($adminMatrix, function ($a, $b) {
            if ($b['score'] !== $a['score']) return $b['score'] <=> $a['score'];
            if ($b['presents'] !== $a['presents']) return $b['presents'] <=> $a['presents'];
            return ($a['avg_clock_in'] ?? 86400) <=> ($b['avg_clock_in'] ?? 86400);
        });

        // 8. Leaderboard & Absen Terbaik (Tab 4): Perlombaan Ke-3 Tim (Tim Khusus, Tim Serbu, Tim BC-4)
        // Gunakan mesin kanonik AttendanceCalculatorService agar 100% identik dengan sinkronisasi Payroll & Cron
        $leaderboard = collect(AttendanceCalculatorService::calculateSpecialTeamLeaderboard($selectedMonth))
            ->map(function ($item) {
                unset($item['employee']);
                return $item;
            })
            ->values();

        $masterRewardEnabled = Setting::forActiveCompany('attendance_reward_enabled', '1') === '1';
        $specialRewardEnabled = $masterRewardEnabled && Setting::forActiveCompany('attendance_reward_special_team_enabled', '1') === '1';
        $rewardsConfig = [
            'enabled' => $specialRewardEnabled,
            'juara_1' => $specialRewardEnabled ? (int) Setting::forActiveCompany('attendance_reward_special_1', 200000) : 0,
            'juara_2' => $specialRewardEnabled ? (int) Setting::forActiveCompany('attendance_reward_special_2', 150000) : 0,
            'juara_3' => $specialRewardEnabled ? (int) Setting::forActiveCompany('attendance_reward_special_3', 100000) : 0,
        ];

        // 9. Potongan Tim Khusus & Tim Serbu (Tab 5 & 6)
        $allTeamsDeductions = [];
        foreach ($teams as $t) {
            $tAtts = SpecialAttendance::with('employee')
                ->where('special_team_id', $t->id)
                ->whereBetween('date', [$monthStart, $monthEnd])
                ->get()
                ->filter(function ($att) {
                    $emp = $att->employee;
                    if (!$emp || $emp->isExemptFromAttendanceAndPayroll()) {
                        return false;
                    }
                    $st = strtolower((string) ($att->status ?? ''));
                    return !in_array($st, ['absent', 'alpha', 'sick', 'permit', 'excused', 'off'], true);
                })
                ->values();

            $tLateCount = $tAtts->filter(fn($att) => $att->status === 'late' || (int) ($att->late_minutes ?? 0) > 0)->count();
            $tLateMins = (int) $tAtts->sum('late_minutes');
            $tNoOutCount = $tAtts->filter(fn($att) => AttendanceCalculatorService::isSpecialMissingClockOut($att, $t, $now))->count();

            $estDeductions = ($tLateCount * (float) $t->late_deduction_amount) + ($tNoOutCount * (float) $t->no_out_deduction_amount);

            $violationRecords = $tAtts->filter(function ($att) use ($t, $now) {
                return $att->status === 'late' || (int) ($att->late_minutes ?? 0) > 0 || AttendanceCalculatorService::isSpecialMissingClockOut($att, $t, $now);
            })->map(function ($att) use ($t, $now) {
                $isLate = ($att->status === 'late' || (int) ($att->late_minutes ?? 0) > 0);
                $isNoOut = AttendanceCalculatorService::isSpecialMissingClockOut($att, $t, $now);
                $lateFine = $isLate ? (float) $t->late_deduction_amount : 0;
                $noOutFine = $isNoOut ? (float) $t->no_out_deduction_amount : 0;

                return [
                    'id' => $att->id,
                    'date' => $att->date,
                    'employee_id' => $att->employee_id,
                    'employee_name' => $att->employee ? $att->employee->name : '-',
                    'position' => $att->employee ? $att->employee->position : 'Staff',
                    'clock_in' => $att->clock_in,
                    'clock_out' => $att->clock_out,
                    'status' => $att->status,
                    'late_minutes' => $att->late_minutes ?? 0,
                    'late_fine' => $lateFine,
                    'no_out_fine' => $noOutFine,
                    'total_fine' => $lateFine + $noOutFine,
                ];
            })->values();

            $allTeamsDeductions[$t->id] = [
                'team_id' => $t->id,
                'team_name' => $t->name,
                'late_count' => $tLateCount,
                'late_minutes' => $tLateMins,
                'no_out_count' => $tNoOutCount,
                'total_amount' => $estDeductions,
                'records' => $violationRecords,
            ];
        }

        // Daftar karyawan untuk switcher dan modal kelola anggota grup
        if ($canViewAll || $canManageSpecial) {
            $allEmployees = Employee::excludeTokoAndDemo()->where(function ($q) {
                $q->where('status', '!=', 'resigned')->orWhereNull('status');
            })->orderBy('name')->get(['id', 'name', 'position', 'branch', 'email']);
        } elseif ($canViewArea) {
            $accessibleAreaIds = $user->getAccessibleAreaIds();
            $allEmployees = Employee::excludeTokoAndDemo()->where(function ($q) {
                $q->where('status', '!=', 'resigned')->orWhereNull('status');
            })->whereIn('area_id', $accessibleAreaIds)->orderBy('name')->get(['id', 'name', 'position', 'branch', 'email']);
        } else {
            $allEmployees = $currentEmployee ? collect([$currentEmployee]) : collect();
        }

        // Daftar seluruh karyawan tim khusus untuk filter riwayat
        $allSpecialEmployees = Employee::excludeTokoAndDemo()->whereHas('specialTeamMembers')
            ->where(function ($q) {
                $q->where('status', '!=', 'resigned')->orWhereNull('status');
            })
            ->orderBy('name')
            ->get(['id', 'name', 'position', 'branch', 'email']);

        if ($allSpecialEmployees->isEmpty()) {
            $allSpecialEmployees = $allEmployees;
        }

        return Inertia::render('Attendances/Special', [
            'currentTeam' => $currentTeam,
            'teams' => $teams,
            'currentEmployee' => $currentEmployee,
            'todayAttendance' => $todayAttendance,
            'todayAttendances' => $todayAttendances,
            'teamMembers' => $teamMembers,
            'history' => $history,
            'adminMatrix' => $adminMatrix,
            'leaderboard' => $leaderboard,
            'rewardsConfig' => $rewardsConfig,
            'allTeamsDeductions' => $allTeamsDeductions,
            'allEmployees' => $allEmployees,
            'allSpecialEmployees' => $allSpecialEmployees,
            'isCurrentEmployeeMember' => $isCurrentEmployeeMember,
            'isMonthCompleted' => $isMonthCompleted,
            'checkoutDeadlineLabel' => $checkoutDeadlineLabel,
            'clockInWindowInfo' => $clockInWindowInfo,
            'clockOutWindowInfo' => $clockOutWindowInfo,
            'filters' => array_merge($request->only(['team_id', 'start_date', 'end_date', 'filter_employee_id', 'filter_status', 'month', 'history_team_id', 'tab']), ['month' => $selectedMonth]),
        ]);
    }

    /**
     * Absen Masuk Tim Khusus (Webcam / Foto Selfie)
     */
    public function clockIn(Request $request)
    {
        $request->validate([
            'special_team_id' => 'required|exists:special_teams,id',
            'employee_id' => 'required|exists:employees,id',
            'photo' => 'required|string', // base64
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'location_name' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        $team = SpecialTeam::findOrFail($request->special_team_id);
        $employee = Employee::findOrFail($request->employee_id);
        $user = $request->user();

        // Anti-IDOR: hanya pemilik akun atau admin/pengelola tim khusus yang boleh absen masuk
        if (!AttendanceCalculatorService::canActForEmployee($user, $employee, ['attendances_special_manage', 'attendances_manage', 'attendances_view_all'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk melakukan absensi Tim Khusus atas nama karyawan lain.');
        }

        if ($employee->status === 'resigned' || $employee->is_resigned) {
            $msg = "Karyawan {$employee->name} telah non-aktif/resigned, tidak dapat melakukan absensi.";
            if ($request->wantsJson()) {
                return response()->json(['message' => $msg, 'error' => $msg], 422);
            }
            return back()->with('error', $msg);
        }

        if ($employee->isExemptFromAttendanceAndPayroll() || ($user && $user->isExemptFromAttendanceAndPayroll())) {
            $msg = 'Akun Toko dan Demo tidak diberlakukan absensi.';
            if ($request->wantsJson()) {
                return response()->json(['message' => $msg, 'error' => $msg], 422);
            }
            return back()->with('error', $msg);
        }

        // Pastikan karyawan terdaftar pada grup tim khusus ini (kecuali admin/pengelola tim khusus)
        $isSpecialManager = $user && (AttendanceCalculatorService::isAttendanceAdmin($user) || $user->can('attendances_special_manage') || $user->can('attendances_manage'));
        $isMemberOfTeam = SpecialTeamMember::where('special_team_id', $team->id)
            ->where('employee_id', $employee->id)
            ->exists();
        if (!$isMemberOfTeam && !$isSpecialManager) {
            $msg = "Karyawan {$employee->name} tidak terdaftar sebagai anggota grup {$team->name}.";
            if ($request->wantsJson()) {
                return response()->json(['message' => $msg, 'error' => $msg], 422);
            }
            return back()->with('error', $msg);
        }
        $today = Carbon::today('Asia/Jakarta')->format('Y-m-d');
        $yesterday = Carbon::yesterday('Asia/Jakarta')->format('Y-m-d');
        $now = Carbon::now('Asia/Jakarta');
        $currentTimeStr = $now->format('H:i:s');

        $yesterdayOpen = SpecialAttendance::where('special_team_id', $team->id)
            ->where('employee_id', $request->employee_id)
            ->where('date', $yesterday)
            ->whereNotNull('clock_in')
            ->whereNull('clock_out')
            ->first();

        if ($yesterdayOpen && $now->lessThanOrEqualTo(AttendanceCalculatorService::resolveSpecialCheckoutDeadline($yesterday, $team))) {
            $msg = 'Anda masih memiliki sesi absensi Tim Khusus kemarin yang belum di-absen pulang. Silakan lakukan absen pulang terlebih dahulu.';
            if ($request->wantsJson()) {
                return response()->json(['message' => $msg, 'error' => $msg], 422);
            }
            return back()->with('error', $msg);
        }

        $targetDate = $today;
        if ($team->start_time && $team->end_time && substr($team->end_time, 0, 5) < substr($team->start_time, 0, 5)) {
            $yesterdayAny = SpecialAttendance::where('special_team_id', $team->id)
                ->where('employee_id', $request->employee_id)
                ->where('date', $yesterday)
                ->first();
            if (!$yesterdayAny) {
                $yStart = Carbon::parse($yesterday . ' ' . $team->start_time, 'Asia/Jakarta');
                $yEnd = Carbon::parse($yesterday . ' ' . $team->end_time, 'Asia/Jakarta')->addDay();
                if ($now->greaterThanOrEqualTo($yStart) && $now->lessThanOrEqualTo($yEnd)) {
                    $targetDate = $yesterday;
                }
            }
        }

        // Tolak absen masuk ganda agar catatan masuk yang sudah sah tidak tertimpa
        $existing = SpecialAttendance::where('special_team_id', $team->id)
            ->where('employee_id', $request->employee_id)
            ->where('date', $targetDate)
            ->first();
        if ($existing && !empty($existing->clock_in)) {
            $msg = "Anda sudah melakukan absensi masuk {$team->name} pada sesi ini (pukul {$existing->clock_in}).";
            if ($request->wantsJson()) {
                return response()->json(['message' => $msg, 'error' => $msg], 422);
            }
            return back()->with('error', $msg);
        }

        // Validasi Pembatasan Jam Masuk Lebih Awal (Kamera Menolak Jika Belum Jam Yang Ditentukan)
        $earlyLimitEnabled = Setting::forActiveCompany('attendance_clock_in_early_limit_enabled', '1') === '1';
        $earlyLimitMinutes = max(1, (int) Setting::forActiveCompany('attendance_clock_in_early_limit_minutes', 60));
        $canBypassEarlyLimit = $user && (AttendanceCalculatorService::isAttendanceAdmin($user) || $user->can('attendance_bypass_early_restriction') || $user->can('attendances_manage'));

        if ($earlyLimitEnabled && !$canBypassEarlyLimit && !empty($team->start_time)) {
            $scheduledStartTime = Carbon::parse($targetDate . ' ' . $team->start_time, 'Asia/Jakarta');
            $earliestAllowed = $scheduledStartTime->copy()->subMinutes($earlyLimitMinutes);

            if ($now->lessThan($earliestAllowed)) {
                $openTimeStr = $earliestAllowed->format('H:i');
                $minutesLeft = (int) ceil($now->diffInRealMinutes($earliestAllowed, false));

                if ($minutesLeft >= 60) {
                    $hours = intdiv($minutesLeft, 60);
                    $remMinutes = $minutesLeft % 60;
                    $diffText = $remMinutes > 0 ? "{$hours} jam {$remMinutes} menit" : "{$hours} jam";
                } else {
                    $diffText = "{$minutesLeft} menit";
                }

                $msg = "Presensi Masuk Ditolak: Jam kerja {$team->name} baru dapat diabsen mulai pukul {$openTimeStr} WIB (maksimal {$earlyLimitMinutes} menit sebelum shift). Jam saat ini {$currentTimeStr} WIB. Kamera ditolak sampai {$openTimeStr} WIB (tersisa {$diffText}).";

                if ($request->wantsJson()) {
                    return response()->json(['message' => $msg, 'error' => $msg], 422);
                }

                return back()->with('error', $msg);
            }
        }

        // Evaluasi Keterlambatan
        $scheduledStartTime = Carbon::parse($targetDate . ' ' . $team->start_time, 'Asia/Jakarta');
        $toleranceMinutes = (int) $team->tolerance_minutes;
        $lateThreshold = $scheduledStartTime->copy()->addMinutes($toleranceMinutes);

        $status = 'present';
        $lateMinutes = 0;

        if ($now->greaterThan($lateThreshold)) {
            $status = 'late';
            $lateMinutes = (int) round($scheduledStartTime->diffInMinutes($now));
        }

        // Bersihkan foto lama jika record kosong tanpa clock_in sebelumnya memiliki foto
        if ($existing && $existing->photo_in && Storage::disk('public')->exists($existing->photo_in)) {
            Storage::disk('public')->delete($existing->photo_in);
        }

        // Simpan Foto Selfie
        try {
            $photoPath = $this->saveBase64Photo(
                $request->photo,
                'special_attendances',
                "in_{$request->employee_id}_{$targetDate}"
            );
        } catch (\Throwable $e) {
            return $this->respondError($request, $e->getMessage());
        }

        $attendance = SpecialAttendance::updateOrCreate(
            [
                'special_team_id' => $team->id,
                'employee_id' => $request->employee_id,
                'date' => $targetDate,
            ],
            [
                'clock_in' => $currentTimeStr,
                'photo_in' => $photoPath,
                'lat_in' => $request->latitude,
                'lng_in' => $request->longitude,
                'location_in' => $request->location_name ?: 'Lapangan / Titik Operasional',
                'status' => $status,
                'late_minutes' => $lateMinutes,
                'notes' => $request->notes,
            ]
        );

        return back()->with('success', "Absensi Masuk {$team->name} berhasil dicatat pada jam {$currentTimeStr}" . ($status === 'late' ? " (Terlambat {$lateMinutes} menit)" : " (Tepat Waktu)"));
    }

    /**
     * Absen Pulang Tim Khusus
     */
    public function clockOut(Request $request)
    {
        $request->validate([
            'special_team_id' => 'required|exists:special_teams,id',
            'employee_id' => 'required|exists:employees,id',
            'photo' => 'required|string', // base64
            'latitude' => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'location_name' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        $team = SpecialTeam::findOrFail($request->special_team_id);
        $employee = Employee::findOrFail($request->employee_id);
        $user = $request->user();

        // Anti-IDOR: hanya pemilik akun atau admin/pengelola tim khusus yang boleh absen pulang
        if (!AttendanceCalculatorService::canActForEmployee($user, $employee, ['attendances_special_manage', 'attendances_manage', 'attendances_view_all'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk melakukan absensi pulang Tim Khusus atas nama karyawan lain.');
        }

        if ($employee->status === 'resigned' || $employee->is_resigned) {
            $msg = "Karyawan {$employee->name} telah non-aktif/resigned, tidak dapat melakukan absensi.";
            if ($request->wantsJson()) {
                return response()->json(['message' => $msg, 'error' => $msg], 422);
            }
            return back()->with('error', $msg);
        }

        if ($employee->isExemptFromAttendanceAndPayroll() || ($user && $user->isExemptFromAttendanceAndPayroll())) {
            $msg = 'Akun Toko dan Demo tidak diberlakukan absensi.';
            if ($request->wantsJson()) {
                return response()->json(['message' => $msg, 'error' => $msg], 422);
            }
            return back()->with('error', $msg);
        }
        $today = Carbon::today('Asia/Jakarta')->format('Y-m-d');
        $yesterday = Carbon::yesterday('Asia/Jakarta')->format('Y-m-d');
        $now = Carbon::now('Asia/Jakarta');
        $currentTimeStr = $now->format('H:i:s');

        $attendance = SpecialAttendance::where('special_team_id', $team->id)
            ->where('employee_id', $request->employee_id)
            ->where('date', $today)
            ->first();

        if (!$attendance || !$attendance->clock_in) {
            $yesterdayOpen = SpecialAttendance::where('special_team_id', $team->id)
                ->where('employee_id', $request->employee_id)
                ->where('date', $yesterday)
                ->whereNotNull('clock_in')
                ->whereNull('clock_out')
                ->first();

            if ($yesterdayOpen) {
                $yDeadline = AttendanceCalculatorService::resolveSpecialCheckoutDeadline($yesterday, $team);
                $autoLockCheckout = Setting::forActiveCompany('attendance_checkout_auto_lock', '1') === '1';
                if ($now->lessThanOrEqualTo($yDeadline) || (!$autoLockCheckout && $yDeadline->format('Y-m-d') === $today)) {
                    $attendance = $yesterdayOpen;
                }
            }
        }

        if (!$attendance || !$attendance->clock_in) {
            $msg = 'Anda belum melakukan absensi masuk hari ini.';
            if ($request->wantsJson()) {
                return response()->json(['message' => $msg, 'error' => $msg], 422);
            }
            return back()->with('error', $msg);
        }

        if ($attendance->clock_out) {
            $msg = 'Anda sudah melakukan absensi pulang hari ini.';
            if ($request->wantsJson()) {
                return response()->json(['message' => $msg, 'error' => $msg], 422);
            }
            return back()->with('error', $msg);
        }

        $attDateStr = is_string($attendance->date) ? substr($attendance->date, 0, 10) : $attendance->date->format('Y-m-d');

        // Batas Waktu Terakhir Absen Pulang Tim Khusus
        $autoLock = Setting::forActiveCompany('attendance_checkout_auto_lock', '1') === '1';
        if ($autoLock) {
            $deadlineCarbon = AttendanceCalculatorService::resolveSpecialCheckoutDeadline($attDateStr, $team);
            if ($now->greaterThan($deadlineCarbon)) {
                $deadlineLabel = $deadlineCarbon->format('Y-m-d') !== $attDateStr
                    ? $deadlineCarbon->translatedFormat('d M Y \p\u\k\u\l H:i')
                    : 'pukul ' . $deadlineCarbon->format('H:i');
                $msg = "Batas waktu terakhir absen pulang Tim Khusus ({$team->name}) telah berakhir pada {$deadlineLabel} WIB. Absensi dikunci otomatis (Lupa Absen Pulang). Silakan hubungi Admin / Koordinator Tim.";
                if ($request->wantsJson()) {
                    return response()->json(['message' => $msg, 'error' => $msg], 422);
                }
                return back()->with('error', $msg);
            }
        }

        // Evaluasi Pulang Awal (hanya dicatat jika mendahului batas toleransi pulang awal)
        $scheduledEndTime = Carbon::parse($attDateStr . ' ' . $team->end_time, 'Asia/Jakarta');
        if ($team->start_time && $team->end_time && substr($team->end_time, 0, 5) < substr($team->start_time, 0, 5)) {
            $scheduledEndTime->addDay();
        }
        $earlyTolerance = AttendanceCalculatorService::resolveEarlyLeaveTolerance();
        $earlyThreshold = $scheduledEndTime->copy()->subMinutes($earlyTolerance);
        $earlyMinutes = 0;
        if ($now->lessThan($earlyThreshold)) {
            $earlyMinutes = (int) round($now->diffInMinutes($scheduledEndTime));
        }

        // Validasi Pembatasan Jam Absen Pulang Lebih Awal (Kamera & Server Menolak Jika Jam Belum Selesai)
        $clockOutEarlyRestrictionEnabled = Setting::forActiveCompany('attendance_clock_out_early_restriction_enabled', '1') === '1';
        $clockOutEarlyToleranceMinutes = (int) Setting::forActiveCompany('attendance_clock_out_early_tolerance_minutes', 0);
        $canBypassEarlyLimit = $user && (AttendanceCalculatorService::isAttendanceAdmin($user) || $user->can('attendance_bypass_early_restriction') || $user->can('attendances_manage'));

        if ($clockOutEarlyRestrictionEnabled && !$canBypassEarlyLimit && !empty($team->end_time)) {
            $earliestAllowedOut = $scheduledEndTime->copy()->subMinutes(max(0, $clockOutEarlyToleranceMinutes));
            if ($now->lessThan($earliestAllowedOut)) {
                $openTimeStr = $earliestAllowedOut->format('H:i');
                $minutesLeft = (int) ceil($now->diffInRealMinutes($earliestAllowedOut, false));
                if ($minutesLeft >= 60) {
                    $hours = intdiv($minutesLeft, 60);
                    $remMinutes = $minutesLeft % 60;
                    $diffText = $remMinutes > 0 ? "{$hours} jam {$remMinutes} menit" : "{$hours} jam";
                } else {
                    $diffText = "{$minutesLeft} menit";
                }
                $currentTimeStr = $now->format('H:i:s');
                $shiftEndStr = substr($team->end_time, 0, 5);
                $shiftStartStr = substr($team->start_time, 0, 5);
                $msg = "Presensi Pulang Ditolak: Jam operasional Tim ({$team->name}: {$shiftStartStr} - {$shiftEndStr} WIB) belum selesai. Presensi pulang baru dapat diabsen mulai pukul {$openTimeStr} WIB. Jam saat ini {$currentTimeStr} WIB. Kamera ditolak sampai {$openTimeStr} WIB (tersisa {$diffText}).";

                if ($request->wantsJson()) {
                    return response()->json(['message' => $msg, 'error' => $msg], 422);
                }
                return back()->with('error', $msg);
            }
        }

        // Bersihkan foto pulang lama jika ada
        if ($attendance->photo_out && Storage::disk('public')->exists($attendance->photo_out)) {
            Storage::disk('public')->delete($attendance->photo_out);
        }

        // Simpan Foto Selfie Pulang
        try {
            $photoPath = $this->saveBase64Photo(
                $request->photo,
                'special_attendances',
                "out_{$request->employee_id}_{$attDateStr}"
            );
        } catch (\Throwable $e) {
            return $this->respondError($request, $e->getMessage());
        }

        $notesCombined = $attendance->notes;
        if ($request->notes) {
            $notesCombined = $notesCombined ? "{$notesCombined} | Pulang: {$request->notes}" : $request->notes;
        }

        $attendance->update([
            'clock_out' => $currentTimeStr,
            'photo_out' => $photoPath,
            'lat_out' => $request->latitude,
            'lng_out' => $request->longitude,
            'location_out' => $request->location_name ?: 'Lapangan / Titik Operasional',
            'early_leave_minutes' => $earlyMinutes,
            'notes' => $notesCombined,
        ]);

        return back()->with('success', "Absensi Pulang {$team->name} berhasil dicatat pada jam {$currentTimeStr}. Terima kasih atas kerja keras Anda!");
    }

    /**
     * Buat Grup Tim Khusus Baru (+ Grup Baru)
     */
    public function storeTeam(Request $request)
    {
        $user = auth()->user();
        if (!$user || (!AttendanceCalculatorService::isAttendanceAdmin($user) && !$user->can('attendances_special_create_group') && !$user->can('attendances_special_manage'))) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuat grup tim khusus baru.');
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50',
            'start_time' => 'required',
            'end_time' => 'required',
            'tolerance_minutes' => 'required|integer|min:0',
            'without_radius' => 'nullable|boolean',
            'late_deduction_amount' => 'required|numeric|min:0',
            'no_out_deduction_amount' => 'nullable|numeric|min:0',
            'alpha_deduction_amount' => 'nullable|numeric|min:0',
            'description' => 'nullable|string',
            'member_ids' => 'nullable|array',
            'member_ids.*' => 'exists:employees,id',
        ]);

        $startTime = strlen($request->start_time) === 5 ? $request->start_time . ':00' : $request->start_time;
        $endTime = strlen($request->end_time) === 5 ? $request->end_time . ':00' : $request->end_time;

        $team = SpecialTeam::create([
            'name' => strtoupper($request->name),
            'code' => $request->code ?: ('TK-' . rand(10, 99)),
            'start_time' => $startTime,
            'end_time' => $endTime,
            'tolerance_minutes' => $request->tolerance_minutes,
            'without_radius' => $request->boolean('without_radius', true),
            'late_deduction_amount' => $request->late_deduction_amount,
            'no_out_deduction_amount' => $request->input('no_out_deduction_amount', 10000),
            'alpha_deduction_amount' => $request->input('alpha_deduction_amount', 35000),
            'description' => $request->description,
            'is_active' => true,
        ]);

        if ($request->has('member_ids') && is_array($request->member_ids)) {
            foreach ($request->member_ids as $empId) {
                SpecialTeamMember::firstOrCreate([
                    'special_team_id' => $team->id,
                    'employee_id' => $empId,
                ], [
                    'role' => 'Anggota',
                    'is_leader' => false,
                ]);
            }
        }

        return redirect()->route('special-attendances.index', ['team_id' => $team->id])
            ->with('success', "Grup '{$team->name}' berhasil dibuat!");
    }

    /**
     * Perbarui Konfigurasi & Anggota Tim (Kelola)
     */
    public function updateTeam(Request $request, SpecialTeam $team)
    {
        $user = auth()->user();
        if (!$user || (!AttendanceCalculatorService::isAttendanceAdmin($user) && !$user->can('attendances_special_manage'))) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengelola konfigurasi dan anggota tim khusus.');
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50',
            'start_time' => 'required',
            'end_time' => 'required',
            'tolerance_minutes' => 'required|integer|min:0',
            'without_radius' => 'nullable|boolean',
            'late_deduction_amount' => 'required|numeric|min:0',
            'no_out_deduction_amount' => 'nullable|numeric|min:0',
            'alpha_deduction_amount' => 'nullable|numeric|min:0',
            'description' => 'nullable|string',
            'member_ids' => 'nullable|array',
            'member_ids.*' => 'exists:employees,id',
        ]);

        $startTime = strlen($request->start_time) === 5 ? $request->start_time . ':00' : $request->start_time;
        $endTime = strlen($request->end_time) === 5 ? $request->end_time . ':00' : $request->end_time;

        $team->update([
            'name' => strtoupper($request->name),
            'code' => $request->code ?: $team->code,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'tolerance_minutes' => $request->tolerance_minutes,
            'without_radius' => $request->boolean('without_radius', true),
            'late_deduction_amount' => $request->late_deduction_amount,
            'no_out_deduction_amount' => $request->input('no_out_deduction_amount', 10000),
            'alpha_deduction_amount' => $request->input('alpha_deduction_amount', 35000),
            'description' => $request->description,
        ]);

        if ($request->has('member_ids')) {
            $newMemberIds = array_values(array_unique(array_map('intval', (array) $request->member_ids)));
            // Hapus hanya anggota yang tidak lagi ada di daftar baru (pertahankan role & is_leader anggota lama)
            if (empty($newMemberIds)) {
                SpecialTeamMember::where('special_team_id', $team->id)->delete();
            } else {
                SpecialTeamMember::where('special_team_id', $team->id)
                    ->whereNotIn('employee_id', $newMemberIds)
                    ->delete();
                foreach ($newMemberIds as $empId) {
                    SpecialTeamMember::firstOrCreate(
                        [
                            'special_team_id' => $team->id,
                            'employee_id' => $empId,
                        ],
                        [
                            'role' => 'Anggota',
                            'is_leader' => false,
                        ]
                    );
                }
            }
        }

        return back()->with('success', "Konfigurasi dan anggota grup '{$team->name}' berhasil diperbarui.");
    }

    /**
     * Hapus Grup Tim Khusus
     */
    public function destroyTeam(SpecialTeam $team)
    {
        $user = auth()->user();
        if (!$user || (!AttendanceCalculatorService::isAttendanceAdmin($user) && !$user->can('attendances_special_manage'))) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus grup tim khusus.');
        }

        $code = strtoupper($team->code ?? '');
        $nameUpper = strtoupper($team->name ?? '');
        $isCoreTeam = in_array($code, ['BC-04', 'TS-01', 'TK-01', 'TK-77'])
            || str_contains($nameUpper, 'BC-4')
            || str_contains($nameUpper, 'BC 4')
            || str_contains($nameUpper, 'BC4')
            || str_contains($nameUpper, 'SERBU')
            || str_contains($nameUpper, 'TIM KHUSUS');

        if ($isCoreTeam) {
            return back()->with('error', "Grup utama sistem '{$team->name}' tidak dapat dihapus karena merupakan grup operasional resmi.");
        }

        $name = $team->name;
        $team->delete();
        return redirect()->route('special-attendances.index')->with('success', "Grup '{$name}' berhasil dihapus.");
    }

    /**
     * Admin Tambah / Koreksi Absensi Manual
     */
    public function adminStoreAttendance(Request $request)
    {
        $user = auth()->user();
        if (!$user || (!AttendanceCalculatorService::isAttendanceAdmin($user) && !$user->can('attendances_special_tab_admin') && !$user->can('attendances_special_manage'))) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah data absensi admin tim khusus.');
        }

        $request->validate([
            'special_team_id' => 'required|exists:special_teams,id',
            'employee_id' => 'required|exists:employees,id',
            'date' => 'required|date',
            'clock_in' => 'nullable',
            'clock_out' => 'nullable',
            'status' => 'required|string',
            'late_minutes' => 'nullable|integer|min:0',
            'notes' => 'nullable|string',
        ]);

        // Pastikan team & karyawan berada dalam scope perusahaan aktif (anti cross-company)
        $team = SpecialTeam::findOrFail($request->special_team_id);
        $employee = Employee::findOrFail($request->employee_id);

        $cleanDate = Carbon::parse($request->date, 'Asia/Jakarta')->format('Y-m-d');
        $statusLower = strtolower(trim((string) $request->status));
        $isNonPresentStatus = in_array($statusLower, ['absent', 'alpha', 'sick', 'permit', 'excused', 'off'], true);

        $normalizeTime = function ($val): ?string {
            $str = trim((string) ($val ?? ''));
            if ($str === '') return null;
            return strlen($str) === 5 ? $str . ':00' : $str;
        };

        $clockIn = $isNonPresentStatus ? null : $normalizeTime($request->clock_in);
        $clockOut = $isNonPresentStatus ? null : $normalizeTime($request->clock_out);
        $lateMinutes = $isNonPresentStatus ? 0 : (int) ($request->late_minutes ?? 0);

        if ($statusLower === 'late' && $lateMinutes === 0 && !empty($clockIn)) {
            if (!empty($team->start_time)) {
                $scheduledStart = Carbon::parse($cleanDate . ' ' . $team->start_time, 'Asia/Jakarta');
                $clockInCarbon = Carbon::parse($cleanDate . ' ' . $clockIn, 'Asia/Jakarta');
                if ($clockInCarbon->greaterThan($scheduledStart)) {
                    $lateMinutes = (int) round($scheduledStart->diffInMinutes($clockInCarbon));
                }
            }
        } elseif ($statusLower === 'present') {
            $lateMinutes = 0;
        }

        $savedAtt = SpecialAttendance::updateOrCreate(
            [
                'special_team_id' => $team->id,
                'employee_id' => $employee->id,
                'date' => $cleanDate,
            ],
            [
                'clock_in' => $clockIn,
                'clock_out' => $clockOut,
                'status' => $statusLower,
                'late_minutes' => $lateMinutes,
                'notes' => $request->notes ?: 'Koreksi / Input Manual Admin',
            ]
        );

        // Bersihkan potongan pending yang sudah tidak berlaku (misal admin memperbaiki jam pulang atau memutihkan telat)
        $nowJkt = Carbon::now('Asia/Jakarta');
        $staleRefs = [];
        if ($statusLower !== 'late' && $lateMinutes === 0) {
            $staleRefs[] = "SPECIAL_DED_LATE_{$team->id}_{$employee->id}_{$cleanDate}";
        }
        if ($isNonPresentStatus || !AttendanceCalculatorService::isSpecialMissingClockOut($savedAtt, $team, $nowJkt)) {
            $staleRefs[] = "SPECIAL_DED_NO_OUT_{$team->id}_{$employee->id}_{$cleanDate}";
        }
        if (!empty($staleRefs)) {
            Deduction::where('status', 'pending')->whereIn('reference_id', $staleRefs)->delete();
        }

        return back()->with('success', 'Data absensi karyawan berhasil diperbarui oleh Admin.');
    }

    /**
     * Admin Hapus Rekap Absensi
     */
    public function adminDeleteAttendance(SpecialAttendance $attendance)
    {
        $user = auth()->user();
        if (!$user || (!AttendanceCalculatorService::isAttendanceHrdOrFinance($user) && !$user->can('attendances_special_tab_admin') && !$user->can('attendances_special_manage') && !$user->can('attendance_report_btn_delete'))) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus data absensi admin tim khusus.');
        }

        if ($attendance->photo_in && Storage::disk('public')->exists($attendance->photo_in)) {
            Storage::disk('public')->delete($attendance->photo_in);
        }
        if ($attendance->photo_out && Storage::disk('public')->exists($attendance->photo_out)) {
            Storage::disk('public')->delete($attendance->photo_out);
        }

        AttendanceCalculatorService::cleanupPendingDeductionsForSpecialAttendance($attendance);
        $attendance->delete();
        return back()->with('success', 'Catatan absensi berhasil dihapus.');
    }

    /**
     * Sinkronkan Potongan & Reward Tim Khusus ke Payroll (secara kanonik via AttendanceCalculatorService)
     */
    public function syncToPayroll(Request $request)
    {
        $user = auth()->user();
        if (!$user || (!AttendanceCalculatorService::isAttendanceHrdOrFinance($user) && !$user->can('attendances_sync_payroll'))) {
            abort(403, 'Anda tidak memiliki hak akses untuk menyinkronkan data tim khusus ke modul Payroll.');
        }

        $request->validate([
            'special_team_id' => 'nullable',
            'month' => 'required|date_format:Y-m',
        ]);

        $month = $request->month;
        $isSyncAll = empty($request->special_team_id) || $request->special_team_id === 'all';
        $targetTeams = $isSyncAll
            ? SpecialTeam::where('is_active', true)->get()
            : SpecialTeam::where('id', $request->special_team_id)->get();

        // 1. Sinkronkan seluruh potongan absensi secara terpadu
        $deductionSyncRes = AttendanceCalculatorService::syncMonthlyToPayroll($month);
        $totalSyncedDeductions = (int) ($deductionSyncRes['synced_deductions_count'] ?? 0);

        // 2. Sinkronkan Reward Absen Terbaik Tim Khusus secara kanonik (anti-dobel & hormati modul best_attendance)
        $isMonthCompleted = Carbon::parse($month . '-01', 'Asia/Jakarta')->endOfMonth()->endOfDay()->isPast();
        $activeCompany = \App\Models\Company::findSafe(\App\Models\Role::resolveActiveCompanyId());
        $bestAttEnabled = !$activeCompany || $activeCompany->is_holding || $activeCompany->hasModule('best_attendance');
        $totalSyncedRewards = 0;
        if ($isSyncAll && $isMonthCompleted && $bestAttEnabled && Setting::forActiveCompany('attendance_reward_special_team_enabled', '1') === '1') {
            $rewardRes = AttendanceCalculatorService::syncBestAttendanceRewardsToPayroll($month, 'special', null);
            $totalSyncedRewards = (int) ($rewardRes['synced_count'] ?? 0);
        }

        $label = $isSyncAll ? 'Seluruh Tim Khusus (3 Tim)' : ($targetTeams->first()?->name ?? 'Tim Khusus');
        $rewardNote = $totalSyncedRewards > 0 ? " & {$totalSyncedRewards} reward absen terbaik." : ($isMonthCompleted ? "." : " (Reward tim khusus dievaluasi setelah 1 bulan selesai).");
        return back()->with('success', "Berhasil menyinkronkan data {$label} ke Penggajian: {$totalSyncedDeductions} potongan{$rewardNote}");
    }

    /**
     * Pastikan 3 grup default Tim Khusus tersedia pada scope perusahaan aktif tanpa membocorkan CompanyScope.
     */
    private function ensureDefaultSpecialTeams(): void
    {
        $defaults = [
            [
                'patterns' => ['%bc-4%', '%bc 4%', '%bc4%'],
                'code' => 'BC-04',
                'name' => 'TIM BC-4',
                'description' => 'Grup absensi tim operasional BC-4 tanpa batasan radius kantor.',
            ],
            [
                'patterns' => ['%serbu%'],
                'code' => 'TS-01',
                'name' => 'TIM SERBU',
                'description' => 'Grup absensi tim serbu maintenance dan insidental tanpa batasan radius kantor.',
            ],
            [
                'patterns' => ['%khusus%'],
                'code' => 'TK-01',
                'name' => 'GRUP TIM KHUSUS',
                'description' => 'Grup absensi tim khusus operasional dan lapangan tanpa batasan radius kantor.',
            ],
        ];

        foreach ($defaults as $def) {
            $exists = SpecialTeam::where(function ($q) use ($def) {
                foreach ($def['patterns'] as $idx => $pattern) {
                    if ($idx === 0) {
                        $q->where('name', 'like', $pattern);
                    } else {
                        $q->orWhere('name', 'like', $pattern);
                    }
                }
                $q->orWhere('code', $def['code']);
            })->exists();

            if (!$exists) {
                SpecialTeam::create([
                    'name' => $def['name'],
                    'code' => $def['code'],
                    'start_time' => '08:30:00',
                    'end_time' => '18:00:00',
                    'tolerance_minutes' => 15,
                    'without_radius' => true,
                    'late_deduction_amount' => 10000,
                    'no_out_deduction_amount' => 10000,
                    'alpha_deduction_amount' => 35000,
                    'description' => $def['description'],
                    'is_active' => true,
                ]);
            }
        }
    }

    private function respondError(Request $request, string $msg, int $status = 422)
    {
        if ($request->wantsJson()) {
            return response()->json(['message' => $msg, 'error' => $msg], $status);
        }

        return back()->with('error', $msg);
    }

    /**
     * Simpan string base64 gambar selfie ke storage disk (dengan validasi keabsahan gambar & nama file unik)
     */
    private function saveBase64Photo(string $base64Data, string $folder, string $filename): string
    {
        $raw = trim($base64Data);
        if (preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,/i', $raw, $type)) {
            $data = substr($raw, strpos($raw, ',') + 1);
            $ext = strtolower($type[1]) === 'jpeg' ? 'jpg' : strtolower($type[1]);
        } else {
            $data = preg_replace('/^data:[^,]+,/', '', $raw);
            $ext = 'jpg';
        }

        $decoded = base64_decode(str_replace(' ', '+', $data), true);
        if ($decoded === false || strlen($decoded) < 500) {
            throw new \Exception('Foto selfie tidak valid atau kosong. Silakan ambil ulang foto selfie Anda.');
        }

        $imgInfo = @getimagesizefromstring($decoded);
        if ($imgInfo === false || empty($imgInfo[0]) || empty($imgInfo[1])) {
            throw new \Exception('File foto selfie rusak atau bukan gambar yang sah. Silakan ambil ulang foto selfie.');
        }

        $suffix = time() . '_' . substr(bin2hex(random_bytes(3)), 0, 6);
        $filePath = "{$folder}/{$filename}_{$suffix}.{$ext}";
        if (!Storage::disk('public')->put($filePath, $decoded)) {
            throw new \Exception('Gagal menyimpan file foto selfie ke penyimpanan server. Silakan coba lagi.');
        }

        return $filePath;
    }
}
