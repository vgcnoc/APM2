<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Material;
use App\Models\MaterialStock;
use App\Models\MaterialTransaction;
use App\Models\MaterialTransactionItem;
use App\Models\Ont;
use App\Services\MaterialHandoverService;
use App\Services\MaterialService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class MaterialHandoverController extends Controller
{
    /**
     * Halaman Utama Serah Terima & Permintaan Material Lapangan.
     */
    public function index(Request $request): Response
    {
        $tab = $request->query('tab', 'returns'); // 'returns' | 'requests' | 'history'
        $search = $request->query('search', '');
        $status = $request->query('status', '');
        $sourceType = $request->query('source_type', '');
        $areaId = $request->query('area_id', '');
        $condition = $request->query('condition', '');

        $user = auth()->user();
        $isGlobal = !$user || $user->hasRole('admin') || $user->hasRole('super admin') || $user->role === 'admin' || $user->role === 'super admin' || $user->can('material_handovers_view_all') || $user->can('materials_view_all');
        $accessibleAreas = $isGlobal ? [] : ($user ? $user->getAccessibleAreaIds() : []);

        $applyAreaScope = function ($q) use ($isGlobal, $accessibleAreas) {
            if (!$isGlobal && !empty($accessibleAreas)) {
                $q->whereIn('area_id', $accessibleAreas);
            }
        };

        // Summary Counters
        $pendingReturnsCount = MaterialTransaction::where(function ($q) {
                $q->where('request_type', 'return_handover')
                  ->orWhere('transaction_number', 'like', 'RTR-%')
                  ->orWhere('transaction_number', 'like', 'IN-%-RET-%')
                  ->orWhere('purpose', 'like', 'Pengembalian%');
            })
            ->where(function ($q) {
                $q->where('handover_status', 'pending_handover')
                  ->orWhere(function ($sq) {
                      $sq->where('status', 'pending')
                         ->where(function ($ssq) {
                             $ssq->whereNull('handover_status')->orWhere('handover_status', 'none');
                         });
                  });
            })
            ->tap($applyAreaScope)
            ->count();

        $pendingRequestsCount = MaterialTransaction::whereIn('request_type', ['additional_material', 'ont_replacement'])
            ->where('status', 'pending')
            ->tap($applyAreaScope)
            ->count();

        $totalReceivedCount = MaterialTransaction::where(function ($q) {
                $q->where('handover_status', 'received')
                  ->orWhere(function ($sq) {
                      $sq->where('status', 'approved')
                         ->where(function ($ssq) {
                             $ssq->where('request_type', 'return_handover')
                                 ->orWhere('transaction_number', 'like', 'RTR-%')
                                 ->orWhere('transaction_number', 'like', 'IN-%-RET-%')
                                 ->orWhere('purpose', 'like', 'Pengembalian%')
                                 ->orWhereIn('request_type', ['additional_material', 'ont_replacement']);
                         });
                  });
            })
            ->tap($applyAreaScope)
            ->count();

        $receivedTodayCount = MaterialTransaction::where(function ($q) {
                $q->where('handover_status', 'received')
                  ->orWhere('status', 'approved');
            })
            ->where(function ($q) {
                $q->whereDate('received_at', today())
                  ->orWhere(function ($sq) {
                      $sq->whereNull('received_at')->whereDate('created_at', today());
                  });
            })
            ->tap($applyAreaScope)
            ->count();

        // Base Query
        $query = MaterialTransaction::with([
            'items.material',
            'user',
            'receiver',
            'areaModel',
            'customer',
            'oldOnt',
            'replacementOnt',
        ])->tap($applyAreaScope)->latest('id');

        if ($tab === 'returns') {
            $query->where(function ($q) {
                $q->where('request_type', 'return_handover')
                  ->orWhere('transaction_number', 'like', 'RTR-%')
                  ->orWhere('transaction_number', 'like', 'IN-%-RET-%')
                  ->orWhere('purpose', 'like', 'Pengembalian%');
            });

            if ($status) {
                $query->where('handover_status', $status);
            } else {
                // Default: tampilkan yang pending di atas
                $query->where(function ($q) {
                    $q->whereIn('handover_status', ['pending_handover', 'rejected'])
                      ->orWhere(function ($sq) {
                          $sq->where('status', 'pending')
                             ->where(function ($ssq) {
                                 $ssq->whereNull('handover_status')->orWhere('handover_status', 'none');
                             });
                      });
                });
            }
        } elseif ($tab === 'requests') {
            $query->whereIn('request_type', ['additional_material', 'ont_replacement']);
            if ($status) {
                $query->where('status', $status);
            } else {
                $query->whereIn('status', ['pending', 'rejected']);
            }
        } else { // history
            $query->where(function ($q) {
                $q->where('handover_status', 'received')
                  ->orWhere(function ($sq) {
                      $sq->whereIn('request_type', ['additional_material', 'ont_replacement'])
                         ->where('status', 'approved');
                  })
                  ->orWhere(function ($sq) {
                      $sq->where('status', 'approved')
                         ->where(function ($ssq) {
                             $ssq->where('request_type', 'return_handover')
                                 ->orWhere('transaction_number', 'like', 'RTR-%')
                                 ->orWhere('transaction_number', 'like', 'IN-%-RET-%')
                                 ->orWhere('purpose', 'like', 'Pengembalian%');
                         });
                  });
            });
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('transaction_number', 'like', "%{$search}%")
                  ->orWhere('technician_name', 'like', "%{$search}%")
                  ->orWhere('source_reference', 'like', "%{$search}%")
                  ->orWhere('purpose', 'like', "%{$search}%")
                  ->orWhereHas('items.material', function ($mq) use ($search) {
                      $mq->where('name', 'like', "%{$search}%");
                  });
            });
        }

        if ($sourceType) {
            $query->where('source_type', $sourceType);
        }

        if ($areaId) {
            $query->where('area_id', $areaId);
        }

        if ($condition) {
            $query->whereHas('items', function ($iq) use ($condition) {
                $iq->where('condition', $condition);
            });
        }

        $transactions = $query->paginate(15)->withQueryString();

        // Dropdown Data
        $materials = Material::select('id', 'name', 'unit', 'stock', 'category')->where('is_active', true)->orderBy('name')->get();
        $areas = $isGlobal ? Area::select('id', 'name')->orderBy('name')->get() : Area::whereIn('id', $accessibleAreas)->select('id', 'name')->orderBy('name')->get();
        $availableOnts = Ont::select('id', 'serial_number', 'brand', 'model', 'status', 'area_id')
            ->whereIn('status', ['inventory', 'ready', 'available', 'stock'])
            ->orderBy('serial_number')
            ->get();

        return Inertia::render('Inventory/Handover/Index', [
            'transactions' => $transactions,
            'materials' => $materials,
            'areas' => $areas,
            'availableOnts' => $availableOnts,
            'currentTab' => $tab,
            'filters' => [
                'tab' => $tab,
                'search' => $search,
                'status' => $status,
                'source_type' => $sourceType,
                'area_id' => $areaId,
                'condition' => $condition,
            ],
            'summary' => [
                'pending_returns' => $pendingReturnsCount,
                'pending_requests' => $pendingRequestsCount,
                'received_today' => $receivedTodayCount,
                'total_received' => $totalReceivedCount,
            ],
        ]);
    }

    private function authorizeHandoverAction(array $permissions, array $roles = [], string $message = 'Anda tidak memiliki hak akses untuk melakukan aksi serah terima material ini.'): void
    {
        $user = auth()->user();
        if (!$user || $user->isAdmin()) {
            return;
        }
        foreach ($roles as $role) {
            if ($user->hasRole($role)) {
                return;
            }
        }
        foreach ($permissions as $perm) {
            if ($user->can($perm)) {
                return;
            }
        }
        abort(403, $message);
    }

    /**
     * Konfirmasi Penerimaan Serah Terima oleh Karyawan Gudang / Kepala Teknisi.
     */
    public function receive(Request $request, MaterialTransaction $transaction)
    {
        $this->authorizeHandoverAction(
            ['material_handover_btn_receive'],
            ['kepala teknisi', 'gudang', 'inventory'],
            'Anda tidak memiliki hak akses untuk menerima serah terima material.'
        );

        $validated = $request->validate([
            'notes' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.id' => 'required|exists:material_transaction_items,id',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.condition' => 'required|string|in:Layak Pakai,Tidak Layak,Rusak',
        ]);

        MaterialHandoverService::receiveHandover(
            $transaction,
            $validated['items'],
            auth()->user(),
            $validated['notes'] ?? null
        );

        // Sinkronisasi tabel customer_material_dismantles jika transaksi ini berasal dari bongkaran
        $dismantles = \App\Models\CustomerMaterialDismantle::where('material_transaction_id', $transaction->id)->get();
        foreach ($dismantles as $d) {
            $matchingItem = collect($validated['items'])->first(function ($i) use ($d) {
                $itemObj = \App\Models\MaterialTransactionItem::find($i['id']);
                if ($d->material_id && $itemObj?->material_id == $d->material_id) return true;
                if ($d->item_name && stripos($itemObj?->material_name ?? '', explode(' ', $d->item_name)[0]) !== false) return true;
                return false;
            }) ?? collect($validated['items'])->first();

            $isItemLayak = ($matchingItem['condition'] ?? '') === 'Layak Pakai';
            $disp = $isItemLayak ? 'restocked' : 'scrap';
            $d->update([
                'handover_status' => 'received_warehouse',
                'received_by' => auth()->id(),
                'received_at' => now(),
                'received_notes' => $validated['notes'] ?? null,
                'disposition' => $disp,
            ]);
        }

        // Sinkronisasi status ONT di tabel onts jika ada old_ont_id terkait
        if ($transaction->old_ont_id) {
            $ont = \App\Models\Ont::find($transaction->old_ont_id);
            if ($ont) {
                // Jangan pernah mencabut/mengubah status ONT jika unit sudah aktif terpasang di pelanggan LAIN (mis. serah terima lama terlambat dikonfirmasi)
                $belongsToAnotherCustomer = !empty($ont->customer_id)
                    && !empty($transaction->customer_id)
                    && (int) $ont->customer_id !== (int) $transaction->customer_id;

                if (!$belongsToAnotherCustomer) {
                    $ontItem = collect($validated['items'])->first(function ($i) {
                        $itemObj = \App\Models\MaterialTransactionItem::find($i['id']);
                        $name = strtolower($itemObj?->material_name ?? ($itemObj?->material?->name ?? ''));
                        return str_contains($name, 'ont') || str_contains($name, 'modem');
                    }) ?? collect($validated['items'])->first();

                    $isOntLayak = ($ontItem['condition'] ?? '') === 'Layak Pakai';
                    $ont->update([
                        'status' => $isOntLayak ? 'Sudah Set' : 'rusak', // Layak Pakai menjadi 'Sudah Set' (stok siap pakai)
                        'area_id' => $transaction->area_id ?: $ont->area_id,
                        'customer_id' => null,
                        'odp_id' => null,
                        'port_number' => null,
                        'odp_port_id' => null,
                        // Bersihkan kredensial PPPoE/Hotspot lama agar unit gudang/rusak tidak memicu duplikasi akun pelanggan
                        'pppoe_user' => null,
                        'pppoe_password' => null,
                        'hotspot_user' => null,
                        'hotspot_password' => null,
                        'free_hotspot' => false,
                        'description' => trim(($ont->description ? $ont->description . ' | ' : '') . "Diterima di gudang oleh " . auth()->user()->name . " (" . ($isOntLayak ? 'Layak Pakai / Stok Gudang' : 'Rusak / Afkir') . ") pada " . now()->format('d/m/Y H:i')),
                    ]);
                }
            }
        }

        return back()->with('success', "Serah terima material [{$transaction->transaction_number}] berhasil diverifikasi dan stok masuk ke Inventory Gudang.");
    }

    /**
     * Konfirmasi penerimaan serah terima material bongkaran pelanggan oleh Gudang / Ka. Teknisi
     */
    public function receiveDismantle(Request $request, \App\Models\CustomerMaterialDismantle $dismantle)
    {
        $this->authorizeHandoverAction(
            ['material_handover_btn_receive'],
            ['kepala teknisi', 'gudang', 'inventory'],
            'Anda tidak memiliki hak akses untuk menerima serah terima material bongkaran.'
        );

        $validated = $request->validate([
            'disposition' => 'required|in:scrap,restocked,reconditioned',
            'notes' => 'nullable|string|max:500',
        ]);

        $user = $request->user();
        $isLead = $user->hasRole('kepala teknisi');

        \App\Services\CustomerMaterialService::confirmHandover(
            dismantle: $dismantle,
            receiver: $user,
            disposition: $validated['disposition'],
            notes: $validated['notes'] ?? null,
            isLeadTechnician: $isLead
        );

        $msg = match ($validated['disposition']) {
            'restocked' => 'Material bongkaran layak pakai telah disetujui & otomatis masuk kembali ke stok aktif gudang!',
            'scrap' => 'Material bongkaran rusak/scrap telah diterima dan dialokasikan ke gudang afkir.',
            default => 'Material bongkaran telah diterima untuk pengecekan/servis.',
        };

        return back()->with('success', "Serah terima material bongkaran {$dismantle->item_name} berhasil diverifikasi. {$msg}");
    }

    /**
     * Tolak Serah Terima Pengembalian.
     */
    public function rejectHandover(Request $request, MaterialTransaction $transaction)
    {
        $this->authorizeHandoverAction(
            ['material_handover_btn_reject_handover', 'material_handover_btn_receive'],
            ['kepala teknisi', 'gudang', 'inventory'],
            'Anda tidak memiliki hak akses untuk menolak serah terima material.'
        );

        $validated = $request->validate([
            'reason' => 'required|string|min:3|max:500',
        ]);

        MaterialHandoverService::rejectHandover($transaction, auth()->user(), $validated['reason']);

        return back()->with('error', "Serah terima pengembalian [{$transaction->transaction_number}] ditolak dengan catatan: {$validated['reason']}");
    }

    /**
     * Buat Pengembalian Material Baru secara manual / cepat.
     */
    public function storeReturn(Request $request)
    {
        $this->authorizeHandoverAction(
            ['material_handover_btn_create_return', 'menu_material_handovers'],
            ['teknisi', 'kepala teknisi', 'gudang', 'inventory'],
            'Anda tidak memiliki hak akses untuk mengajukan pengembalian material.'
        );

        $validated = $request->validate([
            'source_type' => 'required|string|in:installation,instalasi,pgs,pgk,pgj,rollout_odc,rollout_odp,rollout_odc_odp,network_maintenance,maintenance,cbp,manual',
            'source_id' => 'nullable|integer',
            'source_reference' => 'nullable|string|max:100',
            'technician_name' => 'required|string|max:100',
            'area_id' => 'nullable|exists:areas,id',
            'notes' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.material_id' => 'required|exists:materials,id',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit' => 'nullable|string',
            'items.*.condition' => 'required|string|in:Layak Pakai,Tidak Layak,Rusak',
        ]);

        $trx = MaterialHandoverService::submitReturnHandover(
            $validated['source_type'],
            $validated['source_id'] ?? null,
            $validated['source_reference'] ?? 'Manual',
            $validated['items'],
            $validated['technician_name'],
            $validated['area_id'] ?? null,
            $validated['notes'] ?? null,
            auth()->user()
        );

        return back()->with('success', "Pengembalian material [{$trx->transaction_number}] berhasil diajukan dan menunggu Serah Terima oleh Petugas Gudang / Ka. Teknisi.");
    }

    /**
     * Buat Permintaan Material Baru atau Ganti ONT.
     */
    public function storeRequest(Request $request)
    {
        $this->authorizeHandoverAction(
            ['material_handover_btn_create_request', 'menu_material_handovers'],
            ['teknisi', 'kepala teknisi', 'gudang', 'inventory'],
            'Anda tidak memiliki hak akses untuk mengajukan permintaan material.'
        );

        $validated = $request->validate([
            'source_type' => 'required|string|in:installation,instalasi,pgs,pgk,pgj,rollout_odc,rollout_odp,rollout_odc_odp,network_maintenance,maintenance,cbp,manual',
            'source_id' => 'nullable|integer',
            'source_reference' => 'nullable|string|max:100',
            'request_type' => 'required|string|in:additional_material,ont_replacement',
            'area_id' => 'nullable|exists:areas,id',
            'old_ont_id' => 'nullable|exists:onts,id',
            'replacement_ont_id' => 'nullable|exists:onts,id',
            'notes' => 'nullable|string|max:500',
            'items' => 'nullable|array',
            'items.*.material_id' => 'required|exists:materials,id',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit' => 'nullable|string',
        ]);

        $items = $validated['items'] ?? [];

        // Jika request pergantian ONT dan ada ONT yang dipilih, tambahkan ke item jika belum ada
        if ($validated['request_type'] === 'ont_replacement' && !empty($validated['replacement_ont_id'])) {
            $repOnt = Ont::find($validated['replacement_ont_id']);
            if ($repOnt && $repOnt->material_id && empty($items)) {
                $items[] = [
                    'material_id' => $repOnt->material_id,
                    'quantity' => 1,
                    'unit' => 'pcs',
                ];
            }
        }

        $trx = MaterialHandoverService::submitRequest(
            $validated['source_type'],
            $validated['source_id'] ?? null,
            $validated['source_reference'] ?? 'Manual Request',
            $validated['request_type'],
            $items,
            $validated['old_ont_id'] ?? null,
            $validated['replacement_ont_id'] ?? null,
            auth()->user(),
            $validated['notes'] ?? null,
            $validated['area_id'] ?? null
        );

        return back()->with('success', "Permintaan [{$trx->transaction_number}] berhasil diajukan dan menunggu persetujuan Kepala Teknisi.");
    }

    /**
     * Setujui Permintaan Material / ONT oleh Kepala Teknisi.
     */
    public function approveRequest(Request $request, MaterialTransaction $transaction)
    {
        $this->authorizeHandoverAction(
            ['material_handover_btn_approve_request'],
            ['kepala teknisi'],
            'Anda tidak memiliki hak akses untuk menyetujui permintaan material.'
        );

        $validated = $request->validate([
            'notes' => 'nullable|string|max:500',
        ]);

        MaterialHandoverService::approveRequest($transaction, auth()->user(), $validated['notes'] ?? null);

        return back()->with('success', "Permintaan material [{$transaction->transaction_number}] berhasil disetujui oleh Kepala Teknisi dan stok telah dipotong dari Gudang.");
    }

    /**
     * Tolak Permintaan Material / ONT oleh Kepala Teknisi.
     */
    public function rejectRequest(Request $request, MaterialTransaction $transaction)
    {
        $this->authorizeHandoverAction(
            ['material_handover_btn_reject_request', 'material_handover_btn_approve_request'],
            ['kepala teknisi'],
            'Anda tidak memiliki hak akses untuk menolak permintaan material.'
        );

        $validated = $request->validate([
            'reason' => 'required|string|min:3|max:500',
        ]);

        MaterialHandoverService::rejectRequest($transaction, auth()->user(), $validated['reason']);

        return back()->with('error', "Permintaan [{$transaction->transaction_number}] ditolak dengan alasan: {$validated['reason']}");
    }

    /**
     * Update data serah terima / permintaan material (Aksi Edit & Revisi).
     */
    public function update(Request $request, MaterialTransaction $transaction)
    {
        $this->authorizeHandoverAction(
            ['material_handover_btn_create_return', 'material_handover_btn_create_request', 'material_handover_btn_receive', 'material_handover_btn_approve_request'],
            ['kepala teknisi', 'gudang', 'inventory'],
            'Anda tidak memiliki hak akses untuk mengubah data serah terima material.'
        );

        $validated = $request->validate([
            'source_type' => 'required|string|in:installation,instalasi,pgs,pgk,pgj,rollout_odc,rollout_odp,rollout_odc_odp,network_maintenance,maintenance,cbp,manual',
            'source_reference' => 'nullable|string|max:100',
            'technician_name' => 'required|string|max:100',
            'area_id' => 'nullable|exists:areas,id',
            'notes' => 'nullable|string|max:500',
            'resubmit' => 'nullable|boolean',
            'old_ont_id' => 'nullable|exists:onts,id',
            'replacement_ont_id' => 'nullable|exists:onts,id',
            'items' => 'required|array|min:1',
            'items.*.id' => 'nullable|integer',
            'items.*.material_id' => 'nullable|exists:materials,id',
            'items.*.material_name' => 'nullable|string|max:150',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit' => 'nullable|string|max:30',
            'items.*.condition' => 'nullable|string|max:50',
        ]);

        DB::transaction(function () use ($transaction, $validated, $request) {
            $transaction = MaterialTransaction::where('id', $transaction->id)->lockForUpdate()->firstOrFail();
            $isSettled = ($transaction->handover_status === 'received' || $transaction->status === 'approved');
            $wasRejected = ($transaction->handover_status === 'rejected' || $transaction->status === 'rejected');
            // DILARANG keras me-resubmit transaksi yang sudah settled (received/approved) agar stok tidak digandakan!
            $shouldResubmit = !$isSettled && ($request->boolean('resubmit') || $wasRejected);

            $isReturn = ($transaction->request_type === 'return_handover' 
                || str_starts_with($transaction->transaction_number, 'RTR-') 
                || str_starts_with($transaction->transaction_number, 'RET-') 
                || str_contains(strtolower($transaction->purpose ?? ''), 'pengembalian') 
                || str_contains(strtolower($transaction->purpose ?? ''), 'serah terima'));

            $area = !empty($validated['area_id']) ? Area::find($validated['area_id']) : null;
            $areaName = $area?->name ?? ($transaction->area ?? 'Gudang Utama');

            $sourceRef = $validated['source_reference'] ?? $transaction->source_reference;

            $transaction->source_type = $validated['source_type'];
            $transaction->source_reference = $sourceRef;
            $transaction->technician_name = $validated['technician_name'];
            $transaction->area_id = $validated['area_id'] ?? null;
            $transaction->area = $areaName;
            $transaction->notes = $validated['notes'] ?? null;

            if (array_key_exists('old_ont_id', $validated)) {
                $transaction->old_ont_id = $validated['old_ont_id'];
            }
            if (array_key_exists('replacement_ont_id', $validated)) {
                $transaction->replacement_ont_id = $validated['replacement_ont_id'];
            }

            if ($isReturn) {
                $transaction->purpose = "Serah Terima Pengembalian {$validated['source_type']} [{$sourceRef}]";
            } else {
                $transaction->purpose = "Permintaan {$transaction->request_type} {$validated['source_type']} [{$sourceRef}]";
            }

            // Jika diajukan ulang atau sebelumnya ditolak:
            if ($shouldResubmit) {
                if ($isReturn) {
                    $transaction->handover_status = 'pending_handover';
                    $transaction->status = 'pending';
                    if ($transaction->received_notes) {
                        $transaction->notes = trim(($transaction->notes ? $transaction->notes . " | " : "") . "[Catatan Penolakan: {$transaction->received_notes}]");
                    }
                    $transaction->received_by = null;
                    $transaction->received_at = null;
                    $transaction->received_notes = null;
                } else {
                    $transaction->status = 'pending';
                    if ($transaction->received_notes) {
                        $transaction->notes = trim(($transaction->notes ? $transaction->notes . " | " : "") . "[Catatan Penolakan: {$transaction->received_notes}]");
                    }
                    $transaction->received_by = null;
                    $transaction->received_at = null;
                    $transaction->received_notes = null;
                }

                // Sinkronisasi status serah terima bongkaran customer jika transaksi ini terkait
                \App\Models\CustomerMaterialDismantle::where('material_transaction_id', $transaction->id)->update([
                    'handover_status' => 'pending_handover',
                    'received_by' => null,
                    'received_at' => null,
                    'received_notes' => null,
                ]);
            }

            // Simpan perubahan items jika transaksi belum settled
            if (!$isSettled) {
                $transaction->items()->delete();

                $totalCost = 0;
                foreach ($validated['items'] as $item) {
                    $materialId = $item['material_id'] ?? null;
                    $qty = (float) ($item['quantity'] ?? 0);
                    if ($qty <= 0) continue;

                    $material = $materialId ? Material::find($materialId) : null;
                    $materialName = $item['material_name'] ?? ($material?->name ?? 'Material');
                    $unit = $item['unit'] ?? ($material?->unit ?? 'pcs');
                    $condition = $item['condition'] ?? ($isReturn ? 'Layak Pakai' : 'Terpasang/Digunakan');

                    $ppu = $material ? MaterialService::calculateUnitPrice($material, $unit) : 0;
                    $itemCost = $ppu * $qty;
                    $totalCost += $itemCost;

                    $matStock = null;
                    if ($transaction->area_id && $material) {
                        $matStock = MaterialStock::where('material_id', $material->id)
                            ->where('area_id', $transaction->area_id)
                            ->first();
                    }
                    $stockCurrent = $matStock ? (float) $matStock->stock : ($material ? (float) $material->stock : 0);
                    $stockAfter = $isReturn ? ($stockCurrent + $qty) : max(0, $stockCurrent - $qty);

                    MaterialTransactionItem::create([
                        'material_transaction_id' => $transaction->id,
                        'material_id' => $material?->id,
                        'material_name' => $materialName,
                        'quantity' => $qty,
                        'unit' => $unit,
                        'price_per_unit' => $ppu,
                        'total_price' => $itemCost,
                        'stock_before' => $stockCurrent,
                        'stock_after' => $stockAfter,
                        'condition' => $condition,
                        'notes' => $item['notes'] ?? null,
                    ]);
                }

                $transaction->total_cost = $totalCost;
            } else {
                // Untuk transaksi yang sudah selesai, update kondisi & catatan tanpa mengubah kuantitas mutasi fisik
                foreach ($validated['items'] as $item) {
                    if (!empty($item['id'])) {
                        $trxItem = MaterialTransactionItem::where('material_transaction_id', $transaction->id)->find($item['id']);
                        if ($trxItem) {
                            $trxItem->update([
                                'condition' => $item['condition'] ?? $trxItem->condition,
                                'notes' => $item['notes'] ?? $trxItem->notes,
                            ]);
                        }
                    }
                }
            }

            $transaction->save();
        });

        $msg = "Data transaksi [{$transaction->transaction_number}] berhasil diperbarui.";
        if ($request->boolean('resubmit') || $transaction->wasChanged('handover_status') || $transaction->wasChanged('status')) {
            $msg .= " Status transaksi telah diajukan ulang ke antrean verifikasi.";
        }

        return back()->with('success', $msg);
    }
}
