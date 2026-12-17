<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HotspotVoucherOrder extends Model
{
    protected $fillable = [
        'company_id',
        'order_number',
        'voucher_profile_id',
        'quantity',
        'unit_price',
        'subtotal',
        'gateway_fee',
        'total_amount',
        'payment_provider',
        'payment_channel',
        'payment_ref',
        'payment_url',
        'pay_code',
        'qr_string',
        'payment_payload',
        'buyer_name',
        'buyer_phone',
        'client_mac',
        'client_ip',
        'mikrotik_login_url',
        'status',
        'paid_at',
        'expires_at',
        'voucher_ids',
        'wa_sent_at',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'gateway_fee' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'paid_at' => 'datetime',
        'expires_at' => 'datetime',
        'voucher_ids' => 'array',
        'wa_sent_at' => 'datetime',
    ];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(VoucherProfile::class, 'voucher_profile_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    /**
     * Ambil daftar voucher yang sudah diterbitkan untuk order ini.
     */
    public function resolvedVouchers(): Collection
    {
        $ids = array_values(array_filter(array_map('intval', (array) ($this->voucher_ids ?? []))));
        if (empty($ids)) {
            return new Collection();
        }

        return Voucher::withoutGlobalScopes()
            ->with('profile')
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get();
    }
}
