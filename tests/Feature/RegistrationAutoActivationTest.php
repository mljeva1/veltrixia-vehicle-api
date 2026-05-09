<?php

namespace Tests\Feature;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class RegistrationAutoActivationTest extends TestCase
{
    use RefreshDatabase;

    private function createFreePlan(): Plan
    {
        return Plan::create([
            'code'                 => 'free',
            'name'                 => 'Free',
            'price_cents'          => 0,
            'req_per_min'          => 10,
            'req_per_period'       => 500,
            'vin_per_period'       => 50,
            'vin_req_per_min'      => 5,
            'vin_batch_enabled'    => false,
            'vin_extended_enabled' => false,
            'batch_decode_limit'   => 0,
            'max_api_keys'         => 1,
            'period_type'          => 'billing_period',
            'is_active'            => true,
        ]);
    }

    public function test_free_plan_auto_activates_on_registration(): void
    {
        Event::fake([Registered::class]);
        $this->createFreePlan();

        $response = $this->post('/register', [
            'name'                  => 'Test User',
            'email'                 => 'auto@example.com',
            'password'              => 'Password1!',
            'password_confirmation' => 'Password1!',
        ]);

        $response->assertRedirect('/dashboard');

        $user = User::where('email', 'auto@example.com')->first();
        $this->assertNotNull($user);

        $sub = Subscription::where('user_id', $user->id)->first();
        $this->assertNotNull($sub, 'Subscription should be auto-created on registration');
        $this->assertEquals('free', $sub->provider);
        $this->assertEquals(SubscriptionStatus::Active, $sub->sub_status);
        $this->assertNull($sub->current_period_end, 'Free plan has no period end');
        $this->assertFalse((bool) $sub->cancel_at_period_end);
    }

    public function test_subscription_linked_to_correct_plan(): void
    {
        Event::fake([Registered::class]);
        $freePlan = $this->createFreePlan();

        $this->post('/register', [
            'name'                  => 'Plan Link User',
            'email'                 => 'planlink@example.com',
            'password'              => 'Password1!',
            'password_confirmation' => 'Password1!',
        ]);

        $user = User::where('email', 'planlink@example.com')->first();
        $sub  = Subscription::where('user_id', $user->id)->first();

        $this->assertEquals($freePlan->id, $sub->plan_id);
        $this->assertStringStartsWith('free_', $sub->provider_subscription_id);
        $this->assertStringContainsString((string) $user->id, $sub->provider_subscription_id);
    }

    public function test_registration_succeeds_gracefully_when_no_free_plan_exists(): void
    {
        Event::fake([Registered::class]);
        // Intentionally do NOT create a free plan

        $response = $this->post('/register', [
            'name'                  => 'No Plan User',
            'email'                 => 'noplan@example.com',
            'password'              => 'Password1!',
            'password_confirmation' => 'Password1!',
        ]);

        // Registration should still succeed — graceful degradation
        $response->assertRedirect('/dashboard');
        $this->assertAuthenticated();

        $user = User::where('email', 'noplan@example.com')->first();
        $this->assertNotNull($user);

        // No subscription created — dashboard will show activation UI
        $this->assertEquals(0, Subscription::where('user_id', $user->id)->count());
    }

    public function test_period_start_set_to_start_of_current_month(): void
    {
        Event::fake([Registered::class]);
        $this->createFreePlan();

        $this->post('/register', [
            'name'                  => 'Period User',
            'email'                 => 'period@example.com',
            'password'              => 'Password1!',
            'password_confirmation' => 'Password1!',
        ]);

        $user = User::where('email', 'period@example.com')->first();
        $sub  = Subscription::where('user_id', $user->id)->first();

        $expectedStart = now()->startOfMonth()->toDateString();
        $this->assertEquals($expectedStart, $sub->current_period_start->toDateString());
    }
}
