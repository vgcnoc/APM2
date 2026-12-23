<?php

use App\Models\VoucherProfile;
use App\Services\RadiusService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('voucher_profiles')) {
            return;
        }

        if (!Schema::hasColumn('voucher_profiles', 'company_id')) {
            Schema::table('voucher_profiles', function (Blueprint $table) {
                $table->unsignedBigInteger('company_id')->default(1)->after('id')->index();
            });
        }

        // Default semua profil eksisting ke Holding Pusat (1) sebelum pemisahan penggunaan antar tenant
        DB::table('voucher_profiles')
            ->whereNull('company_id')
            ->update(['company_id' => 1]);

        if (Schema::hasTable('vouchers') && Schema::hasColumn('vouchers', 'company_id') && Schema::hasColumn('vouchers', 'voucher_profile_id')) {
            $profiles = DB::table('voucher_profiles')->orderBy('id')->get();

            foreach ($profiles as $profile) {
                $companyCounts = DB::table('vouchers')
                    ->where('voucher_profile_id', $profile->id)
                    ->whereNotNull('company_id')
                    ->selectRaw('company_id, COUNT(*) as cnt')
                    ->groupBy('company_id')
                    ->pluck('cnt', 'company_id')
                    ->all();

                $holdingHasVouchers = (int) ($companyCounts[1] ?? 0) > 0;
                $mitraCompanies = array_values(array_filter(
                    array_map('intval', array_keys($companyCounts)),
                    fn (int $cid) => $cid > 1
                ));

                if (empty($mitraCompanies)) {
                    continue;
                }

                $holdingHasResellerMap = Schema::hasTable('reseller_voucher_profiles')
                    && DB::table('reseller_voucher_profiles')
                        ->join('users', 'users.id', '=', 'reseller_voucher_profiles.user_id')
                        ->where('reseller_voucher_profiles.voucher_profile_id', $profile->id)
                        ->where(fn ($q) => $q->where('users.company_id', 1)->orWhereNull('users.company_id'))
                        ->exists();

                // Jika profil hanya dipakai 1 Mitra (tidak ada data Holding & bukan profil gratis sistem), pindahkan kepemilikannya langsung
                if (count($mitraCompanies) === 1 && !$holdingHasVouchers && !$holdingHasResellerMap && empty($profile->is_customer_free)) {
                    DB::table('voucher_profiles')
                        ->where('id', $profile->id)
                        ->update(['company_id' => $mitraCompanies[0]]);
                    continue;
                }

                // Jika dipakai bersama (seperti vcp_11 yang dipakai Pusat dan Dania Net), gandakan profil terpisah untuk tiap Mitra
                foreach ($mitraCompanies as $mitraCid) {
                    $newId = DB::table('voucher_profiles')->insertGetId([
                        'company_id' => $mitraCid,
                        'name' => $profile->name,
                        'price' => $profile->price,
                        'fee_admin' => $profile->fee_admin ?? 0,
                        'fee_reseller' => $profile->fee_reseller ?? 0,
                        'fee_partner' => $profile->fee_partner ?? 0,
                        'duration' => $profile->duration,
                        'limit_rate' => $profile->limit_rate,
                        'shared_users' => $profile->shared_users ?? 1,
                        'is_customer_free' => (bool) ($profile->is_customer_free ?? false),
                        'is_public_hotspot' => (bool) ($profile->is_public_hotspot ?? true),
                        'require_kasbon' => (bool) ($profile->require_kasbon ?? false),
                        'description' => $profile->description,
                        'created_at' => $profile->created_at ?? now(),
                        'updated_at' => now(),
                    ]);

                    // Pindahkan voucher milik Mitra ini ke profil barunya
                    $movedUsernames = DB::table('vouchers')
                        ->where('company_id', $mitraCid)
                        ->where('voucher_profile_id', $profile->id)
                        ->pluck('username')
                        ->filter()
                        ->values()
                        ->all();

                    DB::table('vouchers')
                        ->where('company_id', $mitraCid)
                        ->where('voucher_profile_id', $profile->id)
                        ->update(['voucher_profile_id' => $newId]);

                    if (Schema::hasTable('hotspot_voucher_orders') && Schema::hasColumn('hotspot_voucher_orders', 'company_id')) {
                        DB::table('hotspot_voucher_orders')
                            ->where('company_id', $mitraCid)
                            ->where('voucher_profile_id', $profile->id)
                            ->update(['voucher_profile_id' => $newId]);
                    }

                    if (Schema::hasTable('consignment_settlements') && Schema::hasColumn('consignment_settlements', 'company_id')) {
                        DB::table('consignment_settlements')
                            ->where('company_id', $mitraCid)
                            ->where('voucher_profile_id', $profile->id)
                            ->update(['voucher_profile_id' => $newId]);
                    }

                    if (Schema::hasTable('reseller_voucher_profiles')) {
                        $mitraUserIds = DB::table('users')->where('company_id', $mitraCid)->pluck('id')->all();
                        if (!empty($mitraUserIds)) {
                            DB::table('reseller_voucher_profiles')
                                ->whereIn('user_id', $mitraUserIds)
                                ->where('voucher_profile_id', $profile->id)
                                ->update(['voucher_profile_id' => $newId]);
                        }
                    }

                    if (Schema::hasTable('resellers')) {
                        $resellers = DB::table('resellers')
                            ->where('company_id', $mitraCid)
                            ->whereNotNull('allowed_voucher_profile_ids')
                            ->get(['id', 'allowed_voucher_profile_ids']);
                        foreach ($resellers as $resRow) {
                            $ids = json_decode((string) $resRow->allowed_voucher_profile_ids, true);
                            if (is_array($ids) && in_array((int) $profile->id, array_map('intval', $ids), true)) {
                                $remapped = array_values(array_unique(array_map(
                                    fn ($v) => (int) $v === (int) $profile->id ? (int) $newId : (int) $v,
                                    $ids
                                )));
                                DB::table('resellers')
                                    ->where('id', $resRow->id)
                                    ->update(['allowed_voucher_profile_ids' => json_encode($remapped)]);
                            }
                        }
                    }

                    // Sinkronkan profil baru & pindahkan grup radusergroup pada VizBillRadius
                    try {
                        $clonedModel = VoucherProfile::withoutGlobalScopes()->find($newId);
                        $radius = app(RadiusService::class);
                        if ($clonedModel) {
                            $radius->syncVoucherProfile($clonedModel);
                        }
                        if (!empty($movedUsernames)) {
                            $oldGroup = $radius->voucherGroup((int) $profile->id);
                            $newGroup = $radius->voucherGroup((int) $newId);
                            $radiusConn = config('radius.connection', 'radius');
                            if (Schema::connection($radiusConn)->hasTable('radusergroup')) {
                                foreach (array_chunk($movedUsernames, 200) as $chunk) {
                                    DB::connection($radiusConn)
                                        ->table('radusergroup')
                                        ->whereIn('username', $chunk)
                                        ->where('groupname', $oldGroup)
                                        ->update(['groupname' => $newGroup]);
                                }
                            }
                        }
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning("[Migration voucher_profiles] RADIUS remap warn: " . $e->getMessage());
                    }
                }
            }
        }

        // Pulihkan nama vcp_9 (Rp 22.000 / 7d milik Pusat) yang tertimpa menjadi "13 jam 3000" oleh Mitra
        $vp9 = DB::table('voucher_profiles')->where('id', 9)->first();
        if (
            $vp9
            && (int) ($vp9->company_id ?? 1) === 1
            && strtolower(trim((string) $vp9->name)) === '13 jam 3000'
            && strtolower(trim((string) $vp9->duration)) === '7d'
            && (float) $vp9->price >= 20000
        ) {
            DB::table('voucher_profiles')
                ->where('id', 9)
                ->update([
                    'name' => '7 HARI',
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('voucher_profiles') && Schema::hasColumn('voucher_profiles', 'company_id')) {
            Schema::table('voucher_profiles', function (Blueprint $table) {
                $table->dropColumn('company_id');
            });
        }
    }
};
