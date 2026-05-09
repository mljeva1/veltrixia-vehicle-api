<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Tests for PATCH /api/v1/user/profile
 *
 * Route does NOT require email verification, but does require Sanctum auth.
 */
class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    // ──────────────────────────────────────────────────────────────────────────
    // Helpers
    // ──────────────────────────────────────────────────────────────────────────

    private function actingAsUser(array $attributes = []): User
    {
        /** @var User $user */
        $user = User::factory()->create($attributes);
        $this->actingAs($user);
        return $user;
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Happy paths
    // ──────────────────────────────────────────────────────────────────────────

    public function test_user_can_update_their_name(): void
    {
        $user = $this->actingAsUser(['name' => 'Old Name']);

        $response = $this->patchJson('/api/v1/user/profile', ['name' => 'New Name']);

        $response->assertOk()
                 ->assertJsonPath('user.name', 'New Name');

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'New Name']);
    }

    public function test_user_can_update_their_email(): void
    {
        $user = $this->actingAsUser(['email' => 'old@example.com']);

        $response = $this->patchJson('/api/v1/user/profile', ['email' => 'new@example.com']);

        $response->assertOk()
                 ->assertJsonPath('user.email', 'new@example.com');

        // Changing email must reset verification
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_email_change_clears_email_verified_at(): void
    {
        $user = $this->actingAsUser();
        $this->assertNotNull($user->email_verified_at); // factory creates verified users

        $this->patchJson('/api/v1/user/profile', ['email' => 'changed@example.com'])
             ->assertOk();

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_user_can_change_password_with_correct_current_password(): void
    {
        $user = $this->actingAsUser(['password' => Hash::make('OldPass123!')]);

        $this->patchJson('/api/v1/user/profile', [
            'current_password'      => 'OldPass123!',
            'password'              => 'NewPass456!',
            'password_confirmation' => 'NewPass456!',
        ])->assertOk();

        $this->assertTrue(Hash::check('NewPass456!', $user->fresh()->password));
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Response shape
    // ──────────────────────────────────────────────────────────────────────────

    public function test_response_includes_email_verified_at(): void
    {
        $this->actingAsUser();

        $response = $this->patchJson('/api/v1/user/profile', ['name' => 'Test']);

        $response->assertOk()
                 ->assertJsonStructure(['message', 'user' => ['name', 'email', 'email_verified_at']]);
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Validation failures
    // ──────────────────────────────────────────────────────────────────────────

    public function test_email_must_be_unique(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);
        $this->actingAsUser();

        $this->patchJson('/api/v1/user/profile', ['email' => 'taken@example.com'])
             ->assertStatus(422)
             ->assertJsonValidationErrors(['email']);
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $this->actingAsUser(['password' => Hash::make('CorrectPass123!')]);

        $this->patchJson('/api/v1/user/profile', [
            'current_password'      => 'WrongPass123!',
            'password'              => 'NewPass456!',
            'password_confirmation' => 'NewPass456!',
        ])->assertStatus(422)
          ->assertJsonPath('errors.current_password.0', 'Current password is incorrect.');
    }

    public function test_password_requires_confirmation(): void
    {
        $this->actingAsUser(['password' => Hash::make('OldPass123!')]);

        $this->patchJson('/api/v1/user/profile', [
            'current_password' => 'OldPass123!',
            'password'         => 'NewPass456!',
            // missing password_confirmation
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['password']);
    }

    // ──────────────────────────────────────────────────────────────────────────
    // Auth
    // ──────────────────────────────────────────────────────────────────────────

    public function test_unauthenticated_user_cannot_update_profile(): void
    {
        $this->patchJson('/api/v1/user/profile', ['name' => 'Hacker'])
             ->assertStatus(401);
    }
}
