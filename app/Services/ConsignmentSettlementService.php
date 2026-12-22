<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ConsignmentSettlement;
use App\Models\Reseller;
use App\Models\User;
use App\Models\Voucher;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ConsignmentSettlementService
{
    /**
     * Proses penerimaan setoran konsinyasi (baik Bayar Lunas maupun Bayar Sebagian / Cicilan)
     * dengan alokasi FIFO ke voucher konsinyasi terjual dan pencatatan atomic ke `consignment_settlements`.
     *
     * @return array{
     *     success: bool,
     *     message: string,
     *     settlement?: ConsignmentSettlement,
     *     amount?: float,
     *     remaining_after?: float,
     *     is_partial?: bool,
     *     touched_count?: int,
     *     fully_settled_count?: int
     * }
     */
    public function settle(
        Reseller $reseller,
        ?User $actor,
        string $channel,
        Carbon $settledAt,
        ?float $requestedAmount = null,
        ?int $profileId = null,
        ?string $notes = null,
        string $sourceLabel = 'Penagihan Reseller'
    ): array {
        $reseller->loadMissing(['customer:id,company_id,name', 'user:id,company_id,name']);
        $companyId = (int) ($reseller->company_id ?: ($reseller->customer?->company_id ?: ($reseller->user?->company_id ?: 1)));
        $cleanNotes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;

        $errorMsg = null;
        $settlement = null;
        $payAmount = 0.0;
        $remainingAfter = 0.0;
        $isPartial = false;
        $touchedCount = 0;
        $fullySettledCount = 0;

        DB::transaction(function () use (
            $reseller,
            $actor,
            $companyId,
            $channel,
            $settledAt,
            $requestedAmount,
            $profileId,
            $cleanNotes,
            &$errorMsg,
            &$settlement,
            &$payAmount,
            &$remainingAfter,
            &$isPartial,
            &$touchedCount,
            &$fullySettledCount
        ) {
            $query = Voucher::query()
                ->with('profile')
                ->where('reseller_id', $reseller->id)
                ->where('payment_method', 'consignment')
                ->where(function ($q) {
                    $q->where('status', 'used')
                      ->orWhereNotNull('used_at');
                })
                ->whereNull('consignment_settled_at')
                ->where(function ($q) {
                    $q->whereNull('is_free')->orWhere('is_free', false);
                })
                ->orderByRaw('CASE WHEN used_at IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('used_at', 'asc')
                ->orderBy('id', 'asc')
                ->lockForUpdate();

            if ($profileId) {
                $query->where('voucher_profile_id', $profileId);
            }

            $vouchers = $query->get();
            if ($vouchers->isEmpty()) {
                $errorMsg = 'Tidak ada sisa setoran konsinyasi terjual yang belum disetor untuk reseller ini.';
                return;
            }

            $eligible = [];
            $totalRemaining = 0.0;
            foreach ($vouchers as $v) {
                $sell = $v->sell_price !== null ? (float) $v->sell_price : (float) ($v->profile?->price ?? 0);
                $fee = $v->fee_reseller !== null ? (float) $v->fee_reseller : (float) ($v->profile?->fee_reseller ?? 0);
                $net = max(0.0, round($sell - $fee, 2));
                $paid = max(0.0, round((float) ($v->consignment_paid_amount ?? 0), 2));
                $rem = max(0.0, round($net - $paid, 2));
                if ($rem > 0.009) {
                    $eligible[] = [
                        'voucher' => $v,
                        'net' => $net,
                        'paid' => $paid,
                        'rem' => $rem,
                    ];
                    $totalRemaining = round($totalRemaining + $rem, 2);
                }
            }

            if ($totalRemaining <= 0.009 || empty($eligible)) {
                $errorMsg = 'Tidak ada sisa setoran konsinyasi terjual yang belum disetor untuk reseller ini.';
                return;
            }

            if ($requestedAmount !== null) {
                $candidate = round((float) $requestedAmount, 2);
                if ($candidate <= 0) {
                    $errorMsg = 'Nominal setoran harus lebih dari Rp 0.';
                    return;
                }
                if ($candidate > $totalRemaining + 0.01) {
                    $errorMsg = 'Nominal setoran (Rp ' . number_format($candidate, 0, ',', '.')
                        . ') melebihi sisa wajib setor konsinyasi (Rp ' . number_format($totalRemaining, 0, ',', '.') . ').';
                    return;
                }
                $payAmount = min($candidate, $totalRemaining);
            } else {
                $payAmount = $totalRemaining;
            }

            // Alokasi FIFO nominal setoran ke voucher-voucher terjual yang belum lunas
            $leftToAllocate = $payAmount;
            $nowTs = now();

            foreach ($eligible as $item) {
                if ($leftToAllocate <= 0.009) {
                    break;
                }
                /** @var Voucher $v */
                $v = $item['voucher'];
                $net = $item['net'];
                $paid = $item['paid'];
                $rem = $item['rem'];

                $alloc = round(min($rem, $leftToAllocate), 2);
                $newPaid = round($paid + $alloc, 2);
                $isNowFullySettled = ($newPaid >= $net - 0.01);

                $updatePayload = [
                    'consignment_paid_amount' => $isNowFullySettled ? $net : $newPaid,
                    'consignment_settlement_channel' => $channel,
                    'consignment_settled_by' => $actor?->id,
                    'consignment_settlement_notes' => $cleanNotes,
                    'updated_at' => $nowTs,
                ];
                if ($isNowFullySettled) {
                    $updatePayload['consignment_settled_at'] = $settledAt;
                    $fullySettledCount++;
                }

                Voucher::withoutEvents(function () use ($v, $updatePayload) {
                    Voucher::whereKey($v->id)->update($updatePayload);
                });

                $leftToAllocate = round($leftToAllocate - $alloc, 2);
                $touchedCount++;
            }

            $remainingAfter = max(0.0, round($totalRemaining - $payAmount, 2));
            $isPartial = $remainingAfter > 0.01;

            $settlement = ConsignmentSettlement::create([
                'company_id' => $companyId,
                'reseller_id' => $reseller->id,
                'voucher_profile_id' => $profileId,
                'amount' => $payAmount,
                'payment_channel' => $channel,
                'settled_at' => $settledAt,
                'settled_by' => $actor?->id,
                'voucher_count' => $touchedCount,
                'is_partial' => $isPartial,
                'remaining_after' => $remainingAfter,
                'notes' => $cleanNotes,
            ]);
        });

        if ($errorMsg !== null || !$settlement) {
            return [
                'success' => false,
                'message' => $errorMsg ?: 'Gagal memproses setoran konsinyasi.',
            ];
        }

        $resellerName = $reseller->customer?->name
            ?? $reseller->outlet_name
            ?? $reseller->user?->name
            ?? ('Reseller #' . $reseller->id);
        $channelLabel = $channel === 'transfer' ? 'Transfer Bank' : 'Tunai / Cash';
        $modeLabel = $isPartial ? 'Bayar Sebagian' : 'Lunas';

        try {
            AuditLog::createLog(
                $isPartial ? 'Setoran Konsinyasi (Bayar Sebagian)' : 'Setoran Konsinyasi Voucher',
                'Reseller',
                $reseller->id,
                'unsettled',
                $isPartial ? 'partial' : 'settled',
                "Terima setoran konsinyasi [{$modeLabel}] ({$sourceLabel}) {$resellerName}: Rp "
                    . number_format($payAmount, 0, ',', '.')
                    . " via {$channelLabel} ({$touchedCount} voucher"
                    . ($isPartial ? ', sisa Rp ' . number_format($remainingAfter, 0, ',', '.') : ', LUNAS')
                    . ')' . ($cleanNotes ? " - {$cleanNotes}" : '')
            );
        } catch (\Throwable $e) {
            // Non-blocking audit log
        }

        $msg = $isPartial
            ? "Setoran konsinyasi (Bayar Sebagian) {$resellerName} sebesar Rp "
                . number_format($payAmount, 0, ',', '.')
                . " via {$channelLabel} berhasil dicatat & masuk Buku Kas Umum. Sisa wajib setor: Rp "
                . number_format($remainingAfter, 0, ',', '.') . '.'
            : "Setoran konsinyasi (Lunas) {$resellerName} sebesar Rp "
                . number_format($payAmount, 0, ',', '.')
                . " ({$touchedCount} voucher via {$channelLabel}) berhasil dicatat & masuk Buku Kas Umum.";

        return [
            'success' => true,
            'message' => $msg,
            'settlement' => $settlement,
            'amount' => $payAmount,
            'remaining_after' => $remainingAfter,
            'is_partial' => $isPartial,
            'touched_count' => $touchedCount,
            'fully_settled_count' => $fullySettledCount,
        ];
    }
}
