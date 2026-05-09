<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\UsagePeriod;
use App\Models\ApiUsageRollup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function createPlan(array $overrides = []): Plan
    {
        return Plan::create(array_merge([
            'code'            => 'basic',
            'name'            => 'Basic',
            'req_per_min'     => 60,
            'req_per_period'  => 10000,
            'period_type'     => 'billing_period',
            'stripe_price_id' => 'price_basic_test',
            'is_active'       => true,
        ], $overrides));
    }

    private function createActiveSubscription(User $user, Plan $plan): Subscription
    {
        return Subscription::create([
            'user_id'                  => $user->id,
            'plan_id'                  => $plan->id,
            'provider'                 => 'stripe',
            'provider_subscription_id' => 'sub_test_' . $user->id,
            'stripe_customer_id'       => 'cus_test_' . $user->id,
            'sub_status'               => 'active',
            'current_period_start'     => now()->subDays(5),
            'current_period_end'       => now()->addDays(25),
            'cancel_at_period_end'     => false,
        ]);
    }

    private function createApiKey(User $user, int $idx = 1): array
    {
        $plain = 'vk_live_' . str_pad((string) $user->id, 8, '0', STR_PAD_LEFT)
                             . str_pad((string) $idx,      48, 'a', STR_PAD_RIGHT);
        $plain = substr($plain, 0, 56); // keep total length consistent
        $key   = $user->apiKeys()->create([
            'name'     => "Test Key {$idx}",
            'prefix'   => substr($plain, 0, 20),
            'key_hash' => hash('sha256', $plain),
        ]);
        return [$key, $plain];
    }

    // -------------------------------------------------------------------------
    // Missing API key → 401
    // -------------------------------------------------------------------------

    public function test_request_without_api_key_returns_401(): void
    {
        $this->getJson('/api/v1/vehicles')->assertStatus(401);
    }

    // -------------------------------------------------------------------------
    // Invalid API key → 401
    // -------------------------------------------------------------------------

    public function test_request_with_invalid_api_key_returns_401(): void
    {
        $this->getJson('/api/v1/vehicles', ['X-API-Key' => 'vk_live_invalid'])
             ->assertStatus(401);
    }

    // -------------------------------------------------------------------------
    // No subscription → 402
    // -------------------------------------------------------------------------

    public function test_request_without_subscription_returns_402(): void
    {
        $user = User::factory()->create();
        [, $plain] = $this->createApiKey($user);

        $this->getJson('/api/v1/vehicles', ['X-API-Key' => $plain])
             ->assertStatus(402);
    }

    // -------------------------------------------------------------------------
    // Period limit exhausted → 429
    // -------------------------------------------------------------------------

    public function test_request_exceeding_period_limit_returns_429(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan(['req_per_period' => 10]);
        $sub  = $this->createActiveSubscription($user, $plan);
        [$key, $plain] = $this->createApiKey($user);

        // Compute the same period_key the middleware will derive for billing_period type
        $periodStart = $sub->current_period_start;
        $periodEnd   = $sub->current_period_end;
        $periodKey   = 'bill:' . $periodStart->toDateString() . '_' . $periodEnd->toDateString();

        // Seed a UsagePeriod that the middleware will find/create
        $period = UsagePeriod::create([
            'user_id'       => $user->id,
            'period_start'  => $periodStart,
            'period_end'    => $periodEnd,
            'period_key'    => $periodKey,
            'period_status' => 'open',
        ]);

        // Exhaust period quota for this API key
        ApiUsageRollup::create([
            'usage_period_id' => $period->id,
            'api_key_id'      => $key->id,
            'requests'        => 10, // equals req_per_period
            'last_request_at' => now(),
        ]);

        $this->getJson('/api/v1/vehicles', ['X-API-Key' => $plain])
             ->assertStatus(429);
    }

    // -------------------------------------------------------------------------
    // Active subscription with quota → 200
    // -------------------------------------------------------------------------

    public function test_request_with_valid_key_and_subscription_returns_200(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan();
        $sub  = $this->createActiveSubscription($user, $plan);
        [, $plain] = $this->createApiKey($user);

        $this->getJson('/api/v1/vehicles?per_page=1', ['X-API-Key' => $plain])
             ->assertOk();
    }

    // -------------------------------------------------------------------------
    // Multi-key: combined usage across two API keys must not exceed period limit
    // -------------------------------------------------------------------------

    public function test_two_api_keys_cannot_exceed_combined_period_limit(): void
    {
        $user  = User::factory()->create();
        $plan  = $this->createPlan(['req_per_period' => 5]);
        $sub   = $this->createActiveSubscription($user, $plan);
        [$key1, $plain1] = $this->createApiKey($user, 1);
        [$key2, $plain2] = $this->createApiKey($user, 2);

        $periodKey = 'bill:' . $sub->current_period_start->toDateString()
                             . '_' . $sub->current_period_end->toDateString();

        $period = UsagePeriod::create([
            'user_id'       => $user->id,
            'period_start'  => $sub->current_period_start,
            'period_end'    => $sub->current_period_end,
            'period_key'    => $periodKey,
            'period_status' => 'open',
        ]);

        // Key1 already consumed 4 out of 5 allowed requests
        ApiUsageRollup::create([
            'usage_period_id' => $period->id,
            'api_key_id'      => $key1->id,
            'requests'        => 4,
            'last_request_at' => now(),
        ]);

        // Key2 gets the 5th request — must be allowed
        $this->getJson('/api/v1/vehicles?per_page=1', ['X-API-Key' => $plain2])
             ->assertOk();

        // 6th request via key2 must be blocked (combined limit across both keys = 5)
        $this->getJson('/api/v1/vehicles?per_page=1', ['X-API-Key' => $plain2])
             ->assertStatus(429);

        // Key1 must also be blocked now (period limit exhausted)
        $this->getJson('/api/v1/vehicles?per_page=1', ['X-API-Key' => $plain1])
             ->assertStatus(429)
             ->assertJsonFragment(['limit_type' => 'period']);
    }

    // -------------------------------------------------------------------------
    // X-RateLimit headers are present on successful responses
    // -------------------------------------------------------------------------

    public function test_rate_limit_headers_present_on_success(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan(['req_per_period' => 1000]);
        $this->createActiveSubscription($user, $plan);
        [, $plain] = $this->createApiKey($user);

        $response = $this->getJson('/api/v1/vehicles?per_page=1', ['X-API-Key' => $plain]);

        $response->assertOk()
                 ->assertHeader('X-RateLimit-Limit',     '1000')
                 ->assertHeader('X-RateLimit-Remaining', '999');
    }
}
