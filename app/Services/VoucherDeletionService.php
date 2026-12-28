<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Radius\RadAcct;
use App\Models\Reseller;
use App\Models\ResellerTransaction;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class VoucherDeletionService
{
    public function __construct(protected RadiusService $radius)
    {
    }

    public function isExternalActor(?User $user, string $portal = ''): bool
    {
        if (!$user) {
            return true;
        }

        $role = strtolower(trim((string) ($user->role ?? '')));
        $externalRoles = ['reseller', 'biller', 'customer', 'pelanggan', 'affiliate', 'mitra'];

        if (in_array(strtolower($portal), ['reseller', 'customer', 'affiliate'], true)) {
            return true;
        }

        if (in_array($role, $externalRoles, true)) {
            return true;
        }

        return method_exists($user, 'hasAnyRole') && $user->hasAnyRole($externalRoles);
    }

    /**
     * Cek apakah voucher sudah pernah memiliki sesi pemakaian di jaringan/RADIUS (anti-fraud refund).
     */
    public function hasRadiusUsageHistory(Voucher $voucher, ?bool &$verificationFailed = null): bool
    {
        $verificationFailed = false;

        if ($voucher->used_at !== null || in_array((string) $voucher->status, ['used', 'expired'], true)) {
            return true;
        }

        if (!$this->radius->enabled()) {
            return false;
        }

        $targets = array_values(array_unique(array_filter([
            strtolower(trim((string) ($voucher->username ?? ''))),
            strtolower(trim((string) ($voucher->code ?? ''))),
        ])));

        if (empty($targets)) {
            return false;
        }

        try {
            if (!Schema::connection('radius')->hasTable('radacct')) {
                return false;
            }

            $query = RadAcct::query()
                ->whereIn(DB::raw('LOWER(TRIM(username))'), $targets);

            // Untuk voucher hasil perpanjangan yang memakai username lama, hanya hitung sesi setelah voucher perpanjangan dibuat
            if (!empty($voucher->renewed_from_id) && $voucher->created_at) {
                $query->where('acctstarttime', '>=', $voucher->created_at->format('Y-m-d H:i:s'));
            }

            return $query->exists();
        } catch (\Throwable $e) {
            $verificationFailed = true;
            Log::warning("[VoucherDeletionService] Gagal verifikasi radacct untuk voucher {$voucher->code}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Hitung modal reseller yang berhak dikembalikan (hanya jika voucher valid dibatalkan & belum pernah dipakai).
     */
    public function calculateEligibleBalanceRefund(Voucher $voucher): float
    {
        if (empty($voucher->reseller_id)) {
            return 0.0;
        }

        if ($voucher->is_free || $voucher->is_renewal_archive) {
            return 0.0;
        }

        if ((string) $voucher->payment_method !== 'balance') {
            return 0.0;
        }

        if ((string) $voucher->status !== 'available' || $voucher->used_at !== null) {
            return 0.0;
        }

        // Voucher kasbon / payment gateway tidak boleh mengembalikan saldo dompet reseller
        if (!empty($voucher->kasbon_invoice_id)) {
            return 0.0;
        }

        $verifyFailed = false;
        if ($this->hasRadiusUsageHistory($voucher, $verifyFailed) || $verifyFailed) {
            return 0.0;
        }

        $sellPrice = (float) ($voucher->sell_price ?? 0);
        $feeReseller = (float) ($voucher->fee_reseller ?? 0);

        return max(0.0, $sellPrice - $feeReseller);
    }

    /**
     * Validasi apakah user boleh menghapus voucher target sesuai aturan pengaman saldo & status pemakaian.
     */
    public function validateDeletable(Voucher $voucher, ?User $user, string $portal = ''): ?string
    {
        if ((string) $voucher->payment_method === 'consignment') {
            if ($voucher->consignment_settled_at !== null || (float) ($voucher->consignment_paid_amount ?? 0) > 0) {
                return "Voucher konsinyasi {$voucher->code} sudah memiliki setoran ke ISP sehingga tidak dapat dihapus demi akurasi Buku Kas.";
            }
            if (($voucher->status === 'used' || $voucher->used_at !== null)
                && !empty($voucher->reseller_id)
                && Schema::hasTable('consignment_settlements')
                && Schema::hasColumn('consignment_settlements', 'status')
            ) {
                $hasPending = \App\Models\ConsignmentSettlement::withoutGlobalScopes()
                    ->where('reseller_id', $voucher->reseller_id)
                    ->where('status', 'pending')
                    ->where(function ($q) use ($voucher) {
                        $q->whereNull('voucher_profile_id')
                          ->orWhere('voucher_profile_id', $voucher->voucher_profile_id);
                    })
                    ->exists();
                if ($hasPending) {
                    return "Voucher konsinyasi {$voucher->code} tidak dapat dihapus karena masih ada setoran konsinyasi berstatus Menunggu Validasi untuk reseller ini.";
                }
            }
            if ($voucher->status === 'used' || $voucher->used_at !== null) {
                return "Voucher konsinyasi {$voucher->code} sudah terpakai/terjual sehingga memiliki kewajiban setor ke ISP dan tidak dapat dihapus.";
            }
        }

        if ((string) $voucher->payment_method === 'kasbon' && $voucher->kasbon_paid_at === null && !empty($voucher->kasbon_invoice_id)) {
            $hasBillingPayments = \App\Models\Invoice::withoutGlobalScopes()
                ->whereKey($voucher->kasbon_invoice_id)
                ->whereHas('payments', fn ($pq) => $pq->whereIn('status', ['pending', 'verified']))
                ->exists();
            if ($hasBillingPayments) {
                return "Voucher kasbon {$voucher->code} sudah memiliki setoran Menunggu Validasi / cicilan di Penagihan Kasbon sehingga tidak dapat dihapus langsung.";
            }
        }

        if (!$this->isExternalActor($user, $portal)) {
            return null;
        }

        if ((string) $voucher->payment_method === 'consignment') {
            return "Voucher konsinyasi {$voucher->code} hanya dapat dibatalkan/dihapus oleh Admin Kantor.";
        }

        if ((string) $voucher->status === 'used') {
            return "Voucher {$voucher->code} berstatus sudah/sedang dipakai sehingga tidak dapat dihapus oleh reseller. Gunakan aksi Nonaktifkan atau Kick Sesi.";
        }

        if ((string) $voucher->payment_method === 'kasbon' && $voucher->kasbon_paid_at === null) {
            return "Voucher kasbon {$voucher->code} yang belum lunas tidak dapat dihapus oleh reseller. Hubungi Admin jika ada pembatalan.";
        }

        $verifyFailed = false;
        $hasUsage = $this->hasRadiusUsageHistory($voucher, $verifyFailed);
        if ((string) $voucher->status === 'available' && ($hasUsage || $verifyFailed)) {
            if ($verifyFailed) {
                return "Tidak dapat memverifikasi riwayat pemakaian RADIUS untuk voucher {$voucher->code} saat ini. Penghapusan diblokir demi keamanan saldo.";
            }
            return "Voucher {$voucher->code} sudah memiliki riwayat sesi pemakaian di jaringan sehingga tidak dapat dihapus atau dikembalikan saldonya.";
        }

        return null;
    }

    /**
     * Hapus voucher secara aman (atomic + lockForUpdate), kembalikan saldo modal reseller bila memenuhi syarat,
     * serta putus koneksi & hapus user di RADIUS.
     *
     * Jika $skipProtected = true (mode Bersihkan / Hapus Massal), voucher yang dilindungi (mis. konsinyasi sudah
     * terjual/disetor atau kasbon sedang divalidasi) otomatis dilewati agar voucher lain tetap berhasil dihapus.
     *
     * @return array{success: bool, message: string, deleted_count: int, skipped_count: int, refunded_count: int, total_refunded: float}
     */
    public function deleteVouchers(Collection $vouchers, ?User $user, string $portal = '', bool $skipProtected = false): array
    {
        if ($vouchers->isEmpty()) {
            return [
                'success' => false,
                'message' => 'Tidak ada voucher yang dapat dihapus.',
                'deleted_count' => 0,
                'skipped_count' => 0,
                'refunded_count' => 0,
                'total_refunded' => 0.0,
            ];
        }

        $candidateVouchers = collect();
        $skippedCount = 0;
        $firstSkippedReason = null;

        foreach ($vouchers as $voucher) {
            if ($error = $this->validateDeletable($voucher, $user, $portal)) {
                if (!$skipProtected) {
                    return [
                        'success' => false,
                        'message' => $error,
                        'deleted_count' => 0,
                        'skipped_count' => 0,
                        'refunded_count' => 0,
                        'total_refunded' => 0.0,
                    ];
                }
                $skippedCount++;
                if ($firstSkippedReason === null) {
                    $firstSkippedReason = $error;
                }
                continue;
            }
            $candidateVouchers->push($voucher);
        }

        if ($candidateVouchers->isEmpty()) {
            $allSkippedMsg = $skippedCount === 1 && $firstSkippedReason
                ? $firstSkippedReason
                : "Tidak ada voucher yang dapat dihapus. Seluruh {$skippedCount} voucher yang dipilih dilindungi (konsinyasi terjual/setoran aktif) demi akurasi Buku Kas.";

            return [
                'success' => false,
                'message' => $allSkippedMsg,
                'deleted_count' => 0,
                'skipped_count' => $skippedCount,
                'refunded_count' => 0,
                'total_refunded' => 0.0,
            ];
        }

        $deletedCount = 0;
        $refundedCount = 0;
        $totalRefunded = 0.0;
        $deletedTargets = [];
        $affectedUnpaidKasbonInvoiceIds = [];
        $lockedError = null;

        try {
            DB::transaction(function () use ($candidateVouchers, $user, $portal, $skipProtected, &$deletedCount, &$skippedCount, &$firstSkippedReason, &$refundedCount, &$totalRefunded, &$deletedTargets, &$affectedUnpaidKasbonInvoiceIds, &$lockedError) {
                foreach ($candidateVouchers as $v) {
                    $locked = Voucher::withoutGlobalScopes()
                        ->whereKey($v->getKey())
                        ->lockForUpdate()
                        ->first();

                    if (!$locked) {
                        continue;
                    }

                    if ($err = $this->validateDeletable($locked, $user, $portal)) {
                        if ($skipProtected) {
                            $skippedCount++;
                            if ($firstSkippedReason === null) {
                                $firstSkippedReason = $err;
                            }
                            continue;
                        }
                        $lockedError = $err;
                        throw new \RuntimeException($err);
                    }

                if ((string) $locked->payment_method === 'kasbon' && $locked->kasbon_paid_at === null && !empty($locked->kasbon_invoice_id)) {
                    $affectedUnpaidKasbonInvoiceIds[(int) $locked->kasbon_invoice_id] = true;
                }

                $refundAmount = $this->calculateEligibleBalanceRefund($locked);
                $refundRefId = 'VOUCHER-REFUND-' . $locked->id;

                if ($refundAmount > 0 && !ResellerTransaction::where('reference_id', $refundRefId)->exists()) {
                    $reseller = Reseller::withoutGlobalScopes()
                        ->whereKey($locked->reseller_id)
                        ->lockForUpdate()
                        ->first();

                    if ($reseller) {
                        $reseller->balance = (float) $reseller->balance + $refundAmount;
                        $reseller->save();

                        ResellerTransaction::create([
                            'reseller_id' => $reseller->id,
                            'type' => 'credit',
                            'amount' => $refundAmount,
                            'description' => "Pengembalian Saldo Otomatis (Hapus Voucher Batal {$locked->code})",
                            'reference_id' => $refundRefId,
                        ]);

                        $refundedCount++;
                        $totalRefunded += $refundAmount;
                    }
                }

                $deletedTargets[] = [
                    'voucher' => $locked,
                    'id' => $locked->id,
                    'code' => $locked->code,
                    'username' => $locked->username ?: $locked->code,
                    'reseller_id' => $locked->reseller_id,
                    'profile_id' => $locked->voucher_profile_id,
                    'payment_method' => $locked->payment_method,
                    'status' => $locked->status,
                    'refunded' => $refundAmount,
                ];

                // Hindari dobel removeUser pada observer saat bulk, karena pembersihan RADIUS dijalankan setelah commit
                Voucher::withoutEvents(function () use ($locked) {
                    $locked->delete();
                });

                $deletedCount++;
            }

            foreach (array_keys($affectedUnpaidKasbonInvoiceIds) as $invId) {
                $inv = \App\Models\Invoice::withoutGlobalScopes()->lockForUpdate()->find((int) $invId);
                if (!$inv || $inv->status !== 'unpaid' || $inv->payments()->exists()) {
                    continue;
                }

                $remainingVouchers = Voucher::withoutGlobalScopes()
                    ->with('profile')
                    ->where('kasbon_invoice_id', $inv->id)
                    ->where('payment_method', 'kasbon')
                    ->whereNull('kasbon_paid_at')
                    ->get();

                if ($remainingVouchers->isEmpty()) {
                    $inv->delete();
                } else {
                    $recomputedAmount = $remainingVouchers->sum(function (Voucher $rv) {
                        $sell = (float) (($rv->sell_price !== null && (float) $rv->sell_price > 0) ? $rv->sell_price : ($rv->profile?->price ?? 0));
                        $fee = (float) ($rv->fee_reseller ?? ($rv->profile?->fee_reseller ?? 0));
                        return $rv->reseller_id ? max(0.0, $sell - $fee) : max(0.0, $sell);
                    });
                    $inv->amount = (int) round($recomputedAmount);
                    $inv->save();
                }
            }
            });
        } catch (\RuntimeException $e) {
            if ($lockedError !== null) {
                return [
                    'success' => false,
                    'message' => $lockedError,
                    'deleted_count' => 0,
                    'skipped_count' => $skippedCount,
                    'refunded_count' => 0,
                    'total_refunded' => 0.0,
                ];
            }
            throw $e;
        }

        if ($deletedCount === 0 && $skippedCount > 0) {
            $allSkippedMsg = $skippedCount === 1 && $firstSkippedReason
                ? $firstSkippedReason
                : "Tidak ada voucher yang dapat dihapus. Seluruh {$skippedCount} voucher yang dipilih dilindungi (konsinyasi terjual/setoran aktif) demi akurasi Buku Kas.";

            return [
                'success' => false,
                'message' => $allSkippedMsg,
                'deleted_count' => 0,
                'skipped_count' => $skippedCount,
                'refunded_count' => 0,
                'total_refunded' => 0.0,
            ];
        }

        if ($deletedCount > 0 && $this->radius->enabled()) {
            foreach ($deletedTargets as $item) {
                $uname = $item['username'];
                if (!$uname) {
                    continue;
                }
                try {
                    if (!$this->radius->isProtectedCustomerCredentialForVoucher($item['voucher'], $uname)) {
                        $this->radius->disconnect($uname);
                        $this->radius->removeUser($uname);
                    }
                } catch (\Throwable $e) {
                    Log::warning("[VoucherDeletionService] RADIUS cleanup warning for {$uname}: " . $e->getMessage());
                }
            }
        }

        if ($deletedCount > 0) {
            Log::info('[VoucherDeletionService] Deleted vouchers safely', [
                'actor_user_id' => $user?->id,
                'portal' => $portal,
                'deleted_count' => $deletedCount,
                'refunded_count' => $refundedCount,
                'total_refunded' => $totalRefunded,
            ]);

            if (Schema::hasTable('audit_logs')) {
                $codes = array_values(array_filter(array_map(fn ($t) => $t['code'] ?? null, $deletedTargets)));
                $resellerIds = array_values(array_unique(array_filter(array_map(fn ($t) => $t['reseller_id'] ?? null, $deletedTargets))));
                $paymentMethods = array_values(array_unique(array_filter(array_map(fn ($t) => $t['payment_method'] ?? null, $deletedTargets))));
                $statuses = array_values(array_unique(array_filter(array_map(fn ($t) => $t['status'] ?? null, $deletedTargets))));

                AuditLog::createLog(
                    'Hapus Voucher',
                    Voucher::class,
                    [
                        'deleted_count' => $deletedCount,
                        'codes_sample' => array_slice($codes, 0, 25),
                        'reseller_ids' => $resellerIds,
                        'payment_methods' => $paymentMethods,
                        'statuses' => $statuses,
                    ],
                    'deleted',
                    ($deletedCount === 1
                        ? "Hapus voucher {$deletedTargets[0]['code']}"
                        : "Hapus {$deletedCount} voucher (" . implode(', ', array_slice($codes, 0, 8)) . ($deletedCount > 8 ? ', ...' : '') . ')')
                    . ($totalRefunded > 0 ? ' | Refund saldo: Rp ' . number_format($totalRefunded, 0, ',', '.') : '')
                );
            }
        }

        $msg = $deletedCount === 1
            ? "Voucher {$deletedTargets[0]['code']} berhasil dihapus."
            : "{$deletedCount} Voucher berhasil dihapus.";

        if ($refundedCount > 0 && $totalRefunded > 0) {
            $msg .= ' Saldo modal Rp ' . number_format($totalRefunded, 0, ',', '.')
                . " ({$refundedCount} voucher batal) telah dikembalikan ke dompet reseller.";
        }

        if ($skippedCount > 0) {
            $msg .= " ({$skippedCount} voucher lainnya otomatis dilewati karena dilindungi — konsinyasi/setoran aktif demi akurasi Buku Kas).";
        }

        return [
            'success' => true,
            'message' => $msg,
            'deleted_count' => $deletedCount,
            'skipped_count' => $skippedCount,
            'refunded_count' => $refundedCount,
            'total_refunded' => $totalRefunded,
        ];
    }
}
