<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Area;
use App\Models\InternetPackage;
use App\Models\User;
use App\Models\Olt;
use App\Models\OltPon;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\Ont;
use App\Models\Survey;
use App\Models\TechnicianSchedule;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Employee;
use App\Models\AuditLog;
use App\Models\Material;
use App\Models\MaterialStock;
use App\Models\MaterialTransaction;
use App\Models\MaterialTransactionItem;
use App\Models\CustomerInstalledMaterial;
use App\Models\Setting;
use App\Support\NetworkCredentials;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DataMigrationService
{
    /**
     * Cache profil preset per perusahaan aktif (key = forced company id / 'session').
     */
    protected array $presetProfileCache = [];

    /**
     * Kolom template Pelanggan per tahapan alur kerja (dipakai untuk menyesuaikan Preset Profil Operasional).
     */
    public const CUSTOMER_SURVEY_HEADERS = [
        'tgl_jadwal_survey', 'jam_jadwal_survey', 'teknisi_survey', 'status_jadwal_survey',
        'tgl_survey', 'kelayakan_survey', 'catatan_survey',
    ];
    public const CUSTOMER_NETWORK_HEADERS = ['nama_odp', 'nomor_port_odp', 'redaman_rx'];
    public const CUSTOMER_INSTALL_HEADERS = [
        'tgl_jadwal_pasang', 'jam_jadwal_pasang', 'teknisi_pasang', 'status_jadwal_pasang',
        'catatan_jadwal_pasang', 'jam_mulai_pasang', 'jam_selesai_pasang',
    ];

    /**
     * Bangun profil kapabilitas migrasi berdasarkan Preset Profil Operasional perusahaan tujuan.
     * Company null / Holding = Standar Pusat (semua alur aktif).
     */
    public static function resolvePresetProfile(?\App\Models\Company $company): array
    {
        if (!$company || $company->is_holding) {
            return [
                'is_holding' => true,
                'company_id' => $company?->id ?? 1,
                'company_name' => $company?->name ?? 'Pusat (Holding)',
                'preset_key' => 'holding',
                'label' => 'Standar Pusat (Holding)',
                'customers' => true,
                'network' => true,
                'survey' => true,
                'install' => true,
                'materials' => true,
                'billing' => true,
                'resellers' => true,
                'vouchers' => true,
                'commission' => true,
                'employees' => true,
            ];
        }

        $network = $company->hasModule('network') || $company->hasModule('network_data');
        $survey = $company->hasFeature('psb_survey_required');
        $install = $survey || $company->hasFeature('psb_install_enabled');
        $materials = $company->hasModule('materials') && $company->hasFeature('material_tracking_enabled');
        $resellers = $company->hasModule('resellers');
        $tickets = $company->hasModule('tickets');

        if ($network && $survey && $materials) {
            [$presetKey, $label] = ['full_isp', 'ISP Lengkap (Standar Pusat)'];
        } elseif ($network) {
            [$presetKey, $label] = ['network_radar_isp', 'ISP + Data Jaringan & Radar Tikor'];
        } elseif ($resellers || $tickets) {
            [$presetKey, $label] = ['compact_isp', 'Mitra ISP Ringkas'];
        } else {
            [$presetKey, $label] = ['rtrw_manual', 'Mitra RT/RW Net Simpel'];
        }

        return [
            'is_holding' => false,
            'company_id' => (int) $company->id,
            'company_name' => (string) $company->name,
            'preset_key' => $presetKey,
            'label' => $label,
            'customers' => $company->hasModule('customers'),
            'network' => $network,
            'survey' => $survey,
            'install' => $install,
            'materials' => $materials,
            'billing' => $company->hasModule('billing'),
            'resellers' => $resellers,
            'vouchers' => $company->hasModule('vouchers'),
            'commission' => $company->hasModule('affiliates'),
            'employees' => true,
        ];
    }

    /**
     * Profil preset untuk perusahaan yang sedang aktif (mengikuti Company::scoped / forced_company_id).
     */
    public function activeProfile(): array
    {
        $key = app()->has('forced_company_id') ? 'c' . (int) app('forced_company_id') : 'session';
        if (!isset($this->presetProfileCache[$key])) {
            $this->presetProfileCache[$key] = self::resolvePresetProfile(\App\Models\Company::resolveActiveCompany());
        }
        return $this->presetProfileCache[$key];
    }

    /**
     * Ketersediaan tiap kategori migrasi berdasarkan profil preset.
     */
    public static function categoryAvailability(array $profile): array
    {
        $rule = static fn (bool $allowed, string $reason) => ['allowed' => $allowed, 'reason' => $allowed ? null : $reason];

        return [
            'customers' => $rule((bool) $profile['customers'], 'Modul Pelanggan belum diaktifkan.'),
            'network' => $rule((bool) $profile['network'], 'Preset tanpa modul Data Jaringan (OLT/ODC/ODP).'),
            'booking_survey' => $rule((bool) $profile['survey'], 'Alur Wajib Survey Lokasi (PSB) nonaktif pada preset ini.'),
            'installation_activation' => $rule(
                (bool) ($profile['install'] && $profile['network']),
                !$profile['install']
                    ? 'Alur Pasang Teknisi (PSB) nonaktif pada preset ini.'
                    : 'Preset tanpa Data Jaringan (ODP/Redaman). Data modem & PPPoE cukup diimpor lewat kategori Pelanggan.'
            ),
            'invoices' => $rule((bool) $profile['billing'], 'Modul Billing belum diaktifkan.'),
            'payments' => $rule((bool) $profile['billing'], 'Modul Billing belum diaktifkan.'),
            'employees' => $rule((bool) $profile['employees'], 'Modul Karyawan belum diaktifkan.'),
            'resellers' => $rule((bool) $profile['resellers'], 'Preset tanpa modul Reseller & Biller.'),
            'vouchers' => $rule((bool) $profile['vouchers'], 'Preset tanpa modul Voucher Hotspot.'),
        ];
    }

    /**
     * Pesan penolakan bila kategori tidak tersedia untuk profil (null = diizinkan).
     */
    public static function categoryDenialMessage(array $profile, string $category): ?string
    {
        $availability = self::categoryAvailability($profile);
        if (!isset($availability[$category])) {
            return "Kategori migrasi '{$category}' tidak dikenal.";
        }
        if (!$availability[$category]['allowed']) {
            $titles = self::getCategoryDefinitions();
            $title = $titles[$category]['title'] ?? $category;
            return "Kategori '{$title}' tidak tersedia untuk {$profile['company_name']} (Preset: {$profile['label']}). {$availability[$category]['reason']}";
        }
        return null;
    }

    /**
     * Definisi kategori yang sudah disaring & disesuaikan dengan Preset Profil Operasional.
     */
    public static function getCategoryDefinitionsForProfile(array $profile): array
    {
        $defs = self::getCategoryDefinitions();
        $availability = self::categoryAvailability($profile);
        $result = [];

        foreach ($defs as $key => $def) {
            if (empty($availability[$key]['allowed'])) {
                continue;
            }

            if ($key === 'customers') {
                $def = self::adaptCustomerDefinition($def, $profile);
            } elseif ($key === 'vouchers' && !$profile['resellers']) {
                unset($def['headers']['nama_reseller']);
            } elseif ($key === 'employees' && !$profile['is_holding']) {
                $def['headers']['posisi_jabatan']['label'] = 'Posisi / Jabatan (Admin / CS, Collector, Teknisi, NOC, Finance)';
                $def['description'] = 'Migrasi data karyawan Mitra beserta akun login otomatis dengan 5 divisi standar (Admin/CS, Collector, Teknisi, NOC, Finance).';
                $positions = ['Teknisi', 'Admin / CS', 'Collector'];
                foreach ($def['sample'] as $i => $sample) {
                    $def['sample'][$i]['posisi_jabatan'] = $positions[$i] ?? 'Admin / CS';
                }
            }

            $def['short_label'] = $def['short_label'] ?? null;
            $result[$key] = $def;
        }

        return $result;
    }

    /**
     * Sesuaikan template Pelanggan dengan tahapan alur preset (Survey / Pasang Teknisi / Data Jaringan / Material).
     */
    protected static function adaptCustomerDefinition(array $def, array $profile): array
    {
        $drop = [];
        if (!$profile['survey']) {
            $drop = array_merge($drop, self::CUSTOMER_SURVEY_HEADERS);
        }
        if (!$profile['network']) {
            $drop = array_merge($drop, self::CUSTOMER_NETWORK_HEADERS);
        }
        if (!$profile['survey'] && !$profile['materials']) {
            $drop[] = 'jarak_tarikan_meter';
        }
        if (!$profile['install']) {
            $drop = array_merge($drop, self::CUSTOMER_INSTALL_HEADERS);
        }

        foreach (array_unique($drop) as $col) {
            unset($def['headers'][$col]);
        }

        $statuses = ['active', 'booking'];
        if ($profile['survey']) {
            $statuses[] = 'survey';
        }
        if ($profile['install']) {
            $statuses[] = 'installing';
        }
        $statuses = array_merge($statuses, ['suspended', 'terminated']);
        if (isset($def['headers']['status_pelanggan'])) {
            $def['headers']['status_pelanggan']['label'] = 'Status Pelanggan (' . implode(' / ', $statuses) . ')';
        }

        $stages = ['Booking'];
        if ($profile['survey']) {
            $stages[] = 'Jadwal Survey';
            $stages[] = 'Hasil Survey';
        }
        if ($profile['install']) {
            $stages[] = 'Jadwal Pasang';
            $stages[] = $profile['network'] ? 'Laporan Instalasi & ONT' : 'Laporan Pasang & Modem';
        }
        $stages[] = 'Aktivasi Layanan';
        $count = count($stages);

        $def['title'] = "Data Pelanggan (Master {$count} Tahap)";
        $def['description'] = 'Template pelanggan sesuai Preset ' . $profile['label'] . ': ' . implode(' → ', $stages) . '.';
        $def['short_label'] = "Pelanggan ({$count} Tahap)";
        $def['badge'] = "MASTER {$count}-IN-1";
        $def['stages'] = $stages;

        if (!$profile['survey']) {
            foreach ($def['sample'] as $i => $sample) {
                $note = (string) ($sample['catatan'] ?? '');
                $note = str_ireplace(
                    ['Survey Selesai, Menunggu Jadwal Pasang', 'Tahap Booking & Jadwal Survey'],
                    [$profile['install'] ? 'Menunggu Jadwal Pasang Teknisi' : 'Menunggu Aktivasi', 'Tahap Booking'],
                    $note
                );
                $def['sample'][$i]['catatan'] = $note;
                if (($sample['status_pelanggan'] ?? '') === 'survey') {
                    $def['sample'][$i]['status_pelanggan'] = 'booking';
                }
            }
        }
        if (!$profile['install']) {
            foreach ($def['sample'] as $i => $sample) {
                if (($sample['status_pelanggan'] ?? '') === 'installing') {
                    $def['sample'][$i]['status_pelanggan'] = 'booking';
                }
            }
        }

        return $def;
    }

    /**
     * Petakan role hasil impor karyawan ke 6 role standar Mitra (anti eskalasi ke 'admin').
     */
    public static function mapRoleForMitra(?string $role): string
    {
        $r = strtolower(trim((string) $role));
        if ($r !== 'admin' && in_array($r, \App\Services\MitraRoleDefaultsService::MITRA_CORE_ROLES, true)) {
            return $r;
        }
        if (in_array($r, ['hrd & finance', 'hrd', 'kasir', 'keuangan', 'akunting'], true)) {
            return 'finance';
        }
        if (in_array($r, ['maintenance', 'teknisi-2', 'kepala teknisi', 'tim serbu'], true) || str_contains($r, 'teknisi')) {
            return 'teknisi';
        }
        if (in_array($r, ['kolektor', 'penagihan'], true)) {
            return 'collector';
        }
        return 'admin cs';
    }

    /**
     * Parse Indonesian/US formatted currency or numeric amount safely.
     * Examples:
     *   "Rp 175.000"    -> 175000.0
     *   "175,000"       -> 175000.0
     *   "3.500.000,50"  -> 3500000.5
     *   "3,500,000.50"  -> 3500000.5
     *   "175000"        -> 175000.0
     */
    public static function parseCurrencyAmount($value): float
    {
        if ($value === null || $value === '' || $value === '-') {
            return 0.0;
        }
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $str = trim((string) $value);
        // Strip currency symbols, spaces, and letters (e.g. "Rp", "IDR")
        $str = preg_replace('/[^\d.,\-]/', '', $str);
        if ($str === '' || $str === '-' || $str === '.' || $str === ',') {
            return 0.0;
        }

        $hasDot = str_contains($str, '.');
        $hasComma = str_contains($str, ',');

        if ($hasDot && $hasComma) {
            // Whichever separator appears last is the decimal separator
            if (strrpos($str, ',') > strrpos($str, '.')) {
                // Indonesian format: 3.500.000,50
                $str = str_replace('.', '', $str);
                $str = str_replace(',', '.', $str);
            } else {
                // US format: 3,500,000.50
                $str = str_replace(',', '', $str);
            }
        } elseif ($hasDot) {
            // Multiple dots (1.500.000) OR single dot followed by exactly 3 digits (175.000) => thousands separator
            if (substr_count($str, '.') > 1 || preg_match('/^\-?\d{1,3}\.\d{3}$/', $str)) {
                $str = str_replace('.', '', $str);
            }
        } elseif ($hasComma) {
            // Multiple commas (3,500,000) OR single comma followed by exactly 3 digits (175,000) => thousands separator
            if (substr_count($str, ',') > 1 || preg_match('/^\-?\d{1,3},\d{3}$/', $str)) {
                $str = str_replace(',', '', $str);
            } else {
                // Decimal comma (e.g. 175000,50)
                $str = str_replace(',', '.', $str);
            }
        }

        return is_numeric($str) ? (float) $str : 0.0;
    }

    /**
     * Resolve boolean option supporting legacy/plural aliases.
     */
    protected static function resolveBoolOption(array $options, array $keys, bool $default = true): bool
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $options)) {
                return filter_var($options[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? (bool) $options[$key];
            }
        }
        return $default;
    }

    /**
     * Parse flexible date (handles YYYY-MM-DD, DD/MM/YYYY, and Excel serial numbers like 43770)
     */
    public static function parseFlexibleDate($value, $fallback = null): ?string
    {
        if ($value === null || $value === '' || $value === '-') {
            return $fallback;
        }

        // If numeric Excel serial date (e.g. 43770, 44089, 45363)
        // Range 10000..75000 covers 1927 to 2105
        if (is_numeric($value)) {
            $num = (float) $value;
            if ($num >= 10000 && $num <= 75000) {
                // Excel 1900 date system (leap year bug offset: 25569 days to 1970-01-01)
                $timestamp = ($num - 25569) * 86400;
                return gmdate('Y-m-d', (int) $timestamp);
            }
        }

        $str = trim((string) $value);

        // 1. DD/MM/YYYY or DD-MM-YYYY (Tanggal, Bulan, Tahun)
        if (preg_match('/^(\d{1,2})[\/\.-](\d{1,2})[\/\.-](\d{4})$/', $str, $matches)) {
            $d = (int) $matches[1];
            $m = (int) $matches[2];
            $y = (int) $matches[3];
            if (checkdate($m, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $m, $d);
            }
        }

        // 2. YYYY-MM-DD or YYYY/MM/DD (Tahun, Bulan, Tanggal)
        if (preg_match('/^(\d{4})[\/\.-](\d{1,2})[\/\.-](\d{1,2})$/', $str, $matches)) {
            $y = (int) $matches[1];
            $m = (int) $matches[2];
            $d = (int) $matches[3];
            if (checkdate($m, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $m, $d);
            }
        }

        // 3. Standard Carbon parse
        try {
            return \Carbon\Carbon::parse($str)->format('Y-m-d');
        } catch (\Throwable $e) {
            return $fallback;
        }
    }

    /**
     * Parse & sanitize geographic coordinates (auto-correcting missing/shifted decimal points)
     * e.g. 1067.08877 -> 106.708877, -7010714 -> -7.010714.
     * Menolak koordinat dummy bulat (-6, 106 / -7, 106), longitude yang nyasar ke kolom latitude,
     * serta titik di luar batas geografis Indonesia.
     */
    public static function parseCoordinate($val, string $type = 'lat'): ?float
    {
        if ($val === null || $val === '' || $val === '-' || $val === '?' || $val === 'none' || $val === 'null') {
            return null;
        }

        $str = trim(str_replace([' ', "\t", "\r", "\n"], '', (string)$val));
        if ($str === '' || $str === '-' || $str === '0' || $str === '?') {
            return null;
        }

        // Replace comma with dot if comma is used as decimal separator (e.g. "106,708877")
        if (str_contains($str, ',') && !str_contains($str, '.')) {
            $str = str_replace(',', '.', $str);
        }

        if (!is_numeric($str)) {
            return null;
        }

        $num = (float) $str;
        if (abs($num) < 0.000001) {
            return null;
        }

        // Tolak angka bulat dummy tanpa desimal (misal -6, -7, 106, 107) sebelum auto-shift
        if (abs($num) <= 180 && floor($num) == $num) {
            return null;
        }

        if ($type === 'lat') {
            // Jangan ubah longitude yang salah masuk kolom latitude (misal -106.719 -> -10.6719)
            if (abs($num) >= 90 && abs($num) <= 180) {
                return null;
            }
            // Hanya perbaiki desimal hilang jika memang angka besar (>= 1000 atau 50..90 spt -69.98)
            if (abs($num) >= 1000) {
                $limit = 10;
                while (abs($num) > 15 && --$limit > 0) {
                    $num /= 10;
                }
            } elseif (abs($num) > 50 && abs($num) < 90) {
                $num /= 10;
            }
            // Validasi batas realistis latitude Indonesia (-11.5 s/d +6.5)
            if ($num < -11.5 || $num > 6.5) {
                return null;
            }
            return round($num, 8);
        } else {
            // Hanya perbaiki desimal hilang untuk angka besar (> 180)
            if (abs($num) > 180) {
                $limit = 10;
                while (abs($num) > 180 && --$limit > 0) {
                    $num /= 10;
                }
            }
            // Validasi batas realistis longitude Indonesia (94.5 s/d 141.5)
            if ($num < 94.5 || $num > 141.5) {
                return null;
            }
            return round($num, 8);
        }
    }

    /**
     * Sanitize & standardize MAC address into XX:XX:XX:XX:XX:XX format.
     * Supports legacy strings with suffixes like E42D7DBB7A4F-5B(13) -> E4:2D:7D:BB:7A:4F
     */
    public static function sanitizeMacAddress(?string $val): ?string
    {
        if (empty($val) || $val === '-' || $val === '?' || $val === 'null' || $val === 'none') {
            return null;
        }
        $val = trim((string)$val);

        // 1. Check if contains standard colon/hyphen separated MAC: XX:XX:XX:XX:XX:XX or XX-XX-XX-XX-XX-XX
        if (preg_match('/([0-9A-Fa-f]{2}[:-]){5}([0-9A-Fa-f]{2})/', $val, $matches)) {
            return strtoupper(str_replace('-', ':', $matches[0]));
        }

        // 2. Check if contains Cisco dot notation: XXXX.XXXX.XXXX
        if (preg_match('/([0-9A-Fa-f]{4})\.([0-9A-Fa-f]{4})\.([0-9A-Fa-f]{4})/', $val, $matches)) {
            $hex = $matches[1] . $matches[2] . $matches[3];
            return strtoupper(implode(':', str_split($hex, 2)));
        }

        // 3. Check if starts with 12 consecutive hex characters (e.g. E42D7DBB7A4F or E42D7DBB7A4F-5B(13))
        if (preg_match('/^([0-9A-Fa-f]{12})/i', $val, $matches)) {
            return strtoupper(implode(':', str_split($matches[1], 2)));
        }

        // 4. Any 12 hex characters in the string
        $allHex = preg_replace('/[^0-9A-Fa-f]/', '', $val);
        if (strlen($allHex) >= 12) {
            return strtoupper(implode(':', str_split(substr($allHex, 0, 12), 2)));
        }

        // 5. Fallback: sanitize and limit to max 45 chars
        $clean = substr(preg_replace('/[^A-Za-z0-9:\-\._]/', '', $val), 0, 45);
        return !empty($clean) ? $clean : null;
    }

    /**
     * Sanitize & parse optical Rx power (dBm)
     */
    public static function parseRxPower($val, float $default = -20.0): float
    {
        if ($val === null || $val === '' || $val === '-' || $val === '?') {
            return $default;
        }
        $str = trim(str_replace(['dBm', 'dbm', ' '], '', (string)$val));
        $str = str_replace(',', '.', $str);
        if (!is_numeric($str)) {
            return $default;
        }
        $num = (float)$str;
        // Rx power is typically negative (-15 to -32 dBm). If entered as positive (e.g. 19.5), convert to -19.5
        if ($num > 0 && $num <= 40) {
            $num = -$num;
        }
        return round($num, 2);
    }

    /**
     * Normalisasi status pelanggan toleran istilah legacy/Indonesian ISP
     * Menghasilkan [ string $normalizedStatus, bool $isValid, ?string $label ]
     */
    public static function normalizeCustomerStatus(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return ['active', true, null];
        }

        $clean = strtolower(trim($raw));
        $clean = str_replace(['-', ' ', '/'], '_', $clean);

        // 1. Terminated / Stop Permanen / Putus / Cabut
        if (in_array($clean, [
            'stop_permanen', 'stop', 'berhenti', 'terminated', 'putus', 'cabut', 
            'cbp', 'non_aktif_permanen', 'nonaktif_permanen', 'off_permanen', 
            'berhenti_berlangganan', 'tutup', 'selesai', 'diberhentikan'
        ])) {
            return ['terminated', true, 'Stop Permanen (Terminated)'];
        }

        // 2. Suspended / Terisolir / Nonaktif Sementara
        if (in_array($clean, [
            'suspended', 'suspend', 'isolir', 'terisolir', 'nonaktif', 'non_aktif', 
            'mati', 'cuti', 'tunggak', 'menunggak', 'off', 'off_sementara', 
            'blokir', 'terblokir', 'isolir_sementara'
        ])) {
            return ['suspended', true, 'Terisolir (Suspended)'];
        }

        // 3. Active / Aktif
        if (in_array($clean, [
            'active', 'aktif', 'normal', 'lancar', 'connect', 'connected', 
            'on', 'hidup', 'berjalan', 'ok', 'yes'
        ])) {
            return ['active', true, null];
        }

        // 4. Installing / Pemasangan
        if (in_array($clean, [
            'installing', 'installed', 'pasang', 'pemasangan', 'instalasi', 
            'sedang_pasang', 'progres', 'progres_pasang', 'jadwal_pasang', 'antrian_pasang'
        ])) {
            return ['installing', true, 'Pemasangan (Installing)'];
        }

        // 5. Survey
        if (in_array($clean, [
            'survey', 'survei', 'cek_lokasi', 'jadwal_survey', 'proses_survey', 
            'antrian_survey', 'feasibility'
        ])) {
            return ['survey', true, 'Survey'];
        }

        // 6. Booking
        if (in_array($clean, [
            'booking', 'daftar', 'registrasi', 'baru', 'order', 
            'calon_pelanggan', 'draft', 'pending'
        ])) {
            return ['booking', true, 'Booking'];
        }

        // 7. Canceled / Batal
        if (in_array($clean, [
            'canceled', 'cancelled', 'cancel', 'batal', 'dibatalkan', 
            'reject', 'rejected', 'gagal', 'tidak_jadi'
        ])) {
            return ['canceled', true, 'Dibatalkan (Canceled)'];
        }

        return ['active', false, null];
    }

    /**
     * Resolve area ID from cache supporting tolerant matching (e.g. 'BC-3', 'BC 3', 'BC_3' -> 'bc3')
     */
    public static function resolveAreaIdFromCache(?string $name, array $areasCache, array $areasNormalizedCache = []): ?int
    {
        if (empty($name)) {
            return null;
        }
        $lower = strtolower(trim($name));
        if (isset($areasCache[$lower])) {
            return $areasCache[$lower];
        }
        $norm = preg_replace('/[^a-z0-9]/', '', $lower);
        if ($norm !== '' && isset($areasNormalizedCache[$norm])) {
            return $areasNormalizedCache[$norm];
        }
        return null;
    }

    /**
     * Find area model by flexible name (e.g. 'BC-3' matches 'BC 3')
     */
    public static function findAreaByFlexibleName(?string $name): ?Area
    {
        if (empty($name)) {
            return null;
        }
        $trimmed = trim($name);
        $direct = Area::whereRaw('LOWER(name) = ?', [strtolower($trimmed)])->first();
        if ($direct) {
            return $direct;
        }

        $norm = preg_replace('/[^a-z0-9]/', '', strtolower($trimmed));
        if ($norm === '') {
            return null;
        }

        $allAreas = Area::all();
        foreach ($allAreas as $area) {
            if (preg_replace('/[^a-z0-9]/', '', strtolower($area->name)) === $norm) {
                return $area;
            }
        }

        return null;
    }

    /**
     * Resolve ODP model flexibly:
     * - Handles multiple candidates split by / , | & atau or (e.g. "ODP V-BTK20 A / V-BTK 20 B")
     * - Normalizes spaces, dashes, punctuation (e.g. "ODP V-BTK20 A" matches "ODP V-BTK 20A")
     * - Handles prefix variations ("ODP " vs without "ODP ")
     * - Strips parenthetical notes (e.g. "ODP V-BTK 27 (Reseller Rohendi)")
     *
     * @return array [ ?Odp $odp, string $method, ?string $matchedCandidate, int $totalCandidates ]
     */
    public static function resolveOdpFlexible(?string $input, $odpsCache, array $odpsNormalizedCache = [], array $odpsStrippedNormCache = []): array
    {
        if (empty($input)) {
            return [null, 'none', null, 0];
        }

        $trimmedInput = trim((string) $input);
        if ($trimmedInput === '' || $trimmedInput === '-') {
            return [null, 'none', null, 0];
        }

        // Split candidates by / , | & atau or
        $candidates = preg_split('/\s*(\/|,|\||&|\batau\b|\bor\b)\s*/i', $trimmedInput);
        $totalCandidates = count($candidates);

        foreach ($candidates as $cand) {
            $cand = trim($cand);
            if ($cand === '' || $cand === '-') continue;

            $candLower = strtolower($cand);

            // 1. Direct lowercase match
            if (isset($odpsCache[$candLower])) {
                return [$odpsCache[$candLower], 'exact', $cand, $totalCandidates];
            }

            // 2. Normalized alphanumeric match (removes spaces, hyphens, underscores)
            $candNorm = preg_replace('/[^a-z0-9]/', '', $candLower);
            if ($candNorm !== '') {
                if (isset($odpsNormalizedCache[$candNorm])) {
                    return [$odpsNormalizedCache[$candNorm], 'norm', $cand, $totalCandidates];
                }
                if (isset($odpsStrippedNormCache[$candNorm])) {
                    return [$odpsStrippedNormCache[$candNorm], 'stripped_norm', $cand, $totalCandidates];
                }

                // 3. Try adding or removing 'odp' prefix
                if (str_starts_with($candNorm, 'odp')) {
                    $withoutOdp = substr($candNorm, 3);
                    if ($withoutOdp !== '') {
                        if (isset($odpsNormalizedCache[$withoutOdp])) {
                            return [$odpsNormalizedCache[$withoutOdp], 'without_odp', $cand, $totalCandidates];
                        }
                        if (isset($odpsStrippedNormCache[$withoutOdp])) {
                            return [$odpsStrippedNormCache[$withoutOdp], 'stripped_without_odp', $cand, $totalCandidates];
                        }
                    }
                } else {
                    $withOdp = 'odp' . $candNorm;
                    if (isset($odpsNormalizedCache[$withOdp])) {
                        return [$odpsNormalizedCache[$withOdp], 'with_odp', $cand, $totalCandidates];
                    }
                    if (isset($odpsStrippedNormCache[$withOdp])) {
                        return [$odpsStrippedNormCache[$withOdp], 'stripped_with_odp', $cand, $totalCandidates];
                    }
                }

                // 4. Prefix or substring matching if normalized is at least 4 chars
                if (strlen($candNorm) >= 4) {
                    foreach ($odpsNormalizedCache as $normKey => $odpObj) {
                        if (str_starts_with($normKey, $candNorm) || str_starts_with($candNorm, $normKey)) {
                            return [$odpObj, 'prefix_norm', $cand, $totalCandidates];
                        }
                    }
                    foreach ($odpsStrippedNormCache as $normKey => $odpObj) {
                        if (str_starts_with($normKey, $candNorm) || str_starts_with($candNorm, $normKey)) {
                            return [$odpObj, 'prefix_stripped_norm', $cand, $totalCandidates];
                        }
                    }
                }
            }
        }

        return [null, 'none', null, $totalCandidates];
    }

    /**
     * Cari atau otomatis buat ODP baru jika belum ada di master data saat proses migrasi
     */
    public static function getOrCreateOdp(
        string $rawOdpName,
        ?int $areaId = null,
        ?float $latitude = null,
        ?float $longitude = null,
        int $requiredPort = 1,
        array &$runtimeOdpsCache = []
    ): ?Odp {
        $rawOdpName = trim($rawOdpName);
        if ($rawOdpName === '' || $rawOdpName === '-') {
            return null;
        }

        // Ambil kandidat pertama jika dipisah slash, koma, dsb
        $candidates = preg_split('/\s*(\/|,|\||&|\batau\b|\bor\b)\s*/i', $rawOdpName);
        $firstCand = trim($candidates[0] ?? $rawOdpName);
        if (empty($firstCand) || $firstCand === '-') {
            $firstCand = $rawOdpName;
        }

        $odpLower = strtolower($firstCand);
        if (isset($runtimeOdpsCache[$odpLower])) {
            $odp = Odp::find($runtimeOdpsCache[$odpLower]);
            if ($odp) {
                if ($requiredPort > (int)$odp->total_ports) {
                    $newTotal = max($requiredPort, (int)$odp->total_ports);
                    $odp->update(['total_ports' => $newTotal]);
                    for ($p = 1; $p <= $newTotal; $p++) {
                        OdpPort::firstOrCreate(['odp_id' => $odp->id, 'port_number' => $p], ['status' => 'available']);
                    }
                }
                return $odp;
            }
        }

        // Cek di DB eksisting
        $odp = Odp::where('name', $firstCand)->first();
        if (!$odp) {
            $odp = Odp::whereRaw('LOWER(name) = ?', [$odpLower])->first();
        }

        if (!$odp) {
            // Selesaikan ODC & OLT induk
            $odc = null;
            if ($areaId) {
                $odc = Odc::where('area_id', $areaId)->first();
            }
            if (!$odc) {
                $odc = Odc::where('name', 'like', '%BTK%')->orWhere('name', 'like', '%BK%')->first();
            }
            if (!$odc) {
                $odc = Odc::first();
            }
            if (!$odc) {
                $olt = Olt::first() ?? Olt::create([
                    'name' => 'OLT-DEFAULT',
                    'ip_address' => '192.168.1.1',
                    'area_id' => $areaId,
                    'total_pon_ports' => 16,
                    'status' => 'active',
                ]);
                $odc = Odc::create([
                    'name' => 'ODC-DEFAULT',
                    'olt_id' => $olt->id,
                    'area_id' => $areaId,
                    'capacity' => 48,
                    'splitter_ratio' => '1:4',
                    'status' => 'active',
                ]);
            }

            $totalPorts = 8;
            if ($requiredPort > 16) {
                $totalPorts = 24;
            } elseif ($requiredPort > 8) {
                $totalPorts = 16;
            }

            $odp = Odp::create([
                'name' => $firstCand,
                'odc_id' => $odc ? $odc->id : null,
                'area_id' => $areaId ?: ($odc ? $odc->area_id : null),
                'total_ports' => $totalPorts,
                'used_ports' => 0,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'status' => 'active',
            ]);

            // Buat port fisik 1..total_ports
            for ($p = 1; $p <= (int)$odp->total_ports; $p++) {
                OdpPort::firstOrCreate(
                    ['odp_id' => $odp->id, 'port_number' => $p],
                    ['status' => 'available']
                );
            }
        } else {
            if ($requiredPort > (int)$odp->total_ports) {
                $odp->update(['total_ports' => $requiredPort]);
            }
            for ($p = 1; $p <= max((int)$odp->total_ports, $requiredPort); $p++) {
                OdpPort::firstOrCreate(
                    ['odp_id' => $odp->id, 'port_number' => $p],
                    ['status' => 'available']
                );
            }
        }

        $runtimeOdpsCache[$odpLower] = $odp->id;
        return $odp;
    }

    /**
     * Resolve Sales User ID with fuzzy matching, name typo tolerance, soundex/similar_text,
     * employee table fallback, and multi-field identification (email, phone, NIK, referral code).
     *
     * @return array [ ?int $userId, string $matchMethod, ?string $matchedUserName ]
     */
    public static function resolveSalesUser(
        ?string $salesRef,
        array $usersCache,              // [strtolower(email) => id]
        array $userNamesCache,          // [strtolower(name) => id]
        array $userPhonesCache,         // [digits => id]
        array $affiliateCodesCache,     // [code => id]
        array $employeesIakCache,       // [iak => empId]
        $allUsersList = [],             // collection/array of User models/arrays
        $allEmployeesList = []          // collection/array of Employee models/arrays
    ): array
    {
        if (empty($salesRef)) {
            return [null, 'none', null];
        }

        $trimmed = trim((string) $salesRef);
        if ($trimmed === '' || $trimmed === '-') {
            return [null, 'none', null];
        }

        $lowerRef = strtolower($trimmed);

        // 1. Direct Email Match
        if (isset($usersCache[$lowerRef])) {
            return [$usersCache[$lowerRef], 'email_exact', $trimmed];
        }

        // 2. Direct Name Match
        if (isset($userNamesCache[$lowerRef])) {
            return [$userNamesCache[$lowerRef], 'name_exact', $trimmed];
        }

        // 3. Referral / Affiliate Code Match
        if (!empty($affiliateCodesCache) && isset($affiliateCodesCache[$lowerRef])) {
            return [$affiliateCodesCache[$lowerRef], 'affiliate_code', $trimmed];
        }

        // 4. Stripped Titles/Parentheses (e.g. "Deden Kurnia (Teknisi)" -> "Deden Kurnia")
        $strippedName = strtolower(trim(preg_replace('/\s*[\(\[\-].*?[\)\]\-]?$/', '', $trimmed)));
        if (!empty($strippedName) && isset($userNamesCache[$strippedName])) {
            return [$userNamesCache[$strippedName], 'stripped_name', $strippedName];
        }

        // 5. Phone digits match
        $cleanDigits = preg_replace('/[^0-9]/', '', $trimmed);
        if (strlen($cleanDigits) >= 8 && !empty($userPhonesCache) && isset($userPhonesCache[$cleanDigits])) {
            return [$userPhonesCache[$cleanDigits], 'phone', $cleanDigits];
        }

        // 6. Employee NIK / IAK match
        if (!empty($employeesIakCache) && isset($employeesIakCache[$lowerRef])) {
            $empId = $employeesIakCache[$lowerRef];
            $emp = \App\Models\Employee::find($empId);
            if ($emp && $emp->email && isset($usersCache[strtolower(trim($emp->email))])) {
                return [$usersCache[strtolower(trim($emp->email))], 'employee_iak', $emp->name];
            }
        }

        // 7. Alphanumeric Normalized Name Match (e.g. "Hikmah Aprilianti" -> "hikmahaprilianti")
        $normInput = preg_replace('/[^a-z0-9]/', '', $lowerRef);
        if ($normInput !== '') {
            foreach ($userNamesCache as $nameKey => $uid) {
                if (preg_replace('/[^a-z0-9]/', '', $nameKey) === $normInput) {
                    return [$uid, 'name_normalized', $nameKey];
                }
            }
        }

        // 8. High Similarity / Levenshtein / Word Matching (handles "HIKMAH APRILIAYANTI" -> "Hikmah Aprilianti")
        $bestUid = null;
        $highestScore = 0;
        $matchedName = null;

        $inputWords = array_values(array_filter(explode(' ', preg_replace('/[^a-z0-9\s]/', '', $lowerRef))));

        foreach ($allUsersList as $u) {
            $uName = is_array($u) ? ($u['name'] ?? '') : ($u->name ?? '');
            $uId = is_array($u) ? ($u['id'] ?? null) : ($u->id ?? null);
            if (!$uId || !$uName) continue;

            $uNameLower = strtolower(trim($uName));

            // similar_text percentage
            similar_text($lowerRef, $uNameLower, $percent);
            if ($percent >= 80 && $percent > $highestScore) {
                $highestScore = $percent;
                $bestUid = $uId;
                $matchedName = $uName;
            }

            // Word-level matching
            $uWords = array_values(array_filter(explode(' ', preg_replace('/[^a-z0-9\s]/', '', $uNameLower))));
            if (!empty($inputWords) && !empty($uWords)) {
                // If first word matches exactly (e.g. "Hikmah" == "Hikmah")
                if ($inputWords[0] === $uWords[0]) {
                    if (count($inputWords) > 1 && count($uWords) > 1) {
                        $lev = levenshtein($inputWords[1], $uWords[1]);
                        if ($lev <= 3 && 90 > $highestScore) {
                            $highestScore = 90;
                            $bestUid = $uId;
                            $matchedName = $uName;
                        }
                    } elseif (75 > $highestScore) {
                        $highestScore = 75;
                        $bestUid = $uId;
                        $matchedName = $uName;
                    }
                }
            }
        }

        if ($bestUid && $highestScore >= 75) {
            return [$bestUid, "fuzzy_similarity_{$highestScore}", $matchedName];
        }

        // 9. Employee table check if not found in User list
        foreach ($allEmployeesList as $emp) {
            $empName = is_array($emp) ? ($emp['name'] ?? '') : ($emp->name ?? '');
            $empEmail = is_array($emp) ? ($emp['email'] ?? '') : ($emp->email ?? '');
            if (!$empName) continue;

            $empNameLower = strtolower(trim($empName));
            similar_text($lowerRef, $empNameLower, $percent);
            if ($percent >= 80) {
                $matchedEmail = strtolower(trim($empEmail));
                if ($matchedEmail && isset($usersCache[$matchedEmail])) {
                    return [$usersCache[$matchedEmail], "employee_fuzzy_{$percent}", $empName];
                }
            }
        }

        return [null, 'none', null];
    }

    /**
     * Resolve multiple technicians from comma/slash/semicolon/&/dan separated string
     *
     * @return array List of unique resolved user IDs
     */
    public static function resolveMultipleTechnicians(
        ?string $techRef,
        array $usersCache,
        array $userNamesCache,
        array $userPhonesCache,
        array $affiliateCodesCache,
        array $employeesIakCache,
        $allUsersList = [],
        $allEmployeesList = [],
        array &$matchedNames = []
    ): array {
        if (empty($techRef)) {
            return [];
        }

        $trimmed = trim((string) $techRef);
        if ($trimmed === '' || $trimmed === '-' || $trimmed === '?' || strtolower($trimmed) === 'null') {
            return [];
        }

        // Split by delimiter: comma, semicolon, slash, backslash, ampersand, plus, pipe, newline, ' - ', ' – ', 'dan', 'and', 'bersama', 'with'
        $tokens = preg_split('/[,;\/\\\\&+|]|\s+[-–—]\s+|\r?\n|\b(?:dan|and|bersama|with)\b/iu', $trimmed);
        $resolvedIds = [];
        $matchedNames = [];

        foreach ($tokens as $token) {
            $token = trim($token);
            if ($token === '' || $token === '-' || $token === '?' || strtolower($token) === 'null') {
                continue;
            }

            // Clean token: strip numbering ("1. ", "- ") and role prefixes ("Teknisi: ", "Helper: ")
            $cleanToken = preg_replace('/^\s*[\d\.\-\)\*]+\s*/', '', $token);
            $cleanToken = preg_replace('/^(?:teknisi|helper|petugas|surveyor)\s*[:\-]\s*/i', '', $cleanToken);
            $cleanToken = trim($cleanToken);
            if ($cleanToken === '') {
                $cleanToken = $token;
            }

            [$uid, $method, $mName] = self::resolveSalesUser(
                $cleanToken,
                $usersCache,
                $userNamesCache,
                $userPhonesCache,
                $affiliateCodesCache,
                $employeesIakCache,
                $allUsersList,
                $allEmployeesList
            );

            if ($uid && !in_array($uid, $resolvedIds)) {
                $resolvedIds[] = $uid;
                if ($mName && !in_array($mName, $matchedNames)) {
                    $matchedNames[] = $mName;
                }
            }
        }

        // Fallback: If tokenized lookup found nothing, try full string lookup directly
        if (empty($resolvedIds)) {
            [$uid, $method, $mName] = self::resolveSalesUser(
                $trimmed,
                $usersCache,
                $userNamesCache,
                $userPhonesCache,
                $affiliateCodesCache,
                $employeesIakCache,
                $allUsersList,
                $allEmployeesList
            );
            if ($uid) {
                $resolvedIds[] = $uid;
                if ($mName) {
                    $matchedNames[] = $mName;
                }
            }
        }

        return $resolvedIds;
    }

    /**
     * Master schema definition per category
     */
    public static function getCategoryDefinitions(): array
    {
        return [
            'customers' => [
                'title' => 'Data Pelanggan (Master 6 Tahap)',
                'description' => 'Template utama dan terlengkap untuk seluruh siklus pelanggan: Booking, Jadwal Survey, Hasil Survey, Jadwal Pasang, Laporan Instalasi & ONT, hingga Aktivasi Layanan.',
                'target_table' => 'customers',
                'id_column' => 'customer_code',
                'headers' => [
                    // ── 1. BOOKING & BIODATA ───────────────────────────────
                    'kode_pelanggan' => ['label' => 'Kode Pelanggan (CUS-XXXXXX / Kosongkan untuk auto-generate)', 'required' => false, 'db' => 'customer_code'],
                    'nama_lengkap' => ['label' => 'Nama Lengkap Pelanggan', 'required' => true, 'db' => 'name'],
                    'nomor_wa' => ['label' => 'Nomor WhatsApp / HP', 'required' => true, 'db' => 'phone'],
                    'email' => ['label' => 'Alamat Email', 'required' => false, 'db' => 'email'],
                    'nama_area' => ['label' => 'Nama Area / Wilayah (Otomatis cocokkan/buat baru)', 'required' => true, 'db' => 'area'],
                    'alamat_jalan' => ['label' => 'Detail Alamat / Jalan', 'required' => true, 'db' => 'address_detail'],
                    'rt_rw' => ['label' => 'RT / RW (misal: 02/05)', 'required' => false, 'db' => 'rt_rw'],
                    'kelurahan_desa' => ['label' => 'Desa / Kelurahan', 'required' => false, 'db' => 'village'],
                    'kecamatan' => ['label' => 'Kecamatan', 'required' => false, 'db' => 'district'],
                    'latitude' => ['label' => 'Latitude Koordinat Lokasi', 'required' => false, 'db' => 'latitude'],
                    'longitude' => ['label' => 'Longitude Koordinat Lokasi', 'required' => false, 'db' => 'longitude'],
                    'username_sales' => ['label' => 'Sales / Karyawan Pendaftar (Nama / Email / No HP / ID)', 'required' => false, 'db' => 'sales_ref'],
                    'catatan' => ['label' => 'Catatan Tambahan / Booking', 'required' => false, 'db' => 'notes'],

                    // ── 2. JADWAL SURVEY ───────────────────────────────────
                    'tgl_jadwal_survey' => ['label' => 'Tanggal Jadwal Survey (DD/MM/YYYY)', 'required' => false, 'db' => 'survey_scheduled_date'],
                    'jam_jadwal_survey' => ['label' => 'Jam Jadwal Survey (HH:MM, misal 09:00)', 'required' => false, 'db' => 'survey_scheduled_time'],
                    'teknisi_survey' => ['label' => 'Teknisi / Surveyor (Nama / Email / No HP - Bisa lebih dari 1 teknisi, pisahkan koma)', 'required' => false, 'db' => 'surveyor_id'],
                    'status_jadwal_survey' => ['label' => 'Status Jadwal Survey (scheduled / working / done / cancelled)', 'required' => false, 'db' => 'survey_schedule_status'],

                    // ── 3. HASIL LAPORAN SURVEY ────────────────────────────
                    'tgl_survey' => ['label' => 'Tanggal Realisasi Survey (DD/MM/YYYY)', 'required' => false, 'db' => 'survey_date'],
                    'nama_odp' => ['label' => 'Nama ODP Terpilih / Terpasang', 'required' => false, 'db' => 'odp_name'],
                    'nomor_port_odp' => ['label' => 'Nomor Port ODP (1..N)', 'required' => false, 'db' => 'port_number'],
                    'jarak_tarikan_meter' => ['label' => 'Jarak Tarikan Kabel (Meter, misal: 50 - Auto isi Jarak Survey & Material Kabel Frecon)', 'required' => false, 'db' => 'distance_meters'],
                    'kelayakan_survey' => ['label' => 'Kelayakan Survey (layak / feasible / tidak_layak / not_feasible)', 'required' => false, 'db' => 'feasibility'],
                    'catatan_survey' => ['label' => 'Catatan Hasil Laporan Survey', 'required' => false, 'db' => 'survey_notes'],

                    // ── 4. JADWAL PASANG ───────────────────────────────────
                    'tgl_jadwal_pasang' => ['label' => 'Tanggal Jadwal Pasang (DD/MM/YYYY)', 'required' => false, 'db' => 'installation_scheduled_date'],
                    'jam_jadwal_pasang' => ['label' => 'Jam Jadwal Pasang (HH:MM, misal 10:00)', 'required' => false, 'db' => 'installation_scheduled_time'],
                    'teknisi_pasang' => ['label' => 'Teknisi Instalasi Pasang (Nama / Email / No HP - Bisa lebih dari 1 teknisi, pisahkan koma)', 'required' => false, 'db' => 'technician_id'],
                    'status_jadwal_pasang' => ['label' => 'Status Jadwal Pasang (scheduled / working / done / cancelled)', 'required' => false, 'db' => 'installation_schedule_status'],
                    'catatan_jadwal_pasang' => ['label' => 'Catatan Penugasan Pemasangan', 'required' => false, 'db' => 'installation_schedule_notes'],

                    // ── 5. LAPORAN INSTALASI & PERANGKAT ONT ───────────────
                    'sn_ont' => ['label' => 'Serial Number Modem ONT (ZTEG..., HWTC... - Auto masuk Data ONT & Alokasi Perangkat)', 'required' => false, 'db' => 'serial_number'],
                    'mac_ont' => ['label' => 'MAC Address Modem ONT (XX:XX:XX:XX:XX:XX)', 'required' => false, 'db' => 'mac_address'],
                    'merk_ont' => ['label' => 'Merk Modem (ZTE / Huawei / Fiberhome)', 'required' => false, 'db' => 'brand'],
                    'tipe_model' => ['label' => 'Tipe Model Modem (F609 / HG8546M, dll)', 'required' => false, 'db' => 'model'],
                    'redaman_rx' => ['label' => 'Redaman Optik Rx (dBm, misal: -20.50)', 'required' => false, 'db' => 'rx_power'],
                    'jam_mulai_pasang' => ['label' => 'Jam Pasang Mulai (HH:MM)', 'required' => false, 'db' => 'start_time'],
                    'jam_selesai_pasang' => ['label' => 'Jam Pasang Selesai (HH:MM)', 'required' => false, 'db' => 'end_time'],
                    'ip_login_ont' => ['label' => 'IP Address Login ONT (misal: 192.168.1.1 - Auto masuk Data ONT)', 'required' => false, 'db' => 'ip_login'],
                    'user_login_ont' => ['label' => 'Username Login ONT (default: admin - Auto masuk Data ONT)', 'required' => false, 'db' => 'login_user'],
                    'pass_login_ont' => ['label' => 'Password Login ONT (default: admin - Auto masuk Data ONT)', 'required' => false, 'db' => 'login_password'],
                    'free_hotspot' => ['label' => 'Hotspot Gratis ONT (ya / tidak)', 'required' => false, 'db' => 'free_hotspot'],
                    'user_hotspot' => ['label' => 'Username Hotspot ONT (Opsional)', 'required' => false, 'db' => 'hotspot_user'],
                    'pass_hotspot' => ['label' => 'Password Hotspot ONT (Opsional)', 'required' => false, 'db' => 'hotspot_password'],

                    // ── 6. AKTIVASI & BILLING LAYANAN ──────────────────────
                    'nama_paket' => ['label' => 'Nama Paket Internet (Master Paket)', 'required' => false, 'db' => 'package_name'],
                    'tarif_bulanan' => ['label' => 'Tarif Bulanan (Rp)', 'required' => true, 'db' => 'base_amount'],
                    'biaya_pasang' => ['label' => 'Biaya Pasang Baru / PSB (Rp)', 'required' => false, 'db' => 'installation_fee'],
                    'status_layanan' => ['label' => 'Status Layanan (berbayar / gratis / free_home)', 'required' => false, 'db' => 'service_status'],
                    'jenis_billing' => ['label' => 'Jenis Billing (prabayar / pascabayar)', 'required' => false, 'db' => 'billing_type'],
                    'status_pelanggan' => ['label' => 'Status Pelanggan (active / booking / survey / installing / suspended / terminated)', 'required' => true, 'db' => 'status'],
                    'tgl_registrasi' => ['label' => 'Tanggal Registrasi (DD/MM/YYYY)', 'required' => false, 'db' => 'registration_date'],
                    'tgl_aktivasi' => ['label' => 'Tanggal Aktivasi Layanan (DD/MM/YYYY)', 'required' => false, 'db' => 'activation_date'],
                    'username_pppoe' => ['label' => 'Username Akun PPPoE (Auto masuk Data ONT & Pelanggan)', 'required' => false, 'db' => 'pppoe_user'],
                    'password_pppoe' => ['label' => 'Password Akun PPPoE (Auto masuk Data ONT & Pelanggan)', 'required' => false, 'db' => 'pppoe_password'],
                    'vlan_id' => ['label' => 'VLAN ID PPPoE (Opsional)', 'required' => false, 'db' => 'vlan_id'],
                    'mode_akses' => ['label' => 'Mode Akses (PPPOE / STATIC / DHCP / VOUCHER / BRIDGE)', 'required' => false, 'db' => 'access_mode'],
                ],
                'sample' => [
                    [
                        // Sample 1: Pelanggan Aktif Berbayar (Siklus Lengkap 6 Tahap)
                        'kode_pelanggan' => '', // Kosongkan agar dibuatkan otomatis kode unik oleh sistem (CUS-XXXXXX)
                        'nama_lengkap' => 'Ahmad Subardjo',
                        'nomor_wa' => '081234567890',
                        'email' => 'ahmad@example.com',
                        'nama_area' => 'Area Timur',
                        'alamat_jalan' => 'Jl. Mawar No. 12',
                        'rt_rw' => '02/05',
                        'kelurahan_desa' => 'Sukasari',
                        'kecamatan' => 'Cimahi',
                        'latitude' => '-6.891234',
                        'longitude' => '107.567890',
                        'username_sales' => 'Deden Kurnia',
                        'catatan' => 'Pelanggan Aktif Berbayar (Home 20 Mbps)',
                        'tgl_jadwal_survey' => '08/01/2026',
                        'jam_jadwal_survey' => '09:00',
                        'teknisi_survey' => 'Dasep Juliandi, Riski Maulana',
                        'status_jadwal_survey' => 'done',
                        'tgl_survey' => '08/01/2026',
                        'nama_odp' => 'ODP-TMR-01-A',
                        'nomor_port_odp' => 1,
                        'jarak_tarikan_meter' => 45,
                        'kelayakan_survey' => 'layak',
                        'catatan_survey' => 'Jalur tiang PLN aman dan redaman bagus',
                        'tgl_jadwal_pasang' => '10/01/2026',
                        'jam_jadwal_pasang' => '10:00',
                        'teknisi_pasang' => 'Dasep Juliandi, Rafli Agustian',
                        'status_jadwal_pasang' => 'done',
                        'catatan_jadwal_pasang' => 'Pemasangan rapi dan ONT normal',
                        'sn_ont' => 'ZTEG98765432',
                        'mac_ont' => 'CC:2D:21:4A:88:01',
                        'merk_ont' => 'ZTE',
                        'tipe_model' => 'F609',
                        'redaman_rx' => -20.50,
                        'jam_mulai_pasang' => '10:00',
                        'jam_selesai_pasang' => '11:30',
                        'ip_login_ont' => '192.168.1.1',
                        'user_login_ont' => 'admin',
                        'pass_login_ont' => 'admin',
                        'free_hotspot' => 'tidak',
                        'user_hotspot' => '',
                        'pass_hotspot' => '',
                        'nama_paket' => 'Home 20 Mbps',
                        'tarif_bulanan' => 175000,
                        'biaya_pasang' => 0,
                        'status_layanan' => 'berbayar',
                        'jenis_billing' => 'prabayar',
                        'status_pelanggan' => 'active',
                        'tgl_registrasi' => '08/01/2026',
                        'tgl_aktivasi' => '10/01/2026',
                        'username_pppoe' => 'ahmad_subardjo',
                        'password_pppoe' => 'subardjo123',
                        'vlan_id' => '100',
                        'mode_akses' => 'PPPOE',
                    ],
                    [
                        // Sample 2: Pelanggan Aktif Free Home (Voucher Rumahan ONT)
                        'kode_pelanggan' => '', // Kosongkan agar dibuatkan otomatis kode unik oleh sistem (CUS-XXXXXX)
                        'nama_lengkap' => 'Siti Nurhaliza',
                        'nomor_wa' => '085811223344',
                        'email' => '',
                        'nama_area' => 'Area Timur',
                        'alamat_jalan' => 'Jl. Melati No. 8',
                        'rt_rw' => '01/02',
                        'kelurahan_desa' => 'Sukasari',
                        'kecamatan' => 'Cimahi',
                        'latitude' => '-6.892300',
                        'longitude' => '107.568100',
                        'username_sales' => 'Deden Kurnia',
                        'catatan' => 'Pelanggan Aktif Free Home (Voucher Rumahan ONT)',
                        'tgl_jadwal_survey' => '14/01/2026',
                        'jam_jadwal_survey' => '13:00',
                        'teknisi_survey' => 'Dasep Juliandi',
                        'status_jadwal_survey' => 'done',
                        'tgl_survey' => '14/01/2026',
                        'nama_odp' => 'ODP-TMR-01-A',
                        'nomor_port_odp' => 2,
                        'jarak_tarikan_meter' => 60,
                        'kelayakan_survey' => 'layak',
                        'catatan_survey' => 'Dekat dengan ODP',
                        'tgl_jadwal_pasang' => '15/01/2026',
                        'jam_jadwal_pasang' => '09:00',
                        'teknisi_pasang' => 'Dasep Juliandi',
                        'status_jadwal_pasang' => 'done',
                        'catatan_jadwal_pasang' => 'Hotspot voucher aktif',
                        'sn_ont' => 'HWTC11223344',
                        'mac_ont' => 'CC:2D:21:4A:88:02',
                        'merk_ont' => 'Huawei',
                        'tipe_model' => 'HG8546M',
                        'redaman_rx' => -20.10,
                        'jam_mulai_pasang' => '09:00',
                        'jam_selesai_pasang' => '10:15',
                        'ip_login_ont' => '192.168.1.1',
                        'user_login_ont' => 'admin',
                        'pass_login_ont' => 'admin',
                        'free_hotspot' => 'ya',
                        'user_hotspot' => 'hotspot_siti',
                        'pass_hotspot' => 'siti123',
                        'nama_paket' => '',
                        'tarif_bulanan' => 0,
                        'biaya_pasang' => 0,
                        'status_layanan' => 'free_home',
                        'jenis_billing' => 'prabayar',
                        'status_pelanggan' => 'active',
                        'tgl_registrasi' => '14/01/2026',
                        'tgl_aktivasi' => '15/01/2026',
                        'username_pppoe' => '',
                        'password_pppoe' => '',
                        'vlan_id' => '',
                        'mode_akses' => 'VOUCHER',
                    ],
                    [
                        // Sample 3: Pelanggan Tahap Penugasan Pasang (Installing - Menunggu Pasang)
                        'kode_pelanggan' => 'CUS-001003',
                        'nama_lengkap' => 'Bambang Irawan',
                        'nomor_wa' => '085712345678',
                        'email' => '',
                        'nama_area' => 'Area Barat',
                        'alamat_jalan' => 'Jl. Anggrek No. 45',
                        'rt_rw' => '01/03',
                        'kelurahan_desa' => 'Bojongsoang',
                        'kecamatan' => 'Bojongsoang',
                        'latitude' => '-6.912345',
                        'longitude' => '107.612345',
                        'username_sales' => 'Deden Kurnia',
                        'catatan' => 'Survey Selesai, Menunggu Jadwal Pasang',
                        'tgl_jadwal_survey' => '18/01/2026',
                        'jam_jadwal_survey' => '10:00',
                        'teknisi_survey' => 'Dasep Juliandi',
                        'status_jadwal_survey' => 'done',
                        'tgl_survey' => '18/01/2026',
                        'nama_odp' => 'ODP-TMR-01-A',
                        'nomor_port_odp' => 3,
                        'jarak_tarikan_meter' => 75,
                        'kelayakan_survey' => 'layak',
                        'catatan_survey' => 'Jalur aman, tarikan kabel 75 meter',
                        'tgl_jadwal_pasang' => '22/01/2026',
                        'jam_jadwal_pasang' => '10:00',
                        'teknisi_pasang' => 'Dasep Juliandi',
                        'status_jadwal_pasang' => 'scheduled',
                        'catatan_jadwal_pasang' => 'Siapkan kabel dropcore 100m',
                        'sn_ont' => '',
                        'mac_ont' => '',
                        'merk_ont' => 'ZTE',
                        'tipe_model' => 'F609',
                        'redaman_rx' => '',
                        'jam_mulai_pasang' => '',
                        'jam_selesai_pasang' => '',
                        'ip_login_ont' => '',
                        'user_login_ont' => '',
                        'pass_login_ont' => '',
                        'free_hotspot' => 'tidak',
                        'user_hotspot' => '',
                        'pass_hotspot' => '',
                        'nama_paket' => 'Home 30 Mbps',
                        'tarif_bulanan' => 220000,
                        'biaya_pasang' => 50000,
                        'status_layanan' => 'berbayar',
                        'jenis_billing' => 'prabayar',
                        'status_pelanggan' => 'installing',
                        'tgl_registrasi' => '18/01/2026',
                        'tgl_aktivasi' => '',
                        'username_pppoe' => 'bambang_irawan',
                        'password_pppoe' => 'irawan30',
                        'vlan_id' => '100',
                        'mode_akses' => 'PPPOE',
                    ],
                    [
                        // Sample 4: Calon Pelanggan Baru Tahap Booking / Jadwal Survey
                        'kode_pelanggan' => 'CUS-001004',
                        'nama_lengkap' => 'Rina Wijayanti',
                        'nomor_wa' => '081399887766',
                        'email' => '',
                        'nama_area' => 'Area Barat',
                        'alamat_jalan' => 'Jl. Kenanga No. 17',
                        'rt_rw' => '03/01',
                        'kelurahan_desa' => 'Bojongsoang',
                        'kecamatan' => 'Bojongsoang',
                        'latitude' => '-6.914500',
                        'longitude' => '107.615200',
                        'username_sales' => 'Deden Kurnia',
                        'catatan' => 'Calon Pelanggan Baru Tahap Booking & Jadwal Survey',
                        'tgl_jadwal_survey' => '25/01/2026',
                        'jam_jadwal_survey' => '14:00',
                        'teknisi_survey' => 'Dasep Juliandi',
                        'status_jadwal_survey' => 'scheduled',
                        'tgl_survey' => '',
                        'nama_odp' => '',
                        'nomor_port_odp' => '',
                        'jarak_tarikan_meter' => '',
                        'kelayakan_survey' => '',
                        'catatan_survey' => '',
                        'tgl_jadwal_pasang' => '',
                        'jam_jadwal_pasang' => '',
                        'teknisi_pasang' => '',
                        'status_jadwal_pasang' => '',
                        'catatan_jadwal_pasang' => '',
                        'sn_ont' => '',
                        'mac_ont' => '',
                        'merk_ont' => '',
                        'tipe_model' => '',
                        'redaman_rx' => '',
                        'jam_mulai_pasang' => '',
                        'jam_selesai_pasang' => '',
                        'ip_login_ont' => '',
                        'user_login_ont' => '',
                        'pass_login_ont' => '',
                        'free_hotspot' => 'tidak',
                        'user_hotspot' => '',
                        'pass_hotspot' => '',
                        'nama_paket' => 'Home 20 Mbps',
                        'tarif_bulanan' => 175000,
                        'biaya_pasang' => 0,
                        'status_layanan' => 'berbayar',
                        'jenis_billing' => 'prabayar',
                        'status_pelanggan' => 'booking',
                        'tgl_registrasi' => '24/01/2026',
                        'tgl_aktivasi' => '',
                        'username_pppoe' => '',
                        'password_pppoe' => '',
                        'vlan_id' => '',
                        'mode_akses' => 'PPPOE',
                    ],
                ]
            ],

            'network' => [
                'title' => 'Data Jaringan (OLT, ODC, ODP, Port)',
                'description' => 'Migrasi struktur topologi jaringan FTTH: OLT, ODC, ODP, dan Port ke Pelanggan.',
                'target_table' => 'odps',
                'id_column' => 'nama_odp',
                'headers' => [
                    'nama_olt' => ['label' => 'Nama OLT / Server Induk', 'required' => true, 'db' => 'olt_name'],
                    'ip_olt' => ['label' => 'IP Address OLT', 'required' => false, 'db' => 'olt_ip'],
                    'pon_port_olt' => ['label' => 'Nomor PON Port OLT (1..16)', 'required' => false, 'db' => 'pon_port'],
                    'nama_odc' => ['label' => 'Nama ODC', 'required' => true, 'db' => 'odc_name'],
                    'splitter_odc' => ['label' => 'Splitter Ratio ODC (misal 1:4)', 'required' => false, 'db' => 'splitter_ratio'],
                    'nama_odp' => ['label' => 'Nama ODP', 'required' => true, 'db' => 'odp_name'],
                    'total_port_odp' => ['label' => 'Total Port ODP (8 / 16)', 'required' => true, 'db' => 'total_ports'],
                    'nomor_port' => ['label' => 'Nomor Port Fisik (1..N, Opsional - bisa diisi saat instalasi)', 'required' => false, 'db' => 'port_number'],
                    'status_port' => ['label' => 'Status Port (available/used/reserved/fault/stop)', 'required' => false, 'db' => 'port_status'],
                    'kode_pelanggan' => ['label' => 'Kode Pelanggan (Jika Terhubung)', 'required' => false, 'db' => 'customer_code'],
                    'sn_ont' => ['label' => 'Serial Number ONT', 'required' => false, 'db' => 'serial_number'],
                    'mac_ont' => ['label' => 'MAC Address ONT', 'required' => false, 'db' => 'mac_address'],
                    'vlan_id' => ['label' => 'VLAN ID PPPoE', 'required' => false, 'db' => 'vlan_id'],
                    'nama_area' => ['label' => 'Nama Area Wilayah ODP', 'required' => true, 'db' => 'area_name'],
                    'latitude' => ['label' => 'Latitude ODP', 'required' => false, 'db' => 'latitude'],
                    'longitude' => ['label' => 'Longitude ODP', 'required' => false, 'db' => 'longitude'],
                    'foto_odp' => ['label' => 'Nama Berkas / URL Foto Fisik ODP (Opsional)', 'required' => false, 'db' => 'photo'],
                ],
                'sample' => [
                    [
                        'nama_olt' => 'HIOSO HA7308C',
                        'ip_olt' => '10.10.10.1',
                        'pon_port_olt' => 1,
                        'nama_odc' => 'ODC-SNJY',
                        'splitter_odc' => '1:8',
                        'nama_odp' => 'ODP-CLD26',
                        'total_port_odp' => 8,
                        'nomor_port' => 1,
                        'status_port' => 'used',
                        'kode_pelanggan' => 'CUS-001001',
                        'sn_ont' => 'HWTC12345678',
                        'mac_ont' => 'CC:2D:21:4A:88:01',
                        'vlan_id' => '100',
                        'nama_area' => 'Area Timur',
                        'latitude' => '-6.892000',
                        'longitude' => '107.568000',
                    ],
                    [
                        'nama_olt' => 'HIOSO HA7308C',
                        'ip_olt' => '10.10.10.1',
                        'pon_port_olt' => 1,
                        'nama_odc' => 'ODC-SNJY',
                        'splitter_odc' => '1:8',
                        'nama_odp' => 'ODP-CLD26',
                        'total_port_odp' => 8,
                        'nomor_port' => 2,
                        'status_port' => 'used',
                        'kode_pelanggan' => 'CUS-001002',
                        'sn_ont' => 'HWTC87654321',
                        'mac_ont' => 'CC:2D:21:4A:88:02',
                        'vlan_id' => '100',
                        'nama_area' => 'Area Timur',
                        'latitude' => '-6.892000',
                        'longitude' => '107.568000',
                    ],
                    [
                        'nama_olt' => 'HIOSO HA7308C',
                        'ip_olt' => '10.10.10.1',
                        'pon_port_olt' => 1,
                        'nama_odc' => 'ODC-SNJY',
                        'splitter_odc' => '1:8',
                        'nama_odp' => 'ODP-CLD27',
                        'total_port_odp' => 16,
                        'nomor_port' => 1,
                        'status_port' => 'available',
                        'kode_pelanggan' => '',
                        'sn_ont' => '',
                        'mac_ont' => '',
                        'vlan_id' => '',
                        'nama_area' => 'Area Timur',
                        'latitude' => '-6.893100',
                        'longitude' => '107.569200',
                    ],
                    [
                        'nama_olt' => 'HIOSO HA7308C',
                        'ip_olt' => '10.10.10.1',
                        'pon_port_olt' => 1,
                        'nama_odc' => 'ODC-BTG',
                        'splitter_odc' => '1:4',
                        'nama_odp' => 'ODP-BTG01',
                        'total_port_odp' => 8,
                        'nomor_port' => 1,
                        'status_port' => 'used',
                        'kode_pelanggan' => 'CUS-001010',
                        'sn_ont' => 'ZTEG99998888',
                        'mac_ont' => 'A4:12:42:11:22:33',
                        'vlan_id' => '101',
                        'nama_area' => 'Area Barat',
                        'latitude' => '-6.885000',
                        'longitude' => '107.551000',
                    ],
                    [
                        'nama_olt' => 'HIOSO HA7308C',
                        'ip_olt' => '10.10.10.1',
                        'pon_port_olt' => 2,
                        'nama_odc' => 'ODC-BLK',
                        'splitter_odc' => '1:16',
                        'nama_odp' => 'ODP-BLK01',
                        'total_port_odp' => 8,
                        'nomor_port' => 1,
                        'status_port' => 'available',
                        'kode_pelanggan' => '',
                        'sn_ont' => '',
                        'mac_ont' => '',
                        'vlan_id' => '',
                        'nama_area' => 'Area Selatan',
                        'latitude' => '-6.910000',
                        'longitude' => '107.580000',
                    ],
                ]
            ],

            'booking_survey' => [
                'title' => 'Data Booking & Survey',
                'description' => 'Migrasi data calon pelanggan, hasil survey kelayakan ODP, dan petugas surveyor.',
                'target_table' => 'surveys',
                'id_column' => 'kode_pelanggan',
                'headers' => [
                    'kode_pelanggan' => ['label' => 'Kode Pelanggan', 'required' => true, 'db' => 'customer_code'],
                    'email_petugas_survey' => ['label' => 'Email / Username Petugas Survey (Bisa lebih dari 1 teknisi, pisahkan koma)', 'required' => true, 'db' => 'surveyor_email'],
                    'nama_odp' => ['label' => 'Nama ODP Terpilih', 'required' => false, 'db' => 'odp_name'],
                    'nomor_port' => ['label' => 'Nomor Port ODP', 'required' => false, 'db' => 'port_number'],
                    'jarak_meter' => ['label' => 'Jarak Penarikan Kabel (meter)', 'required' => false, 'db' => 'distance_meters'],
                    'hasil_kelayakan' => ['label' => 'Hasil Kelayakan (feasible/not_feasible)', 'required' => true, 'db' => 'feasibility'],
                    'redaman_sinyal' => ['label' => 'Redaman Sinyal (dBm)', 'required' => false, 'db' => 'signal_loss'],
                    'tgl_survey' => ['label' => 'Tanggal Survey (Tanggal/Bulan/Tahun: DD/MM/YYYY)', 'required' => false, 'db' => 'survey_date'],
                    'catatan_survey' => ['label' => 'Catatan Hasil Survey', 'required' => false, 'db' => 'notes'],
                ],
                'sample' => [
                    [
                        'kode_pelanggan' => 'CUS-001001',
                        'email_petugas_survey' => 'teknisi1@example.com',
                        'nama_odp' => 'ODP-TMR-01-A',
                        'nomor_port' => 1,
                        'jarak_meter' => 85,
                        'hasil_kelayakan' => 'feasible',
                        'redaman_sinyal' => -19.5,
                        'tgl_survey' => '11/01/2026',
                        'catatan_survey' => 'Jalur kabel aman lewat tiang PLN',
                    ]
                ]
            ],

            'installation_activation' => [
                'title' => 'Data Instalasi & Aktivasi Historis',
                'description' => 'Migrasi perangkat ONT, redaman, akun PPPoE, VLAN, dan riwayat aktivasi layanan.',
                'target_table' => 'onts',
                'id_column' => 'sn_ont',
                'headers' => [
                    'kode_pelanggan' => ['label' => 'Kode Pelanggan', 'required' => true, 'db' => 'customer_code'],
                    'teknisi_pasang' => ['label' => 'Teknisi Instalasi Pasang (Nama / Email / No HP - Bisa lebih dari 1 teknisi, pisahkan koma)', 'required' => false, 'db' => 'technician_id'],
                    'sn_ont' => ['label' => 'Serial Number Modem ONT', 'required' => true, 'db' => 'serial_number'],
                    'mac_address' => ['label' => 'MAC Address Modem', 'required' => false, 'db' => 'mac_address'],
                    'merk_ont' => ['label' => 'Merk Modem (ZTE/Huawei/dll)', 'required' => false, 'db' => 'brand'],
                    'tipe_model' => ['label' => 'Tipe Model Modem', 'required' => false, 'db' => 'model'],
                    'nama_odp' => ['label' => 'Nama ODP Terpasang', 'required' => true, 'db' => 'odp_name'],
                    'nomor_port_odp' => ['label' => 'Nomor Port ODP Terpasang (Opsional, diisi saat instalasi)', 'required' => false, 'db' => 'port_number'],
                    'redaman_rx' => ['label' => 'Redaman Optik Rx (dBm, misal: -21.50)', 'required' => true, 'db' => 'rx_power'],
                    'username_pppoe' => ['label' => 'Username PPPoE', 'required' => false, 'db' => 'pppoe_user'],
                    'password_pppoe' => ['label' => 'Password PPPoE', 'required' => false, 'db' => 'pppoe_password'],
                    'vlan_id' => ['label' => 'VLAN ID PPPoE', 'required' => false, 'db' => 'vlan_id'],
                    'mode_akses' => ['label' => 'Mode Akses (PPPOE/IPOE/BRIDGE)', 'required' => false, 'db' => 'access_mode'],
                    'tgl_aktivasi' => ['label' => 'Tanggal Aktivasi (Tanggal/Bulan/Tahun: DD/MM/YYYY)', 'required' => true, 'db' => 'activation_date'],
                    'lulus_audit_qc' => ['label' => 'Status Audit QC (1 = Lulus, 0 = Belum)', 'required' => false, 'db' => 'is_audited'],
                    'jam_pasang_mulai' => ['label' => 'Jam Pasang Mulai (HH:MM)', 'required' => false, 'db' => 'start_time'],
                    'jam_pasang_selesai' => ['label' => 'Jam Pasang Selesai (HH:MM)', 'required' => false, 'db' => 'end_time'],
                    'foto_redaman' => ['label' => 'Nama Berkas / URL Foto Redaman (Opsional)', 'required' => false, 'db' => 'photo_redaman'],
                    'foto_odp' => ['label' => 'Nama Berkas / URL Foto ODP (Opsional)', 'required' => false, 'db' => 'photo_odp'],
                    'foto_modem' => ['label' => 'Nama Berkas / URL Foto Modem ONT (Opsional)', 'required' => false, 'db' => 'photo_ont'],
                    'foto_pelanggan' => ['label' => 'Nama Berkas / URL Foto Pelanggan / Rumah (Opsional)', 'required' => false, 'db' => 'photo_customer'],
                    'foto_instalasi' => ['label' => 'Nama Berkas / URL Foto Jalur Instalasi (Opsional)', 'required' => false, 'db' => 'photo_installation'],
                ],
                'sample' => [
                    [
                        'kode_pelanggan' => 'CUS-001001',
                        'sn_ont' => 'ZTEG98765432',
                        'mac_address' => 'CC:2D:21:4A:88:01',
                        'merk_ont' => 'ZTE',
                        'tipe_model' => 'F609',
                        'nama_odp' => 'ODP-TMR-01-A',
                        'nomor_port_odp' => 1,
                        'redaman_rx' => -21.40,
                        'username_pppoe' => 'ahmad_subardjo',
                        'password_pppoe' => 'subardjo123',
                        'vlan_id' => '100',
                        'mode_akses' => 'PPPOE',
                        'tgl_aktivasi' => '12/01/2026',
                        'lulus_audit_qc' => 1,
                        'jam_pasang_mulai' => '09:00',
                        'jam_pasang_selesai' => '11:30',
                    ]
                ]
            ],

            'invoices' => [
                'title' => 'Data Tagihan / Invoice Historis',
                'description' => 'Migrasi invoice tagihan bulanan pelanggan yang lunas maupun belum lunas.',
                'target_table' => 'invoices',
                'id_column' => 'nomor_invoice',
                'headers' => [
                    'nomor_invoice' => ['label' => 'Nomor Invoice (INV-YYYYMM-XXXX)', 'required' => false, 'db' => 'invoice_number'],
                    'kode_pelanggan' => ['label' => 'Kode Pelanggan Terkait', 'required' => true, 'db' => 'customer_code'],
                    'bulan_periode' => ['label' => 'Bulan Periode (1 s/d 12)', 'required' => true, 'db' => 'period_month'],
                    'tahun_periode' => ['label' => 'Tahun Periode (misal: 2026)', 'required' => true, 'db' => 'period_year'],
                    'total_tagihan' => ['label' => 'Total Nominal Tagihan (Rp)', 'required' => true, 'db' => 'amount'],
                    'tgl_terbit' => ['label' => 'Tanggal Invoice Terbit (Tanggal/Bulan/Tahun: DD/MM/YYYY)', 'required' => true, 'db' => 'issued_date'],
                    'tgl_jatuh_tempo' => ['label' => 'Tanggal Jatuh Tempo (Tanggal/Bulan/Tahun: DD/MM/YYYY)', 'required' => true, 'db' => 'due_date'],
                    'status_invoice' => ['label' => 'Status Tagihan (unpaid/paid/partial/cancelled)', 'required' => true, 'db' => 'status'],
                    'jenis_tagihan' => ['label' => 'Jenis Tagihan (prabayar/pascabayar/prorata)', 'required' => false, 'db' => 'billing_type'],
                    'catatan_invoice' => ['label' => 'Catatan / Keterangan Tagihan', 'required' => false, 'db' => 'notes'],
                ],
                'sample' => [
                    [
                        'nomor_invoice' => 'INV-202601-0012',
                        'kode_pelanggan' => 'CUS-001001',
                        'bulan_periode' => 1,
                        'tahun_periode' => 2026,
                        'total_tagihan' => 175000,
                        'tgl_terbit' => '12/01/2026',
                        'tgl_jatuh_tempo' => '20/01/2026',
                        'status_invoice' => 'paid',
                        'jenis_tagihan' => 'prabayar',
                        'catatan_invoice' => 'Tagihan Periode Januari 2026',
                    ]
                ]
            ],

            'payments' => [
                'title' => 'Data Pembayaran Historis',
                'description' => 'Migrasi transaksi pembayaran pelanggan untuk rekonsiliasi invoice.',
                'target_table' => 'payments',
                'id_column' => 'nomor_referensi',
                'headers' => [
                    'nomor_invoice' => ['label' => 'Nomor Invoice yang Dibayar', 'required' => true, 'db' => 'invoice_number'],
                    'nominal_bayar' => ['label' => 'Nominal Pembayaran (Rp)', 'required' => true, 'db' => 'amount'],
                    'tgl_bayar' => ['label' => 'Tanggal Pembayaran (Tanggal/Bulan/Tahun: DD/MM/YYYY)', 'required' => true, 'db' => 'payment_date'],
                    'metode_bayar' => ['label' => 'Metode Bayar (cash/transfer/ewallet/auto_debit)', 'required' => true, 'db' => 'payment_method'],
                    'nomor_referensi' => ['label' => 'Nomor Bukti / Referensi Pembayaran', 'required' => false, 'db' => 'reference_number'],
                    'email_penerima' => ['label' => 'Email / Username Kasir Penerima', 'required' => false, 'db' => 'collector_email'],
                    'catatan' => ['label' => 'Catatan Pembayaran', 'required' => false, 'db' => 'notes'],
                ],
                'sample' => [
                    [
                        'nomor_invoice' => 'INV-202601-0012',
                        'nominal_bayar' => 175000,
                        'tgl_bayar' => '15/01/2026',
                        'metode_bayar' => 'transfer',
                        'nomor_referensi' => 'TRF-BCA-887192',
                        'email_penerima' => 'finance@example.com',
                        'catatan' => 'Lunas via Transfer BCA',
                    ]
                ]
            ],

            'employees' => [
                'title' => 'Data Karyawan & SDM',
                'description' => 'Migrasi data personalia, jabatan, area, tanggal bergabung (masa kerja), status kepegawaian, rekening bank/DANA/GoPay, dan akun login user.',
                'target_table' => 'employees',
                'id_column' => 'email',
                'headers' => [
                    'nama_lengkap' => ['label' => 'Nama Lengkap Karyawan', 'required' => true, 'db' => 'name'],
                    'nomor_iak' => ['label' => 'Nomor IAK / NIP Karyawan (Opsional)', 'required' => false, 'db' => 'iak_number'],
                    'posisi_jabatan' => ['label' => 'Posisi / Jabatan (Teknisi/CS/Sales/HRD/Manager/dll)', 'required' => false, 'db' => 'position'],
                    'email' => ['label' => 'Email Karyawan (Unik / Akun Login)', 'required' => true, 'db' => 'email'],
                    'nomor_telepon' => ['label' => 'Nomor HP / WhatsApp (Contoh: 085737412700)', 'required' => false, 'db' => 'phone'],
                    'nama_area' => ['label' => 'Nama Area Penempatan (Contoh: BC 1, BC 2, BC 3)', 'required' => false, 'db' => 'area_name'],
                    'tgl_bergabung' => ['label' => 'Tanggal Bergabung / Join Date (Tanggal/Bulan/Tahun: DD/MM/YYYY)', 'required' => false, 'db' => 'join_date'],
                    'tipe_karyawan' => ['label' => 'Tipe Kepegawaian (Tetap/Kontrak/Freelance/Magang)', 'required' => false, 'db' => 'employee_type'],
                    'gaji_pokok' => ['label' => 'Gaji Pokok (Rp, opsional)', 'required' => false, 'db' => 'base_salary'],
                    'metode_gaji' => ['label' => 'Metode Pembayaran (Transfer Bank/Cash/dll)', 'required' => false, 'db' => 'payment_method'],
                    'nama_bank' => ['label' => 'Nama Bank / E-Wallet (BCA/Mandiri/BRI/BNI/BSI/DANA/GoPay/dll)', 'required' => false, 'db' => 'bank_name'],
                    'nomor_rekening' => ['label' => 'Nomor Rekening / No. HP E-Wallet (DANA/GoPay)', 'required' => false, 'db' => 'bank_account_number'],
                    'nama_pemilik_rekening' => ['label' => 'Nama Pemilik Rekening / Akun (Atas Nama / a.n)', 'required' => false, 'db' => 'bank_account_holder'],
                    'alamat' => ['label' => 'Alamat Domisili Karyawan', 'required' => false, 'db' => 'address'],
                    'buat_akun_login' => ['label' => 'Buat Akun Login User? (ya/tidak - default: ya)', 'required' => false, 'db' => 'create_user'],
                    'password_login' => ['label' => 'Password Login Awal (Kosongkan = password123)', 'required' => false, 'db' => 'initial_password'],
                ],
                'sample' => [
                    [
                        'nama_lengkap' => 'Budi Santoso',
                        'nomor_iak' => 'EMP-2024-001',
                        'posisi_jabatan' => 'Teknisi',
                        'email' => 'budi.santoso@example.com',
                        'nomor_telepon' => '085737412700',
                        'nama_area' => 'BC 1',
                        'tgl_bergabung' => '15/03/2023',
                        'tipe_karyawan' => 'Tetap',
                        'gaji_pokok' => 3500000,
                        'metode_gaji' => 'Transfer Bank',
                        'nama_bank' => 'BCA',
                        'nomor_rekening' => '1234567890',
                        'nama_pemilik_rekening' => 'Budi Santoso',
                        'alamat' => 'Jl. Merdeka No. 45, Bandung',
                        'buat_akun_login' => 'ya',
                        'password_login' => '',
                    ],
                    [
                        'nama_lengkap' => 'Siti Rahmawati',
                        'nomor_iak' => 'EMP-2025-002',
                        'posisi_jabatan' => 'CS',
                        'email' => 'siti.rahmawati@example.com',
                        'nomor_telepon' => '085603000044',
                        'nama_area' => 'BC 2',
                        'tgl_bergabung' => '01/06/2025',
                        'tipe_karyawan' => 'Kontrak',
                        'gaji_pokok' => 3000000,
                        'metode_gaji' => 'Transfer Bank',
                        'nama_bank' => 'DANA',
                        'nomor_rekening' => '085603000044',
                        'nama_pemilik_rekening' => 'Siti Rahmawati',
                        'alamat' => 'Jl. Kenanga No. 12, Bandung',
                        'buat_akun_login' => 'ya',
                        'password_login' => '',
                    ],
                    [
                        'nama_lengkap' => 'Ahmad Fauzi',
                        'nomor_iak' => 'EMP-2025-003',
                        'posisi_jabatan' => 'Sales',
                        'email' => 'ahmad.fauzi@example.com',
                        'nomor_telepon' => '088213360441',
                        'nama_area' => 'BC 3',
                        'tgl_bergabung' => '10/01/2025',
                        'tipe_karyawan' => 'Tetap',
                        'gaji_pokok' => 3200000,
                        'metode_gaji' => 'Transfer Bank',
                        'nama_bank' => 'GoPay',
                        'nomor_rekening' => '088213360441',
                        'nama_pemilik_rekening' => 'Ahmad Fauzi',
                        'alamat' => 'Jl. Asia Afrika No. 88, Bandung',
                        'buat_akun_login' => 'ya',
                        'password_login' => '',
                    ],
                ]
            ],

            'resellers' => [
                'title' => 'Data Mitra Reseller & Biller',
                'description' => 'Migrasi data loket/konter reseller, tier kemitraan (regular/master), saldo awal, hak akses jual voucher/bayar tagihan, serta akun login.',
                'target_table' => 'resellers',
                'id_column' => 'nomor_wa',
                'headers' => [
                    'nama_outlet' => ['label' => 'Nama Konter / Loket Reseller', 'required' => true, 'db' => 'outlet_name'],
                    'nama_pemilik' => ['label' => 'Nama Pemilik / PIC (Default: Nama Outlet)', 'required' => false, 'db' => 'owner_name'],
                    'nomor_wa' => ['label' => 'Nomor WhatsApp / HP', 'required' => true, 'db' => 'phone'],
                    'email' => ['label' => 'Email Login (Opsional)', 'required' => false, 'db' => 'email'],
                    'nama_area' => ['label' => 'Area / Wilayah', 'required' => false, 'db' => 'area'],
                    'tier' => ['label' => 'Level Kemitraan (regular / master)', 'required' => false, 'db' => 'tier'],
                    'saldo_awal' => ['label' => 'Saldo Awal Loket (Rp)', 'required' => false, 'db' => 'balance'],
                    'status' => ['label' => 'Status (active / inactive / pending)', 'required' => false, 'db' => 'status'],
                    'bisa_voucher' => ['label' => 'Boleh Jual Voucher? (ya/tidak)', 'required' => false, 'db' => 'can_sell_vouchers'],
                    'bisa_bayar_tagihan' => ['label' => 'Boleh Loket Tagihan? (ya/tidak)', 'required' => false, 'db' => 'can_pay_bills'],
                    'kode_referral' => ['label' => 'Kode Referral (Opsional)', 'required' => false, 'db' => 'referral_code'],
                    'password_login' => ['label' => 'Password Login Awal (Kosongkan = 123456)', 'required' => false, 'db' => 'password'],
                ],
                'sample' => [
                    [
                        'nama_outlet' => 'Konter Jaya Cell',
                        'nama_pemilik' => 'Hendri Wijaya',
                        'nomor_wa' => '081299887766',
                        'email' => 'jaya.cell@example.com',
                        'nama_area' => 'Pusat',
                        'tier' => 'regular',
                        'saldo_awal' => 250000,
                        'status' => 'active',
                        'bisa_voucher' => 'ya',
                        'bisa_bayar_tagihan' => 'ya',
                        'kode_referral' => '',
                        'password_login' => '123456',
                    ],
                ],
            ],

            'vouchers' => [
                'title' => 'Data Voucher Hotspot',
                'description' => 'Migrasi stok voucher hotspot aktif maupun belum terpakai, profil paket voucher, harga jual, dan kepemilikan reseller.',
                'target_table' => 'vouchers',
                'id_column' => 'kode_voucher',
                'headers' => [
                    'kode_voucher' => ['label' => 'Kode / Username Voucher', 'required' => true, 'db' => 'username'],
                    'password' => ['label' => 'Password Voucher (Default sama dengan kode)', 'required' => false, 'db' => 'password'],
                    'nama_profil' => ['label' => 'Nama Profil / Paket Voucher (cth: 3 Jam, 1 Hari)', 'required' => true, 'db' => 'profile_name'],
                    'harga_jual' => ['label' => 'Harga Jual (Rp)', 'required' => false, 'db' => 'sell_price'],
                    'status' => ['label' => 'Status (unused / used / expired)', 'required' => false, 'db' => 'status'],
                    'durasi' => ['label' => 'Durasi Profil (cth: 3 Jam, 1 Hari - jika buat profil baru)', 'required' => false, 'db' => 'duration'],
                    'limit_kecepatan' => ['label' => 'Limit Kecepatan (cth: 5M/5M)', 'required' => false, 'db' => 'limit_rate'],
                    'nama_reseller' => ['label' => 'Nama Konter / Reseller Pemilik (Opsional)', 'required' => false, 'db' => 'reseller_name'],
                    'pembeli' => ['label' => 'Nama Pembeli (Opsional)', 'required' => false, 'db' => 'buyer_name'],
                    'no_hp_pembeli' => ['label' => 'No. HP Pembeli (Opsional)', 'required' => false, 'db' => 'buyer_phone'],
                ],
                'sample' => [
                    [
                        'kode_voucher' => 'VGC88123',
                        'password' => 'VGC88123',
                        'nama_profil' => 'Voucher 1 Hari',
                        'harga_jual' => 5000,
                        'status' => 'unused',
                        'durasi' => '1 Hari',
                        'limit_kecepatan' => '5M/5M',
                        'nama_reseller' => 'Konter Jaya Cell',
                        'pembeli' => '',
                        'no_hp_pembeli' => '',
                    ],
                ],
            ],
        ];
    }

    /**
     * Generate CSV content with UTF-8 BOM
     */
    public function generateTemplateCsv(string $category): string
    {
        $profile = $this->activeProfile();
        if ($denial = self::categoryDenialMessage($profile, $category)) {
            throw new \InvalidArgumentException($denial);
        }
        $defs = self::getCategoryDefinitionsForProfile($profile);
        if (!isset($defs[$category])) {
            throw new \InvalidArgumentException("Kategori {$category} tidak valid.");
        }

        $def = $defs[$category];
        $headers = array_keys($def['headers']);
        
        $output = fopen('php://memory', 'r+');
        // Add UTF-8 BOM so Excel opens it with correct encoding
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        // Add Excel separator directive so Windows Excel immediately splits columns by comma
        fwrite($output, "sep=,\r\n");

        // Write header row
        fputcsv($output, $headers, ',');

        // Write sample data rows
        foreach ($def['sample'] as $row) {
            $line = [];
            foreach ($headers as $h) {
                $line[] = $row[$h] ?? '';
            }
            fputcsv($output, $line, ',');
        }

        rewind($output);
        $csvContent = stream_get_contents($output);
        fclose($output);

        return $csvContent;
    }

    /**
     * Parse raw CSV string or uploaded file into associative array
     */
    public function parseCsv(string $content): array
    {
        // Strip BOM if present
        $bom = pack('H*', 'EFBBBF');
        $content = preg_replace("/^$bom/", '', $content);

        // Detect delimiter and check sep= directive
        $firstLine = strtok($content, "\r\n");
        $delimiter = ',';
        if (preg_match('/^sep=([;,|\t])/i', trim((string)$firstLine), $m)) {
            $delimiter = $m[1];
            $content = substr($content, strlen($firstLine));
            $content = ltrim($content, "\r\n");
        } else {
            $delimiter = (substr_count((string)$firstLine, ';') > substr_count((string)$firstLine, ',')) ? ';' : ',';
        }

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $content);
        rewind($stream);

        $data = [];
        $headers = null;

        while (($row = fgetcsv($stream, 0, $delimiter)) !== false) {
            if (empty($row) || (count($row) === 1 && trim((string)$row[0]) === '')) {
                continue;
            }

            if (!$headers) {
                $headers = array_map(function ($h) {
                    return trim(strtolower(str_replace([' ', '-', '.'], '_', (string)$h)));
                }, $row);
                continue;
            }

            if (count($row) === count($headers)) {
                $data[] = NetworkCredentials::importRow($headers, $row);
            } elseif (count($row) > 1) {
                $padded = array_pad($row, count($headers), '');
                $data[] = NetworkCredentials::importRow($headers, array_slice($padded, 0, count($headers)));
            }
        }

        fclose($stream);
        return $data;
    }

    /**
     * Dry Run Validator
     */
    public function dryRun(string $category, array $rows, array $options = []): array
    {
        $defs = self::getCategoryDefinitions();
        if (!isset($defs[$category])) {
            throw new \InvalidArgumentException("Kategori {$category} tidak ditemukan.");
        }
        if ($denial = self::categoryDenialMessage($this->activeProfile(), $category)) {
            throw new \InvalidArgumentException($denial);
        }

        $results = [];
        $totalValid = 0;
        $totalWarnings = 0;
        $totalErrors = 0;

        // Preload caches for fast lookups
        $areasCache = Area::pluck('id', 'name')->mapWithKeys(fn($id, $name) => [strtolower(trim($name)) => $id])->toArray();
        $areasNormalizedCache = [];
        foreach ($areasCache as $aName => $aId) {
            $norm = preg_replace('/[^a-z0-9]/', '', $aName);
            if ($norm !== '') {
                $areasNormalizedCache[$norm] = $aId;
            }
        }
        $packagesCache = InternetPackage::pluck('id', 'name')->mapWithKeys(fn($id, $name) => [strtolower(trim($name)) => $id])->toArray();
        $holdingPackagesCache = InternetPackage::withoutGlobalScopes()
            ->where('company_id', 1)
            ->pluck('id', 'name')
            ->mapWithKeys(fn($id, $name) => [strtolower(trim($name)) => $id])
            ->toArray();
        $usersCache = User::forCurrentCompany()->pluck('id', 'email')->mapWithKeys(fn($id, $email) => [strtolower($email) => $id])->toArray();
        $userNamesCache = User::forCurrentCompany()->pluck('id', 'name')->mapWithKeys(fn($id, $name) => [strtolower($name) => $id])->toArray();
        $customersCache = Customer::pluck('id', 'customer_code')->toArray();
        $globalCustomersCache = Customer::withoutGlobalScopes()->pluck('company_id', 'customer_code')->toArray();
        $odpsCollection = Odp::with('area')->get();
        $odpsCache = $odpsCollection->keyBy(fn($o) => strtolower(trim($o->name)));
        $odpsNormalizedCache = [];
        $odpsStrippedNormCache = [];
        foreach ($odpsCollection as $odp) {
            $rawLower = strtolower(trim($odp->name));
            $norm = preg_replace('/[^a-z0-9]/', '', $rawLower);
            if ($norm !== '') {
                $odpsNormalizedCache[$norm] = $odp;
            }
            $stripped = trim(preg_replace('/\s*\([^)]*\)/', '', $rawLower));
            $strippedNorm = preg_replace('/[^a-z0-9]/', '', $stripped);
            if ($strippedNorm !== '') {
                $odpsStrippedNormCache[$strippedNorm] = $odp;
            }
        }
        $allUsersList = User::forCurrentCompany()->get();
        $allEmployeesList = Employee::all();
        $invoicesCache = Invoice::pluck('id', 'invoice_number')->toArray();
        $employeesCache = Employee::pluck('id', 'email')->mapWithKeys(fn($id, $email) => [strtolower($email) => $id])->toArray();
        $employeesIakCache = Employee::whereNotNull('iak_number')->pluck('id', 'iak_number')->mapWithKeys(fn($id, $iak) => [strtolower($iak) => $id])->toArray();

        // Phone caches for users and employees
        $userPhonesCache = [];
        foreach (User::forCurrentCompany()->whereNotNull('phone')->get(['id', 'phone']) as $u) {
            $digits = preg_replace('/[^0-9]/', '', (string)$u->phone);
            if ($digits !== '') {
                $userPhonesCache[$digits] = $u->id;
                if (str_starts_with($digits, '62')) {
                    $userPhonesCache['0' . substr($digits, 2)] = $u->id;
                } elseif (str_starts_with($digits, '0')) {
                    $userPhonesCache['62' . substr($digits, 1)] = $u->id;
                }
            }
        }
        foreach (Employee::whereNotNull('phone')->get(['id', 'email', 'phone']) as $emp) {
            $digits = preg_replace('/[^0-9]/', '', (string)$emp->phone);
            if ($digits !== '' && $emp->email && isset($usersCache[strtolower(trim($emp->email))])) {
                $uId = $usersCache[strtolower(trim($emp->email))];
                $userPhonesCache[$digits] = $uId;
                if (str_starts_with($digits, '62')) {
                    $userPhonesCache['0' . substr($digits, 2)] = $uId;
                } elseif (str_starts_with($digits, '0')) {
                    $userPhonesCache['62' . substr($digits, 1)] = $uId;
                }
            }
        }

        $affiliateCodesCache = [];
        try {
            $affiliateCodesCache = \App\Models\AffiliateProfile::pluck('user_id', 'referral_code')
                ->mapWithKeys(fn($uid, $code) => [strtolower(trim((string)$code)) => $uid])
                ->toArray();
        } catch (\Throwable $e) {}

        $seenCustomerCodes = [];
        $seenInvoiceNumbers = [];
        $seenEmployeeEmails = [];
        $seenOntSerials = [];

        foreach ($rows as $index => $row) {
            $rowNum = $index + 1;
            $rowErrors = [];
            $rowWarnings = [];
            $rowInfos = [];
            $mapped = [];

            switch ($category) {
                case 'customers':
                    $this->validateCustomerRow(
                        $row, $rowErrors, $rowWarnings, $mapped,
                        $areasCache, $packagesCache, $usersCache, $userNamesCache, $customersCache,
                        $options, $areasNormalizedCache, $userPhonesCache, $affiliateCodesCache, $employeesIakCache,
                        $odpsCache, $odpsNormalizedCache, $odpsStrippedNormCache, $allUsersList, $allEmployeesList,
                        $rowInfos, $holdingPackagesCache, $globalCustomersCache, $seenCustomerCodes
                    );
                    break;
                case 'network':
                    $this->validateNetworkRow($row, $rowErrors, $rowWarnings, $mapped, $areasCache, $customersCache, $odpsCache, $options, $rowInfos);
                    break;
                case 'booking_survey':
                    $this->validateSurveyRow($row, $rowErrors, $rowWarnings, $mapped, $customersCache, $usersCache, $odpsCache, $odpsNormalizedCache, $odpsStrippedNormCache, $allUsersList, $allEmployeesList, $rowInfos, $userNamesCache, $userPhonesCache, $affiliateCodesCache, $employeesIakCache, $options);
                    break;
                case 'installation_activation':
                    $this->validateInstallationRow($row, $rowErrors, $rowWarnings, $mapped, $customersCache, $odpsCache, $odpsNormalizedCache, $odpsStrippedNormCache, $rowInfos, $usersCache, $userNamesCache, $userPhonesCache, $affiliateCodesCache, $employeesIakCache, $allUsersList, $allEmployeesList, $options, $seenOntSerials);
                    break;
                case 'invoices':
                    $this->validateInvoiceRow($row, $rowErrors, $rowWarnings, $mapped, $customersCache, $invoicesCache, $rowInfos, $seenInvoiceNumbers);
                    break;
                case 'payments':
                    $this->validatePaymentRow($row, $rowErrors, $rowWarnings, $mapped, $invoicesCache, $usersCache, $rowInfos);
                    break;
                case 'employees':
                    $this->validateEmployeeRow($row, $rowErrors, $rowWarnings, $mapped, $areasCache, $employeesCache, $employeesIakCache, $options, $areasNormalizedCache, $rowInfos, $seenEmployeeEmails);
                    break;
                case 'resellers':
                    $this->validateResellerRow($row, $rowErrors, $rowWarnings, $mapped, $areasCache, $areasNormalizedCache, $rowInfos);
                    break;
                case 'vouchers':
                    $this->validateVoucherRow($row, $rowErrors, $rowWarnings, $mapped, $rowInfos);
                    break;
            }

            $status = count($rowErrors) > 0 ? 'error' : (count($rowWarnings) > 0 ? 'warning' : 'valid');
            if ($status === 'valid') $totalValid++;
            elseif ($status === 'warning') $totalWarnings++;
            else $totalErrors++;

            $results[] = [
                'row_index' => $rowNum,
                'status' => $status,
                'raw' => $row,
                'mapped' => $mapped,
                'errors' => $rowErrors,
                'warnings' => $rowWarnings,
                'infos' => $rowInfos,
            ];
        }

        return [
            'summary' => [
                'total' => count($rows),
                'valid' => $totalValid,
                'warnings' => $totalWarnings,
                'errors' => $totalErrors,
                'total_rows' => count($rows),
                'valid_count' => $totalValid,
                'warning_count' => $totalWarnings,
                'error_count' => $totalErrors,
            ],
            'rows' => $results,
        ];
    }

    /**
     * Execute Import Transaction
     */
    public function execute(string $category, array $rows, array $options = []): array
    {
        // 1. Dry run first to verify consistency
        $dryRun = $this->dryRun($category, $rows, $options);
        if ($dryRun['summary']['errors'] > 0 && empty($options['skip_errors'])) {
            return [
                'success' => false,
                'message' => "Impor dibatalkan: ditemukan {$dryRun['summary']['errors']} baris dengan kesalahan. Perbaiki data sebelum melanjutkan.",
                'summary' => $dryRun['summary'],
                'errors' => array_filter($dryRun['rows'], fn($r) => $r['status'] === 'error')
            ];
        }

        $duplicateMode = $options['duplicate_mode'] ?? 'skip'; // skip | update
        $autoCreateArea = self::resolveBoolOption($options, ['auto_create_areas', 'auto_create_area'], true);
        $bypassMaterialStock = self::resolveBoolOption($options, ['bypass_material_stock'], true);
        $profile = $this->activeProfile();
        $bypassCommission = self::resolveBoolOption($options, ['bypass_commission'], true) || !$profile['commission'];
        $options['bypass_commission'] = $bypassCommission;
        if (!$profile['materials']) {
            // Preset tanpa Material Gudang: jangan pernah sinkron/potong stok material
            $bypassMaterialStock = true;
        }
        if (!$profile['network']) {
            $options['auto_create_odps'] = false;
        }
        if (!$profile['is_holding']) {
            // Mitra memakai 6 role standar: tidak membuat akun Sales otomatis berpassword default
            $options['auto_create_sales'] = false;
        }
        $bypassRadius = self::resolveBoolOption($options, ['bypass_radius'], true);
        $bypassWhatsapp = self::resolveBoolOption($options, ['bypass_whatsapp'], true);
        $batchId = 'BATCH-' . strtoupper($category) . '-' . date('YmdHis');

        $insertedCount = 0;
        $updatedCount = 0;
        $skippedCount = 0;
        $logs = [];

        $affectedOdpIds = [];
        $runtimeAreasCache = [];
        $runtimeSalesCache = [];
        $runtimeOdpsCache = [];
        $runtimePackagesCache = [];

        Customer::$isMigrating = true;
        Customer::$migrationBypassRadius = $bypassRadius;
        Customer::$migrationBypassCommission = $bypassCommission;
        Customer::$migrationBypassWhatsapp = $bypassWhatsapp;
        DB::beginTransaction();
        try {
            foreach ($dryRun['rows'] as $r) {
                if ($r['status'] === 'error') {
                    $skippedCount++;
                    continue;
                }

                $data = $r['mapped'];

                switch ($category) {
                    case 'customers':
                        $res = $this->importCustomerItem($data, $duplicateMode, $autoCreateArea, $options, $affectedOdpIds, $runtimeAreasCache, $runtimeSalesCache, $runtimeOdpsCache, $runtimePackagesCache);
                        break;
                    case 'network':
                        $res = $this->importNetworkItem($data, $duplicateMode, $autoCreateArea);
                        break;
                    case 'booking_survey':
                        $res = $this->importSurveyItem($data, $duplicateMode, $options);
                        break;
                    case 'installation_activation':
                        $res = $this->importInstallationItem($data, $duplicateMode, $options);
                        break;
                    case 'invoices':
                        $res = $this->importInvoiceItem($data, $duplicateMode);
                        break;
                    case 'payments':
                        $res = $this->importPaymentItem($data, $duplicateMode);
                        break;
                    case 'employees':
                        $res = $this->importEmployeeItem($data, $duplicateMode, $autoCreateArea);
                        break;
                    case 'resellers':
                        $res = $this->importResellerItem($data, $duplicateMode, $autoCreateArea);
                        break;
                    case 'vouchers':
                        $res = $this->importVoucherItem($data, $duplicateMode, $bypassRadius);
                        break;
                    default:
                        $res = 'skip';
                }

                if ($res === 'inserted') $insertedCount++;
                elseif ($res === 'updated') $updatedCount++;
                else $skippedCount++;
            }

            // Sync port counts and status for all touched ODPs in one fast pass
            if (!empty($affectedOdpIds)) {
                foreach (array_keys($affectedOdpIds) as $touchedOdpId) {
                    $odp = Odp::find($touchedOdpId);
                    if ($odp) {
                        $usedCount = OdpPort::where('odp_id', $touchedOdpId)->where('status', 'used')->count();
                        if ($usedCount === 0) {
                            $usedCount = Ont::where('odp_id', $touchedOdpId)->count();
                        }
                        $odp->update([
                            'used_ports' => $usedCount,
                            'status' => ($usedCount >= $odp->total_ports) ? 'full' : 'active'
                        ]);
                    }
                }
            }

            // Record to Audit Log
            $logEntity = match($category) {
                'employees' => new Employee(),
                'invoices' => new Invoice(),
                'payments' => new Payment(),
                'resellers' => new \App\Models\Reseller(),
                'vouchers' => new \App\Models\Voucher(),
                default => new Customer(),
            };

            $batchLabel = !empty($options['batch_label']) ? (' [' . $options['batch_label'] . ']') : '';
            AuditLog::createLog(
                "Data Migration ({$category})",
                $logEntity,
                null,
                'imported',
                "Batch {$batchId}{$batchLabel}: Sukses {$insertedCount} baru, {$updatedCount} diperbarui, {$skippedCount} dilewati."
            );

            // Auto-sync material stocks ONLY when bypass_material_stock is explicitly disabled
            if (!$bypassMaterialStock && in_array($category, ['customers', 'network', 'installation_activation'], true)) {
                self::syncMigrationMaterialStocks();
            }

            DB::commit();

            return [
                'success' => true,
                'batch_id' => $batchId,
                'message' => "Migrasi data {$category} berhasil diselesaikan.",
                'summary' => [
                    'total' => count($rows),
                    'inserted' => $insertedCount,
                    'updated' => $updatedCount,
                    'skipped' => $skippedCount,
                ],
                'created_count' => $insertedCount,
                'updated_count' => $updatedCount,
                'skipped_count' => $skippedCount,
                'failed_count' => 0,
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error("[DataMigrationService] Execute error on {$category}: " . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            return [
                'success' => false,
                'message' => 'Terjadi kesalahan sistem saat menyimpan ke database: ' . $e->getMessage(),
            ];
        } finally {
            Customer::$isMigrating = false;
            Customer::$migrationBypassRadius = true;
            Customer::$migrationBypassCommission = true;
            Customer::$migrationBypassWhatsapp = true;
        }
    }

    /**
     * Resolve photo: download from URL or normalize local storage path
     */
    protected function resolvePhotoPath(?string $pathOrUrl, string $subfolder): ?string
    {
        if (empty($pathOrUrl)) return null;
        $pathOrUrl = trim($pathOrUrl);
        if ($pathOrUrl === '' || $pathOrUrl === '-') return null;

        // If it's a web URL, download and save to public disk
        if (filter_var($pathOrUrl, FILTER_VALIDATE_URL)) {
            try {
                $ctx = stream_context_create([
                    'http' => ['timeout' => 5],
                    'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
                ]);
                $content = @file_get_contents($pathOrUrl, false, $ctx);
                if ($content) {
                    $ext = pathinfo(parse_url($pathOrUrl, PHP_URL_PATH), PATHINFO_EXTENSION) ?: 'jpg';
                    $fileName = $subfolder . '/' . Str::random(32) . '.' . strtolower($ext);
                    Storage::disk('public')->put($fileName, $content);
                    return $fileName;
                }
            } catch (\Throwable $e) {
                Log::warning("[DataMigrationService] Failed downloading photo from URL {$pathOrUrl}: " . $e->getMessage());
            }
        }

        // If it's a relative path or filename
        $cleaned = ltrim($pathOrUrl, '/\\');
        if (str_starts_with($cleaned, 'storage/')) {
            $cleaned = substr($cleaned, 8);
        }

        return $cleaned;
    }

    // ── Row Validators ──────────────────────────────────────────────

    protected function validateCustomerRow(
        $row,
        &$errors,
        &$warnings,
        &$mapped,
        $areasCache,
        $packagesCache,
        $usersCache,
        $userNamesCache,
        $customersCache,
        $options,
        $areasNormalizedCache = [],
        $userPhonesCache = [],
        $affiliateCodesCache = [],
        $employeesIakCache = [],
        $odpsCache = [],
        $odpsNormalizedCache = [],
        $odpsStrippedNormCache = [],
        $allUsersList = [],
        $allEmployeesList = [],
        &$infos = [],
        $holdingPackagesCache = [],
        $globalCustomersCache = [],
        array &$seenCustomerCodes = []
    ) {
        $name = trim((string)($row['nama_lengkap'] ?? $row['nama'] ?? ''));
        $rawPhone = trim((string)($row['nomor_wa'] ?? $row['phone'] ?? $row['no_wa'] ?? ''));
        $areaName = trim((string)($row['nama_area'] ?? $row['area'] ?? ''));
        $customerCode = trim((string)($row['kode_pelanggan'] ?? $row['customer_code'] ?? ''));

        if (empty($name)) $errors[] = 'Nama Lengkap wajib diisi.';
        if (empty($rawPhone)) $errors[] = 'Nomor WA / Telepon wajib diisi.';
        if (empty($areaName)) $errors[] = 'Nama Area / Wilayah wajib diisi.';

        // Parse phone: support multiple numbers (e.g. "089510544258, 088290073037" or "08123456789 / 08571234567")
        $phoneCandidates = [];
        $splitParts = preg_split('/[\/,;|\s+dan\s+]+/i', $rawPhone);
        foreach ($splitParts as $part) {
            $cleaned = preg_replace('/[^0-9+]/', '', trim($part));
            if (strlen(preg_replace('/[^0-9]/', '', $cleaned)) >= 6) {
                $phoneCandidates[] = $cleaned;
            }
        }

        $phone = '';
        $extraPhones = [];
        if (!empty($phoneCandidates)) {
            $phone = $phoneCandidates[0];
            if (count($phoneCandidates) > 1) {
                $extraPhones = array_slice($phoneCandidates, 1);
            }
        } else {
            $phone = preg_replace('/[^0-9+]/', '', $rawPhone);
        }

        if (strlen($phone) > 30) {
            $phone = substr($phone, 0, 30);
        }

        // Check duplicate & placeholder
        $isExisting = false;
        if (!empty($customerCode)) {
            if (in_array(strtoupper($customerCode), ['CUS-XXXXXX', 'CUS-000000', 'AUTO'])) {
                $customerCode = '';
                $infos[] = "Format kode pelanggan menggunakan placeholder; sistem akan menerbitkan kode unik otomatis (CUS-XXXXXX).";
            } elseif (isset($customersCache[$customerCode])) {
                $isExisting = true;
                if (($options['duplicate_mode'] ?? 'skip') === 'update') {
                    $warnings[] = "Kode pelanggan '{$customerCode}' sudah ada di mitra ini; data akan diperbarui.";
                } else {
                    $warnings[] = "Kode pelanggan '{$customerCode}' sudah terdaftar di mitra ini; baris ini akan dilewati.";
                }
            } elseif (isset($globalCustomersCache[$customerCode])) {
                $warnings[] = "Kode pelanggan '{$customerCode}' sudah terdaftar pada perusahaan/mitra lain; sistem akan otomatis menerbitkan kode unik baru untuk mitra ini.";
                $customerCode = '';
            } elseif (isset($seenCustomerCodes[strtolower($customerCode)])) {
                $warnings[] = "Duplikat dalam berkas: Kode pelanggan '{$customerCode}' muncul lebih dari sekali di file ini.";
            }
            if (!empty($customerCode)) {
                $seenCustomerCodes[strtolower($customerCode)] = true;
            }
        }

        // Area check (flexible matching: 'BC-3' matches 'BC 3')
        $autoCreateArea = self::resolveBoolOption($options, ['auto_create_areas', 'auto_create_area'], true);
        $areaId = self::resolveAreaIdFromCache($areaName, $areasCache, $areasNormalizedCache);
        if (!$areaId && !empty($areaName)) {
            if ($autoCreateArea) {
                $warnings[] = "Area '{$areaName}' belum ada di master data; sistem akan otomatis membuatnya.";
            } else {
                $errors[] = "Area '{$areaName}' tidak ditemukan di master data (opsi Auto-Buat Area nonaktif).";
            }
        }

        // Package check
        $packageName = trim((string)($row['nama_paket'] ?? $row['paket'] ?? ''));
        $packageId = null;
        if (!empty($packageName)) {
            $pkgLower = strtolower($packageName);
            if (isset($packagesCache[$pkgLower])) {
                $packageId = $packagesCache[$pkgLower];
            } elseif (isset($holdingPackagesCache[$pkgLower])) {
                $packageId = $holdingPackagesCache[$pkgLower];
                $infos[] = "Paket '{$packageName}' akan otomatis disalin dari master template Pusat ke mitra ini.";
            } else {
                $infos[] = "Paket '{$packageName}' belum ada di master data; sistem akan otomatis membuatnya untuk mitra ini.";
            }
        }

        // Sales / Referrer check dengan Auto-Match Cerdas & Toleransi Typo/Spelling
        $profile = $this->activeProfile();
        $salesNoteSuffix = null;
        $salesRef = trim((string)($row['username_sales'] ?? $row['sales'] ?? $row['sales_karyawan'] ?? $row['karyawan'] ?? $row['referral'] ?? $row['petugas_booking'] ?? $row['nama_sales'] ?? ''));
        $salesId = null;
        if (!empty($salesRef)) {
            [$resolvedSalesId, $salesMethod, $matchedSalesName] = self::resolveSalesUser(
                $salesRef,
                $usersCache,
                $userNamesCache,
                $userPhonesCache,
                $affiliateCodesCache,
                $employeesIakCache,
                $allUsersList,
                $allEmployeesList
            );

            if ($resolvedSalesId) {
                $salesId = $resolvedSalesId;
            } elseif (!$profile['is_holding']) {
                $salesNoteSuffix = "Sales/Pendaftar: {$salesRef}";
                $infos[] = "Petugas sales '{$salesRef}' belum terdaftar di Mitra ini; nama dicatat di Catatan Pelanggan (akun Sales tidak dibuat otomatis, Mitra memakai 6 role standar).";
            } else {
                $autoCreateSales = !isset($options['auto_create_sales']) || !empty($options['auto_create_sales']);
                if ($autoCreateSales) {
                    $infos[] = "Petugas sales '{$salesRef}' belum terdaftar di sistem; akun sales baru akan otomatis dibuatkan.";
                } else {
                    $warnings[] = "Petugas sales / karyawan '{$salesRef}' tidak ditemukan di sistem. Kolom sales dikosongkan.";
                }
            }
        }

        // Address compilation
        $street = $row['alamat_jalan'] ?? $row['address'] ?? '';
        $rtRw = $row['rt_rw'] ?? '';
        $village = $row['kelurahan_desa'] ?? $row['desa'] ?? '';
        $district = $row['kecamatan'] ?? '';

        $addressParts = array_filter([
            $street,
            $rtRw ? 'RT/RW: ' . $rtRw : null,
            $village ? 'Kel. ' . $village : null,
            $district ? 'Kec. ' . $district : null,
        ]);
        $address = implode(', ', $addressParts) ?: '-';

        $rawStatus = trim((string)($row['status_pelanggan'] ?? $row['status'] ?? 'active'));
        [$status, $isValidStatus, $statusLabel] = self::normalizeCustomerStatus($rawStatus);
        if (!$isValidStatus) {
            $warnings[] = "Status '{$rawStatus}' tidak dikenal di sistem, dialihkan ke default 'active'.";
            $status = 'active';
        } elseif ($statusLabel) {
            $infos[] = "Status: {$statusLabel}";
        }
        if ($status === 'survey' && !$profile['survey']) {
            $status = 'booking';
            $infos[] = "Preset {$profile['label']} tanpa Survey wajib: status 'survey' disesuaikan menjadi 'booking' (siap dijadwalkan pasang).";
        }
        if ($status === 'installing' && !$profile['install']) {
            $status = 'booking';
            $infos[] = "Preset {$profile['label']} tanpa Alur Pasang Teknisi: status 'installing' disesuaikan menjadi 'booking'.";
        }

        $serviceStatus = strtolower(trim((string)($row['status_layanan'] ?? 'berbayar')));
        if (!in_array($serviceStatus, ['berbayar', 'gratis', 'free_home'])) {
            $serviceStatus = 'berbayar';
        }

        $baseAmount = self::parseCurrencyAmount($row['tarif_bulanan'] ?? $row['base_amount'] ?? 0);
        if ($serviceStatus === 'gratis' || $serviceStatus === 'free_home') {
            $baseAmount = 0;
        } elseif ($packageId) {
            $package = InternetPackage::find($packageId) ?: InternetPackage::withoutGlobalScopes()->find($packageId);
            if ($package) {
                // Tarif master adalah sumber nominal tagihan pelanggan migrasi.
                // Nilai workbook lama sering sudah termasuk PPN.
                $baseAmount = (float) ($package->current_price ?? $package->price ?? 0);
            }
        }
        if ($serviceStatus === 'free_home') {
            $packageId = null;
        }

        // Optional ONT & ODP linkage dengan Pemecahan Slash & Normalisasi Cerdas
        $rawOdpName = trim((string)($row['nama_odp'] ?? $row['odp'] ?? $row['nama_odp_terpasang'] ?? $row['odp_terpasang'] ?? $row['odp_name'] ?? ''));
        $snOnt = trim((string)($row['sn_ont'] ?? $row['serial_number'] ?? $row['sn'] ?? $row['no_seri_ont'] ?? $row['sn_modem'] ?? ''));
        $portNumber = !empty($row['nomor_port_odp']) ? (int)$row['nomor_port_odp'] : (!empty($row['nomor_port']) ? (int)$row['nomor_port'] : (!empty($row['port_odp']) ? (int)$row['port_odp'] : (!empty($row['port']) ? (int)$row['port'] : null)));
        $odpId = null;
        if (!$profile['network'] && ($rawOdpName !== '' || $portNumber)) {
            $infos[] = "Kolom ODP / Port diabaikan: Preset {$profile['label']} tidak memakai Data Jaringan.";
            $rawOdpName = '';
            $portNumber = null;
        }
        $odpName = $rawOdpName;

        if (!empty($rawOdpName)) {
            [$odpObj, $odpMethod, $matchedCand, $totalCands] = self::resolveOdpFlexible(
                $rawOdpName,
                $odpsCache,
                $odpsNormalizedCache,
                $odpsStrippedNormCache
            );

            if ($odpObj) {
                $odpId = $odpObj->id;
                $odpName = $odpObj->name;
            } else {
                $autoCreateOdps = !isset($options['auto_create_odps']) || !empty($options['auto_create_odps']);
                if ($autoCreateOdps) {
                    $infos[] = "ODP '{$rawOdpName}' belum terdaftar di master data ODP; sistem akan otomatis membuat ODP baru, menghubungkan ke Area/ODC, dan menyiapkan port fisiknya saat migrasi.";
                } else {
                    $warnings[] = "ODP '{$rawOdpName}' belum terdaftar di master data ODP. Aktifkan opsi buat ODP otomatis untuk melanjutkan.";
                }
            }
        }

        $notes = trim((string)($row['catatan'] ?? $row['catatan_booking'] ?? $row['notes'] ?? ''));
        if ($salesNoteSuffix) {
            $notes = ($notes !== '') ? ($notes . ' | ' . $salesNoteSuffix) : $salesNoteSuffix;
        }
        if (!empty($extraPhones)) {
            $altPhoneText = "No. HP Cadangan: " . implode(', ', $extraPhones);
            $notes = ($notes !== '') ? ($notes . " | " . $altPhoneText) : $altPhoneText;
        }

        // ── 2. JADWAL SURVEY FIELDS ─────────────────────────────────
        $surveyScheduleDate = self::parseFlexibleDate($row['tgl_jadwal_survey'] ?? $row['jadwal_survey'] ?? $row['tgl_survey_jadwal'] ?? null);
        $surveyScheduleTime = trim((string)($row['jam_jadwal_survey'] ?? $row['jam_survey'] ?? '09:00'));

        $surveyTechParts = [];
        if (!empty($row['teknisi_survey'])) $surveyTechParts[] = $row['teknisi_survey'];
        elseif (!empty($row['surveyor'])) $surveyTechParts[] = $row['surveyor'];
        elseif (!empty($row['petugas_survey'])) $surveyTechParts[] = $row['petugas_survey'];
        elseif (!empty($row['teknisi_survey_1'])) $surveyTechParts[] = $row['teknisi_survey_1'];
        elseif (!empty($row['surveyor_1'])) $surveyTechParts[] = $row['surveyor_1'];

        if (!empty($row['teknisi_survey_2'])) $surveyTechParts[] = $row['teknisi_survey_2'];
        if (!empty($row['surveyor_2'])) $surveyTechParts[] = $row['surveyor_2'];
        if (!empty($row['helper_survey'])) $surveyTechParts[] = $row['helper_survey'];
        if (!empty($row['petugas_survey_2'])) $surveyTechParts[] = $row['petugas_survey_2'];

        $rawSurveyTech = trim(implode(', ', array_filter(array_map('trim', $surveyTechParts))));
        $surveyMatchedNames = [];
        $surveyTechIds = self::resolveMultipleTechnicians(
            $rawSurveyTech, $usersCache, $userNamesCache, $userPhonesCache,
            $affiliateCodesCache, $employeesIakCache, $allUsersList, $allEmployeesList, $surveyMatchedNames
        );
        $surveyTechId = $surveyTechIds[0] ?? null;

        if (!empty($rawSurveyTech) && empty($surveyTechIds)) {
            $warnings[] = "Teknisi survey '{$rawSurveyTech}' tidak cocok dengan master karyawan/user.";
        } elseif (count($surveyTechIds) > 1) {
            $infos[] = count($surveyTechIds) . " teknisi survey terdeteksi: " . implode(', ', $surveyMatchedNames);
        }

        $surveyScheduleStatus = strtolower(trim((string)($row['status_jadwal_survey'] ?? '')));
        if (!in_array($surveyScheduleStatus, ['scheduled', 'on_the_way', 'working', 'done', 'cancelled'])) {
            $surveyScheduleStatus = null;
        }

        // ── 3. LAPORAN SURVEY FIELDS ────────────────────────────────
        $surveyDate = self::parseFlexibleDate($row['tgl_survey'] ?? $row['tanggal_survey'] ?? null);
        $distanceMeters = !empty($row['jarak_tarikan_meter']) ? (float)$row['jarak_tarikan_meter'] : (!empty($row['jarak_kabel']) ? (float)$row['jarak_kabel'] : (!empty($row['panjang_kabel']) ? (float)$row['panjang_kabel'] : (!empty($row['tarikan_kabel']) ? (float)$row['tarikan_kabel'] : (!empty($row['jarak_meter']) ? (float)$row['jarak_meter'] : (!empty($row['jarak']) ? (float)$row['jarak'] : 0.0)))));
        $rawFeasibility = strtolower(trim((string)($row['kelayakan_survey'] ?? $row['kelayakan'] ?? $row['feasibility'] ?? 'feasible')));
        $feasibility = in_array($rawFeasibility, ['tidak_layak', 'not_feasible', 'unfeasible']) ? 'not_feasible' : 'feasible';
        $surveyNotes = trim((string)($row['catatan_survey'] ?? $row['survey_notes'] ?? ''));

        // Info notifikasi cerdas untuk migrasi
        if (!empty($snOnt)) {
            $infos[] = "Perangkat ONT SN '{$snOnt}' terdeteksi; otomatis sinkron ke Menu Data ONT, Detail Pelanggan & Alokasi Perangkat.";
        }
        if ($distanceMeters > 0 && ($profile['materials'] || $profile['survey'])) {
            $infos[] = $profile['materials']
                ? "Tarikan kabel {$distanceMeters}m terdeteksi; otomatis mengisi Jarak Survey, Material Kabel Frecon & Transaksi Gudang."
                : "Tarikan kabel {$distanceMeters}m terdeteksi; dicatat sebagai Jarak Survey (tanpa transaksi Material Gudang sesuai preset).";
        }

        // ── 4. JADWAL PASANG FIELDS ─────────────────────────────────
        $installScheduleDate = self::parseFlexibleDate($row['tgl_jadwal_pasang'] ?? $row['jadwal_pasang'] ?? $row['tgl_pasang_jadwal'] ?? null);
        $installScheduleTime = trim((string)($row['jam_jadwal_pasang'] ?? $row['jam_pasang'] ?? '10:00'));

        $installTechParts = [];
        if (!empty($row['teknisi_pasang'])) $installTechParts[] = $row['teknisi_pasang'];
        elseif (!empty($row['teknisi_instalasi'])) $installTechParts[] = $row['teknisi_instalasi'];
        elseif (!empty($row['teknisi'])) $installTechParts[] = $row['teknisi'];
        elseif (!empty($row['teknisi_1'])) $installTechParts[] = $row['teknisi_1'];
        elseif (!empty($row['teknisi_pasang_1'])) $installTechParts[] = $row['teknisi_pasang_1'];

        if (!empty($row['teknisi_pasang_2'])) $installTechParts[] = $row['teknisi_pasang_2'];
        if (!empty($row['teknisi_2'])) $installTechParts[] = $row['teknisi_2'];
        if (!empty($row['helper'])) $installTechParts[] = $row['helper'];
        if (!empty($row['helper_pasang'])) $installTechParts[] = $row['helper_pasang'];
        if (!empty($row['teknisi_pendamping'])) $installTechParts[] = $row['teknisi_pendamping'];
        if (!empty($row['asisten'])) $installTechParts[] = $row['asisten'];

        $rawInstallTech = trim(implode(', ', array_filter(array_map('trim', $installTechParts))));
        $installMatchedNames = [];
        $installTechIds = self::resolveMultipleTechnicians(
            $rawInstallTech, $usersCache, $userNamesCache, $userPhonesCache,
            $affiliateCodesCache, $employeesIakCache, $allUsersList, $allEmployeesList, $installMatchedNames
        );
        $installTechId = $installTechIds[0] ?? null;

        if (!empty($rawInstallTech) && empty($installTechIds)) {
            $warnings[] = "Teknisi pasang '{$rawInstallTech}' tidak cocok dengan master karyawan/user.";
        } elseif (count($installTechIds) > 1) {
            $infos[] = count($installTechIds) . " teknisi pasang terdeteksi: " . implode(', ', $installMatchedNames);
        }

        $installScheduleStatus = strtolower(trim((string)($row['status_jadwal_pasang'] ?? '')));
        if (!in_array($installScheduleStatus, ['scheduled', 'on_the_way', 'working', 'done', 'cancelled'])) {
            $installScheduleStatus = null;
        }
        $installScheduleNotes = trim((string)($row['catatan_jadwal_pasang'] ?? $row['catatan_pasang'] ?? ''));

        // ── Penyesuaian Preset Profil Operasional (abaikan tahap yang dimatikan) ──
        if (!$profile['survey']) {
            $hadSurveyData = !empty($rawSurveyTech) || $surveyScheduleDate || $surveyDate || $surveyNotes !== '';
            $surveyTechIds = [];
            $surveyTechId = null;
            $surveyScheduleDate = null;
            $surveyScheduleStatus = null;
            $surveyDate = null;
            $surveyNotes = '';
            $feasibility = 'feasible';
            if ($hadSurveyData) {
                $infos[] = "Kolom Jadwal/Hasil Survey diabaikan: Alur Wajib Survey Lokasi nonaktif pada Preset {$profile['label']}.";
            }
        }
        if (!$profile['survey'] && !$profile['materials'] && $distanceMeters > 0) {
            $distanceMeters = 0.0;
        }
        if (!$profile['install']) {
            $hadInstallData = !empty($rawInstallTech) || $installScheduleDate;
            $installTechIds = [];
            $installTechId = null;
            $installScheduleDate = null;
            $installScheduleStatus = null;
            $installScheduleNotes = '';
            if ($hadInstallData) {
                $infos[] = "Kolom Jadwal Pasang diabaikan: Alur Pasang Teknisi nonaktif pada Preset {$profile['label']}.";
            }
        }

        // ── 5. ONT DEVICE EXTRA FIELDS ──────────────────────────────
        $startTime = trim((string)($row['jam_mulai_pasang'] ?? $row['jam_pasang_mulai'] ?? $row['start_time'] ?? '09:00'));
        $endTime = trim((string)($row['jam_selesai_pasang'] ?? $row['jam_pasang_selesai'] ?? $row['end_time'] ?? '11:00'));
        $ipLogin = trim((string)($row['ip_login_ont'] ?? $row['ip_ont'] ?? $row['ip_login'] ?? $row['ip_address_ont'] ?? '192.168.1.1'));
        $userLogin = trim((string)($row['user_login_ont'] ?? $row['user_ont'] ?? $row['login_user'] ?? $row['username_ont'] ?? $row['user_login'] ?? 'admin'));
        $passLogin = trim((string)($row['pass_login_ont'] ?? $row['pass_ont'] ?? $row['login_password'] ?? $row['password_ont'] ?? $row['pass_login'] ?? 'admin'));
        $pppoeUser = trim((string)($row['username_pppoe'] ?? $row['pppoe_user'] ?? $row['user_pppoe'] ?? $row['akun_pppoe'] ?? ''));
        $pppoePass = (string)($row['password_pppoe'] ?? $row['pppoe_password'] ?? $row['pass_pppoe'] ?? '');
        $freeHotspot = in_array(strtolower(trim((string)($row['free_hotspot'] ?? $row['hotspot_gratis'] ?? ''))), ['1', 'true', 'ya', 'yes']);
        $userHotspot = trim((string)($row['user_hotspot'] ?? $row['hotspot_user'] ?? ''));
        $passHotspot = (string)($row['pass_hotspot'] ?? $row['hotspot_password'] ?? '');

        $mapped = [
            'customer_code' => $customerCode ?: null,
            'name' => $name,
            'phone' => $phone,
            'email' => $row['email'] ?? null,
            'area' => $areaName,
            'area_id' => $areaId,
            'address' => $address,
            'package_id' => $packageId,
            'package_name' => $packageName ?: null,
            'base_amount' => $baseAmount,
            'installation_fee' => self::parseCurrencyAmount($row['biaya_pasang'] ?? 0),
            'service_status' => $serviceStatus,
            'billing_type' => in_array(strtolower($row['jenis_billing'] ?? ''), ['prabayar', 'pascabayar']) ? strtolower($row['jenis_billing']) : \App\Models\Setting::get('billing_type', 'prabayar'),
            'status' => $status,
            'registration_date' => self::parseFlexibleDate($row['tgl_registrasi'] ?? null),
            'activation_date' => self::parseFlexibleDate($row['tgl_aktivasi'] ?? null, self::parseFlexibleDate($row['tgl_registrasi'] ?? null)),
            'sales_id' => $salesId,
            'sales_name' => $salesRef ?: null,
            'latitude' => self::parseCoordinate($row['latitude'] ?? null, 'lat'),
            'longitude' => self::parseCoordinate($row['longitude'] ?? null, 'lng'),
            'identity_photo' => $row['foto_ktp'] ?? $row['identity_photo'] ?? null,
            'notes' => $notes ?: null,
            'is_existing' => $isExisting,
            'odp_id' => $odpId,
            'odp_name' => $odpName ?: null,
            'port_number' => $portNumber,
            'sn_ont' => $snOnt ?: null,
            'mac_ont' => self::sanitizeMacAddress($row['mac_ont'] ?? $row['mac_address'] ?? null),
            'merk_ont' => $row['merk_ont'] ?? $row['brand'] ?? 'ZTE',
            'tipe_model' => $row['tipe_model'] ?? $row['model'] ?? 'F609',
            'redaman_rx' => self::parseRxPower($row['redaman_rx'] ?? null, -20.0),
            'username_pppoe' => $pppoeUser ?: null,
            'password_pppoe' => $pppoePass !== '' ? $pppoePass : null,
            'vlan_id' => $row['vlan_id'] ?? null,
            'mode_akses' => $row['mode_akses'] ?? ($serviceStatus === 'free_home' ? 'VOUCHER' : 'PPPOE'),
            'tgl_jadwal_survey' => $surveyScheduleDate,
            'jam_jadwal_survey' => $surveyScheduleTime,
            'teknisi_survey_id' => $surveyTechId,
            'teknisi_survey_ids' => $surveyTechIds,
            'status_jadwal_survey' => $surveyScheduleStatus,
            'tgl_survey' => $surveyDate,
            'jarak_tarikan_meter' => $distanceMeters,
            'kelayakan_survey' => $feasibility,
            'catatan_survey' => $surveyNotes,
            'tgl_jadwal_pasang' => $installScheduleDate,
            'jam_jadwal_pasang' => $installScheduleTime,
            'teknisi_pasang_id' => $installTechId,
            'teknisi_pasang_ids' => $installTechIds,
            'status_jadwal_pasang' => $installScheduleStatus,
            'catatan_jadwal_pasang' => $installScheduleNotes,
            'jam_mulai_pasang' => $startTime,
            'jam_selesai_pasang' => $endTime,
            'ip_login_ont' => $ipLogin,
            'user_login_ont' => $userLogin,
            'pass_login_ont' => $passLogin,
            'free_hotspot' => $freeHotspot,
            'user_hotspot' => $userHotspot,
            'pass_hotspot' => $passHotspot,
        ];
    }

    protected function validateNetworkRow($row, &$errors, &$warnings, &$mapped, $areasCache, $customersCache, $odpsCache, $options)
    {
        $oltName = trim($row['nama_olt'] ?? $row['olt'] ?? '');
        $odcName = trim($row['nama_odc'] ?? $row['odc'] ?? '');
        $odpName = trim($row['nama_odp'] ?? $row['odp'] ?? '');
        
        $rawPortNum = $row['nomor_port'] ?? $row['port_number'] ?? $row['port'] ?? '';
        $portNum = ($rawPortNum !== '' && $rawPortNum !== null && $rawPortNum !== '-') ? (int) preg_replace('/[^0-9]/', '', (string)$rawPortNum) : 0;
        
        $rawTotalPorts = $row['total_port_odp'] ?? $row['total_ports'] ?? 8;
        $totalPorts = (int) preg_replace('/[^0-9]/', '', (string)$rawTotalPorts) ?: 8;

        $rawPon = $row['pon_port_olt'] ?? $row['pon_port'] ?? $row['pon'] ?? 1;
        $ponPort = (int) preg_replace('/[^0-9]/', '', (string)$rawPon) ?: 1;

        $splitterRatio = trim((string)($row['splitter_odc'] ?? $row['splitter_ratio'] ?? $row['splitter'] ?? '1:4'));
        if (empty($splitterRatio)) $splitterRatio = '1:4';

        $areaName = trim($row['nama_area'] ?? '');

        if (empty($oltName)) {
            $oltName = 'OLT-DEFAULT';
            $warnings[] = 'Nama OLT tidak diisi; sistem menggunakan OLT default.';
        }
        if (empty($odcName)) {
            $odcName = 'ODC-DEFAULT';
            $warnings[] = 'Nama ODC tidak diisi; sistem menggunakan ODC default.';
        }
        if (empty($odpName)) $errors[] = 'Nama ODP wajib diisi.';
        if ($totalPorts < 1) $totalPorts = 8;
        // Nomor port bersifat opsional (bisa diisi nanti saat proses instalasi)
        if ($portNum > 0 && $portNum > $totalPorts) {
            $totalPorts = $portNum;
            $warnings[] = "Nomor port ({$portNum}) melebihi total port ODP ({$rawTotalPorts}); total kapasitas port dinaikkan menjadi {$totalPorts}.";
        }

        $customerCode = trim($row['kode_pelanggan'] ?? '');
        if ($customerCode === '-') $customerCode = '';
        $customerId = null;
        if (!empty($customerCode)) {
            $customerId = $customersCache[$customerCode] ?? null;
            if (!$customerId) {
                $warnings[] = "Kode pelanggan '{$customerCode}' tidak ditemukan di sistem. Port diimpor tanpa link pelanggan.";
            }
        }

        $snOnt = trim($row['sn_ont'] ?? '');
        if ($snOnt === '-') $snOnt = '';
        if ($customerId && empty($snOnt)) {
            $warnings[] = "Port terhubung ke pelanggan {$customerCode} tetapi SN ONT kosong.";
        }

        $rawStatus = trim($row['status_port'] ?? '');
        $portStatus = strtolower($rawStatus ?: ($customerId ? 'used' : 'available'));
        if (!in_array($portStatus, ['available', 'used', 'reserved', 'fault', 'stop'])) {
            $portStatus = $customerId ? 'used' : 'available';
        }

        $autoCreateArea = self::resolveBoolOption($options, ['auto_create_areas', 'auto_create_area'], true);
        if (!empty($areaName)) {
            $areaMatched = self::resolveAreaIdFromCache($areaName, $areasCache);
            if (!$areaMatched && !$autoCreateArea) {
                $errors[] = "Area '{$areaName}' tidak ditemukan di master data (opsi Auto-Buat Area nonaktif).";
            }
        }

        $mapped = [
            'olt_name' => $oltName,
            'olt_ip' => $row['ip_olt'] ?? null,
            'pon_port' => $ponPort,
            'odc_name' => $odcName,
            'splitter_ratio' => $splitterRatio,
            'odp_name' => $odpName,
            'total_ports' => $totalPorts,
            'port_number' => $portNum > 0 ? $portNum : null,
            'port_status' => $portStatus,
            'customer_code' => $customerCode,
            'customer_id' => $customerId,
            'serial_number' => $snOnt ?: null,
            'mac_address' => self::sanitizeMacAddress($row['mac_ont'] ?? null),
            'vlan_id' => $row['vlan_id'] ?? null,
            'area_name' => $areaName ?: 'Default',
            'latitude' => self::parseCoordinate($row['latitude'] ?? null, 'lat'),
            'longitude' => self::parseCoordinate($row['longitude'] ?? null, 'lng'),
            'photo' => $row['foto_odp'] ?? $row['photo_odp'] ?? null,
        ];
    }

    protected function validateSurveyRow($row, &$errors, &$warnings, &$mapped, $customersCache, $usersCache, $odpsCache, $odpsNormalizedCache = [], $odpsStrippedNormCache = [], $allUsersList = [], $allEmployeesList = [], &$infos = [], $userNamesCache = [], $userPhonesCache = [], $affiliateCodesCache = [], $employeesIakCache = [], $options = [])
    {
        $customerCode = $row['kode_pelanggan'] ?? '';
        if (empty($customerCode)) $errors[] = 'Kode Pelanggan wajib diisi.';
        $customerId = $customersCache[$customerCode] ?? null;
        if (!$customerId) $errors[] = "Pelanggan '{$customerCode}' tidak ditemukan di sistem.";

        $surveyTechParts = [];
        if (!empty($row['email_petugas_survey'])) $surveyTechParts[] = $row['email_petugas_survey'];
        elseif (!empty($row['petugas_survey'])) $surveyTechParts[] = $row['petugas_survey'];
        elseif (!empty($row['teknisi_survey'])) $surveyTechParts[] = $row['teknisi_survey'];
        elseif (!empty($row['surveyor'])) $surveyTechParts[] = $row['surveyor'];
        elseif (!empty($row['surveyor_1'])) $surveyTechParts[] = $row['surveyor_1'];

        if (!empty($row['petugas_survey_2'])) $surveyTechParts[] = $row['petugas_survey_2'];
        if (!empty($row['teknisi_survey_2'])) $surveyTechParts[] = $row['teknisi_survey_2'];
        if (!empty($row['surveyor_2'])) $surveyTechParts[] = $row['surveyor_2'];
        if (!empty($row['helper_survey'])) $surveyTechParts[] = $row['helper_survey'];
        if (!empty($row['helper'])) $surveyTechParts[] = $row['helper'];

        $surveyorRef = trim(implode(', ', array_filter(array_map('trim', $surveyTechParts))));
        $surveyorMatchedNames = [];
        $surveyorIds = self::resolveMultipleTechnicians(
            $surveyorRef, $usersCache, $userNamesCache, $userPhonesCache,
            $affiliateCodesCache, $employeesIakCache, $allUsersList, $allEmployeesList, $surveyorMatchedNames
        );
        $surveyorId = $surveyorIds[0] ?? null;

        if (!$surveyorId && !empty($surveyorRef)) {
            $errors[] = "Petugas survey '{$surveyorRef}' tidak ditemukan.";
        } elseif (count($surveyorIds) > 1) {
            $infos[] = count($surveyorIds) . " teknisi survey terdeteksi: " . implode(', ', $surveyorMatchedNames);
        }

        $feasibility = strtolower($row['hasil_kelayakan'] ?? 'feasible');
        if (!in_array($feasibility, ['feasible', 'not_feasible', 'conditional'])) {
            $feasibility = 'feasible';
        }

        $odpName = trim((string)($row['nama_odp'] ?? ''));
        $odpId = null;
        if (!empty($odpName)) {
            [$odpObj] = self::resolveOdpFlexible($odpName, $odpsCache, $odpsNormalizedCache, $odpsStrippedNormCache);
            if ($odpObj) {
                $odpId = $odpObj->id;
                $odpName = $odpObj->name;
            } else {
                $autoCreateOdps = self::resolveBoolOption($options, ['auto_create_odps', 'auto_create_odp'], true);
                if ($autoCreateOdps) {
                    $infos[] = "ODP '{$odpName}' belum terdaftar di master ODP; sistem akan otomatis membuat ODP baru saat migrasi.";
                } else {
                    $warnings[] = "ODP '{$odpName}' belum terdaftar di master ODP (opsi Auto-Buat ODP nonaktif).";
                }
            }
        }
        if ($feasibility === 'feasible' && empty($odpName)) {
            $warnings[] = "Hasil feasible tetapi nama ODP kosong.";
        }

        $mapped = [
            'customer_id' => $customerId,
            'surveyor_id' => $surveyorId,
            'surveyor_ids' => $surveyorIds,
            'odp_id' => $odpId,
            'odp_name' => $odpName ?: null,
            'port_number' => !empty($row['nomor_port']) ? (int)$row['nomor_port'] : null,
            'distance_meters' => !empty($row['jarak_meter']) ? (float)$row['jarak_meter'] : null,
            'feasibility' => $feasibility,
            'signal_loss' => !empty($row['redaman_sinyal']) ? (float)$row['redaman_sinyal'] : null,
            'survey_date' => self::parseFlexibleDate($row['tgl_survey'] ?? null, now()->toDateString()),
            'notes' => $row['catatan_survey'] ?? null,
        ];
    }

    protected function validateInstallationRow($row, &$errors, &$warnings, &$mapped, $customersCache, $odpsCache, $odpsNormalizedCache = [], $odpsStrippedNormCache = [], &$infos = [], $usersCache = [], $userNamesCache = [], $userPhonesCache = [], $affiliateCodesCache = [], $employeesIakCache = [], $allUsersList = [], $allEmployeesList = [], $options = [], array &$seenOntSerials = [])
    {
        $customerCode = $row['kode_pelanggan'] ?? '';
        if (empty($customerCode)) $errors[] = 'Kode Pelanggan wajib diisi.';
        $customerId = $customersCache[$customerCode] ?? null;
        if (!$customerId) $errors[] = "Pelanggan '{$customerCode}' tidak ditemukan.";

        $sn = trim((string)($row['sn_ont'] ?? ''));
        if (empty($sn)) {
            $errors[] = 'Serial Number ONT wajib diisi.';
        } else {
            $snLower = strtolower($sn);
            if (isset($seenOntSerials[$snLower])) {
                $warnings[] = "Duplikat dalam berkas: Serial Number ONT '{$sn}' muncul lebih dari sekali di file ini.";
            }
            $seenOntSerials[$snLower] = true;
        }

        $installTechParts = [];
        if (!empty($row['teknisi_pasang'])) $installTechParts[] = $row['teknisi_pasang'];
        elseif (!empty($row['teknisi_instalasi'])) $installTechParts[] = $row['teknisi_instalasi'];
        elseif (!empty($row['teknisi'])) $installTechParts[] = $row['teknisi'];
        elseif (!empty($row['teknisi_1'])) $installTechParts[] = $row['teknisi_1'];
        elseif (!empty($row['teknisi_pasang_1'])) $installTechParts[] = $row['teknisi_pasang_1'];

        if (!empty($row['teknisi_pasang_2'])) $installTechParts[] = $row['teknisi_pasang_2'];
        if (!empty($row['teknisi_2'])) $installTechParts[] = $row['teknisi_2'];
        if (!empty($row['helper'])) $installTechParts[] = $row['helper'];
        if (!empty($row['helper_pasang'])) $installTechParts[] = $row['helper_pasang'];
        if (!empty($row['teknisi_pendamping'])) $installTechParts[] = $row['teknisi_pendamping'];
        if (!empty($row['asisten'])) $installTechParts[] = $row['asisten'];

        $installTechRef = trim(implode(', ', array_filter(array_map('trim', $installTechParts))));
        $installMatchedNames = [];
        $installTechIds = self::resolveMultipleTechnicians(
            $installTechRef, $usersCache, $userNamesCache, $userPhonesCache,
            $affiliateCodesCache, $employeesIakCache, $allUsersList, $allEmployeesList, $installMatchedNames
        );
        $installTechId = $installTechIds[0] ?? null;

        if (!empty($installTechRef) && empty($installTechIds)) {
            $warnings[] = "Teknisi pasang '{$installTechRef}' tidak cocok dengan master karyawan/user.";
        } elseif (count($installTechIds) > 1) {
            $infos[] = count($installTechIds) . " teknisi pasang terdeteksi: " . implode(', ', $installMatchedNames);
        }

        $odpName = trim((string)($row['nama_odp'] ?? ''));
        $odpId = null;
        if (!empty($odpName)) {
            [$odpObj] = self::resolveOdpFlexible($odpName, $odpsCache, $odpsNormalizedCache, $odpsStrippedNormCache);
            if ($odpObj) {
                $odpId = $odpObj->id;
                $odpName = $odpObj->name;
            } else {
                $autoCreateOdps = self::resolveBoolOption($options, ['auto_create_odps', 'auto_create_odp'], true);
                if ($autoCreateOdps) {
                    $infos[] = "ODP '{$odpName}' belum terdaftar di master ODP; sistem akan otomatis membuat ODP baru saat migrasi.";
                } else {
                    $warnings[] = "ODP '{$odpName}' belum terdaftar di master ODP (opsi Auto-Buat ODP nonaktif).";
                }
            }
        } else {
            $warnings[] = "Nama ODP tidak diisi; penautan port ODP akan dilewati jika belum ada data.";
        }

        $portNum = (int) ($row['nomor_port_odp'] ?? 1);
        $rxPower = self::parseRxPower($row['redaman_rx'] ?? null, -20.0);

        $mapped = [
            'customer_id' => $customerId,
            'technician_id' => $installTechId,
            'technician_ids' => $installTechIds,
            'serial_number' => $sn,
            'mac_address' => self::sanitizeMacAddress($row['mac_address'] ?? null),
            'brand' => $row['merk_ont'] ?? 'ZTE',
            'model' => $row['tipe_model'] ?? 'F609',
            'odp_id' => $odpId,
            'odp_name' => $odpName ?: null,
            'port_number' => $portNum,
            'rx_power' => $rxPower,
            'pppoe_user' => $row['username_pppoe'] ?? null,
            'pppoe_password' => $row['password_pppoe'] ?? null,
            'vlan_id' => $row['vlan_id'] ?? null,
            'access_mode' => $row['mode_akses'] ?? 'PPPOE',
            'activation_date' => self::parseFlexibleDate($row['tgl_aktivasi'] ?? null, self::parseFlexibleDate($row['tgl_registrasi'] ?? null)),
            'is_audited' => !empty($row['lulus_audit_qc']) ? (bool)$row['lulus_audit_qc'] : true,
            'start_time' => $row['jam_pasang_mulai'] ?? null,
            'end_time' => $row['jam_pasang_selesai'] ?? null,
            'photo_redaman' => $row['foto_redaman'] ?? $row['photo_redaman'] ?? null,
            'photo_odp' => $row['foto_odp'] ?? $row['photo_odp'] ?? null,
            'photo_ont' => $row['foto_modem'] ?? $row['foto_ont'] ?? $row['photo_ont'] ?? null,
            'photo_customer' => $row['foto_pelanggan'] ?? $row['foto_customer'] ?? $row['photo_customer'] ?? null,
            'photo_installation' => $row['foto_instalasi'] ?? $row['foto_installation'] ?? $row['photo_installation'] ?? null,
        ];
    }

    protected function validateInvoiceRow($row, &$errors, &$warnings, &$mapped, $customersCache, $invoicesCache, &$infos = [], array &$seenInvoiceNumbers = [])
    {
        $customerCode = $row['kode_pelanggan'] ?? '';
        if (empty($customerCode)) $errors[] = 'Kode Pelanggan wajib diisi.';
        $customerId = $customersCache[$customerCode] ?? null;
        if (!$customerId) $errors[] = "Pelanggan '{$customerCode}' tidak ditemukan.";

        $month = (int) ($row['bulan_periode'] ?? 0);
        $year = (int) ($row['tahun_periode'] ?? 0);
        if ($month < 1 || $month > 12) $errors[] = 'Bulan periode harus bernilai 1 - 12.';
        if ($year < 2000 || $year > 2099) $errors[] = 'Tahun periode tidak valid.';

        $amount = self::parseCurrencyAmount($row['total_tagihan'] ?? 0);
        if ($amount <= 0) $warnings[] = 'Nominal tagihan bernilai 0 atau negatif.';

        $invNum = trim((string)($row['nomor_invoice'] ?? '')) ?: null;
        $isExisting = false;
        if ($invNum) {
            if (isset($invoicesCache[$invNum])) {
                $isExisting = true;
                $warnings[] = "Invoice {$invNum} sudah ada; data akan disinkronkan.";
            } elseif (isset($seenInvoiceNumbers[strtolower($invNum)])) {
                $warnings[] = "Duplikat dalam berkas: Nomor Invoice '{$invNum}' muncul lebih dari sekali di file ini.";
            }
            $seenInvoiceNumbers[strtolower($invNum)] = true;
        }

        $status = strtolower($row['status_invoice'] ?? 'unpaid');
        if (!in_array($status, ['unpaid', 'paid', 'partial', 'cancelled'])) $status = 'unpaid';

        $mapped = [
            'invoice_number' => $invNum,
            'customer_id' => $customerId,
            'period_month' => $month,
            'period_year' => $year,
            'amount' => $amount,
            'issued_date' => self::parseFlexibleDate($row['tgl_terbit'] ?? null, now()->toDateString()),
            'due_date' => self::parseFlexibleDate($row['tgl_jatuh_tempo'] ?? null, now()->addDays(7)->toDateString()),
            'status' => $status,
            'billing_type' => in_array(strtolower($row['jenis_tagihan'] ?? ''), ['prabayar', 'pascabayar', 'prorata']) ? strtolower($row['jenis_tagihan']) : \App\Models\Setting::get('billing_type', 'prabayar'),
            'notes' => $row['catatan_invoice'] ?? null,
            'is_existing' => $isExisting,
        ];
    }

    protected function validatePaymentRow($row, &$errors, &$warnings, &$mapped, $invoicesCache, $usersCache, &$infos = [])
    {
        $invNum = $row['nomor_invoice'] ?? '';
        if (empty($invNum)) $errors[] = 'Nomor Invoice wajib diisi.';
        $invoiceId = $invoicesCache[$invNum] ?? null;
        if (!$invoiceId) $errors[] = "Nomor Invoice '{$invNum}' tidak terdaftar.";

        $amount = self::parseCurrencyAmount($row['nominal_bayar'] ?? 0);
        if ($amount <= 0) $errors[] = 'Nominal pembayaran harus > 0.';

        $method = strtolower($row['metode_bayar'] ?? 'transfer');
        if (!in_array($method, ['cash', 'transfer', 'ewallet', 'auto_debit'])) $method = 'transfer';

        $collectorId = null;
        $collectorEmail = $row['email_penerima'] ?? '';
        if (!empty($collectorEmail)) {
            $collectorId = $usersCache[strtolower($collectorEmail)] ?? null;
        }

        $mapped = [
            'invoice_id' => $invoiceId,
            'amount' => $amount,
            'payment_date' => self::parseFlexibleDate($row['tgl_bayar'] ?? null, now()->toDateString()),
            'payment_method' => $method,
            'reference_number' => $row['nomor_referensi'] ?? null,
            'collected_by' => $collectorId,
            'notes' => $row['catatan'] ?? null,
        ];
    }

    // ── Item Importers ──────────────────────────────────────────────

    protected function importCustomerItem(
        array $data,
        string $dupMode,
        bool $autoCreateArea,
        array $options = [],
        array &$affectedOdpIds = [],
        array &$runtimeAreasCache = [],
        array &$runtimeSalesCache = [],
        array &$runtimeOdpsCache = [],
        array &$runtimePackagesCache = []
    ): string
    {
        $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();
        $profile = $this->activeProfile();

        // Hormati Preset Profil Operasional: buang data tahap yang dimatikan (defensif terhadap payload manual)
        if (!$profile['network']) {
            $data['odp_id'] = null;
            $data['odp_name'] = null;
            $data['port_number'] = null;
        }
        if (!$profile['survey']) {
            $data['teknisi_survey_ids'] = [];
            $data['teknisi_survey_id'] = null;
            $data['tgl_jadwal_survey'] = null;
            $data['status_jadwal_survey'] = null;
            $data['tgl_survey'] = null;
            $data['catatan_survey'] = null;
            if (($data['status'] ?? null) === 'survey') {
                $data['status'] = 'booking';
            }
        }
        if (!$profile['install']) {
            $data['teknisi_pasang_ids'] = [];
            $data['teknisi_pasang_id'] = null;
            $data['tgl_jadwal_pasang'] = null;
            $data['status_jadwal_pasang'] = null;
            if (($data['status'] ?? null) === 'installing') {
                $data['status'] = 'booking';
            }
        }
        if (!$profile['survey'] && !$profile['materials']) {
            $data['jarak_tarikan_meter'] = 0;
        }

        // 1. Resolve area flexibly
        $areaId = $data['area_id'] ?? null;
        if (!$areaId && !empty($data['area'])) {
            $rawArea = trim($data['area']);
            $areaLower = strtolower($rawArea);
            if (isset($runtimeAreasCache[$areaLower])) {
                $areaId = $runtimeAreasCache[$areaLower];
            } else {
                $matchedArea = self::findAreaByFlexibleName($rawArea);
                if ($matchedArea) {
                    $areaId = $matchedArea->id;
                } elseif ($autoCreateArea) {
                    $area = Area::firstOrCreate(['name' => $rawArea]);
                    $areaId = $area->id;
                }
                if ($areaId) {
                    $runtimeAreasCache[$areaLower] = $areaId;
                }
            }
        }

        // Auto-create sales user if missing and auto_create_sales is enabled
        $salesId = $data['sales_id'] ?? null;
        if (!$salesId && $profile['is_holding'] && !empty($options['auto_create_sales']) && !empty($data['sales_name'])) {
            $rawSales = trim((string)$data['sales_name']);
            $salesClean = trim($rawSales, "- \t\n\r\0\x0B");
            if (empty($salesClean) || in_array(strtolower($salesClean), ['null', 'none', 'direct', 'organik', 'pusat', 'tidak ada', 'tanpa sales'])) {
                $salesId = null;
            } else {
                $salesLower = strtolower($rawSales);
                if (isset($runtimeSalesCache[$salesLower])) {
                    $salesId = $runtimeSalesCache[$salesLower];
                } else {
                    $slug = Str::slug($rawSales, '.');
                    if (empty($slug)) {
                        $salesId = null;
                    } else {
                        $salesEmail = $slug . '@isp.local';
                        $salesUser = User::forCurrentCompany()->where('email', $salesEmail)->first();
                        if (!$salesUser) {
                            if (User::withoutGlobalScopes()->where('email', $salesEmail)->exists()) {
                                $salesEmail = $slug . ".c{$activeCompanyId}" . '@isp.local';
                            }
                            $salesUser = User::create([
                                'company_id' => $activeCompanyId,
                                'name' => ucwords(strtolower($rawSales)),
                                'email' => $salesEmail,
                                'password' => bcrypt('password123'),
                                'role' => 'sales',
                            ]);
                            try {
                                $salesUser->assignRole('sales');
                            } catch (\Throwable $e) {}
                        }
                        $salesId = $salesUser->id;
                        $runtimeSalesCache[$salesLower] = $salesId;
                    }
                }
            }
        }

        // Auto-create ODP if missing or not yet in master data (hormati opsi auto_create_odps)
        $autoCreateOdps = self::resolveBoolOption($options, ['auto_create_odps', 'auto_create_odp'], true);
        $odpId = $data['odp_id'] ?? null;
        if (!empty($data['odp_name']) && ($odpId || $autoCreateOdps)) {
            $reqPort = !empty($data['port_number']) ? (int)$data['port_number'] : 1;
            $odpObj = self::getOrCreateOdp(
                $data['odp_name'],
                $areaId,
                self::parseCoordinate($data['latitude'] ?? null, 'lat'),
                self::parseCoordinate($data['longitude'] ?? null, 'lng'),
                $reqPort,
                $runtimeOdpsCache
            );
            if ($odpObj) {
                $odpId = $odpObj->id;
            }
        }

        // Auto-clone from Pusat or auto-create package if missing
        $packageId = $data['package_id'] ?? null;
        $packageName = trim((string)($data['package_name'] ?? ''));

        if (!empty($packageName) && ($data['service_status'] ?? '') !== 'free_home') {
            $pkgLower = strtolower($packageName);
            if (isset($runtimePackagesCache[$pkgLower])) {
                $packageId = $runtimePackagesCache[$pkgLower];
            } else {
                // 1. Check if package already exists in current company
                $currentPkg = InternetPackage::whereRaw('LOWER(TRIM(name)) = ?', [$pkgLower])->first();
                if ($currentPkg) {
                    $packageId = $currentPkg->id;
                } else {
                    // 2. Check template in Pusat (company_id = 1)
                    $templatePkg = InternetPackage::withoutGlobalScopes()
                        ->where('company_id', 1)
                        ->whereRaw('LOWER(TRIM(name)) = ?', [$pkgLower])
                        ->first();

                    if ($templatePkg && $activeCompanyId !== 1) {
                        $clonedPkg = $templatePkg->replicate();
                        $clonedPkg->company_id = $activeCompanyId;
                        $clonedPkg->save();
                        $packageId = $clonedPkg->id;
                    } else {
                        // 3. Auto-create new package for current company
                        $speed = 20;
                        if (preg_match('/(\d+)\s*(mbps|mb|m)/i', $packageName, $matches)) {
                            $speed = (int) $matches[1];
                        }
                        $price = !empty($data['base_amount']) && (float)$data['base_amount'] > 0
                            ? (float)$data['base_amount']
                            : 150000;

                        $newPkg = InternetPackage::create([
                            'company_id' => $activeCompanyId,
                            'name' => $packageName,
                            'speed_mbps' => $speed,
                            'price' => $price,
                            'is_active' => true,
                        ]);
                        $packageId = $newPkg->id;
                    }
                }
                if ($packageId) {
                    $runtimePackagesCache[$pkgLower] = $packageId;
                }
            }
        }

        $customerCode = !empty($data['customer_code']) ? trim((string)$data['customer_code']) : null;
        if ($customerCode && in_array(strtoupper($customerCode), ['CUS-XXXXXX', 'CUS-000000', 'AUTO'])) {
            $customerCode = null;
        }

        // Cek apakah kode pelanggan ini sudah terdaftar pada perusahaan / unit mitra lain
        if ($customerCode) {
            $takenByOther = Customer::withoutGlobalScopes()
                ->where('customer_code', $customerCode)
                ->where('company_id', '!=', $activeCompanyId)
                ->exists();
            if ($takenByOther) {
                // Set null agar auto-generate kode unik baru bebas bentrok untuk mitra ini
                $customerCode = null;
            }
        }

        $existing = null;
        if ($customerCode) {
            $existing = Customer::where('customer_code', $customerCode)->first();
        }

        if ($existing) {
            if ($dupMode === 'skip') {
                return 'skipped';
            }
            $identityPhoto = $this->resolvePhotoPath($data['identity_photo'] ?? null, 'customers');

            // Update
            $existing->update([
                'name' => $data['name'],
                'phone' => substr($data['phone'], 0, 50),
                'email' => $data['email'] ?? $existing->email,
                'area' => $data['area'],
                'area_id' => $areaId ?: $existing->area_id,
                'address' => $data['address'],
                'package_id' => $packageId ?: ($data['package_id'] ?: $existing->package_id),
                'base_amount' => $data['base_amount'],
                'installation_fee' => $data['installation_fee'],
                'service_status' => $data['service_status'],
                'billing_type' => $data['billing_type'],
                'status' => $data['status'],
                'sales_id' => $salesId ?: $existing->sales_id,
                'latitude' => self::parseCoordinate($data['latitude'] ?? null, 'lat') ?: $existing->latitude,
                'longitude' => self::parseCoordinate($data['longitude'] ?? null, 'lng') ?: $existing->longitude,
                'identity_photo' => $identityPhoto ?: $existing->identity_photo,
                'notes' => $data['notes'] ?: $existing->notes,
                'is_migrated' => true,
            ]);
            $targetCust = $existing;
        } else {
            $identityPhoto = $this->resolvePhotoPath($data['identity_photo'] ?? null, 'customers');

            // Insert new dengan proteksi bentrok multi-thread / sequence
            $maxRetries = 5;
            $customer = null;
            for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
                try {
                    $customer = Customer::create([
                        'company_id' => $activeCompanyId,
                        'customer_code' => $customerCode ?: null,
                        'name' => $data['name'],
                        'phone' => substr($data['phone'], 0, 50),
                        'email' => $data['email'],
                        'area' => $data['area'],
                        'area_id' => $areaId,
                        'address' => $data['address'],
                        'package_id' => $packageId ?: ($data['package_id'] ?? null),
                        'base_amount' => $data['base_amount'],
                        'installation_fee' => $data['installation_fee'],
                        'service_status' => $data['service_status'],
                        'billing_type' => $data['billing_type'],
                        'status' => $data['status'],
                        'registration_date' => $data['registration_date'],
                        'activation_date' => $data['activation_date'],
                        'sales_id' => $salesId,
                        'latitude' => self::parseCoordinate($data['latitude'] ?? null, 'lat'),
                        'longitude' => self::parseCoordinate($data['longitude'] ?? null, 'lng'),
                        'identity_photo' => $identityPhoto,
                        'notes' => $data['notes'],
                        'is_migrated' => true,
                    ]);
                    break;
                } catch (\Illuminate\Database\UniqueConstraintViolationException | \Illuminate\Database\QueryException $e) {
                    if (str_contains($e->getMessage(), 'customers_customer_code_unique') && $attempt < $maxRetries) {
                        $customerCode = null;
                        continue;
                    }
                    throw $e;
                }
            }
            $targetCust = $customer;
        }

        // ── A. Resolve ODP & Port Fisik ─────────────────────────────
        $odp = null;
        $portToUse = null;
        $odpPort = null;
        if (!empty($odpId) && $targetCust) {
            $odp = Odp::find($odpId);
            if ($odp) {
                $affectedOdpIds[$odp->id] = true;
                if (empty($targetCust->area_id) && !empty($odp->area_id)) {
                    $targetCust->update(['area_id' => $odp->area_id]);
                }

                $portToUse = !empty($data['port_number']) && (int)$data['port_number'] > 0 ? (int)$data['port_number'] : null;
                if (!$portToUse) {
                    $firstAvail = OdpPort::where('odp_id', $odp->id)->where('status', 'available')->orderBy('port_number')->first();
                    $portToUse = $firstAvail ? $firstAvail->port_number : 1;
                }

                $odpPort = OdpPort::updateOrCreate(
                    ['odp_id' => $odp->id, 'port_number' => $portToUse],
                    ['status' => in_array($targetCust->status, ['terminated', 'canceled']) ? 'available' : 'used']
                );
            }
        }

        // ── B. Sinkronisasi Perangkat Modem ONT ke Menu Data ONT & Customer ──
        $hasOntData = !empty($data['sn_ont']) || !empty($data['username_pppoe']) || !empty($data['user_login_ont']) || !empty($data['mac_ont']) || !empty($data['merk_ont'])
            || (!$profile['survey'] && !empty($odp)); // tanpa Survey: ODP/Port disimpan di perangkat ONT pelanggan
        $ontSn = !empty($data['sn_ont']) ? trim((string)$data['sn_ont']) : ($hasOntData ? ('ONT-' . ($targetCust->customer_code ?: $targetCust->id)) : null);
        $ontMac = self::sanitizeMacAddress($data['mac_ont'] ?? null);
        $ontRx = self::parseRxPower($data['redaman_rx'] ?? null, -20.0);
        $ontBrand = substr(trim($data['merk_ont'] ?? 'ZTE'), 0, 100);
        $ontModel = substr(trim($data['tipe_model'] ?? 'F609'), 0, 100);
        $ont = null;

        if ($hasOntData && $targetCust) {
            $ont = Ont::where('serial_number', $ontSn)->orWhere('customer_id', $targetCust->id)->first();
            $ontPayload = [
                'customer_id' => $targetCust->id,
                'serial_number' => $ontSn,
                'mac_address' => $ontMac ?: ($ont?->mac_address),
                'brand' => $ontBrand ?: ($ont?->brand ?: 'ZTE'),
                'model' => $ontModel ?: ($ont?->model ?: 'F609'),
                'odp_id' => $odp ? $odp->id : ($ont?->odp_id),
                'odp_port_id' => $odpPort ? $odpPort->id : ($ont?->odp_port_id),
                'port_number' => $portToUse ?: ($ont?->port_number),
                'area_id' => $areaId ?: ($odp ? $odp->area_id : ($targetCust->area_id ?: $ont?->area_id)),
                'rx_power' => $ontRx,
                'initial_rx_power' => $ontRx,
                'pppoe_user' => !empty($data['username_pppoe']) ? substr(trim((string)$data['username_pppoe']), 0, 100) : ($ont?->pppoe_user),
                'pppoe_password' => isset($data['password_pppoe']) && (string)$data['password_pppoe'] !== '' ? (string)$data['password_pppoe'] : ($ont?->pppoe_password),
                'vlan_id' => !empty($data['vlan_id']) ? substr(trim((string)$data['vlan_id']), 0, 50) : ($ont?->vlan_id),
                'access_mode' => $data['mode_akses'] ?? ($data['service_status'] === 'free_home' ? 'VOUCHER' : ($ont?->access_mode ?: 'PPPOE')),
                'ip_login' => !empty($data['ip_login_ont']) ? $data['ip_login_ont'] : ($ont?->ip_login ?: '192.168.1.1'),
                'login_user' => !empty($data['user_login_ont']) ? $data['user_login_ont'] : ($ont?->login_user ?: 'admin'),
                'login_password' => !empty($data['pass_login_ont']) ? $data['pass_login_ont'] : ($ont?->login_password ?: 'admin'),
                'start_time' => !empty($data['jam_mulai_pasang']) ? $data['jam_mulai_pasang'] : ($ont?->start_time ?: '09:00'),
                'end_time' => !empty($data['jam_selesai_pasang']) ? $data['jam_selesai_pasang'] : ($ont?->end_time ?: '11:00'),
                'free_hotspot' => (bool)($data['free_hotspot'] ?? ($ont?->free_hotspot ?? false)),
                'hotspot_user' => !empty($data['user_hotspot']) ? substr(trim((string)$data['user_hotspot']), 0, 100) : ($ont?->hotspot_user),
                'hotspot_password' => isset($data['pass_hotspot']) && (string)$data['pass_hotspot'] !== '' ? (string)$data['pass_hotspot'] : ($ont?->hotspot_password),
                'status' => in_array($targetCust->status, ['terminated', 'canceled']) ? 'inactive' : 'active',
            ];

            if ($ont) {
                $ont->update($ontPayload);
            } else {
                $ont = Ont::create($ontPayload);
            }
        }

        // ── C. Auto-detect Material Freecon / Dropcore & Cable Distance (hanya preset dengan Material Gudang) ───
        $cableDistance = !empty($data['jarak_tarikan_meter']) ? (float)$data['jarak_tarikan_meter'] : 0.0;
        $freeconMaterial = null;
        $ontMat = null;
        if ($profile['materials']) {
        if ($cableDistance <= 0 && in_array($targetCust->status, ['installing', 'active', 'terminated'])) {
            $cableDistance = 50.0; // Standar awal tarikan kabel FTTH
        }

        $freeconMaterial = Material::where(function ($q) {
            $q->where('name', 'like', '%frecon%')
              ->orWhere('name', 'like', '%freecon%')
              ->orWhere('name', 'like', '%precon%')
              ->orWhere('name', 'like', '%dropcore%')
              ->orWhere('name', 'like', '%kabel drop%');
        })->first();

        if (!$freeconMaterial) {
            $freeconMaterial = Material::where('category', 'like', '%frecon%')
                ->orWhere('category', 'like', '%kabel%')
                ->first();
        }

        if (!$freeconMaterial) {
            $freeconMaterial = Material::firstOrCreate(
                ['name' => 'Kabel Dropcore / Frecon 1 Core'],
                [
                    'category' => 'Kabel Drop / Frecon',
                    'unit' => 'meter',
                    'stock' => 0,
                    'price_per_unit' => 1500,
                    'selling_price' => 2000,
                    'meter_per_roll' => 1000,
                    'is_active' => true,
                    'is_migration' => true,
                ]
            );
        }

        $cableItemName = $freeconMaterial ? $freeconMaterial->name : 'Kabel Dropcore / Frecon 1 Core';

        // ── D. Auto-fill Material Terpasang Pelanggan (CustomerInstalledMaterial) ───
        if ($targetCust) {
            $instDate = $targetCust->activation_date ?: ($targetCust->registration_date ?: now());

            if ($cableDistance > 0) {
                CustomerInstalledMaterial::updateOrCreate(
                    [
                        'customer_id' => $targetCust->id,
                        'item_name' => $cableItemName,
                    ],
                    [
                        'material_id' => $freeconMaterial?->id,
                        'quantity' => $cableDistance,
                        'unit' => 'meter',
                        'installed_at' => $instDate,
                        'installation_source' => 'migration',
                        'status' => 'installed',
                        'notes' => "Kabel tarikan migrasi ({$cableDistance} meter)" . (!empty($data['odp_name']) ? " dari ODP {$data['odp_name']}" : ''),
                    ]
                );
            }

            $ontMat = null;
            if (!empty($ontSn)) {
                $ontMat = self::resolveOrCreateOntMaterial($ontBrand, $ontModel);

                CustomerInstalledMaterial::updateOrCreate(
                    [
                        'customer_id' => $targetCust->id,
                        'serial_number' => $ontSn,
                    ],
                    [
                        'material_id' => $ontMat->id,
                        'item_name' => $ontMat->name,
                        'quantity' => 1,
                        'unit' => 'unit',
                        'installed_at' => $instDate,
                        'installation_source' => 'migration',
                        'status' => 'installed',
                        'notes' => "Modem ONT aktif pelanggan (SN: {$ontSn}) dari migrasi sistem",
                    ]
                );
            }
        }

        // ── E. Auto-fill MaterialTransaction & Item (Menu Gudang & Riwayat Alokasi Material) ───
        if ($targetCust && ($cableDistance > 0 || !empty($ontSn))) {
            $transNumber = 'OUT-MIG-' . ($targetCust->customer_code ?: 'CUS-' . $targetCust->id);
            $totalCost = 0; // Transaksi material hasil migrasi tanpa biaya / nominal

            $matTrans = MaterialTransaction::updateOrCreate(
                ['transaction_number' => $transNumber],
                [
                    'type' => 'out',
                    'status' => 'approved',
                    'date' => $targetCust->activation_date ? $targetCust->activation_date->format('Y-m-d') : now()->toDateString(),
                    'technician_name' => !empty($data['sales_name']) ? $data['sales_name'] : 'Teknisi Migrasi',
                    'purpose' => "Pemakaian Material Tarikan Kabel & Modem ONT Migrasi Pelanggan {$targetCust->name}",
                    'source_type' => 'instalasi',
                    'source_id' => $targetCust->id,
                    'source_reference' => $targetCust->customer_code,
                    'user_id' => $salesId ?: 1,
                    'customer_id' => $targetCust->id,
                    'area_id' => $targetCust->area_id,
                    'notes' => "Material migrasi terpasang:" . ($cableDistance > 0 ? "\n- {$cableItemName}: {$cableDistance} meter" : "") . (!empty($ontSn) && $ontMat ? "\n- ONT: {$ontMat->name} (SN: {$ontSn})" : ""),
                    'total_cost' => $totalCost,
                ]
            );

            if ($freeconMaterial && $cableDistance > 0) {
                MaterialTransactionItem::updateOrCreate(
                    [
                        'material_transaction_id' => $matTrans->id,
                        'material_id' => $freeconMaterial->id,
                    ],
                    [
                        'quantity' => $cableDistance,
                        'unit' => 'meter',
                        'price_per_unit' => 0,
                        'total_price' => 0,
                        'stock_before' => $freeconMaterial->stock ?? 0,
                        'stock_after' => $freeconMaterial->stock ?? 0,
                        'condition' => 'Terpasang/Digunakan',
                        'is_registered_to_ont' => false,
                    ]
                );
            }

            if (!empty($ontSn) && $ontMat) {
                $ontPrice = 0;
                $ontTrxItem = MaterialTransactionItem::updateOrCreate(
                    [
                        'material_transaction_id' => $matTrans->id,
                        'material_id' => $ontMat->id,
                    ],
                    [
                        'quantity' => 1,
                        'unit' => 'unit',
                        'price_per_unit' => 0,
                        'total_price' => 0,
                        'stock_before' => $ontMat->stock ?? 0,
                        'stock_after' => $ontMat->stock ?? 0,
                        'condition' => 'Terpasang/Digunakan',
                        'is_registered_to_ont' => true,
                    ]
                );

                if (!empty($ont)) {
                    $ont->material_transaction_item_id = $ontTrxItem->id;
                    $ont->save();
                }
            }
        }
        } // end if ($profile['materials'])

        // ── F. Auto-generate / sync complete lifecycle audit trail (Survey Schedule, Survey Report, Installation Schedule) ───
        if ($targetCust) {
            $regDate = $targetCust->registration_date ? $targetCust->registration_date->format('Y-m-d') : ($targetCust->created_at ? $targetCust->created_at->format('Y-m-d') : date('Y-m-d'));
            $actDate = $targetCust->activation_date ? $targetCust->activation_date->format('Y-m-d') : $regDate;
            $surveyTechIds = !empty($data['teknisi_survey_ids']) ? $data['teknisi_survey_ids'] : (!empty($data['teknisi_survey_id']) ? [$data['teknisi_survey_id']] : []);
            $surveyTechId = $surveyTechIds[0] ?? null;
            $surveySchedDate = !empty($data['tgl_jadwal_survey']) ? $data['tgl_jadwal_survey'] : $regDate;
            $surveySchedTime = !empty($data['jam_jadwal_survey']) ? $data['jam_jadwal_survey'] : '09:00';
            $surveySchedStatus = !empty($data['status_jadwal_survey']) ? $data['status_jadwal_survey'] : (in_array($targetCust->status, ['survey', 'installing', 'active']) ? 'done' : 'scheduled');

            $installTechIds = !empty($data['teknisi_pasang_ids']) ? $data['teknisi_pasang_ids'] : (!empty($data['teknisi_pasang_id']) ? [$data['teknisi_pasang_id']] : []);
            $installTechId = $installTechIds[0] ?? null;
            $installSchedDate = !empty($data['tgl_jadwal_pasang']) ? $data['tgl_jadwal_pasang'] : $actDate;
            $installSchedTime = !empty($data['jam_jadwal_pasang']) ? $data['jam_jadwal_pasang'] : '10:00';
            $installSchedStatus = !empty($data['status_jadwal_pasang']) ? $data['status_jadwal_pasang'] : (in_array($targetCust->status, ['active', 'terminated']) ? 'done' : 'scheduled');

            // 1. Jadwal Survey (TechnicianSchedule type 'survey') - Hanya jika ada penugasan teknisi survey
            if ($profile['survey'] && !empty($surveyTechIds)) {
                $notesSurvey = !empty($data['catatan_jadwal_survey']) ? $data['catatan_jadwal_survey'] : 'Jadwal survey lapangan migrasi sistem';
                TechnicianSchedule::where('customer_id', $targetCust->id)
                    ->where('type', 'survey')
                    ->whereNotIn('technician_id', $surveyTechIds)
                    ->delete();

                $existingSurveyScheds = TechnicianSchedule::where('customer_id', $targetCust->id)->where('type', 'survey')->get();

                foreach ($surveyTechIds as $idx => $tId) {
                    $existingRow = $existingSurveyScheds->firstWhere('technician_id', $tId);
                    $surveySchedPayload = [
                        'customer_id' => $targetCust->id,
                        'technician_id' => $tId,
                        'scheduled_date' => $surveySchedDate,
                        'scheduled_time' => $surveySchedTime,
                        'type' => 'survey',
                        'status' => $surveySchedStatus,
                        'notes' => $notesSurvey,
                    ];
                    if ($existingRow) {
                        $existingRow->update($surveySchedPayload);
                    } else {
                        TechnicianSchedule::create($surveySchedPayload);
                    }
                }
            }

            // 2. Laporan Hasil Survey (Survey)
            if ($profile['survey'] && (!empty($odpId) || !empty($data['tgl_survey']) || in_array($targetCust->status, ['installing', 'active', 'terminated']))) {
                $survey = Survey::where('customer_id', $targetCust->id)->first();
                $surveyPayload = [
                    'customer_id' => $targetCust->id,
                    'odp_id' => $odpId,
                    'port_number' => $portToUse ?? 1,
                    'surveyor_id' => $surveyTechId,
                    'feasibility' => !empty($data['kelayakan_survey']) ? $data['kelayakan_survey'] : 'feasible',
                    'distance_meters' => $cableDistance,
                    'signal_loss' => $ontRx ?? -20.0,
                    'survey_date' => !empty($data['tgl_survey']) ? $data['tgl_survey'] : $regDate,
                    'notes' => !empty($data['catatan_survey']) ? $data['catatan_survey'] : ("Survey historis migrasi sistem (Tarikan kabel: {$cableDistance} m dari ODP " . ($data['odp_name'] ?? '-') . ")"),
                ];
                if ($survey) {
                    $survey->update($surveyPayload);
                } else {
                    Survey::create($surveyPayload);
                }
            }

            // 3. Jadwal Pasang (TechnicianSchedule type 'installation') - Hanya jika ada penugasan teknisi pasang
            if ($profile['install'] && !empty($installTechIds)) {
                $schedNotes = [];
                if (!empty($ontSn)) {
                    $schedNotes[] = "ONT: {$ontBrand} {$ontModel} (SN: {$ontSn})";
                }
                if ($cableDistance > 0 && $freeconMaterial) {
                    $schedNotes[] = "Material: {$freeconMaterial->name} ({$cableDistance} meter)";
                }
                if (!empty($data['catatan_jadwal_pasang'])) {
                    $schedNotes[] = "Catatan: " . $data['catatan_jadwal_pasang'];
                }
                $installNotesText = count($schedNotes) > 0 ? implode("\n", $schedNotes) : 'Jadwal pasang historis migrasi sistem';

                TechnicianSchedule::where('customer_id', $targetCust->id)
                    ->where('type', 'installation')
                    ->whereNotIn('technician_id', $installTechIds)
                    ->delete();

                $existingInstallScheds = TechnicianSchedule::where('customer_id', $targetCust->id)->where('type', 'installation')->get();

                foreach ($installTechIds as $idx => $tId) {
                    $existingRow = $existingInstallScheds->firstWhere('technician_id', $tId);
                    $installSchedPayload = [
                        'customer_id' => $targetCust->id,
                        'technician_id' => $tId,
                        'scheduled_date' => $installSchedDate,
                        'scheduled_time' => $installSchedTime,
                        'type' => 'installation',
                        'status' => $installSchedStatus,
                        'notes' => $installNotesText,
                    ];
                    if ($existingRow) {
                        $existingRow->update($installSchedPayload);
                    } else {
                        TechnicianSchedule::create($installSchedPayload);
                    }
                }
            }

            // 4. Mark customer as audited if active or terminated
            if (in_array($targetCust->status, ['active', 'terminated']) && !$targetCust->is_audited) {
                $targetCust->update(['is_audited' => true]);
            }
            if ($targetCust->status === 'terminated' && empty($targetCust->cancel_stage)) {
                $targetCust->update([
                    'cancel_stage' => 'terminated',
                    'cancel_reason' => 'Stop Permanen (Migrasi Sistem)',
                    'cancel_date' => $targetCust->activation_date ? $targetCust->activation_date->format('Y-m-d') : date('Y-m-d'),
                ]);
            }

            // 5. Otomatis terbitkan Invoice Prorate jika pelanggan berstatus aktif dan aktivasi pada bulan ini
            if ($profile['billing'] && $targetCust->status === 'active' && !in_array($targetCust->service_status, ['gratis', 'free_home']) && $targetCust->activation_date) {
                $actDate = \Carbon\Carbon::parse($targetCust->activation_date);
                $now = now();
                if ($actDate->month === $now->month && $actDate->year === $now->year) {
                    $invExists = Invoice::where('customer_id', $targetCust->id)
                        ->where('period_month', $actDate->month)
                        ->where('period_year', $actDate->year)
                        ->exists();

                    if (!$invExists) {
                        $endOfMonth = $actDate->copy()->endOfMonth();
                        $basePrice = CustomerBillingPrice::monthly($targetCust);
                        $prorataAmount = ProrataCalculator::firstMonthAmount(
                            $basePrice,
                            $actDate,
                            Setting::get('prorata_formula', 'exact_days'),
                        );
                        $taxPpn = (float) ($targetCust->tax_ppn ?? Setting::get('tax_ppn', '0'));
                        if ($taxPpn > 0) {
                            $prorataAmount = (int) round($prorataAmount * (1 + ($taxPpn / 100)));
                        }

                        $issueDateSetting = (int) Setting::get('invoice_issue_date', '1');
                        $nextBillingDate = $actDate->copy();
                        if ($actDate->day > $issueDateSetting) {
                            $nextBillingDate->startOfMonth()->addMonthNoOverflow()->day($issueDateSetting);
                        } else {
                            $nextBillingDate->day($issueDateSetting);
                        }
                        $invoiceIssuedDate = ($targetCust->billing_type ?? 'pascabayar') === 'pascabayar' ? $nextBillingDate : $actDate;
                        $dueDateTime = app(\App\Services\BillingIsolationSchedule::class)->forIssueDate($invoiceIssuedDate)
                            ->setTimezone(config('billing.timezone', 'Asia/Jakarta'));

                        Invoice::create([
                            'customer_id' => $targetCust->id,
                            'period_month' => $actDate->month,
                            'period_year' => $actDate->year,
                            'amount' => $prorataAmount,
                            'due_date' => $dueDateTime,
                            'issued_date' => $invoiceIssuedDate,
                            'status' => 'unpaid',
                            'is_prorata' => true,
                            'billing_type' => 'prorata',
                            'billing_cycle' => $targetCust->billing_cycle ?: 'calendar',
                            'notes' => 'Tagihan Pertama (Prorata Periode ' . $actDate->translatedFormat('F Y') . ': ' . $actDate->format('d M') . ' - ' . $endOfMonth->format('d M Y') . ')',
                        ]);
                    }
                }
            }

            // 6. Fee market affiliate orang luar yang 35.000 dimunculkan setelah aktivasi (hormati bypass_commission)
            $bypassCommission = self::resolveBoolOption($options, ['bypass_commission'], true) || !$profile['commission'];
            if (!$bypassCommission && $targetCust->status === 'active' && $targetCust->sales_id && !in_array($targetCust->service_status, ['gratis', 'free_home'])) {
                try {
                    \App\Services\AffiliateService::recordBookingCommission($targetCust);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[DataMigrationService] Affiliate booking commission error: ' . $e->getMessage());
                }
            }
        }

        return $existing ? 'updated' : 'inserted';
    }

    protected function importNetworkItem(array $data, string $dupMode, bool $autoCreateArea): string
    {
        // 1. Resolve area flexibly & hormati $autoCreateArea
        $area = self::findAreaByFlexibleName($data['area_name']);
        if (!$area && $autoCreateArea) {
            $area = Area::firstOrCreate(['name' => trim((string)$data['area_name']) ?: 'Default']);
        }
        $areaId = $area?->id;

        // 2. Resolve or create OLT
        $olt = Olt::firstOrCreate(
            ['name' => $data['olt_name']],
            [
                'area_id' => $areaId,
                'ip_address' => $data['olt_ip'] ?? '192.168.1.1',
                'brand' => 'ZTE',
                'total_pon_ports' => 16,
                'status' => 'active'
            ]
        );
        if ($data['pon_port'] > $olt->total_pon_ports) {
            $olt->update(['total_pon_ports' => $data['pon_port']]);
        }

        // 3. Resolve OLT PON
        $oltPon = OltPon::firstOrCreate(
            ['olt_id' => $olt->id, 'port_number' => $data['pon_port']],
            ['name' => "PON {$data['pon_port']}", 'capacity' => 64, 'status' => 'active']
        );

        // Calculate ODC capacity from splitter ratio (e.g. 1:8 -> 8, 1:16 -> 16) or default 48
        $odcCapacity = 48;
        if (!empty($data['splitter_ratio']) && preg_match('/(?:1[:\/])?(\d+)/', $data['splitter_ratio'], $m)) {
            $ratioNum = (int) $m[1];
            if ($ratioNum > 0) $odcCapacity = $ratioNum;
        }

        // 4. Resolve ODC (Pastikan pon_port, splitter_ratio, dan pon_id tersimpan dan diperbarui)
        $odc = Odc::where('name', $data['odc_name'])->first();
        if (!$odc) {
            $odc = Odc::create([
                'name' => $data['odc_name'],
                'olt_id' => $olt->id,
                'pon_id' => $oltPon->id,
                'pon_port' => $data['pon_port'],
                'area_id' => $areaId,
                'splitter_ratio' => $data['splitter_ratio'] ?? '1:4',
                'capacity' => $odcCapacity,
                'status' => 'active',
            ]);
        } else {
            $odcUpdates = [];
            if ($dupMode === 'update' || empty($odc->pon_port)) {
                $odcUpdates['pon_port'] = $data['pon_port'];
            }
            if ($dupMode === 'update' || empty($odc->pon_id)) {
                $odcUpdates['pon_id'] = $oltPon->id;
            }
            if ($dupMode === 'update' || empty($odc->splitter_ratio) || $odc->splitter_ratio === '1:4') {
                if (!empty($data['splitter_ratio'])) {
                    $odcUpdates['splitter_ratio'] = $data['splitter_ratio'];
                }
            }
            if ($dupMode === 'update' || empty($odc->olt_id)) {
                $odcUpdates['olt_id'] = $olt->id;
            }
            if ($areaId && ($dupMode === 'update' || empty($odc->area_id))) {
                $odcUpdates['area_id'] = $areaId;
            }
            if (!empty($odcUpdates)) {
                $odc->update($odcUpdates);
            }
        }

        // 5. Resolve ODP (Pastikan total_ports & foto_odp tersimpan/diperbarui)
        $odpPhoto = $this->resolvePhotoPath($data['photo'] ?? null, 'odps');
        $odp = Odp::where('name', $data['odp_name'])->first();
        $odpExisted = (bool) $odp;
        if (!$odp) {
            $odp = Odp::create([
                'name' => $data['odp_name'],
                'odc_id' => $odc->id,
                'area_id' => $areaId,
                'total_ports' => $data['total_ports'],
                'used_ports' => 0,
                'status' => 'active',
                'latitude' => self::parseCoordinate($data['latitude'] ?? null, 'lat'),
                'longitude' => self::parseCoordinate($data['longitude'] ?? null, 'lng'),
                'photo' => $odpPhoto,
            ]);
        } else {
            $odpUpdates = [];
            if ($dupMode === 'update' || empty($odp->total_ports) || $odp->total_ports != $data['total_ports']) {
                $odpUpdates['total_ports'] = $data['total_ports'];
            }
            if ($dupMode === 'update' || empty($odp->odc_id)) {
                $odpUpdates['odc_id'] = $odc->id;
            }
            if ($areaId && ($dupMode === 'update' || empty($odp->area_id))) {
                $odpUpdates['area_id'] = $areaId;
            }
            $parsedLat = self::parseCoordinate($data['latitude'] ?? null, 'lat');
            if ($parsedLat !== null && ($dupMode === 'update' || empty($odp->latitude))) {
                $odpUpdates['latitude'] = $parsedLat;
            }
            $parsedLng = self::parseCoordinate($data['longitude'] ?? null, 'lng');
            if ($parsedLng !== null && ($dupMode === 'update' || empty($odp->longitude))) {
                $odpUpdates['longitude'] = $parsedLng;
            }
            if ($odpPhoto && ($dupMode === 'update' || empty($odp->photo))) {
                $odpUpdates['photo'] = $odpPhoto;
            }
            if (!empty($odpUpdates)) {
                $odp->update($odpUpdates);
            }
        }

        // 6. Pre-generate seluruh port fisik ODP (1..total_ports) sebagai available jika belum terdaftar
        $targetTotalPorts = max((int)$odp->total_ports, (int)$data['total_ports']);
        for ($p = 1; $p <= $targetTotalPorts; $p++) {
            OdpPort::firstOrCreate(
                ['odp_id' => $odp->id, 'port_number' => $p],
                ['status' => 'available']
            );
        }

        // Simpan / update status nomor port spesifik dari file jika port_number diisi
        $odpPort = null;
        if (!empty($data['port_number']) && (int)$data['port_number'] > 0) {
            $odpPort = OdpPort::updateOrCreate(
                ['odp_id' => $odp->id, 'port_number' => (int)$data['port_number']],
                ['status' => $data['port_status']]
            );
        }

        // 7. Connect Customer & ONT if provided
        if (!empty($data['customer_id']) && !empty($data['serial_number'])) {
            $portToUse = !empty($data['port_number']) && (int)$data['port_number'] > 0 ? (int)$data['port_number'] : null;
            if (!$portToUse) {
                $firstAvail = OdpPort::where('odp_id', $odp->id)->where('status', 'available')->orderBy('port_number')->first();
                $portToUse = $firstAvail ? $firstAvail->port_number : 1;
            }
            if (!$odpPort) {
                $odpPort = OdpPort::updateOrCreate(
                    ['odp_id' => $odp->id, 'port_number' => $portToUse],
                    ['status' => 'used']
                );
            }
            $ontBrand = $data['brand'] ?? 'ZTE';
            $ontModel = $data['model'] ?? 'F609';
            $ontMat = self::resolveOrCreateOntMaterial($ontBrand, $ontModel);

            $ont = Ont::where('serial_number', $data['serial_number'])->first();
            if ($ont) {
                $ont->update([
                    'customer_id' => $data['customer_id'],
                    'odp_id' => $odp->id,
                    'odp_port_id' => $odpPort?->id,
                    'port_number' => $portToUse,
                    'mac_address' => self::sanitizeMacAddress($data['mac_address'] ?? null) ?: $ont->mac_address,
                    'vlan_id' => $data['vlan_id'] ?: $ont->vlan_id,
                    'brand' => $ontBrand ?: ($ont->brand ?: 'ZTE'),
                    'model' => $ontModel ?: ($ont->model ?: 'F609'),
                    'status' => 'active',
                ]);
            } else {
                $ont = Ont::create([
                    'customer_id' => $data['customer_id'],
                    'serial_number' => $data['serial_number'],
                    'mac_address' => self::sanitizeMacAddress($data['mac_address'] ?? null),
                    'odp_id' => $odp->id,
                    'odp_port_id' => $odpPort?->id,
                    'port_number' => $portToUse,
                    'area_id' => $areaId,
                    'vlan_id' => $data['vlan_id'],
                    'brand' => $ontBrand ?: 'ZTE',
                    'model' => $ontModel ?: 'F609',
                    'status' => 'active',
                ]);
            }

            CustomerInstalledMaterial::updateOrCreate(
                [
                    'customer_id' => $data['customer_id'],
                    'serial_number' => $data['serial_number'],
                ],
                [
                    'material_id' => $ontMat->id,
                    'item_name' => $ontMat->name,
                    'quantity' => 1,
                    'unit' => 'unit',
                    'installed_at' => now(),
                    'installation_source' => 'migration',
                    'status' => 'installed',
                    'notes' => "Modem ONT aktif pelanggan (SN: {$data['serial_number']}) dari migrasi network",
                ]
            );

            $targetCust = Customer::find($data['customer_id']);
            if ($targetCust) {
                $transNumber = 'OUT-MIG-' . ($targetCust->customer_code ?: 'CUS-' . $targetCust->id);
                $ontPrice = (float)($ontMat->price_per_unit ?: 150000);
                $matTrans = MaterialTransaction::firstOrCreate(
                    ['transaction_number' => $transNumber],
                    [
                        'type' => 'out',
                        'status' => 'approved',
                        'date' => $targetCust->activation_date ? $targetCust->activation_date->format('Y-m-d') : now()->toDateString(),
                        'technician_name' => 'Teknisi Migrasi',
                        'purpose' => "Pemakaian Modem ONT Migrasi Pelanggan {$targetCust->name}",
                        'source_type' => 'instalasi',
                        'source_id' => $targetCust->id,
                        'source_reference' => $targetCust->customer_code,
                        'user_id' => 1,
                        'customer_id' => $targetCust->id,
                        'area_id' => $targetCust->area_id ?: $areaId,
                        'notes' => "Material migrasi terpasang:\n- ONT: {$ontMat->name} (SN: {$data['serial_number']})",
                        'total_cost' => 0,
                    ]
                );

                $ontTrxItem = MaterialTransactionItem::updateOrCreate(
                    [
                        'material_transaction_id' => $matTrans->id,
                        'material_id' => $ontMat->id,
                    ],
                    [
                        'quantity' => 1,
                        'unit' => 'unit',
                        'price_per_unit' => 0,
                        'total_price' => 0,
                        'condition' => 'Terpasang/Digunakan',
                        'is_registered_to_ont' => true,
                    ]
                );

                if ($ont->material_transaction_item_id !== $ontTrxItem->id) {
                    $ont->material_transaction_item_id = $ontTrxItem->id;
                    $ont->save();
                }
            }
        }

        // Sinkronisasi jumlah port terpakai di ODP (hitung dari port yang berstatus used atau ont aktif)
        $usedCount = OdpPort::where('odp_id', $odp->id)->where('status', 'used')->count();
        if ($usedCount === 0) {
            $usedCount = Ont::where('odp_id', $odp->id)->count();
        }
        $odp->update([
            'used_ports' => $usedCount,
            'status' => ($usedCount >= $odp->total_ports) ? 'full' : 'active'
        ]);

        return $odpExisted ? 'updated' : 'inserted';
    }

    protected function importSurveyItem(array $data, string $dupMode, array $options = []): string
    {
        // Otomatis buat / temukan ODP jika belum ada (hormati auto_create_odps)
        $autoCreateOdps = self::resolveBoolOption($options, ['auto_create_odps', 'auto_create_odp'], true);
        if (empty($data['odp_id']) && !empty($data['odp_name']) && $autoCreateOdps) {
            $cust = Customer::find($data['customer_id']);
            $odpObj = self::getOrCreateOdp(
                $data['odp_name'],
                $cust?->area_id,
                $cust?->latitude ? (float)$cust->latitude : null,
                $cust?->longitude ? (float)$cust->longitude : null,
                (int)($data['port_number'] ?? 1)
            );
            if ($odpObj) {
                $data['odp_id'] = $odpObj->id;
            }
        }
        unset($data['odp_name']);
        $surveyorIds = $data['surveyor_ids'] ?? [];
        unset($data['surveyor_ids']);

        // Avoid duplicate survey on same customer and same date
        $existing = Survey::where('customer_id', $data['customer_id'])
            ->whereDate('survey_date', $data['survey_date'])
            ->first();

        if ($existing && $dupMode === 'skip') {
            return 'skipped';
        }

        if ($existing) {
            $existing->update($data);
        } else {
            Survey::create($data);
        }

        // Also create / sync TechnicianSchedule for each surveyor
        if (!empty($surveyorIds)) {
            TechnicianSchedule::where('customer_id', $data['customer_id'])
                ->where('type', 'survey')
                ->whereNotIn('technician_id', $surveyorIds)
                ->delete();

            $existingSurveyScheds = TechnicianSchedule::where('customer_id', $data['customer_id'])->where('type', 'survey')->get();
            foreach ($surveyorIds as $idx => $tId) {
                $existingRow = $existingSurveyScheds->firstWhere('technician_id', $tId);
                $schedPayload = [
                    'customer_id' => $data['customer_id'],
                    'technician_id' => $tId,
                    'scheduled_date' => $data['survey_date'] ?? date('Y-m-d'),
                    'scheduled_time' => '09:00:00',
                    'type' => 'survey',
                    'status' => 'done',
                    'notes' => $data['notes'] ?? 'Jadwal survey lapangan migrasi sistem',
                ];
                if ($existingRow) {
                    $existingRow->update($schedPayload);
                } else {
                    TechnicianSchedule::create($schedPayload);
                }
            }
        }

        // Hanya naikkan status pelanggan dari tahap awal ('booking'/kosong) ke 'survey'; jangan downgrade pelanggan 'installing'/'active'/'suspended'/'terminated'
        Customer::where('id', $data['customer_id'])
            ->where(function ($q) {
                $q->whereNull('status')->orWhereIn('status', ['', 'booking', 'pending']);
            })
            ->update(['status' => 'survey']);

        return $existing ? 'updated' : 'inserted';
    }

    protected function importInstallationItem(array $data, string $dupMode, array $options = []): string
    {
        // Otomatis buat / temukan ODP jika belum ada (hormati auto_create_odps)
        $autoCreateOdps = self::resolveBoolOption($options, ['auto_create_odps', 'auto_create_odp'], true);
        if (empty($data['odp_id']) && !empty($data['odp_name']) && $autoCreateOdps) {
            $cust = Customer::find($data['customer_id']);
            $odpObj = self::getOrCreateOdp(
                $data['odp_name'],
                $cust?->area_id,
                $cust?->latitude ? (float)$cust->latitude : null,
                $cust?->longitude ? (float)$cust->longitude : null,
                (int)($data['port_number'] ?? 1)
            );
            if ($odpObj) {
                $data['odp_id'] = $odpObj->id;
            }
        }
        unset($data['odp_name']);
        $technicianIds = $data['technician_ids'] ?? [];
        unset($data['technician_ids']);

        $sn = $data['serial_number'];
        $ont = Ont::where('serial_number', $sn)->first();
        $ontExisted = (bool) $ont;

        $photoRedaman = $this->resolvePhotoPath($data['photo_redaman'] ?? null, 'onts');
        $photoOdp = $this->resolvePhotoPath($data['photo_odp'] ?? null, 'onts');
        $photoOnt = $this->resolvePhotoPath($data['photo_ont'] ?? null, 'onts');
        $photoCustomer = $this->resolvePhotoPath($data['photo_customer'] ?? null, 'onts');
        $photoInstallation = $this->resolvePhotoPath($data['photo_installation'] ?? null, 'onts');

        if ($ont) {
            if ($dupMode === 'skip') {
                return 'skipped';
            }
            $ont->update([
                'customer_id' => $data['customer_id'],
                'odp_id' => $data['odp_id'],
                'port_number' => $data['port_number'],
                'rx_power' => $data['rx_power'],
                'pppoe_user' => $data['pppoe_user'],
                'pppoe_password' => $data['pppoe_password'],
                'vlan_id' => $data['vlan_id'],
                'access_mode' => $data['access_mode'],
                'start_time' => $data['start_time'],
                'end_time' => $data['end_time'],
                'photo_redaman' => $photoRedaman ?: $ont->photo_redaman,
                'photo_odp' => $photoOdp ?: $ont->photo_odp,
                'photo_ont' => $photoOnt ?: $ont->photo_ont,
                'photo_customer' => $photoCustomer ?: $ont->photo_customer,
                'photo_installation' => $photoInstallation ?: $ont->photo_installation,
                'status' => 'active',
            ]);
        } else {
            $ont = Ont::create([
                'serial_number' => $sn,
                'customer_id' => $data['customer_id'],
                'odp_id' => $data['odp_id'],
                'port_number' => $data['port_number'],
                'rx_power' => $data['rx_power'],
                'brand' => $data['brand'],
                'model' => $data['model'],
                'mac_address' => $data['mac_address'],
                'pppoe_user' => $data['pppoe_user'],
                'pppoe_password' => $data['pppoe_password'],
                'vlan_id' => $data['vlan_id'],
                'access_mode' => $data['access_mode'],
                'start_time' => $data['start_time'],
                'end_time' => $data['end_time'],
                'photo_redaman' => $photoRedaman,
                'photo_odp' => $photoOdp,
                'photo_ont' => $photoOnt,
                'photo_customer' => $photoCustomer,
                'photo_installation' => $photoInstallation,
                'status' => 'active',
            ]);
        }

        // Mark port as used
        if ($data['odp_id'] && $data['port_number']) {
            OdpPort::updateOrCreate(
                ['odp_id' => $data['odp_id'], 'port_number' => $data['port_number']],
                ['status' => 'used']
            );
            $odp = Odp::find($data['odp_id']);
            if ($odp) {
                $used = Ont::where('odp_id', $odp->id)->count();
                $odp->update([
                    'used_ports' => $used,
                    'status' => ($used >= $odp->total_ports) ? 'full' : 'active'
                ]);
            }
        }

        // Update customer activation & audit flag
        Customer::where('id', $data['customer_id'])->update([
            'status' => 'active',
            'activation_date' => $data['activation_date'],
            'is_audited' => $data['is_audited'],
        ]);

        // Also create / sync TechnicianSchedule for each installation technician
        if (!empty($technicianIds)) {
            TechnicianSchedule::where('customer_id', $data['customer_id'])
                ->where('type', 'installation')
                ->whereNotIn('technician_id', $technicianIds)
                ->delete();

            $existingInstallScheds = TechnicianSchedule::where('customer_id', $data['customer_id'])->where('type', 'installation')->get();
            foreach ($technicianIds as $idx => $tId) {
                $existingRow = $existingInstallScheds->firstWhere('technician_id', $tId);
                $schedPayload = [
                    'customer_id' => $data['customer_id'],
                    'technician_id' => $tId,
                    'scheduled_date' => $data['activation_date'] ?? date('Y-m-d'),
                    'scheduled_time' => $data['start_time'] ?? '10:00:00',
                    'type' => 'installation',
                    'status' => 'done',
                    'notes' => "ONT: {$data['brand']} {$data['model']} (SN: {$sn})",
                ];
                if ($existingRow) {
                    $existingRow->update($schedPayload);
                } else {
                    TechnicianSchedule::create($schedPayload);
                }
            }
        }

        // Auto-register ONT in CustomerInstalledMaterial & Material Transaction (hanya jika preset memakai Material Gudang)
        if ($this->activeProfile()['materials'] && !empty($sn) && !empty($data['customer_id'])) {
            $brand = trim($data['brand'] ?? 'ONT');
            $model = trim($data['model'] ?? 'Modem');
            $ontMat = self::resolveOrCreateOntMaterial($brand, $model);

            CustomerInstalledMaterial::updateOrCreate(
                [
                    'customer_id' => $data['customer_id'],
                    'serial_number' => $sn,
                ],
                [
                    'material_id' => $ontMat->id,
                    'item_name' => $ontMat->name,
                    'quantity' => 1,
                    'unit' => 'unit',
                    'installed_at' => $data['activation_date'] ?? now(),
                    'installation_source' => 'migration',
                    'status' => 'installed',
                    'notes' => "Modem ONT aktif pelanggan (SN: {$sn}) dari migrasi instalasi",
                ]
            );

            $targetCust = Customer::find($data['customer_id']);
            if ($targetCust) {
                $transNumber = 'OUT-MIG-' . ($targetCust->customer_code ?: 'CUS-' . $targetCust->id);
                $ontPrice = (float)($ontMat->price_per_unit ?: 150000);
                $matTrans = MaterialTransaction::firstOrCreate(
                    ['transaction_number' => $transNumber],
                    [
                        'type' => 'out',
                        'status' => 'approved',
                        'date' => $targetCust->activation_date ? $targetCust->activation_date->format('Y-m-d') : now()->toDateString(),
                        'technician_name' => 'Teknisi Migrasi',
                        'purpose' => "Pemakaian Modem ONT Migrasi Pelanggan {$targetCust->name}",
                        'source_type' => 'instalasi',
                        'source_id' => $targetCust->id,
                        'source_reference' => $targetCust->customer_code,
                        'user_id' => 1,
                        'customer_id' => $targetCust->id,
                        'area_id' => $targetCust->area_id,
                        'notes' => "Material migrasi terpasang:\n- ONT: {$ontMat->name} (SN: {$sn})",
                        'total_cost' => 0,
                    ]
                );

                $ontTrxItem = MaterialTransactionItem::updateOrCreate(
                    [
                        'material_transaction_id' => $matTrans->id,
                        'material_id' => $ontMat->id,
                    ],
                    [
                        'quantity' => 1,
                        'unit' => 'unit',
                        'price_per_unit' => 0,
                        'total_price' => 0,
                        'condition' => 'Terpasang/Digunakan',
                        'is_registered_to_ont' => true,
                    ]
                );

                if (!empty($ont)) {
                    $ont->material_transaction_item_id = $ontTrxItem->id;
                    $ont->save();
                }
            }
        }

        return $ontExisted ? 'updated' : 'inserted';
    }

    protected function importInvoiceItem(array $data, string $dupMode): string
    {
        $invNum = $data['invoice_number'];
        $existing = null;
        if ($invNum) {
            $existing = Invoice::where('invoice_number', $invNum)->first();
        }

        if ($existing) {
            if ($dupMode === 'skip') {
                return 'skipped';
            }
            $existing->update([
                'amount' => $data['amount'],
                'status' => $data['status'],
                'due_date' => $data['due_date'],
                'issued_date' => $data['issued_date'],
                'billing_type' => $data['billing_type'],
                'notes' => $data['notes'],
            ]);
            return 'updated';
        }

        Invoice::create([
            'invoice_number' => $invNum,
            'customer_id' => $data['customer_id'],
            'period_month' => $data['period_month'],
            'period_year' => $data['period_year'],
            'amount' => $data['amount'],
            'due_date' => $data['due_date'],
            'issued_date' => $data['issued_date'],
            'status' => $data['status'],
            'billing_type' => $data['billing_type'],
            'notes' => $data['notes'],
        ]);

        return 'inserted';
    }

    protected function importPaymentItem(array $data, string $dupMode): string
    {
        $ref = $data['reference_number'];
        if ($ref) {
            $existing = Payment::where('reference_number', $ref)->first();
            if ($existing && $dupMode === 'skip') {
                return 'skipped';
            }
        }

        $invoice = Invoice::findOrFail($data['invoice_id']);

        $payment = Payment::create([
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'amount' => $data['amount'],
            'payment_date' => $data['payment_date'],
            'payment_method' => $data['payment_method'],
            'reference_number' => $ref,
            'collected_by' => $data['collected_by'],
            'notes' => $data['notes'],
            'status' => 'verified',
        ]);

        // Auto reconcile invoice status based on total paid
        $totalPaid = $invoice->payments()->sum('amount');
        if ($totalPaid >= $invoice->amount) {
            $invoice->update(['status' => 'paid']);
        } elseif ($totalPaid > 0) {
            $invoice->update(['status' => 'partial']);
        }

        return 'inserted';
    }

    protected function validateEmployeeRow($row, &$errors, &$warnings, &$mapped, $areasCache, $employeesCache, $employeesIakCache, $options, $areasNormalizedCache = [], &$infos = [], array &$seenEmployeeEmails = [])
    {
        $name = trim($row['nama_lengkap'] ?? $row['nama'] ?? $row['name'] ?? '');
        $email = trim(strtolower($row['email'] ?? $row['alamat_email'] ?? ''));
        $iak = trim($row['nomor_iak'] ?? $row['iak_number'] ?? $row['nip'] ?? $row['no_iak'] ?? '');
        $position = trim($row['posisi_jabatan'] ?? $row['posisi'] ?? $row['jabatan'] ?? $row['position'] ?? '');
        $phone = trim($row['nomor_telepon'] ?? $row['phone'] ?? $row['telepon'] ?? $row['no_hp'] ?? $row['nomor_hp'] ?? $row['no_wa'] ?? '');
        $areaName = trim($row['nama_area'] ?? $row['area'] ?? $row['cabang'] ?? $row['wilayah'] ?? '');
        $joinDateStr = trim($row['tgl_bergabung'] ?? $row['tanggal_bergabung'] ?? $row['join_date'] ?? $row['tgl_masuk'] ?? '');
        $empType = trim($row['tipe_karyawan'] ?? $row['employee_type'] ?? $row['tipe_pegawai'] ?? $row['status_karyawan'] ?? 'Tetap');
        $baseSalary = $row['gaji_pokok'] ?? $row['base_salary'] ?? $row['gaji'] ?? 0;
        $payMethod = trim($row['metode_gaji'] ?? $row['payment_method'] ?? $row['metode_pembayaran'] ?? 'Transfer Bank');
        $address = trim($row['alamat'] ?? $row['address'] ?? $row['domisili'] ?? '');
        
        $createUserRaw = strtolower(trim($row['buat_akun_login'] ?? $row['create_user'] ?? 'ya'));
        $createUser = !in_array($createUserRaw, ['tidak', 'no', 'false', '0', 'n', 't']);
        $initialPassword = trim($row['password_login'] ?? $row['password'] ?? $row['initial_password'] ?? '');

        // Bank / E-Wallet fields
        $bankName = trim($row['nama_bank'] ?? $row['bank_name'] ?? $row['bank'] ?? $row['ewallet'] ?? $row['nama_ewallet'] ?? '');
        $bankAccountNum = trim($row['nomor_rekening'] ?? $row['no_rekening'] ?? $row['bank_account_number'] ?? $row['rekening'] ?? $row['no_rek'] ?? $row['nomor_dana'] ?? $row['no_dana'] ?? $row['nomor_gopay'] ?? $row['no_gopay'] ?? $row['account_number'] ?? '');
        $bankAccountHolder = trim($row['nama_pemilik_rekening'] ?? $row['nama_pemilik'] ?? $row['bank_account_holder'] ?? $row['pemilik_rekening'] ?? $row['atas_nama'] ?? $row['an_rekening'] ?? $row['account_holder'] ?? '');

        // Auto-assign bank account holder with employee name if account number is filled but holder name is empty
        if (!empty($bankAccountNum) && empty($bankAccountHolder)) {
            $bankAccountHolder = $name;
        }

        if (!empty($bankAccountNum) && empty($bankName)) {
            $warnings[] = "Nomor rekening/DANA ({$bankAccountNum}) terisi tetapi Nama Bank / E-Wallet kosong.";
        }

        if (empty($name)) {
            $errors[] = 'Nama Lengkap Karyawan wajib diisi.';
        }

        if (empty($email)) {
            $errors[] = 'Email Karyawan wajib diisi (sebagai identitas & akun login).';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Format email '{$email}' tidak valid.";
        } else {
            // Check existing employee by email & in-file duplicate
            if (isset($employeesCache[$email])) {
                if (($options['duplicate_mode'] ?? 'skip') === 'update') {
                    $warnings[] = "Karyawan dengan email '{$email}' sudah ada; data profil akan diperbarui.";
                } else {
                    $warnings[] = "Karyawan dengan email '{$email}' sudah terdaftar; baris ini akan dilewati.";
                }
            } elseif (isset($seenEmployeeEmails[$email])) {
                $warnings[] = "Duplikat dalam berkas: Email karyawan '{$email}' muncul lebih dari sekali di file ini.";
            }
            $seenEmployeeEmails[$email] = true;
        }

        // Check duplicate IAK
        if (!empty($iak) && isset($employeesIakCache[strtolower($iak)])) {
            $existingId = $employeesIakCache[strtolower($iak)];
            $currentEmpId = $employeesCache[$email] ?? null;
            if (!$currentEmpId || $existingId != $currentEmpId) {
                $warnings[] = "Nomor IAK/NIP '{$iak}' telah digunakan oleh karyawan lain.";
            }
        }

        // Area check (flexible matching: 'BC-3' matches 'BC 3')
        $autoCreateArea = self::resolveBoolOption($options, ['auto_create_areas', 'auto_create_area'], true);
        $areaId = null;
        if (!empty($areaName)) {
            $areaId = self::resolveAreaIdFromCache($areaName, $areasCache, $areasNormalizedCache);
            if (!$areaId) {
                if ($autoCreateArea) {
                    $warnings[] = "Area '{$areaName}' belum ada di database; akan otomatis dibuatkan baru.";
                } else {
                    $errors[] = "Area penempatan '{$areaName}' tidak ditemukan di database.";
                }
            }
        }

        // Join Date & Tenure preview
        $joinDate = null;
        if (!empty($joinDateStr) && $joinDateStr !== '-') {
            $parsedDate = self::parseFlexibleDate($joinDateStr);
            if ($parsedDate) {
                $joinDate = $parsedDate;
                $c = \Carbon\Carbon::parse($joinDate);
                $now = \Carbon\Carbon::now()->startOfDay();
                if ($c->isAfter($now)) {
                    $warnings[] = "Tanggal bergabung ({$joinDate}) di masa depan (status: Akan Mulai).";
                }
            } else {
                $errors[] = "Format tanggal bergabung '{$joinDateStr}' tidak valid (gunakan format YYYY-MM-DD atau format tanggal Excel).";
            }
        }

        // Clean salary (supports Indonesian "3.500.000", US "3,500,000", "Rp 3.500.000", etc.)
        $baseSalary = self::parseCurrencyAmount($baseSalary);

        $mapped = [
            'name' => $name,
            'email' => $email,
            'iak_number' => $iak ?: null,
            'position' => $position ?: null,
            'phone' => $phone ?: null,
            'area_id' => $areaId,
            'area_name' => $areaName ?: null,
            'join_date' => $joinDate,
            'employee_type' => $empType ?: 'Tetap',
            'base_salary' => (float) $baseSalary,
            'payment_method' => $payMethod ?: 'Transfer Bank',
            'bank_name' => $bankName ?: null,
            'bank_account_number' => $bankAccountNum ?: null,
            'bank_account_holder' => $bankAccountHolder ?: null,
            'address' => $address ?: null,
            'create_user' => $createUser,
            'initial_password' => $initialPassword ?: 'password123',
        ];
    }

    protected function importEmployeeItem(array $data, string $dupMode, bool $autoCreateArea): string
    {
        $email = strtolower($data['email']);
        $existing = \App\Models\Employee::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($existing && $dupMode === 'skip') {
            return 'skipped';
        }

        // Resolve area_id flexibly
        $areaId = $data['area_id'] ?? null;
        if (!$areaId && !empty($data['area_name'])) {
            $matchedArea = self::findAreaByFlexibleName($data['area_name']);
            if ($matchedArea) {
                $areaId = $matchedArea->id;
            } elseif ($autoCreateArea) {
                $area = Area::firstOrCreate(['name' => trim($data['area_name'])]);
                $areaId = $area->id;
            }
        }

        $payload = [
            'name' => $data['name'],
            'iak_number' => $data['iak_number'] ?: null,
            'position' => $data['position'] ?: null,
            'email' => $data['email'],
            'phone' => $data['phone'] ?: null,
            'area_id' => $areaId,
            'join_date' => $data['join_date'] ?: null,
            'employee_type' => $data['employee_type'] ?: 'Tetap',
            'base_salary' => $data['base_salary'] ?? 0,
            'payment_method' => $data['payment_method'] ?: 'Transfer Bank',
            'bank_name' => $data['bank_name'] ?: null,
            'bank_account_number' => $data['bank_account_number'] ?: null,
            'bank_account_holder' => $data['bank_account_holder'] ?: null,
            'address' => $data['address'] ?: null,
        ];

        $isUpdated = false;
        if ($existing) {
            $existing->update($payload);
            $employee = $existing;
            $isUpdated = true;
        } else {
            $employee = \App\Models\Employee::create($payload);
        }

        // Auto Create or Sync User Account
        if (!empty($data['create_user'])) {
            $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();
            $user = User::forCurrentCompany()->whereRaw('LOWER(email) = ?', [$email])->first();
            $initialPassword = !empty($data['initial_password']) ? $data['initial_password'] : 'password123';
            $mappedRole = !empty($data['position']) ? \App\Http\Controllers\EmployeeController::mapPositionToRole($data['position']) : 'cs';
            $isMitraTarget = !$this->activeProfile()['is_holding'];
            if ($isMitraTarget) {
                $mappedRole = self::mapRoleForMitra($mappedRole);
            }

            if (!$user) {
                $targetEmail = $data['email'];
                if (User::withoutGlobalScopes()->whereRaw('LOWER(email) = ?', [strtolower($targetEmail)])->exists()) {
                    $parts = explode('@', $targetEmail);
                    $targetEmail = $parts[0] . "+c{$activeCompanyId}@" . ($parts[1] ?? 'isp.local');
                }
                $user = User::create([
                    'company_id' => $activeCompanyId,
                    'name' => $data['name'],
                    'email' => $targetEmail,
                    'role' => $mappedRole,
                    'password' => bcrypt($initialPassword),
                    'phone' => $data['phone'] ?: null,
                    'area_id' => $areaId,
                    'bank_name' => $data['bank_name'] ?: null,
                    'bank_account_number' => $data['bank_account_number'] ?: null,
                    'bank_account_holder' => $data['bank_account_holder'] ?: null,
                ]);
            } else {
                $user->update([
                    'name' => $data['name'],
                    'role' => $mappedRole,
                    'phone' => $data['phone'] ?: ($user->phone ?? null),
                    'area_id' => $areaId,
                    'bank_name' => $data['bank_name'] ?: ($user->bank_name ?? null),
                    'bank_account_number' => $data['bank_account_number'] ?: ($user->bank_account_number ?? null),
                    'bank_account_holder' => $data['bank_account_holder'] ?: ($user->bank_account_holder ?? null),
                ]);
            }

            // Sync mapped system role (jangan buat role kosong baru dari teks jabatan mentah)
            if (!empty($mappedRole) && $isMitraTarget) {
                // Mitra: role terisolasi per perusahaan + izin default sesuai preset operasional
                $roleModel = \App\Services\MitraRoleDefaultsService::findOrProvisionRole((int) $activeCompanyId, $mappedRole, true);
                $user->syncRoles([$roleModel]);
            } elseif (!empty($mappedRole)) {
                $spatieRole = \Spatie\Permission\Models\Role::where('name', $mappedRole)->where('guard_name', 'web')->first();
                if ($spatieRole) {
                    $user->syncRoles([$spatieRole->name]);
                }
            }
        }

        return $isUpdated ? 'updated' : 'inserted';
    }

    /**
     * Bersihkan dan standarisasi nama modem ONT untuk katalog produk & material
     */
    public static function cleanOntName(?string $brand, ?string $model): string
    {
        $brand = trim((string)$brand);
        $model = trim((string)$model);

        // Filter placeholder umum
        if (in_array(strtoupper($brand), ['XXX', '-', '?', 'NONE', 'UNKNOWN', 'ONT', 'MODEM', 'LAINNYA'])) $brand = '';
        if (in_array(strtoupper($model), ['XXX', '-', '?', 'NONE', 'UNKNOWN', 'LAINNYA', 'ONT', 'MODEM'])) $model = '';

        // Normalisasi merk umum
        if (stripos($brand, 'huawey') !== false || stripos($brand, 'huawei') !== false) {
            $brand = preg_replace('/huawey/i', 'Huawei', $brand);
        }
        if (preg_match('/^zimmlink/i', $brand)) {
            $brand = preg_replace('/^zimmlink/i', 'Zimm Link', $brand);
        }
        if (preg_match('/^zvolin/i', $brand)) {
            $brand = preg_replace('/^zvolin/i', 'Zvolin', $brand);
        }
        if (strtoupper($brand) === 'ZTE') {
            $brand = 'ZTE';
        }

        // Hapus merk jika berulang di awal model (misal merk "Zvolin", model "Zvolin / F613" atau "Zvolin F613")
        if (!empty($brand) && !empty($model)) {
            $cleanModel = preg_replace('/^' . preg_quote($brand, '/') . '[\s\/\-]*/i', '', $model);
            if (!empty($cleanModel)) {
                $model = $cleanModel;
            }
        }

        // Hapus model jika berulang di akhir merk
        if (!empty($brand) && !empty($model)) {
            $cleanBrand = preg_replace('/[\s\/\-]*' . preg_quote($model, '/') . '$/i', '', $brand);
            if (!empty($cleanBrand)) {
                $brand = $cleanBrand;
            }
        }

        // Standarisasi akronim teknologi ONT (XPON, EPON, GPON)
        $model = preg_replace('/\bxpon\b/i', 'XPON', $model);
        $model = preg_replace('/\bepon\b/i', 'EPON', $model);
        $model = preg_replace('/\bgpon\b/i', 'GPON', $model);
        $brand = preg_replace('/\bxpon\b/i', 'XPON', $brand);
        $brand = preg_replace('/\bepon\b/i', 'EPON', $brand);
        $brand = preg_replace('/\bgpon\b/i', 'GPON', $brand);

        $parts = [];
        if (!empty($brand)) $parts[] = $brand;
        if (!empty($model) && (empty($brand) || strcasecmp($brand, $model) !== 0)) $parts[] = $model;

        $combined = implode(' ', $parts);
        $combined = preg_replace('/\s+/', ' ', trim($combined));
        if (empty($combined)) return 'ONT XPON / EPON';
        if (!preg_match('/^ONT\b/i', $combined)) $combined = 'ONT ' . $combined;
        return preg_replace('/\s+/', ' ', trim($combined));
    }

    /**
     * Cari atau otomatis buatkan data Material ONT di tabel materials (Menu Material & Logistik)
     */
    public static function resolveOrCreateOntMaterial(?string $brand, ?string $model): Material
    {
        $ontDeviceName = self::cleanOntName($brand, $model);

        return Material::firstOrCreate(
            ['name' => $ontDeviceName],
            [
                'category' => 'ONT',
                'unit' => 'unit',
                'stock' => 0,
                'initial_stock' => 0,
                'price_per_unit' => 150000,
                'selling_price' => 200000,
                'requires_sn' => true,
                'requires_mac' => true,
                'is_active' => true,
                'is_migration' => true,
                'description' => "Perangkat Modem ONT {$ontDeviceName} dari hasil migrasi sistem",
            ]
        );
    }

    /**
     * Auto-sync Material Stocks & Initial Transactions from Migration Data
     * Menggabungkan sinkronisasi kabel dropcore dan perangkat Modem ONT hasil migrasi.
     */
    public static function syncMigrationMaterialStocks(): array
    {
        $cableResult = self::syncMigrationCableStocks();
        $ontResult = self::syncMigrationOntStocks();

        return [
            'status' => 'success',
            'cable' => $cableResult,
            'ont' => $ontResult,
            // Field kompatibilitas dengan command/UI lama
            'material_id' => $cableResult['material_id'] ?? null,
            'material_name' => $cableResult['material_name'] ?? null,
            'total_meter' => $cableResult['total_meter'] ?? 0,
            'total_rolls' => $cableResult['total_rolls'] ?? 0,
            'areas' => $cableResult['areas'] ?? [],
        ];
    }

    /**
     * Auto-sync stok kabel dropcore per area dan global
     */
    public static function syncMigrationCableStocks(): array
    {
        $freeconMaterial = Material::where('category', 'like', '%frecon%')
            ->orWhere('category', 'like', '%kabel%')
            ->orWhere('name', 'like', '%dropcore%')
            ->first();

        if (!$freeconMaterial) {
            return ['status' => 'no_material', 'message' => 'Material kabel dropcore belum ada'];
        }

        $migrationItems = MaterialTransactionItem::where('material_id', $freeconMaterial->id)
            ->whereHas('transaction', function($q) {
                $q->where('transaction_number', 'like', 'OUT-MIG-%');
            })
            ->with('transaction')
            ->get();

        if ($migrationItems->isEmpty()) {
            return ['status' => 'no_data', 'message' => 'Tidak ada data migrasi kabel ditemukan'];
        }

        $groupedByArea = $migrationItems->groupBy(function($item) {
            return $item->transaction ? $item->transaction->area_id : 0;
        });

        $totalMeterAll = 0;
        $totalRollAll = 0;
        $areaResults = [];

        foreach ($groupedByArea as $areaId => $items) {
            if (!$areaId) continue;

            $totalMeter = (float) $items->sum('quantity');
            $meterPerRoll = (float) ($freeconMaterial->meter_per_roll ?: 1000);
            $totalRoll = round($totalMeter / $meterPerRoll, 2);
            $area = Area::find($areaId);
            $areaName = $area ? $area->name : "Area #{$areaId}";

            $inTransNumber = "IN-MIG-INIT-AREA-{$areaId}";
            $inTrans = MaterialTransaction::updateOrCreate(
                ['transaction_number' => $inTransNumber],
                [
                    'type' => 'in',
                    'status' => 'approved',
                    'date' => '2024-01-01',
                    'technician_name' => 'Sistem Migrasi',
                    'purpose' => "Penerimaan Stok Awal Material dari Hasil Migrasi Pelanggan ({$areaName})",
                    'source_type' => 'migrasi',
                    'area_id' => $areaId,
                    'notes' => "Stok material kabel dropcore hasil migrasi {$items->count()} pelanggan: {$totalMeter} meter (~{$totalRoll} Roll)",
                    'total_cost' => 0,
                    'user_id' => 1,
                ]
            );

            MaterialTransactionItem::updateOrCreate(
                [
                    'material_transaction_id' => $inTrans->id,
                    'material_id' => $freeconMaterial->id,
                ],
                [
                    'quantity' => $totalMeter,
                    'unit' => 'meter',
                    'price_per_unit' => 0,
                    'total_price' => 0,
                    'stock_before' => 0,
                    'stock_after' => $totalMeter,
                    'condition' => 'Layak Pakai',
                ]
            );

            $matStock = MaterialStock::firstOrCreate(
                ['material_id' => $freeconMaterial->id, 'area_id' => $areaId],
                ['stock' => 0, 'initial_stock' => 0, 'total_rolls' => 0, 'total_packs' => 0, 'total_pieces' => 0]
            );

            // Hanya tingkatkan initial_stock jika lebih besar; JANGAN PERNAH menimpa sisa stok operasional gudang (stock/total_rolls) jadi 0!
            if ((float)$matStock->initial_stock < $totalMeter) {
                $matStock->initial_stock = $totalMeter;
                $matStock->save();
            }

            $totalMeterAll += $totalMeter;
            $totalRollAll += $totalRoll;

            $areaResults[] = [
                'area_id' => $areaId,
                'area_name' => $areaName,
                'customers_count' => $items->count(),
                'total_meter' => $totalMeter,
                'total_rolls' => $totalRoll,
                'remaining_stock' => (float) $matStock->stock,
            ];
        }

        // Pertahankan stok operasional aktif gudang global
        if ((float)$freeconMaterial->initial_stock < $totalMeterAll) {
            $freeconMaterial->initial_stock = $totalMeterAll;
            $freeconMaterial->save();
        }

        return [
            'status' => 'success',
            'material_id' => $freeconMaterial->id,
            'material_name' => $freeconMaterial->name,
            'total_meter' => $totalMeterAll,
            'total_rolls' => $totalRollAll,
            'remaining_stock' => (float) $freeconMaterial->stock,
            'areas' => $areaResults,
        ];
    }

    /**
     * Auto-sync stok modem ONT hasil migrasi ke Material, Gudang (MaterialStock), dan Transaksi
     */
    public static function syncMigrationOntStocks(): array
    {
        // Hanya proses ONT milik pelanggan hasil migrasi (jangan timpa instalasi lapangan operasional!)
        $allOnts = Ont::with('customer')
            ->whereHas('customer', function ($q) {
                $q->where('is_migrated', true);
            })
            ->get();
        if ($allOnts->isEmpty()) {
            return ['status' => 'no_data', 'message' => 'Tidak ada data perangkat ONT migrasi ditemukan'];
        }

        $totalOntUnitsAll = 0;
        $ontMaterialResults = [];
        $ontAreaResults = [];
        $touchedMaterialIds = [];
        $ontMaterialMap = [];

        // 1. Sinkronisasi setiap ONT ke Material, CustomerInstalledMaterial, dan MaterialTransaction (OUT)
        foreach ($allOnts as $ont) {
            $ontMat = self::resolveOrCreateOntMaterial($ont->brand, $ont->model);
            $ontMaterialMap[$ont->id] = $ontMat;
            $touchedMaterialIds[$ontMat->id] = true;
            $areaId = $ont->area_id ?: ($ont->customer?->area_id ?: 1);

            // A. Update CustomerInstalledMaterial
            if (!empty($ont->serial_number)) {
                $instDate = $ont->customer?->activation_date ?: ($ont->customer?->registration_date ?: ($ont->created_at ?: now()));
                CustomerInstalledMaterial::updateOrCreate(
                    [
                        'customer_id' => $ont->customer_id,
                        'serial_number' => $ont->serial_number,
                    ],
                    [
                        'material_id' => $ontMat->id,
                        'item_name' => $ontMat->name,
                        'quantity' => 1,
                        'unit' => 'unit',
                        'installed_at' => $instDate,
                        'installation_source' => 'migration',
                        'status' => 'installed',
                        'notes' => "Modem ONT aktif pelanggan (SN: {$ont->serial_number}) dari migrasi sistem",
                    ]
                );
            }

            // B. Hubungkan ke MaterialTransaction & MaterialTransactionItem (OUT-MIG-...)
            if ($ont->customer) {
                $targetCust = $ont->customer;
                $transNumber = 'OUT-MIG-' . ($targetCust->customer_code ?: 'CUS-' . $targetCust->id);
                $ontPrice = (float)($ontMat->price_per_unit ?: 150000);

                $matTrans = MaterialTransaction::firstOrCreate(
                    ['transaction_number' => $transNumber],
                    [
                        'type' => 'out',
                        'status' => 'approved',
                        'date' => $targetCust->activation_date ? $targetCust->activation_date->format('Y-m-d') : now()->toDateString(),
                        'technician_name' => 'Teknisi Migrasi',
                        'purpose' => "Pemakaian Material Tarikan Kabel & Modem ONT Migrasi Pelanggan {$targetCust->name}",
                        'source_type' => 'instalasi',
                        'source_id' => $targetCust->id,
                        'source_reference' => $targetCust->customer_code,
                        'user_id' => 1,
                        'customer_id' => $targetCust->id,
                        'area_id' => $areaId,
                        'notes' => "Material migrasi terpasang:\n- ONT: {$ontMat->name} (SN: {$ont->serial_number})",
                        'total_cost' => 0,
                    ]
                );

                $ontTrxItem = MaterialTransactionItem::updateOrCreate(
                    [
                        'material_transaction_id' => $matTrans->id,
                        'material_id' => $ontMat->id,
                    ],
                    [
                        'quantity' => 1,
                        'unit' => 'unit',
                        'price_per_unit' => 0,
                        'total_price' => 0,
                        'condition' => 'Terpasang/Digunakan',
                        'is_registered_to_ont' => true,
                    ]
                );

                if ($ont->material_transaction_item_id !== $ontTrxItem->id) {
                    $ont->material_transaction_item_id = $ontTrxItem->id;
                    $ont->save();
                }
            }
        }

        // 2. Kelompokkan ONT per area untuk penerimaan stok awal gudang (IN-MIG-ONT-AREA-{$areaId})
        $groupedByArea = $allOnts->groupBy(function($ont) {
            return $ont->area_id ?: ($ont->customer?->area_id ?: 1);
        });

        foreach ($groupedByArea as $areaId => $areaOnts) {
            if (!$areaId) continue;

            $area = Area::find($areaId);
            $areaName = $area ? $area->name : "Area #{$areaId}";
            $inOntTransNumber = "IN-MIG-ONT-AREA-{$areaId}";

            $inOntTrans = MaterialTransaction::updateOrCreate(
                ['transaction_number' => $inOntTransNumber],
                [
                    'type' => 'in',
                    'status' => 'approved',
                    'date' => '2024-01-01',
                    'technician_name' => 'Sistem Migrasi',
                    'purpose' => "Penerimaan Stok Awal Modem ONT dari Hasil Migrasi ({$areaName})",
                    'source_type' => 'migrasi',
                    'area_id' => $areaId,
                    'notes' => "Stok awal perangkat modem ONT hasil migrasi area {$areaName}: {$areaOnts->count()} unit",
                    'total_cost' => 0,
                    'user_id' => 1,
                ]
            );

            $groupedByMat = $areaOnts->groupBy(function($ont) use ($ontMaterialMap) {
                return $ontMaterialMap[$ont->id]->id;
            });

            $areaTotalCost = 0;
            $areaTotalUnits = 0;

            foreach ($groupedByMat as $matId => $matOnts) {
                $mat = $ontMaterialMap[$matOnts->first()->id];
                $count = $matOnts->count();
                $price = (float)($mat->price_per_unit ?: 150000);
                $totalPrice = $price * $count;
                $areaTotalCost += $totalPrice;
                $areaTotalUnits += $count;

                MaterialTransactionItem::updateOrCreate(
                    [
                        'material_transaction_id' => $inOntTrans->id,
                        'material_id' => $mat->id,
                    ],
                    [
                        'quantity' => $count,
                        'unit' => 'unit',
                        'price_per_unit' => 0,
                        'total_price' => 0,
                        'stock_before' => 0,
                        'stock_after' => $count,
                        'condition' => 'Layak Pakai',
                        'is_registered_to_ont' => true,
                    ]
                );

                $matStock = MaterialStock::firstOrCreate(
                    ['material_id' => $mat->id, 'area_id' => $areaId],
                    ['stock' => 0, 'initial_stock' => 0, 'total_rolls' => 0, 'total_packs' => 0, 'total_pieces' => 0]
                );
                // Hanya sesuaikan initial_stock jika perlu; JANGAN PERNAH menimpa stok operasional gudang jadi 0!
                if ((float)$matStock->initial_stock < $count) {
                    $matStock->initial_stock = $count;
                    $matStock->save();
                }
            }

            $inOntTrans->total_cost = 0;
            $inOntTrans->save();

            $ontAreaResults[] = [
                'area_id' => $areaId,
                'area_name' => $areaName,
                'total_units' => $areaTotalUnits,
                'distinct_models' => $groupedByMat->count(),
                'remaining_stock' => 0,
            ];

            $totalOntUnitsAll += $areaTotalUnits;
        }

        // 3. Update initial_stock global untuk material ONT yang terlibat tanpa meng-nol-kan stok gudang operasional
        $ontMaterials = Material::whereIn('id', array_keys($touchedMaterialIds))->get();
        foreach ($ontMaterials as $ontMat) {
            $sumInitial = MaterialStock::where('material_id', $ontMat->id)->sum('initial_stock');
            if ((float)$ontMat->initial_stock < $sumInitial) {
                $ontMat->initial_stock = $sumInitial;
                $ontMat->save();
            }

            $ontMaterialResults[] = [
                'id' => $ontMat->id,
                'name' => $ontMat->name,
                'initial_stock' => (float) $ontMat->initial_stock,
                'stock' => (float) $ontMat->stock,
                'category' => $ontMat->category,
            ];
        }

        return [
            'status' => 'success',
            'total_onts' => $totalOntUnitsAll,
            'remaining_stock' => 0,
            'distinct_models' => count($ontMaterialResults),
            'materials' => $ontMaterialResults,
            'areas' => $ontAreaResults,
        ];
    }

    protected function validateResellerRow(array $row, array &$errors, array &$warnings, array &$mapped, array $areasCache, array $areasNormalizedCache, array &$infos): void
    {
        $outletName = trim((string) ($row['nama_outlet'] ?? $row['outlet_name'] ?? ''));
        $ownerName = trim((string) ($row['nama_pemilik'] ?? $row['owner_name'] ?? $outletName));
        $phone = trim((string) ($row['nomor_wa'] ?? $row['phone'] ?? ''));
        $email = trim((string) ($row['email'] ?? ''));
        $areaRaw = trim((string) ($row['nama_area'] ?? $row['area'] ?? ''));
        $tierRaw = strtolower(trim((string) ($row['tier'] ?? 'regular')));
        $tier = in_array($tierRaw, ['master', 'master_biller'], true) ? 'master' : 'regular';
        $balance = self::parseCurrencyAmount($row['saldo_awal'] ?? $row['balance'] ?? 0);
        $statusRaw = strtolower(trim((string) ($row['status'] ?? 'active')));
        $status = in_array($statusRaw, ['active', 'inactive', 'pending', 'suspended'], true) ? $statusRaw : 'active';

        if ($outletName === '') {
            $errors[] = 'Kolom nama_outlet wajib diisi.';
        }
        if ($phone === '') {
            $errors[] = 'Kolom nomor_wa wajib diisi.';
        }

        $parseBoolStr = static fn ($val, bool $def = true) => ($val === null || $val === '')
            ? $def
            : in_array(strtolower(trim((string) $val)), ['1', 'ya', 'yes', 'true', 'aktif'], true);

        $mapped = [
            'outlet_name' => $outletName,
            'owner_name' => $ownerName ?: $outletName,
            'phone' => User::sanitizePhone($phone),
            'email' => $email !== '' ? strtolower($email) : null,
            'area_name' => $areaRaw,
            'tier' => $tier,
            'balance' => max(0.0, $balance),
            'status' => $status,
            'is_active' => $status === 'active',
            'can_sell_vouchers' => $parseBoolStr($row['bisa_voucher'] ?? $row['can_sell_vouchers'] ?? null, true),
            'can_pay_bills' => $parseBoolStr($row['bisa_bayar_tagihan'] ?? $row['can_pay_bills'] ?? null, true),
            'referral_code' => trim((string) ($row['kode_referral'] ?? $row['referral_code'] ?? '')),
            'password' => trim((string) ($row['password_login'] ?? $row['password'] ?? '')) ?: '123456',
        ];

        $existing = $mapped['phone']
            ? \App\Models\Reseller::whereHas('user', fn ($q) => $q->where('phone', $mapped['phone']))
                ->orWhereHas('customer', fn ($q) => $q->where('phone', $mapped['phone']))
                ->first()
            : null;
        if ($existing) {
            $warnings[] = "Reseller dengan No. WA '{$mapped['phone']}' sudah ada (Mode duplikat menentukan update/skip).";
        }
        if ($mapped['balance'] > 0) {
            $infos[] = 'Saldo awal Rp ' . number_format($mapped['balance'], 0, ',', '.');
        }
    }

    protected function importResellerItem(array $data, string $dupMode, bool $autoCreateArea): string
    {
        $companyId = \App\Models\Role::resolveActiveCompanyId();
        $areaId = null;
        if (!empty($data['area_name'])) {
            $area = self::findAreaByFlexibleName($data['area_name']);
            if (!$area && $autoCreateArea) {
                $area = Area::firstOrCreate(['name' => $data['area_name']], ['company_id' => $companyId]);
            }
            $areaId = $area?->id;
        }

        $existing = \App\Models\Reseller::where('outlet_name', $data['outlet_name'])
            ->when(!empty($data['phone']), fn ($q) => $q->orWhereHas('user', fn ($uq) => $uq->where('phone', $data['phone'])))
            ->first();

        if ($existing && $dupMode === 'skip') {
            return 'skipped';
        }

        if ($existing) {
            $existing->update([
                'outlet_name' => $data['outlet_name'],
                'tier' => $data['tier'],
                'status' => $data['status'],
                'is_active' => $data['is_active'],
                'can_sell_vouchers' => $data['can_sell_vouchers'],
                'can_pay_bills' => $data['can_pay_bills'],
            ]);
            return 'updated';
        }

        $email = $data['email'] ?: ('reseller.' . preg_replace('/\D/', '', $data['phone']) . "@c{$companyId}.local");
        if (User::withoutGlobalScopes()->whereRaw('LOWER(email) = ?', [strtolower($email)])->exists()) {
            $email = 'reseller.' . Str::random(5) . preg_replace('/\D/', '', $data['phone']) . "@c{$companyId}.local";
        }

        $user = User::create([
            'company_id' => $companyId,
            'name' => $data['owner_name'],
            'email' => $email,
            'phone' => $data['phone'],
            'password' => bcrypt($data['password'] ?: '123456'),
            'role' => 'reseller',
            'area_id' => $areaId,
            'is_active' => $data['is_active'],
        ]);

        $reseller = \App\Models\Reseller::create([
            'company_id' => $companyId,
            'user_id' => $user->id,
            'outlet_name' => $data['outlet_name'],
            'balance' => $data['balance'],
            'is_active' => $data['is_active'],
            'status' => $data['status'],
            'tier' => $data['tier'],
            'can_sell_vouchers' => $data['can_sell_vouchers'],
            'can_pay_bills' => $data['can_pay_bills'],
            'referral_code' => $data['referral_code'] ?: ($data['tier'] === 'master' ? \App\Models\Reseller::generateReferralCode() : null),
        ]);

        if ((float) $data['balance'] > 0) {
            \App\Models\ResellerTransaction::create([
                'company_id' => $companyId,
                'reseller_id' => $reseller->id,
                'type' => 'credit',
                'amount' => $data['balance'],
                'description' => 'Saldo Awal Hasil Migrasi Data',
                'reference_id' => 'MIG-RSL-' . $reseller->id . '-' . date('His'),
            ]);
        }

        return 'inserted';
    }

    protected function validateVoucherRow(array $row, array &$errors, array &$warnings, array &$mapped, array &$infos): void
    {
        $code = trim((string) ($row['kode_voucher'] ?? $row['username'] ?? $row['code'] ?? ''));
        $password = trim((string) ($row['password'] ?? '')) ?: $code;
        $profileName = trim((string) ($row['nama_profil'] ?? $row['profile_name'] ?? ''));
        $price = self::parseCurrencyAmount($row['harga_jual'] ?? $row['sell_price'] ?? 0);
        $statusRaw = strtolower(trim((string) ($row['status'] ?? 'unused')));
        if ($statusRaw === 'available') {
            $statusRaw = 'unused';
        } elseif ($statusRaw === 'active') {
            $statusRaw = 'used';
        }
        $status = in_array($statusRaw, ['unused', 'used', 'expired'], true) ? $statusRaw : 'unused';

        if ($code === '') {
            $errors[] = 'Kolom kode_voucher wajib diisi.';
        }
        if ($profileName === '') {
            $errors[] = 'Kolom nama_profil wajib diisi.';
        }

        $mapped = [
            'code' => $code,
            'username' => $code,
            'password' => $password,
            'profile_name' => $profileName,
            'sell_price' => max(0.0, $price),
            'status' => $status,
            'duration' => trim((string) ($row['durasi'] ?? $row['duration'] ?? '1 Hari')) ?: '1 Hari',
            'limit_rate' => trim((string) ($row['limit_kecepatan'] ?? $row['limit_rate'] ?? '5M/5M')) ?: '5M/5M',
            'reseller_name' => trim((string) ($row['nama_reseller'] ?? $row['reseller_name'] ?? '')),
            'buyer_name' => trim((string) ($row['pembeli'] ?? $row['buyer_name'] ?? '')),
            'buyer_phone' => trim((string) ($row['no_hp_pembeli'] ?? $row['buyer_phone'] ?? '')),
        ];

        if ($code !== '' && \App\Models\Voucher::where('username', $code)->orWhere('code', $code)->exists()) {
            $warnings[] = "Voucher '{$code}' sudah terdaftar di perusahaan tujuan.";
        }
    }

    protected function importVoucherItem(array $data, string $dupMode, bool $bypassRadius): string
    {
        $companyId = \App\Models\Role::resolveActiveCompanyId();
        $profile = \App\Models\VoucherProfile::where('name', $data['profile_name'])->first();
        if (!$profile) {
            $profile = \App\Models\VoucherProfile::create([
                'name' => $data['profile_name'],
                'price' => $data['sell_price'] > 0 ? $data['sell_price'] : 5000,
                'duration' => $data['duration'],
                'limit_rate' => $data['limit_rate'],
                'shared_users' => 1,
                'is_public_hotspot' => true,
            ]);
        }

        $resellerId = null;
        if (!empty($data['reseller_name']) && $this->activeProfile()['resellers']) {
            $reseller = \App\Models\Reseller::where('outlet_name', $data['reseller_name'])->first();
            $resellerId = $reseller?->id;
        }

        $existing = \App\Models\Voucher::where('username', $data['username'])
            ->orWhere('code', $data['code'])
            ->first();
        if ($existing && $dupMode === 'skip') {
            return 'skipped';
        }

        $payload = [
            'company_id' => $companyId,
            'voucher_profile_id' => $profile->id,
            'reseller_id' => $resellerId,
            'code' => $data['code'],
            'username' => $data['username'],
            'password' => $data['password'],
            'sell_price' => $data['sell_price'] > 0 ? $data['sell_price'] : (float) $profile->price,
            'status' => $data['status'],
            'is_active' => $data['status'] !== 'expired',
            'buyer_name' => $data['buyer_name'] ?: null,
            'buyer_phone' => $data['buyer_phone'] ?: null,
            'used_at' => $data['status'] === 'used' ? now() : null,
        ];

        if ($existing) {
            $existing->update($payload);
            $voucher = $existing;
            $action = 'updated';
        } else {
            $voucher = \App\Models\Voucher::create($payload);
            $action = 'inserted';
        }

        if (!$bypassRadius) {
            try {
                app(\App\Services\RadiusService::class)->syncVouchers([$voucher]);
            } catch (\Throwable $e) {
                Log::warning('[DataMigration] Voucher RADIUS sync skipped: ' . $e->getMessage());
            }
        }

        return $action;
    }
}

