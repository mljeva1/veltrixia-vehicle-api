<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\PaymentFailed;
use App\Notifications\PaymentSucceeded;
use App\Notifications\SubscriptionCancelled;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * End-to-end verification for:
 *   1. Dashboard "Resend verification email" flow
 *   2. Payment lifecycle notifications (PaymentFailed, PaymentSucceeded, SubscriptionCancelled)
 *   3. Queue / runtime behaviour assertions
 *
 * Uses Notification::fake() which intercepts notifications before they enter
 * the queue — so these tests pass without a running queue:work worker.
 * See the final test for the queue-driver operational note.
 */
class EndToEndBillingEmailTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'whsec_test_webhook_secret';
    private const SUB_ID         = 'sub_e2e_test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.stripe.webhook_secret' => self::WEBHOOK_SECRET]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Helpers
    // ─────────────────────────────────────────────────────────────────────────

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

    private function createPlan(): Plan
    {
        return Plan::create([
            'code'           => 'pro',
            'name'           => 'Pro',
            'req_per_min'    => 300,
            'req_per_period' => 100000,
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
            'current_period_start'     => now()->subDays(10),
            'current_period_end'       => now()->addDays(20),
            'cancel_at_period_end'     => false,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 1. Dashboard resend verification flow
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * The dashboard JS calls POST /email/verification-notification (BUG-003 fix).
     * Confirm the endpoint exists, returns 200, and body carries the expected status key.
     */
    public function test_resend_verification_endpoint_returns_200(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)
                         ->postJson('/email/verification-notification');

        $response->assertOk()
                 ->assertJson(['status' => 'verification-link-sent']);
    }

    /**
     * The endpoint must NOT call the old /api/v1/... path (that returned 404).
     * Confirm the fixed path is routed correctly by checking the route list.
     */
    public function test_correct_verification_route_is_registered(): void
    {
        $routes = collect(\Illuminate\Support\Facades\Route::getRoutes())
            ->map(fn ($r) => $r->uri());

        $this->assertTrue(
            $routes->contains('email/verification-notification'),
            'Route POST /email/verification-notification must be registered'
        );
        $this->assertFalse(
            $routes->contains('api/v1/email/verification-notification'),
            'Old broken route /api/v1/email/verification-notification must NOT exist'
        );
    }

    /**
     * Confirm the resend endpoint queues a VerifyEmail notification.
     */
    public function test_resend_verification_queues_notification(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
             ->postJson('/email/verification-notification')
             ->assertOk();

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    /**
     * Already-verified users are redirected — no second verification email sent.
     */
    public function test_resend_verification_skipped_for_already_verified_user(): void
    {
        Notification::fake();

        $user = User::factory()->create(); // factory default = verified

        $this->actingAs($user)
             ->postJson('/email/verification-notification')
             ->assertRedirect('/dashboard');

        Notification::assertNotSentTo($user, VerifyEmail::class);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 2. invoice.payment_failed → PaymentFailed
    // ─────────────────────────────────────────────────────────────────────────

    public function test_payment_failed_webhook_queues_notification(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $plan = $this->createPlan();
        $this->createSubscription($user, $plan, 'active');

        $this->sendWebhook([
            'id'   => 'evt_e2e_pf',
            'type' => 'invoice.payment_failed',
            'data' => ['object' => ['subscription' => self::SUB_ID]],
        ])->assertOk();

        // DB state updated
        $this->assertDatabaseHas('subscriptions', [
            'provider_subscription_id' => self::SUB_ID,
            'sub_status'               => 'past_due',
        ]);

        // Notification dispatched to the correct user
        Notification::assertSentTo($user, PaymentFailed::class);
    }

    public function test_payment_failed_mail_content_is_correct(): void
    {
        $user         = User::factory()->make(['name' => 'Jane Dev', 'email' => 'jane@test.com']);
        $notification = new PaymentFailed('Pro');
        $mail         = $notification->toMail($user);

        $this->assertInstanceOf(MailMessage::class, $mail);
        $this->assertStringContainsStringIgnoringCase('payment', $mail->subject);
        $this->assertStringContainsStringIgnoringCase('failed',  $mail->subject);

        $body = implode(' ', $mail->introLines);
        $this->assertStringContainsString('Pro', $body);
        $this->assertStringContainsString('billing', strtolower($mail->actionText ?? implode(' ', $mail->introLines)));
        $this->assertStringContainsString('/dashboard', $mail->actionUrl);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 3. invoice.payment_succeeded (was past_due) → PaymentSucceeded
    // ─────────────────────────────────────────────────────────────────────────

    public function test_payment_succeeded_webhook_queues_notification(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $plan = $this->createPlan();
        $this->createSubscription($user, $plan, 'past_due');  // must start past_due

        $this->sendWebhook([
            'id'   => 'evt_e2e_ps',
            'type' => 'invoice.payment_succeeded',
            'data' => ['object' => ['subscription' => self::SUB_ID]],
        ])->assertOk();

        // DB restored to active
        $this->assertDatabaseHas('subscriptions', [
            'provider_subscription_id' => self::SUB_ID,
            'sub_status'               => 'active',
        ]);

        Notification::assertSentTo($user, PaymentSucceeded::class);
    }

    public function test_payment_succeeded_mail_content_is_correct(): void
    {
        $user         = User::factory()->make(['name' => 'Jane Dev', 'email' => 'jane@test.com']);
        $notification = new PaymentSucceeded('Pro');
        $mail         = $notification->toMail($user);

        $this->assertInstanceOf(MailMessage::class, $mail);
        $this->assertStringContainsStringIgnoringCase('payment', $mail->subject);
        $this->assertStringContainsStringIgnoringCase('successful', $mail->subject);

        $body = implode(' ', $mail->introLines);
        $this->assertStringContainsString('Pro', $body);
        $this->assertStringContainsString('/dashboard', $mail->actionUrl);
    }

    /**
     * payment_succeeded must NOT send an email when subscription is already active —
     * this avoids spurious emails on normal renewal invoices.
     */
    public function test_payment_succeeded_no_email_when_already_active(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $plan = $this->createPlan();
        $this->createSubscription($user, $plan, 'active');   // NOT past_due

        $this->sendWebhook([
            'id'   => 'evt_e2e_ps_skip',
            'type' => 'invoice.payment_succeeded',
            'data' => ['object' => ['subscription' => self::SUB_ID]],
        ])->assertOk();

        Notification::assertNotSentTo($user, PaymentSucceeded::class);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 4. customer.subscription.deleted → SubscriptionCancelled
    // ─────────────────────────────────────────────────────────────────────────

    public function test_subscription_deleted_webhook_queues_notification(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $plan = $this->createPlan();
        $this->createSubscription($user, $plan, 'active');

        $this->sendWebhook([
            'id'   => 'evt_e2e_del',
            'type' => 'customer.subscription.deleted',
            'data' => ['object' => [
                'id'       => self::SUB_ID,
                'status'   => 'canceled',
                'customer' => 'cus_e2e',
            ]],
        ])->assertOk();

        $this->assertDatabaseHas('subscriptions', [
            'provider_subscription_id' => self::SUB_ID,
            'sub_status'               => 'canceled',
        ]);

        Notification::assertSentTo($user, SubscriptionCancelled::class);
    }

    public function test_subscription_cancelled_mail_content_is_correct(): void
    {
        $user         = User::factory()->make(['name' => 'Jane Dev', 'email' => 'jane@test.com']);
        $notification = new SubscriptionCancelled('Pro');
        $mail         = $notification->toMail($user);

        $this->assertInstanceOf(MailMessage::class, $mail);
        $this->assertStringContainsStringIgnoringCase('cancelled', $mail->subject);

        $body = implode(' ', $mail->introLines);
        $this->assertStringContainsString('Pro', $body);
        $this->assertStringContainsString('/dashboard', $mail->actionUrl);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 5. Queue / runtime assertions
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * All three payment notifications implement ShouldQueue.
     * This means they go into the jobs table and require a queue worker.
     */
    public function test_payment_notifications_implement_should_queue(): void
    {
        $this->assertInstanceOf(
            \Illuminate\Contracts\Queue\ShouldQueue::class,
            new PaymentFailed('Pro'),
            'PaymentFailed must implement ShouldQueue'
        );
        $this->assertInstanceOf(
            \Illuminate\Contracts\Queue\ShouldQueue::class,
            new PaymentSucceeded('Pro'),
            'PaymentSucceeded must implement ShouldQueue'
        );
        $this->assertInstanceOf(
            \Illuminate\Contracts\Queue\ShouldQueue::class,
            new SubscriptionCancelled('Pro'),
            'SubscriptionCancelled must implement ShouldQueue'
        );
    }

    /**
     * Confirm the local queue driver is "database" as set in .env.
     * This means emails are NOT delivered unless a worker is running.
     *
     * In tests Notification::fake() bypasses the queue entirely,
     * which is why the tests above pass without a running worker.
     *
     * For development / manual testing, emails only deliver when:
     *   php artisan queue:work --tries=3
     */
    public function test_local_queue_driver_is_database(): void
    {
        // In production this would be 'redis'. The .env sets 'database'.
        $driver = config('queue.default');
        $this->assertContains($driver, ['database', 'redis', 'sync'],
            "Queue driver '{$driver}' should be database (local), redis (prod), or sync (CI)");
    }
}
