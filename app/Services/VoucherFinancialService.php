<?php

namespace App\Services;

use App\Models\ConsignmentSettlement;
use App\Models\HotspotVoucherOrder;
use App\Models\Scopes\CompanyScope;
use App\Models\Voucher;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Layanan Akuntansi Penjualan Voucher Langsung (Non-Deposit / Non-Kasbon).
 *
 * Sumber kas yang dihitung (dijamin ZERO double-counting terhadap Omzet Reseller):
 * 1. Voucher System / Kantor (`reseller_id IS NULL`, `payment_method = 'system'`)
 *    -> Diakui saat voucher benar-benar terjual/digunakan (`used_at` dalam periode),
 *       nominal = `sell_price` (100% milik ISP, bukan dikurangi fee_reseller).
 * 2. Voucher Hotspot Online Mandiri via Payment Gateway (`hotspot_voucher_orders` status = 'paid')
 *    -> Diakui saat pembayaran lunas (`paid_at` dalam periode),
 *       nominal = `subtotal` (tidak termasuk `gateway_fee` milik payment gateway).
 *    -> Voucher dengan `payment_method = 'payment_gateway'` dikecualikan dari query tabel `vouchers`
 *       agar tidak pernah terhitung 2x.
 * 3. Voucher Tunai Langsung Reseller (`reseller_id IS NOT NULL`, `payment_method = 'cash'`,
 *    `kasbon_invoice_id IS NULL`, `kasbon_paid_at IS NULL`)
 *    -> Uang kas modal masuk langsung saat admin menerbitkan voucher tunai (`created_at` dalam periode),
 *       nominal = `MAX(0, sell_price - fee_reseller)` (harga modal ke ISP).
 *    -> Voucher kasbon yang dilunasi (`kasbon_invoice_id IS NOT NULL` / `kasbon_paid_at IS NOT NULL`)
 *       strictly dikecualikan karena sudah masuk pada `omzet_reseller` via tabel `payments`.
 */
class VoucherFinancialService
{
    private static ?bool $hasHotspotOrdersTable = null;
    private static ?bool $hasConsignmentSettlementsTable = null;
    private static ?bool $hasConsignmentSettlementStatusColumn = null;

    private function hasHotspotOrdersTable(): bool
    {
        if (self::$hasHotspotOrdersTable === null) {
            self::$hasHotspotOrdersTable = Schema::hasTable('hotspot_voucher_orders');
        }
        return self::$hasHotspotOrdersTable;
    }

    private function hasConsignmentSettlementsTable(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('consignment_settlements');
        }
        if (self::$hasConsignmentSettlementsTable === null) {
            self::$hasConsignmentSettlementsTable = Schema::hasTable('consignment_settlements');
        }
        return self::$hasConsignmentSettlementsTable;
    }

    private function hasConsignmentSettlementStatusColumn(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('consignment_settlements') && Schema::hasColumn('consignment_settlements', 'status');
        }
        if (self::$hasConsignmentSettlementStatusColumn === null) {
            self::$hasConsignmentSettlementStatusColumn = $this->hasConsignmentSettlementsTable()
                && Schema::hasColumn('consignment_settlements', 'status');
        }
        return self::$hasConsignmentSettlementStatusColumn;
    }

    /**
     * Ringkasan total pemasukan kas langsung dari penjualan voucher pada periode tertentu.
     *
     * @return array{
     *     total: float,
     *     system_amount: float,
     *     gateway_amount: float,
     *     cash_reseller_amount: float,
     *     system_count: int,
     *     gateway_count: int,
     *     cash_reseller_count: int,
     *     total_count: int
     * }
     */
    public function getSummary(Carbon $startDate, Carbon $endDate): array
    {
        $systemVouchers = $this->querySystemVouchers($startDate, $endDate)->get();
        $systemAmount = 0.0;
        $systemCount = 0;
        foreach ($systemVouchers as $v) {
            $amt = $this->resolveSystemVoucherAmount($v);
            if ($amt > 0) {
                $systemAmount += $amt;
                $systemCount++;
            }
        }

        $gatewayAmount = 0.0;
        $gatewayCount = 0;
        if ($this->hasHotspotOrdersTable()) {
            $orders = $this->queryPaidHotspotOrders($startDate, $endDate)->get();
            foreach ($orders as $order) {
                $amt = $this->resolveHotspotOrderAmount($order);
                if ($amt > 0) {
                    $gatewayAmount += $amt;
                    $gatewayCount++;
                }
            }
        }

        $cashVouchers = $this->queryDirectCashResellerVouchers($startDate, $endDate)->get();
        $cashResellerAmount = 0.0;
        $cashResellerCount = 0;
        foreach ($cashVouchers as $v) {
            $amt = $this->resolveCashResellerNetAmount($v);
            if ($amt > 0) {
                $cashResellerAmount += $amt;
                $cashResellerCount++;
            }
        }

        $settledKasbonVouchers = $this->querySettledDirectKasbonVouchers($startDate, $endDate)->get();
        $kasbonSettledAmount = 0.0;
        $kasbonSettledCount = 0;
        foreach ($settledKasbonVouchers as $v) {
            $amt = $this->resolveSettledKasbonAmount($v);
            if ($amt > 0) {
                $kasbonSettledAmount += $amt;
                $kasbonSettledCount++;
            }
        }

        $consignmentSettledAmount = 0.0;
        $consignmentSettledCount = 0;
        if ($this->hasConsignmentSettlementsTable()) {
            $settlements = $this->queryConsignmentSettlements($startDate, $endDate)->get();
            foreach ($settlements as $st) {
                $amt = (float) $st->amount;
                if ($amt > 0) {
                    $consignmentSettledAmount += $amt;
                    $consignmentSettledCount++;
                }
            }
        } else {
            $settledConsignmentVouchers = $this->querySettledConsignmentVouchers($startDate, $endDate)->get();
            foreach ($settledConsignmentVouchers as $v) {
                $amt = $this->resolveCashResellerNetAmount($v);
                if ($amt > 0) {
                    $consignmentSettledAmount += $amt;
                    $consignmentSettledCount++;
                }
            }
        }

        return [
            'total' => round($systemAmount + $gatewayAmount + $cashResellerAmount + $kasbonSettledAmount + $consignmentSettledAmount, 2),
            'system_amount' => round($systemAmount, 2),
            'gateway_amount' => round($gatewayAmount, 2),
            'cash_reseller_amount' => round($cashResellerAmount, 2),
            'kasbon_settled_amount' => round($kasbonSettledAmount, 2),
            'consignment_settled_amount' => round($consignmentSettledAmount, 2),
            'system_count' => $systemCount,
            'gateway_count' => $gatewayCount,
            'cash_reseller_count' => $cashResellerCount,
            'kasbon_settled_count' => $kasbonSettledCount,
            'consignment_settled_count' => $consignmentSettledCount,
            'total_count' => $systemCount + $gatewayCount + $cashResellerCount + $kasbonSettledCount + $consignmentSettledCount,
        ];
    }

    /**
     * Daftar entri Buku Kas Umum (General Ledger) untuk seluruh penjualan voucher langsung.
     */
    public function getLedgerEntries(Carbon $startDate, Carbon $endDate): Collection
    {
        $entries = collect([]);

        // 1. Voucher System / Kantor (per voucher yang digunakan/terjual)
        $systemVouchers = $this->querySystemVouchers($startDate, $endDate)
            ->with(['profile', 'customer.areaModel'])
            ->get();

        foreach ($systemVouchers as $v) {
            $amount = $this->resolveSystemVoucherAmount($v);
            if ($amount <= 0) {
                continue;
            }

            $profileName = $v->profile?->name ?: 'Voucher Hotspot';
            $buyerLabel = $v->buyer_name
                ?: ($v->customer?->name ?: ($v->buyer_phone ?: 'Pembeli Hotspot'));
            $areaName = $v->customer?->areaModel?->name ?? $v->customer?->area ?? null;
            $areaId = $v->customer?->area_id ?? null;

            $desc = "Penjualan Voucher System ({$profileName}) - Kode: {$v->code}";
            if (!empty($v->buyer_name)) {
                $desc .= " ({$v->buyer_name})";
            }

            $entries->push([
                'id' => 'vs_' . $v->id,
                'date' => Carbon::parse($v->used_at)->format('Y-m-d H:i:s'),
                'type' => 'income',
                'is_voucher_system' => true,
                'voucher_channel' => 'system',
                'category' => 'voucher_system',
                'category_id' => null,
                'category_name' => 'Voucher System',
                'category_code' => 'VCH',
                'category_color' => 'violet',
                'amount' => $amount,
                'description' => $desc,
                'source' => 'Voucher Kantor / System',
                'payment_method' => 'SYSTEM',
                'reference_no' => $v->code,
                'person' => $buyerLabel,
                'user' => 'System Hotspot',
                'material_order' => null,
                'area_id' => $areaId,
                'area' => $areaName,
            ]);
        }

        // 2. Voucher Hotspot Online Mandiri (Payment Gateway)
        if ($this->hasHotspotOrdersTable()) {
            $orders = $this->queryPaidHotspotOrders($startDate, $endDate)
                ->with('profile')
                ->get();

            foreach ($orders as $order) {
                $amount = $this->resolveHotspotOrderAmount($order);
                if ($amount <= 0) {
                    continue;
                }

                $profileName = $order->profile?->name ?: 'Voucher Hotspot';
                $qty = max(1, (int) $order->quantity);
                $channel = strtoupper((string) ($order->payment_channel ?: ($order->payment_provider ?: 'ONLINE')));
                $buyerLabel = $order->buyer_name ?: ($order->buyer_phone ?: 'Pembeli Online');
                $paidDate = $order->paid_at ?: $order->updated_at;

                $entries->push([
                    'id' => 'hvo_' . $order->id,
                    'date' => Carbon::parse($paidDate)->format('Y-m-d H:i:s'),
                    'type' => 'income',
                    'is_voucher_system' => true,
                    'voucher_channel' => 'payment_gateway',
                    'category' => 'voucher_system',
                    'category_id' => null,
                    'category_name' => 'Voucher Online',
                    'category_code' => 'VCH',
                    'category_color' => 'violet',
                    'amount' => $amount,
                    'description' => "Penjualan Voucher Online ({$qty}x {$profileName}) [{$order->order_number}] via {$channel}",
                    'source' => 'Hotspot Payment Gateway',
                    'payment_method' => $channel,
                    'reference_no' => $order->order_number,
                    'person' => $buyerLabel,
                    'user' => 'Payment Gateway',
                    'material_order' => null,
                    'area_id' => null,
                    'area' => null,
                ]);
            }
        }

        // 3. Voucher Tunai Langsung Reseller (dikelompokkan per batch cetak agar Buku Kas rapi)
        $cashVouchers = $this->queryDirectCashResellerVouchers($startDate, $endDate)
            ->with(['profile', 'reseller.user.area', 'reseller.customer.areaModel'])
            ->orderBy('id')
            ->get();

        $groupedCash = $cashVouchers->groupBy(function (Voucher $v) {
            $ts = $v->created_at ? Carbon::parse($v->created_at)->format('Y-m-d H:i:s') : '0';
            return "{$v->reseller_id}|{$v->voucher_profile_id}|{$ts}";
        });

        foreach ($groupedCash as $batch) {
            /** @var Voucher $first */
            $first = $batch->first();
            $totalNet = 0.0;
            $validCount = 0;
            foreach ($batch as $v) {
                $net = $this->resolveCashResellerNetAmount($v);
                if ($net > 0) {
                    $totalNet += $net;
                    $validCount++;
                }
            }
            if ($totalNet <= 0 || $validCount <= 0) {
                continue;
            }

            $reseller = $first->reseller;
            $resellerName = $reseller?->outlet_name
                ?: ($reseller?->customer?->name
                    ?: ($reseller?->user?->name ?: 'Reseller #' . $first->reseller_id));
            $profileName = $first->profile?->name ?: 'Voucher Hotspot';
            $unitNet = round($totalNet / $validCount, 2);
            $areaName = $reseller?->customer?->areaModel?->name
                ?? $reseller?->customer?->area
                ?? $reseller?->user?->area?->name
                ?? null;
            $areaId = $reseller?->customer?->area_id
                ?? $reseller?->user?->area_id
                ?? null;

            $refNo = $validCount === 1
                ? $first->code
                : "VCH-CASH-{$first->id} ({$validCount} pcs)";

            $entries->push([
                'id' => 'vcb_' . $first->id,
                'date' => Carbon::parse($first->created_at)->format('Y-m-d H:i:s'),
                'type' => 'income',
                'is_voucher_system' => true,
                'voucher_channel' => 'cash_reseller',
                'category' => 'voucher_system',
                'category_id' => null,
                'category_name' => 'Voucher Tunai Kantor',
                'category_code' => 'VCH',
                'category_color' => 'violet',
                'amount' => round($totalNet, 2),
                'description' => "Penjualan Tunai {$validCount} Voucher {$profileName} ke Reseller ({$resellerName}) [Modal Rp " . number_format($unitNet, 0, ',', '.') . '/pcs]',
                'source' => 'Penjualan Tunai Kantor',
                'payment_method' => 'CASH',
                'reference_no' => $refNo,
                'person' => $resellerName,
                'user' => 'Admin Kantor',
                'material_order' => null,
                'area_id' => $areaId,
                'area' => $areaName,
            ]);
        }

        // 4. Pelunasan Kasbon Voucher Non-Invoice (Kantor / Langsung, atau Reseller tanpa kasbon_invoice_id)
        $settledKasbons = $this->querySettledDirectKasbonVouchers($startDate, $endDate)
            ->with(['profile', 'customer.areaModel', 'reseller.user.area', 'reseller.customer.areaModel'])
            ->orderBy('id')
            ->get();

        $groupedSettledKasbons = $settledKasbons->groupBy(function (Voucher $v) {
            $ts = $v->kasbon_paid_at ? Carbon::parse($v->kasbon_paid_at)->format('Y-m-d H:i:s') : '0';
            $rid = $v->reseller_id ?: 0;
            $pm = strtolower((string) ($v->payment_method ?: 'cash'));
            return "{$rid}|{$v->voucher_profile_id}|{$pm}|{$ts}";
        });

        foreach ($groupedSettledKasbons as $batch) {
            /** @var Voucher $first */
            $first = $batch->first();
            $totalAmt = 0.0;
            $validCount = 0;
            foreach ($batch as $v) {
                $amt = $this->resolveSettledKasbonAmount($v);
                if ($amt > 0) {
                    $totalAmt += $amt;
                    $validCount++;
                }
            }
            if ($totalAmt <= 0 || $validCount <= 0) {
                continue;
            }

            $profileName = $first->profile?->name ?: 'Voucher Hotspot';
            $channelUpper = strtoupper((string) ($first->payment_method ?: 'CASH'));
            $person = $first->reseller
                ? ($first->reseller->outlet_name ?: ($first->reseller->customer?->name ?: ($first->reseller->user?->name ?: 'Reseller #' . $first->reseller_id)))
                : ($first->buyer_name ?: ($first->customer?->name ?: ($first->buyer_phone ?: 'Pembeli Voucher')));
            $areaName = $first->reseller
                ? ($first->reseller->customer?->areaModel?->name ?? $first->reseller->customer?->area ?? $first->reseller->user?->area?->name ?? null)
                : ($first->customer?->areaModel?->name ?? $first->customer?->area ?? null);
            $areaId = $first->reseller
                ? ($first->reseller->customer?->area_id ?? $first->reseller->user?->area_id ?? null)
                : ($first->customer?->area_id ?? null);
            $refNo = $validCount === 1
                ? $first->code
                : "VCH-KSB-{$first->id} ({$validCount} pcs)";

            $entries->push([
                'id' => 'vks_' . $first->id,
                'date' => Carbon::parse($first->kasbon_paid_at)->format('Y-m-d H:i:s'),
                'type' => 'income',
                'is_voucher_system' => true,
                'voucher_channel' => 'kasbon_settled',
                'category' => 'voucher_system',
                'category_id' => null,
                'category_name' => 'Pelunasan Kasbon Voucher',
                'category_code' => 'VCH',
                'category_color' => 'emerald',
                'amount' => round($totalAmt, 2),
                'description' => "Pelunasan Kasbon {$validCount} Voucher {$profileName}" . ($first->buyer_name ? " ({$first->buyer_name})" : '') . " via {$channelUpper}",
                'source' => 'Pelunasan Kasbon Voucher',
                'payment_method' => $channelUpper,
                'reference_no' => $refNo,
                'person' => $person,
                'user' => 'Admin Kantor',
                'material_order' => null,
                'area_id' => $areaId,
                'area' => $areaName,
            ]);
        }

        // 5. Setoran Konsinyasi / Titip Jual Voucher Reseller (mendukung Bayar Sebagian & Pelunasan Penuh)
        if ($this->hasConsignmentSettlementsTable()) {
            $settlements = $this->queryConsignmentSettlements($startDate, $endDate)
                ->with(['profile', 'settler:id,name', 'reseller.user.area', 'reseller.customer.areaModel'])
                ->orderBy('id')
                ->get();

            foreach ($settlements as $st) {
                $amt = (float) $st->amount;
                if ($amt <= 0) {
                    continue;
                }
                $reseller = $st->reseller;
                $resellerName = $reseller?->outlet_name
                    ?: ($reseller?->customer?->name
                        ?: ($reseller?->user?->name ?: 'Reseller #' . $st->reseller_id));
                $profileLabel = $st->profile?->name ?: 'Voucher Konsinyasi';
                $channel = strtolower((string) ($st->payment_channel ?: 'cash'));
                $channelLabel = $channel === 'transfer' ? 'TRANSFER' : 'CASH';
                $areaName = $reseller?->customer?->areaModel?->name
                    ?? $reseller?->customer?->area
                    ?? $reseller?->user?->area?->name
                    ?? null;
                $areaId = $reseller?->customer?->area_id
                    ?? $reseller?->user?->area_id
                    ?? null;
                $modeTag = $st->is_partial ? 'Bayar Sebagian' : 'Lunas';
                $noteSuffix = !empty($st->notes) ? ' - ' . $st->notes : '';

                $entries->push([
                    'id' => 'vcs_' . $st->id,
                    'date' => Carbon::parse($st->settled_at)->format('Y-m-d H:i:s'),
                    'type' => 'income',
                    'is_voucher_system' => true,
                    'voucher_channel' => 'consignment_settled',
                    'category' => 'voucher_system',
                    'category_id' => null,
                    'category_name' => $st->is_partial ? 'Setoran Konsinyasi (Sebagian)' : 'Setoran Konsinyasi Voucher',
                    'category_code' => 'VCH',
                    'category_color' => 'indigo',
                    'amount' => round($amt, 2),
                    'description' => "Setoran Konsinyasi [{$modeTag}] {$profileLabel} dari {$resellerName}"
                        . ($st->voucher_count > 0 ? " ({$st->voucher_count} vch)" : '')
                        . ($st->is_partial ? ' [Sisa: Rp ' . number_format((float) $st->remaining_after, 0, ',', '.') . ']' : '')
                        . $noteSuffix,
                    'source' => 'Setoran Konsinyasi Reseller',
                    'payment_method' => $channelLabel,
                    'reference_no' => 'VCH-KNS-' . str_pad((string) $st->id, 5, '0', STR_PAD_LEFT),
                    'person' => $resellerName,
                    'user' => $st->settler?->name ?: 'Admin Kantor',
                    'material_order' => null,
                    'area_id' => $areaId,
                    'area' => $areaName,
                ]);
            }
        } else {
            $settledConsignments = $this->querySettledConsignmentVouchers($startDate, $endDate)
                ->with(['profile', 'consignmentSettler:id,name', 'reseller.user.area', 'reseller.customer.areaModel'])
                ->orderBy('id')
                ->get();

            $groupedConsignments = $settledConsignments->groupBy(function (Voucher $v) {
                $ts = $v->consignment_settled_at ? Carbon::parse($v->consignment_settled_at)->format('Y-m-d H:i:s') : '0';
                $rid = $v->reseller_id ?: 0;
                $ch = strtolower((string) ($v->consignment_settlement_channel ?: 'cash'));
                return "{$rid}|{$v->voucher_profile_id}|{$ch}|{$ts}";
            });

            foreach ($groupedConsignments as $batch) {
                /** @var Voucher $first */
                $first = $batch->first();
                $totalNet = 0.0;
                $validCount = 0;
                foreach ($batch as $v) {
                    $net = $this->resolveCashResellerNetAmount($v);
                    if ($net > 0) {
                        $totalNet += $net;
                        $validCount++;
                    }
                }
                if ($totalNet <= 0 || $validCount <= 0) {
                    continue;
                }

                $reseller = $first->reseller;
                $resellerName = $reseller?->outlet_name
                    ?: ($reseller?->customer?->name
                        ?: ($reseller?->user?->name ?: 'Reseller #' . $first->reseller_id));
                $profileName = $first->profile?->name ?: 'Voucher Hotspot';
                $unitNet = round($totalNet / $validCount, 2);
                $channel = strtolower((string) ($first->consignment_settlement_channel ?: 'cash'));
                $channelLabel = $channel === 'transfer' ? 'TRANSFER' : 'CASH';
                $areaName = $reseller?->customer?->areaModel?->name
                    ?? $reseller?->customer?->area
                    ?? $reseller?->user?->area?->name
                    ?? null;
                $areaId = $reseller?->customer?->area_id
                    ?? $reseller?->user?->area_id
                    ?? null;
                $refNo = $validCount === 1
                    ? $first->code
                    : "VCH-KNS-{$first->id} ({$validCount} pcs)";
                $noteSuffix = !empty($first->consignment_settlement_notes)
                    ? ' - ' . $first->consignment_settlement_notes
                    : '';

                $entries->push([
                    'id' => 'vcs_' . $first->id,
                    'date' => Carbon::parse($first->consignment_settled_at)->format('Y-m-d H:i:s'),
                    'type' => 'income',
                    'is_voucher_system' => true,
                    'voucher_channel' => 'consignment_settled',
                    'category' => 'voucher_system',
                    'category_id' => null,
                    'category_name' => 'Setoran Konsinyasi Voucher',
                    'category_code' => 'VCH',
                    'category_color' => 'indigo',
                    'amount' => round($totalNet, 2),
                    'description' => "Setoran Konsinyasi {$validCount} Voucher {$profileName} dari {$resellerName} [Modal Rp " . number_format($unitNet, 0, ',', '.') . "/pcs]{$noteSuffix}",
                    'source' => 'Setoran Konsinyasi Reseller',
                    'payment_method' => $channelLabel,
                    'reference_no' => $refNo,
                    'person' => $resellerName,
                    'user' => $first->consignmentSettler?->name ?: 'Admin Kantor',
                    'material_order' => null,
                    'area_id' => $areaId,
                    'area' => $areaName,
                ]);
            }
        }

        return $entries;
    }

    /**
     * Resolusi data cetak Bukti Penerimaan Kas (BKM) untuk entri ledger voucher (`vs_`, `hvo_`, `vcb_`).
     */
    public function resolveReceiptData(string $prefix, int $rawId): ?array
    {
        if ($prefix === 'vs') {
            $v = Voucher::with(['profile', 'customer.areaModel'])
                ->whereNull('reseller_id')
                ->whereNotNull('used_at')
                ->findOrFail($rawId);

            $amount = $this->resolveSystemVoucherAmount($v);
            $profileName = $v->profile?->name ?: 'Voucher Hotspot';
            $usedAt = Carbon::parse($v->used_at);
            $buyer = $v->buyer_name ?: ($v->customer?->name ?: ($v->buyer_phone ?: 'Pembeli Hotspot'));

            return [
                'type' => 'income',
                'docTitle' => 'BUKTI PENERIMAAN KAS',
                'docSubtitle' => 'PENJUALAN VOUCHER SYSTEM / HOTSPOT KANTOR',
                'docNumber' => 'BKM-VCH-' . $usedAt->format('Ym') . '-' . str_pad($v->id, 5, '0', STR_PAD_LEFT),
                'date' => $usedAt->format('Y-m-d'),
                'dateTime' => $usedAt->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i') . ' WIB',
                'amount' => $amount,
                'categoryName' => 'Voucher System',
                'categoryCode' => 'VCH',
                'description' => "Penjualan Voucher System ({$profileName}) - Kode: {$v->code}" . ($v->buyer_name ? " ({$v->buyer_name})" : ''),
                'recipientOrPayer' => $buyer,
                'userName' => 'System Hotspot',
                'areaName' => $v->customer?->areaModel?->name ?? ($v->customer?->area ?? '-'),
                'method' => 'TUNAI / VOUCHER SYSTEM',
                'refNo' => $v->code,
                'materialTransaction' => null,
            ];
        }

        if ($prefix === 'hvo' && $this->hasHotspotOrdersTable()) {
            $query = HotspotVoucherOrder::with('profile')->where('status', 'paid');
            (new CompanyScope())->apply($query, $query->getModel());
            $order = $query->findOrFail($rawId);

            $amount = $this->resolveHotspotOrderAmount($order);
            $profileName = $order->profile?->name ?: 'Voucher Hotspot';
            $qty = max(1, (int) $order->quantity);
            $paidAt = Carbon::parse($order->paid_at ?: $order->updated_at);
            $channel = strtoupper((string) ($order->payment_channel ?: ($order->payment_provider ?: 'ONLINE')));

            return [
                'type' => 'income',
                'docTitle' => 'BUKTI PENERIMAAN KAS',
                'docSubtitle' => 'PENJUALAN VOUCHER HOTSPOT ONLINE (PAYMENT GATEWAY)',
                'docNumber' => 'BKM-HVO-' . $paidAt->format('Ym') . '-' . str_pad($order->id, 5, '0', STR_PAD_LEFT),
                'date' => $paidAt->format('Y-m-d'),
                'dateTime' => $paidAt->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i') . ' WIB',
                'amount' => $amount,
                'categoryName' => 'Voucher Online',
                'categoryCode' => 'VCH',
                'description' => "Penjualan Voucher Hotspot Online ({$qty}x {$profileName}) [{$order->order_number}] via {$channel}",
                'recipientOrPayer' => $order->buyer_name ?: ($order->buyer_phone ?: 'Pembeli Online'),
                'userName' => 'Payment Gateway',
                'areaName' => '-',
                'method' => $channel,
                'refNo' => $order->order_number,
                'materialTransaction' => null,
            ];
        }

        if ($prefix === 'vcb') {
            $first = Voucher::with(['profile', 'reseller.user.area', 'reseller.customer.areaModel'])
                ->whereNotNull('reseller_id')
                ->where('payment_method', 'cash')
                ->whereNull('kasbon_invoice_id')
                ->whereNull('kasbon_paid_at')
                ->findOrFail($rawId);

            $batch = Voucher::with('profile')
                ->where('reseller_id', $first->reseller_id)
                ->where('voucher_profile_id', $first->voucher_profile_id)
                ->where('payment_method', 'cash')
                ->whereNull('kasbon_invoice_id')
                ->whereNull('kasbon_paid_at')
                ->where(function ($q) {
                    $q->whereNull('is_free')->orWhere('is_free', false);
                })
                ->where('created_at', $first->created_at)
                ->get();

            $totalNet = 0.0;
            $validCount = 0;
            foreach ($batch as $v) {
                $net = $this->resolveCashResellerNetAmount($v);
                if ($net > 0) {
                    $totalNet += $net;
                    $validCount++;
                }
            }

            $reseller = $first->reseller;
            $resellerName = $reseller?->outlet_name
                ?: ($reseller?->customer?->name
                    ?: ($reseller?->user?->name ?: 'Reseller #' . $first->reseller_id));
            $profileName = $first->profile?->name ?: 'Voucher Hotspot';
            $unitNet = $validCount > 0 ? round($totalNet / $validCount, 2) : 0.0;
            $createdAt = Carbon::parse($first->created_at);
            $areaName = $reseller?->customer?->areaModel?->name
                ?? $reseller?->customer?->area
                ?? $reseller?->user?->area?->name
                ?? '-';

            return [
                'type' => 'income',
                'docTitle' => 'BUKTI PENERIMAAN KAS',
                'docSubtitle' => 'PENJUALAN VOUCHER TUNAI KANTOR (RESELLER)',
                'docNumber' => 'BKM-VCB-' . $createdAt->format('Ym') . '-' . str_pad($first->id, 5, '0', STR_PAD_LEFT),
                'date' => $createdAt->format('Y-m-d'),
                'dateTime' => $createdAt->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i') . ' WIB',
                'amount' => round($totalNet, 2),
                'categoryName' => 'Voucher Tunai Kantor',
                'categoryCode' => 'VCH',
                'description' => "Penjualan Tunai {$validCount} Voucher {$profileName} ke Reseller ({$resellerName}) [Modal Rp " . number_format($unitNet, 0, ',', '.') . '/pcs]',
                'recipientOrPayer' => $resellerName,
                'userName' => 'Admin Kantor',
                'areaName' => $areaName,
                'method' => 'CASH / TUNAI KANTOR',
                'refNo' => $validCount === 1 ? $first->code : "VCH-CASH-{$first->id} ({$validCount} pcs)",
                'materialTransaction' => null,
            ];
        }

        if ($prefix === 'vks') {
            $first = Voucher::with(['profile', 'customer.areaModel', 'reseller.user.area', 'reseller.customer.areaModel'])
                ->whereNull('kasbon_invoice_id')
                ->whereNotNull('kasbon_paid_at')
                ->whereIn('payment_method', ['cash', 'transfer'])
                ->findOrFail($rawId);

            $batch = Voucher::with('profile')
                ->where('reseller_id', $first->reseller_id)
                ->where('voucher_profile_id', $first->voucher_profile_id)
                ->where('payment_method', $first->payment_method)
                ->whereNull('kasbon_invoice_id')
                ->where('kasbon_paid_at', $first->kasbon_paid_at)
                ->where(function ($q) {
                    $q->whereNull('is_free')->orWhere('is_free', false);
                })
                ->get();

            $totalAmt = 0.0;
            $validCount = 0;
            foreach ($batch as $v) {
                $amt = $this->resolveSettledKasbonAmount($v);
                if ($amt > 0) {
                    $totalAmt += $amt;
                    $validCount++;
                }
            }

            $paidAt = Carbon::parse($first->kasbon_paid_at);
            $profileName = $first->profile?->name ?: 'Voucher Hotspot';
            $channelUpper = strtoupper((string) ($first->payment_method ?: 'CASH'));
            $person = $first->reseller
                ? ($first->reseller->outlet_name ?: ($first->reseller->customer?->name ?: ($first->reseller->user?->name ?: 'Reseller #' . $first->reseller_id)))
                : ($first->buyer_name ?: ($first->customer?->name ?: ($first->buyer_phone ?: 'Pembeli Voucher')));
            $areaName = $first->reseller
                ? ($first->reseller->customer?->areaModel?->name ?? $first->reseller->customer?->area ?? $first->reseller->user?->area?->name ?? '-')
                : ($first->customer?->areaModel?->name ?? $first->customer?->area ?? '-');

            return [
                'type' => 'income',
                'docTitle' => 'BUKTI PENERIMAAN KAS',
                'docSubtitle' => 'PELUNASAN KASBON VOUCHER',
                'docNumber' => 'BKM-VKS-' . $paidAt->format('Ym') . '-' . str_pad($first->id, 5, '0', STR_PAD_LEFT),
                'date' => $paidAt->format('Y-m-d'),
                'dateTime' => $paidAt->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i') . ' WIB',
                'amount' => round($totalAmt, 2),
                'categoryName' => 'Pelunasan Kasbon Voucher',
                'categoryCode' => 'VCH',
                'description' => "Pelunasan Kasbon {$validCount} Voucher {$profileName}" . ($first->buyer_name ? " ({$first->buyer_name})" : '') . " via {$channelUpper}",
                'recipientOrPayer' => $person,
                'userName' => 'Admin Kantor',
                'areaName' => $areaName,
                'method' => $channelUpper === 'TRANSFER' ? 'TRANSFER BANK' : 'TUNAI / CASH',
                'refNo' => $validCount === 1 ? $first->code : "VCH-KSB-{$first->id} ({$validCount} pcs)",
                'materialTransaction' => null,
            ];
        }

        if ($prefix === 'vcs') {
            if ($this->hasConsignmentSettlementsTable()) {
                $stQuery = ConsignmentSettlement::with(['profile', 'settler:id,name', 'reseller.user.area', 'reseller.customer.areaModel']);
                if ($this->hasConsignmentSettlementStatusColumn()) {
                    $stQuery->where('status', 'verified');
                }
                $st = $stQuery->findOrFail($rawId);
                $settledAt = Carbon::parse($st->settled_at);
                $reseller = $st->reseller;
                $resellerName = $reseller?->outlet_name
                    ?: ($reseller?->customer?->name
                        ?: ($reseller?->user?->name ?: 'Reseller #' . $st->reseller_id));
                $profileLabel = $st->profile?->name ?: 'Voucher Konsinyasi';
                $channel = strtolower((string) ($st->payment_channel ?: 'cash'));
                $areaName = $reseller?->customer?->areaModel?->name
                    ?? $reseller?->customer?->area
                    ?? $reseller?->user?->area?->name
                    ?? '-';
                $modeTag = $st->is_partial ? 'Bayar Sebagian' : 'Lunas';
                $noteSuffix = !empty($st->notes) ? ' - ' . $st->notes : '';

                return [
                    'type' => 'income',
                    'docTitle' => 'BUKTI PENERIMAAN KAS',
                    'docSubtitle' => $st->is_partial
                        ? 'SETORAN KONSINYASI VOUCHER RESELLER (BAYAR SEBAGIAN)'
                        : 'SETORAN KONSINYASI / TITIP JUAL VOUCHER RESELLER',
                    'docNumber' => 'BKM-VCS-' . $settledAt->format('Ym') . '-' . str_pad((string) $st->id, 5, '0', STR_PAD_LEFT),
                    'date' => $settledAt->format('Y-m-d'),
                    'dateTime' => $settledAt->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i') . ' WIB',
                    'amount' => round((float) $st->amount, 2),
                    'categoryName' => $st->is_partial ? 'Setoran Konsinyasi (Sebagian)' : 'Setoran Konsinyasi Voucher',
                    'categoryCode' => 'VCH',
                    'description' => "Setoran Konsinyasi [{$modeTag}] {$profileLabel} dari {$resellerName}"
                        . ($st->voucher_count > 0 ? " ({$st->voucher_count} vch)" : '')
                        . ($st->is_partial ? ' [Sisa: Rp ' . number_format((float) $st->remaining_after, 0, ',', '.') . ']' : '')
                        . $noteSuffix,
                    'recipientOrPayer' => $resellerName,
                    'userName' => $st->settler?->name ?: 'Admin Kantor',
                    'areaName' => $areaName,
                    'method' => $channel === 'transfer' ? 'TRANSFER BANK' : 'TUNAI / CASH',
                    'refNo' => 'VCH-KNS-' . str_pad((string) $st->id, 5, '0', STR_PAD_LEFT),
                    'materialTransaction' => null,
                ];
            }

            $first = Voucher::with(['profile', 'consignmentSettler:id,name', 'reseller.user.area', 'reseller.customer.areaModel'])
                ->whereNotNull('reseller_id')
                ->where('payment_method', 'consignment')
                ->whereNotNull('consignment_settled_at')
                ->findOrFail($rawId);

            $batch = Voucher::with('profile')
                ->where('reseller_id', $first->reseller_id)
                ->where('voucher_profile_id', $first->voucher_profile_id)
                ->where('payment_method', 'consignment')
                ->where('consignment_settled_at', $first->consignment_settled_at)
                ->where(function ($q) use ($first) {
                    if ($first->consignment_settlement_channel === null) {
                        $q->whereNull('consignment_settlement_channel');
                    } else {
                        $q->where('consignment_settlement_channel', $first->consignment_settlement_channel);
                    }
                })
                ->where(function ($q) {
                    $q->whereNull('is_free')->orWhere('is_free', false);
                })
                ->get();

            $totalNet = 0.0;
            $validCount = 0;
            foreach ($batch as $v) {
                $net = $this->resolveCashResellerNetAmount($v);
                if ($net > 0) {
                    $totalNet += $net;
                    $validCount++;
                }
            }

            $settledAt = Carbon::parse($first->consignment_settled_at);
            $reseller = $first->reseller;
            $resellerName = $reseller?->outlet_name
                ?: ($reseller?->customer?->name
                    ?: ($reseller?->user?->name ?: 'Reseller #' . $first->reseller_id));
            $profileName = $first->profile?->name ?: 'Voucher Hotspot';
            $unitNet = $validCount > 0 ? round($totalNet / $validCount, 2) : 0.0;
            $channel = strtolower((string) ($first->consignment_settlement_channel ?: 'cash'));
            $areaName = $reseller?->customer?->areaModel?->name
                ?? $reseller?->customer?->area
                ?? $reseller?->user?->area?->name
                ?? '-';
            $noteSuffix = !empty($first->consignment_settlement_notes)
                ? ' - ' . $first->consignment_settlement_notes
                : '';

            return [
                'type' => 'income',
                'docTitle' => 'BUKTI PENERIMAAN KAS',
                'docSubtitle' => 'SETORAN KONSINYASI / TITIP JUAL VOUCHER RESELLER',
                'docNumber' => 'BKM-VCS-' . $settledAt->format('Ym') . '-' . str_pad($first->id, 5, '0', STR_PAD_LEFT),
                'date' => $settledAt->format('Y-m-d'),
                'dateTime' => $settledAt->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i') . ' WIB',
                'amount' => round($totalNet, 2),
                'categoryName' => 'Setoran Konsinyasi Voucher',
                'categoryCode' => 'VCH',
                'description' => "Setoran Konsinyasi {$validCount} Voucher {$profileName} dari {$resellerName} [Modal Rp " . number_format($unitNet, 0, ',', '.') . "/pcs]{$noteSuffix}",
                'recipientOrPayer' => $resellerName,
                'userName' => $first->consignmentSettler?->name ?: 'Admin Kantor',
                'areaName' => $areaName,
                'method' => $channel === 'transfer' ? 'TRANSFER BANK' : 'TUNAI / CASH',
                'refNo' => $validCount === 1 ? $first->code : "VCH-KNS-{$first->id} ({$validCount} pcs)",
                'materialTransaction' => null,
            ];
        }

        return null;
    }

    private function querySystemVouchers(Carbon $startDate, Carbon $endDate)
    {
        return Voucher::with('profile')
            ->whereNull('reseller_id')
            ->whereNull('kasbon_paid_at')
            ->where(function ($q) {
                $q->whereNull('is_free')->orWhere('is_free', false);
            })
            ->where(function ($q) {
                $q->whereNull('payment_method')
                  ->orWhereNotIn('payment_method', ['balance', 'kasbon', 'free', 'payment_gateway', 'consignment']);
            })
            ->whereDoesntHave('profile', function ($p) {
                $p->where('is_customer_free', true);
            })
            ->whereNotNull('used_at')
            ->whereBetween('used_at', [$startDate, $endDate]);
    }

    private function querySettledDirectKasbonVouchers(Carbon $startDate, Carbon $endDate)
    {
        return Voucher::with('profile')
            ->whereNull('kasbon_invoice_id')
            ->whereNotNull('kasbon_paid_at')
            ->whereIn('payment_method', ['cash', 'transfer'])
            ->where(function ($q) {
                $q->whereNull('is_free')->orWhere('is_free', false);
            })
            ->whereDoesntHave('profile', function ($p) {
                $p->where('is_customer_free', true);
            })
            ->whereBetween('kasbon_paid_at', [$startDate, $endDate]);
    }

    private function queryPaidHotspotOrders(Carbon $startDate, Carbon $endDate)
    {
        $query = HotspotVoucherOrder::query()
            ->where('status', 'paid')
            ->where(function ($q) use ($startDate, $endDate) {
                $q->whereBetween('paid_at', [$startDate, $endDate])
                  ->orWhere(function ($q2) use ($startDate, $endDate) {
                      $q2->whereNull('paid_at')
                         ->whereBetween('updated_at', [$startDate, $endDate]);
                  });
            });

        (new CompanyScope())->apply($query, $query->getModel());

        return $query;
    }

    private function queryDirectCashResellerVouchers(Carbon $startDate, Carbon $endDate)
    {
        return Voucher::with('profile')
            ->whereNotNull('reseller_id')
            ->where('payment_method', 'cash')
            ->whereNull('kasbon_invoice_id')
            ->whereNull('kasbon_paid_at')
            ->where(function ($q) {
                $q->whereNull('is_free')->orWhere('is_free', false);
            })
            ->whereDoesntHave('profile', function ($p) {
                $p->where('is_customer_free', true);
            })
            ->whereBetween('created_at', [$startDate, $endDate]);
    }

    private function queryConsignmentSettlements(Carbon $startDate, Carbon $endDate)
    {
        $query = ConsignmentSettlement::query()
            ->whereBetween('settled_at', [$startDate, $endDate]);

        if ($this->hasConsignmentSettlementStatusColumn()) {
            $query->where('status', 'verified');
        }

        return $query;
    }

    private function querySettledConsignmentVouchers(Carbon $startDate, Carbon $endDate)
    {
        return Voucher::with('profile')
            ->whereNotNull('reseller_id')
            ->where('payment_method', 'consignment')
            ->whereNotNull('consignment_settled_at')
            ->where(function ($q) {
                $q->whereNull('is_free')->orWhere('is_free', false);
            })
            ->whereDoesntHave('profile', function ($p) {
                $p->where('is_customer_free', true);
            })
            ->whereBetween('consignment_settled_at', [$startDate, $endDate]);
    }

    private function resolveSystemVoucherAmount(Voucher $v): float
    {
        $sell = $v->sell_price !== null ? (float) $v->sell_price : (float) ($v->profile?->price ?? 0);
        return max(0.0, $sell);
    }

    private function resolveHotspotOrderAmount(HotspotVoucherOrder $order): float
    {
        $subtotal = (float) ($order->subtotal ?? 0);
        if ($subtotal > 0) {
            return $subtotal;
        }
        return max(0.0, (float) ($order->unit_price ?? 0) * max(1, (int) ($order->quantity ?? 1)));
    }

    private function resolveCashResellerNetAmount(Voucher $v): float
    {
        $sell = $v->sell_price !== null ? (float) $v->sell_price : (float) ($v->profile?->price ?? 0);
        $fee = (float) ($v->fee_reseller ?? 0);
        return max(0.0, $sell - $fee);
    }

    private function resolveSettledKasbonAmount(Voucher $v): float
    {
        if (!empty($v->reseller_id)) {
            return $this->resolveCashResellerNetAmount($v);
        }
        return $this->resolveSystemVoucherAmount($v);
    }
}
