<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('api_usage_rollups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_key_id')->constrained('api_keys')->cascadeOnDelete();
            $table->foreignId('usage_period_id')->constrained('usage_periods')->cascadeOnDelete();

            $table->unsignedInteger('requests')->default(0);
            $table->timestamp('last_request_at')->nullable();

            $table->timestamps();

            // Preporučeno (fali u tvom modelu) – sprječava dupli rollup
            $table->unique(['api_key_id', 'usage_period_id'], 'api_usage_rollups_key_period_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('api_usage_rollups');
    }
};
