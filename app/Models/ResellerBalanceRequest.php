<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ResellerBalanceRequest extends Model
{
    use \App\Traits\BelongsToCompany;

    protected $fillable = [
        'company_id',
        'reseller_id',
        'amount',
        'payment_method',
        'order_date',
        'due_date',
        'status',
        'notes',
        'approved_by',
        'created_by',
    ];

    protected static function booted(): void
    {
        static::creating(function (ResellerBalanceRequest $request) {
            if (empty($request->created_by) && auth()->check()) {
                $request->created_by = auth()->id();
            }
        });
    }

    protected $casts = [
        'order_date' => 'date:Y-m-d',
        'due_date' => 'date:Y-m-d',
    ];

    public function reseller()
    {
        return $this->belongsTo(Reseller::class);
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
