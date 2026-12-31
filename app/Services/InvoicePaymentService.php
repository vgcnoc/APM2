<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class InvoicePaymentService
{
    public function __construct(private BillingIsolationService $isolation) {}

    /** Financial writes and desired connection state commit together; never call a router here. */
    public function record(Request $request, Invoice $invoice): array
    {
        $proofPath = null;
        $amount = max(0, (int) round((float) $request->input('amount', 0)));
        $discountType = in_array($request->input('discount_type'), ['nominal', 'percent'], true)
            ? (string) $request->input('discount_type')
            : 'nominal';
        $rawDiscountValue = (float) ($request->input('discount_value') ?? $request->input('discount_amount') ?? 0);
        $discountReason = trim((string) ($request->input('discount_reason') ?? ''));
        if (mb_strlen($discountReason) > 255) {
            $discountReason = mb_substr($discountReason, 0, 255);
        }

        $fingerprint = hash('sha256', json_encode([
            'invoice_id' => $invoice->id,
            'amount' => $amount,
            'discount_type' => $discountType,
            'discount_value' => $rawDiscountValue,
            'discount_reason' => $discountReason,
            'method' => $request->input('method'),
            'payment_date' => $request->input('payment_date'),
            'notes' => $request->input('notes'),
            'internet_action' => $request->input('internet_action'),
            'proof' => $request->hasFile('proof_image') ? hash_file('sha256', $request->file('proof_image')->getRealPath()) : null,
        ], JSON_THROW_ON_ERROR));

        try {
            return DB::transaction(function () use ($request, $invoice, $amount, $discountType, $rawDiscountValue, $discountReason, $fingerprint, &$proofPath) {
                // Serialize allocations across all invoices belonging to the same customer.
                $customer = Customer::whereKey($invoice->customer_id)->lockForUpdate()->firstOrFail();
                $invoice = Invoice::whereKey($invoice->id)->where('customer_id', $customer->id)->lockForUpdate()->firstOrFail();

                if ($invoice->is_reseller_balance) {
                    throw ValidationException::withMessages([
                        'amount' => 'Tagihan saldo/kasbon reseller harus diproses melalui menu Penagihan Reseller.',
                    ]);
                }

                if ($cutiBlockMsg = app(CutiBillingService::class)->paymentBlockMessage($customer)) {
                    throw ValidationException::withMessages([
                        'amount' => $cutiBlockMsg,
                    ]);
                }

                if ($request->filled('request_key')) {
                    $inserted = DB::table('invoice_payment_requests')->insertOrIgnore([
                        'request_key' => strtolower($request->input('request_key')),
                        'invoice_id' => $invoice->id,
                        'customer_id' => $customer->id,
                        'user_id' => auth()->id(),
                        'fingerprint' => $fingerprint,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    if (!$inserted) {
                        $receipt = DB::table('invoice_payment_requests')->where('request_key', strtolower($request->input('request_key')))->first();
                        if (!$receipt || (int) $receipt->invoice_id !== (int) $invoice->id
                            || (int) $receipt->user_id !== (int) auth()->id()
                            || !hash_equals($receipt->fingerprint, $fingerprint)) {
                            throw ValidationException::withMessages(['request_key' => 'Penanda pembayaran sudah digunakan untuk data berbeda. Muat ulang invoice sebelum mencoba lagi.']);
                        }
                        return ['duplicate' => true, 'connection' => null, 'discount_applied' => 0];
                    }
                }

                $pendingPayments = $invoice->payments()
                    ->with('collector:id,name')
                    ->where('status', 'pending')
                    ->get();
                if ($pendingPayments->isNotEmpty()) {
                    $pendingTotal = (int) round($pendingPayments->sum('amount'));
                    $sources = $pendingPayments
                        ->map(fn ($p) => $p->collector?->name ?: 'Upload Mandiri Pelanggan')
                        ->unique()
                        ->implode(', ');
                    throw ValidationException::withMessages([
                        'amount' => "Invoice #{$invoice->invoice_number} sedang memiliki setoran MENUNGGU VALIDASI sebesar Rp "
                            . number_format($pendingTotal, 0, ',', '.')
                            . " ({$sources}). Harap validasi atau batalkan terlebih dahulu melalui menu Validasi Setoran agar pembukuan kas tidak dobel.",
                    ]);
                }

                $verifiedPaidSelected = (int) round($invoice->payments()->where('status', 'verified')->sum('amount'));
                $selectedRemaining = (int) round($invoice->amount - $verifiedPaidSelected);
                if (!in_array($invoice->status, ['unpaid', 'partial', 'overdue'], true) || $selectedRemaining <= 0
                    || str_starts_with((string) $invoice->invoice_number, 'INV-MIG-')) {
                    throw ValidationException::withMessages(['amount' => 'Invoice ini sudah lunas atau tidak dapat dibayar. Muat ulang data; jangan ulangi pembayaran.']);
                }

                // Hitung & validasi diskon di sisi server agar tidak bisa dimanipulasi / menyebabkan nilai negatif
                $discountAmount = 0;
                if ($rawDiscountValue > 0) {
                    if ($discountType === 'percent') {
                        if ($rawDiscountValue > 100) {
                            throw ValidationException::withMessages([
                                'discount_value' => 'Persentase diskon tidak boleh melebihi 100%.',
                            ]);
                        }
                        $discountAmount = (int) round($selectedRemaining * ($rawDiscountValue / 100));
                    } else {
                        $discountAmount = (int) round($rawDiscountValue);
                    }

                    if ($discountAmount > $selectedRemaining) {
                        throw ValidationException::withMessages([
                            'discount_value' => 'Nominal diskon (Rp ' . number_format($discountAmount, 0, ',', '.') . ') tidak boleh melebihi sisa tagihan (Rp ' . number_format($selectedRemaining, 0, ',', '.') . ').',
                        ]);
                    }
                }

                $netSelectedRemaining = max(0, $selectedRemaining - $discountAmount);
                if ($amount <= 0 && $netSelectedRemaining > 0) {
                    throw ValidationException::withMessages([
                        'amount' => 'Nominal pembayaran harus minimal Rp 1 (kecuali diskon menutup 100% sisa tagihan).',
                    ]);
                }

                $effectiveDiscountReason = $discountAmount > 0
                    ? ($discountReason !== '' ? $discountReason : 'Diskon Pelunasan')
                    : null;

                // Terapkan diskon secara atomik ke invoice terpilih (simpan original_amount, akumulasi discount_amount, dan sesuaikan net amount)
                if ($discountAmount > 0) {
                    if (!Invoice::hasDiscountColumns()) {
                        throw ValidationException::withMessages([
                            'discount_value' => 'Fitur diskon memerlukan pembaruan database (migrasi belum dijalankan).',
                        ]);
                    }
                    $grossOriginal = ($invoice->original_amount !== null && (int) $invoice->original_amount > 0)
                        ? (int) $invoice->original_amount
                        : (int) $invoice->amount;
                    $priorDiscount = (int) ($invoice->discount_amount ?? 0);
                    $newTotalDiscount = $priorDiscount + $discountAmount;
                    $newNetInvoiceAmount = max($verifiedPaidSelected, $grossOriginal - $newTotalDiscount);

                    $mergedReason = $effectiveDiscountReason;
                    if (!empty($invoice->discount_reason) && $invoice->discount_reason !== $effectiveDiscountReason) {
                        $mergedReason = mb_substr($invoice->discount_reason . '; ' . $effectiveDiscountReason, 0, 255);
                    }

                    $invoice->original_amount = $grossOriginal;
                    $invoice->discount_amount = $newTotalDiscount;
                    $invoice->discount_reason = $mergedReason;
                    $invoice->amount = $newNetInvoiceAmount;
                    $invoice->saveQuietly();
                }

                $invoices = Invoice::where('customer_id', $customer->id)
                    ->where('is_reseller_balance', false)
                    ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                    ->where('invoice_number', 'not like', 'INV-MIG-%')
                    ->orderBy('due_date')->orderBy('id')->lockForUpdate()->get()
                    ->sortByDesc(fn ($item) => $item->id === $invoice->id ? 1 : 0);

                if ($request->hasFile('proof_image')) {
                    $proofPath = $request->file('proof_image')->store('payment_proofs', 'public');
                }
                $paymentDate = $request->filled('payment_date')
                    ? \Carbon\Carbon::parse($request->input('payment_date'))->toDateString() : now()->toDateString();

                $remaining = $amount;
                $discountRecordedOnSelected = false;

                // Kasus Khusus: Diskon 100% pada invoice terpilih (sisa setelah diskon = Rp 0)
                if ($discountAmount > 0 && $netSelectedRemaining === 0) {
                    $before = $invoice->status;
                    $this->createPayment(
                        $invoice,
                        $customer,
                        $request,
                        $paymentDate,
                        0,
                        $proofPath,
                        false,
                        $discountAmount,
                        $effectiveDiscountReason,
                        $amount === 0 ? 'discount' : null
                    );
                    $invoice->update(['status' => 'paid']);
                    $discountRecordedOnSelected = true;

                    AuditLog::createLog(
                        'Pelunasan Tagihan (Diskon 100%)',
                        $invoice,
                        $before,
                        'paid',
                        'Tagihan #' . $invoice->invoice_number . ' dilunasi dengan Diskon 100% sebesar Rp '
                            . number_format($discountAmount, 0, ',', '.')
                            . ($effectiveDiscountReason ? " ({$effectiveDiscountReason})" : '')
                            . ' oleh ' . (auth()->user()?->name ?? 'Petugas')
                    );
                }

                foreach ($invoices as $item) {
                    if ($remaining <= 0) break;
                    if ($item->id === $invoice->id && $discountRecordedOnSelected) {
                        continue;
                    }
                    if ($item->id !== $invoice->id && $item->payments()->where('status', 'pending')->exists()) {
                        continue;
                    }
                    $itemVerifiedPaid = (int) round($item->payments()->where('status', 'verified')->sum('amount'));
                    $balance = (int) round($item->amount - $itemVerifiedPaid);
                    if ($balance <= 0) continue;

                    $allocated = min($balance, $remaining);
                    $before = $item->status;
                    $isSelectedItem = ($item->id === $invoice->id);
                    $itemDiscount = ($isSelectedItem && !$discountRecordedOnSelected) ? $discountAmount : 0;
                    $itemDiscountReason = $itemDiscount > 0 ? $effectiveDiscountReason : null;

                    $this->createPayment($item, $customer, $request, $paymentDate, $allocated, $proofPath, false, $itemDiscount, $itemDiscountReason);
                    if ($itemDiscount > 0) {
                        $discountRecordedOnSelected = true;
                    }

                    $paid = (int) round($item->payments()->where('status', 'verified')->sum('amount'));
                    $after = $paid >= (int) round($item->amount) ? 'paid' : 'partial';
                    $item->update(['status' => $after]);

                    $discountLogText = $itemDiscount > 0
                        ? ' + Diskon Rp ' . number_format($itemDiscount, 0, ',', '.') . ($itemDiscountReason ? " ({$itemDiscountReason})" : '')
                        : '';
                    AuditLog::createLog(
                        'Pembayaran Tagihan (' . ($after === 'paid' ? 'Lunas' : 'Sebagian') . ')',
                        $item,
                        $before,
                        $after,
                        'Pembayaran sebesar Rp ' . number_format($allocated, 0, ',', '.') . $discountLogText
                            . ' melalui ' . $request->input('method') . ' diproses oleh ' . (auth()->user()?->name ?? 'Petugas')
                    );
                    $remaining -= $allocated;
                }

                // Preserve intentional overpayments, but never allow retries of an already paid invoice.
                if ($remaining > 0) {
                    $this->createPayment($invoice, $customer, $request, $paymentDate, $remaining, $proofPath, true);
                    $invoice->update(['status' => 'paid']);
                }

                $action = $request->input('internet_action');
                if (in_array($action, ['on', 'off'], true)) {
                    $before = $customer->fresh()->status;
                    $state = $this->isolation->setConnectionForBilling($customer, $action === 'on', deferSync: true, exemptCurrentOverdue: $action === 'on');
                    $after = $customer->fresh()->status;
                    if ($before !== $after) {
                        AuditLog::createLog($action === 'on' ? 'Nyalakan Internet (Pembayaran)' : 'Matikan Internet (Pembayaran)',
                            $customer, $before, $after, 'Perubahan koneksi setelah pembayaran #' . $invoice->invoice_number . '; diproses di latar belakang.');
                    }
                } else {
                    $this->isolation->releaseAfterPayment($customer, deferSync: true);
                    $state = $this->isolation->connectionState($customer);
                }
                return ['duplicate' => false, 'connection' => $state, 'discount_applied' => $discountAmount];
            });
        } catch (Throwable $e) {
            // Only remove a new proof belonging to this rolled-back attempt.
            if ($proofPath) Storage::disk('public')->delete($proofPath);
            throw $e;
        }
    }

    private function createPayment(
        Invoice $invoice,
        Customer $customer,
        Request $request,
        string $date,
        int $amount,
        ?string $proof,
        bool $overpaid = false,
        int $discountAmount = 0,
        ?string $discountReason = null,
        ?string $methodOverride = null
    ): void {
        $notes = trim((string) ($request->input('notes') ?? ''));
        if ($discountAmount > 0) {
            $discTag = '[Diskon: Rp ' . number_format($discountAmount, 0, ',', '.') . ($discountReason ? ' - ' . $discountReason : '') . ']';
            $notes = $notes !== '' ? ($discTag . ' | ' . $notes) : $discTag;
        }
        if ($overpaid) {
            $notes = ($notes !== '' ? $notes . ' | ' : '') . 'Kelebihan Pembayaran (Overpaid)';
        }

        $payload = [
            'customer_id' => $customer->id,
            'payment_date' => $date,
            'amount' => $amount,
            'payment_method' => $methodOverride ?: $request->input('method'),
            'status' => 'verified',
            'notes' => $notes !== '' ? $notes : null,
            'proof_image' => $proof,
            'collected_by' => auth()->id(),
        ];
        if (\App\Models\Payment::hasDiscountColumns() && $discountAmount > 0) {
            $payload['discount_amount'] = $discountAmount;
            $payload['discount_reason'] = $discountReason;
        }
        if (\App\Models\Payment::hasInternetActionColumn() && in_array($request->input('internet_action'), ['on', 'off'], true)) {
            $payload['internet_action'] = $request->input('internet_action');
        }
        if (\App\Models\Payment::hasVerifiedColumns()) {
            $payload['verified_by'] = auth()->id();
            $payload['verified_at'] = now();
        }
        $invoice->payments()->create($payload);
    }
}
