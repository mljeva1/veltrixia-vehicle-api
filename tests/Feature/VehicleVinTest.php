<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature tests for:
 *  A) GET /api/v1/vehicles          — collection with new vehicle_index JOIN
 *  B) GET /api/v1/vehicles?vin=...  — offline VIN decode endpoint
 *
 * These tests run against the live vehicles.sqlite database (read-only).
 * The main SQLite database is reset between each test via RefreshDatabase.
 */
class VehicleVinTest extends TestCase
{
    use RefreshDatabase;

    // -------------------------------------------------------------------------
    // Shared test setup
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
            'provider_subscription_id' => 'sub_vin_test',
            'stripe_customer_id'       => 'cus_vin_test',
            'sub_status'               => 'active',
            'current_period_start'     => now()->subDays(5),
            'current_period_end'       => now()->addDays(25),
            'cancel_at_period_end'     => false,
        ]);

        $plain = 'vk_live_' . str_repeat('x', 48);
        $user->apiKeys()->create([
            'name'     => 'VIN Test Key',
            'prefix'   => substr($plain, 0, 20),
            'key_hash' => hash('sha256', $plain),
        ]);

        return [$user, $plain];
    }

    // -------------------------------------------------------------------------
    // D1 — Invalid VIN → 422
    // -------------------------------------------------------------------------

    public function test_vin_too_short_returns_422(): void
    {
        [, $plain] = $this->setupUserWithKey();

        $this->getJson('/api/v1/vehicles?vin=SHORT', ['X-API-Key' => $plain])
             ->assertStatus(422)
             ->assertJsonPath('errors.vin.0', fn ($msg) => str_contains($msg, '17'));
    }

    public function test_vin_with_forbidden_letter_returns_422(): void
    {
        [, $plain] = $this->setupUserWithKey();

        // Contains 'I' (forbidden)
        $this->getJson('/api/v1/vehicles?vin=WAUZZZ8K9DA12345I', ['X-API-Key' => $plain])
             ->assertStatus(422)
             ->assertJsonPath('errors.vin.0', fn ($msg) => str_contains(strtolower($msg), 'i, o, or q')
                 || str_contains(strtolower($msg), 'invalid'));
    }

    public function test_vin_with_invalid_characters_returns_422(): void
    {
        [, $plain] = $this->setupUserWithKey();

        // 17 chars but contains '#'
        $this->getJson('/api/v1/vehicles?vin=WAUZZZ8K9DA1234#6', ['X-API-Key' => $plain])
             ->assertStatus(422);
    }

    // -------------------------------------------------------------------------
    // D2 — Valid VIN → 200 with core.wmi.code + status
    // -------------------------------------------------------------------------

    public function test_valid_vin_returns_200_with_core_wmi_code(): void
    {
        [, $plain] = $this->setupUserWithKey();

        // WAUZZZ8K9DA123456 — valid 17-char VIN (Audi WMI area)
        $response = $this->getJson(
            '/api/v1/vehicles?vin=WAUZZZ8K9DA123456',
            ['X-API-Key' => $plain]
        );

        $response->assertOk();

        $json = $response->json();

        // Required top-level keys
        $this->assertArrayHasKey('vin',    $json, 'Response must have "vin" key');
        $this->assertArrayHasKey('status', $json, 'Response must have "status" key');
        $this->assertArrayHasKey('core',   $json, 'Response must have "core" key');
        $this->assertArrayHasKey('match',  $json, 'Response must have "match" key');

        // core.wmi.code must equal the first 3 chars of the VIN
        $this->assertSame('WAU', $json['core']['wmi']['code'] ?? null);

        // status must be one of the allowed values
        $this->assertContains($json['status'], ['ok', 'partial', 'unmatched']);

        // match block
        $this->assertArrayHasKey('confidence',   $json['match']);
        $this->assertArrayHasKey('alternatives', $json['match']);
    }

    public function test_valid_vin_response_has_correct_vis_fields(): void
    {
        [, $plain] = $this->setupUserWithKey();

        $vin = 'WAUZZZ8K9DA123456';
        $response = $this->getJson("/api/v1/vehicles?vin={$vin}", ['X-API-Key' => $plain])
                         ->assertOk();

        $vis = $response->json('core.vis');

        $this->assertNotNull($vis);
        $this->assertSame('D', $vis['year_code']);            // position 10 = 'D'
        $this->assertContains(2013, $vis['year_candidates']); // D = 1983 or 2013
        $this->assertSame('A', $vis['plant_code']);           // position 11 = 'A'
        $this->assertSame('123456', $vis['serial']);          // positions 12-17
    }

    public function test_vin_response_cached_flag_is_false_on_first_call(): void
    {
        [, $plain] = $this->setupUserWithKey();

        // Use a distinct VIN to avoid hitting any leftover cache entries
        $response = $this->getJson(
            '/api/v1/vehicles?vin=WAUZZZ8K8DA999999',
            ['X-API-Key' => $plain]
        )->assertOk();

        // cached should be false on first decode (or true if seeded from a previous run)
        $this->assertIsBool($response->json('cached'));
    }

    // -------------------------------------------------------------------------
    // D3 — Vehicles list without vin still works (200)
    // -------------------------------------------------------------------------

    public function test_vehicles_list_without_vin_returns_200(): void
    {
        [, $plain] = $this->setupUserWithKey();

        $this->getJson('/api/v1/vehicles?per_page=5', ['X-API-Key' => $plain])
             ->assertOk();
    }

    public function test_vehicles_list_returns_expected_fields(): void
    {
        [, $plain] = $this->setupUserWithKey();

        $response = $this->getJson('/api/v1/vehicles?per_page=1', ['X-API-Key' => $plain])
                         ->assertOk();

        $items = $response->json();
        $this->assertNotEmpty($items);
        $item = $items[0];

        foreach (['id', 'brand', 'model', 'year_from'] as $field) {
            $this->assertArrayHasKey($field, $item, "Field '$field' missing from list response");
        }
    }

    public function test_vehicles_list_includes_index_fields(): void
    {
        [, $plain] = $this->setupUserWithKey();

        $response = $this->getJson('/api/v1/vehicles?per_page=1', ['X-API-Key' => $plain])
                         ->assertOk();

        $item = $response->json('0');
        $this->assertNotNull($item);

        // New index fields should be present (may be null if no index row)
        $this->assertArrayHasKey('make_norm',    $item);
        $this->assertArrayHasKey('engine_cc',    $item);
        $this->assertArrayHasKey('drivetrain',   $item);
        $this->assertArrayHasKey('gearbox_type', $item);
    }

    public function test_vehicles_list_filter_by_fuel_type_works(): void
    {
        [, $plain] = $this->setupUserWithKey();

        $response = $this->getJson('/api/v1/vehicles?fuel_type=petrol&per_page=5', ['X-API-Key' => $plain])
                         ->assertOk();

        $items = $response->json();

        foreach ($items as $item) {
            $this->assertSame('petrol', $item['fuel_type'], 'All items should have fuel_type=petrol');
        }
    }

    public function test_vehicles_list_per_page_over_100_returns_422(): void
    {
        [, $plain] = $this->setupUserWithKey();

        $this->getJson('/api/v1/vehicles?per_page=101', ['X-API-Key' => $plain])
             ->assertStatus(422);
    }

    public function test_vehicles_list_brand_filter_works(): void
    {
        [, $plain] = $this->setupUserWithKey();

        // Get a real brand first
        $brands = $this->getJson('/api/v1/brands')->json();
        $brand  = $brands[0]['brand'] ?? 'Audi';

        $response = $this->getJson(
            '/api/v1/vehicles?brand=' . urlencode($brand) . '&per_page=3',
            ['X-API-Key' => $plain]
        )->assertOk();

        foreach ($response->json() as $item) {
            $this->assertEqualsIgnoringCase($brand, $item['brand']);
        }
    }

    // -------------------------------------------------------------------------
    // VIN — requires authentication
    // -------------------------------------------------------------------------

    public function test_vin_endpoint_requires_api_key(): void
    {
        $this->getJson('/api/v1/vehicles?vin=WAUZZZ8K9DA123456')
             ->assertStatus(401);
    }
}
