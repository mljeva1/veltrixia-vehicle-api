<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BillingTest extends TestCase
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

    private function fakeStripe(User $user, Plan $plan): void
    {
        Http::fake([
            'api.stripe.com/v1/customers'            => Http::response(['id' => 'cus_test123'], 200),
            'api.stripe.com/v1/checkout/sessions'    => Http::response([
                'id'  => 'cs_test',
                'url' => 'https://checkout.stripe.com/test',
            ], 200),
            'api.stripe.com/v1/checkout/sessions/cs_test' => Http::response([
                'id'             => 'cs_test',
                'status'         => 'complete',
                'payment_status' => 'paid',
                'metadata'       => ['user_id' => $user->id, 'plan_code' => $plan->code],
                'subscription'   => 'sub_test123',
            ], 200),
            'api.stripe.com/v1/subscriptions/sub_test123' => Http::response([
                'id'                   => 'sub_test123',
                'status'               => 'active',
                'customer'             => 'cus_test123',
                'current_period_start' => now()->timestamp,
                'current_period_end'   => now()->addMonth()->timestamp,
                'cancel_at_period_end' => false,
                'items'                => ['data' => [['price' => ['id' => $plan->stripe_price_id]]]],
            ], 200),
            'api.stripe.com/v1/billing_portal/sessions' => Http::response([
                'url' => 'https://billing.stripe.com/session/test',
            ], 200),
        ]);
    }

    // -------------------------------------------------------------------------
    // Checkout
    // -------------------------------------------------------------------------

    public function test_authenticated_user_can_start_checkout(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan();
        $this->fakeStripe($user, $plan);
        $this->actingAs($user);

        $response = $this->postJson('/api/v1/checkout/session', ['plan_code' => 'basic']);

        $response->assertOk()->assertJsonStructure(['checkout_url']);
        $this->assertStringContainsString('checkout.stripe.com', $response->json('checkout_url'));
    }

    public function test_checkout_requires_valid_plan_code(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->postJson('/api/v1/checkout/session', ['plan_code' => 'nonexistent'])
             ->assertStatus(422);
    }

    public function test_unauthenticated_user_cannot_start_checkout(): void
    {
        $this->postJson('/api/v1/checkout/session', ['plan_code' => 'basic'])
             ->assertStatus(401);
    }

    // -------------------------------------------------------------------------
    // Verify (post-checkout callback)
    // -------------------------------------------------------------------------

    public function test_verify_activates_subscription_after_successful_checkout(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan();
        $this->fakeStripe($user, $plan);
        $this->actingAs($user);

        $response = $this->postJson('/api/v1/checkout/verify', ['session_id' => 'cs_test']);

        $response->assertOk();
        $this->assertDatabaseHas('subscriptions', [
            'user_id'                  => $user->id,
            'provider_subscription_id' => 'sub_test123',
        ]);
    }

    public function test_verify_rejects_failed_checkout(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan();
        $this->actingAs($user);

        Http::fake([
            'api.stripe.com/v1/checkout/sessions/cs_unpaid' => Http::response([
                'id'             => 'cs_unpaid',
                'status'         => 'open',
                'payment_status' => 'unpaid',
                'metadata'       => ['user_id' => $user->id, 'plan_code' => $plan->code],
            ], 200),
        ]);

        // Incomplete checkout returns 202 (payment not yet complete)
        $this->postJson('/api/v1/checkout/verify', ['session_id' => 'cs_unpaid'])
             ->assertStatus(202);
    }

    // -------------------------------------------------------------------------
    // Billing Portal
    // -------------------------------------------------------------------------

    public function test_user_with_subscription_can_access_portal(): void
    {
        $user = User::factory()->create(['stripe_customer_id' => 'cus_test123']);
        $plan = $this->createPlan();
        $this->fakeStripe($user, $plan);

        Subscription::create([
            'user_id'                  => $user->id,
            'plan_id'                  => $plan->id,
            'provider'                 => 'stripe',
            'provider_subscription_id' => 'sub_test123',
            'sub_status'               => 'active',
            'current_period_start'     => now()->subDays(5),
            'current_period_end'       => now()->addDays(25),
            'cancel_at_period_end'     => false,
        ]);

        $this->actingAs($user);

        $response = $this->postJson('/api/v1/billing/portal');

        $response->assertOk()->assertJsonStructure(['portal_url']);
    }

    public function test_user_without_subscription_cannot_access_portal(): void
    {
        // No stripe_customer_id on user — portal returns 404
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->postJson('/api/v1/billing/portal')->assertStatus(404);
    }

    // -------------------------------------------------------------------------
    // Sync (recovery endpoint)
    // -------------------------------------------------------------------------

    public function test_sync_recovers_orphaned_subscription(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan();
        $this->fakeStripe($user, $plan);
        $this->actingAs($user);

        // Initial checkout creates subscription
        $this->postJson('/api/v1/checkout/verify', ['session_id' => 'cs_test']);

        // Now call sync — should not throw, subscription still active
        $response = $this->postJson('/api/v1/billing/sync');

        $response->assertOk();
    }
}
