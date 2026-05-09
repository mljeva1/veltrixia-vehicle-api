<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            // Per-minute VIN rate limit (0 = inherit req_per_min or unlimited)
            $table->unsignedSmallInteger('vin_req_per_min')->default(0)->after('vin_per_period');
            // Whether batch VIN decoding is allowed on this plan
            $table->boolean('vin_batch_enabled')->default(false)->after('vin_req_per_min');
            // Whether extended NHTSA fields are returned on this plan
            $table->boolean('vin_extended_enabled')->default(false)->after('vin_batch_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn(['vin_req_per_min', 'vin_batch_enabled', 'vin_extended_enabled']);
        });
    }
};
