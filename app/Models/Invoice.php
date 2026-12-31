<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use HasFactory, \App\Traits\BelongsToCompany;

    protected $fillable = [
        'company_id',
        'customer_id', 'reseller_id', 'invoice_number', 'period_month', 'period_year',
        'amount', 'original_amount', 'discount_amount', 'discount_reason',
        'due_date', 'issued_date', 'wa_invoice_sent_at', 'wa_invoice_attempts', 'wa_invoice_last_error',
        'wa_paid_notified_at', 'wa_paid_attempts', 'wa_paid_last_error',
        'status', 'is_prorata', 'billing_type', 'billing_cycle', 'promise_date',
        'is_reseller_balance', 'notes',
        'customer_promise_signature', 'collector_promise_signature', 'promise_signer_name', 'promise_collector_name', 'promise_signed_at', 'promise_proof_photo',
        'payment_ref', 'payment_url', 'payment_channel', 'payment_gateway_payload'
    ];

    private static ?bool $hasDiscountColumns = null;

    public static function hasDiscountColumns(): bool
    {
        if (app()->runningUnitTests()) {
            return \Illuminate\Support\Facades\Schema::hasColumn('invoices', 'discount_amount');
        }
        if (self::$hasDiscountColumns === null) {
            self::$hasDiscountColumns = \Illuminate\Support\Facades\Schema::hasColumn('invoices', 'discount_amount');
        }
        return self::$hasDiscountColumns;
    }

    protected $appends = ['promise_proof_photo_url'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'original_amount' => 'integer',
            'discount_amount' => 'integer',
            'due_date' => 'date',
            'issued_date' => 'date',
            'wa_invoice_sent_at' => 'datetime',
            'wa_invoice_attempts' => 'integer',
            'wa_paid_notified_at' => 'datetime',
            'wa_paid_attempts' => 'integer',
            'promise_date' => 'date',
            'promise_signed_at' => 'datetime',
            'isolation_at' => 'datetime',
            'is_prorata' => 'boolean',
            'is_reseller_balance' => 'boolean',
        ];
    }

    public function getPromiseProofPhotoUrlAttribute(): ?string
    {
        if (empty($this->promise_proof_photo)) {
            return null;
        }
        if (str_starts_with($this->promise_proof_photo, 'data:') || str_starts_with($this->promise_proof_photo, 'http')) {
            return $this->promise_proof_photo;
        }
        $clean = ltrim(preg_replace('#^/?storage/#', '', $this->promise_proof_photo), '/');
        return '/storage/' . $clean;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    /**
     * Apakah invoice ini merupakan Top Up Saldo Mandiri Reseller via Payment Gateway
     * yang BELUM lunas (saldo belum pernah masuk ke akun reseller, bukan kasbon).
     */
    public function isUnpaidResellerGatewayTopUp(): bool
    {
        if (!$this->is_reseller_balance || $this->status === 'paid') {
            return false;
        }

        $notes = strtolower((string) ($this->notes ?? ''));
        return str_contains($notes, 'top up saldo mandiri reseller via payment gateway');
    }

    /**
     * Kecualikan invoice Top Up Saldo Mandiri Reseller via Payment Gateway yang belum lunas
     * agar tidak terbaca sebagai piutang/kasbon reseller di Penagihan & Laporan Reseller.
     */
    public function scopeExcludeUnpaidResellerGatewayTopUps($query)
    {
        return $query->where(function ($q) {
            $q->where('invoices.status', 'paid')
              ->orWhereNull('invoices.notes')
              ->orWhereRaw('LOWER(invoices.notes) NOT LIKE ?', ['%top up saldo mandiri reseller via payment gateway%']);
        });
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function kasbonVouchers(): HasMany
    {
        return $this->hasMany(Voucher::class, 'kasbon_invoice_id');
    }

    public function getPeriodLabelAttribute(): string
    {
        $months = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        return ($months[$this->period_month] ?? '') . ' ' . $this->period_year;
    }

    public function getTotalPaidAttribute(): int
    {
        if ($this->relationLoaded('payments')) {
            return (int) round($this->payments->where('status', 'verified')->sum('amount'));
        }
        return (int) round($this->payments()->where('status', 'verified')->sum('amount'));
    }

    public function getRemainingAttribute(): int
    {
        return (int) max(0, round($this->amount - $this->total_paid));
    }

    protected static function booted(): void
    {
        static::creating(function (Invoice $invoice) {
            if (empty($invoice->company_id) && !empty($invoice->customer_id)) {
                $cust = Customer::withoutGlobalScopes()->find($invoice->customer_id);
                if ($cust && $cust->company_id) {
                    $invoice->company_id = (int) $cust->company_id;
                }
            } elseif (empty($invoice->company_id) && !empty($invoice->reseller_id)) {
                $res = Reseller::withoutGlobalScopes()->find($invoice->reseller_id);
                if ($res && $res->company_id) {
                    $invoice->company_id = (int) $res->company_id;
                }
            }

            if (empty($invoice->invoice_number)) {
                $ym = $invoice->issued_date
                    ? \Carbon\Carbon::parse($invoice->issued_date)->format('Ym')
                    : now(config('billing.timezone', 'Asia/Jakarta'))->format('Ym');
                $prefix = 'INV-' . $ym . '-';
                $lastNum = static::withoutGlobalScopes()
                    ->where('invoice_number', 'like', $prefix . '%')
                    ->orderByRaw('LENGTH(invoice_number) DESC, invoice_number DESC')
                    ->value('invoice_number');
                $next = $lastNum ? ((int) substr($lastNum, strlen($prefix))) + 1 : 1;
                $candidate = $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
                while (static::withoutGlobalScopes()->where('invoice_number', $candidate)->exists()) {
                    $next++;
                    $candidate = $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
                }
                $invoice->invoice_number = $candidate;
            }
        });

        static::saving(function (Invoice $invoice) {
            if (!$invoice->is_reseller_balance && $invoice->issued_date
                && (!$invoice->exists || $invoice->isDirty('issued_date') || !$invoice->isolation_at)) {
                $isolationSvc = app(\App\Services\BillingIsolationSchedule::class);
                $cust = $invoice->relationLoaded('customer')
                    ? $invoice->customer
                    : ($invoice->customer_id ? \App\Models\Customer::withoutGlobalScopes()->find($invoice->customer_id) : null);
                $invoice->isolation_at = $isolationSvc->forIssueDate(
                    $invoice->issued_date,
                    $isolationSvc->settingsForCustomer($cust, $invoice->company_id ?: null)
                );
            }
            if ($invoice->exists && $invoice->isDirty('amount')) {
                if ($invoice->amount > 0) {
                    $totalPaid = (int) round($invoice->payments()->where('status', 'verified')->sum('amount'));
                    if ($totalPaid >= $invoice->amount) {
                        $invoice->status = 'paid';
                    } elseif ($totalPaid > 0) {
                        $invoice->status = 'partial';
                    } else {
                        $invoice->status = 'unpaid';
                    }
                } elseif ((int) ($invoice->discount_amount ?? 0) > 0 && $invoice->payments()->where('status', 'verified')->exists()) {
                    $invoice->status = 'paid';
                }
            }
        });

        static::updated(function (Invoice $invoice) {
            if (\App\Models\Customer::$isMigrating && \App\Models\Customer::$migrationBypassCommission) {
                return;
            }
            if ($invoice->wasChanged('status') && $invoice->status === 'paid' && !$invoice->is_reseller_balance) {
                try {
                    \App\Services\AffiliateService::recordMonthlyCommission($invoice);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[Affiliate] Monthly commission error: ' . $e->getMessage());
                }

                // Jadwalkan pengiriman notifikasi WA Pelunasan otomatis setelah DB commit (non-blocking & idempoten)
                $invNum = (string) ($invoice->invoice_number ?? '');
                if (!str_starts_with($invNum, 'INV-MIG-') && empty($invoice->wa_paid_notified_at)) {
                    $paidInvoiceId = (int) $invoice->id;
                    try {
                        \Illuminate\Support\Facades\DB::afterCommit(function () use ($paidInvoiceId) {
                            \App\Services\AutoInvoiceWhatsAppService::queuePaidReceiptAfterResponse($paidInvoiceId);
                        });
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('[AutoPaidWA] afterCommit schedule warning: ' . $e->getMessage());
                    }
                }
            }
        });

        static::deleting(function (Invoice $invoice) {
            try {
                foreach ($invoice->payments as $payment) {
                    if ($payment->proof_image && \Illuminate\Support\Facades\Storage::disk('public')->exists($payment->proof_image)) {
                        \Illuminate\Support\Facades\Storage::disk('public')->delete($payment->proof_image);
                    }
                    $payment->delete();
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('[Invoice::deleting] Error deleting payments: ' . $e->getMessage());
            }
        });
    }
}
