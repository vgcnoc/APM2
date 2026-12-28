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
        $amount = (int) round($request->input('amount'));
        $fingerprint = hash('sha256', json_encode([
            'invoice_id' => $invoice->id,
            'amount' => $amount,
            'method' => $request->input('method'),
            'payment_date' => $request->input('payment_date'),
            'notes' => $request->input('notes'),
            'internet_action' => $request->input('internet_action'),
            'proof' => $request->hasFile('proof_image') ? hash_file('sha256', $request->file('proof_image')->getRealPath()) : null,
        ], JSON_THROW_ON_ERROR));

        try {
            return DB::transaction(function () use ($request, $invoice, $amount, $fingerprint, &$proofPath) {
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
                        return ['duplicate' => true, 'connection' => null];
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

                $selectedRemaining = (int) round($invoice->amount - $invoice->payments()->where('status', 'verified')->sum('amount'));
                if (!in_array($invoice->status, ['unpaid', 'partial', 'overdue'], true) || $selectedRemaining <= 0
                    || str_starts_with((string) $invoice->invoice_number, 'INV-MIG-')) {
                    throw ValidationException::withMessages(['amount' => 'Invoice ini sudah lunas atau tidak dapat dibayar. Muat ulang data; jangan ulangi pembayaran.']);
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
                foreach ($invoices as $item) {
                    if ($remaining <= 0) break;
                    if ($item->id !== $invoice->id && $item->payments()->where('status', 'pending')->exists()) {
                        continue;
                    }
                    $balance = (int) round($item->amount - $item->payments()->where('status', 'verified')->sum('amount'));
                    if ($balance <= 0) continue;
                    $allocated = min($balance, $remaining);
                    $before = $item->status;
                    $this->createPayment($item, $customer, $request, $paymentDate, $allocated, $proofPath);
                    $paid = (int) round($item->payments()->where('status', 'verified')->sum('amount'));
                    $after = $paid >= (int) round($item->amount) ? 'paid' : 'partial';
                    $item->update(['status' => $after]);
                    AuditLog::createLog('Pembayaran Tagihan ('.($after === 'paid' ? 'Lunas' : 'Sebagian').')', $item, $before, $after,
                        'Pembayaran sebesar Rp '.number_format($allocated, 0, ',', '.').' melalui '.$request->input('method').' diproses oleh '.(auth()->user()?->name ?? 'Petugas'));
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
                            $customer, $before, $after, 'Perubahan koneksi setelah pembayaran #'.$invoice->invoice_number.'; diproses di latar belakang.');
                    }
                } else {
                    $this->isolation->releaseAfterPayment($customer, deferSync: true);
                    $state = $this->isolation->connectionState($customer);
                }
                return ['duplicate' => false, 'connection' => $state];
            });
        } catch (Throwable $e) {
            // Only remove a new proof belonging to this rolled-back attempt.
            if ($proofPath) Storage::disk('public')->delete($proofPath);
            throw $e;
        }
    }

    private function createPayment(Invoice $invoice, Customer $customer, Request $request, string $date, int $amount, ?string $proof, bool $overpaid = false): void
    {
        $notes = $request->input('notes');
        if ($overpaid) $notes = ($notes ? $notes.' | ' : '').'Kelebihan Pembayaran (Overpaid)';
        $payload = [
            'customer_id' => $customer->id, 'payment_date' => $date, 'amount' => $amount,
            'payment_method' => $request->input('method'), 'status' => 'verified',
            'notes' => $notes, 'proof_image' => $proof, 'collected_by' => auth()->id(),
        ];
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
