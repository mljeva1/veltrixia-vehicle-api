<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\PaymentFailed;
use App\Notifications\PaymentSucceeded;
use App\Notifications\SubscriptionCancelled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Sanity tests for Stripe webhook → email notification pipeline.
 *
 * Covers:
 *   - invoice.payment_failed      → PaymentFailed email sent
 *   - invoice.payment_succeeded   → PaymentSucceeded email sent (only when was past_due)
 *   - customer.subscription.deleted → SubscriptionCancelled email sent
 *   - No notification when preconditions not met (subscription already active)
 *   - No duplicate notifications on replayed webhook events (idempotency)
 */
class WebhookNotificationTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'whsec_test_webhook_secret';
    private const SUB_ID         = 'sub_notify_test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.stripe.webhook_secret' => self::WEBHOOK_SECRET]);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function sign(string $payload): string
    {
        $ts = time();
        return "t=$ts,v1=" . hash_hmac('sha256', "$ts.$payload", self::WEBHOOK_SECRET);
    }

    private function sendWebhook(array $event): \Illuminate\Testing\TestResponse
    {
        $payload = json_encode($event);
        return $this->postJson('/api/v1/stripe/webhook', $event, [
            'Stripe-Signature' => $this->sign($payload),
        ]);
    }

    private function createUser(): User
    {
        return User::factory()->create(['name' => 'Test User']);
    }

    private function createPlan(): Plan
    {
        return Plan::create([
            'code'           => 'basic',
            'name'           => 'Basic',
            'req_per_min'    => 60,
            'req_per_period' => 10000,
            'period_type'    => 'billing_period',
            'is_active'      => true,
        ]);
    }

    private function createSubscription(User $user, Plan $plan, string $status = 'active'): Subscription
    {
        return Subscription::create([
            'user_id'                  => $user->id,
            'plan_id'                  => $plan->id,
            'provider'                 => 'stripe',
            'provider_subscription_id' => self::SUB_ID,
            'sub_status'               => $status,
            'current_period_start'     => now()->subDays(5),
            'current_period_end'       => now()->addDays(25),
            'cancel_at_period_end'     => false,
        ]);
    }

    private function invoicePayload(string $type, string $eventId): array
    {
        return [
            'id'   => $eventId,
            'type' => $type,
            'data' => [
                'object' => [
                    'subscription' => self::SUB_ID,
                ],
            ],
        ];
    }

    private function deletePayload(string $eventId): array
    {
        return [
            'id'   => $eventId,
            'type' => 'customer.subscription.deleted',
            'data' => [
                'object' => [
                    'id'       => self::SUB_ID,
                    'status'   => 'canceled',
                    'customer' => 'cus_test',
                ],
            ],
        ];
    }

    // -------------------------------------------------------------------------
    // invoice.payment_failed → PaymentFailed
    // -------------------------------------------------------------------------

    public function test_payment_failed_sends_email(): void
    {
        Notification::fake();

        $user = $this->createUser();
        $plan = $this->createPlan();
        $this->createSubscription($user, $plan, 'active');

        $this->sendWebhook($this->invoicePayload('invoice.payment_failed', 'evt_pf_1'))
             ->assertOk();

        Notification::assertSentTo($user, PaymentFailed::class);
    }

    public function test_payment_failed_email_contains_plan_name(): void
    {
        Notification::fake();

        $user = $this->createUser();
        $plan = $this->createPlan();
        $this->createSubscription($user, $plan, 'active');

        $this->sendWebhook($this->invoicePayload('invoice.payment_failed', 'evt_pf_name'))
             ->assertOk();

        Notification::assertSentTo($user, PaymentFailed::class, function (PaymentFailed $n) {
            $mail = $n->toMail(new User(['name' => 'Test', 'email' => 'test@test.com']));
            return str_contains($mail->subject, 'Payment failed')
                && str_contains(implode(' ', array_column($mail->introLines, 0) + $mail->introLines), 'Basic');
        });
    }

    // -------------------------------------------------------------------------
    // invoice.payment_succeeded → PaymentSucceeded (only when was past_due)
    // -------------------------------------------------------------------------

    public function test_payment_succeeded_sends_email_when_was_past_due(): void
    {
        Notification::fake();

        $user = $this->createUser();
        $plan = $this->createPlan();
        $this->createSubscription($user, $plan, 'past_due');   // <-- starts past_due

        $this->sendWebhook($this->invoicePayload('invoice.payment_succeeded', 'evt_ps_1'))
             ->assertOk();

        Notification::assertSentTo($user, PaymentSucceeded::class);
    }

    public function test_payment_succeeded_does_not_send_email_when_already_active(): void
    {
        Notification::fake();

        $user = $this->createUser();
        $plan = $this->createPlan();
        $this->createSubscription($user, $plan, 'active');     // <-- already active

        // markActive() bails early — no Email
        $this->sendWebhook($this->invoicePayload('invoice.payment_succeeded', 'evt_ps_skip'))
             ->assertOk();

        Notification::assertNotSentTo($user, PaymentSucceeded::class);
    }

    // -------------------------------------------------------------------------
    // customer.subscription.deleted → SubscriptionCancelled
    // -------------------------------------------------------------------------

    public function test_subscription_deleted_sends_email(): void
    {
        Notification::fake();

        $user = $this->createUser();
        $plan = $this->createPlan();
        $this->createSubscription($user, $plan, 'active');

        $this->sendWebhook($this->deletePayload('evt_del_1'))
             ->assertOk();

        Notification::assertSentTo($user, SubscriptionCancelled::class);
    }

    // -------------------------------------------------------------------------
    // Idempotency — duplicate event must NOT send a second notification
    // -------------------------------------------------------------------------

    public function test_duplicate_webhook_sends_notification_only_once(): void
    {
        Notification::fake();

        $user = $this->createUser();
        $plan = $this->createPlan();
        $this->createSubscription($user, $plan, 'active');

        $event = $this->deletePayload('evt_dup_notify');

        $this->sendWebhook($event)->assertOk();   // first delivery — processed
        $this->sendWebhook($event)->assertOk();   // replay  — skipped by idempotency

        // Exactly one SubscriptionCancelled notification, not two
        Notification::assertSentToTimes($user, SubscriptionCancelled::class, 1);
    }

    public function test_duplicate_invoice_failed_sends_notification_only_once(): void
    {
        Notification::fake();

        $user = $this->createUser();
        $plan = $this->createPlan();
        $this->createSubscription($user, $plan, 'active');

        $event = $this->invoicePayload('invoice.payment_failed', 'evt_dup_pf');

        $this->sendWebhook($event)->assertOk();
        $this->sendWebhook($event)->assertOk();

        Notification::assertSentToTimes($user, PaymentFailed::class, 1);
    }
}
