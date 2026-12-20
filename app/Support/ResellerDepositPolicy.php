<?php

namespace App\Support;

use App\Models\Reseller;
use App\Models\Setting;

/**
 * Kebijakan terpusat Minimal Isi Saldo Modal Awal & Top-Up untuk Mitra Reseller & Master Biller.
 *
 * Satu sumber kebenaran (Single Source of Truth) sehingga setiap perubahan nominal di
 * Pengaturan Reseller otomatis tersinkronisasi ke:
 * - Form pendaftaran mandiri & halaman sukses pendaftaran
 * - Syarat & Ketentuan Kemitraan (reseller_registration_terms)
 * - Validasi Payment Gateway Top-Up
 * - Portal Mitra (Dashboard, Loket Biller, Tagihan & Mutasi) + tombol preset nominal
 * - Panel Admin (Pengaturan Reseller, Pending Approval, Tambah Mitra, Isi Saldo)
 */
class ResellerDepositPolicy
{
    public const DEFAULT_RESELLER_MIN = 20000;
    public const DEFAULT_MASTER_BILLER_MIN = 2000000;

    public static function getResellerMinDeposit(): int
    {
        return max(0, (int) Setting::get('reseller_min_deposit', self::DEFAULT_RESELLER_MIN));
    }

    public static function getMasterBillerMinDeposit(): int
    {
        $biller = Setting::get('biller_min_deposit', null);
        if ($biller !== null && $biller !== '') {
            return max(0, (int) $biller);
        }

        $legacyMaster = Setting::get('master_reseller_min_deposit', null);
        if ($legacyMaster !== null && $legacyMaster !== '') {
            return max(0, (int) $legacyMaster);
        }

        return self::DEFAULT_MASTER_BILLER_MIN;
    }

    public static function getMinDepositForTier(?string $tier): int
    {
        return strtolower((string) $tier) === 'master'
            ? self::getMasterBillerMinDeposit()
            : self::getResellerMinDeposit();
    }

    public static function getMinDepositForReseller(?Reseller $reseller): int
    {
        return ($reseller && $reseller->isMaster())
            ? self::getMasterBillerMinDeposit()
            : self::getResellerMinDeposit();
    }

    /**
     * Batas minimal top-up online via Payment Gateway (floor Rp 1.000 agar valid di gateway).
     */
    public static function getEffectiveTopUpMin(?Reseller $reseller): int
    {
        return max(1000, self::getMinDepositForReseller($reseller));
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
            : [10000, 20000, 50000, 100000, 200000, 500000, 1000000, 2000000, 5000000, 10000000];

        $presets = [$min];
        foreach ($ladder as $candidate) {
            if ($candidate > $min && $candidate <= $max) {
                $presets[] = $candidate;
            }
            if (count($presets) >= 6) {
                break;
            }
        }

        // Jika min sangat tinggi sehingga ladder kurang dari 6 item, tambahkan kelipatan rapi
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
     * Teks default Syarat & Ketentuan Kemitraan dengan nominal dinamis.
     */
    public static function getDefaultTerms(?int $resellerMin = null, ?int $billerMin = null): string
    {
        $rMin = $resellerMin !== null ? max(0, $resellerMin) : self::getResellerMinDeposit();
        $bMin = $billerMin !== null ? max(0, $billerMin) : self::getMasterBillerMinDeposit();

        $rFormatted = 'Rp ' . number_format($rMin, 0, ',', '.');
        $bFormatted = 'Rp ' . number_format($bMin, 0, ',', '.');

        return "1. Calon mitra wajib mengisi data identitas diri dan lokasi konter/toko/loket usaha secara benar dan valid.\n"
            . "2. Pendaftaran Mitra Reseller (Voucher & Eceran) memiliki ketentuan minimal pengisian saldo modal awal {$rFormatted}.\n"
            . "3. Pendaftaran Master Biller (Loket Pembayaran) memiliki ketentuan minimal pengisian saldo modal awal {$bFormatted}.\n"
            . "4. Setiap pendaftaran mandiri melalui sistem wajib melalui proses verifikasi dan persetujuan (approval) resmi dari Administrator.\n"
            . "5. Akun kemitraan bebas dari iuran bulanan dan saldo modal dapat langsung digunakan melayani transaksi setelah akun disetujui.\n"
            . "6. Mitra wajib menjaga kerahasiaan kredensial akun dan mematuhi etika operasional serta tarif resmi yang berlaku.";
    }

    /**
     * Sinkronkan nominal Rp pada baris ketentuan minimal saldo Reseller & Master Biller
     * di dalam teks Syarat & Ketentuan, tanpa merusak teks kustom pada baris lainnya.
     */
    public static function syncTermsWithDeposits(?string $terms, int $resellerMin, int $billerMin): string
    {
        $raw = trim((string) ($terms ?? ''));
        if ($raw === '') {
            return self::getDefaultTerms($resellerMin, $billerMin);
        }

        $rFormatted = 'Rp ' . number_format(max(0, $resellerMin), 0, ',', '.');
        $bFormatted = 'Rp ' . number_format(max(0, $billerMin), 0, ',', '.');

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

            if (str_contains($lower, 'master biller') || str_contains($lower, 'master reseller') || (str_contains($lower, 'biller') && !str_contains($lower, 'mitra reseller'))) {
                $line = preg_replace('/Rp\s*[\d\.\,]+/i', $bFormatted, $line, 1);
            } elseif (str_contains($lower, 'reseller')) {
                $line = preg_replace('/Rp\s*[\d\.\,]+/i', $rFormatted, $line, 1);
            }
        }
        unset($line);

        return implode("\n", $lines);
    }
}
