<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToCompany;

class MasterFee extends Model
{
    use HasFactory, BelongsToCompany;

    protected $guarded = [];

    protected $casts = [
        'is_active' => 'boolean',
        'nominal' => 'integer',
    ];

    /**
     * Ambil nominal fee aktif untuk tipe tertentu.
     * Cek di company aktif terlebih dahulu; jika company/holding menonaktifkan seluruh tarif tipe tersebut, kembalikan 0.
     * Jika belum ada konfigurasi sama sekali, fallback ke nilai $default.
     */
    public static function getFeeNominal(string $type, float $default = 0): float
    {
        $scopedRows = static::where('type', $type)->get(['nominal', 'mode', 'is_active']);
        if ($scopedRows->isNotEmpty()) {
            $activeRow = $scopedRows->first(fn ($row) => $row->is_active && $row->mode === 'Auto')
                ?: $scopedRows->first(fn ($row) => $row->is_active);
            return $activeRow ? (float) $activeRow->nominal : 0.0;
        }

        // Fallback ke template Pusat (company_id = 1) jika mitra belum konfigurasi
        $holdingRows = static::withoutGlobalScopes()
            ->where('company_id', 1)
            ->where('type', $type)
            ->get(['nominal', 'mode', 'is_active']);

        if ($holdingRows->isNotEmpty()) {
            $activeHolding = $holdingRows->first(fn ($row) => $row->is_active && $row->mode === 'Auto')
                ?: $holdingRows->first(fn ($row) => $row->is_active);
            return $activeHolding ? (float) $activeHolding->nominal : 0.0;
        }

        return $default;
    }

    /**
     * Ambil konfigurasi lengkap Master Fee (default, status aktif, mode Auto/Manual, dan daftar opsi)
     * untuk kebutuhan kustomisasi pada modal Aktivasi Pelanggan.
     */
    public static function getActivationFeeConfig(?int $companyId = null): array
    {
        $definitions = [
            'booking' => ['type' => 'Fee Booking', 'fallback' => 35000],
            'survey'  => ['type' => 'Fee Survey',  'fallback' => 15000],
            'pasang'  => ['type' => 'Fee Pasang',  'fallback' => 35000],
        ];

        $types = array_column($definitions, 'type');

        $hasPayoutModeCol = \Illuminate\Support\Facades\Schema::hasColumn('master_fees', 'payout_mode');
        $selectCols = $hasPayoutModeCol
            ? ['id', 'name', 'type', 'nominal', 'mode', 'payout_mode', 'description', 'is_active']
            : ['id', 'name', 'type', 'nominal', 'mode', 'description', 'is_active'];

        $companyRows = $companyId !== null
            ? static::withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->whereIn('type', $types)
                ->orderByDesc('is_active')
                ->orderBy('id')
                ->get($selectCols)
            : static::whereIn('type', $types)
                ->orderByDesc('is_active')
                ->orderBy('id')
                ->get($selectCols);

        $holdingRows = null;
        $getHoldingRows = function () use (&$holdingRows, $types, $selectCols) {
            if ($holdingRows === null) {
                $holdingRows = static::withoutGlobalScopes()
                    ->where('company_id', 1)
                    ->whereIn('type', $types)
                    ->orderByDesc('is_active')
                    ->orderBy('id')
                    ->get($selectCols);
            }
            return $holdingRows;
        };

        $result = [];
        foreach ($definitions as $key => $meta) {
            $type = $meta['type'];
            $rows = $companyRows->where('type', $type)->values();

            if ($rows->isEmpty()) {
                $rows = $getHoldingRows()->where('type', $type)->values();
            }

            if ($rows->isEmpty()) {
                $result[$key] = [
                    'type' => $type,
                    'default' => (float) $meta['fallback'],
                    'is_active' => true,
                    'mode' => 'Auto',
                    'payout_mode' => 'payroll',
                    'default_apply' => true,
                    'options' => [],
                ];
                continue;
            }

            $activeRows = $rows->where('is_active', true)->values();
            $primary = $activeRows->first(fn ($row) => $row->mode === 'Auto') ?: $activeRows->first();

            $result[$key] = [
                'type' => $type,
                'default' => $primary ? (float) $primary->nominal : 0.0,
                'is_active' => $activeRows->isNotEmpty(),
                'mode' => $primary?->mode ?? ($rows->first()->mode ?? 'Auto'),
                'payout_mode' => ($primary?->payout_mode ?? ($rows->first()->payout_mode ?? 'payroll')) ?: 'payroll',
                'default_apply' => $primary ? ($primary->mode !== 'Manual') : false,
                'options' => $activeRows->map(fn ($row) => [
                    'id' => $row->id,
                    'name' => $row->name,
                    'type' => $row->type,
                    'nominal' => (float) $row->nominal,
                    'mode' => $row->mode ?? 'Auto',
                    'payout_mode' => ($row->payout_mode ?? 'payroll') ?: 'payroll',
                    'description' => $row->description,
                ])->values()->all(),
            ];
        }

        return $result;
    }
}
