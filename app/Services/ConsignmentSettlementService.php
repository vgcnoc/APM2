<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ConsignmentSettlement;
use App\Models\Incentive;
use App\Models\Reseller;
use App\Models\User;
use App\Models\Voucher;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ConsignmentSettlementService
{
    /**
     * Proses penerimaan setoran konsinyasi (baik Bayar Lunas maupun Bayar Sebagian / Cicilan).
     * - Jika `$isDirectPayment === false`: status `pending` (Menunggu Validasi di Pelunasan Reseller,
     *   voucher belum dimutasi & BELUM masuk Buku Kas Umum, namun sisa tagihan efektif langsung terkunci).
     * - Jika `$isDirectPayment === true` (khusus Admin/Keuangan bayar langsung di kantor):
     *   langsung `verified`, alokasi FIFO ke voucher terjual, dan langsung masuk Buku Kas Umum (BKM-VCS).
     */
    public function settle(
        Reseller $reseller,
        ?User $actor,
        string $channel,
        Carbon $settledAt,
        ?float $requestedAmount = null,
        ?int $profileId = null,
        ?string $notes = null,
        string $sourceLabel = 'Penagihan Reseller',
        bool $isDirectPayment = false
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
            $isDirectPayment,
            &$errorMsg,
            &$settlement,
            &$payAmount,
            &$remainingAfter,
            &$isPartial,
            &$touchedCount,
            &$fullySettledCount
        ) {
            [$eligible, $totalVoucherRemaining] = $this->loadEligibleVouchersForUpdate($reseller->id, $profileId);

            if ($totalVoucherRemaining <= 0.009 || empty($eligible)) {
                $errorMsg = 'Tidak ada sisa setoran konsinyasi terjual yang belum disetor untuk reseller ini.';
                return;
            }

            // Kunci seluruh setoran konsinyasi pending milik reseller agar tidak terjadi double-collect!
            $pendingQuery = ConsignmentSettlement::query()
                ->where('reseller_id', $reseller->id)
                ->where('status', 'pending')
                ->lockForUpdate();

            if ($profileId) {
                $pendingQuery->where(function ($q) use ($profileId) {
                    $q->whereNull('voucher_profile_id')
                      ->orWhere('voucher_profile_id', $profileId);
                });
            }
            $pendingAmount = round((float) $pendingQuery->sum('amount'), 2);
            $effectiveRemaining = max(0.0, round($totalVoucherRemaining - $pendingAmount, 2));

            if ($effectiveRemaining <= 0.009) {
                $errorMsg = $pendingAmount > 0
                    ? 'Seluruh sisa setoran konsinyasi (Rp ' . number_format($pendingAmount, 0, ',', '.') . ') sedang menunggu validasi keuangan di menu Pelunasan Reseller.'
                    : 'Tidak ada sisa setoran konsinyasi terjual yang belum disetor untuk reseller ini.';
                return;
            }

            if ($requestedAmount !== null) {
                $candidate = round((float) $requestedAmount, 2);
                if ($candidate <= 0) {
                    $errorMsg = 'Nominal setoran harus lebih dari Rp 0.';
                    return;
                }
                if ($candidate > $effectiveRemaining + 0.01) {
                    $msg = 'Nominal setoran (Rp ' . number_format($candidate, 0, ',', '.')
                        . ') melebihi sisa wajib setor yang dapat diterima (Rp ' . number_format($effectiveRemaining, 0, ',', '.') . ').';
                    if ($pendingAmount > 0) {
                        $msg .= ' Ada setoran pending Rp ' . number_format($pendingAmount, 0, ',', '.') . ' menunggu validasi.';
                    }
                    $errorMsg = $msg;
                    return;
                }
                $payAmount = min($candidate, $effectiveRemaining);
            } else {
                $payAmount = $effectiveRemaining;
            }

            $remainingAfter = max(0.0, round($effectiveRemaining - $payAmount, 2));
            $isPartial = $remainingAfter > 0.01;

            if ($isDirectPayment) {
                $allocResult = $this->applyFifoAllocation($eligible, $payAmount, $channel, $settledAt, $actor?->id, $cleanNotes);
                $touchedCount = $allocResult['touched_count'];
                $fullySettledCount = $allocResult['fully_settled_count'];

                $settlement = ConsignmentSettlement::create([
                    'company_id' => $companyId,
                    'reseller_id' => $reseller->id,
                    'voucher_profile_id' => $profileId,
                    'amount' => $payAmount,
                    'payment_channel' => $channel,
                    'status' => 'verified',
                    'settled_at' => $settledAt,
                    'settled_by' => $actor?->id,
                    'verified_at' => now(),
                    'verified_by' => $actor?->id,
                    'voucher_count' => $touchedCount,
                    'is_partial' => $isPartial,
                    'remaining_after' => $remainingAfter,
                    'allocations' => $allocResult['allocations'],
                    'notes' => $cleanNotes,
                ]);
            } else {
                // Pending: voucher belum dilunasi & belum masuk Buku Kas Umum sampai divalidasi di Pelunasan Reseller
                $touchedCount = count($eligible);
                $settlement = ConsignmentSettlement::create([
                    'company_id' => $companyId,
                    'reseller_id' => $reseller->id,
                    'voucher_profile_id' => $profileId,
                    'amount' => $payAmount,
                    'payment_channel' => $channel,
                    'status' => 'pending',
                    'settled_at' => $settledAt,
                    'settled_by' => $actor?->id,
                    'verified_at' => null,
                    'verified_by' => null,
                    'voucher_count' => $touchedCount,
                    'is_partial' => $isPartial,
                    'remaining_after' => $remainingAfter,
                    'allocations' => null,
                    'notes' => $cleanNotes,
                ]);
            }
        });

        if ($errorMsg !== null || !$settlement) {
            return [
                'success' => false,
                'message' => $errorMsg ?: 'Gagal memproses setoran konsinyasi.',
            ];
        }

        $resellerName = $this->resolveResellerName($reseller);
        $channelLabel = $channel === 'transfer' ? 'Transfer Bank' : 'Tunai / Cash';
        $modeLabel = $isPartial ? 'Bayar Sebagian' : 'Lunas';

        try {
            AuditLog::createLog(
                $isDirectPayment
                    ? ($isPartial ? 'Setoran Konsinyasi Langsung (Sebagian)' : 'Setoran Konsinyasi Langsung')
                    : ($isPartial ? 'Terima Setoran Konsinyasi Pending (Sebagian)' : 'Terima Setoran Konsinyasi Pending'),
                'Reseller',
                $reseller->id,
                'unsettled',
                $isDirectPayment ? ($isPartial ? 'partial_verified' : 'verified') : 'pending',
                "Terima setoran konsinyasi [{$modeLabel}] ({$sourceLabel}) {$resellerName}: Rp "
                    . number_format($payAmount, 0, ',', '.')
                    . " via {$channelLabel} [status: " . ($isDirectPayment ? 'verified' : 'pending') . ']'
                    . ($isPartial ? ', sisa Rp ' . number_format($remainingAfter, 0, ',', '.') : ', LUNAS')
                    . ($cleanNotes ? " - {$cleanNotes}" : '')
            );
        } catch (\Throwable $e) {
            // Non-blocking audit log
        }

        if ($isDirectPayment) {
            $msg = $isPartial
                ? "Setoran konsinyasi langsung di kantor (Bayar Sebagian) {$resellerName} sebesar Rp "
                    . number_format($payAmount, 0, ',', '.')
                    . " via {$channelLabel} berhasil divalidasi & masuk Buku Kas Umum. Sisa wajib setor: Rp "
                    . number_format($remainingAfter, 0, ',', '.') . '.'
                : "Setoran konsinyasi langsung di kantor (Lunas) {$resellerName} sebesar Rp "
                    . number_format($payAmount, 0, ',', '.')
                    . " ({$touchedCount} voucher via {$channelLabel}) berhasil divalidasi & masuk Buku Kas Umum.";
        } else {
            $msg = "Penerimaan setoran konsinyasi ({$modeLabel}) {$resellerName} sebesar Rp "
                . number_format($payAmount, 0, ',', '.')
                . " via {$channelLabel} berhasil dicatat. Menunggu validasi keuangan di menu Pelunasan Reseller.";
        }

        return [
            'success' => true,
            'message' => $msg,
            'settlement' => $settlement,
            'status' => $settlement->status,
            'amount' => $payAmount,
            'remaining_after' => $remainingAfter,
            'is_partial' => $isPartial,
            'touched_count' => $touchedCount,
            'fully_settled_count' => $fullySettledCount,
        ];
    }

    /**
     * Validasi / setujui setoran konsinyasi berstatus `pending` dari menu Pelunasan Reseller.
     * Menjalankan alokasi FIFO ke voucher konsinyasi terjual dan langsung memasukkannya ke Buku Kas Umum (BKM-VCS).
     */
    public function approve(ConsignmentSettlement $settlement, ?User $approver): array
    {
        $errorMsg = null;
        $updated = null;
        $touchedCount = 0;
        $remainingAfter = 0.0;
        $isPartial = false;

        DB::transaction(function () use (
            $settlement,
            $approver,
            &$errorMsg,
            &$updated,
            &$touchedCount,
            &$remainingAfter,
            &$isPartial
        ) {
            $locked = ConsignmentSettlement::with(['reseller.customer', 'reseller.user', 'settler'])
                ->whereKey($settlement->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (($locked->status ?? 'verified') !== 'pending') {
                $errorMsg = 'Setoran konsinyasi ini sudah tidak berstatus menunggu validasi.';
                return;
            }

            $payAmount = round((float) $locked->amount, 2);
            [$eligible, $totalVoucherRemaining] = $this->loadEligibleVouchersForUpdate(
                (int) $locked->reseller_id,
                $locked->voucher_profile_id ? (int) $locked->voucher_profile_id : null
            );

            if ($totalVoucherRemaining + 0.01 < $payAmount) {
                $errorMsg = 'Gagal validasi: Nominal setoran (Rp ' . number_format($payAmount, 0, ',', '.')
                    . ') melebihi sisa wajib setor konsinyasi saat ini (Rp ' . number_format($totalVoucherRemaining, 0, ',', '.') . ').';
                return;
            }

            $allocResult = $this->applyFifoAllocation(
                $eligible,
                $payAmount,
                (string) ($locked->payment_channel ?: 'cash'),
                $locked->settled_at ? Carbon::parse($locked->settled_at) : now(),
                $approver?->id ?? $locked->settled_by,
                $locked->notes
            );

            $touchedCount = $allocResult['touched_count'];
            $remainingAfter = max(0.0, round($totalVoucherRemaining - $payAmount, 2));
            $isPartial = $remainingAfter > 0.01;

            $locked->update([
                'status' => 'verified',
                'verified_at' => now(),
                'verified_by' => $approver?->id,
                'voucher_count' => $touchedCount,
                'is_partial' => $isPartial,
                'remaining_after' => $remainingAfter,
                'allocations' => $allocResult['allocations'],
            ]);

            // Auto insentif kolektor (idempoten, identik dengan alur Pelunasan Kasbon)
            $collector = $locked->settler;
            $collectorId = $locked->settled_by;
            $refId = 'consignment_settlement_' . $locked->id;
            if ($collector
                && (float) ($collector->incentive_rate ?? 0) > 0
                && $collectorId
                && Schema::hasColumn('incentives', 'user_id')
                && !Incentive::where('reference_id', $refId)->exists()
            ) {
                Incentive::create([
                    'user_id' => $collectorId,
                    'amount' => $collector->incentive_rate,
                    'type' => 'auto',
                    'description' => 'Insentif penagihan Konsinyasi Reseller: VCH-KNS-' . str_pad((string) $locked->id, 5, '0', STR_PAD_LEFT),
                    'reference_id' => $refId,
                    'incentive_date' => now(),
                    'status' => 'pending',
                ]);
            }

            $updated = $locked->fresh(['reseller.customer', 'reseller.user', 'settler', 'verifier']);
        });

        if ($errorMsg !== null || !$updated) {
            return [
                'success' => false,
                'message' => $errorMsg ?: 'Gagal menyetujui setoran konsinyasi.',
            ];
        }

        $resellerName = $updated->reseller ? $this->resolveResellerName($updated->reseller) : ('Reseller #' . $updated->reseller_id);
        $amount = (float) $updated->amount;

        try {
            AuditLog::createLog(
                'Setujui Pelunasan Konsinyasi Reseller',
                $updated,
                'pending',
                'verified',
                "Setoran konsinyasi {$resellerName} (VCH-KNS-" . str_pad((string) $updated->id, 5, '0', STR_PAD_LEFT)
                    . ') sebesar Rp ' . number_format($amount, 0, ',', '.')
                    . ' divalidasi oleh ' . ($approver?->name ?? 'Admin')
                    . ($isPartial ? ' [Sisa: Rp ' . number_format($remainingAfter, 0, ',', '.') . ']' : ' [LUNAS]')
            );
        } catch (\Throwable $e) {
            // Non-blocking audit log
        }

        return [
            'success' => true,
            'message' => 'Setoran konsinyasi ' . $resellerName . ' sebesar Rp ' . number_format($amount, 0, ',', '.')
                . ' berhasil divalidasi & masuk Buku Kas Umum (BKM-VCS).',
            'settlement' => $updated,
        ];
    }

    /**
     * Batalkan / Rollback setoran konsinyasi (baik yang masih `pending` maupun yang sudah `verified`).
     * Jika sudah `verified`, membalikkan secara presisi alokasi `consignment_paid_amount` & `consignment_settled_at`
     * pada voucher terkait dan langsung mengeluarkannya dari Buku Kas Umum.
     */
    public function cancel(ConsignmentSettlement $settlement, ?User $actor): array
    {
        $errorMsg = null;
        $amount = 0.0;
        $wasVerified = false;
        $resellerName = '';
        $settlementId = $settlement->id;
        $resellerId = (int) $settlement->reseller_id;

        DB::transaction(function () use (
            $settlement,
            &$errorMsg,
            &$amount,
            &$wasVerified,
            &$resellerName
        ) {
            $locked = ConsignmentSettlement::with(['reseller.customer', 'reseller.user'])
                ->whereKey($settlement->id)
                ->lockForUpdate()
                ->first();

            if (!$locked) {
                $errorMsg = 'Data setoran konsinyasi tidak ditemukan.';
                return;
            }

            $amount = round((float) $locked->amount, 2);
            $wasVerified = ($locked->status ?? 'verified') === 'verified';
            $resellerName = $locked->reseller ? $this->resolveResellerName($locked->reseller) : ('Reseller #' . $locked->reseller_id);

            // Hapus insentif auto pending jika pernah dibuat
            if (Schema::hasTable('incentives')) {
                Incentive::where('reference_id', 'consignment_settlement_' . $locked->id)
                    ->where('status', 'pending')
                    ->delete();
            }

            if ($wasVerified) {
                $this->reverseVoucherAllocations($locked);
            }

            $locked->delete();
        });

        if ($errorMsg !== null) {
            return [
                'success' => false,
                'message' => $errorMsg,
            ];
        }

        try {
            AuditLog::createLog(
                'Batalkan Setoran Konsinyasi Reseller',
                'Reseller',
                $resellerId,
                $wasVerified ? 'verified' : 'pending',
                'cancelled',
                "Setoran konsinyasi {$resellerName} (VCH-KNS-" . str_pad((string) $settlementId, 5, '0', STR_PAD_LEFT)
                    . ') sebesar Rp ' . number_format($amount, 0, ',', '.')
                    . ' dibatalkan oleh ' . ($actor?->name ?? 'Admin')
                    . ($wasVerified ? ' [Alokasi voucher & Buku Kas dikembalikan]' : ' [Antrean pending dihapus]')
            );
        } catch (\Throwable $e) {
            // Non-blocking audit log
        }

        return [
            'success' => true,
            'message' => 'Setoran konsinyasi ' . $resellerName . ' sebesar Rp ' . number_format($amount, 0, ',', '.')
                . ' berhasil dibatalkan' . ($wasVerified ? ' dan sisa kewajiban setor dikembalikan.' : '.'),
        ];
    }

    /**
     * Ambil seluruh voucher konsinyasi terjual yang masih memiliki sisa wajib setor (dikunci untuk update FIFO).
     *
     * @return array{0: array<int, array{voucher: Voucher, net: float, paid: float, rem: float}>, 1: float}
     */
    private function loadEligibleVouchersForUpdate(int $resellerId, ?int $profileId): array
    {
        $query = Voucher::query()
            ->with('profile')
            ->where('reseller_id', $resellerId)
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
        $eligible = [];
        $totalRemaining = 0.0;

        foreach ($vouchers as $v) {
            $net = $this->calcVoucherNet($v);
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

        return [$eligible, $totalRemaining];
    }

    /**
     * Terapkan alokasi FIFO ke daftar voucher eligible dan kembalikan detail alokasi untuk audit & rollback presisi.
     *
     * @param  array<int, array{voucher: Voucher, net: float, paid: float, rem: float}>  $eligible
     * @return array{allocations: array<int, array{voucher_id: int, amount: float}>, touched_count: int, fully_settled_count: int}
     */
    private function applyFifoAllocation(
        array $eligible,
        float $payAmount,
        string $channel,
        Carbon $settledAt,
        ?int $actorId,
        ?string $cleanNotes
    ): array {
        $leftToAllocate = $payAmount;
        $nowTs = now();
        $allocations = [];
        $touchedCount = 0;
        $fullySettledCount = 0;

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
                'consignment_settled_by' => $actorId,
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

            $allocations[] = [
                'voucher_id' => (int) $v->id,
                'amount' => $alloc,
            ];
            $leftToAllocate = round($leftToAllocate - $alloc, 2);
            $touchedCount++;
        }

        return [
            'allocations' => $allocations,
            'touched_count' => $touchedCount,
            'fully_settled_count' => $fullySettledCount,
        ];
    }

    /**
     * Balikkan alokasi pembayaran voucher saat setoran `verified` dibatalkan/di-rollback.
     */
    private function reverseVoucherAllocations(ConsignmentSettlement $settlement): void
    {
        $nowTs = now();
        $allocs = is_array($settlement->allocations) ? $settlement->allocations : [];

        if (!empty($allocs)) {
            $voucherIds = array_values(array_unique(array_filter(array_map(
                fn ($a) => isset($a['voucher_id']) ? (int) $a['voucher_id'] : 0,
                $allocs
            ))));
            $vouchersById = Voucher::withoutGlobalScopes()
                ->with('profile')
                ->whereIn('id', $voucherIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($allocs as $a) {
                $vid = (int) ($a['voucher_id'] ?? 0);
                $revAmt = round((float) ($a['amount'] ?? 0), 2);
                if ($vid <= 0 || $revAmt <= 0.009) {
                    continue;
                }
                /** @var Voucher|null $v */
                $v = $vouchersById->get($vid);
                if (!$v) {
                    continue;
                }
                $net = $this->calcVoucherNet($v);
                $currentPaid = $v->consignment_settled_at !== null
                    ? max($net, round((float) ($v->consignment_paid_amount ?? 0), 2))
                    : round((float) ($v->consignment_paid_amount ?? 0), 2);
                $newPaid = max(0.0, round($currentPaid - $revAmt, 2));

                $payload = [
                    'consignment_paid_amount' => $newPaid,
                    'updated_at' => $nowTs,
                ];
                if ($newPaid < $net - 0.01) {
                    $payload['consignment_settled_at'] = null;
                }

                Voucher::withoutEvents(function () use ($v, $payload) {
                    Voucher::whereKey($v->id)->update($payload);
                });
            }

            return;
        }

        // Fallback LIFO untuk data lama sebelum kolom `allocations` tersedia
        $leftToReverse = round((float) $settlement->amount, 2);
        $vQuery = Voucher::withoutGlobalScopes()
            ->with('profile')
            ->where('reseller_id', $settlement->reseller_id)
            ->where('payment_method', 'consignment')
            ->where(function ($q) {
                $q->whereNotNull('consignment_settled_at')
                  ->orWhere('consignment_paid_amount', '>', 0);
            })
            ->orderByDesc('consignment_settled_at')
            ->orderByDesc('id')
            ->lockForUpdate();

        if ($settlement->voucher_profile_id) {
            $vQuery->where('voucher_profile_id', $settlement->voucher_profile_id);
        }

        foreach ($vQuery->get() as $v) {
            if ($leftToReverse <= 0.009) {
                break;
            }
            $net = $this->calcVoucherNet($v);
            $currentPaid = $v->consignment_settled_at !== null
                ? $net
                : max(0.0, round((float) ($v->consignment_paid_amount ?? 0), 2));
            if ($currentPaid <= 0.009) {
                continue;
            }
            $deduct = round(min($currentPaid, $leftToReverse), 2);
            $newPaid = max(0.0, round($currentPaid - $deduct, 2));

            $payload = [
                'consignment_paid_amount' => $newPaid,
                'updated_at' => $nowTs,
            ];
            if ($newPaid < $net - 0.01) {
                $payload['consignment_settled_at'] = null;
            }

            Voucher::withoutEvents(function () use ($v, $payload) {
                Voucher::whereKey($v->id)->update($payload);
            });

            $leftToReverse = round($leftToReverse - $deduct, 2);
        }
    }

    private function calcVoucherNet(Voucher $v): float
    {
        $sell = $v->sell_price !== null ? (float) $v->sell_price : (float) ($v->profile?->price ?? 0);
        $fee = $v->fee_reseller !== null ? (float) $v->fee_reseller : (float) ($v->profile?->fee_reseller ?? 0);
        return max(0.0, round($sell - $fee, 2));
    }

    private function resolveResellerName(Reseller $reseller): string
    {
        return $reseller->customer?->name
            ?? $reseller->outlet_name
            ?? $reseller->user?->name
            ?? ('Reseller #' . $reseller->id);
    }
}
