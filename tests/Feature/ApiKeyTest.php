<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiKeyTest extends TestCase
{
    use RefreshDatabase;

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function actingAsUser(): User
    {
        /** @var User $user */
        $user = User::factory()->create();
        $this->actingAs($user);
        return $user;
    }

    // -------------------------------------------------------------------------
    // Create
    // -------------------------------------------------------------------------

    public function test_authenticated_user_can_create_api_key(): void
    {
        $this->actingAsUser();

        $response = $this->postJson('/api/v1/keys', ['name' => 'My Key']);

        $response->assertStatus(201)
                 ->assertJsonStructure(['id', 'name', 'prefix', 'key', 'created_at']);

        $this->assertDatabaseHas('api_keys', ['name' => 'My Key']);
    }

    public function test_api_key_create_works_without_name(): void
    {
        $this->actingAsUser();

        // Name is optional — empty body creates key with default name
        $this->postJson('/api/v1/keys', [])->assertStatus(201);
    }

    public function test_unauthenticated_user_cannot_create_api_key(): void
    {
        $this->postJson('/api/v1/keys', ['name' => 'Key'])->assertStatus(401);
    }

    public function test_user_cannot_create_more_than_five_api_keys(): void
    {
        $user = $this->actingAsUser();

        for ($i = 1; $i <= 5; $i++) {
            $plain = 'vk_live_' . str_repeat((string) $i, 48);
            $user->apiKeys()->create([
                'name'     => "Key $i",
                'prefix'   => substr($plain, 0, 20),
                'key_hash' => hash('sha256', $plain),
            ]);
        }

        $this->postJson('/api/v1/keys', ['name' => 'Overflow Key'])
             ->assertStatus(403); // Policy denies create when at limit
    }

    // -------------------------------------------------------------------------
    // List
    // -------------------------------------------------------------------------

    public function test_user_can_list_own_api_keys(): void
    {
        $user = $this->actingAsUser();

        $plain = 'vk_live_' . str_repeat('a', 48);
        $user->apiKeys()->create([
            'name'     => 'Listed Key',
            'prefix'   => substr($plain, 0, 20),
            'key_hash' => hash('sha256', $plain),
        ]);

        $response = $this->getJson('/api/v1/keys');

        $response->assertOk()->assertJsonFragment(['name' => 'Listed Key']);
    }

    public function test_user_cannot_see_other_users_keys(): void
    {
        $this->actingAsUser();

        $other = User::factory()->create();
        $plain  = 'vk_live_' . str_repeat('b', 48);
        $other->apiKeys()->create([
            'name'     => 'Other Key',
            'prefix'   => substr($plain, 0, 20),
            'key_hash' => hash('sha256', $plain),
        ]);

        $response = $this->getJson('/api/v1/keys');

        $response->assertOk();
        $this->assertEmpty(
            collect($response->json('data') ?? $response->json())
                ->where('name', 'Other Key')
        );
    }

    // -------------------------------------------------------------------------
    // Delete / Revoke
    // -------------------------------------------------------------------------

    public function test_user_can_delete_own_api_key(): void
    {
        $user = $this->actingAsUser();

        $plain = 'vk_live_' . str_repeat('c', 48);
        $key   = $user->apiKeys()->create([
            'name'     => 'Deletable',
            'prefix'   => substr($plain, 0, 20),
            'key_hash' => hash('sha256', $plain),
        ]);

        $this->deleteJson("/api/v1/keys/{$key->id}")->assertOk();

        // Key is revoked (soft), not hard-deleted
        $revoked = ApiKey::find($key->id);
        $this->assertNotNull($revoked?->revoked_at, 'Key should be revoked');
    }

    public function test_user_cannot_delete_other_users_key(): void
    {
        $this->actingAsUser();

        $other = User::factory()->create();
        $plain  = 'vk_live_' . str_repeat('d', 48);
        $key    = $other->apiKeys()->create([
            'name'     => 'Not Mine',
            'prefix'   => substr($plain, 0, 20),
            'key_hash' => hash('sha256', $plain),
        ]);

        $this->deleteJson("/api/v1/keys/{$key->id}")->assertStatus(403);
    }
}