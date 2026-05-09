<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lightweight per-request log for API observability.
 *
 * Captures endpoint/status/timing for product decisions.
 * Lives in the main (sqlite) DB alongside users and billing.
 *
 * Not a replacement for structured APM — a simple foundation
 * that can be queried directly or exported to a dashboard tool.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_request_logs', function (Blueprint $table) {
            $table->id();
            $table->string('request_id', 36)->nullable()->comment('X-Request-Id from AttachRequestId middleware');
            $table->string('endpoint', 120)->comment('HTTP_METHOD /route/uri — e.g. GET api/v1/vehicles');
            $table->foreignId('api_key_id')->nullable()->constrained('api_keys')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('status_code');
            $table->unsignedInteger('response_time_ms');
            $table->timestamp('created_at')->useCurrent();

            // Query patterns: by user, by endpoint, by time window
            $table->index('user_id');
            $table->index('api_key_id');
            $table->index(['endpoint', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_request_logs');
    }
};
