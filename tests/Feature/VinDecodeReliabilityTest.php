<?php

namespace Tests\Feature;

use App\Http\Controllers\PublicVinCheckController;
use App\Http\Controllers\VinController;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\CatalogVinService;
use Database\Seeders\ManufacturerMakeAliasSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionClass;
use Tests\TestCase;

/**
 * VIN Decode Reliability Pass — targeted regression tests.
 *
 * Covers:
 *   1. Active VIN routes resolve CatalogVinService, not legacy dead-code services
 *   2. WMI manufacturer alias seeder contains all required entries
 *   3. MAX_CANDS has been raised to ≥ 150
 *   4. high_confidence is reachable via score-separation logic (best ≥ 0.60, gap ≥ 0.08)
 *   5. exact is never returned without a vehicle_id-pinned rule
 *   6. score-separation gap too small → candidates (not high_confidence)
 *   7. Public VIN demo strips internal fields (vehicle_id, slugs, variant, drivetrain, etc.)
 *   8. Public VIN demo caps visible candidates at 3
 *   9. Batch VIN decode plan gate returns 403 for non-batch plans
 *
 * Tests 7–8 duplicate intent (not implementation) of PublicVinCheckTest.php as a
 * regression guard for this fix pass specifically.
 */
class VinDecodeReliabilityTest extends TestCase
{
    use RefreshDatabase;

    // ─────────────────────────────────────────────────────────────────────────
    // Helpers
    // ─────────────────────────────────────────────────────────────────────────

    /** Build the mock result shape returned by CatalogVinService::decode(). */
    private function makeDecodeResult(
        string $status = 'high_confidence',
        int    $candidateCount = 5,
    ): array {
        $candidates = [];
        for ($i = 0; $i < $candidateCount; $i++) {
            $candidates[] = [
                'vehicle_id'        => 100 + $i,
                'make'              => 'Volkswagen',
                'make_slug'         => 'volkswagen',
                'model'             => 'Golf',
                'model_slug'        => 'golf',
                'generation'        => 'Golf 7 (AU)',
                'variant'           => '1.4 TSI ' . (110 + $i) . 'HP',
                'year_from'         => 2012,
                'year_to'           => 2019,
                'fuel_type'         => 'PETROL',
                'body_type'         => 'HATCHBACK',
                'drivetrain'        => 'FWD',
                'transmission_type' => 'MANUAL',
                'confidence'        => round(0.70 - $i * 0.05, 2),
            ];
        }

        return ['data' => [
            'input'      => ['vin' => 'WVWZZZ1KZAW000001', 'region' => 'GLOBAL'],
            'decoded'    => [
                'wmi'             => 'WVW',
                'make'            => 'Volkswagen',
                'region_guess'    => 'EU',
                'year_code'       => 'A',
                'year_candidates' => [2010],
                'year'            => 2010,
                'plant_code'      => 'Z',
                'serial'          => '000001',
            ],
            'best_match' => $candidates[0] ?? null,
            'candidates' => $candidates,
            'meta' => [
                'status'           => $status,
                'cached'           => false,
                'decode_region'    => 'GLOBAL',
                'wmi_rule_matched' => true,
                'rule_source'      => 'HEURISTIC',
                'checksum_valid'   => true,
                'weak_vin'         => false,
            ],
        ]];
    }

    private function mockCatalogService(array $returnValue): void
    {
        $this->app->bind(CatalogVinService::class, function () use ($returnValue) {
            $mock = $this->createMock(CatalogVinService::class);
            $mock->method('decode')->willReturn($returnValue);
            return $mock;
        });
    }

    /** Create a user + subscription with the given plan flags, return [$user, $apiKey]. */
    private function userWithPlan(array $planOverrides = []): array
    {
        $user = User::factory()->create();

        $plan = Plan::create(array_merge([
            'code'              => 'basic_' . uniqid(),
            'name'              => 'Basic',
            'req_per_min'       => 60,
            'req_per_period'    => 100000,
            'period_type'       => 'billing_period',
            'stripe_price_id'   => 'price_test_' . uniqid(),
            'is_active'         => true,
            'vin_batch_enabled' => false,
        ], $planOverrides));

        Subscription::create([
            'user_id'                  => $user->id,
            'plan_id'                  => $plan->id,
            'provider'                 => 'stripe',
            'provider_subscription_id' => 'sub_test_' . uniqid(),
            'stripe_customer_id'       => 'cus_test_' . uniqid(),
            'sub_status'               => 'active',
            'current_period_start'     => now()->subDays(5),
            'current_period_end'       => now()->addDays(25),
            'cancel_at_period_end'     => false,
        ]);

        $plain = 'vk_live_' . str_repeat('r', 48);
        $user->apiKeys()->create([
            'name'     => 'Reliability Test Key',
            'prefix'   => substr($plain, 0, 20),
            'key_hash' => hash('sha256', $plain),
        ]);

        return [$user, $plain];
    }

    /** Call private method on CatalogVinService via Reflection. */
    private function callResolveStatus(float $score, mixed $ruleVehicleId, float $secondScore = 0.0): string
    {
        $service = new CatalogVinService();
        $ref     = new ReflectionClass($service);
        $method  = $ref->getMethod('resolveStatus');
        $method->setAccessible(true);

        return $method->invoke($service, $score, $ruleVehicleId, $secondScore);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Test 1 — Active routes use CatalogVinService constructor injection
    // ─────────────────────────────────────────────────────────────────────────

    public function test_vin_controller_injects_catalog_vin_service(): void
    {
        $ref         = new ReflectionClass(VinController::class);
        $constructor = $ref->getConstructor();
        $this->assertNotNull($constructor, 'VinController must have a constructor');

        $params     = $constructor->getParameters();
        $paramTypes = array_map(
            fn ($p) => (string) $p->getType(),
            $params
        );

        $this->assertContains(
            CatalogVinService::class,
            $paramTypes,
            'VinController must inject CatalogVinService, not a legacy service'
        );
    }

    public function test_public_vin_check_controller_injects_catalog_vin_service(): void
    {
        $ref         = new ReflectionClass(PublicVinCheckController::class);
        $constructor = $ref->getConstructor();
        $this->assertNotNull($constructor, 'PublicVinCheckController must have a constructor');

        $params     = $constructor->getParameters();
        $paramTypes = array_map(
            fn ($p) => (string) $p->getType(),
            $params
        );

        $this->assertContains(
            CatalogVinService::class,
            $paramTypes,
            'PublicVinCheckController must inject CatalogVinService, not a legacy service'
        );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Test 2 — manufacturer_make_alias seeder data integrity
    // ─────────────────────────────────────────────────────────────────────────

    public function test_manufacturer_alias_seeder_contains_all_20_required_entries(): void
    {
        $ref     = new ReflectionClass(ManufacturerMakeAliasSeeder::class);
        $const   = $ref->getConstant('ALIASES');

        $this->assertIsArray($const);
        $this->assertCount(20, $const, 'Seeder must contain exactly 20 alias entries');

        // Every entry must have both keys populated
        foreach ($const as $i => $alias) {
            $this->assertArrayHasKey('manufacturer_name', $alias, "Entry $i missing manufacturer_name");
            $this->assertArrayHasKey('make_name',         $alias, "Entry $i missing make_name");
            $this->assertNotEmpty($alias['manufacturer_name'], "Entry $i manufacturer_name must not be empty");
            $this->assertNotEmpty($alias['make_name'],         "Entry $i make_name must not be empty");
        }

        // Spot-check critical mappings
        $manufacturerIndex = array_column($const, 'make_name', 'manufacturer_name');

        $this->assertSame('Hyundai',     $manufacturerIndex['HYUNDAI MOTOR CO']);
        $this->assertSame('Kia',         $manufacturerIndex['KIA CORPORATION']);
        $this->assertSame('Ford',        $manufacturerIndex['FORD MOTOR COMPANY']);
        $this->assertSame('Tesla',       $manufacturerIndex['TESLA, INC.']);
        $this->assertSame('Lamborghini', $manufacturerIndex['AUTOMOBILI LAMBORGHINI SPA']);
        $this->assertSame('BMW',         $manufacturerIndex['BAYERISCHE MOTOREN WERKE AG']);
        $this->assertSame('Volkswagen',  $manufacturerIndex['VOLKSWAGEN AG']);
        $this->assertSame('Skoda',       $manufacturerIndex['SKODA AUTO A.S.']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Test 3 — MAX_CANDS raised to ≥ 150
    // ─────────────────────────────────────────────────────────────────────────

    public function test_max_cands_constant_is_at_least_150(): void
    {
        $ref   = new ReflectionClass(CatalogVinService::class);
        $const = $ref->getConstant('MAX_CANDS');

        $this->assertIsInt($const);
        $this->assertGreaterThanOrEqual(
            150,
            $const,
            'MAX_CANDS must be at least 150 to handle popular model pools (e.g. Renault Megane: 957 rows)'
        );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Tests 4–6 — resolveStatus() logic
    // ─────────────────────────────────────────────────────────────────────────

    public function test_high_confidence_reachable_via_score_separation(): void
    {
        // best = 0.64, second = 0.52 → gap = 0.12 ≥ 0.08 → high_confidence
        $status = $this->callResolveStatus(0.64, null, 0.52);

        $this->assertSame(
            'high_confidence',
            $status,
            'Score 0.64 with gap 0.12 should yield high_confidence, not candidates'
        );
    }

    public function test_exact_not_returned_without_vehicle_id_pin(): void
    {
        // score = 0.90 but no vehicle_id pin → must NOT return exact
        $status = $this->callResolveStatus(0.90, null, 0.50);

        $this->assertNotSame(
            'exact',
            $status,
            'exact must require a vehicle_id-pinned rule; score alone (0.90) is insufficient'
        );
        // Should fall through to high_confidence since score ≥ 0.65
        $this->assertSame('high_confidence', $status);
    }

    public function test_high_confidence_not_reached_when_gap_too_small(): void
    {
        // best = 0.62, second = 0.58 → gap = 0.04 < 0.08 → candidates
        $status = $this->callResolveStatus(0.62, null, 0.58);

        $this->assertSame(
            'candidates',
            $status,
            'Score 0.62 with gap 0.04 (< 0.08) should remain candidates'
        );
    }

    public function test_exact_returned_when_score_meets_threshold_and_rule_is_pinned(): void
    {
        // score ≥ 0.85 + vehicle_id pin → exact
        $status = $this->callResolveStatus(0.86, 42, 0.50);

        $this->assertSame(
            'exact',
            $status,
            'Score 0.86 with a vehicle_id pin should yield exact'
        );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Tests 7–8 — Public VIN demo field stripping + candidate cap
    // ─────────────────────────────────────────────────────────────────────────

    public function test_public_vin_check_strips_internal_fields_from_best_match(): void
    {
        $this->mockCatalogService($this->makeDecodeResult('high_confidence', 1));

        $res = $this->postJson('/api/public/vin-check', ['vin' => 'WVWZZZ1KZAW000001'])
                    ->assertOk();

        $bestMatch = $res->json('data.best_match');

        foreach (['vehicle_id', 'make_slug', 'model_slug', 'variant', 'drivetrain', 'transmission_type'] as $field) {
            $this->assertArrayNotHasKey($field, $bestMatch, "Field '$field' must be stripped from public best_match");
        }
    }

    public function test_public_vin_check_caps_visible_candidates_at_3(): void
    {
        // Service returns 5 candidates; public endpoint must trim to 3
        $this->mockCatalogService($this->makeDecodeResult('candidates', 5));

        $res = $this->postJson('/api/public/vin-check', ['vin' => 'WVWZZZ1KZAW000001'])
                    ->assertOk();

        $candidates = $res->json('data.candidates');

        $this->assertIsArray($candidates);
        $this->assertLessThanOrEqual(
            3,
            count($candidates),
            'Public VIN check must cap candidates at 3 regardless of service response'
        );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Test 9 — Batch plan gate unchanged
    // ─────────────────────────────────────────────────────────────────────────

    public function test_batch_decode_returns_403_when_plan_lacks_batch_flag(): void
    {
        [, $apiKey] = $this->userWithPlan(['vin_batch_enabled' => false]);

        $this->postJson(
            '/api/v1/vin/decode/batch',
            ['items' => [['vin' => 'WVWZZZ1KZAW000001']]],
            ['X-API-Key' => $apiKey],
        )->assertStatus(403)
         ->assertJsonPath('code', 'feature_not_available');
    }

    public function test_batch_decode_allowed_when_plan_has_batch_flag(): void
    {
        [, $apiKey] = $this->userWithPlan(['vin_batch_enabled' => true]);

        $this->mockCatalogService($this->makeDecodeResult('candidates', 2));

        $this->postJson(
            '/api/v1/vin/decode/batch',
            ['items' => [['vin' => 'WVWZZZ1KZAW000001']]],
            ['X-API-Key' => $apiKey],
        )->assertOk()
         ->assertJsonStructure(['count', 'region', 'results']);
    }
}
