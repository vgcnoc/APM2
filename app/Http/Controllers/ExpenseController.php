<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\Area;
use Illuminate\Http\Request;

class ExpenseController extends Controller
{
    public function store(Request $request)
    {
        // 1. Sanitasi input amount (tangani format ribuan 150.000 maupun desimal 10000.00 tanpa inflasi 100x)
        if ($request->has('amount')) {
            $rawInput = $request->input('amount');
            if (is_numeric($rawInput)) {
                $request->merge(['amount' => (int) round((float) $rawInput)]);
            } elseif (is_scalar($rawInput)) {
                $str = trim((string) $rawInput);
                $str = preg_replace('/[^0-9.,]/', '', $str);
                if (preg_match('/[.,](\d{1,2})$/', $str)) {
                    $str = preg_replace('/[.,]\d{1,2}$/', '', $str);
                }
                $rawAmount = preg_replace('/[^0-9]/', '', $str);
                $request->merge(['amount' => $rawAmount !== '' ? (int) $rawAmount : null]);
            } else {
                $request->merge(['amount' => null]);
            }
        }

        // 2. Normalisasi expense_category_id jika kosong / string 'null'
        if ($request->has('expense_category_id')) {
            $catId = $request->expense_category_id;
            if (empty($catId) || $catId === 'null' || $catId === '' || $catId === 0 || $catId === '0') {
                $request->merge(['expense_category_id' => null]);
            }
        }

        // 3. Normalisasi area_id jika kosong / string 'null'
        if ($request->has('area_id')) {
            $areaId = $request->area_id;
            if (empty($areaId) || $areaId === 'null' || $areaId === '' || $areaId === 0 || $areaId === '0') {
                $request->merge(['area_id' => null]);
            }
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:1',
            'expense_category_id' => 'nullable|exists:expense_categories,id',
            'area_id' => 'nullable|exists:areas,id',
            'description' => 'required|string|max:500',
            'expense_date' => 'required|date',
        ], [
            'amount.required' => 'Nominal pengeluaran wajib diisi.',
            'amount.numeric' => 'Nominal harus berupa angka yang valid.',
            'amount.min' => 'Nominal minimal Rp 1.',
            'expense_category_id.exists' => 'Kategori pengeluaran tidak ditemukan atau tidak valid.',
            'area_id.exists' => 'Area / Wilayah yang dipilih tidak valid.',
            'description.required' => 'Keterangan atau tujuan pengeluaran wajib diisi.',
            'description.max' => 'Keterangan maksimal 500 karakter.',
            'expense_date.required' => 'Tanggal pengeluaran wajib diisi.',
            'expense_date.date' => 'Format tanggal pengeluaran tidak valid.',
        ]);

        $areaName = null;
        if (!empty($validated['area_id'])) {
            $areaName = Area::where('id', $validated['area_id'])->value('name');
        }

        Expense::create([
            'amount' => (int) $validated['amount'],
            'expense_category_id' => $validated['expense_category_id'] ?? null,
            'area_id' => $validated['area_id'] ?? null,
            'area' => $areaName,
            'description' => trim($validated['description']),
            'expense_date' => $validated['expense_date'],
            'user_id' => auth()->id(),
        ]);

        $areaText = $areaName ? " (Wilayah {$areaName})" : "";
        return back()->with('success', 'Pengeluaran sebesar Rp ' . number_format($validated['amount'], 0, ',', '.') . $areaText . ' berhasil dicatat.');
    }

    public function destroy(Expense $expense)
    {
        if ($expense->materialTransaction || str_contains($expense->description, 'Order Toko [') || str_contains($expense->description, '[PO-')) {
            return back()->with('error', 'Pengeluaran Order Toko terikat dengan inventori material. Harap hapus atau ubah melalui menu Order Toko.');
        }

        if (stripos((string) $expense->description, 'Pencairan Gaji') !== false || stripos((string) $expense->description, 'Pembayaran Gaji') !== false) {
            return back()->with('error', 'Pengeluaran pencairan gaji terikat dengan modul Penggajian (Payroll). Kelola pembatalan melalui menu Penggajian agar status slip gaji tetap sinkron.');
        }

        $amountFormatted = number_format($expense->amount, 0, ',', '.');
        $desc = $expense->description;
        $expenseId = $expense->id;
        \Illuminate\Support\Facades\DB::transaction(function () use ($expense, $expenseId) {
            $expense->delete();

            // Kembalikan status insentif ke 'pending' jika pengeluaran ini berasal dari pencairan insentif
            \App\Models\Incentive::where('reference_id', 'exp_' . $expenseId)->update([
                'status' => 'pending',
                'disbursed_at' => null,
                'reference_id' => null,
            ]);

            if (\Illuminate\Support\Facades\Schema::hasColumn('incentives', 'expense_id')) {
                $hasPayoutMode = \Illuminate\Support\Facades\Schema::hasColumn('incentives', 'payout_mode');
                $selectCols = $hasPayoutMode ? ['id', 'reference_id', 'payout_mode'] : ['id', 'reference_id'];
                $linked = \App\Models\Incentive::where('expense_id', $expenseId)->get($selectCols);
                if ($linked->isNotEmpty()) {
                    foreach ($linked as $inc) {
                        $targetRevertStatus = ($hasPayoutMode && ($inc->payout_mode ?? 'payroll') === 'immediate')
                            ? 'ready_to_disburse'
                            : 'pending';
                        $inc->update([
                            'status' => $targetRevertStatus,
                            'disbursed_at' => null,
                            'expense_id' => null,
                        ]);

                        $ref = (string) ($inc->reference_id ?? '');
                        if (str_starts_with($ref, 'booking_cust_') && \Illuminate\Support\Facades\Schema::hasTable('affiliate_commissions')) {
                            $custId = (int) str_replace('booking_cust_', '', $ref);
                            if ($custId > 0) {
                                \App\Models\AffiliateCommission::where('customer_id', $custId)
                                    ->where('type', 'booking')
                                    ->where('tier_level', 0)
                                    ->where('status', 'approved')
                                    ->update([
                                        'status' => 'payroll',
                                        'paid_at' => null,
                                    ]);
                            }
                        }
                    }
                }
            }
        });

        return back()->with('success', "Catatan pengeluaran '{$desc}' (Rp {$amountFormatted}) berhasil dihapus.");
    }
}
