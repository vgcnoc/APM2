<?php

namespace App\Console\Commands;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Setting;
use App\Services\AttendanceCalculatorService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class AutoEvaluateAttendance extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'attendance:auto-evaluate {--month= : Bulan yang dievaluasi (format: YYYY-MM)} {--sync-payroll : Otomatis sinkronkan potongan ke penggajian}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Evaluasi cerdas presensi harian, auto-lock checkout, dan kalkulasi rekapitulasi awal s/d akhir bulan';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        if (Setting::get('attendance_cron_enabled', '1') !== '1') {
            $this->info('Auto-evaluasi absensi dinonaktifkan di pengaturan.');
            return Command::SUCCESS;
        }

        $today = Carbon::today('Asia/Jakarta');
        $month = $this->option('month') ?: $today->format('Y-m');
        $periodDetails = AttendanceCalculatorService::getMonthPeriodDetails($month);

        $this->info("Menjalankan Evaluasi Presensi Cerdas Periode: {$periodDetails['period_label']} ({$month})...");

        // 1. Auto-evaluate absensi yang belum clock-out setelah batas waktu masing-masing shift (7 hari terakhir agar cron tertunda tetap tertangani)
        $now = Carbon::now('Asia/Jakarta');
        $lookbackStart = $today->copy()->subDays(7);
        $attSettings = AttendanceCalculatorService::getAttendanceSettings();

        $missingOutCount = 0;
        $unclosedAttendances = Attendance::with('shift')
            ->whereBetween('date', [$lookbackStart->format('Y-m-d'), $today->format('Y-m-d')])
            ->whereNotNull('clock_in')
            ->whereNull('clock_out')
            ->get();

        foreach ($unclosedAttendances as $att) {
            $deadlineCarbon = AttendanceCalculatorService::resolveCheckoutDeadline($att, $attSettings, null, 'Asia/Jakarta');
            if ($now->greaterThan($deadlineCarbon)) {
                $existingNotes = (string) ($att->notes ?? '');
                if (!str_contains(strtolower($existingNotes), 'auto-closed')) {
                    $deadlineLabel = $deadlineCarbon->format('H:i');
                    $autoNote = "Auto-Closed oleh Sistem (Melewati batas checkout {$deadlineLabel} WIB)";
                    $att->notes = trim($existingNotes) !== '' ? "{$existingNotes} | {$autoNote}" : $autoNote;
                    $att->save();
                }
                $missingOutCount++;
            }
        }
        $this->info("Evaluasi Clock-Out (Berbasis Shift): {$missingOutCount} sesi melewati batas absen pulang.");

        // 2. Kalkulasi Rekapitulasi Periode Awal s/d Akhir Bulan
        $employees = Employee::excludeTokoAndDemo()->where(function ($q) {
            $q->where('status', 'active')->orWhereNull('status');
        })->get();

        $attendances = Attendance::with('shift')->whereBetween('date', [$periodDetails['start_date'], $periodDetails['end_date']])->get();
        $workSchedules = \App\Models\WorkSchedule::whereBetween('date', [$periodDetails['start_date'], $periodDetails['end_date']])->get();
        $specialAtts = \App\Models\SpecialAttendance::with(['employee', 'team'])->whereBetween('date', [$periodDetails['start_date'], $periodDetails['end_date']])->get();
        $recap = AttendanceCalculatorService::calculateMonthlyRecap($employees, $attendances, $periodDetails, $attSettings, $workSchedules, $specialAtts);

        $totalPresent = $recap->sum('total_present');
        $totalLate = $recap->sum('total_late');
        $totalAlpha = $recap->sum('total_alpha');
        $totalPenalty = $recap->sum('estimated_penalty');

        $this->table(
            ['Metrik Presensi', 'Nilai'],
            [
                ['Periode Perhitungan', $periodDetails['period_label']],
                ['Total Hari Kalender', $periodDetails['total_calendar_days'] . ' Hari'],
                ['Total Hari Kerja Sebulan', $periodDetails['total_work_days'] . ' Hari'],
                ['Hari Kerja Berjalan', $periodDetails['elapsed_work_days'] . ' Hari'],
                ['Total Karyawan Aktif', $employees->count() . ' Orang'],
                ['Total Hadir', $totalPresent . ' Kali'],
                ['Total Keterlambatan', $totalLate . ' Kali'],
                ['Total Alpha (Otomatis)', $totalAlpha . ' Hari'],
                ['Estimasi Total Penalti / Potongan', 'Rp ' . number_format($totalPenalty, 0, ',', '.')],
            ]
        );

        // 3. Opsional: Sinkronkan ke Payroll
        if ($this->option('sync-payroll')) {
            $this->info("Menyinkronkan data potongan ke modul Penggajian (Payroll)...");
            $syncRes = AttendanceCalculatorService::syncMonthlyToPayroll($month);
            $this->info("Sinkronisasi Selesai: {$syncRes['synced_deductions_count']} potongan untuk {$syncRes['affected_employees_count']} karyawan.");
        }

        Log::info("AutoEvaluateAttendance selesai untuk periode {$month}.", [
            'total_present' => $totalPresent,
            'total_late' => $totalLate,
            'total_alpha' => $totalAlpha,
            'total_penalty' => $totalPenalty,
        ]);

        $this->info("Evaluasi presensi cerdas berhasil diselesaikan.");
        return Command::SUCCESS;
    }
}

