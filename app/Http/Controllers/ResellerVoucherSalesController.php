<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\AuditLog;
use App\Models\ConsignmentSettlement;
use App\Models\Radius\RadAcct;
use App\Models\Reseller;
use App\Models\Role;
use App\Models\Voucher;
use App\Models\VoucherProfile;
use App\Services\ConsignmentSettlementService;
use App\Services\RadiusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class ResellerVoucherSalesController extends Controller
{
    /**
     * Halaman Monitoring Penjualan Voucher per Reseller.
     * Menampilkan rekap keping (generate, terjual, stok, online, expired),
     * nilai modal ISP vs omzet jual vs laba reseller, serta breakdown per profil paket.
     */
    public function index(Request $request): Response
    {
        if (!app()->runningUnitTests()) {
            try {
                VoucherController::checkAndExpireVouchers(false);
            } catch (\Throwable $e) {
            }
        }

        $period = (string) $request->input('period', 'this_month');
        $dateBasis = in_array($request->input('date_basis'), ['created', 'used'], true)
            ? (string) $request->input('date_basis')
            : 'created';

        [$startDate, $endDate] = $this->resolveDateRange($request, $period);

        $areaId = $request->filled('area_id') ? (int) $request->input('area_id') : null;
        $profileId = $request->filled('profile_id') ? (int) $request->input('profile_id') : null;
        $resellerId = $request->filled('reseller_id') ? (int) $request->input('reseller_id') : null;
        $activity = in_array($request->input('activity'), ['all', 'has_sales', 'no_sales'], true)
            ? (string) $request->input('activity')
            : 'all';
        $sort = (string) $request->input('sort', 'omzet_desc');
        $search = trim((string) $request->input('search', ''));

        // Ambil daftar sesi hotspot yang sedang online di FreeRADIUS
        $onlineUsernamesMap = [];
        try {
            $onlineRows = RadAcct::online()
                ->fresh()
                ->where(function ($q) {
                    $q->whereNull('framedprotocol')
                      ->orWhere('framedprotocol', '!=', 'PPP');
                })
                ->pluck('username');
            foreach ($onlineRows as $u) {
                $key = mb_strtolower(trim((string) $u));
                if ($key !== '') {
                    $onlineUsernamesMap[$key] = true;
                }
            }
        } catch (\Throwable $e) {
            $onlineUsernamesMap = [];
        }

        // 1. Ambil seluruh reseller (mendukung reseller pelanggan & mitra mandiri)
        $resellersQuery = Reseller::with(['customer.areaModel', 'user.area']);
        if ($areaId) {
            $resellersQuery->where(function ($q) use ($areaId) {
                $q->whereHas('customer', fn ($c) => $c->where('area_id', $areaId))
                  ->orWhereHas('user', fn ($u) => $u->where('area_id', $areaId));
            });
        }
        if ($resellerId) {
            $resellersQuery->where('id', $resellerId);
        }
        $allResellers = $resellersQuery->orderBy('id', 'desc')->get();
        $resellerIds = $allResellers->pluck('id')->all();

        // 2. Query agregasi voucher berbayar milik reseller sesuai filter periode & profil
        $voucherBase = $this->buildPaidResellerVoucherQuery($resellerIds, $startDate, $endDate, $dateBasis, $profileId);

        // Agregasi per reseller + per profil dalam 1 query SQL yang sangat ringan
        $groupedStats = (clone $voucherBase)
            ->selectRaw("
                vouchers.reseller_id,
                vouchers.voucher_profile_id,
                voucher_profiles.name AS profile_name,
                voucher_profiles.duration AS profile_duration,
                COUNT(vouchers.id) AS qty_generated,
                SUM(CASE WHEN vouchers.status = 'used' OR vouchers.used_at IS NOT NULL THEN 1 ELSE 0 END) AS qty_sold,
                SUM(CASE WHEN vouchers.status = 'available' AND vouchers.used_at IS NULL THEN 1 ELSE 0 END) AS qty_available,
                SUM(CASE WHEN vouchers.status = 'expired' THEN 1 ELSE 0 END) AS qty_expired,
                SUM(CASE WHEN vouchers.status = 'expired' AND vouchers.used_at IS NULL THEN 1 ELSE 0 END) AS qty_expired_unused,
                SUM(COALESCE(vouchers.sell_price, voucher_profiles.price, 0)) AS omzet_generated,
                SUM(CASE WHEN (COALESCE(vouchers.sell_price, voucher_profiles.price, 0) - COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0)) > 0
                    THEN (COALESCE(vouchers.sell_price, voucher_profiles.price, 0) - COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0)) ELSE 0 END) AS modal_generated,
                SUM(CASE WHEN vouchers.status = 'used' OR vouchers.used_at IS NOT NULL
                    THEN COALESCE(vouchers.sell_price, voucher_profiles.price, 0) ELSE 0 END) AS omzet_sold,
                SUM(CASE WHEN (vouchers.status = 'used' OR vouchers.used_at IS NOT NULL) AND (COALESCE(vouchers.sell_price, voucher_profiles.price, 0) - COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0)) > 0
                    THEN (COALESCE(vouchers.sell_price, voucher_profiles.price, 0) - COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0)) ELSE 0 END) AS modal_sold,
                SUM(CASE WHEN vouchers.status = 'used' OR vouchers.used_at IS NOT NULL
                    THEN COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0) ELSE 0 END) AS profit_sold,
                SUM(CASE WHEN vouchers.status = 'available' AND vouchers.used_at IS NULL
                    THEN COALESCE(vouchers.sell_price, voucher_profiles.price, 0) ELSE 0 END) AS stock_value,
                SUM(CASE WHEN vouchers.payment_method = 'consignment' THEN 1 ELSE 0 END) AS consignment_qty_generated,
                SUM(CASE WHEN vouchers.payment_method = 'consignment' AND (vouchers.status = 'used' OR vouchers.used_at IS NOT NULL) THEN 1 ELSE 0 END) AS consignment_qty_sold,
                SUM(CASE WHEN vouchers.payment_method = 'consignment' AND (vouchers.status = 'used' OR vouchers.used_at IS NOT NULL) AND vouchers.consignment_settled_at IS NULL THEN 1 ELSE 0 END) AS consignment_qty_unsettled,
                SUM(CASE WHEN vouchers.payment_method = 'consignment' AND (vouchers.status = 'used' OR vouchers.used_at IS NOT NULL) AND vouchers.consignment_settled_at IS NULL
                    THEN CASE WHEN (COALESCE(vouchers.sell_price, voucher_profiles.price, 0) - COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0) - COALESCE(vouchers.consignment_paid_amount, 0)) > 0
                        THEN (COALESCE(vouchers.sell_price, voucher_profiles.price, 0) - COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0) - COALESCE(vouchers.consignment_paid_amount, 0))
                        ELSE 0 END
                    ELSE 0 END) AS consignment_unsettled_amount,
                SUM(CASE WHEN vouchers.payment_method = 'consignment' AND (vouchers.status = 'used' OR vouchers.used_at IS NOT NULL)
                    THEN CASE WHEN vouchers.consignment_settled_at IS NOT NULL
                        THEN CASE WHEN (COALESCE(vouchers.sell_price, voucher_profiles.price, 0) - COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0)) > 0
                            THEN (COALESCE(vouchers.sell_price, voucher_profiles.price, 0) - COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0))
                            ELSE 0 END
                        ELSE COALESCE(vouchers.consignment_paid_amount, 0) END
                    ELSE 0 END) AS consignment_settled_amount,
                MAX(COALESCE(vouchers.used_at, vouchers.created_at)) AS last_activity_at
            ")
            ->groupBy('vouchers.reseller_id', 'vouchers.voucher_profile_id', 'voucher_profiles.name', 'voucher_profiles.duration')
            ->get();

        // Hitung voucher online per reseller (hanya untuk voucher berstatus used yang sesuai filter)
        $onlineCountByReseller = [];
        if (!empty($onlineUsernamesMap) && !empty($resellerIds)) {
            $usedVouchers = (clone $voucherBase)
                ->where('vouchers.status', 'used')
                ->get(['vouchers.reseller_id', 'vouchers.username', 'vouchers.code']);
            foreach ($usedVouchers as $uv) {
                $uKey = mb_strtolower(trim((string) ($uv->username ?? '')));
                $cKey = mb_strtolower(trim((string) ($uv->code ?? '')));
                if (($uKey !== '' && isset($onlineUsernamesMap[$uKey])) || ($cKey !== '' && isset($onlineUsernamesMap[$cKey]))) {
                    $rid = (int) $uv->reseller_id;
                    $onlineCountByReseller[$rid] = ($onlineCountByReseller[$rid] ?? 0) + 1;
                }
            }
        }

        // Hitung total kewajiban setor konsinyasi (semua waktu) per reseller & per profil agar Terima Setoran selalu akurat
        $allUnsettledConsignmentByReseller = [];
        if (!empty($resellerIds)) {
            $unsettledConsignmentRows = Voucher::query()
                ->join('voucher_profiles', 'vouchers.voucher_profile_id', '=', 'voucher_profiles.id')
                ->whereIn('vouchers.reseller_id', $resellerIds)
                ->where('vouchers.payment_method', 'consignment')
                ->where(function ($q) {
                    $q->where('vouchers.status', 'used')
                      ->orWhereNotNull('vouchers.used_at');
                })
                ->whereNull('vouchers.consignment_settled_at')
                ->where('vouchers.is_free', false)
                ->where('voucher_profiles.is_customer_free', false)
                ->where('voucher_profiles.price', '>', 0)
                ->selectRaw("
                    vouchers.reseller_id,
                    vouchers.voucher_profile_id,
                    voucher_profiles.name AS profile_name,
                    voucher_profiles.duration AS profile_duration,
                    COUNT(vouchers.id) AS qty_unsettled,
                    SUM(CASE WHEN (COALESCE(vouchers.sell_price, voucher_profiles.price, 0) - COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0) - COALESCE(vouchers.consignment_paid_amount, 0)) > 0
                        THEN (COALESCE(vouchers.sell_price, voucher_profiles.price, 0) - COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0) - COALESCE(vouchers.consignment_paid_amount, 0)) ELSE 0 END) AS unsettled_amount,
                    SUM(COALESCE(vouchers.consignment_paid_amount, 0)) AS paid_amount
                ")
                ->groupBy('vouchers.reseller_id', 'vouchers.voucher_profile_id', 'voucher_profiles.name', 'voucher_profiles.duration')
                ->get();

            foreach ($unsettledConsignmentRows as $uc) {
                $rid = (int) $uc->reseller_id;
                if (!isset($allUnsettledConsignmentByReseller[$rid])) {
                    $allUnsettledConsignmentByReseller[$rid] = [
                        'qty' => 0,
                        'amount' => 0.0,
                        'breakdown' => [],
                    ];
                }
                $qty = (int) $uc->qty_unsettled;
                $amt = (float) $uc->unsettled_amount;
                $paidAmt = (float) $uc->paid_amount;
                $allUnsettledConsignmentByReseller[$rid]['qty'] += $qty;
                $allUnsettledConsignmentByReseller[$rid]['amount'] += $amt;
                $allUnsettledConsignmentByReseller[$rid]['breakdown'][] = [
                    'profile_id' => (int) $uc->voucher_profile_id,
                    'profile_name' => $uc->profile_name ?: ('Profil #' . $uc->voucher_profile_id),
                    'profile_duration' => $uc->profile_duration ?: '-',
                    'qty' => $qty,
                    'paid_amount' => $paidAmt,
                    'amount' => $amt,
                ];
            }
        }

        $recentConsignmentSettlementsByReseller = (!empty($resellerIds) && Schema::hasTable('consignment_settlements'))
            ? ConsignmentSettlement::with(['settler:id,name', 'profile:id,name'])
                ->whereIn('reseller_id', $resellerIds)
                ->orderByDesc('settled_at')
                ->orderByDesc('id')
                ->get()
                ->groupBy('reseller_id')
            : collect();

        // Susun peta statistik per reseller & rekap global per profil paket
        $statsByReseller = [];
        $profileSummaryMap = [];

        foreach ($groupedStats as $row) {
            $rid = (int) $row->reseller_id;
            $pid = (int) $row->voucher_profile_id;

            if (!isset($statsByReseller[$rid])) {
                $statsByReseller[$rid] = [
                    'qty_generated' => 0,
                    'qty_sold' => 0,
                    'qty_available' => 0,
                    'qty_expired' => 0,
                    'qty_expired_unused' => 0,
                    'omzet_generated' => 0.0,
                    'modal_generated' => 0.0,
                    'omzet_sold' => 0.0,
                    'modal_sold' => 0.0,
                    'profit_sold' => 0.0,
                    'stock_value' => 0.0,
                    'consignment_qty_generated' => 0,
                    'consignment_qty_sold' => 0,
                    'consignment_qty_unsettled' => 0,
                    'consignment_unsettled_amount' => 0.0,
                    'consignment_settled_amount' => 0.0,
                    'last_activity_at' => null,
                    'profile_breakdown' => [],
                ];
            }

            $qtyGen = (int) $row->qty_generated;
            $qtySold = (int) $row->qty_sold;
            $qtyAvail = (int) $row->qty_available;
            $qtyExpTotal = (int) ($row->qty_expired ?? 0);
            $qtyExp = (int) $row->qty_expired_unused;
            $omzetGen = (float) $row->omzet_generated;
            $modalGen = (float) $row->modal_generated;
            $omzetSold = (float) $row->omzet_sold;
            $modalSold = (float) $row->modal_sold;
            $profitSold = (float) $row->profit_sold;
            $stockVal = (float) $row->stock_value;
            $consQtyGen = (int) $row->consignment_qty_generated;
            $consQtySold = (int) $row->consignment_qty_sold;
            $consQtyUnsettled = (int) $row->consignment_qty_unsettled;
            $consUnsettledAmt = (float) $row->consignment_unsettled_amount;
            $consSettledAmt = (float) $row->consignment_settled_amount;

            $statsByReseller[$rid]['qty_generated'] += $qtyGen;
            $statsByReseller[$rid]['qty_sold'] += $qtySold;
            $statsByReseller[$rid]['qty_available'] += $qtyAvail;
            $statsByReseller[$rid]['qty_expired'] += $qtyExpTotal;
            $statsByReseller[$rid]['qty_expired_unused'] += $qtyExp;
            $statsByReseller[$rid]['omzet_generated'] += $omzetGen;
            $statsByReseller[$rid]['modal_generated'] += $modalGen;
            $statsByReseller[$rid]['omzet_sold'] += $omzetSold;
            $statsByReseller[$rid]['modal_sold'] += $modalSold;
            $statsByReseller[$rid]['profit_sold'] += $profitSold;
            $statsByReseller[$rid]['stock_value'] += $stockVal;
            $statsByReseller[$rid]['consignment_qty_generated'] += $consQtyGen;
            $statsByReseller[$rid]['consignment_qty_sold'] += $consQtySold;
            $statsByReseller[$rid]['consignment_qty_unsettled'] += $consQtyUnsettled;
            $statsByReseller[$rid]['consignment_unsettled_amount'] += $consUnsettledAmt;
            $statsByReseller[$rid]['consignment_settled_amount'] += $consSettledAmt;

            if (!empty($row->last_activity_at)) {
                if (empty($statsByReseller[$rid]['last_activity_at']) || $row->last_activity_at > $statsByReseller[$rid]['last_activity_at']) {
                    $statsByReseller[$rid]['last_activity_at'] = (string) $row->last_activity_at;
                }
            }

            $statsByReseller[$rid]['profile_breakdown'][] = [
                'profile_id' => $pid,
                'profile_name' => $row->profile_name ?: ('Profil #' . $pid),
                'profile_duration' => $row->profile_duration ?: '-',
                'qty_generated' => $qtyGen,
                'qty_sold' => $qtySold,
                'qty_available' => $qtyAvail,
                'qty_expired' => $qtyExpTotal,
                'qty_expired_unused' => $qtyExp,
                'modal_generated' => $modalGen,
                'omzet_sold' => $omzetSold,
                'modal_sold' => $modalSold,
                'profit_sold' => $profitSold,
                'consignment_qty_generated' => $consQtyGen,
                'consignment_qty_sold' => $consQtySold,
                'consignment_qty_unsettled' => $consQtyUnsettled,
                'consignment_unsettled_amount' => $consUnsettledAmt,
                'consignment_settled_amount' => $consSettledAmt,
            ];

            if (!isset($profileSummaryMap[$pid])) {
                $profileSummaryMap[$pid] = [
                    'profile_id' => $pid,
                    'profile_name' => $row->profile_name ?: ('Profil #' . $pid),
                    'profile_duration' => $row->profile_duration ?: '-',
                    'qty_generated' => 0,
                    'qty_sold' => 0,
                    'qty_available' => 0,
                    'modal_generated' => 0.0,
                    'modal_sold' => 0.0,
                    'omzet_sold' => 0.0,
                    'profit_sold' => 0.0,
                ];
            }
            $profileSummaryMap[$pid]['qty_generated'] += $qtyGen;
            $profileSummaryMap[$pid]['qty_sold'] += $qtySold;
            $profileSummaryMap[$pid]['qty_available'] += $qtyAvail;
            $profileSummaryMap[$pid]['modal_generated'] += $modalGen;
            $profileSummaryMap[$pid]['modal_sold'] += $modalSold;
            $profileSummaryMap[$pid]['omzet_sold'] += $omzetSold;
            $profileSummaryMap[$pid]['profit_sold'] += $profitSold;
        }

        // 3. Gabungkan profil reseller + statistik penjualannya
        $rows = $allResellers->map(function (Reseller $reseller) use ($statsByReseller, $onlineCountByReseller, $allUnsettledConsignmentByReseller, $recentConsignmentSettlementsByReseller) {
            $s = $statsByReseller[$reseller->id] ?? [
                'qty_generated' => 0,
                'qty_sold' => 0,
                'qty_available' => 0,
                'qty_expired' => 0,
                'qty_expired_unused' => 0,
                'omzet_generated' => 0.0,
                'modal_generated' => 0.0,
                'omzet_sold' => 0.0,
                'modal_sold' => 0.0,
                'profit_sold' => 0.0,
                'stock_value' => 0.0,
                'consignment_qty_generated' => 0,
                'consignment_qty_sold' => 0,
                'consignment_qty_unsettled' => 0,
                'consignment_unsettled_amount' => 0.0,
                'consignment_settled_amount' => 0.0,
                'last_activity_at' => null,
                'profile_breakdown' => [],
            ];
            $allUnsettled = $allUnsettledConsignmentByReseller[$reseller->id] ?? [
                'qty' => 0,
                'amount' => 0.0,
                'breakdown' => [],
            ];

            usort($s['profile_breakdown'], fn ($a, $b) => $b['qty_sold'] <=> $a['qty_sold'] ?: $b['qty_generated'] <=> $a['qty_generated']);

            $name = $reseller->customer?->name
                ?? $reseller->outlet_name
                ?? $reseller->user?->name
                ?? ('Reseller #' . $reseller->id);
            $outletName = $reseller->outlet_name ?: $name;
            $code = $reseller->customer?->customer_code ?? $reseller->user?->email ?? ('RSL-' . $reseller->id);
            $phone = $reseller->customer?->phone ?? $reseller->user?->phone ?? '-';
            $areaName = $reseller->customer?->areaModel?->name ?? $reseller->user?->area?->name ?? '-';
            $tier = ($reseller->is_master || strtolower((string) $reseller->tier) === 'master') ? 'Master Biller' : 'Regular';
            $sellThrough = $s['qty_generated'] > 0
                ? round(($s['qty_sold'] / $s['qty_generated']) * 100, 1)
                : 0.0;

            return [
                'id' => $reseller->id,
                'name' => $name,
                'outlet_name' => $outletName,
                'code' => $code,
                'phone' => $phone,
                'area_name' => $areaName,
                'tier' => $tier,
                'is_active' => (bool) $reseller->is_active,
                'balance' => (float) $reseller->balance,
                'qty_generated' => $s['qty_generated'],
                'qty_sold' => $s['qty_sold'],
                'qty_available' => $s['qty_available'],
                'qty_expired' => $s['qty_expired'],
                'qty_expired_unused' => $s['qty_expired_unused'],
                'qty_online' => (int) ($onlineCountByReseller[$reseller->id] ?? 0),
                'omzet_generated' => $s['omzet_generated'],
                'modal_generated' => $s['modal_generated'],
                'omzet_sold' => $s['omzet_sold'],
                'modal_sold' => $s['modal_sold'],
                'profit_sold' => $s['profit_sold'],
                'stock_value' => $s['stock_value'],
                'consignment_qty_generated' => $s['consignment_qty_generated'],
                'consignment_qty_sold' => $s['consignment_qty_sold'],
                'consignment_qty_unsettled' => $s['consignment_qty_unsettled'],
                'consignment_unsettled_amount' => $s['consignment_unsettled_amount'],
                'consignment_settled_amount' => $s['consignment_settled_amount'],
                'consignment_all_unsettled_qty' => (int) $allUnsettled['qty'],
                'consignment_all_unsettled_amount' => (float) $allUnsettled['amount'],
                'consignment_pending_amount' => (float) round($recentConsignmentSettlementsByReseller->get($reseller->id, collect())->filter(fn (ConsignmentSettlement $st) => ($st->status ?? 'verified') === 'pending')->sum('amount'), 2),
                'consignment_pending_count' => $recentConsignmentSettlementsByReseller->get($reseller->id, collect())->filter(fn (ConsignmentSettlement $st) => ($st->status ?? 'verified') === 'pending')->count(),
                'consignment_effective_remaining' => max(0.0, round((float) $allUnsettled['amount'] - (float) $recentConsignmentSettlementsByReseller->get($reseller->id, collect())->filter(fn (ConsignmentSettlement $st) => ($st->status ?? 'verified') === 'pending')->sum('amount'), 2)),
                'consignment_is_partial' => $s['consignment_settled_amount'] > 0.009 && (float) $allUnsettled['amount'] > 0.009,
                'consignment_unsettled_breakdown' => $allUnsettled['breakdown'],
                'consignment_recent_settlements' => $recentConsignmentSettlementsByReseller->get($reseller->id, collect())->take(6)->map(fn (ConsignmentSettlement $st) => [
                    'id' => $st->id,
                    'amount' => (float) $st->amount,
                    'payment_channel' => $st->payment_channel,
                    'status' => $st->status ?? 'verified',
                    'is_partial' => (bool) $st->is_partial,
                    'remaining_after' => (float) $st->remaining_after,
                    'profile_name' => $st->profile?->name,
                    'settler_name' => $st->settler?->name ?: 'Admin',
                    'settled_at' => $st->settled_at ? $st->settled_at->toIso8601String() : null,
                    'notes' => $st->notes,
                ])->values()->all(),
                'sell_through_rate' => $sellThrough,
                'last_activity_at' => $s['last_activity_at'],
                'profile_breakdown' => $s['profile_breakdown'],
            ];
        });

        // 4. Filter pencarian & aktivitas
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $rows = $rows->filter(function ($r) use ($needle) {
                return str_contains(mb_strtolower($r['name']), $needle)
                    || str_contains(mb_strtolower($r['outlet_name']), $needle)
                    || str_contains(mb_strtolower($r['code']), $needle)
                    || str_contains(mb_strtolower($r['phone']), $needle)
                    || str_contains(mb_strtolower($r['area_name']), $needle);
            });
        }

        if ($activity === 'has_sales') {
            $rows = $rows->filter(fn ($r) => $r['qty_generated'] > 0 || $r['qty_sold'] > 0);
        } elseif ($activity === 'no_sales') {
            $rows = $rows->filter(fn ($r) => $r['qty_generated'] === 0 && $r['qty_sold'] === 0);
        }

        // 5. Urutkan
        $rows = match ($sort) {
            'qty_sold_desc' => $rows->sortByDesc('qty_sold'),
            'qty_generated_desc' => $rows->sortByDesc('qty_generated'),
            'modal_desc' => $rows->sortByDesc('modal_generated'),
            'setor_desc' => $rows->sortByDesc('modal_sold'),
            'consignment_unsettled_desc' => $rows->sortByDesc('consignment_all_unsettled_amount'),
            'profit_desc' => $rows->sortByDesc('profit_sold'),
            'stock_desc' => $rows->sortByDesc('qty_available'),
            'name_asc' => $rows->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE),
            default => $rows->sortBy([
                ['omzet_sold', 'desc'],
                ['modal_generated', 'desc'],
                ['qty_generated', 'desc'],
                ['name', 'asc'],
            ]),
        };
        $rows = $rows->values();

        // 6. Hitung KPI Summary berdasarkan hasil terfilter
        $totalQtyGen = (int) $rows->sum('qty_generated');
        $totalQtySold = (int) $rows->sum('qty_sold');
        $totalQtyAvail = (int) $rows->sum('qty_available');
        $totalQtyOnline = (int) $rows->sum('qty_online');
        $totalQtyExpTotal = (int) $rows->sum('qty_expired');
        $totalQtyExp = (int) $rows->sum('qty_expired_unused');

        $summary = [
            'total_resellers' => $rows->count(),
            'active_selling_resellers' => $rows->filter(fn ($r) => $r['qty_generated'] > 0 || $r['qty_sold'] > 0)->count(),
            'qty_generated' => $totalQtyGen,
            'qty_sold' => $totalQtySold,
            'qty_available' => $totalQtyAvail,
            'qty_online' => $totalQtyOnline,
            'qty_expired' => $totalQtyExpTotal,
            'qty_expired_unused' => $totalQtyExp,
            'modal_generated' => (float) $rows->sum('modal_generated'),
            'omzet_generated' => (float) $rows->sum('omzet_generated'),
            'omzet_sold' => (float) $rows->sum('omzet_sold'),
            'modal_sold' => (float) $rows->sum('modal_sold'),
            'profit_sold' => (float) $rows->sum('profit_sold'),
            'stock_value' => (float) $rows->sum('stock_value'),
            'consignment_qty_unsettled' => (int) $rows->sum('consignment_qty_unsettled'),
            'consignment_unsettled_amount' => (float) $rows->sum('consignment_unsettled_amount'),
            'consignment_settled_amount' => (float) $rows->sum('consignment_settled_amount'),
            'consignment_all_unsettled_qty' => (int) $rows->sum('consignment_all_unsettled_qty'),
            'consignment_all_unsettled_amount' => (float) $rows->sum('consignment_all_unsettled_amount'),
            'sell_through_rate' => $totalQtyGen > 0 ? round(($totalQtySold / $totalQtyGen) * 100, 1) : 0.0,
        ];

        $profileSummaries = collect(array_values($profileSummaryMap))
            ->sortByDesc('omzet_sold')
            ->values();

        // Daftar reseller untuk dropdown filter
        $resellerOptions = Reseller::with(['customer:id,name,customer_code', 'user:id,name'])
            ->orderBy('id', 'desc')
            ->get()
            ->map(fn (Reseller $r) => [
                'id' => $r->id,
                'name' => $r->customer?->name ?? $r->outlet_name ?? $r->user?->name ?? ('Reseller #' . $r->id),
                'outlet_name' => $r->outlet_name,
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $profiles = VoucherProfile::where('is_customer_free', false)
            ->where('price', '>', 0)
            ->where('duration', '!=', 'Mengikuti Pelanggan')
            ->orderBy('price')
            ->get(['id', 'name', 'price', 'fee_reseller', 'duration']);

        $user = $request->user();
        $canExport = $user && ($user->isAdmin() || $user->can('reseller_voucher_sales_export'));
        $canSettleConsignment = $this->canUserSettleConsignment($user);
        $canDirectPayConsignment = $this->canUserDirectPayConsignment($user);

        return Inertia::render('ResellerReports/VoucherSales', [
            'summary' => $summary,
            'resellerSales' => $rows,
            'profileSummaries' => $profileSummaries,
            'areas' => Area::orderBy('name')->get(['id', 'name']),
            'profiles' => $profiles,
            'resellerOptions' => $resellerOptions,
            'canExport' => $canExport,
            'canSettleConsignment' => $canSettleConsignment,
            'canDirectPayConsignment' => $canDirectPayConsignment,
            'filters' => [
                'period' => $period,
                'date_basis' => $dateBasis,
                'start_date' => $startDate ?? '',
                'end_date' => $endDate ?? '',
                'area_id' => $areaId ? (string) $areaId : '',
                'profile_id' => $profileId ? (string) $profileId : '',
                'reseller_id' => $resellerId ? (string) $resellerId : '',
                'activity' => $activity,
                'sort' => $sort,
                'search' => $search,
            ],
        ]);
    }

    /**
     * Drill-down daftar voucher milik 1 reseller tertentu (untuk modal detail di halaman Monitoring).
     */
    public function detail(Request $request, Reseller $reseller): JsonResponse
    {
        $activeCompanyId = Role::resolveActiveCompanyId();
        $reseller->load(['customer:id,company_id,area_id,name,customer_code,phone', 'customer.areaModel:id,name', 'user:id,company_id,area_id,name,phone', 'user.area:id,name']);
        $resellerCompanyId = (int) ($reseller->company_id ?: ($reseller->customer?->company_id ?: ($reseller->user?->company_id ?: 1)));
        if ($resellerCompanyId !== $activeCompanyId) {
            abort(403, 'Data reseller ini tidak termasuk dalam perusahaan yang sedang aktif.');
        }

        if (!app()->runningUnitTests()) {
            try {
                VoucherController::checkAndExpireVouchers(false);
            } catch (\Throwable $e) {
            }
        }

        $period = (string) $request->input('period', 'this_month');
        $dateBasis = in_array($request->input('date_basis'), ['created', 'used'], true)
            ? (string) $request->input('date_basis')
            : 'created';
        [$startDate, $endDate] = $this->resolveDateRange($request, $period);
        $profileId = $request->filled('profile_id') ? (int) $request->input('profile_id') : null;
        $statusFilter = (string) $request->input('status', 'all');
        $search = trim((string) $request->input('search', ''));

        $baseQuery = $this->buildPaidResellerVoucherQuery([$reseller->id], $startDate, $endDate, $dateBasis, $profileId);

        if ($search !== '') {
            $baseQuery->where(function ($sq) use ($search) {
                $sq->where('vouchers.code', 'like', "%{$search}%")
                   ->orWhere('vouchers.username', 'like', "%{$search}%")
                   ->orWhere('vouchers.buyer_name', 'like', "%{$search}%")
                   ->orWhere('voucher_profiles.name', 'like', "%{$search}%");
            });
        }

        // Hitung jumlah per status agar badge di tab modal detail akurat 100%:
        // - Terjual / Terpakai: semua voucher yang pernah laku/dipakai (termasuk yang sekarang sudah expired)
        // - Stok Tersedia: belum dipakai & belum expired
        // - Expired: seluruh voucher yang masa aktifnya sudah habis (status = 'expired')
        $countsRow = (clone $baseQuery)
            ->selectRaw("
                COUNT(vouchers.id) AS total_all,
                SUM(CASE WHEN vouchers.status = 'used' OR vouchers.used_at IS NOT NULL THEN 1 ELSE 0 END) AS total_sold,
                SUM(CASE WHEN vouchers.status = 'available' AND vouchers.used_at IS NULL THEN 1 ELSE 0 END) AS total_available,
                SUM(CASE WHEN vouchers.status = 'expired' THEN 1 ELSE 0 END) AS total_expired
            ")
            ->first();

        $query = clone $baseQuery;
        if ($statusFilter === 'sold') {
            $query->where(fn ($q) => $q->where('vouchers.status', 'used')->orWhereNotNull('vouchers.used_at'));
        } elseif ($statusFilter === 'available') {
            $query->where('vouchers.status', 'available')->whereNull('vouchers.used_at');
        } elseif ($statusFilter === 'expired') {
            $query->where('vouchers.status', 'expired');
        }

        $totalCount = (clone $query)->count();
        $finRow = (clone $query)
            ->reorder()
            ->selectRaw("
                SUM(CASE WHEN (COALESCE(vouchers.sell_price, voucher_profiles.price, 0) - COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0)) > 0
                    THEN (COALESCE(vouchers.sell_price, voucher_profiles.price, 0) - COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0)) ELSE 0 END) AS modal_total,
                SUM(COALESCE(vouchers.sell_price, voucher_profiles.price, 0)) AS sell_total,
                SUM(COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0)) AS profit_total,
                SUM(CASE WHEN (vouchers.status = 'used' OR vouchers.used_at IS NOT NULL) AND (COALESCE(vouchers.sell_price, voucher_profiles.price, 0) - COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0)) > 0
                    THEN (COALESCE(vouchers.sell_price, voucher_profiles.price, 0) - COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0)) ELSE 0 END) AS sold_modal_total,
                SUM(CASE WHEN vouchers.status = 'used' OR vouchers.used_at IS NOT NULL
                    THEN COALESCE(vouchers.sell_price, voucher_profiles.price, 0) ELSE 0 END) AS sold_sell_total,
                SUM(CASE WHEN vouchers.status = 'used' OR vouchers.used_at IS NOT NULL
                    THEN COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0) ELSE 0 END) AS sold_profit_total
            ")
            ->first();

        if ($statusFilter === 'sold') {
            $query->orderByRaw('CASE WHEN vouchers.used_at IS NULL THEN 1 ELSE 0 END ASC')
                  ->orderByDesc('vouchers.used_at')
                  ->orderByDesc('vouchers.id');
        } elseif ($statusFilter === 'expired') {
            $query->orderByRaw('COALESCE(vouchers.used_at, vouchers.created_at) DESC')
                  ->orderByDesc('vouchers.id');
        } else {
            // Pada tab "Semua", tampilkan voucher yang sudah terjual/terpakai paling atas agar riwayat penjualan sebelumnya langsung terlihat dan tidak tenggelam di bawah stok baru
            $query->orderByRaw("CASE WHEN vouchers.status = 'used' OR vouchers.used_at IS NOT NULL THEN 0 WHEN vouchers.status = 'available' THEN 1 ELSE 2 END ASC")
                  ->orderByRaw('COALESCE(vouchers.used_at, vouchers.created_at) DESC')
                  ->orderByDesc('vouchers.id');
        }

        $requestedLimit = (int) $request->input('limit', 500);
        $showingLimit = max(50, min(5000, $requestedLimit));
        $items = $query
            ->leftJoin('users as voucher_creators', 'vouchers.created_by', '=', 'voucher_creators.id')
            ->select([
                'vouchers.id',
                'vouchers.code',
                'vouchers.username',
                'vouchers.status',
                'vouchers.payment_method',
                'vouchers.consignment_paid_amount',
                'vouchers.consignment_settled_at',
                'vouchers.consignment_settlement_channel',
                'vouchers.consignment_settlement_notes',
                'vouchers.kasbon_paid_at',
                'vouchers.buyer_name',
                'vouchers.buyer_phone',
                'vouchers.created_at',
                'vouchers.used_at',
                'voucher_creators.name as creator_name',
                'voucher_profiles.name as profile_name',
                'voucher_profiles.duration as profile_duration',
                DB::raw("CASE WHEN vouchers.status = 'used' OR vouchers.used_at IS NOT NULL THEN 1 ELSE 0 END as is_sold"),
                DB::raw('COALESCE(vouchers.sell_price, voucher_profiles.price, 0) as sell_price'),
                DB::raw('COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0) as fee_reseller'),
                DB::raw('CASE WHEN (COALESCE(vouchers.sell_price, voucher_profiles.price, 0) - COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0)) > 0 THEN (COALESCE(vouchers.sell_price, voucher_profiles.price, 0) - COALESCE(vouchers.fee_reseller, voucher_profiles.fee_reseller, 0)) ELSE 0 END as modal_price'),
            ])
            ->limit($showingLimit)
            ->get()
            ->map(function ($item) {
                $expiresAt = null;
                if (!empty($item->used_at) && !empty($item->profile_duration) && $item->profile_duration !== 'Mengikuti Pelanggan') {
                    $durationSecs = RadiusService::parseDuration((string) $item->profile_duration);
                    if ($durationSecs && $durationSecs > 0) {
                        try {
                            $expiresAt = Carbon::parse($item->used_at)->addSeconds($durationSecs)->toIso8601String();
                        } catch (\Throwable $e) {
                            $expiresAt = null;
                        }
                    }
                }
                $item->expires_at = $expiresAt;
                return $item;
            });

        $displayName = $reseller->customer?->name ?? $reseller->outlet_name ?? $reseller->user?->name ?? ('Reseller #' . $reseller->id);
        $areaName = $reseller->customer?->areaModel?->name ?? $reseller->user?->area?->name ?? '-';

        return response()->json([
            'reseller' => [
                'id' => $reseller->id,
                'name' => $displayName,
                'outlet_name' => $reseller->outlet_name ?: $displayName,
                'area_name' => $areaName,
                'balance' => (float) $reseller->balance,
            ],
            'effective_start_date' => $startDate,
            'effective_end_date' => $endDate,
            'date_basis' => $dateBasis,
            'total_count' => $totalCount,
            'showing_limit' => $showingLimit,
            'status_counts' => [
                'all' => (int) ($countsRow->total_all ?? 0),
                'sold' => (int) ($countsRow->total_sold ?? 0),
                'available' => (int) ($countsRow->total_available ?? 0),
                'expired' => (int) ($countsRow->total_expired ?? 0),
            ],
            'financial_summary' => [
                'qty' => (int) $totalCount,
                'modal_total' => (float) ($finRow->modal_total ?? 0),
                'sell_total' => (float) ($finRow->sell_total ?? 0),
                'profit_total' => (float) ($finRow->profit_total ?? 0),
                'sold_modal_total' => (float) ($finRow->sold_modal_total ?? 0),
                'sold_sell_total' => (float) ($finRow->sold_sell_total ?? 0),
                'sold_profit_total' => (float) ($finRow->sold_profit_total ?? 0),
            ],
            'vouchers' => $items,
        ]);
    }

    /**
     * Terima setoran konsinyasi / titip jual dari reseller untuk voucher terjual yang belum disetor ke ISP.
     * Uang masuk ke Buku Kas Umum ISP tepat pada saat setoran diterima (anti selisih & anti double-count).
     */
    public function settleConsignment(Request $request, Reseller $reseller): RedirectResponse
    {
        $user = $request->user();
        if (!$this->canUserSettleConsignment($user)) {
            abort(403, 'Anda tidak memiliki hak akses untuk menerima setoran konsinyasi.');
        }

        $activeCompanyId = Role::resolveActiveCompanyId();
        $reseller->load(['customer:id,company_id,name', 'user:id,company_id,name']);
        $resellerCompanyId = (int) ($reseller->company_id ?: ($reseller->customer?->company_id ?: ($reseller->user?->company_id ?: 1)));
        if ($resellerCompanyId !== $activeCompanyId) {
            abort(403, 'Data reseller ini tidak termasuk dalam perusahaan yang sedang aktif.');
        }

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
        $isDirect = $requestedDirect && $this->canUserDirectPayConsignment($user);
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
            'Monitoring Voucher Reseller',
            $isDirect
        );

        if (!$result['success']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('success', $result['message']);
    }

    private function canUserDirectPayConsignment($user): bool
    {
        if (!$user || session('login_portal') === 'reseller') {
            return false;
        }
        if (method_exists($user, 'isAdmin') && $user->isAdmin()) {
            return true;
        }
        $roleStr = strtolower((string) ($user->role ?? ''));
        return $user->hasAnyRole(['super admin', 'admin', 'keuangan', 'finance', 'hrd & finance', 'hrd & keuangan', 'manager', 'management'])
            || str_contains($roleStr, 'finance')
            || str_contains($roleStr, 'keuangan')
            || $user->can('customer_settlements_approve')
            || $user->can('menu_reseller_settlements');
    }

    private function canUserSettleConsignment($user): bool
    {
        if (!$user || session('login_portal') === 'reseller') {
            return false;
        }
        $role = strtolower(trim((string) ($user->role ?? '')));
        if (in_array($role, ['reseller', 'biller', 'customer', 'pelanggan', 'affiliate'], true)) {
            return false;
        }
        return $user->isAdmin()
            || in_array($role, ['admin', 'super admin', 'superadmin', 'super-admin', 'finance', 'collector'], true)
            || $user->can('menu_reseller_voucher_sales')
            || $user->can('resellers_balance_approve');
    }

    private function resolveDateRange(Request $request, string $period): array
    {
        if ($request->filled('start_date') || $request->filled('end_date')) {
            $start = $request->filled('start_date') ? (string) $request->input('start_date') : null;
            $end = $request->filled('end_date') ? (string) $request->input('end_date') : null;
            if ($start && $end && $start > $end) {
                [$start, $end] = [$end, $start];
            }
            return [$start, $end];
        }

        $today = Carbon::now('Asia/Jakarta');

        return match ($period) {
            'today' => [$today->toDateString(), $today->toDateString()],
            'last_7_days' => [$today->copy()->subDays(6)->toDateString(), $today->toDateString()],
            'last_month' => [$today->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $today->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'all' => [null, null],
            default => [$today->copy()->startOfMonth()->toDateString(), $today->toDateString()],
        };
    }

    private function buildPaidResellerVoucherQuery(
        array $resellerIds,
        ?string $startDate,
        ?string $endDate,
        string $dateBasis,
        ?int $profileId
    ) {
        $query = Voucher::query()
            ->join('voucher_profiles', 'vouchers.voucher_profile_id', '=', 'voucher_profiles.id')
            ->whereNotNull('vouchers.reseller_id')
            ->where('vouchers.is_free', false)
            ->where(function ($q) {
                $q->whereNull('vouchers.payment_method')
                  ->orWhere('vouchers.payment_method', '!=', 'free');
            })
            ->where('voucher_profiles.is_customer_free', false)
            ->where('voucher_profiles.price', '>', 0)
            ->where('voucher_profiles.duration', '!=', 'Mengikuti Pelanggan');

        if (!empty($resellerIds)) {
            $query->whereIn('vouchers.reseller_id', $resellerIds);
        } else {
            $query->whereRaw('1 = 0');
        }

        if ($profileId) {
            $query->where('vouchers.voucher_profile_id', $profileId);
        }

        $dateCol = $dateBasis === 'used' ? 'vouchers.used_at' : 'vouchers.created_at';
        if ($dateBasis === 'used') {
            $query->whereNotNull('vouchers.used_at');
        }

        if ($startDate && $endDate) {
            $query->whereBetween($dateCol, [$startDate . ' 00:00:00', $endDate . ' 23:59:59']);
        } elseif ($startDate) {
            $query->where($dateCol, '>=', $startDate . ' 00:00:00');
        } elseif ($endDate) {
            $query->where($dateCol, '<=', $endDate . ' 23:59:59');
        }

        return $query;
    }
}
