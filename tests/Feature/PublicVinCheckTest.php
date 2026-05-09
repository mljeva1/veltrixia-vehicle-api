<?php

namespace Tests\Feature;

use App\Services\CatalogVinService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Tests for the public demo VIN check endpoint.
 *
 * POST /api/public/vin-check
 *
 * All VinService calls are mocked so the test suite runs without
 * requiring the vehicles_sqlite catalog to be populated.
 */
class PublicVinCheckTest extends TestCase
{
    use RefreshDatabase;

    // ─────────────────────────────────────────────────────────────────────────
    // Service mock payloads
    // ─────────────────────────────────────────────────────────────────────────

    private function mockHighConfidenceResult(string $vin = 'WVWZZZ6RZCY537178'): array
    {
        return ['data' => [
            'input'      => ['vin' => $vin, 'region' => 'GLOBAL'],
            'decoded'    => ['wmi' => 'WVW', 'make' => 'Volkswagen', 'region_guess' => 'EU', 'year_code' => 'C', 'year_candidates' => [2012], 'year' => 2012, 'plant_code' => 'Z', 'serial' => 'Y537178'],
            'best_match' => ['vehicle_id' => 999, 'make' => 'Volkswagen', 'make_slug' => 'volkswagen', 'model' => 'Polo', 'model_slug' => 'polo', 'generation' => 'Polo 5 (6R)', 'variant' => '1.6 TDI 90HP', 'year_from' => 2009, 'year_to' => 2014, 'fuel_type' => 'DIESEL', 'body_type' => 'HATCHBACK', 'drivetrain' => 'FWD', 'transmission_type' => 'MANUAL', 'confidence' => 0.79],
            'candidates' => [
                ['vehicle_id' => 998, 'make' => 'Volkswagen', 'make_slug' => 'volkswagen', 'model' => 'Polo', 'model_slug' => 'polo', 'generation' => 'Polo 5 (6R)', 'variant' => '1.2 TSI 90HP', 'year_from' => 2009, 'year_to' => 2014, 'fuel_type' => 'PETROL', 'body_type' => 'HATCHBACK', 'drivetrain' => 'FWD', 'transmission_type' => 'MANUAL', 'confidence' => 0.65],
                ['vehicle_id' => 997, 'make' => 'Volkswagen', 'make_slug' => 'volkswagen', 'model' => 'Polo', 'model_slug' => 'polo', 'generation' => 'Polo 5 (6R)', 'variant' => '1.4 TDI 75HP', 'year_from' => 2009, 'year_to' => 2014, 'fuel_type' => 'DIESEL', 'body_type' => 'HATCHBACK', 'drivetrain' => 'FWD', 'transmission_type' => 'MANUAL', 'confidence' => 0.52],
            ],
            'meta' => ['status' => 'high_confidence', 'cached' => false, 'decode_region' => 'EU', 'wmi_rule_matched' => true, 'rule_source' => 'wmi_table', 'checksum_valid' => false, 'weak_vin' => false],
        ]];
    }

    private function mockCandidatesResult(string $vin = 'WBA5A5C5XED123456'): array
    {
        return ['data' => [
            'input'      => ['vin' => $vin, 'region' => 'GLOBAL'],
            'decoded'    => ['wmi' => 'WBA', 'make' => 'BMW', 'region_guess' => 'EU', 'year_code' => 'E', 'year_candidates' => [2014], 'year' => 2014, 'plant_code' => 'D', 'serial' => '123456'],
            'best_match' => null,
            'candidates' => [
                ['vehicle_id' => 200, 'make' => 'BMW', 'make_slug' => 'bmw', 'model' => '3 Series', 'model_slug' => '3-series', 'generation' => 'F30', 'variant' => '320d', 'year_from' => 2012, 'year_to' => 2018, 'fuel_type' => 'DIESEL', 'body_type' => 'SEDAN', 'drivetrain' => 'RWD', 'transmission_type' => 'AUTOMATIC', 'confidence' => 0.45],
                ['vehicle_id' => 201, 'make' => 'BMW', 'make_slug' => 'bmw', 'model' => '3 Series', 'model_slug' => '3-series', 'generation' => 'F30', 'variant' => '318i', 'year_from' => 2012, 'year_to' => 2018, 'fuel_type' => 'PETROL', 'body_type' => 'SEDAN', 'drivetrain' => 'RWD', 'transmission_type' => 'AUTOMATIC', 'confidence' => 0.38],
                ['vehicle_id' => 202, 'make' => 'BMW', 'make_slug' => 'bmw', 'model' => '3 Series', 'model_slug' => '3-series', 'generation' => 'F30', 'variant' => '325i', 'year_from' => 2012, 'year_to' => 2018, 'fuel_type' => 'PETROL', 'body_type' => 'SEDAN', 'drivetrain' => 'RWD', 'transmission_type' => 'AUTOMATIC', 'confidence' => 0.31],
                // 4th candidate should be trimmed in public response
                ['vehicle_id' => 203, 'make' => 'BMW', 'make_slug' => 'bmw', 'model' => '3 Series', 'model_slug' => '3-series', 'generation' => 'F30', 'variant' => '330i', 'year_from' => 2012, 'year_to' => 2018, 'fuel_type' => 'PETROL', 'body_type' => 'SEDAN', 'drivetrain' => 'RWD', 'transmission_type' => 'AUTOMATIC', 'confidence' => 0.22],
            ],
            'meta' => ['status' => 'candidates', 'cached' => false, 'decode_region' => 'NA', 'wmi_rule_matched' => false, 'rule_source' => null, 'checksum_valid' => true, 'weak_vin' => false],
        ]];
    }

    private function mockUnresolvedResult(string $vin = 'JF1ZNAA14H8700001'): array
    {
        return ['data' => [
            'input'      => ['vin' => $vin, 'region' => 'GLOBAL'],
            'decoded'    => ['wmi' => 'JF1', 'make' => 'Subaru', 'region_guess' => 'JP', 'year_code' => 'H', 'year_candidates' => [2017], 'year' => 2017, 'plant_code' => 'A', 'serial' => '700001'],
            'best_match' => null,
            'candidates' => [],
            'meta' => ['status' => 'unresolved', 'cached' => false, 'decode_region' => 'JP', 'wmi_rule_matched' => false, 'rule_source' => null, 'checksum_valid' => false, 'weak_vin' => false],
        ]];
    }

    private function mockWeakVinResult(string $vin = 'WVWZZZ6RZC*537178'): array
    {
        // Simulates a masked/partial VIN (EU GDPR masking)
        $cleanVin = strtoupper(preg_replace('/[\s\-_*]/', 'X', $vin));
        return ['data' => [
            'input'      => ['vin' => $cleanVin, 'region' => 'EU'],
            'decoded'    => ['wmi' => 'WVW', 'make' => 'Volkswagen', 'region_guess' => 'EU', 'year_code' => 'C', 'year_candidates' => [2012], 'year' => 2012, 'plant_code' => null, 'serial' => null],
            'best_match' => ['vehicle_id' => 999, 'make' => 'Volkswagen', 'make_slug' => 'volkswagen', 'model' => 'Polo', 'model_slug' => 'polo', 'generation' => 'Polo 5 (6R)', 'variant' => null, 'year_from' => 2009, 'year_to' => 2014, 'fuel_type' => 'DIESEL', 'body_type' => 'HATCHBACK', 'drivetrain' => 'FWD', 'transmission_type' => 'MANUAL', 'confidence' => 0.41],
            'candidates' => [],
            'meta' => ['status' => 'candidates', 'cached' => false, 'decode_region' => 'EU', 'wmi_rule_matched' => true, 'rule_source' => 'wmi_table', 'checksum_valid' => false, 'weak_vin' => true],
        ]];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Helpers
    // ─────────────────────────────────────────────────────────────────────────

    private function mockService(array $returnValue): void
    {
        $this->app->bind(CatalogVinService::class, function () use ($returnValue) {
            $mock = $this->createMock(CatalogVinService::class);
            $mock->method('decode')->willReturn($returnValue);
            return $mock;
        });
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 1. Input validation
    // ─────────────────────────────────────────────────────────────────────────

    public function test_missing_vin_returns_422(): void
    {
        $this->postJson('/api/public/vin-check', [])
             ->assertStatus(422)
             ->assertJsonFragment(['error' => 'missing_vin']);
    }

    public function test_vin_too_short_returns_422(): void
    {
        $this->postJson('/api/public/vin-check', ['vin' => 'WVW123'])
             ->assertStatus(422)
             ->assertJsonFragment(['error' => 'invalid_vin_length']);
    }

    public function test_vin_wrong_charset_returns_422(): void
    {
        // Contains 'I', 'O', 'Q' which are not valid VIN characters
        $this->postJson('/api/public/vin-check', ['vin' => 'IOQZZZ6RZCY537178'])
             ->assertStatus(422)
             ->assertJsonFragment(['error' => 'invalid_vin_format']);
    }

    public function test_spaces_and_dashes_are_stripped_before_validation(): void
    {
        $this->mockService($this->mockHighConfidenceResult('WVWZZZ6RZCY537178'));

        // VIN with spaces and dashes — should be normalized, not rejected
        $this->postJson('/api/public/vin-check', ['vin' => 'WVW ZZZ6R ZCY-537178'])
             ->assertOk();
    }

    public function test_invalid_region_defaults_to_global(): void
    {
        $this->mockService($this->mockHighConfidenceResult());

        $res = $this->postJson('/api/public/vin-check', [
            'vin'    => 'WVWZZZ6RZCY537178',
            'region' => 'MARS',   // invalid — should silently default to GLOBAL
        ])->assertOk();

        // The service is called (no 422 returned) — region was sanitised
        $this->assertNotNull($res->json('data'));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 2. Valid VIN — response shape
    // ─────────────────────────────────────────────────────────────────────────

    public function test_valid_vin_returns_200_with_public_shape(): void
    {
        $this->mockService($this->mockHighConfidenceResult());

        $res = $this->postJson('/api/public/vin-check', ['vin' => 'WVWZZZ6RZCY537178'])
                    ->assertOk()
                    ->assertJsonStructure([
                        'data' => [
                            'input'      => ['vin', 'region'],
                            'decoded'    => ['wmi', 'make', 'year'],
                            'best_match' => ['make', 'model', 'generation',
                                             'year_from', 'year_to', 'fuel_type', 'body_type', 'confidence'],
                            'candidates',
                            'meta'       => ['status', 'checksum_valid', 'weak_vin'],
                        ],
                    ]);

        $data = $res->json('data');
        $this->assertSame('WVWZZZ6RZCY537178', $data['input']['vin']);
        $this->assertSame('Volkswagen',        $data['decoded']['make']);
        $this->assertSame(2012,                $data['decoded']['year']);
        $this->assertSame('high_confidence',   $data['meta']['status']);
    }

    public function test_internal_fields_are_stripped_from_response(): void
    {
        $this->mockService($this->mockHighConfidenceResult());

        $res = $this->postJson('/api/public/vin-check', ['vin' => 'WVWZZZ6RZCY537178'])
                    ->assertOk();

        // Internal fields must NOT appear
        $bestMatch = $res->json('data.best_match');
        $this->assertArrayNotHasKey('vehicle_id',        $bestMatch, 'vehicle_id must not be in public response');
        $this->assertArrayNotHasKey('make_slug',         $bestMatch, 'make_slug must not be in public response');
        $this->assertArrayNotHasKey('model_slug',        $bestMatch, 'model_slug must not be in public response');
        $this->assertArrayNotHasKey('variant',           $bestMatch, 'variant must not be in public response');
        $this->assertArrayNotHasKey('drivetrain',        $bestMatch, 'drivetrain must not be in public response');
        $this->assertArrayNotHasKey('transmission_type', $bestMatch, 'transmission_type must not be in public response');

        $decoded = $res->json('data.decoded');
        $this->assertArrayNotHasKey('region_guess',    $decoded, 'region_guess must not be in public response');
        $this->assertArrayNotHasKey('year_code',       $decoded, 'year_code must not be in public response');
        $this->assertArrayNotHasKey('year_candidates', $decoded, 'year_candidates must not be in public response');
        $this->assertArrayNotHasKey('plant_code',      $decoded, 'plant_code must not be in public response');
        $this->assertArrayNotHasKey('serial',          $decoded, 'serial must not be in public response');

        $meta = $res->json('data.meta');
        $this->assertArrayNotHasKey('cached',          $meta, 'cached must not be in public response');
        $this->assertArrayNotHasKey('decode_region',   $meta, 'decode_region must not be in public response');
        $this->assertArrayNotHasKey('wmi_rule_matched',$meta, 'wmi_rule_matched must not be in public response');
        $this->assertArrayNotHasKey('rule_source',     $meta, 'rule_source must not be in public response');
    }

    public function test_candidates_are_capped_at_3(): void
    {
        $this->mockService($this->mockCandidatesResult()); // returns 4 candidates

        $res = $this->postJson('/api/public/vin-check', ['vin' => 'WBA5A5C5XED123456'])
                    ->assertOk();

        $this->assertCount(3, $res->json('data.candidates'), 'Public response must cap candidates at 3');
    }

    public function test_candidates_do_not_contain_internal_fields(): void
    {
        $this->mockService($this->mockCandidatesResult());

        $res = $this->postJson('/api/public/vin-check', ['vin' => 'WBA5A5C5XED123456'])
                    ->assertOk();

        foreach ($res->json('data.candidates') as $cand) {
            $this->assertArrayNotHasKey('vehicle_id',        $cand);
            $this->assertArrayNotHasKey('make_slug',         $cand);
            $this->assertArrayNotHasKey('drivetrain',        $cand);
            $this->assertArrayNotHasKey('transmission_type', $cand);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 3. Weak / masked VIN
    // ─────────────────────────────────────────────────────────────────────────

    public function test_weak_vin_returns_limitation_note(): void
    {
        $this->mockService($this->mockWeakVinResult());

        $res = $this->postJson('/api/public/vin-check', ['vin' => 'WVWZZZ6RZCX537178', 'region' => 'EU'])
                    ->assertOk();

        $meta = $res->json('data.meta');
        $this->assertTrue($meta['weak_vin'], 'weak_vin must be true in meta');
        $this->assertArrayHasKey('limitation_note', $meta, 'limitation_note must be present for weak VINs');
        $this->assertNotEmpty($meta['limitation_note']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 4. Unresolved VIN
    // ─────────────────────────────────────────────────────────────────────────

    public function test_unresolved_vin_returns_200_with_unresolved_status(): void
    {
        $this->mockService($this->mockUnresolvedResult());

        $res = $this->postJson('/api/public/vin-check', ['vin' => 'JF1ZNAA14H8700001'])
                    ->assertOk();

        $this->assertSame('unresolved', $res->json('data.meta.status'));
        $this->assertNull($res->json('data.best_match'));
        $this->assertEmpty($res->json('data.candidates'));
        $this->assertArrayHasKey('limitation_note', $res->json('data.meta'));
    }

    public function test_unresolved_vin_still_returns_wmi_and_make(): void
    {
        $this->mockService($this->mockUnresolvedResult());

        $res = $this->postJson('/api/public/vin-check', ['vin' => 'JF1ZNAA14H8700001'])
                    ->assertOk();

        $decoded = $res->json('data.decoded');
        $this->assertSame('JF1',    $decoded['wmi']);
        $this->assertSame('Subaru', $decoded['make']);
        $this->assertSame(2017,     $decoded['year']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 5. Candidates-only result (no strong best_match)
    // ─────────────────────────────────────────────────────────────────────────

    public function test_candidates_status_returns_candidates_array(): void
    {
        $this->mockService($this->mockCandidatesResult());

        $res = $this->postJson('/api/public/vin-check', ['vin' => 'WBA5A5C5XED123456'])
                    ->assertOk();

        $this->assertSame('candidates', $res->json('data.meta.status'));
        $this->assertNull($res->json('data.best_match'));
        $this->assertNotEmpty($res->json('data.candidates'));
        $this->assertArrayHasKey('limitation_note', $res->json('data.meta'));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 6. Rate limiting — 5 req/hr per IP
    // ─────────────────────────────────────────────────────────────────────────

    public function test_rate_limit_returns_429_after_5_requests(): void
    {
        $this->mockService($this->mockHighConfidenceResult());

        // Clear any lingering rate-limit state from other tests
        Cache::flush();

        // 5 successful requests
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/public/vin-check', ['vin' => 'WVWZZZ6RZCY537178'])
                 ->assertOk();
        }

        // 6th request must be rate-limited
        $this->postJson('/api/public/vin-check', ['vin' => 'WVWZZZ6RZCY537178'])
             ->assertStatus(429)
             ->assertJsonFragment(['error' => 'rate_limit_exceeded']);
    }

    public function test_rate_limit_response_includes_hint(): void
    {
        $this->mockService($this->mockHighConfidenceResult());
        Cache::flush();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/public/vin-check', ['vin' => 'WVWZZZ6RZCY537178']);
        }

        $res = $this->postJson('/api/public/vin-check', ['vin' => 'WVWZZZ6RZCY537178'])
                    ->assertStatus(429);

        $this->assertNotEmpty($res->json('message'));
        $this->assertNotEmpty($res->json('hint'));
    }
}
