<?php

use App\Models\Company;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('companies')) {
            return;
        }

        Company::where('is_holding', false)->get()->each(function (Company $company) {
            $modules = $company->allowed_modules;
            if (!is_array($modules) || empty($modules)) {
                return;
            }

            $toAdd = [];
            if (array_intersect(['customers', 'billing', 'resellers'], $modules)) {
                $toAdd[] = 'customer_portal';
                $toAdd[] = 'affiliates';
            }

            if (empty($toAdd)) {
                return;
            }

            $updated = array_values(array_unique(array_merge($modules, $toAdd)));
            if ($updated !== $modules) {
                $company->update(['allowed_modules' => $updated]);
            }
        });
    }

    public function down(): void
    {
        // Pertahankan modul mitra yang sudah diaktifkan agar akses portal tetap aman
    }
};
