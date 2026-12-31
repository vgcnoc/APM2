<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Attendance;
use App\Models\AttendanceLeave;
use App\Models\Deduction;
use App\Models\Employee;
use App\Models\FieldDuty;
use App\Models\Incentive;
use App\Models\Payroll;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\SpecialAttendance;
use App\Models\SpecialTeam;
use App\Models\SpecialTeamMember;
use App\Models\User;
use App\Models\WorkSchedule;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AttendanceCalculatorService
{
    /**
     * Cek apakah user memiliki hak akses Admin / Super Admin untuk modul absensi.
     */
    public static function isAttendanceAdmin(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        $role = strtolower(trim((string) ($user->role ?? '')));
        if (in_array($role, ['admin', 'super admin', 'superadmin'], true)) {
            return true;
        }

        try {
            if (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'super admin', 'superadmin'])) {
                return true;
            }
        } catch (\Throwable $e) {
            // Abaikan bila tabel role Spatie belum di-seed pada environment test ringan
        }

        return false;
    }

    /**
     * Cek apakah user adalah Admin, Super Admin, HRD, atau Finance.
     */
    public static function isAttendanceHrdOrFinance(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        if (self::isAttendanceAdmin($user)) {
            return true;
        }

        $role = strtolower(trim((string) ($user->role ?? '')));
        if (in_array($role, ['hrd', 'finance', 'hrd & finance'], true)) {
            return true;
        }

        try {
            if (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['hrd', 'finance', 'hrd & finance'])) {
                return true;
            }
        } catch (\Throwable $e) {
        }

        return false;
    }

    /**
     * Temukan data Employee yang terhubung dengan akun User login.
     */
    public static function resolveEmployeeForUser(?User $user): ?Employee
    {
        if (!$user) {
            return null;
        }

        if (!empty($user->email)) {
            $emp = Employee::whereRaw('LOWER(TRIM(email)) = ?', [strtolower(trim((string) $user->email))])->first();
            if ($emp) {
                return $emp;
            }
        }

        if (!empty($user->phone)) {
            $emp = Employee::where('phone', $user->phone)->first();
            if ($emp) {
                return $emp;
            }
        }

        if (!empty($user->name)) {
            $emp = Employee::where('name', $user->name)->first();
            if ($emp) {
                return $emp;
            }
        }

        return null;
    }

    /**
     * Cek apakah User yang login berhak melakukan aksi absensi atas nama Employee target (anti-IDOR).
     */
    public static function canActForEmployee(
        ?User $user,
        Employee $employee,
        array $elevatedPermissions = ['attendances_manage'],
        bool $allowAreaScope = false
    ): bool {
        if (!$user) {
            return false;
        }

        if (self::isAttendanceAdmin($user)) {
            return true;
        }

        foreach ($elevatedPermissions as $perm) {
            if ($user->can($perm)) {
                return true;
            }
        }

        $ownEmployee = self::resolveEmployeeForUser($user);
        return $ownEmployee !== null && (int) $ownEmployee->id === (int) $employee->id;
    }

    /**
     * Bersihkan potongan payroll pending yang terkait satu catatan Attendance yang dihapus.
     */
    public static function cleanupPendingDeductionsForAttendance(Attendance $attendance): void
    {
        $dateStr = is_string($attendance->date) ? substr($attendance->date, 0, 10) : $attendance->date?->format('Y-m-d');
        if (!$dateStr || !$attendance->employee_id) {
            return;
        }

        $empId = (int) $attendance->employee_id;
        Deduction::where('status', 'pending')
            ->whereIn('reference_id', [
                "ATT_LATE_{$empId}_{$dateStr}",
                "ATT_NO_OUT_{$empId}_{$dateStr}",
                "ATT_EARLY_{$empId}_{$dateStr}",
            ])
            ->delete();
    }

    /**
     * Bersihkan potongan payroll pending yang terkait satu catatan SpecialAttendance yang dihapus.
     */
    public static function cleanupPendingDeductionsForSpecialAttendance(SpecialAttendance $attendance): void
    {
        $dateStr = is_string($attendance->date) ? substr($attendance->date, 0, 10) : $attendance->date?->format('Y-m-d');
        if (!$dateStr || !$attendance->employee_id) {
            return;
        }

        $empId = (int) $attendance->employee_id;
        $teamId = (int) $attendance->special_team_id;
        Deduction::where('status', 'pending')
            ->whereIn('reference_id', [
                "SPECIAL_DED_LATE_{$teamId}_{$empId}_{$dateStr}",
                "SPECIAL_DED_NO_OUT_{$teamId}_{$empId}_{$dateStr}",
            ])
            ->delete();
    }

    /**
     * Sinkronkan catatan Attendance yang sudah ada apabila Jadwal Kerja / Shift pada tanggal tersebut diubah.
     * Mencegah bug shift lama (misal terlambat palsu atau auto-closed prematur) saat admin/HRD memperbarui shift karyawan.
     */
    public static function syncExistingAttendanceWithSchedule(int $employeeId, string $date, ?WorkSchedule $schedule): ?Attendance
    {
        $cleanDate = substr($date, 0, 10);
        $attendance = Attendance::withoutGlobalScopes()
            ->where('employee_id', $employeeId)
            ->whereDate('date', $cleanDate)
            ->first();

        if (!$attendance) {
            return null;
        }

        if (!$schedule || $schedule->status !== 'work' || empty($schedule->shift_id)) {
            if ($schedule && $schedule->status === 'off' && $attendance->clock_in && $attendance->attendance_type === 'wfo') {
                $attendance->work_schedule_id = $schedule->id;
                $attendance->attendance_type = 'lembur';
                $attendance->status = 'present';
                $attendance->late_minutes = 0;
                $attendance->save();

                Deduction::where('status', 'pending')
                    ->where('reference_id', "ATT_LATE_{$employeeId}_{$cleanDate}")
                    ->delete();
            }

            return $attendance;
        }

        $newShift = Shift::withoutGlobalScopes()->find($schedule->shift_id);
        if (!$newShift) {
            return $attendance;
        }

        $attendance->work_schedule_id = $schedule->id;
        $attendance->shift_id = $newShift->id;
        $attendance->setRelation('shift', $newShift);

        $notesLower = strtolower((string) ($attendance->notes ?? ''));
        $isDispensated = $attendance->status === 'present' && (
            str_contains($notesLower, 'dispensasi') ||
            str_contains($notesLower, 'kompensasi') ||
            str_contains($notesLower, 'disesuaikan') ||
            str_contains($notesLower, 'tepat waktu')
        );

        if (!empty($attendance->clock_in) && !in_array($attendance->attendance_type, ['dinas_luar', 'lembur'], true) && !$isDispensated) {
            $tz = 'Asia/Jakarta';
            $shiftWindow = self::resolveShiftWindow($cleanDate, $newShift, $tz);
            $clockInTime = self::resolveClockInDateTime($attendance, $newShift, $tz);

            if ($shiftWindow && $clockInTime) {
                $shiftStartTime = $shiftWindow['start'];
                $toleranceMinutes = (int) ($newShift->tolerance_minutes ?? Setting::forActiveCompany('attendance_late_tolerance', 15));
                $lateThreshold = $shiftStartTime->copy()->addMinutes($toleranceMinutes);

                if ($clockInTime->greaterThan($lateThreshold)) {
                    $attendance->status = 'late';
                    $attendance->late_minutes = (int) round($shiftStartTime->diffInMinutes($clockInTime));
                } else {
                    $attendance->status = 'present';
                    $attendance->late_minutes = 0;
                    Deduction::where('status', 'pending')
                        ->where('reference_id', "ATT_LATE_{$employeeId}_{$cleanDate}")
                        ->delete();
                }
            }
        }

        // Jika catatan auto-closed berasal dari batas checkout shift lama padahal batas shift baru masih terbuka, bersihkan
        if (empty($attendance->clock_out) && str_contains(strtolower((string) ($attendance->notes ?? '')), 'auto-closed')) {
            $newDeadline = self::resolveCheckoutDeadline($attendance, null, null, 'Asia/Jakarta');
            if (Carbon::now('Asia/Jakarta')->lessThanOrEqualTo($newDeadline)) {
                $cleanedNote = preg_replace('/\s*\|?\s*Auto-Closed oleh Sistem \([^)]*\)/i', '', (string) $attendance->notes);
                $attendance->notes = trim($cleanedNote) !== '' ? trim($cleanedNote) : null;

                Deduction::where('status', 'pending')
                    ->where('reference_id', "ATT_NO_OUT_{$employeeId}_{$cleanDate}")
                    ->delete();
            }
        }

        $attendance->save();

        return $attendance;
    }

    /**
     * Dapatkan detail periode rentang tanggal kustom (start_date s/d end_date) untuk laporan absensi.
     */
    public static function getCustomPeriodDetails(Carbon $startDate, Carbon $endDate): array
    {
        $tz = 'Asia/Jakarta';
        $today = Carbon::today($tz);
        $nowCalc = Carbon::now($tz);

        $start = $startDate->copy()->setTimezone($tz)->startOfDay();
        $end = $endDate->copy()->setTimezone($tz)->endOfDay();
        if ($end->lessThan($start)) {
            [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
        }

        $deadlineMode = Setting::forActiveCompany('attendance_checkout_deadline_mode', 'shift_relative');
        $cutoffTimeCalc = $deadlineMode === 'shift_relative'
            ? '23:30'
            : self::normalizeTimeStr(Setting::forActiveCompany('attendance_checkout_deadline_time', '23:30'), '23:30');
        $isTodayClosedCalc = $nowCalc->format('H:i') >= $cutoffTimeCalc;

        $containsToday = $today->between($start->copy()->startOfDay(), $end->copy()->endOfDay());
        $isPastRange = $end->copy()->endOfDay()->isBefore($today->copy()->startOfDay());
        $isFutureRange = $start->copy()->startOfDay()->isAfter($today->copy()->endOfDay());

        $effectiveCutoffDate = $containsToday
            ? ($isTodayClosedCalc ? $today->copy() : $today->copy()->subDay())
            : ($isPastRange ? $end->copy()->startOfDay() : $start->copy()->subDay());

        $totalCalendarDays = (int) $start->diffInDays($end) + 1;
        $totalWorkDays = 0;
        $elapsedWorkDays = 0;

        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            if (!$cursor->isSunday()) {
                $totalWorkDays++;
                if ($cursor->lte($effectiveCutoffDate)) {
                    $elapsedWorkDays++;
                }
            }
            $cursor->addDay();
        }

        return [
            'month' => $start->format('Y-m'),
            'year' => (int) $start->format('Y'),
            'month_number' => (int) $start->format('m'),
            'month_label' => $start->translatedFormat('d M Y') . ' - ' . $end->translatedFormat('d M Y'),
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'),
            'start_datetime' => $start,
            'end_datetime' => $end,
            'effective_cutoff_date' => $effectiveCutoffDate->format('Y-m-d'),
            'total_calendar_days' => $totalCalendarDays,
            'total_work_days' => $totalWorkDays,
            'elapsed_work_days' => $elapsedWorkDays,
            'is_current_month' => $containsToday,
            'is_past_month' => $isPastRange,
            'is_future_month' => $isFutureRange,
            'period_label' => $start->translatedFormat('d M Y') . ' s/d ' . $end->translatedFormat('d M Y'),
            'is_today_closed' => $isTodayClosedCalc,
        ];
    }

    /**
     * Dapatkan detail periode bulan cerdas: dari tanggal 01 awal bulan s/d akhir bulan (28/29/30/31).
     * Menghitung total hari kalender, total hari kerja, dan hari kerja yang telah berjalan.
     */
    public static function getMonthPeriodDetails(?string $month = null): array
    {
        $today = Carbon::today('Asia/Jakarta');
        
        if (empty($month)) {
            $month = $today->format('Y-m');
        }

        $startOfMonth = Carbon::parse($month . '-01', 'Asia/Jakarta')->startOfMonth()->startOfDay();
        $endOfMonth = (clone $startOfMonth)->endOfMonth()->endOfDay();

        $isCurrentMonth = ($month === $today->format('Y-m'));
        $isPastMonth = $startOfMonth->isBefore($today->copy()->startOfMonth());
        $isFutureMonth = $startOfMonth->isAfter($today->copy()->endOfMonth());

        $nowCalc = Carbon::now('Asia/Jakarta');
        $deadlineMode = Setting::forActiveCompany('attendance_checkout_deadline_mode', 'shift_relative');
        // Pada mode shift_relative, jangan menutup hari kerja lebih awal di jam fixed (mis. 19:30)
        // karena shift sore/malam (15:00-23:00 / lintas hari) masih berlangsung.
        $cutoffTimeCalc = $deadlineMode === 'shift_relative'
            ? '23:30'
            : self::normalizeTimeStr(Setting::forActiveCompany('attendance_checkout_deadline_time', '23:30'), '23:30');
        $isTodayClosedCalc = $nowCalc->format('H:i') >= $cutoffTimeCalc;

        // Batas hari kerja yang telah selesai dievaluasi:
        // Jika bulan berjalan: jika jam sekarang belum melewati batas checkout malam (23:30), maka hari ini masih berlangsung sehingga cutoff adalah kemarin.
        $effectiveCutoffDate = $isCurrentMonth 
            ? ($isTodayClosedCalc ? $today->copy() : $today->copy()->subDay()) 
            : ($isPastMonth ? $endOfMonth->copy() : $startOfMonth->copy()->subDay());

        // Hitung hari kerja (Senin - Sabtu, Minggu off)
        $totalCalendarDays = $startOfMonth->daysInMonth;
        $totalWorkDays = 0;
        $elapsedWorkDays = 0;

        $cursor = $startOfMonth->copy();
        while ($cursor->lte($endOfMonth)) {
            // Standar operasional: hari kerja selain hari Minggu
            if (!$cursor->isSunday()) {
                $totalWorkDays++;
                if ($cursor->lte($effectiveCutoffDate)) {
                    $elapsedWorkDays++;
                }
            }
            $cursor->addDay();
        }

        return [
            'month' => $month,
            'year' => (int) $startOfMonth->format('Y'),
            'month_number' => (int) $startOfMonth->format('m'),
            'month_label' => $startOfMonth->translatedFormat('F Y'),
            'start_date' => $startOfMonth->format('Y-m-d'),
            'end_date' => $endOfMonth->format('Y-m-d'),
            'start_datetime' => $startOfMonth,
            'end_datetime' => $endOfMonth,
            'effective_cutoff_date' => $effectiveCutoffDate->format('Y-m-d'),
            'total_calendar_days' => $totalCalendarDays,
            'total_work_days' => $totalWorkDays,
            'elapsed_work_days' => $elapsedWorkDays,
            'is_current_month' => $isCurrentMonth,
            'is_past_month' => $isPastMonth,
            'is_future_month' => $isFutureMonth,
            'period_label' => "01 {$startOfMonth->translatedFormat('M Y')} s/d {$endOfMonth->translatedFormat('d M Y')}",
            'is_today_closed' => $isTodayClosedCalc,
        ];
    }

    /**
     * Kebijakan absensi, potongan otomatis, dan mode roster per perusahaan (3-lapis fleksibel).
     */
    public static function resolveCompanyAttendancePolicy(?int $companyId = null): array
    {
        $targetCompanyId = ($companyId && $companyId > 0) ? $companyId : \App\Models\Role::resolveActiveCompanyId();
        $company = \App\Models\Company::findSafe($targetCompanyId);
        $hasAttendanceModule = !$company || $company->is_holding || $company->hasModule('attendance');

        $rawAutoDeduction = Setting::ownForCompany($targetCompanyId, 'attendance_auto_deduction_enabled', null);
        if (!$hasAttendanceModule) {
            $autoDeductionEnabled = false;
        } elseif ($rawAutoDeduction !== null && $rawAutoDeduction !== '') {
            $autoDeductionEnabled = $rawAutoDeduction === '1';
        } else {
            $autoDeductionEnabled = Setting::forCompany($targetCompanyId, 'attendance_auto_deduction_enabled', '1') === '1';
        }

        $rawRosterMode = (string) (Setting::ownForCompany($targetCompanyId, 'work_schedule_mode', '') ?? '');
        if (in_array($rawRosterMode, ['strict_shift', 'flexible'], true)) {
            $workScheduleMode = $rawRosterMode;
        } else {
            $workScheduleMode = $hasAttendanceModule
                ? (Setting::forCompany($targetCompanyId, 'work_schedule_mode', 'strict_shift') ?: 'strict_shift')
                : 'flexible';
        }
        if (!in_array($workScheduleMode, ['strict_shift', 'flexible'], true)) {
            $workScheduleMode = 'strict_shift';
        }

        return [
            'company_id' => $targetCompanyId,
            'has_attendance_module' => $hasAttendanceModule,
            'auto_deduction_enabled' => $autoDeductionEnabled,
            'work_schedule_mode' => $workScheduleMode,
        ];
    }

    /**
     * Ambil pengaturan penalti dan aturan presensi
     */
    public static function getAttendanceSettings(): array
    {
        $latePenaltyMode = Setting::forActiveCompany('attendance_late_mode', Setting::forActiveCompany('attendance_late_penalty_mode', 'Per Kejadian'));
        $latePenaltyModeSlug = str_contains(strtolower($latePenaltyMode), 'menit') ? 'per_menit' : 'per_kejadian';

        return [
            'late_enabled' => Setting::forActiveCompany('attendance_late_enabled', Setting::forActiveCompany('attendance_late_penalty_enabled', '1')) === '1',
            'late_mode' => $latePenaltyModeSlug,
            'late_fixed_amount' => (float) Setting::forActiveCompany('attendance_late_amount', 10000),
            'late_per_minute_amount' => (float) Setting::forActiveCompany('attendance_late_per_minute_amount', Setting::forActiveCompany('attendance_late_penalty_per_minute', 1000)),
            'late_tolerance_minutes' => (int) Setting::forActiveCompany('attendance_late_tolerance', 15),

            'missing_out_enabled' => Setting::forActiveCompany('attendance_missing_out_enabled', Setting::forActiveCompany('attendance_missing_out_penalty_enabled', '1')) === '1',
            'missing_out_amount' => (float) Setting::forActiveCompany('attendance_missing_out_amount', 10000),

            'early_leave_enabled' => Setting::forActiveCompany('attendance_early_leave_enabled', Setting::forActiveCompany('attendance_early_leave_penalty_enabled', '1')) === '1',
            'early_leave_amount' => (float) Setting::forActiveCompany('attendance_early_leave_amount', 10000),
            'early_leave_tolerance' => self::resolveEarlyLeaveTolerance(),

            'alpha_enabled' => Setting::forActiveCompany('attendance_alpha_enabled', Setting::forActiveCompany('attendance_alpha_penalty_enabled', '1')) === '1',
            'alpha_amount' => (float) Setting::forActiveCompany('attendance_alpha_amount', 35000),

            'sick_no_cert_enabled' => Setting::forActiveCompany('attendance_sick_no_cert_enabled', '1') === '1',
            'sick_no_cert_amount' => (float) Setting::forActiveCompany('attendance_sick_no_cert_amount', 20000),

            'permit_enabled' => Setting::forActiveCompany('attendance_permit_enabled', '1') === '1',
            'permit_amount' => (float) Setting::forActiveCompany('attendance_permit_amount', 25000),

            'checkout_auto_lock' => Setting::forActiveCompany('attendance_checkout_auto_lock', '1') === '1',
            'checkout_deadline_mode' => Setting::forActiveCompany('attendance_checkout_deadline_mode', 'shift_relative'),
            'checkout_deadline_time' => self::normalizeTimeStr(Setting::forActiveCompany('attendance_checkout_deadline_time', '23:30'), '23:30'),
            'checkout_deadline_hours' => max(1, (int) Setting::forActiveCompany('attendance_checkout_deadline_hours', 4)),
            'checkout_min_work_hours' => max(0, (int) Setting::forActiveCompany('attendance_checkout_min_work_hours', 4)),
            'special_deadline_time' => self::normalizeTimeStr(Setting::forActiveCompany('attendance_special_deadline_time', '23:30'), '23:30'),
            'cron_enabled' => Setting::forActiveCompany('attendance_cron_enabled', '1') === '1',
        ];
    }

    /**
     * Normalisasi string jam ke format HH:MM yang valid
     */
    public static function normalizeTimeStr(?string $time, string $fallback = '23:30'): string
    {
        if (!$time) {
            return $fallback;
        }

        $trimmed = trim($time);
        if (preg_match('/^(\d{1,2}):(\d{2})/', $trimmed, $m)) {
            $h = max(0, min(23, (int) $m[1]));
            $min = max(0, min(59, (int) $m[2]));
            return sprintf('%02d:%02d', $h, $min);
        }

        return $fallback;
    }

    /**
     * Toleransi pulang lebih awal (dalam menit)
     */
    public static function resolveEarlyLeaveTolerance(): int
    {
        $checkoutTol = (int) Setting::forActiveCompany('attendance_checkout_early_tolerance', 15);
        $deductionTol = (int) Setting::forActiveCompany('attendance_early_leave_tolerance', 0);

        return max(0, $deductionTol > 0 ? $deductionTol : $checkoutTol);
    }

    /**
     * Hitung rentang waktu mulai & selesai shift untuk tanggal presensi tertentu (mendukung lintas hari / shift malam)
     */
    public static function resolveShiftWindow(string $dateStr, ?object $shift, string $tz = 'Asia/Jakarta'): ?array
    {
        if (!$shift || empty($shift->start_time) || empty($shift->end_time)) {
            return null;
        }

        $cleanDate = substr($dateStr, 0, 10);
        $startStr = self::normalizeTimeStr($shift->start_time, '08:00');
        $endStr = self::normalizeTimeStr($shift->end_time, '17:00');

        $start = Carbon::createFromFormat('Y-m-d H:i', "{$cleanDate} {$startStr}", $tz)->startOfMinute();
        $end = Carbon::createFromFormat('Y-m-d H:i', "{$cleanDate} {$endStr}", $tz)->startOfMinute();

        $isCrossMidnight = method_exists($shift, 'isCrossMidnight')
            ? $shift->isCrossMidnight()
            : (!empty($shift->is_night_shift) || $end->lessThanOrEqualTo($start));
        if ($isCrossMidnight) {
            $end->addDay();
        }

        return [
            'start' => $start,
            'end' => $end,
            'is_cross_midnight' => $isCrossMidnight,
        ];
    }

    /**
     * Resolusi jam paling awal seorang karyawan diizinkan melakukan absen masuk.
     * Menggunakan jam mulai shift dikurangi batas waktu absen lebih awal (default: 60 menit / 1 jam).
     */
    public static function resolveEarliestClockInTime(
        string $dateStr,
        ?object $shift,
        ?int $earlyLimitMinutes = null,
        string $tz = 'Asia/Jakarta'
    ): ?Carbon {
        if (!$shift || empty($shift->start_time)) {
            return null;
        }

        $window = self::resolveShiftWindow($dateStr, $shift, $tz);
        if (!$window || empty($window['start'])) {
            return null;
        }

        if ($earlyLimitMinutes === null) {
            $earlyLimitMinutes = max(1, (int) Setting::forActiveCompany('attendance_clock_in_early_limit_minutes', 60));
        }

        return $window['start']->copy()->subMinutes($earlyLimitMinutes);
    }

    /**
     * Cek apakah jendela absensi masuk (Clock-In Window) sudah dibuka atau masih terkunci karena terlalu awal.
     *
     * Mendukung:
     * - Shift reguler (pagi, siang, sore)
     * - Shift malam / lintas hari (cross midnight)
     * - Konfigurasi fleksibel menit sebelum shift (default 60 menit / 1 jam)
     */
    public static function isClockInWindowOpen(
        string $dateStr,
        ?object $shift,
        ?Carbon $now = null,
        ?int $earlyLimitMinutes = null,
        ?bool $limitEnabled = null,
        string $tz = 'Asia/Jakarta'
    ): array {
        $now = $now ? $now->copy()->setTimezone($tz) : Carbon::now($tz);

        if ($limitEnabled === null) {
            $limitEnabled = Setting::forActiveCompany('attendance_clock_in_early_limit_enabled', '1') === '1';
        }

        if ($earlyLimitMinutes === null) {
            $earlyLimitMinutes = max(1, (int) Setting::forActiveCompany('attendance_clock_in_early_limit_minutes', 60));
        }

        if (!$limitEnabled || !$shift || empty($shift->start_time)) {
            return [
                'is_restricted' => false,
                'is_open' => true,
                'shift_start' => null,
                'shift_end' => null,
                'earliest_time' => null,
                'minutes_until_open' => 0,
                'early_limit_minutes' => $earlyLimitMinutes,
                'limit_enabled' => $limitEnabled,
            ];
        }

        $window = self::resolveShiftWindow($dateStr, $shift, $tz);
        if (!$window || empty($window['start'])) {
            return [
                'is_restricted' => false,
                'is_open' => true,
                'shift_start' => null,
                'shift_end' => null,
                'earliest_time' => null,
                'minutes_until_open' => 0,
                'early_limit_minutes' => $earlyLimitMinutes,
                'limit_enabled' => $limitEnabled,
            ];
        }

        $shiftStart = $window['start'];
        $earliestTime = $shiftStart->copy()->subMinutes($earlyLimitMinutes);

        // Jika waktu sekarang masih sebelum waktu paling awal absen dibuka
        if ($now->lessThan($earliestTime)) {
            $diffMinutes = (int) ceil($now->diffInRealMinutes($earliestTime, false));
            return [
                'is_restricted' => true,
                'is_open' => false,
                'shift_start' => $shiftStart,
                'shift_end' => $window['end'],
                'earliest_time' => $earliestTime,
                'minutes_until_open' => max(1, $diffMinutes),
                'early_limit_minutes' => $earlyLimitMinutes,
                'limit_enabled' => true,
            ];
        }

        return [
            'is_restricted' => true,
            'is_open' => true,
            'shift_start' => $shiftStart,
            'shift_end' => $window['end'],
            'earliest_time' => $earliestTime,
            'minutes_until_open' => 0,
            'early_limit_minutes' => $earlyLimitMinutes,
            'limit_enabled' => true,
        ];
    }

    /**
     * Evaluasi apakah jendela waktu absen pulang (clock-out) sudah dibuka.
     * Karyawan tidak boleh melakukan absen pulang mendahului jam selesai shift jika proteksi diaktifkan.
     */
    public static function isClockOutWindowOpen(
        string $dateStr,
        ?object $shift,
        ?Carbon $now = null,
        ?int $earlyToleranceMinutes = null,
        ?bool $limitEnabled = null,
        string $tz = 'Asia/Jakarta'
    ): array {
        $now = $now ? $now->copy()->setTimezone($tz) : Carbon::now($tz);

        if ($limitEnabled === null) {
            $limitEnabled = Setting::forActiveCompany('attendance_clock_out_early_restriction_enabled', '1') === '1';
        }

        if ($earlyToleranceMinutes === null) {
            $earlyToleranceMinutes = (int) Setting::forActiveCompany('attendance_clock_out_early_tolerance_minutes', 0);
        }

        if (!$limitEnabled || !$shift || empty($shift->end_time)) {
            return [
                'is_restricted' => false,
                'is_open' => true,
                'shift_start' => null,
                'shift_end' => null,
                'earliest_time' => null,
                'minutes_until_open' => 0,
                'early_tolerance_minutes' => $earlyToleranceMinutes,
                'limit_enabled' => $limitEnabled,
            ];
        }

        $window = self::resolveShiftWindow($dateStr, $shift, $tz);
        if (!$window || empty($window['end'])) {
            return [
                'is_restricted' => false,
                'is_open' => true,
                'shift_start' => null,
                'shift_end' => null,
                'earliest_time' => null,
                'minutes_until_open' => 0,
                'early_tolerance_minutes' => $earlyToleranceMinutes,
                'limit_enabled' => $limitEnabled,
            ];
        }

        $shiftEnd = $window['end'];
        $earliestTime = $shiftEnd->copy()->subMinutes(max(0, $earlyToleranceMinutes));

        // Jika waktu sekarang masih sebelum waktu paling awal absen pulang dibuka
        if ($now->lessThan($earliestTime)) {
            $diffMinutes = (int) ceil($now->diffInRealMinutes($earliestTime, false));
            return [
                'is_restricted' => true,
                'is_open' => false,
                'shift_start' => $window['start'],
                'shift_end' => $shiftEnd,
                'earliest_time' => $earliestTime,
                'minutes_until_open' => max(1, $diffMinutes),
                'early_tolerance_minutes' => $earlyToleranceMinutes,
                'limit_enabled' => true,
            ];
        }

        return [
            'is_restricted' => true,
            'is_open' => true,
            'shift_start' => $window['start'],
            'shift_end' => $shiftEnd,
            'earliest_time' => $earliestTime,
            'minutes_until_open' => 0,
            'early_tolerance_minutes' => $earlyToleranceMinutes,
            'limit_enabled' => true,
        ];
    }

    /**
     * Resolusi timestamp lengkap jam masuk (clock_in), termasuk bila karyawan shift malam absen masuk lewat pukul 00:00
     */
    public static function resolveClockInDateTime(Attendance $att, ?object $shift = null, string $tz = 'Asia/Jakarta'): ?Carbon
    {
        if (empty($att->clock_in)) {
            return null;
        }

        $dateStr = is_string($att->date) ? substr($att->date, 0, 10) : $att->date->format('Y-m-d');
        $sameDayClockIn = Carbon::parse("{$dateStr} {$att->clock_in}", $tz);

        $resolvedShift = $shift ?? ($att->relationLoaded('shift') && $att->shift ? $att->shift : ($att->shift_id ? Shift::find($att->shift_id) : null));
        if (!$resolvedShift && $att->work_schedule_id) {
            $resolvedShift = WorkSchedule::find($att->work_schedule_id)?->shift;
        }
        if (!$resolvedShift) {
            $resolvedShift = WorkSchedule::where('employee_id', $att->employee_id)->where('date', $dateStr)->first()?->shift ?: Employee::find($att->employee_id)?->shift;
        }

        $isCross = $resolvedShift && (
            method_exists($resolvedShift, 'isCrossMidnight')
                ? $resolvedShift->isCrossMidnight()
                : (!empty($resolvedShift->start_time) && !empty($resolvedShift->end_time) && $resolvedShift->end_time < $resolvedShift->start_time)
        );

        if ($isCross) {
            $window = self::resolveShiftWindow($dateStr, $resolvedShift, $tz);
            if ($window) {
                $nextDayClockIn = $sameDayClockIn->copy()->addDay();
                $diffSame = abs($sameDayClockIn->diffInMinutes($window['start']));
                $diffNext = abs($nextDayClockIn->diffInMinutes($window['start']));
                if ($diffNext < $diffSame) {
                    return $nextDayClockIn;
                }
            }
        }

        return $sameDayClockIn;
    }

    /**
     * Resolusi timestamp lengkap jam pulang (clock_out), mendukung lintas tengah malam / shift malam
     */
    public static function resolveClockOutDateTime(Attendance $att, ?object $shift = null, string $tz = 'Asia/Jakarta'): ?Carbon
    {
        if (empty($att->clock_out)) {
            return null;
        }

        $dateStr = is_string($att->date) ? substr($att->date, 0, 10) : $att->date->format('Y-m-d');
        $clockOutTime = Carbon::parse("{$dateStr} {$att->clock_out}", $tz);

        $resolvedShift = $shift ?? ($att->relationLoaded('shift') && $att->shift ? $att->shift : ($att->shift_id ? Shift::find($att->shift_id) : null));
        if (!$resolvedShift && $att->work_schedule_id) {
            $resolvedShift = WorkSchedule::find($att->work_schedule_id)?->shift;
        }
        if (!$resolvedShift) {
            $resolvedShift = WorkSchedule::where('employee_id', $att->employee_id)->where('date', $dateStr)->first()?->shift ?: Employee::find($att->employee_id)?->shift;
        }

        $window = self::resolveShiftWindow($dateStr, $resolvedShift, $tz);
        if ($window && $window['is_cross_midnight'] && $clockOutTime->lessThan($window['start'])) {
            $clockOutTime->addDay();
        }

        return $clockOutTime;
    }

    /**
     * Hitung batas waktu terakhir absen pulang (Clock-Out Cut-Off) berdasarkan tanggal & shift kerja.
     *
     * - Mode 'shift_relative': Jam Selesai Shift + N Jam (mendukung lintas hari / shift malam).
     * - Mode 'before_cron' / 'fixed_time': Menggunakan jam cut-off pengaturan untuk shift pagi/reguler,
     *   dan otomatis menyesuaikan ke (Jam Selesai Shift + N Jam) apabila shift berakhir mendekati (<30 menit)
     *   atau melewati jam cut-off (contoh: Shift 2 sampai 21:00/23:00 atau Shift Malam 23:00-08:00).
     */
    public static function resolveCheckoutDeadlineForShift(
        string $dateStr,
        ?object $shift = null,
        ?array $settings = null,
        string $tz = 'Asia/Jakarta'
    ): Carbon {
        $cleanDate = substr($dateStr, 0, 10);
        $mode = $settings['checkout_deadline_mode'] ?? Setting::forActiveCompany('attendance_checkout_deadline_mode', 'shift_relative');
        $deadlineTime = self::normalizeTimeStr(
            $settings['checkout_deadline_time'] ?? Setting::forActiveCompany('attendance_checkout_deadline_time', '23:30'),
            '23:30'
        );
        $deadlineHours = max(1, (int) ($settings['checkout_deadline_hours'] ?? Setting::forActiveCompany('attendance_checkout_deadline_hours', 4)));

        $baseStaticDeadline = Carbon::createFromFormat('Y-m-d H:i', "{$cleanDate} {$deadlineTime}", $tz)->endOfMinute();

        $window = self::resolveShiftWindow($cleanDate, $shift, $tz);
        if (!$window) {
            return $baseStaticDeadline;
        }

        $shiftEnd = $window['end'];
        $shiftRelativeDeadline = $shiftEnd->copy()->addHours($deadlineHours)->endOfMinute();

        if ($mode === 'shift_relative') {
            return $shiftRelativeDeadline;
        }

        // Proteksi cerdas Shift Sore & Shift Malam pada mode 'before_cron' / 'fixed_time':
        // Jika jadwal selesai shift melewati (atau sisa < 30 menit dari) jam cut-off statis, berikan +N jam dari jam selesai shift.
        if ($shiftEnd->copy()->addMinutes(30)->greaterThan($baseStaticDeadline)) {
            return $shiftRelativeDeadline;
        }

        return $baseStaticDeadline;
    }

    /**
     * Hitung batas waktu terakhir absen pulang untuk record Attendance tertentu
     */
    public static function resolveCheckoutDeadline(
        Attendance $att,
        ?array $settings = null,
        ?Collection $shiftsById = null,
        string $tz = 'Asia/Jakarta'
    ): Carbon {
        $dateStr = is_string($att->date) ? substr($att->date, 0, 10) : $att->date->format('Y-m-d');

        $shift = null;
        if ($att->relationLoaded('shift') && $att->shift) {
            $shift = $att->shift;
        } elseif ($att->shift_id) {
            $shift = $shiftsById ? $shiftsById->get($att->shift_id) : Shift::find($att->shift_id);
        }

        // Resolusi cerdas fallback jika shift belum tersimpan di record attendance
        if (!$shift) {
            if ($att->relationLoaded('workSchedule') && $att->workSchedule?->shift) {
                $shift = $att->workSchedule->shift;
            } elseif ($att->work_schedule_id) {
                $ws = WorkSchedule::with('shift')->find($att->work_schedule_id);
                $shift = $ws?->shift;
            }
            if (!$shift) {
                $shift = WorkSchedule::with('shift')
                    ->where('employee_id', $att->employee_id)
                    ->where('date', $dateStr)
                    ->first()?->shift;
            }
            if (!$shift) {
                $emp = $att->relationLoaded('employee') ? $att->employee : Employee::with('shift')->find($att->employee_id);
                $shift = $emp?->shift;
            }
        }

        return self::resolveCheckoutDeadlineForShift($dateStr, $shift, $settings, $tz);
    }

    /**
     * Cek apakah suatu record Attendance Reguler sudah berstatus Lupa Absen Pulang (Missing Clock-Out)
     */
    public static function isMissingClockOut(
        Attendance $att,
        ?Carbon $now = null,
        ?array $settings = null,
        ?Collection $shiftsById = null,
        string $tz = 'Asia/Jakarta',
        ?object $resolvedShift = null
    ): bool {
        if (empty($att->clock_in) || !empty($att->clock_out)) {
            return false;
        }

        $now = $now ?? Carbon::now($tz);
        if ($resolvedShift !== null) {
            $dateStr = is_string($att->date) ? substr($att->date, 0, 10) : $att->date->format('Y-m-d');
            $deadline = self::resolveCheckoutDeadlineForShift($dateStr, $resolvedShift, $settings, $tz);
        } else {
            $deadline = self::resolveCheckoutDeadline($att, $settings, $shiftsById, $tz);
        }

        return $now->greaterThan($deadline);
    }

    /**
     * Hitung batas waktu terakhir absen pulang untuk Grup Tim Khusus
     */
    public static function resolveSpecialCheckoutDeadline(
        string $dateStr,
        ?SpecialTeam $team = null,
        ?string $specialDeadlineTime = null,
        string $tz = 'Asia/Jakarta'
    ): Carbon {
        $cleanDate = substr($dateStr, 0, 10);
        $configuredSpecialTime = $specialDeadlineTime ?? Setting::forActiveCompany('attendance_special_deadline_time', null);
        $hasExplicitSpecialDeadline = !empty($configuredSpecialTime);
        $deadlineTime = self::normalizeTimeStr(
            $configuredSpecialTime ?: Setting::forActiveCompany('attendance_checkout_deadline_time', '23:30'),
            '23:30'
        );

        $baseDeadline = Carbon::createFromFormat('Y-m-d H:i', "{$cleanDate} {$deadlineTime}", $tz)->endOfMinute();

        if ($team && $team->start_time && $team->end_time) {
            $startStr = self::normalizeTimeStr($team->start_time, '08:30');
            $endStr = self::normalizeTimeStr($team->end_time, '18:00');
            $teamEnd = Carbon::createFromFormat('Y-m-d H:i', "{$cleanDate} {$endStr}", $tz)->startOfMinute();
            if ($endStr < $startStr) {
                $teamEnd->addDay();
            }

            $mode = Setting::forActiveCompany('attendance_checkout_deadline_mode', 'shift_relative');
            $graceHours = max(1, (int) Setting::forActiveCompany('attendance_checkout_deadline_hours', 4));
            $shiftRelative = $teamEnd->copy()->addHours($graceHours)->endOfMinute();

            // Jika batas khusus Tim Khusus belum diatur secara eksplisit, ikuti mode shift_relative
            if (!$hasExplicitSpecialDeadline && $mode === 'shift_relative') {
                return $shiftRelative->greaterThan($baseDeadline) ? $shiftRelative : $baseDeadline;
            }

            // Proteksi untuk tim khusus lintas hari / selesai mendekati batas khusus
            if ($teamEnd->copy()->addMinutes(30)->greaterThan($baseDeadline)) {
                return $shiftRelative;
            }
        }

        return $baseDeadline;
    }

    /**
     * Cek apakah suatu record SpecialAttendance sudah berstatus Tanpa Absen Pulang
     */
    public static function isSpecialMissingClockOut(
        SpecialAttendance $att,
        ?SpecialTeam $team = null,
        ?Carbon $now = null,
        ?string $specialDeadlineTime = null,
        string $tz = 'Asia/Jakarta'
    ): bool {
        if (empty($att->clock_in) || !empty($att->clock_out)) {
            return false;
        }

        $now = $now ?? Carbon::now($tz);
        $dateStr = is_string($att->date) ? substr($att->date, 0, 10) : $att->date->format('Y-m-d');
        $resolvedTeam = $team ?? ($att->relationLoaded('team') ? $att->team : ($att->special_team_id ? SpecialTeam::find($att->special_team_id) : null));
        $deadline = self::resolveSpecialCheckoutDeadline($dateStr, $resolvedTeam, $specialDeadlineTime, $tz);

        return $now->greaterThan($deadline);
    }

    /**
     * Resolusi shift kerja untuk karyawan pada tanggal tertentu.
     * Mengutamakan jadwal kerja resmi (WorkSchedule status=work), lalu shift pada catatan absensi,
     * shift default karyawan, dan shift fallback.
     */
    public static function resolveEmployeeShiftForDate(
        Employee $employee,
        string $dateStr,
        ?object $attendanceShift = null,
        ?Collection $empSchedules = null,
        ?Collection $shiftsById = null
    ): ?object {
        $cleanDate = substr($dateStr, 0, 10);

        // Prioritaskan roster WorkSchedule resmi jika berstatus 'work' dengan shift eksplisit
        // (sehingga koreksi/tukar shift oleh admin di Jadwal Kerja langsung berlaku di Absen Terbaik)
        if ($empSchedules && $empSchedules->isNotEmpty()) {
            $schedule = $empSchedules->first(function ($s) use ($cleanDate) {
                $d = is_string($s->date) ? substr($s->date, 0, 10) : $s->date->format('Y-m-d');
                return $d === $cleanDate;
            });
            if ($schedule && strtolower((string) $schedule->status) === 'work' && !empty($schedule->shift_id)) {
                if ($schedule->relationLoaded('shift') && $schedule->shift) {
                    return $schedule->shift;
                }
                $schedShift = $shiftsById ? $shiftsById->get($schedule->shift_id) : Shift::find($schedule->shift_id);
                if ($schedShift) {
                    return $schedShift;
                }
            }
        }

        if ($attendanceShift) {
            return $attendanceShift;
        }

        if ($empSchedules && $empSchedules->isNotEmpty()) {
            $schedule = $empSchedules->first(function ($s) use ($cleanDate) {
                $d = is_string($s->date) ? substr($s->date, 0, 10) : $s->date->format('Y-m-d');
                return $d === $cleanDate;
            });
            if ($schedule && $schedule->status !== 'off' && !empty($schedule->shift_id)) {
                if ($schedule->relationLoaded('shift') && $schedule->shift) {
                    return $schedule->shift;
                }
                return $shiftsById ? $shiftsById->get($schedule->shift_id) : Shift::find($schedule->shift_id);
            }
        }

        if ($employee->relationLoaded('shift') && $employee->shift) {
            return $employee->shift;
        }
        if (!empty($employee->shift_id)) {
            return $shiftsById ? $shiftsById->get($employee->shift_id) : Shift::find($employee->shift_id);
        }

        return null;
    }

    /**
     * Hitung target hari kerja individu secara adil dan dinamis.
     * Memperhitungkan:
     * - Tanggal bergabung (join_date) & tanggal keluar (resign_date) karyawan
     * - Roster jadwal kerja khusus (WorkSchedule) per tanggal (status: work vs off)
     * - Hari libur terjadwal (OFF) TIDAK DIHITUNG sebagai kewajiban kerja / bukan alpha
     * - Standar operasional default jika tanpa roster (Senin - Sabtu, Minggu off)
     */
    public static function calculateEmployeeTargetDays(
        Employee $employee,
        Carbon $startDate,
        Carbon $endDate,
        Carbon $asOfDate,
        ?Collection $empSchedules = null,
        ?array $presentDates = null,
        ?Collection $shiftsById = null,
        ?Carbon $now = null
    ): array {
        $tz = 'Asia/Jakarta';
        $now = $now ? $now->copy()->setTimezone($tz) : Carbon::now($tz);
        $todayStr = Carbon::today($tz)->format('Y-m-d');

        /**
         * Helper cerdas penentu apakah suatu hari kerja sudah jatuh tempo wajib hadir:
         * - Hari sebelum hari ini: Sudah pasti jatuh tempo (harinya sudah lewat).
         * - Hari ini: Jika sudah absen, maka dihitung hadir & sah.
         *   Jika belum absen: dicek apakah shift hari ini sudah selesai atau belum.
         *   Jika shift hari ini BELUM selesai (belum mulai atau sedang berlangsung),
         *   karyawan TIDAK BOLEH dianggap mangkir/alpha secara prematur!
         * - Hari setelah hari ini (masa depan): Belum jatuh tempo.
         */
        $isWorkDayDue = function (string $dStr, ?object $shift = null) use ($now, $todayStr, $presentDates, $tz) {
            if ($dStr < $todayStr) {
                return true;
            }

            if ($dStr === $todayStr) {
                // Jika sudah absen hari ini, maka hari ini sah terhitung hari kerja aktif
                if (!empty($presentDates[$dStr])) {
                    return true;
                }

                // Jika belum absen hari ini, cek jendela shift
                if ($shift) {
                    $window = self::resolveShiftWindow($dStr, $shift, $tz);
                    if ($window && !empty($window['end'])) {
                        // Jika jam sekarang MASIH sebelum jam selesai shift, shift belum berakhir
                        if ($now->lessThan($window['end'])) {
                            return false;
                        }
                    }
                } else {
                    // Shift standar: sebelum jam 17:00 belum dianggap selesai
                    if ($now->hour < 17) {
                        return false;
                    }
                }

                return true;
            }

            return false;
        };

        $effectiveStart = $startDate->copy();
        if ($employee->join_date) {
            $join = Carbon::parse($employee->join_date, $tz)->startOfDay();
            if ($join->isAfter($effectiveStart)) {
                $effectiveStart = $join;
            }
        }

        $effectiveEnd = $endDate->copy();
        if ($employee->status === 'resigned' && $employee->resign_date) {
            $resign = Carbon::parse($employee->resign_date, $tz)->endOfDay();
            if ($resign->isBefore($effectiveEnd)) {
                $effectiveEnd = $resign;
            }
        }

        $effectiveAsOf = $asOfDate->copy();
        if ($effectiveEnd->isBefore($effectiveAsOf)) {
            $effectiveAsOf = $effectiveEnd;
        }

        // Jika karyawan belum bergabung di periode ini
        if ($effectiveStart->isAfter($effectiveAsOf)) {
            return [
                'target_days' => 0,
                'total_scheduled_work_days' => 0,
                'scheduled_off_days' => 0,
                'scheduled_leave_days' => 0,
                'scheduled_permit_days' => 0,
                'scheduled_sick_days' => 0,
                'scheduled_sick_with_cert_days' => 0,
                'scheduled_sick_no_cert_days' => 0,
                'scheduled_manual_alpha_days' => 0,
                'missed_work_days' => 0,
                'due_work_dates' => [],
                'manual_alpha_dates' => [],
                'is_schedule_custom' => false,
            ];
        }

        $dueWorkDates = [];
        $manualAlphaDates = [];
        $offCount = 0;
        $leaveCount = 0;
        $permitCount = 0;
        $sickWithCertCount = 0;
        $sickNoCertCount = 0;

        $classifyScheduleRow = function ($s, string $dStr) use (
            $isWorkDayDue,
            $shiftsById,
            $presentDates,
            $todayStr,
            &$dueWorkDates,
            &$manualAlphaDates,
            &$offCount,
            &$leaveCount,
            &$permitCount,
            &$sickWithCertCount,
            &$sickNoCertCount
        ) {
            $st = strtolower((string) ($s->status ?? ''));
            $notesLower = strtolower((string) ($s->notes ?? ''));
            $isPresentOnDate = !empty($presentDates[$dStr]);

            if ($st === 'work' && !empty($s->shift_id)) {
                $shift = $s->relationLoaded('shift') && $s->shift
                    ? $s->shift
                    : ($shiftsById ? $shiftsById->get($s->shift_id) : Shift::find($s->shift_id));
                if ($isWorkDayDue($dStr, $shift)) {
                    $dueWorkDates[$dStr] = true;
                }
            } elseif ($st === 'alpha' || str_contains($notesLower, '[alpha') || str_contains($notesLower, 'mangkir')) {
                if ($isPresentOnDate) {
                    $dueWorkDates[$dStr] = true;
                } elseif ($dStr <= $todayStr) {
                    $manualAlphaDates[$dStr] = true;
                }
            } elseif ($st === 'permit' || str_contains($notesLower, '[izin')) {
                if ($isPresentOnDate) {
                    $dueWorkDates[$dStr] = true;
                } else {
                    $permitCount++;
                }
            } elseif ($st === 'sick_no_cert' || ($st === 'sick' && str_contains($notesLower, 'tanpa surat'))) {
                if ($isPresentOnDate) {
                    $dueWorkDates[$dStr] = true;
                } else {
                    $sickNoCertCount++;
                }
            } elseif ($st === 'sick') {
                if ($isPresentOnDate) {
                    $dueWorkDates[$dStr] = true;
                } else {
                    $sickWithCertCount++;
                }
            } elseif ($st === 'leave') {
                if ($isPresentOnDate) {
                    $dueWorkDates[$dStr] = true;
                } else {
                    $leaveCount++;
                }
            } else {
                $offCount++;
            }
        };

        // Cek apakah karyawan memiliki jadwal khusus di tabel work_schedules
        $hasCustomSchedules = $empSchedules && $empSchedules->isNotEmpty();

        if ($hasCustomSchedules) {
            $schedulesMap = $empSchedules->keyBy(function ($s) {
                return is_string($s->date) ? substr($s->date, 0, 10) : $s->date->format('Y-m-d');
            });

            $hasExplicitWorkRows = $empSchedules->where('status', 'work')->whereNotNull('shift_id')->count() > 0;

            if ($hasExplicitWorkRows) {
                // Mode Roster Penuh: Target adalah seluruh tanggal berstatus 'work' yang sudah jatuh tempo
                // Jika jadwal eksplisit baru dimulai di pertengahan bulan (misal karena Tanggal Berlaku SK Mutasi),
                // tanggal sebelum $minScheduledDate yang belum memiliki baris jadwal tetap dievaluasi dengan jadwal standar sebelumnya.
                $minScheduledDate = $schedulesMap->keys()->min();
                $cursor = $effectiveStart->copy()->startOfDay();
                while ($cursor->lte($effectiveAsOf)) {
                    $dStr = $cursor->format('Y-m-d');
                    $s = $schedulesMap->get($dStr);
                    if ($s) {
                        $classifyScheduleRow($s, $dStr);
                    } elseif ($minScheduledDate && $dStr < $minScheduledDate) {
                        if ($cursor->isSunday()) {
                            $offCount++;
                        } else {
                            $shift = self::resolveEmployeeShiftForDate($employee, $dStr, null, $empSchedules, $shiftsById);
                            if ($isWorkDayDue($dStr, $shift)) {
                                $dueWorkDates[$dStr] = true;
                            }
                        }
                    }
                    $cursor->addDay();
                }
            } else {
                // Mode Off-Days / Izin / Sakit: Jadwal Senin-Sabtu dikurangi tanggal-tanggal OFF/Libur/Izin/Sakit
                $cursor = $effectiveStart->copy()->startOfDay();
                while ($cursor->lte($effectiveAsOf)) {
                    $dStr = $cursor->format('Y-m-d');
                    $s = $schedulesMap->get($dStr);

                    if ($s) {
                        $classifyScheduleRow($s, $dStr);
                    } elseif (!$cursor->isSunday()) {
                        $shift = self::resolveEmployeeShiftForDate($employee, $dStr, null, $empSchedules, $shiftsById);
                        if ($isWorkDayDue($dStr, $shift)) {
                            $dueWorkDates[$dStr] = true;
                        }
                    } else {
                        $offCount++;
                    }
                    $cursor->addDay();
                }
            }
        } else {
            // Standar default tanpa WorkSchedule (Senin - Sabtu, Minggu off)
            $cursor = $effectiveStart->copy()->startOfDay();
            while ($cursor->lte($effectiveAsOf)) {
                $dStr = $cursor->format('Y-m-d');
                if (!$cursor->isSunday()) {
                    $shift = self::resolveEmployeeShiftForDate($employee, $dStr, null, $empSchedules, $shiftsById);
                    if ($isWorkDayDue($dStr, $shift)) {
                        $dueWorkDates[$dStr] = true;
                    }
                } else {
                    $offCount++;
                }
                $cursor->addDay();
            }
        }

        // Hitung hari kerja wajib yang terlewat (Alpha akurat tanpa double-subtraction izin/sakit)
        $missedWorkDays = 0;
        foreach ($dueWorkDates as $dStr => $_) {
            if (empty($presentDates[$dStr])) {
                $missedWorkDays++;
            }
        }
        $manualAlphaCount = 0;
        foreach ($manualAlphaDates as $dStr => $_) {
            if (empty($presentDates[$dStr]) && empty($dueWorkDates[$dStr])) {
                $missedWorkDays++;
                $manualAlphaCount++;
            }
        }

        $totalWorkCount = count($dueWorkDates) + $manualAlphaCount;
        $presentCount = is_array($presentDates) ? count($presentDates) : 0;
        $targetDays = $totalWorkCount > 0 ? $totalWorkCount : ($presentCount > 0 ? $presentCount : 0);

        return [
            'target_days' => $targetDays,
            'total_scheduled_work_days' => $totalWorkCount,
            'scheduled_off_days' => $offCount,
            'scheduled_leave_days' => $leaveCount,
            'scheduled_permit_days' => $permitCount,
            'scheduled_sick_days' => $sickWithCertCount + $sickNoCertCount,
            'scheduled_sick_with_cert_days' => $sickWithCertCount,
            'scheduled_sick_no_cert_days' => $sickNoCertCount,
            'scheduled_manual_alpha_days' => $manualAlphaCount,
            'missed_work_days' => $missedWorkDays,
            'due_work_dates' => array_keys($dueWorkDates),
            'manual_alpha_dates' => array_keys($manualAlphaDates),
            'is_schedule_custom' => $hasCustomSchedules,
        ];
    }

    /**
     * Hitung ketepatan waktu presensi karyawan relatif terhadap jam mulai shift kerja.
     * Adil untuk seluruh variasi shift (Shift Pagi, Siang, Sore, Malam/Lintas Hari).
     *
     * Nilai return:
     * - relative_early_minutes: Positif jika hadir lebih awal, negatif jika terlambat.
     *   Contoh: Shift 08:00 datang 07:45 -> +15 menit (lebih awal 15m).
     *   Contoh: Shift 13:00 datang 12:40 -> +20 menit (lebih awal 20m).
     */
    public static function evaluateAttendancePunctuality(
        Attendance $att,
        ?object $shift = null,
        ?array $settings = null,
        string $tz = 'Asia/Jakarta'
    ): array {
        if (empty($att->clock_in)) {
            return [
                'has_clock_in' => false,
                'clock_in_formatted' => '-',
                'clock_out_formatted' => '-',
                'relative_early_minutes' => 0,
                'is_late' => false,
                'late_minutes' => 0,
                'is_early_leave' => false,
                'early_leave_minutes' => 0,
                'is_dinas_luar' => in_array($att->attendance_type, ['dinas_luar', 'lembur'], true),
                'is_dispensated' => false,
                'shift_name' => $shift?->name ?: 'Standar',
                'shift_time' => $shift?->formatted_time ?: '-',
            ];
        }

        $dateStr = is_string($att->date) ? substr($att->date, 0, 10) : $att->date->format('Y-m-d');
        $resolvedShift = $shift ?: ($att->relationLoaded('shift') ? $att->shift : ($att->shift_id ? Shift::find($att->shift_id) : null));
        $window = self::resolveShiftWindow($dateStr, $resolvedShift, $tz);

        $isDinasOrLembur = in_array($att->attendance_type, ['dinas_luar', 'lembur'], true);
        $notesLower = strtolower((string) ($att->notes ?? ''));
        $isDispensated = ($att->status === 'present') && (
            str_contains($notesLower, 'dispensasi') ||
            str_contains($notesLower, 'kompensasi') ||
            str_contains($notesLower, 'disesuaikan') ||
            str_contains($notesLower, 'tepat waktu') ||
            str_contains($notesLower, 'pemutihan') ||
            str_contains($notesLower, 'absensi susulan') ||
            str_contains($notesLower, 'kendala aplikasi') ||
            str_contains($notesLower, 'vps down')
        );

        $clockInTime = self::resolveClockInDateTime($att, $resolvedShift, $tz);
        $clockInFormatted = $clockInTime ? $clockInTime->format('H:i') . ' WIB' : '-';

        $clockOutFormatted = '-';
        $isEarlyLeave = false;
        $earlyLeaveMinutes = (int) ($att->early_leave_minutes ?? 0);

        if (!empty($att->clock_out)) {
            $clockOutTime = Carbon::parse("{$dateStr} {$att->clock_out}", $tz);
            if ($window && $window['is_cross_midnight'] && $clockOutTime->lessThan($window['start'])) {
                $clockOutTime->addDay();
            }
            $clockOutFormatted = $clockOutTime->format('H:i') . ' WIB';

            if ($window && !empty($window['end']) && !$isDinasOrLembur && !$isDispensated) {
                $earlyTolerance = self::resolveEarlyLeaveTolerance();
                $threshold = $window['end']->copy()->subMinutes($earlyTolerance);
                if ($clockOutTime->lessThan($threshold)) {
                    $isEarlyLeave = true;
                    $calcEarlyMins = (int) max(0, $clockOutTime->diffInMinutes($window['end']));
                    $earlyLeaveMinutes = max($earlyLeaveMinutes, $calcEarlyMins);
                }
            }
        } elseif (!$isDinasOrLembur && !$isDispensated && ($att->status === 'early_leave' || str_contains($notesLower, 'pulang lebih awal'))) {
            $isEarlyLeave = true;
        }

        $relativeEarlyMinutes = 0;
        if ($isDinasOrLembur || $isDispensated) {
            $isLate = false;
            $lateMinutes = 0;
        } else {
            $isLate = ($att->status === 'late') || ((int) ($att->late_minutes ?? 0) > 0);
            $lateMinutes = (int) ($att->late_minutes ?? 0);
        }

        if ($window && !empty($window['start']) && $clockInTime) {
            // Selisih menit antara jam masuk dengan jam mulai shift
            // Jika clock_in SEBELUM shift start -> nilai positif (hadir lebih awal)
            // Jika clock_in SESUDAH shift start -> nilai negatif (terlambat)
            $diffMinutes = (int) $clockInTime->diffInMinutes($window['start'], false);
            $relativeEarlyMinutes = ($isDinasOrLembur || $isDispensated) ? max(0, $diffMinutes) : $diffMinutes;

            // Hanya infer terlambat jika status kosong/belum diisi (jangan menimpa status 'present' hasil toleransi/dispensasi/dinas luar)
            if (!$isDinasOrLembur && !$isDispensated && empty($att->status) && $diffMinutes < 0) {
                $lateTol = isset($resolvedShift->tolerance_minutes) && $resolvedShift->tolerance_minutes !== null
                    ? (int) $resolvedShift->tolerance_minutes
                    : (int) Setting::forActiveCompany('attendance_late_tolerance', 15);
                if (abs($diffMinutes) > $lateTol) {
                    $isLate = true;
                    $lateMinutes = max($lateMinutes, abs($diffMinutes));
                }
            }
        }

        return [
            'has_clock_in' => true,
            'clock_in_time' => $clockInTime,
            'clock_in_formatted' => $clockInFormatted,
            'clock_out_formatted' => $clockOutFormatted,
            'relative_early_minutes' => $relativeEarlyMinutes,
            'is_late' => $isLate,
            'late_minutes' => $lateMinutes,
            'is_early_leave' => $isEarlyLeave,
            'early_leave_minutes' => $earlyLeaveMinutes,
            'is_dinas_luar' => $isDinasOrLembur,
            'is_dispensated' => $isDispensated,
            'shift_name' => $resolvedShift?->name ?: 'Standar',
            'shift_time' => $resolvedShift?->formatted_time ?: '-',
        ];
    }

    /**
     * Hitung performa dan skor Absen Terbaik per karyawan secara adil, transparan, dan cerdas.
     * Memperhitungkan variasi jam kerja (shift) dan hari kerja (roster) masing-masing karyawan.
     */
    public static function calculateEmployeeBestAttendance(
        Employee $employee,
        Collection $empAtts,
        Collection $empSchedules,
        Carbon $startDate,
        Carbon $endDate,
        Carbon $asOfDate,
        ?Collection $empSpecials = null,
        ?Collection $empDuties = null,
        ?Collection $shiftsById = null,
        ?array $settings = null
    ): array {
        $shiftsById = $shiftsById ?: Shift::all()->keyBy('id');
        $settings = $settings ?: self::getAttendanceSettings();

        // 1. Kumpulkan tanggal kehadiran unik (Reguler + Tim Khusus + Dinas Luar)
        $presentDates = [];
        $punctualityOffsets = []; // Menit hadir lebih awal/telat relatif terhadap shift
        $usedShiftPatterns = []; // Deteksi karyawan rotasi lintas shift (mis. Long Shift + Shift Malam, atau Shift 1 + Shift 2 CS)
        $rawClockInSecs = [];
        $clockOutSecs = [];
        $totalLates = 0;
        $totalLateMinutes = 0;
        $totalEarlyLeaves = 0;
        $totalEarlyMinutes = 0;
        $totalMissingOuts = 0;
        $extraOffDates = [];
        $regularAttendanceDates = [];
        $nowJkt = Carbon::now('Asia/Jakarta');

        // Jadwal kerja map
        $schedulesMap = $empSchedules->keyBy(function ($s) {
            return is_string($s->date) ? substr($s->date, 0, 10) : $s->date->format('Y-m-d');
        });

        $checkAndMarkOffDay = function (string $dStr) use ($schedulesMap, &$extraOffDates) {
            if (isset($extraOffDates[$dStr])) {
                return;
            }
            $sched = $schedulesMap->get($dStr);
            if ($sched && strtolower((string) $sched->status) === 'off') {
                $extraOffDates[$dStr] = true;
            } elseif (!$sched && Carbon::parse($dStr)->isSunday()) {
                $extraOffDates[$dStr] = true;
            }
        };

        foreach ($empAtts as $att) {
            if (empty($att->clock_in)) continue;

            $dStr = is_string($att->date) ? substr($att->date, 0, 10) : $att->date->format('Y-m-d');
            $presentDates[$dStr] = true;
            $regularAttendanceDates[$dStr] = true;

            // Resolusi shift kerja untuk tanggal ini
            $resolvedShift = self::resolveEmployeeShiftForDate($employee, $dStr, $att->shift, $empSchedules, $shiftsById);
            $punc = self::evaluateAttendancePunctuality($att, $resolvedShift, $settings);

            if ($punc['is_late']) {
                $totalLates++;
                $totalLateMinutes += $punc['late_minutes'];
            }
            if ($punc['is_early_leave']) {
                $totalEarlyLeaves++;
                $totalEarlyMinutes += $punc['early_leave_minutes'];
            }
            if (self::isMissingClockOut($att, $nowJkt, $settings, $shiftsById, 'Asia/Jakarta', $resolvedShift)) {
                $totalMissingOuts++;
            }

            // Punctuality offset (clamped to [-60, +60] agar tidak ada pencilan ekstrim)
            // Kecualikan dinas_luar / lembur dari rata-rata offset shift reguler agar jadwal tugas lapangan tidak merusak rata-rata kedisiplinan
            if (empty($punc['is_dinas_luar'])) {
                $clampedEarly = max(-60, min(60, $punc['relative_early_minutes']));
                $punctualityOffsets[] = $clampedEarly;

                if ($resolvedShift && !empty($resolvedShift->start_time) && !empty($resolvedShift->end_time)) {
                    $patKey = substr((string) $resolvedShift->start_time, 0, 5) . '-' . substr((string) $resolvedShift->end_time, 0, 5);
                    if (!isset($usedShiftPatterns[$patKey])) {
                        $usedShiftPatterns[$patKey] = $resolvedShift->name ?: $patKey;
                    }
                }
            }

            // Jam masuk & pulang untuk display
            $cIn = Carbon::parse("{$dStr} {$att->clock_in}");
            $rawClockInSecs[] = ($cIn->hour * 3600) + ($cIn->minute * 60) + $cIn->second;

            if (!empty($att->clock_out)) {
                $cOut = Carbon::parse("{$dStr} {$att->clock_out}");
                $clockOutSecs[] = ($cOut->hour * 3600) + ($cOut->minute * 60) + $cOut->second;
            }

            // Cek apakah hadir di hari OFF / Libur yang dijadwalkan (dideduplikasi per tanggal)
            $checkAndMarkOffDay($dStr);
        }

        if ($empSpecials && $empSpecials->isNotEmpty()) {
            foreach ($empSpecials as $sp) {
                if (empty($sp->clock_in)) continue;
                $dStr = is_string($sp->date) ? substr($sp->date, 0, 10) : $sp->date->format('Y-m-d');
                $presentDates[$dStr] = true;
                if ($sp->status === 'late' || (int) ($sp->late_minutes ?? 0) > 0) {
                    $totalLates++;
                    $totalLateMinutes += (int) ($sp->late_minutes ?? 0);
                }
                if (self::isSpecialMissingClockOut($sp, $sp->relationLoaded('team') ? $sp->team : null, $nowJkt)) {
                    $totalMissingOuts++;
                }
            }
        }

        if ($empDuties && $empDuties->isNotEmpty()) {
            foreach ($empDuties as $fd) {
                if (empty($fd->check_in_time)) continue;
                $dutyDateVal = $fd->date ?? $fd->duty_date;
                $dStr = is_string($dutyDateVal) ? substr($dutyDateVal, 0, 10) : ($dutyDateVal ? $dutyDateVal->format('Y-m-d') : '');
                if (!$dStr) continue;
                $presentDates[$dStr] = true;

                // Kredit hadir hari OFF untuk Tugas Luar pada hari libur (dideduplikasi per tanggal)
                $checkAndMarkOffDay($dStr);

                // Hanya masukkan jam masuk/pulang Tugas Luar ke rata-rata display jika belum ada absensi reguler di tanggal yg sama
                if (empty($regularAttendanceDates[$dStr])) {
                    $cIn = Carbon::parse($fd->check_in_time);
                    $rawClockInSecs[] = ($cIn->hour * 3600) + ($cIn->minute * 60) + $cIn->second;
                    if (!empty($fd->check_out_time)) {
                        $cOut = Carbon::parse($fd->check_out_time);
                        $clockOutSecs[] = ($cOut->hour * 3600) + ($cOut->minute * 60) + $cOut->second;
                    }
                }
            }
        }

        $extraOffDayPresents = count($extraOffDates);

        // 2. Target hari kerja individu dinamis (cerdas, memperhitungkan jatuh tempo shift hari ini)
        $targetInfo = self::calculateEmployeeTargetDays(
            $employee,
            $startDate,
            $endDate,
            $asOfDate,
            $empSchedules,
            $presentDates,
            $shiftsById
        );
        $targetDays = $targetInfo['target_days'];

        $presents = count($presentDates);

        // Alpha / Mangkir Kerja dihitung akurat per tanggal jadwal kerja jatuh tempo yang tidak dihadiri
        // (+ jadwal manual status 'alpha'), TANPA double-subtraction terhadap izin/sakit.
        $alphas = (int) ($targetInfo['missed_work_days'] ?? 0);
        $permits = (int) ($targetInfo['scheduled_permit_days'] ?? 0);
        $sickWithCert = (int) ($targetInfo['scheduled_sick_with_cert_days'] ?? 0);
        $sickNoCert = (int) ($targetInfo['scheduled_sick_no_cert_days'] ?? 0);
        $leaves = (int) ($targetInfo['scheduled_leave_days'] ?? 0);

        // Rata-rata jam masuk & pulang (untuk display)
        // Jika karyawan menjalani rotasi lintas shift (mis. Long Shift 08:00-23:00 & Shift Malam 23:00-08:00, atau Shift 1 & Shift 2 CS),
        // rata-rata jam mentah (mis. 15:12 WIB) tidak relevan; tampilkan label rapi 'Rotasi Shift' / 'Sesuai Shift'.
        $isRotatingShift = count($usedShiftPatterns) > 1;
        $todayStr = Carbon::today('Asia/Jakarta')->format('Y-m-d');
        $hasActiveAttendanceToday = $empAtts->contains(function ($a) use ($todayStr) {
            $d = is_string($a->date) ? substr($a->date, 0, 10) : $a->date->format('Y-m-d');
            return $d === $todayStr && !empty($a->clock_in) && empty($a->clock_out);
        });

        if ($isRotatingShift) {
            $avgClockInFormatted = 'Rotasi Shift';
            $avgClockOutFormatted = ($hasActiveAttendanceToday && empty($clockOutSecs)) ? 'Belum Pulang' : 'Sesuai Shift';
        } else {
            $avgClockInDisplaySec = !empty($rawClockInSecs) ? (array_sum($rawClockInSecs) / count($rawClockInSecs)) : null;
            $avgClockInFormatted = $avgClockInDisplaySec !== null
                ? sprintf("%02d:%02d WIB", (int) floor($avgClockInDisplaySec / 3600), (int) floor(((int) $avgClockInDisplaySec % 3600) / 60))
                : '-';

            $avgClockOutSec = !empty($clockOutSecs) ? (array_sum($clockOutSecs) / count($clockOutSecs)) : null;
            $avgClockOutFormatted = $avgClockOutSec !== null
                ? sprintf("%02d:%02d WIB", (int) floor($avgClockOutSec / 3600), (int) floor(((int) $avgClockOutSec % 3600) / 60))
                : '-';

            if ($avgClockOutFormatted === '-' && $hasActiveAttendanceToday) {
                $avgClockOutFormatted = 'Belum Pulang';
            }
        }

        // Rata-rata kedisiplinan hadir lebih awal relatif terhadap shift (dalam menit)
        $avgRelativeEarlyMinutes = !empty($punctualityOffsets) ? round(array_sum($punctualityOffsets) / count($punctualityOffsets), 1) : 0;

        // Label deskriptif ketepatan waktu
        $punctualityLabel = '-';
        if ($presents > 0 && !empty($punctualityOffsets)) {
            if ($avgRelativeEarlyMinutes > 0) {
                $punctualityLabel = "+{$avgRelativeEarlyMinutes}m sebelum shift";
            } elseif ($avgRelativeEarlyMinutes === 0.0) {
                $punctualityLabel = "Tepat Waktu";
            } else {
                $punctualityLabel = "Telat avg " . abs($avgRelativeEarlyMinutes) . "m";
            }
        } elseif ($presents > 0) {
            $punctualityLabel = "Tepat Waktu";
        }

        // ==============================================================
        // FORMULA SKOR ABSEN TERBAIK YANG 100% ADIL ANTAR DIVISI:
        // ==============================================================
        // Semua divisi (Admin 26h, Teknisi 25h, CS 20-21h, Maintenance 18-21h)
        // start setara berbasis rasio kehadiran terhadap jadwal divisinya masing-masing:
        // 1. Bobot Kehadiran Jadwal Divisi: (Hadir / TargetDays) * 95 (Maks 95.00 poin)
        // 2. Bobot Ketepatan Waktu Shift: (avg_early_minutes / early_limit) * 5 (0 s/d +5.00 poin)
        //    -> Total skor normal maksimal = 100.00 poin & otomatis membedakan juara secara transparan!
        // 3. Bonus Loyalitas Masuk Hari Libur (OFF): +0.5 poin/hari (Maks +5.00 poin)
        // 4. Penalti Pelanggaran (agar staf nihil pelanggaran selalu unggul):
        //    - Terlambat: -(Telat * 1.5) - (Menit * 0.02)
        //    - Lupa Absen Pulang (No-Out): -(No-Out * 1.5)
        //    - Pulang Cepat: -(Pulang Cepat * 1.5)
        //    - Izin & Sakit Tanpa Surat Dokter: -(Izin * 2.5) - (Sakit Tanpa Surat * 2.5)
        //      (Sakit dgn Surat Dokter & Cuti Resmi tetap 0 penalti)
        //    - Alpha / Mangkir: -(Alpha * 5.0)
        $earlyLimitMinutes = max(1, (int) Setting::forActiveCompany('attendance_clock_in_early_limit_minutes', 60));
        $punctualityScore = 0.0;
        if ($presents === 0) {
            $finalScore = 0;
            $baseAttendanceRate = 0;
            $bonusScore = 0;
        } else {
            $baseAttendanceRate = ($targetDays > 0) ? min(95.0, ($presents / $targetDays) * 95.0) : 0;
            $punctualityScore = ($avgRelativeEarlyMinutes > 0)
                ? round(min(5.0, ($avgRelativeEarlyMinutes / $earlyLimitMinutes) * 5.0), 2)
                : 0.0;
            $bonusScore = min(5.0, $extraOffDayPresents * 0.5);

            $penaltyLate = ($totalLates * 1.5) + ($totalLateMinutes * 0.02);
            $penaltyEarly = ($totalEarlyLeaves * 1.5);
            $penaltyMissingOut = ($totalMissingOuts * 1.5);
            $penaltyPermit = ($permits * 2.5);
            $penaltySickNoCert = ($sickNoCert * 2.5);
            $penaltyAlpha = ($alphas * 5.0);

            $finalScore = max(0.0, round(
                $baseAttendanceRate + $punctualityScore + $bonusScore
                - $penaltyLate - $penaltyEarly - $penaltyMissingOut
                - $penaltyPermit - $penaltySickNoCert - $penaltyAlpha,
                2
            ));
        }

        $isZeroViolation = $presents > 0
            && $targetDays > 0
            && $presents >= $targetDays
            && $totalLates === 0
            && $totalMissingOuts === 0
            && $totalEarlyLeaves === 0
            && $alphas === 0
            && $permits === 0
            && $sickNoCert === 0;

        // Nama shift representatif karyawan:
        // Cerdas mengutamakan shift aktif hari ini dari roster, absensi terbaru periode ini, atau fallback default
        $representativeShift = null;

        if ($empSchedules && $empSchedules->isNotEmpty()) {
            $todaySched = $empSchedules->first(function ($s) use ($todayStr) {
                $d = is_string($s->date) ? substr($s->date, 0, 10) : $s->date->format('Y-m-d');
                return $d === $todayStr && $s->status === 'work' && !empty($s->shift_id);
            });
            if ($todaySched) {
                $representativeShift = $todaySched->relationLoaded('shift') && $todaySched->shift
                    ? $todaySched->shift
                    : ($shiftsById ? $shiftsById->get($todaySched->shift_id) : Shift::find($todaySched->shift_id));
            }
        }

        if (!$representativeShift && $empAtts && $empAtts->isNotEmpty()) {
            $latestAtt = $empAtts->sortByDesc('date')->first();
            if ($latestAtt && $latestAtt->shift_id) {
                $representativeShift = $latestAtt->relationLoaded('shift') && $latestAtt->shift
                    ? $latestAtt->shift
                    : ($shiftsById ? $shiftsById->get($latestAtt->shift_id) : Shift::find($latestAtt->shift_id));
            }
        }

        if (!$representativeShift && $empSchedules && $empSchedules->isNotEmpty()) {
            $latestSched = $empSchedules->where('status', 'work')->whereNotNull('shift_id')->sortByDesc('date')->first();
            if ($latestSched) {
                $representativeShift = $latestSched->relationLoaded('shift') && $latestSched->shift
                    ? $latestSched->shift
                    : ($shiftsById ? $shiftsById->get($latestSched->shift_id) : Shift::find($latestSched->shift_id));
            }
        }

        if (!$representativeShift) {
            $representativeShift = $employee->relationLoaded('shift') ? $employee->shift : ($employee->shift_id ? $shiftsById->get($employee->shift_id) : null);
        }

        if ($isRotatingShift) {
            $shiftDisplayName = 'Rotasi: ' . implode(' / ', array_slice(array_values($usedShiftPatterns), 0, 3));
        } else {
            $shiftDisplayName = $representativeShift ? $representativeShift->name : 'Reguler';
            if ($representativeShift && $representativeShift->formatted_time) {
                $shiftDisplayName .= " ({$representativeShift->formatted_time})";
            }
        }

        return [
            'id' => $employee->id,
            'name' => $employee->name,
            'email' => $employee->email,
            'phone' => $employee->phone,
            'photo' => $employee->photo,
            'position' => $employee->position ?: 'Karyawan',
            'branch' => $employee->area ? $employee->area->name : ($employee->branch ?: 'Pusat'),
            'area_id' => $employee->area_id,
            'shift_name' => $shiftDisplayName,
            'is_rotating_shift' => $isRotatingShift,
            'is_schedule_custom' => $targetInfo['is_schedule_custom'],
            'target_days' => $targetDays,
            'presents' => $presents,
            'extra_off_day_presents' => $extraOffDayPresents,
            'lates' => $totalLates,
            'late_minutes' => $totalLateMinutes,
            'missing_outs' => $totalMissingOuts,
            'alphas' => $alphas,
            'early_leaves' => $totalEarlyLeaves,
            'early_leave_minutes' => $totalEarlyMinutes,
            'permits' => $permits,
            'sick_with_cert' => $sickWithCert,
            'sick_no_cert' => $sickNoCert,
            'leaves' => $leaves,
            'score' => $finalScore,
            'base_attendance_rate' => round($baseAttendanceRate, 2),
            'punctuality_score' => $punctualityScore,
            'bonus_score' => $bonusScore,
            'is_zero_violation' => $isZeroViolation,
            'avg_early_minutes' => $avgRelativeEarlyMinutes,
            'punctuality_label' => $punctualityLabel,
            'avg_clock_in_formatted' => $avgClockInFormatted,
            'avg_clock_out_formatted' => $avgClockOutFormatted,
            'reward_amount' => 0,
            'reward_title' => null,
            'rank' => '-',
            'is_branch_winner' => false,
            'is_global_winner' => false,
            'is_maintenance_winner' => false,
        ];
    }

    /**
     * Komparator urutan peringkat Absen Terbaik yang 100% adil antar divisi.
     * Tidak mendahulukan jumlah hari hadir mentah agar divisi CS & Maintenance
     * setara dengan Admin & Teknisi.
     */
    public static function compareBestAttendanceRank(array $a, array $b): int
    {
        if ((float) $b['score'] != (float) $a['score']) {
            return (float) $b['score'] <=> (float) $a['score'];
        }
        if ((int) ($a['alphas'] ?? 0) != (int) ($b['alphas'] ?? 0)) {
            return (int) ($a['alphas'] ?? 0) <=> (int) ($b['alphas'] ?? 0);
        }
        if ((int) ($a['missing_outs'] ?? 0) != (int) ($b['missing_outs'] ?? 0)) {
            return (int) ($a['missing_outs'] ?? 0) <=> (int) ($b['missing_outs'] ?? 0);
        }
        $aUnexcused = (int) ($a['permits'] ?? 0) + (int) ($a['sick_no_cert'] ?? 0);
        $bUnexcused = (int) ($b['permits'] ?? 0) + (int) ($b['sick_no_cert'] ?? 0);
        if ($aUnexcused != $bUnexcused) {
            return $aUnexcused <=> $bUnexcused;
        }
        if ((int) ($a['late_minutes'] ?? 0) != (int) ($b['late_minutes'] ?? 0)) {
            return (int) ($a['late_minutes'] ?? 0) <=> (int) ($b['late_minutes'] ?? 0);
        }
        if ((int) ($a['lates'] ?? 0) != (int) ($b['lates'] ?? 0)) {
            return (int) ($a['lates'] ?? 0) <=> (int) ($b['lates'] ?? 0);
        }
        if ((int) ($a['early_leaves'] ?? 0) != (int) ($b['early_leaves'] ?? 0)) {
            return (int) ($a['early_leaves'] ?? 0) <=> (int) ($b['early_leaves'] ?? 0);
        }
        if ((float) ($b['avg_early_minutes'] ?? 0) != (float) ($a['avg_early_minutes'] ?? 0)) {
            return (float) ($b['avg_early_minutes'] ?? 0) <=> (float) ($a['avg_early_minutes'] ?? 0);
        }
        return (int) ($b['presents'] ?? 0) <=> (int) ($a['presents'] ?? 0);
    }

    /**
     * Cek apakah karyawan merupakan anggota Tim Khusus / Tim Serbu / BC-4
     * (memiliki modul absensi dan reward tersendiri).
     */
    public static function isSpecialTeamEmployee(Employee $emp, ?Collection $specialAttendancesByEmp = null): bool
    {
        if (method_exists($emp, 'specialTeamMembers')) {
            if ($emp->relationLoaded('specialTeamMembers')) {
                if ($emp->specialTeamMembers && $emp->specialTeamMembers->isNotEmpty()) {
                    return true;
                }
            } elseif ($emp->specialTeamMembers()->exists()) {
                return true;
            }
        }
        if ($specialAttendancesByEmp && $specialAttendancesByEmp->has($emp->id) && $specialAttendancesByEmp->get($emp->id)->isNotEmpty()) {
            return true;
        }
        $position = (string) ($emp->position ?? '');
        $empType = (string) ($emp->employee_type ?? '');
        return (bool) preg_match('/(khusus|special|serbu|bc-?4)/i', $position . ' ' . $empType);
    }

    /**
     * Ambil seluruh konfigurasi reward Absen Terbaik dari tabel settings.
     */
    public static function getBestAttendanceRewardsConfig(): array
    {
        $masterEnabled = Setting::forActiveCompany('attendance_reward_enabled', '1') === '1';
        return [
            'enabled' => $masterEnabled,
            'global_enabled' => $masterEnabled && Setting::forActiveCompany('attendance_reward_global_enabled', '1') === '1',
            'branch_enabled' => $masterEnabled && Setting::forActiveCompany('attendance_reward_branch_enabled', '1') === '1',
            'maintenance_enabled' => $masterEnabled && Setting::forActiveCompany('attendance_reward_maintenance_enabled', '1') === '1',
            'special_team_enabled' => $masterEnabled && Setting::forActiveCompany('attendance_reward_special_team_enabled', '1') === '1',
            'global' => [
                1 => (float) Setting::forActiveCompany('attendance_reward_global_1', 200000),
                2 => (float) Setting::forActiveCompany('attendance_reward_global_2', 150000),
                3 => (float) Setting::forActiveCompany('attendance_reward_global_3', 100000),
            ],
            'branch' => [
                1 => (float) Setting::forActiveCompany('attendance_reward_branch_1', 200000),
                2 => (float) Setting::forActiveCompany('attendance_reward_branch_2', 150000),
                3 => (float) Setting::forActiveCompany('attendance_reward_branch_3', 100000),
            ],
            'maintenance' => [
                1 => (float) Setting::forActiveCompany('attendance_reward_maint_1', 200000),
                2 => (float) Setting::forActiveCompany('attendance_reward_maint_2', 150000),
                3 => (float) Setting::forActiveCompany('attendance_reward_maint_3', 100000),
            ],
            'special' => [
                1 => (float) Setting::forActiveCompany('attendance_reward_special_1', 200000),
                2 => (float) Setting::forActiveCompany('attendance_reward_special_2', 150000),
                3 => (float) Setting::forActiveCompany('attendance_reward_special_3', 100000),
            ],
        ];
    }

    /**
     * Mesin kanonik kalkulasi Papan Peringkat Absen Terbaik (Reguler: Global / Per Cabang / Maintenance).
     * Digunakan bersama oleh halaman Absen Terbaik, tombol Sinkron Payroll, dan Cron Auto-Generate
     * sehingga hasil peringkat & nominal reward 100% identik di seluruh sistem.
     */
    public static function calculateBestAttendanceRankings(
        int $year,
        int $month,
        string $scope = 'global',
        ?int $selectedAreaId = null,
        string $department = 'all'
    ): array {
        $tz = 'Asia/Jakarta';
        $now = Carbon::now($tz);
        if (!in_array($scope, ['global', 'branch', 'maintenance'], true)) {
            $scope = 'global';
        }

        $startDate = Carbon::createFromDate($year, $month, 1, $tz)->startOfMonth();
        $endDate = Carbon::createFromDate($year, $month, 1, $tz)->endOfMonth();
        $isCurrentMonth = ($year === $now->year && $month === $now->month);
        $isMonthCompleted = $endDate->copy()->endOfDay()->isPast();
        $asOfDate = $isCurrentMonth ? $now->copy()->endOfDay() : $endDate->copy()->endOfDay();

        $areas = Area::orderBy('name')->get();
        $shiftsById = Shift::all()->keyBy('id');
        $rewardsConfig = self::getBestAttendanceRewardsConfig();
        $attSettings = self::getAttendanceSettings();

        $employeesQuery = Employee::with(['area', 'shift', 'specialTeamMembers'])->activeOnly();
        if ($scope === 'branch' && $selectedAreaId) {
            $employeesQuery->where('area_id', $selectedAreaId);
        }
        $allEmployees = $employeesQuery->get();

        $attendances = Attendance::with('shift')
            ->whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
            ->get()
            ->groupBy('employee_id');

        $workSchedules = WorkSchedule::with('shift')
            ->whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
            ->get()
            ->groupBy('employee_id');

        $specialAttendances = collect();
        if (class_exists(SpecialAttendance::class)) {
            try {
                $specialAttendances = SpecialAttendance::whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
                    ->get()
                    ->groupBy('employee_id');
            } catch (\Exception $e) {
                $specialAttendances = collect();
            }
        }

        $fieldDuties = collect();
        if (class_exists(FieldDuty::class)) {
            try {
                $fieldDuties = FieldDuty::whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
                    ->where('status', 'completed')
                    ->get()
                    ->groupBy('employee_id');
            } catch (\Exception $e) {
                $fieldDuties = collect();
            }
        }

        $calculatedEmployees = [];
        foreach ($allEmployees as $emp) {
            if ($emp->isExemptFromAttendanceAndPayroll()) {
                continue;
            }
            if (self::isSpecialTeamEmployee($emp, $specialAttendances)) {
                continue;
            }

            $perf = self::calculateEmployeeBestAttendance(
                $emp,
                $attendances->get($emp->id, collect()),
                $workSchedules->get($emp->id, collect()),
                $startDate,
                $endDate,
                $asOfDate,
                collect(),
                $fieldDuties->get($emp->id, collect()),
                $shiftsById,
                $attSettings
            );

            $empDept = (string) ($emp->department ?? '');
            $perf['is_maintenance'] = (bool) preg_match('/maintenance/i', ($emp->position ?? '') . ' ' . $empDept);
            $calculatedEmployees[] = $perf;
        }

        $filteredCollection = collect($calculatedEmployees);
        if ($scope === 'maintenance' || $department === 'maintenance') {
            $filteredCollection = $filteredCollection->where('is_maintenance', true);
        } elseif ($department !== 'all') {
            $filteredCollection = $filteredCollection->filter(function ($item) use ($department) {
                return stripos((string) $item['position'], $department) !== false;
            });
        }

        $sortedEmployees = $filteredCollection->sort([self::class, 'compareBestAttendanceRank'])->values();

        // Kualifikasi Podium: untuk bulan selesai, syarat minimal 10 hari hadir agar karyawan baru
        // yang baru masuk 2-3 hari di akhir bulan tidak mengalahkan karyawan aktif 1 bulan penuh
        // (dengan fallback ke presents > 0 jika belum ada satupun yang mencapai 10 hari).
        $baseQualified = $sortedEmployees->filter(function ($emp) {
            return ($emp['presents'] ?? 0) > 0 && ($emp['score'] ?? 0) > 0;
        })->values();

        if ($isMonthCompleted) {
            $fullMonthQualified = $baseQualified->filter(fn($emp) => ($emp['presents'] ?? 0) >= 10)->values();
            $qualifiedEmployees = $fullMonthQualified->isNotEmpty() ? $fullMonthQualified : $baseQualified;
        } else {
            $qualifiedEmployees = $baseQualified;
        }

        $podium = [];
        $branchPodiums = [];
        if ($scope === 'global') {
            // Nominasi Global: Juara 1 tiap cabang berkompetisi untuk Top 3 Global
            $branchWinners = [];
            $byBranch = $qualifiedEmployees->groupBy('branch');
            foreach ($byBranch as $branchName => $branchGroup) {
                $topInBranch = $branchGroup->first();
                if ($topInBranch) {
                    $topInBranch['is_branch_winner'] = true;
                    $branchWinners[] = $topInBranch;
                }
            }

            $sortedBranchWinners = collect($branchWinners)->sort([self::class, 'compareBestAttendanceRank'])->values();
            $podiumList = [];
            for ($i = 0; $i < min(3, $sortedBranchWinners->count()); $i++) {
                $winner = $sortedBranchWinners[$i];
                $rank = $i + 1;
                $winner['rank'] = $rank;
                $winner['reward_amount'] = $rewardsConfig['global_enabled'] ? ($rewardsConfig['global'][$rank] ?? 0) : 0;
                $winner['reward_title'] = "Juara #{$rank} Global";
                $winner['is_global_winner'] = true;
                $podiumList[] = $winner;
            }

            // Fallback jika jumlah cabang < 3
            if (count($podiumList) < 3 && $qualifiedEmployees->count() > count($podiumList)) {
                $assignedIds = array_column($podiumList, 'id');
                for ($i = 0; $i < $qualifiedEmployees->count() && count($podiumList) < 3; $i++) {
                    $cand = $qualifiedEmployees[$i];
                    if (!in_array($cand['id'], $assignedIds, true)) {
                        $rank = count($podiumList) + 1;
                        $cand['rank'] = $rank;
                        $cand['reward_amount'] = $rewardsConfig['global_enabled'] ? ($rewardsConfig['global'][$rank] ?? 0) : 0;
                        $cand['reward_title'] = "Juara #{$rank} Global";
                        $cand['is_global_winner'] = true;
                        $podiumList[] = $cand;
                        $assignedIds[] = $cand['id'];
                    }
                }
            }
            $podium = $podiumList;
        } elseif ($scope === 'maintenance') {
            $podiumList = [];
            for ($i = 0; $i < min(3, $qualifiedEmployees->count()); $i++) {
                $winner = $qualifiedEmployees[$i];
                $rank = $i + 1;
                $winner['rank'] = $rank;
                $winner['reward_amount'] = $rewardsConfig['maintenance_enabled'] ? ($rewardsConfig['maintenance'][$rank] ?? 0) : 0;
                $winner['reward_title'] = "Juara #{$rank} Maintenance";
                $winner['is_maintenance_winner'] = true;
                $podiumList[] = $winner;
            }
            $podium = $podiumList;
        } else {
            // Scope: 'branch'
            if ($selectedAreaId) {
                $podiumList = [];
                $matchedArea = $areas->firstWhere('id', (int) $selectedAreaId);
                for ($i = 0; $i < min(3, $qualifiedEmployees->count()); $i++) {
                    $winner = $qualifiedEmployees[$i];
                    $rank = $i + 1;
                    $winner['rank'] = $rank;
                    $winner['reward_amount'] = $rewardsConfig['branch_enabled'] ? ($rewardsConfig['branch'][$rank] ?? 0) : 0;
                    $branchNameTitle = $matchedArea ? $matchedArea->name : ($winner['branch'] ?? '');
                    $winner['reward_title'] = $branchNameTitle ? "Juara #{$rank} Cabang {$branchNameTitle}" : "Juara #{$rank} Cabang";
                    $winner['is_branch_winner'] = true;
                    $podiumList[] = $winner;
                }
                $podium = $podiumList;
            } else {
                // Semua Cabang: hitung Top 3 asli untuk MASING-MASING cabang agar tidak tercampur
                // dan 100% sinkron dengan syncBestAttendanceRewardsToPayroll('branch', null)
                $podiumList = [];
                $qualifiedByArea = $qualifiedEmployees->groupBy(fn($e) => (int) ($e['area_id'] ?? 0));
                $allByArea = $sortedEmployees->groupBy(fn($e) => (int) ($e['area_id'] ?? 0));

                foreach ($areas as $area) {
                    $areaIdKey = (int) $area->id;
                    $branchAll = $allByArea->get($areaIdKey, collect());
                    $branchQualified = $qualifiedByArea->get($areaIdKey, collect())->sort([self::class, 'compareBestAttendanceRank'])->values();
                    if ($branchAll->isEmpty()) {
                        continue;
                    }

                    $branchTop = [];
                    for ($i = 0; $i < min(3, $branchQualified->count()); $i++) {
                        $winner = $branchQualified[$i];
                        $rank = $i + 1;
                        $winner['rank'] = $rank;
                        $winner['reward_amount'] = $rewardsConfig['branch_enabled'] ? ($rewardsConfig['branch'][$rank] ?? 0) : 0;
                        $winner['reward_title'] = "Juara #{$rank} Cabang {$area->name}";
                        $winner['is_branch_winner'] = true;
                        $branchTop[] = $winner;
                        $podiumList[] = $winner;
                    }

                    $branchPodiums[] = [
                        'area_id' => $areaIdKey,
                        'branch_name' => $area->name,
                        'total_employees' => $branchAll->count(),
                        'podium' => $branchTop,
                    ];
                }

                // Fallback jika ada karyawan tanpa area_id yang berkualifikasi
                $unassignedQualified = $qualifiedByArea->get(0, collect())->sort([self::class, 'compareBestAttendanceRank'])->values();
                if ($unassignedQualified->isNotEmpty()) {
                    $branchTop = [];
                    for ($i = 0; $i < min(3, $unassignedQualified->count()); $i++) {
                        $winner = $unassignedQualified[$i];
                        $rank = $i + 1;
                        $winner['rank'] = $rank;
                        $winner['reward_amount'] = $rewardsConfig['branch_enabled'] ? ($rewardsConfig['branch'][$rank] ?? 0) : 0;
                        $bName = $winner['branch'] ?: 'Pusat';
                        $winner['reward_title'] = "Juara #{$rank} Cabang {$bName}";
                        $winner['is_branch_winner'] = true;
                        $branchTop[] = $winner;
                        $podiumList[] = $winner;
                    }
                    $branchPodiums[] = [
                        'area_id' => 0,
                        'branch_name' => $branchTop[0]['branch'] ?? 'Pusat',
                        'total_employees' => $allByArea->get(0, collect())->count(),
                        'podium' => $branchTop,
                    ];
                }

                $podium = $podiumList;
            }
        }

        // Bangun tabel klasemen lengkap
        $rankedLeaderboard = [];
        if ($scope === 'branch' && !$selectedAreaId) {
            // Untuk Per Cabang (Semua Cabang), tampilkan klasemen per cabang dengan rank asli di cabangnya
            $allByArea = $sortedEmployees->groupBy(fn($e) => (int) ($e['area_id'] ?? 0));
            $winnerMapById = collect($podium)->keyBy('id');

            foreach ($branchPodiums as $bp) {
                $areaIdKey = (int) $bp['area_id'];
                $branchMembers = $allByArea->get($areaIdKey, collect())->sort([self::class, 'compareBestAttendanceRank'])->values();
                $branchWinners = $bp['podium'];
                $branchWinnerIds = array_column($branchWinners, 'id');

                foreach ($branchWinners as $bw) {
                    $rankedLeaderboard[] = $bw;
                }
                $branchRank = count($branchWinners) + 1;
                foreach ($branchMembers as $emp) {
                    if (in_array($emp['id'], $branchWinnerIds, true)) {
                        continue;
                    }
                    $hasAttended = ($emp['presents'] > 0 && $emp['score'] > 0);
                    $emp['rank'] = $hasAttended ? $branchRank : '-';
                    $emp['reward_amount'] = 0;
                    $emp['reward_title'] = null;
                    $rankedLeaderboard[] = $emp;
                    if ($hasAttended) {
                        $branchRank++;
                    }
                }
            }

            // Pastikan tidak ada karyawan terlewat jika area_id tidak ada di $areas
            $placedIds = array_column($rankedLeaderboard, 'id');
            foreach ($sortedEmployees as $emp) {
                if (!in_array($emp['id'], $placedIds, true)) {
                    $w = $winnerMapById->get($emp['id']);
                    if ($w) {
                        $rankedLeaderboard[] = $w;
                    } else {
                        $emp['rank'] = '-';
                        $emp['reward_amount'] = 0;
                        $emp['reward_title'] = null;
                        $rankedLeaderboard[] = $emp;
                    }
                }
            }
        } else {
            // Podium di atas, sisanya berurutan
            $podiumIds = array_column($podium, 'id');
            foreach ($podium as $winner) {
                $rankedLeaderboard[] = $winner;
            }
            $currentRank = count($podium) + 1;
            foreach ($sortedEmployees as $emp) {
                if (in_array($emp['id'], $podiumIds, true)) {
                    continue;
                }
                $hasAttended = ($emp['presents'] > 0 && $emp['score'] > 0);
                $emp['rank'] = $hasAttended ? $currentRank : '-';
                $emp['reward_amount'] = 0;
                $emp['reward_title'] = null;
                $rankedLeaderboard[] = $emp;
                if ($hasAttended) {
                    $currentRank++;
                }
            }
        }

        $totalEmployeesCount = $filteredCollection->count();
        $kpi = [
            'total_employees' => $totalEmployeesCount,
            'avg_score' => $totalEmployeesCount > 0 ? round($filteredCollection->avg('score'), 2) : 0,
            'perfect_score_count' => $filteredCollection->filter(fn($e) => !empty($e['is_zero_violation']))->count(),
            'total_lates' => (int) $filteredCollection->sum('lates'),
            'total_alphas' => (int) $filteredCollection->sum('alphas'),
        ];

        return [
            'podium' => $podium,
            'branch_podiums' => $branchPodiums,
            'leaderboard' => $rankedLeaderboard,
            'qualifiedEmployees' => $qualifiedEmployees,
            'allCalculated' => collect($calculatedEmployees),
            'kpi' => $kpi,
            'areas' => $areas,
            'rewardsConfig' => $rewardsConfig,
            'is_month_completed' => $isMonthCompleted,
            'is_current_month' => $isCurrentMonth,
            'startDate' => $startDate,
            'endDate' => $endDate,
        ];
    }

    /**
     * Mesin kanonik Leaderboard Absen Terbaik Tim Khusus (Gabungan Tim Khusus, Tim Serbu, Tim BC-4).
     */
    public static function calculateSpecialTeamLeaderboard(string $month): array
    {
        $tz = 'Asia/Jakarta';
        $now = Carbon::now($tz);
        $monthStart = Carbon::parse($month . '-01', $tz)->startOfMonth()->format('Y-m-d');
        $monthEnd = Carbon::parse($month . '-01', $tz)->endOfMonth()->format('Y-m-d');

        $clockInEarlyLimitEnabled = Setting::forActiveCompany('attendance_clock_in_early_limit_enabled', '1') === '1';
        $clockInEarlyLimitMinutes = max(1, (int) Setting::forActiveCompany('attendance_clock_in_early_limit_minutes', 60));

        $allSpecialTeamMembers = SpecialTeamMember::with(['employee', 'team'])
            ->whereHas('team', fn($q) => $q->where('is_active', true))
            ->get();

        $allSpecialAttendancesMonth = SpecialAttendance::with(['employee', 'team'])
            ->whereBetween('date', [$monthStart, $monthEnd])
            ->get()
            ->groupBy('employee_id');

        $competingMatrix = [];
        $processedEmpIds = [];

        foreach ($allSpecialTeamMembers as $member) {
            $emp = $member->employee;
            if (!$emp || in_array($emp->id, $processedEmpIds, true)) continue;
            if ($emp->status === 'resigned' || $emp->isExemptFromAttendanceAndPayroll()) continue;
            $processedEmpIds[] = $emp->id;

            $memberTeam = $member->team;
            if (!$memberTeam) continue;

            $memberAtts = $allSpecialAttendancesMonth->get($emp->id, collect());
            $presentAtts = $memberAtts
                ->filter(fn($a) => !empty($a->clock_in) && !in_array(strtolower((string) ($a->status ?? '')), ['absent', 'alpha', 'sick', 'permit', 'excused', 'off'], true))
                ->unique(fn($a) => is_string($a->date) ? substr($a->date, 0, 10) : $a->date->format('Y-m-d'))
                ->values();

            $presents = $presentAtts->count();
            $lates = $presentAtts->filter(fn($a) => $a->status === 'late' || (int) ($a->late_minutes ?? 0) > 0)->count();
            $lateMinutes = (int) $presentAtts->sum('late_minutes');
            $noClockOut = $presentAtts->filter(fn($att) => self::isSpecialMissingClockOut($att, $att->team ?: $memberTeam, $now))->count();

            $clockInSecs = [];
            foreach ($presentAtts as $a) {
                $t = Carbon::parse($a->clock_in, $tz);
                $actualSec = ($t->hour * 3600) + ($t->minute * 60) + $t->second;

                $attTeam = $a->team ?: $memberTeam;
                $officialOpenSec = 0;
                if ($clockInEarlyLimitEnabled && !empty($attTeam->start_time)) {
                    $teamStart = Carbon::parse($attTeam->start_time, $tz);
                    $teamEarliest = $teamStart->copy()->subMinutes($clockInEarlyLimitMinutes);
                    $officialOpenSec = ($teamEarliest->hour * 3600) + ($teamEarliest->minute * 60) + $teamEarliest->second;
                }

                // Clamp presensi terlalu awal ke jam buka resmi tim (bukan hardcode 08:00) agar adil & monotonik untuk semua jam shift
                $clockInSecs[] = ($officialOpenSec > 0 && $actualSec < $officialOpenSec) ? $officialOpenSec : $actualSec;
            }
            $avgClockIn = !empty($clockInSecs) ? (array_sum($clockInSecs) / count($clockInSecs)) : 86400;
            $avgClockInFormatted = !empty($clockInSecs)
                ? sprintf("%02d:%02d WIB", (int) floor($avgClockIn / 3600), (int) floor(((int) $avgClockIn % 3600) / 60))
                : '-';

            $latePenalty = (int) $presentAtts->sum(fn($rec) => min(100, (int) ($rec->late_minutes ?? 0) * 2));
            $score = ($presents > 0) ? max(0, ($presents * 100) - $latePenalty - ($noClockOut * 50)) : 0;

            $competingMatrix[] = [
                'employee_id' => $emp->id,
                'employee' => $emp,
                'name' => $emp->name,
                'position' => $emp->position ?? 'Staff',
                'team_id' => $memberTeam->id,
                'team_name' => $memberTeam->name,
                'team_code' => $memberTeam->code,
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

        return collect($competingMatrix)
            ->filter(fn($item) => $item['presents'] > 0)
            ->sort(function ($a, $b) {
                if ($b['score'] !== $a['score']) return $b['score'] <=> $a['score'];
                if ($b['presents'] !== $a['presents']) return $b['presents'] <=> $a['presents'];
                if ($a['lates'] !== $b['lates']) return $a['lates'] <=> $b['lates'];
                if ($a['late_minutes'] !== $b['late_minutes']) return $a['late_minutes'] <=> $b['late_minutes'];
                if ($a['no_clock_out'] !== $b['no_clock_out']) return $a['no_clock_out'] <=> $b['no_clock_out'];
                return ($a['avg_clock_in'] ?? 86400) <=> ($b['avg_clock_in'] ?? 86400);
            })
            ->values()
            ->map(function ($item, $index) {
                $item['global_rank'] = $index + 1;
                return $item;
            })
            ->all();
    }

    /**
     * Resolusi akun User yang terhubung ke Employee untuk sinkronisasi Payroll/Insentif.
     */
    protected static function resolveLinkedUserForEmployee(Employee $emp): ?User
    {
        $empCompanyId = !empty($emp->company_id) ? (int) $emp->company_id : null;

        $findUser = function (string $column, string $value) use ($empCompanyId): ?User {
            if ($empCompanyId !== null) {
                $scoped = User::where($column, $value)
                    ->where(function ($q) use ($empCompanyId) {
                        $q->where('company_id', $empCompanyId);
                        if ($empCompanyId === 1) {
                            $q->orWhereNull('company_id');
                        }
                    })
                    ->first();
                if ($scoped) {
                    return $scoped;
                }
            }
            return User::where($column, $value)->first();
        };

        if (!empty($emp->email)) {
            $u = $findUser('email', $emp->email);
            if ($u) return $u;
        }
        if (!empty($emp->phone)) {
            $u = $findUser('phone', $emp->phone);
            if ($u) return $u;
        }
        if (!empty($emp->name)) {
            $u = $findUser('name', $emp->name);
            if ($u) return $u;
        }
        return null;
    }

    /**
     * Sinkronkan Reward Absen Terbaik secara kanonik ke modul Penggajian (Incentives).
     * - Menghitung pemenang langsung di server (anti stale/tamper payload klien).
     * - Menggunakan reference_id standar & membersihkan insentif pending lama jika peringkat berubah (anti dobel).
     * - Melindungi periode yang sudah dibayar (Payroll status = paid).
     *
     * @param string      $month  Format YYYY-MM
     * @param string|null $scope  null = semua kategori aktif ('global','branch','maintenance','special'), atau spesifik 'global'|'branch'|'maintenance'|'special'
     * @param int|null    $areaId Opsional: jika $scope === 'branch', sinkron hanya cabang ini (null = seluruh cabang)
     */
    public static function syncBestAttendanceRewardsToPayroll(string $month, ?string $scope = null, ?int $areaId = null): array
    {
        $activeCompany = \App\Models\Company::resolveActiveCompany();
        if ($activeCompany && !$activeCompany->is_holding && !$activeCompany->hasModule('best_attendance')) {
            return [
                'success' => false,
                'message' => 'Modul Absen Terbaik belum diaktifkan untuk perusahaan ini.',
                'synced_count' => 0,
                'skipped_paid' => 0,
                'skipped_no_user' => 0,
            ];
        }

        $tz = 'Asia/Jakarta';
        $monthStart = Carbon::parse($month . '-01', $tz)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $year = $monthStart->year;
        $monthNum = $monthStart->month;

        if ($monthEnd->copy()->endOfDay()->isFuture()) {
            return [
                'success' => false,
                'message' => 'Reward Absen Terbaik untuk periode bulan berjalan belum dapat disinkronkan ke payroll karena periode belum berakhir.',
                'synced_count' => 0,
                'skipped_paid' => 0,
                'skipped_no_user' => 0,
            ];
        }

        $rewardsConfig = self::getBestAttendanceRewardsConfig();
        if (!$rewardsConfig['enabled']) {
            return [
                'success' => false,
                'message' => 'Fitur Reward Absen Terbaik sedang dinonaktifkan di pengaturan sistem.',
                'synced_count' => 0,
                'skipped_paid' => 0,
                'skipped_no_user' => 0,
            ];
        }

        $scopesToSync = $scope ? [$scope] : ['global', 'branch', 'maintenance', 'special'];
        $periodName = $monthStart->translatedFormat('F Y');
        $incentiveDate = $monthEnd->format('Y-m-d');

        // Kumpulkan daftar user_id yang Payroll-nya untuk bulan ini sudah berstatus paid (dilindungi)
        $paidUserIds = Payroll::where('month', (int) $monthNum)
            ->where('year', (int) $year)
            ->where('status', 'paid')
            ->pluck('user_id')
            ->flip()
            ->all();

        $syncedCount = 0;
        $skippedPaid = 0;
        $skippedNoUser = 0;

        $upsertReward = function (
            int $employeeId,
            string $referenceId,
            string $description,
            float $amount
        ) use ($incentiveDate, $paidUserIds, &$syncedCount, &$skippedPaid, &$skippedNoUser) {
            if ($amount <= 0) return;

            $emp = Employee::excludeTokoAndDemo()->find($employeeId);
            if (!$emp || $emp->isExemptFromAttendanceAndPayroll()) return;

            $user = self::resolveLinkedUserForEmployee($emp);
            if (!$user || $user->isExemptFromAttendanceAndPayroll()) {
                $skippedNoUser++;
                return;
            }

            if (isset($paidUserIds[$user->id])) {
                $skippedPaid++;
                return;
            }

            // Jika sudah ada insentif dengan reference_id ini yang statusnya bukan pending (misal sudah paid/approved), jangan timpa
            $existingNonPending = Incentive::where('reference_id', $referenceId)
                ->where('status', '!=', 'pending')
                ->first();
            if ($existingNonPending) {
                $skippedPaid++;
                return;
            }

            // Hapus baris pending lama untuk reference_id ini (termasuk jika pemenangnya berganti orang)
            Incentive::where('reference_id', $referenceId)
                ->where('status', 'pending')
                ->delete();

            Incentive::create([
                'company_id' => (int) ($emp->company_id ?: 1),
                'user_id' => $user->id,
                'reference_id' => $referenceId,
                'type' => 'auto',
                'description' => $description,
                'amount' => $amount,
                'incentive_date' => $incentiveDate,
                'status' => 'pending',
            ]);
            $syncedCount++;
        };

        // Pre-compute sekali saja data reguler jika diperlukan
        $needRegular = array_intersect($scopesToSync, ['global', 'branch', 'maintenance']);
        $regularGlobalData = !empty($needRegular)
            ? self::calculateBestAttendanceRankings($year, $monthNum, 'global', null, 'all')
            : null;

        DB::transaction(function () use (
            $scopesToSync,
            $areaId,
            $month,
            $periodName,
            $year,
            $monthNum,
            $rewardsConfig,
            $regularGlobalData,
            $upsertReward
        ) {
            // A. Global Top 3 (Juara 1 tiap cabang berkompetisi)
            if (in_array('global', $scopesToSync, true) && $rewardsConfig['global_enabled']) {
                // Bersihkan format pending lama (baik yang pakai reference_id maupun legacy tanpa reference_id)
                Incentive::where('status', 'pending')
                    ->where(function ($q) use ($month, $periodName) {
                        $q->where('reference_id', 'like', "REWARD_GLOBAL_%_{$month}")
                          ->orWhere(function ($q2) use ($periodName) {
                              $q2->whereNull('reference_id')
                                 ->where('type', 'auto')
                                 ->where('description', 'like', "Reward Absen Terbaik (%Global%) Periode {$periodName}");
                          });
                    })
                    ->delete();

                foreach ($regularGlobalData['podium'] ?? [] as $winner) {
                    $rank = (int) ($winner['rank'] ?? 0);
                    $nominal = (float) ($winner['reward_amount'] ?? 0);
                    if ($rank >= 1 && $rank <= 3 && $nominal > 0) {
                        $upsertReward(
                            (int) $winner['id'],
                            "REWARD_GLOBAL_{$rank}_{$month}",
                            "Reward Absen Terbaik (Juara #{$rank} Global) Periode {$periodName}",
                            $nominal
                        );
                    }
                }
            }

            // B. Per Cabang (Top 3 per Cabang)
            if (in_array('branch', $scopesToSync, true) && $rewardsConfig['branch_enabled']) {
                $areas = $regularGlobalData['areas'] ?? Area::orderBy('name')->get();
                $targetAreas = $areaId ? $areas->where('id', $areaId) : $areas;
                $allQualified = ($regularGlobalData['qualifiedEmployees'] ?? collect());

                foreach ($targetAreas as $area) {
                    Incentive::where('status', 'pending')
                        ->where(function ($q) use ($area, $month, $periodName) {
                            $q->where('reference_id', 'like', "REWARD_BRANCH_{$area->id}_%_{$month}")
                              ->orWhere(function ($q2) use ($area, $periodName) {
                                  $q2->whereNull('reference_id')
                                     ->where('type', 'auto')
                                     ->where('description', 'like', "Reward Absen Terbaik (%Cabang {$area->name}%) Periode {$periodName}");
                              });
                        })
                        ->delete();

                    $branchQualified = $allQualified
                        ->filter(fn($emp) => (int) ($emp['area_id'] ?? 0) === (int) $area->id)
                        ->sort([self::class, 'compareBestAttendanceRank'])
                        ->values();

                    for ($i = 0; $i < min(3, $branchQualified->count()); $i++) {
                        $winner = $branchQualified[$i];
                        $rank = $i + 1;
                        $nominal = (float) ($rewardsConfig['branch'][$rank] ?? 0);
                        if ($nominal > 0) {
                            $upsertReward(
                                (int) $winner['id'],
                                "REWARD_BRANCH_{$area->id}_{$rank}_{$month}",
                                "Reward Absen Terbaik (Juara #{$rank} Cabang {$area->name}) Periode {$periodName}",
                                $nominal
                            );
                        }
                    }
                }
            }

            // C. Divisi Maintenance (Top 3 All Cabang)
            if (in_array('maintenance', $scopesToSync, true) && $rewardsConfig['maintenance_enabled']) {
                Incentive::where('status', 'pending')
                    ->where(function ($q) use ($month, $periodName) {
                        $q->where('reference_id', 'like', "REWARD_MAINT_%_{$month}")
                          ->orWhere(function ($q2) use ($periodName) {
                              $q2->whereNull('reference_id')
                                 ->where('type', 'auto')
                                 ->where('description', 'like', "Reward Absen Terbaik (%Maintenance%) Periode {$periodName}");
                          });
                    })
                    ->delete();

                $maintData = self::calculateBestAttendanceRankings($year, $monthNum, 'maintenance', null, 'all');
                foreach ($maintData['podium'] ?? [] as $winner) {
                    $rank = (int) ($winner['rank'] ?? 0);
                    $nominal = (float) ($winner['reward_amount'] ?? 0);
                    if ($rank >= 1 && $rank <= 3 && $nominal > 0) {
                        $upsertReward(
                            (int) $winner['id'],
                            "REWARD_MAINT_{$rank}_{$month}",
                            "Reward Absen Terbaik (Juara #{$rank} Maintenance) Periode {$periodName}",
                            $nominal
                        );
                    }
                }
            }

            // D. Tim Khusus (Top 3 Global Gabungan Tim Khusus, Tim Serbu, Tim BC-4)
            if (in_array('special', $scopesToSync, true) && $rewardsConfig['special_team_enabled']) {
                Incentive::where('status', 'pending')
                    ->where('reference_id', 'like', "REWARD_SPECIAL_%_{$month}")
                    ->delete();

                $specialLeaderboard = self::calculateSpecialTeamLeaderboard($month);
                for ($i = 0; $i < min(3, count($specialLeaderboard)); $i++) {
                    $winner = $specialLeaderboard[$i];
                    $rank = $i + 1;
                    $nominal = (float) ($rewardsConfig['special'][$rank] ?? 0);
                    if ($nominal > 0) {
                        $upsertReward(
                            (int) $winner['employee_id'],
                            "REWARD_SPECIAL_GLOBAL_{$rank}_{$month}",
                            "Reward Absen Terbaik Tim Khusus (Juara #{$rank} Global - {$winner['name']}) Periode {$periodName}",
                            $nominal
                        );
                    }
                }
            }
        });

        $notes = [];
        if ($skippedPaid > 0) {
            $notes[] = "{$skippedPaid} dilewati karena payroll bulan tersebut sudah dibayar";
        }
        if ($skippedNoUser > 0) {
            $notes[] = "{$skippedNoUser} dilewati karena akun user belum terhubung";
        }
        $extraNote = !empty($notes) ? ' (' . implode(', ', $notes) . ')' : '';

        return [
            'success' => true,
            'message' => "Berhasil menyinkronkan {$syncedCount} reward juara periode {$periodName} ke modul Penggajian (Payroll){$extraNote}.",
            'synced_count' => $syncedCount,
            'skipped_paid' => $skippedPaid,
            'skipped_no_user' => $skippedNoUser,
        ];
    }

    /**
     * Hitung rekapitulasi presensi bulanan per karyawan secara cerdas dan otomatis
     */
    public static function calculateMonthlyRecap(
        Collection $employees,
        Collection $attendances,
        array $periodDetails,
        ?array $settings = null,
        ?Collection $workSchedules = null,
        ?Collection $specialAttendances = null
    ): Collection {
        $settings = $settings ?? self::getAttendanceSettings();
        $now = Carbon::now('Asia/Jakarta');
        $today = Carbon::today('Asia/Jakarta');
        $todayDate = $today->format('Y-m-d');
        $elapsedWorkDays = $periodDetails['elapsed_work_days'];
        $totalWorkDays = $periodDetails['total_work_days'];
        $shiftsById = Shift::all()->keyBy('id');

        if ($specialAttendances === null) {
            $specialAttendances = SpecialAttendance::with(['employee', 'team'])
                ->whereBetween('date', [$periodDetails['start_date'], $periodDetails['end_date']])
                ->get();
        }

        // Preload catatan izin/sakit/alpha manual agar nominal denda custom per tanggal dihormati
        $leavesMap = collect();
        try {
            $leavesMap = AttendanceLeave::whereBetween('date', [$periodDetails['start_date'], $periodDetails['end_date']])
                ->get()
                ->keyBy(function ($l) {
                    $d = is_string($l->date) ? substr($l->date, 0, 10) : $l->date->format('Y-m-d');
                    return $l->employee_id . '_' . $d;
                });
        } catch (\Throwable $e) {
            $leavesMap = collect();
        }

        $employees = $employees->reject(function ($emp) {
            return method_exists($emp, 'isExemptFromAttendanceAndPayroll') && $emp->isExemptFromAttendanceAndPayroll();
        })->values();

        $policy = self::resolveCompanyAttendancePolicy();
        $hasAttendanceModule = array_key_exists('has_attendance_module', $settings)
            ? (bool) $settings['has_attendance_module']
            : $policy['has_attendance_module'];
        $autoDeductionEnabled = array_key_exists('auto_deduction_enabled', $settings)
            ? (bool) $settings['auto_deduction_enabled']
            : $policy['auto_deduction_enabled'];
        $workScheduleMode = in_array($settings['work_schedule_mode'] ?? null, ['strict_shift', 'flexible'], true)
            ? $settings['work_schedule_mode']
            : $policy['work_schedule_mode'];

        return $employees->map(function ($emp) use (
            $attendances,
            $workSchedules,
            $specialAttendances,
            $leavesMap,
            $settings,
            $now,
            $today,
            $todayDate,
            $shiftsById,
            $elapsedWorkDays,
            $totalWorkDays,
            $periodDetails,
            $hasAttendanceModule,
            $autoDeductionEnabled,
            $workScheduleMode
        ) {
            $isEmployeeFlexible = !$hasAttendanceModule
                || (isset($emp->attendance_required) && $emp->attendance_required === false);
            $empAtts = $attendances->where('employee_id', $emp->id);
            $empSpecialAtts = $specialAttendances ? $specialAttendances->where('employee_id', $emp->id) : collect();

            // 1. Kehadiran (Gabungan Presensi Reguler & Absen Tim Khusus)
            $presentDatesMap = [];
            foreach ($empAtts as $a) {
                if (!empty($a->clock_in)) {
                    $d = is_string($a->date) ? substr($a->date, 0, 10) : $a->date->format('Y-m-d');
                    $presentDatesMap[$d] = true;
                }
            }
            foreach ($empSpecialAtts as $sa) {
                if (!empty($sa->clock_in)) {
                    $d = is_string($sa->date) ? substr($sa->date, 0, 10) : $sa->date->format('Y-m-d');
                    $presentDatesMap[$d] = true;
                }
            }
            $totalPresent = count($presentDatesMap);

            // 2. Keterlambatan
            $lateAtts = $empAtts->filter(function ($a) {
                return $a->status === 'late' || (int) ($a->late_minutes ?? 0) > 0;
            });
            $lateSpecials = $empSpecialAtts->filter(function ($sa) {
                return $sa->status === 'late' || (int) ($sa->late_minutes ?? 0) > 0;
            });
            $totalLate = $lateAtts->count() + $lateSpecials->count();
            $totalLateMinutes = (int) $empAtts->sum('late_minutes') + (int) $empSpecialAtts->sum('late_minutes');

            // 3. Dinas Luar
            $totalFieldDuty = $empAtts->where('attendance_type', 'dinas_luar')->count();

            $empSchedulesForRecap = ($workSchedules && $workSchedules->isNotEmpty())
                ? $workSchedules->where('employee_id', $emp->id)
                : collect();

            // 4. Lupa Clock-Out (Missing Out) - berbasis batas pulang shift otoritatif (WorkSchedule -> att->shift -> default)
            $missingOutAtts = $empAtts->filter(function ($a) use ($emp, $empSchedulesForRecap, $now, $settings, $shiftsById) {
                $dStr = is_string($a->date) ? substr($a->date, 0, 10) : $a->date->format('Y-m-d');
                $resolvedShift = self::resolveEmployeeShiftForDate($emp, $dStr, $a->shift, $empSchedulesForRecap, $shiftsById);
                return self::isMissingClockOut($a, $now, $settings, $shiftsById, 'Asia/Jakarta', $resolvedShift);
            });
            $missingOutSpecials = $empSpecialAtts->filter(function ($sa) use ($now) {
                return self::isSpecialMissingClockOut($sa, $sa->team, $now);
            });
            $totalMissingOut = $missingOutAtts->count() + $missingOutSpecials->count();

            // 5. Pulang Cepat - evaluasi terhadap shift otoritatif (agar koreksi jadwal shift membersihkan potongan palsu di Payroll)
            $earlyTolerance = self::resolveEarlyLeaveTolerance();
            $earlyAtts = $empAtts->filter(function ($a) use ($emp, $empSchedulesForRecap, $shiftsById, $settings, $earlyTolerance) {
                if (in_array($a->attendance_type, ['dinas_luar', 'lembur'], true)) {
                    return false;
                }
                if (!empty($a->clock_out)) {
                    $dStr = is_string($a->date) ? substr($a->date, 0, 10) : $a->date->format('Y-m-d');
                    $resolvedShift = self::resolveEmployeeShiftForDate($emp, $dStr, $a->shift, $empSchedulesForRecap, $shiftsById);
                    if ($resolvedShift) {
                        $punc = self::evaluateAttendancePunctuality($a, $resolvedShift, $settings, 'Asia/Jakarta');
                        return !empty($punc['is_early_leave']);
                    }
                }
                if ($a->status === 'early_leave') {
                    return true;
                }
                $earlyMins = (int) ($a->early_leave_minutes ?? 0);
                if ($earlyMins > $earlyTolerance) {
                    return true;
                }
                return str_contains(strtolower($a->notes ?? ''), 'pulang lebih awal');
            });
            $totalEarlyLeave = $earlyAtts->count();

            // 6. Tepat Waktu
            $totalOnTime = max(0, $totalPresent - $totalLate - $totalFieldDuty);

            // 7. Hitung Hari Kerja Individu, Sakit, Izin & Alpha Secara Cerdas
            // Jika ada WorkSchedule terjadwal, gunakan data jadwal kerja
            $empWorkDays = $totalWorkDays;
            $empElapsedWorkDays = $elapsedWorkDays;
            $totalSickWithCert = 0;
            $totalSickNoCert = 0;
            $totalPermit = 0;
            $totalManualAlpha = 0;
            $sickNoCertDates = [];
            $permitDates = [];
            $manualAlphaDates = [];
            $hasCustomWorkSchedule = false;

            // Cek apakah karyawan sudah hadir/clock-in hari ini (reguler atau tim khusus)
            $hasClockedInToday = !empty($presentDatesMap[$todayDate]);

            if ($workSchedules && $workSchedules->isNotEmpty()) {
                $empSchedules = $workSchedules->where('employee_id', $emp->id);
                if ($empSchedules->isNotEmpty()) {
                    $workSchedulesCount = $empSchedules->where('status', 'work')->whereNotNull('shift_id')->count();
                    if ($workSchedulesCount > 0) {
                        $hasCustomWorkSchedule = true;
                        $empWorkDays = $workSchedulesCount;
                        $todayShiftEvaluated = false;
                        $todayCountedInSchedule = false;

                        $empElapsedWorkDays = $empSchedules->where('status', 'work')->whereNotNull('shift_id')
                            ->filter(function ($s) use ($todayDate, $now, $shiftsById, $settings, &$todayShiftEvaluated, &$todayCountedInSchedule) {
                                $sDate = is_string($s->date) ? substr($s->date, 0, 10) : $s->date->format('Y-m-d');
                                if ($sDate < $todayDate) {
                                    return true;
                                }
                                if ($sDate === $todayDate) {
                                    $todayShiftEvaluated = true;
                                    $schedShift = $s->shift_id ? $shiftsById->get($s->shift_id) : null;
                                    $deadline = self::resolveCheckoutDeadlineForShift($sDate, $schedShift, $settings, 'Asia/Jakarta');
                                    if ($now->greaterThan($deadline)) {
                                        $todayCountedInSchedule = true;
                                        return true;
                                    }
                                }
                                return false;
                            })->count();

                        // Jika hari ini adalah jadwal kerja dan shift belum berakhir (belum lewat checkout deadline),
                        // tapi karyawan SUDAH clock-in/hadir hari ini:
                        // hitung hari ini sebagai hari kerja berjalan agar rasio kehadiran imbang (misal 1/1 = 100%)
                        if ($todayShiftEvaluated && !$todayCountedInSchedule && $hasClockedInToday) {
                            $empElapsedWorkDays++;
                            $todayCountedInSchedule = true;
                        }

                        // Jika jadwal eksplisit baru dimulai di pertengahan bulan (misal karena SK Mutasi),
                        // tanggal sebelum $minScheduledDate hanya dihitung standar jika mode roster ketat (strict_shift).
                        if ($workScheduleMode === 'strict_shift') {
                            $minScheduledDate = $empSchedules->map(function ($s) {
                                return is_string($s->date) ? substr($s->date, 0, 10) : $s->date->format('Y-m-d');
                            })->min();
                            if ($minScheduledDate && $minScheduledDate > $periodDetails['start_date']) {
                                $preCursor = Carbon::parse($periodDetails['start_date'], 'Asia/Jakarta')->startOfDay();
                                $minSchedCarbon = Carbon::parse($minScheduledDate, 'Asia/Jakarta')->startOfDay();
                                $cutoffPreYmd = $periodDetails['effective_cutoff_date'] ?? $todayDate;
                                while ($preCursor->lt($minSchedCarbon)) {
                                    if (!$preCursor->isSunday()) {
                                        $empWorkDays++;
                                        if ($preCursor->format('Y-m-d') <= $cutoffPreYmd) {
                                            $empElapsedWorkDays++;
                                        }
                                    }
                                    $preCursor->addDay();
                                }
                            }
                        }
                    } elseif ($workScheduleMode === 'flexible') {
                        // Mode roster fleksibel tanpa baris shift wajib: hari kosong bukan Alpha otomatis
                        $empWorkDays = $totalPresent;
                        $empElapsedWorkDays = $totalPresent;
                    } else {
                        // Karyawan standar (Senin-Sabtu), kurangi jadwal OFF / Sakit / Izin / Cuti yang jatuh pada hari kerja (bukan Minggu & bukan Alpha)
                        $offOrLeaveSchedules = $empSchedules->filter(function ($s) {
                            $st = strtolower((string) ($s->status ?? ''));
                            if ($st === 'work' && !empty($s->shift_id)) {
                                return false;
                            }
                            if ($st === 'alpha') {
                                return false;
                            }
                            $sDate = is_string($s->date) ? substr($s->date, 0, 10) : $s->date->format('Y-m-d');
                            return !Carbon::parse($sDate, 'Asia/Jakarta')->isSunday();
                        });

                        $empWorkDays = max(0, $totalWorkDays - $offOrLeaveSchedules->count());

                        $cutoffYmdOff = $periodDetails['effective_cutoff_date'] ?? $todayDate;
                        $elapsedOffDaysCount = $offOrLeaveSchedules->filter(function ($s) use ($cutoffYmdOff) {
                            $sDate = is_string($s->date) ? substr($s->date, 0, 10) : $s->date->format('Y-m-d');
                            return $sDate <= $cutoffYmdOff;
                        })->count();
                        $empElapsedWorkDays = max(0, $elapsedWorkDays - $elapsedOffDaysCount);
                    }

                    // Identifikasi Sakit & Izin dari jadwal / notes
                    foreach ($empSchedules as $s) {
                        $sDate = is_string($s->date) ? substr($s->date, 0, 10) : $s->date->format('Y-m-d');
                        if ($sDate > $todayDate) continue; // Jangan kenakan potongan untuk tanggal mendatang
                        if (!empty($presentDatesMap[$sDate])) continue; // Jangan kenakan potongan tidak masuk jika karyawan nyata hadir/clock-in pada tanggal tsb

                        $st = strtolower($s->status ?? '');
                        $nt = strtolower($s->notes ?? '');

                        // Tentukan kategori status berdasarkan status resmi atau label prefix
                        if ($st === 'sick' || $st === 'sick_no_cert' || str_starts_with($nt, '[sakit')) {
                            // Cek apakah tanpa surat dokter
                            if (str_contains($nt, 'tanpa surat') || str_contains($nt, 'tanpa dokter') || $st === 'sick_no_cert') {
                                $totalSickNoCert++;
                                $sickNoCertDates[] = $sDate;
                            } else {
                                $totalSickWithCert++;
                            }
                        } elseif ($st === 'permit' || $st === 'leave' || str_starts_with($nt, '[izin') || str_starts_with($nt, '[cuti') || str_contains($nt, 'izin tidak masuk')) {
                            if ($st === 'permit' || ($st !== 'leave' && (str_contains($nt, 'izin') || str_starts_with($nt, '[izin')))) {
                                $totalPermit++;
                                $permitDates[] = $sDate;
                            }
                        } elseif ($st === 'alpha' || str_starts_with($nt, '[alpha') || str_contains($nt, 'mangkir')) {
                            $totalManualAlpha++;
                            $manualAlphaDates[] = $sDate;
                        }
                    }
                }
            }

            // Untuk karyawan non-roster di mode fleksibel / bebas absen: tidak memaksakan Senin-Sabtu
            if ($isEmployeeFlexible || (!$hasCustomWorkSchedule && $workScheduleMode === 'flexible')) {
                $empWorkDays = $totalPresent;
                $empElapsedWorkDays = $totalPresent;
                if ($isEmployeeFlexible) {
                    $totalManualAlpha = 0;
                    $manualAlphaDates = [];
                }
            }

            // Untuk karyawan non-roster / jadwal standar (Senin-Sabtu):
            // Jika karyawan baru masuk (join_date) di tengah periode, jangan hitung hari sebelum join_date sebagai hari kerja/Alpha
            if (!$isEmployeeFlexible && $workScheduleMode === 'strict_shift' && !$hasCustomWorkSchedule && !empty($emp->join_date)) {
                $joinCarbon = Carbon::parse($emp->join_date, 'Asia/Jakarta')->startOfDay();
                $periodStartCarbon = Carbon::parse($periodDetails['start_date'], 'Asia/Jakarta')->startOfDay();
                if ($joinCarbon->gt($periodStartCarbon)) {
                    $preJoinWorkDays = 0;
                    $preJoinElapsedDays = 0;
                    $cutoffYmd = $periodDetails['effective_cutoff_date'] ?? $todayDate;
                    $pCursor = $periodStartCarbon->copy();
                    $endCarbon = Carbon::parse($periodDetails['end_date'], 'Asia/Jakarta')->startOfDay();
                    while ($pCursor->lt($joinCarbon) && $pCursor->lte($endCarbon)) {
                        if (!$pCursor->isSunday()) {
                            $preJoinWorkDays++;
                            if ($pCursor->format('Y-m-d') <= $cutoffYmd) {
                                $preJoinElapsedDays++;
                            }
                        }
                        $pCursor->addDay();
                    }
                    $empWorkDays = max(0, $empWorkDays - $preJoinWorkDays);
                    $empElapsedWorkDays = max(0, $empElapsedWorkDays - $preJoinElapsedDays);
                }
            }

            // Untuk karyawan non-roster / jadwal standar (Senin-Sabtu):
            // Jika hari ini belum berakhir (checkout deadline umum belum lewat), tapi karyawan sudah hadir clock-in:
            // maka hari kerja yang dijalani bertambah +1 agar seimbang dengan total kehadiran
            if (!$hasCustomWorkSchedule) {
                if ($hasClockedInToday && !($periodDetails['is_today_closed'] ?? false)) {
                    $empElapsedWorkDays++;
                }
            }

            // Jika total kehadiran aktif melebihi hari kerja terjadwal yang berjalan:
            // (misal hadir lembur/piket ekstra di hari OFF/libur):
            // selaraskan hari kerja berjalan dan total hari kerja agar rasio seimbang & logis (Hadir tidak melebihi Hari Kerja)
            // Catatan: $totalPresent SUDAH mencakup presensi reguler, dinas_luar, dan tim khusus (tanpa double counting).
            $totalActiveAttendance = $totalPresent;
            if ($totalActiveAttendance > $empElapsedWorkDays) {
                $extraOffDaysWorked = $totalActiveAttendance - $empElapsedWorkDays;
                $empElapsedWorkDays = $totalActiveAttendance;
                $empWorkDays += $extraOffDaysWorked;
            }

            // Alpha = hari kerja yang telah berjalan dikurangi kehadiran unik (ditambah alpha manual)
            $effectiveAttendedDays = min($empElapsedWorkDays, $totalActiveAttendance);
            $autoMissedAlpha = max(0, $empElapsedWorkDays - $effectiveAttendedDays);
            $totalAlpha = $autoMissedAlpha + $totalManualAlpha;

            // 8. Rasio Kehadiran & Skor Kedisiplinan
            $attendanceRate = $empElapsedWorkDays > 0 
                ? round(($effectiveAttendedDays / $empElapsedWorkDays) * 100, 1) 
                : 0;

            $disciplineRate = $totalPresent > 0 
                ? round(($totalOnTime / $totalPresent) * 100, 1) 
                : ($totalAlpha > 0 ? 0 : 100);

            // 9. Kalkulasi Penalti / Estimasi Potongan Cerdas Sesuai Pengaturan
            // Denda Absensi Reguler (hanya untuk presensi reguler agar tidak double denda)
            $latePenalty = 0;
            if ($settings['late_enabled'] && $lateAtts->isNotEmpty()) {
                $latePenalty = ($settings['late_mode'] === 'per_menit')
                    ? ($lateAtts->sum('late_minutes') * $settings['late_per_minute_amount'])
                    : ($lateAtts->count() * $settings['late_fixed_amount']);
            }

            $missingOutPenalty = 0;
            if ($settings['missing_out_enabled'] && $missingOutAtts->isNotEmpty()) {
                $missingOutPenalty = $missingOutAtts->count() * $settings['missing_out_amount'];
            }

            $earlyLeavePenalty = 0;
            if ($settings['early_leave_enabled'] && $earlyAtts->isNotEmpty()) {
                $earlyLeavePenalty = $earlyAtts->count() * $settings['early_leave_amount'];
            }

            $alphaPenalty = 0;
            if ($settings['alpha_enabled'] && $totalAlpha > 0) {
                $defaultAlphaRate = (float) ($settings['alpha_amount'] ?? 35000);
                $manualAlphaPenaltySum = 0;
                foreach ($manualAlphaDates as $maDate) {
                    $leaveRec = $leavesMap->get($emp->id . '_' . $maDate);
                    $manualAlphaPenaltySum += ($leaveRec && $leaveRec->penalty_amount !== null)
                        ? (float) $leaveRec->penalty_amount
                        : $defaultAlphaRate;
                }
                $alphaPenalty = ($autoMissedAlpha * $defaultAlphaRate) + $manualAlphaPenaltySum;
            }

            // Potongan Sakit Tanpa Surat Dokter (Sakit dengan Surat Dokter = Rp 0 Bebas Denda)
            $sickNoCertPenalty = 0;
            if (!empty($settings['sick_no_cert_enabled']) && $totalSickNoCert > 0) {
                $defaultSickRate = (float) ($settings['sick_no_cert_amount'] ?? 20000);
                foreach ($sickNoCertDates as $snDate) {
                    $leaveRec = $leavesMap->get($emp->id . '_' . $snDate);
                    $sickNoCertPenalty += ($leaveRec && $leaveRec->penalty_amount !== null)
                        ? (float) $leaveRec->penalty_amount
                        : $defaultSickRate;
                }
            }

            // Potongan Izin Tidak Masuk
            $permitPenalty = 0;
            if (!empty($settings['permit_enabled']) && $totalPermit > 0) {
                $defaultPermitRate = (float) ($settings['permit_amount'] ?? 25000);
                foreach ($permitDates as $pDate) {
                    $leaveRec = $leavesMap->get($emp->id . '_' . $pDate);
                    $permitPenalty += ($leaveRec && $leaveRec->penalty_amount !== null)
                        ? (float) $leaveRec->penalty_amount
                        : $defaultPermitRate;
                }
            }

            // Potongan Khusus Tim (Denda keterlambatan / tanpa clock-out Tim Khusus)
            $specialTeamPenalty = 0;
            $specialLatePenalty = 0;
            $specialMissingOutPenalty = 0;
            if ($empSpecialAtts->isNotEmpty()) {
                foreach ($empSpecialAtts->groupBy('special_team_id') as $teamId => $teamAtts) {
                    $team = $teamAtts->first()->team;
                    $sLates = $teamAtts->filter(fn($sa) => $sa->status === 'late' || (int) ($sa->late_minutes ?? 0) > 0)->count();
                    $sNoOuts = $teamAtts->filter(fn($sa) => self::isSpecialMissingClockOut($sa, $team, $now))->count();
                    $sLateFine = $sLates * (float) ($team?->late_deduction_amount ?? 10000);
                    $sNoOutFine = $sNoOuts * (float) ($team?->no_out_deduction_amount ?? 10000);
                    $specialLatePenalty += $sLateFine;
                    $specialMissingOutPenalty += $sNoOutFine;
                    $specialTeamPenalty += ($sLateFine + $sNoOutFine);
                }
            }

            if ($isEmployeeFlexible || !$autoDeductionEnabled) {
                $latePenalty = 0;
                $missingOutPenalty = 0;
                $earlyLeavePenalty = 0;
                $alphaPenalty = 0;
                $sickNoCertPenalty = 0;
                $permitPenalty = 0;
                $specialLatePenalty = 0;
                $specialMissingOutPenalty = 0;
                $specialTeamPenalty = 0;
            }

            $totalEstimatedPenalty = $latePenalty + $missingOutPenalty + $earlyLeavePenalty + $alphaPenalty + $sickNoCertPenalty + $permitPenalty + $specialTeamPenalty;
            $totalInfractionsCount = $totalLate + $totalMissingOut + $totalEarlyLeave + $totalAlpha + $totalSickNoCert + $totalPermit;

            // Skor Disiplin & Kehadiran Komprehensif (0 - 100)
            $scorePenaltyLate = ($totalLate * 0.25) + ($totalLateMinutes * 0.01);
            $scorePenaltyMissingOut = ($totalMissingOut * 0.5);
            $scorePenaltyEarly = ($totalEarlyLeave * 0.5);
            $scorePenaltySickNoCert = ($totalSickNoCert * 1.0);
            $scorePenaltyPermit = ($totalPermit * 1.0);
            $scorePenaltyAlpha = ($totalAlpha * 2.0);
            $rawDisciplineScore = max(0.0, round(
                $attendanceRate - $scorePenaltyLate - $scorePenaltyMissingOut - $scorePenaltyEarly - $scorePenaltySickNoCert - $scorePenaltyPermit - $scorePenaltyAlpha,
                1
            ));
            if (($totalEstimatedPenalty > 0 || $totalInfractionsCount > 0) && $rawDisciplineScore >= 100) {
                $rawDisciplineScore = 99.5;
            }

            // 10. Status Payroll Sync
            $syncedCount = $empAtts->where('is_synced_to_payroll', true)->count();
            $isAllSynced = $empAtts->isNotEmpty() 
                ? ($syncedCount >= $empAtts->count()) 
                : true;

            return [
                'employee_id' => $emp->id,
                'name' => $emp->name,
                'email' => $emp->email,
                'phone' => $emp->phone ?: '-',
                'photo' => $emp->photo,
                'iak_number' => $emp->iak_number,
                'position' => $emp->position,
                'area_id' => $emp->area_id,
                'area_name' => $emp->area?->name ?? ($emp->branch ?: 'Pusat'),
                'shift_name' => $emp->shift?->name ?? 'Reguler',
                'total_work_days' => $empWorkDays,
                'elapsed_work_days' => $empElapsedWorkDays,
                'total_present' => $totalPresent,
                'total_on_time' => $totalOnTime,
                'total_late' => $totalLate,
                'total_late_minutes' => $totalLateMinutes,
                'total_field_duty' => $totalFieldDuty,
                'total_missing_out' => $totalMissingOut,
                'total_early_leave' => $totalEarlyLeave,
                'total_alpha' => $totalAlpha,
                'total_sick_with_cert' => $totalSickWithCert,
                'total_sick_no_cert' => $totalSickNoCert,
                'total_permit' => $totalPermit,
                'total_infractions' => $totalInfractionsCount,
                'attendance_rate' => $attendanceRate,
                'discipline_rate' => $disciplineRate,
                'discipline_score' => $rawDisciplineScore,
                'penalties' => [
                    'late' => $latePenalty,
                    'missing_out' => $missingOutPenalty,
                    'early_leave' => $earlyLeavePenalty,
                    'alpha' => $alphaPenalty,
                    'sick_no_cert' => $sickNoCertPenalty,
                    'permit' => $permitPenalty,
                    'special_team' => $specialTeamPenalty,
                    'special_late' => $specialLatePenalty,
                    'special_missing_out' => $specialMissingOutPenalty,
                    'total_late_combined' => $latePenalty + $specialLatePenalty,
                    'total_missing_out_combined' => $missingOutPenalty + $specialMissingOutPenalty,
                    'total' => $totalEstimatedPenalty,
                ],
                'estimated_penalty' => $totalEstimatedPenalty,
                'is_all_synced' => $isAllSynced,
            ];
        })->values();
    }

    /**
     * Eksekusi sinkronisasi otomatis seluruh potongan absensi bulanan ke Penggajian (Payroll)
     */
    public static function syncMonthlyToPayroll(string $month, ?array $overrideSettings = null): array
    {
        $policy = self::resolveCompanyAttendancePolicy();
        $hasAttendanceModule = array_key_exists('has_attendance_module', $overrideSettings ?? [])
            ? (bool) $overrideSettings['has_attendance_module']
            : $policy['has_attendance_module'];
        $autoDeductionEnabled = array_key_exists('auto_deduction_enabled', $overrideSettings ?? [])
            ? (bool) $overrideSettings['auto_deduction_enabled']
            : $policy['auto_deduction_enabled'];

        $startTrackingPeriod = Setting::forActiveCompany('attendance_payroll_start_period', '2026-11');
        if ($month < $startTrackingPeriod || !$hasAttendanceModule || !$autoDeductionEnabled) {
            // Jika sebelum periode aktif, modul absensi nonaktif, atau potongan otomatis dimatikan:
            // bersihkan seluruh potongan penalti absensi otomatis yang masih pending (paid/approved tetap aman).
            $parsedDate = Carbon::parse($month . '-01');
            Deduction::where('status', 'pending')
                ->where(function($q) {
                    $q->where('reference_id', 'like', 'ATT_%')
                      ->orWhere('reference_id', 'like', 'SPECIAL_DED%');
                })
                ->where(function ($q) use ($parsedDate, $month) {
                    $q->where(function ($sub) use ($parsedDate) {
                        $sub->whereMonth('deduction_date', $parsedDate->month)
                            ->whereYear('deduction_date', $parsedDate->year);
                    })->orWhere('reference_id', 'like', "%_{$month}");
                })
                ->delete();

            $skipReason = !$hasAttendanceModule
                ? 'Modul absensi tidak aktif untuk perusahaan ini. Potongan otomatis dilewati.'
                : (!$autoDeductionEnabled
                    ? 'Potongan absensi otomatis dinonaktifkan di Pengaturan Sistem Gaji.'
                    : "Periode {$month} sebelum sistem presensi aktif ({$startTrackingPeriod}). Tidak ada potongan absensi.");

            return [
                'status' => 'skipped',
                'message' => $skipReason,
                'synced_deductions_count' => 0,
                'synced_deductions' => 0,
                'affected_employees_count' => 0,
                'affected_employees' => 0,
            ];
        }

        $periodDetails = self::getMonthPeriodDetails($month);
        $settings = array_merge(self::getAttendanceSettings(), $overrideSettings ?? [], [
            'has_attendance_module' => $hasAttendanceModule,
            'auto_deduction_enabled' => $autoDeductionEnabled,
        ]);
        $monthEnd = $periodDetails['end_datetime'];

        $attendances = Attendance::with(['employee', 'shift'])
            ->whereBetween('date', [$periodDetails['start_date'], $periodDetails['end_date']])
            ->get();

        $specialAtts = SpecialAttendance::with(['employee', 'team'])
            ->whereBetween('date', [$periodDetails['start_date'], $periodDetails['end_date']])
            ->get();

        $workSchedules = WorkSchedule::whereBetween('date', [$periodDetails['start_date'], $periodDetails['end_date']])
            ->get();

        $employees = Employee::with('area', 'shift')
            ->activeOnly()
            ->get();

        $recap = self::calculateMonthlyRecap($employees, $attendances, $periodDetails, $settings, $workSchedules, $specialAtts);

        $leavesByKey = collect();
        try {
            $leavesByKey = AttendanceLeave::whereBetween('date', [$periodDetails['start_date'], $periodDetails['end_date']])
                ->get()
                ->keyBy(function ($l) {
                    $d = is_string($l->date) ? substr($l->date, 0, 10) : $l->date->format('Y-m-d');
                    return $l->employee_id . '_' . $d;
                });
        } catch (\Throwable $e) {
            $leavesByKey = collect();
        }

        $syncedDeductionsCount = 0;
        $affectedEmployeesCount = 0;

        DB::transaction(function () use (
            $recap,
            $attendances,
            $specialAtts,
            $workSchedules,
            $leavesByKey,
            $settings,
            $policy,
            $periodDetails,
            $month,
            $monthEnd,
            &$syncedDeductionsCount,
            &$affectedEmployeesCount
        ) {
            $nowEvalSpecial = Carbon::now('Asia/Jakarta');
            $shiftsById = Shift::all()->keyBy('id');
            $parsedDate = Carbon::parse($month . '-01');

            foreach ($recap as $row) {
                $emp = Employee::find($row['employee_id']);
                if (!$emp || $emp->isExemptFromAttendanceAndPayroll()) continue;

                $user = null;
                if (!empty($emp->email)) {
                    $user = User::where('email', $emp->email)->first();
                }
                if (!$user && !empty($emp->phone)) {
                    $user = User::where('phone', $emp->phone)->first();
                }
                if (!$user && !empty($emp->name)) {
                    $user = User::where('name', $emp->name)->first();
                }
                if (!$user || $user->isExemptFromAttendanceAndPayroll()) continue;

                // Jangan ubah potongan jika gaji karyawan bulan ini sudah dicairkan (status: paid)
                $isPaidPayroll = Payroll::where('user_id', $user->id)
                    ->where('month', (int) $parsedDate->month)
                    ->where('year', (int) $parsedDate->year)
                    ->where('status', 'paid')
                    ->exists();
                if ($isPaidPayroll) {
                    continue;
                }

                $hasAnyPenalty = false;
                $activeRefIds = [];
                $empAtts = $attendances->where('employee_id', $emp->id);
                $empSchedules = $workSchedules ? $workSchedules->where('employee_id', $emp->id) : collect();

                if ($emp->attendance_required === false) {
                    // Karyawan mode bebas absen: lewati pembuatan penalti baru, lalu bagian #8 membersihkan pending lama jika ada.
                    $row['penalties'] = [
                        'late' => 0,
                        'missing_out' => 0,
                        'early_leave' => 0,
                        'alpha' => 0,
                        'sick_no_cert' => 0,
                        'permit' => 0,
                    ];
                    $empSpecialAtts = collect();
                }

                // 1. Potongan Terlambat (Per Tanggal & Per Kejadian)
                if ($row['penalties']['late'] > 0) {
                    $lateAtts = $empAtts->filter(function ($a) {
                        return $a->status === 'late' || (int) ($a->late_minutes ?? 0) > 0;
                    })->sortBy('date');

                    foreach ($lateAtts as $lAtt) {
                        $lDateStr = is_string($lAtt->date) ? substr($lAtt->date, 0, 10) : $lAtt->date->format('Y-m-d');
                        $dmy = Carbon::parse($lDateStr)->format('d/m/Y');
                        $mins = (int) ($lAtt->late_minutes ?? 0);

                        $itemFine = ($settings['late_mode'] === 'per_menit')
                            ? ($mins * $settings['late_per_minute_amount'])
                            : $settings['late_fixed_amount'];

                        if ($itemFine > 0) {
                            $refId = "ATT_LATE_{$emp->id}_{$lDateStr}";
                            $activeRefIds[] = $refId;
                            $lateDesc = "Potongan Terlambat Absensi (Tgl {$dmy}" . ($mins > 0 ? " - Telat {$mins} menit" : "") . ")";

                            Deduction::updateOrCreate(
                                [
                                    'user_id' => $user->id,
                                    'reference_id' => $refId,
                                ],
                                [
                                    'type' => 'auto',
                                    'description' => $lateDesc,
                                    'amount' => $itemFine,
                                    'deduction_date' => $lDateStr,
                                    'status' => 'pending',
                                ]
                            );
                            $syncedDeductionsCount++;
                            $hasAnyPenalty = true;
                        }
                    }
                }

                // 2. Potongan Lupa Pulang / Missing Out (Per Tanggal & Per Kejadian)
                if ($row['penalties']['missing_out'] > 0) {
                    $missingOutAtts = $empAtts->filter(function ($a) use ($nowEvalSpecial, $settings, $shiftsById) {
                        return self::isMissingClockOut($a, $nowEvalSpecial, $settings, $shiftsById, 'Asia/Jakarta');
                    })->sortBy('date');

                    foreach ($missingOutAtts as $mAtt) {
                        $mDateStr = is_string($mAtt->date) ? substr($mAtt->date, 0, 10) : $mAtt->date->format('Y-m-d');
                        $dmy = Carbon::parse($mDateStr)->format('d/m/Y');
                        $itemFine = (float) ($settings['missing_out_amount'] ?? 10000);

                        if ($itemFine > 0) {
                            $refId = "ATT_NO_OUT_{$emp->id}_{$mDateStr}";
                            $activeRefIds[] = $refId;
                            $missingDesc = "Potongan Lupa Absen Pulang (Tgl {$dmy})";

                            Deduction::updateOrCreate(
                                [
                                    'user_id' => $user->id,
                                    'reference_id' => $refId,
                                ],
                                [
                                    'type' => 'auto',
                                    'description' => $missingDesc,
                                    'amount' => $itemFine,
                                    'deduction_date' => $mDateStr,
                                    'status' => 'pending',
                                ]
                            );
                            $syncedDeductionsCount++;
                            $hasAnyPenalty = true;
                        }
                    }
                }

                // 3. Potongan Pulang Cepat / Early Leave (Per Tanggal & Per Kejadian)
                if ($row['penalties']['early_leave'] > 0) {
                    $earlyTolSync = self::resolveEarlyLeaveTolerance();
                    $earlyAtts = $empAtts->filter(function ($a) use ($earlyTolSync) {
                        if (in_array($a->attendance_type, ['dinas_luar', 'lembur'], true)) return false;
                        if ($a->status === 'early_leave') return true;
                        $earlyMins = (int) ($a->early_leave_minutes ?? 0);
                        if ($earlyMins > $earlyTolSync) return true;
                        return str_contains(strtolower($a->notes ?? ''), 'pulang lebih awal');
                    })->sortBy('date');

                    foreach ($earlyAtts as $eAtt) {
                        $eDateStr = is_string($eAtt->date) ? substr($eAtt->date, 0, 10) : $eAtt->date->format('Y-m-d');
                        $dmy = Carbon::parse($eDateStr)->format('d/m/Y');
                        $mins = (int) ($eAtt->early_leave_minutes ?? 0);
                        $itemFine = (float) ($settings['early_leave_amount'] ?? 10000);

                        if ($itemFine > 0) {
                            $refId = "ATT_EARLY_{$emp->id}_{$eDateStr}";
                            $activeRefIds[] = $refId;
                            $earlyDesc = "Potongan Pulang Cepat (Tgl {$dmy}" . ($mins > 0 ? " - Pulang awal {$mins} menit" : "") . ")";

                            Deduction::updateOrCreate(
                                [
                                    'user_id' => $user->id,
                                    'reference_id' => $refId,
                                ],
                                [
                                    'type' => 'auto',
                                    'description' => $earlyDesc,
                                    'amount' => $itemFine,
                                    'deduction_date' => $eDateStr,
                                    'status' => 'pending',
                                ]
                            );
                            $syncedDeductionsCount++;
                            $hasAnyPenalty = true;
                        }
                    }
                }

                // Kumpulkan tanggal nyata hadir (Reguler & Tim Khusus yang memiliki clock_in)
                $empSpecialAtts = $specialAtts->where('employee_id', $emp->id);
                $presentDatesMapSync = [];
                foreach ($empAtts as $a) {
                    if (!empty($a->clock_in)) {
                        $d = is_string($a->date) ? substr($a->date, 0, 10) : $a->date->format('Y-m-d');
                        $presentDatesMapSync[$d] = true;
                    }
                }
                foreach ($empSpecialAtts as $sa) {
                    if (!empty($sa->clock_in)) {
                        $d = is_string($sa->date) ? substr($sa->date, 0, 10) : $sa->date->format('Y-m-d');
                        $presentDatesMapSync[$d] = true;
                    }
                }
                $nowYmd = Carbon::today('Asia/Jakarta')->format('Y-m-d');

                // 4. Potongan Alpha / Mangkir (Per Tanggal & Per Kejadian — Mendukung Roster Maupun Jadwal Standar Senin-Sabtu)
                if ($row['penalties']['alpha'] > 0) {
                    $defaultAlphaRate = (float) ($settings['alpha_amount'] ?? 35000);
                    $hasCustomRoster = $empSchedules->where('status', 'work')->whereNotNull('shift_id')->isNotEmpty();
                    $alphaDatesToCharge = [];

                    if ($hasCustomRoster) {
                        $alphaSchedules = $empSchedules->filter(function ($s) use ($presentDatesMapSync, $nowYmd, $nowEvalSpecial, $shiftsById, $settings) {
                            $st = strtolower($s->status ?? '');
                            $nt = strtolower($s->notes ?? '');
                            $sDate = is_string($s->date) ? substr($s->date, 0, 10) : $s->date->format('Y-m-d');
                            if ($sDate > $nowYmd) return false;
                            if (!empty($presentDatesMapSync[$sDate])) return false;

                            $isAlphaStatus = $st === 'alpha' || str_contains($nt, '[alpha') || str_contains($nt, 'mangkir');
                            if ($isAlphaStatus) return true;

                            if ($s->status === 'work' && !empty($s->shift_id)) {
                                if ($sDate < $nowYmd) return true;
                                if ($sDate === $nowYmd) {
                                    $schedShift = $s->shift_id ? $shiftsById->get($s->shift_id) : null;
                                    $deadline = self::resolveCheckoutDeadlineForShift($sDate, $schedShift, $settings, 'Asia/Jakarta');
                                    return $nowEvalSpecial->greaterThan($deadline);
                                }
                            }
                            return false;
                        })->sortBy('date');

                        foreach ($alphaSchedules as $aSched) {
                            $aDateStr = is_string($aSched->date) ? substr($aSched->date, 0, 10) : $aSched->date->format('Y-m-d');
                            $alphaDatesToCharge[$aDateStr] = true;
                        }
                    } else {
                        // Jadwal standar Senin-Sabtu (tanpa roster work): cari hari kerja berjalan yang tidak dihadiri & bukan off/flexible/izin/sakit/cuti
                        $empSchedByDate = $empSchedules->keyBy(fn($s) => is_string($s->date) ? substr($s->date, 0, 10) : $s->date->format('Y-m-d'));
                        $cutoffYmd = $periodDetails['effective_cutoff_date'] ?? $nowYmd;
                        $cursor = Carbon::parse($periodDetails['start_date'], 'Asia/Jakarta')->startOfDay();
                        if (!empty($emp->join_date)) {
                            $joinStart = Carbon::parse($emp->join_date, 'Asia/Jakarta')->startOfDay();
                            if ($joinStart->gt($cursor)) {
                                $cursor = $joinStart;
                            }
                        }
                        $cutoffCarbon = Carbon::parse($cutoffYmd, 'Asia/Jakarta')->startOfDay();

                        if ($policy['work_schedule_mode'] === 'strict_shift') {
                            while ($cursor->lte($cutoffCarbon)) {
                                $cDateStr = $cursor->format('Y-m-d');
                                if (empty($presentDatesMapSync[$cDateStr])) {
                                    $schedForDay = $empSchedByDate->get($cDateStr);
                                    if ($schedForDay) {
                                        $st = strtolower($schedForDay->status ?? '');
                                        $nt = strtolower($schedForDay->notes ?? '');
                                        if ($st === 'alpha' || str_contains($nt, '[alpha') || str_contains($nt, 'mangkir')) {
                                            $alphaDatesToCharge[$cDateStr] = true;
                                        }
                                        // Jika status off/flexible/sick/sick_no_cert/permit/leave -> bukan alpha otomatis
                                    } elseif (!$cursor->isSunday()) {
                                        $alphaDatesToCharge[$cDateStr] = true;
                                    }
                                }
                                $cursor->addDay();
                            }
                        }

                        // Pastikan alpha manual pada hari ini juga tercakup
                        foreach ($empSchedules as $aSched) {
                            $sDate = is_string($aSched->date) ? substr($aSched->date, 0, 10) : $aSched->date->format('Y-m-d');
                            if ($sDate > $nowYmd || !empty($presentDatesMapSync[$sDate])) continue;
                            $st = strtolower($aSched->status ?? '');
                            $nt = strtolower($aSched->notes ?? '');
                            if ($st === 'alpha' || str_contains($nt, '[alpha') || str_contains($nt, 'mangkir')) {
                                $alphaDatesToCharge[$sDate] = true;
                            }
                        }
                    }

                    ksort($alphaDatesToCharge);

                    foreach (array_keys($alphaDatesToCharge) as $aDateStr) {
                        $dmy = Carbon::parse($aDateStr, 'Asia/Jakarta')->format('d/m/Y');
                        $leaveRec = $leavesByKey->get($emp->id . '_' . $aDateStr);
                        $itemAlphaRate = ($leaveRec && $leaveRec->penalty_amount !== null)
                            ? (float) $leaveRec->penalty_amount
                            : $defaultAlphaRate;

                        if ($itemAlphaRate > 0) {
                            $refId = "ATT_ALPHA_{$emp->id}_{$aDateStr}";
                            $activeRefIds[] = $refId;
                            $alphaDesc = "Potongan Alpha / Mangkir Kerja (Tgl {$dmy})";

                            Deduction::updateOrCreate(
                                [
                                    'user_id' => $user->id,
                                    'reference_id' => $refId,
                                ],
                                [
                                    'type' => 'auto',
                                    'description' => $alphaDesc,
                                    'amount' => $itemAlphaRate,
                                    'deduction_date' => $aDateStr,
                                    'status' => 'pending',
                                ]
                            );
                            $syncedDeductionsCount++;
                            $hasAnyPenalty = true;
                        }
                    }
                }

                // 5. Potongan Sakit Tanpa Surat Dokter (Per Tanggal & Per Kejadian)
                if (($row['penalties']['sick_no_cert'] ?? 0) > 0) {
                    $sickSchedules = $empSchedules->filter(function ($s) use ($presentDatesMapSync, $nowYmd) {
                        $sDate = is_string($s->date) ? substr($s->date, 0, 10) : $s->date->format('Y-m-d');
                        if ($sDate > $nowYmd || !empty($presentDatesMapSync[$sDate])) return false;

                        $st = strtolower($s->status ?? '');
                        $nt = strtolower($s->notes ?? '');
                        $isSick = ($st === 'sick') || ($st === 'sick_no_cert') || str_starts_with($nt, '[sakit');
                        return $isSick && (str_contains($nt, 'tanpa surat') || str_contains($nt, 'tanpa dokter') || $st === 'sick_no_cert');
                    })->sortBy('date');

                    $defaultSickRate = (float) ($settings['sick_no_cert_amount'] ?? 20000);

                    foreach ($sickSchedules as $sSched) {
                        $sDateStr = is_string($sSched->date) ? substr($sSched->date, 0, 10) : $sSched->date->format('Y-m-d');
                        $dmy = Carbon::parse($sDateStr, 'Asia/Jakarta')->format('d/m/Y');
                        $leaveRec = $leavesByKey->get($emp->id . '_' . $sDateStr);
                        $itemSickRate = ($leaveRec && $leaveRec->penalty_amount !== null)
                            ? (float) $leaveRec->penalty_amount
                            : $defaultSickRate;
                        
                        $note = trim($sSched->notes ?? '');
                        $cleanReason = trim(preg_replace('/^\[.*?\]\s*/', '', $note));
                        if ($cleanReason === '' && $leaveRec) {
                            $cleanReason = (string) ($leaveRec->reason ?? '');
                        }

                        if ($itemSickRate > 0) {
                            $refId = "ATT_SICK_NO_CERT_{$emp->id}_{$sDateStr}";
                            $activeRefIds[] = $refId;
                            $sickDesc = "Potongan Sakit Tanpa Surat Dokter (Tgl {$dmy}" . ($cleanReason !== '' ? " - Catatan: {$cleanReason}" : "") . ")";

                            Deduction::updateOrCreate(
                                [
                                    'user_id' => $user->id,
                                    'reference_id' => $refId,
                                ],
                                [
                                    'type' => 'auto',
                                    'description' => $sickDesc,
                                    'amount' => $itemSickRate,
                                    'deduction_date' => $sDateStr,
                                    'status' => 'pending',
                                ]
                            );
                            $syncedDeductionsCount++;
                            $hasAnyPenalty = true;
                        }
                    }
                }

                // 6. Potongan Izin Tidak Masuk (Per Tanggal & Per Kejadian — Cuti Resmi 'leave' TIDAK dikenai denda)
                if (($row['penalties']['permit'] ?? 0) > 0) {
                    $permitSchedules = $empSchedules->filter(function ($s) use ($presentDatesMapSync, $nowYmd) {
                        $sDate = is_string($s->date) ? substr($s->date, 0, 10) : $s->date->format('Y-m-d');
                        if ($sDate > $nowYmd || !empty($presentDatesMapSync[$sDate])) return false;

                        $st = strtolower($s->status ?? '');
                        $nt = strtolower($s->notes ?? '');
                        if ($st === 'leave') {
                            return false;
                        }
                        return ($st === 'permit') || str_starts_with($nt, '[izin') || str_contains($nt, 'izin tidak masuk');
                    })->sortBy('date');

                    $defaultPermitRate = (float) ($settings['permit_amount'] ?? 25000);

                    foreach ($permitSchedules as $pSched) {
                        $pDateStr = is_string($pSched->date) ? substr($pSched->date, 0, 10) : $pSched->date->format('Y-m-d');
                        $dmy = Carbon::parse($pDateStr, 'Asia/Jakarta')->format('d/m/Y');
                        $leaveRec = $leavesByKey->get($emp->id . '_' . $pDateStr);
                        $itemPermitRate = ($leaveRec && $leaveRec->penalty_amount !== null)
                            ? (float) $leaveRec->penalty_amount
                            : $defaultPermitRate;

                        $note = trim($pSched->notes ?? '');
                        $cleanReason = trim(preg_replace('/^\[.*?\]\s*/', '', $note));
                        if ($cleanReason === '' && $leaveRec) {
                            $cleanReason = (string) ($leaveRec->reason ?? '');
                        }

                        if ($itemPermitRate > 0) {
                            $refId = "ATT_PERMIT_{$emp->id}_{$pDateStr}";
                            $activeRefIds[] = $refId;
                            $permitDesc = "Potongan Izin Tidak Masuk (Tgl {$dmy}" . ($cleanReason !== '' ? " - Alasan: {$cleanReason}" : "") . ")";

                            Deduction::updateOrCreate(
                                [
                                    'user_id' => $user->id,
                                    'reference_id' => $refId,
                                ],
                                [
                                    'type' => 'auto',
                                    'description' => $permitDesc,
                                    'amount' => $itemPermitRate,
                                    'deduction_date' => $pDateStr,
                                    'status' => 'pending',
                                ]
                            );
                            $syncedDeductionsCount++;
                            $hasAnyPenalty = true;
                        }
                    }
                }

                // 7. Potongan Absensi Tim Khusus (Per Tanggal & Per Kejadian)
                if (($emp->attendance_required ?? true) && $empSpecialAtts->isNotEmpty()) {
                    foreach ($empSpecialAtts as $sAtt) {
                        $team = $sAtt->team;
                        $sDateStr = is_string($sAtt->date) ? substr($sAtt->date, 0, 10) : $sAtt->date->format('Y-m-d');
                        $dmy = Carbon::parse($sDateStr, 'Asia/Jakarta')->format('d/m/Y');
                        $teamName = $team?->name ?? 'Tim Khusus';

                        if ($sAtt->status === 'late' || (int) ($sAtt->late_minutes ?? 0) > 0) {
                            $lateFine = (float) ($team?->late_deduction_amount ?? 10000);
                            if ($lateFine > 0) {
                                $refId = "SPECIAL_DED_LATE_{$sAtt->special_team_id}_{$emp->id}_{$sDateStr}";
                                $activeRefIds[] = $refId;
                                $desc = "Potongan Absen {$teamName} (Tgl {$dmy} - Terlambat)";

                                Deduction::updateOrCreate(
                                    [
                                        'user_id' => $user->id,
                                        'reference_id' => $refId,
                                    ],
                                    [
                                        'type' => 'auto',
                                        'description' => $desc,
                                        'amount' => $lateFine,
                                        'deduction_date' => $sDateStr,
                                        'status' => 'pending',
                                    ]
                                );
                                $syncedDeductionsCount++;
                                $hasAnyPenalty = true;
                            }
                        }

                        if (AttendanceCalculatorService::isSpecialMissingClockOut($sAtt, $team, $nowEvalSpecial)) {
                            $noOutFine = (float) ($team?->no_out_deduction_amount ?? 10000);
                            if ($noOutFine > 0) {
                                $refId = "SPECIAL_DED_NO_OUT_{$sAtt->special_team_id}_{$emp->id}_{$sDateStr}";
                                $activeRefIds[] = $refId;
                                $desc = "Potongan Absen {$teamName} (Tgl {$dmy} - Tanpa Absen Pulang)";

                                Deduction::updateOrCreate(
                                    [
                                        'user_id' => $user->id,
                                        'reference_id' => $refId,
                                    ],
                                    [
                                        'type' => 'auto',
                                        'description' => $desc,
                                        'amount' => $noOutFine,
                                        'deduction_date' => $sDateStr,
                                        'status' => 'pending',
                                    ]
                                );
                                $syncedDeductionsCount++;
                                $hasAnyPenalty = true;
                            }
                        }
                    }
                }

                // 8. Bersihkan potongan pending lama yang tidak aktif lagi atau potongan bundle bulanan lama
                $staleDeductions = Deduction::where('user_id', $user->id)
                    ->where('status', 'pending')
                    ->where(function($q) use ($emp, $month, $parsedDate) {
                        $q->where(function($sub) use ($emp) {
                            $sub->where('reference_id', 'like', "ATT_%_{$emp->id}_%")
                                ->orWhere('reference_id', 'like', "SPECIAL_DED%_{$emp->id}_%")
                                ->orWhere('reference_id', 'like', "SPECIAL_DEDUCT%_{$emp->id}_%");
                        })->where(function($sub) use ($parsedDate, $month) {
                            $sub->whereMonth('deduction_date', $parsedDate->month)
                                ->whereYear('deduction_date', $parsedDate->year)
                                ->orWhere('reference_id', 'like', "%_{$month}"); // membersihkan ID bundle bulanan lama
                        });
                    })
                    ->whereNotIn('reference_id', $activeRefIds)
                    ->get();

                foreach ($staleDeductions as $stale) {
                    $stale->delete();
                }

                if ($hasAnyPenalty) {
                    $affectedEmployeesCount++;
                }
            }

            // Tandai seluruh absensi dalam periode sebagai tersinkron
            Attendance::whereBetween('date', [$periodDetails['start_date'], $periodDetails['end_date']])
                ->update(['is_synced_to_payroll' => true]);

            SpecialAttendance::whereBetween('date', [$periodDetails['start_date'], $periodDetails['end_date']])
                ->update(['is_synced_to_payroll' => true]);
        });

        return [
            'success' => true,
            'period' => $periodDetails['period_label'],
            'month' => $month,
            'synced_deductions_count' => $syncedDeductionsCount,
            'affected_employees_count' => $affectedEmployeesCount,
        ];
    }
}

