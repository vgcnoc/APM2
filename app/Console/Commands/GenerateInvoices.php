<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Setting;
use App\Services\BillingIsolationSchedule;
use App\Services\CustomerBillingPrice;
use Carbon\Carbon;

class GenerateInvoices extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:generate-invoices {--force : Force generation regardless of the date}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Generate periodic invoices based on configured billing cycle (anniversary/calendar/custom)';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $billingTimezone = config('billing.timezone', 'Asia/Jakarta');
        $today = now()->setTimezone($billingTimezone);
        $todayDateString = $today->toDateString();
        $force = (bool) $this->option('force');

        $isolationSchedule = app(BillingIsolationSchedule::class);
        $companyConfigCache = [];
        $getCompanyBilling = function (?int $companyId) use (&$companyConfigCache, $isolationSchedule, $today, $billingTimezone): array {
            $cid = ($companyId && $companyId > 0) ? $companyId : 1;
            if (!isset($companyConfigCache[$cid])) {
                $isoSettings = $isolationSchedule->settings($cid);
                $companyConfigCache[$cid] = [
                    'cycle' => Setting::forCompany($cid, 'billing_cycle', 'anniversary'),
                    'billing_type' => Setting::forCompany($cid, 'billing_type', 'prabayar'),
                    'tax_ppn' => (float) Setting::forCompany($cid, 'tax_ppn', '0'),
                    'issue_day' => max(1, (int) Setting::forCompany($cid, 'invoice_issue_date', '1')),
                    'due_date_time' => $isolationSchedule->forIssueDate($today, $isoSettings)->setTimezone($billingTimezone),
                ];
            }
            return $companyConfigCache[$cid];
        };

        $customers = Customer::excludeTerminatedAndPencabutan()
            ->whereIn('status', ['active', 'suspended'])
            ->notPureReseller()
            ->whereNotIn('service_status', ['gratis', 'free_home'])
            ->with('package')
            ->get();

        $cutiBilling = app(\App\Services\CutiBillingService::class);
        $count = 0;

        foreach ($customers as $customer) {
            $companyCfg = $getCompanyBilling($customer->company_id ?: null);
            $globalCycle = $companyCfg['cycle'];
            $globalBillingType = $companyCfg['billing_type'];
            $globalTaxPpn = $companyCfg['tax_ppn'];
            $calendarIssueDay = $companyCfg['issue_day'];
            $dueDateTime = in_array($customer->isolate_mode, ['due_days', 'fixed_date'], true)
                ? $isolationSchedule->forIssueDate(
                    $today,
                    $isolationSchedule->settingsForCustomer($customer, $customer->company_id ?: null)
                )->setTimezone($billingTimezone)
                : $companyCfg['due_date_time'];

            // Evaluasi siklus penagihan pelanggan: custom per pelanggan atau ikut default perusahaan
            $customerCycle = $customer->billing_cycle ?: 'default';
            $effectiveCycle = ($customerCycle === 'default') ? $globalCycle : $customerCycle;

            // Tentukan apakah hari ini adalah hari penerbitan tagihan untuk pelanggan ini
            if (!$force) {
                $isDueToday = false;

                if ($effectiveCycle === 'anniversary') {
                    // Mengikuti tanggal aktivasi
                    $actDate = $customer->activation_date
                        ? Carbon::parse($customer->activation_date)
                        : ($customer->registration_date ? Carbon::parse($customer->registration_date) : null);
                    $targetDay = $actDate ? $actDate->day : $calendarIssueDay;
                    // Antisipasi bulan dengan jumlah hari lebih sedikit (mis. Feb 28/29, April 30)
                    $targetDay = min($targetDay, $today->daysInMonth);
                    $isDueToday = ($today->day === $targetDay);
                } elseif ($effectiveCycle === 'custom_date') {
                    // Berdasarkan tanggal khusus yang dipilih pelanggan (1-28)
                    $customDay = max(1, (int) ($customer->billing_day ?: 1));
                    $targetDay = min($customDay, $today->daysInMonth);
                    $isDueToday = ($today->day === $targetDay);
                } else {
                    // Siklus Kalender / Serentak
                    $targetDay = min($calendarIssueDay, $today->daysInMonth);
                    $isDueToday = ($today->day === $targetDay);
                }

                if (!$isDueToday) {
                    continue;
                }
            }

            // Cek apakah invoice periode bulan ini ATAU invoice yang sudah dijadwalkan terbit hari ini
            // (mis. tagihan pertama prorata pascabayar bulan lalu yang terbit tanggal 1 bulan ini) sudah ada.
            $exists = Invoice::where('customer_id', $customer->id)
                ->where('is_reseller_balance', false)
                ->where(function ($numQuery) {
                    $numQuery->whereNull('invoice_number')
                        ->orWhere('invoice_number', 'not like', 'INV-MIG-%');
                })
                ->where('status', '!=', 'cancelled')
                ->where(function ($q) use ($today, $todayDateString) {
                    $q->where(function ($periodQuery) use ($today) {
                        $periodQuery->where('period_month', $today->month)
                            ->where('period_year', $today->year);
                    })->orWhere(function ($issueQuery) use ($todayDateString) {
                        $issueQuery->whereDate('issued_date', $todayDateString)
                            ->where(function ($bt) {
                                $bt->whereNull('billing_type')
                                    ->orWhereNotIn('billing_type', ['upgrade', 'downgrade']);
                            });
                    });
                })
                ->exists();

            if ($exists) {
                continue;
            }

            // Jika pelanggan sedang dalam masa cuti / Stop Sementara aktif (s/d endOfDay), jangan terbitkan tagihan baru selama cuti
            if ($customer->isOnActiveCuti($today)) {
                continue;
            }

            // Hitung tunggakan aktif riil (abaikan invoice migrasi historis, dibatalkan, atau top-up reseller)
            $unpaidCount = Invoice::where('customer_id', $customer->id)
                ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                ->where('is_reseller_balance', false)
                ->where(function ($numQuery) {
                    $numQuery->whereNull('invoice_number')
                        ->orWhere('invoice_number', 'not like', 'INV-MIG-%');
                })
                ->count();

            $taxPpn = (float) ($customer->tax_ppn ?? $globalTaxPpn);

            // Jika bulan sebelumnya terlewati karena cuti dan menyisakan hari aktif setelah lanjut langganan, terbitkan tagihan proratanya
            $prevMonthDate = $today->copy()->subMonthNoOverflow();
            $prevMonthSummary = $cutiBilling->activeDaysSummaryForMonth($customer, $prevMonthDate->year, $prevMonthDate->month);
            if ($prevMonthSummary['has_cuti'] && $prevMonthSummary['days_used'] > 0 && $unpaidCount < 2) {
                $prevExists = Invoice::where('customer_id', $customer->id)
                    ->where('is_reseller_balance', false)
                    ->where(fn ($q) => $q->whereNull('invoice_number')->orWhere('invoice_number', 'not like', 'INV-MIG-%'))
                    ->where('status', '!=', 'cancelled')
                    ->where('period_month', $prevMonthDate->month)
                    ->where('period_year', $prevMonthDate->year)
                    ->exists();

                if (!$prevExists) {
                    $prevAmount = $cutiBilling->calculateProrataAmountWithTax(
                        $customer,
                        $prevMonthSummary['days_used'],
                        $prevMonthSummary['days_in_month'],
                    );
                    if ($prevAmount > 0) {
                        Invoice::create([
                            'company_id' => $customer->company_id ?: 1,
                            'customer_id' => $customer->id,
                            'billing_type' => 'prorata',
                            'billing_cycle' => $effectiveCycle,
                            'period_month' => $prevMonthDate->month,
                            'period_year' => $prevMonthDate->year,
                            'amount' => $prevAmount,
                            'due_date' => $dueDateTime,
                            'issued_date' => $today,
                            'is_prorata' => true,
                            'status' => 'unpaid',
                            'notes' => "Tagihan Sisa Waktu Aktif (Prorata {$prevMonthSummary['days_used']}/{$prevMonthSummary['days_in_month']} hr: bulan Stop Sementara {$prevMonthDate->format('m/Y')})",
                        ]);
                        $count++;
                        $unpaidCount++;
                    }
                }
            }

            // Jika pelanggan sudah memiliki >= 2 tagihan tertunggak, jangan buat tagihan baru
            if ($unpaidCount >= 2) {
                continue;
            }

            // Jika suspended murni (tanpa tunggakan), jangan buat tagihan baru
            if ($customer->status === 'suspended' && $unpaidCount === 0) {
                continue;
            }

            $currSummary = $cutiBilling->activeDaysSummaryForMonth($customer, $today->year, $today->month);
            if ($currSummary['has_cuti'] && $currSummary['days_used'] <= 0) {
                continue;
            }

            $isCutiProrata = $currSummary['has_cuti'] && $currSummary['days_used'] < $currSummary['days_in_month'];
            if ($isCutiProrata) {
                $amount = $cutiBilling->calculateProrataAmountWithTax($customer, $currSummary['days_used'], $currSummary['days_in_month']);
                if ($amount <= 0) {
                    continue;
                }
            } else {
                $amount = CustomerBillingPrice::monthly($customer);
                if ($amount <= 0) {
                    continue;
                }
                if ($taxPpn > 0) {
                    $amount = $amount + ($amount * ($taxPpn / 100));
                }
                $amount = (int) round($amount);
            }

            $invoicePayload = [
                'company_id' => $customer->company_id ?: 1,
                'customer_id' => $customer->id,
                'billing_type' => $isCutiProrata ? 'prorata' : ($customer->billing_type ?: $globalBillingType),
                'billing_cycle' => $effectiveCycle,
                'period_month' => $today->month,
                'period_year' => $today->year,
                'amount' => $amount,
                'due_date' => $dueDateTime,
                'issued_date' => $today,
                'status' => 'unpaid',
            ];
            if ($isCutiProrata) {
                $invoicePayload['is_prorata'] = true;
                $invoicePayload['notes'] = "Tagihan Pemakaian Aktif (Prorata {$currSummary['days_used']}/{$currSummary['days_in_month']} hr: bulan Stop Sementara {$today->format('m/Y')})";
            }

            Invoice::create($invoicePayload);
            $count++;
        }

        $defaultCycle = Setting::forCompany(null, 'billing_cycle', 'anniversary');
        $defaultIssueDay = max(1, (int) Setting::forCompany(null, 'invoice_issue_date', '1'));
        $summary = "Generated {$count} invoices for period {$today->format('M Y')} (Default Cycle: {$defaultCycle}, Issue Date: {$defaultIssueDay}).";
        $this->info($summary);

        if ($count > 0) {
            Log::info('[Billing] ' . $summary);
        }

        return self::SUCCESS;
    }
}
