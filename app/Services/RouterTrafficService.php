<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Customer;
use App\Models\Radius\Nas;
use App\Models\Radius\RadAcct;
use App\Models\Router;
use App\Models\Voucher;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

class RouterTrafficService
{
    /** @var array<int, int> */
    protected array $preloadedPorts = [];

    /** Null allowed IDs means unrestricted within active company; an empty list deliberately means no NAS. */
    public function getRealTraffic($nasId = null, ?array $allowedNasIds = null, bool $forceRefresh = false, ?int $maxFreshSeconds = null): array
    {
        $query = Nas::forCurrentCompany()->orderBy('id');
        if ($allowedNasIds !== null) $query->whereIn('id', $allowedNasIds ?: [0]);
        if (is_numeric($nasId)) $query->where('id', (int) $nasId);
        elseif (!in_array($nasId, [null, '', 'all'], true)) $query->whereRaw('1 = 0');
        $nases = $query->get();

        if ($nases->isEmpty()) {
            return [
                'download_mbps' => null,
                'upload_mbps' => null,
                'total_mbps' => null,
                'peak_mbps_today' => null,
                'download_gb_today' => null,
                'upload_gb_today' => null,
                'total_gb_today' => null,
                'daily_usage_status' => 'unavailable',
                'history' => [],
                'source_type' => 'unavailable',
                'source_label' => 'Belum ada router NAS terdaftar pada perusahaan/area ini.',
                'data_available' => false,
                'coverage' => 'unavailable',
                'measured_nas_ids' => [],
                'online_nas_ids' => [],
                'selected_nas_count' => 0,
                'router_online' => false,
                'active_ppp_users' => [],
                'active_hotspot_users' => [],
            ];
        }
        $routers = Router::whereIn('nas_id', $nases->pluck('id'))->get()->keyBy('nas_id');
        $this->preloadedPorts = $routers->pluck('api_port', 'nas_id')->all();
        $snmpNases = $nases->filter(fn ($nas) => ($routers->get($nas->id)?->noc_protocol ?? 'api') === 'snmp');
        $apiNases = $nases->diff($snmpNases);
        $apisByNas = $apiNases->isNotEmpty()
            ? $this->probeAllNases($apiNases, $this->preloadedPorts, $forceRefresh, $maxFreshSeconds) : [];
        // SNMP traffic does not replace customer sessions: those remain shared API snapshots.
        $sessions = app(RouterSessionSnapshotService::class)->readBatch($snmpNases, $this->preloadedPorts);
        foreach ($snmpNases as $nas) {
            $sample = app(SnmpMonitoringService::class)->cached($routers[$nas->id]);
            $sample['source'] = 'snmp';
            $sample['ppp_active'] = array_values(array_filter(array_column($sessions[$nas->id]['ppp_rows'], 'name')));
            $sample['hotspot_active'] = array_values(array_filter(array_column($sessions[$nas->id]['hotspot_rows'], 'user')));
            $apisByNas[$nas->id] = $sample;
        }

        $now = now()->timezone('Asia/Jakarta');
        $scope = hash('sha256', json_encode([$nasId, $allowedNasIds, $nases->pluck('id')->all()]));
        $rx = 0.0; $tx = 0.0; $sources = []; $measured = []; $online = []; $ppp = []; $hotspot = [];
        $download = 0.0; $upload = 0.0; $observed = false; $partialUsage = false;
        foreach ($nases as $nas) {
            $api = $apisByNas[$nas->id] ?? ['status' => 'offline', 'traffic_available' => false, 'ppp_active' => [], 'hotspot_active' => []];
            if (($api['status'] ?? '') === 'online') $online[] = $nas->id;
            $ppp = array_merge($ppp, $api['ppp_active'] ?? []);
            $hotspot = array_merge($hotspot, $api['hotspot_active'] ?? []);
            $rate = !empty($api['traffic_available']) ? $api : (($api['source'] ?? '') === 'snmp' ? null : $this->accountingRate($nas));
            if ($rate && isset($rate['rx_mbps'], $rate['tx_mbps'])) {
                $rx += $rate['rx_mbps']; $tx += $rate['tx_mbps'];
                $sources[] = !empty($api['traffic_available']) ? ($api['source'] ?? 'routeros') : 'radius';
                $measured[] = $nas->id;
            }
            $usage = $this->observedDailyUsage($nas);
            $download += $usage['download_bytes']; $upload += $usage['upload_bytes'];
            $observed = $observed || $usage['observed'];
            $partialUsage = $partialUsage || $usage['partial'];
        }
        $available = count($measured) > 0;
        $complete = $available && count($measured) === $nases->count();
        $types = array_unique($sources);
        $type = !$available ? 'unavailable' : (count($types) > 1 ? 'mixed' : reset($types));
        $label = ['snmp' => 'Terukur melalui SNMP MikroTik', 'routeros' => 'Terukur melalui API MikroTik', 'radius' => 'Terukur dari interval accounting RADIUS', 'mixed' => 'Terukur melalui SNMP / API / RADIUS', 'unavailable' => 'Data tidak tersedia; periksa SNMP, VPN/API dan accounting'][$type];
        if ($available && !$complete) $label .= ' (sebagian router)';
        $total = $available ? round($rx + $tx, 2) : null;
        $peakKey = 'traffic:v3:peak:'.$now->toDateString().':'.$scope;
        $historyKey = 'traffic:v3:history:'.$now->toDateString().':'.$scope;
        $peak = Cache::get($peakKey);
        if ($available) {
            $peak = max((float) ($peak ?? 0), $total);
            Cache::put($peakKey, $peak, $now->copy()->endOfDay());
        }
        $history = Cache::get($historyKey, []);
        $last = end($history);
        $liveGapSec = $maxFreshSeconds !== null ? max(4, min(10, $maxFreshSeconds - 1)) : 10;
        // No synthetic zero points: only append a sample that was actually measured.
        if ($available && (!$last || $now->timestamp - $last['timestamp'] >= $liveGapSec)) {
            $history[] = ['time' => $now->format('H:i:s'), 'timestamp' => $now->timestamp, 'rx' => round($rx, 2), 'tx' => round($tx, 2), 'partial' => !$complete];
            $history = array_slice($history, -45);
            Cache::put($historyKey, $history, $now->copy()->endOfDay());
        }
        $scopeMrtg = $this->recordMrtgBuckets("rt:{$scope}", $available, $rx, $tx, !$complete, $now, 4);
        return [
            'download_mbps' => $available ? round($rx, 2) : null, 'upload_mbps' => $available ? round($tx, 2) : null, 'total_mbps' => $total,
            'peak_mbps_today' => $peak, 'download_gb_today' => $observed ? round($download / 1073741824, 3) : null,
            'upload_gb_today' => $observed ? round($upload / 1073741824, 3) : null, 'total_gb_today' => $observed ? round(($download + $upload) / 1073741824, 3) : null,
            'daily_usage_status' => !$observed ? 'unavailable' : ($partialUsage ? 'partial' : 'recorded'),
            'history' => $history, 'mrtg' => $scopeMrtg, 'source_type' => $type, 'source_label' => $label,
            'data_available' => $available, 'coverage' => $complete ? 'complete' : ($available ? 'partial' : 'unavailable'),
            'measured_nas_ids' => $measured, 'online_nas_ids' => $online, 'selected_nas_count' => $nases->count(),
            'router_online' => count($online) > 0, 'active_ppp_users' => array_values(array_unique($ppp)), 'active_hotspot_users' => array_values(array_unique($hotspot)),
        ];
    }

    /**
     * Snapshot real-time koneksi, trafik bandwidth, kesehatan router NAS, dan sesi aktif
     * seluruh perusahaan Mitra non-holding untuk Command Center NOC Holding Pusat.
     */
    public function getMitraConnectionsSnapshot(bool $forceRefresh = false, ?int $filterCompanyId = null, bool $includeHolding = true, ?int $maxFreshSeconds = null): array
    {
        $now = now()->timezone('Asia/Jakarta');
        $today = $now->toDateString();

        $companies = Company::query()
            ->when(!$includeHolding, fn ($q) => $q->where('is_holding', false))
            ->orderByDesc('is_holding')
            ->orderBy('name')
            ->get();

        if ($companies->isEmpty()) {
            return [
                'summary' => [
                    'total_mitra' => 0, 'healthy_count' => 0, 'warning_count' => 0, 'critical_count' => 0, 'unconfigured_count' => 0,
                    'total_nas' => 0, 'online_nas' => 0, 'radius_only_nas' => 0, 'offline_nas' => 0,
                    'total_sessions_online' => 0, 'total_ppp_online' => 0, 'total_hotspot_online' => 0,
                    'total_customers' => 0, 'total_customers_active' => 0, 'total_customers_isolir' => 0,
                    'rx_mbps' => null, 'tx_mbps' => null, 'total_mbps' => null, 'peak_mbps_today' => null,
                    'download_gb_today' => null, 'upload_gb_today' => null, 'total_gb_today' => null,
                    'data_available' => false, 'history' => [],
                    'include_holding' => $includeHolding,
                ],
                'mitra' => [],
                'incidents' => [],
                'last_updated' => $now->format('H:i:s'),
                'last_updated_full' => $now->format('d M Y H:i:s'),
            ];
        }

        $mitraIds = $companies->pluck('id')->map(fn ($id) => (int) $id)->all();
        $holdingCompany = $companies->firstWhere('is_holding', true);
        $holdingCompanyId = $holdingCompany ? (int) $holdingCompany->id : null;

        $allNases = Nas::withoutGlobalScopes()
            ->where(function ($q) use ($mitraIds, $holdingCompanyId) {
                $q->whereIn('company_id', $mitraIds);
                if ($holdingCompanyId !== null) {
                    $q->orWhereNull('company_id');
                }
            })
            ->orderBy('company_id')
            ->orderBy('id')
            ->get();

        $routersByCompany = Router::withoutGlobalScopes()
            ->where(function ($q) use ($mitraIds, $holdingCompanyId) {
                $q->whereIn('company_id', $mitraIds);
                if ($holdingCompanyId !== null) {
                    $q->orWhereNull('company_id');
                }
            })
            ->get()
            ->groupBy(fn ($r) => (int) ($r->company_id ?: ($holdingCompanyId ?? 0)));

        $portsByNas = [];
        $routerByNasId = [];
        foreach ($routersByCompany as $routers) {
            foreach ($routers as $r) {
                if ($r->nas_id) {
                    $portsByNas[(int) $r->nas_id] = (int) ($r->api_port ?: 8728);
                    $routerByNasId[(int) $r->nas_id] = $r;
                }
            }
        }
        $this->preloadedPorts = $portsByNas;

        // Batasi probe ke company tertentu jika diminta, tetap pertahankan daftar semua mitra
        $probeNases = $filterCompanyId
            ? $allNases->where('company_id', $filterCompanyId)->values()
            : $allNases;
        $apiNases = $probeNases->filter(fn ($nas) => (($routerByNasId[$nas->id] ?? null)?->noc_protocol ?? 'api') !== 'snmp');
        $apisByNas = $apiNases->isNotEmpty()
            ? $this->probeAllNases($apiNases, $portsByNas, $forceRefresh, $maxFreshSeconds)
            : [];
        foreach ($probeNases as $nas) {
            $snmpRouter = $routerByNasId[$nas->id] ?? null;
            if ($snmpRouter?->noc_protocol === 'snmp') {
                $apisByNas[$nas->id] = app(SnmpMonitoringService::class)->cached($snmpRouter);
            }
        }
        $liveMinGapSec = 4;

        // Batched RADIUS active sessions across all Mitra NAS IPs
        $allAccountingIps = $allNases->flatMap(fn (Nas $n) => $n->accountingAddresses())->unique()->values()->all();
        $radOnlineByIp = [];
        $radFreshByIp = [];
        try {
            if (!empty($allAccountingIps) && Schema::hasTable('radacct')) {
                $freshThreshold = now()->subSeconds(RadAcct::freshnessSeconds());
                $radRows = RadAcct::online()
                    ->whereIn('nasipaddress', $allAccountingIps)
                    ->get(['nasipaddress', 'username', 'acctupdatetime']);
                foreach ($radRows as $row) {
                    $ip = (string) $row->nasipaddress;
                    $radOnlineByIp[$ip] = ($radOnlineByIp[$ip] ?? 0) + 1;
                    if ($row->acctupdatetime && $row->acctupdatetime->greaterThanOrEqualTo($freshThreshold)) {
                        $radFreshByIp[$ip] = ($radFreshByIp[$ip] ?? 0) + 1;
                    }
                }
            }
        } catch (Throwable $e) {
        }

        // Batched Customer counts per company
        $customerAgg = [];
        try {
            if (Schema::hasTable('customers')) {
                $rows = Customer::withoutGlobalScopes()
                    ->where(function ($q) use ($mitraIds, $holdingCompanyId) {
                        $q->whereIn('company_id', $mitraIds);
                        if ($holdingCompanyId !== null) {
                            $q->orWhereNull('company_id');
                        }
                    })
                    ->selectRaw('company_id, status, COUNT(*) as cnt')
                    ->groupBy('company_id', 'status')
                    ->get();
                foreach ($rows as $row) {
                    $cid = (int) ($row->company_id ?: ($holdingCompanyId ?? 0));
                    if ($cid <= 0) {
                        continue;
                    }
                    $st = strtolower((string) ($row->status ?? 'active'));
                    $customerAgg[$cid]['total'] = ($customerAgg[$cid]['total'] ?? 0) + (int) $row->cnt;
                    if ($st === 'active') {
                        $customerAgg[$cid]['active'] = ($customerAgg[$cid]['active'] ?? 0) + (int) $row->cnt;
                    } elseif (in_array($st, ['isolir', 'suspended', 'isolated'], true)) {
                        $customerAgg[$cid]['isolir'] = ($customerAgg[$cid]['isolir'] ?? 0) + (int) $row->cnt;
                    }
                }
            }
        } catch (Throwable $e) {
        }

        // Batched Voucher counts per company
        $voucherAgg = [];
        try {
            if (Schema::hasTable('vouchers')) {
                $vq = Voucher::withoutGlobalScopes()->where(function ($q) use ($mitraIds, $holdingCompanyId) {
                    $q->whereIn('company_id', $mitraIds);
                    if ($holdingCompanyId !== null) {
                        $q->orWhereNull('company_id');
                    }
                });
                if (Schema::hasColumn('vouchers', 'is_renewal_archive')) {
                    $vq->where('is_renewal_archive', false);
                }
                $rows = $vq->selectRaw('company_id, status, COUNT(*) as cnt')
                    ->groupBy('company_id', 'status')
                    ->get();
                foreach ($rows as $row) {
                    $cid = (int) ($row->company_id ?: ($holdingCompanyId ?? 0));
                    if ($cid <= 0) {
                        continue;
                    }
                    $st = strtolower((string) ($row->status ?? ''));
                    if (in_array($st, ['active', 'online', 'used'], true)) {
                        $voucherAgg[$cid]['active'] = ($voucherAgg[$cid]['active'] ?? 0) + (int) $row->cnt;
                    } elseif (in_array($st, ['available', 'unused', 'stock'], true)) {
                        $voucherAgg[$cid]['available'] = ($voucherAgg[$cid]['available'] ?? 0) + (int) $row->cnt;
                    }
                }
            }
        } catch (Throwable $e) {
        }

        $nasesByCompany = $allNases->groupBy(fn ($n) => (int) ($n->company_id ?: ($holdingCompanyId ?? 0)));

        $globalRx = 0.0;
        $globalTx = 0.0;
        $globalMeasured = false;
        $globalDownloadBytes = 0.0;
        $globalUploadBytes = 0.0;
        $globalObservedDaily = false;
        $globalSessionsOnline = 0;
        $globalPppOnline = 0;
        $globalHotspotOnline = 0;
        $globalCustomers = 0;
        $globalCustomersActive = 0;
        $globalCustomersIsolir = 0;
        $globalNasTotal = 0;
        $globalNasOnline = 0;
        $globalNasRadiusOnly = 0;
        $globalNasOffline = 0;
        $globalNasUnknown = 0;
        $globalBreakdownAvailable = true;
        $healthyCount = 0;
        $warningCount = 0;
        $criticalCount = 0;
        $unconfiguredCount = 0;

        $mitraItems = [];
        $incidents = [];
        $downtimeObservations = [];
        $companyNamesMap = [];

        foreach ($companies as $company) {
            $cid = (int) $company->id;
            $companyNamesMap[$cid] = (string) $company->name;
            $companyNases = $nasesByCompany->get($cid, collect());

            $cRx = 0.0;
            $cTx = 0.0;
            $cMeasuredCount = 0;
            $cSources = [];
            $cDownloadBytes = 0.0;
            $cUploadBytes = 0.0;
            $cObservedDaily = false;
            $cNasOnline = 0;
            $cNasRadiusOnly = 0;
            $cNasOffline = 0;
            $cNasUnknown = 0;
            $cSnmpSessions = 0;
            $cBreakdownAvailable = true;
            $cMonitoringWarnings = [];
            $cPppActive = 0;
            $cHotspotActive = 0;
            $cRadFreshTotal = 0;
            $cCpuLoads = [];
            $cCapacityTotal = 0;
            $cLocalBackupActive = false;
            $routerDetails = [];

            foreach ($companyNases as $nas) {
                $routerModel = $routerByNasId[$nas->id] ?? null;
                $isSnmp = $routerModel?->noc_protocol === 'snmp';
                $api = $apisByNas[$nas->id] ?? ['status' => 'offline', 'traffic_available' => false, 'ppp_active' => [], 'hotspot_active' => []];
                $cpuInfo = $isSnmp ? $api : (Cache::get("router_cpu_live_{$nas->id}") ?: Cache::get("router_cpu_last_{$nas->id}") ?: []);

                $radFreshForNas = 0;
                $radOpenForNas = 0;
                foreach ($nas->accountingAddresses() as $ip) {
                    $radFreshForNas += (int) ($radFreshByIp[$ip] ?? 0);
                    $radOpenForNas += (int) ($radOnlineByIp[$ip] ?? 0);
                }
                $cRadFreshTotal += $radFreshForNas;

                $monitorOnline = ($api['status'] ?? '') === 'online';
                $apiOnline = !$isSnmp && $monitorOnline;
                $nasState = $monitorOnline ? 'online' : ($radFreshForNas > 0 ? 'radius_only' : ($isSnmp ? 'unknown' : 'offline'));
                $routerLabel = $routerModel?->name ?: ($nas->shortname ?: $nas->nasname);
                $nasErrorText = $isSnmp ? ($api['error'] ?? null) : ($nasState === 'online'
                    ? null
                    : ($cpuInfo['error'] ?? (empty($nas->apiHost()) ? 'Host VPN/IP belum dikonfigurasi' : 'Router API tidak terjangkau')));
                if ($isSnmp && $nasErrorText) $cMonitoringWarnings[] = $routerLabel.': '.$nasErrorText;

                if ((!$filterCompanyId || $cid === $filterCompanyId) && (!$isSnmp || $monitorOnline)) {
                    $downtimeObservations[] = [
                        'company_id' => $cid,
                        'nas_id' => (int) $nas->id,
                        'router_name' => (string) $routerLabel,
                        'status' => $nasState,
                        'error' => $nasErrorText,
                    ];
                }

                if ($nasState === 'online') {
                    $cNasOnline++;
                } elseif ($nasState === 'radius_only') {
                    $cNasRadiusOnly++;
                } elseif ($nasState === 'unknown') {
                    $cNasUnknown++;
                } else {
                    $cNasOffline++;
                }

                $pppCnt = count($api['ppp_active'] ?? []);
                $hotspotCnt = count($api['hotspot_active'] ?? []);
                if ($isSnmp) {
                    // RADIUS is a session estimate, not evidence of PPPoE vs Hotspot classification.
                    $cSnmpSessions += $radFreshForNas;
                    $cBreakdownAvailable = false;
                } elseif (!$apiOnline && $radFreshForNas > 0) {
                    // Fallback estimasi sesi aktif bila API down tapi RADIUS accounting berjalan
                    $pppCnt = $radFreshForNas;
                }
                $cPppActive += $pppCnt;
                $cHotspotActive += $hotspotCnt;

                $rate = !empty($api['traffic_available']) ? $api : $this->accountingRate($nas);
                $nasRx = null;
                $nasTx = null;
                $nasSource = 'unavailable';
                if ($rate && isset($rate['rx_mbps'], $rate['tx_mbps'])) {
                    $nasRx = round((float) $rate['rx_mbps'], 2);
                    $nasTx = round((float) $rate['tx_mbps'], 2);
                    $nasSource = !empty($api['traffic_available']) ? ($isSnmp ? 'snmp' : 'routeros') : 'radius';
                    $cRx += (float) $rate['rx_mbps'];
                    $cTx += (float) $rate['tx_mbps'];
                    $cMeasuredCount++;
                    $cSources[] = $nasSource;
                }
                $nasMrtg = $this->recordMrtgBuckets(
                    "nas:{$nas->id}",
                    $nasRx !== null && $nasTx !== null,
                    (float) ($nasRx ?? 0.0),
                    (float) ($nasTx ?? 0.0),
                    false,
                    $isSnmp && isset($api['cached_at']) ? Carbon::createFromTimestamp($api['cached_at'], 'Asia/Jakarta') : $now,
                    $liveMinGapSec
                );

                $usage = $this->observedDailyUsage($nas);
                $cDownloadBytes += $usage['download_bytes'];
                $cUploadBytes += $usage['upload_bytes'];
                $cObservedDaily = $cObservedDaily || $usage['observed'];

                $cpuLoad = ($monitorOnline && isset($cpuInfo['cpu_load']) && is_numeric($cpuInfo['cpu_load']))
                    ? (int) $cpuInfo['cpu_load']
                    : null;
                if ($cpuLoad !== null) {
                    $cCpuLoads[] = $cpuLoad;
                }
                $cCapacityTotal += (int) ($cpuInfo['capacity'] ?? 0);

                $isLocalBackup = $routerModel && ($routerModel->local_backup_mode === 'local');
                if ($isLocalBackup) {
                    $cLocalBackupActive = true;
                }

                $routerDetails[] = [
                    'nas_id' => (int) $nas->id,
                    'name' => $routerModel?->name ?: ($nas->shortname ?: $nas->nasname),
                    'ip' => \App\Support\NasAddress::ip($nas->nasname),
                    'vpn_ip' => \App\Support\NasAddress::ip($nas->vpn_ip),
                    'api_host' => $nas->apiHost(),
                    'api_port' => (int) ($portsByNas[$nas->id] ?? 8728),
                    'winbox_port' => $routerModel?->winbox_port ? (int) $routerModel->winbox_port : null,
                    'status' => $nasState,
                    'status_label' => $isSnmp ? ($monitorOnline ? 'Online (SNMPv3)' : ($radFreshForNas > 0 ? 'SNMP Putus · RADIUS Aktif' : 'SNMP Belum Terverifikasi')) : ($nasState === 'online' ? 'Online (API + VPN)' : ($nasState === 'radius_only' ? 'API Putus · RADIUS Aktif' : 'Offline')),
                    'monitor_protocol' => $isSnmp ? 'snmp' : 'api',
                    'snmp_status' => $isSnmp ? ($monitorOnline ? 'online' : 'unknown') : 'not_used',
                    'api_status' => $isSnmp ? 'not_polled' : ($apiOnline ? 'online' : 'offline'),
                    'radius_status' => $radFreshForNas > 0 ? 'accounting_fresh' : 'no_fresh_accounting',
                    'sampled_at' => $isSnmp ? ($api['cached_at'] ?? null) : null,
                    'error' => $nasErrorText,
                    'interface' => $api['interface'] ?? null,
                    'rx_mbps' => $nasRx,
                    'tx_mbps' => $nasTx,
                    'total_mbps' => ($nasRx !== null && $nasTx !== null) ? round($nasRx + $nasTx, 2) : null,
                    'source' => $nasSource,
                    'ppp_online' => $isSnmp ? null : $pppCnt,
                    'hotspot_online' => $isSnmp ? null : $hotspotCnt,
                    'sessions_online' => $isSnmp ? $radFreshForNas : $pppCnt + $hotspotCnt,
                    'session_source' => $isSnmp ? 'radius_accounting' : 'api_or_radius',
                    'rad_fresh' => $radFreshForNas,
                    'rad_open' => $radOpenForNas,
                    'cpu_load' => $cpuLoad,
                    'memory_total_bytes' => $isSnmp ? ($api['memory_total_bytes'] ?? null) : null,
                    'memory_used_bytes' => $isSnmp ? ($api['memory_used_bytes'] ?? null) : null,
                    'uptime_ticks' => $isSnmp ? ($api['uptime_ticks'] ?? null) : null,
                    'board' => $cpuInfo['board'] ?? null,
                    'version' => $cpuInfo['version'] ?? null,
                    'capacity' => $cpuInfo['capacity'] ?? null,
                    'local_backup_enabled' => (bool) ($routerModel?->local_backup_enabled ?? false),
                    'local_backup_mode' => $routerModel?->local_backup_mode ?? 'radius',
                    'local_backup_last_error' => $routerModel?->local_backup_last_error,
                    'mrtg' => $nasMrtg,
                ];
            }

            $cAvailable = $cMeasuredCount > 0;
            $cComplete = $cAvailable && $cMeasuredCount === $companyNases->count();
            $cTotalMbps = $cAvailable ? round($cRx + $cTx, 2) : null;
            $cPeakKey = "traffic:v3:mitra_peak:{$today}:{$cid}";
            $cPeak = Cache::get($cPeakKey);
            if ($cAvailable && $cTotalMbps !== null) {
                $cPeak = max((float) ($cPeak ?? 0), $cTotalMbps);
                Cache::put($cPeakKey, $cPeak, $now->copy()->endOfDay());
            }

            $cMrtg = $this->recordMrtgBuckets("mitra:{$cid}", $cAvailable, $cRx, $cTx, !$cComplete, $now, $liveMinGapSec);
            $cHistory = $cMrtg['live']['series'];

            $cCustTotal = (int) ($customerAgg[$cid]['total'] ?? 0);
            $cCustActive = (int) ($customerAgg[$cid]['active'] ?? 0);
            $cCustIsolir = (int) ($customerAgg[$cid]['isolir'] ?? 0);
            $cVoucherOnline = (int) ($voucherAgg[$cid]['active'] ?? 0);
            $cVoucherStock = (int) ($voucherAgg[$cid]['available'] ?? 0);

            $cSessionsOnline = $cPppActive + $cHotspotActive + $cSnmpSessions;
            $avgCpu = count($cCpuLoads) ? (int) round(array_sum($cCpuLoads) / count($cCpuLoads)) : null;
            $maxCpu = count($cCpuLoads) ? max($cCpuLoads) : null;

            $health = $this->resolveMitraHealth(
                $companyNases->count(),
                $cNasOnline,
                $cNasRadiusOnly,
                $cNasOffline,
                $cCustTotal,
                $cCustIsolir,
                $maxCpu,
                $avgCpu,
                $cLocalBackupActive
            );
            if ($cNasUnknown > 0 || $cMonitoringWarnings) {
                $health['alerts'] = array_merge($health['alerts'], array_slice($cMonitoringWarnings, 0, 4));
                if ($cNasUnknown > 0 || $health['status'] === 'healthy') {
                    $health['status'] = 'warning';
                    $health['label'] = 'Monitoring SNMP Perlu Diperiksa';
                    $health['score'] = min((int) ($health['score'] ?? 68), 68);
                    // A missing SNMP response is not a confirmed router/internet outage.
                    $health['alerts'] = array_values(array_filter($health['alerts'], fn ($alert) => !str_contains($alert, 'router NAS offline')));
                }
            }

            if ($health['status'] === 'healthy') {
                $healthyCount++;
            } elseif ($health['status'] === 'warning') {
                $warningCount++;
            } elseif ($health['status'] === 'critical') {
                $criticalCount++;
            } else {
                $unconfiguredCount++;
            }

            if (in_array($health['status'], ['critical', 'warning'], true) && !empty($health['alerts'])) {
                $offlineNames = collect($routerDetails)->where('status', '!=', 'online')->pluck('name')->values()->all();
                $incidents[] = [
                    'company_id' => $cid,
                    'company_name' => $company->name,
                    'is_holding' => (bool) $company->is_holding,
                    'mitra_type_label' => $company->is_holding ? 'Holding Pusat' : ($company->getMitraTypeLabel() ?: 'Mitra'),
                    'severity' => $health['status'],
                    'title' => $health['status'] === 'critical'
                        ? "{$company->name}: Router Offline / Terputus"
                        : "{$company->name}: {$health['label']}",
                    'detail' => implode(' · ', $health['alerts']),
                    'router_names' => $offlineNames,
                ];
            }

            if ($cAvailable) {
                $globalRx += $cRx;
                $globalTx += $cTx;
                $globalMeasured = true;
            }
            $globalDownloadBytes += $cDownloadBytes;
            $globalUploadBytes += $cUploadBytes;
            $globalObservedDaily = $globalObservedDaily || $cObservedDaily;
            $globalSessionsOnline += $cSessionsOnline;
            $globalPppOnline += $cPppActive;
            $globalHotspotOnline += $cHotspotActive;
            $globalCustomers += $cCustTotal;
            $globalCustomersActive += $cCustActive;
            $globalCustomersIsolir += $cCustIsolir;
            $globalNasTotal += $companyNases->count();
            $globalNasOnline += $cNasOnline;
            $globalNasRadiusOnly += $cNasRadiusOnly;
            $globalNasOffline += $cNasOffline;
            $globalNasUnknown += $cNasUnknown;
            $globalBreakdownAvailable = $globalBreakdownAvailable && $cBreakdownAvailable;

            $cSourceTypes = array_unique($cSources);
            $cSourceType = !$cAvailable ? 'unavailable' : (count($cSourceTypes) > 1 ? 'mixed' : reset($cSourceTypes));

            $mitraItems[] = [
                'id' => $cid,
                'name' => $company->name,
                'code' => $company->code,
                'brand_name' => $company->brand_name ?: $company->name,
                'is_holding' => (bool) $company->is_holding,
                'status' => $company->status ?: 'active',
                'mitra_type' => $company->resolveMitraType(),
                'mitra_type_label' => $company->is_holding ? 'Holding Pusat' : ($company->getMitraTypeLabel() ?: 'Mitra'),
                'phone' => $company->phone,
                'health' => $health,
                'nas_total' => $companyNases->count(),
                'nas_online' => $cNasOnline,
                'nas_radius_only' => $cNasRadiusOnly,
                'nas_offline' => $cNasOffline,
                'nas_unknown' => $cNasUnknown,
                'session_breakdown_available' => $cBreakdownAvailable,
                'sessions_online' => $cSessionsOnline,
                'ppp_online' => $cPppActive,
                'hotspot_online' => $cHotspotActive,
                'rad_fresh_sessions' => $cRadFreshTotal,
                'customers_total' => $cCustTotal,
                'customers_active' => $cCustActive,
                'customers_isolir' => $cCustIsolir,
                'vouchers_online' => $cVoucherOnline,
                'vouchers_stock' => $cVoucherStock,
                'avg_cpu_load' => $avgCpu,
                'max_cpu_load' => $maxCpu,
                'capacity_total' => $cCapacityTotal,
                'rx_mbps' => $cAvailable ? round($cRx, 2) : null,
                'tx_mbps' => $cAvailable ? round($cTx, 2) : null,
                'total_mbps' => $cTotalMbps,
                'peak_mbps_today' => $cPeak !== null ? round((float) $cPeak, 2) : null,
                'download_gb_today' => $cObservedDaily ? round($cDownloadBytes / 1073741824, 3) : null,
                'upload_gb_today' => $cObservedDaily ? round($cUploadBytes / 1073741824, 3) : null,
                'total_gb_today' => $cObservedDaily ? round(($cDownloadBytes + $cUploadBytes) / 1073741824, 3) : null,
                'source_type' => $cSourceType,
                'data_available' => $cAvailable,
                'local_backup_active' => $cLocalBackupActive,
                'history' => $cHistory,
                'mrtg' => $cMrtg,
                'routers' => $routerDetails,
            ];
        }

        // Sort incidents: critical first
        usort($incidents, fn ($a, $b) => ($a['severity'] === 'critical' ? 0 : 1) <=> ($b['severity'] === 'critical' ? 0 : 1));

        // Catat perubahan status router ke DB downtime & bangun statistik 1H/3H/7H/30H + per bulan
        $downtimeService = app(DowntimeRecorderService::class);
        $downtimeService->syncRouterStates($downtimeObservations, $now);
        $downtimeSummary = $downtimeService->buildSummaryForCompanies($mitraIds, $now, $companyNamesMap);
        foreach ($mitraItems as $idx => $mRow) {
            $mCid = (int) $mRow['id'];
            $mitraItems[$idx]['downtime'] = $downtimeSummary['companies'][$mCid] ?? $downtimeSummary['global'];
        }

        $globalTotalMbps = $globalMeasured ? round($globalRx + $globalTx, 2) : null;
        $globalPeakKey = $includeHolding ? "traffic:v3:all_global_peak:{$today}" : "traffic:v3:mitra_global_peak:{$today}";
        $globalPeak = Cache::get($globalPeakKey);
        if ($globalMeasured && $globalTotalMbps !== null) {
            $globalPeak = max((float) ($globalPeak ?? 0), $globalTotalMbps);
            Cache::put($globalPeakKey, $globalPeak, $now->copy()->endOfDay());
        }
        $globalMrtg = $this->recordMrtgBuckets(
            $includeHolding ? 'global_all' : 'global',
            $globalMeasured,
            $globalRx,
            $globalTx,
            $globalNasOffline > 0,
            $now,
            $liveMinGapSec
        );
        $globalHistory = $globalMrtg['live']['series'];

        return [
            'summary' => [
                'total_mitra' => $companies->count(),
                'include_holding' => $includeHolding,
                'healthy_count' => $healthyCount,
                'warning_count' => $warningCount,
                'critical_count' => $criticalCount,
                'unconfigured_count' => $unconfiguredCount,
                'total_nas' => $globalNasTotal,
                'online_nas' => $globalNasOnline,
                'radius_only_nas' => $globalNasRadiusOnly,
                'offline_nas' => $globalNasOffline,
                'unknown_nas' => $globalNasUnknown,
                'session_breakdown_available' => $globalBreakdownAvailable,
                'total_sessions_online' => $globalSessionsOnline,
                'total_ppp_online' => $globalPppOnline,
                'total_hotspot_online' => $globalHotspotOnline,
                'total_customers' => $globalCustomers,
                'total_customers_active' => $globalCustomersActive,
                'total_customers_isolir' => $globalCustomersIsolir,
                'rx_mbps' => $globalMeasured ? round($globalRx, 2) : null,
                'tx_mbps' => $globalMeasured ? round($globalTx, 2) : null,
                'total_mbps' => $globalTotalMbps,
                'peak_mbps_today' => $globalPeak !== null ? round((float) $globalPeak, 2) : null,
                'download_gb_today' => $globalObservedDaily ? round($globalDownloadBytes / 1073741824, 3) : null,
                'upload_gb_today' => $globalObservedDaily ? round($globalUploadBytes / 1073741824, 3) : null,
                'total_gb_today' => $globalObservedDaily ? round(($globalDownloadBytes + $globalUploadBytes) / 1073741824, 3) : null,
                'data_available' => $globalMeasured,
                'history' => $globalHistory,
                'mrtg' => $globalMrtg,
                'downtime' => $downtimeSummary['global'],
            ],
            'mitra' => $mitraItems,
            'incidents' => $incidents,
            'last_updated' => $now->format('H:i:s'),
            'last_updated_full' => $now->format('d M Y H:i:s'),
        ];
    }

    /**
     * Rekam titik history trafik terukur dengan jeda minimal 4 detik tanpa titik sintetis nol.
     */
    protected function appendTrafficSample(string $cacheKey, bool $available, float $rx, float $tx, bool $partial, Carbon $now, int $limit = 30, int $minGapSec = 4): array
    {
        $history = Cache::get($cacheKey, []);
        $last = end($history);
        if ($available && (!$last || $now->timestamp - (int) ($last['timestamp'] ?? 0) >= $minGapSec)) {
            $history[] = [
                'time' => $now->format('H:i:s'),
                'timestamp' => $now->timestamp,
                'rx' => round($rx, 2),
                'tx' => round($tx, 2),
                'rx_max' => round($rx, 2),
                'tx_max' => round($tx, 2),
                'rx_min' => round($rx, 2),
                'tx_min' => round($tx, 2),
                'partial' => $partial,
            ];
            $history = array_slice($history, -$limit);
            Cache::put($cacheKey, $history, $now->copy()->endOfDay());
        }

        return $history;
    }

    /**
     * Simpan & agregasi RRD multi-timeframe bergaya MRTG (Live, 24 Jam 5m, 7 Hari 1j, 30 Hari 1h)
     * plus statistik Current / Average / Max / Min / 95th Percentile per target.
     */
    public function recordMrtgBuckets(string $scopeKey, bool $available, float $rx, float $tx, bool $partial, Carbon $now, int $liveMinGapSec = 4): array
    {
        $rxVal = round($rx, 2);
        $txVal = round($tx, 2);

        // 1. Live window (30 samples, adaptive gap per poll interval / force refresh)
        $liveKey = "traffic:v4:mrtg:{$scopeKey}:live:{$now->toDateString()}";
        $liveSeries = $this->appendTrafficSample($liveKey, $available, $rxVal, $txVal, $partial, $now, 30, $liveMinGapSec);

        // 2. 24h (5-minute RRD buckets, max 288 points)
        $slot5m = sprintf('%02d:%02d', $now->hour, intdiv($now->minute, 5) * 5);
        $bucket5m = $now->format('Y-m-d') . ' ' . $slot5m;
        $series24h = $this->upsertMrtgBucket("traffic:v4:mrtg:{$scopeKey}:24h", $bucket5m, $slot5m, $now->timestamp, 288, $available, $rxVal, $txVal, $partial);

        // 3. 7d (1-hour RRD buckets, max 168 points)
        $bucket1h = $now->format('Y-m-d H:00');
        $label1h = $now->format('d/m H:00');
        $series7d = $this->upsertMrtgBucket("traffic:v4:mrtg:{$scopeKey}:7d", $bucket1h, $label1h, $now->timestamp, 168, $available, $rxVal, $txVal, $partial);

        // 4. 30d (daily RRD buckets, max 30 points)
        $bucket1d = $now->format('Y-m-d');
        $label1d = $now->format('d M');
        $series30d = $this->upsertMrtgBucket("traffic:v4:mrtg:{$scopeKey}:30d", $bucket1d, $label1d, $now->timestamp, 30, $available, $rxVal, $txVal, $partial);

        return [
            'live' => [
                'series' => $liveSeries,
                'stats' => $this->computeMrtgStats($liveSeries, $available ? $rxVal : null, $available ? $txVal : null),
            ],
            '24h' => [
                'series' => $series24h,
                'stats' => $this->computeMrtgStats($series24h, $available ? $rxVal : null, $available ? $txVal : null),
            ],
            '7d' => [
                'series' => $series7d,
                'stats' => $this->computeMrtgStats($series7d, $available ? $rxVal : null, $available ? $txVal : null),
            ],
            '30d' => [
                'series' => $series30d,
                'stats' => $this->computeMrtgStats($series30d, $available ? $rxVal : null, $available ? $txVal : null),
            ],
        ];
    }

    /**
     * Perbarui atau buat bucket agregasi MRTG (Avg, Max, Min) secara persisten.
     */
    protected function upsertMrtgBucket(
        string $cacheKey,
        string $bucketId,
        string $label,
        int $timestamp,
        int $maxSlots,
        bool $available,
        float $rx,
        float $tx,
        bool $partial
    ): array {
        $buckets = Cache::get($cacheKey, []);
        if (!is_array($buckets)) {
            $buckets = [];
        }

        if ($available) {
            $foundIdx = null;
            $count = count($buckets);
            if ($count > 0 && ($buckets[$count - 1]['bucket'] ?? null) === $bucketId) {
                $foundIdx = $count - 1;
            }

            if ($foundIdx !== null) {
                $b = $buckets[$foundIdx];
                // Throttle sub-sample accumulation to >= 10s so rapid page clicks don't over-weight one second
                if ($timestamp - (int) ($b['last_ts'] ?? 0) >= 10) {
                    $n = (int) ($b['cnt'] ?? 1) + 1;
                    $rxSum = (float) ($b['rx_sum'] ?? $b['rx']) + $rx;
                    $txSum = (float) ($b['tx_sum'] ?? $b['tx']) + $tx;
                    $b['cnt'] = $n;
                    $b['rx_sum'] = round($rxSum, 3);
                    $b['tx_sum'] = round($txSum, 3);
                    $b['rx'] = round($rxSum / $n, 2);
                    $b['tx'] = round($txSum / $n, 2);
                    $b['rx_max'] = round(max((float) ($b['rx_max'] ?? $b['rx']), $rx), 2);
                    $b['tx_max'] = round(max((float) ($b['tx_max'] ?? $b['tx']), $tx), 2);
                    $b['rx_min'] = round(min((float) ($b['rx_min'] ?? $b['rx']), $rx), 2);
                    $b['tx_min'] = round(min((float) ($b['tx_min'] ?? $b['tx']), $tx), 2);
                    $b['last_ts'] = $timestamp;
                    $b['timestamp'] = $timestamp;
                    $b['partial'] = !empty($b['partial']) || $partial;
                    $buckets[$foundIdx] = $b;
                    Cache::forever($cacheKey, $buckets);
                }
            } else {
                $buckets[] = [
                    'bucket' => $bucketId,
                    'time' => $label,
                    'timestamp' => $timestamp,
                    'last_ts' => $timestamp,
                    'cnt' => 1,
                    'rx_sum' => $rx,
                    'tx_sum' => $tx,
                    'rx' => $rx,
                    'tx' => $tx,
                    'rx_max' => $rx,
                    'tx_max' => $tx,
                    'rx_min' => $rx,
                    'tx_min' => $tx,
                    'partial' => $partial,
                ];
                $buckets = array_slice($buckets, -$maxSlots);
                Cache::forever($cacheKey, $buckets);
            }
        }

        return array_map(fn ($b) => [
            'time' => $b['time'] ?? '-',
            'timestamp' => (int) ($b['timestamp'] ?? 0),
            'rx' => (float) ($b['rx'] ?? 0),
            'tx' => (float) ($b['tx'] ?? 0),
            'rx_max' => (float) ($b['rx_max'] ?? $b['rx'] ?? 0),
            'tx_max' => (float) ($b['tx_max'] ?? $b['tx'] ?? 0),
            'rx_min' => (float) ($b['rx_min'] ?? $b['rx'] ?? 0),
            'tx_min' => (float) ($b['tx_min'] ?? $b['tx'] ?? 0),
            'partial' => !empty($b['partial']),
        ], $buckets);
    }

    /**
     * Hitung metrik MRTG lengkap: Current, Average, Max (Peak), Min, dan 95th Percentile (Rx, Tx, Total).
     */
    protected function computeMrtgStats(array $series, ?float $curRx, ?float $curTx): array
    {
        if (empty($series)) {
            $curTot = ($curRx !== null && $curTx !== null) ? round($curRx + $curTx, 2) : null;
            return [
                'rx' => ['cur' => $curRx, 'avg' => $curRx, 'max' => $curRx, 'min' => $curRx, 'p95' => $curRx, 'peak_time' => null],
                'tx' => ['cur' => $curTx, 'avg' => $curTx, 'max' => $curTx, 'min' => $curTx, 'p95' => $curTx, 'peak_time' => null],
                'total' => ['cur' => $curTot, 'avg' => $curTot, 'max' => $curTot, 'min' => $curTot, 'p95' => $curTot],
                'samples' => 0,
            ];
        }

        $rxAvgList = [];
        $txAvgList = [];
        $rxMaxList = [];
        $txMaxList = [];
        $rxMinList = [];
        $txMinList = [];
        $totList = [];
        $rxPeakVal = -1.0;
        $rxPeakTime = null;
        $txPeakVal = -1.0;
        $txPeakTime = null;

        foreach ($series as $pt) {
            $r = (float) ($pt['rx'] ?? 0);
            $t = (float) ($pt['tx'] ?? 0);
            $rMax = (float) ($pt['rx_max'] ?? $r);
            $tMax = (float) ($pt['tx_max'] ?? $t);
            $rMin = (float) ($pt['rx_min'] ?? $r);
            $tMin = (float) ($pt['tx_min'] ?? $t);

            $rxAvgList[] = $r;
            $txAvgList[] = $t;
            $rxMaxList[] = $rMax;
            $txMaxList[] = $tMax;
            $rxMinList[] = $rMin;
            $txMinList[] = $tMin;
            $totList[] = round($r + $t, 2);

            if ($rMax > $rxPeakVal) {
                $rxPeakVal = $rMax;
                $rxPeakTime = $pt['time'] ?? null;
            }
            if ($tMax > $txPeakVal) {
                $txPeakVal = $tMax;
                $txPeakTime = $pt['time'] ?? null;
            }
        }

        $p95 = function (array $vals): float {
            sort($vals, SORT_NUMERIC);
            $n = count($vals);
            if ($n === 0) {
                return 0.0;
            }
            $idx = max(0, min($n - 1, (int) ceil(0.95 * $n) - 1));
            return round((float) $vals[$idx], 2);
        };

        $last = end($series);
        $effCurRx = $curRx ?? (float) ($last['rx'] ?? 0);
        $effCurTx = $curTx ?? (float) ($last['tx'] ?? 0);
        $cnt = count($series);

        return [
            'rx' => [
                'cur' => round($effCurRx, 2),
                'avg' => round(array_sum($rxAvgList) / $cnt, 2),
                'max' => round(max($rxMaxList), 2),
                'min' => round(min($rxMinList), 2),
                'p95' => $p95($rxMaxList),
                'peak_time' => $rxPeakTime,
            ],
            'tx' => [
                'cur' => round($effCurTx, 2),
                'avg' => round(array_sum($txAvgList) / $cnt, 2),
                'max' => round(max($txMaxList), 2),
                'min' => round(min($txMinList), 2),
                'p95' => $p95($txMaxList),
                'peak_time' => $txPeakTime,
            ],
            'total' => [
                'cur' => round($effCurRx + $effCurTx, 2),
                'avg' => round(array_sum($totList) / $cnt, 2),
                'max' => round(max(array_map(fn ($i) => $rxMaxList[$i] + $txMaxList[$i], array_keys($rxMaxList))), 2),
                'min' => round(min(array_map(fn ($i) => $rxMinList[$i] + $txMinList[$i], array_keys($rxMinList))), 2),
                'p95' => $p95($totList),
            ],
            'samples' => $cnt,
        ];
    }

    /**
     * Pindai semua port / interface router MikroTik NAS on-demand ala MRTG Multi-Interface Index.
     */
    public function probeNasInterfaces(int $nasId): array
    {
        $nas = Nas::withoutGlobalScopes()->findOrFail($nasId);
        $router = Router::withoutGlobalScopes()->where('nas_id', $nasId)->first();
        $host = $nas->apiHost();
        $port = (int) ($router?->api_port ?: 8728);
        $now = now()->timezone('Asia/Jakarta');

        if ($router?->noc_protocol === 'snmp') {
            $snapshot = app(SnmpMonitoringService::class)->cached($router);
            $interfaces = [];
            foreach ($snapshot['interfaces'] ?? [] as $row) {
                $measured = $row['rx_mbps'] !== null && $row['tx_mbps'] !== null;
                $sampleTime = isset($snapshot['cached_at']) ? Carbon::createFromTimestamp($snapshot['cached_at'], 'Asia/Jakarta') : $now;
                $row['history'] = $this->appendTrafficSample('traffic:v4:nas_if:'.$nasId.':'.md5($row['name']), $measured, (float) ($row['rx_mbps'] ?? 0), (float) ($row['tx_mbps'] ?? 0), false, $sampleTime, 20, 2);
                $interfaces[] = $row;
            }
            return ['nas_id' => $nasId, 'nas_name' => $router->name, 'online' => ($snapshot['status'] ?? '') === 'online',
                'source' => 'snmp', 'error' => $snapshot['error'] ?? null, 'interfaces' => $interfaces,
                'probed_at' => isset($snapshot['cached_at']) ? date('H:i:s', $snapshot['cached_at']) : null];
        }

        if (!$host || !$nas->api_user || !$nas->api_password) {
            return [
                'nas_id' => $nasId,
                'nas_name' => $router?->name ?: ($nas->shortname ?: $nas->nasname),
                'online' => false,
                'error' => 'Kredensial API atau Host VPN NAS belum dikonfigurasi.',
                'interfaces' => [],
                'probed_at' => $now->format('H:i:s'),
            ];
        }

        $client = app(RouterOsApiClient::class);
        $rows = [];
        $error = null;
        $online = false;

        try {
            $client->connect($host, $port, $nas->api_user, (string) $nas->api_password, (float) config('radius.api_timeout', 3.5));
            $online = true;
            $ifaces = $client->command('/interface/print', [
                '.proplist' => 'name,type,running,disabled,rx-byte,tx-byte,mtu,link-downs,comment',
            ])['rows'] ?? [];

            // Prioritaskan interface yang sedang running agar respons cepat
            usort($ifaces, function ($a, $b) {
                $ra = ($a['running'] ?? 'false') === 'true' ? 0 : 1;
                $rb = ($b['running'] ?? 'false') === 'true' ? 0 : 1;
                if ($ra !== $rb) {
                    return $ra <=> $rb;
                }
                return strcmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
            });

            $monitored = 0;
            foreach ($ifaces as $iface) {
                $name = (string) ($iface['name'] ?? '');
                if ($name === '') {
                    continue;
                }
                $running = ($iface['running'] ?? 'false') === 'true';
                $disabled = ($iface['disabled'] ?? 'false') === 'true';
                $rxMbps = 0.0;
                $txMbps = 0.0;
                $measured = false;

                if ($running && !$disabled && $monitored < 16) {
                    try {
                        $mon = $client->command('/interface/monitor-traffic', [
                            'interface' => $name,
                            'once' => '',
                        ])['rows'][0] ?? [];
                        if (isset($mon['rx-bits-per-second'], $mon['tx-bits-per-second'])) {
                            $rxMbps = round((float) $mon['rx-bits-per-second'] / 1000000, 2);
                            $txMbps = round((float) $mon['tx-bits-per-second'] / 1000000, 2);
                            $measured = true;
                        }
                    } catch (Throwable $e) {
                    }
                    $monitored++;
                }

                $ifHistory = $this->appendTrafficSample(
                    "traffic:v4:nas_if:{$nasId}:" . md5($name),
                    $measured,
                    $rxMbps,
                    $txMbps,
                    false,
                    $now,
                    20,
                    2
                );

                $rows[] = [
                    'name' => $name,
                    'type' => (string) ($iface['type'] ?? 'ether'),
                    'running' => $running,
                    'disabled' => $disabled,
                    'mtu' => isset($iface['mtu']) ? (int) $iface['mtu'] : null,
                    'link_downs' => isset($iface['link-downs']) ? (int) $iface['link-downs'] : 0,
                    'comment' => $iface['comment'] ?? null,
                    'rx_mbps' => $measured ? $rxMbps : null,
                    'tx_mbps' => $measured ? $txMbps : null,
                    'total_mbps' => $measured ? round($rxMbps + $txMbps, 2) : null,
                    'rx_gb_counter' => isset($iface['rx-byte']) ? round((float) $iface['rx-byte'] / 1073741824, 2) : 0.0,
                    'tx_gb_counter' => isset($iface['tx-byte']) ? round((float) $iface['tx-byte'] / 1073741824, 2) : 0.0,
                    'history' => $ifHistory,
                ];
            }

            usort($rows, function ($a, $b) {
                $ta = $a['total_mbps'] ?? -1;
                $tb = $b['total_mbps'] ?? -1;
                if ($ta !== $tb) {
                    return $tb <=> $ta;
                }
                return ($b['running'] ? 1 : 0) <=> ($a['running'] ? 1 : 0);
            });
        } catch (Throwable $e) {
            $error = $e->getMessage();
        } finally {
            $client->close();
        }

        return [
            'nas_id' => $nasId,
            'nas_name' => $router?->name ?: ($nas->shortname ?: $nas->nasname),
            'online' => $online,
            'error' => $error,
            'interfaces' => $rows,
            'probed_at' => $now->format('H:i:s'),
        ];
    }

    /**
     * Evaluasi skor kesehatan NOC cerdas per perusahaan Mitra.
     */
    protected function resolveMitraHealth(
        int $nasTotal,
        int $nasOnline,
        int $nasRadiusOnly,
        int $nasOffline,
        int $customersTotal,
        int $customersIsolir,
        ?int $maxCpu,
        ?int $avgCpu,
        bool $localBackupActive
    ): array {
        $alerts = [];

        if ($nasTotal === 0) {
            if ($customersTotal === 0) {
                return [
                    'status' => 'unconfigured',
                    'label' => 'Belum Ada NAS',
                    'score' => null,
                    'alerts' => ['Mitra belum memiliki perangkat router NAS terdaftar'],
                ];
            }

            return [
                'status' => 'warning',
                'label' => 'NAS Belum Terdaftar',
                'score' => 50,
                'alerts' => ["Memiliki {$customersTotal} pelanggan namun belum ada router NAS terhubung"],
            ];
        }

        if ($nasOnline === 0 && $nasRadiusOnly === 0) {
            $alerts[] = "{$nasOffline} dari {$nasTotal} router NAS offline / tidak merespons";
            if ($localBackupActive) {
                $alerts[] = 'Mode backup lokal failover aktif';
            }

            return [
                'status' => 'critical',
                'label' => 'Kritis · Router Offline',
                'score' => 15,
                'alerts' => $alerts,
            ];
        }

        if ($nasOnline === 0 && $nasRadiusOnly > 0) {
            $alerts[] = 'Monitoring router tidak terhubung, trafik dibaca melalui accounting RADIUS';
            if ($nasOffline > 0) {
                $alerts[] = "{$nasOffline} router tidak mengirim accounting";
            }

            return [
                'status' => 'warning',
                'label' => 'Monitoring Terputus · RADIUS Aktif',
                'score' => 68,
                'alerts' => $alerts,
            ];
        }

        if ($nasOffline > 0 || $nasRadiusOnly > 0) {
            $downCount = $nasOffline + $nasRadiusOnly;
            $alerts[] = "{$downCount} dari {$nasTotal} NAS mengalami gangguan monitoring";
        }
        if ($maxCpu !== null && $maxCpu >= 85) {
            $alerts[] = "Beban CPU Router tinggi ({$maxCpu}%)";
        }
        if ($localBackupActive) {
            $alerts[] = 'Failover mode backup lokal sedang aktif';
        }
        if ($customersIsolir > 0) {
            $alerts[] = "{$customersIsolir} pelanggan berstatus isolir";
        }

        if ($nasOffline > 0 || ($maxCpu !== null && $maxCpu >= 85) || $localBackupActive) {
            return [
                'status' => 'warning',
                'label' => 'Peringatan · Degradasi',
                'score' => max(45, 78 - ($nasOffline * 15) - ($localBackupActive ? 10 : 0)),
                'alerts' => $alerts,
            ];
        }

        $score = min(100, max(78, 100 - (int) round(($avgCpu ?? 0) * 0.2)));

        return [
            'status' => 'healthy',
            'label' => 'Sehat · Online',
            'score' => $score,
            'alerts' => $alerts,
        ];
    }

    /**
     * Probe a batch of NAS routers, serving fresh/stale cache with parallel background refresh.
     * Falls back seamlessly to per-router probeRouter() when subclassed, mocked, or single NAS.
     *
     * @param iterable<int, Nas> $nases
     * @param array<int, int> $portsByNas
     * @return array<int, array<string, mixed>>
     */
    protected function probeAllNases(iterable $nases, array $portsByNas, bool $forceRefresh = false, ?int $maxFreshSeconds = null): array
    {
        $results = [];
        $syncRefresh = [];
        $swrRefresh = [];
        $metaById = [];
        $isConsole = app()->runningInConsole();
        $isRealClass = static::class === self::class;
        $isRealClient = $isRealClass && get_class(app(RouterOsApiClient::class)) === RouterOsApiClient::class;

        if (!$isRealClient) {
            foreach ($nases as $nas) {
                $results[$nas->id] = $this->probeRouter($nas, $forceRefresh);
            }
            return $results;
        }

        $nowTs = now()->timestamp;
        foreach ($nases as $nas) {
            $port = (int) ($portsByNas[$nas->id] ?? 8728);
            $key = hash('sha256', implode('|', [$nas->id, $nas->apiHost(), $port, $nas->api_user, $nas->api_password]));
            $cacheKey = 'traffic:v3:api:' . $key;
            $backoffKey = 'traffic:v3:offline:' . $nas->id;
            $metaById[$nas->id] = ['nas' => $nas, 'port' => $port, 'cacheKey' => $cacheKey, 'backoffKey' => $backoffKey];

            if ($forceRefresh) {
                Cache::forget($backoffKey);
                Cache::forget($cacheKey);
                $syncRefresh[] = $nas;
                continue;
            }

            if (Cache::has($backoffKey)) {
                $results[$nas->id] = ['status' => 'offline', 'traffic_available' => false, 'ppp_active' => [], 'hotspot_active' => []];
                continue;
            }

            $fresh = Cache::get($cacheKey);
            if (is_array($fresh)) {
                $age = $nowTs - (int) ($fresh['cached_at'] ?? 0);
                if ($maxFreshSeconds !== null && $age >= $maxFreshSeconds) {
                    $syncRefresh[] = $nas;
                } else {
                    $results[$nas->id] = $fresh;
                }
                continue;
            }

            $stale = Cache::get($cacheKey . ':stale');
            if (is_array($stale) && !$isConsole) {
                $results[$nas->id] = $stale;
                $swrRefresh[] = $nas;
                continue;
            }

            $syncRefresh[] = $nas;
        }

        if (!empty($syncRefresh)) {
            if (count($syncRefresh) > 1) {
                $batchResults = $this->runParallelBatch($syncRefresh, $metaById);
                foreach ($batchResults as $nasId => $res) {
                    $results[$nasId] = $res;
                }
            } else {
                foreach ($syncRefresh as $nas) {
                    $results[$nas->id] = $this->probeRouter($nas, $maxFreshSeconds !== null);
                }
            }
        }

        if (!empty($swrRefresh)) {
            $batchHash = md5(implode(',', array_map(fn ($n) => $n->id, $swrRefresh)));
            $pendingKey = 'traffic:v3:swr_batch:' . $batchHash;
            if (Cache::add($pendingKey, 1, 20)) {
                app()->terminating(function () use ($swrRefresh, $metaById, $pendingKey) {
                    try {
                        $this->runParallelBatch($swrRefresh, $metaById);
                    } catch (Throwable $e) {
                    } finally {
                        Cache::forget($pendingKey);
                    }
                });
            }
        }

        return $results;
    }

    /**
     * Execute parallel MikroTik traffic probes and persist per-NAS caches.
     *
     * @param array<int, Nas> $nases
     * @param array<int, array<string, mixed>> $metaById
     * @return array<int, array<string, mixed>>
     */
    protected function runParallelBatch(array $nases, array $metaById): array
    {
        $portsByNas = [];
        $wanIfByNas = [];
        foreach ($nases as $nas) {
            $portsByNas[$nas->id] = $metaById[$nas->id]['port'];
            $wanIfByNas[$nas->id] = Cache::get('traffic:v3:wan_if:' . $nas->id);
        }

        $timeout = (float) config('radius.api_timeout', 3.0);
        $rawResults = app(MikroTikProbeService::class)->probeBatch($nases, $portsByNas, 'traffic', $timeout, $wanIfByNas);
        $capacityService = app(RouterCapacityService::class);
        $mapped = [];

        foreach ($nases as $nas) {
            $raw = $rawResults[$nas->id] ?? ['status' => 'offline'];
            $meta = $metaById[$nas->id];
            app(RouterSessionSnapshotService::class)->publish($nas, $meta['port'], $raw);
            $result = ['status' => 'offline', 'traffic_available' => false, 'ppp_active' => [], 'hotspot_active' => []];

            if (($raw['status'] ?? '') === 'online') {
                $result['status'] = 'online';
                if (!empty($raw['sys_res']) && is_array($raw['sys_res'])) {
                    try {
                        $capacityService->seedFromResource($nas, $raw['sys_res']);
                    } catch (Throwable $e) {
                    }
                }
                if (!empty($raw['wan_if_invalid'])) {
                    Cache::forget('traffic:v3:wan_if:' . $nas->id);
                } elseif (!empty($raw['wan_if_discovered']) && !empty($raw['wan_if'])) {
                    Cache::put('traffic:v3:wan_if:' . $nas->id, $raw['wan_if'], 900);
                }
                if (!empty($raw['traffic_available']) && isset($raw['rx_mbps'], $raw['tx_mbps'])) {
                    $result['rx_mbps'] = (float) $raw['rx_mbps'];
                    $result['tx_mbps'] = (float) $raw['tx_mbps'];
                    $result['interface'] = $raw['interface'] ?? null;
                    $result['traffic_available'] = true;
                }
                $result['ppp_active'] = array_values(array_filter(array_column($raw['ppp_rows'] ?? [], 'name')));
                $result['hotspot_active'] = array_values(array_filter(array_column($raw['hotspot_rows'] ?? [], 'user')));
            } else {
                Cache::put($meta['backoffKey'], 1, 180);
                $capacityService->markOffline($nas, (string) ($raw['error'] ?? 'Offline'));
            }

            $result['cached_at'] = now()->timestamp;
            Cache::put($meta['cacheKey'], $result, 45);
            Cache::put($meta['cacheKey'] . ':stale', $result, 300);
            $mapped[$nas->id] = $result;
        }

        return $mapped;
    }

    protected function probeRouter(Nas $nas, bool $forceFresh = false): array
    {
        $port = (int) ($this->preloadedPorts[$nas->id] ?? (Router::where('nas_id', $nas->id)->value('api_port') ?: 8728));
        $key = hash('sha256', implode('|', [$nas->id, $nas->apiHost(), $port, $nas->api_user, $nas->api_password]));
        $cacheKey = 'traffic:v3:api:' . $key;
        $backoffKey = 'traffic:v3:offline:' . $nas->id;

        if ($forceFresh) {
            Cache::forget($cacheKey);
        }

        if (Cache::has($backoffKey)) {
            return ['status' => 'offline', 'traffic_available' => false, 'ppp_active' => [], 'hotspot_active' => []];
        }

        return app(RouterProbeCache::class)->remember($cacheKey, 45, function () use ($nas, $port, $backoffKey) {
            $result = ['status' => 'offline', 'traffic_available' => false, 'ppp_active' => [], 'hotspot_active' => [], 'cached_at' => now()->timestamp];
            if (!$nas->apiHost() || !$nas->api_user || !$nas->api_password) return $result;
            $client = app(RouterOsApiClient::class);
            $wanIfKey = 'traffic:v3:wan_if:' . $nas->id;
            $cachedTarget = Cache::get($wanIfKey);
            try {
                $client->connect($nas->apiHost(), $port, $nas->api_user, (string) $nas->api_password, (float) config('radius.api_timeout', 3.0));
                $result['status'] = 'online';
                // Sekalian baca /system/resource pada koneksi TCP yang sama agar RouterCapacityService tidak login 2x
                try {
                    $sysRes = $client->command('/system/resource/print')['rows'][0] ?? [];
                    if (!empty($sysRes)) {
                        app(RouterCapacityService::class)->seedFromResource($nas, $sysRes);
                    }
                } catch (Throwable $e) {}
                $target = is_string($cachedTarget) && $cachedTarget !== '' ? $cachedTarget : null;
                if (!$target) {
                    $interfaces = $client->command('/interface/print', ['.proplist' => 'name,running,type'])['rows'];
                    $running = array_values(array_filter($interfaces, fn ($i) => ($i['running'] ?? 'false') === 'true'));
                    try {
                        $members = $client->command('/interface/list/member/print', ['?list' => 'WAN', '.proplist' => 'interface'])['rows'];
                        $wan = array_column($members, 'interface');
                        $candidates = array_values(array_filter($running, fn ($i) => in_array($i['name'], $wan, true)));
                        if (count($candidates) === 1) $target = $candidates[0]['name'];
                    } catch (Throwable $e) {}
                    if (!$target) {
                        try {
                            $routes = $client->command('/ip/route/print', ['?dst-address' => '0.0.0.0/0', '?active' => 'true', '.proplist' => 'gateway,immediate-gw'])['rows'];
                            $names = [];
                            foreach ($routes as $route) {
                                $gateway = $route['immediate-gw'] ?? $route['gateway'] ?? '';
                                $names[] = str_contains($gateway, '%') ? substr($gateway, strrpos($gateway, '%') + 1) : $gateway;
                            }
                            $candidates = array_values(array_filter($running, fn ($i) => in_array($i['name'], $names, true)));
                            if (count($candidates) === 1) $target = $candidates[0]['name'];
                        } catch (Throwable $e) {}
                    }
                    if (!$target) {
                        $candidates = array_values(array_filter($running, fn ($i) => preg_match('/wan|internet|pppoe-out/i', $i['name'])));
                        if (count($candidates) === 1) $target = $candidates[0]['name'];
                    }
                    if ($target) {
                        Cache::put($wanIfKey, $target, 900);
                    }
                }
                if ($target) {
                    try {
                        $row = $client->command('/interface/monitor-traffic', ['interface' => $target, 'once' => ''])['rows'][0] ?? [];
                        if (isset($row['rx-bits-per-second'], $row['tx-bits-per-second'])) {
                            $result += ['rx_mbps' => (float) $row['rx-bits-per-second'] / 1000000, 'tx_mbps' => (float) $row['tx-bits-per-second'] / 1000000, 'interface' => $target];
                            $result['traffic_available'] = true;
                        }
                    } catch (Throwable $e) {
                        if ($cachedTarget) {
                            Cache::forget($wanIfKey);
                        }
                    }
                }
                $raw = ['status' => 'online'];
                foreach (['ppp' => ['/ppp/active/print', 'name,address,caller-id,uptime,service', 'name'],
                    'hotspot' => ['/ip/hotspot/active/print', 'user,address,mac-address,uptime', 'user']] as $type => [$command, $fields, $field]) {
                    try {
                        $raw[$type.'_rows'] = $client->command($command, ['.proplist' => $fields])['rows'];
                        $raw[$type.'_readable'] = true;
                        $result[$type === 'ppp' ? 'ppp_active' : 'hotspot_active'] = array_values(array_filter(array_column($raw[$type.'_rows'], $field)));
                    } catch (Throwable) {}
                }
                app(RouterSessionSnapshotService::class)->publish($nas, $port, $raw);
            } catch (Throwable $e) {
                // Backoff 3 menit jika router tidak terjangkau agar tidak memperlambat setiap refresh dashboard realtime
                Cache::put($backoffKey, 1, 180);
                app(RouterCapacityService::class)->markOffline($nas, $e->getMessage());
            }
            finally { $client->close(); }
            $result['cached_at'] = now()->timestamp;
            return $result;
        });
    }

    protected function accountingRate(Nas $nas): ?array
    {
        try {
            $rows = RadAcct::online()->fresh()->whereIn('nasipaddress', $nas->accountingAddresses())->get(['radacctid','acctupdatetime','acctinputoctets','acctoutputoctets']);
            $key = 'traffic:v3:accounting:'.$nas->id;
            $previous = Cache::get($key, []); $next = []; $rx = 0.0; $tx = 0.0; $measured = false;
            foreach ($rows as $row) {
                $sample = ['time' => $row->acctupdatetime->timestamp, 'in' => (float) $row->acctinputoctets, 'out' => (float) $row->acctoutputoctets, 'rx' => null, 'tx' => null];
                $old = $previous[$row->radacctid] ?? null;
                if ($old && $sample['time'] > $old['time'] && $sample['in'] >= $old['in'] && $sample['out'] >= $old['out']) {
                    $elapsed = $sample['time'] - $old['time'];
                    $sample['rx'] = ($sample['out'] - $old['out']) * 8 / $elapsed / 1000000;
                    $sample['tx'] = ($sample['in'] - $old['in']) * 8 / $elapsed / 1000000;
                } elseif ($old && $sample['time'] === $old['time'] && $sample['in'] === $old['in'] && $sample['out'] === $old['out']) {
                    $sample['rx'] = $old['rx']; $sample['tx'] = $old['tx'];
                }
                if ($sample['rx'] !== null) { $rx += $sample['rx']; $tx += $sample['tx']; $measured = true; }
                $next[$row->radacctid] = $sample;
            }
            Cache::put($key, $next, max(900, RadAcct::freshnessSeconds() * 2));
            return $measured ? ['rx_mbps' => $rx, 'tx_mbps' => $tx] : null;
        } catch (Throwable $e) { return null; }
    }

    /** Cumulative session counters cannot reconstruct midnight history. Explicitly mark that gap. */
    protected function observedDailyUsage(Nas $nas): array
    {
        $empty = ['download_bytes' => 0, 'upload_bytes' => 0, 'observed' => false, 'partial' => false];
        try {
            $today = now()->timezone('Asia/Jakarta');
            $start = $today->copy()->startOfDay()->setTimezone(config('app.timezone', 'UTC'));
            $startTs = $start->timestamp;
            $rows = RadAcct::whereIn('nasipaddress', $nas->accountingAddresses())
                ->where(fn ($q) => $q->where('acctstarttime', '>=', $start)->orWhere('acctstoptime', '>=', $start)->orWhere('acctupdatetime', '>=', $start))
                ->select(['radacctid', 'acctstarttime', 'acctinputoctets', 'acctoutputoctets'])
                ->toBase()
                ->get();
            $key = 'traffic:v3:daily:'.$today->toDateString().':'.$nas->id;
            $state = Cache::get($key, []);
            foreach ($rows as $row) {
                $currentIn = (float) $row->acctinputoctets; $currentOut = (float) $row->acctoutputoctets;
                $startedToday = !empty($row->acctstarttime) && (strtotime((string) $row->acctstarttime) >= $startTs);
                $entry = $state[$row->radacctid] ?? ['baseline_in' => $startedToday ? 0 : $currentIn, 'baseline_out' => $startedToday ? 0 : $currentOut, 'partial' => !$startedToday];
                $entry['in'] = max(0, $currentIn - $entry['baseline_in']);
                $entry['out'] = max(0, $currentOut - $entry['baseline_out']);
                $state[$row->radacctid] = $entry;
            }
            Cache::put($key, $state, $today->copy()->addDays(2)->endOfDay());
            $in = array_sum(array_column($state, 'in')); $out = array_sum(array_column($state, 'out'));
            $partial = count(array_filter($state, fn ($entry) => $entry['partial'])) > 0;
            return ['download_bytes' => $out, 'upload_bytes' => $in, 'observed' => count($state) > 0 && (!$partial || $in + $out > 0), 'partial' => $partial];
        } catch (Throwable $e) { return $empty; }
    }
}
