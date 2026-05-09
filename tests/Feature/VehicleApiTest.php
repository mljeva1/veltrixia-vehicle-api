<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VehicleApiTest extends TestCase
{
    use RefreshDatabase;

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function setupUserWithKey(): array
    {
        $user = User::factory()->create();

        $plan = Plan::create([
            'code'            => 'basic',
            'name'            => 'Basic',
            'req_per_min'     => 60,
            'req_per_period'  => 100000,
            'period_type'     => 'billing_period',
            'stripe_price_id' => 'price_basic_test',
            'is_active'       => true,
        ]);

        Subscription::create([
            'user_id'                  => $user->id,
            'plan_id'                  => $plan->id,
            'provider'                 => 'stripe',
            'provider_subscription_id' => 'sub_vehicle_test',
            'stripe_customer_id'       => 'cus_vehicle_test',
            'sub_status'               => 'active',
            'current_period_start'     => now()->subDays(5),
            'current_period_end'       => now()->addDays(25),
            'cancel_at_period_end'     => false,
        ]);

        $plain = 'vk_live_' . str_repeat('v', 48);
        $user->apiKeys()->create([
            'name'     => 'Vehicle Test Key',
            'prefix'   => substr($plain, 0, 20),
            'key_hash' => hash('sha256', $plain),
        ]);

        return [$user, $plain];
    }

    // -------------------------------------------------------------------------
    // GET /api/brands  (public)
    // -------------------------------------------------------------------------

    public function test_brands_endpoint_returns_list(): void
    {
        $response = $this->getJson('/api/v1/brands');

        $response->assertOk();
        $this->assertNotEmpty($response->json());
    }

    public function test_brands_endpoint_returns_sorted_unique_brands(): void
    {
        // Response is [{brand: 'Toyota', count: 500}, ...] ordered by count desc
        $data   = $this->getJson('/api/v1/brands')->json();
        $brands = array_column($data, 'brand');

        $this->assertEquals(array_unique($brands), $brands, 'Brands should be unique');
    }

    // -------------------------------------------------------------------------
    // GET /api/vehicles — authentication
    // -------------------------------------------------------------------------

    public function test_vehicles_endpoint_requires_api_key(): void
    {
        $this->getJson('/api/v1/vehicles')->assertStatus(401);
    }

    private function getVehicleItems(\Illuminate\Testing\TestResponse $response): array
    {
        // API Platform returns a plain JSON array for application/json format
        $json = $response->json();
        if (is_array($json) && isset($json[0])) {
            return $json; // plain array
        }
        // Fallback for json-ld format with hydra wrapper
        return $json['hydra:member'] ?? [];
    }

    // -------------------------------------------------------------------------
    // GET /api/vehicles — basic listing
    // -------------------------------------------------------------------------

    public function test_vehicles_endpoint_returns_paginated_results(): void
    {
        [, $plain] = $this->setupUserWithKey();

        $response = $this->getJson('/api/v1/vehicles?per_page=5', ['X-API-Key' => $plain]);

        $response->assertOk();
        $this->assertCount(5, $this->getVehicleItems($response));
    }

    // -------------------------------------------------------------------------
    // Brand / Model filter
    // -------------------------------------------------------------------------

    public function test_vehicles_can_be_filtered_by_brand(): void
    {
        [, $plain] = $this->setupUserWithKey();

        // Get first available brand from the brands endpoint
        $brandsData = $this->getJson('/api/v1/brands')->json();
        $brand      = $brandsData[0]['brand'];

        $response = $this->getJson("/api/v1/vehicles?brand=" . urlencode($brand) . "&per_page=5", [
            'X-API-Key' => $plain,
        ]);

        $response->assertOk();
        foreach ($this->getVehicleItems($response) as $vehicle) {
            $this->assertSame(
                strtolower($brand),
                strtolower($vehicle['brand']),
                "Expected brand $brand"
            );
        }
    }

    public function test_vehicles_brand_filter_is_case_insensitive(): void
    {
        [, $plain] = $this->setupUserWithKey();

        $brandsData = $this->getJson('/api/v1/brands')->json();
        $brand      = $brandsData[0]['brand'];
        $response   = $this->getJson('/api/v1/vehicles?brand=' . urlencode(strtoupper($brand)) . '&per_page=3', [
            'X-API-Key' => $plain,
        ]);

        $response->assertOk();
        $this->assertNotEmpty($this->getVehicleItems($response));
    }

    // -------------------------------------------------------------------------
    // Year filter
    // -------------------------------------------------------------------------

    public function test_vehicles_can_be_filtered_by_year(): void
    {
        [, $plain] = $this->setupUserWithKey();

        $response = $this->getJson('/api/v1/vehicles?year=2020&per_page=5', ['X-API-Key' => $plain]);

        $response->assertOk();
        $this->assertNotEmpty($this->getVehicleItems($response));
    }

    // -------------------------------------------------------------------------
    // Sorting
    // -------------------------------------------------------------------------

    public function test_vehicles_can_be_sorted_ascending(): void
    {
        [, $plain] = $this->setupUserWithKey();

        $response = $this->getJson('/api/v1/vehicles?sort=brand&dir=asc&per_page=10', ['X-API-Key' => $plain]);

        $response->assertOk();
        $items  = $this->getVehicleItems($response);
        $brands = array_column($items, 'brand');
        $sorted = $brands;
        usort($sorted, 'strcasecmp');
        $this->assertEquals($sorted, $brands, 'Results should be sorted by brand ASC');
    }

    // -------------------------------------------------------------------------
    // Response fields
    // -------------------------------------------------------------------------

    public function test_vehicle_response_contains_expected_fields(): void
    {
        [, $plain] = $this->setupUserWithKey();

        $response = $this->getJson('/api/v1/vehicles?per_page=1', ['X-API-Key' => $plain]);

        $response->assertOk();
        $items   = $this->getVehicleItems($response);
        $vehicle = $items[0] ?? null;

        $this->assertNotNull($vehicle, 'Expected at least one vehicle in response');

        foreach (['brand', 'model'] as $field) {
            $this->assertArrayHasKey($field, $vehicle, "Field $field missing from vehicle response");
        }
    }

    // -------------------------------------------------------------------------
    // Per-page validation
    // -------------------------------------------------------------------------

    public function test_per_page_max_is_enforced(): void
    {
        [, $plain] = $this->setupUserWithKey();

        // API Platform validates per_page <= 100 — above that returns 422
        $this->getJson('/api/v1/vehicles?per_page=101', ['X-API-Key' => $plain])
             ->assertStatus(422);

        // 100 is allowed
        $this->getJson('/api/v1/vehicles?per_page=100', ['X-API-Key' => $plain])
             ->assertOk();
    }

    // -------------------------------------------------------------------------
    // Free-text search
    // -------------------------------------------------------------------------

    public function test_vehicles_can_be_searched_by_query(): void
    {
        [, $plain] = $this->setupUserWithKey();

        $brandsData = $this->getJson('/api/v1/brands')->json();
        $term       = substr($brandsData[0]['brand'], 0, 3); // first 3 chars of a brand

        $response = $this->getJson('/api/v1/vehicles?q=' . urlencode($term) . '&per_page=5', [
            'X-API-Key' => $plain,
        ]);

        $response->assertOk();
    }
}
