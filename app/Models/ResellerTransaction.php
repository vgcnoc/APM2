<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ResellerTransaction extends Model
{
    use HasFactory, \App\Traits\BelongsToCompany;

    protected $fillable = [
        'company_id',
        'reseller_id',
        'type',
        'amount',
        'description',
        'reference_id',
        'created_by',
    ];

    protected static function booted(): void
    {
        static::creating(function (ResellerTransaction $tx) {
            if (empty($tx->created_by) && auth()->check()) {
                $tx->created_by = auth()->id();
            }
        });
    }

    public function reseller()
    {
        return $this->belongsTo(Reseller::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
