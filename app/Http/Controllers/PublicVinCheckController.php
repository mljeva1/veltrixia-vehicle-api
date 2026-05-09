<?php

namespace App\Http\Controllers;

use App\Services\CatalogVinService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public free-tier VIN check for the marketing landing page.
 *
 * Rules:
 *   - No API key required
 *   - Rate-limited at 5 req/hr per IP via the 'public-vin-check' named limiter
 *   - Returns a deliberately limited response subset — not the full paid payload
 *   - Reuses the same CatalogVinService used by the paid endpoint (no logic duplication)
 */
class PublicVinCheckController extends Controller
{
    private const VALID_REGIONS = ['GLOBAL', 'EU', 'NA', 'APAC', 'LATAM', 'MEA'];
    private const MAX_CANDIDATES = 3;

    public function __construct(
        private readonly CatalogVinService $vinService,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        // ── 1. Normalize input ────────────────────────────────────────────────
        $raw    = (string) $request->input('vin', '');
        $vin    = strtoupper(preg_replace('/[\s\-_]/', '', $raw));
        $region = strtoupper((string) $request->input('region', 'GLOBAL'));

        if (! in_array($region, self::VALID_REGIONS, true)) {
            $region = 'GLOBAL';
        }

        // ── 2. Validate ───────────────────────────────────────────────────────
        if ($vin === '') {
            return response()->json([
                'message' => 'VIN is required.',
                'error'   => 'missing_vin',
            ], 422);
        }

        if (strlen($vin) !== 17) {
            return response()->json([
                'message' => 'VIN must be exactly 17 characters (excluding spaces and dashes).',
                'error'   => 'invalid_vin_length',
            ], 422);
        }

        if (! preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $vin)) {
            return response()->json([
                'message' => 'VIN contains invalid characters. Use only A–H, J–N, P–Z, and 0–9 (letters I, O, Q are not valid in VINs).',
                'error'   => 'invalid_vin_format',
            ], 422);
        }

        // ── 3. Decode via service (same logic as paid endpoint) ───────────────
        $full = $this->vinService->decode($vin, $region);
        $data = $full['data'] ?? [];

        // ── 4. Build public-safe response — strip internal fields ─────────────
        return response()->json([
            'data' => $this->buildPublicPayload($data),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────

    private function buildPublicPayload(array $data): array
    {
        $decoded    = $data['decoded']    ?? [];
        $bestMatch  = $data['best_match'] ?? null;
        $candidates = $data['candidates'] ?? [];
        $meta       = $data['meta']       ?? [];

        // Limit candidates to top 3, strip internal fields
        $publicCandidates = array_map(
            fn (array $c) => $this->filterMatchFields($c),
            array_slice($candidates, 0, self::MAX_CANDIDATES)
        );

        $payload = [
            'input' => [
                'vin'    => $data['input']['vin']    ?? '',
                'region' => $data['input']['region'] ?? 'GLOBAL',
            ],

            // Only basic WMI-derived fields — no internal serial/plant/year_code
            'decoded' => [
                'wmi'  => $decoded['wmi']  ?? null,
                'make' => $decoded['make'] ?? null,
                'year' => $decoded['year'] ?? null,
            ],

            // Best match — internal IDs and slugs stripped
            'best_match' => $bestMatch
                ? $this->filterMatchFields($bestMatch)
                : null,

            // Top 3 candidates max
            'candidates' => $publicCandidates,

            // Only operational status fields — no cache/rule-source internals
            'meta' => [
                'status'         => $meta['status']         ?? 'unresolved',
                'checksum_valid' => $meta['checksum_valid']  ?? null,
                'weak_vin'       => $meta['weak_vin']        ?? false,
            ],
        ];

        // Add an honest limitation note for partial results
        $status = $meta['status'] ?? 'unresolved';
        if (in_array($status, ['candidates', 'unresolved'], true) || ($meta['weak_vin'] ?? false)) {
            $payload['meta']['limitation_note'] = match (true) {
                ($meta['weak_vin'] ?? false)    => 'Masked or partial VIN — result decoded from WMI and VDS only. Full VIN yields higher confidence.',
                $status === 'candidates'        => 'Multiple candidate matches found. Confidence scoring is heuristic — not sourced from manufacturer databases.',
                $status === 'unresolved'        => 'No catalog match found for this VIN. The WMI may be rare or not yet in the rule set.',
                default                         => null,
            };
        }

        return $payload;
    }

    /**
     * Strip fields that should never be in a public demo response.
     * Removes: internal IDs, URL slugs, drivetrain/transmission detail
     * (those are paid-tier structured data).
     */
    private function filterMatchFields(array $match): array
    {
        return [
            'make'       => $match['make']       ?? null,
            'model'      => $match['model']      ?? null,
            'generation' => $match['generation'] ?? null,
            'year_from'  => $match['year_from']  ?? null,
            'year_to'    => $match['year_to']    ?? null,
            'fuel_type'  => $match['fuel_type']  ?? null,
            'body_type'  => $match['body_type']  ?? null,
            'confidence' => $match['confidence'] ?? null,
        ];
    }
}
