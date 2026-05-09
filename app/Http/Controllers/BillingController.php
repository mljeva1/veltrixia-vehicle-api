<?php

namespace App\Http\Controllers;

use App\Concerns\CallsStripeApi;
use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\StripeEventProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class BillingController extends Controller
{
    use CallsStripeApi;

    public function __construct(
        private readonly StripeEventProcessor $processor,
    ) {}
    /**
     * Create a Stripe Checkout Session and return the URL.
     * Frontend redirects the user to this URL to complete payment.
     *
     * POST /api/checkout/session
     * Body: { "plan_code": "pro" }
     */
    public function createCheckoutSession(Request $request): JsonResponse
    {
        $data = $request->validate([
            'plan_code' => ['required', 'string', 'exists:plans,code'],
        ]);

        /** @var User $user */
        $user = $request->user();

        // Prevent checkout if user already has a *paid* active/trialing/past_due subscription.
        // Free-plan subscriptions (provider = 'free') are allowed to proceed to checkout so
        // the user can upgrade without going through the billing portal.
        $existing = Subscription::query()
            ->where('user_id', $user->id)
            ->where('provider', '!=', 'free')
            ->whereIn('sub_status', ['active', 'trialing', 'past_due'])
            ->where(function ($q) {
                $q->whereNull('current_period_end')
                    ->orWhere('current_period_end', '>=', now());
            })
            ->exists();

        if ($existing) {
            return response()->json([
                'message' => 'You already have an active subscription. Use the billing portal to manage your plan.',
            ], 422);
        }

        $plan = Plan::where('code', $data['plan_code'])->where('is_active', true)->firstOrFail();

        if (! $plan->stripe_price_id) {
            return response()->json(['message' => 'This plan is not available for purchase.'], 422);
        }

        // Ensure Stripe customer exists for this user
        $customerId = $this->ensureStripeCustomer($user);

        if (! $customerId) {
            return response()->json(['message' => 'Stripe operation failed.', 'error' => 'stripe_error'], 422);
        }

        $session = $this->callStripe('POST', '/checkout/sessions', [
            'customer'    => $customerId,
            'mode'        => 'subscription',
            'line_items'  => [[
                'price'    => $plan->stripe_price_id,
                'quantity' => 1,
            ]],
            'success_url' => config('app.frontend_url') . '/dashboard?checkout=success&session_id={CHECKOUT_SESSION_ID}',
            'cancel_url'  => config('app.frontend_url') . '/pricing?checkout=cancelled',
            'metadata'    => [
                'user_id'   => $user->id,
                'plan_code' => $plan->code,
            ],
        ]);

        if (! $session || ! isset($session['url'])) {
            Log::error('[Billing] Failed to create Stripe checkout session', ['user_id' => $user->id]);
            return response()->json(['message' => 'Stripe operation failed.', 'error' => 'stripe_error'], 422);
        }

        return response()->json([
            'checkout_url' => $session['url'],
        ]);
    }

    /**
     * Sync the user's active Stripe subscriptions to the local database.
     * Acts as a recovery mechanism when webhooks were missed or the
     * checkout success redirect failed (e.g. relative success_url).
     *
     * POST /api/billing/sync
     */
    public function syncFromStripe(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->stripe_customer_id) {
            return response()->json(['synced' => false, 'message' => 'No billing account.']);
        }

        // Try 'active' first, then 'trialing'
        foreach (['active', 'trialing'] as $status) {
            $result = $this->callStripe('GET', '/subscriptions', [
                'customer' => $user->stripe_customer_id,
                'status'   => $status,
                'limit'    => 1,
            ]);

            if ($result && ! empty($result['data'])) {
                $stripeSub = $result['data'][0];
                $this->processor->syncFromStripeObject($user, $stripeSub);

                $plan = Plan::where(
                    'stripe_price_id',
                    $stripeSub['items']['data'][0]['price']['id'] ?? null
                )->first();

                return response()->json([
                    'synced' => true,
                    'plan'   => $plan ? $plan->name : 'Unknown',
                    'status' => $stripeSub['status'] ?? 'unknown',
                ]);
            }
        }

        return response()->json(['synced' => false, 'message' => 'No active subscription found in Stripe.']);
    }

    /**
     * Create a Stripe Billing Portal session so the user can manage
     * their subscription (cancel, update payment method, view invoices).
     *
     * POST /api/billing/portal
     */
    public function billingPortal(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->stripe_customer_id) {
            return response()->json(['message' => 'No billing account found.'], 404);
        }

        $session = $this->callStripe('POST', '/billing_portal/sessions', [
            'customer'   => $user->stripe_customer_id,
            'return_url' => config('app.frontend_url') . '/dashboard',
        ]);

        if (! $session || ! isset($session['url'])) {
            return response()->json(['message' => 'Stripe operation failed.', 'error' => 'stripe_error'], 422);
        }

        return response()->json([
            'portal_url' => $session['url'],
        ]);
    }

    // ──────────────────────────────────────────────────────────────────────

    /**
     * Upgrade (or downgrade) an existing active subscription to a different plan.
     * Updates the Stripe subscription item price in-place with proration.
     * No new Stripe subscription is created — the existing one is modified.
     *
     * POST /api/v1/checkout/upgrade
     * Body: { "plan_code": "premium" }
     */
    public function upgradePlan(Request $request): JsonResponse
    {
        $data = $request->validate([
            'plan_code' => ['required', 'string', 'exists:plans,code'],
        ]);

        /** @var User $user */
        $user = $request->user();

        // Find the user's current active subscription
        $subscription = Subscription::query()
            ->with('plan')
            ->where('user_id', $user->id)
            ->whereIn('sub_status', [
                SubscriptionStatus::Active->value,
                SubscriptionStatus::Trialing->value,
            ])
            ->where(function ($q) {
                $q->whereNull('current_period_end')
                    ->orWhere('current_period_end', '>=', now());
            })
            ->orderByDesc('current_period_end')
            ->first();

        if (! $subscription) {
            return response()->json(['message' => 'No active subscription found to upgrade.'], 404);
        }

        $newPlan = Plan::where('code', $data['plan_code'])->where('is_active', true)->firstOrFail();

        if (! $newPlan->stripe_price_id) {
            return response()->json(['message' => 'This plan is not available for purchase.'], 422);
        }

        // Prevent no-op upgrades
        if ($subscription->plan && $subscription->plan->code === $data['plan_code']) {
            return response()->json(['message' => 'You are already on this plan.'], 422);
        }

        $stripeSubId = $subscription->provider_subscription_id;

        // Free-plan subscriptions are local-only — Stripe has no record of them.
        // Route the user to a normal checkout session instead.
        if ($subscription->provider === 'free' || str_starts_with((string) $stripeSubId, 'free_')) {
            return response()->json([
                'message'        => 'Please complete a normal checkout to upgrade from the free plan.',
                'needs_checkout' => true,
            ], 422);
        }

        if (! $stripeSubId) {
            return response()->json(['message' => 'Subscription ID missing. Please contact support.'], 500);
        }

        // Fetch the Stripe subscription to get the subscription item ID
        $stripeSub = $this->callStripe('GET', '/subscriptions/' . $stripeSubId);

        if (! $stripeSub) {
            return response()->json(['message' => 'Stripe operation failed.', 'error' => 'stripe_error'], 422);
        }

        $itemId = $stripeSub['items']['data'][0]['id'] ?? null;

        if (! $itemId) {
            return response()->json(['message' => 'Could not find subscription item.'], 500);
        }

        // Update the subscription to the new price (Stripe handles prorations)
        $updated = $this->callStripe('POST', '/subscriptions/' . $stripeSubId, [
            'items'              => [['id' => $itemId, 'price' => $newPlan->stripe_price_id]],
            'proration_behavior' => 'create_prorations',
        ]);

        if (! $updated) {
            return response()->json(['message' => 'Stripe operation failed.', 'error' => 'stripe_error'], 422);
        }

        // Sync updated subscription to local DB
        $this->processor->syncFromStripeObject($user, $updated);

        Log::info('[Billing] Plan upgraded', [
            'user_id'  => $user->id,
            'from'     => $subscription->plan?->code,
            'to'       => $newPlan->code,
            'stripe_sub' => $stripeSubId,
        ]);

        return response()->json([
            'upgraded' => true,
            'plan'     => $newPlan->name,
            'message'  => "Successfully switched to the {$newPlan->name} plan.",
        ]);
    }

    /**
     * Verify a completed Stripe Checkout Session and sync the subscription.
     * Called by the frontend after the user returns from Stripe with ?checkout=success.
     * This ensures subscriptions activate even when the webhook hasn't fired yet.
     *
     * POST /api/checkout/verify
     * Body: { "session_id": "cs_test_xxx" }
     */
    public function verifyCheckoutSession(Request $request): JsonResponse
    {
        $data = $request->validate([
            'session_id' => ['required', 'string'],
        ]);

        /** @var User $user */
        $user = $request->user();

        // Fetch the checkout session from Stripe
        $session = $this->callStripe('GET', '/checkout/sessions/' . $data['session_id']);

        if (! $session) {
            return response()->json(['message' => 'Stripe operation failed.', 'error' => 'stripe_error'], 422);
        }

        // Only process complete, paid sessions
        if (($session['status'] ?? '') !== 'complete' || ($session['payment_status'] ?? '') !== 'paid') {
            return response()->json(['activated' => false, 'message' => 'Payment not yet complete.'], 202);
        }

        // Security: make sure this session belongs to the authenticated user
        $sessionUserId = $session['metadata']['user_id'] ?? null;
        if ((string) $sessionUserId !== (string) $user->id) {
            return response()->json(['message' => 'Session does not belong to this account.'], 403);
        }

        $stripeSubId = is_array($session['subscription'])
            ? ($session['subscription']['id'] ?? null)
            : ($session['subscription'] ?? null);

        if (! $stripeSubId) {
            return response()->json(['activated' => false, 'message' => 'No subscription in session.'], 202);
        }

        // Fetch the full subscription object
        $stripeSub = $this->callStripe('GET', '/subscriptions/' . $stripeSubId);

        if (! $stripeSub) {
            return response()->json(['activated' => false, 'message' => 'Could not fetch subscription.'], 202);
        }

        // Sync subscription to local DB (same logic as webhook)
        $this->processor->syncFromStripeObject($user, $stripeSub);

        $plan = Plan::where('stripe_price_id',
            $stripeSub['items']['data'][0]['price']['id'] ?? null
        )->first();

        return response()->json([
            'activated' => true,
            'plan'      => $plan ? $plan->name : ($session['metadata']['plan_code'] ?? 'unknown'),
        ]);
    }

    // ──────────────────────────────────────────────────────────────────────

    /**
     * Activate the Free plan for a new user (no payment required).
     * Creates a local Subscription record without a Stripe subscription ID.
     * Idempotent: if the user already has an active free subscription the
     * existing record is returned as-is so the frontend can safely call this
     * multiple times.
     *
     * POST /api/v1/subscription/activate-free
     */
    public function activateFreePlan(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Check for any already-active subscription (paid or free)
        $existing = Subscription::query()
            ->with('plan')
            ->where('user_id', $user->id)
            ->whereIn('sub_status', [
                SubscriptionStatus::Active->value,
                SubscriptionStatus::Trialing->value,
            ])
            ->where(function ($q) {
                $q->whereNull('current_period_end')
                    ->orWhere('current_period_end', '>=', now());
            })
            ->first();

        if ($existing) {
            return response()->json([
                'activated' => true,
                'plan'      => $existing->plan?->name ?? 'Free',
                'message'   => 'You already have an active subscription.',
            ]);
        }

        $freePlan = Plan::where('code', 'free')->where('is_active', true)->first();

        if (! $freePlan) {
            return response()->json(['message' => 'Free plan is not available.'], 503);
        }

        Subscription::create([
            'user_id'                  => $user->id,
            'plan_id'                  => $freePlan->id,
            'provider'                 => 'free',
            'provider_subscription_id' => 'free_' . $user->id,
            'sub_status'               => SubscriptionStatus::Active->value,
            'current_period_start'     => now()->startOfMonth(),
            'current_period_end'       => null,   // no expiry — reset is handled via period_key calc
            'cancel_at_period_end'     => false,
        ]);

        Log::info('[Billing] Free plan activated', ['user_id' => $user->id]);

        return response()->json([
            'activated' => true,
            'plan'      => $freePlan->name,
            'message'   => 'Free plan activated. You can now create an API key and start using the API.',
        ], 201);
    }

    // ──────────────────────────────────────────────────────────────────────

    /**
     * Ensure user has a Stripe Customer ID, create one if not.
     */
    private function ensureStripeCustomer(User $user): ?string
    {
        if ($user->stripe_customer_id) {
            return $user->stripe_customer_id;
        }

        $customer = $this->callStripe('POST', '/customers', [
            'email'    => $user->email,
            'name'     => $user->name,
            'metadata' => ['user_id' => $user->id],
        ]);

        if (! $customer || ! isset($customer['id'])) {
            return null;
        }

        $user->update(['stripe_customer_id' => $customer['id']]);

        return $customer['id'];
    }

}
