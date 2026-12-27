<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const OBSOLETE_PERMISSIONS = [
        'menu_monitoring_pelanggan',
        'monitoring_pelanggan_card_stats',
        'monitoring_card_unpaid',
        'monitoring_card_promise',
        'monitoring_pelanggan_tab_menunggak',
        'monitoring_pelanggan_tab_janji_bayar',
        'monitoring_pelanggan_tab_stop_sementara',
        'monitoring_pelanggan_filter',
        'monitoring_filter_area',
        'monitoring_pelanggan_btn_whatsapp',
        'monitoring_btn_wa_reminder',
        'monitoring_pelanggan_btn_action',
        'monitoring_pelanggan_manage',
        'monitoring_pelanggan_view_all',
        'monitoring_pelanggan_view_area',
        'monitoring_pelanggan_view_own',
    ];

    public function up(): void
    {
        if (Schema::hasTable('permissions')) {
            $permIds = DB::table('permissions')
                ->whereIn('name', self::OBSOLETE_PERMISSIONS)
                ->pluck('id')
                ->all();

            if (!empty($permIds)) {
                if (Schema::hasTable('role_has_permissions')) {
                    DB::table('role_has_permissions')->whereIn('permission_id', $permIds)->delete();
                }
                if (Schema::hasTable('model_has_permissions')) {
                    DB::table('model_has_permissions')->whereIn('permission_id', $permIds)->delete();
                }
                DB::table('permissions')->whereIn('id', $permIds)->delete();
            }
        }

        // Bersihkan 'monitoring_pelanggan' dari konfigurasi data masking jika tersimpan di settings
        if (Schema::hasTable('settings')) {
            $rows = DB::table('settings')
                ->where('key', 'like', '%masking%')
                ->where('value', 'like', '%monitoring_pelanggan%')
                ->get(['id', 'value']);

            foreach ($rows as $row) {
                $decoded = json_decode((string) $row->value, true);
                if (is_array($decoded) && isset($decoded['modules']) && is_array($decoded['modules'])) {
                    $decoded['modules'] = array_values(array_filter(
                        $decoded['modules'],
                        fn ($m) => $m !== 'monitoring_pelanggan'
                    ));
                    DB::table('settings')
                        ->where('id', $row->id)
                        ->update(['value' => json_encode($decoded)]);
                }
            }
        }

        if (class_exists(PermissionRegistrar::class)) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        // Permanent removal of Pantauan Pelanggan menu and its permissions
    }
};
