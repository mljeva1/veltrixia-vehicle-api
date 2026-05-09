<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Add a `metric` discriminator to api_usage_rollups so that vehicle requests
 * and VIN-decode requests are tracked against separate quotas.
 *
 * Values: 'vehicle' (default, existing rows) | 'vin'
 *
 * The unique constraint is updated from (api_key_id, usage_period_id)
 * to (api_key_id, usage_period_id, metric) so each API key can have
 * one rollup row per metric type per period.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_usage_rollups', function (Blueprint $table) {
            $table->string('metric', 20)->default('vehicle')->after('usage_period_id');
        });

        // Backfill all existing rows with the default metric
        DB::table('api_usage_rollups')->update(['metric' => 'vehicle']);

        Schema::table('api_usage_rollups', function (Blueprint $table) {
            // Drop the old 2-column unique index
            $table->dropUnique('api_usage_rollups_key_period_unique');
            // Recreate with metric included
            $table->unique(['api_key_id', 'usage_period_id', 'metric'], 'api_usage_rollups_key_period_metric_unique');
            // Index for fast VIN-metric lookups
            $table->index(['usage_period_id', 'metric'], 'api_usage_rollups_period_metric_idx');
        });
    }

    public function down(): void
    {
        Schema::table('api_usage_rollups', function (Blueprint $table) {
            $table->dropIndex('api_usage_rollups_period_metric_idx');
            $table->dropUnique('api_usage_rollups_key_period_metric_unique');
            $table->dropColumn('metric');
            $table->unique(['api_key_id', 'usage_period_id'], 'api_usage_rollups_key_period_unique');
        });
    }
};
