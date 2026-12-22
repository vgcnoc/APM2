<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Radius\RadAcct;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

class BillingIsolationService
{
    public function __construct(private BillingIsolationSchedule $schedule, private RadiusService $radius) {}

    private function hasManualActiveColumn(): bool
    {
        return Schema::hasColumn('customers', 'billing_manual_active_at');
    }

    public function hasDueBalance(Customer $customer, bool $respectOverrides = true): bool
    {
        if (in_array($customer->service_status, ['gratis', 'free_home'], true)) return false;
        $settings = $this->schedule->settings($customer->company_id ?: null);
        $now = now();
        $manualActiveAt = $respectOverrides && $this->hasManualActiveColumn() && $customer->billing_manual_active_at
            ? \Carbon\CarbonImmutable::parse($customer->billing_manual_active_at)
            : null;
        $invoices = Invoice::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->where(fn ($q) => $q->where('is_reseller_balance', false)->orWhereNull('is_reseller_balance'))
            ->where(fn ($q) => $q->whereNull('invoice_number')->orWhere('invoice_number', 'not like', 'INV-MIG-%'))
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->whereNotNull('issued_date')
            ->withSum(['payments as verified_paid' => fn ($q) => $q->withoutGlobalScopes()->where('status', 'verified')], 'amount')
            ->get();

        // Jika pelanggan memiliki janji bayar aktif di salah satu invoice terbuka (masa berlaku >= sekarang),
        // gunakan tanggal janji bayar paling jauh sebagai perlindungan menyeluruh agar tagihan bulan lain
        // tidak memicu isolir mendadak selama periode janji bayar yang disetujui petugas masih berlaku.
        $activePromiseDeadline = null;
        if ($respectOverrides) {
            foreach ($invoices as $inv) {
                if ((float) $inv->amount <= (float) ($inv->verified_paid ?? 0)) continue;
                if ($inv->promise_date) {
                    $pEnd = \Carbon\CarbonImmutable::parse($inv->promise_date->format('Y-m-d'), $this->schedule->timezone())->endOfDay();
                    if ($now->lte($pEnd) && ($activePromiseDeadline === null || $pEnd->gt($activePromiseDeadline))) {
                        $activePromiseDeadline = $pEnd;
                    }
                }
            }
        }

        foreach ($invoices as $invoice) {
            if ((float) $invoice->amount <= (float) ($invoice->verified_paid ?? 0)) continue;
            if ($respectOverrides && $activePromiseDeadline && $now->lte($activePromiseDeadline)) continue;
            if ($respectOverrides && $invoice->promise_date && $now->lte(\Carbon\CarbonImmutable::parse($invoice->promise_date->format('Y-m-d'), $this->schedule->timezone())->endOfDay())) continue;
            $deadline = $this->schedule->deadline($invoice, $settings);
            if ($manualActiveAt && $deadline->lte($manualActiveAt)) continue;
            if ($deadline->lte($now)) return true;
        }
        return false;
    }

    /**
     * Apakah pelanggan masih memiliki invoice terbuka yang dilindungi oleh billing_manual_active_at.
     */
    private function hasOpenInvoicesCoveredByManualActive(Customer $customer): bool
    {
        if (!$this->hasManualActiveColumn() || !$customer->billing_manual_active_at) {
            return false;
        }
        $settings = $this->schedule->settings($customer->company_id ?: null);
        $manualActiveAt = \Carbon\CarbonImmutable::parse($customer->billing_manual_active_at);
        $invoices = Invoice::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->where(fn ($q) => $q->where('is_reseller_balance', false)->orWhereNull('is_reseller_balance'))
            ->where(fn ($q) => $q->whereNull('invoice_number')->orWhere('invoice_number', 'not like', 'INV-MIG-%'))
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->whereNotNull('issued_date')
            ->withSum(['payments as verified_paid' => fn ($q) => $q->withoutGlobalScopes()->where('status', 'verified')], 'amount')
            ->get();

        foreach ($invoices as $invoice) {
            if ((float) $invoice->amount <= (float) ($invoice->verified_paid ?? 0)) continue;
            $deadline = $this->schedule->deadline($invoice, $settings);
            if ($deadline->lte($manualActiveAt)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Hitung batas waktu pembebasan isolir manual agar mencakup seluruh invoice terbuka saat ini
     * (termasuk jika bayar sebagian + nyalakan internet dilakukan sebelum tanggal isolir bulan berjalan),
     * tanpa membebaskan invoice baru yang terbit di bulan-bulan berikutnya.
     */
    private function resolveManualActiveUntil(Customer $customer): \Carbon\CarbonImmutable
    {
        $now = \Carbon\CarbonImmutable::now();
        $settings = $this->schedule->settings($customer->company_id ?: null);
        $until = $now;

        $openInvoices = Invoice::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->where(fn ($q) => $q->where('is_reseller_balance', false)->orWhereNull('is_reseller_balance'))
            ->where(fn ($q) => $q->whereNull('invoice_number')->orWhere('invoice_number', 'not like', 'INV-MIG-%'))
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])
            ->whereNotNull('issued_date')
            ->withSum(['payments as verified_paid' => fn ($q) => $q->withoutGlobalScopes()->where('status', 'verified')], 'amount')
            ->get();

        foreach ($openInvoices as $inv) {
            if ((float) $inv->amount <= (float) ($inv->verified_paid ?? 0)) continue;
            $deadline = $this->schedule->deadline($inv, $settings);
            if ($deadline->gt($until)) {
                $until = $deadline;
            }
        }

        return $until;
    }

    /**
     * Sinkronkan tanggal janji bayar ke seluruh invoice terbuka milik pelanggan yang belum memiliki
     * janji bayar atau tanggal janjinya lebih awal, agar tagihan bulan sebelumnya tidak memicu auto-isolir.
     */
    public function syncPromiseDateAcrossOpenInvoices(Customer $customer, ?string $promiseDate, ?array $extraFields = null): int
    {
        $query = Invoice::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->where(fn ($q) => $q->where('is_reseller_balance', false)->orWhereNull('is_reseller_balance'))
            ->where(fn ($q) => $q->whereNull('invoice_number')->orWhere('invoice_number', 'not like', 'INV-MIG-%'))
            ->whereIn('status', ['unpaid', 'partial', 'overdue']);

        if (empty($promiseDate)) {
            return 0;
        }

        $targetDate = \Carbon\Carbon::parse($promiseDate)->toDateString();
        $updated = 0;

        foreach ($query->get() as $inv) {
            $currentPromise = $inv->promise_date ? $inv->promise_date->format('Y-m-d') : null;
            if ($currentPromise === null || $currentPromise < $targetDate) {
                $payload = ['promise_date' => $targetDate];
                if (!empty($extraFields)) {
                    $payload = array_merge($payload, $extraFields);
                }
                $inv->forceFill($payload)->saveQuietly();
                $updated++;
            }
        }

        return $updated;
    }

    public function reconcile(Customer $customer): bool
    {
        return Cache::lock('customer:connection-access:'.$customer->id, 180)->get(function () use ($customer) {
            $sync = DB::transaction(function () use ($customer) {
                $customer = Customer::withoutGlobalScopes()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
                if (!in_array($customer->status, ['active', 'suspended'], true)) return null;
                $due = $this->hasDueBalance($customer);
                $unpaidPastDeadline = $this->hasDueBalance($customer, respectOverrides: false);
                $hasManualActiveCol = $this->hasManualActiveColumn();
                if ($customer->status === 'active' && !empty($customer->suspend_start) && !empty($customer->suspend_end)
                    && app(CutiBillingService::class)->activateScheduledCutiIfDue($customer)) {
                    Log::info('[BILLING] Scheduled Stop Sementara (Cuti) activated', ['customer_id' => $customer->id]);
                } elseif ($customer->status === 'active' && $due) {
                    $changes = ['status' => 'suspended', 'billing_isolated_at' => now(), 'billing_isolation_pending' => true];
                    if ($hasManualActiveCol) $changes['billing_manual_active_at'] = null;
                    $customer->forceFill($changes)->saveQuietly();
                    Log::info('[BILLING] Scheduled isolation reached', ['customer_id' => $customer->id]);
                } elseif ($customer->status === 'suspended' && $customer->billing_isolated_at && !$due && !$unpaidPastDeadline && !$customer->suspend_start && !$customer->suspend_end) {
                    $changes = ['status' => 'active', 'billing_isolated_at' => null, 'billing_isolation_pending' => true];
                    if ($hasManualActiveCol) $changes['billing_manual_active_at'] = null;
                    $customer->forceFill($changes)->saveQuietly();
                } elseif ($customer->status === 'suspended' && $customer->suspend_end && \Carbon\Carbon::parse($customer->suspend_end->format('Y-m-d'), $this->schedule->timezone())->endOfDay()->isPast()) {
                    app(CutiBillingService::class)->resumeFromCuti(
                        $customer,
                        now($this->schedule->timezone()),
                        null,
                        false,
                        true,
                    );
                    $customer->refresh();
                    Log::info('[BILLING] Cuti stop sementara ended, auto resumed with grace isolation date', ['customer_id' => $customer->id]);
                } elseif ($customer->status === 'active' && !$unpaidPastDeadline && $hasManualActiveCol && $customer->billing_manual_active_at && !$this->hasOpenInvoicesCoveredByManualActive($customer)) {
                    $customer->forceFill(['billing_manual_active_at' => null])->saveQuietly();
                }
                return $customer->billing_isolation_pending ? $customer : null;
            });
            if (!$sync) return false;
            $this->syncConnection($sync);
            return true;
        }) ?: false;
    }

    public function releaseAfterPayment(Customer $customer, bool $deferSync = false): void
    {
        DB::transaction(function () use ($customer, $deferSync) {
            $customer = Customer::withoutGlobalScopes()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $hasManualActiveCol = $this->hasManualActiveColumn();
            if ($customer->status === 'active') {
                if ($hasManualActiveCol && $customer->billing_manual_active_at && !$this->hasDueBalance($customer, respectOverrides: false) && !$this->hasOpenInvoicesCoveredByManualActive($customer)) {
                    $customer->forceFill(['billing_manual_active_at' => null])->saveQuietly();
                }
                return;
            }
            if ($customer->status !== 'suspended') return;
            if ($customer->connection_disabled || $customer->service_status === 'isolir') return;
            // Suspensi otomatis atau isolir manual tanpa batas akhir diaktifkan kembali jika seluruh tunggakan sudah lunas.
            // Jika ada tanggal batas akhir cuti/stop sementara (suspend_end) hingga hari ini atau masa depan, tetap ditangguhkan.
            if ($customer->isOnActiveCuti() || $this->hasDueBalance($customer, respectOverrides: false)) return;
            $changes = ['status' => 'active', 'suspend_start' => null, 'suspend_end' => null,
                'billing_isolated_at' => null, 'billing_isolation_pending' => true];
            if ($hasManualActiveCol) $changes['billing_manual_active_at'] = null;
            $customer->forceFill($changes)->saveQuietly();
            // Never reopen access for a payment transaction that may still roll back.
            if (!$deferSync) DB::afterCommit(fn () => $this->reconcile($customer));
        });
    }

    /** Persist the requested billing state before networking; failed syncs remain retryable. */
    public function setConnectionForBilling(Customer $customer, bool $enabled, bool $deferSync = false, bool $exemptCurrentOverdue = false): array
    {
        $buildChanges = function (Customer $target) use ($enabled, $exemptCurrentOverdue): array {
            $hasDue = !$enabled && $this->hasDueBalance($target, respectOverrides: false);
            $changes = [
                'status' => $enabled ? 'active' : 'suspended',
                'suspend_start' => null,
                'suspend_end' => null,
                // Jika dimatikan secara eksplisit padahal tidak ada tunggakan jatuh tempo, set billing_isolated_at = null
                // agar reconcile() tidak membatalkan keputusan "Matikan Internet" petugas.
                'billing_isolated_at' => $enabled ? null : ($hasDue ? ($target->billing_isolated_at ?? now()) : null),
                'billing_isolation_pending' => true,
            ];
            if ($enabled && $target->service_status === 'isolir') {
                // Jika petugas secara eksplisit menyalakan internet (pembayaran/buka isolir),
                // bersihkan flag legacy service_status='isolir' agar RADIUS tidak tetap memasukkan user ke grup isolir.
                $changes['service_status'] = 'berbayar';
            }
            if ($this->hasManualActiveColumn()) {
                $changes['billing_manual_active_at'] = ($enabled && $exemptCurrentOverdue)
                    ? $this->resolveManualActiveUntil($target)
                    : null;
            }
            return $changes;
        };

        if ($deferSync) {
            // The pending flag is the durable outbox. A background worker performs network I/O.
            // Do not wait on the network worker's cache lock while recording a payment.
            $targetId = $customer->id;
            DB::transaction(function () use ($customer, $buildChanges) {
                $target = Customer::withoutGlobalScopes()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
                if (!in_array($target->status, ['active', 'suspended'], true)) return;
                $target->forceFill($buildChanges($target))->saveQuietly();
            });
            // Coba sinkronkan tepat setelah HTTP response selesai dikirim agar internet langsung menyala,
            // namun tetap dilindungi oleh flag billing_isolation_pending + cron billing:sync-pending jika gagal.
            app()->terminating(function () use ($targetId) {
                try {
                    $fresh = Customer::withoutGlobalScopes()->find($targetId);
                    if ($fresh && $fresh->billing_isolation_pending) {
                        $this->reconcile($fresh);
                    }
                } catch (Throwable $e) {
                    Log::warning('[BILLING] Deferred terminating sync failed; scheduler will retry', [
                        'customer_id' => $targetId,
                        'error' => $e->getMessage(),
                    ]);
                }
            });
            return $this->connectionState($customer);
        }
        try {
            return Cache::lock('customer:connection-access:'.$customer->id, 180)->block(3, function () use ($customer, $buildChanges) {
                $target = DB::transaction(function () use ($customer, $buildChanges) {
                    $target = Customer::withoutGlobalScopes()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
                    if (!in_array($target->status, ['active', 'suspended'], true)) return null;
                    // Avoid observer syncs before pending state is durably recorded.
                    $target->forceFill($buildChanges($target))->saveQuietly();
                    return $target;
                });
                if (!$target) return ['state' => 'unchanged', 'pending' => false];
                if (DB::transactionLevel() > 0) {
                    DB::afterCommit(fn () => $this->reconcile($target));
                } else {
                    $this->syncConnection($target);
                }
                return $this->connectionState($target);
            });
        } catch (LockTimeoutException $e) {
            // No desired-state write happened: do not claim this action was queued.
            return ['state' => 'busy', 'pending' => false];
        }
    }

    public function connectionState(Customer $customer): array
    {
        $customer->refresh();
        $pending = (bool) $customer->billing_isolation_pending;
        if ($customer->connection_disabled || $customer->service_status === 'isolir') {
            return ['state' => 'blocked', 'pending' => $pending];
        }
        if ($pending) return ['state' => 'pending', 'pending' => true];
        return ['state' => match ($customer->status) {
            'active' => 'enabled',
            'suspended' => 'isolated',
            default => 'unchanged',
        }, 'pending' => false];
    }

    private function syncConnection(Customer $customer): void
    {
        try {
            $customer->refresh();
            $customer->load('onts', 'ont', 'package');
            $expected = [];
            foreach (['status', 'service_status', 'connection_disabled', 'package_id', 'suspend_start', 'suspend_end', 'billing_isolated_at'] as $field) {
                $expected[$field] = $customer->getRawOriginal($field);
            }
            $usernames = $customer->onts->flatMap(fn ($ont) => array_filter([$ont->pppoe_user, $ont->hotspot_user]))->unique();
            if ($usernames->isNotEmpty() && !$this->radius->enabled()) throw new RuntimeException('RADIUS integration is disabled');
            if ($this->radius->enabled()) {
                $this->radius->syncIsolirGroup();
                foreach ($customer->onts as $ont) {
                    $copy = clone $customer;
                    $copy->setRelation('ont', $ont);
                    $this->radius->syncCustomer($copy);
                }
                foreach ($usernames as $username) {
                    $disconnected = $this->radius->disconnectKnownSessions($username);
                    if (!$disconnected && RadAcct::online()->fresh()->where('username', $username)->exists()) throw new RuntimeException('Active session disconnect not acknowledged');
                }
            }
            // A newer payment/manual action may change the desired state while networking runs.
            // Never acknowledge that newer state using an older router result.
            $ack = Customer::withoutGlobalScopes()->whereKey($customer->id);
            foreach ($expected as $field => $value) $ack->where($field, $value);
            $ack->update(['billing_isolation_pending' => false]);
        } catch (Throwable $e) {
            Log::warning('[BILLING] Connection sync pending; scheduler will retry', [
                'customer_id' => $customer->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
