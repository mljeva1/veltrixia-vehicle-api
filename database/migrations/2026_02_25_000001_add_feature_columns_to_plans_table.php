<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedInteger('price_cents')->default(0)->after('is_active');
            $table->unsignedTinyInteger('max_api_keys')->default(1)->after('price_cents');
            $table->unsignedInteger('vin_per_period')->default(0)->after('max_api_keys');
            $table->unsignedSmallInteger('batch_decode_limit')->default(0)->after('vin_per_period');  // 0 = disabled
            $table->string('stripe_product_id', 255)->nullable()->after('stripe_price_id');
        });
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn(['price_cents', 'max_api_keys', 'vin_per_period', 'batch_decode_limit', 'stripe_product_id']);
        });
    }
};
