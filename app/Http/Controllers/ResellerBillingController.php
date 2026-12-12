<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Area;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ResellerBillingController extends Controller
{
    /**
     * Apakah user memiliki akses lintas wilayah / admin-keuangan untuk modul Penagihan & Pelunasan Reseller.
     */
    private function isGlobalResellerFinance(?\App\Models\User $user): bool
    {
        if (!$user) {
            return false;
        }

        if (method_exists($user, 'isAdmin') && $user->isAdmin()) {
            return true;
        }

        $roleStr = strtolower((string) ($user->role ?? ''));

        return $user->hasAnyRole(['super admin', 'admin', 'keuangan', 'finance', 'hrd & finance', 'hrd & keuangan', 'manager', 'management'])
            || str_contains($roleStr, 'finance')
            || str_contains($roleStr, 'keuangan')
            || $user->can('customers_all_view_all')
            || $user->can('customer_settlements_approve')
            || $user->can('menu_reseller_settlements');
    }

    /**
     * Kembalikan daftar area_id pembatas untuk user non-global, atau array kosong jika global.
     *
     * @return int[]
     */
    private function scopedAreaIds(?\App\Models\User $user): array
    {
        if (!$user || $this->isGlobalResellerFinance($user)) {
            return [];
        }

        if (method_exists($user, 'getAccessibleAreaIds')) {
            return $user->getAccessibleAreaIds();
        }

        return !empty($user->area_id) ? [(int) $user->area_id] : [];
    }

    /**
     * Validasi bahwa invoice adalah tagihan kasbon reseller dan berada dalam scope wilayah user.
     */
    private function authorizeResellerInvoice(Invoice $invoice, bool $requireFinancePrivilege = false): void
    {
        $user = auth()->user();

        if (!$invoice->is_reseller_balance) {
            abort(404, 'Tagihan yang dipilih bukan merupakan tagihan kasbon reseller.');
        }

        if ($requireFinancePrivilege && !$this->isGlobalResellerFinance($user)) {
            abort(403, 'Aksi ini hanya diizinkan untuk Admin / Keuangan.');
        }

        $scopedAreaIds = $this->scopedAreaIds($user);
        if (!empty($scopedAreaIds)) {
            $invoice->loadMissing('customer');
            $custAreaId = (int) ($invoice->customer?->area_id ?? 0);
            if ($custAreaId === 0 || !in_array($custAreaId, $scopedAreaIds, true)) {
                abort(403, 'Anda tidak memiliki akses ke wilayah tagihan reseller ini.');
            }
        }
    }

    /**
     * Pastikan token referensi REQ-xxx / TOPUP-xxx pada notes invoice kasbon tetap utuh saat catatan diperbarui.
     */
    private function preserveRequestRefInNotes(?string $existingNotes, ?string $newNotes): ?string
    {
        $cleanNew = trim((string) ($newNotes ?? ''));
        $existingRef = null;
        if (preg_match('/Ref:\s*(?:REQ|TOPUP)-\d+|\b(?:REQ|TOPUP)-\d+\b/', (string) ($existingNotes ?? ''), $m)) {
            $existingRef = $m[0];
        }

        if ($existingRef && !preg_match('/\b(?:REQ|TOPUP)-\d+\b/', $cleanNew)) {
            $cleanNew = $cleanNew !== '' ? ($cleanNew . ' | ' . $existingRef) : $existingRef;
        }

        return $cleanNew !== '' ? $cleanNew : null;
    }

    /**
     * Menu Penagihan (Untuk Penagih/Kolektor)
     */
    public function index(Request $request)
    {
        $activeTab = $request->get('tab', 'unpaid');
        if (!in_array($activeTab, ['unpaid', 'partial', 'promise', 'overdue', 'paid'])) {
            $activeTab = 'unpaid';
        }

        $user = auth()->user();
        $isGlobalFinance = $this->isGlobalResellerFinance($user);
        $userAccessibleAreaIds = $this->scopedAreaIds($user);

        // Helper untuk membangun query dengan filter area, tanggal, dan search
        $buildFilteredQuery = function ($tabType) use ($request, $userAccessibleAreaIds) {
            $q = Invoice::where('is_reseller_balance', true)
                ->where(function($sub) {
                    $sub->whereHas('customer', function($cq) {
                        $cq->where('is_reseller', true)
                           ->orWhereHas('reseller');
                    })->orWhereDoesntHave('customer');
                });

            if (!empty($userAccessibleAreaIds)) {
                $q->whereHas('customer', fn($c) => $c->whereIn('area_id', $userAccessibleAreaIds));
            }

            if ($request->filled('area_id')) {
                $areaId = (int) $request->area_id;
                if (empty($userAccessibleAreaIds) || in_array($areaId, $userAccessibleAreaIds, true)) {
                    $q->whereHas('customer', fn($c) => $c->where('area_id', $areaId));
                } else {
                    $q->whereRaw('1 = 0');
                }
            }

            if ($request->filled('search')) {
                $search = trim($request->search);
                $q->where(function($sq) use ($search) {
                    $sq->where('invoice_number', 'like', "%{$search}%")
                       ->orWhere('notes', 'like', "%{$search}%")
                       ->orWhereHas('customer', function($cq) use ($search) {
                           $cq->where('name', 'like', "%{$search}%")
                              ->orWhere('phone', 'like', "%{$search}%")
                              ->orWhere('customer_code', 'like', "%{$search}%")
                              ->orWhereHas('reseller.user', function($ruq) use ($search) {
                                  $ruq->where('name', 'like', "%{$search}%")
                                      ->orWhere('phone', 'like', "%{$search}%");
                              });
                       });
                });
            }

            // Filter Tanggal
            if ($tabType === 'paid') {
                if ($request->filled('start_date') || $request->filled('end_date')) {
                    $q->whereHas('payments', function ($pq) use ($request) {
                        $pq->where('status', 'verified');
                        if ($request->filled('start_date')) {
                            $pq->whereDate('payment_date', '>=', $request->start_date);
                        }
                        if ($request->filled('end_date')) {
                            $pq->whereDate('payment_date', '<=', $request->end_date);
                        }
                    });
                }
                $q->where('status', 'paid');
            } elseif ($tabType === 'overdue') {
                if ($request->filled('start_date')) {
                    $q->whereDate('due_date', '>=', $request->start_date);
                }
                if ($request->filled('end_date')) {
                    $q->whereDate('due_date', '<=', $request->end_date);
                }
                $q->whereIn('status', ['unpaid', 'partial'])
                  ->where('due_date', '<', Carbon::today());
            } elseif ($tabType === 'partial') {
                if ($request->filled('start_date')) {
                    $q->whereDate('due_date', '>=', $request->start_date);
                }
                if ($request->filled('end_date')) {
                    $q->whereDate('due_date', '<=', $request->end_date);
                }
                $q->where('status', 'partial');
            } elseif ($tabType === 'promise') {
                if ($request->filled('start_date')) {
                    $q->whereDate('promise_date', '>=', $request->start_date);
                }
                if ($request->filled('end_date')) {
                    $q->whereDate('promise_date', '<=', $request->end_date);
                }
                $q->whereNotNull('promise_date')->whereIn('status', ['unpaid', 'partial']);
            } else { // unpaid
                if ($request->filled('start_date')) {
                    $q->whereDate('due_date', '>=', $request->start_date);
                }
                if ($request->filled('end_date')) {
                    $q->whereDate('due_date', '<=', $request->end_date);
                }
                $q->whereIn('status', ['unpaid', 'partial']);
            }

            return $q;
        };

        // Hitung statistik untuk kelima tab sesuai filter aktif
        $unpaidItems = $buildFilteredQuery('unpaid')->with('payments')->get(['id', 'amount', 'status']);
        $unpaidCount = $unpaidItems->count();
        $unpaidTotal = (float) $unpaidItems->sum(function($inv) {
            $paid = $inv->payments->where('status', 'verified')->sum('amount');
            return max(0, $inv->amount - $paid);
        });

        $partialItems = $buildFilteredQuery('partial')->with('payments')->get(['id', 'amount', 'status']);
        $partialCount = $partialItems->count();
        $partialTotal = (float) $partialItems->sum(function($inv) {
            $paid = $inv->payments->where('status', 'verified')->sum('amount');
            return max(0, $inv->amount - $paid);
        });

        $promiseItems = $buildFilteredQuery('promise')->with('payments')->get(['id', 'amount', 'status']);
        $promiseCount = $promiseItems->count();
        $promiseTotal = (float) $promiseItems->sum(function($inv) {
            $paid = $inv->payments->where('status', 'verified')->sum('amount');
            return max(0, $inv->amount - $paid);
        });

        $overdueItems = $buildFilteredQuery('overdue')->with('payments')->get(['id', 'amount', 'status']);
        $overdueCount = $overdueItems->count();
        $overdueTotal = (float) $overdueItems->sum(function($inv) {
            $paid = $inv->payments->where('status', 'verified')->sum('amount');
            return max(0, $inv->amount - $paid);
        });

        $paidItems = $buildFilteredQuery('paid')->with('payments')->get(['id', 'amount', 'status']);
        $paidCount = $paidItems->count();
        $paidTotal = (float) $paidItems->sum('amount');

        // Uang yang sudah diterima hari ini dari reseller
        $todayPaymentsQuery = Payment::whereDate('payment_date', Carbon::today())
            ->whereHas('invoice', fn($q) => $q->where('is_reseller_balance', true));

        if (!empty($userAccessibleAreaIds)) {
            $todayPaymentsQuery->whereHas('customer', fn($c) => $c->whereIn('area_id', $userAccessibleAreaIds));
        }

        if ($request->filled('area_id')) {
            $todayPaymentsQuery->whereHas('customer', fn($c) => $c->where('area_id', $request->area_id));
        }

        $todayVerifiedAmount = (float) (clone $todayPaymentsQuery)->where('status', 'verified')->sum('amount');
        $todayVerifiedCount = (clone $todayPaymentsQuery)->where('status', 'verified')->count();
        $todayPendingAmount = (float) (clone $todayPaymentsQuery)->where('status', 'pending')->sum('amount');
        $todayPendingCount = (clone $todayPaymentsQuery)->where('status', 'pending')->count();

        // Data Invoice dengan pagination
        $invoices = $buildFilteredQuery($activeTab)
            ->with(['customer.areaModel', 'customer.reseller.user', 'payments.collector'])
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(function ($invoice) {
                $verifiedPaid = $invoice->payments->where('status', 'verified')->sum('amount');
                $pendingPaid = $invoice->payments->where('status', 'pending')->sum('amount');
                
                return array_merge($invoice->toArray(), [
                    'remaining' => max(0, $invoice->amount - $verifiedPaid),
                    'total_paid' => $verifiedPaid,
                    'pending_amount' => $pendingPaid,
                    'effective_remaining' => max(0, $invoice->amount - $verifiedPaid - $pendingPaid)
                ]);
            });

        // Daftar Area untuk dropdown
        $areasQuery = Area::orderBy('name');
        if (!empty($userAccessibleAreaIds)) {
            $areasQuery->whereIn('id', $userAccessibleAreaIds);
        }
        $areas = $areasQuery->get(['id', 'name']);

        return Inertia::render('ResellerBilling/Index', [
            'invoices' => $invoices,
            'activeTab' => $activeTab,
            'areas' => $areas,
            'permissions' => [
                'can_direct_pay' => $isGlobalFinance,
                'can_rollback' => $isGlobalFinance,
                'can_delete' => $isGlobalFinance,
                'can_create_kasbon' => $isGlobalFinance || ($user && ($user->can('menu_reseller_requests') || $user->can('resellers_balance_approve'))),
            ],
            'filters' => [
                'tab' => $activeTab,
                'area_id' => $request->area_id ?? '',
                'start_date' => $request->start_date ?? '',
                'end_date' => $request->end_date ?? '',
                'search' => $request->search ?? '',
            ],
            'stats' => [
                'unpaid' => [
                    'total' => $unpaidTotal,
                    'count' => $unpaidCount,
                ],
                'partial' => [
                    'total' => $partialTotal,
                    'count' => $partialCount,
                ],
                'promise' => [
                    'total' => $promiseTotal,
                    'count' => $promiseCount,
                ],
                'overdue' => [
                    'total' => $overdueTotal,
                    'count' => $overdueCount,
                ],
                'paid' => [
                    'total' => $paidTotal,
                    'count' => $paidCount,
                ],
                'today' => [
                    'verified_amount' => $todayVerifiedAmount,
                    'verified_count' => $todayVerifiedCount,
                    'pending_amount' => $todayPendingAmount,
                    'pending_count' => $todayPendingCount,
                    'total_amount' => $todayVerifiedAmount + $todayPendingAmount,
                ],
            ]
        ]);
    }

    /**
     * Penagih menerima uang (Submit Pembayaran Pending / Direct untuk Admin & Keuangan)
     */
    public function collect(Request $request, Invoice $invoice)
    {
        $this->authorizeResellerInvoice($invoice, false);

        $validated = $request->validate([
            'amount' => 'required|numeric|min:1',
            'payment_date' => 'required|date',
            'payment_method' => 'required|in:cash,transfer',
            'notes' => 'nullable|string|max:500',
            'is_direct_payment' => 'nullable|boolean',
        ]);

        $requestedDirect = !empty($validated['is_direct_payment']);
        $isDirect = $requestedDirect && $this->isGlobalResellerFinance(auth()->user());
        if ($requestedDirect && !$isDirect) {
            return back()->with('error', 'Pembayaran langsung di kantor (bypass verifikasi) hanya diperbolehkan untuk Admin atau Keuangan.');
        }

        DB::beginTransaction();
        try {
            $lockedInvoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($lockedInvoice->status === 'paid') {
                DB::rollBack();
                return back()->with('error', 'Tagihan kasbon ini sudah berstatus lunas.');
            }

            $verifiedPaid = (float) $lockedInvoice->payments()->where('status', 'verified')->sum('amount');
            $pendingPaid = (float) $lockedInvoice->payments()->where('status', 'pending')->sum('amount');
            $effectiveRemaining = max(0, (float) $lockedInvoice->amount - $verifiedPaid - $pendingPaid);

            if ($effectiveRemaining <= 0) {
                DB::rollBack();
                return back()->with('error', 'Seluruh sisa tagihan sedang menunggu validasi atau sudah lunas.');
            }

            if ((float) $validated['amount'] > $effectiveRemaining) {
                DB::rollBack();
                $msg = 'Nominal melebihi sisa tagihan yang dapat diterima (Rp ' . number_format($effectiveRemaining, 0, ',', '.') . ').';
                if ($pendingPaid > 0) {
                    $msg .= ' Ada setoran pending sebesar Rp ' . number_format($pendingPaid, 0, ',', '.') . ' yang menunggu validasi.';
                }
                return back()->with('error', $msg);
            }

            $payment = Payment::create([
                'invoice_id' => $lockedInvoice->id,
                'customer_id' => $lockedInvoice->customer_id,
                'amount' => (int) round((float) $validated['amount']),
                'payment_method' => $validated['payment_method'],
                'payment_date' => $validated['payment_date'],
                'notes' => $validated['notes'] ?? null,
                'status' => $isDirect ? 'verified' : 'pending',
                'collected_by' => auth()->id(),
            ]);

            if ($isDirect) {
                $totalPaid = (float) $lockedInvoice->payments()->where('status', 'verified')->sum('amount');
                if ($totalPaid >= (float) $lockedInvoice->amount) {
                    $lockedInvoice->update(['status' => 'paid']);
                } elseif ($totalPaid > 0) {
                    $lockedInvoice->update(['status' => 'partial']);
                }
            }

            \App\Models\AuditLog::createLog(
                $isDirect ? 'Terima Pembayaran Kasbon Langsung' : 'Terima Setoran Kasbon Reseller',
                $lockedInvoice,
                null,
                ['payment_id' => $payment->id, 'amount' => $payment->amount, 'status' => $payment->status],
                "Penerimaan kasbon #{$lockedInvoice->invoice_number} sebesar Rp " . number_format($payment->amount, 0, ',', '.') . " ({$payment->payment_method}, {$payment->status}) oleh " . (auth()->user()?->name ?? 'Petugas')
            );

            DB::commit();

            if ($isDirect) {
                return back()->with('success', 'Pembayaran langsung di kantor sebesar Rp ' . number_format($payment->amount, 0, ',', '.') . ' berhasil diproses dan tagihan diperbarui.');
            }

            return back()->with('success', 'Penerimaan pembayaran sebesar Rp ' . number_format($payment->amount, 0, ',', '.') . ' berhasil dicatat. Menunggu pelunasan dari perusahaan.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal memproses pembayaran: ' . $e->getMessage());
        }
    }

    /**
     * Atur atau hapus tanggal Janji Bayar khusus Tagihan Kasbon Reseller
     * (tidak menyentuh status isolir internet/RADIUS dan tetap menjaga token Ref: REQ-xxx).
     */
    public function promise(Request $request, Invoice $invoice)
    {
        $this->authorizeResellerInvoice($invoice, false);

        if ($invoice->status === 'paid') {
            return back()->with('error', 'Tagihan kasbon yang sudah lunas tidak dapat diatur janji bayarnya.');
        }

        $validated = $request->validate([
            'promise_date' => 'nullable|date',
            'notes' => 'nullable|string|max:500',
        ]);

        $oldPromise = $invoice->promise_date ? $invoice->promise_date->format('Y-m-d') : null;
        $newPromise = !empty($validated['promise_date']) ? Carbon::parse($validated['promise_date'])->format('Y-m-d') : null;

        $updateData = ['promise_date' => $newPromise];
        if ($request->has('notes')) {
            $updateData['notes'] = $this->preserveRequestRefInNotes($invoice->notes, $validated['notes']);
        }

        $invoice->update($updateData);

        \App\Models\AuditLog::createLog(
            'Janji Bayar Kasbon Reseller',
            $invoice,
            $oldPromise,
            $newPromise,
            "Janji bayar kasbon #{$invoice->invoice_number} " . ($newPromise ? "diatur ke {$newPromise}" : 'dihapus') . ' oleh ' . (auth()->user()?->name ?? 'Petugas')
        );

        return back()->with(
            'success',
            $newPromise
                ? "Tanggal janji bayar kasbon #{$invoice->invoice_number} berhasil disimpan ({$newPromise})."
                : "Tanggal janji bayar kasbon #{$invoice->invoice_number} berhasil dihapus."
        );
    }

    /**
     * Rollback pembayaran tagihan kasbon reseller (hanya Admin / Keuangan, tanpa memicu isolir internet).
     */
    public function rollback(Request $request, Invoice $invoice)
    {
        $this->authorizeResellerInvoice($invoice, true);

        DB::beginTransaction();
        try {
            $lockedInvoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $oldStatus = $lockedInvoice->status;
            $paymentIds = $lockedInvoice->payments()->pluck('id');

            foreach ($paymentIds as $pid) {
                \App\Models\Incentive::where('reference_id', 'payment_' . $pid)
                    ->where('status', 'pending')
                    ->delete();
            }

            $lockedInvoice->payments()->delete();
            $lockedInvoice->update(['status' => 'unpaid']);

            \App\Models\AuditLog::createLog(
                'Rollback Pembayaran Kasbon Reseller',
                $lockedInvoice,
                $oldStatus,
                'unpaid',
                "Pembayaran kasbon #{$lockedInvoice->invoice_number} dibatalkan (rollback) oleh " . (auth()->user()?->name ?? 'Admin')
            );

            DB::commit();
            return back()->with('success', "Pembayaran kasbon #{$lockedInvoice->invoice_number} berhasil di-rollback. Status tagihan kembali belum lunas.");
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal memproses rollback pembayaran kasbon: ' . $e->getMessage());
        }
    }

    /**
     * Menu Pelunasan (Untuk Perusahaan/Admin)
     */
    public function settlements(Request $request)
    {
        $user = auth()->user();
        $userAccessibleAreaIds = [];
        if ($user && method_exists($user, 'accessibleAreas')) {
            $userAccessibleAreaIds = $user->accessibleAreas()->pluck('areas.id')->toArray();
        } elseif ($user && !empty($user->area_id)) {
            $userAccessibleAreaIds = [$user->area_id];
        }

        $activeTab = $request->get('tab', 'pending');
        
        $baseQuery = Payment::whereHas('invoice', function($q) {
            $q->where('is_reseller_balance', true);
        });

        $isGlobalFinance = $user && (
            $user->hasAnyRole(['super admin', 'admin', 'keuangan', 'finance', 'hrd & finance', 'hrd & keuangan', 'manager', 'management'])
            || str_contains(strtolower((string) ($user->role ?? '')), 'finance')
            || str_contains(strtolower((string) ($user->role ?? '')), 'keuangan')
            || $user->can('customer_settlements_approve')
        );

        if (!empty($userAccessibleAreaIds) && !$isGlobalFinance) {
            $baseQuery->whereHas('customer', fn($c) => $c->whereIn('area_id', $userAccessibleAreaIds));
        }

        if ($request->filled('area_id')) {
            $baseQuery->whereHas('customer', fn($c) => $c->where('area_id', $request->area_id));
        }

        $todayStr = now()->toDateString();
        $stats = [
            'pending_count' => (clone $baseQuery)->where('status', 'pending')->count(),
            'pending_amount' => (float) (clone $baseQuery)->where('status', 'pending')->sum('amount'),
            'today_verified_count' => (clone $baseQuery)->where('status', 'verified')->whereDate('updated_at', $todayStr)->count(),
            'today_verified_amount' => (float) (clone $baseQuery)->where('status', 'verified')->whereDate('updated_at', $todayStr)->sum('amount'),
            'month_verified_count' => (clone $baseQuery)->where('status', 'verified')->whereMonth('payment_date', now()->month)->whereYear('payment_date', now()->year)->count(),
            'month_verified_amount' => (float) (clone $baseQuery)->where('status', 'verified')->whereMonth('payment_date', now()->month)->whereYear('payment_date', now()->year)->sum('amount'),
            'total_verified_count' => (clone $baseQuery)->where('status', 'verified')->count(),
            'total_verified_amount' => (float) (clone $baseQuery)->where('status', 'verified')->sum('amount'),
        ];

        $query = Payment::with([
                'invoice.payments', 
                'customer.areaModel', 
                'customer.reseller.user', 
                'collector'
            ])
            ->whereHas('invoice', function($q) {
                $q->where('is_reseller_balance', true);
            });

        if (!empty($userAccessibleAreaIds) && !$isGlobalFinance) {
            $query->whereHas('customer', fn($c) => $c->whereIn('area_id', $userAccessibleAreaIds));
        }

        if ($request->filled('area_id')) {
            $query->whereHas('customer', fn($c) => $c->where('area_id', $request->area_id));
        }

        if ($activeTab === 'verified') {
            $query->where('status', 'verified');
        } else {
            $query->where('status', 'pending');
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->whereHas('customer', function($cq) use ($search) {
                    $cq->where('name', 'like', "%{$search}%")
                       ->orWhere('phone', 'like', "%{$search}%")
                       ->orWhere('customer_code', 'like', "%{$search}%")
                       ->orWhereHas('reseller.user', function($ruq) use ($search) {
                           $ruq->where('name', 'like', "%{$search}%")
                               ->orWhere('phone', 'like', "%{$search}%");
                       });
                })->orWhereHas('invoice', function($iq) use ($search) {
                    $iq->where('invoice_number', 'like', "%{$search}%")
                       ->orWhere('notes', 'like', "%{$search}%");
                })->orWhereHas('collector', function($colq) use ($search) {
                    $colq->where('name', 'like', "%{$search}%");
                })->orWhere('notes', 'like', "%{$search}%")
                  ->orWhere('reference_number', 'like', "%{$search}%");
            });
        }

        // Filter Petugas Penagih
        if ($request->filled('collector_id')) {
            $query->where('collected_by', $request->collector_id);
        }

        // Filter Metode Pembayaran
        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }

        if ($request->filled('start_date')) {
            $query->whereDate('payment_date', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('payment_date', '<=', $request->end_date);
        }
            
        $payments = $query->latest('id')->paginate(15)
            ->withQueryString()
            ->through(function ($payment) {
                if ($payment->invoice) {
                    $verifiedPaid = (float) $payment->invoice->payments->where('status', 'verified')->sum('amount');
                    $pendingPaid = (float) $payment->invoice->payments->where('status', 'pending')->sum('amount');
                    
                    $payment->invoice->setAttribute('remaining', max(0, (float)$payment->invoice->amount - $verifiedPaid));
                    $payment->invoice->setAttribute('total_paid', $verifiedPaid);
                    $payment->invoice->setAttribute('pending_amount', $pendingPaid);
                    $payment->invoice->setAttribute('effective_remaining', max(0, (float)$payment->invoice->amount - $verifiedPaid - $pendingPaid));
                }

                $resellerName = $payment->customer?->name 
                    ?? $payment->invoice?->customer?->name 
                    ?? $payment->customer?->reseller?->user?->name 
                    ?? $payment->invoice?->customer?->reseller?->user?->name;

                $resellerPhone = $payment->customer?->phone 
                    ?? $payment->invoice?->customer?->phone 
                    ?? $payment->customer?->reseller?->user?->phone 
                    ?? $payment->invoice?->customer?->reseller?->user?->phone;

                $resellerCode = $payment->customer?->customer_code
                    ?? $payment->invoice?->customer?->customer_code
                    ?? ('MITRA-' . ($payment->customer_id ?? $payment->id));

                $payment->setAttribute('reseller_name', $resellerName ?: ('Reseller #' . ($payment->customer_id ?? 'Unknown')));
                $payment->setAttribute('reseller_phone', $resellerPhone ?: '-');
                $payment->setAttribute('reseller_code', $resellerCode);

                return $payment;
            });

        // Daftar penagih untuk opsi filter
        $collectors = \App\Models\User::forAssignment()
            ->where('is_active', true)
            ->where(function($q) {
                $q->whereHas('roles', fn($rq) => $rq->whereIn('name', ['penagih', 'admin', 'super admin', 'biller', 'teknisi', 'teknisi-2']))
                  ->orWhereIn('id', Payment::select('collected_by')->whereNotNull('collected_by'));
            })
            ->orderBy('name')
            ->get(['id', 'name']);

        $areasQuery = Area::orderBy('name');
        if (!empty($userAccessibleAreaIds)) {
            $areasQuery->whereIn('id', $userAccessibleAreaIds);
        }
        $areas = $areasQuery->get(['id', 'name']);

        return Inertia::render('ResellerBilling/Settlements', [
            'payments' => $payments,
            'activeTab' => $activeTab,
            'stats' => $stats,
            'filters' => $request->only(['search', 'collector_id', 'payment_method', 'start_date', 'end_date', 'tab', 'area_id']),
            'collectors' => $collectors,
            'areas' => $areas,
        ]);
    }

    /**
     * Perusahaan menyetujui / melunasi pembayaran
     */
    public function approve(Request $request, Payment $payment)
    {
        $payment->loadMissing(['invoice', 'collector']);
        if (!$payment->invoice || !$payment->invoice->is_reseller_balance) {
            abort(404, 'Pembayaran ini bukan setoran kasbon reseller.');
        }

        DB::beginTransaction();
        try {
            $lockedPayment = Payment::with(['invoice', 'collector'])->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->status !== 'pending') {
                DB::rollBack();
                return back()->with('error', 'Pembayaran ini sudah tidak berstatus pending.');
            }

            $lockedPayment->update([
                'status' => 'verified',
            ]);

            $invoice = $lockedPayment->invoice
                ? Invoice::whereKey($lockedPayment->invoice->id)->lockForUpdate()->first()
                : null;

            if ($invoice) {
                $totalPaid = (float) $invoice->payments()->where('status', 'verified')->sum('amount');

                if ($totalPaid >= (float) $invoice->amount) {
                    $invoice->update(['status' => 'paid']);
                } elseif ($totalPaid > 0) {
                    $invoice->update(['status' => 'partial']);
                }
            }

            // AUTO INCENTIVE GENERATION (idempoten agar tidak pernah duplikat)
            $collectorId = $lockedPayment->collected_by ?? $lockedPayment->collector?->id;
            $refId = 'payment_' . $lockedPayment->id;
            if ($lockedPayment->collector && $lockedPayment->collector->incentive_rate > 0 && $collectorId
                && !\App\Models\Incentive::where('reference_id', $refId)->exists()) {
                \App\Models\Incentive::create([
                    'user_id' => $collectorId,
                    'amount' => $lockedPayment->collector->incentive_rate,
                    'type' => 'auto',
                    'description' => 'Insentif penagihan Reseller Invoice: ' . ($invoice ? $invoice->invoice_number : ('#' . $lockedPayment->id)),
                    'reference_id' => $refId,
                    'incentive_date' => now(),
                    'status' => 'pending',
                ]);
            }

            \App\Models\AuditLog::createLog(
                'Setujui Pelunasan Kasbon Reseller',
                $lockedPayment,
                'pending',
                'verified',
                "Setoran kasbon reseller #" . ($invoice?->invoice_number ?? $lockedPayment->id) . " sebesar Rp " . number_format($lockedPayment->amount, 0, ',', '.') . " disetujui oleh " . (auth()->user()?->name ?? 'Admin')
            );

            DB::commit();
            return back()->with('success', 'Pelunasan setoran sebesar Rp ' . number_format($lockedPayment->amount, 0, ',', '.') . ' berhasil disetujui. Saldo tagihan telah berkurang.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal memproses pelunasan: ' . $e->getMessage());
        }
    }

    /**
     * Admin membatalkan setoran reseller
     */
    public function cancel(Request $request, Payment $payment)
    {
        $payment->loadMissing('invoice');
        if (!$payment->invoice || !$payment->invoice->is_reseller_balance) {
            abort(404, 'Pembayaran ini bukan setoran kasbon reseller.');
        }

        DB::beginTransaction();
        try {
            $lockedPayment = Payment::with('invoice')->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $invoice = $lockedPayment->invoice
                ? Invoice::whereKey($lockedPayment->invoice->id)->lockForUpdate()->first()
                : null;
            $amount = $lockedPayment->amount;

            \App\Models\Incentive::where('reference_id', 'payment_' . $lockedPayment->id)
                ->where('status', 'pending')
                ->delete();

            $isVerified = ($lockedPayment->status === 'verified');
            $lockedPayment->delete();

            if ($isVerified && $invoice) {
                $totalPaid = (float) $invoice->payments()->where('status', 'verified')->sum('amount');
                if ($totalPaid >= (float) $invoice->amount) {
                    $invoice->update(['status' => 'paid']);
                } elseif ($totalPaid > 0) {
                    $invoice->update(['status' => 'partial']);
                } else {
                    $invoice->update(['status' => 'unpaid']);
                }
            }

            \App\Models\AuditLog::createLog(
                'Batalkan Setoran Kasbon Reseller',
                $invoice ?? $lockedPayment,
                $isVerified ? 'verified' : 'pending',
                'cancelled',
                "Setoran kasbon reseller sebesar Rp " . number_format($amount, 0, ',', '.') . " dibatalkan oleh " . (auth()->user()?->name ?? 'Admin')
            );

            DB::commit();
            return back()->with('success', 'Setoran penagih reseller sebesar Rp ' . number_format($amount, 0, ',', '.') . ' berhasil dibatalkan.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal membatalkan setoran: ' . $e->getMessage());
        }
    }

    /**
     * Hapus Tagihan Kasbon Reseller (khusus Admin / Keuangan)
     */
    public function destroy(Request $request, Invoice $invoice)
    {
        $this->authorizeResellerInvoice($invoice, true);

        DB::beginTransaction();
        try {
            $lockedInvoice = Invoice::with('payments')->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $adjustBalance = filter_var($request->input('adjust_balance', false), FILTER_VALIDATE_BOOLEAN);

            // 1. Validasi saldo reseller TERLEBIH DAHULU sebelum menghapus pembayaran apa pun
            $reseller = null;
            if ($adjustBalance && $lockedInvoice->customer_id) {
                $reseller = \App\Models\Reseller::where('customer_id', $lockedInvoice->customer_id)
                    ->lockForUpdate()
                    ->first();

                if ($reseller && (float) $reseller->balance < (float) $lockedInvoice->amount) {
                    DB::rollBack();
                    return back()->with(
                        'error',
                        'Tidak dapat menarik saldo: Saldo reseller saat ini (Rp ' . number_format($reseller->balance, 0, ',', '.') . ') lebih kecil dari nominal kasbon (Rp ' . number_format($lockedInvoice->amount, 0, ',', '.') . '). Kurang Rp ' . number_format($lockedInvoice->amount - $reseller->balance, 0, ',', '.') . '.'
                    );
                }
            }

            // 2. Jika ada pembayaran atau cicilan terkait, hapus record dan insentifnya
            if ($lockedInvoice->payments->isNotEmpty()) {
                foreach ($lockedInvoice->payments as $payment) {
                    \App\Models\Incentive::where('reference_id', 'payment_' . $payment->id)->delete();
                }
                $lockedInvoice->payments()->delete();
            }

            // 3. Jika dipilih tarik saldo reseller
            if ($adjustBalance && $reseller) {
                $reseller->balance -= $lockedInvoice->amount;
                $reseller->save();

                if (preg_match('/\b(?:REQ|TOPUP)-(\d+)\b/', $lockedInvoice->notes ?? '', $matches)) {
                    $reqId = (int) $matches[1];
                    \App\Models\ResellerTransaction::where('reseller_id', $reseller->id)
                        ->where(function ($q) use ($reqId) {
                            $q->where('reference_id', 'TOPUP-' . $reqId)
                              ->orWhere('reference_id', 'REQ-' . $reqId);
                        })->delete();

                    \App\Models\ResellerBalanceRequest::where('id', $reqId)->update([
                        'status' => 'rejected',
                        'notes' => trim(($lockedInvoice->notes ?? '') . ' [Tagihan Kasbon Dihapus]'),
                    ]);
                }
            }

            $invoiceNumber = $lockedInvoice->invoice_number;
            $invoiceAmount = $lockedInvoice->amount;
            $lockedInvoice->delete();

            \App\Models\AuditLog::createLog(
                'Hapus Tagihan Kasbon Reseller',
                'Invoice',
                ['invoice_number' => $invoiceNumber, 'amount' => $invoiceAmount, 'adjust_balance' => $adjustBalance],
                null,
                "Tagihan kasbon #{$invoiceNumber} (Rp " . number_format($invoiceAmount, 0, ',', '.') . ") dihapus oleh " . (auth()->user()?->name ?? 'Admin') . ($adjustBalance ? ' [Saldo Reseller Ditarik]' : '')
            );

            DB::commit();
            return back()->with('success', "Tagihan kasbon #{$invoiceNumber} berhasil dihapus" . ($adjustBalance ? ' dan saldo reseller telah disesuaikan.' : '.'));
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal menghapus tagihan kasbon: ' . $e->getMessage());
        }
    }
}
