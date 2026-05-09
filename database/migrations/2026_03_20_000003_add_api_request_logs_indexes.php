<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additional indexes for api_request_logs observability queries.
     *
     *  request_id    — single-column: fast lookup by X-Request-Id when debugging
     *                  a specific failing request across logs + middleware traces.
     *
     *  status_code   — single-column: fast error-rate queries:
     *                  SELECT status_code, COUNT(*) GROUP BY status_code WHERE created_at > ?
     *
     *  response_time_ms — single-column: latency percentile queries (p95/p99):
     *                  SELECT response_time_ms ORDER BY response_time_ms
     *                  without touching the full table.
     */
    public function up(): void
    {
        Schema::table('api_request_logs', function (Blueprint $table) {
            $table->index('request_id');
            $table->index('status_code');
            $table->index('response_time_ms');
        });
    }

    public function down(): void
    {
        Schema::table('api_request_logs', function (Blueprint $table) {
            $table->dropIndex(['request_id']);
            $table->dropIndex(['status_code']);
            $table->dropIndex(['response_time_ms']);
        });
    }
};
