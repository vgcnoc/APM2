<?php

namespace App\Console\Commands;

use App\Models\Router;
use App\Services\SnmpMonitoringService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class PollNocSnmp extends Command
{
    protected $signature = 'noc:poll-snmp';
    protected $description = 'Collect read-only SNMPv3 NOC telemetry in bounded parallel workers';

    public function handle(SnmpMonitoringService $monitor): int
    {
        if (!Schema::hasColumn('routers', 'noc_protocol')) return self::SUCCESS;
        // Exclude suspended/deleted partners; no API calls or router configuration changes.
        $routers = Router::withoutGlobalScopes()->with('nas')->where('noc_protocol', 'snmp')
            ->whereHas('nas')->whereHas('nas.company', fn ($query) => $query->where(fn ($scope) => $scope->where('status', 'active')->orWhere('is_holding', true)))->get();
        $count = $monitor->collect($routers);
        $this->info('SNMP NOC snapshots updated: '.$count);
        return self::SUCCESS;
    }
}
