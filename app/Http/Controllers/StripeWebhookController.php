<?php

namespace App\Http\Controllers;

use App\Jobs\RetryStripeWebhook;
use App\Models\StripeWebhookEvent as StripeWebhookEventModel;
use App\Services\StripeEventProcessor;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class StripeWebhookController extends Controller
{
    public function __construct(
        private readonly StripeEventProcessor $processor,
    ) {}


    public function handle(Request $request): Response
    {
        $payload   = $request->getContent();
        $sigHeader = $request->header('Stripe-Signature', '');
        $secret    = config('services.stripe.webhook_secret', '');

        if (! $this->verifySignature($payload, $sigHeader, $secret)) {
            return response('Invalid signature.', 400);
        }

        $event = json_decode($payload, true);

        if (! $event || ! isset($event['id'], $event['type'])) {
            return response('Invalid payload.', 400);
        }

        // Idempotency – skip already-processed events
        $existing = StripeWebhookEventModel::where('provider_event_id', $event['id'])->first();

        if ($existing && $existing->stripe_status === 'processed') {
            return response('Already processed.', 200);
        }

        // Persist raw event for audit / replay
        $record = StripeWebhookEventModel::updateOrCreate(
            ['provider_event_id' => $event['id']],
            [
                'stripe_type'   => $event['type'],
                'stripe_status' => 'received',
                'payload'       => $event,
            ]
        );

        if (! in_array($event['type'], StripeEventProcessor::HANDLED_EVENTS, true)) {
            $record->update(['stripe_status' => 'ignored']);
            return response('Event ignored.', 200);
        }

        try {
            $this->processor->process($event['type'], $event['data']['object'] ?? []);
            $record->update(['stripe_status' => 'processed', 'processed_at' => now()]);
        } catch (\Throwable $e) {
            $record->update(['stripe_status' => 'failed', 'error_text' => $e->getMessage()]);
            Log::error('[Stripe Webhook] Processing failed — scheduling retry in 10 min', [
                'event_id' => $event['id'],
                'type'     => $event['type'],
                'error'    => $e->getMessage(),
            ]);
            // Retry once after 10 minutes via the queue
            RetryStripeWebhook::dispatch($event['id'])->delay(now()->addMinutes(10));
            return response('Processing error.', 500);
        }

        return response('OK.', 200);
    }

    // -----------------------------------------------------------------------

    /**
     * Verify Stripe webhook signature manually (no SDK required).
     * Docs: https://stripe.com/docs/webhooks/signatures
     */
    private function verifySignature(string $payload, string $sigHeader, string $secret): bool
    {
        if (! $sigHeader || ! $secret) {
            return false;
        }

        // Parse "t=timestamp,v1=sig1,v1=sig2..."
        $parts = explode(',', $sigHeader);
        $timestamp = null;
        $signatures = [];

        foreach ($parts as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
            if ($key === 't') {
                $timestamp = $value;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }

        if (! $timestamp || empty($signatures)) {
            return false;
        }

        // Replay attack protection – reject events older than 5 minutes
        if (abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        // The full STRIPE_WEBHOOK_SECRET value (including the "whsec_" prefix) is used
        // as the HMAC key — exactly as Stripe's official SDKs do:
        //   PHP SDK: hash_hmac('sha256', "$timestamp.$payload", $secret)  ← no stripping
        //   Node.js SDK: crypto.createHmac('sha256', secret)               ← no stripping
        // Stripping the prefix produces a wrong signature and causes valid webhooks to fail.
        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);

        foreach ($signatures as $sig) {
            if (hash_equals($expected, $sig)) {
                return true;
            }
        }

        return false;
    }
}
