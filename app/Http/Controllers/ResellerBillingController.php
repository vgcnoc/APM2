<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Area;
use App\Models\ConsignmentSettlement;
use App\Models\Reseller;
use App\Models\ResellerBalanceRequest;
use App\Models\ResellerTransaction;
use App\Models\Setting;
use App\Models\Voucher;
use App\Services\ConsignmentSettlementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ResellerBillingController extends Controller
{
    /**
     * Apakah user memiliki akses lintas wilayah / admin-keuangan untuk modul Penagihan & Pelunasan Reseller.
     */
    private function isGlobalResellerFinance(?\App\Models\User $user): bool
    {
        if (!$user) {
            return false;
        }

        if (method_exists($user, 'isAdmin') && $user->isAdmin()) {
            return true;
        }

        $roleStr = strtolower((string) ($user->role ?? ''));

        return $user->hasAnyRole(['super admin', 'admin', 'keuangan', 'finance', 'hrd & finance', 'hrd & keuangan', 'manager', 'management'])
            || str_contains($roleStr, 'finance')
            || str_contains($roleStr, 'keuangan')
            || $user->can('customers_all_view_all')
            || $user->can('customer_settlements_approve')
            || $user->can('menu_reseller_settlements');
    }

    /**
     * Kembalikan daftar area_id pembatas untuk user non-global, atau array kosong jika global.
     *
     * @return int[]
     */
    private function scopedAreaIds(?\App\Models\User $user): array
    {
        if (!$user || $this->isGlobalResellerFinance($user)) {
            return [];
        }

        if (method_exists($user, 'getAccessibleAreaIds')) {
            return $user->getAccessibleAreaIds();
        }

        return !empty($user->area_id) ? [(int) $user->area_id] : [];
    }

    /**
     * Validasi bahwa invoice adalah tagihan kasbon reseller dan berada dalam scope wilayah user.
     */
    private function authorizeResellerInvoice(Invoice $invoice, bool $requireFinancePrivilege = false): void
    {
        $user = auth()->user();

        if (!$invoice->is_reseller_balance) {
            abort(404, 'Tagihan yang dipilih bukan merupakan tagihan kasbon reseller.');
        }

        if ($requireFinancePrivilege && !$this->isGlobalResellerFinance($user)) {
            abort(403, 'Aksi ini hanya diizinkan untuk Admin / Keuangan.');
        }

        $scopedAreaIds = $this->scopedAreaIds($user);
        if (!empty($scopedAreaIds)) {
            $invoice->loadMissing(['customer', 'reseller.customer', 'reseller.user', 'kasbonVouchers.creator']);
            $resolvedAreaIds = collect([
                $invoice->customer?->area_id,
                $invoice->reseller?->customer?->area_id,
                $invoice->reseller?->user?->area_id,
            ])
                ->merge($invoice->kasbonVouchers->map(fn ($v) => $v->creator?->area_id))
                ->filter(fn ($id) => !empty($id) && (int) $id > 0)
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            if (!empty($resolvedAreaIds) && empty(array_intersect($resolvedAreaIds, $scopedAreaIds))) {
                abort(403, 'Anda tidak memiliki akses ke wilayah tagihan reseller ini.');
            }
        }
    }

    /**
     * Validasi akses wilayah user untuk entitas reseller tertentu.
     */
    private function authorizeResellerInScope(Reseller $reseller, ?\App\Models\User $user, string $message = 'Anda tidak memiliki akses ke wilayah reseller ini.'): void
    {
        $scopedAreaIds = $this->scopedAreaIds($user);
        if (empty($scopedAreaIds)) {
            return;
        }

        $resellerAreaId = (int) ($reseller->customer?->area_id ?? $reseller->user?->area_id ?? 0);
        if ($resellerAreaId > 0 && !in_array($resellerAreaId, $scopedAreaIds, true)) {
            abort(403, $message);
        }
    }

    /**
     * Pastikan token referensi REQ-xxx / TOPUP-xxx pada notes invoice kasbon tetap utuh saat catatan diperbarui.
     */
    private function preserveRequestRefInNotes(?string $existingNotes, ?string $newNotes): ?string
    {
        $cleanNew = trim((string) ($newNotes ?? ''));
        $existingRef = null;
        if (preg_match('/Ref:\s*(?:REQ|TOPUP)-\d+|\b(?:REQ|TOPUP)-\d+\b/', (string) ($existingNotes ?? ''), $m)) {
            $existingRef = $m[0];
        }

        if ($existingRef && !preg_match('/\b(?:REQ|TOPUP)-\d+\b/', $cleanNew)) {
            $cleanNew = $cleanNew !== '' ? ($cleanNew . ' | ' . $existingRef) : $existingRef;
        }

        return $cleanNew !== '' ? $cleanNew : null;
    }

    /**
     * Filter query invoice berdasarkan area pelanggan, mitra user, maupun pembuat kasbon voucher system.
     *
     * @param  int[]  $areaIds
     */
    private function applyInvoiceAreaFilter($query, array $areaIds, bool $includeUnassignedArea = false): void
    {
        $query->where(function ($aq) use ($areaIds, $includeUnassignedArea) {
            $aq->whereHas('customer', fn ($c) => $c->whereIn('area_id', $areaIds))
               ->orWhereHas('reseller', function ($rq) use ($areaIds) {
                   $rq->whereHas('customer', fn ($c) => $c->whereIn('area_id', $areaIds))
                      ->orWhereHas('user', fn ($u) => $u->whereIn('area_id', $areaIds));
               })
               ->orWhereHas('kasbonVouchers', function ($vq) use ($areaIds) {
                   $vq->whereHas('creator', fn ($u) => $u->whereIn('area_id', $areaIds));
               });

            if ($includeUnassignedArea) {
                $aq->orWhere(function ($uq) {
                    $uq->where(function ($cCheck) {
                        $cCheck->whereNull('customer_id')
                               ->orWhereHas('customer', fn ($c) => $c->whereNull('area_id'));
                    })->where(function ($rCheck) {
                        $rCheck->whereNull('reseller_id')
                               ->orWhereHas('reseller', function ($rq) {
                                   $rq->where(function ($rc) {
                                       $rc->whereNull('customer_id')
                                          ->orWhereHas('customer', fn ($c) => $c->whereNull('area_id'));
                                   })->where(function ($ru) {
                                       $ru->whereNull('user_id')
                                          ->orWhereHas('user', fn ($u) => $u->whereNull('area_id'));
                                   });
                               });
                    })->whereDoesntHave('kasbonVouchers', function ($vq) {
                        $vq->whereHas('creator', fn ($u) => $u->whereNotNull('area_id'));
                    });
                });
            }
        });
    }

    /**
     * Filter query payment berdasarkan area pelanggan atau area mitra/kasbon dari invoice terkait.
     *
     * @param  int[]  $areaIds
     */
    private function applyPaymentAreaFilter($query, array $areaIds, bool $includeUnassignedArea = false): void
    {
        $query->where(function ($pq) use ($areaIds, $includeUnassignedArea) {
            $pq->whereHas('customer', fn ($c) => $c->whereIn('area_id', $areaIds))
               ->orWhereHas('invoice', fn ($iq) => $this->applyInvoiceAreaFilter($iq, $areaIds, $includeUnassignedArea));
        });
    }

    /**
     * Filter query invoice berdasarkan keyword pencarian (pelanggan, mitra user, nomor invoice, maupun voucher).
     */
    private function applyInvoiceSearchFilter($query, string $search, bool $includeVouchers = true): void
    {
        $query->where(function ($sq) use ($search, $includeVouchers) {
            $sq->where('invoice_number', 'like', "%{$search}%")
               ->orWhere('notes', 'like', "%{$search}%");
            if ($includeVouchers) {
                $sq->orWhereHas('kasbonVouchers', function ($vq) use ($search) {
                    $vq->where('code', 'like', "%{$search}%")
                       ->orWhere('username', 'like', "%{$search}%")
                       ->orWhere('buyer_name', 'like', "%{$search}%")
                       ->orWhere('buyer_phone', 'like', "%{$search}%");
                });
            }
            $sq->orWhereHas('customer', function ($cq) use ($search) {
                $cq->where('name', 'like', "%{$search}%")
                   ->orWhere('phone', 'like', "%{$search}%")
                   ->orWhere('customer_code', 'like', "%{$search}%")
                   ->orWhereHas('reseller.user', function ($ruq) use ($search) {
                       $ruq->where('name', 'like', "%{$search}%")
                           ->orWhere('phone', 'like', "%{$search}%");
                   });
            })->orWhereHas('reseller', function ($rq) use ($search) {
                $rq->where('outlet_name', 'like', "%{$search}%")
                   ->orWhereHas('user', function ($uq) use ($search) {
                       $uq->where('name', 'like', "%{$search}%")
                          ->orWhere('phone', 'like', "%{$search}%");
                   });
            });
        });
    }

    /**
     * Kumpulkan daftar Reseller yang memiliki aktivitas transaksi (mutasi saldo, request top-up/kasbon,
     * tagihan kasbon reseller, atau voucher reseller) untuk memudahkan penagihan & cetak lembar penagihan.
     *
     * @param  int[]  $userAccessibleAreaIds
     */
    private function buildTransactingResellers(Request $request, array $userAccessibleAreaIds, bool $includeAllActiveIfRequested = false): \Illuminate\Support\Collection
    {
        $startDate = $request->filled('start_date') ? $request->start_date : null;
        $endDate = $request->filled('end_date') ? $request->end_date : null;
        $areaId = $request->filled('area_id') ? (int) $request->area_id : null;
        $search = $request->filled('search') ? mb_strtolower(trim((string) $request->search)) : '';

        $resellersQuery = Reseller::with(['customer.areaModel', 'user.area']);

        if (!empty($userAccessibleAreaIds)) {
            $resellersQuery->where(function ($aq) use ($userAccessibleAreaIds) {
                $aq->whereHas('customer', fn ($c) => $c->whereIn('area_id', $userAccessibleAreaIds))
                   ->orWhereHas('user', fn ($u) => $u->whereIn('area_id', $userAccessibleAreaIds))
                   ->orWhere(function ($unassigned) {
                       $unassigned->whereNull('customer_id')
                                  ->where(fn ($u) => $u->whereNull('user_id')->orWhereHas('user', fn ($uu) => $uu->whereNull('area_id')));
                   });
            });
        }

        if ($areaId) {
            if (empty($userAccessibleAreaIds) || in_array($areaId, $userAccessibleAreaIds, true)) {
                $resellersQuery->where(function ($aq) use ($areaId) {
                    $aq->whereHas('customer', fn ($c) => $c->where('area_id', $areaId))
                       ->orWhereHas('user', fn ($u) => $u->where('area_id', $areaId));
                });
            } else {
                return collect();
            }
        }

        $selectedIds = [];
        if ($request->filled('reseller_ids')) {
            $rawIds = is_array($request->reseller_ids)
                ? $request->reseller_ids
                : explode(',', (string) $request->reseller_ids);
            $selectedIds = array_values(array_filter(array_map('intval', $rawIds)));
            if (!empty($selectedIds)) {
                $resellersQuery->whereIn('id', $selectedIds);
            }
        }

        $resellers = $resellersQuery->get();
        if ($resellers->isEmpty()) {
            return collect();
        }

        $resellerIds = $resellers->pluck('id')->all();
        $customerIds = $resellers->pluck('customer_id')->filter()->unique()->values()->all();

        // 1. Mutasi Saldo (reseller_transactions)
        $txQuery = ResellerTransaction::whereIn('reseller_id', $resellerIds);
        if ($startDate) {
            $txQuery->whereDate('created_at', '>=', $startDate);
        }
        if ($endDate) {
            $txQuery->whereDate('created_at', '<=', $endDate);
        }
        $txByReseller = $txQuery->orderByDesc('id')->get()->groupBy('reseller_id');

        // 2. Permintaan Top Up / Kasbon (reseller_balance_requests)
        $reqQuery = ResellerBalanceRequest::whereIn('reseller_id', $resellerIds);
        if ($startDate) {
            $reqQuery->whereDate('created_at', '>=', $startDate);
        }
        if ($endDate) {
            $reqQuery->whereDate('created_at', '<=', $endDate);
        }
        $reqByReseller = $reqQuery->orderByDesc('id')->get()->groupBy('reseller_id');

        // 3. Tagihan Kasbon & Saldo Reseller (mendukung customer_id maupun reseller_id mandiri; kecualikan top-up PG belum bayar)
        $invQuery = Invoice::with('payments')
            ->where('is_reseller_balance', true)
            ->excludeUnpaidResellerGatewayTopUps()
            ->where(function ($q) use ($resellerIds, $customerIds) {
                $q->whereIn('reseller_id', $resellerIds);
                if (!empty($customerIds)) {
                    $q->orWhereIn('customer_id', $customerIds);
                }
            });
        if ($startDate) {
            $invQuery->whereDate('issued_date', '>=', $startDate);
        }
        if ($endDate) {
            $invQuery->whereDate('issued_date', '<=', $endDate);
        }
        $allResellerInvoices = $invQuery->orderByDesc('id')->get();
        $invByReseller = $allResellerInvoices->whereNotNull('reseller_id')->groupBy('reseller_id');
        $invByCustomer = $allResellerInvoices->whereNotNull('customer_id')->groupBy('customer_id');

        // 4. Transaksi Voucher Reseller (vouchers where reseller_id IN ...)
        $voucherQuery = Voucher::with('profile')
            ->whereIn('reseller_id', $resellerIds);
        if ($startDate) {
            $voucherQuery->whereDate('created_at', '>=', $startDate);
        }
        if ($endDate) {
            $voucherQuery->whereDate('created_at', '<=', $endDate);
        }
        $vouchersByReseller = $voucherQuery->get()->groupBy('reseller_id');

        // 5. Kewajiban Setor Konsinyasi (semua waktu) + riwayat cicilan setoran konsinyasi
        $allConsignmentByReseller = Voucher::with('profile')
            ->whereIn('reseller_id', $resellerIds)
            ->where('payment_method', 'consignment')
            ->where(function ($q) {
                $q->whereNull('is_free')->orWhere('is_free', false);
            })
            ->get()
            ->groupBy('reseller_id');

        $settlementsByReseller = Schema::hasTable('consignment_settlements')
            ? ConsignmentSettlement::with(['settler:id,name', 'verifier:id,name', 'profile:id,name'])
                ->whereIn('reseller_id', $resellerIds)
                ->orderByDesc('settled_at')
                ->orderByDesc('id')
                ->get()
                ->groupBy('reseller_id')
            : collect();

        return $resellers->map(function (Reseller $reseller) use ($txByReseller, $reqByReseller, $invByReseller, $invByCustomer, $vouchersByReseller, $allConsignmentByReseller, $settlementsByReseller) {
            $txList = $txByReseller->get($reseller->id, collect());
            $reqList = $reqByReseller->get($reseller->id, collect());
            $invList = $invByReseller->get($reseller->id, collect())
                ->merge($reseller->customer_id ? $invByCustomer->get($reseller->customer_id, collect()) : collect())
                ->unique('id')
                ->values();
            $vList = $vouchersByReseller->get($reseller->id, collect());
            $consAllList = $allConsignmentByReseller->get($reseller->id, collect());
            $consSettlementList = $settlementsByReseller->get($reseller->id, collect());

            $consTotalCount = $consAllList->count();
            $consAvailableCount = $consAllList->filter(fn ($v) => $v->status === 'available' && $v->used_at === null)->count();
            $consSoldList = $consAllList->filter(fn ($v) => $v->status === 'used' || $v->used_at !== null);
            $consSoldCount = $consSoldList->count();

            $calcNet = function ($v): float {
                $sell = $v->sell_price !== null ? (float) $v->sell_price : (float) ($v->profile?->price ?? 0);
                $fee = $v->fee_reseller !== null ? (float) $v->fee_reseller : (float) ($v->profile?->fee_reseller ?? 0);
                return max(0.0, round($sell - $fee, 2));
            };
            $calcPaid = function ($v) use ($calcNet): float {
                $net = $calcNet($v);
                if ($v->consignment_settled_at !== null) {
                    return $net;
                }
                return min($net, max(0.0, round((float) ($v->consignment_paid_amount ?? 0), 2)));
            };
            $calcRem = fn ($v): float => max(0.0, round($calcNet($v) - $calcPaid($v), 2));

            $consUnsettledList = $consSoldList->filter(fn ($v) => $calcRem($v) > 0.009);
            $consUnsettledQty = $consUnsettledList->count();
            $consUnsettledAmount = (float) round($consUnsettledList->sum($calcRem), 2);
            $consPendingList = $consSettlementList->filter(fn (ConsignmentSettlement $st) => ($st->status ?? 'verified') === 'pending');
            $consPendingAmount = (float) round($consPendingList->sum('amount'), 2);
            $consPendingCount = $consPendingList->count();
            $consEffectiveRemaining = max(0.0, round($consUnsettledAmount - $consPendingAmount, 2));
            $consSettledAmount = (float) round($consSoldList->sum($calcPaid), 2);
            $consTotalSoldNet = (float) round($consSoldList->sum($calcNet), 2);
            $consIsPartial = $consSettledAmount > 0.009 && $consUnsettledAmount > 0.009;

            $consUnsettledBreakdown = $consUnsettledList
                ->groupBy('voucher_profile_id')
                ->map(function ($grp, $pid) use ($calcNet, $calcPaid, $calcRem) {
                    $prof = $grp->first()?->profile;
                    return [
                        'profile_id' => (int) $pid,
                        'profile_name' => $prof?->name ?: ('Profil #' . $pid),
                        'profile_duration' => $prof?->duration ?: '-',
                        'qty' => $grp->count(),
                        'total_net' => (float) round($grp->sum($calcNet), 2),
                        'paid_amount' => (float) round($grp->sum($calcPaid), 2),
                        'amount' => (float) round($grp->sum($calcRem), 2),
                    ];
                })
                ->values()
                ->all();

            $consRecentSettlements = $consSettlementList->take(6)->map(fn (ConsignmentSettlement $st) => [
                'id' => $st->id,
                'amount' => (float) $st->amount,
                'payment_channel' => $st->payment_channel,
                'status' => $st->status ?? 'verified',
                'is_partial' => (bool) $st->is_partial,
                'remaining_after' => (float) $st->remaining_after,
                'profile_name' => $st->profile?->name,
                'settler_name' => $st->settler?->name ?: 'Admin',
                'verifier_name' => $st->verifier?->name,
                'settled_at' => $st->settled_at ? $st->settled_at->toIso8601String() : null,
                'notes' => $st->notes,
            ])->values()->all();

            $totalCredit = (float) $txList->where('type', 'credit')->sum('amount');
            $totalDebit = (float) $txList->where('type', 'debit')->sum('amount');

            $totalKasbon = (float) $invList->sum('amount');
            $verifiedPaid = (float) $invList->sum(fn ($inv) => $inv->payments->where('status', 'verified')->sum('amount'));
            $pendingPaid = (float) $invList->sum(fn ($inv) => $inv->payments->where('status', 'pending')->sum('amount'));
            $piutang = max(0, $totalKasbon - $verifiedPaid);
            $unpaidInvoiceCount = $invList->whereIn('status', ['unpaid', 'partial'])->count();
            $overdueInvoiceCount = $invList->filter(fn ($inv) => in_array($inv->status, ['unpaid', 'partial'], true) && $inv->due_date && Carbon::parse($inv->due_date)->lt(Carbon::today()))->count();
            $nextDueDate = $invList
                ->filter(fn ($inv) => in_array($inv->status, ['unpaid', 'partial'], true) && $inv->due_date)
                ->sortBy('due_date')
                ->first()?->due_date;

            $paidVouchers = $vList->filter(fn ($v) => !$v->is_free);
            $voucherTotalCount = $paidVouchers->count();
            $soldVouchers = $paidVouchers->filter(fn ($v) => $v->status === 'used' || $v->used_at !== null);
            $voucherSoldCount = $soldVouchers->count();
            $voucherNetSetoran = (float) $soldVouchers->sum($calcNet);

            $txCount = $txList->count() + $reqList->count() + $invList->count() + $voucherTotalCount;

            $dates = collect([
                $txList->first()?->created_at,
                $reqList->first()?->created_at,
                $invList->first()?->created_at,
                $vList->sortByDesc('id')->first()?->created_at,
            ])->filter()->map(fn ($d) => Carbon::parse($d));
            $lastTxAt = $dates->isNotEmpty() ? $dates->max() : null;

            $latestTx = $txList->first();
            $latestNote = $latestTx
                ? ($latestTx->description . ($latestTx->reference_id ? " ({$latestTx->reference_id})" : ''))
                : ($invList->first()?->invoice_number ? ('Tagihan ' . $invList->first()->invoice_number) : ($voucherTotalCount > 0 ? "{$voucherTotalCount} voucher" : '-'));

            $name = $reseller->customer?->name ?? $reseller->user?->name ?? ('Reseller #' . $reseller->id);
            $code = $reseller->customer?->customer_code ?? $reseller->user?->email ?? ('RES-' . str_pad((string) $reseller->id, 4, '0', STR_PAD_LEFT));
            $phone = $reseller->customer?->phone ?? $reseller->user?->phone ?? '-';
            $address = $reseller->customer?->address ?? $reseller->user?->address ?? '-';
            $areaName = $reseller->customer?->areaModel?->name ?? $reseller->customer?->area ?? $reseller->user?->area?->name ?? '-';

            return [
                'id' => $reseller->id,
                'customer_id' => $reseller->customer_id,
                'name' => $name,
                'code' => $code,
                'phone' => $phone,
                'address' => $address,
                'area_id' => $reseller->customer?->area_id,
                'area_name' => $areaName,
                'type' => $reseller->customer_id ? 'Pelanggan' : 'Mitra User',
                'is_active' => (bool) $reseller->is_active,
                'balance' => (float) $reseller->balance,
                'total_credit' => $totalCredit,
                'total_debit' => $totalDebit,
                'total_kasbon' => $totalKasbon,
                'total_paid' => $verifiedPaid,
                'pending_amount' => $pendingPaid,
                'piutang' => $piutang,
                'unpaid_invoice_count' => $unpaidInvoiceCount,
                'overdue_invoice_count' => $overdueInvoiceCount,
                'next_due_date' => $nextDueDate ? Carbon::parse($nextDueDate)->format('Y-m-d') : null,
                'voucher_total_count' => $voucherTotalCount,
                'voucher_sold_count' => $voucherSoldCount,
                'voucher_net_setoran' => $voucherNetSetoran,
                'consignment_total_count' => $consTotalCount,
                'consignment_available_count' => $consAvailableCount,
                'consignment_sold_count' => $consSoldCount,
                'consignment_unsettled_qty' => $consUnsettledQty,
                'consignment_unsettled_amount' => $consUnsettledAmount,
                'consignment_pending_amount' => $consPendingAmount,
                'consignment_pending_count' => $consPendingCount,
                'consignment_effective_remaining' => $consEffectiveRemaining,
                'consignment_settled_amount' => $consSettledAmount,
                'consignment_total_sold_net' => $consTotalSoldNet,
                'consignment_is_partial' => $consIsPartial,
                'consignment_unsettled_breakdown' => $consUnsettledBreakdown,
                'consignment_recent_settlements' => $consRecentSettlements,
                'tx_count' => $txCount,
                'mutasi_count' => $txList->count(),
                'request_count' => $reqList->count(),
                'invoice_count' => $invList->count(),
                'last_tx_at' => $lastTxAt ? $lastTxAt->toIso8601String() : null,
                'last_tx_label' => $latestNote,
                'has_transaction' => $txCount > 0 || $consTotalCount > 0 || (float) $reseller->balance > 0,
            ];
        })->filter(function (array $row) use ($search, $includeAllActiveIfRequested) {
            if (!$includeAllActiveIfRequested && !$row['has_transaction']) {
                return false;
            }
            if ($search !== '') {
                $haystack = mb_strtolower(implode(' ', [
                    $row['name'],
                    $row['code'],
                    $row['phone'],
                    $row['area_name'],
                    $row['last_tx_label'],
                ]));
                if (!str_contains($haystack, $search)) {
                    return false;
                }
            }
            return true;
        })->sortByDesc(function (array $row) {
            $totalDue = $row['piutang'] + $row['consignment_unsettled_amount'];
            return [
                $totalDue > 0 ? 1 : 0,
                $totalDue,
                $row['last_tx_at'] ?? '',
                $row['balance'],
            ];
        })->values();
    }

    /**
     * Menu Penagihan (Untuk Penagih/Kolektor)
     */
    public function index(Request $request)
    {
        $activeTab = $request->get('tab', 'unpaid');
        if (!in_array($activeTab, ['unpaid', 'issued_today', 'upcoming', 'due_today', 'overdue', 'partial', 'promise', 'paid', 'consignment', 'resellers'])) {
            $activeTab = 'unpaid';
        }

        $tz = config('app.timezone', 'Asia/Jakarta');
        $today = Carbon::today($tz);
        $todayStr = $today->toDateString();
        $tomorrowStr = $today->copy()->addDay()->toDateString();

        $user = auth()->user();
        $isGlobalFinance = $this->isGlobalResellerFinance($user);
        $userAccessibleAreaIds = $this->scopedAreaIds($user);

        // Helper untuk membangun query dengan filter area, tanggal, dan search
        $buildFilteredQuery = function ($tabType) use ($request, $userAccessibleAreaIds, $todayStr) {
            $q = Invoice::where('is_reseller_balance', true)
                ->excludeUnpaidResellerGatewayTopUps()
                ->where(function($sub) {
                    $sub->whereHas('customer', function($cq) {
                        $cq->where('is_reseller', true)
                           ->orWhereHas('reseller');
                    })->orWhereDoesntHave('customer');
                });

            if (!empty($userAccessibleAreaIds)) {
                $this->applyInvoiceAreaFilter($q, $userAccessibleAreaIds, true);
            }

            if ($request->filled('area_id')) {
                $areaId = (int) $request->area_id;
                if (empty($userAccessibleAreaIds) || in_array($areaId, $userAccessibleAreaIds, true)) {
                    $this->applyInvoiceAreaFilter($q, [$areaId], false);
                } else {
                    $q->whereRaw('1 = 0');
                }
            }

            if ($request->filled('search')) {
                $this->applyInvoiceSearchFilter($q, trim((string) $request->search), true);
            }

            // Filter Tanggal & Tahap Otomatis Penagihan Kasbon (WIB / Asia/Jakarta)
            if ($tabType === 'paid') {
                if ($request->filled('start_date') || $request->filled('end_date')) {
                    $q->whereHas('payments', function ($pq) use ($request) {
                        $pq->where('status', 'verified');
                        if ($request->filled('start_date')) {
                            $pq->whereDate('payment_date', '>=', $request->start_date);
                        }
                        if ($request->filled('end_date')) {
                            $pq->whereDate('payment_date', '<=', $request->end_date);
                        }
                    });
                }
                $q->where('status', 'paid');
            } elseif ($tabType === 'issued_today') {
                if ($request->filled('start_date')) {
                    $q->whereDate('due_date', '>=', $request->start_date);
                }
                if ($request->filled('end_date')) {
                    $q->whereDate('due_date', '<=', $request->end_date);
                }
                $q->whereIn('status', ['unpaid', 'partial'])
                  ->whereNotNull('issued_date')
                  ->whereDate('issued_date', '=', $todayStr)
                  ->where(function ($dq) use ($todayStr) {
                      $dq->whereNull('due_date')
                         ->orWhereDate('due_date', '>', $todayStr);
                  });
            } elseif ($tabType === 'upcoming') {
                if ($request->filled('start_date')) {
                    $q->whereDate('due_date', '>=', $request->start_date);
                }
                if ($request->filled('end_date')) {
                    $q->whereDate('due_date', '<=', $request->end_date);
                }
                $q->whereIn('status', ['unpaid', 'partial'])
                  ->whereNotNull('due_date')
                  ->whereDate('due_date', '>', $todayStr)
                  ->where(function ($iq) use ($todayStr) {
                      $iq->whereNull('issued_date')
                         ->orWhereDate('issued_date', '<>', $todayStr);
                  });
            } elseif ($tabType === 'due_today') {
                if ($request->filled('start_date')) {
                    $q->whereDate('due_date', '>=', $request->start_date);
                }
                if ($request->filled('end_date')) {
                    $q->whereDate('due_date', '<=', $request->end_date);
                }
                $q->whereIn('status', ['unpaid', 'partial'])
                  ->whereNotNull('due_date')
                  ->whereDate('due_date', '=', $todayStr);
            } elseif ($tabType === 'overdue') {
                if ($request->filled('start_date')) {
                    $q->whereDate('due_date', '>=', $request->start_date);
                }
                if ($request->filled('end_date')) {
                    $q->whereDate('due_date', '<=', $request->end_date);
                }
                $q->whereIn('status', ['unpaid', 'partial'])
                  ->whereNotNull('due_date')
                  ->whereDate('due_date', '<', $todayStr);
            } elseif ($tabType === 'partial') {
                if ($request->filled('start_date')) {
                    $q->whereDate('due_date', '>=', $request->start_date);
                }
                if ($request->filled('end_date')) {
                    $q->whereDate('due_date', '<=', $request->end_date);
                }
                $q->where('status', 'partial');
            } elseif ($tabType === 'promise') {
                if ($request->filled('start_date')) {
                    $q->whereDate('promise_date', '>=', $request->start_date);
                }
                if ($request->filled('end_date')) {
                    $q->whereDate('promise_date', '<=', $request->end_date);
                }
                $q->whereNotNull('promise_date')->whereIn('status', ['unpaid', 'partial']);
            } else { // unpaid (semua belum lunas aktif)
                if ($request->filled('start_date')) {
                    $q->whereDate('due_date', '>=', $request->start_date);
                }
                if ($request->filled('end_date')) {
                    $q->whereDate('due_date', '<=', $request->end_date);
                }
                $q->whereIn('status', ['unpaid', 'partial']);
            }

            return $q;
        };

        // Hitung statistik untuk seluruh tab sesuai filter aktif
        $calcRemaining = function ($inv): float {
            $paid = $inv->payments->where('status', 'verified')->sum('amount');
            return max(0.0, (float) $inv->amount - (float) $paid);
        };

        $unpaidItems = $buildFilteredQuery('unpaid')->with('payments')->get(['id', 'amount', 'status', 'issued_date', 'due_date']);
        $unpaidCount = $unpaidItems->count();
        $unpaidTotal = (float) $unpaidItems->sum($calcRemaining);

        $issuedTodayItems = $buildFilteredQuery('issued_today')->with('payments')->get(['id', 'amount', 'status', 'issued_date', 'due_date']);
        $issuedTodayCount = $issuedTodayItems->count();
        $issuedTodayTotal = (float) $issuedTodayItems->sum($calcRemaining);

        $upcomingItems = $buildFilteredQuery('upcoming')->with('payments')->get(['id', 'amount', 'status', 'issued_date', 'due_date']);
        $upcomingCount = $upcomingItems->count();
        $upcomingTotal = (float) $upcomingItems->sum($calcRemaining);
        $tomorrowItems = $upcomingItems->filter(fn ($inv) => $inv->due_date && Carbon::parse($inv->due_date, $tz)->toDateString() === $tomorrowStr);
        $upcomingTomorrowCount = $tomorrowItems->count();
        $upcomingTomorrowTotal = (float) $tomorrowItems->sum($calcRemaining);

        $dueTodayItems = $buildFilteredQuery('due_today')->with('payments')->get(['id', 'amount', 'status', 'issued_date', 'due_date']);
        $dueTodayCount = $dueTodayItems->count();
        $dueTodayTotal = (float) $dueTodayItems->sum($calcRemaining);

        $partialItems = $buildFilteredQuery('partial')->with('payments')->get(['id', 'amount', 'status']);
        $partialCount = $partialItems->count();
        $partialTotal = (float) $partialItems->sum($calcRemaining);

        $promiseItems = $buildFilteredQuery('promise')->with('payments')->get(['id', 'amount', 'status']);
        $promiseCount = $promiseItems->count();
        $promiseTotal = (float) $promiseItems->sum($calcRemaining);

        $overdueItems = $buildFilteredQuery('overdue')->with('payments')->get(['id', 'amount', 'status']);
        $overdueCount = $overdueItems->count();
        $overdueTotal = (float) $overdueItems->sum($calcRemaining);

        $paidItems = $buildFilteredQuery('paid')->with('payments')->get(['id', 'amount', 'status']);
        $paidCount = $paidItems->count();
        $paidTotal = (float) $paidItems->sum('amount');

        // Uang yang sudah diterima hari ini dari reseller (WIB)
        $todayPaymentsQuery = Payment::whereDate('payment_date', $todayStr)
            ->whereHas('invoice', fn($q) => $q->where('is_reseller_balance', true));

        if (!empty($userAccessibleAreaIds)) {
            $this->applyPaymentAreaFilter($todayPaymentsQuery, $userAccessibleAreaIds, true);
        }

        if ($request->filled('area_id')) {
            $this->applyPaymentAreaFilter($todayPaymentsQuery, [(int) $request->area_id], false);
        }

        $todayVerifiedAmount = (float) (clone $todayPaymentsQuery)->where('status', 'verified')->sum('amount');
        $todayVerifiedCount = (clone $todayPaymentsQuery)->where('status', 'verified')->count();
        $todayPendingAmount = (float) (clone $todayPaymentsQuery)->where('status', 'pending')->sum('amount');
        $todayPendingCount = (clone $todayPaymentsQuery)->where('status', 'pending')->count();

        if (Schema::hasTable('consignment_settlements')) {
            $todayConsQuery = ConsignmentSettlement::whereDate('settled_at', $todayStr);
            if (!empty($userAccessibleAreaIds)) {
                $todayConsQuery->whereHas('reseller', function ($rq) use ($userAccessibleAreaIds) {
                    $rq->whereHas('customer', fn ($c) => $c->whereIn('area_id', $userAccessibleAreaIds))
                       ->orWhereHas('user', fn ($u) => $u->whereIn('area_id', $userAccessibleAreaIds));
                });
            }
            if ($request->filled('area_id')) {
                $aId = (int) $request->area_id;
                $todayConsQuery->whereHas('reseller', function ($rq) use ($aId) {
                    $rq->whereHas('customer', fn ($c) => $c->where('area_id', $aId))
                       ->orWhereHas('user', fn ($u) => $u->where('area_id', $aId));
                });
            }
            if (Schema::hasColumn('consignment_settlements', 'status')) {
                $todayVerifiedAmount += (float) (clone $todayConsQuery)->where('status', 'verified')->sum('amount');
                $todayVerifiedCount += (clone $todayConsQuery)->where('status', 'verified')->count();
                $todayPendingAmount += (float) (clone $todayConsQuery)->where('status', 'pending')->sum('amount');
                $todayPendingCount += (clone $todayConsQuery)->where('status', 'pending')->count();
            } else {
                $todayVerifiedAmount += (float) (clone $todayConsQuery)->sum('amount');
                $todayVerifiedCount += (clone $todayConsQuery)->count();
            }
        }

        // Data Invoice dengan urutan cerdas (Berjalan & Menunggak diurutkan dari jatuh tempo terdekat/terlama)
        $invoiceListQuery = $buildFilteredQuery($activeTab)
            ->with(['customer.areaModel', 'customer.reseller.user', 'reseller.user', 'payments.collector']);

        if (in_array($activeTab, ['upcoming', 'overdue'], true)) {
            $invoiceListQuery->orderBy('due_date', 'asc')->orderByDesc('id');
        } else {
            $invoiceListQuery->latest('id');
        }

        $paginatedInvoices = $invoiceListQuery
            ->paginate(15)
            ->withQueryString();

        $pageInvoiceIds = $paginatedInvoices->getCollection()->pluck('id')->all();
        $vouchersByInvoice = !empty($pageInvoiceIds)
            ? Voucher::withoutGlobalScopes()
                ->with(['profile', 'creator:id,name'])
                ->whereIn('kasbon_invoice_id', $pageInvoiceIds)
                ->get(['id', 'kasbon_invoice_id', 'voucher_profile_id', 'created_by', 'code', 'buyer_name', 'buyer_phone'])
                ->groupBy('kasbon_invoice_id')
            : collect();

        // Kumpulkan ID ResellerBalanceRequest dari notes (Ref: REQ-xx) agar nama pembuat isi saldo ikut tampil
        $reqIdsFromNotes = [];
        foreach ($paginatedInvoices->getCollection() as $invRow) {
            if (preg_match('/\bREQ-(\d+)\b/', (string) ($invRow->notes ?? ''), $m)) {
                $reqIdsFromNotes[(int) $m[1]] = true;
            }
        }
        $requestsById = !empty($reqIdsFromNotes)
            ? ResellerBalanceRequest::withoutGlobalScopes()
                ->with(['creator:id,name', 'approver:id,name'])
                ->whereIn('id', array_keys($reqIdsFromNotes))
                ->get(['id', 'created_by', 'approved_by'])
                ->keyBy('id')
            : collect();

        $invoices = $paginatedInvoices->through(function ($invoice) use ($vouchersByInvoice, $requestsById, $today, $todayStr, $tz) {
            $verifiedPaid = $invoice->payments->where('status', 'verified')->sum('amount');
            $pendingPaid = $invoice->payments->where('status', 'pending')->sum('amount');
            $linkedVouchers = $vouchersByInvoice->get($invoice->id, collect());
            $firstVoucher = $linkedVouchers->first();
            $isSystemVoucherKasbon = empty($invoice->reseller_id) && empty($invoice->customer_id);

            $displayName = $invoice->customer?->name
                ?: ($invoice->reseller?->outlet_name
                    ?: ($invoice->reseller?->user?->name
                        ?: ($firstVoucher?->buyer_name
                            ?: ($isSystemVoucherKasbon
                                ? ('Voucher System • ' . ($firstVoucher?->profile?->name ?: 'Paket Kasbon'))
                                : 'Mitra Reseller'))));

            $displayPhone = $invoice->customer?->phone
                ?: ($invoice->customer?->reseller?->user?->phone
                    ?: ($invoice->reseller?->user?->phone
                        ?: ($firstVoucher?->buyer_phone ?: '-')));

            $voucherSummary = null;
            if ($linkedVouchers->isNotEmpty()) {
                $profileLabel = $firstVoucher?->profile?->name ?: 'Voucher';
                $voucherSummary = $linkedVouchers->count() === 1
                    ? "Kode: {$firstVoucher->code} • {$profileLabel}"
                    : "{$linkedVouchers->count()}x {$profileLabel}";
            }

            $creatorName = $firstVoucher?->creator?->name;
            if (!$creatorName && preg_match('/\bREQ-(\d+)\b/', (string) ($invoice->notes ?? ''), $m)) {
                $reqObj = $requestsById->get((int) $m[1]);
                $creatorName = $reqObj?->creator?->name ?? $reqObj?->approver?->name;
            }

            $dueDiffDays = null;
            $dueStage = $invoice->status === 'paid' ? 'paid' : 'upcoming';
            if ($invoice->status !== 'paid' && $invoice->due_date) {
                $dueDateCarbon = Carbon::parse($invoice->due_date, $tz)->startOfDay();
                $dueDiffDays = (int) $today->diffInDays($dueDateCarbon, false);
                if ($dueDiffDays < 0) {
                    $dueStage = 'overdue';
                } elseif ($dueDiffDays === 0) {
                    $dueStage = 'due_today';
                } elseif ($dueDiffDays === 1) {
                    $dueStage = 'due_tomorrow';
                } else {
                    $dueStage = 'upcoming';
                }
            }
            $isIssuedToday = $invoice->issued_date
                ? Carbon::parse($invoice->issued_date, $tz)->toDateString() === $todayStr
                : false;

            return array_merge($invoice->toArray(), [
                'remaining' => max(0, $invoice->amount - $verifiedPaid),
                'total_paid' => $verifiedPaid,
                'pending_amount' => $pendingPaid,
                'effective_remaining' => max(0, $invoice->amount - $verifiedPaid - $pendingPaid),
                'display_name' => $displayName,
                'display_phone' => $displayPhone,
                'is_system_voucher_kasbon' => $isSystemVoucherKasbon,
                'requires_validation_kasbon' => $linkedVouchers->contains(fn ($v) => (bool) ($v->profile?->require_kasbon ?? false)),
                'voucher_summary' => $voucherSummary,
                'creator_name' => $creatorName,
                'due_stage' => $dueStage,
                'due_diff_days' => $dueDiffDays,
                'is_issued_today' => $isIssuedToday,
            ]);
        });

        // Daftar Area untuk dropdown
        $areasQuery = Area::orderBy('name');
        if (!empty($userAccessibleAreaIds)) {
            $areasQuery->whereIn('id', $userAccessibleAreaIds);
        }
        $areas = $areasQuery->get(['id', 'name']);

        // Daftar Reseller yang memiliki kewajiban setor konsinyasi aktif (atau masih menunggu validasi Finance)
        $transactingResellers = $this->buildTransactingResellers($request, $userAccessibleAreaIds);
        $consignmentResellers = $transactingResellers
            ->filter(fn (array $r) => ($r['consignment_unsettled_amount'] ?? 0) > 0.009 || ($r['consignment_pending_amount'] ?? 0) > 0.009)
            ->sortByDesc(fn (array $r) => [
                ($r['consignment_unsettled_amount'] ?? 0) > 0.009 ? 1 : 0,
                $r['consignment_unsettled_amount'] ?? 0,
                $r['consignment_pending_amount'] ?? 0,
            ])
            ->values();

        return Inertia::render('ResellerBilling/Index', [
            'invoices' => $invoices,
            'transactingResellers' => $transactingResellers,
            'consignmentResellers' => $consignmentResellers,
            'activeTab' => $activeTab,
            'areas' => $areas,
            'permissions' => [
                'can_direct_pay' => $isGlobalFinance,
                'can_rollback' => $isGlobalFinance,
                'can_delete' => $isGlobalFinance,
                'can_create_kasbon' => $isGlobalFinance || ($user && ($user->can('menu_reseller_requests') || $user->can('resellers_balance_approve'))),
                'can_settle_consignment' => $isGlobalFinance || ($user && session('login_portal') !== 'reseller' && ($user->can('menu_reseller_billing') || $user->can('resellers_balance_approve'))),
            ],
            'filters' => [
                'tab' => $activeTab,
                'area_id' => $request->area_id ?? '',
                'start_date' => $request->start_date ?? '',
                'end_date' => $request->end_date ?? '',
                'search' => $request->search ?? '',
            ],
            'stats' => [
                'today_date' => $todayStr,
                'unpaid' => [
                    'total' => $unpaidTotal,
                    'count' => $unpaidCount,
                ],
                'issued_today' => [
                    'total' => $issuedTodayTotal,
                    'count' => $issuedTodayCount,
                ],
                'upcoming' => [
                    'total' => $upcomingTotal,
                    'count' => $upcomingCount,
                    'tomorrow_count' => $upcomingTomorrowCount,
                    'tomorrow_total' => $upcomingTomorrowTotal,
                ],
                'due_today' => [
                    'total' => $dueTodayTotal,
                    'count' => $dueTodayCount,
                ],
                'partial' => [
                    'total' => $partialTotal,
                    'count' => $partialCount,
                ],
                'promise' => [
                    'total' => $promiseTotal,
                    'count' => $promiseCount,
                ],
                'overdue' => [
                    'total' => $overdueTotal,
                    'count' => $overdueCount,
                ],
                'paid' => [
                    'total' => $paidTotal,
                    'count' => $paidCount,
                ],
                'consignment' => [
                    'count' => $consignmentResellers->filter(fn ($r) => ($r['consignment_unsettled_amount'] ?? 0) > 0.009)->count(),
                    'total_resellers' => $consignmentResellers->count(),
                    'total' => (float) $consignmentResellers->sum('consignment_unsettled_amount'),
                    'pending_total' => (float) $consignmentResellers->sum('consignment_pending_amount'),
                    'effective_total' => (float) $consignmentResellers->sum('consignment_effective_remaining'),
                    'total_qty' => (int) $consignmentResellers->sum('consignment_unsettled_qty'),
                    'settled_total' => (float) $transactingResellers->sum('consignment_settled_amount'),
                ],
                'resellers' => [
                    'count' => $transactingResellers->count(),
                    'total_balance' => (float) $transactingResellers->sum('balance'),
                    'total_credit' => (float) $transactingResellers->sum('total_credit'),
                    'total_debit' => (float) $transactingResellers->sum('total_debit'),
                    'total_piutang' => (float) $transactingResellers->sum('piutang'),
                    'total_consignment_unsettled' => (float) $transactingResellers->sum('consignment_unsettled_amount'),
                    'total_tx' => (int) $transactingResellers->sum('tx_count'),
                ],
                'today' => [
                    'verified_amount' => $todayVerifiedAmount,
                    'verified_count' => $todayVerifiedCount,
                    'pending_amount' => $todayPendingAmount,
                    'pending_count' => $todayPendingCount,
                    'total_amount' => $todayVerifiedAmount + $todayPendingAmount,
                ],
            ]
        ]);
    }

    /**
     * Cetak / PDF Daftar Penagihan Reseller (baik tab Tagihan Kasbon maupun tab Data Reseller Transaksi)
     */
    public function printList(Request $request)
    {
        $user = auth()->user();
        $userAccessibleAreaIds = $this->scopedAreaIds($user);

        $scope = $request->get('scope', in_array($request->get('tab'), ['resellers', 'consignment'], true) ? 'resellers' : 'invoices');
        if (!in_array($scope, ['resellers', 'invoices'], true)) {
            $scope = 'resellers';
        }

        $activeTab = $request->get('tab', $scope === 'resellers' ? 'resellers' : 'unpaid');
        if (!in_array($activeTab, ['unpaid', 'issued_today', 'upcoming', 'due_today', 'overdue', 'partial', 'promise', 'paid', 'consignment', 'resellers'], true)) {
            $activeTab = 'unpaid';
        }
        $todayStr = Carbon::today(config('app.timezone', 'Asia/Jakarta'))->toDateString();

        $isPdf = ($request->query('mode') === 'pdf');
        $companyName = Setting::get('company_name', 'VIZBILL ISP BILLING SYSTEM');
        $companyAddress = Setting::get('company_address', '');
        $companyPhone = Setting::get('company_phone', '');
        $areaLabel = $request->filled('area_id')
            ? (Area::whereKey((int) $request->area_id)->value('name') ?? 'Wilayah Terpilih')
            : 'Semua Wilayah / Area';

        $resellersData = collect();
        $invoicesData = collect();

        if ($scope === 'resellers') {
            $resellersData = $this->buildTransactingResellers($request, $userAccessibleAreaIds);
            if ($activeTab === 'consignment') {
                $resellersData = $resellersData
                    ->filter(fn ($r) => ($r['consignment_unsettled_amount'] ?? 0) > 0.009 || ($r['consignment_pending_amount'] ?? 0) > 0.009)
                    ->values();
            }
        } else {
            $q = Invoice::with(['customer.areaModel', 'customer.reseller.user', 'reseller.user', 'payments.collector'])
                ->where('is_reseller_balance', true)
                ->excludeUnpaidResellerGatewayTopUps()
                ->where(function ($sub) {
                    $sub->whereHas('customer', function ($cq) {
                        $cq->where('is_reseller', true)->orWhereHas('reseller');
                    })->orWhereDoesntHave('customer');
                });

            if (!empty($userAccessibleAreaIds)) {
                $this->applyInvoiceAreaFilter($q, $userAccessibleAreaIds, true);
            }
            if ($request->filled('area_id')) {
                $areaId = (int) $request->area_id;
                if (empty($userAccessibleAreaIds) || in_array($areaId, $userAccessibleAreaIds, true)) {
                    $this->applyInvoiceAreaFilter($q, [$areaId], false);
                } else {
                    $q->whereRaw('1 = 0');
                }
            }
            if ($request->filled('search')) {
                $this->applyInvoiceSearchFilter($q, trim((string) $request->search), false);
            }
            if ($request->filled('invoice_ids')) {
                $ids = array_values(array_filter(array_map('intval', explode(',', (string) $request->invoice_ids))));
                if (!empty($ids)) {
                    $q->whereIn('id', $ids);
                }
            }

            if ($activeTab === 'paid') {
                $q->where('status', 'paid');
                if ($request->filled('start_date') || $request->filled('end_date')) {
                    $q->whereHas('payments', function ($pq) use ($request) {
                        $pq->where('status', 'verified');
                        if ($request->filled('start_date')) $pq->whereDate('payment_date', '>=', $request->start_date);
                        if ($request->filled('end_date')) $pq->whereDate('payment_date', '<=', $request->end_date);
                    });
                }
            } elseif ($activeTab === 'issued_today') {
                $q->whereIn('status', ['unpaid', 'partial'])
                  ->whereNotNull('issued_date')
                  ->whereDate('issued_date', '=', $todayStr)
                  ->where(function ($dq) use ($todayStr) {
                      $dq->whereNull('due_date')->orWhereDate('due_date', '>', $todayStr);
                  });
                if ($request->filled('start_date')) $q->whereDate('due_date', '>=', $request->start_date);
                if ($request->filled('end_date')) $q->whereDate('due_date', '<=', $request->end_date);
            } elseif ($activeTab === 'upcoming') {
                $q->whereIn('status', ['unpaid', 'partial'])
                  ->whereNotNull('due_date')
                  ->whereDate('due_date', '>', $todayStr)
                  ->where(function ($iq) use ($todayStr) {
                      $iq->whereNull('issued_date')->orWhereDate('issued_date', '<>', $todayStr);
                  });
                if ($request->filled('start_date')) $q->whereDate('due_date', '>=', $request->start_date);
                if ($request->filled('end_date')) $q->whereDate('due_date', '<=', $request->end_date);
            } elseif ($activeTab === 'due_today') {
                $q->whereIn('status', ['unpaid', 'partial'])->whereNotNull('due_date')->whereDate('due_date', '=', $todayStr);
                if ($request->filled('start_date')) $q->whereDate('due_date', '>=', $request->start_date);
                if ($request->filled('end_date')) $q->whereDate('due_date', '<=', $request->end_date);
            } elseif ($activeTab === 'overdue') {
                $q->whereIn('status', ['unpaid', 'partial'])->whereNotNull('due_date')->whereDate('due_date', '<', $todayStr);
                if ($request->filled('start_date')) $q->whereDate('due_date', '>=', $request->start_date);
                if ($request->filled('end_date')) $q->whereDate('due_date', '<=', $request->end_date);
            } elseif ($activeTab === 'partial') {
                $q->where('status', 'partial');
                if ($request->filled('start_date')) $q->whereDate('due_date', '>=', $request->start_date);
                if ($request->filled('end_date')) $q->whereDate('due_date', '<=', $request->end_date);
            } elseif ($activeTab === 'promise') {
                $q->whereNotNull('promise_date')->whereIn('status', ['unpaid', 'partial']);
                if ($request->filled('start_date')) $q->whereDate('promise_date', '>=', $request->start_date);
                if ($request->filled('end_date')) $q->whereDate('promise_date', '<=', $request->end_date);
            } else {
                $q->whereIn('status', ['unpaid', 'partial']);
                if ($request->filled('start_date')) $q->whereDate('due_date', '>=', $request->start_date);
                if ($request->filled('end_date')) $q->whereDate('due_date', '<=', $request->end_date);
            }

            $invoicesData = $q->latest('id')->get()->map(function (Invoice $inv) {
                $verified = (float) $inv->payments->where('status', 'verified')->sum('amount');
                $pending = (float) $inv->payments->where('status', 'pending')->sum('amount');
                $inv->setAttribute('verified_paid', $verified);
                $inv->setAttribute('pending_paid', $pending);
                $inv->setAttribute('remaining_amount', max(0, (float) $inv->amount - $verified));
                return $inv;
            });
        }

        $tabLabels = [
            'unpaid' => 'Semua Tagihan Kasbon Belum Lunas',
            'issued_today' => 'Tagihan Kasbon Isi Saldo Hari Ini',
            'upcoming' => 'Tagihan Kasbon Berjalan / H-1 (Belum Jatuh Tempo)',
            'due_today' => 'Tagihan Kasbon Jatuh Tempo Hari Ini',
            'partial' => 'Tagihan Kasbon Bayar Sebagian',
            'promise' => 'Tagihan Kasbon Janji Bayar',
            'overdue' => 'Tagihan Kasbon Menunggak (Lewat Jatuh Tempo)',
            'paid' => 'Tagihan Kasbon Sudah Lunas',
            'consignment' => 'Setoran Konsinyasi Reseller',
            'resellers' => 'Data Reseller Bertransaksi',
        ];

        $viewData = [
            'scope' => $scope,
            'activeTab' => $activeTab,
            'reportTitle' => $scope === 'resellers'
                ? 'Daftar Penagihan & Transaksi Reseller'
                : ('Daftar ' . ($tabLabels[$activeTab] ?? 'Tagihan Kasbon Reseller')),
            'resellers' => $resellersData,
            'invoices' => $invoicesData,
            'companyName' => $companyName,
            'companyAddress' => $companyAddress,
            'companyPhone' => $companyPhone,
            'areaLabel' => $areaLabel,
            'collectorName' => $user?->name ?? 'Petugas Penagihan',
            'filters' => $request->only(['tab', 'scope', 'area_id', 'start_date', 'end_date', 'search', 'reseller_ids', 'invoice_ids']),
            'printDate' => now()->timezone(config('billing.timezone', 'Asia/Jakarta'))->format('d M Y H:i') . ' WIB',
            'isPdf' => $isPdf,
        ];

        if ($isPdf) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('print.reseller-billing-list', $viewData)
                ->setPaper('a4', 'landscape');
            $slug = $scope === 'resellers' ? 'Data_Transaksi_Reseller' : 'Daftar_Kasbon_Reseller';
            return $pdf->download($slug . '_' . now()->format('Ymd_His') . '.pdf');
        }

        return view('print.reseller-billing-list', $viewData);
    }

    /**
     * Cetak / PDF Rekap Transaksi & Lembar Penagihan Per Reseller (untuk diserahkan saat penagihan)
     */
    public function printReseller(Request $request, Reseller $reseller)
    {
        $user = auth()->user();
        $reseller->loadMissing(['customer.areaModel', 'user']);

        $this->authorizeResellerInScope($reseller, $user, 'Anda tidak memiliki akses ke wilayah reseller ini.');

        $startDate = $request->filled('start_date') ? $request->start_date : null;
        $endDate = $request->filled('end_date') ? $request->end_date : null;

        $txQuery = ResellerTransaction::where('reseller_id', $reseller->id)->orderByDesc('id');
        if ($startDate) $txQuery->whereDate('created_at', '>=', $startDate);
        if ($endDate) $txQuery->whereDate('created_at', '<=', $endDate);
        $transactions = $txQuery->limit(100)->get();

        $invoices = collect();
        if ($reseller->customer_id || $reseller->id) {
            $invQuery = Invoice::with(['payments.collector'])
                ->where('is_reseller_balance', true)
                ->excludeUnpaidResellerGatewayTopUps()
                ->where(function ($q) use ($reseller) {
                    $q->where('reseller_id', $reseller->id);
                    if ($reseller->customer_id) {
                        $q->orWhere('customer_id', $reseller->customer_id);
                    }
                })
                ->orderByDesc('id');
            if ($startDate) $invQuery->whereDate('issued_date', '>=', $startDate);
            if ($endDate) $invQuery->whereDate('issued_date', '<=', $endDate);
            $invoices = $invQuery->get()->map(function (Invoice $inv) {
                $verified = (float) $inv->payments->where('status', 'verified')->sum('amount');
                $pending = (float) $inv->payments->where('status', 'pending')->sum('amount');
                $inv->setAttribute('verified_paid', $verified);
                $inv->setAttribute('pending_paid', $pending);
                $inv->setAttribute('remaining_amount', max(0, (float) $inv->amount - $verified));
                return $inv;
            });
        }

        $voucherQuery = Voucher::with('profile')
            ->where('reseller_id', $reseller->id)
            ->where('is_free', false);
        if ($startDate) $voucherQuery->whereDate('created_at', '>=', $startDate);
        if ($endDate) $voucherQuery->whereDate('created_at', '<=', $endDate);
        $vouchers = $voucherQuery->get();

        $calcNet = function ($v): float {
            $sell = $v->sell_price !== null ? (float) $v->sell_price : (float) ($v->profile?->price ?? 0);
            $fee = $v->fee_reseller !== null ? (float) $v->fee_reseller : (float) ($v->profile?->fee_reseller ?? 0);
            return max(0.0, round($sell - $fee, 2));
        };
        $calcPaid = function ($v) use ($calcNet): float {
            $net = $calcNet($v);
            if ($v->consignment_settled_at !== null) {
                return $net;
            }
            return min($net, max(0.0, round((float) ($v->consignment_paid_amount ?? 0), 2)));
        };
        $calcRem = fn ($v): float => max(0.0, round($calcNet($v) - $calcPaid($v), 2));

        $voucherSummary = $vouchers->groupBy('voucher_profile_id')->map(function ($group) use ($calcNet, $calcRem) {
            $profile = $group->first()?->profile;
            $price = (float) ($profile?->price ?? 0);
            $fee = (float) ($profile?->fee_reseller ?? 0);
            $net = max(0, $price - $fee);
            $soldList = $group->filter(fn ($v) => $v->status === 'used' || $v->used_at !== null);
            $consUnsettled = $soldList->filter(fn ($v) => $v->payment_method === 'consignment' && $v->consignment_settled_at === null && $calcRem($v) > 0.009);
            return [
                'profile_name' => $profile?->name ?? 'Voucher',
                'price' => $price,
                'fee_reseller' => $fee,
                'net_price' => $net,
                'total_qty' => $group->count(),
                'available_qty' => $group->where('status', 'available')->whereNull('used_at')->count(),
                'sold_qty' => $soldList->count(),
                'sold_net_total' => (float) round($soldList->sum($calcNet), 2),
                'consignment_unsettled_qty' => $consUnsettled->count(),
                'consignment_unsettled_total' => (float) round($consUnsettled->sum($calcRem), 2),
            ];
        })->values();

        $allConsUnsettled = Voucher::with('profile')
            ->where('reseller_id', $reseller->id)
            ->where('payment_method', 'consignment')
            ->where(fn ($q) => $q->where('status', 'used')->orWhereNotNull('used_at'))
            ->whereNull('consignment_settled_at')
            ->where(fn ($q) => $q->whereNull('is_free')->orWhere('is_free', false))
            ->get()
            ->filter(fn ($v) => $calcRem($v) > 0.009);
        $consignmentUnsettledAmount = (float) round($allConsUnsettled->sum($calcRem), 2);
        $consignmentUnsettledQty = $allConsUnsettled->count();

        $totalKasbon = (float) $invoices->sum('amount');
        $totalVerifiedPaid = (float) $invoices->sum('verified_paid');
        $totalPendingPaid = (float) $invoices->sum('pending_paid');
        $totalPiutang = max(0, $totalKasbon - $totalVerifiedPaid);

        $isPdf = ($request->query('mode') === 'pdf');
        $viewData = [
            'reseller' => $reseller,
            'resellerName' => $reseller->customer?->name ?? $reseller->user?->name ?? ('Reseller #' . $reseller->id),
            'resellerCode' => $reseller->customer?->customer_code ?? $reseller->user?->email ?? ('RES-' . str_pad((string) $reseller->id, 4, '0', STR_PAD_LEFT)),
            'resellerPhone' => $reseller->customer?->phone ?? $reseller->user?->phone ?? '-',
            'resellerAddress' => $reseller->customer?->address ?? '-',
            'resellerArea' => $reseller->customer?->areaModel?->name ?? $reseller->customer?->area ?? '-',
            'transactions' => $transactions,
            'invoices' => $invoices,
            'voucherSummary' => $voucherSummary,
            'summary' => [
                'balance' => (float) $reseller->balance,
                'total_credit' => (float) $transactions->where('type', 'credit')->sum('amount'),
                'total_debit' => (float) $transactions->where('type', 'debit')->sum('amount'),
                'total_kasbon' => $totalKasbon,
                'total_verified_paid' => $totalVerifiedPaid,
                'total_pending_paid' => $totalPendingPaid,
                'total_piutang' => $totalPiutang,
                'consignment_unsettled_amount' => $consignmentUnsettledAmount,
                'consignment_unsettled_qty' => $consignmentUnsettledQty,
                'voucher_sold_net' => (float) $voucherSummary->sum('sold_net_total'),
            ],
            'companyName' => Setting::get('company_name', 'VIZBILL ISP BILLING SYSTEM'),
            'companyAddress' => Setting::get('company_address', ''),
            'companyPhone' => Setting::get('company_phone', ''),
            'collectorName' => $user?->name ?? 'Petugas Penagihan',
            'startDate' => $startDate,
            'endDate' => $endDate,
            'printDate' => now()->timezone(config('billing.timezone', 'Asia/Jakarta'))->format('d M Y H:i') . ' WIB',
            'isPdf' => $isPdf,
        ];

        if ($isPdf) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('print.reseller-billing-statement', $viewData)
                ->setPaper('a4', 'portrait');
            $safeName = preg_replace('/[^A-Za-z0-9_-]+/', '_', $viewData['resellerName']);
            return $pdf->download("Rekap_Penagihan_Reseller_{$safeName}_" . now()->format('Ymd') . '.pdf');
        }

        return view('print.reseller-billing-statement', $viewData);
    }

    /**
     * Terima Setoran Konsinyasi / Titip Jual langsung dari menu Penagihan Reseller.
     * Menjaga scope wilayah penagih & isolasi perusahaan, serta sinkron 100% dengan Buku Kas Umum (BKM-VCS).
     */
    public function settleConsignment(Request $request, Reseller $reseller)
    {
        $user = auth()->user();
        if (!$user || session('login_portal') === 'reseller') {
            abort(403, 'Anda tidak memiliki hak akses untuk menerima setoran konsinyasi.');
        }

        $reseller->loadMissing(['customer.areaModel', 'user']);

        $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();
        $resellerCompanyId = (int) ($reseller->company_id ?: ($reseller->customer?->company_id ?: ($reseller->user?->company_id ?: 1)));
        if ($resellerCompanyId !== $activeCompanyId) {
            abort(403, 'Data reseller ini tidak termasuk dalam perusahaan yang sedang aktif.');
        }

        $this->authorizeResellerInScope($reseller, $user, 'Anda tidak memiliki akses ke wilayah reseller ini.');

        $validated = $request->validate([
            'payment_channel' => 'required|in:cash,transfer',
            'payment_mode' => 'nullable|in:full,partial',
            'amount' => 'nullable|numeric|min:1',
            'settled_date' => 'nullable|date',
            'profile_id' => 'nullable|integer',
            'notes' => 'nullable|string|max:255',
            'is_direct_payment' => 'nullable|boolean',
        ]);

        $requestedDirect = !empty($validated['is_direct_payment']);
        $isDirect = $requestedDirect && $this->isGlobalResellerFinance($user);
        if ($requestedDirect && !$isDirect) {
            return back()->with('error', 'Pembayaran langsung di kantor (bypass verifikasi) hanya diperbolehkan untuk Admin atau Keuangan.');
        }

        $tz = config('app.timezone', 'Asia/Jakarta');
        $now = Carbon::now($tz);
        $settledAt = !empty($validated['settled_date'])
            ? Carbon::parse($validated['settled_date'], $tz)->setTimeFrom($now)
            : $now;
        $requestedAmount = (($validated['payment_mode'] ?? null) === 'partial' || $request->filled('amount'))
            ? ($request->filled('amount') ? (float) $validated['amount'] : null)
            : null;
        if (($validated['payment_mode'] ?? null) === 'full') {
            $requestedAmount = null;
        }

        $result = app(ConsignmentSettlementService::class)->settle(
            $reseller,
            $user,
            (string) $validated['payment_channel'],
            $settledAt,
            $requestedAmount,
            !empty($validated['profile_id']) ? (int) $validated['profile_id'] : null,
            $validated['notes'] ?? null,
            'Penagihan Reseller',
            $isDirect
        );

        if (!$result['success']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('success', $result['message']);
    }

    /**
     * Cetak / PDF Nota Tagihan atau Kwitansi Per Invoice Kasbon Reseller
     */
    public function printInvoice(Request $request, Invoice $invoice)
    {
        $this->authorizeResellerInvoice($invoice, false);
        $invoice->loadMissing(['customer.areaModel', 'customer.reseller.user', 'reseller.user', 'payments.collector']);
        $linkedFirstVoucher = Voucher::withoutGlobalScopes()
            ->with('profile')
            ->where('kasbon_invoice_id', $invoice->id)
            ->first();

        $verifiedPaid = (float) $invoice->payments->where('status', 'verified')->sum('amount');
        $pendingPaid = (float) $invoice->payments->where('status', 'pending')->sum('amount');
        $remaining = max(0, (float) $invoice->amount - $verifiedPaid);

        $isPdf = ($request->query('mode') === 'pdf');
        $viewData = [
            'invoice' => $invoice,
            'resellerName' => $invoice->customer?->name
                ?? $invoice->customer?->reseller?->user?->name
                ?? $invoice->reseller?->outlet_name
                ?? $invoice->reseller?->user?->name
                ?? $linkedFirstVoucher?->buyer_name
                ?? ($linkedFirstVoucher ? ('Voucher System • ' . ($linkedFirstVoucher->profile?->name ?: $linkedFirstVoucher->code)) : 'Mitra Reseller'),
            'resellerCode' => $invoice->customer?->customer_code
                ?? ($linkedFirstVoucher ? ('VCH-' . $linkedFirstVoucher->code) : ('MITRA-' . ($invoice->customer_id ?? $invoice->id))),
            'resellerPhone' => $invoice->customer?->phone
                ?? $invoice->customer?->reseller?->user?->phone
                ?? $invoice->reseller?->user?->phone
                ?? $linkedFirstVoucher?->buyer_phone
                ?? '-',
            'resellerAddress' => $invoice->customer?->address ?? '-',
            'resellerArea' => $invoice->customer?->areaModel?->name ?? $invoice->customer?->area ?? '-',
            'verifiedPaid' => $verifiedPaid,
            'pendingPaid' => $pendingPaid,
            'remaining' => $remaining,
            'companyName' => Setting::get('company_name', 'VIZBILL ISP BILLING SYSTEM'),
            'companyAddress' => Setting::get('company_address', ''),
            'companyPhone' => Setting::get('company_phone', ''),
            'collectorName' => auth()->user()?->name ?? 'Petugas Penagihan',
            'printDate' => now()->timezone(config('billing.timezone', 'Asia/Jakarta'))->format('d M Y H:i') . ' WIB',
            'isPdf' => $isPdf,
        ];

        if ($isPdf) {
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('print.reseller-kasbon-invoice', $viewData)
                ->setPaper('a4', 'portrait');
            return $pdf->download("Nota_Kasbon_{$invoice->invoice_number}.pdf");
        }

        return view('print.reseller-kasbon-invoice', $viewData);
    }

    /**
     * Penagih menerima uang (Submit Pembayaran Pending / Direct untuk Admin & Keuangan)
     */
    public function collect(Request $request, Invoice $invoice)
    {
        $this->authorizeResellerInvoice($invoice, false);

        if ($invoice->isUnpaidResellerGatewayTopUp()) {
            return back()->with('error', 'Invoice ini adalah Top Up Mandiri Payment Gateway yang belum dibayar (bukan Kasbon). Saldo belum masuk ke reseller sehingga tidak boleh ditagih manual.');
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:1',
            'payment_date' => 'required|date',
            'payment_method' => 'required|in:cash,transfer',
            'notes' => 'nullable|string|max:500',
            'is_direct_payment' => 'nullable|boolean',
        ]);

        $requestedDirect = !empty($validated['is_direct_payment']);
        $isDirect = $requestedDirect && $this->isGlobalResellerFinance(auth()->user());
        if ($requestedDirect && !$isDirect) {
            return back()->with('error', 'Pembayaran langsung di kantor (bypass verifikasi) hanya diperbolehkan untuk Admin atau Keuangan.');
        }

        DB::beginTransaction();
        try {
            $lockedInvoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($lockedInvoice->status === 'paid') {
                DB::rollBack();
                return back()->with('error', 'Tagihan kasbon ini sudah berstatus lunas.');
            }

            $requiresValidationKasbon = $lockedInvoice->kasbonVouchers()
                ->whereHas('profile', fn ($pq) => $pq->where('require_kasbon', true))
                ->exists();
            if ($requiresValidationKasbon && $requestedDirect) {
                DB::rollBack();
                return back()->with('error', 'Tagihan paket Wajib Kasbon wajib melalui validasi di menu Pelunasan Reseller (tidak boleh bypass langsung di kantor).');
            }

            $verifiedPaid = (float) $lockedInvoice->payments()->where('status', 'verified')->sum('amount');
            $pendingPaid = (float) $lockedInvoice->payments()->where('status', 'pending')->sum('amount');
            $effectiveRemaining = max(0, (float) $lockedInvoice->amount - $verifiedPaid - $pendingPaid);

            if ($effectiveRemaining <= 0) {
                DB::rollBack();
                return back()->with('error', 'Seluruh sisa tagihan sedang menunggu validasi atau sudah lunas.');
            }

            if ((float) $validated['amount'] > $effectiveRemaining) {
                DB::rollBack();
                $msg = 'Nominal melebihi sisa tagihan yang dapat diterima (Rp ' . number_format($effectiveRemaining, 0, ',', '.') . ').';
                if ($pendingPaid > 0) {
                    $msg .= ' Ada setoran pending sebesar Rp ' . number_format($pendingPaid, 0, ',', '.') . ' yang menunggu validasi.';
                }
                return back()->with('error', $msg);
            }

            $paymentData = [
                'invoice_id' => $lockedInvoice->id,
                'customer_id' => $lockedInvoice->customer_id,
                'amount' => (int) round((float) $validated['amount']),
                'payment_method' => $validated['payment_method'],
                'payment_date' => $validated['payment_date'],
                'notes' => $validated['notes'] ?? null,
                'status' => $isDirect ? 'verified' : 'pending',
                'collected_by' => auth()->id(),
            ];
            if ($isDirect && Payment::hasVerifiedColumns()) {
                $paymentData['verified_by'] = auth()->id();
                $paymentData['verified_at'] = now();
            }
            $payment = Payment::create($paymentData);

            if ($isDirect) {
                $totalPaid = (float) $lockedInvoice->payments()->where('status', 'verified')->sum('amount');
                if ($totalPaid >= (float) $lockedInvoice->amount) {
                    $lockedInvoice->update(['status' => 'paid']);
                    $this->syncLinkedKasbonVouchersOnInvoiceStatus($lockedInvoice, 'paid', $validated['payment_method']);
                } elseif ($totalPaid > 0) {
                    $lockedInvoice->update(['status' => 'partial']);
                }
            }

            \App\Models\AuditLog::createLog(
                $isDirect ? 'Terima Pembayaran Kasbon Langsung' : 'Terima Setoran Kasbon Reseller',
                $lockedInvoice,
                null,
                ['payment_id' => $payment->id, 'amount' => $payment->amount, 'status' => $payment->status],
                "Penerimaan kasbon #{$lockedInvoice->invoice_number} sebesar Rp " . number_format($payment->amount, 0, ',', '.') . " ({$payment->payment_method}, {$payment->status}) oleh " . (auth()->user()?->name ?? 'Petugas')
            );

            DB::commit();

            if ($isDirect) {
                return back()->with('success', 'Pembayaran langsung di kantor sebesar Rp ' . number_format($payment->amount, 0, ',', '.') . ' berhasil diproses dan tagihan diperbarui.');
            }

            return back()->with('success', 'Penerimaan pembayaran sebesar Rp ' . number_format($payment->amount, 0, ',', '.') . ' berhasil dicatat. Menunggu pelunasan dari perusahaan.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal memproses pembayaran: ' . $e->getMessage());
        }
    }

    /**
     * Atur atau hapus tanggal Janji Bayar khusus Tagihan Kasbon Reseller
     * (tidak menyentuh status isolir internet/RADIUS dan tetap menjaga token Ref: REQ-xxx).
     */
    public function promise(Request $request, Invoice $invoice)
    {
        $this->authorizeResellerInvoice($invoice, false);

        if ($invoice->isUnpaidResellerGatewayTopUp()) {
            return back()->with('error', 'Invoice Top Up Mandiri Payment Gateway yang belum dibayar bukan merupakan tagihan kasbon.');
        }

        if ($invoice->status === 'paid') {
            return back()->with('error', 'Tagihan kasbon yang sudah lunas tidak dapat diatur janji bayarnya.');
        }

        $validated = $request->validate([
            'promise_date' => 'nullable|date',
            'notes' => 'nullable|string|max:500',
        ]);

        $oldPromise = $invoice->promise_date ? $invoice->promise_date->format('Y-m-d') : null;
        $newPromise = !empty($validated['promise_date']) ? Carbon::parse($validated['promise_date'])->format('Y-m-d') : null;

        $updateData = ['promise_date' => $newPromise];
        if ($request->has('notes')) {
            $updateData['notes'] = $this->preserveRequestRefInNotes($invoice->notes, $validated['notes']);
        }

        $invoice->update($updateData);

        \App\Models\AuditLog::createLog(
            'Janji Bayar Kasbon Reseller',
            $invoice,
            $oldPromise,
            $newPromise,
            "Janji bayar kasbon #{$invoice->invoice_number} " . ($newPromise ? "diatur ke {$newPromise}" : 'dihapus') . ' oleh ' . (auth()->user()?->name ?? 'Petugas')
        );

        return back()->with(
            'success',
            $newPromise
                ? "Tanggal janji bayar kasbon #{$invoice->invoice_number} berhasil disimpan ({$newPromise})."
                : "Tanggal janji bayar kasbon #{$invoice->invoice_number} berhasil dihapus."
        );
    }

    /**
     * Rollback pembayaran tagihan kasbon reseller (hanya Admin / Keuangan, tanpa memicu isolir internet).
     */
    public function rollback(Request $request, Invoice $invoice)
    {
        $this->authorizeResellerInvoice($invoice, true);

        DB::beginTransaction();
        try {
            $lockedInvoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $oldStatus = $lockedInvoice->status;
            $paymentIds = $lockedInvoice->payments()->pluck('id');

            foreach ($paymentIds as $pid) {
                \App\Models\Incentive::where('reference_id', 'payment_' . $pid)
                    ->where('status', 'pending')
                    ->delete();
            }

            $lockedInvoice->payments()->delete();
            $lockedInvoice->update(['status' => 'unpaid']);
            $this->syncLinkedKasbonVouchersOnInvoiceStatus($lockedInvoice, 'unpaid', null);

            \App\Models\AuditLog::createLog(
                'Rollback Pembayaran Kasbon Reseller',
                $lockedInvoice,
                $oldStatus,
                'unpaid',
                "Pembayaran kasbon #{$lockedInvoice->invoice_number} dibatalkan (rollback) oleh " . (auth()->user()?->name ?? 'Admin')
            );

            DB::commit();
            return back()->with('success', "Pembayaran kasbon #{$lockedInvoice->invoice_number} berhasil di-rollback. Status tagihan kembali belum lunas.");
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal memproses rollback pembayaran kasbon: ' . $e->getMessage());
        }
    }

    /**
     * Menu Pelunasan Reseller (Validasi Setoran Kasbon & Setoran Konsinyasi untuk Perusahaan/Admin/Keuangan)
     */
    public function settlements(Request $request)
    {
        $user = auth()->user();
        $userAccessibleAreaIds = [];
        if ($user && method_exists($user, 'accessibleAreas')) {
            $userAccessibleAreaIds = $user->accessibleAreas()->pluck('areas.id')->toArray();
        } elseif ($user && !empty($user->area_id)) {
            $userAccessibleAreaIds = [$user->area_id];
        }

        $activeTab = $request->get('tab', 'pending');
        $settlementType = in_array($request->get('type'), ['kasbon', 'consignment'], true)
            ? (string) $request->get('type')
            : '';

        $isGlobalFinance = $user && (
            $user->hasAnyRole(['super admin', 'admin', 'keuangan', 'finance', 'hrd & finance', 'hrd & keuangan', 'manager', 'management'])
            || str_contains(strtolower((string) ($user->role ?? '')), 'finance')
            || str_contains(strtolower((string) ($user->role ?? '')), 'keuangan')
            || $user->can('customer_settlements_approve')
            || $user->can('menu_reseller_settlements')
        );

        // 1. Base Query Kasbon (payments)
        $baseQuery = Payment::whereHas('invoice', function ($q) {
            $q->where('is_reseller_balance', true);
        });
        if (!empty($userAccessibleAreaIds) && !$isGlobalFinance) {
            $this->applyPaymentAreaFilter($baseQuery, $userAccessibleAreaIds, true);
        }
        if ($request->filled('area_id')) {
            $this->applyPaymentAreaFilter($baseQuery, [(int) $request->area_id], false);
        }

        // 2. Base Query Konsinyasi (consignment_settlements)
        $hasConsTable = Schema::hasTable('consignment_settlements');
        $hasConsStatusCol = $hasConsTable && Schema::hasColumn('consignment_settlements', 'status');
        $consBaseQuery = null;
        if ($hasConsTable) {
            $consBaseQuery = ConsignmentSettlement::query();
            if (!empty($userAccessibleAreaIds) && !$isGlobalFinance) {
                $consBaseQuery->whereHas('reseller', function ($rq) use ($userAccessibleAreaIds) {
                    $rq->whereHas('customer', fn ($c) => $c->whereIn('area_id', $userAccessibleAreaIds))
                       ->orWhereHas('user', fn ($u) => $u->whereIn('area_id', $userAccessibleAreaIds));
                });
            }
            if ($request->filled('area_id')) {
                $aId = (int) $request->area_id;
                $consBaseQuery->whereHas('reseller', function ($rq) use ($aId) {
                    $rq->whereHas('customer', fn ($c) => $c->where('area_id', $aId))
                       ->orWhereHas('user', fn ($u) => $u->where('area_id', $aId));
                });
            }
        }

        $todayStr = now()->timezone(config('app.timezone', 'Asia/Jakarta'))->toDateString();
        $nowTz = now()->timezone(config('app.timezone', 'Asia/Jakarta'));

        $pendingKasbonCount = (clone $baseQuery)->where('status', 'pending')->count();
        $pendingKasbonAmount = (float) (clone $baseQuery)->where('status', 'pending')->sum('amount');
        $todayVerifiedKasbonCount = (clone $baseQuery)->where('status', 'verified')->whereDate('updated_at', $todayStr)->count();
        $todayVerifiedKasbonAmount = (float) (clone $baseQuery)->where('status', 'verified')->whereDate('updated_at', $todayStr)->sum('amount');
        $monthVerifiedKasbonCount = (clone $baseQuery)->where('status', 'verified')->whereMonth('payment_date', $nowTz->month)->whereYear('payment_date', $nowTz->year)->count();
        $monthVerifiedKasbonAmount = (float) (clone $baseQuery)->where('status', 'verified')->whereMonth('payment_date', $nowTz->month)->whereYear('payment_date', $nowTz->year)->sum('amount');
        $totalVerifiedKasbonCount = (clone $baseQuery)->where('status', 'verified')->count();
        $totalVerifiedKasbonAmount = (float) (clone $baseQuery)->where('status', 'verified')->sum('amount');

        $pendingConsCount = 0;
        $pendingConsAmount = 0.0;
        $todayVerifiedConsCount = 0;
        $todayVerifiedConsAmount = 0.0;
        $monthVerifiedConsCount = 0;
        $monthVerifiedConsAmount = 0.0;
        $totalVerifiedConsCount = 0;
        $totalVerifiedConsAmount = 0.0;

        if ($consBaseQuery) {
            if ($hasConsStatusCol) {
                $pendingConsCount = (clone $consBaseQuery)->where('status', 'pending')->count();
                $pendingConsAmount = (float) (clone $consBaseQuery)->where('status', 'pending')->sum('amount');
                $verifiedConsQuery = (clone $consBaseQuery)->where('status', 'verified');
            } else {
                $verifiedConsQuery = (clone $consBaseQuery);
            }
            $todayVerifiedConsCount = (clone $verifiedConsQuery)->whereDate(DB::raw('COALESCE(verified_at, settled_at)'), $todayStr)->count();
            $todayVerifiedConsAmount = (float) (clone $verifiedConsQuery)->whereDate(DB::raw('COALESCE(verified_at, settled_at)'), $todayStr)->sum('amount');
            $monthVerifiedConsCount = (clone $verifiedConsQuery)->whereMonth('settled_at', $nowTz->month)->whereYear('settled_at', $nowTz->year)->count();
            $monthVerifiedConsAmount = (float) (clone $verifiedConsQuery)->whereMonth('settled_at', $nowTz->month)->whereYear('settled_at', $nowTz->year)->sum('amount');
            $totalVerifiedConsCount = (clone $verifiedConsQuery)->count();
            $totalVerifiedConsAmount = (float) (clone $verifiedConsQuery)->sum('amount');
        }

        $stats = [
            'pending_count' => $pendingKasbonCount + $pendingConsCount,
            'pending_amount' => round($pendingKasbonAmount + $pendingConsAmount, 2),
            'pending_kasbon_count' => $pendingKasbonCount,
            'pending_consignment_count' => $pendingConsCount,
            'today_verified_count' => $todayVerifiedKasbonCount + $todayVerifiedConsCount,
            'today_verified_amount' => round($todayVerifiedKasbonAmount + $todayVerifiedConsAmount, 2),
            'month_verified_count' => $monthVerifiedKasbonCount + $monthVerifiedConsCount,
            'month_verified_amount' => round($monthVerifiedKasbonAmount + $monthVerifiedConsAmount, 2),
            'total_verified_count' => $totalVerifiedKasbonCount + $totalVerifiedConsCount,
            'total_verified_amount' => round($totalVerifiedKasbonAmount + $totalVerifiedConsAmount, 2),
            'verified_kasbon_count' => $totalVerifiedKasbonCount,
            'verified_consignment_count' => $totalVerifiedConsCount,
        ];

        $mergedItems = collect();

        // 3. Ambil baris Kasbon (kecuali filter khusus consignment)
        if ($settlementType !== 'consignment') {
            $query = Payment::with([
                'invoice.payments',
                'invoice.reseller.user',
                'customer.areaModel',
                'customer.reseller.user',
                'collector:id,name',
                'verifier:id,name',
            ])->whereHas('invoice', function ($q) {
                $q->where('is_reseller_balance', true);
            });

            if (!empty($userAccessibleAreaIds) && !$isGlobalFinance) {
                $this->applyPaymentAreaFilter($query, $userAccessibleAreaIds, true);
            }
            if ($request->filled('area_id')) {
                $this->applyPaymentAreaFilter($query, [(int) $request->area_id], false);
            }
            if ($activeTab === 'verified') {
                $query->where('status', 'verified');
            } else {
                $query->where('status', 'pending');
            }
            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->whereHas('customer', function ($cq) use ($search) {
                        $cq->where('name', 'like', "%{$search}%")
                           ->orWhere('phone', 'like', "%{$search}%")
                           ->orWhere('customer_code', 'like', "%{$search}%")
                           ->orWhereHas('reseller.user', function ($ruq) use ($search) {
                               $ruq->where('name', 'like', "%{$search}%")
                                   ->orWhere('phone', 'like', "%{$search}%");
                           });
                    })->orWhereHas('invoice', function ($iq) use ($search) {
                        $iq->where('invoice_number', 'like', "%{$search}%")
                           ->orWhere('notes', 'like', "%{$search}%")
                           ->orWhereHas('reseller', function ($rq) use ($search) {
                               $rq->where('outlet_name', 'like', "%{$search}%")
                                  ->orWhereHas('user', function ($uq) use ($search) {
                                      $uq->where('name', 'like', "%{$search}%")
                                         ->orWhere('phone', 'like', "%{$search}%");
                                  });
                           })
                           ->orWhereHas('kasbonVouchers', function ($vq) use ($search) {
                               $vq->where('code', 'like', "%{$search}%")
                                  ->orWhere('username', 'like', "%{$search}%")
                                  ->orWhere('buyer_name', 'like', "%{$search}%")
                                  ->orWhere('buyer_phone', 'like', "%{$search}%");
                           });
                    })->orWhereHas('collector', function ($colq) use ($search) {
                        $colq->where('name', 'like', "%{$search}%");
                    })->orWhere('notes', 'like', "%{$search}%")
                      ->orWhere('reference_number', 'like', "%{$search}%");
                });
            }
            if ($request->filled('collector_id')) {
                $query->where('collected_by', $request->collector_id);
            }
            if ($request->filled('payment_method')) {
                $query->where('payment_method', $request->payment_method);
            }
            if ($request->filled('start_date')) {
                $query->whereDate('payment_date', '>=', $request->start_date);
            }
            if ($request->filled('end_date')) {
                $query->whereDate('payment_date', '<=', $request->end_date);
            }

            $kasbonPayments = $query->latest('id')->get();
            $kasbonInvoiceIds = $kasbonPayments->pluck('invoice_id')->filter()->unique()->values()->all();
            $settlementVouchersByInvoice = !empty($kasbonInvoiceIds)
                ? Voucher::withoutGlobalScopes()
                    ->with(['profile', 'creator:id,name'])
                    ->whereIn('kasbon_invoice_id', $kasbonInvoiceIds)
                    ->get(['id', 'kasbon_invoice_id', 'voucher_profile_id', 'created_by', 'code', 'buyer_name', 'buyer_phone'])
                    ->groupBy('kasbon_invoice_id')
                : collect();

            foreach ($kasbonPayments as $payment) {
                if ($payment->invoice) {
                    $verifiedPaid = (float) $payment->invoice->payments->where('status', 'verified')->sum('amount');
                    $pendingPaid = (float) $payment->invoice->payments->where('status', 'pending')->sum('amount');

                    $payment->invoice->setAttribute('remaining', max(0, (float) $payment->invoice->amount - $verifiedPaid));
                    $payment->invoice->setAttribute('total_paid', $verifiedPaid);
                    $payment->invoice->setAttribute('pending_amount', $pendingPaid);
                    $payment->invoice->setAttribute('effective_remaining', max(0, (float) $payment->invoice->amount - $verifiedPaid - $pendingPaid));
                }

                $linkedVouchers = $settlementVouchersByInvoice->get($payment->invoice_id, collect());
                $firstVoucher = $linkedVouchers->first();
                $isSystemVoucherKasbon = $payment->invoice
                    && empty($payment->invoice->reseller_id)
                    && empty($payment->invoice->customer_id);
                $requiresValidationKasbon = $linkedVouchers->contains(fn ($v) => (bool) ($v->profile?->require_kasbon ?? false));

                $resellerName = $payment->customer?->name
                    ?? $payment->invoice?->customer?->name
                    ?? $payment->customer?->reseller?->user?->name
                    ?? $payment->invoice?->customer?->reseller?->user?->name
                    ?? $payment->invoice?->reseller?->outlet_name
                    ?? $payment->invoice?->reseller?->user?->name
                    ?? ($isSystemVoucherKasbon
                        ? ($firstVoucher?->buyer_name ?: ('Voucher System • ' . ($firstVoucher?->profile?->name ?: 'Paket Kasbon')))
                        : null);

                $resellerPhone = $payment->customer?->phone
                    ?? $payment->invoice?->customer?->phone
                    ?? $payment->customer?->reseller?->user?->phone
                    ?? $payment->invoice?->customer?->reseller?->user?->phone
                    ?? $payment->invoice?->reseller?->user?->phone
                    ?? ($isSystemVoucherKasbon ? $firstVoucher?->buyer_phone : null);

                $resellerCode = $payment->customer?->customer_code
                    ?? $payment->invoice?->customer?->customer_code
                    ?? ($isSystemVoucherKasbon
                        ? ($firstVoucher ? ('VCH-' . $firstVoucher->code) : ('SYS-' . $payment->invoice_id))
                        : ('MITRA-' . ($payment->customer_id ?? $payment->invoice?->reseller_id ?? $payment->id)));

                $voucherSummary = null;
                if ($linkedVouchers->isNotEmpty()) {
                    $profileLabel = $firstVoucher?->profile?->name ?: 'Voucher';
                    $voucherSummary = $linkedVouchers->count() === 1
                        ? "Kode: {$firstVoucher->code} • {$profileLabel}"
                        : "{$linkedVouchers->count()}x {$profileLabel}";
                }

                $arr = $payment->toArray();
                $arr['settlement_type'] = 'kasbon';
                $arr['row_key'] = 'kasbon_' . $payment->id;
                $arr['is_system_voucher_kasbon'] = $isSystemVoucherKasbon;
                $arr['requires_validation_kasbon'] = $requiresValidationKasbon;
                $arr['voucher_summary'] = $voucherSummary;
                $arr['creator_name'] = $firstVoucher?->creator?->name;
                $arr['reseller_name'] = $resellerName ?: ('Reseller #' . ($payment->customer_id ?? $payment->invoice?->reseller_id ?? 'Unknown'));
                $arr['reseller_phone'] = $resellerPhone ?: '-';
                $arr['reseller_code'] = $resellerCode;
                $arr['verifier_name'] = $payment->verifier?->name
                    ?: ($payment->payment_method === 'payment_gateway' ? 'Payment Gateway Otomatis' : null);
                $arr['verified_at_wib'] = $payment->verified_at
                    ? $payment->verified_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') . ' WIB'
                    : null;
                $arr['sort_ts'] = $payment->created_at ? $payment->created_at->timestamp : 0;
                $mergedItems->push($arr);
            }
        }

        // 4. Ambil baris Konsinyasi (kecuali filter khusus kasbon)
        if ($consBaseQuery && $settlementType !== 'kasbon') {
            $cQuery = (clone $consBaseQuery)
                ->with(['reseller.customer.areaModel', 'reseller.user.area', 'profile:id,name', 'settler:id,name', 'verifier:id,name']);

            if ($hasConsStatusCol) {
                $cQuery->where('status', $activeTab === 'verified' ? 'verified' : 'pending');
            } elseif ($activeTab !== 'verified') {
                $cQuery->whereRaw('1 = 0');
            }

            if ($request->filled('search')) {
                $search = $request->search;
                $cQuery->where(function ($q) use ($search) {
                    $q->where('notes', 'like', "%{$search}%")
                      ->orWhereHas('settler', fn ($sq) => $sq->where('name', 'like', "%{$search}%"))
                      ->orWhereHas('profile', fn ($pq) => $pq->where('name', 'like', "%{$search}%"))
                      ->orWhereHas('reseller', function ($rq) use ($search) {
                          $rq->where('outlet_name', 'like', "%{$search}%")
                             ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")->orWhere('customer_code', 'like', "%{$search}%"))
                             ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"));
                      });
                });
            }
            if ($request->filled('collector_id')) {
                $cQuery->where('settled_by', $request->collector_id);
            }
            if ($request->filled('payment_method')) {
                $cQuery->where('payment_channel', $request->payment_method);
            }
            if ($request->filled('start_date')) {
                $cQuery->whereDate('settled_at', '>=', $request->start_date);
            }
            if ($request->filled('end_date')) {
                $cQuery->whereDate('settled_at', '<=', $request->end_date);
            }

            foreach ($cQuery->orderByDesc('id')->get() as $st) {
                $res = $st->reseller;
                $resellerName = $res?->customer?->name ?? $res?->outlet_name ?? $res?->user?->name ?? ('Reseller #' . $st->reseller_id);
                $resellerPhone = $res?->customer?->phone ?? $res?->user?->phone ?? '-';
                $resellerCode = $res?->customer?->customer_code ?? ('RES-' . str_pad((string) $st->reseller_id, 4, '0', STR_PAD_LEFT));
                $refNo = 'VCH-KNS-' . str_pad((string) $st->id, 5, '0', STR_PAD_LEFT);

                $mergedItems->push([
                    'id' => $st->id,
                    'settlement_type' => 'consignment',
                    'row_key' => 'consignment_' . $st->id,
                    'payment_date' => $st->settled_at ? $st->settled_at->toIso8601String() : ($st->created_at ? $st->created_at->toIso8601String() : null),
                    'created_at' => $st->created_at ? $st->created_at->toIso8601String() : null,
                    'verified_at' => $st->verified_at ? $st->verified_at->toIso8601String() : null,
                    'amount' => (float) $st->amount,
                    'payment_method' => $st->payment_channel ?: 'cash',
                    'status' => $st->status ?? 'verified',
                    'notes' => $st->notes,
                    'reseller_id' => $st->reseller_id,
                    'reseller_name' => $resellerName,
                    'reseller_phone' => $resellerPhone,
                    'reseller_code' => $resellerCode,
                    'collector' => $st->settler ? ['id' => $st->settler->id, 'name' => $st->settler->name] : null,
                    'verifier' => $st->verifier ? ['id' => $st->verifier->id, 'name' => $st->verifier->name] : null,
                    'verifier_name' => $st->verifier?->name ?: (($st->status ?? 'verified') === 'verified' ? $st->settler?->name : null),
                    'verified_at_wib' => $st->verified_at
                        ? $st->verified_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d M Y, H:i') . ' WIB'
                        : null,
                    'invoice' => null,
                    'consignment' => [
                        'ref_no' => $refNo,
                        'profile_name' => $st->profile?->name ?: 'Semua Paket Terjual',
                        'voucher_count' => (int) $st->voucher_count,
                        'is_partial' => (bool) $st->is_partial,
                        'remaining_after' => (float) $st->remaining_after,
                    ],
                    'sort_ts' => $st->created_at ? $st->created_at->timestamp : 0,
                ]);
            }
        }

        // 5. Urutkan terbaru di atas & paginasi 15 baris/halaman (kompatibel 100% dengan tabel & pagination Vue)
        $sorted = $mergedItems->sortByDesc(fn ($item) => [$item['sort_ts'] ?? 0, $item['id'] ?? 0])->values();
        $perPage = 15;
        $currentPage = max(1, (int) $request->input('page', 1));
        $pageItems = $sorted->slice(($currentPage - 1) * $perPage, $perPage)->values();

        $payments = (new \Illuminate\Pagination\LengthAwarePaginator(
            $pageItems,
            $sorted->count(),
            $perPage,
            $currentPage,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        ));

        // Daftar penagih untuk opsi filter
        $collectorUserIds = Payment::select('collected_by')->whereNotNull('collected_by')->pluck('collected_by');
        if ($hasConsTable) {
            $collectorUserIds = $collectorUserIds->merge(
                ConsignmentSettlement::select('settled_by')->whereNotNull('settled_by')->pluck('settled_by')
            )->unique()->values();
        }

        $collectors = \App\Models\User::forAssignment()
            ->where('is_active', true)
            ->where(function ($q) use ($collectorUserIds) {
                $q->whereHas('roles', fn ($rq) => $rq->whereIn('name', ['penagih', 'admin', 'super admin', 'biller', 'teknisi', 'teknisi-2']));
                if ($collectorUserIds->isNotEmpty()) {
                    $q->orWhereIn('id', $collectorUserIds->all());
                }
            })
            ->orderBy('name')
            ->get(['id', 'name']);

        $areasQuery = Area::orderBy('name');
        if (!empty($userAccessibleAreaIds)) {
            $areasQuery->whereIn('id', $userAccessibleAreaIds);
        }
        $areas = $areasQuery->get(['id', 'name']);

        return Inertia::render('ResellerBilling/Settlements', [
            'payments' => $payments,
            'activeTab' => $activeTab,
            'stats' => $stats,
            'filters' => $request->only(['search', 'collector_id', 'payment_method', 'start_date', 'end_date', 'tab', 'area_id', 'type']),
            'collectors' => $collectors,
            'areas' => $areas,
        ]);
    }

    /**
     * Validasi / setujui setoran konsinyasi pending dari menu Pelunasan Reseller
     */
    public function approveConsignment(Request $request, ConsignmentSettlement $settlement)
    {
        $this->authorizeSettlementAction('Anda tidak memiliki hak akses untuk menyetujui pelunasan konsinyasi reseller.');

        $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();
        if ((int) ($settlement->company_id ?: 1) !== $activeCompanyId) {
            abort(403, 'Data setoran konsinyasi ini tidak termasuk dalam perusahaan yang sedang aktif.');
        }

        $result = app(ConsignmentSettlementService::class)->approve($settlement, auth()->user());
        if (!$result['success']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('success', $result['message']);
    }

    /**
     * Batalkan setoran konsinyasi (pending maupun verified -> rollback alokasi voucher & Buku Kas)
     */
    public function cancelConsignment(Request $request, ConsignmentSettlement $settlement)
    {
        $this->authorizeSettlementAction('Anda tidak memiliki hak akses untuk membatalkan setoran konsinyasi reseller.');

        $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();
        if ((int) ($settlement->company_id ?: 1) !== $activeCompanyId) {
            abort(403, 'Data setoran konsinyasi ini tidak termasuk dalam perusahaan yang sedang aktif.');
        }

        $result = app(ConsignmentSettlementService::class)->cancel($settlement, auth()->user());
        if (!$result['success']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('success', $result['message']);
    }

    private function authorizeSettlementAction(string $message): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(401);
        }
        $role = strtolower(trim((string) ($user->role ?? '')));
        if ($user->isAdmin()
            || in_array($role, ['admin', 'super admin', 'superadmin', 'finance'], true)
            || $user->can('resellers_balance_approve')
            || $user->can('resellers_billing_collect')
            || $user->can('resellers_edit')
        ) {
            return;
        }
        abort(403, $message);
    }

    /**
     * Perusahaan menyetujui / melunasi pembayaran
     */
    public function approve(Request $request, Payment $payment)
    {
        $this->authorizeSettlementAction('Anda tidak memiliki hak akses untuk menyetujui pelunasan kasbon reseller.');

        $payment->loadMissing(['invoice', 'collector']);
        if (!$payment->invoice || !$payment->invoice->is_reseller_balance) {
            abort(404, 'Pembayaran ini bukan setoran kasbon reseller.');
        }

        DB::beginTransaction();
        try {
            $lockedPayment = Payment::with(['invoice', 'collector'])->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->status !== 'pending') {
                DB::rollBack();
                return back()->with('error', 'Pembayaran ini sudah tidak berstatus pending.');
            }

            $approveData = [
                'status' => 'verified',
            ];
            if (Payment::hasVerifiedColumns()) {
                $approveData['verified_by'] = auth()->id();
                $approveData['verified_at'] = now();
            }
            $lockedPayment->update($approveData);

            $invoice = $lockedPayment->invoice
                ? Invoice::whereKey($lockedPayment->invoice->id)->lockForUpdate()->first()
                : null;

            if ($invoice) {
                $totalPaid = (float) $invoice->payments()->where('status', 'verified')->sum('amount');

                if ($totalPaid >= (float) $invoice->amount) {
                    $invoice->update(['status' => 'paid']);
                    $this->syncLinkedKasbonVouchersOnInvoiceStatus($invoice, 'paid', $lockedPayment->payment_method);
                } elseif ($totalPaid > 0) {
                    $invoice->update(['status' => 'partial']);
                }
            }

            // AUTO INCENTIVE GENERATION (idempoten agar tidak pernah duplikat)
            $collectorId = $lockedPayment->collected_by ?? $lockedPayment->collector?->id;
            $refId = 'payment_' . $lockedPayment->id;
            if ($lockedPayment->collector && $lockedPayment->collector->incentive_rate > 0 && $collectorId
                && !\App\Models\Incentive::where('reference_id', $refId)->exists()) {
                \App\Models\Incentive::create([
                    'user_id' => $collectorId,
                    'amount' => $lockedPayment->collector->incentive_rate,
                    'type' => 'auto',
                    'description' => 'Insentif penagihan Reseller Invoice: ' . ($invoice ? $invoice->invoice_number : ('#' . $lockedPayment->id)),
                    'reference_id' => $refId,
                    'incentive_date' => now(),
                    'status' => 'pending',
                ]);
            }

            \App\Models\AuditLog::createLog(
                'Setujui Pelunasan Kasbon Reseller',
                $lockedPayment,
                'pending',
                'verified',
                "Setoran kasbon reseller #" . ($invoice?->invoice_number ?? $lockedPayment->id) . " sebesar Rp " . number_format($lockedPayment->amount, 0, ',', '.') . " disetujui oleh " . (auth()->user()?->name ?? 'Admin')
            );

            DB::commit();
            return back()->with('success', 'Pelunasan setoran sebesar Rp ' . number_format($lockedPayment->amount, 0, ',', '.') . ' berhasil disetujui. Saldo tagihan telah berkurang.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal memproses pelunasan: ' . $e->getMessage());
        }
    }

    /**
     * Admin membatalkan setoran reseller
     */
    public function cancel(Request $request, Payment $payment)
    {
        $this->authorizeSettlementAction('Anda tidak memiliki hak akses untuk membatalkan setoran kasbon reseller.');

        $payment->loadMissing('invoice');
        if (!$payment->invoice || !$payment->invoice->is_reseller_balance) {
            abort(404, 'Pembayaran ini bukan setoran kasbon reseller.');
        }

        DB::beginTransaction();
        try {
            $lockedPayment = Payment::with('invoice')->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $invoice = $lockedPayment->invoice
                ? Invoice::whereKey($lockedPayment->invoice->id)->lockForUpdate()->first()
                : null;
            $amount = $lockedPayment->amount;

            \App\Models\Incentive::where('reference_id', 'payment_' . $lockedPayment->id)
                ->where('status', 'pending')
                ->delete();

            $isVerified = ($lockedPayment->status === 'verified');
            $lockedPayment->delete();

            if ($isVerified && $invoice) {
                $totalPaid = (float) $invoice->payments()->where('status', 'verified')->sum('amount');
                if ($totalPaid >= (float) $invoice->amount) {
                    $invoice->update(['status' => 'paid']);
                    $this->syncLinkedKasbonVouchersOnInvoiceStatus($invoice, 'paid', $lockedPayment->payment_method);
                } elseif ($totalPaid > 0) {
                    $invoice->update(['status' => 'partial']);
                    $this->syncLinkedKasbonVouchersOnInvoiceStatus($invoice, 'unpaid', null);
                } else {
                    $invoice->update(['status' => 'unpaid']);
                    $this->syncLinkedKasbonVouchersOnInvoiceStatus($invoice, 'unpaid', null);
                }
            }

            \App\Models\AuditLog::createLog(
                'Batalkan Setoran Kasbon Reseller',
                $invoice ?? $lockedPayment,
                $isVerified ? 'verified' : 'pending',
                'cancelled',
                "Setoran kasbon reseller sebesar Rp " . number_format($amount, 0, ',', '.') . " dibatalkan oleh " . (auth()->user()?->name ?? 'Admin')
            );

            DB::commit();
            return back()->with('success', 'Setoran penagih reseller sebesar Rp ' . number_format($amount, 0, ',', '.') . ' berhasil dibatalkan.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal membatalkan setoran: ' . $e->getMessage());
        }
    }

    /**
     * Sinkronkan status kasbon voucher yang tertaut pada Invoice Kasbon Reseller saat dilunasi/dibatalkan dari Penagihan Reseller.
     */
    private function syncLinkedKasbonVouchersOnInvoiceStatus(Invoice $invoice, string $status, ?string $paymentMethod): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasColumn('vouchers', 'kasbon_invoice_id')) {
            return;
        }
        $channel = strtolower((string) $paymentMethod) === 'transfer' ? 'transfer' : 'cash';
        if ($status === 'paid') {
            \App\Models\Voucher::withoutGlobalScopes()
                ->where('kasbon_invoice_id', $invoice->id)
                ->where('payment_method', 'kasbon')
                ->whereNull('kasbon_paid_at')
                ->update([
                    'payment_method' => $channel,
                    'kasbon_paid_at' => now(),
                ]);
        } elseif ($status === 'unpaid') {
            \App\Models\Voucher::withoutGlobalScopes()
                ->where('kasbon_invoice_id', $invoice->id)
                ->whereNotNull('kasbon_paid_at')
                ->update([
                    'payment_method' => 'kasbon',
                    'kasbon_paid_at' => null,
                ]);
        }
    }

    /**
     * Hapus Tagihan Kasbon Reseller (khusus Admin / Keuangan)
     */
    public function destroy(Request $request, Invoice $invoice)
    {
        $this->authorizeResellerInvoice($invoice, true);

        DB::beginTransaction();
        try {
            $lockedInvoice = Invoice::with('payments')->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $linkedVoucherCount = $lockedInvoice->kasbonVouchers()->count();
            if ($linkedVoucherCount > 0) {
                DB::rollBack();
                return back()->with(
                    'error',
                    "Tagihan kasbon ini masih terhubung dengan {$linkedVoucherCount} voucher aktif di Data Voucher. Hapus voucher terkait dari menu Data Voucher terlebih dahulu jika ingin membatalkan tagihan ini."
                );
            }
            $adjustBalance = filter_var($request->input('adjust_balance', false), FILTER_VALIDATE_BOOLEAN);

            // 1. Validasi saldo reseller TERLEBIH DAHULU sebelum menghapus pembayaran apa pun
            $reseller = null;
            if ($adjustBalance && ($lockedInvoice->reseller_id || $lockedInvoice->customer_id)) {
                $reseller = $lockedInvoice->reseller_id
                    ? \App\Models\Reseller::whereKey($lockedInvoice->reseller_id)->lockForUpdate()->first()
                    : \App\Models\Reseller::where('customer_id', $lockedInvoice->customer_id)->lockForUpdate()->first();

                if ($reseller && (float) $reseller->balance < (float) $lockedInvoice->amount) {
                    DB::rollBack();
                    return back()->with(
                        'error',
                        'Tidak dapat menarik saldo: Saldo reseller saat ini (Rp ' . number_format($reseller->balance, 0, ',', '.') . ') lebih kecil dari nominal kasbon (Rp ' . number_format($lockedInvoice->amount, 0, ',', '.') . '). Kurang Rp ' . number_format($lockedInvoice->amount - $reseller->balance, 0, ',', '.') . '.'
                    );
                }
            }

            // 2. Jika ada pembayaran atau cicilan terkait, hapus record dan insentifnya
            if ($lockedInvoice->payments->isNotEmpty()) {
                foreach ($lockedInvoice->payments as $payment) {
                    \App\Models\Incentive::where('reference_id', 'payment_' . $payment->id)->delete();
                }
                $lockedInvoice->payments()->delete();
            }

            // 3. Jika dipilih tarik saldo reseller
            if ($adjustBalance && $reseller) {
                $reseller->balance -= $lockedInvoice->amount;
                $reseller->save();

                if (preg_match('/\b(?:REQ|TOPUP)-(\d+)\b/', $lockedInvoice->notes ?? '', $matches)) {
                    $reqId = (int) $matches[1];
                    \App\Models\ResellerTransaction::where('reseller_id', $reseller->id)
                        ->where(function ($q) use ($reqId) {
                            $q->where('reference_id', 'TOPUP-' . $reqId)
                              ->orWhere('reference_id', 'REQ-' . $reqId);
                        })->delete();

                    \App\Models\ResellerBalanceRequest::where('id', $reqId)->update([
                        'status' => 'rejected',
                        'notes' => trim(($lockedInvoice->notes ?? '') . ' [Tagihan Kasbon Dihapus]'),
                    ]);
                }
            }

            $invoiceNumber = $lockedInvoice->invoice_number;
            $invoiceAmount = $lockedInvoice->amount;
            $lockedInvoice->delete();

            \App\Models\AuditLog::createLog(
                'Hapus Tagihan Kasbon Reseller',
                'Invoice',
                ['invoice_number' => $invoiceNumber, 'amount' => $invoiceAmount, 'adjust_balance' => $adjustBalance],
                null,
                "Tagihan kasbon #{$invoiceNumber} (Rp " . number_format($invoiceAmount, 0, ',', '.') . ") dihapus oleh " . (auth()->user()?->name ?? 'Admin') . ($adjustBalance ? ' [Saldo Reseller Ditarik]' : '')
            );

            DB::commit();
            return back()->with('success', "Tagihan kasbon #{$invoiceNumber} berhasil dihapus" . ($adjustBalance ? ' dan saldo reseller telah disesuaikan.' : '.'));
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal menghapus tagihan kasbon: ' . $e->getMessage());
        }
    }
}
