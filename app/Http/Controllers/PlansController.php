<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/plans — publicly accessible list of available subscription plans.
 *
 * Returns all active plans with their rate-limit details.
 * Stripe price IDs are excluded from the response (they are in Plan::$hidden).
 */
class PlansController extends Controller
{
    public function index(): JsonResponse
    {
        $plans = Plan::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get([
                'id', 'code', 'name',
                'price_cents',
                'req_per_min', 'req_per_period',
                'vin_per_period', 'batch_decode_limit',
                'max_api_keys', 'period_type',
            ]);

        return response()->json($plans);
    }
}
