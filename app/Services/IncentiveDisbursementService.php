<?php

namespace App\Services;

use App\Models\AffiliateCommission;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Incentive;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class IncentiveDisbursementService
{
    /**
     * Cairkan satu record insentif langsung menjadi Pengeluaran Buku Kas Umum (di luar slip gaji).
     * Idempoten & aman dari double-disburse via lockForUpdate serta pengecekan expense_id/payroll_id.
     */
    public static function disburseImmediately(
        Incentive $incentive,
        ?string $disburseDate = null,
        ?int $actorUserId = null,
        string $descriptionPrefix = 'Pencairan Langsung Fee Aktivasi'
    ): ?Expense {
        $targetDate = now()->toDateString();
        if (!empty($disburseDate)) {
            try {
                $targetDate = Carbon::parse($disburseDate)->toDateString();
            } catch (\Throwable $e) {
                $targetDate = now()->toDateString();
            }
        }

        return DB::transaction(function () use ($incentive, $targetDate, $actorUserId, $descriptionPrefix) {
            /** @var Incentive|null $locked */
            $locked = Incentive::with('user.area')
                ->where('id', $incentive->id)
                ->lockForUpdate()
                ->first();

            if (!$locked || !in_array($locked->status, ['pending', 'ready_to_disburse'], true) || !empty($locked->payroll_id)) {
                return null;
            }

            if (Schema::hasColumn('incentives', 'expense_id') && !empty($locked->expense_id)) {
                return null;
            }

            $user = $locked->user;
            if ($user && $user->isExemptFromAttendanceAndPayroll()) {
                return null;
            }

            $amount = (float) $locked->amount;
            if ($amount <= 0) {
                return null;
            }

            $userName = $user?->name ?? 'Staf';
            $cleanDesc = $locked->description ? " - {$locked->description}" : '';
            $dateStr = $locked->incentive_date ? Carbon::parse($locked->incentive_date)->format('d/m/Y') : date('d/m/Y');
            $cairDateStr = Carbon::parse($targetDate)->format('d/m/Y');
            $expenseDesc = "{$descriptionPrefix} {$userName}{$cleanDesc} (Periode: {$dateStr}, Cair: {$cairDateStr})";

            $targetCompanyId = (int) ($locked->company_id ?: ($user?->company_id ?: 1));
            $categories = self::getActiveExpenseCategoriesForCompany($targetCompanyId);
            $category = self::resolveExpenseCategory($locked, $categories);

            $expense = Expense::create([
                'company_id' => $targetCompanyId,
                'amount' => $amount,
                'expense_category_id' => $category?->id,
                'area_id' => $user?->area_id,
                'area' => $user?->area?->name,
                'description' => $expenseDesc,
                'expense_date' => $targetDate,
                'user_id' => $actorUserId ?: $locked->user_id,
            ]);

            $updates = [
                'status' => 'paid',
                'disbursed_at' => $targetDate,
                'reference_id' => $locked->reference_id ?: ('exp_' . $expense->id),
            ];
            if (Schema::hasColumn('incentives', 'expense_id')) {
                $updates['expense_id'] = $expense->id;
            }
            if (Schema::hasColumn('incentives', 'payout_mode')) {
                $updates['payout_mode'] = 'immediate';
            }
            $locked->update($updates);

            if (Schema::hasTable('target_market_logs')) {
                \App\Models\TargetMarketLog::where('incentive_id', $locked->id)->update([
                    'status' => 'paid',
                ]);
            }

            // Sinkronkan riwayat komisi booking karyawan jika sebelumnya tercatat status 'payroll'
            $ref = (string) ($locked->reference_id ?? '');
            if (str_starts_with($ref, 'booking_cust_') && Schema::hasTable('affiliate_commissions')) {
                $customerId = (int) str_replace('booking_cust_', '', $ref);
                if ($customerId > 0) {
                    $payrollComms = AffiliateCommission::where('customer_id', $customerId)
                        ->where('type', 'booking')
                        ->where('tier_level', 0)
                        ->where('status', 'payroll')
                        ->get();

                    foreach ($payrollComms as $comm) {
                        $commDesc = str_replace(
                            ['[Masuk Insentif Payroll]', '[Siap Cair - Validasi Finance]', '[Cair Selesai Aktivasi]'],
                            '[Sudah Cair ke Kas]',
                            (string) $comm->description
                        );
                        $comm->update([
                            'status' => 'approved',
                            'paid_at' => $targetDate,
                            'description' => $commDesc,
                        ]);
                    }
                }
            }

            return $expense;
        });
    }

    public static function getActiveExpenseCategoriesForCompany(int $companyId): Collection
    {
        if (!Schema::hasTable('expense_categories')) {
            return collect();
        }

        $categories = ExpenseCategory::withoutGlobalScopes()
            ->where('is_active', true)
            ->where('company_id', $companyId)
            ->get();

        if ($categories->isEmpty() && $companyId !== 1) {
            $categories = ExpenseCategory::withoutGlobalScopes()
                ->where('is_active', true)
                ->where('company_id', 1)
                ->get();
        }

        return $categories;
    }

    /**
     * Resolusi kategori pengeluaran secara akurat berdasarkan deskripsi insentif.
     */
    public static function resolveExpenseCategory(Incentive $inc, Collection $categories): ?ExpenseCategory
    {
        if ($categories->isEmpty()) {
            return null;
        }

        $desc = strtoupper(trim((string) $inc->description));

        if (str_contains($desc, 'MINGGUAN 2') || str_contains($desc, 'MINGGUAN-2') || str_contains($desc, 'MNG-2') || str_contains($desc, 'MNG 2')) {
            $cat = $categories->first(function ($c) {
                $name = strtoupper($c->name);
                $code = strtoupper($c->code);
                return $code === 'MNG-2' || (str_contains($name, 'MINGGUAN') && (str_contains($name, '2') || str_contains($name, '-2')));
            });
            if ($cat) {
                return $cat;
            }
        }

        if (str_contains($desc, 'MINGGUAN') || str_contains($desc, 'MNG')) {
            if (str_contains($desc, '1')) {
                $cat = $categories->first(function ($c) {
                    $name = strtoupper($c->name);
                    $code = strtoupper($c->code);
                    return $code === 'MNG-1' || (str_contains($name, 'MINGGUAN') && (str_contains($name, '1') || str_contains($name, '-1')));
                });
                if ($cat) {
                    return $cat;
                }
            }

            $cat = $categories->first(function ($c) {
                $name = strtoupper($c->name);
                $code = strtoupper($c->code);
                return $code === 'MNG-1' || str_contains($name, 'MINGGUAN');
            });
            if ($cat) {
                return $cat;
            }
        }

        if (str_contains($desc, 'TRANSPORT 2') || str_contains($desc, 'TRANSPORT-2') || str_contains($desc, 'TSP-2') || str_contains($desc, 'TSP 2')) {
            $cat = $categories->first(function ($c) {
                $name = strtoupper($c->name);
                $code = strtoupper($c->code);
                return $code === 'TSP-2' || (str_contains($name, 'TRANSPORT') && (str_contains($name, '2') || str_contains($name, '-2')));
            });
            if ($cat) {
                return $cat;
            }
        }

        if (str_contains($desc, 'TRANSPORT') || str_contains($desc, 'TSP')) {
            if (str_contains($desc, '1')) {
                $cat = $categories->first(function ($c) {
                    $name = strtoupper($c->name);
                    $code = strtoupper($c->code);
                    return $code === 'TSP-1' || (str_contains($name, 'TRANSPORT') && (str_contains($name, '1') || str_contains($name, '-1')));
                });
                if ($cat) {
                    return $cat;
                }
            }

            $cat = $categories->first(function ($c) {
                $name = strtoupper($c->name);
                $code = strtoupper($c->code);
                return $code === 'TSP-1' || str_contains($name, 'TRANSPORT');
            });
            if ($cat) {
                return $cat;
            }
        }

        if (str_contains($desc, 'BENSIN') || str_contains($desc, 'BNS')) {
            $cat = $categories->first(function ($c) {
                $name = strtoupper($c->name);
                $code = strtoupper($c->code);
                return $code === 'BNS' || str_contains($name, 'BENSIN');
            });
            if ($cat) {
                return $cat;
            }
        }

        if (str_contains($desc, 'FEE') || str_contains($desc, 'KOMISI') || str_contains($desc, 'INSENTIF') || str_contains($desc, 'BONUS') || str_contains($desc, 'SURVEY') || str_contains($desc, 'PASANG') || str_contains($desc, 'BOOKING')) {
            $cat = $categories->first(function ($c) {
                $name = strtoupper($c->name);
                return str_contains($name, 'INSENTIF') || str_contains($name, 'KOMISI') || str_contains($name, 'FEE');
            });
            if ($cat) {
                return $cat;
            }

            $cat = $categories->first(function ($c) {
                $name = strtoupper($c->name);
                return str_contains($name, 'GAJI') || str_contains($name, 'OPERASIONAL') || str_contains($name, 'RUTINAN');
            });
            if ($cat) {
                return $cat;
            }
        }

        foreach (['INSENTIF', 'OPERASIONAL', 'GAJI', 'RUTINAN', 'TRANSPORT'] as $kw) {
            $cat = $categories->first(function ($c) use ($kw) {
                return str_contains(strtoupper($c->name), $kw);
            });
            if ($cat) {
                return $cat;
            }
        }

        return $categories->first();
    }
}
