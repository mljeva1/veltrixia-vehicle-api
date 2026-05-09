<?php

namespace App\Http\Controllers;

use App\Http\Requests\VehicleListRequest;
use App\Http\Resources\VehicleDetailResource;
use App\Http\Resources\VehicleListResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Vehicles API — collection and detail.
 *
 * GET /api/v1/vehicles
 *   Paginated, filterable vehicle list from catalog_vehicle.
 *   JOINs vehicle_search_index only when ?q= is present (FTS via search_blob LIKE).
 *
 * GET /api/v1/vehicles/{id}
 *   Full detail: catalog_vehicle LEFT JOIN catalog_specs LEFT JOIN catalog_text.
 *
 * VIN decode is a separate concern handled by POST /api/v1/vin/decode.
 *
 * Query strategy (list):
 *   - All scalar filters run directly against catalog_vehicle, which carries
 *     its own indexed columns (idx_catalog_vehicle_lookup covers the hot path).
 *   - All DB enum values are UPPERCASE; VehicleListRequest normalises inputs.
 *
 * MySQL migration note:
 *   - Replace search_blob LIKE with MATCH() AGAINST() on a FULLTEXT index.
 *   - NULLS LAST/FIRST in ORDER BY uses the CASE workaround for compatibility.
 */
class VehicleController extends Controller
{
    private const CONN = 'vehicles_sqlite';

    // ── GET /api/v1/vehicles ──────────────────────────────────────────────────

    public function index(VehicleListRequest $request): JsonResponse
    {
        return $this->listVehicles($request);
    }

    // ── GET /api/v1/vehicles/{id} ─────────────────────────────────────────────

    public function show(int $id): JsonResponse
    {
        // Cache key: vx:vehicle:{id}  TTL: 24 h
        // The catalogue row is static data; every caller gets identical results
        // regardless of which API key was used — safe to cache globally.
        // Cache::remember() does not cache null, so a not-found ID always hits DB.
        $row = Cache::remember('vx:vehicle:' . $id, 86400, function () use ($id) {
            return DB::connection(self::CONN)
                ->table('catalog_vehicle as cv')
                ->leftJoin('catalog_specs as cs', 'cs.vehicle_id', '=', 'cv.id')
                ->leftJoin('catalog_text as ct', 'ct.vehicle_id', '=', 'cv.id')
                ->selectRaw('
                    cv.*,
                    cs.vehicle_id            AS spec_vehicle_id,
                    cs.length_mm,            cs.width_mm,
                    cs.width_with_mirrors_mm, cs.height_mm,
                    cs.wheelbase_mm,         cs.front_track_mm,
                    cs.rear_track_mm,        cs.ground_clearance_mm,
                    cs.curb_weight_kg,       cs.dry_weight_kg,
                    cs.gross_weight_kg,
                    cs.trunk_capacity_l,     cs.trunk_capacity_max_l,
                    cs.fuel_tank_l,          cs.adblue_tank_l,
                    cs.seats_front_rear_layout, cs.turning_circle_m,
                    cs.drag_coefficient,
                    cs.top_speed_kph,
                    cs.acceleration_0_100_s, cs.acceleration_0_60_mph_s,
                    cs.acceleration_0_1000m_s,
                    cs.city_consumption_l_100km,    cs.highway_consumption_l_100km,
                    cs.combined_consumption_l_100km, cs.combined_consumption_wltp_l_100km,
                    cs.co2_g_km,             cs.co2_wltp_g_km,
                    cs.battery_capacity_kwh, cs.electric_range_km,
                    cs.electric_range_wltp_km, cs.avg_energy_use_kwh_100km,
                    cs.total_system_power_hp, cs.total_system_power_kw,
                    cs.total_system_torque_nm,
                    cs.total_electric_power_hp, cs.total_electric_torque_nm,
                    cs.number_of_electric_motors,
                    cs.front_suspension,     cs.rear_suspension,
                    cs.front_brakes,         cs.rear_brakes,
                    cs.front_tyre,           cs.rear_tyre,
                    cs.steering_type,        cs.steering_turns_lock_to_lock,
                    cs.approach_angle_deg,   cs.departure_angle_deg,
                    cs.breakover_angle_deg,  cs.max_towing_kg,
                    cs.euro_ncap_rating,
                    ct.vehicle_id            AS text_vehicle_id,
                    ct.display_title,        ct.short_summary,
                    ct.market_summary,       ct.powertrain_summary,
                    ct.body_summary,
                    ct.use_case_tags_json,   ct.search_keywords
                ')
                ->where('cv.id', $id)
                ->first();
        });

        if ($row === null) {
            return response()->json([
                'message' => 'Vehicle not found.',
                'errors'  => [],
                'code'    => 'not_found',
            ], 404);
        }

        return response()->json(['data' => VehicleDetailResource::fromRow($row)]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // List / search
    // ─────────────────────────────────────────────────────────────────────────

    private function listVehicles(VehicleListRequest $request): JsonResponse
    {
        $validated  = $request->validated();
        $q          = isset($validated['q']) ? trim((string) $validated['q']) : null;
        $make       = $validated['make']       ?? null;
        $model      = $validated['model']      ?? null;
        $generation = $validated['generation'] ?? null;
        $bodyType   = $validated['body_type']  ?? null;
        $year       = isset($validated['year'])       ? (int) $validated['year']       : null;
        $yearFrom   = isset($validated['year_from'])  ? (int) $validated['year_from']  : null;
        $yearTo     = isset($validated['year_to'])    ? (int) $validated['year_to']    : null;
        $hpMin      = isset($validated['power_hp_min'])        ? (int) $validated['power_hp_min']        : null;
        $hpMax      = isset($validated['power_hp_max'])        ? (int) $validated['power_hp_max']        : null;
        $ccMin      = isset($validated['displacement_cc_min']) ? (int) $validated['displacement_cc_min'] : null;
        $ccMax      = isset($validated['displacement_cc_max']) ? (int) $validated['displacement_cc_max'] : null;
        $region     = $validated['market_region'] ?? null;
        $fuelTypes  = $request->getFuelTypes();
        $drivetrain = $request->getDrivetrain();
        $transType  = $request->getTransmissionType();
        $sort       = $request->getSort();
        $perPage    = $request->getPerPage();
        $page       = $request->getPage();
        $offset     = ($page - 1) * $perPage;

        // ── Base query ────────────────────────────────────────────────────────
        $conn = DB::connection(self::CONN);

        // JOIN vehicle_search_index only when ?q= is present.
        if ($q !== null && $q !== '') {
            $query = $conn->table('catalog_vehicle as cv')
                ->join('vehicle_search_index as vsi', 'vsi.vehicle_id', '=', 'cv.id')
                ->select('cv.*');
        } else {
            $query = $conn->table('catalog_vehicle as cv')->select('cv.*');
        }

        // Exclude ETL-corrupted rows where year_from > year_to (3 known rows: ids 16867, 16868, 26729).
        // These cause spurious hits in year_from / year_to filter queries.
        $query->whereRaw('(cv.year_to IS NULL OR cv.year_from <= cv.year_to)');

        // ── Filters ───────────────────────────────────────────────────────────
        if ($make !== null) {
            $query->where('cv.make_slug', VehicleListRequest::toSlug($make));
        }
        if ($model !== null) {
            $query->where('cv.model_slug', VehicleListRequest::toSlug($model));
        }
        if ($generation !== null) {
            $query->where('cv.generation_slug', VehicleListRequest::toSlug($generation));
        }
        if ($bodyType !== null) {
            $query->where('cv.body_type', strtoupper(trim($bodyType)));
        }
        if (! empty($fuelTypes)) {
            count($fuelTypes) === 1
                ? $query->where('cv.fuel_type', $fuelTypes[0])
                : $query->whereIn('cv.fuel_type', $fuelTypes);
        }
        if ($drivetrain !== null) {
            $query->where('cv.drivetrain', $drivetrain);
        }
        if ($transType !== null) {
            $query->where('cv.transmission_type', $transType);
        }

        // Year exact: production range includes this year
        if ($year !== null) {
            $query->where('cv.year_from', '<=', $year)
                  ->where(function ($sub) use ($year) {
                      $sub->whereNull('cv.year_to')
                          ->orWhere('cv.year_to', '>=', $year);
                  });
        }

        // year_from filter: variants that START at or after this year
        if ($yearFrom !== null) {
            $query->where('cv.year_from', '>=', $yearFrom);
        }

        // year_to filter: variants that END at or before this year (open-ended are excluded)
        if ($yearTo !== null) {
            $query->whereNotNull('cv.year_to')
                  ->where('cv.year_to', '<=', $yearTo);
        }

        if ($hpMin !== null) {
            $query->where('cv.power_hp', '>=', $hpMin);
        }
        if ($hpMax !== null) {
            $query->where('cv.power_hp', '<=', $hpMax);
        }
        if ($ccMin !== null) {
            $query->where('cv.displacement_cc', '>=', $ccMin);
        }
        if ($ccMax !== null) {
            $query->where('cv.displacement_cc', '<=', $ccMax);
        }
        if ($region !== null) {
            $query->where('cv.market_region', strtoupper(trim($region)));
        }

        // Full-text: split on whitespace, require each token to appear in search_blob
        if ($q !== null && $q !== '') {
            $tokens = array_values(array_filter(
                preg_split('/\s+/', $q),
                fn ($t) => strlen($t) >= 2
            ));
            foreach ($tokens as $token) {
                $query->where('vsi.search_blob', 'like', '%' . $token . '%');
            }
        }

        // ── Cache key ─────────────────────────────────────────────────────────
        // Built from all normalized query-affecting parameters.
        // API key identity is intentionally excluded — catalogue data is identical
        // for all users; caching per-key would defeat the purpose.
        $cachePayload = [
            'q'          => $q,
            'make'       => $make !== null ? VehicleListRequest::toSlug($make) : null,
            'model'      => $model !== null ? VehicleListRequest::toSlug($model) : null,
            'generation' => $generation !== null ? VehicleListRequest::toSlug($generation) : null,
            'body_type'  => $bodyType !== null ? strtoupper(trim($bodyType)) : null,
            'fuel_types' => $fuelTypes,
            'drivetrain' => $drivetrain,
            'trans_type' => $transType,
            'year'       => $year,
            'year_from'  => $yearFrom,
            'year_to'    => $yearTo,
            'hp_min'     => $hpMin,
            'hp_max'     => $hpMax,
            'cc_min'     => $ccMin,
            'cc_max'     => $ccMax,
            'region'     => $region !== null ? strtoupper(trim($region)) : null,
            'sort'       => $sort,
            'per_page'   => $perPage,
            'page'       => $page,
        ];

        // Cache key: vx:vehicles:{sha256(normalized params)}  TTL: 10 min
        $cacheKey = 'vx:vehicles:' . hash('sha256', json_encode($cachePayload));

        /** @var array{total:int, rows:list<object>} $cached */
        $cached = Cache::remember($cacheKey, 600, function () use ($query, $sort, $offset, $perPage) {
            $total = (clone $query)->count('cv.id');

            // CASE workaround for NULLs keeps behaviour identical on MySQL 5.7+ and SQLite.
            match ($sort) {
                'year_asc'   => $query->orderBy('cv.year_from', 'asc'),
                'power_desc' => $query->orderByRaw(
                    'CASE WHEN cv.power_hp IS NULL THEN 1 ELSE 0 END ASC, cv.power_hp DESC'
                ),
                'power_asc'  => $query->orderByRaw(
                    'CASE WHEN cv.power_hp IS NULL THEN 1 ELSE 0 END ASC, cv.power_hp ASC'
                ),
                'make_asc'   => $query->orderBy('cv.make_slug', 'asc')->orderBy('cv.model_slug', 'asc'),
                'model_asc'  => $query->orderBy('cv.model_slug', 'asc'),
                default      => $query->orderBy('cv.year_from', 'desc'),
            };
            $query->orderBy('cv.id', 'asc');

            return [
                'total' => $total,
                'rows'  => $query->offset($offset)->limit($perPage)->get()->all(),
            ];
        });

        $total = $cached['total'];
        $rows  = collect($cached['rows']);

        // ── Pagination ────────────────────────────────────────────────────────
        $lastPage = max(1, (int) ceil($total / $perPage));
        $from     = $total > 0 ? $offset + 1 : null;
        $to       = $total > 0 ? min($offset + $perPage, $total) : null;

        $request->attributes->set('x_total_count', $total);

        return response()->json([
            'data'  => $rows->map(fn ($row) => VehicleListResource::fromRow($row))->values(),
            'meta'  => [
                'current_page' => $page,
                'per_page'     => $perPage,
                'total'        => $total,
                'last_page'    => $lastPage,
                'from'         => $from,
                'to'           => $to,
            ],
            'links' => $this->paginationLinks($request, $page, $lastPage),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────

    private function paginationLinks(Request $request, int $page, int $lastPage): array
    {
        $base   = $request->url();
        $params = $request->except('page');

        $url = fn (?int $p): ?string => $p !== null
            ? $base . '?' . http_build_query(array_merge($params, ['page' => $p]))
            : null;

        return [
            'first' => $url(1),
            'prev'  => $page > 1 ? $url($page - 1) : null,
            'next'  => $page < $lastPage ? $url($page + 1) : null,
            'last'  => $url($lastPage),
        ];
    }
}
