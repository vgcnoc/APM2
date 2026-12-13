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
        'parent_id',
        'referral_code',
        'override_fee',
        'status',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'can_sell_vouchers' => 'boolean',
        'can_pay_bills' => 'boolean',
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
     * 3. Hapus semua tagihan kasbon deposit reseller (Invoice is_reseller_balance), beserta seluruh pembayaran dan insentif terkait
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

        // 2. Permohonan / Top Up Saldo
        try {
            $this->balanceRequests()->delete();
            ResellerBalanceRequest::where('reseller_id', $this->id)->delete();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[Reseller::purgeConnectedData] Error deleting balance requests: ' . $e->getMessage());
        }

        // 3. Tagihan Kasbon Reseller & Pembayaran Terkait
        try {
            $kasbonInvoices = Invoice::where('is_reseller_balance', true)
                ->where(function($q) {
                    $q->where('reseller_id', $this->id);
                    if ($this->customer_id) {
                        $q->orWhere('customer_id', $this->customer_id);
                    }
                    $q->orWhere('notes', 'like', "%Ref: REQ-{$this->id}%")
                      ->orWhere('notes', 'like', "%Reseller #{$this->id}%")
                      ->orWhere('notes', 'like', "%reseller_{$this->id}%");
                })->get();

            foreach ($kasbonInvoices as $inv) {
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
