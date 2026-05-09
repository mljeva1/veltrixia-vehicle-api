<?php

namespace App\Policies;

use App\Enums\SubscriptionStatus;
use App\Models\ApiKey;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ApiKeyPolicy
{
    /**
     * Absolute hard ceiling enforced regardless of what the plan's max_api_keys
     * column says.  Protects against database misconfiguration — even if a plan
     * record is accidentally set to an unreasonably high value, no user can ever
     * exceed this limit.  Set to the maximum allowed by the highest paid plan.
     */
    public const int MAX_KEYS_PER_USER = 5;

    /**
     * Resolve how many active API keys the user is allowed based on their
     * current subscription plan.  Falls back to the Free plan limit (1).
     */
    public static function maxKeysForUser(User $user): int
    {
        $subscription = $user->subscriptions()
            ->with('plan')
            ->whereIn('sub_status', [
                SubscriptionStatus::Active->value,
                SubscriptionStatus::Trialing->value,
            ])
            ->where(fn ($q) => $q->whereNull('current_period_end')
                ->orWhere('current_period_end', '>=', now()))
            ->orderByDesc('current_period_end')
            ->first();

        if ($subscription && $subscription->plan) {
            return (int) $subscription->plan->max_api_keys;
        }

        // No paid subscription → Free plan limit
        $free = Plan::where('code', 'free')->first();
        return $free ? (int) $free->max_api_keys : 1;
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, ApiKey $apiKey): bool
    {
        return (int) $user->id === (int) $apiKey->user_id;
    }

    public function create(User $user): bool
    {
        // Use the lower of the plan limit and the absolute ceiling so a DB
        // misconfiguration can never silently grant unlimited key creation.
        $effectiveLimit = min(self::MAX_KEYS_PER_USER, self::maxKeysForUser($user));

        return $user->apiKeys()->whereNull('revoked_at')->count() < $effectiveLimit;
    }

    public function update(User $user, ApiKey $apiKey): bool
    {
        return (int) $user->id === (int) $apiKey->user_id;
    }

    public function delete(User $user, ApiKey $apiKey): bool
    {
        return (int) $user->id === (int) $apiKey->user_id;
    }

    public function restore(User $user, ApiKey $apiKey): bool
    {
        return (int) $user->id === (int) $apiKey->user_id;
    }

    public function forceDelete(User $user, ApiKey $apiKey): bool
    {
        return false;
    }
}
