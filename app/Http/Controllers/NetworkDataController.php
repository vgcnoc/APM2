<?php

namespace App\Http\Controllers;

use App\Models\Olt;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\Ont;
use App\Models\Area;
use App\Models\Customer;
use App\Models\User;
use App\Services\DataScopeService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class NetworkDataController extends Controller
{
    /** Reuse the already-loaded parent chain for ONT VLAN accessors without serializing it repeatedly. */
    public static function prepareOdpOntRelations(Collection $odps): void
    {
        foreach ($odps as $odp) {
            if (!$odp->relationLoaded('onts')) {
                continue;
            }
            foreach ($odp->onts as $ont) {
                $ont->setRelation('odp', $odp);
                $ont->makeHidden('odp');
            }
        }
    }

    /**
     * Ekspansi daftar ID ODC agar selalu menyertakan pasangan Split-nya (Induk <-> Lanjutan).
     */
    protected function expandSplitOdcIds(array $odcIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $odcIds))));
        if (empty($ids)) {
            return [];
        }

        $parents = Odc::whereIn('id', $ids)->whereNotNull('parent_odc_id')->pluck('parent_odc_id')->map(fn ($v) => (int) $v)->all();
        $rootIds = array_values(array_unique(array_merge($ids, $parents)));
        $children = Odc::whereIn('parent_odc_id', $rootIds)->pluck('id')->map(fn ($v) => (int) $v)->all();

        return array_values(array_unique(array_merge($rootIds, $children)));
    }

    /**
     * Ekspansi daftar ID ODP agar selalu menyertakan pasangan Split 2-nya (Induk <-> Lanjutan).
     */
    protected function expandSplitOdpIds(array $odpIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $odpIds))));
        if (empty($ids)) {
            return [];
        }

        $parents = Odp::whereIn('id', $ids)->whereNotNull('parent_odp_id')->pluck('parent_odp_id')->map(fn ($v) => (int) $v)->all();
        $rootIds = array_values(array_unique(array_merge($ids, $parents)));
        $children = Odp::whereIn('parent_odp_id', $rootIds)->pluck('id')->map(fn ($v) => (int) $v)->all();

        return array_values(array_unique(array_merge($rootIds, $children)));
    }

    protected function ensureNetworkDataAccess(): void
    {
        $user = auth()->user();
        if ($user && method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
            return;
        }
        $company = \App\Models\Company::resolveActiveCompany();
        if ($company && !$company->is_holding) {
            if (!$company->hasModule('network_data')) {
                abort(403, 'Akses modul Data Jaringan belum diaktifkan oleh Administrator Holding untuk perusahaan Anda.');
            }
            if (!$company->hasFeature('network_data_enabled')) {
                abort(403, 'Alur Data Jaringan sedang dinonaktifkan pada pengaturan fleksibilitas mitra Anda.');
            }
        }
    }

    public function index(Request $request): Response
    {
        @ini_set('memory_limit', '512M');
        error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

        $user = auth()->user();
        if ($user && !$user->isAdmin() && !$user->can('menu_network_data')) {
            abort(403, 'Anda tidak memiliki hak akses ke menu Data Jaringan.');
        }

        $this->ensureNetworkDataAccess();

        // Get filter inputs
        $oltId = $request->input('olt_id');
        $odcId = $request->input('odc_id');
        $odpId = $request->input('odp_id');
        $areaId = $request->input('area_id');
        $status = $request->input('status');
        $search = $request->input('search');
        $split = $request->input('split');
        if (is_string($search)) {
            $search = trim($search);
        }
        if (is_string($split)) {
            $split = trim($split);
        }

        // Fast-path cache (60 detik) untuk tampilan default tanpa filter (saat klik menu Data Jaringan)
        $isUnfilteredDefault = !$oltId && !$odcId && !$odpId && !$areaId && !$status && !$search && !$split && !$request->boolean('refresh');
        $companyKey = session('active_company_id') ?: ($user?->company_id ?: 'default');
        $userScopeKey = ($user && !$user->isAdmin() && !$user->can('network_data_view_all'))
            ? ('u' . $user->id . '_' . md5(implode(',', $user->getAccessibleAreaIds())))
            : 'all';
        $maskFlag = \App\Services\DataPrivacyMaskingService::isEnabledForUser($user, 'network_data') ? 'm1' : 'm0';
        $defaultCacheKey = "network_data_idx_v1_c{$companyKey}_{$userScopeKey}_{$maskFlag}";

        if ($isUnfilteredDefault && \Illuminate\Support\Facades\Cache::has($defaultCacheKey)) {
            return Inertia::render('NetworkData/Index', \Illuminate\Support\Facades\Cache::get($defaultCacheKey));
        }

        // Helper closures untuk klasifikasi Split
        $isOdcSplit = function ($query) {
            $query->where(function ($q) {
                $q->where('is_split', true)
                  ->orWhere('type', 'Split')
                  ->orWhereNotNull('parent_odc_id')
                  ->orWhereHas('children');
            });
        };

        $isOdcNonSplit = function ($query) {
            $query->where(function ($q) {
                $q->where('is_split', false)->orWhereNull('is_split');
            })->where(function ($q) {
                $q->where('type', '!=', 'Split')->orWhereNull('type');
            })->whereNull('parent_odc_id')
              ->doesntHave('children');
        };

        $isOdpSplit = function ($query) {
            $query->where(function ($q) {
                $q->where('is_split', true)
                  ->orWhere('type', 'Split 2')
                  ->orWhere('type', 'Split')
                  ->orWhereNotNull('parent_odp_id')
                  ->orWhereHas('children');
            });
        };

        $isOdpNonSplit = function ($query) {
            $query->where(function ($q) {
                $q->where('is_split', false)->orWhereNull('is_split');
            })->where(function ($q) {
                $q->whereNotIn('type', ['Split 2', 'Split'])->orWhereNull('type');
            })->whereNull('parent_odp_id')
              ->doesntHave('children');
        };

        // Prepare phone and SN/MAC search variants
        $phoneVariants = [];
        $cleanAlnum = '';
        $statusMatches = [];
        $lowerSearch = '';
        if ($search) {
            $cleanAlnum = preg_replace('/[^a-zA-Z0-9]/', '', $search);
            $digitsOnly = preg_replace('/\D/', '', $search);
            if (strlen($digitsOnly) >= 5) {
                $phoneVariants[] = $digitsOnly;
                if (str_starts_with($digitsOnly, '0')) {
                    $phoneVariants[] = '62' . substr($digitsOnly, 1);
                } elseif (str_starts_with($digitsOnly, '62')) {
                    $phoneVariants[] = '0' . substr($digitsOnly, 2);
                }
            }
            $lowerSearch = strtolower($search);
            if (in_array($lowerSearch, ['aktif', 'active'])) $statusMatches[] = 'active';
            if (in_array($lowerSearch, ['berhenti', 'stop', 'terminated', 'cabut'])) $statusMatches[] = 'terminated';
            if (in_array($lowerSearch, ['isolir', 'suspend', 'suspended'])) $statusMatches[] = 'suspended';
        }

        $oltColumns = 'id,name,pon_vlans' . (Schema::hasColumn('olts', 'default_vlan') ? ',default_vlan' : '');
        $odcRelations = [
            'olt:' . $oltColumns,
            'area:id,name',
            'parent:id,name,capacity,olt_id,pon_port,splitter_ratio,type,is_split,location,parent_odc_id',
            'children:id,name,capacity,olt_id,pon_port,splitter_ratio,type,is_split,location,parent_odc_id',
        ];

        $odpRelations = [
            'odc:id,name,capacity,olt_id,area_id,pon_port,splitter_ratio,type,is_split,location,parent_odc_id,start_point,end_point,cable_pull',
            'odc.olt:' . $oltColumns,
            'odc.area:id,name',
            'odc.parent:id,name,capacity,olt_id,pon_port,splitter_ratio,type,is_split,location,parent_odc_id',
            'odc.children:id,name,capacity,olt_id,pon_port,splitter_ratio,type,is_split,location,parent_odc_id',
            'olt:' . $oltColumns,
            'area:id,name',
            'parent:id,name,odc_id,total_ports,used_ports,type,is_split,parent_odp_id',
            'children:id,name,odc_id,total_ports,used_ports,type,is_split,parent_odp_id',
            'onts' => function ($oq) {
                $oq->select(['id', 'odp_id', 'port_number', 'customer_id', 'serial_number', 'mac_address', 'brand', 'model', 'pppoe_user', 'vlan_id', 'hotspot_vlan_id', 'status'])
                   ->with('customer:id,customer_code,name,phone,address,status,service_status,activation_date,created_at');
            },
            'surveys' => function ($sq) {
                $sq->select(['id', 'odp_id', 'port_number', 'customer_id', 'created_at'])
                   ->with('customer:id,customer_code,name,status');
            },
        ];

        $expandedOdcFilterIds = $odcId ? $this->expandSplitOdcIds([(int) $odcId]) : [];
        $expandedOdpFilterIds = $odpId ? $this->expandSplitOdpIds([(int) $odpId]) : [];

        if (\App\Services\DataPrivacyMaskingService::isEnabledForUser($user, 'network_data')) {
            $maskedCustomerIds = \App\Services\DataPrivacyMaskingService::getMaskedCustomerIds();
            $odpRelations['onts'] = function($oq) use ($maskedCustomerIds) {
                $oq->select(['id', 'odp_id', 'port_number', 'customer_id', 'serial_number', 'mac_address', 'brand', 'model', 'pppoe_user', 'vlan_id', 'hotspot_vlan_id', 'status'])
                   ->where(function($q) use ($maskedCustomerIds) {
                       $q->whereNull('customer_id')
                         ->orWhereIn('customer_id', !empty($maskedCustomerIds) ? $maskedCustomerIds : [0]);
                   })->with('customer:id,customer_code,name,phone,address,status,service_status,activation_date,created_at');
            };
        }

        // Base ODP query with relations
        $odpQuery = Odp::with($odpRelations);
        DataScopeService::applyOdpScope($odpQuery, $user);

        // Apply filters
        if ($oltId) {
            $odpQuery->where(function ($q) use ($oltId) {
                if (Schema::hasColumn('odps', 'olt_id')) {
                    $q->where('olt_id', $oltId)->orWhereHas('odc', fn ($oq) => $oq->where('olt_id', $oltId));
                } else {
                    $q->whereHas('odc', fn ($oq) => $oq->where('olt_id', $oltId));
                }
            });
        }
        if (!empty($expandedOdcFilterIds)) {
            $odpQuery->whereIn('odc_id', $expandedOdcFilterIds);
        }
        if (!empty($expandedOdpFilterIds)) {
            $odpQuery->whereIn('id', $expandedOdpFilterIds);
        }
        if ($areaId) {
            $odpQuery->where(function ($q) use ($areaId) {
                if (is_numeric($areaId)) {
                    $q->where('area_id', (int) $areaId)
                      ->orWhere(function ($fallback) use ($areaId) {
                          $fallback->whereNull('area_id')
                              ->whereHas('odc', fn($odcq) => $odcq->where('area_id', (int) $areaId));
                      });
                } else {
                    $q->whereHas('area', fn($aq) => $aq->where('name', $areaId))
                      ->orWhere(function ($fallback) use ($areaId) {
                          $fallback->whereNull('area_id')
                              ->whereHas('odc.area', fn($aq) => $aq->where('name', $areaId));
                      });
                }
            });
        }
        if ($status) {
            $odpQuery->where('status', $status);
        }
        if ($split) {
            if ($split === 'all_split' || $split === 'split' || $split === 'true' || $split === '1') {
                $odpQuery->where(function ($q) use ($isOdpSplit, $isOdcSplit) {
                    $q->where($isOdpSplit)
                      ->orWhereHas('odc', $isOdcSplit);
                });
            } elseif ($split === 'odc_split') {
                $odpQuery->whereHas('odc', $isOdcSplit);
            } elseif ($split === 'odp_split') {
                $odpQuery->where($isOdpSplit);
            } elseif ($split === 'non_split' || $split === 'normal') {
                $odpQuery->where($isOdpNonSplit)
                         ->where(function ($q) use ($isOdcNonSplit) {
                             $q->doesntHave('odc')->orWhereHas('odc', $isOdcNonSplit);
                         });
            } elseif (str_starts_with($split, 'ratio:') || preg_match('/^1:\d+/', $split)) {
                $ratioVal = str_starts_with($split, 'ratio:') ? substr($split, 6) : $split;
                $odpQuery->whereHas('odc', function ($odcq) use ($ratioVal) {
                    $odcq->where('splitter_ratio', 'like', "%{$ratioVal}%");
                });
            }
        }
        if ($search) {
            $odpQuery->where(function ($q) use ($search, $cleanAlnum, $phoneVariants, $lowerSearch, $statusMatches) {
                // ODP basic info
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%")
                  ->orWhere('start_point', 'like', "%{$search}%")
                  ->orWhere('end_point', 'like', "%{$search}%");

                // ODP Area
                $q->orWhereHas('area', fn ($aq) => $aq->where('name', 'like', "%{$search}%"));

                // ODP Split parent/children
                $q->orWhereHas('parent', fn ($pq) => $pq->where('name', 'like', "%{$search}%")->orWhere('address', 'like', "%{$search}%"))
                  ->orWhereHas('children', fn ($cq) => $cq->where('name', 'like', "%{$search}%")->orWhere('address', 'like', "%{$search}%"));

                // ODC relations
                $q->orWhereHas('odc', function ($odcq) use ($search) {
                    $odcq->where('name', 'like', "%{$search}%")
                         ->orWhere('location', 'like', "%{$search}%")
                         ->orWhere('description', 'like', "%{$search}%")
                         ->orWhereHas('area', fn ($aq) => $aq->where('name', 'like', "%{$search}%"))
                         ->orWhereHas('parent', fn ($pq) => $pq->where('name', 'like', "%{$search}%"))
                         ->orWhereHas('children', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
                });

                // OLT relations
                $q->orWhereHas('odc.olt', function ($olq) use ($search) {
                    $olq->where('name', 'like', "%{$search}%")
                        ->orWhere('ip_address', 'like', "%{$search}%")
                        ->orWhere('pon_vlans', 'like', "%{$search}%");
                });

                // ONTs search (SN, MAC, Brand, Model, PPPoE, IP, VLAN, WiFi)
                $q->orWhereHas('onts', function ($oq) use ($search, $cleanAlnum, $phoneVariants, $statusMatches, $lowerSearch) {
                    $oq->where('serial_number', 'like', "%{$search}%")
                       ->orWhere('mac_address', 'like', "%{$search}%")
                       ->orWhere('brand', 'like', "%{$search}%")
                       ->orWhere('model', 'like', "%{$search}%")
                       ->orWhere('pppoe_user', 'like', "%{$search}%")
                       ->orWhere('ip_login', 'like', "%{$search}%")
                       ->orWhere('wifi_ssid', 'like', "%{$search}%")
                       ->orWhere('vlan_id', 'like', "%{$search}%")
                       ->orWhere('hotspot_vlan_id', 'like', "%{$search}%");

                    if (strlen($cleanAlnum) >= 4) {
                        $oq->orWhereRaw("REPLACE(REPLACE(serial_number, ':', ''), '-', '') LIKE ?", ["%{$cleanAlnum}%"])
                           ->orWhereRaw("REPLACE(REPLACE(mac_address, ':', ''), '-', '') LIKE ?", ["%{$cleanAlnum}%"]);
                    }

                    // Customer relations
                    $oq->orWhereHas('customer', function ($cq) use ($search, $phoneVariants, $statusMatches, $lowerSearch) {
                        $cq->where('name', 'like', "%{$search}%")
                           ->orWhere('customer_code', 'like', "%{$search}%")
                           ->orWhere('address', 'like', "%{$search}%")
                           ->orWhere('email', 'like', "%{$search}%")
                           ->orWhere('area', 'like', "%{$search}%")
                           ->orWhereHas('areaModel', fn ($aq) => $aq->where('name', 'like', "%{$search}%"));

                        foreach ($phoneVariants as $pv) {
                            $cq->orWhere('phone', 'like', "%{$pv}%");
                        }

                        if (!empty($statusMatches)) {
                            $cq->orWhereIn('status', $statusMatches);
                        }

                        if (stripos($lowerSearch, 'gratis') !== false) {
                            $cq->orWhere('service_status', 'gratis');
                        }
                    });
                });

                // Surveys / Reserved Ports
                $q->orWhereHas('surveys.customer', function ($scq) use ($search, $phoneVariants) {
                    $scq->where('name', 'like', "%{$search}%")
                        ->orWhere('customer_code', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%");
                    foreach ($phoneVariants as $pv) {
                        $scq->orWhere('phone', 'like', "%{$pv}%");
                    }
                });
            });
        }

        $odps = $odpQuery
            ->orderByRaw('COALESCE(parent_odp_id, id) ASC, CASE WHEN parent_odp_id IS NULL THEN 0 ELSE 1 END ASC, id ASC')
            ->get();

        // Jika hasil pencarian Pelanggan/ONT mengenai salah satu unit dari pasangan ODP Split 2,
        // sertakan juga unit pasangannya (Induk / Lanjutan) agar keduanya tetap tampil berdampingan utuh!
        if ($odps->isNotEmpty() && !$status && $split !== 'non_split' && !str_starts_with((string)$split, 'ratio:')) {
            $currentOdpIds = $odps->pluck('id')->map(fn ($v) => (int) $v)->all();
            $allSplitPartnerOdpIds = $this->expandSplitOdpIds($currentOdpIds);
            $missingPartnerOdpIds = array_values(array_diff($allSplitPartnerOdpIds, $currentOdpIds));

            if (!empty($missingPartnerOdpIds)) {
                $partnerOdpQuery = Odp::with($odpRelations)->whereIn('id', $missingPartnerOdpIds);
                DataScopeService::applyOdpScope($partnerOdpQuery, $user);
                $partnerOdps = $partnerOdpQuery->get();
                if ($partnerOdps->isNotEmpty()) {
                    $odps = $odps->concat($partnerOdps)->unique('id')->values();
                }
            }
        }

        self::prepareOdpOntRelations($odps);

        // Kumpulkan seluruh ODC yang relevan agar pasangan ODC Split (termasuk unit yang belum punya ODP) selalu tampil berdampingan!
        $candidateOdcIds = $odps->pluck('odc_id')->filter()->map(fn ($v) => (int) $v)->unique()->values()->all();

        if (!$odpId && !$status && $split !== 'odp_split') {
            $extraOdcQuery = Odc::query();
            DataScopeService::applyOdcScope($extraOdcQuery, $user);

            if ($oltId) {
                $extraOdcQuery->where('olt_id', $oltId);
            }
            if ($areaId) {
                $extraOdcQuery->where(function ($q) use ($areaId) {
                    if (is_numeric($areaId)) {
                        $q->where('area_id', (int) $areaId);
                    } else {
                        $q->whereHas('area', fn ($aq) => $aq->where('name', $areaId));
                    }
                });
            }

            if (!empty($expandedOdcFilterIds)) {
                $extraOdcQuery->whereIn('id', $expandedOdcFilterIds);
            } elseif ($search) {
                $extraOdcQuery->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('location', 'like', "%{$search}%")
                      ->orWhere('description', 'like', "%{$search}%")
                      ->orWhereHas('area', fn ($aq) => $aq->where('name', 'like', "%{$search}%"))
                      ->orWhereHas('parent', fn ($pq) => $pq->where('name', 'like', "%{$search}%"))
                      ->orWhereHas('children', fn ($cq) => $cq->where('name', 'like', "%{$search}%"))
                      ->orWhereHas('olt', fn ($oq) => $oq->where('name', 'like', "%{$search}%")->orWhere('ip_address', 'like', "%{$search}%"));
                });
            } else {
                if ($split === 'all_split' || $split === 'odc_split' || $split === 'split') {
                    $extraOdcQuery->where($isOdcSplit);
                } elseif ($split === 'non_split') {
                    $extraOdcQuery->where($isOdcNonSplit);
                } elseif (str_starts_with((string)$split, 'ratio:') || preg_match('/^1:\d+/', (string)$split)) {
                    $ratioVal = str_starts_with($split, 'ratio:') ? substr($split, 6) : $split;
                    $extraOdcQuery->where('splitter_ratio', 'like', "%{$ratioVal}%");
                } else {
                    // Tanpa filter ODP/Status/Search: sertakan seluruh ODC bertipe Split agar pasangan Induk & Lanjutan tidak pernah hilang meskipun 0 ODP
                    $extraOdcQuery->where(function ($q) {
                        $q->where('is_split', true)
                          ->orWhere('type', 'Split')
                          ->orWhereNotNull('parent_odc_id')
                          ->orWhereHas('children');
                    });
                }
            }

            $extraIds = $extraOdcQuery->pluck('id')->map(fn ($v) => (int) $v)->all();
            $candidateOdcIds = array_values(array_unique(array_merge($candidateOdcIds, $extraIds)));
        }

        $finalDisplayOdcIds = ($split === 'non_split') ? $candidateOdcIds : $this->expandSplitOdcIds($candidateOdcIds);
        $displayOdcs = collect();
        if (!empty($finalDisplayOdcIds)) {
            $displayOdcQuery = Odc::with($odcRelations)
                ->whereIn('id', $finalDisplayOdcIds)
                ->orderByRaw('COALESCE(parent_odc_id, id) ASC, CASE WHEN parent_odc_id IS NULL THEN 0 ELSE 1 END ASC, id ASC');
            DataScopeService::applyOdcScope($displayOdcQuery, $user);

            if ($split === 'odc_split') {
                $displayOdcQuery->where($isOdcSplit);
            } elseif ($split === 'non_split') {
                $displayOdcQuery->where($isOdcNonSplit);
            } elseif (str_starts_with((string)$split, 'ratio:') || preg_match('/^1:\d+/', (string)$split)) {
                $ratioVal = str_starts_with($split, 'ratio:') ? substr($split, 6) : $split;
                $displayOdcQuery->where('splitter_ratio', 'like', "%{$ratioVal}%");
            }

            $displayOdcs = $displayOdcQuery->get();
        }

        // Analytics/Stats with data scope
        $baseOdcQuery = Odc::query();
        DataScopeService::applyOdcScope($baseOdcQuery, $user);
        if ($oltId) {
            $baseOdcQuery->where('olt_id', $oltId);
        }
        if ($areaId) {
            $baseOdcQuery->where(function ($q) use ($areaId) {
                if (is_numeric($areaId)) $q->where('area_id', $areaId);
                else $q->whereHas('area', fn($aq) => $aq->where('name', $areaId));
            });
        }
        if ($split) {
            if ($split === 'all_split' || $split === 'split' || $split === 'odc_split') {
                $baseOdcQuery->where($isOdcSplit);
            } elseif ($split === 'odp_split') {
                $baseOdcQuery->whereHas('odps', $isOdpSplit);
            } elseif ($split === 'non_split') {
                $baseOdcQuery->where($isOdcNonSplit);
            } elseif (str_starts_with($split, 'ratio:') || preg_match('/^1:\d+/', $split)) {
                $ratioVal = str_starts_with($split, 'ratio:') ? substr($split, 6) : $split;
                $baseOdcQuery->where('splitter_ratio', 'like', "%{$ratioVal}%");
            }
        }
        $totalOdc = $baseOdcQuery->count();

        $baseOdpQuery = Odp::query();
        DataScopeService::applyOdpScope($baseOdpQuery, $user);
        if ($oltId) {
            $baseOdpQuery->where(function ($q) use ($oltId) {
                if (Schema::hasColumn('odps', 'olt_id')) {
                    $q->where('olt_id', $oltId)->orWhereHas('odc', fn ($oq) => $oq->where('olt_id', $oltId));
                } else {
                    $q->whereHas('odc', fn ($oq) => $oq->where('olt_id', $oltId));
                }
            });
        }
        if (!empty($expandedOdcFilterIds)) {
            $baseOdpQuery->whereIn('odc_id', $expandedOdcFilterIds);
        }
        if ($areaId) {
            $baseOdpQuery->where(function ($q) use ($areaId) {
                if (is_numeric($areaId)) {
                    $q->where('area_id', (int) $areaId)
                      ->orWhere(function ($fallback) use ($areaId) {
                          $fallback->whereNull('area_id')
                              ->whereHas('odc', fn($odcq) => $odcq->where('area_id', (int) $areaId));
                      });
                } else {
                    $q->whereHas('area', fn($aq) => $aq->where('name', $areaId))
                      ->orWhere(function ($fallback) use ($areaId) {
                          $fallback->whereNull('area_id')
                              ->whereHas('odc.area', fn($aq) => $aq->where('name', $areaId));
                      });
                }
            });
        }
        if ($status) {
            $baseOdpQuery->where('status', $status);
        }
        if ($split) {
            if ($split === 'all_split' || $split === 'split') {
                $baseOdpQuery->where(function ($q) use ($isOdpSplit, $isOdcSplit) {
                    $q->where($isOdpSplit)->orWhereHas('odc', $isOdcSplit);
                });
            } elseif ($split === 'odc_split') {
                $baseOdpQuery->whereHas('odc', $isOdcSplit);
            } elseif ($split === 'odp_split') {
                $baseOdpQuery->where($isOdpSplit);
            } elseif ($split === 'non_split') {
                $baseOdpQuery->where($isOdpNonSplit)->where(function ($q) use ($isOdcNonSplit) {
                    $q->doesntHave('odc')->orWhereHas('odc', $isOdcNonSplit);
                });
            } elseif (str_starts_with($split, 'ratio:') || preg_match('/^1:\d+/', $split)) {
                $ratioVal = str_starts_with($split, 'ratio:') ? substr($split, 6) : $split;
                $baseOdpQuery->whereHas('odc', function ($odcq) use ($ratioVal) {
                    $odcq->where('splitter_ratio', 'like', "%{$ratioVal}%");
                });
            }
        }
        $totalOdp = (clone $baseOdpQuery)->count();
        $totalPort = (clone $baseOdpQuery)->sum('total_ports');
        $portTerpakai = (clone $baseOdpQuery)->sum('used_ports');
        $portTersedia = max(0, $totalPort - $portTerpakai);

        $baseCustomerQuery = Customer::query();
        DataScopeService::applyCustomerScope($baseCustomerQuery, $user, 'network_data');
        if ($areaId) {
            $baseCustomerQuery->where(function ($q) use ($areaId) {
                if (is_numeric($areaId)) {
                    $q->where('area_id', $areaId)->orWhere('area', \App\Models\Area::where('id', $areaId)->value('name'));
                } else {
                    $q->where('area', $areaId)->orWhereHas('areaModel', fn($aq) => $aq->where('name', $areaId));
                }
            });
        }

        $pelangganAktif = (clone $baseCustomerQuery)->where('status', 'active')->count();
        $pelangganGratis = (clone $baseCustomerQuery)->where('service_status', 'gratis')->where('status', 'active')->count();
        $pelangganOffline = (clone $baseCustomerQuery)->whereIn('status', ['suspended', 'terminated'])->count();
        $stopPermanen = (clone $baseCustomerQuery)->where('status', 'terminated')->count();

        $baseCbpQuery = \App\Models\CbpRequest::whereIn('status', ['pending', 'assigned']);
        DataScopeService::applyCbpScope($baseCbpQuery, $user);
        $totalProsesCbp = (clone $baseCbpQuery)->count();
        
        $termCustQuery = Customer::where('status', 'terminated')
            ->select(['id', 'customer_code', 'name', 'status', 'notes', 'updated_at', 'area_id'])
            ->with([
                'ont:id,customer_id,odp_id,port_number',
                'ont.odp:id,name',
                'latestCbpRequest.technicians:id,name',
            ]);
        DataScopeService::applyCustomerScope($termCustQuery, $user, 'network_data');
        $terminatedCustomers = $termCustQuery->get();

        $cbpQuery = \App\Models\CbpRequest::whereIn('status', ['pending', 'assigned'])
            ->select(['id', 'cbp_number', 'customer_id', 'status', 'assigned_to', 'notes', 'created_at'])
            ->with([
                'customer:id,customer_code,name',
                'technicians:id,name',
            ]);
        DataScopeService::applyCbpScope($cbpQuery, $user);
        $cbpRequests = $cbpQuery->get();

        $oltFilterQuery = Olt::query()->select(['id', 'name', 'pon_vlans'])->orderBy('name');
        DataScopeService::applyOltScope($oltFilterQuery, $user);

        $odcFilterQuery = Odc::select(['id', 'name', 'olt_id', 'area_id', 'parent_odc_id', 'is_split'])
            ->with(['parent:id,name,parent_odc_id', 'children:id,name,parent_odc_id'])
            ->orderByRaw('COALESCE(parent_odc_id, id) ASC, CASE WHEN parent_odc_id IS NULL THEN 0 ELSE 1 END ASC, id ASC');
        DataScopeService::applyOdcScope($odcFilterQuery, $user);

        $odpFilterQuery = Odp::select(['id', 'name', 'odc_id', 'area_id', 'parent_odp_id', 'is_split', 'total_ports', 'used_ports'])
            ->with(['parent:id,name,parent_odp_id', 'children:id,name,parent_odp_id'])
            ->orderByRaw('COALESCE(parent_odp_id, id) ASC, CASE WHEN parent_odp_id IS NULL THEN 0 ELSE 1 END ASC, id ASC');
        DataScopeService::applyOdpScope($odpFilterQuery, $user);

        $payload = [
            'olts' => $oltFilterQuery->get()->toArray(),
            'odcs' => $odcFilterQuery->get()->toArray(),
            'display_odcs' => $displayOdcs instanceof \Illuminate\Support\Collection ? $displayOdcs->toArray() : $displayOdcs,
            'odps_filter' => $odpFilterQuery->get()->toArray(),
            'areas' => DataScopeService::getScopedAreas($user, 'network_data'),
            'odps' => $odps instanceof \Illuminate\Support\Collection ? $odps->toArray() : $odps,
            'splitter_ratios' => Odc::query()
                ->whereNotNull('splitter_ratio')
                ->where('splitter_ratio', '!=', '')
                ->distinct()
                ->pluck('splitter_ratio')
                ->map(fn ($r) => trim($r))
                ->filter()
                ->unique()
                ->values()
                ->all(),
            'stats' => [
                'total_odc' => $totalOdc,
                'total_odp' => $totalOdp,
                'total_port' => $totalPort,
                'port_terpakai' => $portTerpakai,
                'port_tersedia' => $portTersedia,
                'pelanggan_aktif' => $pelangganAktif,
                'pelanggan_gratis' => $pelangganGratis,
                'pelanggan_offline' => $pelangganOffline,
                'stop_permanen' => $stopPermanen,
                'proses_cbp' => $totalProsesCbp,
            ],
            'terminated_customers' => $terminatedCustomers->toArray(),
            'cbp_requests' => $cbpRequests->toArray(),
            'filters' => $request->only(['olt_id', 'odc_id', 'odp_id', 'area_id', 'status', 'search', 'split']),
        ];

        if ($isUnfilteredDefault) {
            \Illuminate\Support\Facades\Cache::put($defaultCacheKey, $payload, 60);
        }

        return Inertia::render('NetworkData/Index', $payload);
    }

    public function terminated(Request $request): Response
    {
        @ini_set('memory_limit', '512M');

        $user = auth()->user();
        if ($user && !$user->isAdmin() && !$user->can('menu_network_data_terminated') && !$user->can('menu_cbp')) {
            abort(403, 'Anda tidak memiliki hak akses ke menu Cabut Perangkat.');
        }
        $this->ensureNetworkDataAccess();

        $search = $request->input('search');
        $statusCbp = $request->input('status_cbp', 'all');
        $portStatus = $request->input('port_status', 'all');
        $areaId = $request->input('area_id');
        $odcId = $request->input('odc_id');
        $odpId = $request->input('odp_id');
        $technicianId = $request->input('technician_id');
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        $dateType = $request->input('date_type', 'updated');
        $sortBy = $request->input('sort_by', 'latest');
        $perPage = (int) $request->input('per_page', 20);
        if (!in_array($perPage, [15, 20, 25, 50, 100])) {
            $perPage = 20;
        }

        // Base Query with Data Scope
        $baseQuery = Customer::where('status', 'terminated');
        DataScopeService::applyCustomerScope($baseQuery, $user, 'network_data');

        // KPI Counts mengikuti cakupan wilayah / ODC / ODP yang aktif (tetapi independen dari card status_cbp / port_status agar kartu tetap interaktif)
        $countsQuery = clone $baseQuery;
        if (!empty($areaId)) {
            $countsQuery->where(function ($q) use ($areaId) {
                $q->where('area_id', $areaId)
                  ->orWhereHas('ont.odp', function ($odpq) use ($areaId) {
                      $odpq->where('area_id', $areaId);
                  });
            });
        }
        if (!empty($odcId)) {
            $countsQuery->whereHas('ont.odp', function ($odpq) use ($odcId) {
                $odpq->where('odc_id', $odcId);
            });
        }
        if (!empty($odpId)) {
            $countsQuery->whereHas('ont', function ($oq) use ($odpId) {
                $oq->where('odp_id', $odpId);
            });
        }

        $totalTerminated = (clone $countsQuery)->count();

        $portOccupied = (clone $countsQuery)->whereHas('ont')->where(function ($q) {
            $q->whereDoesntHave('cbpRequests')
              ->orWhereHas('latestCbpRequest', function ($cq) {
                  $cq->where('status', '!=', 'completed');
              });
        })->count();

        $noCbp = (clone $countsQuery)->whereDoesntHave('cbpRequests')->count();

        $cbpInProcess = (clone $countsQuery)->whereHas('latestCbpRequest', function ($cq) {
            $cq->whereIn('status', ['pending', 'assigned']);
        })->count();

        $cbpCompleted = (clone $countsQuery)->whereHas('latestCbpRequest', function ($cq) {
            $cq->where('status', 'completed');
        })->count();

        $noOnt = (clone $countsQuery)->whereDoesntHave('ont')->count();

        $counts = [
            'total' => $totalTerminated,
            'port_occupied' => $portOccupied,
            'no_cbp' => $noCbp,
            'in_process' => $cbpInProcess,
            'completed' => $cbpCompleted,
            'no_ont' => $noOnt,
        ];

        // Filtered Query
        $query = clone $baseQuery;
        $query->with([
            'ont.odp.area',
            'ont.odp.odc.olt',
            'areaModel',
            'latestCbpRequest.technicians'
        ]);

        // 1. Smart Search
        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('customer_code', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%")
                  ->orWhereHas('ont', function ($oq) use ($search) {
                      $oq->where('serial_number', 'like', "%{$search}%")
                         ->orWhere('ont_id', 'like', "%{$search}%")
                         ->orWhereHas('odp', function ($odpq) use ($search) {
                             $odpq->where('name', 'like', "%{$search}%");
                         });
                  })
                  ->orWhereHas('latestCbpRequest', function ($cq) use ($search) {
                      $cq->where('cbp_number', 'like', "%{$search}%");
                  });
            });
        }

        // 2. Filter Status CBP
        if ($statusCbp === 'no_request') {
            $query->whereDoesntHave('cbpRequests');
        } elseif ($statusCbp === 'in_process') {
            $query->whereHas('latestCbpRequest', function ($cq) {
                $cq->whereIn('status', ['pending', 'assigned']);
            });
        } elseif (in_array($statusCbp, ['pending', 'assigned', 'completed', 'canceled'])) {
            $query->whereHas('latestCbpRequest', function ($cq) use ($statusCbp) {
                $cq->where('status', $statusCbp);
            });
        }

        // 3. Filter Port Status
        if ($portStatus === 'occupied') {
            $query->whereHas('ont')->where(function ($q) {
                $q->whereDoesntHave('cbpRequests')
                  ->orWhereHas('latestCbpRequest', function ($cq) {
                      $cq->where('status', '!=', 'completed');
                  });
            });
        } elseif ($portStatus === 'freed') {
            $query->whereHas('latestCbpRequest', function ($cq) {
                $cq->where('status', 'completed');
            });
        } elseif ($portStatus === 'no_ont') {
            $query->whereDoesntHave('ont');
        }

        // 4. Filter Area
        if (!empty($areaId)) {
            $query->where(function ($q) use ($areaId) {
                $q->where('area_id', $areaId)
                  ->orWhereHas('ont.odp', function ($odpq) use ($areaId) {
                      $odpq->where('area_id', $areaId);
                  });
            });
        }

        // 5. Filter ODC
        if (!empty($odcId)) {
            $query->whereHas('ont.odp', function ($odpq) use ($odcId) {
                $odpq->where('odc_id', $odcId);
            });
        }

        // 6. Filter ODP
        if (!empty($odpId)) {
            $query->whereHas('ont', function ($oq) use ($odpId) {
                $oq->where('odp_id', $odpId);
            });
        }

        // 7. Filter Technician
        if (!empty($technicianId)) {
            $query->whereHas('latestCbpRequest.technicians', function ($tq) use ($technicianId) {
                $tq->where('users.id', $technicianId);
            });
        }

        // 8. Filter Date Range
        if (!empty($dateFrom) || !empty($dateTo)) {
            if ($dateType === 'scheduled') {
                $query->whereHas('latestCbpRequest', function ($cq) use ($dateFrom, $dateTo) {
                    if (!empty($dateFrom)) $cq->whereDate('scheduled_date', '>=', $dateFrom);
                    if (!empty($dateTo)) $cq->whereDate('scheduled_date', '<=', $dateTo);
                });
            } elseif ($dateType === 'completed') {
                $query->whereHas('latestCbpRequest', function ($cq) use ($dateFrom, $dateTo) {
                    if (!empty($dateFrom)) $cq->whereDate('completed_at', '>=', $dateFrom);
                    if (!empty($dateTo)) $cq->whereDate('completed_at', '<=', $dateTo);
                });
            } else {
                if (!empty($dateFrom)) $query->whereDate('customers.updated_at', '>=', $dateFrom);
                if (!empty($dateTo)) $query->whereDate('customers.updated_at', '<=', $dateTo);
            }
        }

        // 9. Sorting
        switch ($sortBy) {
            case 'oldest':
                $query->oldest('customers.updated_at');
                break;
            case 'name_asc':
                $query->orderBy('customers.name', 'asc');
                break;
            case 'name_desc':
                $query->orderBy('customers.name', 'desc');
                break;
            case 'code_asc':
                $query->orderBy('customers.customer_code', 'asc');
                break;
            case 'odp_name':
                $query->orderBy(
                    Odp::select('odps.name')
                        ->join('onts', 'onts.odp_id', '=', 'odps.id')
                        ->whereColumn('onts.customer_id', 'customers.id')
                        ->orderBy('onts.id', 'desc')
                        ->limit(1),
                    'asc'
                );
                break;
            case 'latest':
            default:
                $query->latest('customers.updated_at');
                break;
        }

        $customers = $query->paginate($perPage)->withQueryString();

        // Auxiliary Master Data for Dropdowns
        $areas = DataScopeService::getScopedAreas($user, 'network_data');

        $odcQuery = Odc::select(['id', 'name', 'area_id'])->orderBy('name');
        DataScopeService::applyOdcScope($odcQuery, $user);
        $odcs = $odcQuery->get();

        $odpQuery = Odp::select(['id', 'name', 'odc_id', 'area_id'])->orderBy('name');
        DataScopeService::applyOdpScope($odpQuery, $user);
        $odps = $odpQuery->get();

        $technicians = User::forAssignment()->where(function ($query) {
            $query->whereHas('roles', function ($q) {
                $q->whereIn('name', ['teknisi', 'kepala teknisi', 'teknisi tim serbu', 'tim serbu', 'maintenance', 'teknisi-2', 'maintenance-1'])
                  ->orWhere('name', 'like', '%teknisi%')
                  ->orWhere('name', 'like', '%serbu%');
            })
            ->orWhereIn('role', ['teknisi', 'kepala teknisi', 'teknisi tim serbu', 'tim serbu', 'maintenance', 'teknisi-2', 'maintenance-1'])
            ->orWhere('role', 'like', '%teknisi%')
            ->orWhere('role', 'like', '%serbu%');
        })->select(['id', 'name', 'role'])->orderBy('name')->get();

        return Inertia::render('NetworkData/Terminated', [
            'customers' => $customers,
            'counts' => $counts,
            'areas' => $areas,
            'odcs' => $odcs,
            'odps' => $odps,
            'technicians' => $technicians,
            'filters' => [
                'search' => $search ?? '',
                'status_cbp' => $statusCbp,
                'port_status' => $portStatus,
                'area_id' => $areaId ? (int)$areaId : '',
                'odc_id' => $odcId ? (int)$odcId : '',
                'odp_id' => $odpId ? (int)$odpId : '',
                'technician_id' => $technicianId ? (int)$technicianId : '',
                'date_from' => $dateFrom ?? '',
                'date_to' => $dateTo ?? '',
                'date_type' => $dateType,
                'sort_by' => $sortBy,
                'per_page' => $perPage,
            ],
        ]);
    }
}
