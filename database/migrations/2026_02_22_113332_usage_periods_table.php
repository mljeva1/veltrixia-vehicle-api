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
        Schema::create('usage_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->timestamp('period_start');
            $table->timestamp('period_end');
            $table->string('period_key', 255);

            // Ostavljam tvoj naziv period_status
            $table->string('period_status', 10)->default('open');

            $table->timestamps();

            $table->index('user_id', 'usage_periods_index_0');
            $table->index('period_status', 'usage_periods_index_1');

            // Preporučeno (fali u tvom modelu) – sprječava dupli period
            $table->unique(['user_id', 'period_key'], 'usage_periods_user_key_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('usage_periods');
    }
};
