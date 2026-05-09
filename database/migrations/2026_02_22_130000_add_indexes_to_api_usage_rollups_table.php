<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Add performance indexes to api_usage_rollups.
 *
 * Both EnforcePlanLimits and UsageController query this table by:
 *   1. usage_period_id alone (SUM of requests for the current period)
 *   2. (api_key_id, usage_period_id) together (upsert of per-key rollup row)
 *
 * Without these indexes every request triggers a full table scan, which
 * becomes a bottleneck at moderate API traffic volumes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_usage_rollups', function (Blueprint $table): void {
            // Used by: SUM(requests) WHERE usage_period_id = ?
            $table->index('usage_period_id', 'idx_rollups_usage_period');

            // Used by: WHERE api_key_id = ? AND usage_period_id = ?  (upsert lookup)
            $table->index(
                ['api_key_id', 'usage_period_id'],
                'idx_rollups_api_key_period'
            );
        });
    }

    public function down(): void
    {
        Schema::table('api_usage_rollups', function (Blueprint $table): void {
            $table->dropIndex('idx_rollups_usage_period');
            $table->dropIndex('idx_rollups_api_key_period');
        });
    }
};
