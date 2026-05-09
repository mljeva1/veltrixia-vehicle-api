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
        Schema::create('stripe_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider_event_id', 255)->unique();

            // Ostavljam tvoj naziv stripe_type/stripe_status
            $table->string('stripe_type', 255);
            $table->string('stripe_status', 20)->default('received');

            $table->timestamp('processed_at')->nullable();
            $table->text('error_text')->nullable();
            $table->longText('payload'); // JSON string

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stripe_webhook_events');
    }
};
