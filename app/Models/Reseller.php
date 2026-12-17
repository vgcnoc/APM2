<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Reseller extends Model
{
    /** @use HasFactory<\Database\Factories\ResellerFactory> */
    use HasFactory, \App\Traits\BelongsToCompany;

    protected $fillable = [
        'company_id',
        'customer_id',
        'user_id',
        'outlet_name',
        'balance',
        'is_active',
        'tier',
        'can_sell_vouchers',
        'can_pay_bills',
        'allowed_voucher_profile_ids',
        'parent_id',
        'referral_code',
        'override_fee',
        'status',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'can_sell_vouchers' => 'boolean',
        'can_pay_bills' => 'boolean',
        'allowed_voucher_profile_ids' => 'array',
        'balance' => 'decimal:2',
        'override_fee' => 'decimal:2',
    ];

    protected static function booted()
    {
        static::creating(function (Reseller $reseller) {
            if ($reseller->tier === 'master' && empty($reseller->referral_code)) {
                $reseller->referral_code = static::generateReferralCode();
            }
        });

        static::saved(function (Reseller $reseller) {
            // Saat akun login User ditautkan belakangan, otomatis wariskan pembatasan profil reseller.
            if ($reseller->wasChanged('user_id') && $reseller->user_id && !empty($reseller->allowed_voucher_profile_ids)) {
                $user = User::find($reseller->user_id);
                if ($user && !$user->voucherProfiles()->exists()) {
                    $ids = array_values(array_unique(array_map('intval', (array) $reseller->allowed_voucher_profile_ids)));
                    if (!empty($ids)) {
                        $user->voucherProfiles()->sync($ids);
                    }
                }
            }

            if (
                $reseller->wasRecentlyCreated
                || $reseller->wasChanged(['can_sell_vouchers', 'can_pay_bills', 'tier', 'is_active', 'status', 'user_id', 'customer_id'])
            ) {
                \Illuminate\Support\Facades\Cache::put('inertia_rbac_ver', time(), 86400);
            }
        });

        static::deleting(function (Reseller $reseller) {
            $reseller->purgeConnectedData();
        });
    }

    public static function generateReferralCode(): string
    {
        do {
            $code = 'MSTR-' . strtoupper(Str::random(5));
        } while (static::withoutGlobalScopes()->where('referral_code', $code)->exists());

        return $code;
    }

    public function isMaster(): bool
    {
        return $this->tier === 'master';
    }

    /**
     * Cek apakah mitra diizinkan menjual voucher hotspot.
     * Mengutamakan pengaturan personal mitra; jika null, mengikuti pengaturan global ISP.
     */
    public function canSellVouchers(): bool
    {
        if (!is_null($this->can_sell_vouchers)) {
            return (bool) $this->can_sell_vouchers;
        }
        return (bool) ((int) Setting::get('reseller_feature_vouchers_enabled', '0'));
    }

    /**
     * Cek apakah mitra diizinkan menerima / melayani pembayaran tagihan internet bulanan.
     * Mengutamakan pengaturan personal mitra; jika null, mengikuti pengaturan global ISP.
     */
    public function canPayBills(): bool
    {
        if (!is_null($this->can_pay_bills)) {
            return (bool) $this->can_pay_bills;
        }
        return (bool) ((int) Setting::get('reseller_feature_billing_enabled', '1'));
    }

    public function master()
    {
        return $this->belongsTo(Reseller::class, 'parent_id');
    }

    public function downlines()
    {
        return $this->hasMany(Reseller::class, 'parent_id');
    }

    /**
     * Hapus cerdas seluruh data yang terhubung dengan Reseller:
     * 1. Hapus semua riwayat transaksi mutasi saldo reseller (ResellerTransaction)
     * 2. Hapus semua riwayat permohonan saldo reseller (ResellerBalanceRequest)
     * 3. Hapus tagihan kasbon deposit reseller yang BELUM lunas (Invoice is_reseller_balance); tagihan lunas diarsipkan
     * 4. Hapus seluruh voucher yang dibuat / dimiliki oleh reseller (Voucher)
     * 5. Sinkronkan status is_reseller pada Customer terkait menjadi false
     * 6. Hapus / cabut role reseller pada User terkait
     */
    public function purgeConnectedData(): void
    {
        // 1. Transaksi Mutasi Saldo
        try {
            $this->transactions()->delete();
            ResellerTransaction::where('reseller_id', $this->id)->delete();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[Reseller::purgeConnectedData] Error deleting transactions: ' . $e->getMessage());
        }

        // Kumpulkan ID permintaan saldo SEBELUM dihapus agar invoice kasbon dapat dicocokkan secara exact (REQ-<id permintaan>)
        $requestIds = [];
        try {
            $requestIds = ResellerBalanceRequest::where('reseller_id', $this->id)->pluck('id')->map(fn ($v) => (int) $v)->all();
        } catch (\Throwable $e) {}

        // 2. Permohonan / Top Up Saldo
        try {
            $this->balanceRequests()->delete();
            ResellerBalanceRequest::where('reseller_id', $this->id)->delete();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[Reseller::purgeConnectedData] Error deleting balance requests: ' . $e->getMessage());
        }

        // 3. Tagihan Kasbon Reseller & Pembayaran Terkait
        //    - Invoice BELUM lunas: dihapus bersih beserta pembayarannya.
        //    - Invoice LUNAS / sudah ada pembayaran: DIPERTAHANKAN (arsip) agar laporan keuangan periode lalu tidak berubah.
        //    Pencocokan hanya berdasarkan reseller_id, customer_id reseller ini, atau token REQ-<id> permintaan milik reseller ini (exact).
        try {
            $kasbonInvoices = Invoice::where('is_reseller_balance', true)
                ->where(function($q) use ($requestIds) {
                    $q->where('reseller_id', $this->id);
                    if ($this->customer_id) {
                        $q->orWhere(function ($cq) {
                            $cq->where('customer_id', $this->customer_id)->whereNull('reseller_id');
                        });
                    }
                    foreach ($requestIds as $reqId) {
                        $q->orWhere('notes', 'like', "%REQ-{$reqId}%");
                    }
                })->get()
                ->filter(function (Invoice $inv) use ($requestIds) {
                    // Milik reseller ini jika reseller_id cocok, atau token REQ cocok exact, atau (customer reseller ini & belum dimiliki reseller lain)
                    if ((int) $inv->reseller_id === (int) $this->id) {
                        return true;
                    }
                    if (!empty($inv->reseller_id) && (int) $inv->reseller_id !== (int) $this->id) {
                        return false;
                    }
                    if ($this->customer_id && (int) $inv->customer_id === (int) $this->customer_id) {
                        return true;
                    }
                    foreach ($requestIds as $reqId) {
                        if (preg_match('/\bREQ-' . preg_quote((string) $reqId, '/') . '\b/', (string) ($inv->notes ?? ''))) {
                            return true;
                        }
                    }
                    return false;
                })->values();

            foreach ($kasbonInvoices as $inv) {
                $isSettled = $inv->status === 'paid' || (int) $inv->total_paid > 0;

                if ($isSettled) {
                    $marker = '[Reseller dihapus - arsip]';
                    if (!str_contains((string) $inv->notes, $marker)) {
                        $inv->notes = trim(((string) $inv->notes) . ' ' . $marker);
                        $inv->save();
                    }
                    continue;
                }

                foreach ($inv->payments as $payment) {
                    \App\Models\Incentive::where('reference_id', 'payment_' . $payment->id)->delete();
                    try {
                        if ($payment->proof_image && \Illuminate\Support\Facades\Storage::disk('public')->exists($payment->proof_image)) {
                            \Illuminate\Support\Facades\Storage::disk('public')->delete($payment->proof_image);
                        }
                    } catch (\Throwable $e) {}
                    $payment->delete();
                }
                $inv->delete();
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[Reseller::purgeConnectedData] Error deleting kasbon invoices: ' . $e->getMessage());
        }

        // 4. Voucher Milik Reseller
        try {
            Voucher::where('reseller_id', $this->id)->delete();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[Reseller::purgeConnectedData] Error deleting vouchers: ' . $e->getMessage());
        }

        // 5. Update Pelanggan Terkait (is_reseller = false)
        try {
            if ($this->customer_id && ($customer = Customer::find($this->customer_id))) {
                if ($customer->is_reseller) {
                    $customer->update(['is_reseller' => false]);
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[Reseller::purgeConnectedData] Error updating customer: ' . $e->getMessage());
        }

        // 6. Akun Login User Reseller
        try {
            if ($this->user_id && ($user = User::find($this->user_id))) {
                if (method_exists($user, 'hasRole') && $user->hasRole('reseller')) {
                    $user->removeRole('reseller');
                }
                if ($user->role === 'reseller') {
                    // Jika user ini murni akun reseller (bukan user portal pelanggan aktif), hapus user
                    if (!$this->customer_id || $user->id !== $this->customer?->user_id) {
                        $user->delete();
                    } else {
                        $user->update(['role' => 'customer']);
                    }
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[Reseller::purgeConnectedData] Error updating user: ' . $e->getMessage());
        }
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function transactions()
    {
        return $this->hasMany(ResellerTransaction::class);
    }

    public function balanceRequests()
    {
        return $this->hasMany(ResellerBalanceRequest::class);
    }
}
