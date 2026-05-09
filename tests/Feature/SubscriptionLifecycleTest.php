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
 * Tests for SubscriptionController + InvoiceController.
 *
 * Covers:
 *   GET  /api/v1/user/subscription         (show)
 *   POST /api/v1/subscription/cancel       (cancel)
 *   POST /api/v1/subscription/resume       (resume)
 *   GET  /api/v1/invoices                  (invoice history)
 */
class SubscriptionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    // ─────────────────────────────────────────────────────────────────────────
    // Helpers
    // ─────────────────────────────────────────────────────────────────────────

    private function createPlan(array $overrides = []): Plan
    {
        return Plan::create(array_merge([
            'code'            => 'pro',
            'name'            => 'Pro',
            'req_per_min'     => 300,
            'req_per_period'  => 100000,
            'period_type'     => 'billing_period',
            'stripe_price_id' => 'price_pro_test',
            'is_active'       => true,
        ], $overrides));
    }

    private function createActiveSubscription(User $user, Plan $plan, array $overrides = []): Subscription
    {
        return Subscription::create(array_merge([
            'user_id'                  => $user->id,
            'plan_id'                  => $plan->id,
            'provider'                 => 'stripe',
            'provider_subscription_id' => 'sub_test123',
            'sub_status'               => SubscriptionStatus::Active->value,
            'current_period_start'     => now()->subDays(10),
            'current_period_end'       => now()->addDays(20),
            'cancel_at_period_end'     => false,
        ], $overrides));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // show — GET /api/v1/user/subscription
    // ─────────────────────────────────────────────────────────────────────────

    public function test_show_returns_active_subscription(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan();
        $this->createActiveSubscription($user, $plan);

        $this->actingAs($user);

        $response = $this->getJson('/api/v1/user/subscription');

        $response->assertOk()
                 ->assertJsonPath('subscription.plan_code', 'pro')
                 ->assertJsonPath('subscription.status', 'active')
                 ->assertJsonPath('subscription.cancel_at_period_end', false);
    }

    public function test_show_returns_null_when_no_subscription(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        $response = $this->getJson('/api/v1/user/subscription');

        $response->assertOk()
                 ->assertJsonPath('subscription', null);
    }

    public function test_show_auto_syncs_when_period_dates_missing(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan();

        $sub = $this->createActiveSubscription($user, $plan, [
            'current_period_start' => null,
            'current_period_end'   => null,
        ]);

        Http::fake([
            'api.stripe.com/v1/subscriptions/sub_test123' => Http::response([
                'id'                   => 'sub_test123',
                'status'               => 'active',
                'customer'             => 'cus_synced',
                'current_period_start' => now()->subDays(5)->timestamp,
                'current_period_end'   => now()->addDays(25)->timestamp,
                'cancel_at_period_end' => false,
                'items'                => ['data' => [['price' => ['id' => 'price_pro_test']]]],
            ], 200),
        ]);

        $this->actingAs($user);

        $response = $this->getJson('/api/v1/user/subscription');

        $response->assertOk();
        // After auto-sync, period_end should now be set
        $this->assertNotNull($response->json('subscription.current_period_end'));
    }

    public function test_show_requires_authentication(): void
    {
        $this->getJson('/api/v1/user/subscription')->assertStatus(401);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // cancel — POST /api/v1/subscription/cancel
    // ─────────────────────────────────────────────────────────────────────────

    public function test_cancel_schedules_cancellation_at_period_end(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan();
        $this->createActiveSubscription($user, $plan);

        Http::fake([
            'api.stripe.com/v1/subscriptions/sub_test123' => Http::response([
                'id'                   => 'sub_test123',
                'status'               => 'active',
                'customer'             => 'cus_test',
                'current_period_start' => now()->subDays(10)->timestamp,
                'current_period_end'   => now()->addDays(20)->timestamp,
                'cancel_at_period_end' => true,
                'items'                => ['data' => [['price' => ['id' => 'price_pro_test']]]],
            ], 200),
        ]);

        $this->actingAs($user);

        $response = $this->postJson('/api/v1/subscription/cancel');

        $response->assertOk()
                 ->assertJsonPath('subscription.cancel_at_period_end', true);

        $this->assertDatabaseHas('subscriptions', [
            'user_id'              => $user->id,
            'cancel_at_period_end' => true,
        ]);
    }

    public function test_cancel_returns_404_when_no_subscription(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->postJson('/api/v1/subscription/cancel')->assertStatus(404);
    }

    public function test_cancel_returns_422_when_already_cancelling(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan();
        $this->createActiveSubscription($user, $plan, ['cancel_at_period_end' => true]);

        $this->actingAs($user);

        $this->postJson('/api/v1/subscription/cancel')->assertStatus(422);
    }

    public function test_cancel_requires_authentication(): void
    {
        $this->postJson('/api/v1/subscription/cancel')->assertStatus(401);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // resume — POST /api/v1/subscription/resume
    // ─────────────────────────────────────────────────────────────────────────

    public function test_resume_clears_pending_cancellation(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan();
        $this->createActiveSubscription($user, $plan, ['cancel_at_period_end' => true]);

        Http::fake([
            'api.stripe.com/v1/subscriptions/sub_test123' => Http::response([
                'id'                   => 'sub_test123',
                'status'               => 'active',
                'customer'             => 'cus_test',
                'current_period_start' => now()->subDays(10)->timestamp,
                'current_period_end'   => now()->addDays(20)->timestamp,
                'cancel_at_period_end' => false,
                'items'                => ['data' => [['price' => ['id' => 'price_pro_test']]]],
            ], 200),
        ]);

        $this->actingAs($user);

        $response = $this->postJson('/api/v1/subscription/resume');

        $response->assertOk()
                 ->assertJsonPath('subscription.cancel_at_period_end', false);

        $this->assertDatabaseHas('subscriptions', [
            'user_id'              => $user->id,
            'cancel_at_period_end' => false,
        ]);
    }

    public function test_resume_returns_404_when_no_subscription(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->postJson('/api/v1/subscription/resume')->assertStatus(404);
    }

    public function test_resume_returns_422_when_not_scheduled_to_cancel(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan();
        $this->createActiveSubscription($user, $plan, ['cancel_at_period_end' => false]);

        $this->actingAs($user);

        $this->postJson('/api/v1/subscription/resume')->assertStatus(422);
    }

    public function test_resume_requires_authentication(): void
    {
        $this->postJson('/api/v1/subscription/resume')->assertStatus(401);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // RESTful aliases — DELETE & POST /api/v1/subscriptions/current
    // ─────────────────────────────────────────────────────────────────────────

    public function test_delete_subscriptions_current_cancels_at_period_end(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan();
        $this->createActiveSubscription($user, $plan);

        Http::fake([
            'api.stripe.com/v1/subscriptions/sub_test123' => Http::response([
                'id'                   => 'sub_test123',
                'status'               => 'active',
                'customer'             => 'cus_test',
                'current_period_start' => now()->subDays(10)->timestamp,
                'current_period_end'   => now()->addDays(20)->timestamp,
                'cancel_at_period_end' => true,
                'items'                => ['data' => [['price' => ['id' => 'price_pro_test']]]],
            ], 200),
        ]);

        $this->actingAs($user);

        $this->deleteJson('/api/v1/subscriptions/current')
             ->assertOk()
             ->assertJsonPath('subscription.cancel_at_period_end', true);
    }

    public function test_post_subscriptions_current_resume_clears_cancellation(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan();
        $this->createActiveSubscription($user, $plan, ['cancel_at_period_end' => true]);

        Http::fake([
            'api.stripe.com/v1/subscriptions/sub_test123' => Http::response([
                'id'                   => 'sub_test123',
                'status'               => 'active',
                'customer'             => 'cus_test',
                'current_period_start' => now()->subDays(10)->timestamp,
                'current_period_end'   => now()->addDays(20)->timestamp,
                'cancel_at_period_end' => false,
                'items'                => ['data' => [['price' => ['id' => 'price_pro_test']]]],
            ], 200),
        ]);

        $this->actingAs($user);

        $this->postJson('/api/v1/subscriptions/current/resume')
             ->assertOk()
             ->assertJsonPath('subscription.cancel_at_period_end', false);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // invoices — GET /api/v1/invoices
    // ─────────────────────────────────────────────────────────────────────────

    public function test_invoices_returns_empty_array_when_no_stripe_customer(): void
    {
        $user = User::factory()->create(['stripe_customer_id' => null]);
        $this->actingAs($user);

        $response = $this->getJson('/api/v1/invoices');

        $response->assertOk()
                 ->assertJsonPath('invoices', []);
    }

    public function test_invoices_returns_formatted_list(): void
    {
        $user = User::factory()->create(['stripe_customer_id' => 'cus_test123']);

        Http::fake([
            'api.stripe.com/v1/invoices*' => Http::response([
                'object'   => 'list',
                'has_more' => false,
                'data'     => [
                    [
                        'id'                => 'in_001',
                        'number'            => 'INV-001',
                        'status'            => 'paid',
                        'amount_due'        => 2900,
                        'amount_paid'       => 2900,
                        'currency'          => 'usd',
                        'created'           => now()->subMonth()->timestamp,
                        'period_start'      => now()->subMonth()->subDays(30)->timestamp,
                        'period_end'        => now()->subMonth()->timestamp,
                        'hosted_invoice_url' => 'https://invoice.stripe.com/test',
                        'invoice_pdf'        => 'https://invoice.stripe.com/test.pdf',
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($user);

        $response = $this->getJson('/api/v1/invoices');

        $response->assertOk()
                 ->assertJsonCount(1, 'invoices')
                 ->assertJsonPath('invoices.0.id', 'in_001')
                 ->assertJsonPath('invoices.0.status', 'paid')
                 ->assertJsonPath('invoices.0.amount_due', 2900)
                 ->assertJsonPath('invoices.0.currency', 'USD')
                 ->assertJsonPath('has_more', false)
                 ->assertJsonPath('total', 1);
    }

    public function test_invoices_respects_limit_query_param(): void
    {
        $user = User::factory()->create(['stripe_customer_id' => 'cus_test123']);

        Http::fake([
            'api.stripe.com/v1/invoices*' => Http::response([
                'object'   => 'list',
                'has_more' => false,
                'data'     => [],
            ], 200),
        ]);

        $this->actingAs($user);

        // Should not fail; limit is clamped to 25 max
        $this->getJson('/api/v1/invoices?limit=5')->assertOk();
        $this->getJson('/api/v1/invoices?limit=999')->assertOk();
    }

    public function test_invoices_requires_authentication(): void
    {
        $this->getJson('/api/v1/invoices')->assertStatus(401);
    }

    public function test_subscriptions_invoices_alias_also_works(): void
    {
        $user = User::factory()->create(['stripe_customer_id' => null]);
        $this->actingAs($user);

        $this->getJson('/api/v1/subscriptions/invoices')->assertOk();
    }
}
