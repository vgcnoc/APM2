<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Setting;
use App\Models\SpecialAttendance;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\AttendanceCalculatorService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceReportController extends Controller
{
    /**
     * Cek hak akses umum membuka Laporan Absensi
     */
    protected function authorizeViewReport(?string $extraPermission = null): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(401);
        }

        $hasBaseAccess = AttendanceCalculatorService::isAttendanceHrdOrFinance($user)
            || $user->can('menu_attendance_reports')
            || $user->can('attendances_view_all')
            || $user->can('attendances_view_area');

        if (!$hasBaseAccess) {
            abort(403, 'Anda tidak memiliki hak akses ke halaman Laporan Absensi.');
        }

        if ($extraPermission && !AttendanceCalculatorService::isAttendanceHrdOrFinance($user) && !$user->can($extraPermission)) {
            abort(403, 'Anda tidak memiliki hak akses untuk tindakan laporan absensi ini.');
        }
    }

    /**
     * Tampilkan halaman utama Laporan Absensi & Kedisiplinan Karyawan
     */
    public function index(Request $request): Response
    {
        $this->authorizeViewReport();

        $data = $this->buildReportData($request);
        $user = auth()->user();
        $data['canDelete'] = AttendanceCalculatorService::isAttendanceHrdOrFinance($user) || (bool) $user?->can('attendance_report_btn_delete');
        $data['canSyncPayroll'] = AttendanceCalculatorService::isAttendanceHrdOrFinance($user) || (bool) $user?->can('attendances_sync_payroll');
        return Inertia::render('Attendances/Report', $data);
    }

    /**
     * Export data rekapitulasi atau log rinci ke format CSV/Excel
     */
    public function export(Request $request): StreamedResponse
    {
        $this->authorizeViewReport('attendance_report_btn_export');

        $data = $this->buildReportData($request, false);
        $tab = $request->get('tab', 'recap');
        $periodLabel = $data['filterPeriodLabel'];
        $filename = "Laporan_Absensi_{$tab}_" . str_replace([' ', '/', '-'], '_', $periodLabel) . ".csv";

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->stream(function () use ($data, $tab) {
            $handle = fopen('php://output', 'w');
            // Tambahkan UTF-8 BOM agar Excel membaca karakter & simbol dengan sempurna
            fputs($handle, "\xEF\xBB\xBF");

            if ($tab === 'detail') {
                // Header CSV Detail Log Harian
                fputcsv($handle, [
                    'No',
                    'Tanggal',
                    'Nama Karyawan',
                    'IAK / NIK',
                    'Jabatan',
                    'Wilayah / Cabang',
                    'Shift Kerja',
                    'Jadwal Shift',
                    'Jam Masuk',
                    'Jam Pulang',
                    'Status',
                    'Terlambat (Menit)',
                    'Tipe Presensi',
                    'Jarak GPS Masuk (m)',
                    'Lokasi Tugas / Keterangan',
                ]);

                $logs = $data['detailLogs'];
                foreach ($logs as $i => $row) {
                    fputcsv($handle, [
                        $i + 1,
                        $row['date'],
                        $row['employee_name'],
                        $row['iak_number'] ?: '-',
                        $row['position'] ?: '-',
                        $row['area_name'] ?: '-',
                        $row['shift_name'] ?: '-',
                        $row['shift_time'] ?: '-',
                        $row['clock_in'] ?: '-',
                        $row['clock_out'] ?: '-',
                        $row['status_label'],
                        $row['late_minutes'] > 0 ? $row['late_minutes'] : 0,
                        $row['attendance_type_label'],
                        $row['distance_in'] !== null ? $row['distance_in'] . 'm' : '-',
                        $row['notes'] ?: ($row['duty_location'] ?: '-'),
                    ]);
                }
            } else {
                // Header CSV Rekapitulasi per Karyawan (Cerdas & Lengkap)
                fputcsv($handle, [
                    'No',
                    'Nama Karyawan',
                    'IAK / NIK',
                    'Jabatan',
                    'Wilayah / Cabang',
                    'Shift Default',
                    'Total Hari Kerja',
                    'Hari Kerja Berjalan',
                    'Total Hadir (Hari)',
                    'Tepat Waktu (Hari)',
                    'Terlambat (Kali)',
                    'Total Menit Terlambat',
                    'Tugas Luar / Dinas (Hari)',
                    'Tanpa Clock-Out (Kali)',
                    'Pulang Cepat (Kali)',
                    'Alpha / Tidak Hadir (Hari)',
                    'Rasio Kehadiran (%)',
                    'Tingkat Disiplin (%)',
                    'Estimasi Potongan (Rp)',
                    'Status Payroll',
                ]);

                $recap = $data['employeeRecap'];
                foreach ($recap as $i => $emp) {
                    fputcsv($handle, [
                        $i + 1,
                        $emp['name'],
                        $emp['iak_number'] ?: '-',
                        $emp['position'] ?: '-',
                        $emp['area_name'] ?: '-',
                        $emp['shift_name'] ?: '-',
                        $emp['total_work_days'] . ' Hari',
                        $emp['elapsed_work_days'] . ' Hari',
                        $emp['total_present'],
                        $emp['total_on_time'],
                        $emp['total_late'],
                        $emp['total_late_minutes'],
                        $emp['total_field_duty'],
                        $emp['total_missing_out'],
                        $emp['total_early_leave'] ?? 0,
                        $emp['total_alpha'],
                        $emp['attendance_rate'] . '%',
                        $emp['discipline_rate'] . '%',
                        $emp['estimated_penalty'],
                        $emp['is_all_synced'] ? 'Sudah Sinkron' : 'Belum Sinkron',
                    ]);
                }
            }

            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Tampilan cetak PDF / print-out siap cetak A4
     */
    public function print(Request $request)
    {
        $this->authorizeViewReport('attendance_report_btn_print');

        $data = $this->buildReportData($request, false);
        return view('print.attendance-report', $data);
    }

    /**
     * Sinkronkan hasil kalkulasi presensi bulanan otomatis ke modul Penggajian (Payroll)
     */
    public function syncToPayroll(Request $request)
    {
        $user = auth()->user();
        $isAllowed = AttendanceCalculatorService::isAttendanceHrdOrFinance($user)
            || (bool) $user?->can('attendances_sync_payroll')
            || (bool) $user?->can('attendance_report_btn_delete');

        if (!$isAllowed) {
            abort(403, 'Akses ditolak. Tindakan sinkronisasi presensi ke penggajian hanya diizinkan untuk akun HRD atau Finance.');
        }

        $month = $request->input('month', now('Asia/Jakarta')->format('Y-m'));
        $result = AttendanceCalculatorService::syncMonthlyToPayroll($month);

        return redirect()->back()->with('success', "Presensi periode {$result['period']} ({$month}) berhasil disinkronkan ke Penggajian: {$result['synced_deductions_count']} pemotongan diproses untuk {$result['affected_employees_count']} karyawan.");
    }

    /**
     * Helper agregasi data laporan absensi secara cerdas & otomatis
     */
    protected function buildReportData(Request $request, bool $paginateDetail = true): array
    {
        $today = Carbon::today('Asia/Jakarta');
        $periodMode = $request->get('period_mode', 'month'); // 'month' atau 'custom'
        $selectedMonth = $request->get('month', $today->format('Y-m'));

        // Dapatkan detail cerdas awal s/d akhir bulan atau rentang tanggal custom
        if ($periodMode === 'custom' && $request->filled('start_date') && $request->filled('end_date')) {
            $startDate = Carbon::parse($request->start_date, 'Asia/Jakarta')->startOfDay();
            $endDate = Carbon::parse($request->end_date, 'Asia/Jakarta')->endOfDay();
            $periodDetails = AttendanceCalculatorService::getCustomPeriodDetails($startDate, $endDate);
            $startDate = $periodDetails['start_datetime'];
            $endDate = $periodDetails['end_datetime'];
            $filterPeriodLabel = $periodDetails['period_label'];
        } else {
            $periodDetails = AttendanceCalculatorService::getMonthPeriodDetails($selectedMonth);
            $startDate = $periodDetails['start_datetime'];
            $endDate = $periodDetails['end_datetime'];
            $filterPeriodLabel = $periodDetails['period_label'];
        }

        // Scope Data User: all (Admin/HRD/Finance/attendances_view_all), area (attendances_view_area), atau own (diri sendiri saja)
        $user = auth()->user();
        $canViewAll = $user && (AttendanceCalculatorService::isAttendanceHrdOrFinance($user) || $user->can('attendances_view_all'));
        $canViewArea = $user && !$canViewAll && $user->can('attendances_view_area');
        $isOwnScopeOnly = !$canViewAll && !$canViewArea;
        $userAreaIds = $user ? $user->getAccessibleAreaIds() : [];
        $ownEmployeeId = $isOwnScopeOnly ? (AttendanceCalculatorService::resolveEmployeeForUser($user)?->id ?? 0) : null;

        // 1. Data Area & Karyawan untuk Filter Dropdown
        $areasQuery = Area::select('id', 'name')->orderBy('name');
        if ($canViewArea) {
            $areasQuery->whereIn('id', !empty($userAreaIds) ? $userAreaIds : [0]);
        } elseif ($isOwnScopeOnly) {
            $areasQuery->whereIn('id', !empty($userAreaIds) ? $userAreaIds : [0]);
        }
        $areas = $areasQuery->get();

        $employeesQuery = Employee::with('area:id,name', 'shift:id,name')
            ->excludeTokoAndDemo()
            ->where(function ($q) {
                $q->where('status', 'active')->orWhereNull('status');
            })
            ->orderBy('name');

        if ($isOwnScopeOnly) {
            $employeesQuery->where('id', $ownEmployeeId);
        } elseif ($canViewArea) {
            $employeesQuery->whereIn('area_id', !empty($userAreaIds) ? $userAreaIds : [0]);
        }

        if ($request->filled('area_id') && !$isOwnScopeOnly) {
            $employeesQuery->where('area_id', $request->area_id);
        }

        $allEmployees = $employeesQuery->get();

        // 2. Query Utama Data Absensi dalam Periode Awal s/d Akhir Bulan
        $attQuery = Attendance::with([
            'employee' => function ($q) {
                $q->select('id', 'name', 'iak_number', 'position', 'area_id', 'shift_id', 'email', 'status');
            },
            'employee.area:id,name',
            'shift:id,name,start_time,end_time,is_night_shift',
            'area:id,name',
        ])
        ->whereHas('employee', fn($q) => $q->excludeTokoAndDemo())
        ->whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')]);

        if ($isOwnScopeOnly) {
            $attQuery->where('employee_id', $ownEmployeeId);
        } elseif ($canViewArea) {
            $scopedAreas = !empty($userAreaIds) ? $userAreaIds : [0];
            $attQuery->where(function ($q) use ($scopedAreas) {
                $q->whereIn('area_id', $scopedAreas)
                  ->orWhereHas('employee', fn($eq) => $eq->whereIn('area_id', $scopedAreas));
            });
        }

        if ($request->filled('area_id') && !$isOwnScopeOnly) {
            $areaId = $request->area_id;
            $attQuery->where(function ($q) use ($areaId) {
                $q->where('area_id', $areaId)
                  ->orWhereHas('employee', fn($eq) => $eq->where('area_id', $areaId));
            });
        }

        if ($request->filled('employee_id') && !$isOwnScopeOnly) {
            $attQuery->where('employee_id', $request->employee_id);
        }

        if ($request->filled('attendance_type') && $request->attendance_type !== 'all') {
            $attQuery->where('attendance_type', $request->attendance_type);
        }

        // Ambil semua records absensi periode untuk rekap
        $allAttendancesInPeriod = (clone $attQuery)->get();

        // Ambil data jadwal kerja jika ada
        $workSchedules = WorkSchedule::whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
            ->get();

        // Ambil data absensi tim khusus
        $specialAttQuery = SpecialAttendance::with(['employee', 'team'])
            ->whereHas('employee', fn($q) => $q->activeOnly())
            ->whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')]);

        if ($isOwnScopeOnly) {
            $specialAttQuery->where('employee_id', $ownEmployeeId);
        } elseif ($canViewArea) {
            $scopedAreas = !empty($userAreaIds) ? $userAreaIds : [0];
            $specialAttQuery->whereHas('employee', fn($eq) => $eq->whereIn('area_id', $scopedAreas));
        }

        if ($request->filled('area_id') && !$isOwnScopeOnly) {
            $filterAreaId = $request->area_id;
            $specialAttQuery->whereHas('employee', fn($eq) => $eq->where('area_id', $filterAreaId));
        }

        if ($request->filled('employee_id') && !$isOwnScopeOnly) {
            $specialAttQuery->where('employee_id', $request->employee_id);
        }

        $allSpecialAttendancesInPeriod = $specialAttQuery->get();

        // 3. Rekapitulasi per Karyawan (Cerdas & Otomatis)
        $employeeRecap = AttendanceCalculatorService::calculateMonthlyRecap(
            $allEmployees,
            $allAttendancesInPeriod,
            $periodDetails,
            null,
            $workSchedules,
            $allSpecialAttendancesInPeriod
        );

        // Filter search jika ada pencarian teks
        if ($request->filled('search')) {
            $search = strtolower($request->search);
            $employeeRecap = $employeeRecap->filter(function ($r) use ($search) {
                return str_contains(strtolower($r['name'] ?? ''), $search)
                    || str_contains(strtolower($r['iak_number'] ?? ''), $search);
            })->values();

            $attQuery->whereHas('employee', function ($eq) use ($search) {
                $eq->where('name', 'like', "%{$search}%")
                   ->orWhere('iak_number', 'like', "%{$search}%");
            });
        }

        // 4. Kalkulasi Summary Cards (Statistik Global Periode)
        $totalLogs = $allAttendancesInPeriod->count() + $allSpecialAttendancesInPeriod->count();
        $totalPresentCount = $employeeRecap->sum('total_present');
        $totalLateCount = $employeeRecap->sum('total_late');
        $totalLateMinutesCount = $employeeRecap->sum('total_late_minutes');
        $totalFieldDutyCount = $employeeRecap->sum('total_field_duty');
        $totalMissingOutCount = $employeeRecap->sum('total_missing_out');
        $totalAlphaCount = $employeeRecap->sum('total_alpha');
        $totalOnTimeCount = $employeeRecap->sum('total_on_time');
        $totalPenaltySum = $employeeRecap->sum('estimated_penalty');
        $avgAttendance = $employeeRecap->avg('attendance_rate') ?: 0;
        $avgDiscipline = $employeeRecap->where('total_present', '>', 0)->avg('discipline_rate') ?: 0;

        $stats = [
            'total_employees' => $allEmployees->count(),
            'total_logs' => $totalLogs,
            'total_calendar_days' => $periodDetails['total_calendar_days'],
            'total_work_days' => $periodDetails['total_work_days'],
            'elapsed_work_days' => $periodDetails['elapsed_work_days'],
            'total_present' => $totalPresentCount,
            'total_on_time' => $totalOnTimeCount,
            'total_late' => $totalLateCount,
            'total_late_minutes' => $totalLateMinutesCount,
            'total_field_duty' => $totalFieldDutyCount,
            'total_missing_out' => $totalMissingOutCount,
            'total_alpha' => $totalAlphaCount,
            'total_penalty_amount' => $totalPenaltySum,
            'avg_attendance_rate' => round($avgAttendance, 1),
            'avg_discipline_rate' => round($avgDiscipline, 1),
        ];

        // 5. Query Log Rinci Harian (Detail Tab) - Konsolidasi Reguler & Tim Khusus
        $nowJakarta = Carbon::now('Asia/Jakarta');
        $attSettings = AttendanceCalculatorService::getAttendanceSettings();
        $detailQuery = clone $attQuery;
        $specialDetailQuery = clone $specialAttQuery;

        if ($request->filled('attendance_type') && $request->attendance_type !== 'all') {
            if ($request->attendance_type === 'special_team') {
                $detailQuery->whereRaw('1=0');
            } else {
                $specialDetailQuery->whereRaw('1=0');
            }
        }

        if ($request->filled('status') && $request->status !== 'all') {
            if ($request->status === 'on_time') {
                $detailQuery->where('status', 'present')->where(function ($q) {
                    $q->whereNull('late_minutes')->orWhere('late_minutes', '<=', 0);
                })->where('attendance_type', '!=', 'dinas_luar');

                $specialDetailQuery->where('status', 'present')->where(function ($q) {
                    $q->whereNull('late_minutes')->orWhere('late_minutes', '<=', 0);
                });
            } elseif ($request->status === 'late') {
                $detailQuery->where(function ($q) {
                    $q->where('status', 'late')->orWhere('late_minutes', '>', 0);
                });

                $specialDetailQuery->where(function ($q) {
                    $q->where('status', 'late')->orWhere('late_minutes', '>', 0);
                });
            } elseif ($request->status === 'field_duty') {
                $detailQuery->where('attendance_type', 'dinas_luar');
                $specialDetailQuery->whereRaw('1=0');
            } elseif ($request->status === 'missing_out') {
                $missingOutIds = $allAttendancesInPeriod
                    ->filter(fn($a) => AttendanceCalculatorService::isMissingClockOut($a, $nowJakarta, $attSettings, null, 'Asia/Jakarta'))
                    ->pluck('id')
                    ->all();
                $detailQuery->whereIn('id', !empty($missingOutIds) ? $missingOutIds : [0]);

                $specialMissingOutIds = $allSpecialAttendancesInPeriod
                    ->filter(fn($a) => AttendanceCalculatorService::isSpecialMissingClockOut($a, $a->team, $nowJakarta))
                    ->pluck('id')
                    ->all();
                $specialDetailQuery->whereIn('id', !empty($specialMissingOutIds) ? $specialMissingOutIds : [0]);
            }
        }

        $regularLogs = $detailQuery->orderByDesc('date')->orderByDesc('clock_in')->get()->map(function ($item) use ($today, $nowJakarta, $attSettings) {
            return $this->formatDetailItem($item, $today, $nowJakarta, $attSettings);
        });

        $specialLogs = $specialDetailQuery->orderByDesc('date')->orderByDesc('clock_in')->get()->map(function ($item) use ($today, $nowJakarta) {
            return $this->formatSpecialDetailItem($item, $today, $nowJakarta);
        });

        $combinedLogs = $regularLogs->concat($specialLogs)->sort(function ($a, $b) {
            if ($a['date'] !== $b['date']) {
                return strcmp($b['date'], $a['date']);
            }
            return strcmp($b['clock_in'] ?? '', $a['clock_in'] ?? '');
        })->values();

        $perPage = (int) $request->get('per_page', 15);
        if (!in_array($perPage, [10, 15, 25, 50, 100], true)) {
            $perPage = 15;
        }

        if ($paginateDetail) {
            $page = max(1, (int) $request->get('page', 1));
            $paginatedDetails = new LengthAwarePaginator(
                $combinedLogs->forPage($page, $perPage)->values(),
                $combinedLogs->count(),
                $perPage,
                $page,
                ['path' => $request->url(), 'query' => $request->query()]
            );
            $detailLogs = $paginatedDetails;
        } else {
            $detailLogs = $combinedLogs;
            $paginatedDetails = null;
        }

        return [
            'stats' => $stats,
            'periodDetails' => $periodDetails,
            'employeeRecap' => $employeeRecap,
            'detailLogs' => $detailLogs,
            'paginatedDetails' => $paginatedDetails,
            'areas' => $areas,
            'employees' => $allEmployees->map(fn($e) => ['id' => $e->id, 'name' => $e->name, 'area_id' => $e->area_id]),
            'filters' => [
                'period_mode' => $periodMode,
                'month' => $selectedMonth,
                'start_date' => $startDate->format('Y-m-d'),
                'end_date' => $endDate->format('Y-m-d'),
                'area_id' => $request->get('area_id', ''),
                'employee_id' => $request->get('employee_id', ''),
                'status' => $request->get('status', 'all'),
                'attendance_type' => $request->get('attendance_type', 'all'),
                'tab' => $request->get('tab', 'recap'),
                'search' => $request->get('search', ''),
                'per_page' => $perPage,
            ],
            'filterPeriodLabel' => $filterPeriodLabel,
        ];
    }

    /**
     * Format path foto presensi menjadi path web publik (/storage/...)
     */
    protected function formatPhotoUrl(?string $path): ?string
    {
        if (empty($path)) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, 'data:')) {
            return $path;
        }

        $clean = ltrim($path, '/');
        if (str_starts_with($clean, 'storage/')) {
            return '/' . $clean;
        }

        return '/storage/' . $clean;
    }

    /**
     * Format item record absensi tim khusus untuk tabel detail dan export
     */
    protected function formatSpecialDetailItem(SpecialAttendance $item, Carbon $today, ?Carbon $nowJakarta = null): array
    {
        $dateCarbon = Carbon::parse($item->date);
        $isLate = $item->status === 'late' || (int)$item->late_minutes > 0;
        $isMissingOut = AttendanceCalculatorService::isSpecialMissingClockOut($item, $item->team, $nowJakarta ?? Carbon::now('Asia/Jakarta'));

        $statusLabel = 'Tepat Waktu';
        $statusBadge = 'green';
        if ($isLate) {
            $statusLabel = 'Terlambat (' . $item->late_minutes . 'm)';
            $statusBadge = 'amber';
        } elseif ($isMissingOut) {
            $statusLabel = 'Tanpa Clock Out';
            $statusBadge = 'red';
        } elseif (empty($item->clock_in)) {
            $statusLabel = 'Tidak Hadir';
            $statusBadge = 'slate';
        }

        $shiftTime = '-';
        if ($item->team && $item->team->start_time && $item->team->end_time) {
            $shiftTime = substr($item->team->start_time, 0, 5) . ' - ' . substr($item->team->end_time, 0, 5) . ' WIB';
        }

        return [
            'id' => 'special_' . $item->id,
            'special_attendance_id' => $item->id,
            'date' => $dateCarbon->format('Y-m-d'),
            'formatted_date' => $dateCarbon->translatedFormat('d M Y'),
            'day_name' => $dateCarbon->translatedFormat('l'),
            'employee_name' => $item->employee?->name ?? 'Karyawan Dihapus',
            'iak_number' => $item->employee?->iak_number ?? '-',
            'position' => $item->employee?->position ?? '-',
            'area_name' => $item->employee?->area?->name ?? ($item->team?->name ?? 'Tim Khusus'),
            'shift_name' => $item->team?->name ?? 'Tim Khusus',
            'shift_time' => $shiftTime,
            'clock_in' => $item->clock_in ? substr($item->clock_in, 0, 5) : null,
            'clock_out' => $item->clock_out ? substr($item->clock_out, 0, 5) : null,
            'late_minutes' => (int) $item->late_minutes,
            'status' => $item->status,
            'status_label' => $statusLabel,
            'status_badge' => $statusBadge,
            'attendance_type' => 'special_team',
            'attendance_type_label' => $item->team?->name ?? 'Tim Khusus',
            'distance_in' => 0,
            'distance_out' => 0,
            'photo_in' => $this->formatPhotoUrl($item->photo_in),
            'photo_out' => $this->formatPhotoUrl($item->photo_out),
            'lat_in' => $item->lat_in,
            'lng_in' => $item->lng_in,
            'lat_out' => $item->lat_out,
            'lng_out' => $item->lng_out,
            'location_out' => $item->location_out,
            'notes' => $item->notes,
            'duty_location' => $item->location_in,
            'is_synced' => (bool) $item->is_synced_to_payroll,
        ];
    }

    protected function formatDetailItem(Attendance $item, Carbon $today, ?Carbon $nowJakarta = null, ?array $attSettings = null): array
    {
        $dateCarbon = Carbon::parse($item->date);
        $isLate = $item->status === 'late' || (int)$item->late_minutes > 0;
        $isField = $item->attendance_type === 'dinas_luar';
        $isSpecial = $item->attendance_type === 'special_team';
        $isMissingOut = AttendanceCalculatorService::isMissingClockOut(
            $item,
            $nowJakarta ?? Carbon::now('Asia/Jakarta'),
            $attSettings,
            null,
            'Asia/Jakarta'
        );

        $statusLabel = 'Tepat Waktu';
        $statusBadge = 'green';
        if ($isLate) {
            $statusLabel = 'Terlambat (' . $item->late_minutes . 'm)';
            $statusBadge = 'amber';
        } elseif ($isField) {
            $statusLabel = 'Dinas Luar';
            $statusBadge = 'blue';
        } elseif ($isMissingOut) {
            $statusLabel = 'Tanpa Clock Out';
            $statusBadge = 'red';
        } elseif (empty($item->clock_in)) {
            $statusLabel = 'Tidak Hadir';
            $statusBadge = 'slate';
        }

        $typeLabel = 'WFO Reguler';
        if ($isField) {
            $typeLabel = 'Tugas Luar';
        } elseif ($isSpecial) {
            $typeLabel = 'Tim Khusus';
        }

        $shiftTime = '-';
        if ($item->shift && $item->shift->start_time && $item->shift->end_time) {
            $shiftTime = substr($item->shift->start_time, 0, 5) . ' - ' . substr($item->shift->end_time, 0, 5) . ' WIB' . ($item->shift->isCrossMidnight() ? ' (Lintas Hari)' : '');
        }

        return [
            'id' => $item->id,
            'date' => $dateCarbon->format('Y-m-d'),
            'formatted_date' => $dateCarbon->translatedFormat('d M Y'),
            'day_name' => $dateCarbon->translatedFormat('l'),
            'employee_name' => $item->employee?->name ?? 'Karyawan Dihapus',
            'iak_number' => $item->employee?->iak_number ?? '-',
            'position' => $item->employee?->position ?? '-',
            'area_name' => $item->area?->name ?? ($item->employee?->area?->name ?? '-'),
            'shift_name' => $item->shift?->name ?? 'Reguler',
            'shift_time' => $shiftTime,
            'clock_in' => $item->clock_in ? substr($item->clock_in, 0, 5) : null,
            'clock_out' => $item->clock_out ? substr($item->clock_out, 0, 5) : null,
            'late_minutes' => (int) $item->late_minutes,
            'status' => $item->status,
            'status_label' => $statusLabel,
            'status_badge' => $statusBadge,
            'attendance_type' => $item->attendance_type,
            'attendance_type_label' => $typeLabel,
            'distance_in' => $item->distance_in,
            'distance_out' => $item->distance_out,
            'photo_in' => $this->formatPhotoUrl($item->photo_in),
            'photo_out' => $this->formatPhotoUrl($item->photo_out),
            'lat_in' => $item->lat_in,
            'lng_in' => $item->lng_in,
            'lat_out' => $item->lat_out,
            'lng_out' => $item->lng_out,
            'notes' => $item->notes,
            'duty_location' => $item->duty_location,
            'is_synced' => (bool) $item->is_synced_to_payroll,
        ];
    }

    /**
     * Otorisasi ketat untuk aksi hapus: Hanya akun HRD, Finance, dan Admin
     */
    protected function authorizeDelete(): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(401);
        }

        $isAllowedRole = AttendanceCalculatorService::isAttendanceHrdOrFinance($user);
        $hasPermission = (bool) $user->can('attendance_report_btn_delete');

        if (!$isAllowedRole && !$hasPermission) {
            abort(403, 'Akses ditolak. Aksi hapus pada laporan absensi hanya diizinkan untuk akun HRD dan Finance.');
        }
    }

    /**
     * Hapus satu log rinci presensi (beserta foto storage & potongan pending terkait)
     */
    public function destroyLog(Request $request, Attendance $attendance)
    {
        $this->authorizeDelete();

        $employeeName = $attendance->employee?->name ?? 'Karyawan';
        $date = $attendance->date ? Carbon::parse($attendance->date, 'Asia/Jakarta')->translatedFormat('d M Y') : 'terpilih';

        if ($attendance->photo_in && Storage::disk('public')->exists($attendance->photo_in)) {
            Storage::disk('public')->delete($attendance->photo_in);
        }
        if ($attendance->photo_out && Storage::disk('public')->exists($attendance->photo_out)) {
            Storage::disk('public')->delete($attendance->photo_out);
        }

        AttendanceCalculatorService::cleanupPendingDeductionsForAttendance($attendance);
        $attendance->delete();

        return redirect()->back()->with('success', "Log presensi {$employeeName} pada tanggal {$date} berhasil dihapus.");
    }

    /**
     * Hapus seluruh log presensi karyawan dalam rentang periode filter yang sedang aktif
     */
    public function destroyEmployeeRecap(Request $request, Employee $employee)
    {
        $this->authorizeDelete();

        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        if (!$startDate || !$endDate) {
            $periodMode = $request->input('period_mode', 'month');
            if ($periodMode === 'month') {
                $month = $request->input('month', now('Asia/Jakarta')->format('Y-m'));
                $startDate = Carbon::parse($month . '-01', 'Asia/Jakarta')->startOfMonth()->toDateString();
                $endDate = Carbon::parse($month . '-01', 'Asia/Jakarta')->endOfMonth()->toDateString();
            } else {
                $startDate = now('Asia/Jakarta')->startOfMonth()->toDateString();
                $endDate = now('Asia/Jakarta')->endOfMonth()->toDateString();
            }
        }

        $records = Attendance::where('employee_id', $employee->id)
            ->whereBetween('date', [$startDate, $endDate])
            ->get();
        $count = $records->count();

        foreach ($records as $att) {
            if ($att->photo_in && Storage::disk('public')->exists($att->photo_in)) {
                Storage::disk('public')->delete($att->photo_in);
            }
            if ($att->photo_out && Storage::disk('public')->exists($att->photo_out)) {
                Storage::disk('public')->delete($att->photo_out);
            }
            AttendanceCalculatorService::cleanupPendingDeductionsForAttendance($att);
            $att->delete();
        }

        $periodFormatted = Carbon::parse($startDate, 'Asia/Jakarta')->format('d/m/Y') . ' s/d ' . Carbon::parse($endDate, 'Asia/Jakarta')->format('d/m/Y');

        return redirect()->back()->with('success', "Sebanyak {$count} data presensi {$employee->name} periode {$periodFormatted} berhasil dihapus.");
    }
}
