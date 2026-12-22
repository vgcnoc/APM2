<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToCompany;

class Voucher extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'voucher_profile_id',
        'sell_price',
        'fee_reseller',
        'reseller_id',
        'created_by',
        'renewed_from_id',
        'customer_id',
        'code',
        'username',
        'password',
        'buyer_name',
        'buyer_phone',
        'status',
        'is_free',
        'payment_method',
        'kasbon_due_date',
        'kasbon_paid_at',
        'kasbon_invoice_id',
        'kasbon_notes',
        'consignment_settled_at',
        'consignment_paid_amount',
        'consignment_settlement_channel',
        'consignment_settled_by',
        'consignment_settlement_notes',
        'is_active',
        'is_renewal_archive',
        'used_at',
    ];

    protected $casts = [
        'used_at' => 'datetime',
        'kasbon_due_date' => 'date',
        'kasbon_paid_at' => 'datetime',
        'consignment_settled_at' => 'datetime',
        'consignment_paid_amount' => 'decimal:2',
        'is_active' => 'boolean',
        'is_renewal_archive' => 'boolean',
        'is_free' => 'boolean',
        'sell_price' => 'decimal:2',
        'fee_reseller' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::creating(function (Voucher $voucher) {
            if (empty($voucher->created_by) && auth()->check()) {
                $voucher->created_by = auth()->id();
            }
        });
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function consignmentSettler()
    {
        return $this->belongsTo(User::class, 'consignment_settled_by');
    }

    public function kasbonInvoice()
    {
        return $this->belongsTo(Invoice::class, 'kasbon_invoice_id');
    }

    public function profile()
    {
        return $this->belongsTo(VoucherProfile::class, 'voucher_profile_id');
    }

    public function reseller()
    {
        return $this->belongsTo(Reseller::class, 'reseller_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function renewedFrom()
    {
        return $this->belongsTo(Voucher::class, 'renewed_from_id');
    }
}
