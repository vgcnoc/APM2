<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Radius\RadAcct;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class BillingIsolationService
{
    public function __construct(private BillingIsolationSchedule $schedule, private RadiusService $radius) {}

    public function hasDueBalance(Customer $customer): bool
    {
        if (in_array($customer->service_status, ['gratis', 'free_home'], true)) return false;
        $settings = $this->schedule->settings();
        $now = now();
        $invoices = Invoice::where('customer_id', $customer->id)->where('is_reseller_balance', false)
            ->where('invoice_number', 'not like', 'INV-MIG-%')
            ->whereIn('status', ['unpaid', 'partial', 'overdue'])->whereNotNull('issued_date')
            ->withSum(['payments as verified_paid' => fn ($q) => $q->where('status', 'verified')], 'amount')->get();
        foreach ($invoices as $invoice) {
            if ((float) $invoice->amount <= (float) ($invoice->verified_paid ?? 0)) continue;
            if ($invoice->promise_date && $now->lte(\Carbon\CarbonImmutable::parse($invoice->promise_date->format('Y-m-d'), $this->schedule->timezone())->endOfDay())) continue;
            if ($this->schedule->deadline($invoice, $settings)->lte($now)) return true;
        }
        return false;
    }

    public function reconcile(Customer $customer): bool
    {
        return Cache::lock('customer:connection-access:'.$customer->id, 180)->get(function () use ($customer) {
            $sync = DB::transaction(function () use ($customer) {
                $customer = Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
                if (!in_array($customer->status, ['active', 'suspended'], true)) return null;
                $due = $this->hasDueBalance($customer);
                if ($customer->status === 'active' && $due) {
                    $customer->forceFill(['status' => 'suspended', 'billing_isolated_at' => now(), 'billing_isolation_pending' => true])->saveQuietly();
                    Log::info('[BILLING] Scheduled isolation reached', ['customer_id' => $customer->id]);
                } elseif ($customer->status === 'suspended' && $customer->billing_isolated_at && !$due && !$customer->suspend_start && !$customer->suspend_end) {
                    $customer->forceFill(['status' => 'active', 'billing_isolated_at' => null, 'billing_isolation_pending' => true])->saveQuietly();
                } elseif ($customer->status === 'suspended' && $customer->suspend_end && \Carbon\Carbon::parse($customer->suspend_end)->endOfDay()->isPast()) {
                    if (!$due) {
                        $customer->forceFill([
                            'status' => 'active',
                            'suspend_start' => null,
                            'suspend_end' => null,
                            'billing_isolated_at' => null,
                            'billing_isolation_pending' => true,
                        ])->saveQuietly();
                        Log::info('[BILLING] Cuti stop sementara ended, auto resumed to active', ['customer_id' => $customer->id]);
                    } else {
                        $customer->forceFill([
                            'suspend_start' => null,
                            'suspend_end' => null,
                            'billing_isolated_at' => now(),
                            'billing_isolation_pending' => true,
                        ])->saveQuietly();
                        Log::info('[BILLING] Cuti stop sementara ended with due balance, transitioned to isolated', ['customer_id' => $customer->id]);
                    }
                }
                return $customer->billing_isolation_pending ? $customer : null;
            });
            if (!$sync) return false;
            $this->syncConnection($sync);
            return true;
        }) ?: false;
    }

    public function releaseAfterPayment(Customer $customer): void
    {
        DB::transaction(function () use ($customer) {
            $customer = Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            if ($customer->status !== 'suspended') return;
            // Suspensi otomatis atau isolir manual tanpa batas akhir diaktifkan kembali jika seluruh tunggakan sudah lunas.
            // Jika ada tanggal batas akhir cuti/stop sementara (suspend_end) di masa depan, tetap ditangguhkan.
            $hasFutureEnd = $customer->suspend_end && \Carbon\Carbon::parse($customer->suspend_end)->isFuture();
            if ($hasFutureEnd || $this->hasDueBalance($customer)) return;
            $customer->forceFill(['status' => 'active', 'suspend_start' => null, 'suspend_end' => null,
                'billing_isolated_at' => null, 'billing_isolation_pending' => true])->saveQuietly();
            // Never reopen access for a payment transaction that may still roll back.
            DB::afterCommit(fn () => $this->reconcile($customer));
        });
    }

    /** Persist the requested billing state before networking; failed syncs remain retryable. */
    public function setConnectionForBilling(Customer $customer, bool $enabled): array
    {
        try {
            return Cache::lock('customer:connection-access:'.$customer->id, 180)->block(3, function () use ($customer, $enabled) {
                $target = DB::transaction(function () use ($customer, $enabled) {
                    $target = Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
                    if (!in_array($target->status, ['active', 'suspended'], true)) return null;
                    $changes = [
                        'status' => $enabled ? 'active' : 'suspended',
                        'suspend_start' => $enabled ? null : now()->toDateString(),
                        'billing_isolation_pending' => true,
                    ];
                    if ($enabled) {
                        $changes['suspend_end'] = null;
                        $changes['billing_isolated_at'] = null;
                    }
                    // Avoid observer syncs before pending state is durably recorded.
                    $target->forceFill($changes)->saveQuietly();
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
                    $disconnected = $this->radius->disconnect($username);
                    if (!$disconnected && RadAcct::online()->fresh()->where('username', $username)->exists()) throw new RuntimeException('Active session disconnect not acknowledged');
                }
            }
            $customer->forceFill(['billing_isolation_pending' => false])->saveQuietly();
        } catch (Throwable $e) {
            Log::warning('[BILLING] Connection sync pending; scheduler will retry', ['customer_id' => $customer->id]);
        }
    }
}
