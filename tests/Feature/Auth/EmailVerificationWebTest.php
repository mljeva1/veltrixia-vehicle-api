<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Tests for the web email verification route:
 *   GET /email/verify/{id}/{hash}  (named: verification.verify)
 *
 * These complement the API-focused tests in EmailVerificationTest.php
 * and specifically cover the web redirect behaviour, edge cases, and
 * the already-verified short-circuit path.
 */
class EmailVerificationWebTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────────────────────────────────
    // Helpers
    // ──────────────────────────────────────────────────────────────────────────

    private function verificationUrl(User $user, int $expiresInMinutes = 60): string
    {
        return URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes($expiresInMinutes),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Happy path
    // ──────────────────────────────────────────────────────────────────────────

    public function test_valid_signed_link_marks_email_verified(): void
    {
        /** @var User $user */
        $user = User::factory()->unverified()->create();
        Event::fake();

        $response = $this->actingAs($user)->get($this->verificationUrl($user));

        Event::assertDispatched(Verified::class);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $response->assertRedirect(config('app.frontend_url') . '/dashboard?verified=1');
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Already-verified user
    // ──────────────────────────────────────────────────────────────────────────

    public function test_already_verified_user_is_redirected_to_dashboard(): void
    {
        // User whose email is already verified
        /** @var User $user */
        $user = User::factory()->create(); // factory default = verified

        $response = $this->actingAs($user)->get($this->verificationUrl($user));

        // Laravel redirects already-verified users to the "intended" destination
        // without dispatching Verified again
        $response->assertRedirect(config('app.frontend_url') . '/dashboard?verified=1');
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Invalid / tampered hash
    // ──────────────────────────────────────────────────────────────────────────

    public function test_invalid_hash_does_not_verify_email(): void
    {
        /** @var User $user */
        $user = User::factory()->unverified()->create();

        $tamperedUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1('wrong@example.com')]
        );

        $this->actingAs($user)->get($tamperedUrl);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Unauthenticated visitor
    // ──────────────────────────────────────────────────────────────────────────

    public function test_unauthenticated_user_email_is_verified_and_redirected_to_login(): void
    {
        /** @var User $user */
        $user = User::factory()->unverified()->create();

        $response = $this->get($this->verificationUrl($user));

        // The web route handles unauthenticated visitors directly:
        // it verifies the email and redirects to /login?verified=1 (not behind auth guard)
        $response->assertRedirect('/login?verified=1');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Expired link
    // ──────────────────────────────────────────────────────────────────────────

    public function test_expired_link_returns_403(): void
    {
        /** @var User $user */
        $user = User::factory()->unverified()->create();

        // URL expired 1 minute ago
        $expiredUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->subMinute(),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $response = $this->actingAs($user)->get($expiredUrl);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $response->assertStatus(403);
    }
}
