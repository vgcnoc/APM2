<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hotspot_voucher_orders')) {
            Schema::create('hotspot_voucher_orders', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id')->nullable()->index();
                $table->string('order_number', 64)->unique();
                $table->foreignId('voucher_profile_id')->constrained('voucher_profiles')->cascadeOnDelete();
                $table->unsignedInteger('quantity')->default(1);
                $table->decimal('unit_price', 15, 2)->default(0);
                $table->decimal('subtotal', 15, 2)->default(0);
                $table->decimal('gateway_fee', 15, 2)->default(0);
                $table->decimal('total_amount', 15, 2)->default(0);
                $table->string('payment_provider', 40)->nullable();
                $table->string('payment_channel', 50)->nullable();
                $table->string('payment_ref', 120)->nullable()->index();
                $table->text('payment_url')->nullable();
                $table->string('pay_code', 120)->nullable();
                $table->text('qr_string')->nullable();
                $table->longText('payment_payload')->nullable();
                $table->string('buyer_name', 100)->nullable();
                $table->string('buyer_phone', 30)->nullable();
                $table->string('client_mac', 50)->nullable();
                $table->string('client_ip', 50)->nullable();
                $table->text('mikrotik_login_url')->nullable();
                $table->string('status', 30)->default('pending')->index();
                $table->timestamp('paid_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->json('voucher_ids')->nullable();
                $table->timestamp('wa_sent_at')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('voucher_profiles') && !Schema::hasColumn('voucher_profiles', 'is_public_hotspot')) {
            Schema::table('voucher_profiles', function (Blueprint $table) {
                $table->boolean('is_public_hotspot')->default(true)->after('is_customer_free');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('voucher_profiles') && Schema::hasColumn('voucher_profiles', 'is_public_hotspot')) {
            Schema::table('voucher_profiles', function (Blueprint $table) {
                $table->dropColumn('is_public_hotspot');
            });
        }

        Schema::dropIfExists('hotspot_voucher_orders');
    }
};
