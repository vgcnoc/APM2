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
            if (!is_array($modules)) {
                return;
            }
            if (in_array('network', $modules, true)) {
                $updated = array_values(array_unique(array_merge($modules, ['network_data', 'radar_tikor'])));
                if ($updated !== $modules) {
                    $company->update(['allowed_modules' => $updated]);
                }
            }
        });
    }

    public function down(): void
    {
        // Tidak perlu rollback agar hak akses mitra yang sudah diaktifkan tetap aman
    }
};
