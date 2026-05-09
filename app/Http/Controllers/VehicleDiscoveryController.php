<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Public endpoints for vehicle metadata discovery.
 *
 * All endpoints read from the vehicles_sqlite connection and are cached
 * to minimise repeated heavy queries on the read-only vehicles database.
 *
 * GET /api/v1/vehicles/years               — sorted list of all model years
 * GET /api/v1/vehicles/models?brand=Toyota — models for a given brand
 * GET /api/v1/vehicles/stats               — aggregate counts
 */
class VehicleDiscoveryController extends Controller
{
    private const DB = 'vehicles_sqlite';
    private const TABLE = 'catalog_vehicle';

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Return a sorted list of all unique model years present in the database.
     *
     * Uses the pre-parsed year_from / year_to INTEGER columns:
     *   SELECT DISTINCT year_from ... UNION SELECT DISTINCT year_to ...
     * This is a pure SQL operation — no PHP-side regex needed.
     * Cached for 24 hours — the vehicles DB is read-only and rarely changes.
     */
    public function years(): JsonResponse
    {
        $years = Cache::remember('api.vehicles.years', 86400, function () {
            $conn = DB::connection(self::DB);
            $maxAllowed = (int) date('Y') + 2;

            // UNION of both boundary columns gives every year that appears in any period.
            $rows = $conn->select("
                SELECT DISTINCT year_from AS y FROM " . self::TABLE . "
                WHERE year_from IS NOT NULL
                  AND year_from >= 1900 AND year_from <= ?
                UNION
                SELECT DISTINCT year_to AS y FROM " . self::TABLE . "
                WHERE year_to IS NOT NULL
                  AND year_to >= 1900 AND year_to <= ?
            ", [$maxAllowed, $maxAllowed]);

            $years = array_map(fn ($r) => (int) $r->y, $rows);
            sort($years);
            return array_values(array_unique($years));
        });

        return response()->json(['years' => $years, 'total' => count($years)]);
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Return all distinct models for a given brand.
     *
     * Query params:
     *   brand (required) — e.g. "Toyota"
     *
     * Cached per-brand for 1 hour.
     */
    public function models(Request $request): JsonResponse
    {
        $request->validate([
            'brand' => ['required', 'string', 'max:100'],
        ]);

        $brand = trim($request->query('brand'));

        $cacheKey = 'api.vehicles.models.' . strtolower($brand);

        $models = Cache::remember($cacheKey, 3600, function () use ($brand) {
            return DB::connection(self::DB)
                ->table(self::TABLE)
                ->where(DB::connection(self::DB)->raw('LOWER(make_name)'), strtolower($brand))
                ->distinct()
                ->orderBy('model_name')
                ->pluck('model_name')
                ->values()
                ->all();
        });

        return response()->json([
            'brand'  => $brand,
            'models' => $models,
            'total'  => count($models),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Return aggregate statistics about the vehicles database.
     *
     * All counts apply the same ETL guard used by GET /api/v1/vehicles:
     *   (year_to IS NULL OR year_from <= year_to)
     * This excludes 3 known corrupted rows (ids 16867, 16868, 26729) where
     * year_from > year_to, which are also excluded from the public list endpoint.
     *
     * Cached for 24 hours (cache key versioned — increment suffix on schema changes).
     */
    public function stats(): JsonResponse
    {
        $stats = Cache::remember('api.vehicles.stats.v2', 86400, function () {
            // Base: queryable rows only — same guard as VehicleController::listVehicles()
            $db = DB::connection(self::DB)
                ->table(self::TABLE)
                ->whereRaw('(year_to IS NULL OR year_from <= year_to)');

            $total  = (clone $db)->count();
            $brands = (clone $db)->distinct()->count('make_name');

            // Year range: pre-parsed INTEGER columns, no PHP regex.
            // COALESCE(year_to, year_from) treats open-ended periods as still-current.
            $agg = (clone $db)
                ->whereNotNull('year_from')
                ->selectRaw('MIN(year_from) AS year_min, MAX(COALESCE(year_to, year_from)) AS year_max')
                ->first();

            return [
                'total_vehicles' => $total,
                'total_brands'   => $brands,
                'year_min'       => $agg?->year_min ? (int) $agg->year_min : null,
                'year_max'       => $agg?->year_max ? (int) $agg->year_max : null,
                // Count of filterable query dimensions on GET /api/v1/vehicles.
                // Matches VehicleListRequest::rules() — update when new filters are added.
                // Excludes pagination/ordering params (sort, per_page, page).
                'total_search_filters' => 16,
            ];
        });

        return response()->json($stats);
    }
}
