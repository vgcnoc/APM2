<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Payroll;
use App\Models\Incentive;
use App\Models\Expense;
use App\Models\Setting;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PayrollController extends Controller
{
    private function activeCompanyId(): int
    {
        $sessionId = session('active_company_id');
        if ($sessionId && $sessionId !== 'all') {
            return (int) $sessionId;
        }
        return (int) (auth()->user()?->company_id ?: 1);
    }

    private function authorizeTargetCompanyUser(User $user): void
    {
        $authUser = auth()->user();
        if (!$authUser) {
            abort(403);
        }
        $isSuperAdmin = $authUser->isAdmin() || $authUser->hasRole('admin');
        if ($isSuperAdmin && method_exists($authUser, 'isSuperAdmin') && $authUser->isSuperAdmin() && !session('active_company_id')) {
            return;
        }
        $targetCompanyId = (int) ($user->company_id ?: 1);
        if ($targetCompanyId !== $this->activeCompanyId()) {
            abort(403, 'Anda tidak memiliki akses ke data karyawan perusahaan lain.');
        }

        // Terapkan isolasi scope area / diri sendiri (selaras dengan index() dan disburseAll())
        if (!$isSuperAdmin && !$authUser->can('payroll_view_all')) {
            if ($authUser->can('payroll_view_area') && $authUser->area_id) {
                $accessibleAreas = method_exists($authUser, 'getAccessibleAreaIds')
                    ? $authUser->getAccessibleAreaIds()
                    : [(int) $authUser->area_id];
                if (!in_array((int) $user->area_id, array_map('intval', $accessibleAreas), true)) {
                    abort(403, 'Anda tidak memiliki akses penggajian untuk karyawan di luar area Anda.');
                }
            } elseif ((int) $user->id !== (int) $authUser->id) {
                abort(403, 'Anda hanya memiliki akses penggajian untuk data Anda sendiri.');
            }
        }
    }

    public static function applyStaffPayrollScope($query): void
    {
        $portalOnlyRoles = ['customer', 'pelanggan', 'reseller', 'affiliate', 'mitra', 'affiliator', 'sales'];
        $systemExcludedRoles = ['superadmin', 'super admin', 'toko', 'demo'];

        $query->excludeTokoAndDemo()
            ->whereNotIn('role', $systemExcludedRoles)
            ->whereDoesntHave('roles', function ($q) use ($systemExcludedRoles) {
                $q->whereIn('name', $systemExcludedRoles);
            })
            ->where(function ($q) {
                $q->where('role', '!=', 'admin')
                    ->orWhere(function ($sub) {
                        $sub->where('name', 'not like', '%super admin%')
                            ->where('name', 'not like', '%superadmin%')
                            ->where('email', 'not like', '%superadmin%');
                    });
            })
            ->where(function ($q) use ($portalOnlyRoles) {
                // Karyawan resmi (punya data Employee, gaji pokok > 0, atau riwayat payroll) tetap masuk penggajian meskipun juga berstatus pelanggan/reseller
                $q->whereHas('employee')
                    ->orWhere('base_salary', '>', 0)
                    ->orWhereHas('payrolls')
                    ->orWhere(function ($sub) use ($portalOnlyRoles) {
                        $sub->whereNotIn('role', $portalOnlyRoles)
                            ->whereDoesntHave('roles', function ($rq) use ($portalOnlyRoles) {
                                $rq->whereIn('name', $portalOnlyRoles);
                            })
                            ->whereDoesntHave('customer')
                            ->whereDoesntHave('reseller');
                    });
            });
    }

    /**
     * Hitung rincian BPJS Kesehatan & Ketenagakerjaan untuk seorang karyawan.
     */
    public static function calculateBpjs(User $user, float $baseSalary): array
    {
        $settings = [
            'bpjs_kesehatan_employee_pct' => (float) Setting::forActiveCompany('bpjs_kesehatan_employee_pct', 1.0),
            'bpjs_kesehatan_company_pct' => (float) Setting::forActiveCompany('bpjs_kesehatan_company_pct', 4.0),
            'bpjs_tk_jht_employee_pct' => (float) Setting::forActiveCompany('bpjs_tk_jht_employee_pct', 2.0),
            'bpjs_tk_jht_company_pct' => (float) Setting::forActiveCompany('bpjs_tk_jht_company_pct', 3.7),
            'bpjs_tk_jp_employee_pct' => (float) Setting::forActiveCompany('bpjs_tk_jp_employee_pct', 1.0),
            'bpjs_tk_jp_company_pct' => (float) Setting::forActiveCompany('bpjs_tk_jp_company_pct', 2.0),
            'bpjs_tk_jkk_company_pct' => (float) Setting::forActiveCompany('bpjs_tk_jkk_company_pct', 0.24),
            'bpjs_tk_jkm_company_pct' => (float) Setting::forActiveCompany('bpjs_tk_jkm_company_pct', 0.30),
        ];

        // 1. BPJS Kesehatan (Batas atas upah: 12.000.000 jika disetel)
        $kesehatanEmployee = 0;
        $kesehatanCompany = 0;
        if ($user->bpjs_kesehatan && $baseSalary > 0) {
            $capKesehatan = (float) Setting::forActiveCompany('bpjs_cap_kesehatan', 12000000);
            $wageKesehatan = ($capKesehatan > 0) ? min($baseSalary, $capKesehatan) : $baseSalary;
            $kesehatanEmployee = round(($settings['bpjs_kesehatan_employee_pct'] / 100) * $wageKesehatan);
            $kesehatanCompany = round(($settings['bpjs_kesehatan_company_pct'] / 100) * $wageKesehatan);
        }

        // 2. BPJS Ketenagakerjaan (JHT, JP, JKK, JKM)
        $tkJhtEmployee = 0;
        $tkJhtCompany = 0;
        $tkJpEmployee = 0;
        $tkJpCompany = 0;
        $tkJkkCompany = 0;
        $tkJkmCompany = 0;

        if ($user->bpjs_ketenagakerjaan && $baseSalary > 0) {
            // JHT: 2% Karyawan, 3.7% Perusahaan
            $tkJhtEmployee = round(($settings['bpjs_tk_jht_employee_pct'] / 100) * $baseSalary);
            $tkJhtCompany = round(($settings['bpjs_tk_jht_company_pct'] / 100) * $baseSalary);

            // JP: 1% Karyawan, 2% Perusahaan (Batas atas upah JP: 10.042.300)
            $capJp = (float) Setting::forActiveCompany('bpjs_cap_jp', 10042300);
            $wageJp = ($capJp > 0) ? min($baseSalary, $capJp) : $baseSalary;
            $tkJpEmployee = round(($settings['bpjs_tk_jp_employee_pct'] / 100) * $wageJp);
            $tkJpCompany = round(($settings['bpjs_tk_jp_company_pct'] / 100) * $wageJp);

            // JKK & JKM: 0.24% & 0.3% Ditanggung Perusahaan (Karyawan 0%)
            $tkJkkCompany = round(($settings['bpjs_tk_jkk_company_pct'] / 100) * $baseSalary);
            $tkJkmCompany = round(($settings['bpjs_tk_jkm_company_pct'] / 100) * $baseSalary);
        }

        $totalEmployee = $kesehatanEmployee + $tkJhtEmployee + $tkJpEmployee;
        $totalCompany = $kesehatanCompany + $tkJhtCompany + $tkJpCompany + $tkJkkCompany + $tkJkmCompany;

        return [
            'has_kesehatan' => (bool) $user->bpjs_kesehatan,
            'has_tk' => (bool) $user->bpjs_ketenagakerjaan,
            'kesehatan_no' => $user->bpjs_kesehatan_no,
            'tk_no' => $user->bpjs_tk_no,
            'kesehatan_employee' => (float) $kesehatanEmployee,
            'kesehatan_company' => (float) $kesehatanCompany,
            'tk_jht_employee' => (float) $tkJhtEmployee,
            'tk_jht_company' => (float) $tkJhtCompany,
            'tk_jp_employee' => (float) $tkJpEmployee,
            'tk_jp_company' => (float) $tkJpCompany,
            'tk_jkk_company' => (float) $tkJkkCompany,
            'tk_jkm_company' => (float) $tkJkmCompany,
            'total_employee' => (float) $totalEmployee,
            'total_company' => (float) $totalCompany,
            'grand_total_bpjs' => (float) ($totalEmployee + $totalCompany),
        ];
    }

    /**
     * Dashboard Penggajian & Insentif
     */
    public function index(Request $request)
    {
        $month = (int) $request->get('month', now()->month);
        $year = (int) $request->get('year', now()->year);
        $monthStr = sprintf('%04d-%02d', $year, $month);

        // Auto-Sync Cerdas: dibatasi maks 1x per 3 menit agar buka/pindah menu Payroll tidak menjalankan 150+ query sinkronisasi setiap klik
        $syncCompanyId = session('active_company_id') ?: (auth()->user()?->company_id ?: 'default');
        $syncLockKey = "payroll_autosync_lock_c{$syncCompanyId}_{$monthStr}";
        if ($request->boolean('force_sync') || \Illuminate\Support\Facades\Cache::add($syncLockKey, 1, 180)) {
            try {
                \App\Services\TargetMarketService::syncToPayroll($month, $year);
                \App\Services\AttendanceCalculatorService::syncMonthlyToPayroll($monthStr);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("[Payroll Auto-Sync] " . $e->getMessage());
            }
        }
        
        // Pengaturan Tanggal Pencairan & Tarif BPJS
        $disbursementDate = Setting::forActiveCompany('payroll_disbursement_date', Setting::forActiveCompany('payroll_payment_date', '13'));
        $bpjsSettings = [
            'bpjs_kesehatan_employee_pct' => (float) Setting::forActiveCompany('bpjs_kesehatan_employee_pct', 1.0),
            'bpjs_kesehatan_company_pct' => (float) Setting::forActiveCompany('bpjs_kesehatan_company_pct', 4.0),
            'bpjs_tk_jht_employee_pct' => (float) Setting::forActiveCompany('bpjs_tk_jht_employee_pct', 2.0),
            'bpjs_tk_jht_company_pct' => (float) Setting::forActiveCompany('bpjs_tk_jht_company_pct', 3.7),
            'bpjs_tk_jp_employee_pct' => (float) Setting::forActiveCompany('bpjs_tk_jp_employee_pct', 1.0),
            'bpjs_tk_jp_company_pct' => (float) Setting::forActiveCompany('bpjs_tk_jp_company_pct', 2.0),
            'bpjs_tk_jkk_company_pct' => (float) Setting::forActiveCompany('bpjs_tk_jkk_company_pct', 0.24),
            'bpjs_tk_jkm_company_pct' => (float) Setting::forActiveCompany('bpjs_tk_jkm_company_pct', 0.30),
        ];

        $recapBpjs = [
            'total_kesehatan_employee' => 0,
            'total_kesehatan_company' => 0,
            'total_tk_employee' => 0,
            'total_tk_company' => 0,
            'total_deducted_employee' => 0,
            'total_contributed_company' => 0,
            'grand_total_payable' => 0,
            'enrolled_kesehatan_count' => 0,
            'enrolled_tk_count' => 0,
        ];

        $authUser = auth()->user();
        $isSuperAdmin = $authUser && ($authUser->isAdmin() || $authUser->hasRole('admin'));

        $usersQuery = User::forCurrentCompany()->where(function($q) use ($month, $year) {
                $q->where('is_active', true)
                  ->orWhereHas('incentives', function($iq) use ($month, $year) {
                      $iq->where('status', 'pending')
                         ->whereMonth('incentive_date', $month)
                         ->whereYear('incentive_date', $year);
                  })
                  ->orWhereHas('payrolls', function($pq) use ($month, $year) {
                      $pq->where('month', $month)
                         ->where('year', $year);
                  });
            });
        self::applyStaffPayrollScope($usersQuery);
        $usersQuery->with([
                'area:id,name',
                'employee.area:id,name',
                'incentives' => function($q) use ($month, $year) {
                    $q->where(function($sub) use ($month, $year) {
                        $sub->where(function($dateQ) use ($month, $year) {
                            $dateQ->whereMonth('incentive_date', $month)->whereYear('incentive_date', $year);
                        })->orWhereHas('payroll', function($pq) use ($month, $year) {
                            $pq->where('month', $month)->where('year', $year);
                        });
                    });

                    // Komisi bulanan & upline affiliate karyawan mulai berlaku penuh sejak November 2026 (hanya Oktober 2026 yang dikecualikan)
                    if ($month == 10 && $year == 2026) {
                        $q->where(function($affQ) {
                            $affQ->whereNull('reference_id')
                                ->orWhere(function($sq) {
                                    $sq->where('reference_id', 'not like', 'aff_monthly_%')
                                       ->where('reference_id', 'not like', 'aff_upline_1_%')
                                       ->where('reference_id', 'not like', 'aff_upline_2_%');
                                });
                        });
                    }
                }, 
                'deductions' => function($q) use ($month, $year) {
                    $q->where(function($sub) use ($month, $year) {
                        $sub->where(function($dateQ) use ($month, $year) {
                            $dateQ->whereMonth('deduction_date', $month)->whereYear('deduction_date', $year);
                        })->orWhereHas('payroll', function($pq) use ($month, $year) {
                            $pq->where('month', $month)->where('year', $year);
                        });
                    });
                },
                'payrolls' => function($q) use ($month, $year) {
                    $q->where('month', $month)->where('year', $year);
                }
            ]);

        if (!$isSuperAdmin && !$authUser->can('payroll_view_all')) {
            if ($authUser->can('payroll_view_area')) {
                $accessibleAreas = method_exists($authUser, 'getAccessibleAreaIds')
                    ? array_values(array_filter(array_map('intval', $authUser->getAccessibleAreaIds())))
                    : ($authUser->area_id ? [(int) $authUser->area_id] : []);
                if (!empty($accessibleAreas)) {
                    $usersQuery->whereIn('area_id', $accessibleAreas);
                } else {
                    $usersQuery->where('id', $authUser->id);
                }
            } else {
                $usersQuery->where('id', $authUser->id);
            }
        }

        // Preload semua karyawan dalam 1 query agar tidak terjadi N+1 lookup per user
        $allEmpsForMatch = \App\Models\Employee::all();
        $empByEmail = [];
        $empByName = [];
        $empByPhone = [];
        foreach ($allEmpsForMatch as $eRow) {
            if (!empty($eRow->email)) $empByEmail[strtolower(trim($eRow->email))] = $eRow;
            if (!empty($eRow->name)) $empByName[strtolower(trim($eRow->name))] = $eRow;
            if (!empty($eRow->phone)) $empByPhone[trim($eRow->phone)] = $eRow;
        }

        $users = $usersQuery->get()
            ->map(function ($user) use (&$recapBpjs, $empByEmail, $empByName, $empByPhone) {
                $payroll = $user->payrolls->first();
                $isPaid = $payroll && $payroll->status === 'paid';

                $rawBaseSalary = (float) $user->base_salary;
                $emp = $user->employee
                    ?: ($empByEmail[strtolower(trim((string) $user->email))] ?? null)
                    ?: ($empByName[strtolower(trim((string) $user->name))] ?? null)
                    ?: (!empty($user->phone) ? ($empByPhone[trim((string) $user->phone)] ?? null) : null);
                if ($rawBaseSalary <= 0) {
                    if ($emp && (float) $emp->base_salary > 0) {
                        $rawBaseSalary = (float) $emp->base_salary;
                        $user->update(['base_salary' => $rawBaseSalary]);
                    }
                } elseif ($emp && (float) $emp->base_salary <= 0) {
                    $emp->update(['base_salary' => $rawBaseSalary]);
                }

                $isStaffActive = $user->is_active && (!$emp || $emp->status !== 'resigned');
                $baseSalary = $isPaid ? (float) $payroll->base_salary : ($isStaffActive ? $rawBaseSalary : 0);

                if ($isPaid) {
                    $matchedByPayroll = $user->incentives->where('payroll_id', $payroll->id);
                    if ($matchedByPayroll->isNotEmpty()) {
                        $relevantIncentives = $matchedByPayroll;
                    } elseif ((float) $payroll->total_incentive > 0) {
                        $relevantIncentives = $user->incentives->filter(function ($inc) {
                            $ref = (string) ($inc->reference_id ?? '');
                            $payoutMode = (string) ($inc->payout_mode ?? 'payroll');
                            return $inc->status === 'paid'
                                && is_null($inc->payroll_id)
                                && is_null($inc->expense_id ?? null)
                                && $payoutMode !== 'immediate'
                                && !str_starts_with($ref, 'exp_');
                        });
                    } else {
                        $relevantIncentives = collect();
                    }

                    if ($relevantIncentives->isNotEmpty()) {
                        $totalManual = (float) $relevantIncentives->where('type', 'manual')->sum('amount');
                        $totalAuto = (float) $relevantIncentives->where('type', '!=', 'manual')->sum('amount');
                    } else {
                        $totalAuto = (float) $payroll->total_incentive;
                        $totalManual = 0;
                    }
                    $totalIncentive = (float) $payroll->total_incentive;

                    $matchedDedByPayroll = $user->deductions->where('payroll_id', $payroll->id);
                    if ($matchedDedByPayroll->isNotEmpty()) {
                        $relevantDeductions = $matchedDedByPayroll;
                    } elseif ((float) $payroll->total_deduction > 0) {
                        $relevantDeductions = $user->deductions->filter(function ($ded) {
                            return $ded->status === 'applied' && is_null($ded->payroll_id);
                        });
                    } else {
                        $relevantDeductions = collect();
                    }
                    $finalDeduction = (float) $payroll->total_deduction;
                } else {
                    $pendingIncentives = $user->incentives->where('status', 'pending');
                    $totalManual = (float) $pendingIncentives->where('type', 'manual')->sum('amount');
                    $totalAuto = (float) $pendingIncentives->where('type', '!=', 'manual')->sum('amount');
                    $totalIncentive = $totalAuto + $totalManual;

                    $pendingDeductions = $user->deductions->where('status', 'pending');
                    $finalDeduction = (float) $pendingDeductions->sum('amount');
                    $relevantIncentives = $pendingIncentives;
                    $relevantDeductions = $pendingDeductions;
                }

                $attendanceDeduction = (float) $relevantDeductions->filter(function($d) {
                    $ref = $d->reference_id ?? '';
                    return str_starts_with($ref, 'ATT_') || str_starts_with($ref, 'SPECIAL_DED_');
                })->sum('amount');
                $kasbonDeduction = max(0, $finalDeduction - $attendanceDeduction);

                // Hitung / Ambil rincian BPJS
                if ($isPaid) {
                    $bpjs = [
                        'has_kesehatan' => (bool) $user->bpjs_kesehatan,
                        'has_tk' => (bool) $user->bpjs_ketenagakerjaan,
                        'kesehatan_no' => $user->bpjs_kesehatan_no,
                        'tk_no' => $user->bpjs_tk_no,
                        'kesehatan_employee' => (float) ($payroll->bpjs_kesehatan_employee ?? 0),
                        'kesehatan_company' => (float) ($payroll->bpjs_kesehatan_company ?? 0),
                        'tk_jht_employee' => (float) ($payroll->bpjs_tk_jht_employee ?? 0),
                        'tk_jht_company' => (float) ($payroll->bpjs_tk_jht_company ?? 0),
                        'tk_jp_employee' => (float) ($payroll->bpjs_tk_jp_employee ?? 0),
                        'tk_jp_company' => (float) ($payroll->bpjs_tk_jp_company ?? 0),
                        'tk_jkk_company' => (float) ($payroll->bpjs_tk_jkk_company ?? 0),
                        'tk_jkm_company' => (float) ($payroll->bpjs_tk_jkm_company ?? 0),
                        'total_employee' => (float) ($payroll->total_bpjs_employee ?? 0),
                        'total_company' => (float) ($payroll->total_bpjs_company ?? 0),
                        'grand_total_bpjs' => (float) (($payroll->total_bpjs_employee ?? 0) + ($payroll->total_bpjs_company ?? 0)),
                    ];
                    $netSalary = (float) $payroll->net_salary;
                } else {
                    $bpjs = self::calculateBpjs($user, $baseSalary);
                    $netSalary = max(0, $baseSalary + $totalIncentive - $finalDeduction - $bpjs['total_employee']);
                }

                // Akumulasi rekap
                if ($user->bpjs_kesehatan) {
                    $recapBpjs['enrolled_kesehatan_count']++;
                    $recapBpjs['total_kesehatan_employee'] += $bpjs['kesehatan_employee'];
                    $recapBpjs['total_kesehatan_company'] += $bpjs['kesehatan_company'];
                }
                if ($user->bpjs_ketenagakerjaan) {
                    $recapBpjs['enrolled_tk_count']++;
                    $recapBpjs['total_tk_employee'] += ($bpjs['tk_jht_employee'] + $bpjs['tk_jp_employee']);
                    $recapBpjs['total_tk_company'] += ($bpjs['tk_jht_company'] + $bpjs['tk_jp_company'] + $bpjs['tk_jkk_company'] + $bpjs['tk_jkm_company']);
                }
                $recapBpjs['total_deducted_employee'] += $bpjs['total_employee'];
                $recapBpjs['total_contributed_company'] += $bpjs['total_company'];
                $recapBpjs['grand_total_payable'] += $bpjs['grand_total_bpjs'];

                $bankName = $user->bank_name ?: ($emp ? $emp->bank_name : null);
                $bankAccountNumber = $user->bank_account_number ?: ($emp ? $emp->bank_account_number : null);
                $bankAccountHolder = $user->bank_account_holder ?: ($emp && !empty($emp->bank_account_holder) ? $emp->bank_account_holder : $user->name);

                if ($emp && !empty($emp->bank_name) && empty($user->bank_name)) {
                    $user->update([
                        'bank_name' => $emp->bank_name,
                        'bank_account_number' => $emp->bank_account_number,
                        'bank_account_holder' => $bankAccountHolder,
                    ]);
                }

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'phone' => $user->phone ?: ($emp ? $emp->phone : null),
                    'role' => $user->role,
                    'is_staff_active' => $isStaffActive,
                    'is_disbursable' => $isPaid || $baseSalary > 0 || $totalIncentive > 0 || $finalDeduction > 0,
                    'area_name' => $user->area ? $user->area->name : ($emp && $emp->area ? $emp->area->name : 'Kantor Pusat'),
                    'employee_code' => $emp && !empty($emp->code) ? $emp->code : ('EMP-' . str_pad($user->id, 4, '0', STR_PAD_LEFT)),
                    'position_name' => ($emp && !empty($emp->position)) ? (is_object($emp->position) ? ($emp->position->name ?? ucfirst($user->role)) : (string) $emp->position) : ($user->job_position ?? ucfirst($user->role)),
                    'join_date' => $emp && $emp->join_date ? $emp->join_date->format('d M Y') : ($user->created_at ? $user->created_at->format('d M Y') : null),
                    'base_salary' => $baseSalary,
                    'auto_incentive_rate' => (float) $user->incentive_rate,
                    'total_auto_incentive' => $totalAuto,
                    'total_manual_incentive' => $totalManual,
                    'total_incentive' => $totalIncentive,
                    'total_deduction' => $finalDeduction,
                    'attendance_deduction' => $attendanceDeduction,
                    'kasbon_deduction' => $kasbonDeduction,
                    'bpjs' => $bpjs,
                    'net_salary' => $netSalary,
                    'is_paid' => $isPaid,
                    'payment_date' => $isPaid ? $payroll->payment_date : null,
                    'bank_name' => $bankName,
                    'bank_account_number' => $bankAccountNumber,
                    'bank_account_holder' => $bankAccountHolder,
                    'bpjs_kesehatan' => (bool) $user->bpjs_kesehatan,
                    'bpjs_kesehatan_no' => $user->bpjs_kesehatan_no,
                    'bpjs_ketenagakerjaan' => (bool) $user->bpjs_ketenagakerjaan,
                    'bpjs_tk_no' => $user->bpjs_tk_no,
                    'disbursement_channel' => $payroll ? ($payroll->disbursement_channel ?? 'manual') : 'manual',
                    'disbursement_id' => $payroll ? ($payroll->disbursement_id ?? null) : null,
                    'disbursement_status' => $payroll ? ($payroll->disbursement_status ?? null) : null,
                    'disbursement_error' => $payroll ? ($payroll->disbursement_error ?? null) : null,
                    'incentives_list' => $relevantIncentives->values()->toArray(),
                    'deductions_list' => $relevantDeductions->values()->toArray()
                ];
            })
            ->sort(function ($a, $b) {
                // Tampilkan karyawan yang memiliki komponen gaji/insentif lebih dulu, baru akun placeholder Rp 0 di bagian bawah
                $aDisb = !empty($a['is_disbursable']) ? 1 : 0;
                $bDisb = !empty($b['is_disbursable']) ? 1 : 0;
                if ($bDisb !== $aDisb) return $bDisb <=> $aDisb;

                $aAct = !empty($a['is_staff_active']) ? 1 : 0;
                $bAct = !empty($b['is_staff_active']) ? 1 : 0;
                if ($bAct !== $aAct) return $bAct <=> $aAct;

                return strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
            })
            ->values();

        $categories = \App\Models\PayrollCategory::where('is_active', true)->get();
        $xenditService = new \App\Services\XenditDisbursementService();
        $flipService = new \App\Services\FlipDisbursementService();
        $duitkuService = new \App\Services\DuitkuDisbursementService();

        $activeProvider = Setting::ownForActiveCompany('active_disbursement_provider', 'none') ?: 'none';
        if ($activeProvider === 'none') {
            if ($flipService->isEnabled()) {
                $activeProvider = 'flip';
            } elseif ($xenditService->isEnabled()) {
                $activeProvider = 'xendit';
            } elseif ($duitkuService->isEnabled()) {
                $activeProvider = 'duitku';
            }
        }

        return Inertia::render('Payroll/Index', [
            'month' => $month,
            'year' => $year,
            'users' => $users,
            'settings' => [
                'disbursement_date' => $disbursementDate,
                ...$bpjsSettings,
            ],
            'activeProvider' => $activeProvider,
            'flipConfig' => $flipService->getConfig(),
            'xenditConfig' => $xenditService->getConfig(),
            'duitkuConfig' => $duitkuService->getConfig(),
            'disbursementConfig' => [
                'active_provider' => $activeProvider,
                'flip' => $flipService->getConfig(),
                'xendit' => $xenditService->getConfig(),
                'duitku' => $duitkuService->getConfig(),
            ],
            'recapBpjs' => $recapBpjs,
            'payrollCategories' => $categories
        ]);
    }

    /**
     * Update Pengaturan Tanggal Pencairan & Tarif BPJS
     */
    public function updateSettings(Request $request)
    {
        $authUser = auth()->user();
        if (!$authUser->isAdmin() && !$authUser->hasRole('admin') && !$authUser->can('payroll_btn_settings_bpjs')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah pengaturan payroll & BPJS.');
        }

        $request->validate([
            'disbursement_date' => 'nullable|integer|min:1|max:31',
            'bpjs_kesehatan_employee_pct' => 'nullable|numeric|min:0|max:100',
            'bpjs_kesehatan_company_pct' => 'nullable|numeric|min:0|max:100',
            'bpjs_tk_jht_employee_pct' => 'nullable|numeric|min:0|max:100',
            'bpjs_tk_jht_company_pct' => 'nullable|numeric|min:0|max:100',
            'bpjs_tk_jp_employee_pct' => 'nullable|numeric|min:0|max:100',
            'bpjs_tk_jp_company_pct' => 'nullable|numeric|min:0|max:100',
            'bpjs_tk_jkk_company_pct' => 'nullable|numeric|min:0|max:100',
            'bpjs_tk_jkm_company_pct' => 'nullable|numeric|min:0|max:100',
        ]);

        if ($request->has('disbursement_date')) {
            Setting::setForActiveCompany('payroll_disbursement_date', $request->disbursement_date);
            Setting::setForActiveCompany('payroll_payment_date', $request->disbursement_date);
        }
        if ($request->has('bpjs_kesehatan_employee_pct')) {
            Setting::setForActiveCompany('bpjs_kesehatan_employee_pct', $request->bpjs_kesehatan_employee_pct);
        }
        if ($request->has('bpjs_kesehatan_company_pct')) {
            Setting::setForActiveCompany('bpjs_kesehatan_company_pct', $request->bpjs_kesehatan_company_pct);
        }
        if ($request->has('bpjs_tk_jht_employee_pct')) {
            Setting::setForActiveCompany('bpjs_tk_jht_employee_pct', $request->bpjs_tk_jht_employee_pct);
        }
        if ($request->has('bpjs_tk_jht_company_pct')) {
            Setting::setForActiveCompany('bpjs_tk_jht_company_pct', $request->bpjs_tk_jht_company_pct);
        }
        if ($request->has('bpjs_tk_jp_employee_pct')) {
            Setting::setForActiveCompany('bpjs_tk_jp_employee_pct', $request->bpjs_tk_jp_employee_pct);
        }
        if ($request->has('bpjs_tk_jp_company_pct')) {
            Setting::setForActiveCompany('bpjs_tk_jp_company_pct', $request->bpjs_tk_jp_company_pct);
        }
        if ($request->has('bpjs_tk_jkk_company_pct')) {
            Setting::setForActiveCompany('bpjs_tk_jkk_company_pct', $request->bpjs_tk_jkk_company_pct);
        }
        if ($request->has('bpjs_tk_jkm_company_pct')) {
            Setting::setForActiveCompany('bpjs_tk_jkm_company_pct', $request->bpjs_tk_jkm_company_pct);
        }

        // Xendit & Duitku Auto Transfer Settings (Super Admin Holding atau pemilik izin Pengaturan Payroll)
        if ($authUser->isSuperAdmin() || $authUser->can('menu_settings_payroll')) {
            if ($request->has('xendit_disbursement_enabled')) {
                Setting::setForActiveCompany('xendit_disbursement_enabled', $request->boolean('xendit_disbursement_enabled') ? '1' : '0');
            }
            if ($request->has('xendit_secret_key')) {
                Setting::setForActiveCompany('xendit_secret_key', $request->xendit_secret_key ?? '');
            }
            if ($request->has('xendit_webhook_token')) {
                Setting::setForActiveCompany('xendit_webhook_token', $request->xendit_webhook_token ?? '');
            }
            if ($request->has('xendit_auto_disburse_on_approve')) {
                Setting::setForActiveCompany('xendit_auto_disburse_on_approve', $request->boolean('xendit_auto_disburse_on_approve') ? '1' : '0');
            }

            if ($request->has('duitku_disbursement_enabled')) {
                Setting::setForActiveCompany('duitku_disbursement_enabled', $request->boolean('duitku_disbursement_enabled') ? '1' : '0');
            }
            if ($request->has('duitku_merchant_code')) {
                Setting::setForActiveCompany('duitku_merchant_code', $request->duitku_merchant_code ?? '');
            }
            if ($request->has('duitku_api_key')) {
                Setting::setForActiveCompany('duitku_disbursement_api_key', $request->duitku_api_key ?? '');
            }
            if ($request->has('duitku_auto_disburse_on_approve')) {
                Setting::setForActiveCompany('duitku_auto_disburse_on_approve', $request->boolean('duitku_auto_disburse_on_approve') ? '1' : '0');
            }
        }

        return back()->with('success', 'Pengaturan penggajian & tarif BPJS berhasil disimpan.');
    }

    /**
     * Update Pengaturan BPJS & Bank Rekening per Karyawan
     */
    public function updateBpjsBank(Request $request, User $user)
    {
        $authUser = auth()->user();
        if (!$authUser->isAdmin() && !$authUser->hasRole('admin') && !$authUser->can('payroll_btn_settings_bpjs') && !$authUser->can('payroll_manage') && !$authUser->can('payroll_btn_update_bpjs_bank')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah data Gaji, BPJS & Bank.');
        }
        $this->authorizeTargetCompanyUser($user);

        $validated = $request->validate([
            'base_salary' => 'nullable|numeric|min:0',
            'incentive_rate' => 'nullable|numeric|min:0',
            'bpjs_kesehatan' => 'nullable|boolean',
            'bpjs_kesehatan_no' => 'nullable|string|max:50',
            'bpjs_ketenagakerjaan' => 'nullable|boolean',
            'bpjs_tk_no' => 'nullable|string|max:50',
            'bank_name' => 'nullable|string|max:50',
            'bank_account_number' => 'nullable|string|max:50',
            'bank_account_holder' => 'nullable|string|max:100',
        ]);

        $updateData = [
            'bpjs_kesehatan' => $request->boolean('bpjs_kesehatan'),
            'bpjs_kesehatan_no' => $request->input('bpjs_kesehatan_no'),
            'bpjs_ketenagakerjaan' => $request->boolean('bpjs_ketenagakerjaan'),
            'bpjs_tk_no' => $request->input('bpjs_tk_no'),
            'bank_name' => $request->input('bank_name'),
            'bank_account_number' => $request->input('bank_account_number'),
            'bank_account_holder' => $request->input('bank_account_holder'),
        ];

        if ($request->has('base_salary')) {
            $updateData['base_salary'] = (float) $request->input('base_salary', 0);
        }
        if ($request->has('incentive_rate')) {
            $updateData['incentive_rate'] = (float) $request->input('incentive_rate', 0);
        }

        $user->update($updateData);

        // Sinkronkan ke data Employee HR jika ada (bungkus orWhere agar CompanyScope tetap berlaku)
        $emp = $user->employee ?: \App\Models\Employee::where(function ($q) use ($user) {
            $q->where('email', $user->email)
              ->orWhere('name', $user->name);
            if (!empty($user->phone)) {
                $q->orWhere('phone', $user->phone);
            }
        })->first();
        if ($emp) {
            $empUpdate = [];
            if ($request->has('base_salary')) {
                $empUpdate['base_salary'] = (float) $request->input('base_salary', 0);
            }
            if ($request->has('bank_name')) $empUpdate['bank_name'] = $request->input('bank_name');
            if ($request->has('bank_account_number')) $empUpdate['bank_account_number'] = $request->input('bank_account_number');
            if ($request->has('bank_account_holder')) $empUpdate['bank_account_holder'] = $request->input('bank_account_holder');
            if (!empty($empUpdate)) {
                $emp->update($empUpdate);
            }
        }

        return back()->with('success', "Data Gaji Pokok, BPJS & Rekening untuk {$user->name} berhasil diperbarui.");
    }

    /**
     * Tambah Insentif Manual
     */
    public function storeIncentive(Request $request, User $user)
    {
        $authUser = auth()->user();
        if (!$authUser->isAdmin() && !$authUser->hasRole('admin') && !$authUser->can('payroll_incentives')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menambah insentif.');
        }
        $this->authorizeTargetCompanyUser($user);

        if ($user->isExemptFromAttendanceAndPayroll()) {
            return back()->with('error', 'Akun Toko dan Demo tidak diberlakukan penggajian atau insentif.');
        }

        $date = $request->input('incentive_date', $request->input('date', now()->toDateString()));
        $request->merge(['incentive_date' => $date]);

        $request->validate([
            'amount' => 'required|numeric|min:1',
            'description' => 'required|string|max:255',
            'incentive_date' => 'required|date'
        ]);

        Incentive::create([
            'company_id' => (int) ($user->company_id ?: $this->activeCompanyId()),
            'user_id' => $user->id,
            'amount' => $request->amount,
            'type' => 'manual',
            'description' => $request->description,
            'incentive_date' => $request->incentive_date,
            'status' => 'pending'
        ]);

        return back()->with('success', 'Insentif manual berhasil ditambahkan untuk ' . $user->name);
    }
    
    /**
     * Hapus Insentif Manual
     */
    public function destroyIncentive(Incentive $incentive)
    {
        $authUser = auth()->user();
        if (!$authUser->isAdmin() && !$authUser->hasRole('admin') && !$authUser->can('payroll_incentives') && !$authUser->can('payroll_incentives_delete') && !$authUser->can('payroll_manage')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus insentif.');
        }

        $targetUser = User::find($incentive->user_id);
        if ($targetUser) {
            $this->authorizeTargetCompanyUser($targetUser);
        }

        if ($incentive->status === 'paid') {
            return back()->with('error', 'Tidak bisa menghapus insentif yang sudah dicairkan.');
        }
        $id = $incentive->id;
        $incentive->delete();
        \App\Models\TargetMarketLog::where('incentive_id', $id)->update([
            'status' => 'approved',
            'incentive_id' => null,
        ]);
        return back()->with('success', 'Insentif berhasil dihapus.');
    }

    /**
     * Tambah Potongan Manual
     */
    public function storeDeduction(Request $request, User $user)
    {
        $authUser = auth()->user();
        if (!$authUser->isAdmin() && !$authUser->hasRole('admin') && !$authUser->can('payroll_incentives') && !$authUser->can('payroll_deductions') && !$authUser->can('payroll_manage')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menambah potongan.');
        }
        $this->authorizeTargetCompanyUser($user);

        if ($user->isExemptFromAttendanceAndPayroll()) {
            return back()->with('error', 'Akun Toko dan Demo tidak diberlakukan penggajian atau potongan.');
        }

        $date = $request->input('deduction_date', $request->input('date', now()->toDateString()));
        $request->merge(['deduction_date' => $date]);

        $request->validate([
            'amount' => 'required|numeric|min:1',
            'description' => 'required|string|max:255',
            'deduction_date' => 'required|date'
        ]);

        \App\Models\Deduction::create([
            'company_id' => (int) ($user->company_id ?: $this->activeCompanyId()),
            'user_id' => $user->id,
            'amount' => $request->amount,
            'type' => 'manual',
            'description' => $request->description,
            'deduction_date' => $request->deduction_date,
            'status' => 'pending'
        ]);

        return back()->with('success', 'Potongan berhasil ditambahkan untuk ' . $user->name);
    }
    
    /**
     * Hapus Potongan Manual
     */
    public function destroyDeduction(\App\Models\Deduction $deduction)
    {
        $authUser = auth()->user();
        if (!$authUser->isAdmin() && !$authUser->hasRole('admin') && !$authUser->can('payroll_incentives') && !$authUser->can('payroll_incentives_delete') && !$authUser->can('payroll_deductions') && !$authUser->can('payroll_manage')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus potongan.');
        }

        $targetUser = User::find($deduction->user_id);
        if ($targetUser) {
            $this->authorizeTargetCompanyUser($targetUser);
        }

        if ($deduction->status === 'applied') {
            return back()->with('error', 'Tidak bisa menghapus potongan yang sudah dicairkan.');
        }
        $deduction->delete();
        return back()->with('success', 'Potongan berhasil dihapus.');
    }

    /**
     * Cairkan Gaji Tunggal Karyawan (Disbursement)
     */
    public function disburse(Request $request, User $user)
    {
        $authUser = auth()->user();
        if (!$authUser->isAdmin() && !$authUser->hasRole('admin') && !$authUser->can('payroll_disburse')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mencairkan gaji.');
        }
        $this->authorizeTargetCompanyUser($user);

        if ($user->isExemptFromAttendanceAndPayroll()) {
            return back()->with('error', 'Akun Toko dan Demo tidak diberlakukan penggajian.');
        }

        $month = (int) $request->get('month', now()->month);
        $year = (int) $request->get('year', now()->year);
        $monthStr = sprintf('%04d-%02d', $year, $month);

        // Auto-Sync sebelum pencairan gaji individu
        try {
            \App\Services\TargetMarketService::syncToPayroll($month, $year);
            \App\Services\AttendanceCalculatorService::syncMonthlyToPayroll($monthStr);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("[Payroll Disburse Auto-Sync] " . $e->getMessage());
        }

        DB::beginTransaction();
        try {
            // Lock record payroll & item pending di dalam transaksi untuk cegah double-disburse
            $existing = Payroll::where('user_id', $user->id)->where('month', $month)->where('year', $year)->lockForUpdate()->first();
            if ($existing && $existing->status === 'paid') {
                DB::rollBack();
                return back()->with('error', 'Gaji untuk periode ini sudah dicairkan sebelumnya.');
            }

            // Get all pending incentives for this month
            $pendingIncentivesQuery = Incentive::where('user_id', $user->id)
                ->whereMonth('incentive_date', $month)
                ->whereYear('incentive_date', $year)
                ->where('status', 'pending')
                ->lockForUpdate();

            // Komisi bulanan & upline affiliate karyawan mulai berlaku penuh sejak November 2026 (hanya Oktober 2026 yang dikecualikan)
            if ($month == 10 && $year == 2026) {
                $pendingIncentivesQuery->where(function($affQ) {
                    $affQ->whereNull('reference_id')
                        ->orWhere(function($sq) {
                            $sq->where('reference_id', 'not like', 'aff_monthly_%')
                               ->where('reference_id', 'not like', 'aff_upline_1_%')
                               ->where('reference_id', 'not like', 'aff_upline_2_%');
                        });
                });
            }

            $pendingIncentives = $pendingIncentivesQuery->get();

            // Get all pending deductions for this month
            $pendingDeductions = \App\Models\Deduction::where('user_id', $user->id)
                ->whereMonth('deduction_date', $month)
                ->whereYear('deduction_date', $year)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->get();

            $totalIncentive = (float) $pendingIncentives->sum('amount');
            $totalDeduction = (float) $pendingDeductions->sum('amount');

            // Hitung Gaji Pokok & BPJS
            $rawBaseSalary = (float) $user->base_salary;
            $emp = $user->employee ?: \App\Models\Employee::where(function($q) use ($user) {
                    $q->where('email', $user->email)
                      ->orWhere('name', $user->name);
                    if (!empty($user->phone)) {
                        $q->orWhere('phone', $user->phone);
                    }
                })
                ->first();
            if ($rawBaseSalary <= 0) {
                if ($emp && (float) $emp->base_salary > 0) {
                    $rawBaseSalary = (float) $emp->base_salary;
                    $user->update(['base_salary' => $rawBaseSalary]);
                }
            } elseif ($emp && (float) $emp->base_salary <= 0) {
                $emp->update(['base_salary' => $rawBaseSalary]);
            }
            $isStaffActive = $user->is_active && (!$emp || $emp->status !== 'resigned');
            $baseSalary = $isStaffActive ? $rawBaseSalary : 0;

            if ($baseSalary <= 0 && $pendingIncentives->isEmpty() && $pendingDeductions->isEmpty()) {
                DB::rollBack();
                return back()->with('error', "Tidak dapat mencairkan gaji untuk {$user->name} karena belum memiliki gaji pokok, insentif, maupun potongan pada periode ini.");
            }

            $bpjs = self::calculateBpjs($user, $baseSalary);
            $netSalary = max(0, $baseSalary + $totalIncentive - $totalDeduction - $bpjs['total_employee']);

            $bpjsNotes = [];
            if ($bpjs['total_employee'] > 0) {
                $bpjsNotes[] = "Potong BPJS: Rp " . number_format($bpjs['total_employee'], 0, ',', '.');
            }
            if ($bpjs['total_company'] > 0) {
                $bpjsNotes[] = "Tunjangan BPJS Perusahaan: Rp " . number_format($bpjs['total_company'], 0, ',', '.');
            }
            $bpjsNotesStr = !empty($bpjsNotes) ? " [" . implode(' | ', $bpjsNotes) . "]" : "";

            // 1. Create Expense (Buku Kas Umum) - Metode Akrual
            // Catat pengeluaran kas pada akhir bulan periode gaji (misal 31 Okt) agar Laba Rugi periode kerja akurat
            $periodEnd = Carbon::create($year, $month, 1)->endOfMonth()->endOfDay();
            $expenseDate = $periodEnd->isPast() ? $periodEnd->toDateString() : now()->toDateString();

            $expenseCompanyId = (int) ($user->company_id ?: $this->activeCompanyId());
            $expense = Expense::create([
                'company_id' => $expenseCompanyId,
                'amount' => $netSalary,
                'description' => "Pencairan Gaji & Insentif - {$user->name} (Periode: " . str_pad($month, 2, '0', STR_PAD_LEFT) . "/{$year}) | Transfer: " . now()->format('d/m/Y') . "{$bpjsNotesStr}",
                'expense_date' => $expenseDate,
                'user_id' => auth()->id()
            ]);

            // 2. Create/Update Payroll
            $payroll = Payroll::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'month' => $month,
                    'year' => $year
                ],
                [
                    'company_id' => $expenseCompanyId,
                    'base_salary' => $baseSalary,
                    'total_incentive' => $totalIncentive,
                    'total_deduction' => $totalDeduction,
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
                    'status' => 'paid',
                    'payment_date' => now(),
                    'expense_id' => $expense->id,
                    'notes' => 'Cair otomatis via sistem' . $bpjsNotesStr,
                    'disbursement_channel' => 'manual',
                ]
            );

            // 3. Mark Incentives as Paid and link to Payroll
            foreach ($pendingIncentives as $inc) {
                $inc->update([
                    'status' => 'paid',
                    'payroll_id' => $payroll->id
                ]);
            }

            // 4. Mark Deductions as Applied and link to Payroll
            foreach ($pendingDeductions as $ded) {
                $ded->update([
                    'status' => 'applied',
                    'payroll_id' => $payroll->id
                ]);
            }

            // 5. Cek opsi Auto Transfer via Flip, Xendit, atau Duitku
            $flipService = new \App\Services\FlipDisbursementService();
            $xenditService = new \App\Services\XenditDisbursementService();
            $duitkuService = new \App\Services\DuitkuDisbursementService();

            $activeProvider = Setting::ownForActiveCompany('active_disbursement_provider', 'none') ?: 'none';
            $requestedProvider = $request->input('provider');
            if ($request->boolean('use_flip')) $requestedProvider = 'flip';
            if ($request->boolean('use_xendit')) $requestedProvider = 'xendit';
            if ($request->boolean('use_duitku')) $requestedProvider = 'duitku';

            $provider = $requestedProvider ?: $activeProvider;
            $autoDisburseMsg = '';

            if ($provider === 'flip' && $netSalary > 0) {
                $shouldDisburseFlip = $request->boolean('use_flip') || ($flipService->isEnabled() && Setting::ownForActiveCompany('flip_auto_disburse_on_approve') === '1') || $request->filled('provider');
                if ($shouldDisburseFlip && $flipService->isEnabled()) {
                    $flipResult = $flipService->disbursePayroll(
                        $payroll,
                        $user,
                        $netSalary,
                        "Gaji {$user->name} Periode " . str_pad($month, 2, '0', STR_PAD_LEFT) . "/{$year}"
                    );

                    if ($flipResult['status'] === 'error') {
                        DB::rollBack();
                        return back()->with('error', "Gagal Auto Transfer Flip: " . $flipResult['message']);
                    }

                    $autoDisburseMsg = " | Auto Transfer Flip Berhasil ({$flipResult['disbursement_status']}) Ref ID: {$flipResult['disbursement_id']}";
                }
            } elseif ($provider === 'xendit' && $netSalary > 0) {
                $shouldDisburseXendit = $request->boolean('use_xendit') || ($xenditService->isEnabled() && Setting::ownForActiveCompany('xendit_auto_disburse_on_approve') === '1') || $request->filled('provider');
                if ($shouldDisburseXendit && $xenditService->isEnabled()) {
                    $xenditResult = $xenditService->disbursePayroll(
                        $payroll,
                        $user,
                        $netSalary,
                        "Gaji {$user->name} Periode " . str_pad($month, 2, '0', STR_PAD_LEFT) . "/{$year}"
                    );

                    if ($xenditResult['status'] === 'error') {
                        DB::rollBack();
                        return back()->with('error', "Gagal Auto Transfer Xendit: " . $xenditResult['message']);
                    }

                    $autoDisburseMsg = " | Auto Transfer Xendit Berhasil ({$xenditResult['disbursement_status']}) Ref: {$xenditResult['disbursement_id']}";
                }
            } elseif ($provider === 'duitku' && $netSalary > 0) {
                $shouldDisburseDuitku = $request->boolean('use_duitku') || ($duitkuService->isEnabled() && Setting::ownForActiveCompany('duitku_auto_disburse_on_approve') === '1') || $request->filled('provider');
                if ($shouldDisburseDuitku && $duitkuService->isEnabled()) {
                    $duitkuResult = $duitkuService->disbursePayroll(
                        $payroll,
                        $user,
                        $netSalary,
                        "Gaji {$user->name} Periode " . str_pad($month, 2, '0', STR_PAD_LEFT) . "/{$year}"
                    );

                    if ($duitkuResult['status'] === 'error') {
                        DB::rollBack();
                        return back()->with('error', "Gagal Auto Transfer Duitku: " . $duitkuResult['message']);
                    }

                    $autoDisburseMsg = " | Auto Transfer Duitku Berhasil ({$duitkuResult['disbursement_status']}) Ref: {$duitkuResult['disbursement_id']}";
                }
            }

            DB::commit();
            return back()->with('success', "Gaji {$user->name} berhasil dicairkan (Net: Rp " . number_format($netSalary, 0, ',', '.') . "){$autoDisburseMsg}. Pengeluaran otomatis dicatat di Buku Kas.");
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal mencairkan gaji: ' . $e->getMessage());
        }
    }

    /**
     * Cairkan Gaji Seluruh Karyawan Sekaligus (Batch Disbursement)
     */
    public function disburseAll(Request $request)
    {
        $authUser = auth()->user();
        $isSuperAdmin = $authUser && ($authUser->isAdmin() || $authUser->hasRole('admin'));
        if (!$isSuperAdmin && !$authUser->can('payroll_disburse') && !$authUser->can('payroll_disburse_all')) {
            abort(403, 'Anda tidak memiliki hak akses untuk mencairkan gaji massal.');
        }

        $month = (int) $request->get('month', now()->month);
        $year = (int) $request->get('year', now()->year);
        $monthStr = sprintf('%04d-%02d', $year, $month);

        // Auto-Sync sebelum pencairan seluruh gaji
        try {
            \App\Services\TargetMarketService::syncToPayroll($month, $year);
            \App\Services\AttendanceCalculatorService::syncMonthlyToPayroll($monthStr);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("[Payroll DisburseAll Auto-Sync] " . $e->getMessage());
        }

        $usersQuery = User::forCurrentCompany()->where(function($q) use ($month, $year) {
                $q->where('is_active', true)
                  ->orWhereHas('incentives', function($iq) use ($month, $year) {
                      $iq->where('status', 'pending')
                         ->whereMonth('incentive_date', $month)
                         ->whereYear('incentive_date', $year);
                  })
                  ->orWhereHas('payrolls', function($pq) use ($month, $year) {
                      $pq->where('month', $month)
                         ->where('year', $year);
                  });
            });
        self::applyStaffPayrollScope($usersQuery);
        if (!$isSuperAdmin && !$authUser->can('payroll_view_all')) {
            if ($authUser->can('payroll_view_area')) {
                $accessibleAreas = method_exists($authUser, 'getAccessibleAreaIds')
                    ? array_values(array_filter(array_map('intval', $authUser->getAccessibleAreaIds())))
                    : ($authUser->area_id ? [(int) $authUser->area_id] : []);
                if (!empty($accessibleAreas)) {
                    $usersQuery->whereIn('area_id', $accessibleAreas);
                } else {
                    $usersQuery->where('id', $authUser->id);
                }
            } else {
                // Tanpa scope semua/area: hanya boleh mencairkan gaji dirinya sendiri (selaras dengan index())
                $usersQuery->where('id', $authUser->id);
            }
        }
        $users = $usersQuery->get();
        $disbursedCount = 0;
        $totalNetDisbursed = 0;

        $flipService = new \App\Services\FlipDisbursementService();
        $xenditService = new \App\Services\XenditDisbursementService();
        $duitkuService = new \App\Services\DuitkuDisbursementService();

        $activeProvider = Setting::ownForActiveCompany('active_disbursement_provider', 'none') ?: 'none';
        $requestedProvider = $request->input('provider');
        if ($request->boolean('use_flip')) $requestedProvider = 'flip';
        if ($request->boolean('use_xendit')) $requestedProvider = 'xendit';
        if ($request->boolean('use_duitku')) $requestedProvider = 'duitku';

        $provider = $requestedProvider ?: $activeProvider;

        $shouldUseFlip = ($provider === 'flip') && ($request->boolean('use_flip') || ($flipService->isEnabled() && Setting::ownForActiveCompany('flip_auto_disburse_on_approve') === '1') || $request->filled('provider'));
        $shouldUseXendit = ($provider === 'xendit') && ($request->boolean('use_xendit') || ($xenditService->isEnabled() && Setting::ownForActiveCompany('xendit_auto_disburse_on_approve') === '1') || $request->filled('provider'));
        $shouldUseDuitku = ($provider === 'duitku') && ($request->boolean('use_duitku') || ($duitkuService->isEnabled() && Setting::ownForActiveCompany('duitku_auto_disburse_on_approve') === '1') || $request->filled('provider'));

        $transferredCount = 0;
        $transferErrors = [];

        foreach ($users as $user) {
            DB::beginTransaction();
            try {
                $existing = Payroll::where('user_id', $user->id)->where('month', $month)->where('year', $year)->lockForUpdate()->first();
                if ($existing && $existing->status === 'paid') {
                    DB::rollBack();
                    continue;
                }

                $pendingIncentivesQuery = Incentive::where('user_id', $user->id)
                    ->whereMonth('incentive_date', $month)
                    ->whereYear('incentive_date', $year)
                    ->where('status', 'pending')
                    ->lockForUpdate();

                // Komisi bulanan & upline affiliate karyawan mulai berlaku penuh sejak November 2026 (hanya Oktober 2026 yang dikecualikan)
                if ($month == 10 && $year == 2026) {
                    $pendingIncentivesQuery->where(function($affQ) {
                        $affQ->whereNull('reference_id')
                            ->orWhere(function($sq) {
                                $sq->where('reference_id', 'not like', 'aff_monthly_%')
                                   ->where('reference_id', 'not like', 'aff_upline_1_%')
                                   ->where('reference_id', 'not like', 'aff_upline_2_%');
                            });
                    });
                }

                $pendingIncentives = $pendingIncentivesQuery->get();

                $pendingDeductions = \App\Models\Deduction::where('user_id', $user->id)
                    ->whereMonth('deduction_date', $month)
                    ->whereYear('deduction_date', $year)
                    ->where('status', 'pending')
                    ->lockForUpdate()
                    ->get();

                $totalIncentive = (float) $pendingIncentives->sum('amount');
                $totalDeduction = (float) $pendingDeductions->sum('amount');
                $rawBaseSalary = (float) $user->base_salary;
                $emp = $user->employee ?: \App\Models\Employee::where(function($q) use ($user) {
                        $q->where('email', $user->email)
                          ->orWhere('name', $user->name);
                        if (!empty($user->phone)) {
                            $q->orWhere('phone', $user->phone);
                        }
                    })
                    ->first();
                if ($rawBaseSalary <= 0) {
                    if ($emp && (float) $emp->base_salary > 0) {
                        $rawBaseSalary = (float) $emp->base_salary;
                        $user->update(['base_salary' => $rawBaseSalary]);
                    }
                } elseif ($emp && (float) $emp->base_salary <= 0) {
                    $emp->update(['base_salary' => $rawBaseSalary]);
                }
                $isStaffActive = $user->is_active && (!$emp || $emp->status !== 'resigned');
                $baseSalary = $isStaffActive ? $rawBaseSalary : 0;

                // Lewati akun placeholder / tanpa gaji dan tanpa komponen insentif/potongan pada pencairan massal
                if ($baseSalary <= 0 && $pendingIncentives->isEmpty() && $pendingDeductions->isEmpty()) {
                    DB::rollBack();
                    continue;
                }

                $bpjs = self::calculateBpjs($user, $baseSalary);
                $netSalary = max(0, $baseSalary + $totalIncentive - $totalDeduction - $bpjs['total_employee']);

                $bpjsNotes = [];
                if ($bpjs['total_employee'] > 0) {
                    $bpjsNotes[] = "Potong BPJS: Rp " . number_format($bpjs['total_employee'], 0, ',', '.');
                }
                if ($bpjs['total_company'] > 0) {
                    $bpjsNotes[] = "Tunjangan BPJS: Rp " . number_format($bpjs['total_company'], 0, ',', '.');
                }
                $bpjsNotesStr = !empty($bpjsNotes) ? " [" . implode(' | ', $bpjsNotes) . "]" : "";

                $channel = 'manual';
                if ($shouldUseFlip) $channel = 'flip';
                elseif ($shouldUseXendit) $channel = 'xendit';
                elseif ($shouldUseDuitku) $channel = 'duitku';

                // 1. Create Expense (Buku Kas Umum) - Metode Akrual
                $periodEnd = Carbon::create($year, $month, 1)->endOfMonth()->endOfDay();
                $expenseDate = $periodEnd->isPast() ? $periodEnd->toDateString() : now()->toDateString();

                $expenseCompanyId = (int) ($user->company_id ?: $this->activeCompanyId());
                $expense = Expense::create([
                    'company_id' => $expenseCompanyId,
                    'amount' => $netSalary,
                    'description' => "Pencairan Gaji Batch - {$user->name} (Periode: " . str_pad($month, 2, '0', STR_PAD_LEFT) . "/{$year}) | Transfer: " . now()->format('d/m/Y') . "{$bpjsNotesStr}",
                    'expense_date' => $expenseDate,
                    'user_id' => auth()->id()
                ]);

                $payroll = Payroll::updateOrCreate(
                    [
                        'user_id' => $user->id,
                        'month' => $month,
                        'year' => $year
                    ],
                    [
                        'company_id' => $expenseCompanyId,
                        'base_salary' => $baseSalary,
                        'total_incentive' => $totalIncentive,
                        'total_deduction' => $totalDeduction,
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
                        'status' => 'paid',
                        'payment_date' => now(),
                        'expense_id' => $expense->id,
                        'notes' => 'Batch Auto Disburse via sistem' . $bpjsNotesStr,
                        'disbursement_channel' => $channel,
                    ]
                );

                foreach ($pendingIncentives as $inc) {
                    $inc->update(['status' => 'paid', 'payroll_id' => $payroll->id]);
                }
                foreach ($pendingDeductions as $ded) {
                    $ded->update(['status' => 'applied', 'payroll_id' => $payroll->id]);
                }

                // Eksekusi transfer otomatis jika aktif — rollback per karyawan jika gateway gagal
                if ($shouldUseFlip && $netSalary > 0) {
                    $flipResult = $flipService->disbursePayroll(
                        $payroll,
                        $user,
                        $netSalary,
                        "Gaji Batch {$user->name} " . str_pad($month, 2, '0', STR_PAD_LEFT) . "/{$year}"
                    );

                    if ($flipResult['status'] === 'error') {
                        DB::rollBack();
                        $transferErrors[] = "{$user->name}: " . $flipResult['message'];
                        continue;
                    }
                    $transferredCount++;
                } elseif ($shouldUseXendit && $netSalary > 0) {
                    $xenditResult = $xenditService->disbursePayroll(
                        $payroll,
                        $user,
                        $netSalary,
                        "Gaji Batch {$user->name} " . str_pad($month, 2, '0', STR_PAD_LEFT) . "/{$year}"
                    );

                    if ($xenditResult['status'] === 'error') {
                        DB::rollBack();
                        $transferErrors[] = "{$user->name}: " . $xenditResult['message'];
                        continue;
                    }
                    $transferredCount++;
                } elseif ($shouldUseDuitku && $netSalary > 0) {
                    $duitkuResult = $duitkuService->disbursePayroll(
                        $payroll,
                        $user,
                        $netSalary,
                        "Gaji Batch {$user->name} " . str_pad($month, 2, '0', STR_PAD_LEFT) . "/{$year}"
                    );

                    if ($duitkuResult['status'] === 'error') {
                        DB::rollBack();
                        $transferErrors[] = "{$user->name}: " . $duitkuResult['message'];
                        continue;
                    }
                    $transferredCount++;
                }

                DB::commit();
                $disbursedCount++;
                $totalNetDisbursed += $netSalary;
            } catch (\Throwable $empEx) {
                DB::rollBack();
                $transferErrors[] = "{$user->name}: " . $empEx->getMessage();
            }
        }

        $extraMsg = "";
        if ($shouldUseFlip || $shouldUseXendit || $shouldUseDuitku) {
            $providerName = $shouldUseFlip ? 'Flip' : ($shouldUseXendit ? 'Xendit' : 'Duitku');
            $extraMsg = ". Auto Transfer {$providerName}: {$transferredCount} staf berhasil dikirim.";
            if (!empty($transferErrors)) {
                $extraMsg .= " Beberapa gagal: " . implode('; ', array_slice($transferErrors, 0, 2));
            }
        }

        if ($disbursedCount === 0 && !empty($transferErrors)) {
            return back()->with('error', 'Gagal mencairkan gaji massal: ' . implode('; ', array_slice($transferErrors, 0, 2)));
        }

        if ($disbursedCount === 0) {
            return back()->with('info', 'Tidak ada staf aktif/memiliki komponen gaji atau insentif yang siap dicairkan.');
        }

        return back()->with('success', "Berhasil mencairkan gaji massal untuk {$disbursedCount} staf (Total Net: Rp " . number_format($totalNetDisbursed, 0, ',', '.') . "){$extraMsg}. Pengeluaran otomatis dicatat di Buku Kas.");
    }

    /**
     * Ekstrak input skalar secara aman dari payload webhook agar input array tidak memicu TypeError / Array to string conversion.
     */
    private function webhookScalar(mixed $value, string $default = ''): string
    {
        return is_scalar($value) ? trim((string) $value) : $default;
    }

    /**
     * Webhook Callback dari Xendit untuk status disbursement
     */
    public function handleXenditWebhook(Request $request)
    {
        $xenditService = new \App\Services\XenditDisbursementService();
        $expectedToken = (string) ($xenditService->getWebhookToken() ?? '');
        $receivedToken = (string) ($request->header('x-callback-token') ?? '');

        if ($expectedToken === '' || $receivedToken === '' || !hash_equals($expectedToken, $receivedToken)) {
            return response()->json(['error' => 'Invalid callback token'], 403);
        }

        $id = $this->webhookScalar($request->input('id'));
        $externalId = $this->webhookScalar($request->input('external_id'));
        $status = strtoupper($this->webhookScalar($request->input('status')));
        $failureCode = $this->webhookScalar($request->input('failure_code'));

        if ($id !== '' || $externalId !== '') {
            $payroll = Payroll::query()
                ->where(function ($q) use ($id, $externalId) {
                    if ($id !== '') {
                        $q->orWhere('disbursement_id', $id);
                    }
                    if ($externalId !== '') {
                        $q->orWhere('disbursement_reference', $externalId);
                    }
                })
                ->first();

            if ($payroll) {
                $payroll->update([
                    'disbursement_status' => $status,
                    'disbursement_error' => $failureCode !== '' ? ('Failure: ' . $failureCode) : null,
                ]);
            }
        }

        return response()->json(['status' => 'success']);
    }

    /**
     * Webhook Callback dari Flip for Business untuk status disbursement
     */
    public function handleFlipWebhook(Request $request)
    {
        $flipService = new \App\Services\FlipDisbursementService();
        $expectedToken = (string) ($flipService->getValidationToken() ?? '');
        $receivedToken = $this->webhookScalar(
            $request->header('x-callback-token')
                ?: $request->input('token')
                ?: $request->header('token')
        );

        if ($expectedToken === '' || $receivedToken === '' || !hash_equals($expectedToken, $receivedToken)) {
            return response()->json(['error' => 'Invalid validation token'], 403);
        }

        // Flip data payload can come as JSON or form string 'data'
        $payload = $request->input('data');
        if (is_string($payload)) {
            $decoded = json_decode($payload, true);
            $data = is_array($decoded) ? $decoded : [];
        } elseif (is_array($payload)) {
            $data = $payload;
        } else {
            $data = $request->all();
        }

        $id = $this->webhookScalar($data['id'] ?? null);
        $rawStatus = strtoupper($this->webhookScalar($data['status'] ?? ''));
        $mappedStatus = ($rawStatus === 'DONE') ? 'COMPLETED' : $rawStatus;
        $rawError = $this->webhookScalar($data['error'] ?? null);

        if ($id !== '') {
            $payroll = Payroll::where('disbursement_id', $id)->first();

            if ($payroll) {
                $payroll->update([
                    'disbursement_status' => $mappedStatus,
                    'disbursement_error' => in_array($mappedStatus, ['FAILED', 'CANCELLED'], true)
                        ? ($rawError !== '' ? $rawError : 'Transfer dibatalkan / gagal di Flip')
                        : null,
                    'disbursement_payload' => json_encode($data),
                ]);
            } else {
                $wd = \App\Models\AffiliateWithdrawal::where('disbursement_id', $id)->first();
                if ($wd) {
                    $wd->update([
                        'disbursement_status' => $mappedStatus,
                        'disbursement_error' => in_array($mappedStatus, ['FAILED', 'CANCELLED'], true)
                            ? ($rawError !== '' ? $rawError : 'Transfer dibatalkan / gagal di Flip')
                            : null,
                        'disbursement_payload' => json_encode($data),
                    ]);
                }
            }
        }

        return response()->json(['status' => 'success']);
    }

    /**
     * Webhook Callback dari Duitku untuk status disbursement
     */
    public function handleDuitkuWebhook(Request $request)
    {
        $duitkuService = new \App\Services\DuitkuDisbursementService();
        $apiKey = (string) ($duitkuService->getApiKey() ?? '');
        $merchantCode = (string) ($duitkuService->getMerchantCode() ?? '');
        $receivedSig = strtolower($this->webhookScalar($request->input('signature') ?: $request->header('x-callback-signature')));

        if ($apiKey === '' || $receivedSig === '') {
            Log::warning('[DuitkuDisbursement Webhook] Rejected: missing API key or signature');
            return response()->json(['error' => 'Invalid signature'], 403);
        }

        $disburseId = $this->webhookScalar($request->input('disburseId') ?: $request->input('id'));
        $custRefId = $this->webhookScalar($request->input('custRefId') ?: $request->input('orderId'));
        $amountTransfer = $this->webhookScalar($request->input('amountTransfer') ?: $request->input('amount'));
        $email = $this->webhookScalar($request->input('email'));
        $timestamp = $this->webhookScalar($request->input('timestamp'));

        $candidateHashes = array_filter([
            $merchantCode !== '' && $disburseId !== '' ? strtolower(hash('sha256', $merchantCode . $disburseId . $apiKey)) : null,
            $email !== '' && $timestamp !== '' && $amountTransfer !== '' ? strtolower(hash('sha256', $email . $timestamp . $amountTransfer . $apiKey)) : null,
            $merchantCode !== '' && $custRefId !== '' && $amountTransfer !== '' ? strtolower(md5($merchantCode . $amountTransfer . $custRefId . $apiKey)) : null,
        ]);

        $sigValid = false;
        foreach ($candidateHashes as $expected) {
            if (hash_equals($expected, $receivedSig)) {
                $sigValid = true;
                break;
            }
        }

        if (!$sigValid) {
            Log::warning('[DuitkuDisbursement Webhook] Rejected: invalid signature', [
                'disburseId' => $disburseId,
                'custRefId' => $custRefId,
            ]);
            return response()->json(['error' => 'Invalid signature'], 403);
        }

        Log::info('[DuitkuDisbursement Webhook] Verified callback received', [
            'disburseId' => $disburseId,
            'custRefId' => $custRefId,
        ]);

        $status = strtoupper($this->webhookScalar($request->input('status')));
        $respCode = $this->webhookScalar($request->input('responseCode'));
        $respDesc = $this->webhookScalar($request->input('responseDesc'));

        // Map status
        $mappedStatus = 'PENDING';
        if ($status === 'SUCCESS' || $status === 'DONE' || $status === 'COMPLETED' || $respCode === '00') {
            $mappedStatus = 'COMPLETED';
        } elseif ($status === 'FAILED' || $status === 'CANCELLED' || $respCode === '02') {
            $mappedStatus = 'FAILED';
        }

        if ($disburseId !== '' || $custRefId !== '') {
            $payroll = Payroll::query()
                ->where(function ($q) use ($disburseId, $custRefId) {
                    if ($disburseId !== '') {
                        $q->orWhere('disbursement_id', $disburseId);
                    }
                    if ($custRefId !== '') {
                        $q->orWhere('disbursement_reference', $custRefId);
                    }
                })
                ->first();

            if ($payroll) {
                $payroll->update([
                    'disbursement_status' => $mappedStatus,
                    'disbursement_error' => $mappedStatus === 'FAILED'
                        ? ($respDesc !== '' ? $respDesc : 'Transfer ditolak oleh Duitku')
                        : null,
                    'disbursement_payload' => json_encode($request->all()),
                ]);
            }
        }

        return response()->json(['status' => 'success', 'responseCode' => '00']);
    }

    /**
     * Bersihkan insentif otomatis yang pelanggannya sudah tidak ada di data pelanggan
     */
    public function cleanOrphanedIncentives(Request $request)
    {
        $authUser = auth()->user();
        $isSuperAdmin = $authUser && ($authUser->isAdmin() || $authUser->hasRole('admin'));
        if (!$isSuperAdmin && !$authUser->can('payroll_manage') && !$authUser->can('payroll_incentives') && !$authUser->can('payroll_incentives_delete')) {
            abort(403, 'Anda tidak memiliki hak akses untuk membersihkan data insentif.');
        }

        $custCodes = \App\Models\Customer::pluck('customer_code')->filter()->toArray();
        $custIds = \App\Models\Customer::pluck('id')->toArray();
        $custNames = \App\Models\Customer::pluck('name')->map(fn($n) => strtolower(trim($n)))->toArray();

        $pendingAuto = Incentive::where('status', 'pending')
            ->where('type', '!=', 'manual')
            ->get();

        $toDeleteIds = [];
        $totalNominal = 0;

        foreach ($pendingAuto as $inc) {
            // PENGAMAN: Jangan pernah hapus insentif sistem (Target Market, Presensi, Tugas Luar, Reward Absensi, Tim Khusus, Affiliate)
            if (Incentive::isProtectedSystemIncentive($inc->reference_id, $inc->description)) {
                continue;
            }

            $matched = false;

            if (!empty($inc->reference_id)) {
                if (preg_match('/cust_(\d+)/i', $inc->reference_id, $m)) {
                    if (in_array((int)$m[1], $custIds)) {
                        $matched = true;
                    }
                }
                if (!$matched) {
                    foreach ($custCodes as $code) {
                        if (str_contains($inc->reference_id, $code)) {
                            $matched = true;
                            break;
                        }
                    }
                }
            }

            if (!$matched && preg_match('/\((CUS-[^)]+)\)/i', $inc->description, $m)) {
                if (in_array(strtoupper($m[1]), array_map('strtoupper', $custCodes))) {
                    $matched = true;
                }
            }

            if (!$matched) {
                $cleanName = trim(preg_replace('/^(Fee (Booking|Survey|Pasang|Aktivasi) Pelanggan:?\s*)/i', '', $inc->description));
                $cleanName = strtolower(trim(preg_replace('/\s*\(CUS-[^)]+\)/', '', $cleanName)));
                if (!empty($cleanName) && in_array($cleanName, $custNames)) {
                    $matched = true;
                }
            }

            if (!$matched) {
                $toDeleteIds[] = $inc->id;
                $totalNominal += (float) $inc->amount;
            }
        }

        // 2. Pemindaian Potongan Otomatis (Pinalti/Clawback) tanpa Pelanggan
        $pendingDeductions = \App\Models\Deduction::where('status', 'pending')
            ->where('type', '!=', 'manual')
            ->get();

        $toDeleteDedIds = [];
        $totalNominalDed = 0;

        foreach ($pendingDeductions as $ded) {
            // PENGAMAN: Jangan pernah hapus potongan sistem Presensi (ATT_* / SPECIAL_DED*) atau Tugas/Reward
            $dedRef = (string) ($ded->reference_id ?? '');
            if (str_starts_with($dedRef, 'ATT_')
                || str_starts_with($dedRef, 'SPECIAL_DED')
                || str_starts_with($dedRef, 'attendance_')) {
                continue;
            }

            $matched = false;

            if (!empty($ded->reference_id)) {
                if (preg_match('/cust_(\d+)/i', $ded->reference_id, $m)) {
                    if (in_array((int)$m[1], $custIds)) {
                        $matched = true;
                    }
                }
                if (!$matched) {
                    foreach ($custCodes as $code) {
                        if (str_contains($ded->reference_id, $code)) {
                            $matched = true;
                            break;
                        }
                    }
                }
            }

            if (!$matched && preg_match('/\((CUS-[^)]+)\)/i', $ded->description, $m)) {
                if (in_array(strtoupper($m[1]), array_map('strtoupper', $custCodes))) {
                    $matched = true;
                }
            }

            if (!$matched) {
                $cleanName = trim(preg_replace('/^(Pinalti Stop Dini[^:]*:\s*(Pemotongan (Fee )?(Booking|Survey|Pasang|Aktivasi|Komisi Pasif Bulanan)\s*)?)/i', '', $ded->description));
                $cleanName = preg_replace('/\s*\(CUS-[^)]+\).*/i', '', $cleanName);
                $cleanName = strtolower(trim($cleanName));
                if (!empty($cleanName) && in_array($cleanName, $custNames)) {
                    $matched = true;
                }
            }

            if (!$matched) {
                $toDeleteDedIds[] = $ded->id;
                $totalNominalDed += (float) $ded->amount;
            }
        }

        $count = count($toDeleteIds);
        $countDed = count($toDeleteDedIds);

        if ($count > 0 || $countDed > 0) {
            foreach (array_chunk($toDeleteIds, 500) as $chunk) {
                Incentive::whereIn('id', $chunk)->delete();
            }
            foreach (array_chunk($toDeleteDedIds, 500) as $chunk) {
                \App\Models\Deduction::whereIn('id', $chunk)->delete();
            }
            \Illuminate\Support\Facades\Log::info("[PayrollController@cleanOrphanedIncentives] Berhasil menghapus {$count} insentif dan {$countDed} potongan tanpa pelanggan oleh {$authUser->name}");
            return redirect()->back()->with('success', "Berhasil menghapus {$count} insentif dan {$countDed} potongan pinalti tanpa data pelanggan.");
        }

        return redirect()->back()->with('info', 'Tidak ditemukan data insentif atau potongan tanpa pelanggan. Semua data valid.');
    }
}
