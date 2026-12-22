<?php

namespace App\Models;

use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class ConsignmentSettlement extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'reseller_id',
        'voucher_profile_id',
        'amount',
        'payment_channel',
        'status',
        'settled_at',
        'settled_by',
        'verified_at',
        'verified_by',
        'voucher_count',
        'is_partial',
        'remaining_after',
        'allocations',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'remaining_after' => 'decimal:2',
        'settled_at' => 'datetime',
        'verified_at' => 'datetime',
        'is_partial' => 'boolean',
        'voucher_count' => 'integer',
        'allocations' => 'array',
    ];

    public function reseller()
    {
        return $this->belongsTo(Reseller::class, 'reseller_id');
    }

    public function profile()
    {
        return $this->belongsTo(VoucherProfile::class, 'voucher_profile_id');
    }

    public function settler()
    {
        return $this->belongsTo(User::class, 'settled_by');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
