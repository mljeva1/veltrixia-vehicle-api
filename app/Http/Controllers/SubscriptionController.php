<?php

namespace App\Http\Controllers;

use App\Concerns\CallsStripeApi;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Services\StripeEventProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Subscription lifecycle management.
 *
 * GET  /api/v1/user/subscription          — current subscription details
 * GET  /api/v1/subscriptions/current      — RESTful alias
 *
 * POST /api/v1/subscription/cancel        — schedule cancellation at period end
 * DELETE /api/v1/subscriptions/current    — RESTful alias
 *
 * POST /api/v1/subscription/resume        — undo a pending cancellation
 * POST /api/v1/subscriptions/current/resume — RESTful alias
 */
class SubscriptionController extends Controller
{
    use CallsStripeApi;

    public function __construct(
        private readonly StripeEventProcessor $processor,
    ) {}

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Return the authenticated user's current subscription.
     * If period dates are NULL (e.g. webhook was missed), auto-syncs from Stripe.
     */
    public function show(Request $request): JsonResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        $subscription = $this->findActiveSubscription($user);

        if (! $subscription) {
            return response()->json(['subscription' => null, 'message' => 'No active subscription.'], 200);
        }

        // Auto-heal: if period dates are missing, sync from Stripe inline.
        // This covers the case where customer.subscription.created webhook was missed.
        if (
            $subscription->provider_subscription_id &&
            ($subscription->current_period_start === null || $subscription->current_period_end === null)
        ) {
            $stripeSub = $this->callStripe('GET', '/subscriptions/' . $subscription->provider_subscription_id);
            if ($stripeSub) {
                $this->processor->syncFromStripeObject($user, $stripeSub);
                $subscription->refresh();
            }
        }

        return response()->json([
            'subscription' => $this->formatSubscription($subscription),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Schedule cancellation at the end of the current billing period.
     * The subscription stays active until then; no refund is issued.
     */
    public function cancel(Request $request): JsonResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        $subscription = $this->findActiveSubscription($user);

        if (! $subscription) {
            return response()->json(['message' => 'No active subscription to cancel.'], 404);
        }

        if ($subscription->cancel_at_period_end) {
            return response()->json(['message' => 'Subscription is already scheduled for cancellation.'], 422);
        }

        // Free-plan subscriptions are local-only — Stripe has no record of them.
        if ($subscription->provider === 'free' || str_starts_with((string) $subscription->provider_subscription_id, 'free_')) {
            $subscription->update(['cancel_at_period_end' => true]);
            Log::info('[Subscription] Free plan cancellation scheduled', ['user_id' => $user->id]);
            return response()->json([
                'message'      => 'Free plan subscription scheduled for cancellation.',
                'subscription' => $this->formatSubscription($subscription->refresh()),
            ]);
        }

        $stripeSubId = $subscription->provider_subscription_id;

        if (! $stripeSubId) {
            return response()->json(['message' => 'Subscription has no Stripe ID. Please contact support.'], 500);
        }

        $updated = $this->callStripe('POST', '/subscriptions/' . $stripeSubId, [
            'cancel_at_period_end' => 'true',
        ]);

        if (! $updated) {
            return response()->json(['message' => 'Stripe operation failed.', 'error' => 'stripe_error'], 422);
        }

        $subscription->update(['cancel_at_period_end' => true]);

        Log::info('[Subscription] Cancellation scheduled', [
            'user_id'    => $user->id,
            'stripe_sub' => $stripeSubId,
            'period_end' => $subscription->current_period_end,
        ]);

        return response()->json([
            'message'      => 'Subscription will be cancelled at the end of the current billing period.',
            'subscription' => $this->formatSubscription($subscription->refresh()),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Cancel a pending cancellation — subscription continues as normal.
     */
    public function resume(Request $request): JsonResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        $subscription = $this->findActiveSubscription($user);

        if (! $subscription) {
            return response()->json(['message' => 'No active subscription found.'], 404);
        }

        if (! $subscription->cancel_at_period_end) {
            return response()->json(['message' => 'Subscription is not scheduled for cancellation.'], 422);
        }

        // Free-plan subscriptions are local-only — Stripe has no record of them.
        if ($subscription->provider === 'free' || str_starts_with((string) $subscription->provider_subscription_id, 'free_')) {
            $subscription->update(['cancel_at_period_end' => false]);
            Log::info('[Subscription] Free plan cancellation reversed (resumed)', ['user_id' => $user->id]);
            return response()->json([
                'message'      => 'Free plan subscription resumed — no longer scheduled for cancellation.',
                'subscription' => $this->formatSubscription($subscription->refresh()),
            ]);
        }

        $stripeSubId = $subscription->provider_subscription_id;

        if (! $stripeSubId) {
            return response()->json(['message' => 'Subscription has no Stripe ID. Please contact support.'], 500);
        }

        $updated = $this->callStripe('POST', '/subscriptions/' . $stripeSubId, [
            'cancel_at_period_end' => 'false',
        ]);

        if (! $updated) {
            return response()->json(['message' => 'Stripe operation failed.', 'error' => 'stripe_error'], 422);
        }

        $subscription->update(['cancel_at_period_end' => false]);

        Log::info('[Subscription] Cancellation reversed (resumed)', [
            'user_id'    => $user->id,
            'stripe_sub' => $stripeSubId,
        ]);

        return response()->json([
            'message'      => 'Subscription resumed — no longer scheduled for cancellation.',
            'subscription' => $this->formatSubscription($subscription->refresh()),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Find the user's current active/trialing/past_due subscription (with plan eager-loaded).
     */
    private function findActiveSubscription(\App\Models\User $user): ?Subscription
    {
        return Subscription::query()
            ->with('plan')
            ->where('user_id', $user->id)
            ->whereIn('sub_status', [
                SubscriptionStatus::Active->value,
                SubscriptionStatus::Trialing->value,
                SubscriptionStatus::PastDue->value,
            ])
            ->where(function ($q) {
                $q->whereNull('current_period_end')
                    ->orWhere('current_period_end', '>=', now());
            })
            ->orderByDesc('current_period_end')
            ->first();
    }

    /**
     * Serialize a subscription to a consistent API shape.
     */
    private function formatSubscription(Subscription $sub): array
    {
        $status = $sub->sub_status instanceof SubscriptionStatus
            ? $sub->sub_status->value
            : (string) $sub->sub_status;

        return [
            'plan'                     => $sub->plan?->name,
            'plan_code'                => $sub->plan?->code,
            'status'                   => $status,
            'cancel_at_period_end'     => (bool) $sub->cancel_at_period_end,
            'current_period_start'     => $sub->current_period_start?->toDateTimeString(),
            'current_period_end'       => $sub->current_period_end?->toDateTimeString(),
            'provider_subscription_id' => $sub->provider_subscription_id,
        ];
    }
}
