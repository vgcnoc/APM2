<?php

namespace App\Support;

use App\Models\Reseller;
use App\Models\ResellerBalanceRequest;
use App\Models\ResellerTransaction;
use App\Models\Setting;
use App\Models\VoucherProfile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Kebijakan Terpusat Minimal Isi Saldo & Sebutan Status untuk 4 Jenis Akun Mitra:
 *  1. `reseller`        -> Reseller Voucher  (regular, voucher saja)          default Rp 20.000
 *  2. `biller`          -> Loket Biller      (regular, tagihan saja)          default Rp 200.000
 *  3. `biller_reseller` -> Biller + Reseller (regular, tagihan + voucher)     default Rp 300.000
 *  4. `master_biller`   -> Master Biller     (master, distributor P2P)        default Rp 1.000.000
 *
 * Satu sumber kebenaran (Single Source of Truth) untuk Pengaturan Reseller, Pendaftaran Mandiri,
 * Syarat & Ketentuan, Validasi Payment Gateway, Portal Mitra (Header/Dashboard/Biller/Billing),
 * dan Panel Admin (Data Reseller & Riwayat Saldo).
 */
class ResellerDepositPolicy
{
    public const TYPE_RESELLER = 'reseller';
    public const TYPE_BILLER = 'biller';
    public const TYPE_BILLER_RESELLER = 'biller_reseller';
    public const TYPE_MASTER_BILLER = 'master_biller';

    public const DEFAULT_RESELLER_MIN = 20000;
    public const DEFAULT_BILLER_REGULAR_MIN = 200000;
    public const DEFAULT_BILLER_RESELLER_MIN = 300000;
    public const DEFAULT_MASTER_BILLER_MIN = 1000000;
    public const DEFAULT_MASTER_BILLER_REPEAT_MIN = 700000;

    public const DEFAULT_LABEL_RESELLER = 'Reseller Voucher';
    public const DEFAULT_LABEL_BILLER = 'Loket Biller';
    public const DEFAULT_LABEL_BILLER_RESELLER = 'Biller + Reseller';
    public const DEFAULT_LABEL_MASTER_BILLER = 'Master Biller';

    private static function resolveCompanyId(?Reseller $reseller = null, ?int $companyId = null): ?int
    {
        if ($companyId !== null && $companyId > 0) {
            return $companyId;
        }
        if ($reseller && !empty($reseller->company_id)) {
            return (int) $reseller->company_id;
        }

        return null;
    }

    private static function getSetting(string $key, $default = null, ?int $companyId = null)
    {
        return Setting::forCompany($companyId, $key, $default);
    }

    public static function getResellerMinDeposit(?int $companyId = null): int
    {
        return max(0, (int) self::getSetting('reseller_min_deposit', self::DEFAULT_RESELLER_MIN, $companyId));
    }

    public static function getBillerRegularMinDeposit(?int $companyId = null): int
    {
        return max(0, (int) self::getSetting('biller_regular_min_deposit', self::DEFAULT_BILLER_REGULAR_MIN, $companyId));
    }

    public static function getBillerResellerMinDeposit(?int $companyId = null): int
    {
        return max(0, (int) self::getSetting('biller_reseller_min_deposit', self::DEFAULT_BILLER_RESELLER_MIN, $companyId));
    }

    public static function getMasterBillerMinDeposit(?int $companyId = null): int
    {
        $biller = self::getSetting('biller_min_deposit', null, $companyId);
        if ($biller !== null && $biller !== '') {
            return max(0, (int) $biller);
        }

        $legacyMaster = self::getSetting('master_reseller_min_deposit', null, $companyId);
        if ($legacyMaster !== null && $legacyMaster !== '') {
            return max(0, (int) $legacyMaster);
        }

        return self::DEFAULT_MASTER_BILLER_MIN;
    }

    /**
     * Minimal isi saldo lanjutan (top-up ke-2 dan seterusnya) khusus Master Biller.
     */
    public static function getMasterBillerRepeatMinDeposit(?int $companyId = null): int
    {
        $repeat = self::getSetting('master_biller_repeat_min_deposit', null, $companyId);
        if ($repeat !== null && $repeat !== '') {
            return max(0, (int) $repeat);
        }

        return self::DEFAULT_MASTER_BILLER_REPEAT_MIN;
    }

    /**
     * Naikkan versi cache metadata auth Inertia agar UI mitra langsung melihat perubahan batas minimal top-up.
     */
    public static function invalidateInertiaResellerMetaCache(): void
    {
        try {
            if (!Cache::has('inertia_rbac_ver')) {
                Cache::forever('inertia_rbac_ver', 2);
            } else {
                Cache::increment('inertia_rbac_ver');
            }
        } catch (\Throwable $e) {
            // Abaikan bila driver cache tidak mendukung increment
        }
    }

    /**
     * Cek secara akurat apakah Master Biller sudah pernah menyelesaikan minimal 1 pengisian saldo awal.
     * Menutup celah bypass: permintaan pending/ditolak/unpaid PG tidak dihitung.
     */
    public static function hasCompletedMasterBillerInitialDeposit(
        ?Reseller $reseller,
        ?int $excludeBalanceRequestId = null,
        ?int $companyId = null
    ): bool {
        if (!$reseller || !$reseller->isMaster()) {
            return false;
        }

        $cid = self::resolveCompanyId($reseller, $companyId);

        $initialMin = self::getMasterBillerMinDeposit($cid);

        // 1. Cek apakah ada permintaan isi saldo (ResellerBalanceRequest) yang sudah APPROVED dan memenuhi minimal awal
        try {
            if (Schema::hasTable('reseller_balance_requests')) {
                $reqQuery = ResellerBalanceRequest::withoutGlobalScopes()
                    ->where('reseller_id', $reseller->id)
                    ->where('status', 'approved')
                    ->where('amount', '>=', max(1, $initialMin));

                if ($excludeBalanceRequestId !== null && $excludeBalanceRequestId > 0) {
                    $reqQuery->where('id', '!=', $excludeBalanceRequestId);
                }

                if ($reqQuery->exists()) {
                    return true;
                }
            }
        } catch (\Throwable $e) {
            // Lanjutkan pemeriksaan sumber lain bila tabel belum siap pada konteks tes minimal
        }

        // 2. Cek apakah ada mutasi kredit top-up saldo yang sah dengan nominal >= minimal awal (PG/INIT/ADJ/TOPUP)
        try {
            if (Schema::hasTable('reseller_transactions')) {
                $txQuery = ResellerTransaction::withoutGlobalScopes()
                    ->where('reseller_id', $reseller->id)
                    ->where('type', 'credit')
                    ->where('amount', '>=', max(1, $initialMin))
                    ->where(function ($q) {
                        $q->whereNull('reference_id')
                          ->orWhere(function ($qRef) {
                              $qRef->where('reference_id', 'not like', 'OVR-%')
                                   ->where('reference_id', 'not like', 'TRF-FEE-%')
                                   ->where('reference_id', 'not like', 'REFUND-%')
                                   ->where('reference_id', 'not like', 'CORR-%')
                                   ->where('reference_id', 'not like', 'COMMISSION-%');
                          });
                    })
                    ->where(function ($q) {
                        $q->whereNull('description')
                          ->orWhere(function ($qDesc) {
                              $qDesc->where('description', 'not like', 'Override%')
                                    ->where('description', 'not like', 'Royalti%')
                                    ->where('description', 'not like', 'Bonus Transfer%')
                                    ->where('description', 'not like', 'Pengembalian%')
                                    ->where('description', 'not like', 'Refund%');
                          });
                    });

                if ($excludeBalanceRequestId !== null && $excludeBalanceRequestId > 0) {
                    $txQuery->where(function ($qEx) use ($excludeBalanceRequestId) {
                        $qEx->whereNull('reference_id')
                            ->orWhereNotIn('reference_id', [
                                'TOPUP-' . $excludeBalanceRequestId,
                                'REQ-' . $excludeBalanceRequestId,
                            ]);
                    });
                }

                if ($txQuery->exists()) {
                    return true;
                }
            }
        } catch (\Throwable $e) {
            // Abaikan bila tabel belum siap pada konteks tes minimal
        }

        // 3. Fallback untuk Master Biller lama yang dibuat dengan saldo awal >= minimal awal tanpa riwayat mutasi
        if ($excludeBalanceRequestId === null) {
            if ($initialMin > 0 && (float) ($reseller->balance ?? 0) >= $initialMin) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ringkasan status & tahap minimal isi saldo Master Biller (awal vs selanjutnya).
     *
     * @return array<string, mixed>
     */
    public static function getMasterBillerDepositMeta(
        ?Reseller $reseller,
        ?int $companyId = null,
        ?int $excludeBalanceRequestId = null
    ): array {
        $cid = self::resolveCompanyId($reseller, $companyId);
        $initialMin = self::getMasterBillerMinDeposit($cid);
        $repeatMin = self::getMasterBillerRepeatMinDeposit($cid);
        $isMaster = $reseller && $reseller->isMaster();

        if (!$isMaster) {
            $stdMin = self::getEffectiveTopUpMin($reseller, $cid, $excludeBalanceRequestId);
            return [
                'is_master' => false,
                'initial_min_deposit' => $stdMin,
                'repeat_min_deposit' => $stdMin,
                'has_completed_initial_deposit' => false,
                'deposit_stage' => 'standard',
                'effective_min_deposit' => $stdMin,
            ];
        }

        $hasInitial = self::hasCompletedMasterBillerInitialDeposit($reseller, $excludeBalanceRequestId, $cid);
        $effectiveMin = max(1000, $hasInitial ? $repeatMin : $initialMin);

        return [
            'is_master' => true,
            'initial_min_deposit' => max(1000, $initialMin),
            'repeat_min_deposit' => max(1000, $repeatMin),
            'has_completed_initial_deposit' => $hasInitial,
            'deposit_stage' => $hasInitial ? 'repeat' : 'initial',
            'effective_min_deposit' => $effectiveMin,
        ];
    }

    public static function getLabel(string $type, ?int $companyId = null): string
    {
        $map = [
            self::TYPE_RESELLER => ['partner_label_reseller', self::DEFAULT_LABEL_RESELLER],
            self::TYPE_BILLER => ['partner_label_biller', self::DEFAULT_LABEL_BILLER],
            self::TYPE_BILLER_RESELLER => ['partner_label_biller_reseller', self::DEFAULT_LABEL_BILLER_RESELLER],
            self::TYPE_MASTER_BILLER => ['partner_label_master_biller', self::DEFAULT_LABEL_MASTER_BILLER],
        ];
        if (!isset($map[$type])) {
            return self::DEFAULT_LABEL_RESELLER;
        }
        [$key, $default] = $map[$type];
        $val = trim((string) self::getSetting($key, $default, $companyId));
        return $val !== '' ? $val : $default;
    }

    public static function getAllLabels(?int $companyId = null): array
    {
        return [
            self::TYPE_RESELLER => self::getLabel(self::TYPE_RESELLER, $companyId),
            self::TYPE_BILLER => self::getLabel(self::TYPE_BILLER, $companyId),
            self::TYPE_BILLER_RESELLER => self::getLabel(self::TYPE_BILLER_RESELLER, $companyId),
            self::TYPE_MASTER_BILLER => self::getLabel(self::TYPE_MASTER_BILLER, $companyId),
        ];
    }

    public static function getAllMinDeposits(?int $companyId = null): array
    {
        return [
            self::TYPE_RESELLER => self::getResellerMinDeposit($companyId),
            self::TYPE_BILLER => self::getBillerRegularMinDeposit($companyId),
            self::TYPE_BILLER_RESELLER => self::getBillerResellerMinDeposit($companyId),
            self::TYPE_MASTER_BILLER => self::getMasterBillerMinDeposit($companyId),
        ];
    }

    /**
     * Paket konfigurasi lengkap ke-4 jenis akun mitra untuk Frontend & Controller.
     */
    public static function getAllTypesConfig(?int $companyId = null): array
    {
        $rMin = self::getResellerMinDeposit($companyId);
        $bMin = self::getBillerRegularMinDeposit($companyId);
        $brMin = self::getBillerResellerMinDeposit($companyId);
        $mMin = self::getMasterBillerMinDeposit($companyId);
        $mRepeatMin = self::getMasterBillerRepeatMinDeposit($companyId);

        return [
            self::TYPE_RESELLER => [
                'type' => self::TYPE_RESELLER,
                'tier' => 'regular',
                'can_pay_bills' => false,
                'can_sell_vouchers' => true,
                'label' => self::getLabel(self::TYPE_RESELLER, $companyId),
                'min_deposit' => $rMin,
                'min_deposit_formatted' => 'Rp ' . number_format($rMin, 0, ',', '.'),
                'presets' => self::getPresetAmounts(false, $rMin),
                'description' => 'Fokus penjualan & cetak voucher WiFi hotspot eceran.',
            ],
            self::TYPE_BILLER => [
                'type' => self::TYPE_BILLER,
                'tier' => 'regular',
                'can_pay_bills' => true,
                'can_sell_vouchers' => false,
                'label' => self::getLabel(self::TYPE_BILLER, $companyId),
                'min_deposit' => $bMin,
                'min_deposit_formatted' => 'Rp ' . number_format($bMin, 0, ',', '.'),
                'presets' => self::getPresetAmounts(false, $bMin),
                'description' => 'Loket resmi pembayaran tagihan internet bulanan pelanggan.',
            ],
            self::TYPE_BILLER_RESELLER => [
                'type' => self::TYPE_BILLER_RESELLER,
                'tier' => 'regular',
                'can_pay_bills' => true,
                'can_sell_vouchers' => true,
                'label' => self::getLabel(self::TYPE_BILLER_RESELLER),
                'min_deposit' => $brMin,
                'min_deposit_formatted' => 'Rp ' . number_format($brMin, 0, ',', '.'),
                'presets' => self::getPresetAmounts(false, $brMin),
                'description' => 'Layanan lengkap: loket bayar tagihan bulanan + penjualan voucher hotspot.',
            ],
            self::TYPE_MASTER_BILLER => [
                'type' => self::TYPE_MASTER_BILLER,
                'tier' => 'master',
                'can_pay_bills' => true,
                'can_sell_vouchers' => true,
                'label' => self::getLabel(self::TYPE_MASTER_BILLER, $companyId),
                'min_deposit' => $mMin,
                'min_deposit_formatted' => 'Rp ' . number_format($mMin, 0, ',', '.'),
                'repeat_min_deposit' => $mRepeatMin,
                'repeat_min_deposit_formatted' => 'Rp ' . number_format($mRepeatMin, 0, ',', '.'),
                'presets' => self::getPresetAmounts(true, $mMin),
                'description' => 'Distributor wilayah, transfer saldo P2P ke loket binaan & royalti pasif (awal min. Rp ' . number_format($mMin, 0, ',', '.') . ', selanjutnya min. Rp ' . number_format($mRepeatMin, 0, ',', '.') . ').',
            ],
        ];
    }

    /**
     * Tentukan salah satu dari 4 jenis akun mitra dari kombinasi (tier, can_pay_bills, can_sell_vouchers).
     */
    public static function resolveTypeFromFlags(?string $tier, bool $canPayBills, bool $canSellVouchers): string
    {
        if (strtolower((string) $tier) === 'master') {
            return self::TYPE_MASTER_BILLER;
        }
        if ($canPayBills && $canSellVouchers) {
            return self::TYPE_BILLER_RESELLER;
        }
        if ($canPayBills) {
            return self::TYPE_BILLER;
        }
        return self::TYPE_RESELLER;
    }

    /**
     * Tentukan jenis akun mitra dari instance model Reseller.
     */
    public static function resolvePartnerType(?Reseller $reseller): string
    {
        if (!$reseller) {
            return self::TYPE_RESELLER;
        }

        return self::resolveTypeFromFlags(
            $reseller->tier,
            $reseller->canPayBills(),
            $reseller->canSellVouchers()
        );
    }

    /**
     * Sebutan status mitra aktif (mengikuti pengaturan custom Admin di Pengaturan Reseller).
     */
    public static function resolvePartnerLabel(?Reseller $reseller, ?int $companyId = null): string
    {
        $cid = self::resolveCompanyId($reseller, $companyId);
        return self::getLabel(self::resolvePartnerType($reseller), $cid);
    }

    /**
     * Ambil minimal isi saldo berdasarkan tipe akun (1 dari 4 tipe).
     */
    public static function getMinDepositForType(string $type, ?int $companyId = null): int
    {
        return match ($type) {
            self::TYPE_MASTER_BILLER => self::getMasterBillerMinDeposit($companyId),
            self::TYPE_BILLER_RESELLER => self::getBillerResellerMinDeposit($companyId),
            self::TYPE_BILLER => self::getBillerRegularMinDeposit($companyId),
            default => self::getResellerMinDeposit($companyId),
        };
    }

    /**
     * Ambil minimal isi saldo berdasarkan kombinasi tier + fitur (atau default global bila flag null).
     */
    public static function getMinDepositForTier(?string $tier, ?bool $canPayBills = null, ?bool $canSellVouchers = null, ?int $companyId = null): int
    {
        if (strtolower((string) $tier) === 'master') {
            return self::getMasterBillerMinDeposit($companyId);
        }
        $pay = $canPayBills ?? (bool) ((int) self::getSetting('reseller_feature_billing_enabled', '1', $companyId));
        $vch = $canSellVouchers ?? (bool) ((int) self::getSetting('reseller_feature_vouchers_enabled', '0', $companyId));
        return self::getMinDepositForType(self::resolveTypeFromFlags($tier, $pay, $vch), $companyId);
    }

    /**
     * Ambil minimal isi saldo aktual untuk instance model Reseller (memperhitungkan 4 jenis akun & tahap awal/selanjutnya Master Biller).
     */
    public static function getMinDepositForReseller(
        ?Reseller $reseller,
        ?int $companyId = null,
        ?int $excludeBalanceRequestId = null
    ): int {
        $cid = self::resolveCompanyId($reseller, $companyId);
        if ($reseller && $reseller->isMaster()) {
            return self::hasCompletedMasterBillerInitialDeposit($reseller, $excludeBalanceRequestId, $cid)
                ? self::getMasterBillerRepeatMinDeposit($cid)
                : self::getMasterBillerMinDeposit($cid);
        }

        return self::getMinDepositForType(self::resolvePartnerType($reseller), $cid);
    }

    /**
     * Batas minimal top-up online via Payment Gateway (floor Rp 1.000 agar valid di gateway).
     */
    public static function getEffectiveTopUpMin(
        ?Reseller $reseller,
        ?int $companyId = null,
        ?int $excludeBalanceRequestId = null
    ): int {
        return max(1000, self::getMinDepositForReseller($reseller, $companyId, $excludeBalanceRequestId));
    }

    /**
     * Bangun pesan penolakan nominal di bawah minimal yang informatif (menjelaskan tahap awal vs selanjutnya untuk Master Biller).
     */
    public static function buildBelowMinMessage(
        ?Reseller $reseller,
        ?int $companyId = null,
        ?int $excludeBalanceRequestId = null,
        bool $isCorrection = false
    ): string {
        $cid = self::resolveCompanyId($reseller, $companyId);
        $partnerLabel = self::resolvePartnerLabel($reseller, $cid);
        $minDeposit = self::getEffectiveTopUpMin($reseller, $cid, $excludeBalanceRequestId);
        $minFmt = 'Rp ' . number_format($minDeposit, 0, ',', '.');
        $prefix = $isCorrection ? 'Nominal koreksi ditolak!' : 'Nominal ditolak!';

        if ($reseller && $reseller->isMaster()) {
            $meta = self::getMasterBillerDepositMeta($reseller, $cid, $excludeBalanceRequestId);
            $initFmt = 'Rp ' . number_format($meta['initial_min_deposit'], 0, ',', '.');
            $repFmt = 'Rp ' . number_format($meta['repeat_min_deposit'], 0, ',', '.');

            if ($meta['has_completed_initial_deposit']) {
                return "{$prefix} Minimal isi saldo selanjutnya untuk {$partnerLabel} adalah {$minFmt} (isi saldo awal {$initFmt} sudah terpenuhi).";
            }

            return "{$prefix} Minimal isi saldo awal untuk {$partnerLabel} adalah {$minFmt} (pengisian selanjutnya minimal {$repFmt}).";
        }

        return "{$prefix} Minimal pengisian saldo untuk {$partnerLabel} adalah {$minFmt}.";
    }

    /**
     * Batas maksimal top-up per transaksi (selalu >= minDeposit agar tidak pernah error validasi).
     */
    public static function getEffectiveTopUpMax(?Reseller $reseller): int
    {
        $isMaster = $reseller && $reseller->isMaster();
        $min = self::getEffectiveTopUpMin($reseller);
        $baseMax = $isMaster ? 50000000 : 10000000;

        return max($baseMax, $min * 5);
    }

    /**
     * Bangun daftar 6 tombol preset nominal cepat secara dinamis mengikuti minimal deposit aktif.
     *
     * @return int[]
     */
    public static function getPresetAmounts(bool $isMaster, ?int $minDeposit = null, ?int $maxDeposit = null): array
    {
        $min = max(1000, $minDeposit ?? ($isMaster ? self::getMasterBillerMinDeposit() : self::getResellerMinDeposit()));
        $max = max($min * 5, $maxDeposit ?? ($isMaster ? 50000000 : 10000000));

        $ladder = $isMaster
            ? [100000, 250000, 500000, 1000000, 1500000, 2000000, 3000000, 5000000, 10000000, 15000000, 25000000, 50000000]
            : [10000, 20000, 50000, 100000, 200000, 300000, 500000, 1000000, 2000000, 3000000, 5000000, 10000000];

        $presets = [$min];
        foreach ($ladder as $candidate) {
            if ($candidate > $min && $candidate <= $max) {
                $presets[] = $candidate;
            }
            if (count($presets) >= 6) {
                break;
            }
        }

        $multipliers = [2, 3, 5, 10, 15];
        foreach ($multipliers as $m) {
            if (count($presets) >= 6) {
                break;
            }
            $cand = $min * $m;
            if ($cand <= $max && !in_array($cand, $presets, true)) {
                $presets[] = $cand;
            }
        }

        $presets = array_values(array_unique($presets));
        sort($presets);

        return array_slice($presets, 0, 6);
    }

    /**
     * Teks default Syarat & Ketentuan Kemitraan dengan 4 nominal & 4 sebutan status dinamis.
     */
    public static function getDefaultTerms(
        ?int $resellerMin = null,
        ?int $billerRegularMin = null,
        ?int $billerResellerMin = null,
        ?int $masterBillerMin = null,
        ?array $labels = null,
        ?int $masterBillerRepeatMin = null
    ): string {
        $rMin = $resellerMin !== null ? max(0, $resellerMin) : self::getResellerMinDeposit();
        $bMin = $billerRegularMin !== null ? max(0, $billerRegularMin) : self::getBillerRegularMinDeposit();
        $brMin = $billerResellerMin !== null ? max(0, $billerResellerMin) : self::getBillerResellerMinDeposit();
        $mMin = $masterBillerMin !== null ? max(0, $masterBillerMin) : self::getMasterBillerMinDeposit();
        $mRepeatMin = $masterBillerRepeatMin !== null ? max(0, $masterBillerRepeatMin) : self::getMasterBillerRepeatMinDeposit();

        $lbl = array_merge(self::getAllLabels(), $labels ?? []);

        $rFmt = 'Rp ' . number_format($rMin, 0, ',', '.');
        $bFmt = 'Rp ' . number_format($bMin, 0, ',', '.');
        $brFmt = 'Rp ' . number_format($brMin, 0, ',', '.');
        $mFmt = 'Rp ' . number_format($mMin, 0, ',', '.');
        $mRepeatFmt = 'Rp ' . number_format($mRepeatMin, 0, ',', '.');

        return "1. Calon mitra wajib mengisi data identitas diri dan lokasi konter/toko/loket usaha secara benar dan valid.\n"
            . "2. Ketentuan minimal pengisian saldo modal berdasarkan jenis kemitraan:\n"
            . "   - {$lbl[self::TYPE_RESELLER]} (Voucher saja): minimal {$rFmt}.\n"
            . "   - {$lbl[self::TYPE_BILLER]} (Tagihan saja): minimal {$bFmt}.\n"
            . "   - {$lbl[self::TYPE_BILLER_RESELLER]} (Tagihan & Voucher): minimal {$brFmt}.\n"
            . "   - {$lbl[self::TYPE_MASTER_BILLER]} (Distributor & Loket Resmi): minimal awal {$mFmt} (isi saldo selanjutnya minimal {$mRepeatFmt}).\n"
            . "3. Setiap pendaftaran mandiri melalui sistem wajib melalui proses verifikasi dan persetujuan (approval) resmi dari Administrator.\n"
            . "4. Akun kemitraan bebas dari iuran bulanan dan saldo modal dapat langsung digunakan melayani transaksi setelah akun disetujui.\n"
            . "5. Mitra wajib menjaga kerahasiaan kredensial akun dan mematuhi etika operasional serta tarif resmi yang berlaku.";
    }

    /**
     * Sinkronkan nominal Rp (dan label) pada baris ketentuan minimal saldo di dalam teks Syarat & Ketentuan.
     */
    public static function syncTermsWithDeposits(
        ?string $terms,
        int $resellerMin,
        int $masterBillerMin,
        ?int $billerRegularMin = null,
        ?int $billerResellerMin = null,
        ?array $labels = null,
        ?int $masterBillerRepeatMin = null
    ): string {
        $bMin = $billerRegularMin ?? self::getBillerRegularMinDeposit();
        $brMin = $billerResellerMin ?? self::getBillerResellerMinDeposit();
        $mRepeatMin = $masterBillerRepeatMin ?? self::getMasterBillerRepeatMinDeposit();
        $lbl = array_merge(self::getAllLabels(), $labels ?? []);

        $raw = trim((string) ($terms ?? ''));
        if ($raw === '') {
            return self::getDefaultTerms($resellerMin, $bMin, $brMin, $masterBillerMin, $lbl, $mRepeatMin);
        }

        $rFmt = 'Rp ' . number_format(max(0, $resellerMin), 0, ',', '.');
        $bFmt = 'Rp ' . number_format(max(0, $bMin), 0, ',', '.');
        $brFmt = 'Rp ' . number_format(max(0, $brMin), 0, ',', '.');
        $mFmt = 'Rp ' . number_format(max(0, $masterBillerMin), 0, ',', '.');
        $mRepeatFmt = 'Rp ' . number_format(max(0, $mRepeatMin), 0, ',', '.');

        $rLabelLower = mb_strtolower($lbl[self::TYPE_RESELLER]);
        $bLabelLower = mb_strtolower($lbl[self::TYPE_BILLER]);
        $brLabelLower = mb_strtolower($lbl[self::TYPE_BILLER_RESELLER]);
        $mLabelLower = mb_strtolower($lbl[self::TYPE_MASTER_BILLER]);

        $lines = preg_split("/\r\n|\r|\n/", $raw);
        foreach ($lines as &$line) {
            $lower = mb_strtolower($line);
            $mentionsDeposit = str_contains($lower, 'saldo')
                || str_contains($lower, 'modal')
                || str_contains($lower, 'deposit')
                || str_contains($lower, 'minimal');

            if (!$mentionsDeposit || !preg_match('/Rp\s*[\d\.\,]+/i', $line)) {
                continue;
            }

            if (str_contains($lower, 'master') || str_contains($lower, $mLabelLower) || str_contains($lower, 'distributor')) {
                $rpIdx = 0;
                $line = (string) preg_replace_callback('/Rp\s*[\d\.\,]+/i', function () use (&$rpIdx, $mFmt, $mRepeatFmt) {
                    $rpIdx++;
                    return $rpIdx === 1 ? $mFmt : $mRepeatFmt;
                }, $line);
                if (!str_contains($lower, 'selanjutnya')) {
                    $line = preg_replace('/\.?\s*$/', '', $line) . " (isi saldo selanjutnya minimal {$mRepeatFmt}).";
                }
            } elseif (str_contains($lower, 'tagihan & voucher') || str_contains($lower, 'biller + reseller') || str_contains($lower, 'biller+reseller') || str_contains($lower, $brLabelLower)) {
                $line = preg_replace('/Rp\s*[\d\.\,]+/i', $brFmt, $line, 1);
            } elseif (str_contains($lower, 'tagihan saja') || str_contains($lower, 'loket biller') || str_contains($lower, $bLabelLower)) {
                $line = preg_replace('/Rp\s*[\d\.\,]+/i', $bFmt, $line, 1);
            } elseif (str_contains($lower, 'reseller') || str_contains($lower, 'voucher saja') || str_contains($lower, $rLabelLower)) {
                $line = preg_replace('/Rp\s*[\d\.\,]+/i', $rFmt, $line, 1);
            }
        }
        unset($line);

        return implode("\n", $lines);
    }

    /**
     * Default konfigurasi Fee Bonus Master Biller saat isi saldo (Transfer P2P) ke reseller & level bawahnya.
     */
    public const DEFAULT_MASTER_TRANSFER_FEE_ENABLED = true;
    public const DEFAULT_MASTER_TRANSFER_FEE_MODE = 'percent'; // 'percent' | 'fixed'
    public const DEFAULT_MASTER_TRANSFER_FEE_PERCENT = 1.0;    // 1%
    public const DEFAULT_MASTER_TRANSFER_FEE_FIXED = 1000;     // Rp 1.000
    public const DEFAULT_MASTER_TRANSFER_FEE_MAX = 0;          // 0 = tanpa batas maksimal

    /**
     * Ambil konfigurasi aktif Fee Bonus Isi Saldo Master Biller (Subsidi Perusahaan).
     *
     * @return array<string, mixed>
     */
    public static function getMasterTransferFeeConfig(?int $companyId = null): array
    {
        $enabled = (bool) ((int) self::getSetting('master_transfer_fee_enabled', self::DEFAULT_MASTER_TRANSFER_FEE_ENABLED ? '1' : '0', $companyId));
        $mode = (string) self::getSetting('master_transfer_fee_mode', self::DEFAULT_MASTER_TRANSFER_FEE_MODE, $companyId);
        if (!in_array($mode, ['percent', 'fixed'], true)) {
            $mode = self::DEFAULT_MASTER_TRANSFER_FEE_MODE;
        }

        $percent = max(0.0, min(50.0, (float) self::getSetting('master_transfer_fee_percent', (string) self::DEFAULT_MASTER_TRANSFER_FEE_PERCENT, $companyId)));
        $fixed = max(0, min(1000000, (int) self::getSetting('master_transfer_fee_fixed', (string) self::DEFAULT_MASTER_TRANSFER_FEE_FIXED, $companyId)));
        $maxFee = max(0, min(10000000, (int) self::getSetting('master_transfer_fee_max', (string) self::DEFAULT_MASTER_TRANSFER_FEE_MAX, $companyId)));

        $label = self::formatMasterTransferFeeLabel($enabled, $mode, $percent, $fixed);

        return [
            'enabled' => $enabled,
            'mode' => $mode,
            'percent' => $percent,
            'fixed' => $fixed,
            'max_fee' => $maxFee,
            'source' => 'subsidy',
            'label' => $label,
        ];
    }

    /**
     * Format label singkat fee isi saldo Master Biller untuk badge & deskripsi mutasi.
     */
    public static function formatMasterTransferFeeLabel(bool $enabled, string $mode, float $percent, int $fixed): string
    {
        if (!$enabled) {
            return 'Nonaktif';
        }

        if ($mode === 'fixed') {
            if ($fixed <= 0) {
                return 'Rp 0';
            }
            return 'Rp ' . number_format($fixed, 0, ',', '.') . '/Transfer';
        }

        $pctFormatted = rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.');
        return ($pctFormatted !== '' ? $pctFormatted : '0') . '%';
    }

    /**
     * Hitung nominal Fee Bonus Master Biller saat isi saldo ke reseller / level bawahnya.
     */
    public static function calculateMasterTransferFee(float $amount, ?array $config = null): float
    {
        $cfg = $config ?? self::getMasterTransferFeeConfig();
        if (empty($cfg['enabled']) || $amount <= 0) {
            return 0.0;
        }

        $mode = (string) ($cfg['mode'] ?? 'percent');
        if ($mode === 'fixed') {
            $fee = (float) max(0, (int) ($cfg['fixed'] ?? 0));
        } else {
            $pct = max(0.0, min(50.0, (float) ($cfg['percent'] ?? 0)));
            $fee = (float) round($amount * ($pct / 100));
        }

        $maxFee = max(0, (int) ($cfg['max_fee'] ?? 0));
        if ($maxFee > 0) {
            $fee = min($fee, (float) $maxFee);
        }

        return max(0.0, min($fee, $amount));
    }

    /**
     * Bangun payload Banner Auto Keuntungan Masing-Masing Akun Mitra.
     * 100% dinamis: otomatis mengikuti perubahan Pengaturan Reseller, Voucher, & Affiliate.
     *
     * @return array<string, mixed>
     */
    public static function getBenefitBannerConfig(?Reseller $reseller = null, ?int $companyId = null): array
    {
        $cid = self::resolveCompanyId($reseller, $companyId);
        $enabled = (bool) ((int) self::getSetting('partner_benefit_banner_enabled', '1', $cid));
        $promoText = trim((string) self::getSetting('partner_benefit_banner_promo', '', $cid));

        $types = self::getAllTypesConfig($cid);
        $transferFee = self::getMasterTransferFeeConfig($cid);

        // Fee Loket Pembayaran Bulanan
        $billerFeeMode = (string) self::getSetting('biller_fee_mode', 'potong_paket', $cid);
        if (!in_array($billerFeeMode, ['potong_paket', 'tambah_admin'], true)) {
            $billerFeeMode = 'potong_paket';
        }
        $billerDefaultFee = max(0, (int) self::getSetting('biller_default_package_fee', 2500, $cid));
        $billerAdminFee = max(0, (int) self::getSetting('biller_admin_fee', 2500, $cid));
        $effectiveBillerFee = $billerFeeMode === 'potong_paket' ? $billerDefaultFee : $billerAdminFee;
        $billerFeeDesc = $billerFeeMode === 'potong_paket'
            ? 'Dipotong dari harga paket (pelanggan bayar pas Rp 0 admin).'
            : 'Biaya admin tunai tambahan di loket dari pelanggan.';

        // Royalti Override Master Biller
        $overrideFee = ($reseller && $reseller->override_fee !== null)
            ? (int) round((float) $reseller->override_fee)
            : max(0, (int) round((float) self::getSetting('master_reseller_override_fee', 500, $cid)));

        // Rentang Margin Voucher Hotspot aktif (dinamis dari DB per perusahaan)
        $voucherMinFee = 0;
        $voucherMaxFee = 0;
        try {
            $fetchVoucherMargins = function () {
                return \App\Models\VoucherProfile::resellerSellable()
                    ->where('fee_reseller', '>', 0)
                    ->pluck('fee_reseller');
            };
            $vMargins = ($cid && $cid > 0)
                ? \App\Models\Company::scoped($cid, $fetchVoucherMargins)
                : $fetchVoucherMargins();
            if ($vMargins->isNotEmpty()) {
                $voucherMinFee = (int) round((float) $vMargins->min());
                $voucherMaxFee = (int) round((float) $vMargins->max());
            }
        } catch (\Throwable $e) {
            // Abaikan jika tabel belum siap
        }

        $voucherMarginText = $voucherMaxFee > 0
            ? ($voucherMinFee === $voucherMaxFee
                ? 'Rp ' . number_format($voucherMaxFee, 0, ',', '.') . ' / voucher'
                : 'Rp ' . number_format($voucherMinFee, 0, ',', '.') . ' – Rp ' . number_format($voucherMaxFee, 0, ',', '.'))
            : 'Sesuai profil voucher aktif';

        // Komisi Affiliate Booking & Pasif Bulanan (dinamis dari AffiliateService per perusahaan)
        $affBooking = 35000;
        $affMonthly = 5000;
        $affUpline1 = 2000;
        $affUpline2 = 1000;
        try {
            $aff = \App\Services\AffiliateService::getSettings($cid);
            $affBooking = (int) round((float) ($aff['affiliate_commission_booking'] ?? 35000));
            $affMonthly = (int) round((float) ($aff['affiliate_commission_monthly'] ?? 5000));
            $affUpline1 = (int) round((float) ($aff['affiliate_commission_upline_1'] ?? 2000));
            $affUpline2 = (int) round((float) ($aff['affiliate_commission_upline_2'] ?? 1000));
        } catch (\Throwable $e) {
            // Fallback ke default standar
        }

        $affSummaryValue = 'Rp ' . number_format($affBooking, 0, ',', '.') . ' + Rp ' . number_format($affMonthly, 0, ',', '.') . '/bln';
        $affSummaryDesc = 'Komisi pasang baru + pasif bulanan; ajak tim dapat pasif Rp ' . number_format($affUpline1, 0, ',', '.') . ' & Rp ' . number_format($affUpline2, 0, ',', '.') . '/bln.';

        // Nomor WA Admin untuk CTA Upgrade Level
        $rawPhone = (string) self::getSetting('company_phone', '088976397034', $cid);
        $cleanWa = preg_replace('/[^0-9]/', '', $rawPhone);
        if (str_starts_with($cleanWa, '0')) {
            $cleanWa = '62' . substr($cleanWa, 1);
        }

        $billerFeeFormatted = 'Rp ' . number_format($effectiveBillerFee, 0, ',', '.') . ' / tagihan';
        $overrideFormatted = '+Rp ' . number_format($overrideFee, 0, ',', '.') . ' / tagihan';

        $masterTransferFeeActive = !empty($transferFee['enabled']) && (
            ($transferFee['mode'] === 'fixed' && (int) $transferFee['fixed'] > 0)
            || ($transferFee['mode'] === 'percent' && (float) $transferFee['percent'] > 0)
        );

        $masterHighlights = [
            [
                'key' => 'min_deposit',
                'icon' => 'wallet',
                'title' => 'Minimal Modal Awal',
                'value' => $types[self::TYPE_MASTER_BILLER]['min_deposit_formatted'],
                'desc' => 'Setoran awal aktivasi Master Biller; saldo masuk utuh 100% menjadi modal distribusi jaringan.',
            ],
            [
                'key' => 'repeat_deposit',
                'icon' => 'refresh',
                'title' => 'Isi Saldo Selanjutnya',
                'value' => 'Min. ' . $types[self::TYPE_MASTER_BILLER]['repeat_min_deposit_formatted'],
                'desc' => 'Top-up ke-2 dan seterusnya lebih ringan otomatis setelah isi saldo awal terpenuhi.',
            ],
            [
                'key' => 'transfer_fee',
                'icon' => 'gift',
                'title' => 'Fee Bonus Isi Saldo P2P',
                'value' => $masterTransferFeeActive ? ('+' . $transferFee['label']) : 'Fitur P2P Instan',
                'desc' => $masterTransferFeeActive
                    ? 'Subsidi perusahaan otomatis masuk saldo saat isi saldo ke semua level di bawahnya (penerima utuh 100%).'
                    : 'Distribusi saldo instan P2P ke reseller & loket binaan kapan saja.',
            ],
            [
                'key' => 'override_royalty',
                'icon' => 'crown',
                'title' => 'Royalti Pasif Downline',
                'value' => $overrideFormatted,
                'desc' => 'Masuk otomatis ke dompet setiap kali loket binaan melunasi tagihan internet.',
            ],
            [
                'key' => 'instant_downline',
                'icon' => 'user-plus',
                'title' => 'Rekrut Mitra Instan',
                'value' => 'Aktif Tanpa Approval',
                'desc' => 'Daftarkan Reseller/Biller binaan langsung aktif + otomatis warisi paket voucher & kode referral Master.',
            ],
            [
                'key' => 'biller_fee',
                'icon' => 'cash',
                'title' => 'Fee Loket Tagihan Bulanan',
                'value' => $billerFeeFormatted,
                'desc' => $billerFeeDesc,
            ],
            [
                'key' => 'voucher_margin',
                'icon' => 'ticket',
                'title' => 'Keuntungan Jual Voucher',
                'value' => $voucherMarginText,
                'desc' => 'Bisa generate & jual voucher hotspot eceran dengan branding nama konter sendiri.',
            ],
            [
                'key' => 'affiliate',
                'icon' => 'users',
                'title' => 'Bonus Affiliate Booking',
                'value' => $affSummaryValue,
                'desc' => $affSummaryDesc,
            ],
            [
                'key' => 'official_kit',
                'icon' => 'badge',
                'title' => 'Kit Resmi & Promo Konter',
                'value' => 'ID Card + Surat QR + HD',
                'desc' => 'Kartu ID Mitra Resmi, Surat Penunjukan ber-QR anti-pemalsuan, & Generator Banner Promosi produk.',
            ],
        ];

        $tiers = [
            [
                'type' => self::TYPE_RESELLER,
                'rank' => 1,
                'label' => $types[self::TYPE_RESELLER]['label'],
                'min_deposit' => $types[self::TYPE_RESELLER]['min_deposit'],
                'min_deposit_formatted' => $types[self::TYPE_RESELLER]['min_deposit_formatted'],
                'accent' => 'emerald',
                'tagline' => 'Cocok untuk warung, konter, & pemula yang fokus jualan voucher hotspot eceran.',
                'highlights' => [
                    [
                        'key' => 'min_deposit',
                        'icon' => 'wallet',
                        'title' => 'Minimal Modal Awal',
                        'value' => $types[self::TYPE_RESELLER]['min_deposit_formatted'],
                        'desc' => 'Modal ringan, bebas iuran bulanan, saldo tidak hangus.',
                    ],
                    [
                        'key' => 'voucher_margin',
                        'icon' => 'ticket',
                        'title' => 'Keuntungan Jual Voucher',
                        'value' => $voucherMarginText,
                        'desc' => 'Harga modal lebih murah dari harga jual; untung langsung di tangan.',
                    ],
                    [
                        'key' => 'branding',
                        'icon' => 'store',
                        'title' => 'Cetak & Branding Konter',
                        'value' => 'Nama Konter Sendiri',
                        'desc' => 'Generate voucher instan, cetak struk thermal / PDF, atau kirim via WA.',
                    ],
                    [
                        'key' => 'affiliate',
                        'icon' => 'users',
                        'title' => 'Bonus Affiliate Booking',
                        'value' => $affSummaryValue,
                        'desc' => $affSummaryDesc,
                    ],
                ],
            ],
            [
                'type' => self::TYPE_BILLER,
                'rank' => 2,
                'label' => $types[self::TYPE_BILLER]['label'],
                'min_deposit' => $types[self::TYPE_BILLER]['min_deposit'],
                'min_deposit_formatted' => $types[self::TYPE_BILLER]['min_deposit_formatted'],
                'accent' => 'sky',
                'tagline' => 'Khusus loket resmi pembayaran tagihan internet bulanan warga di wilayah Anda.',
                'highlights' => [
                    [
                        'key' => 'min_deposit',
                        'icon' => 'wallet',
                        'title' => 'Minimal Modal Awal',
                        'value' => $types[self::TYPE_BILLER]['min_deposit_formatted'],
                        'desc' => 'Siap melayani pembayaran tagihan bulanan pelanggan setiap saat.',
                    ],
                    [
                        'key' => 'biller_fee',
                        'icon' => 'cash',
                        'title' => 'Fee Loket Tagihan Bulanan',
                        'value' => $billerFeeFormatted,
                        'desc' => $billerFeeDesc,
                    ],
                    [
                        'key' => 'realtime',
                        'icon' => 'bolt',
                        'title' => 'Buka Isolir Otomatis',
                        'value' => 'Real-Time & Struk WA',
                        'desc' => 'Invoice pelanggan otomatis lunas & internet langsung aktif kembali.',
                    ],
                    [
                        'key' => 'affiliate',
                        'icon' => 'users',
                        'title' => 'Bonus Affiliate Booking',
                        'value' => $affSummaryValue,
                        'desc' => $affSummaryDesc,
                    ],
                ],
            ],
            [
                'type' => self::TYPE_BILLER_RESELLER,
                'rank' => 3,
                'label' => $types[self::TYPE_BILLER_RESELLER]['label'],
                'min_deposit' => $types[self::TYPE_BILLER_RESELLER]['min_deposit'],
                'min_deposit_formatted' => $types[self::TYPE_BILLER_RESELLER]['min_deposit_formatted'],
                'accent' => 'indigo',
                'tagline' => 'Paket lengkap 2-in-1: raih penghasilan ganda dari loket tagihan & voucher hotspot.',
                'highlights' => [
                    [
                        'key' => 'min_deposit',
                        'icon' => 'wallet',
                        'title' => 'Minimal Modal Awal',
                        'value' => $types[self::TYPE_BILLER_RESELLER]['min_deposit_formatted'],
                        'desc' => 'Satu dompet saldo untuk dua layanan sekaligus (tagihan + voucher).',
                    ],
                    [
                        'key' => 'biller_fee',
                        'icon' => 'cash',
                        'title' => 'Fee Loket Tagihan Bulanan',
                        'value' => $billerFeeFormatted,
                        'desc' => $billerFeeDesc,
                    ],
                    [
                        'key' => 'voucher_margin',
                        'icon' => 'ticket',
                        'title' => 'Margin Voucher Hotspot',
                        'value' => $voucherMarginText,
                        'desc' => 'Tambahan omzet harian dari penjualan voucher hotspot eceran.',
                    ],
                    [
                        'key' => 'affiliate',
                        'icon' => 'users',
                        'title' => 'Bonus Affiliate Booking',
                        'value' => $affSummaryValue,
                        'desc' => $affSummaryDesc,
                    ],
                ],
            ],
            [
                'type' => self::TYPE_MASTER_BILLER,
                'rank' => 4,
                'label' => $types[self::TYPE_MASTER_BILLER]['label'],
                'min_deposit' => $types[self::TYPE_MASTER_BILLER]['min_deposit'],
                'min_deposit_formatted' => $types[self::TYPE_MASTER_BILLER]['min_deposit_formatted'],
                'repeat_min_deposit' => $types[self::TYPE_MASTER_BILLER]['repeat_min_deposit'],
                'repeat_min_deposit_formatted' => $types[self::TYPE_MASTER_BILLER]['repeat_min_deposit_formatted'],
                'accent' => 'amber',
                'tagline' => 'Level distributor tertinggi: isi saldo lanjutan lebih ringan, bonus P2P, royalti pasif jaringan, rekrut mitra instan, & kit resmi QR.',
                'highlights' => $masterHighlights,
            ],
        ];

        $currentType = $reseller ? self::resolvePartnerType($reseller) : self::TYPE_RESELLER;

        return [
            'enabled' => $enabled,
            'promo_text' => $promoText,
            'current_type' => $currentType,
            'admin_wa' => $cleanWa,
            'tiers' => $tiers,
        ];
    }

    /**
     * Default judul & isi Pengumuman Resmi Kebijakan Voucher Mitra (Biller & Reseller).
     */
    public const DEFAULT_VOUCHER_POLICY_TITLE = 'Kebijakan Resmi Layanan & Garansi Voucher Hotspot';

    public static function getDefaultVoucherPolicyBody(): string
    {
        return "Yth. Seluruh Mitra Reseller & Biller,\n\n"
            . "Demi menjaga transparansi dan kelancaran operasional bersama, kami sampaikan bahwa Perusahaan tidak menyediakan penggantian voucher, pengembalian dana (refund), maupun perpanjangan masa aktif atas voucher yang telah diaktifkan atau digunakan apabila terjadi kendala layanan di luar kendali operasional normal (force majeure), meliputi:\n"
            . "• Pemadaman listrik (PLN maupun catu daya perangkat di lokasi pengguna atau jalur distribusi).\n"
            . "• Gangguan jaringan internet bersifat massal, termasuk putus kabel jalur utama (backbone/FO), gangguan perangkat pusat, maupun gangguan sistem/server secara menyeluruh.\n\n"
            . "Mohon seluruh mitra dapat menyampaikan informasi kebijakan ini secara jelas kepada pelanggan sebelum transaksi pembelian voucher berlangsung. Atas perhatian, pengertian, dan kerja sama yang baik, kami ucapkan terima kasih.";
    }

    /**
     * Ambil konfigurasi Pengumuman Resmi Kebijakan Voucher untuk Portal Mitra (Reseller/Biller).
     *
     * @return array<string, mixed>
     */
    public static function getVoucherPolicyNotice(?int $companyId = null): array
    {
        $enabled = (bool) ((int) self::getSetting('partner_voucher_policy_enabled', '1', $companyId));
        $title = trim((string) self::getSetting('partner_voucher_policy_title', self::DEFAULT_VOUCHER_POLICY_TITLE, $companyId));
        $body = trim((string) self::getSetting('partner_voucher_policy_body', self::getDefaultVoucherPolicyBody(), $companyId));

        if ($title === '') {
            $title = self::DEFAULT_VOUCHER_POLICY_TITLE;
        }
        if ($body === '') {
            $body = self::getDefaultVoucherPolicyBody();
        }

        $paragraphs = [];
        $bullets = [];
        foreach (preg_split("/\r\n|\r|\n/", $body) as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(?:•|-|\*)\s*(.+)$/u', $line, $m)) {
                $bullets[] = trim($m[1]);
            } else {
                $paragraphs[] = $line;
            }
        }

        return [
            'enabled' => $enabled,
            'title' => $title,
            'body' => $body,
            'paragraphs' => $paragraphs,
            'bullets' => $bullets,
        ];
    }

    /**
     * Buat signature verifikasi QR anti-pemalsuan untuk 1 akun Reseller/Biller.
     */
    public static function makeCredentialSignature(Reseller $reseller): string
    {
        $created = $reseller->created_at ? $reseller->created_at->format('Ymd') : '20260101';
        $secret = (string) config('app.key', 'vizbill-partner-verify');
        return strtoupper(substr(hash_hmac('sha256', "reseller:{$reseller->id}:{$created}", $secret), 0, 8));
    }

    /**
     * Validasi token verifikasi publik `{id}-{SIG}` dan kembalikan model Reseller jika sah.
     */
    public static function resolveFromVerifyToken(string $token): ?Reseller
    {
        if (!preg_match('/^(\d+)-([A-Za-z0-9]{8})$/', trim($token), $m)) {
            return null;
        }
        $id = (int) $m[1];
        $sig = strtoupper($m[2]);

        $reseller = Reseller::withoutGlobalScopes()
            ->with(['customer.areaModel', 'user.area', 'master.customer', 'master.user'])
            ->find($id);

        if (!$reseller) {
            return null;
        }

        if (!hash_equals(self::makeCredentialSignature($reseller), $sig)) {
            return null;
        }

        return $reseller;
    }

    /**
     * Bangun data lengkap ID Card Mitra Resmi & Surat Penunjukan Mitra Resmi (100% live & sinkron).
     *
     * @return array<string, mixed>
     */
    public static function buildOfficialCredential(Reseller $reseller): array
    {
        $reseller->loadMissing(['customer.areaModel', 'user.area', 'master.customer', 'master.user']);

        $partnerType = self::resolvePartnerType($reseller);
        $partnerLabel = self::getLabel($partnerType);
        $joinedAt = $reseller->created_at ? $reseller->created_at->copy()->timezone('Asia/Jakarta') : now('Asia/Jakarta');
        $joinedYear = $joinedAt->format('Y');
        $romanMonths = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'];
        $romanMonth = $romanMonths[(int) $joinedAt->format('n')] ?? 'XII';

        $idPadded = str_pad((string) $reseller->id, 4, '0', STR_PAD_LEFT);
        $sig = self::makeCredentialSignature($reseller);
        $verifyToken = "{$reseller->id}-{$sig}";
        $partnerCode = "VGC-MTR-{$joinedYear}-{$idPadded}";
        $letterNumber = str_pad((string) $reseller->id, 3, '0', STR_PAD_LEFT) . "/SK-MITRA/VGC/{$romanMonth}/{$joinedYear}";

        $fullName = trim((string) ($reseller->customer?->name ?: $reseller->user?->name ?: "Mitra #{$reseller->id}"));
        $outletName = trim((string) ($reseller->outlet_name ?: $fullName));
        $phone = trim((string) ($reseller->customer?->phone ?: $reseller->user?->phone ?: '-'));
        $email = trim((string) ($reseller->user?->email ?: $reseller->customer?->email ?: '-'));
        $address = trim((string) ($reseller->customer?->address ?: $reseller->user?->address ?: 'Wilayah Operasional Resmi'));
        $areaName = trim((string) ($reseller->customer?->areaModel?->name ?: $reseller->user?->area?->name ?: 'Seluruh Wilayah Layanan'));

        $isVerifiedActive = (bool) $reseller->is_active
            && !in_array((string) ($reseller->status ?? 'active'), ['pending', 'rejected', 'suspended'], true);

        // Identitas Perusahaan (mendukung cabang maupun Holding pusat)
        $company = $reseller->company_id ? \App\Models\Company::find($reseller->company_id) : null;
        $isBranch = $company && !$company->is_holding;

        $companyName = $isBranch
            ? trim((string) ($company->brand_name ?: $company->name))
            : trim((string) Setting::get('company_name', 'PT. VIRUZS GLOBAL CONNECTION'));
        if ($companyName === '') {
            $companyName = 'PT. VIRUZS GLOBAL CONNECTION';
        }

        $companyAddress = $isBranch
            ? trim((string) ($company->address ?: Setting::get('company_address', 'Sukabumi, Jawa Barat')))
            : trim((string) Setting::get('company_address', 'Sukabumi, Jawa Barat'));
        $companyPhone = $isBranch
            ? trim((string) ($company->phone ?: Setting::get('company_phone', '088976397034')))
            : trim((string) Setting::get('company_phone', '088976397034'));
        $companyEmail = $isBranch
            ? trim((string) ($company->email ?: Setting::get('company_email', 'admin@viruzs.net')))
            : trim((string) Setting::get('company_email', 'admin@viruzs.net'));
        $companyWebsite = $isBranch
            ? trim((string) ($company->website ?: Setting::get('company_website', 'vizbill.viruzs.net')))
            : trim((string) Setting::get('company_website', 'vizbill.viruzs.net'));

        $rawLogo = $isBranch
            ? ($company->logo_url ?: Setting::get('company_logo') ?: Setting::get('app_logo'))
            : (Setting::get('company_logo') ?: Setting::get('app_logo'));
        $companyLogoUrl = $rawLogo ? asset('storage/' . ltrim((string) $rawLogo, '/')) : null;

        // Lingkup Wewenang Resmi berdasarkan hak akses live mitra
        $authorities = [];
        if ($reseller->isMaster()) {
            $authorities[] = 'Distributor Resmi & Pembina Jaringan Loket Sub-Reseller (Transfer Saldo P2P Instan).';
        }
        if ($reseller->canPayBills()) {
            $authorities[] = 'Loket Resmi Penerimaan Pembayaran Tagihan Internet Bulanan Pelanggan dengan Bukti Struk Sah.';
        }
        if ($reseller->canSellVouchers()) {
            $authorities[] = 'Agen Resmi Penjualan & Pencetakan Voucher Akses Internet WiFi Hotspot.';
        }
        $authorities[] = 'Mitra Pemasaran Resmi untuk Pendaftaran / Booking Pemasangan Pelanggan Internet Baru.';

        $accentMap = [
            self::TYPE_RESELLER => 'emerald',
            self::TYPE_BILLER => 'sky',
            self::TYPE_BILLER_RESELLER => 'indigo',
            self::TYPE_MASTER_BILLER => 'amber',
        ];

        $masterName = $reseller->master
            ? trim((string) ($reseller->master->outlet_name ?: $reseller->master->customer?->name ?: $reseller->master->user?->name ?: ''))
            : '';

        $promoBanner = self::buildPromoBannerProducts($reseller);

        return [
            'reseller_id' => $reseller->id,
            'partner_code' => $partnerCode,
            'letter_number' => $letterNumber,
            'verify_token' => $verifyToken,
            'verify_url' => url('/verify-partner/' . $verifyToken),
            'print_letter_url' => route('client-area.appointment-letter.print'),
            'full_name' => $fullName,
            'outlet_name' => $outletName,
            'phone' => $phone,
            'email' => $email,
            'address' => $address,
            'area_name' => $areaName,
            'partner_type' => $partnerType,
            'partner_label' => $partnerLabel,
            'accent' => $accentMap[$partnerType] ?? 'indigo',
            'is_master' => $reseller->isMaster(),
            'referral_code' => $reseller->isMaster() ? (string) ($reseller->referral_code ?? '') : '',
            'master_name' => $masterName,
            'can_pay_bills' => $reseller->canPayBills(),
            'can_sell_vouchers' => $reseller->canSellVouchers(),
            'is_verified_active' => $isVerifiedActive,
            'status_label' => $isVerifiedActive ? 'MITRA RESMI AKTIF' : 'TIDAK AKTIF / DICABUT',
            'joined_date' => $joinedAt->locale('id')->translatedFormat('d F Y'),
            'issued_date' => now('Asia/Jakarta')->locale('id')->translatedFormat('d F Y'),
            'authorities' => $authorities,
            'promo_banner' => $promoBanner,
            'company' => [
                'name' => $companyName,
                'address' => $companyAddress,
                'phone' => $companyPhone,
                'email' => $companyEmail,
                'website' => $companyWebsite,
                'logo_url' => $companyLogoUrl,
                'signer_name' => trim((string) self::getSetting('company_director_name', 'Manajemen ' . $companyName, $isBranch ? $company->id : null)),
                'signer_title' => trim((string) self::getSetting('company_director_title', 'Pimpinan Operasional & Kemitraan', $isBranch ? $company->id : null)),
            ],
        ];
    }

    /**
     * Ubah format durasi MikroTik (3h, 30d, 1d12h, 30m, 1w) menjadi label Indonesia yang mudah dibaca.
     */
    public static function formatVoucherDurationLabel(?string $duration): string
    {
        $raw = strtolower(trim((string) $duration));
        if ($raw === '') {
            return '-';
        }
        if (VoucherProfile::isUnlimitedDuration($raw)) {
            return 'Unlimited';
        }

        if (!preg_match_all('/(\d+)\s*([wdhm])/', $raw, $matches, PREG_SET_ORDER)) {
            return strtoupper((string) $duration);
        }

        $units = ['w' => 'Minggu', 'd' => 'Hari', 'h' => 'Jam', 'm' => 'Menit'];
        $parts = [];
        foreach ($matches as $m) {
            $parts[] = ((int) $m[1]) . ' ' . $units[$m[2]];
        }

        return implode(' ', $parts);
    }

    /**
     * Daftar produk yang ditawarkan mitra untuk Banner Promosi (otomatis sesuai hak akses kemitraan).
     *
     * @return array<string, mixed>
     */
    public static function buildPromoBannerProducts(Reseller $reseller): array
    {
        $vouchers = [];
        if ($reseller->canSellVouchers()) {
            try {
                $profiles = $reseller->user
                    ? VoucherProfile::allowedForResellerUser($reseller->user)
                    : VoucherProfile::query()->resellerSellable()->orderBy('price')->orderBy('name')->get();

                foreach ($profiles->take(10) as $profile) {
                    $vouchers[] = [
                        'id' => $profile->id,
                        'name' => trim((string) $profile->name),
                        'duration_label' => self::formatVoucherDurationLabel($profile->duration),
                        'price' => (int) round((float) $profile->price),
                        'devices' => max(1, (int) ($profile->shared_users ?? 1)),
                    ];
                }
            } catch (\Throwable $e) {
                $vouchers = [];
            }
        }

        $packages = [];
        try {
            $base = \App\Models\InternetPackage::withoutGlobalScopes()
                ->where('is_active', true)
                ->where('price', '>', 0);
            if ($reseller->company_id) {
                $scoped = (clone $base)->where('company_id', $reseller->company_id);
                if ((clone $scoped)->exists()) {
                    $base = $scoped;
                }
            }

            $list = (clone $base)->where('is_visible_to_sales', true)
                ->orderBy('speed_mbps')->orderBy('price')->limit(4)->get();
            if ($list->isEmpty()) {
                $list = (clone $base)->where('access_mode', 'pppoe')
                    ->orderBy('speed_mbps')->orderBy('price')->limit(4)->get();
            }

            foreach ($list as $pkg) {
                $packages[] = [
                    'id' => $pkg->id,
                    'name' => trim((string) $pkg->name),
                    'speed_mbps' => (int) ($pkg->speed_mbps ?? 0),
                    'price' => (int) $pkg->current_price,
                    'normal_price' => (int) $pkg->price,
                    'is_promo' => (bool) ($pkg->is_promo && $pkg->promo_price !== null && (int) $pkg->promo_price < (int) $pkg->price),
                    'installation_fee' => (int) ($pkg->installation_fee ?? 0),
                ];
            }
        } catch (\Throwable $e) {
            $packages = [];
        }

        return [
            'vouchers' => $vouchers,
            'packages' => $packages,
            'can_sell_vouchers' => $reseller->canSellVouchers(),
            'can_pay_bills' => $reseller->canPayBills(),
            'is_master' => $reseller->isMaster(),
        ];
    }
}
