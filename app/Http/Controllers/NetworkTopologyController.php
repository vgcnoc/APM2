<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\Olt;
use App\Services\DataScopeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class NetworkTopologyController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $areaId = $request->input('area_id');

        $companyKey = session('active_company_id') ?: ($user?->company_id ?: 'default');
        $scopeKey = ($user && !$user->hasRole('admin') && !$user->can('network_data_view_all'))
            ? ('u' . $user->id)
            : 'all';
        $cacheKey = "network_topology_v2_c{$companyKey}_{$scopeKey}_a" . ($areaId ?: 'all');

        if (!$request->boolean('refresh') && \Illuminate\Support\Facades\Cache::has($cacheKey)) {
            return Inertia::render('Infrastructure/Topology/Index', \Illuminate\Support\Facades\Cache::get($cacheKey));
        }

        $odpRelations = [
            'parent:id,name,parent_odp_id',
            'children:id,name,parent_odp_id',
            'area:id,name',
            'ports' => fn ($portq) => $portq->select('id', 'odp_id', 'port_number', 'status')->orderBy('port_number'),
            'ports.ont:id,serial_number,brand,model,rx_power,tx_power,status,wifi_ssid,ip_login,customer_id,odp_port_id,odp_id',
            'ports.ont.customer' => fn ($cq) => $cq->select('id', 'name', 'customer_code', 'phone', 'address', 'status', 'package_id'),
            'ports.ont.customer.package:id,name',
        ];

        $hasDirectOdpOlt = Schema::hasColumn('odps', 'olt_id');
        $oltWith = [
            'area:id,name',
            'areas:id,name',
            'pons' => fn ($pq) => $pq->select('id', 'olt_id', 'port_number', 'name', 'capacity', 'status')->orderBy('port_number'),
            'pons.odcs' => fn ($oq) => $oq->select('id', 'name', 'olt_id', 'pon_id', 'pon_port', 'area_id', 'parent_odc_id', 'splitter_ratio', 'capacity', 'status', 'type', 'is_split')
                ->orderByRaw('COALESCE(parent_odc_id, id) ASC, CASE WHEN parent_odc_id IS NULL THEN 0 ELSE 1 END ASC, id ASC'),
            'pons.odcs.parent:id,name,parent_odc_id',
            'pons.odcs.children:id,name,parent_odc_id',
            'pons.odcs.area:id,name',
            'pons.odcs.odps' => fn ($odpq) => $odpq->select('id', 'name', 'odc_id', 'area_id', 'parent_odp_id', 'total_ports', 'used_ports', 'status', 'type', 'is_split', 'latitude', 'longitude')
                ->orderByRaw('COALESCE(parent_odp_id, id) ASC, CASE WHEN parent_odp_id IS NULL THEN 0 ELSE 1 END ASC, id ASC'),
            'pons.odcs.odps.parent:id,name,parent_odp_id',
            'pons.odcs.odps.children:id,name,parent_odp_id',
            'pons.odcs.odps.area:id,name',
            'pons.odcs.odps.ports' => fn ($portq) => $portq->select('id', 'odp_id', 'port_number', 'status')->orderBy('port_number'),
            'pons.odcs.odps.ports.ont:id,serial_number,brand,model,rx_power,tx_power,status,wifi_ssid,ip_login,customer_id,odp_port_id,odp_id',
            'pons.odcs.odps.ports.ont.customer' => fn ($cq) => $cq->select('id', 'name', 'customer_code', 'phone', 'address', 'status', 'package_id'),
            'pons.odcs.odps.ports.ont.customer.package:id,name',
        ];
        if ($hasDirectOdpOlt) {
            $oltWith['directOdps'] = fn ($dq) => $dq->select('id', 'name', 'odc_id', 'olt_id', 'pon_port', 'area_id', 'parent_odp_id', 'total_ports', 'used_ports', 'status', 'type', 'is_split', 'latitude', 'longitude')
                ->with($odpRelations)
                ->orderBy('pon_port')
                ->orderBy('id');
        }

        $query = Olt::with($oltWith);
        DataScopeService::applyOltScope($query, $user);

        if ($areaId) {
            $query->where(function ($areaQuery) use ($areaId) {
                $areaQuery->where('area_id', $areaId)
                    ->orWhereHas('areas', fn ($areasQuery) => $areasQuery->where('areas.id', $areaId));
            });
        }

        $olts = $query->get();

        // ODC Mandiri (tanpa OLT) untuk alur fleksibel Mitra
        $standaloneOdcQuery = Odc::whereNull('olt_id')->with([
            'parent:id,name,parent_odc_id',
            'children:id,name,parent_odc_id',
            'area:id,name',
            'odps' => fn ($odpq) => $odpq->select('id', 'name', 'odc_id', 'area_id', 'parent_odp_id', 'total_ports', 'used_ports', 'status', 'type', 'is_split', 'latitude', 'longitude')
                ->with($odpRelations)
                ->orderByRaw('COALESCE(parent_odp_id, id) ASC, CASE WHEN parent_odp_id IS NULL THEN 0 ELSE 1 END ASC, id ASC'),
        ])->orderBy('name');
        DataScopeService::applyOdcScope($standaloneOdcQuery, $user);
        if ($areaId) {
            $standaloneOdcQuery->where('area_id', $areaId);
        }
        $standaloneOdcs = $standaloneOdcQuery->get();

        // ODP Mandiri (tanpa ODC maupun OLT) untuk alur fleksibel Mitra
        $standaloneOdpQuery = Odp::whereNull('odc_id')
            ->when($hasDirectOdpOlt, fn ($q) => $q->whereNull('olt_id'))
            ->with($odpRelations)
            ->orderByRaw('COALESCE(parent_odp_id, id) ASC, CASE WHEN parent_odp_id IS NULL THEN 0 ELSE 1 END ASC, id ASC');
        DataScopeService::applyOdpScope($standaloneOdpQuery, $user);
        if ($areaId) {
            $standaloneOdpQuery->where('area_id', $areaId);
        }
        $standaloneOdps = $standaloneOdpQuery->get();

        $areas = DataScopeService::getScopedAreas($user, 'topology');

        $totalOlts = $olts->count();
        $activeOlts = $olts->where('status', 'active')->count();
        $totalPons = 0;
        $totalOdcs = 0;
        $splitIndukOdcs = 0;
        $splitLanjutanOdcs = 0;
        $totalOdps = 0;
        $splitIndukOdps = 0;
        $splitLanjutanOdps = 0;
        $totalPorts = 0;
        $usedPorts = 0;
        $connectedCustomers = 0;

        $countOdpStats = function ($odp) use (&$totalOdps, &$splitIndukOdps, &$splitLanjutanOdps, &$totalPorts, &$usedPorts, &$connectedCustomers) {
            $totalOdps++;
            if (!empty($odp->parent_odp_id)) {
                $splitLanjutanOdps++;
            } elseif ($odp->children && $odp->children->isNotEmpty()) {
                $splitIndukOdps++;
            }
            $totalPorts += (int) ($odp->total_ports ?? 0);
            $usedPorts += (int) ($odp->used_ports ?? 0);
            if ($odp->ports) {
                foreach ($odp->ports as $port) {
                    if ($port->ont) {
                        $port->ont->setAppends([]);
                        if ($port->ont->customer) {
                            $port->ont->customer->setAppends([]);
                            $connectedCustomers++;
                        }
                    }
                }
            }
        };

        $countOdcStats = function ($odc) use (&$totalOdcs, &$splitIndukOdcs, &$splitLanjutanOdcs, $countOdpStats) {
            $totalOdcs++;
            if (!empty($odc->parent_odc_id)) {
                $splitLanjutanOdcs++;
            } elseif ($odc->children && $odc->children->isNotEmpty()) {
                $splitIndukOdcs++;
            }
            if ($odc->odps) {
                foreach ($odc->odps as $odp) {
                    $countOdpStats($odp);
                }
            }
        };

        foreach ($olts as $olt) {
            if ($olt->pons) {
                $totalPons += $olt->pons->count();
                foreach ($olt->pons as $pon) {
                    if ($pon->odcs) {
                        foreach ($pon->odcs as $odc) {
                            $countOdcStats($odc);
                        }
                    }
                }
            }
            if ($hasDirectOdpOlt && $olt->directOdps) {
                foreach ($olt->directOdps as $directOdp) {
                    $countOdpStats($directOdp);
                }
            }
        }
        foreach ($standaloneOdcs as $sOdc) {
            $countOdcStats($sOdc);
        }
        foreach ($standaloneOdps as $sOdp) {
            $countOdpStats($sOdp);
        }

        $availablePorts = max(0, $totalPorts - $usedPorts);
        $utilizationRate = $totalPorts > 0 ? round(($usedPorts / $totalPorts) * 100, 1) : 0;

        $stats = [
            'total_olts' => $totalOlts,
            'active_olts' => $activeOlts,
            'total_pons' => $totalPons,
            'total_odcs' => $totalOdcs,
            'split_induk_odcs' => $splitIndukOdcs,
            'split_lanjutan_odcs' => $splitLanjutanOdcs,
            'total_odps' => $totalOdps,
            'split_induk_odps' => $splitIndukOdps,
            'split_lanjutan_odps' => $splitLanjutanOdps,
            'total_ports' => $totalPorts,
            'used_ports' => $usedPorts,
            'available_ports' => $availablePorts,
            'utilization_rate' => $utilizationRate,
            'connected_customers' => $connectedCustomers,
        ];

        $payload = [
            'olts' => $olts->toArray(),
            'standaloneOdcs' => $standaloneOdcs->toArray(),
            'standaloneOdps' => $standaloneOdps->toArray(),
            'areas' => $areas instanceof \Illuminate\Support\Collection ? $areas->toArray() : $areas,
            'filters' => $request->only('area_id'),
            'stats' => $stats,
        ];
        \Illuminate\Support\Facades\Cache::put($cacheKey, $payload, 60);

        return Inertia::render('Infrastructure/Topology/Index', $payload);
    }
}
