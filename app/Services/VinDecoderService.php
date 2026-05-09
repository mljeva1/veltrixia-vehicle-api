<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Decode VINs via the NHTSA vPIC public API.
 *
 * Endpoints used:
 *   Single: GET  https://vpic.nhtsa.dot.gov/api/vehicles/DecodeVinValues/{vin}?format=json[&modelyear={year}]
 *   Batch:  POST https://vpic.nhtsa.dot.gov/api/vehicles/DecodeVINValuesBatch
 *           Body (form-encoded): DATA=vin1,year1;vin2;vin3,year3&format=json
 *
 * NHTSA has traffic controls, so every decode result is cached for 30 days.
 * Cache key: vin:decode:{vin}:{year}:{extended}
 */
class VinDecoderService
{
    private const BASE_URL     = 'https://vpic.nhtsa.dot.gov/api/vehicles';
    private const CACHE_TTL    = 60 * 60 * 24 * 30; // 30 days in seconds
    private const HTTP_TIMEOUT = 10;                 // seconds

    // Fields always returned on all plans
    private const CORE_FIELDS = [
        'VIN', 'Make', 'Model', 'ModelYear', 'BodyClass',
        'VehicleType', 'FuelTypePrimary', 'DriveType',
        'EngineCylinders', 'DisplacementL', 'TransmissionStyle',
        'GVWR', 'PlantCountry', 'ManufacturerName',
        'ErrorCode', 'ErrorText', 'AdditionalErrorText',
    ];

    // Extra fields returned on Pro/Premium plans (extended=true)
    private const EXTENDED_FIELDS = [
        'Trim', 'Series', 'Doors', 'Windows',
        'WheelBaseType', 'TrackWidth',
        'BrakeSystemType', 'BrakeSystemDesc',
        'TransmissionSpeeds', 'EngineHP', 'EngineКW',
        'EngineConfiguration', 'EngineModel', 'FuelTypeSecondary',
        'ElectrificationLevel', 'BatteryType', 'BatteryPacks',
        'ChargerLevel', 'ChargerPowerKW',
        'BasePrice', 'DestinationMarket',
        'SeatBeltsAll', 'AirBagLocFront', 'AirBagLocSide',
        'CurbWeightLB', 'WheelSizeFront', 'WheelSizeRear',
        'PlantCity', 'PlantState',
        'NCSAMake', 'NCSAModel',
        'Note', 'PossibleValues',
    ];

    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Decode a single VIN.
     *
     * @param  string   $vin        17-char VIN (already validated + uppercased)
     * @param  int|null $modelYear  Optional model year hint
     * @param  bool     $extended   Return extended NHTSA fields (Pro/Premium only)
     * @return array{data: array, cached: bool, vin: string}
     */
    public function decode(string $vin, ?int $modelYear = null, bool $extended = false): array
    {
        $cacheKey = $this->cacheKey($vin, $modelYear, $extended);

        $cached = Cache::get($cacheKey);
        if ($cached !== null) {
            return ['data' => $cached, 'cached' => true, 'vin' => $vin];
        }

        $url  = self::BASE_URL . '/DecodeVinValues/' . urlencode($vin);
        $query = ['format' => 'json'];
        if ($modelYear) {
            $query['modelyear'] = $modelYear;
        }

        $response = Http::timeout(self::HTTP_TIMEOUT)->get($url, $query);

        if (! $response->successful()) {
            Log::warning('[VinDecoder] NHTSA API error', [
                'vin'    => $vin,
                'status' => $response->status(),
            ]);
            return ['data' => null, 'cached' => false, 'vin' => $vin, 'error' => 'NHTSA API unavailable'];
        }

        $payload = $response->json();
        $raw     = $payload['Results'][0] ?? null;

        if (! $raw) {
            return ['data' => null, 'cached' => false, 'vin' => $vin, 'error' => 'No results returned'];
        }

        $data = $this->filterFields($raw, $extended);
        Cache::put($cacheKey, $data, self::CACHE_TTL);

        return ['data' => $data, 'cached' => false, 'vin' => $vin];
    }

    /**
     * Decode a batch of up to 50 VINs.
     *
     * @param  array<int, array{vin: string, model_year?: int|null}> $items
     * @param  bool $extended
     * @return array{results: array, cached_count: int}
     */
    public function decodeBatch(array $items, bool $extended = false): array
    {
        $results     = [];
        $toFetch     = [];   // items not in cache
        $cachedCount = 0;

        // Check cache first for each item
        foreach ($items as $idx => $item) {
            $vin  = strtoupper($item['vin']);
            $year = $item['model_year'] ?? null;
            $key  = $this->cacheKey($vin, $year, $extended);
            $hit  = Cache::get($key);
            if ($hit !== null) {
                $results[$idx] = ['data' => $hit, 'cached' => true, 'vin' => $vin];
                $cachedCount++;
            } else {
                $toFetch[$idx] = compact('vin', 'year');
            }
        }

        if (empty($toFetch)) {
            return ['results' => array_values($results), 'cached_count' => $cachedCount];
        }

        // Build NHTSA batch DATA string: "vin1,year1;vin2;vin3,year3"
        $dataParts = array_map(
            fn ($item) => $item['year'] ? "{$item['vin']},{$item['year']}" : $item['vin'],
            $toFetch
        );
        $data = implode(';', $dataParts);

        $response = Http::timeout(self::HTTP_TIMEOUT)
            ->asForm()
            ->post(self::BASE_URL . '/DecodeVINValuesBatch', [
                'DATA'   => $data,
                'format' => 'json',
            ]);

        if (! $response->successful()) {
            Log::warning('[VinDecoder] NHTSA batch API error', ['status' => $response->status()]);
            // Return error entries for all uncached items
            foreach (array_keys($toFetch) as $idx) {
                $results[$idx] = [
                    'data'   => null,
                    'cached' => false,
                    'vin'    => $toFetch[$idx]['vin'],
                    'error'  => 'NHTSA API unavailable',
                ];
            }
            ksort($results);
            return ['results' => array_values($results), 'cached_count' => $cachedCount];
        }

        $apiResults = $response->json()['Results'] ?? [];

        // Map results back to original index order via VIN
        $apiByVin = [];
        foreach ($apiResults as $row) {
            $v = strtoupper((string) ($row['VIN'] ?? ''));
            if ($v) {
                $apiByVin[$v] = $row;
            }
        }

        foreach ($toFetch as $idx => $item) {
            $vin  = $item['vin'];
            $year = $item['year'];
            $raw  = $apiByVin[$vin] ?? null;

            if (! $raw) {
                $results[$idx] = ['data' => null, 'cached' => false, 'vin' => $vin, 'error' => 'No results'];
                continue;
            }

            $decoded = $this->filterFields($raw, $extended);
            Cache::put($this->cacheKey($vin, $year, $extended), $decoded, self::CACHE_TTL);
            $results[$idx] = ['data' => $decoded, 'cached' => false, 'vin' => $vin];
        }

        ksort($results);
        return ['results' => array_values($results), 'cached_count' => $cachedCount];
    }

    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Validate a VIN against ISO 3779 rules:
     *  - exactly 17 characters
     *  - no I, O, Q (visually ambiguous)
     *  - uppercase
     *  - optional check-digit verification (position 9)
     *
     * @return string|null  null = valid; string = error message
     */
    public function validate(string $vin): ?string
    {
        $vin = strtoupper(trim($vin));

        if (strlen($vin) !== 17) {
            return 'VIN must be exactly 17 characters.';
        }

        if (preg_match('/[IOQ]/', $vin)) {
            return 'VIN must not contain the letters I, O, or Q.';
        }

        if (! preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $vin)) {
            return 'VIN contains invalid characters.';
        }

        if (! $this->verifyCheckDigit($vin)) {
            // Some valid VINs (non-US, pre-1981) fail the check digit.
            // We warn but don't hard-reject — the API call will surface errors itself.
            // Return null to allow the decode attempt.
        }

        return null;
    }

    /**
     * ISO 3779 / NHTSA check-digit algorithm.
     * Returns true if position 9 (index 8) is correct.
     */
    private function verifyCheckDigit(string $vin): bool
    {
        $transliteration = [
            'A' => 1,  'B' => 2,  'C' => 3,  'D' => 4,  'E' => 5,
            'F' => 6,  'G' => 7,  'H' => 8,
            'J' => 1,  'K' => 2,  'L' => 3,  'M' => 4,  'N' => 5,
            'P' => 7,  'R' => 9,
            'S' => 2,  'T' => 3,  'U' => 4,  'V' => 5,  'W' => 6,
            'X' => 7,  'Y' => 8,  'Z' => 9,
        ];
        $weights = [8, 7, 6, 5, 4, 3, 2, 10, 0, 9, 8, 7, 6, 5, 4, 3, 2];

        $sum = 0;
        for ($i = 0; $i < 17; $i++) {
            $char = $vin[$i];
            $val  = is_numeric($char) ? (int) $char : ($transliteration[$char] ?? 0);
            $sum += $val * $weights[$i];
        }

        $remainder  = $sum % 11;
        $checkChar  = $remainder === 10 ? 'X' : (string) $remainder;

        return $vin[8] === $checkChar;
    }

    private function filterFields(array $raw, bool $extended): array
    {
        $fields = self::CORE_FIELDS;
        if ($extended) {
            $fields = array_merge($fields, self::EXTENDED_FIELDS);
        }

        $result = [];
        foreach ($fields as $field) {
            if (array_key_exists($field, $raw)) {
                $result[$field] = $raw[$field] !== '' ? $raw[$field] : null;
            }
        }
        return $result;
    }

    private function cacheKey(string $vin, ?int $year, bool $extended): string
    {
        return 'vin:decode:' . $vin . ':' . ($year ?? '0') . ':' . ($extended ? '1' : '0');
    }
}
