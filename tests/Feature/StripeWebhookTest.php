<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StripeWebhookTest extends TestCase
{
    use RefreshDatabase;

    // The full secret value (including the whsec_ prefix) is used as the HMAC key,
    // matching how Stripe's own SDKs and the Stripe CLI sign events.
    private const WEBHOOK_SECRET = 'whsec_test_webhook_secret';

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.stripe.webhook_secret' => self::WEBHOOK_SECRET]);
    }

    private function sign(string $payload): string
    {
        $timestamp = time();
        $sig       = hash_hmac('sha256', "$timestamp.$payload", self::WEBHOOK_SECRET);
        return "t=$timestamp,v1=$sig";
    }

    private function sendWebhook(array $event): \Illuminate\Testing\TestResponse
    {
        $payload = json_encode($event);
        return $this->postJson('/api/v1/stripe/webhook', $event, [
            'Stripe-Signature' => $this->sign($payload),
            'Content-Type'     => 'application/json',
        ]);
    }

    private function createPlan(): Plan
    {
        return Plan::create([
            'code'            => 'basic',
            'name'            => 'Basic',
            'req_per_min'     => 60,
            'req_per_period'  => 10000,
            'period_type'     => 'billing_period',
            'stripe_price_id' => 'price_basic_test',
            'is_active'       => true,
        ]);
    }

    private function createSubscription(User $user, Plan $plan, array $overrides = []): Subscription
    {
        return Subscription::create(array_merge([
            'user_id'                  => $user->id,
            'plan_id'                  => $plan->id,
            'provider'                 => 'stripe',
            'provider_subscription_id' => 'sub_test123',
            'stripe_customer_id'       => 'cus_test123',
            'sub_status'               => 'active',
            'current_period_start'     => now()->subDays(5),
            'current_period_end'       => now()->addDays(25),
            'cancel_at_period_end'     => false,
        ], $overrides));
    }

    // -------------------------------------------------------------------------
    // Signature verification
    // -------------------------------------------------------------------------

    public function test_webhook_rejects_missing_signature(): void
    {
        $this->postJson('/api/v1/stripe/webhook', ['type' => 'ping'])
             ->assertStatus(400);
    }

    public function test_webhook_rejects_invalid_signature(): void
    {
        $this->postJson('/api/v1/stripe/webhook', ['type' => 'ping'], [
            'Stripe-Signature' => 't=0,v1=badsig',
        ])->assertStatus(400);
    }

    // -------------------------------------------------------------------------
    // customer.subscription.updated
    // -------------------------------------------------------------------------

    public function test_subscription_updated_sets_cancel_at_period_end(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan();
        $this->createSubscription($user, $plan);

        $response = $this->sendWebhook([
            'id'   => 'evt_test_upd_cancel',
            'type' => 'customer.subscription.updated',
            'data' => [
                'object' => [
                    'id'                   => 'sub_test123',
                    'status'               => 'active',
                    'customer'             => 'cus_test123',
                    'cancel_at_period_end' => true,
                    'current_period_start' => now()->subDays(5)->timestamp,
                    'current_period_end'   => now()->addDays(25)->timestamp,
                    'items'                => ['data' => [['price' => ['id' => 'price_basic_test']]]],
                ],
            ],
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('subscriptions', [
            'provider_subscription_id' => 'sub_test123',
            'cancel_at_period_end'     => true,
        ]);
    }

    public function test_subscription_updated_stores_new_status(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan();
        $this->createSubscription($user, $plan);

        $this->sendWebhook([
            'id'   => 'evt_test_upd_status',
            'type' => 'customer.subscription.updated',
            'data' => [
                'object' => [
                    'id'                   => 'sub_test123',
                    'status'               => 'past_due',
                    'customer'             => 'cus_test123',
                    'cancel_at_period_end' => false,
                    'current_period_start' => now()->subDays(5)->timestamp,
                    'current_period_end'   => now()->addDays(25)->timestamp,
                    'items'                => ['data' => [['price' => ['id' => 'price_basic_test']]]],
                ],
            ],
        ])->assertOk();

        $this->assertDatabaseHas('subscriptions', [
            'provider_subscription_id' => 'sub_test123',
            'sub_status'               => 'past_due',
        ]);
    }

    // -------------------------------------------------------------------------
    // customer.subscription.deleted
    // -------------------------------------------------------------------------

    public function test_subscription_deleted_marks_subscription_canceled(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan();
        $this->createSubscription($user, $plan);

        $this->sendWebhook([
            'id'   => 'evt_test_deleted',
            'type' => 'customer.subscription.deleted',
            'data' => [
                'object' => [
                    'id'       => 'sub_test123',
                    'status'   => 'canceled',
                    'customer' => 'cus_test123',
                ],
            ],
        ])->assertOk();

        $this->assertDatabaseHas('subscriptions', [
            'provider_subscription_id' => 'sub_test123',
            'sub_status'               => 'canceled',
        ]);
    }

    // -------------------------------------------------------------------------
    // Idempotency
    // -------------------------------------------------------------------------

    public function test_duplicate_webhook_event_is_ignored(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan();
        $this->createSubscription($user, $plan);

        $event = [
            'id'   => 'evt_duplicate',
            'type' => 'customer.subscription.updated',
            'data' => [
                'object' => [
                    'id'                   => 'sub_test123',
                    'status'               => 'active',
                    'customer'             => 'cus_test123',
                    'cancel_at_period_end' => false,
                    'current_period_start' => now()->subDays(5)->timestamp,
                    'current_period_end'   => now()->addDays(25)->timestamp,
                    'items'                => ['data' => [['price' => ['id' => 'price_basic_test']]]],
                ],
            ],
        ];

        $this->sendWebhook($event)->assertOk();
        // Second delivery of same event ID should also return 200 (idempotent)
        $this->sendWebhook($event)->assertOk();

        $this->assertDatabaseCount('stripe_webhook_events', 1);
    }

    // -------------------------------------------------------------------------
    // checkout.session.completed
    // -------------------------------------------------------------------------

    public function test_checkout_session_completed_creates_subscription(): void
    {
        $user = User::factory()->create(['stripe_customer_id' => 'cus_checkout_test']);
        $plan = $this->createPlan();

        $this->sendWebhook([
            'id'   => 'evt_checkout_completed',
            'type' => 'checkout.session.completed',
            'data' => [
                'object' => [
                    'id'             => 'cs_test_abc',
                    'mode'           => 'subscription',
                    'payment_status' => 'paid',
                    'customer'       => 'cus_checkout_test',
                    'subscription'   => 'sub_checkout_new',
                    'metadata'       => [
                        'user_id'   => (string) $user->id,
                        'plan_code' => 'basic',
                    ],
                ],
            ],
        ])->assertOk();

        $this->assertDatabaseHas('subscriptions', [
            'user_id'                  => $user->id,
            'provider_subscription_id' => 'sub_checkout_new',
            'sub_status'               => 'active',
        ]);
    }

    public function test_checkout_session_non_subscription_mode_is_ignored(): void
    {
        $user = User::factory()->create(['stripe_customer_id' => 'cus_payment_only']);
        $this->createPlan();

        $this->sendWebhook([
            'id'   => 'evt_checkout_payment',
            'type' => 'checkout.session.completed',
            'data' => [
                'object' => [
                    'id'             => 'cs_payment',
                    'mode'           => 'payment',       // <-- not subscription
                    'payment_status' => 'paid',
                    'customer'       => 'cus_payment_only',
                    'subscription'   => null,
                    'metadata'       => [],
                ],
            ],
        ])->assertOk();

        $this->assertDatabaseCount('subscriptions', 0);
    }

    // -------------------------------------------------------------------------
    // RetryStripeWebhook job — checkout.session.completed
    // -------------------------------------------------------------------------

    public function test_retry_job_handles_checkout_session_completed(): void
    {
        $user = User::factory()->create(['stripe_customer_id' => 'cus_retry_checkout']);
        $this->createPlan();

        // Simulate a 'failed' event record that the retry job will pick up
        $record = \App\Models\StripeWebhookEvent::create([
            'provider_event_id' => 'evt_retry_checkout',
            'stripe_type'       => 'checkout.session.completed',
            'stripe_status'     => 'failed',
            'payload'           => [
                'id'   => 'evt_retry_checkout',
                'type' => 'checkout.session.completed',
                'data' => [
                    'object' => [
                        'id'             => 'cs_retry_test',
                        'mode'           => 'subscription',
                        'payment_status' => 'paid',
                        'customer'       => 'cus_retry_checkout',
                        'subscription'   => 'sub_retry_checkout',
                        'metadata'       => [
                            'user_id'   => (string) $user->id,
                            'plan_code' => 'basic',
                        ],
                    ],
                ],
            ],
        ]);

        \App\Jobs\RetryStripeWebhook::dispatchSync('evt_retry_checkout');

        $this->assertDatabaseHas('subscriptions', [
            'user_id'                  => $user->id,
            'provider_subscription_id' => 'sub_retry_checkout',
            'sub_status'               => 'active',
        ]);

        $this->assertDatabaseHas('stripe_webhook_events', [
            'provider_event_id' => 'evt_retry_checkout',
            'stripe_status'     => 'processed',
        ]);
    }
}
