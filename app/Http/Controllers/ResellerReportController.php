<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\ResellerTransaction;
use App\Models\ResellerBalanceRequest;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Area;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;

class ResellerReportController extends Controller
{
    public function index(Request $request)
    {
        $startDate = $request->get('start_date');
        $endDate = $request->get('end_date');
        $areaId = $request->get('area_id');
        $type = $request->get('type', 'all');
        $status = $request->get('status', 'all');
        $sort = $request->get('sort', 'balance_desc');
        $search = $request->get('search');

        // Helper filter wilayah yang mendukung reseller pelanggan (customer.area_id) maupun mitra mandiri (user.area_id)
        $applyResellerAreaFilter = function ($query) use ($areaId) {
            if ($areaId) {
                $query->where(function ($aq) use ($areaId) {
                    $aq->whereHas('customer', fn($c) => $c->where('area_id', $areaId))
                       ->orWhereHas('user', fn($u) => $u->where('area_id', $areaId));
                });
            }
        };

        // 1. Total Saldo Beredar (Saldo aktif yang dimiliki reseller saat ini)
        $saldoQuery = Reseller::query();
        $applyResellerAreaFilter($saldoQuery);
        $totalSaldoBeredar = (float) $saldoQuery->sum('balance');

        // 2. Data Invoices Saldo & Kasbon Reseller (mendukung customer_id maupun reseller_id mandiri; kecualikan top-up PG belum bayar)
        $invoicesQuery = Invoice::where('is_reseller_balance', true)
            ->excludeUnpaidResellerGatewayTopUps()
            ->where('status', '!=', 'cancelled');
        if ($areaId) {
            $invoicesQuery->where(function ($iq) use ($areaId) {
                $iq->whereHas('customer', fn($c) => $c->where('area_id', $areaId))
                   ->orWhereHas('reseller.user', fn($u) => $u->where('area_id', $areaId));
            });
        }
        if ($startDate && $endDate) {
            $invoicesQuery->whereBetween('issued_date', [$startDate, $endDate]);
        } elseif ($startDate) {
            $invoicesQuery->where('issued_date', '>=', $startDate);
        } elseif ($endDate) {
            $invoicesQuery->where('issued_date', '<=', $endDate);
        }

        $invoices = $invoicesQuery->get();
        $totalKasbonInvoices = (float) $invoices->sum('amount');

        // Kumpulkan ID ResellerBalanceRequest yang SUDAH punya invoice agar tidak double-count dan sinkron 100% antara KPI atas & tabel per-reseller
        $linkedRequestIds = [];
        foreach (Invoice::where('is_reseller_balance', true)->whereNotNull('notes')->pluck('notes') as $noteStr) {
            if (preg_match_all('/\bREQ-(\d+)\b/', (string) $noteStr, $matches)) {
                foreach ($matches[1] as $reqId) {
                    $linkedRequestIds[(int) $reqId] = true;
                }
            }
        }
        $linkedRequestIdList = array_keys($linkedRequestIds);
        
        $verifiedPaymentsQuery = Payment::where('status', 'verified')
            ->whereIn('invoice_id', $invoices->pluck('id'));
        if ($startDate && $endDate) {
            $verifiedPaymentsQuery->whereBetween('payment_date', [$startDate, $endDate]);
        } elseif ($startDate) {
            $verifiedPaymentsQuery->where('payment_date', '>=', $startDate);
        } elseif ($endDate) {
            $verifiedPaymentsQuery->where('payment_date', '<=', $endDate);
        }
        $verifiedPayments = (float) $verifiedPaymentsQuery->sum('amount');
            
        $totalPiutangInvoices = max(0, $totalKasbonInvoices - $verifiedPayments);

        // 3. Topup Tunai & Transfer via ResellerBalanceRequest yang BELUM memiliki Invoice terkait (konsisten di global & per-reseller)
        $cashTransferQuery = ResellerBalanceRequest::where('status', 'approved')
            ->whereIn('payment_method', ['transfer', 'cash']);
        if (!empty($linkedRequestIdList)) {
            $cashTransferQuery->whereNotIn('id', $linkedRequestIdList);
        }

        if ($areaId) {
            $cashTransferQuery->whereHas('reseller', function ($rq) use ($applyResellerAreaFilter) {
                $applyResellerAreaFilter($rq);
            });
        }
        if ($startDate && $endDate) {
            $cashTransferQuery->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
        } elseif ($startDate) {
            $cashTransferQuery->where('created_at', '>=', $startDate . ' 00:00:00');
        } elseif ($endDate) {
            $cashTransferQuery->where('created_at', '<=', $endDate . ' 23:59:59');
        }
        $cashTransferTopups = (float) $cashTransferQuery->sum('amount');

        // 4. Modal Awal & Kredit Saldo Masuk Langsung (INIT-*, ACT-*, ADJ-*)
        $initialCreditQuery = ResellerTransaction::whereHas('reseller')
            ->where('type', 'credit')
            ->where(function($q) {
                $q->where('reference_id', 'like', 'INIT-%')
                  ->orWhere('reference_id', 'like', 'ACT-%')
                  ->orWhere('reference_id', 'like', 'ADJ-%')
                  ->orWhere('description', 'like', '%Modal Awal%')
                  ->orWhere('description', 'like', '%Registrasi Kemitraan%')
                  ->orWhere('description', 'like', '%Aktivasi Kemitraan%');
            });

        if ($areaId) {
            $initialCreditQuery->whereHas('reseller', function ($rq) use ($applyResellerAreaFilter) {
                $applyResellerAreaFilter($rq);
            });
        }
        if ($startDate && $endDate) {
            $initialCreditQuery->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
        } elseif ($startDate) {
            $initialCreditQuery->where('created_at', '>=', $startDate . ' 00:00:00');
        } elseif ($endDate) {
            $initialCreditQuery->where('created_at', '<=', $endDate . ' 23:59:59');
        }
        $initialAndDirectCredit = (float) $initialCreditQuery->sum('amount');

        // Total Royalti Override Master Biller (OVR-*)
        $royaltyQuery = ResellerTransaction::whereHas('reseller')
            ->where('type', 'credit')
            ->where('reference_id', 'like', 'OVR-%');
        if ($areaId) {
            $royaltyQuery->whereHas('reseller', function ($rq) use ($applyResellerAreaFilter) {
                $applyResellerAreaFilter($rq);
            });
        }
        if ($startDate && $endDate) {
            $royaltyQuery->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
        } elseif ($startDate) {
            $royaltyQuery->where('created_at', '>=', $startDate . ' 00:00:00');
        } elseif ($endDate) {
            $royaltyQuery->where('created_at', '<=', $endDate . ' 23:59:59');
        }
        $totalRoyaltiOverride = (float) $royaltyQuery->sum('amount');

        // Total Pemasukan Riil dari Reseller
        $totalPemasukan = $verifiedPayments + $cashTransferTopups + $initialAndDirectCredit;
        $totalKasbon = $totalKasbonInvoices;
        $totalPiutang = $totalPiutangInvoices;

        // 5. Data per Reseller untuk tabel
        $resellersQuery = Reseller::with(['customer.areaModel', 'user.area']);

        $applyResellerAreaFilter($resellersQuery);

        if ($type === 'pelanggan') {
            $resellersQuery->whereNotNull('customer_id');
        } elseif ($type === 'mitra_user') {
            $resellersQuery->whereNull('customer_id');
        }

        $resellers = $resellersQuery->get()
            ->map(function ($reseller) use ($startDate, $endDate, $linkedRequestIdList) {
                $name = $reseller->customer?->name 
                    ?? $reseller->outlet_name
                    ?? $reseller->user?->name 
                    ?? ('Reseller #' . $reseller->id);
                $code = $reseller->customer?->customer_code ?? $reseller->user?->email ?? ('ID:' . $reseller->id);
                $phone = $reseller->customer?->phone ?? $reseller->user?->phone ?? '-';
                $email = $reseller->user?->email ?? $reseller->customer?->email ?? '-';
                $areaName = $reseller->customer?->areaModel?->name ?? $reseller->user?->area?->name ?? '-';
                $areaId = $reseller->customer?->area_id ?? $reseller->user?->area_id ?? null;
                $hasCustomer = !empty($reseller->customer_id);
                $type = $hasCustomer ? 'Pelanggan' : 'Mitra User';

                // Hitung kasbon & pembayaran per reseller (mendukung reseller_id mandiri maupun customer_id; kecualikan top-up PG belum bayar)
                $resellerInvoicesQuery = Invoice::where('is_reseller_balance', true)
                    ->excludeUnpaidResellerGatewayTopUps()
                    ->where('status', '!=', 'cancelled')
                    ->where(function ($iq) use ($reseller, $hasCustomer) {
                        $iq->where('reseller_id', $reseller->id);
                        if ($hasCustomer) {
                            $iq->orWhere('customer_id', $reseller->customer_id);
                        }
                    });
                
                if ($startDate && $endDate) {
                    $resellerInvoicesQuery->whereBetween('issued_date', [$startDate, $endDate]);
                } elseif ($startDate) {
                    $resellerInvoicesQuery->where('issued_date', '>=', $startDate);
                } elseif ($endDate) {
                    $resellerInvoicesQuery->where('issued_date', '<=', $endDate);
                }

                $customerInvoices = $resellerInvoicesQuery->get();
                $totalKasbonReseller = (float) $customerInvoices->sum('amount');

                $paymentQuery = Payment::where('status', 'verified')
                    ->whereIn('invoice_id', $customerInvoices->pluck('id'));
                if ($startDate && $endDate) {
                    $paymentQuery->whereBetween('payment_date', [$startDate, $endDate]);
                } elseif ($startDate) {
                    $paymentQuery->where('payment_date', '>=', $startDate);
                } elseif ($endDate) {
                    $paymentQuery->where('payment_date', '<=', $endDate);
                }
                $verifiedPaidReseller = (float) $paymentQuery->sum('amount');

                // Tambahkan histori permohonan saldo direct TANPA invoice (menggunakan aturan sama persis dengan KPI global)
                $directCashTransferQuery = ResellerBalanceRequest::where('reseller_id', $reseller->id)
                    ->where('status', 'approved')
                    ->whereIn('payment_method', ['transfer', 'cash']);
                if (!empty($linkedRequestIdList)) {
                    $directCashTransferQuery->whereNotIn('id', $linkedRequestIdList);
                }
                if ($startDate && $endDate) {
                    $directCashTransferQuery->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
                } elseif ($startDate) {
                    $directCashTransferQuery->where('created_at', '>=', $startDate . ' 00:00:00');
                } elseif ($endDate) {
                    $directCashTransferQuery->where('created_at', '<=', $endDate . ' 23:59:59');
                }
                $directCashTransfer = (float) $directCashTransferQuery->sum('amount');

                // Tambahkan modal awal registrasi / aktivasi / kredit penyesuaian
                $initialDirectCreditQuery = ResellerTransaction::where('reseller_id', $reseller->id)
                    ->where('type', 'credit')
                    ->where(function($q) {
                        $q->where('reference_id', 'like', 'INIT-%')
                          ->orWhere('reference_id', 'like', 'ACT-%')
                          ->orWhere('reference_id', 'like', 'ADJ-%')
                          ->orWhere('description', 'like', '%Modal Awal%')
                          ->orWhere('description', 'like', '%Registrasi Kemitraan%')
                          ->orWhere('description', 'like', '%Aktivasi Kemitraan%');
                    });
                if ($startDate && $endDate) {
                    $initialDirectCreditQuery->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
                } elseif ($startDate) {
                    $initialDirectCreditQuery->where('created_at', '>=', $startDate . ' 00:00:00');
                } elseif ($endDate) {
                    $initialDirectCreditQuery->where('created_at', '<=', $endDate . ' 23:59:59');
                }
                $initialDirectCredit = (float) $initialDirectCreditQuery->sum('amount');

                $totalMasukReseller = $verifiedPaidReseller + $directCashTransfer + $initialDirectCredit;
                $piutangReseller = max(0, $totalKasbonReseller - $verifiedPaidReseller);

                // Hitung total pemakaian saldo (debit) untuk voucher / loket
                $usageQuery = ResellerTransaction::where('reseller_id', $reseller->id)
                    ->where('type', 'debit');
                if ($startDate && $endDate) {
                    $usageQuery->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
                }
                $totalUsage = (float) $usageQuery->sum('amount');

                return [
                    'id' => $reseller->id,
                    'name' => $name,
                    'code' => $code,
                    'phone' => $phone,
                    'email' => $email,
                    'area_name' => $areaName,
                    'area_id' => $areaId,
                    'has_customer' => $hasCustomer,
                    'type' => $type,
                    'balance' => (float) $reseller->balance,
                    'piutang' => $piutangReseller,
                    'total_kasbon' => $totalKasbonReseller,
                    'total_paid' => $totalMasukReseller,
                    'total_usage' => $totalUsage,
                ];
            });

        // 6. Riwayat Transaksi Mutasi Reseller Terakhir
        $trxQuery = ResellerTransaction::whereHas('reseller')
            ->with(['reseller.customer', 'reseller.user']);
        if ($areaId) {
            $trxQuery->whereHas('reseller', function ($rq) use ($applyResellerAreaFilter) {
                $applyResellerAreaFilter($rq);
            });
        }
        if ($startDate && $endDate) {
            $trxQuery->whereBetween('created_at', [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
        }
        $recentTransactions = $trxQuery->latest('id')->take(20)->get();

        // 7. Beban / Pengeluaran Terkait Reseller & Mitra (Bukan beban umum seluruh kantor/tower ISP)
        $resellerExpenseQuery = Expense::where(function($q) {
            $q->where('description', 'like', '%reseller%')
              ->orWhere('description', 'like', '%mitra%')
              ->orWhere('description', 'like', '%voucher%')
              ->orWhere('description', 'like', '%saldo%')
              ->orWhereHas('category', function($cq) {
                  $cq->where('name', 'like', '%reseller%')
                    ->orWhere('name', 'like', '%mitra%')
                    ->orWhere('name', 'like', '%voucher%');
              });
        })->withoutOrderToko();

        if ($areaId) {
            $resellerExpenseQuery->where('area_id', $areaId);
        }
        if ($startDate && $endDate) {
            $resellerExpenseQuery->whereBetween('expense_date', [$startDate, $endDate]);
        }

        $totalPengeluaranReseller = (float) (clone $resellerExpenseQuery)->sum('amount');
        $kasBersih = $totalPemasukan - $totalPengeluaranReseller;

        // 8. Riwayat Pengeluaran Terkait Reseller Terakhir
        $recentExpenses = (clone $resellerExpenseQuery)
            ->with(['user', 'category'])
            ->latest('expense_date')
            ->latest('created_at')
            ->take(20)
            ->get();

        return Inertia::render('ResellerReports/Index', [
            'stats' => [
                'saldo_beredar' => $totalSaldoBeredar,
                'pemasukan' => $totalPemasukan,
                'piutang' => $totalPiutang,
                'pengeluaran' => $totalPengeluaranReseller,
                'royalti_override' => $totalRoyaltiOverride,
                'kas_bersih' => $kasBersih,
            ],
            'resellers' => $resellers,
            'recent_transactions' => $recentTransactions,
            'recent_expenses' => $recentExpenses,
            'areas' => Area::orderBy('name')->get(['id', 'name']),
            'expense_categories' => ExpenseCategory::active()->orderBy('name')->get(['id', 'code', 'name', 'color']),
            'filters' => [
                'area_id' => $areaId ?? '',
                'start_date' => $startDate ?? '',
                'end_date' => $endDate ?? '',
                'type' => $type,
                'status' => $status,
                'sort' => $sort,
                'search' => $search ?? '',
            ]
        ]);
    }
}
