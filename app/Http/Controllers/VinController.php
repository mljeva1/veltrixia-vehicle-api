<?php

namespace App\Http\Controllers;

use App\Enums\SubscriptionStatus;
use App\Http\Requests\VinDecodeBatchRequest;
use App\Http\Requests\VinDecodeRequest;
use App\Models\ApiKey;
use App\Models\Subscription;
use App\Services\CatalogVinService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * VIN Decode API — powered by the offline catalog (CatalogVinService).
 *
 * POST /api/v1/vin/decode
 * POST /api/v1/vin/decode/batch
 *
 * Both routes require API key auth + plan.limits:vin middleware.
 * Batch additionally requires plan.vin_batch_enabled = true.
 *
 * Decode is fully offline (no NHTSA fallback).
 * Results are cached in vin_decode_cache for 30 days.
 */
class VinController extends Controller
{
    public function __construct(
        private readonly CatalogVinService $vinService,
    ) {}

    // ── POST /api/v1/vin/decode ───────────────────────────────────────────────

    /**
     * Decode a single VIN.
     *
     * Body:
     * {
     *   "vin": "WAUZZZ8K9DA123456",  // required — 17 chars, ISO 3779 charset
     *   "model_year": 2013           // optional — override position-10 year derivation
     * }
     * Headers:
     *   X-Region: EU | NA | APAC | LATAM | MEA | GLOBAL (default)
     */
    public function decode(VinDecodeRequest $request): JsonResponse
    {
        $vin       = $request->getVin();
        $modelYear = $request->getModelYear();
        $region    = $request->getRegion();

        $result = $this->vinService->decode($vin, $region, $modelYear);

        return response()->json($result);
    }

    // ── POST /api/v1/vin/decode/batch ─────────────────────────────────────────

    /**
     * Decode up to 50 VINs in a single request.
     *
     * Body:
     * {
     *   "items": [
     *     { "vin": "WAUZZZ8K9DA123456" },
     *     { "vin": "1HGBH41JXMN109186", "model_year": 2021 }
     *   ]
     * }
     * Headers:
     *   X-Region: EU | NA | APAC | LATAM | MEA | GLOBAL (default)
     *
     * Plan gate: vin_batch_enabled must be true.
     * HTTP response is always 200; invalid items carry status=invalid inline.
     */
    public function decodeBatch(VinDecodeBatchRequest $request): JsonResponse
    {
        // Batch feature gate
        $plan = $this->resolvePlan($request);
        if (! $plan?->vin_batch_enabled) {
            return response()->json([
                'message' => 'Batch VIN decoding is not available on your current plan. Upgrade to Pro or Premium.',
                'errors'  => [],
                'code'    => 'feature_not_available',
            ], 403);
        }

        $region  = $request->getRegion();
        $items   = $request->getItems();
        $results = [];

        foreach ($items as $item) {
            $raw = $item['vin'];

            // Per-item format validation (charset + length)
            if (! $this->isValidVin($raw)) {
                $results[] = [
                    'data' => [
                        'input'      => ['vin' => $raw, 'region' => $region],
                        'decoded'    => null,
                        'best_match' => null,
                        'candidates' => [],
                        'meta'       => [
                            'status'           => 'invalid',
                            'cached'           => false,
                            'decode_region'    => $region,
                            'wmi_rule_matched' => false,
                            'rule_source'      => null,
                            'checksum_valid'   => false,
                        ],
                    ],
                ];
                continue;
            }

            $results[] = $this->vinService->decode($raw, $region, $item['model_year']);
        }

        return response()->json([
            'count'   => count($results),
            'region'  => $region,
            'results' => $results,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────

    /** ISO 3779 VIN format check (17 chars, valid charset, no I/O/Q). */
    private function isValidVin(string $vin): bool
    {
        return strlen($vin) === 17 && preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $vin) === 1;
    }

    /**
     * Load the plan for the authenticated API key user.
     *
     * EnforcePlanLimits middleware stores the resolved plan in request
     * attributes so we can avoid a duplicate subscription+plan DB query.
     * The DB fallback path is retained as a safety net (e.g. unit tests that
     * call decodeBatch without the middleware stack).
     *
     * Returns null if no active subscription is found.
     */
    private function resolvePlan(Request $request): ?\App\Models\Plan
    {
        // Fast path: middleware already resolved and stored the plan.
        $cached = $request->attributes->get('plan');
        if ($cached instanceof \App\Models\Plan) {
            return $cached;
        }

        // Fallback: load from DB (covers test contexts without middleware).
        /** @var ApiKey|null $apiKey */
        $apiKey = $request->attributes->get('api_key');
        if (! $apiKey) {
            return null;
        }

        $subscription = Subscription::query()
            ->with('plan')
            ->where('user_id', $apiKey->user_id)
            ->whereIn('sub_status', [
                SubscriptionStatus::Active->value,
                SubscriptionStatus::Trialing->value,
            ])
            ->where(function ($q) {
                $q->whereNull('current_period_end')
                    ->orWhere('current_period_end', '>=', now());
            })
            ->orderByDesc('current_period_end')
            ->first();

        return $subscription?->plan;
    }
}
