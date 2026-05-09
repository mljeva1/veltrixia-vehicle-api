<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Tests for POST /api/v1/checkout/upgrade
 *
 * Upgrades (or downgrades) an existing active Stripe subscription to a
 * different plan by swapping the price item in-place with proration.
 *
 * Route is inside auth:sanctum + verified middleware groups.
 */
class CheckoutUpgradeTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────────────────────────────────
    // Helpers
    // ──────────────────────────────────────────────────────────────────────────

    private function createPlan(string $code, string $priceId = null, bool $active = true): Plan
    {
        return Plan::create([
            'code'            => $code,
            'name'            => ucfirst($code),
            'req_per_min'     => 60,
            'req_per_period'  => 10000,
            'period_type'     => 'billing_period',
            'stripe_price_id' => $priceId ?? "price_{$code}_test",
            'is_active'       => $active,
        ]);
    }

    private function subscribeUser(User $user, Plan $plan, string $stripeSubId = 'sub_test123'): Subscription
    {
        return Subscription::create([
            'user_id'                  => $user->id,
            'plan_id'                  => $plan->id,
            'provider'                 => 'stripe',
            'provider_subscription_id' => $stripeSubId,
            'sub_status'               => SubscriptionStatus::Active->value,
            'current_period_start'     => now()->subDays(5),
            'current_period_end'       => now()->addDays(25),
            'cancel_at_period_end'     => false,
        ]);
    }

    private function fakeStripeUpgrade(Plan $fromPlan, Plan $toPlan, string $stripeSubId = 'sub_test123'): void
    {
        Http::fake([
            // Fetch current subscription to get item ID
            "api.stripe.com/v1/subscriptions/{$stripeSubId}" => Http::response([
                'id'                   => $stripeSubId,
                'status'               => 'active',
                'customer'             => 'cus_test',
                'current_period_start' => now()->subDays(5)->timestamp,
                'current_period_end'   => now()->addDays(25)->timestamp,
                'cancel_at_period_end' => false,
                'items'                => [
                    'data' => [[
                        'id'    => 'si_item123',
                        'price' => ['id' => $fromPlan->stripe_price_id],
                    ]],
                ],
            ], 200),
            // Update the subscription price
            "api.stripe.com/v1/subscriptions/{$stripeSubId}" => Http::response([
                'id'                   => $stripeSubId,
                'status'               => 'active',
                'customer'             => 'cus_test',
                'current_period_start' => now()->subDays(5)->timestamp,
                'current_period_end'   => now()->addDays(25)->timestamp,
                'cancel_at_period_end' => false,
                'items'                => [
                    'data' => [[
                        'id'    => 'si_item123',
                        'price' => ['id' => $toPlan->stripe_price_id],
                    ]],
                ],
            ], 200),
        ]);
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Happy path
    // ──────────────────────────────────────────────────────────────────────────

    public function test_user_can_upgrade_to_a_different_plan(): void
    {
        /** @var User $user */
        $user    = User::factory()->create(['stripe_customer_id' => 'cus_test']);
        $basic   = $this->createPlan('basic');
        $pro     = $this->createPlan('pro');
        $this->subscribeUser($user, $basic);
        $this->fakeStripeUpgrade($basic, $pro);
        $this->actingAs($user);

        $response = $this->postJson('/api/v1/checkout/upgrade', ['plan_code' => 'pro']);

        $response->assertOk()
                 ->assertJsonPath('upgraded', true)
                 ->assertJsonPath('plan', 'Pro');

        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $user->id,
            'plan_id' => $pro->id,
        ]);
    }

    // ──────────────────────────────────────────────────────────────────────────
    // No active subscription
    // ──────────────────────────────────────────────────────────────────────────

    public function test_upgrade_fails_when_user_has_no_active_subscription(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->createPlan('pro');
        $this->actingAs($user);

        $this->postJson('/api/v1/checkout/upgrade', ['plan_code' => 'pro'])
             ->assertStatus(404);
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Same plan
    // ──────────────────────────────────────────────────────────────────────────

    public function test_upgrade_to_current_plan_is_a_no_op_error(): void
    {
        /** @var User $user */
        $user  = User::factory()->create(['stripe_customer_id' => 'cus_test']);
        $basic = $this->createPlan('basic');
        $this->subscribeUser($user, $basic);
        $this->actingAs($user);

        $this->postJson('/api/v1/checkout/upgrade', ['plan_code' => 'basic'])
             ->assertStatus(422)
             ->assertJsonPath('message', 'You are already on this plan.');
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Auth & verification guards
    // ──────────────────────────────────────────────────────────────────────────

    public function test_upgrade_requires_authentication(): void
    {
        $this->postJson('/api/v1/checkout/upgrade', ['plan_code' => 'pro'])
             ->assertStatus(401);
    }

    public function test_upgrade_requires_verified_email(): void
    {
        /** @var User $user */
        $user  = User::factory()->unverified()->create();
        $basic = $this->createPlan('basic');
        $this->subscribeUser($user, $basic);
        $this->createPlan('pro');
        $this->actingAs($user);

        $this->postJson('/api/v1/checkout/upgrade', ['plan_code' => 'pro'])
             ->assertStatus(403)
             ->assertJsonPath('error', 'email_not_verified');
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Validation
    // ──────────────────────────────────────────────────────────────────────────

    public function test_upgrade_requires_valid_plan_code(): void
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->postJson('/api/v1/checkout/upgrade', ['plan_code' => 'nonexistent'])
             ->assertStatus(422)
             ->assertJsonValidationErrors(['plan_code']);
    }
}
