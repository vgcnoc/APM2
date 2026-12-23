<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nas_downtime_logs')) {
            return;
        }

        Schema::create('nas_downtime_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->unsignedBigInteger('nas_id')->index();
            $table->string('router_name')->nullable();
            $table->string('downtime_type', 32)->default('offline'); // offline | radius_only
            $table->timestamp('started_at')->index();
            $table->timestamp('ended_at')->nullable()->index();
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->string('period_month', 7)->index(); // YYYY-MM (Asia/Jakarta)
            $table->string('last_error', 255)->nullable();
            $table->boolean('is_resolved')->default(false)->index();
            $table->timestamps();

            $table->index(['company_id', 'period_month', 'started_at'], 'idx_ndl_company_month_start');
            $table->index(['nas_id', 'is_resolved'], 'idx_ndl_nas_open');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nas_downtime_logs');
    }
};
