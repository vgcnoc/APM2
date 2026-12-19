<?php

namespace App\Http\Controllers;

use App\Models\PgsTicket;
use App\Models\PgsMaterial;
use App\Models\PgsMaterialRequest;
use App\Models\Customer;
use App\Models\Area;
use App\Models\User;
use App\Models\Material;
use App\Models\MaterialTransaction;
use App\Models\MaterialTransactionItem;
use App\Models\AuditLog;
use App\Models\Ont;
use App\Services\DataScopeService;
use App\Services\RestockStockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;

class PgsController extends Controller
{
    public function __construct()
    {
        // Ensure role 'kepala teknisi' exists (cached 24 jam agar tidak query setiap request)
        try {
            \Illuminate\Support\Facades\Cache::remember('role_kepala_teknisi_exists', 86400, function () {
                Role::firstOrCreate(['name' => 'kepala teknisi']);
                return true;
            });
        } catch (\Throwable $e) {
            // ignore if table not migrated yet
        }
    }

    /**
     * Halaman Utama Penanganan Sigap (PGS) - Temuan & Penanganan Admin
     */
    public function index(Request $request)
    {
        $user = $request->user();
        if ($user && !$user->can('menu_pgs')) {
            if ($user->can('menu_pgs_laporan')) {
                return redirect()->route('pgs.laporan');
            }
            if ($user->can('menu_pgs_jadwal')) {
                return redirect()->route('pgs.jadwal');
            }
            abort(403, 'Akses ke modul PGS tidak diizinkan.');
        }

        $query = PgsTicket::with([
            'area',
            'customer.areaModel',
            'customer.package',
            'customer.ont.odp.odc',
            'creator',
            'leadTechnician',
            'technicians',
            'materials.material',
            'resolvedByUser',
            'dismantledMaterials.material',
            'dismantledMaterials.receiver',
            'dismantledMaterials.technician'
        ]);

        // Terapkan cakupan hak akses (all area, per area, karyawan sendiri)
        DataScopeService::applyPgsScope($query);

        // Filter search
        if ($request->filled('search')) {
            $search = strtolower($request->search);
            $query->where(function($q) use ($search) {
                $q->where('ticket_number', 'like', "%{$search}%")
                  ->orWhere('category', 'like', "%{$search}%")
                  ->orWhere('reported_issue', 'like', "%{$search}%")
                  ->orWhereHas('customer', function($cq) use ($search) {
                      $cq->where('name', 'like', "%{$search}%")
                         ->orWhere('customer_code', 'like', "%{$search}%")
                         ->orWhere('phone', 'like', "%{$search}%")
                         ->orWhere('address', 'like', "%{$search}%");
                  });
            });
        }

        // Filter status tab
        if ($request->filled('status') && $request->status !== 'all') {
            if ($request->status === 'completed') {
                $query->whereIn('status', ['completed', 'resolved_by_admin']);
            } else {
                $query->where('status', $request->status);
            }
        }

        // Filter priority
        if ($request->filled('priority')) {
            $query->where('priority', $request->priority);
        }

        // Filter area
        if ($request->filled('area_id')) {
            $areaModel = Area::find($request->area_id);
            $areaName = $areaModel?->name;
            $query->where(function($q) use ($request, $areaName) {
                $q->where('area_id', $request->area_id)
                  ->orWhereHas('customer', function($cq) use ($request, $areaName) {
                      $cq->where('area_id', $request->area_id)
                         ->when($areaName, fn($sub) => $sub->orWhere('area', $areaName));
                  });
            });
        }

        // Scoping for technician
        if (auth()->check() && (auth()->user()->hasAnyRole(['teknisi', 'teknisi tim serbu', 'tim serbu', 'maintenance']) || str_contains(strtolower(auth()->user()->role ?? ''), 'teknisi') || str_contains(strtolower(auth()->user()->role ?? ''), 'serbu')) && !auth()->user()->hasRole('admin') && !auth()->user()->hasRole('kepala teknisi')) {
            $query->where(function($q) {
                $q->whereHas('technicians', function($tq) {
                    $tq->where('users.id', auth()->id());
                })->orWhere('lead_technician_id', auth()->id());
            });
        }

        $tickets = $query->latest('id')->paginate($request->per_page ?? 15)->withQueryString();

        // Statistics / counts dengan cakupan hak akses dalam 1 query GROUP BY
        $baseCountQuery = PgsTicket::query();
        DataScopeService::applyPgsScope($baseCountQuery, $user);
        $statusCounts = (clone $baseCountQuery)
            ->selectRaw('status, COUNT(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status')
            ->all();

        $counts = [
            'all' => array_sum($statusCounts),
            'admin_handling' => (int) ($statusCounts['admin_handling'] ?? 0),
            'escalated_to_lead' => (int) ($statusCounts['escalated_to_lead'] ?? 0),
            'scheduled' => (int) ($statusCounts['scheduled'] ?? 0),
            'in_progress' => (int) ($statusCounts['in_progress'] ?? 0),
            'completed' => (int) (($statusCounts['completed'] ?? 0) + ($statusCounts['resolved_by_admin'] ?? 0)),
        ];

        $companyKey = session('active_company_id') ?: ($user?->company_id ?: 'default');
        $scopeKey = ($user && !$user->hasRole('admin') && !$user->can('customers_view_all'))
            ? ('u' . $user->id)
            : 'all';

        $customers = function () use ($user, $companyKey, $scopeKey) {
            return \Illuminate\Support\Facades\Cache::remember("pgk_customers_dropdown_v2_c{$companyKey}_{$scopeKey}", 60, function () use ($user) {
                $q = Customer::excludeTerminatedAndPencabutan()
                    ->whereIn('status', ['active', 'suspended', 'isolir', 'installing'])
                    ->select('id', 'name', 'customer_code', 'phone', 'address', 'area_id', 'area', 'package_id', 'is_reseller')
                    ->with(['package:id,name', 'areaModel:id,name', 'ont:id,customer_id,serial_number,status,rx_power,odp_id', 'ont.odp:id,name']);
                DataScopeService::applyCustomerScope($q, $user);
                return $q->get()->map(function ($c) {
                    $c->setAppends([]);
                    if ($c->ont) {
                        $c->ont->setAppends([]);
                        $c->ont->odp?->setAppends([]);
                    }
                    return $c->toArray();
                })->all();
            });
        };

        $technicians = User::forAssignment()->where(function ($query) {
            $query->whereHas('roles', function ($q) {
                $q->whereIn('name', ['teknisi', 'kepala teknisi', 'teknisi tim serbu', 'tim serbu', 'maintenance', 'teknisi-2', 'maintenance-1'])
                  ->orWhere('name', 'like', '%teknisi%')
                  ->orWhere('name', 'like', '%serbu%');
            })
            ->orWhereIn('role', ['teknisi', 'kepala teknisi', 'teknisi tim serbu', 'tim serbu', 'maintenance', 'teknisi-2', 'maintenance-1'])
            ->orWhere('role', 'like', '%teknisi%')
            ->orWhere('role', 'like', '%serbu%');
        })->select('id', 'name', 'phone')->orderBy('name')->get();

        $leadTechnicians = User::forAssignment()->role(['kepala teknisi', 'admin', 'noc', 'manager'])->select('id', 'name')->get();

        $materials = fn () => Material::select('id', 'name', 'category', 'unit', 'stock')->where('stock', '>', 0)->get();
        $areas = fn () => DataScopeService::getScopedAreas($user, 'pgs');

        return Inertia::render('Pgs/Index', [
            'tickets' => $tickets,
            'counts' => $counts,
            'customers' => $customers,
            'areas' => $areas,
            'technicians' => $technicians,
            'leadTechnicians' => $leadTechnicians,
            'materials' => $materials,
            'filters' => $request->only(['search', 'status', 'priority', 'area_id']),
        ]);
    }

    /**
     * Halaman Khusus Kepala Teknisi: Penjadwalan & Penyiapan Material
     */
    public function jadwal(Request $request)
    {
        $user = $request->user();
        if ($user && !$user->can('menu_pgs_jadwal')) {
            if ($user->can('menu_pgs_laporan')) {
                return redirect()->route('pgs.laporan');
            }
            if ($user->can('menu_pgs')) {
                return redirect()->route('pgs.index');
            }
            abort(403, 'Akses ke Jadwal PGS tidak diizinkan.');
        }

        $status = $request->get('status', 'active');
        $priority = $request->get('priority');
        $areaId = $request->get('area_id');
        $technicianId = $request->get('technician_id');
        $period = $request->get('period');
        $startDate = $request->get('start_date');
        $endDate = $request->get('end_date');
        $materialFilter = $request->get('material_filter');

        // Hitung counts per tab status dengan filter cakupan hak akses
        $baseCountQuery = PgsTicket::query();
        DataScopeService::applyPgsScope($baseCountQuery);

        if ($request->filled('area_id') && $request->area_id !== 'all') {
            $areaModel = Area::find($request->area_id);
            $areaName = $areaModel?->name;
            $baseCountQuery->where(function($q) use ($request, $areaName) {
                $q->where('area_id', $request->area_id)
                  ->orWhereHas('customer', function($cq) use ($request, $areaName) {
                      $cq->where('area_id', $request->area_id)
                         ->when($areaName, fn($sub) => $sub->orWhere('area', $areaName));
                  });
            });
        }

        $counts = [
            'total' => (clone $baseCountQuery)->whereIn('status', ['escalated_to_lead', 'scheduled', 'in_progress', 'completed'])->count(),
            'active' => (clone $baseCountQuery)->whereIn('status', ['escalated_to_lead', 'scheduled', 'in_progress'])->count(),
            'waiting' => (clone $baseCountQuery)->where('status', 'escalated_to_lead')->count(),
            'scheduled' => (clone $baseCountQuery)->whereIn('status', ['scheduled', 'in_progress'])->count(),
            'completed' => (clone $baseCountQuery)->where('status', 'completed')->count(),
            'with_materials' => (clone $baseCountQuery)->where(function($q) {
                $q->whereHas('materials')
                  ->orWhereHas('materialRequests')
                  ->orWhereNotNull('prepared_ont_id')
                  ->orWhere('ont_replacement_status', '!=', 'none')
                  ->orWhereHas('dismantledMaterials');
            })->count(),
        ];

        $query = PgsTicket::with([
            'area',
            'customer.areaModel',
            'customer.package',
            'customer.ont.odp',
            'creator',
            'leadTechnician',
            'technicians',
            'materials.material',
            'materialRequests.material',
            'materialRequests.requester',
            'materialRequests.reviewer',
            'preparedOnt',
            'oldOnt',
            'requestedByUser',
            'preparedByUser',
            'dismantledMaterials.receiver',
            'dismantledMaterials.technician',
            'dismantledMaterials.material',
        ]);

        // Filter: Status
        if ($status === 'waiting') {
            $query->where('status', 'escalated_to_lead');
        } elseif ($status === 'scheduled') {
            $query->where('status', 'scheduled');
        } elseif ($status === 'in_progress') {
            $query->where('status', 'in_progress');
        } elseif ($status === 'completed') {
            $query->where('status', 'completed');
        } elseif ($status === 'all') {
            $query->whereIn('status', ['escalated_to_lead', 'scheduled', 'in_progress', 'completed']);
        } else {
            $status = 'active';
            $query->whereIn('status', ['escalated_to_lead', 'scheduled', 'in_progress']);
        }

        // Terapkan cakupan hak akses (all area, per area, karyawan sendiri)
        DataScopeService::applyPgsScope($query);

        // Filter: Pencarian Cerdas (No Tiket, Masalah, Eskalasi, Nama/Kode/Telp/Alamat Pelanggan, ODP)
        if ($request->filled('search')) {
            $search = strtolower(trim($request->search));
            $query->where(function($q) use ($search) {
                $q->where('ticket_number', 'like', "%{$search}%")
                  ->orWhere('reported_issue', 'like', "%{$search}%")
                  ->orWhere('escalation_reason', 'like', "%{$search}%")
                  ->orWhereHas('customer', function($cq) use ($search) {
                      $cq->where('name', 'like', "%{$search}%")
                         ->orWhere('customer_code', 'like', "%{$search}%")
                         ->orWhere('phone', 'like', "%{$search}%")
                         ->orWhere('address', 'like', "%{$search}%");
                  })
                  ->orWhereHas('customer.ont.odp', function($oq) use ($search) {
                      $oq->where('name', 'like', "%{$search}%");
                  });
            });
        }

        // Filter: Prioritas
        if ($request->filled('priority') && $request->priority !== 'all') {
            $query->where('priority', $request->priority);
        }

        // Filter: Area / Wilayah
        if ($request->filled('area_id') && $request->area_id !== 'all') {
            $areaModel = Area::find($request->area_id);
            $areaName = $areaModel?->name;
            $query->where(function($q) use ($request, $areaName) {
                $q->where('area_id', $request->area_id)
                  ->orWhereHas('customer', function($cq) use ($request, $areaName) {
                      $cq->where('area_id', $request->area_id)
                         ->when($areaName, fn($sub) => $sub->orWhere('area', $areaName));
                  });
            });
        }

        // Filter: Teknisi Ditugaskan
        if ($request->filled('technician_id') && $request->technician_id !== 'all') {
            $techId = $request->technician_id;
            $query->whereHas('technicians', function($tq) use ($techId) {
                $tq->where('users.id', $techId);
            });
        }

        // Filter: Periode Jadwal
        if ($request->filled('period') && $request->period !== 'all') {
            if ($request->period === 'today') {
                $query->where(function($q) {
                    $q->whereDate('scheduled_date', today())
                      ->orWhereDate('created_at', today());
                });
            } elseif ($request->period === 'tomorrow') {
                $query->whereDate('scheduled_date', today()->addDay());
            } elseif ($request->period === 'this_week') {
                $query->where(function($q) {
                    $q->whereBetween('scheduled_date', [now()->startOfWeek(), now()->endOfWeek()])
                      ->orWhereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()]);
                });
            } elseif ($request->period === 'this_month') {
                $query->where(function($q) {
                    $q->whereMonth('scheduled_date', now()->month)
                      ->orWhereMonth('created_at', now()->month);
                });
            } elseif ($request->period === 'custom') {
                if ($request->filled('start_date') && $request->filled('end_date')) {
                    $query->where(function($q) use ($request) {
                        $q->whereBetween('scheduled_date', [$request->start_date, $request->end_date])
                          ->orWhereBetween('created_at', [$request->start_date . ' 00:00:00', $request->end_date . ' 23:59:59']);
                    });
                }
            }
        }

        // Filter: Material & Komponen
        if ($request->filled('material_filter') && $request->material_filter !== 'all') {
            if ($request->material_filter === 'with_materials') {
                $query->whereHas('materials');
            } elseif ($request->material_filter === 'request_pending') {
                $query->whereHas('materialRequests', function($mq) {
                    $mq->where('status', 'pending');
                });
            } elseif ($request->material_filter === 'with_ont') {
                $query->where(function($q) {
                    $q->whereNotNull('prepared_ont_id')
                      ->orWhere('ont_replacement_status', '!=', 'none');
                });
            } elseif ($request->material_filter === 'with_dismantle') {
                $query->whereHas('dismantledMaterials');
            }
        }

        $tickets = $query->latest('id')->paginate($request->per_page ?? 15)->withQueryString();

        $technicians = User::forAssignment()->where(function ($query) {
            $query->whereHas('roles', function ($q) {
                $q->whereIn('name', ['teknisi', 'kepala teknisi', 'teknisi tim serbu', 'tim serbu', 'maintenance', 'teknisi-2', 'maintenance-1'])
                  ->orWhere('name', 'like', '%teknisi%')
                  ->orWhere('name', 'like', '%serbu%');
            })
            ->orWhereIn('role', ['teknisi', 'kepala teknisi', 'teknisi tim serbu', 'tim serbu', 'maintenance', 'teknisi-2', 'maintenance-1'])
            ->orWhere('role', 'like', '%teknisi%')
            ->orWhere('role', 'like', '%serbu%');
        })->select('id', 'name', 'phone')->orderBy('name')->get();
        if ($technicians->isEmpty()) {
            $technicians = User::forAssignment()->select('id', 'name', 'phone')->get();
        }

        $materials = Material::with('stocks')
            ->where(function ($q) {
                $q->where('is_active', true)->orWhereNull('is_active');
            })
            ->orderBy('name')
            ->get();
        $materialTransactions = fn () => RestockStockService::getRestockTransactions();
        $areas = fn () => DataScopeService::getScopedAreas($user, 'pgs');
        $ontQuery = Ont::availableForAssignment()
            ->select('id', 'ont_id', 'serial_number', 'brand', 'model', 'status', 'area_id')
            ->orderBy('serial_number');
        DataScopeService::applyOntScope($ontQuery, $user);
        $availableOnts = fn () => $ontQuery->get();

        return Inertia::render('Pgs/Jadwal', [
            'tickets' => $tickets,
            'areas' => $areas,
            'technicians' => $technicians,
            'materials' => $materials,
            'materialTransactions' => $materialTransactions,
            'availableOnts' => $availableOnts,
            'counts' => $counts,
            'filters' => array_merge($request->only([
                'search', 'area_id', 'priority', 'technician_id', 'period', 'start_date', 'end_date', 'material_filter'
            ]), ['status' => $status]),
        ]);
    }

    /**
     * Halaman Khusus Teknisi: Laporan Hasil Penanganan
     */
    public function laporan(Request $request)
    {
        $user = $request->user();
        if ($user && !$user->can('menu_pgs_laporan')) {
            if ($user->can('menu_pgs')) {
                return redirect()->route('pgs.index');
            }
            if ($user->can('menu_pgs_jadwal')) {
                return redirect()->route('pgs.jadwal');
            }
            abort(403, 'Akses ke Laporan PGS tidak diizinkan.');
        }

        // Summary counts for metric cards (scoped to user's permissions)
        $baseCountQuery = PgsTicket::whereIn('status', ['scheduled', 'in_progress', 'completed']);
        DataScopeService::applyPgsScope($baseCountQuery);
        if ($request->filled('area_id') && $request->area_id !== 'all') {
            $baseCountQuery->where(function($q) use ($request) {
                $q->where('area_id', $request->area_id)
                  ->orWhereHas('customer', function($cq) use ($request) {
                      $cq->where('area_id', $request->area_id);
                  });
            });
        }
        $counts = [
            'total' => (clone $baseCountQuery)->count(),
            'scheduled' => (clone $baseCountQuery)->where('status', 'scheduled')->count(),
            'in_progress' => (clone $baseCountQuery)->where('status', 'in_progress')->count(),
            'completed' => (clone $baseCountQuery)->where('status', 'completed')->count(),
            'with_replacement' => (clone $baseCountQuery)->where(function($q) {
                $q->where('ont_replacement_status', 'installed')
                  ->orWhereHas('dismantledMaterials');
            })->count(),
        ];

        $query = PgsTicket::with([
            'area',
            'customer.areaModel',
            'customer.package',
            'customer.ont.odp',
            'creator',
            'leadTechnician',
            'technicians',
            'materials.material',
            'resolvedByUser',
            'materialRequests.material',
            'materialRequests.requester',
            'materialRequests.reviewer',
            'preparedOnt',
            'oldOnt',
            'requestedByUser',
            'preparedByUser',
            'customer.activeInstalledMaterials.material',
            'customer.installedMaterials.material',
            'dismantledMaterials.receiver',
            'dismantledMaterials.technician',
            'dismantledMaterials.material',
        ])->whereIn('status', ['scheduled', 'in_progress', 'completed']);

        // Terapkan cakupan hak akses (all area, per area, karyawan sendiri)
        DataScopeService::applyPgsScope($query);

        // Filter: Pencarian Pintar
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function($q) use ($search) {
                $q->where('ticket_number', 'like', "%{$search}%")
                  ->orWhere('action_taken', 'like', "%{$search}%")
                  ->orWhere('reported_issue', 'like', "%{$search}%")
                  ->orWhere('resolution_notes', 'like', "%{$search}%")
                  ->orWhereHas('customer', function($cq) use ($search) {
                      $cq->where('name', 'like', "%{$search}%")
                         ->orWhere('customer_code', 'like', "%{$search}%")
                         ->orWhere('phone', 'like', "%{$search}%")
                         ->orWhere('address', 'like', "%{$search}%");
                  })
                  ->orWhereHas('customer.ont.odp', function($oq) use ($search) {
                      $oq->where('name', 'like', "%{$search}%");
                  });
            });
        }

        // Filter: Status
        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        // Filter: Prioritas
        if ($request->filled('priority') && $request->priority !== 'all') {
            $query->where('priority', $request->priority);
        }

        // Filter: Area / Wilayah
        if ($request->filled('area_id') && $request->area_id !== 'all') {
            $areaModel = Area::find($request->area_id);
            $areaName = $areaModel?->name;
            $query->where(function($q) use ($request, $areaName) {
                $q->where('area_id', $request->area_id)
                  ->orWhereHas('customer', function($cq) use ($request, $areaName) {
                      $cq->where('area_id', $request->area_id)
                         ->when($areaName, fn($sub) => $sub->orWhere('area', $areaName));
                  });
            });
        }

        // Filter: Periode Tanggal
        if ($request->filled('period') && $request->period !== 'all') {
            if ($request->period === 'today') {
                $query->where(function($q) {
                    $q->whereDate('scheduled_date', today())
                      ->orWhereDate('created_at', today());
                });
            } elseif ($request->period === 'this_week') {
                $query->where(function($q) {
                    $q->whereBetween('scheduled_date', [now()->startOfWeek(), now()->endOfWeek()])
                      ->orWhereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()]);
                });
            } elseif ($request->period === 'this_month') {
                $query->where(function($q) {
                    $q->whereBetween('scheduled_date', [now()->startOfMonth(), now()->endOfMonth()])
                      ->orWhereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()]);
                });
            } elseif ($request->period === 'custom') {
                if ($request->filled('start_date') && $request->filled('end_date')) {
                    $query->where(function($q) use ($request) {
                        $q->whereBetween('scheduled_date', [$request->start_date, $request->end_date])
                          ->orWhereBetween('created_at', [$request->start_date . ' 00:00:00', $request->end_date . ' 23:59:59']);
                    });
                } elseif ($request->filled('start_date')) {
                    $query->where(function($q) use ($request) {
                        $q->whereDate('scheduled_date', '>=', $request->start_date)
                          ->orWhereDate('created_at', '>=', $request->start_date);
                    });
                } elseif ($request->filled('end_date')) {
                    $query->where(function($q) use ($request) {
                        $q->whereDate('scheduled_date', '<=', $request->end_date)
                          ->orWhereDate('created_at', '<=', $request->end_date);
                    });
                }
            }
        }

        // Filter: Pergantian Material / ONT
        if ($request->filled('has_replacement') && $request->has_replacement !== 'all') {
            if ($request->has_replacement === 'yes') {
                $query->where(function($q) {
                    $q->where('ont_replacement_status', 'installed')
                      ->orWhereHas('dismantledMaterials');
                });
            } elseif ($request->has_replacement === 'no') {
                $query->where(function($q) {
                    $q->where(function($sub) {
                        $sub->whereNull('ont_replacement_status')
                            ->orWhere('ont_replacement_status', '!=', 'installed');
                    })->whereDoesntHave('dismantledMaterials');
                });
            }
        }

        $tickets = $query->latest('id')->paginate($request->per_page ?? 15)->withQueryString();

        // Pastikan material terpasang di pelanggan telah terisi secara cerdas
        foreach ($tickets as $t) {
            if ($t->customer) {
                \App\Services\CustomerMaterialService::getOrSeedInstalledMaterials($t->customer);
                $t->customer->unsetRelation('activeInstalledMaterials');
                $t->customer->unsetRelation('installedMaterials');
                $t->customer->load('activeInstalledMaterials.material', 'installedMaterials.material');
            }
        }

        $materials = Material::with('stocks')->where(function ($q) { $q->where('is_active', true)->orWhereNull('is_active'); })->select('id', 'name', 'category', 'unit', 'stock')->orderBy('name')->get();
        $materialTransactions = fn () => RestockStockService::getRestockTransactions();
        $areas = fn () => DataScopeService::getScopedAreas($user, 'pgs');
        $ontQuery = Ont::availableForAssignment()
            ->select('id', 'ont_id', 'serial_number', 'brand', 'model', 'status', 'area_id')
            ->orderBy('serial_number');
        DataScopeService::applyOntScope($ontQuery, $user);
        $availableOnts = fn () => $ontQuery->get();

        return Inertia::render('Pgs/Laporan', [
            'tickets' => $tickets,
            'areas' => $areas,
            'materials' => $materials,
            'materialTransactions' => $materialTransactions,
            'availableOnts' => $availableOnts,
            'counts' => $counts,
            'filters' => $request->only([
                'search', 'area_id', 'status', 'priority', 'period', 'start_date', 'end_date', 'has_replacement', 'per_page'
            ]),
        ]);
    }

    /**
     * Step 1: Admin membuat penanganan ketika menemukan gangguan di sistem
     */
    public function store(Request $request)
    {
        $user = $request->user();
        $canCreate = $user && (
            $user->can('pgs_btn_create') ||
            $user->can('pgs_manage') ||
            $user->hasRole(['admin', 'kepala teknisi', 'cs', 'admin cs']) ||
            in_array(strtolower($user->role ?? ''), ['admin', 'kepala teknisi', 'cs', 'admin cs'])
        );
        if (!$canCreate) {
            abort(403, 'Anda tidak memiliki hak akses untuk membuat laporan PGS.');
        }

        $validated = $request->validate([
            'area_id' => 'nullable|exists:areas,id',
            'customer_id' => 'required|exists:customers,id',
            'category' => 'required|string|max:100',
            'priority' => 'required|in:low,medium,high,critical',
            'reported_issue' => 'required|string',
            'admin_notes' => 'nullable|string',
        ]);

        if (empty($validated['area_id'])) {
            $customer = Customer::find($validated['customer_id']);
            $validated['area_id'] = $customer?->area_id;
            if (empty($validated['area_id']) && $customer?->area) {
                $matchedArea = Area::where('name', $customer->area)->first();
                $validated['area_id'] = $matchedArea?->id;
            }
        }

        $validated['status'] = 'admin_handling';
        $validated['created_by'] = auth()->id();

        $ticket = PgsTicket::create($validated);

        AuditLog::createLog(
            'Buat Penanganan Sigap (PGS)',
            $ticket,
            null,
            'admin_handling',
            'Admin membuat tiket gangguan PGS untuk pelanggan ID: ' . $validated['customer_id']
        );

        return redirect()->back()->with('success', 'Tiket Penanganan Sigap (' . $ticket->ticket_number . ') berhasil dibuat.');
    }

    /**
     * Step 1B: Admin berhasil menyelesaikan gangguan secara langsung di sistem
     */
    public function resolveByAdmin(Request $request, PgsTicket $pgs)
    {
        $user = $request->user();
        $canResolve = $user && (
            $user->can('pgs_btn_resolve') ||
            $user->can('pgs_manage') ||
            $user->hasRole(['admin', 'kepala teknisi', 'cs', 'admin cs']) ||
            in_array(strtolower($user->role ?? ''), ['admin', 'kepala teknisi', 'cs', 'admin cs'])
        );
        if (!$canResolve) {
            abort(403, 'Anda tidak memiliki hak akses untuk menyelesaikan gangguan PGS di sistem.');
        }

        $validated = $request->validate([
            'admin_notes' => 'required|string',
            'update_wifi' => 'nullable|boolean',
            'new_wifi_ssid' => 'nullable|string|max:100',
            'new_wifi_password' => 'nullable|string|max:100',
        ]);

        $oldStatus = $pgs->status;
        $resolutionNotes = 'Diselesaikan langsung oleh Admin di sistem: ' . $validated['admin_notes'];

        // Handle update kredensial WiFi Pelanggan (SSID & Password) jika dicentang
        if ($request->boolean('update_wifi')) {
            $customer = $pgs->customer ?? Customer::find($pgs->customer_id);
            $targetOnt = $customer?->ont ?? Ont::where('customer_id', $pgs->customer_id)->first();
            $newWifiSsid = trim((string)($validated['new_wifi_ssid'] ?? ''));
            $newWifiPass = (string)($validated['new_wifi_password'] ?? '');

            $wifiOntUpdates = [];
            $wifiCustUpdates = [];
            if (!empty($newWifiSsid)) {
                $wifiOntUpdates['wifi_ssid'] = $newWifiSsid;
                $wifiCustUpdates['wifi_ssid'] = $newWifiSsid;
            }
            if (!empty($newWifiPass)) {
                $wifiOntUpdates['wifi_password'] = $newWifiPass;
                $wifiCustUpdates['wifi_password'] = $newWifiPass;
            }

            if (!empty($wifiOntUpdates) && $targetOnt) {
                $targetOnt->update($wifiOntUpdates);
            }
            if (!empty($wifiCustUpdates) && $customer) {
                $customer->update($wifiCustUpdates);
            }

            if (!empty($newWifiSsid) || !empty($newWifiPass)) {
                $resolutionNotes .= ' | WiFi Pelanggan diperbarui: SSID ' . ($newWifiSsid ?: ($targetOnt?->wifi_ssid ?: '-'));
                AuditLog::createLog(
                    'Update WiFi Pasca Resolve PGS Admin',
                    $targetOnt ?? $customer,
                    $targetOnt?->wifi_ssid ?: '-',
                    $newWifiSsid ?: ($targetOnt?->wifi_ssid ?: '-'),
                    'Nama WiFi/Sandi diperbarui oleh Admin di sistem'
                );

                // Sinkronkan ke laporan instalasi sebelumnya di jadwal teknisi
                if ($customer) {
                    $effSsid = $newWifiSsid ?: ($targetOnt?->wifi_ssid ?: $customer->wifi_ssid);
                    $effPass = $newWifiPass ?: ($targetOnt?->wifi_password ?: $customer->wifi_password);
                    if (!empty($effSsid)) {
                        $installSchedules = \App\Models\TechnicianSchedule::where('customer_id', $customer->id)
                            ->where('type', 'installation')
                            ->get();
                        foreach ($installSchedules as $sch) {
                            $lines = explode("\n", $sch->notes ?? '');
                            $lines = array_filter($lines, fn($l) => !str_starts_with(trim($l), 'WiFi:'));
                            $passText = !empty($effPass) ? ", Sandi '{$effPass}'" : '';
                            $lines[] = "WiFi: SSID '{$effSsid}'{$passText} (Diperbarui via PGS #{$pgs->ticket_number})";
                            $sch->update(['notes' => implode("\n", $lines)]);
                        }
                    }
                }
            }
        }

        $pgs->update([
            'status' => 'resolved_by_admin',
            'admin_notes' => $validated['admin_notes'],
            'resolution_notes' => $resolutionNotes,
            'resolved_by' => auth()->id(),
            'resolved_at' => now(),
        ]);

        AuditLog::createLog(
            'PGS Selesai oleh Admin',
            $pgs,
            $oldStatus,
            'resolved_by_admin',
            'Admin menyelesaikan gangguan jarak jauh: ' . $validated['admin_notes']
        );

        return redirect()->back()->with('success', 'Gangguan berhasil diselesaikan langsung oleh Admin di sistem.');
    }

    /**
     * Step 1C: Admin tidak bisa menangani -> Diserahkan ke Kepala Teknisi
     */
    public function escalateToLead(Request $request, PgsTicket $pgs)
    {
        $user = $request->user();
        $canEscalate = $user && (
            $user->can('pgs_btn_escalate') ||
            $user->can('pgs_manage') ||
            $user->hasRole(['admin', 'kepala teknisi', 'cs', 'admin cs']) ||
            in_array(strtolower($user->role ?? ''), ['admin', 'kepala teknisi', 'cs', 'admin cs'])
        );
        if (!$canEscalate) {
            abort(403, 'Anda tidak memiliki hak akses untuk menyerahkan tiket PGS ke Kepala Teknisi.');
        }

        $validated = $request->validate([
            'escalation_reason' => 'required|string',
            'lead_technician_id' => 'nullable|exists:users,id',
        ]);

        $oldStatus = $pgs->status;

        $pgs->update([
            'status' => 'escalated_to_lead',
            'escalated_at' => now(),
            'escalation_reason' => $validated['escalation_reason'],
            'lead_technician_id' => $validated['lead_technician_id'] ?? $pgs->lead_technician_id,
        ]);

        AuditLog::createLog(
            'PGS Diserahkan ke Kepala Teknisi',
            $pgs,
            $oldStatus,
            'escalated_to_lead',
            'Kendala tidak bisa ditangani di sistem, diserahkan ke Kepala Teknisi: ' . $validated['escalation_reason']
        );

        return redirect()->back()->with('success', 'Tiket PGS berhasil diserahkan ke Kepala Teknisi untuk dijadwalkan.');
    }

    /**
     * Step 2: Kepala Teknisi menjadwalkan penanganan ke teknisi & menyiapkan material
     */
    public function schedule(Request $request, PgsTicket $pgs)
    {
        $user = $request->user();
        $canSchedule = $user && (
            $user->can('pgs_btn_assign') ||
            $user->can('pgs_manage') ||
            $user->hasRole(['admin', 'kepala teknisi', 'dispatcher', 'maintenance']) ||
            in_array(strtolower($user->role ?? ''), ['admin', 'kepala teknisi', 'dispatcher', 'maintenance'])
        );
        if (!$canSchedule) {
            abort(403, 'Anda tidak memiliki hak akses untuk menjadwalkan teknisi PGS.');
        }

        // Normalisasi parameter teknisi
        if ($request->has('technician_ids') && !$request->has('technicians')) {
            $request->merge(['technicians' => $request->technician_ids]);
        }
        if ($request->has('technicians') && !$request->has('technician_ids')) {
            $request->merge(['technician_ids' => $request->technicians]);
        }

        // Normalisasi parameter materials
        if ($request->has('materials') && is_array($request->materials)) {
            $mats = $request->materials;
            foreach ($mats as $k => $m) {
                if (isset($m['quantity']) && !isset($m['quantity_prepared'])) {
                    $mats[$k]['quantity_prepared'] = $m['quantity'];
                } elseif (isset($m['quantity_prepared']) && !isset($m['quantity'])) {
                    $mats[$k]['quantity'] = $m['quantity_prepared'];
                }
            }
            $request->merge(['materials' => $mats]);
        }

        $validated = $request->validate([
            'scheduled_date' => 'required|date',
            'scheduled_time' => 'nullable|string|max:50',
            'technicians' => 'required_without:technician_ids|array|min:1',
            'technicians.*' => 'exists:users,id',
            'technician_ids' => 'sometimes|array',
            'technician_ids.*' => 'exists:users,id',
            'lead_notes' => 'nullable|string',
            'materials' => 'nullable|array',
            'materials.*.material_id' => 'required|exists:materials,id',
            'materials.*.material_transaction_item_id' => 'nullable',
            'materials.*.trx_number' => 'nullable|string|max:100',
            'materials.*.quantity_prepared' => 'nullable|numeric|min:0.01',
            'materials.*.quantity' => 'nullable|numeric|min:0.01',
            'materials.*.unit' => 'nullable|string',
            'materials.*.notes' => 'nullable|string',
        ]);

        $oldStatus = $pgs->status;

        $pgs->update([
            'status' => 'scheduled',
            'scheduled_date' => $validated['scheduled_date'],
            'scheduled_time' => $validated['scheduled_time'] ?? null,
            'lead_notes' => $validated['lead_notes'] ?? null,
            'lead_technician_id' => auth()->id(),
        ]);

        // Sync assigned technicians
        $techIds = $request->technicians ?? $request->technician_ids ?? [];
        $pgs->technicians()->sync($techIds);

        // Handle Material preparation & deduction (pulihkan dulu jadwal regular sebelumnya agar revisi / pengosongan jadwal selalu simetris)
        $areaId = $pgs->area_id ?? $pgs->customer?->area_id;
        $restoredScheduleMats = [];

        $prevScheduleOuts = MaterialTransaction::with('items.material')
            ->where('source_type', 'pgs')
            ->where('source_id', $pgs->id)
            ->where('type', 'out')
            ->where('transaction_number', 'like', 'OUT-PGS-%')
            ->where('transaction_number', 'not like', 'OUT-PGS-ONT-%')
            ->where('transaction_number', 'not like', 'OUT-PGS-REQ-%')
            ->where('transaction_number', 'not like', 'OUT-PGS-EXTRA-%')
            ->where('transaction_number', 'not like', 'OUT-PGS-OVERAGE-%')
            ->get();

        foreach ($prevScheduleOuts as $prevOut) {
            $restoreAreaId = $prevOut->area_id ?: $areaId;
            if ($prevOut->status === 'approved' && !$prevOut->is_migration) {
                foreach ($prevOut->items as $prevItem) {
                    if ($prevItem->material && (float) $prevItem->quantity > 0) {
                        $res = \App\Services\MaterialService::restoreOperationalStock(
                            $prevItem->material,
                            (float) $prevItem->quantity,
                            $restoreAreaId,
                            $prevItem->unit
                        );
                        $restoredScheduleMats[$prevItem->material->id] = ($restoredScheduleMats[$prevItem->material->id] ?? 0) + $res['base_qty'];
                    }
                }
            }
            $prevOut->skipStockRestoreOnDelete = true;
            $prevOut->items()->delete();
            $prevOut->delete();
        }

        // Fallback untuk baris pgs_materials lama tanpa transaksi OUT-PGS (kecuali tambahan request yang punya OUT-PGS-REQ sendiri)
        $previousMaterials = $pgs->materials()
            ->where(function ($q) {
                $q->whereNull('notes')
                  ->orWhere('notes', 'not like', '%Tambahan disetujui%');
            })
            ->get();

        foreach ($previousMaterials as $prevMat) {
            $prevQty = (float) $prevMat->quantity_prepared;
            if ($prevQty > 0 && $prevMat->material_id && empty($restoredScheduleMats[(int) $prevMat->material_id])) {
                $matModel = Material::find($prevMat->material_id);
                if ($matModel) {
                    $orderItem = $prevMat->material_transaction_item_id
                        ? MaterialTransactionItem::find($prevMat->material_transaction_item_id)
                        : null;
                    $targetAreaId = $areaId ?? $orderItem?->materialTransaction?->area_id ?? $orderItem?->transaction?->area_id;
                    \App\Services\MaterialService::restoreOperationalStock($matModel, $prevQty, $targetAreaId, $prevMat->unit);
                }
            }
        }

        // Hapus material prepared sebelumnya (kecuali tambahan request yang sudah disetujui)
        $pgs->materials()
            ->where(function ($q) {
                $q->whereNull('notes')
                  ->orWhere('notes', 'not like', '%Tambahan disetujui%');
            })
            ->delete();

        if (!empty($validated['materials'])) {
            $techNames = User::whereIn('id', $techIds)->pluck('name')->join(', ');

            $sourceOrders = array_filter(array_unique(array_column($validated['materials'], 'trx_number')));
            $orderRefStr = !empty($sourceOrders) ? ' (Ref Order/SJ: ' . implode(', ', $sourceOrders) . ')' : '';

            // Buat transaksi material keluar
            $trxNumber = \App\Services\MaterialService::generateTransactionNumber('OUT-PGS');
            $trans = MaterialTransaction::create([
                'transaction_number' => $trxNumber,
                'type' => 'out',
                'status' => 'approved',
                'request_type' => 'regular',
                'date' => now(),
                'technician_name' => $techNames ?: auth()->user()->name,
                'purpose' => 'Penyiapan Material PGS: ' . $pgs->ticket_number . ' (' . ($pgs->customer?->name ?? '') . ')' . $orderRefStr,
                'source_type' => 'pgs',
                'source_id' => $pgs->id,
                'source_reference' => $pgs->ticket_number,
                'user_id' => auth()->id(),
                'customer_id' => $pgs->customer_id,
                'area_id' => $areaId,
            ]);

            $totalScheduleCost = 0;
            foreach ($validated['materials'] as $matItem) {
                if (empty($matItem['material_id'])) continue;
                $material = Material::find($matItem['material_id']);
                if ($material) {
                    $qty = (float) ($matItem['quantity_prepared'] ?? $matItem['quantity'] ?? 0);
                    if ($qty <= 0) continue;

                    $trxItemId = $matItem['material_transaction_item_id'] ?? null;
                    $orderTrxItem = $trxItemId ? MaterialTransactionItem::with(['materialTransaction', 'transaction'])->find($trxItemId) : null;
                    $trxNumber = $matItem['trx_number'] ?? $orderTrxItem?->materialTransaction?->transaction_number ?? $orderTrxItem?->transaction?->transaction_number;
                    $targetAreaId = $areaId ?? $orderTrxItem?->materialTransaction?->area_id ?? $orderTrxItem?->transaction?->area_id;
                    $unit = $matItem['unit'] ?? $material->unit;

                    $stockRes = \App\Services\MaterialService::deductOperationalStock($material, $qty, $targetAreaId, $unit);

                    PgsMaterial::create([
                        'pgs_ticket_id' => $pgs->id,
                        'material_id' => $material->id,
                        'material_transaction_item_id' => $trxItemId,
                        'trx_number' => $trxNumber,
                        'quantity_prepared' => $qty,
                        'quantity_used' => $qty, // default awal sama, bisa disesuaikan teknisi saat lapor
                        'quantity_returned' => 0,
                        'unit' => $unit,
                        'notes' => $matItem['notes'] ?? null,
                    ]);

                    $ppu = \App\Services\MaterialService::calculateUnitPrice($material, $unit);
                    $itemTotal = $ppu * $qty;
                    $totalScheduleCost += $itemTotal;

                    MaterialTransactionItem::create([
                        'material_transaction_id' => $trans->id,
                        'material_id' => $material->id,
                        'quantity' => $qty,
                        'unit' => $unit,
                        'price_per_unit' => $ppu,
                        'total_price' => $itemTotal,
                        'stock_before' => $stockRes['stock_before'],
                        'stock_after' => $stockRes['stock_after'],
                    ]);
                }
            }
            $trans->update(['total_cost' => $totalScheduleCost]);
        }

        AuditLog::createLog(
            'Penjadwalan & Material PGS',
            $pgs,
            $oldStatus,
            'scheduled',
            'Kepala Teknisi menjadwalkan penanganan ke teknisi dan menyiapkan material.'
        );

        return redirect()->back()->with('success', 'Penanganan berhasil dijadwalkan ke Teknisi dan material telah disiapkan.');
    }

    /**
     * Step 3: Teknisi membuat laporan penanganan PGS
     */
    public function submitReport(Request $request, PgsTicket $pgs)
    {
        $user = $request->user();
        $canReport = $user && (
            $user->can('pgs_btn_report') ||
            $user->can('pgs_manage') ||
            $user->hasAnyRole(['admin', 'kepala teknisi', 'teknisi', 'teknisi tim serbu', 'tim serbu', 'maintenance']) ||
            in_array(strtolower($user->role ?? ''), ['admin', 'kepala teknisi', 'teknisi', 'teknisi tim serbu', 'tim serbu', 'maintenance']) ||
            str_contains(strtolower($user->role ?? ''), 'teknisi') ||
            str_contains(strtolower($user->role ?? ''), 'serbu') ||
            in_array(strtolower($user->role ?? ''), ['admin', 'kepala teknisi', 'teknisi'])
        );
        if (!$canReport) {
            abort(403, 'Anda tidak memiliki hak akses untuk melaporkan hasil penanganan PGS.');
        }

        // Jika laporan sudah selesai, hanya Admin / Kepala Teknisi (pgs_manage) yang boleh merevisi
        if ($pgs->status === 'completed') {
            $canRevise = $user && (
                $user->can('pgs_manage') ||
                $user->hasAnyRole(['admin', 'kepala teknisi', 'noc', 'admin cs']) ||
                in_array(strtolower($user->role ?? ''), ['admin', 'kepala teknisi', 'noc', 'admin cs'])
            );
            if (!$canRevise) {
                return redirect()->back()->with('error', 'Laporan penanganan PGS ini sudah selesai dikerjakan dan terkunci. Hubungi Kepala Teknisi atau Admin jika diperlukan revisi data.');
            }
        }

        // Jika scope 'own' (teknisi biasa), verifikasi bahwa user memang ditugaskan pada tiket PGS ini
        if ($user && \App\Services\DataScopeService::getScopeLevel($user, 'pgs') === 'own') {
            $isAssigned = $pgs->technicians()->where('users.id', $user->id)->exists()
                || $pgs->created_by === $user->id
                || $pgs->lead_technician_id === $user->id;
            if (!$isAssigned) {
                abort(403, 'Anda hanya dapat melaporkan penanganan PGS yang ditugaskan kepada Anda.');
            }
        }

        $validated = $request->validate([
            'action_taken' => 'required|string',
            'optical_power_before' => 'nullable|string|max:50',
            'optical_power_after' => 'nullable|string|max:50',
            'start_time' => 'nullable|string|max:50',
            'end_time' => 'nullable|string|max:50',
            'resolution_notes' => 'nullable|string',
            'photo_before' => 'nullable|image|max:10240',
            'photo_after' => 'nullable|image|max:10240',
            'update_wifi' => 'nullable|boolean',
            'new_wifi_ssid' => 'nullable|string|max:100',
            'new_wifi_password' => 'nullable|string|max:100',
            'ont_replacement_action' => 'nullable|in:installed,cancelled',
            'ont_replacement_notes' => 'nullable|string',
            'materials' => 'nullable|array',
            'materials.*.id' => 'nullable',
            'materials.*.pgs_material_id' => 'nullable',
            'materials.*.material_id' => 'nullable|exists:materials,id',
            'materials.*.quantity_used' => 'nullable|numeric|min:0',
            'materials.*.quantity_returned' => 'nullable|numeric|min:0',
            'incident_coordinates' => 'nullable|array',
            'incident_coordinates.*.label' => 'nullable|string|max:100',
            'incident_coordinates.*.latitude' => 'nullable|numeric',
            'incident_coordinates.*.longitude' => 'nullable|numeric',
            'incident_coordinates.*.address_reference' => 'nullable|string',
            'incident_coordinates.*.notes' => 'nullable|string',
            'material_replacements' => 'nullable|array',
            'material_replacements.*.installed_material_id' => 'nullable|integer',
            'material_replacements.*.item_name' => 'required|string|max:255',
            'material_replacements.*.replacement_type' => 'required|in:full,partial',
            'material_replacements.*.quantity' => 'required|numeric|min:0.01',
            'material_replacements.*.unit' => 'nullable|string|max:50',
            'material_replacements.*.condition' => 'required|in:rusak_scrap,normal_reusable,perlu_cek',
            'material_replacements.*.damage_reason' => 'nullable|string|max:255',
            'material_replacements.*.replacement_material_id' => 'nullable|integer',
            'material_replacements.*.replacement_quantity' => 'nullable|numeric|min:0',
            'additional_materials' => 'nullable|array',
            'additional_materials.*.material_id' => 'required|exists:materials,id',
            'additional_materials.*.quantity' => 'required|numeric|min:0.01',
            'additional_materials.*.unit' => 'nullable|string',
            'additional_materials.*.notes' => 'nullable|string',
        ]);

        $preserveRecordedMaterials = false;
        if ($pgs->ont_replacement_status === 'installed') {
            $installedOnt = $pgs->prepared_ont_id ? Ont::find($pgs->prepared_ont_id) : null;
            if (!$installedOnt || (int) $installedOnt->customer_id !== (int) $pgs->customer_id || $request->input('ont_replacement_action') === 'cancelled') {
                return redirect()->back()->with('error', 'Status pergantian ONT perlu diperiksa administrator sebelum laporan dilanjutkan.');
            }
            $preserveRecordedMaterials = $pgs->status !== 'completed' && MaterialTransaction::where('source_type', 'pgs')->where('source_id', $pgs->id)->where('type', 'in')->where('request_type', 'return_handover')->where('status', 'approved')->exists();
            if ($preserveRecordedMaterials) {
                if (!empty($request->input('additional_materials'))) {
                    return redirect()->back()->with('error', 'Retur material sudah disetujui. Hubungi administrator jika material tambahan perlu diubah.');
                }
                foreach ($request->input('materials', []) as $input) {
                    $id = $input['id'] ?? $input['pgs_material_id'] ?? null;
                    $record = $id ? PgsMaterial::where('pgs_ticket_id', $pgs->id)->find($id) : null;
                    if (!$record || abs((float) ($input['quantity_used'] ?? 0) - (float) $record->quantity_used) > 0.001 || (isset($input['quantity_returned']) && abs((float) $input['quantity_returned'] - (float) $record->quantity_returned) > 0.001)) {
                        return redirect()->back()->with('error', 'Retur material sudah disetujui. Hubungi administrator jika jumlah material perlu diubah.');
                    }
                }
            }
        }

        $photoBeforePath = $pgs->photo_before;
        if ($request->hasFile('photo_before')) {
            $photoBeforePath = $request->file('photo_before')->store('pgs_photos', 'public');
        }

        $photoAfterPath = $pgs->photo_after;
        if ($request->hasFile('photo_after')) {
            $photoAfterPath = $request->file('photo_after')->store('pgs_photos', 'public');
        }

        $areaId = $pgs->area_id ?? $pgs->customer?->area_id;

        // 1. Handle Rekonsiliasi Material Bekal Awal (Kembalikan sisa material yang tidak terpakai ke gudang)
        if (!$preserveRecordedMaterials && !empty($request->materials) && is_array($request->materials)) {
            \App\Services\MaterialHandoverService::replacePendingOrApprovedReturnHandover(
                'pgs',
                $pgs->id,
                $areaId,
                $pgs->ticket_number
            );

            // Pulihkan transaksi overage dan extra sebelumnya jika laporan diedit ulang
            $oldOuts = MaterialTransaction::with('items.material')
                ->where('source_type', 'pgs')
                ->where('source_id', $pgs->id)
                ->where('type', 'out')
                ->where(function ($q) {
                    $q->where('transaction_number', 'like', 'OUT-PGS-OVERAGE-%')
                      ->orWhere('transaction_number', 'like', 'OUT-PGS-EXTRA-%');
                })
                ->get();
            foreach ($oldOuts as $oo) {
                if ($oo->status === 'approved' && !$oo->is_migration) {
                    foreach ($oo->items as $ooItem) {
                        if ($ooItem->material && (float) $ooItem->quantity > 0) {
                            \App\Services\MaterialService::restoreOperationalStock(
                                $ooItem->material,
                                (float) $ooItem->quantity,
                                $oo->area_id ?: $areaId,
                                $ooItem->unit
                            );
                        }
                    }
                }
                $oo->skipStockRestoreOnDelete = true;
                $oo->items()->delete();
                $oo->delete();
            }

            // Bersihkan baris pgs_materials tambahan lama agar tidak terduplikasi
            PgsMaterial::where('pgs_ticket_id', $pgs->id)
                ->where('notes', 'like', 'Tambahan:%')
                ->delete();

            $itemsToReturn = [];
            $overageItems = [];

            foreach ($request->materials as $matInput) {
                $pgsMatId = $matInput['id'] ?? $matInput['pgs_material_id'] ?? null;
                if (!$pgsMatId) continue;

                $pgsMat = PgsMaterial::find($pgsMatId);
                if ($pgsMat) {
                    $qtyUsed = (float) ($matInput['quantity_used'] ?? 0);
                    $prepQty = (float) $pgsMat->quantity_prepared;
                    $qtyReturned = isset($matInput['quantity_returned'])
                        ? (float) $matInput['quantity_returned']
                        : max(0, $prepQty - $qtyUsed);

                    $pgsMat->update([
                        'quantity_used' => $qtyUsed,
                        'quantity_returned' => $qtyReturned,
                    ]);

                    // Jika ada sisa material yang dikembalikan, kumpulkan untuk serah terima ke gudang
                    if ($qtyReturned > 0) {
                        $itemsToReturn[] = [
                            'material_id' => $pgsMat->material_id,
                            'quantity' => $qtyReturned,
                            'unit' => $pgsMat->unit ?? 'pcs',
                            'condition' => 'Layak Pakai',
                        ];
                    }

                    // Jika pemakaian aktual melebihi bekal awal, potong selisihnya dari stok
                    if ($qtyUsed > $prepQty && $pgsMat->material_id) {
                        $overageItems[] = [
                            'material_id' => $pgsMat->material_id,
                            'quantity' => $qtyUsed - $prepQty,
                            'unit' => $pgsMat->unit ?? 'pcs',
                        ];
                    }
                }
            }

            if (!empty($overageItems)) {
                $ovTrxNum = \App\Services\MaterialService::generateTransactionNumber('OUT-PGS-OVERAGE');
                $ovTrans = MaterialTransaction::create([
                    'transaction_number' => $ovTrxNum,
                    'type' => 'out',
                    'status' => 'approved',
                    'request_type' => 'additional_material',
                    'date' => now(),
                    'technician_name' => auth()->user()->name,
                    'purpose' => 'Selisih Lebih Pemakaian Material PGS: ' . $pgs->ticket_number,
                    'source_type' => 'pgs',
                    'source_id' => $pgs->id,
                    'source_reference' => $pgs->ticket_number,
                    'user_id' => auth()->id(),
                    'customer_id' => $pgs->customer_id,
                    'area_id' => $areaId,
                ]);
                $ovCost = 0;
                foreach ($overageItems as $ov) {
                    $ovMat = Material::find($ov['material_id']);
                    if (!$ovMat) continue;
                    $ovStock = \App\Services\MaterialService::deductOperationalStock($ovMat, (float) $ov['quantity'], $areaId, $ov['unit']);
                    $ppu = \App\Services\MaterialService::calculateUnitPrice($ovMat, $ov['unit']);
                    $ovTotal = $ppu * (float) $ov['quantity'];
                    $ovCost += $ovTotal;
                    MaterialTransactionItem::create([
                        'material_transaction_id' => $ovTrans->id,
                        'material_id' => $ovMat->id,
                        'quantity' => $ov['quantity'],
                        'unit' => $ov['unit'],
                        'price_per_unit' => $ppu,
                        'total_price' => $ovTotal,
                        'stock_before' => $ovStock['stock_before'],
                        'stock_after' => $ovStock['stock_after'],
                    ]);

                    // Sinkronisasi otomatis ke CustomerInstalledMaterial
                    if ($pgs->customer_id) {
                        \App\Models\CustomerInstalledMaterial::create([
                            'customer_id' => $pgs->customer_id,
                            'material_id' => $ovMat->id,
                            'item_name' => $ovMat->name,
                            'quantity' => (float) $ov['quantity'],
                            'unit' => $ov['unit'],
                            'installed_at' => now(),
                            'installation_source' => 'pgs_overage',
                            'status' => 'installed',
                            'notes' => "Kelebihan pemakaian material lapangan pada tiket PGS #{$pgs->ticket_number}",
                        ]);
                    }
                }
                $ovTrans->update(['total_cost' => $ovCost]);
            }

            if (!empty($itemsToReturn)) {
                \App\Services\MaterialHandoverService::submitReturnHandover(
                    sourceType: 'pgs',
                    sourceId: $pgs->id,
                    sourceRef: $pgs->ticket_number,
                    items: $itemsToReturn,
                    technicianName: auth()->user()->name,
                    areaId: $areaId,
                    notes: 'Pengembalian Sisa Material PGS: ' . $pgs->ticket_number
                );
            }
        }

        $oldStatus = $pgs->status;

        // 3. Handle Eksekusi Pergantian ONT (Jadi vs Tidak Jadi/Retur Gudang)
        $ontAction = $request->input('ont_replacement_action');
        $preparedOnt = $pgs->prepared_ont_id ? Ont::find($pgs->prepared_ont_id) : null;
        $oldOnt = null;
        $ontSwapped = false;
        $ontReturned = false;

        if ($pgs->ont_replacement_status === 'installed' && $preparedOnt) {
            if ((int) $preparedOnt->customer_id !== (int) $pgs->customer_id || $ontAction === 'cancelled') {
                return redirect()->back()->with('error', 'Status pergantian ONT perlu diperiksa administrator sebelum laporan dilanjutkan.');
            }
            // A previous submission may already have installed the ONT before failing later.
            $oldOnt = $pgs->old_ont_id ? Ont::find($pgs->old_ont_id) : null;
            $ontSwapped = true;
        } elseif ($preparedOnt && ($pgs->ont_replacement_status === 'prepared' || $ontAction)) {
            if ($ontAction === 'installed') {
                $customer = $pgs->customer;
                $oldOnt = Ont::where('customer_id', $pgs->customer_id)
                    ->where('id', '!=', $preparedOnt->id)
                    ->first() ?: ($pgs->old_ont_id ? Ont::find($pgs->old_ont_id) : null);

                $odpId = $oldOnt?->odp_id;
                $portNum = $oldOnt?->port_number;
                $odpPortId = $oldOnt?->odp_port_id;

                $oldCondInput = $request->input('old_ont_condition') ?: 'rusak_scrap';
                $isOldLayak = in_array(strtolower($oldCondInput), ['normal_reusable', 'layak pakai', 'normal']);
                $initialOldStatus = $isOldLayak ? 'Belum Set/Baru Input' : 'rusak';

                // Snapshot kredensial aktivasi ONT lama SEBELUM dilepas agar 100% terbawa ke ONT pengganti tanpa duplikasi
                $copiedPppoeUser = $oldOnt?->pppoe_user;
                $copiedPppoePassword = $oldOnt?->pppoe_password;
                $copiedAccessMode = $oldOnt?->access_mode;
                $copiedVlanId = $oldOnt?->vlan_id;
                $copiedVlanMode = $oldOnt?->vlan_mode;
                $copiedIpLogin = $oldOnt?->ip_login;
                $copiedLoginUser = $oldOnt?->login_user;
                $copiedLoginPassword = $oldOnt?->login_password;
                $copiedFreeHotspot = $oldOnt?->free_hotspot;
                $copiedHotspotUser = $oldOnt?->hotspot_user;
                $copiedHotspotPassword = $oldOnt?->hotspot_password;
                $copiedHotspotVlanId = $oldOnt?->hotspot_vlan_id;

                // 1. Lepas SEMUA ONT lama pelanggan, bersihkan kredensial lama agar tidak duplikat, dan tandai ditarik
                Ont::where('customer_id', $pgs->customer_id)
                    ->where('id', '!=', $preparedOnt->id)
                    ->update([
                        'customer_id' => null,
                        'odp_id' => null,
                        'port_number' => null,
                        'odp_port_id' => null,
                        'pppoe_user' => null,
                        'pppoe_password' => null,
                        'hotspot_user' => null,
                        'hotspot_password' => null,
                        'free_hotspot' => false,
                        'area_id' => $customer?->area_id ?? $pgs->area_id ?? $preparedOnt->area_id,
                        'status' => $initialOldStatus,
                    ]);

                if ($oldOnt) {
                    $oldOntUpdates = [
                        'customer_id' => null,
                        'pppoe_user' => null,
                        'pppoe_password' => null,
                        'hotspot_user' => null,
                        'hotspot_password' => null,
                        'free_hotspot' => false,
                        'area_id' => $customer?->area_id ?? $pgs->area_id ?? $preparedOnt->area_id,
                        'status' => $initialOldStatus,
                    ];
                    if ($request->filled('old_ont_brand')) {
                        $oldOntUpdates['brand'] = trim($request->input('old_ont_brand'));
                    }
                    if ($request->filled('old_ont_model')) {
                        $oldOntUpdates['model'] = trim($request->input('old_ont_model'));
                    }
                    if ($request->filled('old_ont_serial_number')) {
                        $oldOntUpdates['serial_number'] = trim($request->input('old_ont_serial_number'));
                    }
                    if ($pgs->ont_replacement_status !== 'installed') {
                        $oldOntUpdates['description'] = trim(($oldOnt->description ? $oldOnt->description . ' | ' : '') . 'Diganti dengan SN ' . $preparedOnt->serial_number . ' pada tiket PGS ' . $pgs->ticket_number . ' (' . now()->format('Y-m-d H:i') . ')');
                    }
                    if (!empty($oldOntUpdates)) {
                        $oldOnt->update($oldOntUpdates);
                    }
                }

                // 2. Parse redaman baru & petugas teknisi
                $cleanRx = !empty($request->optical_power_after) ? preg_replace('/[^0-9.\-]/', '', (string)$request->optical_power_after) : null;
                $rxVal = is_numeric($cleanRx) ? (float)$cleanRx : $preparedOnt->rx_power;

                $officers = is_array($preparedOnt->input_officers) ? $preparedOnt->input_officers : [];
                $techName = auth()->user()?->name;
                if ($techName && !in_array($techName, $officers)) {
                    $officers[] = $techName;
                }

                // 3. Pasangkan ONT baru ke pelanggan & sinkronkan data konfigurasi aktivasi
                $preparedOnt->update([
                    'customer_id' => $pgs->customer_id,
                    'area_id' => $customer?->area_id ?? $preparedOnt->area_id,
                    'odp_id' => $odpId ?? $preparedOnt->odp_id,
                    'port_number' => $portNum ?? $preparedOnt->port_number,
                    'odp_port_id' => $odpPortId ?? $preparedOnt->odp_port_id,
                    'status' => 'active',
                    'pppoe_user' => $copiedPppoeUser ?: $preparedOnt->pppoe_user,
                    'pppoe_password' => $copiedPppoePassword ?: $preparedOnt->pppoe_password,
                    'access_mode' => $copiedAccessMode ?: ($preparedOnt->access_mode ?? 'PPPOE'),
                    'vlan_id' => $copiedVlanId ?: $preparedOnt->vlan_id,
                    'vlan_mode' => $copiedVlanMode ?: $preparedOnt->vlan_mode,
                    'ip_login' => $preparedOnt->ip_login ?: ($copiedIpLogin ?? '192.168.1.1'),
                    'login_user' => $preparedOnt->login_user ?: ($copiedLoginUser ?? 'admin'),
                    'login_password' => $preparedOnt->login_password ?: ($copiedLoginPassword ?? 'admin'),
                    'free_hotspot' => $copiedFreeHotspot ?? ($preparedOnt->free_hotspot ?? false),
                    'hotspot_user' => $copiedHotspotUser ?: $preparedOnt->hotspot_user,
                    'hotspot_password' => $copiedHotspotPassword ?: $preparedOnt->hotspot_password,
                    'hotspot_vlan_id' => $copiedHotspotVlanId ?: $preparedOnt->hotspot_vlan_id,
                    'rx_power' => $rxVal,
                    'initial_rx_power' => $preparedOnt->initial_rx_power ?: $rxVal,
                    'last_rx_updated_at' => now(),
                    'last_rx_ticket_ref' => $pgs->ticket_number,
                    'last_rx_notes' => 'Diukur saat pergantian ONT tiket PGS ' . $pgs->ticket_number,
                    'input_officers' => $officers,
                    'description' => trim(($preparedOnt->description ? $preparedOnt->description . ' | ' : '') . 'Menggantikan SN ' . ($oldOnt?->serial_number ?? '-') . ' pada tiket PGS ' . $pgs->ticket_number),
                ]);

                // 4. Update riwayat material terpasang pelanggan (CustomerInstalledMaterial) & Log Aktivasi
                if ($customer) {
                    \App\Models\CustomerInstalledMaterial::where('customer_id', $customer->id)
                        ->where(function($q) use ($oldOnt) {
                            $q->where('item_name', 'like', '%ont%')
                              ->orWhere('item_name', 'like', '%modem%');
                            if ($oldOnt && $oldOnt->serial_number) {
                                $q->orWhere('serial_number', $oldOnt->serial_number);
                            }
                        })
                        ->where('status', 'installed')
                        ->update([
                            'status' => 'fully_replaced',
                            'notes' => 'Diganti seluruhnya dengan SN ' . $preparedOnt->serial_number . ' pada tiket PGS #' . $pgs->ticket_number,
                        ]);

                    $ontMat = \App\Services\MaterialService::resolveOntMaterial($preparedOnt);
                    \App\Models\CustomerInstalledMaterial::create([
                        'customer_id' => $customer->id,
                        'material_id' => $ontMat?->id,
                        'item_name' => $preparedOnt->brand ?: ($ontMat?->name ?? 'ONT Baru'),
                        'quantity' => 1,
                        'unit' => 'unit',
                        'serial_number' => $preparedOnt->serial_number,
                        'installed_at' => now(),
                        'installation_source' => 'pgs_replacement',
                        'status' => 'installed',
                        'notes' => 'Unit ONT baru hasil pergantian tiket PGS #' . $pgs->ticket_number,
                    ]);

                    $customer->touch();
                    \App\Models\AuditLog::createLog(
                        'Pergantian ONT PGS',
                        $customer,
                        $customer->status,
                        $customer->status,
                        "Pergantian unit ONT berhasil dipasang melalui tiket PGS {$pgs->ticket_number}. ONT baru: {$preparedOnt->brand} {$preparedOnt->model} (SN: {$preparedOnt->serial_number}) menggantikan ONT lama (SN: " . ($oldOnt?->serial_number ?? '-') . ")."
                    );
                }

                // 5. Sinkronkan akun pelanggan ke RADIUS Mikrotik jika aktif
                try {
                    if ($customer) {
                        app(\App\Services\RadiusService::class)->syncCustomer($customer);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('[RADIUS] ONT replacement PGS sync error: ' . $e->getMessage());
                }

                // Pastikan stok ONT pengganti sudah terpotong (fallback jika ONT disiapkan sebelum update sistem 2-tahap)
                $hasOntOutTx = MaterialTransaction::where('source_type', 'pgs')
                    ->where('source_id', $pgs->id)
                    ->where('type', 'out')
                    ->where(function ($q) {
                        $q->where('request_type', 'ont_replacement')
                          ->orWhere('transaction_number', 'like', 'OUT-PGS-ONT-%');
                    })
                    ->exists();
                if (!$hasOntOutTx) {
                    $ontMat = \App\Services\MaterialService::resolveOntMaterial($preparedOnt);
                    if ($ontMat) {
                        $ontAreaId = $preparedOnt->area_id ?: $areaId;
                        $ontStockRes = \App\Services\MaterialService::deductOperationalStock($ontMat, 1, $ontAreaId, 'pcs');
                        $ontPpu = (float) ($ontMat->selling_price ?: ($ontMat->price_per_unit ?? 0));
                        $ontOutTx = MaterialTransaction::create([
                            'transaction_number' => 'OUT-PGS-ONT-' . date('YmdHis') . '-' . $pgs->id,
                            'type' => 'out',
                            'status' => 'approved',
                            'request_type' => 'ont_replacement',
                            'date' => now(),
                            'technician_name' => auth()->user()->name,
                            'purpose' => 'Pergantian ONT PGS: ' . $pgs->ticket_number . ' (SN: ' . $preparedOnt->serial_number . ')',
                            'source_type' => 'pgs',
                            'source_id' => $pgs->id,
                            'source_reference' => $pgs->ticket_number,
                            'replacement_ont_id' => $preparedOnt->id,
                            'old_ont_id' => $oldOnt?->id,
                            'user_id' => auth()->id(),
                            'customer_id' => $pgs->customer_id,
                            'area_id' => $ontAreaId,
                            'total_cost' => $ontPpu,
                        ]);
                        MaterialTransactionItem::create([
                            'material_transaction_id' => $ontOutTx->id,
                            'material_id' => $ontMat->id,
                            'quantity' => 1,
                            'unit' => 'pcs',
                            'price_per_unit' => $ontPpu,
                            'total_price' => $ontPpu,
                            'stock_before' => $ontStockRes['stock_before'],
                            'stock_after' => $ontStockRes['stock_after'],
                            'condition' => 'Terpasang/Digunakan',
                        ]);
                    }
                }

                $pgs->update([
                    'ont_replacement_status' => 'installed',
                    'ont_replacement_action' => 'installed',
                    'old_ont_id' => $oldOnt?->id,
                    'ont_replacement_notes' => $request->ont_replacement_notes ?? ('ONT berhasil diganti dengan unit baru SN: ' . $preparedOnt->serial_number),
                ]);
                $ontSwapped = true;
            } elseif ($ontAction === 'cancelled') {
                // Pergantian TIDAK JADI -> Kembalikan stok & unit ONT baru ke Inventory Gudang
                $this->restorePreparedOntStock($pgs);
                $preparedOnt->update([
                    'customer_id' => null,
                    'status' => 'Sudah Set',
                ]);

                $pgs->update([
                    'prepared_ont_id' => null,
                    'ont_replacement_status' => 'cancelled',
                    'ont_replacement_action' => 'cancelled',
                    'ont_replacement_notes' => $request->ont_replacement_notes ?? 'Pergantian ONT tidak jadi saat penyelesaian, unit baru dikembalikan ke Inventory Gudang.',
                ]);
                $ontReturned = true;
            }
        }

        // 4. Handle Pergantian Material Terpasang di Pelanggan (Seluruhnya vs Sebagian)
        $replacementCount = 0;
        $handledOntDismantle = false;
        if (!empty($request->material_replacements) && is_array($request->material_replacements) && $pgs->customer) {
            $replacedOntId = ($oldOnt ?? null)?->id ?: $pgs->old_ont_id;
            foreach ($request->material_replacements as $rep) {
                if (!empty($rep['item_name']) && (float) ($rep['quantity'] ?? 0) > 0) {
                    if ($replacedOntId && empty($rep['ont_id']) && (stripos($rep['item_name'], 'ont') !== false || stripos($rep['item_name'], 'modem') !== false)) {
                        $rep['ont_id'] = $replacedOntId;
                        if (empty($rep['brand']) && $request->filled('old_ont_brand')) {
                            $rep['brand'] = $request->input('old_ont_brand');
                        }
                        if (empty($rep['model']) && $request->filled('old_ont_model')) {
                            $rep['model'] = $request->input('old_ont_model');
                        }
                        $handledOntDismantle = true;
                    }
                    \App\Services\CustomerMaterialService::processMaterialReplacement(
                        ticketType: 'pgs',
                        ticketId: $pgs->id,
                        ticketNumber: $pgs->ticket_number,
                        customer: $pgs->customer,
                        technician: auth()->user(),
                        replacementData: $rep
                    );
                    $replacementCount++;
                }
            }
        }

        // Jika ONT diganti tapi belum dicatat di tabel material_replacements form, buat otomatis serah terima bongkaran ONT
        if ($ontSwapped && $oldOnt && !$handledOntDismantle && $pgs->customer) {
            $existingDismantle = \App\Models\CustomerMaterialDismantle::where('ticket_type', 'pgs')
                ->where('ticket_id', $pgs->id)
                ->where(function ($q) {
                    $q->where('item_name', 'like', '%ont%')->orWhere('item_name', 'like', '%modem%');
                })
                ->exists();

            if (!$existingDismantle) {
                $oldBrand = trim($request->input('old_ont_brand') ?: ($oldOnt->brand ?: 'ONT'));
                $oldModel = trim($request->input('old_ont_model') ?: ($oldOnt->model ?: 'Modem'));
                $oldSn = trim($request->input('old_ont_serial_number') ?: ($oldOnt->serial_number ?: ''));
                $oldCond = $request->input('old_ont_condition') ?: 'rusak_scrap';
                $resolvedMat = \App\Services\MaterialService::resolveOntMaterial($oldOnt);

                \App\Services\CustomerMaterialService::processMaterialReplacement(
                    ticketType: 'pgs',
                    ticketId: $pgs->id,
                    ticketNumber: $pgs->ticket_number,
                    customer: $pgs->customer,
                    technician: auth()->user(),
                    replacementData: [
                        'item_name' => "ONT {$oldBrand} {$oldModel}" . ($oldSn ? " (SN: {$oldSn})" : ''),
                        'material_id' => $resolvedMat?->id,
                        'ont_id' => $oldOnt->id,
                        'brand' => $oldBrand,
                        'model' => $oldModel,
                        'quantity' => 1,
                        'unit' => 'unit',
                        'condition' => $oldCond,
                        'replacement_type' => 'full',
                        'replacement_quantity' => 0,
                        'skip_installed_creation' => true,
                        'skip_installed_material_lookup' => true,
                        'damage_reason' => $request->input('ont_replacement_notes') ?: 'Diganti unit baru pada tiket PGS #' . $pgs->ticket_number,
                    ]
                );
            }
        }

        // 5. Handle Update Nama & Password WiFi Pelanggan (SSID / WPA2) jika dicentang
        if ($request->boolean('update_wifi')) {
            $customer = $pgs->customer ?? Customer::find($pgs->customer_id);
            $targetOnt = $ontSwapped ? $preparedOnt : ($customer?->ont ?? Ont::where('customer_id', $pgs->customer_id)->first());
            $newWifiSsid = trim((string)($request->new_wifi_ssid ?? ''));
            $newWifiPass = (string)($request->new_wifi_password ?? '');

            $wifiOntUpdates = [];
            $wifiCustUpdates = [];
            if (!empty($newWifiSsid)) {
                $wifiOntUpdates['wifi_ssid'] = $newWifiSsid;
                $wifiCustUpdates['wifi_ssid'] = $newWifiSsid;
            }
            if (!empty($newWifiPass)) {
                $wifiOntUpdates['wifi_password'] = $newWifiPass;
                $wifiCustUpdates['wifi_password'] = $newWifiPass;
            }

            if (!empty($wifiOntUpdates) && $targetOnt) {
                $targetOnt->update($wifiOntUpdates);
            }
            if (!empty($wifiCustUpdates) && $customer) {
                $customer->update($wifiCustUpdates);
            }

            if (!empty($newWifiSsid) || !empty($newWifiPass)) {
                AuditLog::createLog(
                    'Update WiFi Pasca Laporan PGS',
                    $targetOnt ?? $customer,
                    $targetOnt?->wifi_ssid ?: '-',
                    $newWifiSsid ?: ($targetOnt?->wifi_ssid ?: '-'),
                    'WiFi pelanggan diperbarui melalui laporan tiket PGS #' . $pgs->ticket_number . ' oleh ' . (auth()->user()?->name ?? 'Teknisi')
                );

                // Sinkronkan ke laporan instalasi sebelumnya di jadwal teknisi
                if ($customer) {
                    $effSsid = $newWifiSsid ?: ($targetOnt?->wifi_ssid ?: $customer->wifi_ssid);
                    $effPass = $newWifiPass ?: ($targetOnt?->wifi_password ?: $customer->wifi_password);
                    if (!empty($effSsid)) {
                        $installSchedules = \App\Models\TechnicianSchedule::where('customer_id', $customer->id)
                            ->where('type', 'installation')
                            ->get();
                        foreach ($installSchedules as $sch) {
                            $lines = explode("\n", $sch->notes ?? '');
                            $lines = array_filter($lines, fn($l) => !str_starts_with(trim($l), 'WiFi:'));
                            $passText = !empty($effPass) ? ", Sandi '{$effPass}'" : '';
                            $lines[] = "WiFi: SSID '{$effSsid}'{$passText} (Diperbarui via PGS #{$pgs->ticket_number})";
                            $sch->update(['notes' => implode("\n", $lines)]);
                        }
                    }
                }
            }
        }

        $pgs->update([
            'status' => 'completed',
            'action_taken' => $validated['action_taken'],
            'optical_power_before' => $validated['optical_power_before'] ?? null,
            'optical_power_after' => $validated['optical_power_after'] ?? null,
            'start_time' => $validated['start_time'] ?? null,
            'end_time' => $validated['end_time'] ?? null,
            'photo_before' => $photoBeforePath,
            'photo_after' => $photoAfterPath,
            'resolution_notes' => $validated['resolution_notes'] ?? null,
            'incident_coordinates' => $validated['incident_coordinates'] ?? $pgs->incident_coordinates,
            'resolved_by' => auth()->id(),
            'resolved_at' => now(),
        ]);

        AuditLog::createLog(
            'Laporan Penanganan PGS Selesai',
            $pgs,
            $oldStatus,
            'completed',
            'Teknisi melaporkan penanganan PGS selesai: ' . $validated['action_taken']
        );

        $updatedRxPower = null;
        if (!empty($validated['optical_power_after'])) {
            $parsedRx = \App\Services\DataMigrationService::parseRxPower($validated['optical_power_after']);
            if ($parsedRx !== null) {
                $targetOnt = $ontSwapped ? $preparedOnt : ($pgs->customer?->ont ?? Ont::where('customer_id', $pgs->customer_id)->first());
                if ($targetOnt) {
                    $ontUpdate = [
                        'rx_power' => $parsedRx,
                    ];

                    if (Schema::hasColumn('onts', 'last_rx_updated_at')) {
                        $ontUpdate['last_rx_updated_at'] = now();
                    }
                    if (Schema::hasColumn('onts', 'last_rx_ticket_ref')) {
                        $ontUpdate['last_rx_ticket_ref'] = $pgs->ticket_number;
                    }
                    if (Schema::hasColumn('onts', 'last_rx_notes')) {
                        $ontUpdate['last_rx_notes'] = 'Diperbarui pasca penanganan tiket ' . $pgs->ticket_number . ' (' . ($validated['action_taken'] ?? 'Selesai') . ')';
                    }

                    // Pertahankan data acuan awal saat instalasi jika belum pernah terisi
                    if (Schema::hasColumn('onts', 'initial_rx_power') && empty($targetOnt->initial_rx_power) && !empty($targetOnt->rx_power)) {
                        $ontUpdate['initial_rx_power'] = $targetOnt->rx_power;
                    }

                    // Sinkronkan juga foto redaman jika ada foto sesudah yang diunggah
                    if (!empty($photoAfterPath)) {
                        $ontUpdate['photo_redaman'] = $photoAfterPath;
                    }

                    $targetOnt->update($ontUpdate);
                    $updatedRxPower = number_format($parsedRx, 2, '.', '') . ' dBm';

                    AuditLog::createLog(
                        'Update Redaman Pasca Perbaikan PGS',
                        $targetOnt,
                        $validated['optical_power_before'] ?? ($targetOnt->initial_rx_power ? $targetOnt->initial_rx_power . ' dBm' : null),
                        $updatedRxPower,
                        'Redaman optik pelanggan diupdate menjadi ' . $updatedRxPower . ' pasca penanganan tiket PGS ' . $pgs->ticket_number
                    );
                }
            }
        }

        $retCount = PgsMaterial::where('pgs_ticket_id', $pgs->id)->where('quantity_returned', '>', 0)->count();
        $msg = 'Laporan penanganan berhasil disimpan. Status tiket PGS telah selesai.';
        if ($ontSwapped) {
            $msg .= ' Unit ONT baru berhasil dipasangkan ke pelanggan.';
        } elseif ($ontReturned) {
            $msg .= ' Unit ONT baru telah dikembalikan ke Inventory Gudang.';
        }
        if ($retCount > 0) {
            $msg .= ' Sebanyak ' . $retCount . ' jenis kelebihan material otomatis dikembalikan ke stok gudang (Transaksi IN-PGS-RET).';
        }
        if ($replacementCount > 0) {
            $msg .= ' Sebanyak ' . $replacementCount . ' jenis material bekas bongkaran telah dicatat dan masuk antrean serah terima ke Gudang / Ka. Teknisi.';
        }
        if ($updatedRxPower) {
            $msg .= ' Nilai redaman baru (' . $updatedRxPower . ') otomatis tersinkronisasi ke data perangkat & instalasi pelanggan.';
        }

        return redirect()->back()->with('success', $msg);
    }

    private function authorizePgsTicketAction(Request $request, PgsTicket $pgs, array $permissions, bool $skipTicketScope = false): void
    {
        $user = $request->user();
        if (!$user) {
            abort(403, 'Silakan login terlebih dahulu.');
        }

        $roleStr = strtolower(trim((string) ($user->role ?? '')));
        $isAdmin = in_array($roleStr, ['admin', 'super admin', 'superadmin', 'super-admin'], true)
            || $user->hasAnyRole(['admin', 'super admin', 'superadmin', 'super-admin']);

        if (!$isAdmin) {
            $hasPerm = false;
            foreach ($permissions as $perm) {
                if ($user->can($perm)) {
                    $hasPerm = true;
                    break;
                }
            }
            if (!$hasPerm) {
                abort(403, 'Anda tidak memiliki hak akses untuk tindakan tiket PGS ini.');
            }
            if (!$skipTicketScope) {
                $allowed = DataScopeService::applyPgsScope(PgsTicket::query(), $user)->whereKey($pgs->id)->exists();
                if (!$allowed) {
                    abort(403, 'Tiket PGS ini berada di luar cakupan tugas/wilayah Anda.');
                }
            }
        }
    }

    /**
     * Teknisi Lapangan mengajukan permintaan tambahan material ke Kepala Teknisi
     */
    public function requestMaterial(Request $request, PgsTicket $pgs)
    {
        $this->authorizePgsTicketAction($request, $pgs, ['pgs_btn_report', 'pgs_manage', 'menu_pgs_jadwal', 'menu_pgs']);
        // Mendukung multiple items dalam satu pengajuan pengadaan teknisi
        if ($request->has('items') && is_array($request->items)) {
            $validated = $request->validate([
                'items' => 'required|array|min:1',
                'items.*.item_name' => 'required|string|max:255',
                'items.*.material_id' => 'nullable|exists:materials,id',
                'items.*.quantity' => 'required|numeric|min:0.01',
                'items.*.unit' => 'required|string|max:50',
                'notes' => 'required|string|max:500', // Alasan kebutuhan darurat di lapangan
            ]);

            $createdNames = [];
            foreach ($validated['items'] as $item) {
                $itemName = trim($item['item_name'] ?? '');
                $materialId = $item['material_id'] ?? null;
                if ($materialId && !$itemName) {
                    $mat = Material::find($materialId);
                    $itemName = $mat?->name;
                }
                if (!$itemName) continue;

                PgsMaterialRequest::create([
                    'pgs_ticket_id' => $pgs->id,
                    'item_name' => $itemName,
                    'material_id' => $materialId,
                    'requested_by' => auth()->id(),
                    'quantity' => $item['quantity'],
                    'unit' => $item['unit'],
                    'notes' => $validated['notes'],
                    'status' => 'pending',
                ]);

                $createdNames[] = $item['quantity'] . ' ' . $item['unit'] . ' (' . $itemName . ')';
            }

            if (count($createdNames) > 0) {
                AuditLog::createLog(
                    'Permintaan Tambahan Material PGS',
                    $pgs,
                    'pending',
                    'pending',
                    'Teknisi ' . auth()->user()->name . ' mengajukan ' . count($createdNames) . ' item material: ' . implode(', ', $createdNames) . '. Alasan: ' . $validated['notes']
                );
            }

            return redirect()->back()->with('success', count($createdNames) . ' item permintaan material berhasil diajukan ke Kepala Teknisi.');
        }

        $validated = $request->validate([
            'item_name' => 'required_without:material_id|nullable|string|max:255',
            'material_id' => 'nullable|exists:materials,id',
            'quantity' => 'required|numeric|min:0.01',
            'unit' => 'required|string|max:50',
            'notes' => 'required|string|max:500', // Alasan kebutuhan darurat di lapangan
        ]);

        $materialId = $validated['material_id'] ?? null;
        $itemName = $validated['item_name'] ?? null;
        
        if ($materialId && !$itemName) {
            $mat = Material::find($materialId);
            $itemName = $mat?->name;
        }

        PgsMaterialRequest::create([
            'pgs_ticket_id' => $pgs->id,
            'item_name' => trim($itemName ?: 'Material Tambahan'),
            'material_id' => $materialId,
            'requested_by' => auth()->id(),
            'quantity' => $validated['quantity'],
            'unit' => $validated['unit'],
            'notes' => $validated['notes'],
            'status' => 'pending',
        ]);

        AuditLog::createLog(
            'Permintaan Tambahan Material PGS',
            $pgs,
            'pending',
            'pending',
            'Teknisi ' . auth()->user()->name . ' mengajukan permintaan tambahan: ' . $validated['quantity'] . ' ' . $validated['unit'] . ' (' . ($itemName ?: 'Material') . '). Alasan: ' . $validated['notes']
        );

        return redirect()->back()->with('success', 'Permintaan material berhasil diajukan ke Kepala Teknisi.');
    }

    /**
     * Kepala Teknisi menyetujui permintaan tambahan material dari teknisi lapangan
     */
    public function approveMaterialRequest(Request $request, PgsTicket $pgs, PgsMaterialRequest $materialRequest)
    {
        $this->authorizePgsTicketAction($request, $pgs, ['pgs_btn_assign', 'pgs_manage'], true);

        if ((int) $materialRequest->pgs_ticket_id !== (int) $pgs->id) {
            abort(403, 'Permintaan material tidak cocok dengan tiket PGS ini.');
        }

        $validated = $request->validate([
            'material_id' => 'required|exists:materials,id',
            'quantity' => 'nullable|numeric|min:0.01',
            'notes' => 'nullable|string',
        ]);

        return DB::transaction(function () use ($pgs, $materialRequest, $validated) {
            $lockedReq = PgsMaterialRequest::where('id', $materialRequest->id)->lockForUpdate()->first();
            if (!$lockedReq || $lockedReq->status !== 'pending') {
                return redirect()->back()->with('error', 'Permintaan material ini sudah diproses sebelumnya.');
            }
            $materialRequest = $lockedReq;

            $material = Material::findOrFail($validated['material_id']);
            $qty = !empty($validated['quantity']) ? (float) $validated['quantity'] : (float) $materialRequest->quantity;
            $areaId = $pgs->area_id ?? $pgs->customer?->area_id;
            $unit = $materialRequest->unit ?: ($material->unit ?? 'pcs');

            $stockRes = \App\Services\MaterialService::deductOperationalStock($material, $qty, $areaId, $unit);

            $ppu = \App\Services\MaterialService::calculateUnitPrice($material, $unit);
            $itemTotal = $ppu * $qty;

            // Catat transaksi pengeluaran barang
            $trxNumber = \App\Services\MaterialService::generateTransactionNumber('OUT-PGS-REQ');
            $outTrans = MaterialTransaction::create([
                'transaction_number' => $trxNumber,
                'type' => 'out',
                'status' => 'approved',
                'request_type' => 'additional_material',
                'date' => now(),
                'technician_name' => $materialRequest->requester?->name ?: auth()->user()->name,
                'purpose' => 'Persetujuan Material Tambahan PGS: ' . $pgs->ticket_number . ' (' . ($pgs->customer?->name ?? '') . ')',
                'source_type' => 'pgs',
                'source_id' => $pgs->id,
                'source_reference' => $pgs->ticket_number,
                'user_id' => auth()->id(),
                'customer_id' => $pgs->customer_id,
                'area_id' => $areaId,
                'total_cost' => $itemTotal,
                'notes' => 'Disetujui Ka. Teknisi: ' . $material->name . ' (' . $qty . ' ' . $unit . '). Kebutuhan teknisi: ' . ($materialRequest->item_name ?? '-') . ' - ' . ($materialRequest->notes ?? '-'),
            ]);

            MaterialTransactionItem::create([
                'material_transaction_id' => $outTrans->id,
                'material_id' => $material->id,
                'quantity' => $qty,
                'unit' => $unit,
                'price_per_unit' => $ppu,
                'total_price' => $itemTotal,
                'stock_before' => $stockRes['stock_before'],
                'stock_after' => $stockRes['stock_after'],
            ]);

            // Tambahkan ke pgs_materials (gabungkan hanya jika sudah ada baris tambahan disetujui untuk material yang sama)
            $existingPgsMat = PgsMaterial::where('pgs_ticket_id', $pgs->id)
                ->where('material_id', $material->id)
                ->where('notes', 'like', '%Tambahan disetujui%')
                ->first();

            if ($existingPgsMat) {
                $newPrep = (float) $existingPgsMat->quantity_prepared + $qty;
                $existingPgsMat->update([
                    'quantity_prepared' => $newPrep,
                    'quantity_used' => (float) $existingPgsMat->quantity_used + $qty,
                    'notes' => trim(($existingPgsMat->notes ?? '') . ' | Tambahan disetujui: +' . $qty . ' ' . $unit),
                ]);
            } else {
                PgsMaterial::create([
                    'pgs_ticket_id' => $pgs->id,
                    'material_id' => $material->id,
                    'quantity_prepared' => $qty,
                    'quantity_used' => $qty,
                    'quantity_returned' => 0,
                    'unit' => $unit,
                    'notes' => 'Tambahan disetujui Ka. Teknisi (Kebutuhan: ' . ($materialRequest->item_name ?: $material->name) . '): ' . ($materialRequest->notes ?? '-'),
                ]);
            }

            $materialRequest->update([
                'material_id' => $material->id,
                'quantity' => $qty,
                'unit' => $unit,
                'status' => 'approved',
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
            ]);

            AuditLog::createLog(
                'Setujui Permintaan Material PGS',
                $pgs,
                'pending',
                'approved',
                'Kepala Teknisi menyetujui tambahan ' . $qty . ' ' . $unit . ' ' . $material->name . ' untuk teknisi ' . ($materialRequest->requester?->name ?? '-')
            );

            return redirect()->back()->with('success', 'Permintaan tambahan material disetujui dan ditambahkan ke penugasan teknisi.');
        });
    }

    /**
     * Kepala Teknisi menolak permintaan tambahan material dari teknisi lapangan
     */
    public function rejectMaterialRequest(Request $request, PgsTicket $pgs, PgsMaterialRequest $materialRequest)
    {
        $this->authorizePgsTicketAction($request, $pgs, ['pgs_btn_assign', 'pgs_manage'], true);

        if ((int) $materialRequest->pgs_ticket_id !== (int) $pgs->id) {
            abort(403, 'Permintaan material tidak cocok dengan tiket PGS ini.');
        }

        $validated = $request->validate([
            'rejection_reason' => 'required|string',
        ]);

        $updated = DB::transaction(function () use ($materialRequest, $validated) {
            $locked = PgsMaterialRequest::where('id', $materialRequest->id)->lockForUpdate()->first();
            if (!$locked || $locked->status !== 'pending') {
                return false;
            }
            $locked->update([
                'status' => 'rejected',
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
                'rejection_reason' => $validated['rejection_reason'],
            ]);
            return true;
        });

        if (!$updated) {
            return redirect()->back()->with('error', 'Permintaan material ini sudah diproses sebelumnya.');
        }

        AuditLog::createLog(
            'Tolak Permintaan Material PGS',
            $pgs,
            'pending',
            'rejected',
            'Kepala Teknisi menolak permintaan material: ' . $validated['rejection_reason']
        );

        return redirect()->back()->with('success', 'Permintaan tambahan material telah ditolak.');
    }

    /**
     * Cetak Berita Acara / Surat Perintah Kerja Penanganan Sigap
     */
    public function print(PgsTicket $pgs)
    {
        $this->authorizePgsTicketAction(request(), $pgs, ['menu_pgs', 'menu_pgs_jadwal', 'menu_pgs_laporan', 'pgs_btn_print', 'pgs_manage']);
        $pgs->load([
            'area',
            'customer.areaModel',
            'customer.package',
            'customer.ont.odp.odc',
            'creator',
            'leadTechnician',
            'technicians',
            'materials.material',
            'resolvedByUser',
            'dismantledMaterials.material'
        ]);

        return view('print.pgs-report', [
            'ticket' => $pgs,
        ]);
    }

    /**
     * Hapus permanen tiket PGS
     */
    public function destroy(Request $request, PgsTicket $pgs)
    {
        $user = $request->user();
        if ($user && !$user->can('pgs_btn_delete') && !$user->hasRole('admin') && !$user->hasRole('kepala teknisi')) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus laporan penanganan PGS.');
        }

        $num = $pgs->ticket_number;

        DB::transaction(function () use ($pgs) {
            // Hapus foto jika ada di disk storage
            if ($pgs->photo_before && Storage::disk('public')->exists($pgs->photo_before)) {
                Storage::disk('public')->delete($pgs->photo_before);
            }
            if ($pgs->photo_after && Storage::disk('public')->exists($pgs->photo_after)) {
                Storage::disk('public')->delete($pgs->photo_after);
            }

            $this->cleanupAndRestoreTicketStock($pgs);
        });

        AuditLog::createLog(
            'Hapus Tiket PGS',
            PgsTicket::class,
            null,
            null,
            'Tiket PGS ' . $num . ' dihapus oleh user: ' . (auth()->user()?->name ?? 'System') . ' (Stok material dikembalikan ke gudang)'
        );

        return redirect()->back()->with('success', 'Tiket PGS ' . $num . ' berhasil dihapus dan seluruh material telah dikembalikan ke stok gudang.');
    }

    /**
     * Hapus massal (Bulk Destroy) tiket PGS
     */
    public function bulkDestroy(Request $request)
    {
        $user = $request->user();
        if ($user && !$user->can('pgs_btn_delete_all') && !$user->hasRole('admin') && !$user->hasRole('kepala teknisi')) {
            return redirect()->back()->with('error', 'Anda tidak memiliki hak akses untuk menghapus massal laporan penanganan PGS.');
        }

        $query = PgsTicket::query();
        DataScopeService::applyPgsScope($query);

        if ($request->boolean('delete_all')) {
            $query->whereIn('status', ['scheduled', 'in_progress', 'completed']);

            if ($request->filled('search')) {
                $search = trim($request->search);
                $query->where(function($q) use ($search) {
                    $q->where('ticket_number', 'like', "%{$search}%")
                      ->orWhere('action_taken', 'like', "%{$search}%")
                      ->orWhere('reported_issue', 'like', "%{$search}%")
                      ->orWhereHas('customer', function($cq) use ($search) {
                          $cq->where('name', 'like', "%{$search}%")
                             ->orWhere('customer_code', 'like', "%{$search}%");
                      });
                });
            }

            if ($request->filled('status') && $request->status !== 'all') {
                $query->where('status', $request->status);
            }

            if ($request->filled('priority') && $request->priority !== 'all') {
                $query->where('priority', $request->priority);
            }

            if ($request->filled('area_id') && $request->area_id !== 'all') {
                $query->where('area_id', $request->area_id);
            }

            $tickets = $query->get();
        } else {
            $request->validate([
                'ids' => 'required|array|min:1',
                'ids.*' => 'integer'
            ]);
            $tickets = $query->whereIn('id', $request->ids)->get();
        }

        $count = 0;
        DB::transaction(function () use ($tickets, &$count) {
            foreach ($tickets as $ticket) {
                if ($ticket->photo_before && Storage::disk('public')->exists($ticket->photo_before)) {
                    Storage::disk('public')->delete($ticket->photo_before);
                }
                if ($ticket->photo_after && Storage::disk('public')->exists($ticket->photo_after)) {
                    Storage::disk('public')->delete($ticket->photo_after);
                }

                $this->cleanupAndRestoreTicketStock($ticket);
                $count++;
            }
        });

        AuditLog::createLog(
            'Hapus Massal Tiket PGS',
            PgsTicket::class,
            null,
            null,
            'Sebanyak ' . $count . ' tiket PGS dihapus massal oleh: ' . (auth()->user()?->name ?? 'System') . ' (Stok material dikembalikan ke gudang)'
        );

        return redirect()->back()->with('success', "Sebanyak {$count} data laporan PGS berhasil dihapus permanen dan seluruh material terkait dikembalikan ke gudang.");
    }

    /**
     * Pulihkan stok unit ONT yang disiapkan untuk tiket PGS (jika dibatalkan atau diganti unit lain)
     */
    protected function restorePreparedOntStock(PgsTicket $pgs): void
    {
        $areaId = $pgs->area_id ?? $pgs->customer?->area_id;
        $ontOutTxs = MaterialTransaction::with('items.material')
            ->where('source_type', 'pgs')
            ->where('source_id', $pgs->id)
            ->where('type', 'out')
            ->where(function ($q) {
                $q->where('request_type', 'ont_replacement')
                  ->orWhere('transaction_number', 'like', 'OUT-PGS-ONT-%');
            })
            ->get();

        foreach ($ontOutTxs as $tx) {
            $targetAreaId = $tx->area_id ?: $areaId;
            if ($tx->status === 'approved' && !$tx->is_migration) {
                foreach ($tx->items as $item) {
                    if ($item->material && (float) $item->quantity > 0) {
                        \App\Services\MaterialService::restoreOperationalStock(
                            $item->material,
                            (float) $item->quantity,
                            $targetAreaId,
                            $item->unit
                        );
                    }
                }
            }
            $tx->skipStockRestoreOnDelete = true;
            $tx->items()->delete();
            $tx->delete();
        }
    }

    /**
     * Bersihkan data tiket dan kembalikan stok material ke gudang jika tiket dihapus
     */
    protected function cleanupAndRestoreTicketStock(PgsTicket $pgs): void
    {
        $areaId = $pgs->area_id ?? $pgs->customer?->area_id;
        $restoredByMat = [];

        // 1. Kembalikan seluruh material pengeluaran (OUT) & balikkan retur (IN) yang sudah diterima secara simetris
        try {
            $restoredByMat = \App\Services\MaterialHandoverService::restoreDispatchedMaterials(
                'pgs',
                $pgs->id,
                $areaId,
                $pgs->ticket_number
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[PgsController::cleanup] Gagal restore material handover: ' . $e->getMessage());
        }

        // Fallback: Hanya jika ada material di pgs_materials lama yang belum punya transaksi OUT sama sekali
        foreach ($pgs->materials as $pgsMat) {
            $matId = (int) $pgsMat->material_id;
            $qty = (float) $pgsMat->quantity_prepared;
            if ($qty > 0 && $matId && empty($restoredByMat[$matId])) {
                $material = Material::find($matId);
                if ($material) {
                    \App\Services\MaterialService::restoreOperationalStock($material, $qty, $areaId, $pgsMat->unit);
                }
            }
        }

        // 2. Kembalikan unit ONT yang disiapkan ke status bebas di gudang jika belum dipasang permanen
        if ($pgs->prepared_ont_id) {
            $prepOnt = Ont::find($pgs->prepared_ont_id);
            if ($prepOnt && ($pgs->status !== 'completed' || $prepOnt->customer_id == $pgs->customer_id)) {
                $prepOnt->update([
                    'customer_id' => null,
                    'status' => 'Sudah Set',
                ]);
            }
        }

        // 3. Hapus data serah terima bongkaran
        \App\Models\CustomerMaterialDismantle::where('ticket_type', 'pgs')
            ->where(function ($q) use ($pgs) {
                $q->where('ticket_id', $pgs->id)
                  ->orWhere('ticket_number', $pgs->ticket_number);
            })
            ->delete();

        // 4. Hapus relasi teknisi, material, dan permintaan tambahan
        $pgs->technicians()->detach();
        $pgs->materials()->delete();
        $pgs->materialRequests()->delete();
        $pgs->delete();
    }

    /**
     * Teknisi Lapangan mengajukan permintaan pergantian ONT ke Kepala Teknisi
     */
    public function requestOnt(Request $request, PgsTicket $pgs)
    {
        $this->authorizePgsTicketAction($request, $pgs, ['pgs_btn_report', 'pgs_manage', 'menu_pgs_jadwal', 'menu_pgs']);
        $validated = $request->validate([
            'requested_ont_notes' => 'required|string|max:1000',
        ]);

        $oldOntId = $pgs->customer?->ont?->id;

        $pgs->update([
            'ont_replacement_status' => 'requested',
            'requested_ont_notes' => $validated['requested_ont_notes'],
            'requested_ont_at' => now(),
            'requested_by' => auth()->id(),
            'old_ont_id' => $oldOntId,
        ]);

        AuditLog::createLog(
            'Request Pergantian ONT PGS',
            $pgs,
            'none',
            'requested',
            'Teknisi mengajukan pergantian unit ONT: ' . $validated['requested_ont_notes']
        );

        return redirect()->back()->with('success', 'Permintaan pergantian ONT berhasil diajukan ke Kepala Teknisi.');
    }

    /**
     * Kepala Teknisi menerima permintaan & menyiapkan ONT baru dari inventory gudang
     */
    public function prepareOnt(Request $request, PgsTicket $pgs)
    {
        $user = $request->user();
        $canPrepare = $user && (
            $user->can('pgs_btn_assign') ||
            $user->can('pgs_manage') ||
            $user->hasRole(['admin', 'kepala teknisi', 'dispatcher', 'maintenance']) ||
            in_array(strtolower($user->role ?? ''), ['admin', 'kepala teknisi', 'dispatcher', 'maintenance'])
        );
        if (!$canPrepare) {
            abort(403, 'Hanya Kepala Teknisi atau Admin yang dapat menyiapkan ONT baru.');
        }

        $validated = $request->validate([
            'prepared_ont_id' => 'required|exists:onts,id',
        ]);

        return DB::transaction(function () use ($pgs, $validated) {
            $ont = Ont::where('id', $validated['prepared_ont_id'])->lockForUpdate()->firstOrFail();
            if (!empty($ont->customer_id)) {
                return redirect()->back()->with('error', 'ONT tersebut sudah terpasang pada pelanggan lain!');
            }

            // Jika sebelumnya sudah menyiapkan ONT lain pada tiket ini, pulihkan unit & stok sebelumnya terlebih dahulu
            if ($pgs->prepared_ont_id && (int) $pgs->prepared_ont_id !== (int) $ont->id) {
                $prevPrepOnt = Ont::find($pgs->prepared_ont_id);
                if ($prevPrepOnt && empty($prevPrepOnt->customer_id)) {
                    $prevPrepOnt->update(['status' => 'Sudah Set']);
                }
            }
            $this->restorePreparedOntStock($pgs);

            // Pre-fill akun PPPoE & VLAN dari ONT lama jika unit pengganti belum memiliki PPPoE
            $customer = $pgs->customer;
            $oldOnt = Ont::where('customer_id', $pgs->customer_id)->first() ?: ($pgs->old_ont_id ? Ont::find($pgs->old_ont_id) : null);
            $prepAreaId = $ont->area_id ?: ($pgs->area_id ?? $customer?->area_id ?? null);

            $prepUpdates = [
                'status' => 'Disiapkan Teknisi',
                'area_id' => $prepAreaId,
            ];

            if (empty($ont->pppoe_user) && !empty($oldOnt?->pppoe_user)) {
                $prepUpdates['pppoe_user'] = $oldOnt->pppoe_user;
                $prepUpdates['pppoe_password'] = $oldOnt->pppoe_password;
            }
            if (empty($ont->access_mode) && !empty($oldOnt?->access_mode)) {
                $prepUpdates['access_mode'] = $oldOnt->access_mode;
            }
            if (empty($ont->vlan_id) && !empty($oldOnt?->vlan_id)) {
                $prepUpdates['vlan_id'] = $oldOnt->vlan_id;
                $prepUpdates['vlan_mode'] = $oldOnt->vlan_mode;
            }
            if (empty($ont->ip_login) && !empty($oldOnt?->ip_login)) {
                $prepUpdates['ip_login'] = $oldOnt->ip_login;
            }
            if (empty($ont->login_user) && !empty($oldOnt?->login_user)) {
                $prepUpdates['login_user'] = $oldOnt->login_user;
                $prepUpdates['login_password'] = $oldOnt->login_password;
            }
            if (!empty($oldOnt?->free_hotspot) && empty($ont->free_hotspot)) {
                $prepUpdates['free_hotspot'] = $oldOnt->free_hotspot;
                $prepUpdates['hotspot_user'] = $oldOnt->hotspot_user;
                $prepUpdates['hotspot_password'] = $oldOnt->hotspot_password;
                $prepUpdates['hotspot_vlan_id'] = $oldOnt->hotspot_vlan_id;
            }

            // Tandai status ONT di inventory dan update konfigurasi siap pakai
            $ont->update($prepUpdates);

            // Potong stok ONT di gudang area saat disiapkan untuk teknisi (Tahap 1)
            $ontMat = \App\Services\MaterialService::resolveOntMaterial($ont);
            if ($ontMat) {
                $stockRes = \App\Services\MaterialService::deductOperationalStock($ontMat, 1, $prepAreaId, 'pcs');
                $ppu = \App\Services\MaterialService::calculateUnitPrice($ontMat, 'pcs');
                $techNames = $pgs->technicians()->pluck('name')->join(', ') ?: (auth()->user()->name ?? 'Teknisi');

                $trxNumber = \App\Services\MaterialService::generateTransactionNumber('OUT-PGS-ONT');
                $ontOutTx = MaterialTransaction::create([
                    'transaction_number' => $trxNumber,
                    'type' => 'out',
                    'status' => 'approved',
                    'request_type' => 'ont_replacement',
                    'date' => now(),
                    'technician_name' => $techNames,
                    'purpose' => 'Penyiapan Unit ONT Pengganti PGS: ' . $pgs->ticket_number . ' (SN: ' . $ont->serial_number . ')',
                    'source_type' => 'pgs',
                    'source_id' => $pgs->id,
                    'source_reference' => $pgs->ticket_number,
                    'replacement_ont_id' => $ont->id,
                    'old_ont_id' => $oldOnt?->id,
                    'user_id' => auth()->id(),
                    'customer_id' => $pgs->customer_id,
                    'area_id' => $prepAreaId,
                    'total_cost' => $ppu,
                ]);

                MaterialTransactionItem::create([
                    'material_transaction_id' => $ontOutTx->id,
                    'material_id' => $ontMat->id,
                    'quantity' => 1,
                    'unit' => 'pcs',
                    'price_per_unit' => $ppu,
                    'total_price' => $ppu,
                    'stock_before' => $stockRes['stock_before'],
                    'stock_after' => $stockRes['stock_after'],
                    'condition' => 'Disiapkan Teknisi',
                ]);
            }

            $pgs->update([
                'ont_replacement_status' => 'prepared',
                'prepared_ont_id' => $ont->id,
                'prepared_ont_at' => now(),
                'prepared_by' => auth()->id(),
            ]);

            AuditLog::createLog(
                'Kepala Teknisi Menyiapkan ONT Baru PGS',
                $pgs,
                'requested',
                'prepared',
                'Kepala Teknisi menyiapkan unit ONT baru SN: ' . $ont->serial_number . ' (' . ($ont->brand ?? 'ONT') . ')'
            );

            return redirect()->back()->with('success', 'ONT baru berhasil disiapkan dari Inventory Gudang untuk teknisi lapangan.');
        });
    }

    /**
     * Batalkan permintaan atau kembalikan ONT baru yang disiapkan / terpasang ke inventory gudang
     */
    public function cancelOnt(Request $request, PgsTicket $pgs)
    {
        $this->authorizePgsTicketAction($request, $pgs, ['pgs_btn_assign', 'pgs_manage', 'pgs_btn_report', 'menu_pgs_jadwal']);
        $notes = $request->input('notes', 'Pergantian ONT tidak jadi, unit dikembalikan ke Inventory Gudang.');

        return DB::transaction(function () use ($pgs, $notes) {
            $pgs = PgsTicket::whereKey($pgs->id)->lockForUpdate()->firstOrFail();
            $this->restorePreparedOntStock($pgs);

            $preparedOnt = $pgs->prepared_ont_id ? Ont::lockForUpdate()->find($pgs->prepared_ont_id) : null;
            $oldOnt = $pgs->old_ont_id ? Ont::lockForUpdate()->find($pgs->old_ont_id) : null;

            // Jika prepared_ont_id tidak terisi tapi status installed, cari unit ONT baru yang terpasang di customer
            if (!$preparedOnt && $pgs->customer_id) {
                $preparedOnt = Ont::where('customer_id', $pgs->customer_id)
                    ->where('description', 'like', "%{$pgs->ticket_number}%")
                    ->lockForUpdate()
                    ->first();
            }

            $odpId = null;
            $odpPortId = null;
            $portNum = null;

            // 1. Kembalikan unit ONT baru ke persediaan gudang
            if ($preparedOnt) {
                $odpId = $preparedOnt->odp_id;
                $odpPortId = $preparedOnt->odp_port_id;
                $portNum = $preparedOnt->port_number;

                $preparedOnt->update([
                    'customer_id' => null,
                    'odp_id' => null,
                    'odp_port_id' => null,
                    'port_number' => null,
                    'status' => 'Sudah Set',
                    'description' => trim(($preparedOnt->description ? $preparedOnt->description . ' | ' : '') . 'Batal dipasang pada tiket ' . $pgs->ticket_number . ' (diretur ke gudang)'),
                ]);

                // Hapus rekaman CustomerInstalledMaterial untuk ONT baru
                if ($pgs->customer_id) {
                    \App\Models\CustomerInstalledMaterial::where('customer_id', $pgs->customer_id)
                        ->where('serial_number', $preparedOnt->serial_number)
                        ->delete();
                }
            }

            // 2. Pulihkan unit ONT lama pelanggan jika sebelumnya sempat diganti
            if ($oldOnt && $pgs->customer_id) {
                $oldOnt->update([
                    'customer_id' => $pgs->customer_id,
                    'status' => 'active',
                    'odp_id' => $oldOnt->odp_id ?: $odpId,
                    'odp_port_id' => $oldOnt->odp_port_id ?: $odpPortId,
                    'port_number' => $oldOnt->port_number ?: $portNum,
                    'description' => trim(($oldOnt->description ? $oldOnt->description . ' | ' : '') . 'Dipulihkan aktif kembali karena pergantian unit batal pada tiket ' . $pgs->ticket_number),
                ]);

                // Pulihkan status CustomerInstalledMaterial untuk ONT lama
                \App\Models\CustomerInstalledMaterial::where('customer_id', $pgs->customer_id)
                    ->where('serial_number', $oldOnt->serial_number)
                    ->update([
                        'status' => 'installed',
                        'notes' => 'ONT aktif pelanggan (pembatalan retur pergantian unit)',
                    ]);

                if ($pgs->customer) {
                    $pgs->customer->touch();
                    try {
                        app(\App\Services\RadiusService::class)->syncCustomer($pgs->customer);
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('[RADIUS] cancelOnt PGS sync error: ' . $e->getMessage());
                    }
                }
            }

            $oldStatus = $pgs->ont_replacement_status;
            $pgs->update([
                'prepared_ont_id' => null,
                'ont_replacement_status' => 'cancelled',
                'ont_replacement_action' => 'cancelled',
                'ont_replacement_notes' => $notes,
            ]);

            AuditLog::createLog(
                'Pergantian ONT PGS Dibatalkan & Retur Gudang',
                $pgs,
                $oldStatus,
                'cancelled',
                $notes
            );

            return redirect()->back()->with('success', 'Pergantian ONT dibatalkan. Unit ONT baru telah dikembalikan ke Inventory Gudang dan unit ONT lama pelanggan telah dipulihkan aktif.');
        });
    }

    /**
     * Kepala Teknisi / Admin menolak permintaan pergantian ONT dari teknisi lapangan
     */
    public function rejectOnt(Request $request, PgsTicket $pgs)
    {
        $user = $request->user();
        $canReject = $user && (
            $user->can('pgs_btn_assign') ||
            $user->can('pgs_manage') ||
            $user->hasRole(['admin', 'kepala teknisi', 'dispatcher', 'maintenance']) ||
            in_array(strtolower($user->role ?? ''), ['admin', 'kepala teknisi', 'dispatcher', 'maintenance'])
        );
        if (!$canReject) {
            abort(403, 'Hanya Kepala Teknisi atau Admin yang dapat menolak permintaan ganti ONT.');
        }

        $validated = $request->validate([
            'rejection_reason' => 'required|string|max:1000',
        ]);

        $this->restorePreparedOntStock($pgs);

        if ($pgs->prepared_ont_id) {
            $preparedOnt = Ont::find($pgs->prepared_ont_id);
            if ($preparedOnt) {
                $preparedOnt->update([
                    'customer_id' => null,
                    'status' => 'Sudah Set',
                ]);
            }
        }

        $oldStatus = $pgs->ont_replacement_status;
        $reasonText = trim($validated['rejection_reason']);

        $pgs->update([
            'prepared_ont_id' => null,
            'ont_replacement_status' => 'rejected',
            'ont_replacement_action' => 'rejected',
            'ont_replacement_notes' => 'Permintaan ganti ONT ditolak: ' . $reasonText,
        ]);

        AuditLog::createLog(
            'Kepala Teknisi Menolak Permintaan Ganti ONT PGS',
            $pgs,
            $oldStatus,
            'rejected',
            'Alasan penolakan: ' . $reasonText
        );

        return redirect()->back()->with('success', 'Permintaan pergantian unit ONT lapangan berhasil ditolak.');
    }

    /**
     * Tambah material terpasang baru di pelanggan
     */
    public function storeInstalledMaterial(Request $request, PgsTicket $pgs)
    {
        $this->authorizePgsTicketAction($request, $pgs, ['pgs_btn_report', 'pgs_manage', 'menu_pgs_jadwal']);
        $validated = $request->validate([
            'item_name' => 'required|string|max:255',
            'material_id' => 'nullable|exists:materials,id',
            'quantity' => 'required|numeric|min:0.01',
            'unit' => 'required|string|max:50',
            'serial_number' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
        ]);

        $item = \App\Models\CustomerInstalledMaterial::create([
            'customer_id' => $pgs->customer_id,
            'material_id' => $validated['material_id'] ?? null,
            'item_name' => $validated['item_name'],
            'quantity' => $validated['quantity'],
            'unit' => $validated['unit'],
            'serial_number' => $validated['serial_number'] ?? null,
            'installed_at' => now(),
            'installation_source' => 'pgs_maintenance',
            'status' => 'installed',
            'notes' => $validated['notes'] ?? ('Ditambahkan saat penanganan PGS #' . $pgs->ticket_number),
        ]);

        return redirect()->back()->with('success', "Material terpasang {$item->item_name} berhasil didaftarkan di pelanggan.");
    }

    /**
     * Konfirmasi serah terima material bongkaran oleh Ka. Teknisi atau Orang Gudang
     */
    public function confirmDismantleHandover(Request $request, PgsTicket $pgs, \App\Models\CustomerMaterialDismantle $dismantle)
    {
        $this->authorizePgsTicketAction($request, $pgs, ['pgs_btn_assign', 'pgs_manage', 'menu_materials', 'menu_warehouse_stocks'], true);
        if ($dismantle->ticket_id && (int) $dismantle->ticket_id !== (int) $pgs->id) {
            abort(403, 'Material bongkaran tidak cocok dengan tiket PGS ini.');
        }

        $user = $request->user();
        $isLead = $user->hasRole('kepala teknisi') || $user->can('pgs_manage');
        
        $validated = $request->validate([
            'disposition' => 'required|in:scrap,restocked,reconditioned',
            'notes' => 'nullable|string|max:500',
        ]);

        \App\Services\CustomerMaterialService::confirmHandover(
            dismantle: $dismantle,
            receiver: $user,
            disposition: $validated['disposition'],
            notes: $validated['notes'] ?? null,
            isLeadTechnician: $isLead
        );

        $dispMsg = match ($validated['disposition']) {
            'restocked' => 'Material layak pakai telah diterima dan otomatis ditambahkan kembali ke stok gudang!',
            'scrap' => 'Material rusak/afkir telah diterima dan dicatat sebagai scrap.',
            default => 'Material telah diterima untuk proses servis/rekondisi.',
        };

        return redirect()->back()->with('success', "Serah terima material bongkaran {$dismantle->item_name} berhasil diverifikasi. {$dispMsg}");
    }
}

