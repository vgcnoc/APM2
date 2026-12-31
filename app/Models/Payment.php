<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use HasFactory, \App\Traits\BelongsToCompany;

    protected $fillable = [
        'company_id',
        'invoice_id', 'customer_id', 'amount', 'discount_amount', 'discount_reason',
        'payment_method', 'payment_channel',
        'internet_action',
        'payment_date', 'reference_number', 'notes', 'proof_image',
        'status', 'collected_by', 'verified_by', 'verified_at'
    ];

    private static ?bool $hasVerifiedColumns = null;
    private static ?bool $hasInternetActionColumn = null;
    private static ?bool $hasDiscountColumns = null;

    public static function hasDiscountColumns(): bool
    {
        if (app()->runningUnitTests()) {
            return \Illuminate\Support\Facades\Schema::hasColumn('payments', 'discount_amount');
        }
        if (self::$hasDiscountColumns === null) {
            self::$hasDiscountColumns = \Illuminate\Support\Facades\Schema::hasColumn('payments', 'discount_amount');
        }
        return self::$hasDiscountColumns;
    }

    public static function hasVerifiedColumns(): bool
    {
        if (app()->runningUnitTests()) {
            return \Illuminate\Support\Facades\Schema::hasColumn('payments', 'verified_by');
        }
        if (self::$hasVerifiedColumns === null) {
            self::$hasVerifiedColumns = \Illuminate\Support\Facades\Schema::hasColumn('payments', 'verified_by');
        }
        return self::$hasVerifiedColumns;
    }

    public static function hasInternetActionColumn(): bool
    {
        if (app()->runningUnitTests()) {
            return \Illuminate\Support\Facades\Schema::hasColumn('payments', 'internet_action');
        }
        if (self::$hasInternetActionColumn === null) {
            self::$hasInternetActionColumn = \Illuminate\Support\Facades\Schema::hasColumn('payments', 'internet_action');
        }
        return self::$hasInternetActionColumn;
    }

    protected $appends = ['proof_url'];

    public function getProofUrlAttribute(): ?string
    {
        return $this->proof_image ? asset('storage/' . $this->proof_image) : null;
    }

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'discount_amount' => 'integer',
            'payment_date' => 'date',
            'verified_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function syncInvoiceStatus(): void
    {
        if (!$this->invoice_id) {
            return;
        }

        $invoice = Invoice::withoutGlobalScopes()
            ->with([
                'payments' => fn ($q) => $q->withoutGlobalScopes(),
                'customer' => fn ($q) => $q->withoutGlobalScopes(),
            ])
            ->find($this->invoice_id);
        if (!$invoice) {
            return;
        }

        $totalPaid = (int) round($invoice->payments()->withoutGlobalScopes()->where('status', 'verified')->sum('amount'));
        $hasVerifiedPayment = $invoice->payments()->withoutGlobalScopes()->where('status', 'verified')->exists();

        $newStatus = 'unpaid';
        if ($invoice->amount > 0 && $totalPaid >= $invoice->amount) {
            $newStatus = 'paid';
        } elseif ((int) $invoice->amount === 0 && (int) ($invoice->discount_amount ?? 0) > 0 && $hasVerifiedPayment) {
            $newStatus = 'paid';
        } elseif ($totalPaid > 0) {
            $newStatus = 'partial';
        }

        if ($invoice->status !== $newStatus) {
            $invoice->status = $newStatus;
            $invoice->saveQuietly();
        }

        if ($newStatus === 'paid' && $invoice->is_reseller_balance) {
            \App\Models\Voucher::withoutGlobalScopes()
                ->where('kasbon_invoice_id', $invoice->id)
                ->whereNull('kasbon_paid_at')
                ->update([
                    'kasbon_paid_at' => now(),
                    'payment_method' => $this->payment_method === 'transfer' ? 'transfer' : 'cash',
                ]);
        }

        if ($newStatus === 'paid' && !$invoice->is_reseller_balance && $invoice->customer && $this->internet_action !== 'off') {
            if (!(\App\Models\Customer::$isMigrating && \App\Models\Customer::$migrationBypassRadius)) {
                app(\App\Services\BillingIsolationService::class)->releaseAfterPayment($invoice->customer, deferSync: true);
            }
        }
    }

    protected static function booted(): void
    {
        static::creating(function (Payment $payment) {
            if (empty($payment->company_id)) {
                if (!empty($payment->invoice_id)) {
                    $inv = Invoice::withoutGlobalScopes()->find($payment->invoice_id);
                    if ($inv && $inv->company_id) {
                        $payment->company_id = (int) $inv->company_id;
                    }
                } elseif (!empty($payment->customer_id)) {
                    $cust = Customer::withoutGlobalScopes()->find($payment->customer_id);
                    if ($cust && $cust->company_id) {
                        $payment->company_id = (int) $cust->company_id;
                    }
                }
            }
            if (self::hasVerifiedColumns() && $payment->status === 'verified') {
                if (empty($payment->verified_by) && auth()->check()) {
                    $payment->verified_by = auth()->id();
                }
                if (empty($payment->verified_at)) {
                    $payment->verified_at = now();
                }
            }
        });

        static::updating(function (Payment $payment) {
            if (self::hasVerifiedColumns() && $payment->status === 'verified') {
                if (empty($payment->verified_by) && auth()->check()) {
                    $payment->verified_by = auth()->id();
                }
                if (empty($payment->verified_at)) {
                    $payment->verified_at = now();
                }
            }
        });

        static::saved(function (Payment $payment) {
            $payment->syncInvoiceStatus();
        });

        static::deleted(function (Payment $payment) {
            $payment->syncInvoiceStatus();

            // Bersihkan file bukti pembayaran jika ada
            if ($payment->proof_image && \Illuminate\Support\Facades\Storage::disk('public')->exists($payment->proof_image)) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($payment->proof_image);
            }
        });
    }
}
