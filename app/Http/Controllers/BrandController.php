<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * GET /api/v1/brands   — list all vehicle brands with vehicle counts.
 * GET /api/brands      — 301 redirect preserved in routes/api.php.
 *
 * Public endpoint — no API key required.
 * Cached for 1 hour; invalidate with Cache::forget('catalog.brands.v2').
 */
class BrandController extends Controller
{
    public function index(): JsonResponse
    {
        $brands = Cache::remember('catalog.brands.v2', 3600, function () {
            return DB::connection('vehicles_sqlite')
                ->table('catalog_vehicle')
                ->where('status', 'ACTIVE')
                ->selectRaw('make_slug AS slug, make_name AS name, COUNT(*) AS vehicle_count')
                ->groupBy('make_slug', 'make_name')
                ->orderByDesc('vehicle_count')
                ->orderBy('make_name')
                ->get()
                ->map(fn ($row) => [
                    'slug'          => $row->slug,
                    'name'          => $row->name,
                    'vehicle_count' => (int) $row->vehicle_count,
                ])
                ->values()
                ->all();
        });

        return response()->json($brands);
    }
}
