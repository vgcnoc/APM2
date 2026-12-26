<?php

namespace App\Http\Controllers;

use App\Models\ResellerBalanceRequest;
use App\Models\ResellerTransaction;
use App\Models\Reseller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use App\Models\Invoice;
use Carbon\Carbon;

class ResellerBalanceRequestController extends Controller
{
    private function assertResellerInCurrentCompany(Reseller $reseller): void
    {
        $activeCompanyId = \App\Models\Role::resolveActiveCompanyId();
        $resellerCompanyId = (int) ($reseller->company_id ?: ($reseller->customer?->company_id ?: ($reseller->user?->company_id ?: 1)));
        if ($resellerCompanyId !== $activeCompanyId) {
            abort(403, 'Data reseller ini tidak termasuk dalam perusahaan yang sedang aktif.');
        }
    }

    /**
     * Ambil invoice kasbon/saldo reseller yang benar-benar cocok dengan ID request tertentu
     * (menghindari false-match substring seperti REQ-1 mengenai REQ-10/REQ-11).
     */
    private function findLinkedInvoices(int|string $requestId): \Illuminate\Support\Collection
    {
        $idStr = (string) (int) $requestId;
        return Invoice::where('is_reseller_balance', true)
            ->where('notes', 'like', "%REQ-{$idStr}%")
            ->get()
            ->filter(fn (Invoice $inv) => (bool) preg_match('/\bREQ-' . preg_quote($idStr, '/') . '\b/', (string) ($inv->notes ?? '')))
            ->values();
    }

    public function index(Request $request)
    {
        $tab = $request->input('tab', 'transactions');

        // 1. Transactions Query (Mutasi Saldo)
        $txQuery = ResellerTransaction::whereHas('reseller')
            ->with(['reseller.customer', 'reseller.user', 'creator:id,name,role'])
            ->latest('id');

        if ($request->filled('reseller_id')) {
            $txQuery->where('reseller_id', $request->reseller_id);
        }

        if ($request->filled('type') && in_array($request->type, ['credit', 'debit'])) {
            $txQuery->where('type', $request->type);
        }

        if ($request->filled('search')) {
            $search = trim($request->search);
            $txQuery->where(function($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                  ->orWhere('reference_id', 'like', "%{$search}%")
                  ->orWhere('amount', 'like', "%{$search}%")
                  ->orWhereHas('reseller.customer', function($cq) use ($search) {
                      $cq->where('name', 'like', "%{$search}%")
                        ->orWhere('customer_code', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                  })
                  ->orWhereHas('reseller.user', function($uq) use ($search) {
                      $uq->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                  })
                  ->orWhereHas('creator', function($crq) use ($search) {
                      $crq->where('name', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('start_date')) {
            $txQuery->whereDate('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $txQuery->whereDate('created_at', '<=', $request->end_date);
        }

        $transactions = $txQuery->paginate(15, ['*'], 'tx_page')->withQueryString();

        // 2. Requests Query (Permintaan Saldo / Topup)
        $reqQuery = ResellerBalanceRequest::whereHas('reseller')
            ->with(['reseller.customer', 'reseller.user', 'creator:id,name,role', 'approver:id,name,role'])
            ->latest('id');

        if ($request->filled('reseller_id')) {
            $reqQuery->where('reseller_id', $request->reseller_id);
        }

        if ($request->filled('status') && in_array($request->status, ['pending', 'approved', 'rejected', 'paid'])) {
            $reqQuery->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = trim($request->search);
            $reqQuery->where(function($q) use ($search) {
                $q->where('notes', 'like', "%{$search}%")
                  ->orWhere('payment_method', 'like', "%{$search}%")
                  ->orWhere('id', 'like', "%{$search}%")
                  ->orWhere('amount', 'like', "%{$search}%")
                  ->orWhereHas('reseller.customer', function($cq) use ($search) {
                      $cq->where('name', 'like', "%{$search}%")
                        ->orWhere('customer_code', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                  })
                  ->orWhereHas('reseller.user', function($uq) use ($search) {
                      $uq->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                  })
                  ->orWhereHas('creator', function($crq) use ($search) {
                      $crq->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('approver', function($apq) use ($search) {
                      $apq->where('name', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('start_date')) {
            $reqQuery->whereDate('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $reqQuery->whereDate('created_at', '<=', $request->end_date);
        }

        $requests = $reqQuery->paginate(15, ['*'], 'req_page')->withQueryString();

        // 3. Resellers List (for filter & modal)
        $resellers = Reseller::with(['customer', 'user'])->get()->map(function($res) {
            $name = $res->customer?->name ?? $res->user?->name ?? ($res->outlet_name ?: ('Reseller #' . $res->id));
            if (!empty($res->outlet_name) && $res->outlet_name !== $name) {
                $name .= ' (' . $res->outlet_name . ')';
            }
            $code = $res->customer?->customer_code ?? $res->user?->email ?? ('ID:' . $res->id);
            $phone = $res->customer?->phone ?? $res->user?->phone ?? '-';
            $partnerType = \App\Support\ResellerDepositPolicy::resolvePartnerType($res);
            $partnerLabel = \App\Support\ResellerDepositPolicy::getLabel($partnerType);
            $partnerMinDeposit = \App\Support\ResellerDepositPolicy::getEffectiveTopUpMin($res);
            $masterDepositMeta = \App\Support\ResellerDepositPolicy::getMasterBillerDepositMeta($res);
            return [
                'id' => $res->id,
                'name' => $name,
                'code' => $code,
                'phone' => $phone,
                'balance' => (float)$res->balance,
                'tier' => $res->tier,
                'is_master' => $res->isMaster(),
                'partner_type' => $partnerType,
                'partner_label' => $partnerLabel,
                'min_deposit' => $partnerMinDeposit,
                'master_deposit_meta' => $masterDepositMeta,
                'presets' => \App\Support\ResellerDepositPolicy::getPresetAmounts($res->isMaster(), $partnerMinDeposit),
                'is_active' => (bool)$res->is_active,
                'status' => $res->status,
                'has_customer' => !empty($res->customer_id),
            ];
        });

        // 4. KPI Stats
        $stats = [
            'total_resellers' => Reseller::count(),
            'total_saldo_beredar' => (float)Reseller::sum('balance'),
            'total_credit' => (float)ResellerTransaction::whereHas('reseller')->where('type', 'credit')->sum('amount'),
            'total_debit' => (float)ResellerTransaction::whereHas('reseller')->where('type', 'debit')->sum('amount'),
            'pending_requests_count' => ResellerBalanceRequest::whereHas('reseller')->where('status', 'pending')->count(),
            'pending_requests_amount' => (float)ResellerBalanceRequest::whereHas('reseller')->where('status', 'pending')->sum('amount'),
            'total_requests_count' => ResellerBalanceRequest::whereHas('reseller')->count(),
            'total_requests_amount' => (float)ResellerBalanceRequest::whereHas('reseller')->sum('amount'),
        ];

        $partnerTypes = \App\Support\ResellerDepositPolicy::getAllTypesConfig();
        $resellerMinDeposit = \App\Support\ResellerDepositPolicy::getResellerMinDeposit();
        $billerMinDeposit = \App\Support\ResellerDepositPolicy::getMasterBillerMinDeposit();
        $masterBillerRepeatMinDeposit = \App\Support\ResellerDepositPolicy::getMasterBillerRepeatMinDeposit();

        return Inertia::render('ResellerRequests/Index', [
            'transactions' => $transactions,
            'requests' => $requests,
            'resellers' => $resellers,
            'stats' => $stats,
            'deposit_policy' => [
                'reseller_min_deposit' => $resellerMinDeposit,
                'biller_min_deposit' => $billerMinDeposit,
                'master_biller_repeat_min_deposit' => $masterBillerRepeatMinDeposit,
                'regular_presets' => \App\Support\ResellerDepositPolicy::getPresetAmounts(false, $resellerMinDeposit),
                'master_presets' => \App\Support\ResellerDepositPolicy::getPresetAmounts(true, $billerMinDeposit),
                'master_repeat_presets' => \App\Support\ResellerDepositPolicy::getPresetAmounts(true, $masterBillerRepeatMinDeposit),
                'partner_types' => $partnerTypes,
            ],
            'filters' => $request->only(['tab', 'search', 'reseller_id', 'type', 'status', 'start_date', 'end_date'])
        ]);
    }

    private function authorizeBalanceManage(string $message = 'Anda tidak memiliki hak akses untuk mengelola saldo atau transaksi reseller.'): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(401);
        }
        $role = strtolower(trim((string) ($user->role ?? '')));
        if ($user->isAdmin()
            || in_array($role, ['admin', 'super admin', 'superadmin', 'finance'], true)
            || $user->can('resellers_balance_approve')
        ) {
            return;
        }
        abort(403, $message);
    }

    public function store(Request $request)
    {
        $this->authorizeBalanceManage('Anda tidak memiliki hak akses untuk mengisi saldo reseller.');

        $isKasbonReq = $request->input('payment_method') === 'kasbon';
        $validated = $request->validate([
            'reseller_id' => 'required|exists:resellers,id',
            'amount' => 'required|numeric|min:1000',
            'payment_method' => 'required|in:transfer,kasbon,cash',
            'order_date' => 'required|date',
            'due_date' => ($isKasbonReq ? 'required' : 'nullable') . '|date|after_or_equal:order_date',
            'notes' => 'nullable|string',
        ], [
            'order_date.required' => 'Tanggal order wajib diisi.',
            'order_date.date' => 'Format tanggal order tidak valid.',
            'due_date.required' => 'Tanggal jatuh tempo wajib diisi untuk metode Kasbon.',
            'due_date.date' => 'Format tanggal jatuh tempo tidak valid.',
            'due_date.after_or_equal' => 'Tanggal jatuh tempo tidak boleh lebih awal dari tanggal order.',
        ]);

        DB::beginTransaction();
        try {
            $reseller = Reseller::with(['customer', 'user'])->whereKey($validated['reseller_id'])->lockForUpdate()->firstOrFail();
            $this->assertResellerInCurrentCompany($reseller);
            $customer = $reseller->customer;

            $minDeposit = \App\Support\ResellerDepositPolicy::getEffectiveTopUpMin($reseller);
            if ((float) $validated['amount'] < $minDeposit) {
                DB::rollBack();
                $msg = \App\Support\ResellerDepositPolicy::buildBelowMinMessage($reseller);
                return back()->withErrors(['amount' => $msg])->with('error', $msg);
            }

            $tz = config('app.timezone', 'Asia/Jakarta');
            $now = Carbon::now($tz);
            $isKasbon = $validated['payment_method'] === 'kasbon';
            $orderDate = Carbon::parse($validated['order_date'], $tz);
            $dueDate = !empty($validated['due_date'])
                ? Carbon::parse($validated['due_date'], $tz)
                : ($isKasbon ? $orderDate->copy()->addDay() : $orderDate->copy());
            $orderDateTime = $orderDate->copy()->setTimeFrom($now);

            $actorName = trim((string) (auth()->user()?->name ?: 'Admin'));

            $balanceRequest = new ResellerBalanceRequest([
                'company_id' => $reseller->company_id ?: ($customer?->company_id ?: ($reseller->user?->company_id ?: 1)),
                'reseller_id' => $reseller->id,
                'amount' => $validated['amount'],
                'payment_method' => $validated['payment_method'],
                'order_date' => $orderDate->toDateString(),
                'due_date' => $dueDate->toDateString(),
                'notes' => $validated['notes'] ?? null,
                'status' => 'approved',
                'created_by' => auth()->id(),
                'approved_by' => auth()->id(),
            ]);
            $balanceRequest->created_at = $orderDateTime;
            $balanceRequest->updated_at = $now;
            $balanceRequest->save();

            $reseller->balance += $validated['amount'];
            $reseller->save();

            $tx = new ResellerTransaction([
                'company_id' => $reseller->company_id ?: ($customer?->company_id ?: ($reseller->user?->company_id ?: 1)),
                'reseller_id' => $reseller->id,
                'created_by' => auth()->id(),
                'type' => 'credit',
                'amount' => $validated['amount'],
                'description' => 'Penambahan Saldo (' . ucfirst($validated['payment_method']) . ') oleh ' . $actorName . (!empty($validated['notes']) ? ' - ' . $validated['notes'] : ''),
                'reference_id' => 'TOPUP-' . $balanceRequest->id,
            ]);
            $tx->created_at = $orderDateTime;
            $tx->updated_at = $now;
            $tx->save();

            // Buat invoice pencatatan keuangan (mendukung mitra mandiri tanpa customer_id maupun reseller pelanggan)
            $invoice = Invoice::create([
                'company_id' => $reseller->company_id ?: ($customer?->company_id ?: ($reseller->user?->company_id ?: 1)),
                'customer_id' => $customer?->id,
                'reseller_id' => $reseller->id,
                'amount' => $validated['amount'],
                'status' => $isKasbon ? 'unpaid' : 'paid',
                'issued_date' => $orderDate->toDateString(),
                'due_date' => $dueDate->toDateString(),
                'period_month' => (int) $orderDate->format('n'),
                'period_year' => (int) $orderDate->format('Y'),
                'is_reseller_balance' => true,
                'notes' => ($isKasbon ? 'Kasbon' : 'Pembelian') . ' Saldo Reseller oleh ' . $actorName . '. Ref: REQ-' . $balanceRequest->id,
            ]);

            // Jika cash atau transfer, langsung buatkan record pembayaran (Lunas)
            if (!$isKasbon) {
                $invoice->payments()->create([
                    'company_id' => $invoice->company_id,
                    'customer_id' => $customer?->id,
                    'payment_date' => $orderDateTime,
                    'amount' => $validated['amount'],
                    'payment_method' => $validated['payment_method'] === 'transfer' ? 'transfer' : 'cash',
                    'notes' => 'Pembayaran Langsung oleh ' . $actorName . ' (' . $validated['payment_method'] . ')',
                    'status' => 'verified',
                    'collected_by' => auth()->id(),
                ]);
            }

            DB::commit();
            \App\Support\ResellerDepositPolicy::invalidateInertiaResellerMetaCache();
            return back()->with('success', 'Saldo reseller berhasil ditambahkan sebesar Rp ' . number_format($validated['amount'], 0, ',', '.') . ($isKasbon ? ' (Order: ' . $orderDate->format('d/m/Y') . ', Jatuh Tempo: ' . $dueDate->format('d/m/Y') . ') dan invoice kasbon telah dibuat.' : ' (Tanggal Order: ' . $orderDate->format('d/m/Y') . ').'));
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal menambah saldo: ' . $e->getMessage());
        }
    }

    public function approve(Request $request, ResellerBalanceRequest $balanceRequest)
    {
        $this->authorizeBalanceManage('Anda tidak memiliki hak akses untuk menyetujui permintaan saldo reseller.');

        if ($balanceRequest->status !== 'pending') {
            return back()->with('error', 'Hanya permintaan berstatus pending yang bisa disetujui.');
        }

        DB::beginTransaction();
        try {
            $lockedRequest = ResellerBalanceRequest::with(['reseller.customer'])->whereKey($balanceRequest->id)->lockForUpdate()->firstOrFail();
            if ($lockedRequest->status !== 'pending') {
                DB::rollBack();
                return back()->with('error', 'Hanya permintaan berstatus pending yang bisa disetujui.');
            }

            $reseller = Reseller::with(['customer', 'user'])->whereKey($lockedRequest->reseller_id)->lockForUpdate()->firstOrFail();
            $this->assertResellerInCurrentCompany($reseller);
            $customer = $reseller->customer;

            $actorName = trim((string) (auth()->user()?->name ?: 'Admin'));

            $lockedRequest->update([
                'status' => 'approved',
                'approved_by' => auth()->id(),
            ]);

            $reseller->balance += $lockedRequest->amount;
            $reseller->save();

            ResellerTransaction::create([
                'company_id' => $reseller->company_id ?: ($customer?->company_id ?: ($reseller->user?->company_id ?: 1)),
                'reseller_id' => $reseller->id,
                'created_by' => auth()->id(),
                'type' => 'credit',
                'amount' => $lockedRequest->amount,
                'description' => 'Persetujuan Permintaan Saldo (' . ucfirst($lockedRequest->payment_method) . ') oleh ' . $actorName . ($lockedRequest->notes ? ' - ' . $lockedRequest->notes : ''),
                'reference_id' => 'REQ-' . $lockedRequest->id,
            ]);

            $isKasbon = $lockedRequest->payment_method === 'kasbon';
            $orderDate = $lockedRequest->order_date
                ? Carbon::parse($lockedRequest->order_date)
                : Carbon::now();
            $dueDate = $lockedRequest->due_date
                ? Carbon::parse($lockedRequest->due_date)
                : ($isKasbon ? $orderDate->copy()->addDay() : $orderDate->copy());

            $invoice = Invoice::create([
                'company_id' => $reseller->company_id ?: ($customer?->company_id ?: ($reseller->user?->company_id ?: 1)),
                'customer_id' => $customer?->id,
                'reseller_id' => $reseller->id,
                'amount' => $lockedRequest->amount,
                'status' => $isKasbon ? 'unpaid' : 'paid',
                'issued_date' => $orderDate->toDateString(),
                'due_date' => $dueDate->toDateString(),
                'period_month' => (int) $orderDate->format('n'),
                'period_year' => (int) $orderDate->format('Y'),
                'is_reseller_balance' => true,
                'notes' => ($isKasbon ? 'Kasbon' : 'Pembelian') . ' Saldo Reseller (Disetujui oleh ' . $actorName . '). Ref: REQ-' . $lockedRequest->id,
            ]);

            if (!$isKasbon) {
                $invoice->payments()->create([
                    'company_id' => $invoice->company_id,
                    'customer_id' => $customer?->id,
                    'payment_date' => Carbon::now(),
                    'amount' => $lockedRequest->amount,
                    'payment_method' => $lockedRequest->payment_method === 'transfer' ? 'transfer' : 'cash',
                    'notes' => 'Disetujui oleh ' . $actorName . ' (' . $lockedRequest->payment_method . ')',
                    'status' => 'verified',
                    'collected_by' => auth()->id(),
                ]);
            }

            DB::commit();
            \App\Support\ResellerDepositPolicy::invalidateInertiaResellerMetaCache();
            return back()->with('success', 'Permintaan saldo disetujui. Saldo reseller bertambah Rp ' . number_format($lockedRequest->amount, 0, ',', '.') . '.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal menyetujui: ' . $e->getMessage());
        }
    }

    public function update(Request $request, ResellerBalanceRequest $balanceRequest)
    {
        $this->authorizeBalanceManage('Anda tidak memiliki hak akses untuk mengoreksi permintaan saldo reseller.');

        $validated = $request->validate([
            'amount' => 'required|numeric|min:1000',
            'payment_method' => 'nullable|in:transfer,kasbon,cash',
            'notes' => 'nullable|string',
            'reason' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            $balanceRequest = ResellerBalanceRequest::lockForUpdate()->findOrFail($balanceRequest->id);
            $newAmount = (float) $validated['amount'];
            $oldAmount = (float) $balanceRequest->amount;
            $diff = $newAmount - $oldAmount;
            $reseller = Reseller::withoutGlobalScopes()->with(['customer', 'user'])->lockForUpdate()->findOrFail($balanceRequest->reseller_id);
            $this->assertResellerInCurrentCompany($reseller);

            $minDeposit = \App\Support\ResellerDepositPolicy::getEffectiveTopUpMin($reseller, null, $balanceRequest->id);
            if ($newAmount < $minDeposit) {
                DB::rollBack();
                $msg = \App\Support\ResellerDepositPolicy::buildBelowMinMessage($reseller, null, $balanceRequest->id, true);
                return back()->withErrors(['amount' => $msg])->with('error', $msg);
            }

            if ($balanceRequest->status === 'approved') {
                if ($diff < 0 && ($reseller->balance + $diff) < 0) {
                    $kurang = abs($reseller->balance + $diff);
                    DB::rollBack();
                    return back()->with('error', 'Tidak dapat mengurangi nominal: Saldo reseller saat ini (Rp ' . number_format($reseller->balance, 0, ',', '.') . ') tidak mencukupi untuk pengurangan (Rp ' . number_format(abs($diff), 0, ',', '.') . '). Kurang Rp ' . number_format($kurang, 0, ',', '.') . '.');
                }

                $reseller->balance += $diff;
                $reseller->save();

                $koreksiNote = " [Koreksi dari Rp " . number_format($oldAmount, 0, ',', '.') . " ke Rp " . number_format($newAmount, 0, ',', '.') . ($validated['reason'] ? ": {$validated['reason']}" : "") . "]";

                // Update transaksi mutasi terkait
                $tx = ResellerTransaction::where('reseller_id', $reseller->id)
                    ->where(function($q) use ($balanceRequest) {
                        $q->where('reference_id', 'TOPUP-' . $balanceRequest->id)
                          ->orWhere('reference_id', 'REQ-' . $balanceRequest->id);
                    })->first();

                if ($tx) {
                    $tx->amount = $newAmount;
                    $cleanDesc = preg_replace('/ \[Koreksi.*?\]/', '', $tx->description);
                    $tx->description = $cleanDesc . $koreksiNote;
                    $tx->save();
                } else {
                    $actorName = trim((string) (auth()->user()?->name ?: 'Admin'));
                    ResellerTransaction::create([
                        'company_id' => $reseller->company_id ?: 1,
                        'reseller_id' => $reseller->id,
                        'created_by' => auth()->id(),
                        'type' => 'credit',
                        'amount' => $newAmount,
                        'description' => 'Penambahan Saldo (' . ucfirst($balanceRequest->payment_method) . ') oleh ' . $actorName . $koreksiNote,
                        'reference_id' => 'TOPUP-' . $balanceRequest->id,
                    ]);
                }

                // Update invoice & payment terkait secara exact; simpan payment via model terlebih dulu agar status invoice tidak macet di partial
                $this->findLinkedInvoices($balanceRequest->id)
                    ->each(function ($inv) use ($newAmount, $balanceRequest) {
                        if ($balanceRequest->payment_method !== 'kasbon') {
                            $inv->payments()->get()->each(function ($p) use ($newAmount) {
                                $p->update(['amount' => $newAmount]);
                            });
                        }
                        $inv->amount = $newAmount;
                        $inv->save();
                    });
            }

            $updateData = ['amount' => $newAmount];
            // Metode pembayaran hanya boleh diubah pada permintaan yang masih pending.
            // Untuk yang sudah disetujui, perubahan metode akan membuat status invoice/pembayaran tidak konsisten.
            if (!empty($validated['payment_method']) && $balanceRequest->status === 'pending') {
                $updateData['payment_method'] = $validated['payment_method'];
            }
            if (isset($validated['notes'])) {
                $updateData['notes'] = $validated['notes'];
            }
            if (!empty($validated['reason'])) {
                $updateData['notes'] = trim(($updateData['notes'] ?? $balanceRequest->notes ?? '') . " [Koreksi: {$validated['reason']}]");
            }
            $balanceRequest->update($updateData);

            DB::commit();
            \App\Support\ResellerDepositPolicy::invalidateInertiaResellerMetaCache();
            return back()->with('success', 'Nominal saldo berhasil dikoreksi menjadi Rp ' . number_format($newAmount, 0, ',', '.') . '. Saldo reseller telah disesuaikan.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal mengoreksi nominal: ' . $e->getMessage());
        }
    }

    public function destroy(ResellerBalanceRequest $balanceRequest)
    {
        $this->authorizeBalanceManage('Anda tidak memiliki hak akses untuk membatalkan atau menghapus permintaan saldo reseller.');

        DB::beginTransaction();
        try {
            $balanceRequest = ResellerBalanceRequest::lockForUpdate()->findOrFail($balanceRequest->id);
            $reseller = Reseller::withoutGlobalScopes()->with(['customer', 'user'])->lockForUpdate()->find($balanceRequest->reseller_id);
            if ($reseller) {
                $this->assertResellerInCurrentCompany($reseller);
            }

            // Jika statusnya sudah rejected, hapus record secara permanen
            if ($balanceRequest->status === 'rejected') {
                $balanceRequest->delete();
                DB::commit();
                return back()->with('success', 'Riwayat permohonan saldo berhasil dihapus.');
            }

            if ($balanceRequest->status === 'approved') {
                if ($reseller && $reseller->balance < $balanceRequest->amount) {
                    DB::rollBack();
                    return back()->with('error', 'Tidak dapat membatalkan: Saldo reseller saat ini (Rp ' . number_format($reseller->balance, 0, ',', '.') . ') lebih kecil dari nominal yang ingin dibatalkan (Rp ' . number_format($balanceRequest->amount, 0, ',', '.') . ').');
                }
                if ($reseller) {
                    $reseller->balance -= $balanceRequest->amount;
                    $reseller->save();
                }
            }

            // Hapus transaksi mutasi terkait
            if ($reseller) {
                ResellerTransaction::where('reseller_id', $reseller->id)
                    ->where(function($q) use ($balanceRequest) {
                        $q->where('reference_id', 'TOPUP-' . $balanceRequest->id)
                          ->orWhere('reference_id', 'REQ-' . $balanceRequest->id);
                    })->delete();
            }

            // Batalkan atau hapus invoice kasbon terkait secara exact
            $this->findLinkedInvoices($balanceRequest->id)
                ->each(function($inv) {
                    if ($inv->status === 'unpaid') {
                        $inv->delete();
                    } else {
                        $inv->update(['status' => 'cancelled', 'notes' => trim(($inv->notes ?? '') . ' [Permintaan Dibatalkan]')]);
                    }
                });

            $balanceRequest->update([
                'status' => 'rejected',
                'notes' => trim(($balanceRequest->notes ?? '') . ' [Dibatalkan Admin]')
            ]);

            DB::commit();
            \App\Support\ResellerDepositPolicy::invalidateInertiaResellerMetaCache();
            return back()->with('success', 'Pengisian saldo berhasil dibatalkan dan saldo reseller telah dikembalikan.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal memproses permohonan: ' . $e->getMessage());
        }
    }

    public function reject(Request $request, ResellerBalanceRequest $balanceRequest)
    {
        $this->authorizeBalanceManage('Anda tidak memiliki hak akses untuk menolak permintaan saldo reseller.');

        if ($balanceRequest->reseller) {
            $this->assertResellerInCurrentCompany($balanceRequest->reseller);
        }
        if ($balanceRequest->status !== 'pending') {
            return back()->with('error', 'Hanya permintaan berstatus pending yang bisa ditolak.');
        }

        $balanceRequest->update([
            'status' => 'rejected',
            'approved_by' => auth()->id(),
        ]);

        return back()->with('success', 'Permintaan saldo telah ditolak.');
    }

    public function updateTransaction(Request $request, ResellerTransaction $transaction)
    {
        $this->authorizeBalanceManage('Anda tidak memiliki hak akses untuk mengoreksi mutasi saldo reseller.');

        $validated = $request->validate([
            'amount' => 'required|numeric|min:1000',
            'reason' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            $transaction = ResellerTransaction::lockForUpdate()->findOrFail($transaction->id);
            $newAmount = (float) $validated['amount'];
            $oldAmount = (float) $transaction->amount;
            $diff = $newAmount - $oldAmount;
            $reseller = Reseller::withoutGlobalScopes()->with(['customer', 'user'])->lockForUpdate()->findOrFail($transaction->reseller_id);
            $this->assertResellerInCurrentCompany($reseller);

            if ($transaction->type === 'credit') {
                if ($diff < 0 && ($reseller->balance + $diff) < 0) {
                    $kurang = abs($reseller->balance + $diff);
                    DB::rollBack();
                    return back()->with('error', 'Tidak dapat mengurangi nominal: Saldo reseller saat ini (Rp ' . number_format($reseller->balance, 0, ',', '.') . ') tidak mencukupi untuk pengurangan (Rp ' . number_format(abs($diff), 0, ',', '.') . '). Kurang Rp ' . number_format($kurang, 0, ',', '.') . '.');
                }
                $reseller->balance += $diff;
            } else {
                if ($diff > 0 && ($reseller->balance - $diff) < 0) {
                    $kurang = abs($reseller->balance - $diff);
                    DB::rollBack();
                    return back()->with('error', 'Tidak dapat menambah debit: Saldo reseller saat ini (Rp ' . number_format($reseller->balance, 0, ',', '.') . ') tidak mencukupi. Kurang Rp ' . number_format($kurang, 0, ',', '.') . '.');
                }
                $reseller->balance -= $diff;
            }
            $reseller->save();

            $koreksiNote = " [Koreksi dari Rp " . number_format($oldAmount, 0, ',', '.') . " ke Rp " . number_format($newAmount, 0, ',', '.') . ($validated['reason'] ? ": {$validated['reason']}" : "") . "]";
            
            $cleanDesc = preg_replace('/ \[Koreksi.*?\]/', '', $transaction->description);
            $transaction->amount = $newAmount;
            $transaction->description = $cleanDesc . $koreksiNote;
            $transaction->save();

            // Jika ada balance request terkait, sinkronkan juga
            if (str_starts_with($transaction->reference_id ?? '', 'TOPUP-') || str_starts_with($transaction->reference_id ?? '', 'REQ-')) {
                $reqId = str_replace(['TOPUP-', 'REQ-'], '', $transaction->reference_id);
                $balReq = ResellerBalanceRequest::find($reqId);
                if ($balReq) {
                    $balReq->update([
                        'amount' => $newAmount,
                        'notes' => trim(($balReq->notes ?? '') . $koreksiNote)
                    ]);
                }

                // Sinkronkan invoice & payment terkait secara exact
                $this->findLinkedInvoices($reqId)
                    ->each(function ($inv) use ($newAmount, $balReq) {
                        if ($balReq && $balReq->payment_method !== 'kasbon') {
                            $inv->payments()->get()->each(function ($p) use ($newAmount) {
                                $p->update(['amount' => $newAmount]);
                            });
                        }
                        $inv->update(['amount' => $newAmount]);
                    });
            }

            DB::commit();
            return back()->with('success', 'Transaksi mutasi berhasil dikoreksi menjadi Rp ' . number_format($newAmount, 0, ',', '.') . '. Saldo reseller telah disesuaikan.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal mengoreksi transaksi: ' . $e->getMessage());
        }
    }

    public function destroyTransaction(Request $request, ResellerTransaction $transaction)
    {
        $this->authorizeBalanceManage('Anda tidak memiliki hak akses untuk menghapus mutasi saldo reseller.');

        DB::beginTransaction();
        try {
            $transaction = ResellerTransaction::lockForUpdate()->findOrFail($transaction->id);
            $adjustBalance = filter_var($request->input('adjust_balance', true), FILTER_VALIDATE_BOOLEAN);
            $reseller = Reseller::withoutGlobalScopes()->with(['customer', 'user'])->lockForUpdate()->find($transaction->reseller_id);
            if ($reseller) {
                $this->assertResellerInCurrentCompany($reseller);
            }

            if ($adjustBalance && $reseller) {
                if ($transaction->type === 'credit') {
                    if ($reseller->balance < $transaction->amount) {
                        DB::rollBack();
                        return back()->with('error', 'Tidak dapat menghapus transaksi kredit: Saldo reseller saat ini (Rp ' . number_format($reseller->balance, 0, ',', '.') . ') lebih kecil dari nominal yang ingin dibatalkan (Rp ' . number_format($transaction->amount, 0, ',', '.') . ').');
                    }
                    $reseller->balance -= $transaction->amount;
                } else {
                    $reseller->balance += $transaction->amount;
                }
                $reseller->save();
            }

            // Jika ada balance request terkait
            if (str_starts_with($transaction->reference_id ?? '', 'TOPUP-') || str_starts_with($transaction->reference_id ?? '', 'REQ-')) {
                $reqId = str_replace(['TOPUP-', 'REQ-'], '', $transaction->reference_id);
                $balReq = ResellerBalanceRequest::find($reqId);
                if ($balReq) {
                    $balReq->update(['status' => 'rejected', 'notes' => trim(($balReq->notes ?? '') . ' [Dibatalkan Admin]')]);
                }

                // Batalkan atau hapus invoice kasbon terkait secara exact
                $this->findLinkedInvoices($reqId)
                    ->each(function($inv) {
                        if ($inv->status === 'unpaid') {
                            $inv->delete();
                        } else {
                            $inv->update(['status' => 'cancelled', 'notes' => trim(($inv->notes ?? '') . ' [Transaksi Dibatalkan]')]);
                        }
                    });
            }

            $transaction->delete();
            DB::commit();

            return back()->with('success', 'Transaksi mutasi berhasil dihapus' . ($adjustBalance ? ' dan saldo reseller telah disesuaikan.' : '.'));
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal menghapus transaksi: ' . $e->getMessage());
        }
    }
}
