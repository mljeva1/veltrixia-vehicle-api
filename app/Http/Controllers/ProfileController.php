<?php

namespace App\Http\Controllers;

use App\Concerns\CallsStripeApi;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    use CallsStripeApi;

    /**
     * Update the authenticated user's profile (name, email, and/or password).
     *
     * PATCH /api/v1/user/profile
     *
     * Accepted fields (all optional, but at least one required):
     *   name            – display name
     *   email           – new email address (must be unique)
     *   current_password – required when changing password
     *   password        – new password
     *   password_confirmation – must match password
     */
    public function update(Request $request): JsonResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        $data = $request->validate([
            'name'                  => ['sometimes', 'string', 'max:255'],
            'email'                 => ['sometimes', 'email', 'max:255', 'unique:users,email,' . $user->id],
            'current_password'      => ['required_with:password', 'string'],
            'password'              => ['sometimes', 'confirmed', Password::min(8)],
            'password_confirmation' => ['sometimes', 'string'],
        ]);

        // Verify the current password before allowing a change
        if (isset($data['current_password'])) {
            if (! Hash::check($data['current_password'], $user->password)) {
                return response()->json([
                    'message' => 'The current password is incorrect.',
                    'errors'  => ['current_password' => ['Current password is incorrect.']],
                ], 422);
            }
        }

        $updates = [];

        if (isset($data['name'])) {
            $updates['name'] = $data['name'];
        }

        $emailChanged = false;
        if (isset($data['email']) && $data['email'] !== $user->email) {
            $updates['email'] = $data['email'];
            $emailChanged     = true;
        }

        if (isset($data['password'])) {
            $updates['password'] = Hash::make($data['password']);
        }

        if (! empty($updates)) {
            $user->update($updates);
        }

        // email_verified_at is intentionally excluded from $fillable to prevent
        // mass-assignment abuse. Use forceFill to clear it when the email changes.
        if ($emailChanged) {
            $user->forceFill(['email_verified_at' => null])->save();
        }

        $fresh = $user->fresh();

        return response()->json([
            'message' => 'Profile updated.',
            'user'    => [
                'name'              => $fresh->name,
                'email'             => $fresh->email,
                'email_verified_at' => $fresh->email_verified_at,
            ],
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Permanently delete (anonymize) the authenticated user's account — GDPR right to erasure.
     *
     * DELETE /api/v1/user
     *
     * Steps:
     *   1. Cancel any active Stripe subscription immediately (not at period end)
     *   2. Revoke all active API keys
     *   3. Anonymize PII fields (email, name, stripe_customer_id)
     *   4. Logout / revoke all Sanctum tokens
     */
    public function destroy(Request $request): JsonResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        // ── 1. Cancel Stripe subscription ────────────────────────────────────
        $activeSub = Subscription::query()
            ->where('user_id', $user->id)
            ->whereIn('sub_status', [
                SubscriptionStatus::Active->value,
                SubscriptionStatus::Trialing->value,
                SubscriptionStatus::PastDue->value,
            ])
            ->whereNotNull('provider_subscription_id')
            ->first();

        if ($activeSub && $activeSub->provider_subscription_id) {
            $this->callStripe('DELETE', '/subscriptions/' . $activeSub->provider_subscription_id);
            $activeSub->update([
                'sub_status'  => SubscriptionStatus::Canceled->value,
                'canceled_at' => now(),
            ]);
        }

        // ── 2. Revoke all active API keys ─────────────────────────────────────
        $user->apiKeys()->whereNull('revoked_at')->update(['revoked_at' => now()]);

        // ── 3. Revoke Sanctum tokens ──────────────────────────────────────────
        $user->tokens()->delete();

        // ── 4. Anonymize PII ──────────────────────────────────────────────────
        $user->forceFill([
            'name'               => 'Deleted User',
            'email'              => 'deleted_' . $user->id . '@removed.invalid',
            'stripe_customer_id' => null,
            'email_verified_at'  => null,
            'password'           => Hash::make(str()->random(64)), // irrecoverable
        ])->save();

        Auth::guard('web')->logout();

        return response()->json(['message' => 'Account deleted.'], 200);
    }
}
