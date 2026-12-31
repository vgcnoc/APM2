<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Services\AttendanceCalculatorService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class GenerateAttendanceRewards extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'attendance:generate-rewards 
                            {--month= : Periode bulan dalam format YYYY-MM (default: bulan lalu)} 
                            {--force : Paksa generate tanpa cek tanggal dan konfigurasi aktif}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Otomatis kalkulasi dan sinkronisasi potongan & reward kehadiran terbaik ke modul Penggajian (Payroll)';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info("=== Cron Auto Generate Potongan & Reward Presensi ===");

        $tz = 'Asia/Jakarta';
        $today = Carbon::today($tz);
        $now = Carbon::now($tz);
        $isForce = (bool) $this->option('force');

        // Tentukan periode bulan (default: bulan sebelumnya)
        $month = $this->option('month') ?: $today->copy()->subMonth()->format('Y-m');
        $monthStart = Carbon::parse($month . '-01', $tz)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        if (!$isForce && $monthEnd->copy()->endOfDay()->isFuture()) {
            $this->warn("Periode {$month} belum selesai (bulan berjalan). Reward absen terbaik hanya dievaluasi setelah 1 bulan penuh selesai.");
            return 0;
        }

        $this->info("Memproses sinkronisasi data presensi & jadwal untuk periode: {$month} ({$monthStart->format('d M Y')} s/d {$monthEnd->format('d M Y')})");

        $companyIds = [];
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('companies')) {
                $companyIds = \App\Models\Company::where('status', 'active')->pluck('id')->map(fn ($id) => (int) $id)->all();
            }
        } catch (\Throwable $ignored) {}
        if (empty($companyIds)) {
            $companyIds = [1];
        }

        $totalDeductionsCount = 0;
        $totalRewardsCount = 0;

        foreach ($companyIds as $companyId) {
            app()->instance('forced_company_id', $companyId);
            try {
                // Evaluasi pengaturan jadwal & aktivasi secara terisolasi per perusahaan
                $isRewardEnabled = Setting::forActiveCompany('attendance_reward_enabled', '1') === '1';
                $isAutoGenerateEnabled = Setting::forActiveCompany('attendance_reward_auto_generate_enabled', '1') === '1';
                $autoDate = (int) Setting::forActiveCompany('attendance_reward_auto_date', 1);
                $autoHour = (int) Setting::forActiveCompany('attendance_reward_auto_hour', 0);

                if (!$isForce) {
                    if (!$isAutoGenerateEnabled) {
                        $this->info("[Company #{$companyId}] Auto Generate Presensi & Reward dinonaktifkan. Melewati.");
                        continue;
                    }
                    if ($now->day !== $autoDate) {
                        $this->info("[Company #{$companyId}] Hari ini tanggal {$now->day}, jadwal auto generate adalah tanggal {$autoDate}. Melewati.");
                        continue;
                    }
                    if ($now->hour !== $autoHour) {
                        $this->info("[Company #{$companyId}] Saat ini jam {$now->hour}, jadwal auto generate adalah jam {$autoHour}. Melewati.");
                        continue;
                    }
                }

                $policy = AttendanceCalculatorService::resolveCompanyAttendancePolicy($companyId);

                // 1. Sinkronisasi seluruh potongan absensi otomatis (otomatis membersihkan jika modul/potongan nonaktif)
                $syncRes = AttendanceCalculatorService::syncMonthlyToPayroll($month);
                $totalDeductionsCount += (int) ($syncRes['synced_deductions_count'] ?? ($syncRes['synced_deductions'] ?? 0));

                if (!$policy['has_attendance_module']) {
                    continue;
                }

                // 2. Sinkronisasi seluruh Reward Absen Terbaik secara kanonik per company (Global, Per Cabang, Maintenance, Tim Khusus)
                if ($isRewardEnabled && !$monthEnd->copy()->endOfDay()->isFuture()) {
                    $rewardRes = AttendanceCalculatorService::syncBestAttendanceRewardsToPayroll($month, null, null);
                    $totalRewardsCount += (int) ($rewardRes['synced_count'] ?? 0);
                    if (!empty($rewardRes['message'])) {
                        $this->info("[Company #{$companyId}] {$rewardRes['message']}");
                    }
                }
            } finally {
                app()->forgetInstance('forced_company_id');
            }
        }

        $this->info("Berhasil menyinkronkan {$totalDeductionsCount} potongan otomatis & {$totalRewardsCount} reward insentif ke modul Penggajian untuk periode {$month}.");
        return 0;
    }
}
