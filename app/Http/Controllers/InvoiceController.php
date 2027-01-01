<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    private function isInvoiceAdmin(?\App\Models\User $user): bool
    {
        if (!$user) {
            return false;
        }

        $roleStr = strtolower(trim((string) ($user->role ?? '')));
        if (in_array($roleStr, ['admin', 'super admin', 'superadmin', 'super-admin', 'finance', 'keuangan', 'hrd & finance', 'hrd & keuangan'], true)) {
            return true;
        }

        return $user->hasAnyRole(['admin', 'super admin', 'superadmin', 'super-admin', 'finance', 'keuangan', 'hrd & finance', 'hrd & keuangan']);
    }

    private function authorizeInvoiceAction(string|array $permissions, ?Invoice $invoice = null, bool $allowCustomerBillingScope = false): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(403, 'Akses tidak diizinkan.');
        }

        $permissionList = (array) $permissions;
        if (!$this->isInvoiceAdmin($user) && !$user->canAny($permissionList)) {
            abort(403, 'Anda tidak memiliki hak akses untuk tindakan invoice ini.');
        }

        if ($invoice && !$this->isInvoiceAdmin($user) && !$user->canAny(['invoices_view_all', 'customer_billing_view_all', 'customers_all_view_all'])) {
            if ($invoice->customer_id) {
                $allowed = false;

                if ($allowCustomerBillingScope) {
                    $accessibleAreaIds = array_values(array_filter(array_map('intval', $user->getAccessibleAreaIds())));
                    if (empty($accessibleAreaIds)) {
                        // Sesuai query CustomerBillingController::index(): tanpa area khusus, seluruh pelanggan perusahaan aktif dapat diproses
                        $allowed = true;
                    } else {
                        $invoice->loadMissing('customer');
                        $customer = $invoice->customer;
                        if ($customer && $customer->area_id && in_array((int) $customer->area_id, $accessibleAreaIds, true)) {
                            $allowed = true;
                        } else {
                            $areaNames = \App\Models\Area::whereIn('id', $accessibleAreaIds)->pluck('name')->filter()->all();
                            if ($customer && !empty($areaNames) && in_array($customer->area, $areaNames, true)) {
                                $allowed = true;
                            }
                        }
                    }
                }

                if (!$allowed) {
                    $allowed = \App\Services\DataScopeService::applyCustomerScope(\App\Models\Customer::query(), $user, 'invoices')
                        ->whereKey($invoice->customer_id)
                        ->exists();
                }

                if (!$allowed) {
                    abort(403, 'Anda tidak memiliki akses wilayah untuk tagihan pelanggan ini.');
                }
            }
        }
    }

    private function authorizePromiseAction(?Invoice $invoice = null): void
    {
        $user = auth()->user();
        $allowBillingScope = request()->routeIs('customer-billing.*')
            || (bool) ($user && $user->canAny(['customer_billing_collect', 'customer_billing_promise', 'customer_billing_view_area', 'customer_billing_view_own']));

        $this->authorizeInvoiceAction(
            ['invoices_promise', 'customer_billing_promise', 'customer_billing_collect'],
            $invoice,
            $allowBillingScope
        );
    }

    public function index(Request $request): Response
    {
        $billingTz = config('billing.timezone', 'Asia/Jakarta');
        $today = now($billingTz)->startOfDay();
        $cycleEnd = $request->filled('end_date') ? \Carbon\Carbon::parse($request->end_date, $billingTz)->endOfDay() : now($billingTz)->endOfMonth();

        // Sinkronisasi otomatis status invoice (dibatasi maks 1x per 5 menit agar GET /invoices tidak write-lock setiap buka/cari)
        if (\Illuminate\Support\Facades\Cache::add('invoices:auto_sync_paid_lock', 1, 300)) {
            Invoice::whereIn('status', ['unpaid', 'partial', 'overdue'])
                ->where('amount', '>', 0)
                ->whereRaw('(SELECT COALESCE(SUM(payments.amount), 0) FROM payments WHERE payments.invoice_id = invoices.id AND payments.status = ?) >= invoices.amount', ['verified'])
                ->update(['status' => 'paid']);
        }

        $query = Invoice::with(['customer' => function($q) use ($today, $cycleEnd) {
            $q->select('id', 'name', 'customer_code', 'phone', 'address', 'area_id', 'package_id', 'billing_type', 'tax_ppn', 'created_at', 'status', 'registration_date', 'activation_date', 'suspend_start', 'suspend_end')
              ->withCount(['invoices as unpaid_invoices_count' => function ($query) use ($cycleEnd) {
                  $query->whereIn('status', ['unpaid', 'partial', 'overdue'])
                        ->where('invoice_number', 'not like', 'INV-MIG-%')
                        ->where('status', '!=', 'cancelled')
                        ->where(function($q) use ($cycleEnd) {
                            $q->whereNull('issued_date')
                              ->orWhereDate('issued_date', '<=', $cycleEnd);
                        })
                        ->where('is_reseller_balance', false);
              }])
              ->withCount(['invoices as overdue_invoices_count' => function ($query) use ($today, $cycleEnd) {
                  $query->whereIn('status', ['unpaid', 'partial', 'overdue'])
                        ->where('invoice_number', 'not like', 'INV-MIG-%')
                        ->where('status', '!=', 'cancelled')
                        ->where(function($q) use ($cycleEnd) {
                            $q->whereNull('issued_date')
                              ->orWhereDate('issued_date', '<=', $cycleEnd);
                        })
                        ->where('is_reseller_balance', false);
                  $this->applyOverdueCondition($query, $today);
              }])
              ->withSum(['invoices as total_unpaid_amount' => function ($query) use ($cycleEnd) {
                  $query->whereIn('status', ['unpaid', 'partial', 'overdue'])
                        ->where('invoice_number', 'not like', 'INV-MIG-%')
                        ->where('status', '!=', 'cancelled')
                        ->where(function($q) use ($cycleEnd) {
                            $q->whereNull('issued_date')
                              ->orWhereDate('issued_date', '<=', $cycleEnd);
                        })
                        ->where('is_reseller_balance', false);
              }], 'amount')
              ->withSum(['invoices as total_overdue_amount' => function ($query) use ($today, $cycleEnd) {
                  $query->whereIn('status', ['unpaid', 'partial', 'overdue'])
                        ->where('invoice_number', 'not like', 'INV-MIG-%')
                        ->where('status', '!=', 'cancelled')
                        ->where(function($q) use ($cycleEnd) {
                            $q->whereNull('issued_date')
                              ->orWhereDate('issued_date', '<=', $cycleEnd);
                        })
                        ->where('is_reseller_balance', false);
                  $this->applyOverdueCondition($query, $today);
              }], 'amount')
              ->withSum(['payments as partial_paid_amount' => function ($query) use ($cycleEnd) {
                  $query->where('status', 'verified')
                        ->whereHas('invoice', function ($iq) use ($cycleEnd) {
                            $iq->whereIn('status', ['unpaid', 'partial', 'overdue'])
                               ->where('invoice_number', 'not like', 'INV-MIG-%')
                               ->where('status', '!=', 'cancelled')
                               ->where(function($q) use ($cycleEnd) {
                                   $q->whereNull('issued_date')
                                     ->orWhereDate('issued_date', '<=', $cycleEnd);
                               })
                               ->where('is_reseller_balance', false);
                        });
              }], 'amount')
              ->withSum(['payments as overdue_partial_paid_amount' => function ($query) use ($today, $cycleEnd) {
                  $query->where('status', 'verified')
                        ->whereHas('invoice', function ($iq) use ($today, $cycleEnd) {
                            $iq->whereIn('status', ['unpaid', 'partial', 'overdue'])
                               ->where('invoice_number', 'not like', 'INV-MIG-%')
                               ->where('status', '!=', 'cancelled')
                               ->where(function($q) use ($cycleEnd) {
                                   $q->whereNull('issued_date')
                                     ->orWhereDate('issued_date', '<=', $cycleEnd);
                               })
                               ->where('is_reseller_balance', false);
                            $this->applyOverdueCondition($iq, $today);
                        });
              }], 'amount')
              ->withExists(['cbpRequests as has_open_cbp' => function ($query) {
                  $query->whereIn('status', ['pending', 'assigned']);
              }]);
        }, 'customer.areaModel', 'customer.package', 'customer.ont.odp', 'payments' => function($q) {
            $q->with('collector')->latest('payment_date');
        }])->where('is_reseller_balance', false);

        // Terapkan penyamaran invoice jika mode privasi aktif untuk akun ini
        \App\Services\DataPrivacyMaskingService::applyInvoiceFilter($query, 'invoices.customer_id', null, 'invoices');

        $query->where('invoice_number', 'not like', 'INV-MIG-%')
           ->where('status', '!=', 'cancelled')
           ->whereDoesntHave('customer', fn($q) => $q->whereIn('service_status', ['gratis', 'free_home']));

        $isAreaRestricted = auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->can('invoices_view_all');
        $userAreaIds = auth()->check() ? auth()->user()->getAccessibleAreaIds() : [];

        $scopedAreaFilter = function($q) use ($isAreaRestricted, $userAreaIds) {
            if ($isAreaRestricted) {
                if (auth()->user()->can('invoices_view_area')) {
                    $q->whereHas('customer', function($cq) use ($userAreaIds) {
                        $cq->whereIn('area_id', $userAreaIds);
                    });
                } else {
                    $q->whereHas('customer', function($cq) {
                        $cq->where('sales_id', auth()->id());
                    });
                }
            }
        };

        $scopedAreaFilter($query);

        $tab = $request->query('tab', 'semua');
        $listingPeriod = \App\Support\InvoiceListingPeriod::resolve($request);
        $this->applyTabFilter($query, $tab, $today, $cycleEnd, $listingPeriod);

        if ($request->filled('search')) {
            $search = strtolower($request->search);
            $query->where(function($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhereHas('customer', function($q2) use ($search) {
                      $q2->where('name', 'like', "%{$search}%")
                         ->orWhere('phone', 'like', "%{$search}%")
                         ->orWhere('customer_code', 'like', "%{$search}%")
                         ->orWhere('area', 'like', "%{$search}%")
                         ->orWhere('address', 'like', "%{$search}%")
                         ->orWhereHas('areaModel', function($q3) use ($search) {
                             $q3->where('name', 'like', "%{$search}%");
                         });
                  });
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        
        if ($request->filled('area_id')) {
            $query->whereHas('customer', function($q) use ($request) {
                $q->where('area_id', $request->area_id);
            });
        }

        if ($request->filled('package_id')) {
            $query->whereHas('customer', function($q) use ($request) {
                $q->where('package_id', $request->package_id);
            });
        }

        $this->applyBillingTypeFilter($query, $request);

        $this->applyFlexibleDateFilter($query, $request);

        $this->applyBankFilter($query, $request);

        if (in_array($tab, ['terisolir', 'stop_sementara'], true)) {
            \App\Support\IsolatedInvoiceListing::onePerCustomer($query);
        }

        // Get counts for tabs
        $baseQuery = Invoice::where('is_reseller_balance', false)
            ->where('invoice_number', 'not like', 'INV-MIG-%')
            ->where('status', '!=', 'cancelled')
            ->where(function($q) use ($cycleEnd) {
                $q->whereNull('issued_date')
                  ->orWhereDate('issued_date', '<=', $cycleEnd);
            })
            ->whereDoesntHave('customer', fn($q) => $q->whereIn('service_status', ['gratis', 'free_home']));
        \App\Services\DataPrivacyMaskingService::applyInvoiceFilter($baseQuery, 'invoices.customer_id', null, 'invoices');
        $scopedAreaFilter($baseQuery);

        if ($request->filled('area_id')) {
            $baseQuery->whereHas('customer', function($q) use ($request) {
                $q->where('area_id', $request->area_id);
            });
        }

        if ($request->filled('package_id')) {
            $baseQuery->whereHas('customer', function($q) use ($request) {
                $q->where('package_id', $request->package_id);
            });
        }

        $this->applyBillingTypeFilter($baseQuery, $request);

        $this->applyFlexibleDateFilter($baseQuery, $request);

        $this->applyBankFilter($baseQuery, $request);

        // Active base excludes terminated / canceled customers and customers in open pencabutan (CBP) for regular operational cards
        $activeBaseQuery = (clone $baseQuery)->whereHas('customer', fn($q) => $q->excludeTerminatedAndPencabutan());

        // Scope periode aktif untuk seluruh kartu nominal & tab berbasis periode
        $currentPeriodStr = now()->setTimezone(config('billing.timezone', 'Asia/Jakarta'))->format('Y-m');
        $isCurrentPeriod = ($listingPeriod === $currentPeriodStr);

        $periodActiveBaseQuery = clone $activeBaseQuery;
        \App\Support\InvoiceListingPeriod::applyForDaftarTagihan($periodActiveBaseQuery, $listingPeriod);

        $hasExplicitDateRange = $request->filled('start_date') || $request->filled('end_date');

        // Tab Pelanggan Prorata: menampilkan pelanggan prorata milik periode bulan terpilih
        // (sedangkan prorata bulan sebelumnya yang sudah terbit bulan ini masuk Daftar Tagihan).
        $prorataBaseQuery = Invoice::where('is_reseller_balance', false)
            ->where('invoice_number', 'not like', 'INV-MIG-%')
            ->where('status', '!=', 'cancelled')
            ->whereHas('customer', fn($q) => $q->excludeTerminatedAndPencabutan())
            ->whereDoesntHave('customer', fn($q) => $q->whereIn('service_status', ['gratis', 'free_home']));
        \App\Services\DataPrivacyMaskingService::applyInvoiceFilter($prorataBaseQuery, 'invoices.customer_id', null, 'invoices');
        \App\Support\InvoiceProrataFilter::only($prorataBaseQuery);
        if (!$hasExplicitDateRange) {
            \App\Support\InvoiceListingPeriod::apply($prorataBaseQuery, $listingPeriod);
        }
        $scopedAreaFilter($prorataBaseQuery);
        if ($request->filled('area_id')) {
            $prorataBaseQuery->whereHas('customer', fn($q) => $q->where('area_id', $request->area_id));
        }
        if ($request->filled('package_id')) {
            $prorataBaseQuery->whereHas('customer', fn($q) => $q->where('package_id', $request->package_id));
        }
        $this->applyBillingTypeFilter($prorataBaseQuery, $request);
        $this->applyFlexibleDateFilter($prorataBaseQuery, $request);
        $this->applyBankFilter($prorataBaseQuery, $request);

        // Tab Pasang Baru (Bulan Ini): pelanggan yang aktivasi di periode bulan terpilih
        // (termasuk tagihan pertama pascabayar/prorata yang dijadwalkan terbit tgl 1 bulan depan).
        [$pbYear, $pbMonth] = array_map('intval', explode('-', $listingPeriod));
        $pbStart = sprintf('%04d-%02d-01', $pbYear, $pbMonth);
        $pbEnd = \Carbon\Carbon::create($pbYear, $pbMonth, 1)->endOfMonth()->toDateString();
        $pasangBaruBaseQuery = Invoice::where('is_reseller_balance', false)
            ->where('invoice_number', 'not like', 'INV-MIG-%')
            ->where('status', '!=', 'cancelled')
            ->where(fn($q) => $q->whereNull('billing_type')->orWhereNotIn('billing_type', ['upgrade', 'downgrade']))
            ->whereHas('customer', fn($q) => $q
                ->excludeTerminatedAndPencabutan()
                ->whereNotNull('activation_date')
                ->whereDate('activation_date', '>=', $pbStart)
                ->whereDate('activation_date', '<=', $pbEnd)
            )
            ->whereDoesntHave('customer', fn($q) => $q->whereIn('service_status', ['gratis', 'free_home']));
        \App\Services\DataPrivacyMaskingService::applyInvoiceFilter($pasangBaruBaseQuery, 'invoices.customer_id', null, 'invoices');
        if (!$hasExplicitDateRange) {
            \App\Support\InvoiceListingPeriod::apply($pasangBaruBaseQuery, $listingPeriod);
        }
        $scopedAreaFilter($pasangBaruBaseQuery);
        if ($request->filled('area_id')) {
            $pasangBaruBaseQuery->whereHas('customer', fn($q) => $q->where('area_id', $request->area_id));
        }
        if ($request->filled('package_id')) {
            $pasangBaruBaseQuery->whereHas('customer', fn($q) => $q->where('package_id', $request->package_id));
        }
        $this->applyBillingTypeFilter($pasangBaruBaseQuery, $request);
        $this->applyFlexibleDateFilter($pasangBaruBaseQuery, $request);
        $this->applyBankFilter($pasangBaruBaseQuery, $request);

        // Paid query respects area, package, billing_type, and date/period filter
        $paidQuery = \App\Models\Payment::where('status', 'verified')
            ->whereHas('invoice', function($q) use ($request, $scopedAreaFilter, $listingPeriod, $hasExplicitDateRange) {
                $q->where('is_reseller_balance', false)
                  ->where('invoice_number', 'not like', 'INV-MIG-%')
                  ->where('status', '!=', 'cancelled')
                  ->whereDoesntHave('customer', fn($cq) => $cq->whereIn('service_status', ['gratis', 'free_home']));
                \App\Services\DataPrivacyMaskingService::applyInvoiceFilter($q, 'invoices.customer_id', null, 'invoices');
                if (!$hasExplicitDateRange) {
                    \App\Support\InvoiceListingPeriod::applyForPeriodWithIssuedPrior($q, $listingPeriod);
                }
                $scopedAreaFilter($q);
                if ($request->filled('area_id')) {
                    $q->whereHas('customer', fn($cq) => $cq->where('area_id', $request->area_id));
                }
                if ($request->filled('package_id')) {
                    $q->whereHas('customer', fn($cq) => $cq->where('package_id', $request->package_id));
                }
                $this->applyBillingTypeFilter($q, $request);
            });

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $paidQuery->whereBetween('payment_date', [$request->start_date, $request->end_date]);
        } elseif ($request->filled('start_date')) {
            $paidQuery->where('payment_date', '>=', $request->start_date);
        } elseif ($request->filled('end_date')) {
            $paidQuery->where('payment_date', '<=', $request->end_date);
        }
        $this->applyBankFilterToPaidQuery($paidQuery, $request);
        $totalPaidAmount = (float) $paidQuery->sum('amount');

        // Piutang (bayar sebagian) untuk periode yang dipilih
        $partialIdsSubquery = (clone $periodActiveBaseQuery)->where('status', 'partial')->select('id');
        $partialPaidSum = (float) \App\Models\Payment::whereIn('invoice_id', $partialIdsSubquery)
            ->where('status', 'verified')
            ->sum('amount');

        // Jatuh tempo untuk periode yang dipilih (sinkron dengan Daftar Tagihan, termasuk prorata bulan lalu yg terbit bulan ini)
        $overdueActiveQuery = clone $activeBaseQuery;
        if ($isCurrentPeriod) {
            \App\Support\UnpaidArrearsFilter::applyCurrentDue($overdueActiveQuery, now());
            \App\Support\InvoiceListingPeriod::applyForDaftarTagihan($overdueActiveQuery, $listingPeriod);
        } else {
            \App\Support\InvoiceListingPeriod::applyForDaftarTagihan($overdueActiveQuery, $listingPeriod);
            $overdueActiveQuery->whereIn('status', ['unpaid', 'overdue'])
                ->whereDoesntHave('payments', fn ($p) => $p->where('status', 'verified')->where('amount', '>', 0));
            $this->applyOverdueCondition($overdueActiveQuery, $today);
        }
        
        $listingCountQuery = clone $activeBaseQuery;
        \App\Support\InvoiceListingPeriod::applyForDaftarTagihan($listingCountQuery, $listingPeriod);

        $arrearsQuery = clone $activeBaseQuery;
        if ($isCurrentPeriod) {
            \App\Support\UnpaidArrearsFilter::apply($arrearsQuery, now());
        } else {
            \App\Support\InvoiceListingPeriod::applyForDaftarTagihan($arrearsQuery, $listingPeriod);
            $arrearsQuery->whereIn('status', ['unpaid', 'partial', 'overdue']);
        }
        $arrearsPartialIdsSubquery = (clone $arrearsQuery)->where('status', 'partial')->select('id');
        $arrearsPartialPaidSum = (float) \App\Models\Payment::whereIn('invoice_id', $arrearsPartialIdsSubquery)
            ->where('status', 'verified')
            ->sum('amount');
        $totalArrearsAmount = (float) (clone $arrearsQuery)->whereIn('status', ['unpaid', 'overdue'])->sum('amount')
            + max(0, (float) (clone $arrearsQuery)->where('status', 'partial')->sum('amount') - $arrearsPartialPaidSum);

        $periodPaidQuery = (clone $baseQuery)->where('status', 'paid');
        \App\Support\InvoiceListingPeriod::applyForPeriodWithIssuedPrior($periodPaidQuery, $listingPeriod);

        $periodStopPermanenQuery = (clone $baseQuery)->whereHas('customer', fn($q) => $q
            ->whereIn('status', \App\Models\Customer::TERMINATED_STATUSES)
            ->orWhere('service_status', 'berhenti')
            ->orWhereHas('cbpRequests', fn($cq) => $cq->whereIn('status', \App\Models\Customer::OPEN_CBP_STATUSES))
        );
        \App\Support\InvoiceListingPeriod::applyForPeriodWithIssuedPrior($periodStopPermanenQuery, $listingPeriod);

        $upgradeQuery = (clone $activeBaseQuery)->where(function($q) {
            $q->whereIn('billing_type', ['upgrade', 'downgrade'])
              ->orWhere('notes', 'like', '%Upgrade%')
              ->orWhere('notes', 'like', '%Downgrade%');
        });
        if (!$hasExplicitDateRange) {
            \App\Support\InvoiceListingPeriod::applyForPeriodWithIssuedPrior($upgradeQuery, $listingPeriod);
        }

        $todayStr = $today->toDateString();

        $periodPartialRemaining = max(0, (float) (clone $periodActiveBaseQuery)->where('status', 'partial')->sum('amount') - $partialPaidSum);

        $stats = [
            'semua' => $listingCountQuery->count(),
            'belum_lunas' => $arrearsQuery->count(),
            'jatuh_tempo' => (clone $overdueActiveQuery)->count(),
            'piutang' => (clone $periodActiveBaseQuery)->where('status', 'partial')->count(),
            'lunas' => $periodPaidQuery->count(),
            'prorata' => (clone $prorataBaseQuery)->count(),
            'pasang_baru' => (clone $pasangBaruBaseQuery)->count(),
            'upgrade' => $upgradeQuery->count(),
            'janji_bayar' => (clone $activeBaseQuery)
                ->whereNotNull('promise_date')
                ->whereDate('promise_date', '>=', $todayStr)
                ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                ->count(),
            'terisolir' => (clone $activeBaseQuery)->whereHas('customer', fn($q) => $q->where('status', 'suspended')->whereNull('suspend_end'))->distinct()->count('customer_id'),
            'stop_sementara' => (clone $activeBaseQuery)->whereHas('customer', fn($q) => $q->where('status', 'suspended')->whereNotNull('suspend_end'))->distinct()->count('customer_id'),
            'stop_permanen' => (clone $periodStopPermanenQuery)->count(),

            // Amounts for cards (100% sinkron dengan Periode Tagihan & filter aktif)
            'total_unpaid_amount' => (float) (clone $periodActiveBaseQuery)->whereIn('status', ['unpaid', 'overdue'])->sum('amount')
                + $periodPartialRemaining,
            'total_arrears_amount' => $totalArrearsAmount,
            'total_paid_amount' => $totalPaidAmount,
            'total_piutang_amount' => $periodPartialRemaining,
            'total_jatuh_tempo_amount' => (float) (clone $overdueActiveQuery)->sum('amount'),
            'total_stop_permanen_amount' => (float) (clone $periodStopPermanenQuery)->whereIn('status', ['unpaid', 'partial', 'overdue'])->sum('amount'),
        ];

        $authUser = $request->user();
        $canViewSummary = $authUser && (
            $authUser->hasRole(['admin', 'super admin', 'superadmin']) || 
            $authUser->can('invoices_card_summary')
        );

        if (!$canViewSummary) {
            $stats['total_unpaid_amount'] = 0;
            $stats['total_arrears_amount'] = 0;
            $stats['total_paid_amount'] = 0;
            $stats['total_piutang_amount'] = 0;
            $stats['total_jatuh_tempo_amount'] = 0;
            $stats['total_stop_permanen_amount'] = 0;
        }

        $defaultTaxPpn = (float) \App\Models\Setting::forActiveCompany('tax_ppn', '0');

        $invoices = $query->latest('id')
            ->paginate($request->per_page ?? 10)
            ->withQueryString();
        $previousPayments = app(\App\Services\PreviousPaidInvoiceLookup::class)->forInvoices($invoices->getCollection());
        $invoices->through(function ($invoice) use ($defaultTaxPpn, $previousPayments) {
                $verifiedPayments = $invoice->payments->where('status', 'verified');
                $pendingPayments = $invoice->payments->where('status', 'pending');
                $lastPayment = $verifiedPayments->first() ?: $invoice->payments->first();
                $collectorName = $lastPayment?->collector?->name;
                if (!$collectorName && $lastPayment) {
                    if ($lastPayment->payment_method === 'payment_gateway') {
                        $collectorName = 'Sistem Otomatis (Payment Gateway)';
                    } elseif ($lastPayment->payment_method === 'reseller_balance' && preg_match('/(?:Reseller|Loket|Agen)\s*:\s*([^|,\n]+)/i', $lastPayment->notes ?? '', $m)) {
                        $collectorName = 'Loket ' . trim($m[1]);
                    }
                }

                $pendingSources = $pendingPayments
                    ->map(fn ($p) => $p->collector?->name ?: 'Upload Mandiri Pelanggan')
                    ->unique()
                    ->values()
                    ->all();

                $paymentsList = $invoice->payments->map(function ($p) {
                    $cName = $p->collector?->name;
                    if (!$cName) {
                        if ($p->payment_method === 'payment_gateway') {
                            $cName = 'Sistem Otomatis';
                        } elseif ($p->payment_method === 'reseller_balance' && preg_match('/(?:Reseller|Loket|Agen)\s*:\s*([^|,\n]+)/i', $p->notes ?? '', $m)) {
                            $cName = 'Loket ' . trim($m[1]);
                        }
                    }
                    return [
                        'id' => $p->id,
                        'amount' => (float) $p->amount,
                        'discount_amount' => (int) ($p->discount_amount ?? 0),
                        'discount_reason' => $p->discount_reason ?? null,
                        'status' => $p->status,
                        'payment_date' => $p->payment_date ? \Carbon\Carbon::parse($p->payment_date)->format('d M Y') : null,
                        'payment_method' => $p->payment_method,
                        'collector' => $cName,
                        'notes' => $p->notes,
                        'proof_image' => $p->proof_image ? asset('storage/' . $p->proof_image) : null,
                    ];
                })->values()->all();

                return [
                    'id' => $invoice->id,
                    'company_id' => $invoice->company_id ?: ($invoice->customer?->company_id ?: 1),
                    'invoice_number' => $invoice->invoice_number,
                    'customer' => $invoice->customer ? [
                        'id' => $invoice->customer->id,
                        'company_id' => $invoice->customer->company_id ?: ($invoice->company_id ?: 1),
                        'name' => $invoice->customer->name,
                        'customer_code' => $invoice->customer->customer_code,
                        'phone' => $invoice->customer->phone,
                        'address' => $invoice->customer->address,
                        'area' => $invoice->customer->areaModel?->name,
                        'package_id' => $invoice->customer->package_id,
                        'package' => $invoice->customer->package?->name,
                        'package_name' => $invoice->customer->package?->name,
                        'package_speed' => (int) ($invoice->customer->package?->speed_mbps ?? 0),
                        'package_price' => (float) ($invoice->customer->package?->price ?? 0),
                        'tax_ppn' => (float) ($invoice->customer->tax_ppn ?? $defaultTaxPpn),
                        'register_date' => $invoice->customer->registration_date ? $invoice->customer->registration_date->format('d M Y') : null,
                        'activation_date' => $invoice->customer->activation_date ? $invoice->customer->activation_date->format('d M Y') : null,
                        'latitude' => $invoice->customer->latitude,
                        'longitude' => $invoice->customer->longitude,
                        'identity_photo_url' => $invoice->customer->identity_photo ? (str_starts_with($invoice->customer->identity_photo, 'http') ? $invoice->customer->identity_photo : asset('storage/' . $invoice->customer->identity_photo)) : null,
                        'house_photo_url' => $invoice->customer->house_photo ? (str_starts_with($invoice->customer->house_photo, 'http') ? $invoice->customer->house_photo : asset('storage/' . $invoice->customer->house_photo)) : ($invoice->customer->ont?->photo_customer ? asset('storage/' . $invoice->customer->ont->photo_customer) : null),
                        'status' => $invoice->customer->status,
                        'suspend_start' => $invoice->customer->suspend_start ? $invoice->customer->suspend_start->format('Y-m-d') : null,
                        'suspend_end' => $invoice->customer->suspend_end ? $invoice->customer->suspend_end->format('Y-m-d') : null,
                        'is_on_active_cuti' => $invoice->customer->isOnActiveCuti(),
                        'has_open_cbp' => (bool) ($invoice->customer->has_open_cbp ?? false),
                        'unpaid_count' => $invoice->customer->unpaid_invoices_count ?? 0,
                        'total_unpaid' => max(0, (float) ($invoice->customer->total_unpaid_amount ?? 0) - (float) ($invoice->customer->partial_paid_amount ?? 0)),
                        'overdue_count' => $invoice->customer->overdue_invoices_count ?? 0,
                        'total_overdue' => max(0, (float) ($invoice->customer->total_overdue_amount ?? 0) - (float) ($invoice->customer->overdue_partial_paid_amount ?? 0)),
                        'ont' => $invoice->customer->ont ? [
                            'serial_number' => $invoice->customer->ont->serial_number,
                            'brand' => $invoice->customer->ont->brand,
                            'model' => $invoice->customer->ont->model,
                            'odp' => $invoice->customer->ont->odp?->name,
                        ] : null,
                    ] : null,
                    'period_label' => $invoice->period_label,
                    'billing_type' => $invoice->billing_type ?? $invoice->customer?->billing_type,
                    'is_prorata' => (bool) $invoice->is_prorata,
                    'amount' => $invoice->amount,
                    'original_amount' => $invoice->original_amount ? (int) $invoice->original_amount : null,
                    'discount_amount' => (int) ($invoice->discount_amount ?? 0),
                    'discount_reason' => $invoice->discount_reason ?? null,
                    'total_paid' => $invoice->total_paid,
                    'remaining' => $invoice->remaining,
                    'status' => $invoice->status,
                    'notes' => $invoice->notes,
                    'last_payment_date' => $lastPayment ? \Carbon\Carbon::parse($lastPayment->payment_date)->format('d M Y') : null,
                    'last_payment_method' => $lastPayment ? $lastPayment->payment_method : null,
                    'last_payment_channel' => $lastPayment ? $lastPayment->payment_channel : null,
                    'last_payment_collector' => $collectorName,
                    'last_payment_notes' => $lastPayment ? $lastPayment->notes : null,
                    'last_payment_proof' => $lastPayment && $lastPayment->proof_image ? asset('storage/' . $lastPayment->proof_image) : null,
                    'previous_payment' => $previousPayments[\App\Services\PreviousPaidInvoiceLookup::priorKey($invoice)] ?? null,
                    'payments' => $paymentsList,
                    'pending_payments_count' => $pendingPayments->count(),
                    'pending_payments_amount' => (float) $pendingPayments->sum('amount'),
                    'pending_payments_sources' => $pendingSources,
                    'due_date' => $invoice->due_date ? $invoice->due_date->format('Y-m-d') : null,
                    'issued_date' => $invoice->issued_date ? $invoice->issued_date->format('Y-m-d') : null,
                    'period_month' => $invoice->period_month,
                    'period_year' => $invoice->period_year,
                    'promise_date' => $invoice->promise_date ? $invoice->promise_date->format('Y-m-d') : null,
                ];
            });

        $leadTechnicians = fn () => \App\Models\User::forAssignment()->where(function($q) {
            $q->whereHas('roles', function($rq) {
                $rq->whereIn('name', ['kepala teknisi', 'maintenance', 'maintenance-1', 'teknisi', 'teknisi tim serbu', 'tim serbu', 'admin']);
            })->orWhere('role', 'like', '%teknisi%')
              ->orWhere('role', 'like', '%maintenance%')
              ->orWhere('role', 'like', '%admin%');
        })->with('employee')->orderBy('name')->get(['id', 'name', 'phone', 'role', 'area_id', 'accessible_areas'])->map(function($u) {
            return [
                'id' => $u->id,
                'name' => $u->name,
                'phone' => $u->phone,
                'role' => $u->role,
                'accessible_areas' => $u->getAccessibleAreaIds(),
            ];
        });

        return Inertia::render('Invoices/Index', [
            'invoices' => $invoices,
            'stats' => $stats,
            'invoice_issue_date' => fn () => (int) \App\Models\Setting::forActiveCompany('invoice_issue_date', '1'),
            'packages' => fn () => \App\Models\InternetPackage::active()->orderBy('price')->get(['id', 'name', 'price', 'speed_mbps']),
            'areas' => fn () => $isAreaRestricted
                ? \App\Models\Area::whereIn('id', $userAreaIds)->orderBy('name')->get(['id', 'name'])
                : \App\Models\Area::orderBy('name')->get(['id', 'name']),
            'lead_technicians' => $leadTechnicians,
            'filters' => array_merge($request->only(['search', 'status', 'start_date', 'end_date', 'area_id', 'package_id', 'billing_type', 'tab', 'bank']), ['period' => $listingPeriod]),
            'available_banks' => fn () => $this->getAvailableBanks(),
            'payment_banks' => function () {
                $company = \App\Models\Company::resolveActiveCompany();
                if ($company) {
                    return $company->getEffectivePaymentBanks();
                }
                return json_decode(\App\Models\Setting::get('payment_banks', '[]'), true) ?: [];
            },
        ]);
    }

    public function smartIssuePreview(Request $request)
    {
        $this->authorizeInvoiceAction(['invoices_create', 'invoices_pay', 'invoices_edit', 'menu_invoices']);

        $tz = config('billing.timezone', 'Asia/Jakarta');
        $now = now($tz);

        $validated = $request->validate([
            'month' => 'nullable|integer|min:1|max:12',
            'year' => 'nullable|integer|min:2020|max:2035',
            'search' => 'nullable|string|max:100',
            'area_id' => 'nullable|integer',
            'reason' => 'nullable|string|max:50',
        ]);

        $month = (int) ($validated['month'] ?? $now->month);
        $year = (int) ($validated['year'] ?? $now->year);

        $data = app(\App\Services\SmartInvoiceIssuanceService::class)->diagnose(
            $month,
            $year,
            $request->user(),
            (string) ($validated['search'] ?? ''),
            !empty($validated['area_id']) ? (int) $validated['area_id'] : null,
            (string) ($validated['reason'] ?? '')
        );

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function smartIssueStore(Request $request)
    {
        $this->authorizeInvoiceAction(['invoices_create', 'invoices_pay', 'invoices_edit', 'menu_invoices']);

        $validated = $request->validate([
            'month' => 'required|integer|min:1|max:12',
            'year' => 'required|integer|min:2020|max:2035',
            'customer_ids' => 'required|array|min:1|max:500',
            'customer_ids.*' => 'integer|min:1',
            'allow_override' => 'nullable|boolean',
            'custom_mode' => 'nullable|boolean',
            'custom_amount' => 'nullable|numeric|min:1',
            'prorata_days' => 'nullable|integer|min:1|max:31',
            'issued_date' => 'nullable|date',
            'due_date' => 'nullable|date',
            'notes' => 'nullable|string|max:255',
        ]);

        $result = app(\App\Services\SmartInvoiceIssuanceService::class)->issueForCustomers(
            $validated['customer_ids'],
            (int) $validated['month'],
            (int) $validated['year'],
            [
                'allow_override' => (bool) ($validated['allow_override'] ?? false),
                'custom_mode' => (bool) ($validated['custom_mode'] ?? false),
                'custom_amount' => $validated['custom_amount'] ?? null,
                'prorata_days' => $validated['prorata_days'] ?? null,
                'issued_date' => $validated['issued_date'] ?? null,
                'due_date' => $validated['due_date'] ?? null,
                'notes' => $validated['notes'] ?? '',
            ],
            $request->user()
        );

        $periodLabel = \Carbon\Carbon::create((int) $validated['year'], (int) $validated['month'], 1)->translatedFormat('F Y');
        $message = $result['issued_count'] > 0
            ? "Berhasil menerbitkan {$result['issued_count']} invoice periode {$periodLabel} (Total Rp " . number_format($result['total_amount'], 0, ',', '.') . ")."
            : "Tidak ada invoice baru yang diterbitkan ({$result['skipped_count']} pelanggan dilewati).";

        return response()->json([
            'success' => $result['issued_count'] > 0,
            'message' => $message,
            'result' => $result,
        ]);
    }

    public function pay(Request $request, Invoice $invoice, \App\Services\RadiusService $radius)
    {
        $this->authorizeInvoiceAction('invoices_pay', $invoice);
        $request->validate([
            'amount' => 'required|numeric|min:0',
            'discount_type' => 'nullable|in:nominal,percent',
            'discount_value' => 'nullable|numeric|min:0',
            'discount_amount' => 'nullable|numeric|min:0',
            'discount_reason' => 'nullable|string|max:255',
            'method' => 'required|string',
            'payment_date' => 'nullable|date',
            'notes' => 'nullable|string',
            'proof_image' => 'nullable|file|mimes:jpeg,png,jpg,webp,pdf|max:10240',
            'internet_action' => 'nullable|in:on,off',
            'request_key' => 'nullable|uuid',
        ]);

        $result = app(\App\Services\InvoicePaymentService::class)->record($request, $invoice);
        if ($result['duplicate']) {
            return back()->with('success', 'Pembayaran ini sudah tersimpan sebelumnya; tidak dicatat ulang.');
        }
        $discountNote = !empty($result['discount_applied'])
            ? ' (Diskon Rp ' . number_format((int) $result['discount_applied'], 0, ',', '.') . ' diterapkan).'
            : '.';
        $message = $result['connection']['pending']
            ? ' Perubahan koneksi tersimpan dan sedang diproses di latar belakang; jika belum berhasil akan dicoba ulang otomatis.'
            : $this->billingConnectionMessage($result['connection']);
        return back()->with('success', 'Pembayaran berhasil diproses dengan sistem alokasi cerdas' . $discountNote . $message);
    }

    private function billingConnectionMessage(array $result): string
    {
        return match ($result['state']) {
            'pending' => ' Perubahan layanan tersimpan; sinkronisasi koneksi belum berhasil dan akan dicoba ulang otomatis.',
            'enabled' => ' Konfigurasi buka isolir berhasil disinkronkan. Perangkat pelanggan perlu terhubung kembali.',
            'isolated' => ' Konfigurasi isolir berhasil disinkronkan.',
            'blocked' => ' Internet tetap diblokir oleh penonaktifan manual atau status layanan isolir; pembayaran/janji bayar tidak menghapus blokir tersebut.'
                . ($result['pending'] ? ' Sinkronisasi koneksi masih menunggu percobaan ulang otomatis.' : ''),
            'busy' => ' Perubahan koneksi belum diproses karena sinkronisasi lain sedang berjalan. Coba ulang aksi koneksi.',
            default => ' Status koneksi tidak diubah karena pelanggan tidak dalam layanan aktif/isolir.',
        };
    }

    public function rollback(Invoice $invoice)
    {
        $this->authorizeInvoiceAction(
            ['invoices_rollback', 'customer_settlements_cancel'],
            $invoice,
            request()->routeIs('customer-billing.*')
        );

        if ($invoice->is_reseller_balance) {
            return back()->with('error', 'Tagihan saldo/kasbon reseller harus di-rollback melalui menu Penagihan Reseller.');
        }

        \Illuminate\Support\Facades\DB::beginTransaction();
        try {
            $lockedInvoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $payments = $lockedInvoice->payments()->lockForUpdate()->get();
            if ($payments->isEmpty()) {
                \Illuminate\Support\Facades\DB::rollBack();
                return back()->with('info', 'Tagihan ini tidak memiliki riwayat pembayaran untuk dibatalkan.');
            }

            $oldStatus = $lockedInvoice->status;
            foreach ($payments as $payment) {
                \App\Models\Incentive::where('reference_id', 'payment_' . $payment->id)
                    ->where('status', 'pending')
                    ->delete();

                // Jika dibayar via saldo loket reseller, kembalikan saldo modal yang terpotong
                if ($payment->status === 'verified' && $payment->payment_method === 'reseller_balance') {
                    $debitTx = $lockedInvoice->invoice_number
                        ? \App\Models\ResellerTransaction::where('type', 'debit')
                            ->where('reference_id', $lockedInvoice->invoice_number)
                            ->lockForUpdate()
                            ->first()
                        : null;
                    $reseller = $debitTx
                        ? \App\Models\Reseller::withoutGlobalScopes()->lockForUpdate()->find($debitTx->reseller_id)
                        : ($payment->collected_by
                            ? \App\Models\Reseller::withoutGlobalScopes()->where('user_id', $payment->collected_by)->lockForUpdate()->first()
                            : null);

                    if ($reseller) {
                        $refundAmount = $debitTx ? (float) $debitTx->amount : (float) $payment->amount;
                        $reseller->balance = (float) $reseller->balance + $refundAmount;
                        $reseller->save();

                        \App\Models\ResellerTransaction::create([
                            'company_id' => $reseller->company_id ?: ($lockedInvoice->company_id ?: 1),
                            'reseller_id' => $reseller->id,
                            'type' => 'credit',
                            'amount' => $refundAmount,
                            'description' => "Refund Rollback Tagihan #{$lockedInvoice->invoice_number}",
                            'reference_id' => 'RBK-' . ($lockedInvoice->invoice_number ?: $lockedInvoice->id) . '-' . $payment->id,
                        ]);
                    }
                }

                $payment->delete();
            }

            // Kembalikan status invoice menjadi belum lunas & pulihkan nominal asli jika sebelumnya diberi diskon
            $rollbackData = [
                'status' => 'unpaid',
            ];
            $restoredDiscountNote = '';
            if (Invoice::hasDiscountColumns() && ((int) ($lockedInvoice->discount_amount ?? 0) > 0 || !empty($lockedInvoice->original_amount))) {
                $restoredAmount = (int) ($lockedInvoice->original_amount ?: ((int) $lockedInvoice->amount + (int) $lockedInvoice->discount_amount));
                $rollbackData['amount'] = $restoredAmount;
                $rollbackData['original_amount'] = null;
                $rollbackData['discount_amount'] = 0;
                $rollbackData['discount_reason'] = null;
                $restoredDiscountNote = ' (Diskon dibatalkan, nominal dikembalikan ke Rp ' . number_format($restoredAmount, 0, ',', '.') . ')';
            }
            $lockedInvoice->update($rollbackData);

            \App\Models\AuditLog::createLog(
                'Rollback Pembayaran Tagihan',
                $lockedInvoice,
                $oldStatus,
                'unpaid',
                "Pembayaran tagihan #{$lockedInvoice->invoice_number} dibatalkan / di-rollback oleh " . (auth()->user()?->name ?? 'Petugas') . $restoredDiscountNote
            );

            \Illuminate\Support\Facades\DB::commit();

            if ($lockedInvoice->customer) {
                try {
                    app(\App\Services\BillingIsolationService::class)->reconcile($lockedInvoice->customer);
                } catch (\Throwable $e) {
                    \Log::warning('[BILLING] Reconcile on rollback error: ' . $e->getMessage());
                }
            }

            return back()->with('success', 'Pembayaran berhasil dibatalkan (rollback). Status tagihan kembali belum lunas.');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            return back()->with('error', 'Gagal memproses rollback pembayaran: ' . $e->getMessage());
        }
    }

    public function promise(Request $request, Invoice $invoice, \App\Services\RadiusService $radius)
    {
        $this->authorizePromiseAction($invoice);
        $request->validate([
            'promise_date' => 'nullable|date',
            'notes' => 'nullable|string|max:500',
            'internet_action' => 'nullable|in:on,off',
            'customer_signature' => 'nullable|string',
            'collector_signature' => 'nullable|string',
            'signer_name' => 'nullable|string|max:150',
            'collector_name' => 'nullable|string|max:150',
            'promise_proof_photo' => 'nullable|image|max:10240',
            'promise_proof_photo_base64' => 'nullable|string',
            'remove_promise_proof_photo' => 'nullable|boolean',
        ]);

        $updateData = [
            'promise_date' => $request->promise_date
        ];
        if ($request->has('notes')) {
            $updateData['notes'] = $request->notes;
        }

        if ($request->filled('customer_signature')) {
            $updateData['customer_promise_signature'] = $request->customer_signature;
            $updateData['promise_signer_name'] = $request->input('signer_name') ?: ($invoice->customer?->name ?? 'Pelanggan');
            $updateData['promise_signed_at'] = now();
        }
        if ($request->filled('collector_signature')) {
            $updateData['collector_promise_signature'] = $request->collector_signature;
            $updateData['promise_collector_name'] = $request->input('collector_name') ?: (auth()->user()?->name ?? 'Petugas Penagihan');
            $updateData['promise_signed_at'] = now();
        }

        $photoPath = self::handlePromiseProofPhotoUpload($request, $invoice);
        if ($photoPath === '__REMOVE__') {
            $updateData['promise_proof_photo'] = null;
        } elseif (!empty($photoPath)) {
            $updateData['promise_proof_photo'] = $photoPath;
        }

        if (empty($request->promise_date)) {
            self::deletePromiseProofPhotoFile($invoice->promise_proof_photo);
            $updateData['customer_promise_signature'] = null;
            $updateData['collector_promise_signature'] = null;
            $updateData['promise_signer_name'] = null;
            $updateData['promise_collector_name'] = null;
            $updateData['promise_signed_at'] = null;
            $updateData['promise_proof_photo'] = null;
        }

        $oldPromiseDate = $invoice->promise_date ? $invoice->promise_date->format('Y-m-d') : null;
        $invoice->update($updateData);

        $customer = $invoice->customer;
        $billingIsolation = app(\App\Services\BillingIsolationService::class);
        if ($customer && !empty($request->promise_date)) {
            // Sinkronkan tanggal janji bayar ke seluruh tagihan terbuka milik pelanggan ini
            // agar tagihan bulan sebelumnya yang menunggak tidak memicu auto-isolir mendadak dalam 5 menit.
            $billingIsolation->syncPromiseDateAcrossOpenInvoices($customer, (string) $request->promise_date);
        }

        $operatorName = auth()->user()?->name ?? 'Petugas';
        \App\Models\AuditLog::createLog(
            'Atur Janji Bayar',
            $invoice,
            $oldPromiseDate,
            $request->promise_date,
            "Janji bayar diatur ke " . ($request->promise_date ?: 'Dibatalkan') . " oleh {$operatorName}" . ($request->notes ? " ({$request->notes})" : "")
        );

        $internetAction = $request->input('internet_action');
        $internetMessage = '';

        if (!empty($request->promise_date)) {
            if ($customer) {
                $oldStatus = $customer->status;
                $promiseEnd = \Carbon\CarbonImmutable::parse((string) $request->promise_date, config('billing.timezone', 'Asia/Jakarta'))->endOfDay();
                $promiseIsPast = now()->gt($promiseEnd);

                if ($internetAction === 'on') {
                    // Jika janji bayar masih berlaku (>= hari ini), promise_date melindungi seluruh tagihan terbuka
                    // hingga pukul 23:59 tanggal janji bayar (lalu auto-isolir lagi bila tidak dilunasi).
                    // Jika tanggal janji bayar yang diinput ternyata sudah lewat namun petugas eksplisit memilih Nyalakan,
                    // aktifkan exemptCurrentOverdue agar tidak langsung terisolir dalam 5 menit.
                    $connectionResult = $billingIsolation->setConnectionForBilling($customer, true, deferSync: false, exemptCurrentOverdue: $promiseIsPast);
                    $customer->refresh();

                    if ($oldStatus !== $customer->status) {
                        \App\Models\AuditLog::createLog(
                            'Nyalakan Internet (Janji Bayar)',
                            $customer,
                            $oldStatus,
                            $customer->status,
                            "Membuka isolir / mengaktifkan internet pelanggan saat mengatur janji bayar hingga {$request->promise_date} (Tagihan #{$invoice->invoice_number})"
                        );
                    }
                    $internetMessage = $this->billingConnectionMessage($connectionResult);
                } elseif ($internetAction === 'off') {
                    $connectionResult = $billingIsolation->setConnectionForBilling($customer, false);
                    $customer->refresh();

                    if ($oldStatus !== $customer->status) {
                        \App\Models\AuditLog::createLog(
                            'Matikan Internet (Janji Bayar)',
                            $customer,
                            $oldStatus,
                            $customer->status,
                            "Mematikan / mengisolir internet pelanggan saat mengatur janji bayar hingga {$request->promise_date} (Tagihan #{$invoice->invoice_number})"
                        );
                    }
                    $internetMessage = $this->billingConnectionMessage($connectionResult);
                } else {
                    // Fallback default: jika pelanggan sedang isolir/suspended dan janji bayar masih berlaku, buka isolir via BillingIsolationService
                    if (in_array($customer->status, ['isolir', 'suspended']) && !$customer->suspend_start && !$customer->suspend_end
                        && !$billingIsolation->hasDueBalance($customer)) {
                        $connectionResult = $billingIsolation->setConnectionForBilling($customer, true, deferSync: false, exemptCurrentOverdue: false);
                        $customer->refresh();

                        \App\Models\AuditLog::createLog(
                            'Buka Isolir (Janji Bayar)',
                            $customer,
                            'suspended',
                            $customer->status,
                            "Otomatis membuka isolir saat mengatur janji bayar hingga {$request->promise_date} (Tagihan #{$invoice->invoice_number})"
                        );
                        $internetMessage = $this->billingConnectionMessage($connectionResult);
                    }
                }
            }

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Janji bayar berhasil disimpan.' . $internetMessage,
                    'invoice' => $invoice->fresh(),
                ]);
            }

            return back()->with('success', 'Janji bayar berhasil disimpan.' . $internetMessage);
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Janji bayar berhasil dihapus.',
                'invoice' => $invoice->fresh(),
            ]);
        }

        return back()->with('success', 'Janji bayar berhasil dihapus.');
    }

    /**
     * Simpan Tanda Tangan Digital & Foto Bukti Lapangan dari Surat Janji Bayar
     */
    public function savePromiseSignature(Request $request, Invoice $invoice)
    {
        $this->authorizePromiseAction($invoice);

        $request->validate([
            'customer_signature' => 'nullable|string',
            'collector_signature' => 'nullable|string',
            'signer_name' => 'nullable|string|max:150',
            'collector_name' => 'nullable|string|max:150',
            'promise_proof_photo' => 'nullable|image|max:10240',
            'promise_proof_photo_base64' => 'nullable|string',
            'remove_promise_proof_photo' => 'nullable|boolean',
        ]);

        $updateData = [];
        if ($request->filled('customer_signature')) {
            $updateData['customer_promise_signature'] = $request->customer_signature;
            $updateData['promise_signer_name'] = $request->input('signer_name') ?: ($invoice->customer?->name ?? 'Pelanggan');
            $updateData['promise_signed_at'] = now();
        } elseif ($request->filled('signer_name')) {
            $updateData['promise_signer_name'] = $request->input('signer_name');
        }

        if ($request->filled('collector_signature')) {
            $updateData['collector_promise_signature'] = $request->collector_signature;
            $updateData['promise_collector_name'] = $request->input('collector_name') ?: (auth()->user()?->name ?? 'Petugas Penagihan');
            $updateData['promise_signed_at'] = now();
        } elseif ($request->filled('collector_name')) {
            $updateData['promise_collector_name'] = $request->input('collector_name');
        }

        $photoPath = self::handlePromiseProofPhotoUpload($request, $invoice);
        if ($photoPath === '__REMOVE__') {
            $updateData['promise_proof_photo'] = null;
        } elseif (!empty($photoPath)) {
            $updateData['promise_proof_photo'] = $photoPath;
            if (empty($invoice->promise_signed_at) && empty($updateData['promise_signed_at'])) {
                $updateData['promise_signed_at'] = now();
            }
        }

        if (!empty($updateData)) {
            $invoice->update($updateData);

            \App\Models\AuditLog::createLog(
                'TTD & Foto Bukti Janji Bayar',
                $invoice,
                null,
                now()->toDateTimeString(),
                "Tanda tangan digital / foto bukti pelanggan & petugas disimpan untuk tagihan #{$invoice->invoice_number}"
            );
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Data tanda tangan & foto bukti janji bayar berhasil disimpan.',
                'invoice' => $invoice->fresh(),
            ]);
        }

        return back()->with('success', 'Data tanda tangan & foto bukti janji bayar berhasil disimpan.');
    }

    /**
     * Proses Upload / Base64 Foto Bukti Pelanggan dengan Petugas pada Janji Bayar
     */
    public static function handlePromiseProofPhotoUpload(Request $request, Invoice $invoice): ?string
    {
        if ($request->hasFile('promise_proof_photo') && $request->file('promise_proof_photo')->isValid()) {
            self::deletePromiseProofPhotoFile($invoice->promise_proof_photo);
            return $request->file('promise_proof_photo')->store('promise-proofs', 'public');
        }

        if ($request->filled('promise_proof_photo_base64')) {
            $raw = trim((string) $request->input('promise_proof_photo_base64'));
            if (preg_match('#^data:image/(jpeg|jpg|png|webp);base64,(.+)$#i', $raw, $m)) {
                $ext = strtolower($m[1]) === 'jpeg' ? 'jpg' : strtolower($m[1]);
                $binary = base64_decode($m[2], true);
                if ($binary !== false && strlen($binary) > 50) {
                    self::deletePromiseProofPhotoFile($invoice->promise_proof_photo);
                    $filename = 'promise-proofs/promise_proof_' . $invoice->id . '_' . time() . '_' . substr(md5((string) mt_rand()), 0, 6) . '.' . $ext;
                    \Illuminate\Support\Facades\Storage::disk('public')->put($filename, $binary);
                    return $filename;
                }
            }
        }

        if ($request->boolean('remove_promise_proof_photo')) {
            self::deletePromiseProofPhotoFile($invoice->promise_proof_photo);
            return '__REMOVE__';
        }

        return null;
    }

    public static function deletePromiseProofPhotoFile(?string $path): void
    {
        if (empty($path) || str_starts_with($path, 'data:') || str_starts_with($path, 'http')) {
            return;
        }
        $clean = ltrim(preg_replace('#^/?storage/#', '', $path), '/');
        try {
            if (\Illuminate\Support\Facades\Storage::disk('public')->exists($clean)) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($clean);
            }
        } catch (\Throwable $e) {
            // Ignore cleanup failure
        }
    }

    public function update(Request $request, Invoice $invoice)
    {
        $this->authorizeInvoiceAction('invoices_edit', $invoice);

        $request->validate([
            'amount' => 'required|numeric|min:0',
            'due_date' => 'required|date',
            'issued_date' => 'required|date',
        ]);

        if ($invoice->status === 'paid' && abs((float) $request->amount - (float) $invoice->amount) > 0.01) {
            return back()->with('error', 'Nominal tagihan yang sudah LUNAS tidak dapat diubah langsung. Lakukan rollback/batal pembayaran terlebih dahulu agar catatan kas tetap sinkron.');
        }

        $oldDueDate = $invoice->due_date?->format('Y-m-d');
        $oldIssuedDate = $invoice->issued_date?->format('Y-m-d');

        $invoice->fill($request->only('amount', 'due_date', 'issued_date'));

        if ($oldDueDate !== $request->due_date && $oldIssuedDate === $request->issued_date && !$invoice->is_reseller_balance) {
            $schedule = app(\App\Services\BillingIsolationSchedule::class);
            $settings = $schedule->settings();
            $time = preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $settings['isolate_time'] ?? '', $parts) ? [$parts[1], $parts[2]] : [0, 0];
            $invoice->isolation_at = \Carbon\CarbonImmutable::parse($request->due_date, $schedule->timezone())
                ->setTime((int) $time[0], (int) $time[1], 0)
                ->setTimezone(config('app.timezone', 'UTC'));
        }

        $invoice->save();
        return back()->with('success', 'Tagihan berhasil diperbarui.');
    }

    public function destroy(Invoice $invoice)
    {
        $this->authorizeInvoiceAction('invoices_delete', $invoice);
        $invoice->delete();
        return back()->with('success', 'Tagihan berhasil dihapus.');
    }

    public function stopSementara(Request $request, Invoice $invoice, \App\Services\CutiBillingService $cutiBilling)
    {
        $this->authorizeInvoiceAction('invoices_stop_sementara', $invoice);
        $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'reason' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        $customer = $invoice->customer;
        if (!$customer || $customer->isInPencabutanOrTerminated()) {
            return redirect()->back()->with('error', 'Pelanggan tidak ditemukan atau sedang dalam status berhenti/pencabutan.');
        }

        $oldStatus = $customer->status;
        $reason = $request->input('reason') ?: $request->input('notes') ?: 'Cuti berlangganan sementara';
        $result = $cutiBilling->startOrUpdateCuti(
            $customer,
            $request->start_date,
            $request->end_date,
            $reason,
            auth()->user(),
            true,
        );

        $actionLog = !empty($result['scheduled'])
            ? "Jadwal Stop Sementara / Cuti ({$request->start_date} s/d {$request->end_date}) disimpan; layanan tetap aktif hingga {$request->start_date}"
            : "Layanan pelanggan di-Stop Sementara / Cuti ({$request->start_date} s/d {$request->end_date}) Alasan: {$reason} dari invoice #{$invoice->invoice_number} oleh " . (auth()->user()?->name ?? 'Petugas');

        \App\Models\AuditLog::createLog(
            'Stop Sementara (Cuti) Layanan',
            $customer,
            $oldStatus,
            $customer->status,
            $actionLog
        );

        $msg = !empty($result['scheduled'])
            ? "Jadwal Stop Sementara (Cuti) pelanggan {$customer->name} berhasil dicatat untuk {$request->start_date} s/d {$request->end_date}."
            : "Pelanggan {$customer->name} berhasil di-Stop Sementara (Cuti) mulai {$request->start_date} sampai {$request->end_date}. Biaya cuti Rp 0 & tagihan bulan berjalan telah disesuaikan ke hari pakai aktif.";

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Lanjutkan kembali layanan pelanggan (Selesai Cuti / Buka Isolir)
     */
    public function lanjutkanLangganan(Request $request, Invoice $invoice, \App\Services\RadiusService $radius, \App\Services\CutiBillingService $cutiBilling)
    {
        $user = auth()->user();
        if (!$user) {
            abort(403, 'Akses tidak diizinkan.');
        }
        $perm = $invoice->customer?->suspend_end ? 'invoices_stop_sementara' : 'customers_active_suspend';
        if (!$this->isInvoiceAdmin($user) && !$user->can($perm) && !$user->can('invoices_stop_sementara') && !$user->can('customers_active_suspend')) {
            abort(403, 'Anda tidak memiliki hak akses untuk melanjutkan langganan / membuka isolir.');
        }
        $this->authorizeInvoiceAction($user->can('invoices_stop_sementara') ? 'invoices_stop_sementara' : 'customers_active_suspend', $invoice);

        $customer = $invoice->customer;
        if (!$customer) {
            return redirect()->back()->with('error', 'Data pelanggan tidak ditemukan.');
        }

        if ($customer->status !== 'suspended' && !$customer->hasScheduledCuti()) {
            return redirect()->back()->with('info', "Pelanggan {$customer->name} sudah dalam status aktif.");
        }

        $wasCuti = !empty($customer->suspend_end);
        $oldSuspendEnd = $customer->suspend_end?->format('Y-m-d');

        if ($wasCuti) {
            $resumeResult = $cutiBilling->resumeFromCuti($customer, now($cutiBilling->timezone()), $user, true);
            $customer->refresh();
        } else {
            // Buka isolir manual via BillingIsolationService agar pembebasan isolir & retry sinkronisasi RADIUS 100% andal
            $billingIsolation = app(\App\Services\BillingIsolationService::class);
            $hasDue = $billingIsolation->hasDueBalance($customer, respectOverrides: false);
            $billingIsolation->setConnectionForBilling($customer, true, deferSync: false, exemptCurrentOverdue: $hasDue);
            $customer->refresh();
        }

        $actionTitle = $wasCuti ? 'Lanjut Berlangganan (Selesai Cuti)' : 'Buka Isolir Layanan';
        $logDetail = $wasCuti
            ? "Masa cuti selesai / dilanjutkan kembali (sebelumnya terjadwal s/d " . ($oldSuspendEnd ?: '-') . ") oleh " . ($user->name ?? 'Petugas')
            : "Layanan dibuka dari isolir oleh " . ($user->name ?? 'Petugas');

        \App\Models\AuditLog::createLog(
            $actionTitle,
            $customer,
            'suspended',
            'active',
            $logDetail
        );

        $msg = $wasCuti
            ? "Layanan internet pelanggan {$customer->name} berhasil dilanjutkan kembali. Sisa pemakaian aktif siap dihitung otomatis sesuai hari pakai."
            : "Isolir layanan pelanggan {$customer->name} berhasil dibuka dan aktif kembali.";

        return redirect()->back()->with('success', $msg);
    }

    public function stopPermanen(Request $request, Invoice $invoice, \App\Services\RadiusService $radius)
    {
        $this->authorizeInvoiceAction('invoices_stop_permanen', $invoice);

        $request->validate([
            'reason' => 'nullable|string',
            'notes' => 'nullable|string',
            'lead_technician_id' => 'nullable|exists:users,id',
        ]);

        $customer = $invoice->customer;
        if (!$customer) {
            return redirect()->back()->with('error', 'Data pelanggan tidak ditemukan pada tagihan ini.');
        }

        $reason = $request->input('reason') ?: 'Stop Permanen dari Tagihan Invoice #' . $invoice->invoice_number;
        $notes = $request->input('notes') ?: '';

        // 1. Update status pelanggan menjadi terminated & putus RADIUS
        $wasAlreadyTerminated = $customer->status === 'terminated';
        if ($wasAlreadyTerminated && (!empty($customer->billing_isolated_at) || !empty($customer->suspend_start) || !empty($customer->suspend_end))) {
            $customer->clearTransientSuspensionFields();
            $customer->saveQuietly();
        }
        if (!$wasAlreadyTerminated) {
            \App\Services\AffiliateService::handleEarlyTerminationPenalty($customer, now()->toDateString());

            $customer->update([
                'status' => 'terminated',
                'cancel_date' => now()->toDateString(),
                'cancel_reason' => $reason,
                'notes' => $notes ? ($customer->notes ? $customer->notes . ' | ' . $notes : $notes) : $customer->notes,
            ]);

            $radius->guard(function($r) use ($customer) {
                $r->syncCustomer($customer);
                $accounts = $r->customerAccounts($customer);
                foreach (array_keys($accounts) as $username) {
                    $r->removeUser($username);
                    $r->disconnect($username);
                }
            });

            \App\Models\AuditLog::createLog(
                'Stop Permanen Pelanggan (CBP)',
                $customer,
                'active',
                'terminated',
                "Pelanggan diputus permanen dari invoice #{$invoice->invoice_number} oleh " . (auth()->user()?->name ?? 'Petugas') . " - Alasan: {$reason}"
            );
        }

        // 2. Otomatis buat data CBP / Cabut Perangkat HANYA jika fitur CBP aktif untuk mitra & masih ada perangkat yang belum selesai dicabut
        $custCompany = $customer->company_id
            ? \App\Models\Company::findSafe($customer->company_id)
            : \App\Models\Company::holding();
        if ($custCompany && !$custCompany->hasFeature('cbp_dismantle_enabled')) {
            return redirect()->back()->with('success', "Pelanggan {$customer->name} berhasil di-Stop Permanen (Tanpa antrean tarik perangkat CBP sesuai pengaturan mitra).");
        }

        $existingCbp = \App\Models\CbpRequest::where('customer_id', $customer->id)
            ->whereIn('status', ['pending', 'assigned'])
            ->first();

        if (!$existingCbp && !$customer->needsDeviceDismantleCbp()) {
            $alreadyDismantled = $customer->hasCompletedDismantleWithoutNewEquipment();
            $infoMessage = $alreadyDismantled
                ? "Pelanggan {$customer->name} berhasil dipastikan Stop Permanen. Pencabutan perangkat sudah selesai pada tiket CBP sebelumnya sehingga tidak dibuat tiket CBP baru."
                : "Pelanggan {$customer->name} berhasil di-Stop Permanen. Tiket CBP tidak dibuat karena tidak ada perangkat/instalasi aktif.";

            return redirect()->back()->with('success', $infoMessage);
        }

        $tunggakanNominal = $invoice->remaining > 0 ? $invoice->remaining : $invoice->amount;
        $tunggakanStr = number_format($tunggakanNominal, 0, ',', '.');
        $cbpNotes = "Eskalasi Stop Permanen dari Tagihan #{$invoice->invoice_number} (Tunggakan: Rp {$tunggakanStr})." . ($notes ? " Catatan: {$notes}" : "");

        // Resolusi penanggung jawab CBP (assigned_to) dan kontak WhatsApp sesuai Area Pelanggan
        $customerAreaId = $customer->area_id;
        $targetUser = null;
        $recipientName = 'Kepala Teknisi / Tim Maintenance';
        $targetPhone = '';

        if ($request->filled('lead_technician_id')) {
            // Jika user memilih personil spesifik di dropdown
            $targetUser = \App\Models\User::find($request->lead_technician_id);
            if ($targetUser) {
                $recipientName = $targetUser->name . ($targetUser->role ? ' (' . ucfirst($targetUser->role) . ')' : '');
                $targetPhone = $targetUser->phone ?: '';
            }
        } else {
            // Jika memilih "-- Semua / Default Kepala Teknisi & Maintenance --":
            // 1. Prioritaskan PIC Maintenance / Maintenance-1 / Kepala Teknisi yang bertugas di area pelanggan tersebut
            if ($customerAreaId) {
                $targetUser = \App\Models\User::forAssignment()
                    ->where(function($q) {
                        $q->whereHas('roles', fn($rq) => $rq->whereIn('name', ['kepala teknisi', 'maintenance', 'maintenance-1', 'teknisi']))
                          ->orWhere('role', 'like', '%maintenance%')
                          ->orWhere('role', 'like', '%teknisi%');
                    })
                    ->where(function($q) use ($customerAreaId) {
                        $q->where('area_id', $customerAreaId)
                          ->orWhereJsonContains('accessible_areas', $customerAreaId)
                          ->orWhereJsonContains('accessible_areas', (string) $customerAreaId)
                          ->orWhereHas('employee', fn($eq) => $eq->where('area_id', $customerAreaId));
                    })
                    ->orderByRaw("CASE 
                        WHEN role = 'maintenance-1' THEN 1 
                        WHEN role = 'maintenance' THEN 2 
                        WHEN role = 'kepala teknisi' THEN 3 
                        ELSE 4 
                    END")
                    ->first();
            }

            // 2. Fallback jika tidak ditemukan PIC spesifik per area: ambil Kepala Teknisi / Maintenance umum
            if (!$targetUser) {
                $targetUser = \App\Models\User::whereHas('roles', fn($q) => $q->whereIn('name', ['kepala teknisi', 'maintenance', 'maintenance-1']))
                    ->whereNotNull('phone')
                    ->where('phone', '!=', '')
                    ->first();
            }

            if ($targetUser) {
                $areaLabel = $customer->areaModel ? $customer->areaModel->name : ($customer->area ?: '');
                $roleLabel = $targetUser->role ? ucfirst($targetUser->role) : 'Maintenance';
                $recipientName = $targetUser->name . ' (PIC ' . $roleLabel . ($areaLabel ? ' ' . $areaLabel : '') . ')';
                $targetPhone = $targetUser->phone ?: '';
            }
        }

        $assignedToId = $targetUser ? $targetUser->id : null;
        $scheduledDate = $request->input('scheduled_date') ?: now()->toDateString();

        if (!$existingCbp) {
            $cbp = \App\Models\CbpRequest::create([
                'customer_id' => $customer->id,
                'reason' => $reason,
                'notes' => $cbpNotes,
                'status' => 'pending',
                'scheduled_date' => $scheduledDate,
                'assigned_to' => $assignedToId,
                'created_by' => auth()->id(),
                'sent_to_schedule_at' => now(),
                'sent_to_schedule_by' => auth()->id(),
                'dispatch_notes' => 'Disposisi otomatis dari Stop Permanen Tagihan #' . $invoice->invoice_number . ($targetUser ? ' ke ' . $recipientName : '') . ($notes ? ' | Catatan: ' . $notes : ''),
            ]);

            \App\Models\AuditLog::createLog(
                'Auto CBP dari Invoice Stop Permanen',
                $cbp,
                null,
                'pending',
                "Otomatis membuat tiket Cabut Perangkat untuk {$customer->name} ({$customer->customer_code}) & langsung diteruskan ke Jadwal CBP (" . ($targetUser ? "PIC: {$recipientName}" : "Antrean Jadwal") . " • Tgl: {$scheduledDate}) saat Stop Permanen dari tagihan #{$invoice->invoice_number}."
            );
        } else {
            $cbp = $existingCbp;
            $updateData = [];
            if (!$cbp->sent_to_schedule_at) {
                $updateData['sent_to_schedule_at'] = now();
                $updateData['sent_to_schedule_by'] = auth()->id();
                $updateData['dispatch_notes'] = 'Disposisi ulang Stop Permanen Tagihan #' . $invoice->invoice_number . ($targetUser ? ' ke ' . $recipientName : '') . ($notes ? ' | Catatan: ' . $notes : '');
            }
            if (!$cbp->scheduled_date && $scheduledDate) {
                $updateData['scheduled_date'] = $scheduledDate;
            }
            if (!$cbp->assigned_to && $assignedToId) {
                $updateData['assigned_to'] = $assignedToId;
            }
            if (!empty($updateData)) {
                $cbp->update($updateData);
            }
        }

        // 3. Susun teks disposisi WhatsApp untuk Kepala Teknisi / Tim Maintenance
        $customer->loadMissing(['ont.odp', 'areaModel']);
        $ontText = '-';
        if ($customer->ont) {
            $ontText = ($customer->ont->brand ?: '') . ' ' . ($customer->ont->model ?: '') . ' (SN: ' . ($customer->ont->serial_number ?: '-') . ')';
            if ($customer->ont->odp) {
                $ontText .= ' | ODP: ' . $customer->ont->odp->name;
            }
        }

        $waDateFormatted = \Carbon\Carbon::parse($scheduledDate)->locale('id')->isoFormat('dddd, D MMMM Y');

        $waText = "*DISPOSISI CABUT PERANGKAT (CBP)*\n";
        $waText .= "--------------------------------------\n";
        $waText .= "📌 *No. Tiket CBP:* " . $cbp->cbp_number . "\n";
        $waText .= "📅 *Tgl Rencana Cabut:* " . $waDateFormatted . "\n";
        $waText .= "👤 *Pelanggan:* " . $customer->name . " (" . ($customer->customer_code ?: '-') . ")\n";
        $waText .= "📞 *No. HP:* " . ($customer->phone ?: '-') . "\n";
        $waText .= "📍 *Alamat:* " . ($customer->address ?: '-') . "\n";
        if ($customer->areaModel) {
            $waText .= "🌐 *Wilayah:* " . $customer->areaModel->name . "\n";
        }
        if ($ontText !== '-') {
            $waText .= "📟 *Perangkat ONT:* " . $ontText . "\n";
        }
        $waText .= "⚠️ *Alasan:* " . $reason . "\n";
        $waText .= "💰 *Tunggakan:* Rp " . $tunggakanStr . " (Tagihan #" . $invoice->invoice_number . ")\n";
        if ($notes) {
            $waText .= "📝 *Catatan Admin:* " . $notes . "\n";
        }
        $waText .= "--------------------------------------\n";
        $waText .= "Kepada: *" . $recipientName . "*\n";
        $waText .= "Mohon untuk segera mengatur jadwal tim teknisi untuk penarikan/pencabutan perangkat di lokasi pelanggan.\n";
        $waText .= "Kelola jadwal di sistem: " . route('cbp.jadwal');

        return redirect()->back()->with([
            'success' => $wasAlreadyTerminated
                ? "Tiket Cabut Perangkat baru ({$cbp->cbp_number}) berhasil dibuat untuk {$customer->name} yang sudah berstatus Stop Permanen."
                : "Pelanggan {$customer->name} berhasil di-Stop Permanen & otomatis masuk antrean Cabut Perangkat ({$cbp->cbp_number}).",
            'cbp_dispatch' => [
                'cbp_id' => $cbp->id,
                'cbp_number' => $cbp->cbp_number,
                'customer_name' => $customer->name,
                'customer_code' => $customer->customer_code,
                'phone' => $targetPhone,
                'whatsapp_text' => $waText,
                'schedule_url' => route('cbp.index'),
            ]
        ]);
    }

    public function print(Invoice $invoice, Request $request)
    {
        $invoice->load([
            'customer' => fn ($q) => $q->withoutGlobalScopes(),
            'customer.package' => fn ($q) => $q->withoutGlobalScopes(),
            'customer.areaModel' => fn ($q) => $q->withoutGlobalScopes(),
            'payments' => fn ($q) => $q->withoutGlobalScopes(),
            'payments.collector',
            'company',
        ]);
        $isCustomerPortal = $request->routeIs('customer-area.*');
        
        $invCompany = $invoice->company ?: ($invoice->company_id ? \App\Models\Company::find($invoice->company_id) : null);
        if ($invCompany) {
            $isHolding = (bool) $invCompany->is_holding || (int) $invCompany->id === 1;
            $resolvedName = $isHolding
                ? (\App\Models\Setting::get('company_name') ?: $invCompany->name ?: $invCompany->brand_name)
                : ($invCompany->name ?: $invCompany->brand_name);
            $company = [
                'name' => $resolvedName,
                'address' => $invCompany->address ?: \App\Models\Setting::get('company_address', 'Layanan Internet Cepat & Stabil'),
                'phone' => $invCompany->phone ?: \App\Models\Setting::get('company_phone', ''),
                'email' => $invCompany->email ?: \App\Models\Setting::get('company_email', ''),
                'website' => $invCompany->website ?: \App\Models\Setting::get('company_website', ''),
                'logo' => $invCompany->logo_url ?: \App\Models\Setting::get('company_logo', null),
            ];
            $banks = $invCompany->getEffectivePaymentBanks();
        } else {
            $company = [
                'name' => \App\Models\Setting::get('company_name', config('app.name', 'VIRUZS')),
                'address' => \App\Models\Setting::get('company_address', 'Layanan Internet Cepat & Stabil'),
                'phone' => \App\Models\Setting::get('company_phone', ''),
                'email' => \App\Models\Setting::get('company_email', ''),
                'website' => \App\Models\Setting::get('company_website', ''),
                'logo' => \App\Models\Setting::get('company_logo', null),
            ];
            $banks = json_decode(\App\Models\Setting::get('payment_banks', '[]'), true) ?: [];
        }

        $template = \App\Http\Controllers\SettingController::resolveInvoiceTemplate($request->query('template'));

        if ($request->query('mode') === 'pdf') {
            $logoBase64 = $this->resolveCompanyLogoBase64($company['logo'] ?? null);
            $paper = $request->query('paper') === 'a5' ? 'a5' : 'a4';

            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('print.invoice-pdf', [
                'invoice' => $invoice,
                'company' => $company,
                'banks' => $banks,
                'logoBase64' => $logoBase64,
                'template' => $template,
                'paper' => $paper,
                'isCustomerPortal' => $isCustomerPortal,
            ]);

            if ($template === 'thermal_pro') {
                // Dynamic compact thermal roll height (no wasted blank paper tail)
                $bankLines = ($invoice->status !== 'paid') ? count($banks) : 0;
                $thermalHeightPt = 335
                    + (!empty($logoBase64) ? 35 : 0)
                    + ($bankLines * 24)
                    + (!empty($invoice->notes) ? 24 : 0);
                $pdf->setPaper([0, 0, 226.77, max(340, min(540, $thermalHeightPt))], 'portrait');
            } elseif ($paper === 'a5') {
                $pdf->setPaper('a5', 'portrait');
            } else {
                $pdf->setPaper('a4', 'portrait');
            }

            $prefix = $invoice->status === 'paid' ? 'Kwitansi' : 'Invoice';
            return $pdf->download($prefix . '_' . ($invoice->invoice_number ?: $invoice->id) . '.pdf');
        }

        return view('print.invoice', compact('invoice', 'company', 'banks', 'template', 'isCustomerPortal'));
    }

    /**
     * Cetak Surat Pernyataan Komitmen Janji Bayar
     */
    public function printPromise(Invoice $invoice, Request $request)
    {
        $invoice->load(['customer.package', 'customer.areaModel', 'payments', 'company']);

        $invCompany = $invoice->company ?: ($invoice->company_id ? \App\Models\Company::find($invoice->company_id) : null);
        if ($invCompany) {
            $isHolding = (bool) $invCompany->is_holding || (int) $invCompany->id === 1;
            $resolvedName = $isHolding
                ? (\App\Models\Setting::get('company_name') ?: $invCompany->name ?: $invCompany->brand_name)
                : ($invCompany->name ?: $invCompany->brand_name);
            $company = [
                'name' => $resolvedName,
                'address' => $invCompany->address ?: \App\Models\Setting::get('company_address', 'Layanan Internet Cepat & Stabil'),
                'phone' => $invCompany->phone ?: \App\Models\Setting::get('company_phone', ''),
                'email' => $invCompany->email ?: \App\Models\Setting::get('company_email', ''),
                'website' => $invCompany->website ?: \App\Models\Setting::get('company_website', ''),
                'logo' => $invCompany->logo_url ?: \App\Models\Setting::get('company_logo', null),
            ];
        } else {
            $company = [
                'name' => \App\Models\Setting::get('company_name', config('app.name', 'VIRUZS')),
                'address' => \App\Models\Setting::get('company_address', 'Layanan Internet Cepat & Stabil'),
                'phone' => \App\Models\Setting::get('company_phone', ''),
                'email' => \App\Models\Setting::get('company_email', ''),
                'website' => \App\Models\Setting::get('company_website', ''),
                'logo' => \App\Models\Setting::get('company_logo', null),
            ];
        }

        $customer = $invoice->customer;
        $logoBase64 = $this->resolveCompanyLogoBase64($company['logo'] ?? null);
        $proofPhotoBase64 = !empty($invoice->promise_proof_photo)
            ? (str_starts_with($invoice->promise_proof_photo, 'data:image/')
                ? $invoice->promise_proof_photo
                : $this->resolveCompanyLogoBase64($invoice->promise_proof_photo))
            : null;
        $isPdf = ($request->query('mode') === 'pdf');

        if ($isPdf) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('print.janji-bayar', compact('invoice', 'customer', 'company', 'logoBase64', 'proofPhotoBase64', 'isPdf'))
                ->setPaper('a4', 'portrait');
            return $pdf->download('Surat_Janji_Bayar_' . ($invoice->invoice_number ?: $invoice->id) . '.pdf');
        }

        return view('print.janji-bayar', compact('invoice', 'customer', 'company', 'logoBase64', 'proofPhotoBase64', 'isPdf'));
    }

    private function resolveCompanyLogoBase64(?string $logoPath): ?string
    {
        if (empty($logoPath)) {
            return null;
        }
        $clean = ltrim(preg_replace('#^/?storage/#', '', $logoPath), '/');
        $candidates = [
            storage_path('app/public/' . $clean),
            public_path('storage/' . $clean),
            public_path($logoPath),
        ];
        foreach ($candidates as $file) {
            if (is_file($file) && is_readable($file)) {
                $mime = @mime_content_type($file) ?: 'image/png';
                return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($file));
            }
        }
        return null;
    }

    /**
     * Aksi Upgrade / Downgrade Paket Pelanggan dari Invoice
     */
    public function changePackage(Request $request, Invoice $invoice, \App\Services\RadiusService $radius)
    {
        $this->authorizeInvoiceAction('invoices_change_package', $invoice);
        $request->validate([
            'new_package_id' => 'required|exists:internet_packages,id',
            'billing_action' => 'required|in:prorata_diff,replace_invoice,next_month_only',
            'start_date' => 'nullable|date',
            'effective_date' => 'nullable|date',
            'sync_radius' => 'nullable|boolean',
            'notes' => 'nullable|string',
            'pay_now' => 'nullable|boolean',
            'payment_method' => 'nullable|string',
        ]);

        $customer = $invoice->customer;
        if (!$customer) {
            return back()->withErrors(['error' => 'Pelanggan untuk tagihan ini tidak ditemukan.']);
        }

        $oldPackage = $customer->package;
        $newPackage = \App\Models\InternetPackage::findOrFail($request->new_package_id);

        if ($oldPackage && $oldPackage->id == $newPackage->id) {
            return back()->withErrors(['error' => 'Paket baru sama dengan paket pelanggan saat ini.']);
        }

        $oldPrice = (float) ($oldPackage?->price ?? 0);
        $newPrice = (float) $newPackage->price;
        $isUpgrade = $newPrice >= $oldPrice;
        $actionLabel = $isUpgrade ? 'Upgrade' : 'Downgrade';
        $actionType = $isUpgrade ? 'upgrade' : 'downgrade';

        $issueDateSetting = (int) \App\Models\Setting::forCompany($invoice->company_id ?: ($customer->company_id ?? null), 'invoice_issue_date', '1');

        // 1. Tentukan tanggal awal terbit invoice / awal siklus penagihan ($startDate)
        if ($request->filled('start_date')) {
            $startDate = \Carbon\Carbon::parse($request->start_date);
        } elseif ($invoice->issued_date) {
            $startDate = \Carbon\Carbon::parse($invoice->issued_date);
        } else {
            $periodYear = $invoice->period_year ?: now()->year;
            $periodMonth = $invoice->period_month ?: now()->month;
            $startDate = \Carbon\Carbon::create($periodYear, $periodMonth, min(28, max(1, $issueDateSetting)));
        }

        // 2. Tanggal efektif perubahan / pembayaran ($effectiveDate)
        $effectiveDate = $request->effective_date ? \Carbon\Carbon::parse($request->effective_date) : now();

        // 3. Akhir siklus penagihan ($cycleEndDate) = 1 bulan penuh sejak tanggal terbit
        $cycleEndDate = $startDate->copy()->addMonth();
        $totalCycleDays = max(1, (int) $startDate->diffInDays($cycleEndDate));

        // 1. Penyesuaian Billing
        if ($request->billing_action === 'prorata_diff') {
            // Pemakaian ke belakang (Paket Lama): Dari startDate s/d sebelum effectiveDate
            $pastDays = 0;
            if ($effectiveDate->gt($startDate)) {
                $pastDays = min($totalCycleDays, (int) $startDate->diffInDays($effectiveDate));
            }

            // Pemakaian ke depan (Paket Baru): Dari effectiveDate s/d cycleEndDate
            $futureDays = max(0, $totalCycleDays - $pastDays);

            // Perhitungan Biaya Prorata
            $pastAmount = $pastDays > 0 ? (int) round(($oldPrice / $totalCycleDays) * $pastDays) : 0;
            $futureAmount = (int) round(($newPrice / $totalCycleDays) * $futureDays);

            // Terapkan PPN jika ada
            $taxPpn = (float) ($customer->tax_ppn ?? \App\Models\Setting::forCompany($invoice->company_id ?: ($customer->company_id ?? null), 'tax_ppn', '0'));
            if ($taxPpn > 0) {
                $pastAmount = (int) round($pastAmount + ($pastAmount * ($taxPpn / 100)));
                $futureAmount = (int) round($futureAmount + ($futureAmount * ($taxPpn / 100)));
            }

            // Total tagihan prorata untuk satu periode siklus penagihan
            $totalProrataAmount = (int) ($pastAmount + $futureAmount);
            $oldPackageName = $oldPackage?->name ?? 'Paket Lama';
            $pastEndDateStr = $pastDays > 0 ? $effectiveDate->copy()->subDay()->translatedFormat('d M') : $startDate->translatedFormat('d M');
            $futureEndDateStr = $cycleEndDate->copy()->subDay()->translatedFormat('d M Y');
            $rincianStr = "Prorata {$actionLabel} ke {$newPackage->name} [Lama: {$startDate->translatedFormat('d M')} - {$pastEndDateStr} ({$pastDays} hari, {$oldPackageName}) @ Rp " . number_format($pastAmount, 0, ',', '.') . " + Baru: {$effectiveDate->translatedFormat('d M')} - {$futureEndDateStr} ({$futureDays} hari, {$newPackage->name}) @ Rp " . number_format($futureAmount, 0, ',', '.') . " = Total Rp " . number_format($totalProrataAmount, 0, ',', '.') . "]";

            if (in_array($invoice->status, ['unpaid', 'partial', 'overdue'])) {
                $invoice->amount = $totalProrataAmount;
                $invoice->billing_type = $actionType;
                $invoice->is_prorata = true;
                $invoice->notes = $invoice->notes ? $invoice->notes . ' | ' . $rincianStr : $rincianStr;
                if ($request->filled('notes')) {
                    $invoice->notes .= ' (' . $request->notes . ')';
                }
                
                $totalPaid = (int) round($invoice->payments()->where('status', 'verified')->sum('amount'));
                $invoice->status = $totalPaid >= $totalProrataAmount ? 'paid' : ($totalPaid > 0 ? 'partial' : 'unpaid');
                $invoice->save();

                // Jika dicentang opsi bayar lunas seketika
                $remainingProrata = max(0, $totalProrataAmount - $totalPaid);
                if ($request->boolean('pay_now') && $remainingProrata > 0) {
                    if ($invoice->payments()->where('status', 'pending')->exists()) {
                        return back()->withErrors(['error' => "Invoice #{$invoice->invoice_number} masih memiliki setoran pending menunggu validasi. Selesaikan di menu Validasi Setoran terlebih dahulu sebelum bayar lunas seketika."]);
                    }
                    $payMethod = $request->payment_method ?: 'cash';
                    $invoice->payments()->create([
                        'customer_id' => $customer->id,
                        'payment_date' => now(),
                        'amount' => $remainingProrata,
                        'payment_method' => $payMethod,
                        'status' => 'verified',
                        'notes' => 'Pembayaran lunas seketika saat ' . $actionLabel . ' paket',
                        'collected_by' => auth()->id(),
                    ]);
                    $invoice->update([
                        'status' => 'paid',
                    ]);
                }
            } else {
                // Jika invoice berjalan sudah lunas, hitung selisih dari nilai yang telah dibayar
                $paidAmount = (int) round($invoice->amount);
                $diff = (int) round($totalProrataAmount - $paidAmount);

                if ($diff > 0) {
                    $newInv = Invoice::create([
                        'customer_id' => $customer->id,
                        'period_month' => $invoice->period_month ?: $effectiveDate->month,
                        'period_year' => $invoice->period_year ?: $effectiveDate->year,
                        'amount' => $diff,
                        'due_date' => now()->addDays(7),
                        'issued_date' => now(),
                        'status' => 'unpaid',
                        'is_prorata' => true,
                        'billing_type' => $actionType,
                        'is_reseller_balance' => false,
                        'notes' => "Selisih {$actionLabel} ke {$newPackage->name} periode " . $effectiveDate->translatedFormat('F Y') . " [Prorata Baru: {$futureDays} hari (Rp " . number_format($futureAmount, 0, ',', '.') . ") - Sisa Lama: Rp " . number_format(max(0, $paidAmount - $pastAmount), 0, ',', '.') . " = Rp " . number_format($diff, 0, ',', '.') . "]" . ($request->notes ? ' - ' . $request->notes : ''),
                    ]);

                    if ($request->boolean('pay_now')) {
                        $payMethod = $request->payment_method ?: 'cash';
                        $newInv->payments()->create([
                            'customer_id' => $customer->id,
                            'payment_date' => now(),
                            'amount' => $diff,
                            'payment_method' => $payMethod,
                            'status' => 'verified',
                            'notes' => 'Pembayaran lunas selisih saat ' . $actionLabel . ' paket',
                            'collected_by' => auth()->id(),
                        ]);
                        $newInv->update([
                            'status' => 'paid',
                        ]);
                    }
                } elseif ($diff < 0) {
                    $noteAppend = "Kelebihan bayar {$actionLabel} sebesar Rp " . number_format(abs($diff), 0, ',', '.');
                    $invoice->notes = $invoice->notes ? $invoice->notes . ' | ' . $noteAppend : $noteAppend;
                    $invoice->save();
                }
            }
        } elseif ($request->billing_action === 'replace_invoice') {
            if (in_array($invoice->status, ['paid', 'partial'], true) || $invoice->payments()->where('status', 'verified')->exists()) {
                return back()->withErrors(['error' => 'Aksi Ubah Nominal Penuh tidak dapat digunakan pada tagihan yang sudah lunas atau memiliki pembayaran masuk. Gunakan Prorata atau Rollback pembayaran terlebih dahulu.']);
            }
            $taxPpn = (float) ($customer->tax_ppn ?? \App\Models\Setting::get('tax_ppn', '0'));
            $effectiveNewPrice = (int) round($taxPpn > 0 ? $newPrice + ($newPrice * ($taxPpn / 100)) : $newPrice);
            if (in_array($invoice->status, ['unpaid', 'partial', 'overdue'])) {
                $invoice->amount = $effectiveNewPrice;
                $invoice->is_prorata = false;
                $invoice->billing_type = $actionType;
                $noteAppend = "{$actionLabel} ke {$newPackage->name} (Nominal tagihan diubah ke tarif penuh paket baru)";
                $invoice->notes = $invoice->notes ? $invoice->notes . ' | ' . $noteAppend : $noteAppend;
                if ($request->filled('notes')) {
                    $invoice->notes .= ' (' . $request->notes . ')';
                }
                $totalPaid = (int) round($invoice->payments()->where('status', 'verified')->sum('amount'));
                $invoice->status = $totalPaid >= $effectiveNewPrice ? 'paid' : ($totalPaid > 0 ? 'partial' : 'unpaid');
                $invoice->save();

                $remainingReplace = max(0, $effectiveNewPrice - $totalPaid);
                if ($request->boolean('pay_now') && $remainingReplace > 0) {
                    if ($invoice->payments()->where('status', 'pending')->exists()) {
                        return back()->withErrors(['error' => "Invoice #{$invoice->invoice_number} masih memiliki setoran pending menunggu validasi. Selesaikan di menu Validasi Setoran terlebih dahulu sebelum bayar lunas seketika."]);
                    }
                    $payMethod = $request->payment_method ?: 'cash';
                    $invoice->payments()->create([
                        'customer_id' => $customer->id,
                        'payment_date' => now(),
                        'amount' => $remainingReplace,
                        'payment_method' => $payMethod,
                        'status' => 'verified',
                        'notes' => 'Pembayaran lunas seketika saat ' . $actionLabel . ' paket',
                        'collected_by' => auth()->id(),
                    ]);
                    $invoice->update([
                        'status' => 'paid',
                    ]);
                }
            }
        } elseif ($request->billing_action === 'next_month_only') {
            $invoice->billing_type = $actionType;
            $noteAppend = "{$actionLabel} ke {$newPackage->name} (Efektif tagihan periode berikutnya)";
            $invoice->notes = $invoice->notes ? $invoice->notes . ' | ' . $noteAppend : $noteAppend;
            if ($request->filled('notes')) {
                $invoice->notes .= ' (' . $request->notes . ')';
            }
            $invoice->save();
        }

        // 2. Update Paket Pelanggan
        $customer->update([
            'package_id' => $newPackage->id,
        ]);

        // 3. Sinkronisasi Profile RADIUS & Disconnect Session
        if ($request->boolean('sync_radius', true)) {
            $radius->guard(function($r) use ($customer) {
                $r->syncCustomer($customer);
                $accounts = $r->customerAccounts($customer);
                foreach (array_keys($accounts) as $username) {
                    $r->disconnect($username);
                }
            });
        }

        \App\Models\AuditLog::createLog(
            'Ubah Paket Internet (' . $actionLabel . ')',
            $customer,
            $oldPackage?->name ?? 'Paket Lama',
            $newPackage->name,
            "Perubahan paket dari " . ($oldPackage?->name ?? 'Paket Lama') . " ke {$newPackage->name} diproses dari invoice #{$invoice->invoice_number} oleh " . (auth()->user()?->name ?? 'Petugas')
        );

        return redirect()->back()->with('success', "Pelanggan {$customer->name} berhasil di-{$actionLabel} ke paket {$newPackage->name}." . ($request->boolean('sync_radius', true) ? ' Profile kecepatan RADIUS telah disinkronkan.' : ''));
    }

    public function export(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $billingTz = config('billing.timezone', 'Asia/Jakarta');
        $today = now($billingTz)->startOfDay();
        $cycleEnd = $request->filled('end_date') ? \Carbon\Carbon::parse($request->end_date, $billingTz)->endOfDay() : now($billingTz)->endOfMonth();
        $query = Invoice::with(['customer.areaModel', 'customer.package', 'payments.collector'])
            ->where('is_reseller_balance', false)
            ->where('invoice_number', 'not like', 'INV-MIG-%')
            ->where('status', '!=', 'cancelled')
            ->whereDoesntHave('customer', fn($q) => $q->whereIn('service_status', ['gratis', 'free_home']));
        \App\Services\DataPrivacyMaskingService::applyInvoiceFilter($query, 'invoices.customer_id', null, 'invoices');

        $isAreaRestricted = auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->can('invoices_view_all');
        $userAreaIds = auth()->check() ? auth()->user()->getAccessibleAreaIds() : [];

        if ($isAreaRestricted) {
            if (auth()->user()->can('invoices_view_area')) {
                $query->whereHas('customer', fn($cq) => $cq->whereIn('area_id', $userAreaIds));
            } else {
                $query->whereHas('customer', fn($cq) => $cq->where('sales_id', auth()->id()));
            }
        }

        $tab = $request->query('tab', 'semua');
        $listingPeriod = \App\Support\InvoiceListingPeriod::resolve($request);
        $this->applyTabFilter($query, $tab, $today, $cycleEnd, $listingPeriod);

        if ($request->filled('search')) {
            $search = strtolower($request->search);
            $query->where(function($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhereHas('customer', function($q2) use ($search) {
                      $q2->where('name', 'like', "%{$search}%")
                         ->orWhere('phone', 'like', "%{$search}%")
                         ->orWhere('customer_code', 'like', "%{$search}%")
                         ->orWhere('area', 'like', "%{$search}%")
                         ->orWhere('address', 'like', "%{$search}%")
                         ->orWhereHas('areaModel', fn($q3) => $q3->where('name', 'like', "%{$search}%"));
                  });
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('area_id')) {
            $query->whereHas('customer', fn($q) => $q->where('area_id', $request->area_id));
        }

        if ($request->filled('package_id')) {
            $query->whereHas('customer', fn($q) => $q->where('package_id', $request->package_id));
        }

        $this->applyBillingTypeFilter($query, $request);

        $this->applyFlexibleDateFilter($query, $request);

        $this->applyBankFilter($query, $request);

        if (in_array($tab, ['terisolir', 'stop_sementara'], true)) {
            \App\Support\IsolatedInvoiceListing::onePerCustomer($query);
        }
        $invoices = $query->latest('id')->get();
        $filename = "Laporan_Tagihan_Invoice_" . date('Ymd_His') . ".csv";

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->stream(function () use ($invoices) {
            $handle = fopen('php://output', 'w');
            fputs($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'No',
                'No. Invoice',
                'Nama Pelanggan',
                'ID Pelanggan',
                'Telepon / WA',
                'Area Cabang',
                'Alamat',
                'Paket Internet',
                'Tipe Tagihan',
                'Tanggal Terbit',
                'Jatuh Tempo',
                'Janji Bayar',
                'Total Tagihan (Rp)',
                'Total Terbayar (Rp)',
                'Sisa Tagihan (Rp)',
                'Status Invoice',
                'Status Pelanggan',
                'Tgl Bayar Terakhir',
                'Metode Bayar',
                'Kolektor'
            ]);

            foreach ($invoices as $idx => $inv) {
                $lastPayment = $inv->payments->first();
                $cName = $lastPayment?->collector?->name;
                if (!$cName && $lastPayment) {
                    if ($lastPayment->payment_method === 'payment_gateway') {
                        $cName = 'Sistem Otomatis (Payment Gateway)';
                    } elseif ($lastPayment->payment_method === 'reseller_balance' && preg_match('/(?:Reseller|Loket|Agen)\s*:\s*([^|,\n]+)/i', $lastPayment->notes ?? '', $m)) {
                        $cName = 'Loket ' . trim($m[1]);
                    }
                }
                $payMethod = '-';
                if ($lastPayment) {
                    if ($lastPayment->payment_method === 'transfer' && preg_match('/\[Transfer ke:\s*(.*?)\s*-/i', $lastPayment->notes ?? '', $bm)) {
                        $payMethod = 'TRANSFER (' . trim($bm[1]) . ')';
                    } else {
                        $payMethod = strtoupper($lastPayment->payment_method);
                    }
                }

                fputcsv($handle, [
                    $idx + 1,
                    $inv->invoice_number,
                    $inv->customer?->name ?? '-',
                    $inv->customer?->customer_code ?? '-',
                    $inv->customer?->phone ?? '-',
                    $inv->customer?->areaModel?->name ?? '-',
                    $inv->customer?->address ?? '-',
                    $inv->customer?->package?->name ?? '-',
                    in_array($inv->billing_type, ['upgrade', 'downgrade'], true)
                        ? ucfirst($inv->billing_type)
                        : ($inv->is_prorata || $inv->billing_type === 'prorata' ? 'Prorata' : 'Reguler'),
                    $inv->issued_date ? $inv->issued_date->format('d/m/Y') : '-',
                    $inv->due_date ? $inv->due_date->format('d/m/Y') : '-',
                    $inv->promise_date ? \Carbon\Carbon::parse($inv->promise_date)->format('d/m/Y') : '-',
                    (float) $inv->amount,
                    (float) $inv->total_paid,
                    (float) $inv->remaining,
                    strtoupper($inv->status),
                    strtoupper($inv->customer?->status ?? 'ACTIVE'),
                    $lastPayment ? \Carbon\Carbon::parse($lastPayment->payment_date)->format('d/m/Y H:i') : '-',
                    $payMethod,
                    $cName ?? '-'
                ]);
            }

            fclose($handle);
        }, 200, $headers);
    }

    public function printList(Request $request)
    {
        $billingTz = config('billing.timezone', 'Asia/Jakarta');
        $today = now($billingTz)->startOfDay();
        $cycleEnd = $request->filled('end_date') ? \Carbon\Carbon::parse($request->end_date, $billingTz)->endOfDay() : now($billingTz)->endOfMonth();
        $query = Invoice::with(['customer.areaModel', 'customer.package', 'payments.collector'])
            ->where('is_reseller_balance', false)
            ->where('invoice_number', 'not like', 'INV-MIG-%')
            ->where('status', '!=', 'cancelled')
            ->whereDoesntHave('customer', fn($q) => $q->whereIn('service_status', ['gratis', 'free_home']));
        \App\Services\DataPrivacyMaskingService::applyInvoiceFilter($query, 'invoices.customer_id', null, 'invoices');

        $isAreaRestricted = auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->can('invoices_view_all');
        $userAreaIds = auth()->check() ? auth()->user()->getAccessibleAreaIds() : [];

        if ($isAreaRestricted) {
            if (auth()->user()->can('invoices_view_area')) {
                $query->whereHas('customer', fn($cq) => $cq->whereIn('area_id', $userAreaIds));
            } else {
                $query->whereHas('customer', fn($cq) => $cq->where('sales_id', auth()->id()));
            }
        }

        $tab = $request->query('tab', 'semua');
        $listingPeriod = \App\Support\InvoiceListingPeriod::resolve($request);
        $this->applyTabFilter($query, $tab, $today, $cycleEnd, $listingPeriod);

        if ($request->filled('search')) {
            $search = strtolower($request->search);
            $query->where(function($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhereHas('customer', function($q2) use ($search) {
                      $q2->where('name', 'like', "%{$search}%")
                         ->orWhere('phone', 'like', "%{$search}%")
                         ->orWhere('customer_code', 'like', "%{$search}%")
                         ->orWhere('area', 'like', "%{$search}%")
                         ->orWhere('address', 'like', "%{$search}%")
                         ->orWhereHas('areaModel', fn($q3) => $q3->where('name', 'like', "%{$search}%"));
                  });
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('area_id')) {
            $query->whereHas('customer', fn($q) => $q->where('area_id', $request->area_id));
        }

        if ($request->filled('package_id')) {
            $query->whereHas('customer', fn($q) => $q->where('package_id', $request->package_id));
        }

        $this->applyBillingTypeFilter($query, $request);

        $this->applyFlexibleDateFilter($query, $request);

        $this->applyBankFilter($query, $request);

        if (in_array($tab, ['terisolir', 'stop_sementara'], true)) {
            \App\Support\IsolatedInvoiceListing::onePerCustomer($query);
        }
        $invoices = $query->latest('id')->get();
        $isPdf = ($request->query('mode') === 'pdf');
        $companyName = \App\Models\Setting::get('company_name', 'VIZBILL ISP BILLING SYSTEM');
        $viewData = [
            'invoices' => $invoices,
            'filters' => $request->all(),
            'printDate' => now()->format('d F Y H:i'),
            'isPdf' => $isPdf,
            'companyName' => $companyName,
        ];

        if ($isPdf) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('print.invoices-list', $viewData)
                ->setPaper('a4', 'landscape');
            return $pdf->download('Daftar_Tagihan_Invoice_' . now()->format('Ymd_His') . '.pdf');
        }

        return view('print.invoices-list', $viewData);
    }

    /**
     * Filter tab invoice yang 100% sinkron dengan penghitungan badge $stats.
     */
    private function applyTabFilter($targetQuery, string $tab, $today, $cycleEnd = null, ?string $listingPeriod = null): void
    {
        $cycleEnd = $cycleEnd ?: now()->endOfMonth();
        $currentPeriodStr = now()->setTimezone(config('billing.timezone', 'Asia/Jakarta'))->format('Y-m');
        $effectivePeriod = $listingPeriod ?: $currentPeriodStr;
        $isCurrentPeriod = ($effectivePeriod === $currentPeriodStr);

        if ($tab === 'prorata') {
            \App\Support\InvoiceProrataFilter::only($targetQuery);
            $targetQuery->whereHas('customer', fn($q) => $q->excludeTerminatedAndPencabutan());
            if (!request()->filled('start_date') && !request()->filled('end_date')) {
                \App\Support\InvoiceListingPeriod::apply($targetQuery, $effectivePeriod);
            }
        } elseif ($tab === 'pasang_baru') {
            [$pbYear, $pbMonth] = array_map('intval', explode('-', $effectivePeriod));
            $pbStart = sprintf('%04d-%02d-01', $pbYear, $pbMonth);
            $pbEnd = \Carbon\Carbon::create($pbYear, $pbMonth, 1)->endOfMonth()->toDateString();
            $targetQuery->where(fn($q) => $q->whereNull('billing_type')->orWhereNotIn('billing_type', ['upgrade', 'downgrade']))
                ->whereHas('customer', fn($q) => $q
                    ->excludeTerminatedAndPencabutan()
                    ->whereNotNull('activation_date')
                    ->whereDate('activation_date', '>=', $pbStart)
                    ->whereDate('activation_date', '<=', $pbEnd)
                );
            if (!request()->filled('start_date') && !request()->filled('end_date')) {
                \App\Support\InvoiceListingPeriod::apply($targetQuery, $effectivePeriod);
            }
        } else {
            // Tab Selain Prorata (Daftar Tagihan, Lunas, Jatuh Tempo, dll):
            // HANYA tagihan yang SUDAH terbit (issued_date <= cycleEnd).
            $targetQuery->where(function($q) use ($cycleEnd) {
                $q->whereNull('issued_date')
                  ->orWhereDate('issued_date', '<=', $cycleEnd);
            });

            if ($tab === 'semua') {
                \App\Support\InvoiceListingPeriod::applyForDaftarTagihan($targetQuery, $effectivePeriod);
                $targetQuery->whereHas('customer', fn($q) => $q->excludeTerminatedAndPencabutan());
            } elseif ($tab === 'belum_lunas') {
                if ($isCurrentPeriod) {
                    \App\Support\UnpaidArrearsFilter::apply($targetQuery, now());
                } else {
                    \App\Support\InvoiceListingPeriod::applyForDaftarTagihan($targetQuery, $effectivePeriod);
                    $targetQuery->whereIn('status', ['unpaid', 'partial', 'overdue']);
                }
                $targetQuery->whereHas('customer', fn($q) => $q->excludeTerminatedAndPencabutan());
            } elseif ($tab === 'jatuh_tempo') {
                if ($isCurrentPeriod) {
                    \App\Support\UnpaidArrearsFilter::applyCurrentDue($targetQuery, now());
                    \App\Support\InvoiceListingPeriod::applyForDaftarTagihan($targetQuery, $effectivePeriod);
                } else {
                    \App\Support\InvoiceListingPeriod::applyForDaftarTagihan($targetQuery, $effectivePeriod);
                    $targetQuery->whereIn('status', ['unpaid', 'overdue'])
                        ->whereDoesntHave('payments', fn ($p) => $p->where('status', 'verified')->where('amount', '>', 0));
                    $this->applyOverdueCondition($targetQuery, $today);
                }
                $targetQuery->whereHas('customer', fn($q) => $q->excludeTerminatedAndPencabutan());
            } elseif ($tab === 'piutang') {
                \App\Support\InvoiceListingPeriod::applyForDaftarTagihan($targetQuery, $effectivePeriod);
                $targetQuery->where('status', 'partial')
                    ->whereHas('customer', fn($q) => $q->excludeTerminatedAndPencabutan());
            } elseif ($tab === 'lunas') {
                $targetQuery->where('status', 'paid');
                \App\Support\InvoiceListingPeriod::applyForPeriodWithIssuedPrior($targetQuery, $effectivePeriod);
            } elseif ($tab === 'upgrade') {
                $targetQuery->where(function($q) {
                    $q->whereIn('billing_type', ['upgrade', 'downgrade'])
                      ->orWhere('notes', 'like', '%Upgrade%')
                      ->orWhere('notes', 'like', '%Downgrade%');
                })->whereHas('customer', fn($q) => $q->excludeTerminatedAndPencabutan());
                if (!request()->filled('start_date') && !request()->filled('end_date')) {
                    \App\Support\InvoiceListingPeriod::applyForPeriodWithIssuedPrior($targetQuery, $effectivePeriod);
                }
            } elseif ($tab === 'janji_bayar') {
                $todayStr = $today instanceof \Carbon\CarbonInterface
                    ? $today->copy()->setTimezone(config('billing.timezone', 'Asia/Jakarta'))->toDateString()
                    : now(config('billing.timezone', 'Asia/Jakarta'))->toDateString();
                $targetQuery->whereNotNull('promise_date')
                    ->whereDate('promise_date', '>=', $todayStr)
                    ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                    ->whereHas('customer', fn($q) => $q->excludeTerminatedAndPencabutan());
            } elseif ($tab === 'terisolir') {
                $targetQuery->whereHas('customer', fn($q) => $q->excludeTerminatedAndPencabutan()->where('status', 'suspended')->whereNull('suspend_end'));
            } elseif ($tab === 'stop_sementara') {
                $targetQuery->whereHas('customer', fn($q) => $q->excludeTerminatedAndPencabutan()->where('status', 'suspended')->whereNotNull('suspend_end'));
            } elseif ($tab === 'stop_permanen') {
                \App\Support\InvoiceListingPeriod::applyForPeriodWithIssuedPrior($targetQuery, $effectivePeriod);
                $targetQuery->whereHas('customer', fn($q) => $q->whereIn('status', \App\Models\Customer::TERMINATED_STATUSES)->orWhere('service_status', 'berhenti')->orWhereHas('cbpRequests', fn($cq) => $cq->whereIn('status', \App\Models\Customer::OPEN_CBP_STATUSES)));
            }
        }
    }

    /**
     * Kondisi jatuh tempo selaras dengan waktu batas isolir (isolation_at) & due_date.
     */
    private function applyOverdueCondition($targetQuery, $today): void
    {
        $dbNow = now()->copy()->setTimezone(config('app.timezone', 'UTC'));
        $billingToday = $today instanceof \Carbon\CarbonInterface
            ? $today->copy()->setTimezone(config('billing.timezone', 'Asia/Jakarta'))->toDateString()
            : now(config('billing.timezone', 'Asia/Jakarta'))->toDateString();

        $targetQuery->where(function($q) use ($dbNow, $billingToday) {
            $q->where(function($sub) use ($dbNow) {
                $sub->whereNotNull('isolation_at')
                    ->where('isolation_at', '<=', $dbNow);
            })->orWhere(function($sub) use ($billingToday) {
                $sub->whereNull('isolation_at')
                    ->whereNotNull('due_date')
                    ->whereDate('due_date', '<', $billingToday);
            });
        });
    }

    /**
     * Filter tipe tagihan: mendukung 'regular' (Reguler Bulanan), 'prorata', dan 'pascabayar'/'prabayar'.
     */
    private function applyBillingTypeFilter($targetQuery, Request $request): void
    {
        if (!$request->filled('billing_type')) {
            return;
        }

        if ($request->billing_type === 'prorata') {
            \App\Support\InvoiceProrataFilter::only($targetQuery);
        } elseif ($request->billing_type === 'regular') {
            \App\Support\InvoiceProrataFilter::exclude($targetQuery);
        } else {
            $targetQuery->where(function($q) use ($request) {
                $q->where('billing_type', $request->billing_type)
                  ->orWhereHas('customer', fn($cq) => $cq->where('billing_type', $request->billing_type));
            });
        }
    }

    /**
     * Filter tanggal fleksibel yang cerdas: mencocokkan issued_date, created_at, dan periode invoice.
     */
    private function applyFlexibleDateFilter($targetQuery, Request $request): void
    {
        if ($request->filled('start_date') && $request->filled('end_date')) {
            $startDate = $request->start_date;
            $endDate = $request->end_date;
            $startCarbon = \Carbon\Carbon::parse($startDate)->startOfDay();
            $endCarbon = \Carbon\Carbon::parse($endDate)->endOfDay();

            $targetQuery->where(function($sub) use ($startDate, $endDate, $startCarbon, $endCarbon) {
                $sub->whereBetween('issued_date', [$startDate, $endDate])
                    ->orWhereBetween('created_at', [$startCarbon, $endCarbon])
                    ->orWhereHas('payments', function($payQ) use ($startDate, $endDate) {
                        $payQ->where('status', 'verified')
                             ->whereBetween('payment_date', [$startDate, $endDate]);
                    })
                    ->orWhere(function($pq) use ($startCarbon, $endCarbon) {
                        $pq->whereBetween(
                            \Illuminate\Support\Facades\DB::raw("STR_TO_DATE(CONCAT(period_year, '-', LPAD(period_month, 2, '00'), '-01'), '%Y-%m-%d')"),
                            [$startCarbon->copy()->startOfMonth()->toDateString(), $endCarbon->copy()->endOfMonth()->toDateString()]
                        );
                    });
            });
        } elseif ($request->filled('start_date')) {
            $startDate = $request->start_date;
            $startCarbon = \Carbon\Carbon::parse($startDate)->startOfDay();
            $targetQuery->where(function($sub) use ($startDate, $startCarbon) {
                $sub->where('issued_date', '>=', $startDate)
                    ->orWhere('created_at', '>=', $startCarbon)
                    ->orWhereHas('payments', function($payQ) use ($startDate) {
                        $payQ->where('status', 'verified')
                             ->where('payment_date', '>=', $startDate);
                    })
                    ->orWhere(
                        \Illuminate\Support\Facades\DB::raw("STR_TO_DATE(CONCAT(period_year, '-', LPAD(period_month, 2, '00'), '-01'), '%Y-%m-%d')"),
                        '>=',
                        $startCarbon->copy()->startOfMonth()->toDateString()
                    );
            });
        } elseif ($request->filled('end_date')) {
            $endDate = $request->end_date;
            $endCarbon = \Carbon\Carbon::parse($endDate)->endOfDay();
            $targetQuery->where(function($sub) use ($endDate, $endCarbon) {
                $sub->where('issued_date', '<=', $endDate)
                    ->orWhere('created_at', '<=', $endCarbon)
                    ->orWhereHas('payments', function($payQ) use ($endDate) {
                        $payQ->where('status', 'verified')
                             ->where('payment_date', '<=', $endDate);
                    })
                    ->orWhere(
                        \Illuminate\Support\Facades\DB::raw("STR_TO_DATE(CONCAT(period_year, '-', LPAD(period_month, 2, '00'), '-01'), '%Y-%m-%d')"),
                        '<=',
                        $endCarbon->copy()->endOfMonth()->toDateString()
                    );
            });
        }
    }

    /**
     * Filter berdasarkan bank / metode transfer pembayaran.
     */
    private function applyBankFilter($targetQuery, Request $request): void
    {
        if ($request->filled('bank')) {
            $bank = trim($request->bank);
            if ($bank === 'cash') {
                $targetQuery->whereHas('payments', fn($pq) => $pq->where('payment_method', 'cash'));
            } elseif ($bank === 'reseller_balance') {
                $targetQuery->whereHas('payments', fn($pq) => $pq->where('payment_method', 'reseller_balance'));
            } elseif ($bank === 'payment_gateway') {
                $targetQuery->whereHas('payments', fn($pq) => $pq->where('payment_method', 'payment_gateway'));
            } elseif ($bank === 'transfer_unspecified') {
                $targetQuery->whereHas('payments', fn($pq) => $pq->where('payment_method', 'transfer')->where(function($sub) {
                    $sub->whereNull('notes')->orWhere('notes', 'not like', '%[Transfer ke:%');
                }));
            } else {
                $targetQuery->whereHas('payments', function ($pq) use ($bank) {
                    $pq->where('payment_method', 'transfer')
                       ->where(function ($sub) use ($bank) {
                           $sub->where('notes', 'like', "%[Transfer ke: {$bank}%")
                               ->orWhere('notes', 'like', "%{$bank}%")
                               ->orWhere('payment_channel', 'like', "%{$bank}%");
                       });
                });
            }
        }
    }

    /**
     * Filter bank pada query rekap pendapatan verified.
     */
    private function applyBankFilterToPaidQuery($paidQuery, Request $request): void
    {
        if ($request->filled('bank')) {
            $bank = trim($request->bank);
            if ($bank === 'cash') {
                $paidQuery->where('payment_method', 'cash');
            } elseif ($bank === 'reseller_balance') {
                $paidQuery->where('payment_method', 'reseller_balance');
            } elseif ($bank === 'payment_gateway') {
                $paidQuery->where('payment_method', 'payment_gateway');
            } elseif ($bank === 'transfer_unspecified') {
                $paidQuery->where('payment_method', 'transfer')->where(function($sub) {
                    $sub->whereNull('notes')->orWhere('notes', 'not like', '%[Transfer ke:%');
                });
            } else {
                $paidQuery->where('payment_method', 'transfer')
                    ->where(function ($sub) use ($bank) {
                        $sub->where('notes', 'like', "%[Transfer ke: {$bank}%")
                            ->orWhere('notes', 'like', "%{$bank}%")
                            ->orWhere('payment_channel', 'like', "%{$bank}%");
                    });
            }
        }
    }

    /**
     * Ambil daftar nama bank yang tersedia secara dinamis (dari Setting & riwayat Payments).
     */
    private function getAvailableBanks(): array
    {
        $banksList = [];

        // 1. Ambil dari setting payment_banks
        $userCompanyId = auth()->user()?->company_id;
        $rawBanks = [];
        if ($userCompanyId && $userCompanyId > 1) {
            $c = \App\Models\Company::find($userCompanyId);
            $rawBanks = $c ? json_decode($c->getSetting('payment_banks', '[]') ?: '[]', true) : [];
        }
        if (empty($rawBanks)) {
            $rawBanks = json_decode(\App\Models\Setting::get('payment_banks', '[]'), true) ?: [];
        }
        foreach ($rawBanks as $b) {
            if (!empty($b['bank_name'])) {
                $banksList[] = trim($b['bank_name']);
            }
        }

        // 2. Ambil bank yang pernah dicatat di riwayat transfer payments
        $paymentNotes = \App\Models\Payment::where('payment_method', 'transfer')
            ->whereNotNull('notes')
            ->select('notes')
            ->distinct()
            ->limit(200)
            ->pluck('notes');

        foreach ($paymentNotes as $note) {
            if (preg_match('/\[Transfer ke:\s*(.*?)\s*-/i', $note, $m)) {
                $banksList[] = trim($m[1]);
            }
        }

        if (empty($banksList)) {
            $banksList = ['BNI', 'BRI', 'DANA', 'Seabank'];
        }

        $banksList = array_values(array_unique(array_filter($banksList)));
        sort($banksList);

        return $banksList;
    }
}
