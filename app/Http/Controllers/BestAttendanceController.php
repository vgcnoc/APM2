<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\FieldDuty;
use App\Models\Shift;
use App\Models\SpecialAttendance;
use App\Models\WorkSchedule;
use App\Services\AttendanceCalculatorService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BestAttendanceController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        if (!$user || (!AttendanceCalculatorService::isAttendanceAdmin($user) && !$user->can('attendance_tab_best'))) {
            abort(403, 'Anda tidak memiliki hak akses ke halaman Papan Peringkat Absensi Terbaik.');
        }

        $tz = 'Asia/Jakarta';
        $now = Carbon::now($tz);

        $month = max(1, min(12, (int) $request->input('month', $now->month)));
        $year = max(2020, min(2100, (int) $request->input('year', $now->year)));
        $department = (string) $request->input('department', 'all');
        $scope = (string) $request->input('scope', 'global');
        if (!in_array($scope, ['global', 'branch', 'maintenance'], true)) {
            $scope = 'global';
        }
        $selectedAreaId = ($scope === 'branch' && $request->filled('area_id'))
            ? (int) $request->input('area_id')
            : null;

        // Kalkulasi kanonik via AttendanceCalculatorService (100% identik dengan Payroll Sync & Cron)
        $result = AttendanceCalculatorService::calculateBestAttendanceRankings(
            $year,
            $month,
            $scope,
            $selectedAreaId,
            $department
        );

        // Daftar posisi unik untuk filter departemen (hanya karyawan aktif, kecualikan tim serbu & tim khusus)
        $positions = Employee::activeOnly()->whereNotNull('position')
            ->where('position', '!=', '')
            ->where('position', 'NOT LIKE', '%serbu%')
            ->where('position', 'NOT LIKE', '%khusus%')
            ->distinct()
            ->orderBy('position')
            ->pluck('position')
            ->values();

        return Inertia::render('Attendances/Best', [
            'filters' => [
                'month' => $month,
                'year' => $year,
                'department' => $department,
                'scope' => $scope,
                'area_id' => $selectedAreaId,
                'is_month_completed' => $result['is_month_completed'],
                'is_current_month' => $result['is_current_month'],
            ],
            'kpi' => $result['kpi'],
            'podium' => $result['podium'],
            'branchPodiums' => $result['branch_podiums'] ?? [],
            'leaderboard' => $result['leaderboard'],
            'areas' => $result['areas'],
            'positions' => $positions,
            'rewardsConfig' => $result['rewardsConfig'],
        ]);
    }

    /**
     * Detail riwayat presensi harian karyawan untuk popup modal interaktif
     */
    public function employeeDetail(Request $request, $employeeId)
    {
        $user = auth()->user();
        if (!$user || (!AttendanceCalculatorService::isAttendanceAdmin($user) && !$user->can('attendance_tab_best'))) {
            abort(403, 'Anda tidak memiliki hak akses ke detail presensi karyawan.');
        }

        $tz = 'Asia/Jakarta';
        $now = Carbon::now($tz);
        $todayStr = Carbon::today($tz)->format('Y-m-d');

        $month = max(1, min(12, (int) $request->input('month', $now->month)));
        $year = max(2020, min(2100, (int) $request->input('year', $now->year)));

        $startDate = Carbon::createFromDate($year, $month, 1, $tz)->startOfMonth();
        $endDate = Carbon::createFromDate($year, $month, 1, $tz)->endOfMonth();
        $isCurrentMonth = ($year === $now->year && $month === $now->month);
        $asOfDate = $isCurrentMonth ? $now->copy()->endOfDay() : $endDate->copy()->endOfDay();

        $employee = Employee::with(['area', 'shift'])->findOrFail($employeeId);
        $activeCompany = \App\Models\Company::resolveActiveCompany();
        if ($activeCompany && !$activeCompany->is_holding && (int) $employee->company_id !== (int) $activeCompany->id) {
            abort(403, 'Karyawan tidak terdaftar pada perusahaan Anda.');
        }
        $shiftsById = Shift::all()->keyBy('id');
        $attSettings = AttendanceCalculatorService::getAttendanceSettings();

        $schedules = WorkSchedule::with('shift')
            ->where('employee_id', $employeeId)
            ->whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
            ->orderBy('date', 'desc')
            ->get();

        $attendances = Attendance::with('shift')
            ->where('employee_id', $employeeId)
            ->whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
            ->orderBy('date', 'desc')
            ->get();

        $specialAttendances = SpecialAttendance::with('team')
            ->where('employee_id', $employeeId)
            ->whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
            ->orderBy('date', 'desc')
            ->get();

        $duties = FieldDuty::where('employee_id', $employeeId)
            ->whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
            ->orderBy('date', 'desc')
            ->get();

        $presentDates = [];
        $regularAttendanceDates = [];

        // Hanya tampilkan catatan kehadiran yang memiliki jam masuk (hindari duplikat baris status='excused' tanpa clock_in yang sudah diwakili oleh baris Izin/Sakit)
        $formattedAttendances = $attendances
            ->filter(fn($att) => !empty($att->clock_in))
            ->values()
            ->map(function ($att) use ($employee, $schedules, $shiftsById, $attSettings, $now, $tz, &$presentDates, &$regularAttendanceDates) {
                $dStr = $att->date ? Carbon::parse($att->date, $tz)->format('Y-m-d') : '';
                if ($dStr) {
                    $presentDates[$dStr] = true;
                    $regularAttendanceDates[$dStr] = true;
                }
                $resolvedShift = AttendanceCalculatorService::resolveEmployeeShiftForDate($employee, $dStr, $att->shift, $schedules, $shiftsById);
                $punc = AttendanceCalculatorService::evaluateAttendancePunctuality($att, $resolvedShift, $attSettings, $tz);
                $isMissingOut = AttendanceCalculatorService::isMissingClockOut($att, $now, $attSettings, $shiftsById, $tz, $resolvedShift);

                $punctualityLabel = 'Tepat Waktu';
                if (!empty($punc['is_dinas_luar'])) {
                    $punctualityLabel = $att->attendance_type === 'lembur' ? 'Lembur' : 'Tugas / Dinas Luar';
                } elseif (!empty($punc['is_dispensated'])) {
                    $punctualityLabel = 'Dispensasi (Tepat Waktu)';
                } elseif ($punc['is_late']) {
                    $punctualityLabel = "Terlambat {$punc['late_minutes']} menit";
                } elseif ($punc['relative_early_minutes'] > 0) {
                    $punctualityLabel = "{$punc['relative_early_minutes']} menit lebih awal";
                }

                return [
                    'id' => $att->id,
                    'record_type' => 'attendance',
                    'date' => $dStr,
                    'formatted_date' => $att->formatted_date ?: ($att->date ? Carbon::parse($att->date, $tz)->translatedFormat('l, d F Y') : '-'),
                    'clock_in' => $att->clock_in,
                    'clock_out' => $att->clock_out,
                    'formatted_clock_in' => $punc['clock_in_formatted'],
                    'formatted_clock_out' => $punc['clock_out_formatted'],
                    'status' => $att->status,
                    'attendance_type' => $att->attendance_type ?? 'regular',
                    'notes' => $att->notes,
                    'is_late' => $punc['is_late'],
                    'late_minutes' => $punc['late_minutes'],
                    'is_early_leave' => $punc['is_early_leave'],
                    'early_leave_minutes' => $punc['early_leave_minutes'],
                    'is_missing_out' => $isMissingOut,
                    'is_dinas_luar' => !empty($punc['is_dinas_luar']),
                    'is_dispensated' => !empty($punc['is_dispensated']),
                    'relative_early_minutes' => $punc['relative_early_minutes'],
                    'punctuality_label' => $punctualityLabel,
                    'shift' => $resolvedShift ? [
                        'name' => $resolvedShift->name,
                        'start_time' => substr($resolvedShift->start_time, 0, 5),
                        'end_time' => substr($resolvedShift->end_time, 0, 5),
                        'formatted_time' => $resolvedShift->formatted_time,
                    ] : null,
                ];
            });

        // Sertakan Tugas Luar (FieldDuty) yang selesai (status=completed & memiliki check_in_time) agar 100% sinkron dengan mesin skor
        $formattedDuties = collect();
        foreach ($duties as $fd) {
            if ($fd->status !== 'completed' || empty($fd->check_in_time)) {
                continue;
            }
            $dutyDateVal = $fd->date ?? $fd->duty_date ?? null;
            $dStr = $dutyDateVal ? Carbon::parse($dutyDateVal, $tz)->format('Y-m-d') : '';
            if (!$dStr) {
                continue;
            }
            $presentDates[$dStr] = true;

            // Jika tanggal ini belum memiliki baris absensi reguler, tampilkan sebagai entri Tugas Luar di riwayat
            if (empty($regularAttendanceDates[$dStr])) {
                $inFormatted = Carbon::parse($fd->check_in_time, $tz)->format('H:i') . ' WIB';
                $outFormatted = !empty($fd->check_out_time)
                    ? Carbon::parse($fd->check_out_time, $tz)->format('H:i') . ' WIB'
                    : '-';
                $dutyNotes = trim(implode(' — ', array_filter([
                    $fd->destination_location ?? null,
                    $fd->purpose ?? null,
                    $fd->notes ?? null,
                ])));

                $formattedDuties->push([
                    'id' => 'duty_' . $fd->id,
                    'record_type' => 'field_duty',
                    'date' => $dStr,
                    'formatted_date' => Carbon::parse($dStr, $tz)->translatedFormat('l, d F Y'),
                    'clock_in' => $fd->check_in_time,
                    'clock_out' => $fd->check_out_time,
                    'formatted_clock_in' => $inFormatted,
                    'formatted_clock_out' => $outFormatted,
                    'status' => 'present',
                    'attendance_type' => 'dinas_luar',
                    'notes' => $dutyNotes ?: 'Tugas / Dinas Luar',
                    'is_late' => false,
                    'late_minutes' => 0,
                    'is_early_leave' => false,
                    'early_leave_minutes' => 0,
                    'is_missing_out' => false,
                    'is_dinas_luar' => true,
                    'is_dispensated' => false,
                    'relative_early_minutes' => 0,
                    'punctuality_label' => 'Tugas / Dinas Luar',
                    'shift' => null,
                ]);
            }
        }

        $formattedSpecial = $specialAttendances->map(function ($att) use ($now, $tz, &$presentDates) {
            $dStr = $att->date ? Carbon::parse($att->date, $tz)->format('Y-m-d') : '';
            if (!empty($att->clock_in) && $dStr) {
                $presentDates[$dStr] = true;
            }
            $team = $att->team;
            $lateMinutes = (int) ($att->late_minutes ?? 0);
            $isLate = $att->status === 'late' || $lateMinutes > 0;
            $isMissingOut = AttendanceCalculatorService::isSpecialMissingClockOut($att, $team, $now);
            $punctualityLabel = $isLate ? "Terlambat {$lateMinutes} menit" : 'Tepat Waktu';

            return [
                'id' => 'special_' . $att->id,
                'record_type' => 'special',
                'date' => $dStr,
                'formatted_date' => Carbon::parse($att->date, $tz)->translatedFormat('l, d F Y'),
                'clock_in' => $att->clock_in,
                'clock_out' => $att->clock_out,
                'formatted_clock_in' => $att->clock_in ? substr($att->clock_in, 0, 5) . ' WIB' : '-',
                'formatted_clock_out' => $att->clock_out ? substr($att->clock_out, 0, 5) . ' WIB' : '-',
                'status' => $att->status,
                'attendance_type' => 'special',
                'notes' => $att->notes ?? null,
                'is_late' => $isLate,
                'late_minutes' => $lateMinutes,
                'is_early_leave' => false,
                'early_leave_minutes' => 0,
                'is_missing_out' => $isMissingOut,
                'is_dinas_luar' => false,
                'is_dispensated' => false,
                'relative_early_minutes' => 0,
                'punctuality_label' => $punctualityLabel,
                'shift' => $team ? [
                    'name' => $team->name,
                    'start_time' => substr($team->start_time, 0, 5),
                    'end_time' => substr($team->end_time, 0, 5),
                    'formatted_time' => substr($team->start_time, 0, 5) . ' - ' . substr($team->end_time, 0, 5),
                ] : null,
            ];
        });

        // Tambahkan ringkasan hari non-hadir (Alpha, Izin, Sakit, Cuti) agar detail modal transparan 100%
        $targetInfo = AttendanceCalculatorService::calculateEmployeeTargetDays(
            $employee,
            $startDate,
            $endDate,
            $asOfDate,
            $schedules,
            $presentDates,
            $shiftsById,
            $now
        );

        $schedulesMap = $schedules->keyBy(fn($s) => is_string($s->date) ? substr($s->date, 0, 10) : $s->date->format('Y-m-d'));
        $absenceRows = collect();
        $handledAbsenceDates = [];

        // 1. Tanggal jadwal kerja yang terlewat (Alpha)
        foreach ($targetInfo['due_work_dates'] ?? [] as $dStr) {
            if (!empty($presentDates[$dStr])) continue;
            $handledAbsenceDates[$dStr] = true;
            $sched = $schedulesMap->get($dStr);
            $resolvedShift = $sched && $sched->shift_id ? ($sched->shift ?: $shiftsById->get($sched->shift_id)) : null;

            $absenceRows->push([
                'id' => 'alpha_' . $dStr,
                'record_type' => 'absence',
                'date' => $dStr,
                'formatted_date' => Carbon::parse($dStr, $tz)->translatedFormat('l, d F Y'),
                'clock_in' => null,
                'clock_out' => null,
                'formatted_clock_in' => '-',
                'formatted_clock_out' => '-',
                'status' => 'alpha',
                'attendance_type' => 'absence',
                'notes' => 'Tidak hadir pada jadwal kerja wajib',
                'is_late' => false,
                'late_minutes' => 0,
                'is_early_leave' => false,
                'early_leave_minutes' => 0,
                'is_missing_out' => false,
                'is_dinas_luar' => false,
                'is_dispensated' => false,
                'relative_early_minutes' => 0,
                'punctuality_label' => 'Alpha / Mangkir (-5.0 poin)',
                'shift' => $resolvedShift ? [
                    'name' => $resolvedShift->name,
                    'start_time' => substr($resolvedShift->start_time, 0, 5),
                    'end_time' => substr($resolvedShift->end_time, 0, 5),
                    'formatted_time' => $resolvedShift->formatted_time,
                ] : null,
            ]);
        }

        // 2. Jadwal khusus Izin / Sakit / Cuti / Alpha Manual
        foreach ($schedules as $s) {
            $dStr = is_string($s->date) ? substr($s->date, 0, 10) : $s->date->format('Y-m-d');
            if ($dStr > $asOfDate->format('Y-m-d') || !empty($presentDates[$dStr]) || !empty($handledAbsenceDates[$dStr])) {
                continue;
            }
            $st = strtolower((string) ($s->status ?? ''));
            $notesLower = strtolower((string) ($s->notes ?? ''));

            $absenceStatus = null;
            $absenceLabel = null;
            if ($st === 'alpha' || str_contains($notesLower, '[alpha') || str_contains($notesLower, 'mangkir')) {
                if ($dStr <= $todayStr) {
                    $absenceStatus = 'alpha';
                    $absenceLabel = 'Alpha / Mangkir (-5.0 poin)';
                }
            } elseif ($st === 'permit' || str_contains($notesLower, '[izin')) {
                $absenceStatus = 'permit';
                $absenceLabel = 'Izin Tidak Masuk (-2.5 poin)';
            } elseif ($st === 'sick_no_cert' || ($st === 'sick' && str_contains($notesLower, 'tanpa surat'))) {
                $absenceStatus = 'sick_no_cert';
                $absenceLabel = 'Sakit Tanpa Surat Dokter (-2.5 poin)';
            } elseif ($st === 'sick') {
                $absenceStatus = 'sick';
                $absenceLabel = 'Sakit dgn Surat Dokter (0 penalti)';
            } elseif ($st === 'leave') {
                $absenceStatus = 'leave';
                $absenceLabel = 'Cuti Resmi (0 penalti)';
            }

            if ($absenceStatus) {
                $handledAbsenceDates[$dStr] = true;
                $absenceRows->push([
                    'id' => 'sched_' . $s->id,
                    'record_type' => 'absence',
                    'date' => $dStr,
                    'formatted_date' => Carbon::parse($dStr, $tz)->translatedFormat('l, d F Y'),
                    'clock_in' => null,
                    'clock_out' => null,
                    'formatted_clock_in' => '-',
                    'formatted_clock_out' => '-',
                    'status' => $absenceStatus,
                    'attendance_type' => 'absence',
                    'notes' => $s->notes,
                    'is_late' => false,
                    'late_minutes' => 0,
                    'is_early_leave' => false,
                    'early_leave_minutes' => 0,
                    'is_missing_out' => false,
                    'is_dinas_luar' => false,
                    'is_dispensated' => false,
                    'relative_early_minutes' => 0,
                    'punctuality_label' => $absenceLabel,
                    'shift' => null,
                ]);
            }
        }

        $combinedHistory = $formattedAttendances
            ->concat($formattedDuties)
            ->concat($formattedSpecial)
            ->concat($absenceRows)
            ->sortByDesc('date')
            ->values();

        return response()->json([
            'employee' => $employee,
            'attendances' => $combinedHistory,
            'schedules' => $schedules,
            'duties' => $duties,
        ]);
    }

    /**
     * Sinkronkan reward juara ke modul Payroll (Incentives) secara kanonik di server
     */
    public function syncPayroll(Request $request)
    {
        $user = auth()->user();
        if (!$user || (!AttendanceCalculatorService::isAttendanceAdmin($user) && !$user->can('attendance_best_btn_sync'))) {
            abort(403, 'Anda tidak memiliki hak akses untuk menyinkronkan reward juara ke payroll.');
        }

        $tz = 'Asia/Jakarta';
        $now = Carbon::now($tz);

        $month = max(1, min(12, (int) $request->input('month', $now->month)));
        $year = max(2020, min(2100, (int) $request->input('year', $now->year)));
        $scope = (string) $request->input('scope', 'global');
        if (!in_array($scope, ['global', 'branch', 'maintenance'], true)) {
            $scope = 'global';
        }
        $areaId = ($scope === 'branch' && $request->filled('area_id'))
            ? (int) $request->input('area_id')
            : null;

        $monthStr = sprintf('%04d-%02d', $year, $month);

        $res = AttendanceCalculatorService::syncBestAttendanceRewardsToPayroll($monthStr, $scope, $areaId);

        if (empty($res['success'])) {
            return redirect()->back()->with('error', $res['message'] ?? 'Gagal menyinkronkan reward ke payroll.');
        }

        if ((int) ($res['synced_count'] ?? 0) === 0 && (int) ($res['skipped_paid'] ?? 0) === 0) {
            return redirect()->back()->with('error', 'Tidak ada reward aktif yang dapat disinkronkan untuk kategori & periode ini (pastikan kategori reward aktif di pengaturan dan terdapat pemenang valid).');
        }

        return redirect()->back()->with('success', $res['message']);
    }
}
