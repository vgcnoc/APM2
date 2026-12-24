<?php

use App\Models\AffiliateProfile;
use App\Models\User;
use App\Services\AffiliateService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('affiliate_profiles') || !Schema::hasTable('users')) {
            return;
        }

        AffiliateProfile::whereNull('upline_id')
            ->orderBy('id')
            ->chunkById(100, function ($profiles) {
                foreach ($profiles as $profile) {
                    $user = User::find($profile->user_id);
                    if (!$user) {
                        continue;
                    }
                    $autoUplineId = AffiliateService::resolveAutoUplineUserId($user);
                    if ($autoUplineId && !AffiliateService::wouldCreateUplineCycle((int) $user->id, $autoUplineId)) {
                        $profile->update(['upline_id' => $autoUplineId]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Backfill data preserves intentional relations; no destructive rollback needed.
    }
};
