<?php

namespace App\Jobs;

use App\Models\StripeWebhookEvent as StripeWebhookEventModel;
use App\Services\StripeEventProcessor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Retries processing a failed Stripe webhook event.
 *
 * Dispatched with a 10-minute delay from StripeWebhookController
 * whenever event processing throws an exception.
 * The job delegates all event handling to StripeEventProcessor,
 * which is the single source of truth for Stripe event logic.
 */
class RetryStripeWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Number of times the job may be attempted.
     * 1 = initial attempt dispatched from the webhook controller
     * +1 automatic Laravel retry if the job itself throws -> total 2 attempts.
     */
    public int $tries = 2;

    public function __construct(
        private readonly string $eventId,
    ) {}

    public function handle(StripeEventProcessor $processor): void
    {
        $record = StripeWebhookEventModel::where('provider_event_id', $this->eventId)->first();

        if (! $record) {
            Log::warning('[RetryStripeWebhook] Event record not found', ['event_id' => $this->eventId]);
            return;
        }

        // Skip if it was already successfully processed by the time the retry fires.
        if ($record->stripe_status === 'processed') {
            return;
        }

        $payload = $record->payload;

        if (! is_array($payload) || ! isset($payload['type'], $payload['data']['object'])) {
            $record->update(['stripe_status' => 'failed', 'error_text' => 'Invalid payload shape on retry.']);
            return;
        }

        if (! in_array($payload['type'], StripeEventProcessor::HANDLED_EVENTS, true)) {
            $record->update(['stripe_status' => 'ignored']);
            return;
        }

        try {
            $processor->process($payload['type'], $payload['data']['object']);
            $record->update(['stripe_status' => 'processed', 'processed_at' => now()]);
            Log::info('[RetryStripeWebhook] Retry succeeded', ['event_id' => $this->eventId]);
        } catch (\Throwable $e) {
            $record->update(['stripe_status' => 'failed', 'error_text' => '[retry] ' . $e->getMessage()]);
            Log::error('[RetryStripeWebhook] Retry failed', [
                'event_id' => $this->eventId,
                'error'    => $e->getMessage(),
            ]);
        }
    }
}
