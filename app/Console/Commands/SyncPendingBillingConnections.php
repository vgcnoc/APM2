<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Services\BillingIsolationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SyncPendingBillingConnections extends Command
{
    protected $signature = 'billing:sync-pending {--limit=20 : Maximum customers per pass} {--dry-run : Count pending customers without networking or writes}';
    protected $description = 'Process durable billing connection changes outside payment HTTP requests.';

    public function handle(BillingIsolationService $isolation): int
    {
        $pending = fn () => Customer::notPureReseller()->whereIn('status', ['active', 'suspended'])->where('billing_isolation_pending', true);
        if ($this->option('dry-run')) {
            $this->info('Pending billing connections: '.$pending()->count());
            return self::SUCCESS;
        }
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)
            && (int) DB::selectOne('SELECT @@read_only AS standby')->standby === 1) {
            $this->warn('Read-only standby: connection synchronization is disabled.');
            return self::SUCCESS;
        }
        if (Cache::get('billing:isolation:deploying')) return self::SUCCESS;
        $lock = Cache::lock('billing:pending-sync:worker', 1800);
        if (!$lock->get()) return self::SUCCESS;
        try {
            $limit = max(1, min(100, (int) $this->option('limit')));
            $cursor = (int) Cache::get('billing:pending-sync:cursor', 0);
            $ids = $pending()->where('id', '>', $cursor)->orderBy('id')->limit($limit)->pluck('id');
            if ($ids->count() < $limit) {
                $ids = $ids->merge($pending()->where('id', '<=', $cursor)->orderBy('id')->limit($limit-$ids->count())->pluck('id'));
            }
            foreach ($ids as $id) {
                // Rotate before networking: one unreachable customer must not starve later customers.
                Cache::forever('billing:pending-sync:cursor', $id);
                $customer = $pending()->find($id);
                if ($customer) $isolation->reconcile($customer);
            }
            $this->info('Pending customers attempted: '.$ids->count());
        } finally {
            $lock->release();
        }
        return self::SUCCESS;
    }
}
