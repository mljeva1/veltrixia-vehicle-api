<?php

namespace App\Services;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\PaymentFailed;
use App\Notifications\PaymentSucceeded;
use App\Notifications\SubscriptionCancelled;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Single source of truth for all Stripe event handling logic.
 *
 * Used by:
 *   - StripeWebhookController  (real-time inbound webhooks)
 *   - RetryStripeWebhook job   (deferred retry of failed events)
 *   - BillingController        (on-demand subscription sync)
 *
 * Keeping the logic here means controller/job changes are always in sync.
 */
class StripeEventProcessor
{
    /** Event types this processor can handle. */
    public const HANDLED_EVENTS = [
        'checkout.session.completed',
        'customer.subscription.created',
        'customer.subscription.updated',
        'customer.subscription.deleted',
        'invoice.payment_failed',
        'invoice.payment_succeeded',
    ];

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Route an event type to the correct handler.
     *
     * @throws \Throwable if anything unexpected occurs
     */
    public function process(string $type, array $object): void
    {
        match ($type) {
            'checkout.session.completed'    => $this->handleCheckoutCompleted($object),
            'customer.subscription.created',
            'customer.subscription.updated' => $this->syncSubscription($object),
            'customer.subscription.deleted' => $this->cancelSubscription($object),
            'invoice.payment_failed'        => $this->markPastDue($object),
            'invoice.payment_succeeded'     => $this->markActive($object),
            default => null,
        };
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Handle checkout.session.completed — activate the subscription immediately
     * after a customer completes the Stripe Checkout flow.
     *
     * Period dates may not yet be available here; the subsequent
     * customer.subscription.created event fills them in.
     */
    public function handleCheckoutCompleted(array $data): void
    {
        if (($data['mode'] ?? '') !== 'subscription' || ($data['payment_status'] ?? '') !== 'paid') {
            return;
        }

        $customerId  = $data['customer'] ?? null;
        $stripeSubId = is_array($data['subscription'])
            ? ($data['subscription']['id'] ?? null)
            : ($data['subscription'] ?? null);

        if (! $stripeSubId) {
            Log::warning('[StripeEventProcessor] checkout.session.completed: no subscription ID in payload');
            return;
        }

        $metaUserId = $data['metadata']['user_id'] ?? null;
        $user = $metaUserId
            ? User::find((int) $metaUserId)
            : ($customerId ? User::where('stripe_customer_id', $customerId)->first() : null);

        if (! $user) {
            Log::warning('[StripeEventProcessor] checkout.session.completed: user not found', [
                'metadata_user_id' => $metaUserId,
                'customer_id'      => $customerId,
            ]);
            return;
        }

        if (! $user->stripe_customer_id && $customerId) {
            $user->update(['stripe_customer_id' => $customerId]);
        }

        $planCode = $data['metadata']['plan_code'] ?? null;
        $plan     = $planCode ? Plan::where('code', $planCode)->first() : null;

        $sub          = Subscription::firstOrNew(['provider_subscription_id' => $stripeSubId]);
        $sub->user_id = $user->id;
        $sub->fill([
            'plan_id'                  => $plan?->id ?? $sub->plan_id,
            'provider'                 => 'stripe',
            'provider_subscription_id' => $stripeSubId,
            'sub_status'               => SubscriptionStatus::Active,
            'cancel_at_period_end'     => false,
        ])->save();

        // Cancel any lingering free-plan subscriptions now that the user has a paid plan
        Subscription::where('user_id', $user->id)
            ->where('provider', 'free')
            ->where('sub_status', SubscriptionStatus::Active->value)
            ->update(['sub_status' => SubscriptionStatus::Canceled->value]);

        Log::info('[StripeEventProcessor] checkout.session.completed: subscription activated', [
            'user_id'    => $user->id,
            'plan_code'  => $planCode,
            'stripe_sub' => $stripeSubId,
        ]);
    }

    /**
     * Sync a customer.subscription.created or customer.subscription.updated event
     * to the local subscriptions table.
     */
    public function syncSubscription(array $data): void
    {
        $stripeSubId = $data['id'] ?? null;
        $customerId  = $data['customer'] ?? null;

        if (! $stripeSubId || ! $customerId) {
            return;
        }

        $stripePriceId = $data['items']['data'][0]['price']['id'] ?? null;
        $plan          = $stripePriceId ? Plan::where('stripe_price_id', $stripePriceId)->first() : null;
        $sub           = Subscription::firstOrNew(['provider_subscription_id' => $stripeSubId]);

        if (! $sub->user_id) {
            $user = User::where('stripe_customer_id', $customerId)->first();
            if (! $user) {
                return;
            }
            $sub->user_id = $user->id;
        }

        $sub->fill([
            'plan_id'                  => $plan?->id ?? $sub->plan_id,
            'provider'                 => 'stripe',
            'provider_subscription_id' => $stripeSubId,
            'sub_status'               => SubscriptionStatus::from($data['status'] ?? 'incomplete'),
            'current_period_start'     => $this->extractPeriodStart($data),
            'current_period_end'       => $this->extractPeriodEnd($data),
            'cancel_at_period_end'     => (bool) ($data['cancel_at_period_end'] ?? false),
            'canceled_at'              => isset($data['canceled_at'])
                ? Carbon::createFromTimestamp($data['canceled_at'])
                : null,
        ])->save();

        // Persist stripe_customer_id on the user row if not already stored
        if (isset($data['customer'])) {
            $user ??= User::find($sub->user_id);
            if ($user && ! $user->stripe_customer_id) {
                $user->update(['stripe_customer_id' => $data['customer']]);
            }
        }
    }

    /**
     * Handle customer.subscription.deleted — mark local record as canceled.
     */
    public function cancelSubscription(array $data): void
    {
        $subscription = Subscription::with('user', 'plan')
            ->where('provider_subscription_id', $data['id'] ?? '')
            ->first();

        if (! $subscription) {
            return;
        }

        $subscription->update([
            'sub_status'  => SubscriptionStatus::Canceled->value,
            'canceled_at' => now(),
        ]);

        if ($subscription->user) {
            $subscription->user->notify(new SubscriptionCancelled(
                $subscription->plan?->name ?? 'Unknown',
            ));
        }
    }

    /**
     * Handle invoice.payment_failed — mark subscription as past_due.
     */
    public function markPastDue(array $data): void
    {
        $stripeSubId = $data['subscription'] ?? null;
        if (! $stripeSubId) {
            return;
        }

        $subscription = Subscription::with('user', 'plan')
            ->where('provider_subscription_id', $stripeSubId)
            ->first();

        if (! $subscription) {
            return;
        }

        $subscription->update(['sub_status' => SubscriptionStatus::PastDue->value]);

        if ($subscription->user) {
            $subscription->user->notify(new PaymentFailed(
                $subscription->plan?->name ?? 'Unknown',
            ));
        }
    }

    /**
     * Handle invoice.payment_succeeded — restore subscription to active
     * if it was previously past_due.
     */
    public function markActive(array $data): void
    {
        $stripeSubId = $data['subscription'] ?? null;
        if (! $stripeSubId) {
            return;
        }

        $subscription = Subscription::with('user', 'plan')
            ->where('provider_subscription_id', $stripeSubId)
            ->where('sub_status', SubscriptionStatus::PastDue->value)
            ->first();

        if (! $subscription) {
            return;
        }

        $subscription->update(['sub_status' => SubscriptionStatus::Active->value]);

        if ($subscription->user) {
            $subscription->user->notify(new PaymentSucceeded(
                $subscription->plan?->name ?? 'Unknown',
            ));
        }
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Sync a full Stripe subscription object (fetched via API) to the local DB.
     * Used by BillingController::verifyCheckoutSession() and upgradePlan().
     *
     * @param  User  $user   the user who owns this subscription
     * @param  array $data   the full Stripe subscription object
     */
    public function syncFromStripeObject(User $user, array $data): void
    {
        $stripeSubId   = $data['id'] ?? null;
        $stripePriceId = $data['items']['data'][0]['price']['id'] ?? null;

        if (! $stripeSubId) {
            return;
        }

        $plan = $stripePriceId ? Plan::where('stripe_price_id', $stripePriceId)->first() : null;

        $sub          = Subscription::firstOrNew(['provider_subscription_id' => $stripeSubId]);
        $sub->user_id = $user->id;

        $sub->fill([
            'plan_id'                  => $plan?->id ?? $sub->plan_id,
            'provider'                 => 'stripe',
            'provider_subscription_id' => $stripeSubId,
            'sub_status'               => SubscriptionStatus::from($data['status'] ?? 'incomplete'),
            'current_period_start'     => $this->extractPeriodStart($data),
            'current_period_end'       => $this->extractPeriodEnd($data),
            'cancel_at_period_end'     => (bool) ($data['cancel_at_period_end'] ?? false),
            'canceled_at'              => isset($data['canceled_at'])
                ? Carbon::createFromTimestamp($data['canceled_at'])
                : null,
        ])->save();

        if (! $user->stripe_customer_id && isset($data['customer'])) {
            $user->update(['stripe_customer_id' => $data['customer']]);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Helpers
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Extract current_period_start from a Stripe subscription payload.
     *
     * Stripe's current API version stores period dates inside
     * items.data[0] rather than at the subscription root level.
     * We check both locations so we remain compatible with older and newer responses.
     */
    private function extractPeriodStart(array $data): ?Carbon
    {
        $ts = $data['current_period_start']
            ?? $data['items']['data'][0]['current_period_start']
            ?? null;

        return $ts ? Carbon::createFromTimestamp($ts) : null;
    }

    /**
     * Extract current_period_end from a Stripe subscription payload.
     *
     * @see extractPeriodStart()
     */
    private function extractPeriodEnd(array $data): ?Carbon
    {
        $ts = $data['current_period_end']
            ?? $data['items']['data'][0]['current_period_end']
            ?? null;

        return $ts ? Carbon::createFromTimestamp($ts) : null;
    }
}
