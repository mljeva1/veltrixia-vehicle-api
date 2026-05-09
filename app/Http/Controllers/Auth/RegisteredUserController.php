<?php

namespace App\Http\Controllers\Auth;

use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rules;

class RegisteredUserController extends Controller
{
    /**
     * Handle an incoming registration request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->string('password')),
        ]);

        event(new Registered($user));
        Auth::login($user);

        // Auto-activate the free plan so the user lands on a ready dashboard
        // with visible quotas — no manual activation step required.
        $this->activateFreePlan($user);

        return redirect('/dashboard');
    }

    private function activateFreePlan(User $user): void
    {
        $freePlan = Plan::where('code', 'free')->where('is_active', true)->first();

        if (! $freePlan) {
            Log::warning('[Registration] Free plan not found — user registered without plan', [
                'user_id' => $user->id,
            ]);
            return; // Graceful degradation — dashboard shows activation UI
        }

        Subscription::create([
            'user_id'                  => $user->id,
            'plan_id'                  => $freePlan->id,
            'provider'                 => 'free',
            'provider_subscription_id' => 'free_' . $user->id,
            'sub_status'               => SubscriptionStatus::Active->value,
            'current_period_start'     => now()->startOfMonth(),
            'current_period_end'       => null,
            'cancel_at_period_end'     => false,
        ]);
    }
}
