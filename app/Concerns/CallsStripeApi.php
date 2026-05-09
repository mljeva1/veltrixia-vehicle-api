<?php

namespace App\Concerns;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Reusable trait for making raw Stripe API calls.
 * Used by BillingController, SubscriptionController, InvoiceController, etc.
 */
trait CallsStripeApi
{
    /** Human-readable message from the last failed Stripe call. */
    protected ?string $stripeLastError = null;

    /**
     * Make an authenticated call to the Stripe REST API.
     *
     * @param  string  $method  GET | POST | DELETE
     * @param  string  $path    e.g. '/subscriptions/sub_xxx'
     * @param  array   $params  Query params (GET) or form body (POST)
     * @return array|null       Decoded JSON response, or null on failure
     */
    protected function callStripe(string $method, string $path, array $params = []): ?array
    {
        $stripeKey = config('services.stripe.key');

        if (! $stripeKey) {
            Log::error('[Stripe] STRIPE_SECRET not configured.');
            return null;
        }

        $this->stripeLastError = null;

        try {
            $http = Http::withBasicAuth($stripeKey, '')->asForm();
            $url  = 'https://api.stripe.com/v1' . $path;

            $response = match (strtoupper($method)) {
                'POST'   => $http->post($url, $params),
                'GET'    => $http->get($url, $params),
                'DELETE' => $http->delete($url, $params),
                default  => $http->post($url, $params),
            };

            if ($response->failed()) {
                $body = $response->json();
                $this->stripeLastError = $body['error']['message'] ?? 'Stripe API error (HTTP ' . $response->status() . ')';
                Log::error('[Stripe] API error', [
                    'path'   => $path,
                    'status' => $response->status(),
                    'body'   => $response->body(),
                ]);
                return null;
            }

            return $response->json();
        } catch (\Throwable $e) {
            $this->stripeLastError = 'Network error while contacting Stripe.';
            Log::error('[Stripe] HTTP exception', ['error' => $e->getMessage(), 'path' => $path]);
            return null;
        }
    }
}
