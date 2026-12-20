<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;

class CustomerIsolationController extends Controller
{
    /**
     * Pencarian publik ketat berdasarkan ID Pelanggan persis atau Nomor WhatsApp lengkap (min. 8 digit)
     * untuk mencegah enumerasi data pelanggan menggunakan potongan 3 karakter seperti "CUS" atau "081".
     */
    public static function findCustomerByPublicQuery(string $rawQuery): ?Customer
    {
        $q = trim($rawQuery);
        if (mb_strlen($q) < 4) {
            return null;
        }

        $baseQuery = static function () {
            return Customer::withoutGlobalScopes()
                ->with(['package' => fn ($p) => $p->withoutGlobalScopes(), 'areaModel' => fn ($a) => $a->withoutGlobalScopes()])
                ->notPureReseller()
                ->whereNotIn(\Illuminate\Support\Facades\DB::raw("LOWER(TRIM(COALESCE(status, '')))"), ['terminated', 'canceled', 'cancelled'])
                ->orderByRaw("CASE WHEN LOWER(TRIM(COALESCE(status, ''))) IN ('active', 'suspended') THEN 0 ELSE 1 END");
        };

        // 1. Cocokkan persis ID Pelanggan (case-insensitive)
        $byCode = $baseQuery()
            ->whereRaw('LOWER(TRIM(customer_code)) = ?', [mb_strtolower($q)])
            ->first();
        if ($byCode) {
            return $byCode;
        }

        // 2. Cocokkan Nomor WhatsApp/HP lengkap (minimal 8 digit setelah normalisasi)
        $digits = preg_replace('/[^0-9]/', '', $q);
        if (strlen($digits) < 8) {
            return null;
        }

        $variants = [$digits];
        if (str_starts_with($digits, '0')) {
            $local = substr($digits, 1);
            $variants[] = '62' . $local;
            $variants[] = '+62' . $local;
            $variants[] = $local;
        } elseif (str_starts_with($digits, '62')) {
            $local = substr($digits, 2);
            $variants[] = '0' . $local;
            $variants[] = '+' . $digits;
            $variants[] = $local;
        } elseif (str_starts_with($digits, '8')) {
            $variants[] = '0' . $digits;
            $variants[] = '62' . $digits;
            $variants[] = '+62' . $digits;
        }
        $variants = array_values(array_unique(array_filter($variants)));

        $exactPhone = $baseQuery()
            ->whereIn('phone', $variants)
            ->first();
        if ($exactPhone) {
            return $exactPhone;
        }

        // Fallback jika nomor di database disimpan dengan spasi / tanda hubung / simbol '+'
        $canonicalDigits = str_starts_with($digits, '62')
            ? '0' . substr($digits, 2)
            : (str_starts_with($digits, '8') ? '0' . $digits : $digits);
        $canonical62 = str_starts_with($canonicalDigits, '0')
            ? '62' . substr($canonicalDigits, 1)
            : $canonicalDigits;

        return $baseQuery()
            ->whereRaw(
                "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(phone, ''), ' ', ''), '-', ''), '+', ''), '(', ''), ')', '') IN (?, ?)",
                [$canonicalDigits, $canonical62]
            )
            ->first();
    }

    /**
     * Ambil daftar rekening bank resmi yang valid dari pengaturan (tanpa rekening dummy palsu).
     */
    public static function resolveOfficialBanks(?\App\Models\Company $company = null): array
    {
        $savedBanks = null;
        if ($company && !$company->is_holding) {
            $bankMode = $company->getBankMode();
            if ($bankMode === 'disabled') {
                return [];
            }
            if ($bankMode === 'custom') {
                $rawCompanyBanks = $company->getOwnSetting('payment_banks', '[]');
                $decoded = json_decode((string) ($rawCompanyBanks ?: '[]'), true);
                $savedBanks = is_array($decoded) ? $decoded : [];
            } else {
                // inherit_holding: gunakan rekening Holding (atau rekening mitra jika terisi)
                $rawCompanyBanks = $company->getOwnSetting('payment_banks', '[]');
                $decoded = json_decode((string) ($rawCompanyBanks ?: '[]'), true);
                if (is_array($decoded) && !empty($decoded)) {
                    $savedBanks = $decoded;
                }
            }
        } elseif ($company) {
            $rawCompanyBanks = $company->getOwnSetting('payment_banks', '[]');
            $decoded = json_decode((string) ($rawCompanyBanks ?: '[]'), true);
            if (is_array($decoded) && !empty($decoded)) {
                $savedBanks = $decoded;
            }
        }

        if ($savedBanks === null) {
            $decodedGlobal = json_decode((string) Setting::get('payment_banks', '[]'), true);
            if (is_array($decodedGlobal) && !empty($decodedGlobal)) {
                $savedBanks = $decodedGlobal;
            }
        }

        if (empty($savedBanks) || !is_array($savedBanks)) {
            return [];
        }

        return collect($savedBanks)
            ->filter(fn ($b) => is_array($b) && !empty(trim((string) ($b['account_number'] ?? ''))))
            ->map(fn ($b) => [
                'bank_name' => trim((string) ($b['bank_name'] ?? 'Transfer Bank')),
                'account_number' => trim((string) ($b['account_number'] ?? '')),
                'account_name' => trim((string) ($b['account_name'] ?? '')),
            ])
            ->values()
            ->all();
    }

    /**
     * Format kecepatan paket tanpa menggandakan satuan "Mbps Mbps".
     */
    protected static function formatPackageSpeed(?string $rawSpeed): string
    {
        $speed = trim((string) $rawSpeed);
        if ($speed === '') {
            return 'Unlimited';
        }
        if (preg_match('/\b(mbps|kbps|gbps)\b/i', $speed)) {
            return $speed;
        }
        return $speed . ' Mbps';
    }

    /**
     * Helper untuk mengambil data tunggakan invoice pelanggan.
     */
    public static function getCustomerIsolationData(Customer $customer, ?int $userId = null): array
    {
        $customer->load([
            'package' => fn ($p) => $p->withoutGlobalScopes(),
            'areaModel' => fn ($a) => $a->withoutGlobalScopes(),
            'company',
        ]);

        $unpaidInvoices = Invoice::withoutGlobalScopes()
            ->with(['payments' => fn ($q) => $q->withoutGlobalScopes()])
            ->where('customer_id', $customer->id)
            ->where(fn ($q) => $q->where('is_reseller_balance', false)->orWhereNull('is_reseller_balance'))
            ->where(fn ($q) => $q->whereNull('invoice_number')->orWhere('invoice_number', 'not like', 'INV-MIG-%'))
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->orderBy('due_date', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->map(function ($inv) {
                $verifiedPaid = (float) $inv->payments->where('status', 'verified')->sum('amount');
                $pendingAmount = (float) $inv->payments->where('status', 'pending')->sum('amount');
                $remaining = max(0, (float) ($inv->amount - $verifiedPaid));
                return [
                    'id' => $inv->id,
                    'invoice_number' => $inv->invoice_number,
                    'period_label' => $inv->period_label ?: 'Tagihan Internet Bulanan',
                    'due_date' => $inv->due_date ? Carbon::parse($inv->due_date)->translatedFormat('d M Y') : '-',
                    'amount' => (float) $inv->amount,
                    'paid_amount' => $verifiedPaid,
                    'pending_amount' => $pendingAmount,
                    'remaining' => $remaining,
                    'status' => $inv->status,
                    'pay_url' => URL::temporarySignedRoute('payment-gateway.public-pay', now()->addMinutes(60), ['invoice' => $inv->id]),
                ];
            })
            ->filter(fn ($i) => $i['remaining'] > 0)
            ->values();

        $custCompany = $customer->company ?: ($customer->company_id ? \App\Models\Company::find($customer->company_id) : null);
        $companyName = $custCompany ? ($custCompany->brand_name ?: $custCompany->name) : Setting::get('company_name', config('app.name', 'VIRUZS'));
        $companyPhone = $custCompany ? ($custCompany->phone ?: Setting::get('company_phone', '')) : Setting::get('company_phone', '');
        $companyAddress = $custCompany ? ($custCompany->address ?: Setting::get('company_address', '')) : Setting::get('company_address', '');

        $banks = self::resolveOfficialBanks($custCompany);

        $isIsolated = $customer->isCurrentlyIsolated();
        $effectivePrice = ((float) ($customer->base_amount ?? 0)) > 0
            ? (float) $customer->base_amount
            : (float) ($customer->package?->price ?? 0);

        return [
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'customer_code' => $customer->customer_code,
                'package_name' => $customer->package?->name ?? 'Internet Rumah',
                'package_speed' => self::formatPackageSpeed($customer->package?->speed),
                'package_price' => $effectivePrice,
                'area' => $customer->areaModel?->name ?? $customer->area ?? 'Area Utama',
                // Data kontak pribadi (alamat/HP/email) sengaja TIDAK dikirim: payload ini dipakai juga
                // oleh endpoint publik tanpa login (cek tagihan & halaman /isolir).
                'status' => $customer->status,
                'is_isolated' => $isIsolated,
                'isolated_at' => $customer->billing_isolated_at ? Carbon::parse($customer->billing_isolated_at)->translatedFormat('d M Y H:i') : null,
            ],
            'invoices' => $unpaidInvoices,
            'total_unpaid' => (float) $unpaidInvoices->sum('remaining'),
            'banks' => $banks,
            'company_name' => $companyName,
            'company_phone' => $companyPhone,
            'company_address' => $companyAddress,
            'user_id' => $userId,
        ];
    }

    /**
     * Halaman Publik / Landing Page Template Isolir
     */
    public function index(Request $request)
    {
        $rawQuery = $request->input('q') ?? $request->input('id') ?? $request->input('phone') ?? '';
        $q = is_scalar($rawQuery) ? trim((string) $rawQuery) : '';
        $customer = null;

        if ($q !== '') {
            $customer = self::findCustomerByPublicQuery($q);
        } elseif (Auth::check()) {
            $user = Auth::user();
            $customer = Customer::withoutGlobalScopes()
                ->with(['package' => fn ($p) => $p->withoutGlobalScopes(), 'areaModel' => fn ($a) => $a->withoutGlobalScopes()])
                ->where('user_id', $user->id)
                ->whereNotIn(\Illuminate\Support\Facades\DB::raw("LOWER(TRIM(COALESCE(status, '')))"), ['terminated', 'canceled', 'cancelled'])
                ->first();
            if (!$customer && !empty($user->email)) {
                $customer = Customer::withoutGlobalScopes()
                    ->with(['package' => fn ($p) => $p->withoutGlobalScopes(), 'areaModel' => fn ($a) => $a->withoutGlobalScopes()])
                    ->whereNull('user_id')
                    ->whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim((string) $user->email))])
                    ->whereNotIn(\Illuminate\Support\Facades\DB::raw("LOWER(TRIM(COALESCE(status, '')))"), ['terminated', 'canceled', 'cancelled'])
                    ->first();
            }
        }

        $isolationData = null;
        if ($customer) {
            // Tombol "Lanjut ke Dashboard" hanya untuk pelanggan yang baru saja lolos verifikasi password
            $pendingUserId = $request->session()->get('isolated_login_user_id');
            $isolationData = self::getCustomerIsolationData(
                $customer,
                ($pendingUserId && (int) $customer->user_id === (int) $pendingUserId) ? (int) $pendingUserId : null
            );
        }

        $banks = $isolationData ? ($isolationData['banks'] ?? self::resolveOfficialBanks()) : self::resolveOfficialBanks();

        return Inertia::render('CustomerArea/Isolated', [
            'isolationData' => $isolationData,
            'searchQuery' => $q,
            'banks' => $banks,
            'companyName' => $isolationData['company_name'] ?? Setting::get('company_name', config('app.name', 'VIRUZS')),
            'companyPhone' => $isolationData['company_phone'] ?? Setting::get('company_phone', ''),
            'companyAddress' => $isolationData['company_address'] ?? Setting::get('company_address', ''),
        ]);
    }

    /**
     * Pelanggan memilih untuk tetap masuk ke Dashboard Pelanggan setelah melihat banner isolir.
     */
    public function continueLogin(Request $request)
    {
        $userId = $request->session()->get('isolated_login_user_id');

        if (!$userId) {
            return redirect()->route('login', ['portal' => 'customer'])
                ->with('error', 'Sesi login telah berakhir. Silakan masuk kembali.');
        }

        $user = User::find($userId);
        if (!$user || !$user->is_active) {
            $request->session()->forget('isolated_login_user_id');
            return redirect()->route('login', ['portal' => 'customer'])
                ->with('error', 'Akun tidak valid atau non-aktif.');
        }

        $customer = Customer::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->orderByRaw("CASE WHEN LOWER(TRIM(COALESCE(status, ''))) IN ('terminated', 'canceled', 'cancelled') THEN 1 ELSE 0 END")
            ->first();
        if ($customer && in_array(strtolower(trim((string) $customer->status)), ['terminated', 'canceled', 'cancelled'], true)) {
            $request->session()->forget('isolated_login_user_id');
            return redirect()->route('login', ['portal' => 'customer'])
                ->with('error', 'Status langganan Anda sudah dihentikan (berhenti berlangganan).');
        }

        Auth::login($user, true);
        $request->session()->forget('isolated_login_user_id');
        $request->session()->put('login_portal', 'customer');
        $request->session()->regenerate();

        return redirect()->route('customer-area.dashboard');
    }
}

