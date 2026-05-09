<?php

namespace App\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\Pagination;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\VehicleResource;
use Illuminate\Support\Facades\DB;

/**
 * Bridges API Platform with the custom vehicles SQLite database.
 *
 * Collection queries JOIN VEHICLES with vehicle_index so that indexed numeric
 * columns are available for efficient filtering and sorting.
 *
 * Supported query params — collection:
 *   brand / make … exact brand name, case-insensitive (match on vehicle_index.make_norm)
 *   model        … exact model name (vehicle_index.model_norm)
 *   fuel_type    … petrol | diesel | hybrid | electric (vehicle_index.fuel_type, normalised)
 *   body_type    … e.g. "Sedan" — searched in VEHICLES.car_data_json
 *   year         … 4-digit year; year_from ≤ year AND (year_to IS NULL OR year_to ≥ year)
 *   engine_cc    … displacement in cc (exact, vehicle_index)
 *   power_hp     … HP (exact, vehicle_index)
 *   doors        … number of doors (exact, vehicle_index)
 *   drivetrain   … fwd | rwd | awd | 4wd (vehicle_index, case-insensitive)
 *   gearbox_type … auto | manual | cvt | dct (vehicle_index, case-insensitive)
 *   q            … full-text LIKE over brand, model, generation, engine, engine_period
 *   sort         … brand | model | id (default: id)
 *   dir          … asc | desc (default: asc)
 *   per_page     … items per page, max 100
 *
 * @implements ProviderInterface<VehicleResource>
 */
class VehicleProvider implements ProviderInterface
{
    public function __construct(
        private readonly Pagination $pagination,
    ) {}

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        if ($operation instanceof CollectionOperationInterface) {
            return $this->provideCollection($operation, $context);
        }

        return $this->provideItem((int) ($uriVariables['id'] ?? 0), $context);
    }

    // ─────────────────────────────────────────────────────────────────────

    private function provideCollection(Operation $operation, array $context): TraversablePaginator
    {
        // Čitamo direktno iz requesta – $context['filters'] nije populiran
        // za custom providere bez explicitno deklariranih AP filtera
        $request = $context['request'] ?? null;

        $brand       = $request?->query('brand') ?? $request?->query('make');
        $model       = $request?->query('model');
        $fuelType    = $request?->query('fuel_type');
        $bodyType    = $request?->query('body_type');
        $year        = $request?->query('year');
        $q           = $request?->query('q');
        $sort        = $request?->query('sort', 'id');
        $dir         = strtolower($request?->query('dir', 'asc') ?? 'asc') === 'desc' ? 'desc' : 'asc';
        $perPage     = (int) ($request?->query('per_page', 0) ?: 0);
        $engineCc    = $request?->query('engine_cc');
        $powerHp     = $request?->query('power_hp');
        $doors       = $request?->query('doors');
        $drivetrain  = $request?->query('drivetrain');
        $gearboxType = $request?->query('gearbox_type');

        [$page, $offset, $limit] = $this->pagination->getPagination($operation, $context);

        if ($perPage > 0) {
            $limit  = min($perPage, 100);
            $offset = ($page - 1) * $limit;
        }

        // ── JOIN with vehicle_index for fast indexed filtering ────────────────
        $query = DB::connection('vehicles_sqlite')
            ->table('VEHICLES as v')
            ->join('vehicle_index as vi', 'vi.vehicle_id', '=', 'v.id')
            ->select(
                'v.id', 'v.car_name', 'v.car_model', 'v.car_gen',
                'v.car_engine', 'v.engine_gen', 'v.car_data_json',
                'v.scraped_at', 'v.year_from', 'v.year_to',
                'vi.make_norm', 'vi.model_norm', 'vi.platform_code',
                'vi.fuel_type as norm_fuel', 'vi.engine_cc', 'vi.power_hp',
                'vi.power_kw', 'vi.doors', 'vi.drivetrain',
                'vi.gearbox_type', 'vi.gearbox_speeds'
            );

        // ── Filters ───────────────────────────────────────────────────────────

        if (! empty($brand)) {
            $query->whereRaw('LOWER(vi.make_norm) = LOWER(?)', [$brand]);
        }

        if (! empty($model)) {
            $query->whereRaw('LOWER(vi.model_norm) = LOWER(?)', [$model]);
        }

        // fuel_type via normalised vehicle_index column
        if (! empty($fuelType)) {
            $query->whereRaw('vi.fuel_type = ?', [strtolower(trim((string) $fuelType))]);
        }

        if (! empty($bodyType)) {
            $escaped = addcslashes($bodyType, '%_\\');
            $query->where('v.car_data_json', 'like', '%"body": "' . $escaped . '"%');
        }

        // Year filter via pre-parsed INTEGER columns
        if (! empty($year) && ctype_digit((string) $year)) {
            $y = (int) $year;
            $query->whereNotNull('v.year_from')
                  ->where('v.year_from', '<=', $y)
                  ->where(function ($q) use ($y) {
                      $q->whereNull('v.year_to')
                        ->orWhere('v.year_to', '>=', $y);
                  });
        }

        // vehicle_index numeric filters
        if (! empty($engineCc) && ctype_digit((string) $engineCc)) {
            $query->where('vi.engine_cc', (int) $engineCc);
        }
        if (! empty($powerHp) && ctype_digit((string) $powerHp)) {
            $query->where('vi.power_hp', (int) $powerHp);
        }
        if (! empty($doors) && ctype_digit((string) $doors)) {
            $query->where('vi.doors', (int) $doors);
        }
        if (! empty($drivetrain)) {
            $query->whereRaw('LOWER(vi.drivetrain) = ?', [strtolower(trim((string) $drivetrain))]);
        }
        if (! empty($gearboxType)) {
            $query->whereRaw('LOWER(vi.gearbox_type) = ?', [strtolower(trim((string) $gearboxType))]);
        }

        if (! empty($q)) {
            $like = '%' . $q . '%';
            $query->where(function ($sub) use ($like) {
                $sub->where('v.car_name',   'like', $like)
                    ->orWhere('v.car_model',  'like', $like)
                    ->orWhere('v.car_gen',    'like', $like)
                    ->orWhere('v.car_engine', 'like', $like)
                    ->orWhere('v.engine_gen', 'like', $like);
            });
        }

        $total = (clone $query)->count(DB::raw('DISTINCT v.id'));

        // ── Sorting ───────────────────────────────────────────────────────────
        $sortColumn = match ($sort) {
            'brand' => 'vi.make_norm',
            'model' => 'vi.model_norm',
            default => 'v.id',
        };

        $rows = $query->orderBy($sortColumn, $dir)
            ->offset($offset)
            ->limit($limit)
            ->get();

        $resources = $rows->map(fn ($row) => $this->rowToResource($row, false));

        // Store total for the X-Total-Count response header (read by AddTotalCountHeader middleware)
        $context['request']?->attributes->set('x_total_count', $total);

        return new TraversablePaginator(
            new \ArrayIterator($resources->all()),
            $page,
            $limit,
            $total,
        );
    }

    private function provideItem(int $id, array $context): ?VehicleResource
    {
        // JOIN vehicle_index to get normalised fields in one query
        $row = DB::connection('vehicles_sqlite')
            ->table('VEHICLES as v')
            ->leftJoin('vehicle_index as vi', 'vi.vehicle_id', '=', 'v.id')
            ->select(
                'v.id', 'v.car_name', 'v.car_model', 'v.car_gen',
                'v.car_engine', 'v.engine_gen', 'v.car_data_json',
                'v.scraped_at', 'v.year_from', 'v.year_to',
                'vi.make_norm', 'vi.model_norm', 'vi.platform_code',
                'vi.fuel_type as norm_fuel', 'vi.engine_cc', 'vi.power_hp',
                'vi.power_kw', 'vi.doors', 'vi.drivetrain',
                'vi.gearbox_type', 'vi.gearbox_speeds'
            )
            ->where('v.id', $id)
            ->first();

        if (! $row) {
            return null;
        }

        $includeSpecs = filter_var(
            $context['request']?->query('include_specs', 'true'),
            FILTER_VALIDATE_BOOLEAN,
            FILTER_NULL_ON_FAILURE,
        ) ?? true;

        return $this->rowToResource($row, $includeSpecs);
    }

    /**
     * Map a database row (optionally with vehicle_index columns) to a VehicleResource DTO.
     *
     * year_from / year_to are read directly from the pre-parsed INTEGER columns in VEHICLES.
     * The full `details` block is only included when $includeSpecs is true and contains
     * the unwrapped JSON: { title, meta, specs }.
     */
    private function rowToResource(object $row, bool $includeSpecs): VehicleResource
    {
        $parsed = $this->extractDetails($row->car_data_json ?? null);
        $specs  = $parsed['specs'] ?? null;

        // Use pre-parsed INTEGER columns from VEHICLES (no regex parsing of engine_gen)
        $yearFrom = $row->year_from !== null ? (int) $row->year_from : null;
        $yearTo   = $row->year_to   !== null ? (int) $row->year_to   : null;

        // fuel_type from vehicle_index if available, otherwise fallback to JSON
        $fuelType = isset($row->norm_fuel) && $row->norm_fuel !== null
            ? $row->norm_fuel
            : $this->normaliseFuelType($specs['fuel_type'] ?? null);

        return new VehicleResource(
            id:             (int) $row->id,
            brand:          $row->car_name,
            model:          $row->car_model,
            generation:     $row->car_gen,
            engine:         $row->car_engine,
            engine_period:  $row->engine_gen,
            fuel_type:      $fuelType,
            body_type:      $specs['body']      ?? null,
            horsepower:     $this->parseHorsepower($specs['horsepower'] ?? null),
            year_from:      $yearFrom,
            year_to:        $yearTo,
            scraped_at:     $row->scraped_at,
            details:        $includeSpecs ? $parsed : null,
            make_norm:      $row->make_norm      ?? null,
            model_norm:     $row->model_norm     ?? null,
            platform_code:  $row->platform_code  ?? null,
            engine_cc:      isset($row->engine_cc)      && $row->engine_cc      !== null ? (int) $row->engine_cc      : null,
            power_hp:       isset($row->power_hp)       && $row->power_hp       !== null ? (int) $row->power_hp       : null,
            power_kw:       isset($row->power_kw)       && $row->power_kw       !== null ? (int) $row->power_kw       : null,
            doors:          isset($row->doors)          && $row->doors          !== null ? (int) $row->doors          : null,
            drivetrain:     $row->drivetrain     ?? null,
            gearbox_type:   $row->gearbox_type   ?? null,
            gearbox_speeds: isset($row->gearbox_speeds) && $row->gearbox_speeds !== null ? (int) $row->gearbox_speeds : null,
        );
    }

    /**
     * Decode the composite JSON blob and unwrap it into { title, meta, specs }.
     *
     * Stored format:  { "<TITLE>": { "meta": {...}, "specs": {...} } }
     * Returned shape: { "title": "<TITLE>", "meta": {...}, "specs": {...} }
     *
     * Also handles the rare already-unwrapped format { "meta": {...}, "specs": {...} }.
     */
    private function extractDetails(?string $json): ?array
    {
        if (! $json) {
            return null;
        }

        $decoded = json_decode($json, true);

        if (! is_array($decoded) || empty($decoded)) {
            return null;
        }

        // Already unwrapped: no outer title key
        if (array_key_exists('meta', $decoded) || array_key_exists('specs', $decoded)) {
            return [
                'title' => null,
                'meta'  => $decoded['meta']  ?? null,
                'specs' => $decoded['specs'] ?? null,
            ];
        }

        // Wrapped: first (only) key is the title string
        $title = array_key_first($decoded);
        $inner = $decoded[$title] ?? null;

        if (! is_array($inner)) {
            return null;
        }

        return [
            'title' => $title,
            'meta'  => $inner['meta']  ?? null,
            'specs' => $inner['specs'] ?? null,
        ];
    }

    /**
     * Normalise raw DB fuel_type values to the simplified API vocabulary:
     *   petrol  → Petrol, Mild Petrol
     *   diesel  → Diesel, Mild Diesel
     *   hybrid  → Hybrid, Mild Hybrid / Petrol, Mild Hybrid / Diesel
     *   electric → Electric
     */
    private function normaliseFuelType(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $lower = strtolower($raw);

        if (str_contains($lower, 'electric')) {
            return 'electric';
        }
        if (str_contains($lower, 'hybrid')) {
            return 'hybrid';
        }
        if (str_contains($lower, 'diesel')) {
            return 'diesel';
        }
        if (str_contains($lower, 'petrol')) {
            return 'petrol';
        }

        return strtolower($raw); // unknown value — return lowercase as-is
    }

    /**
     * Parse the integer HP value from strings like "510 PS/ 503 HP / 375 kW@ 6500 rpm".
     * Returns null if no HP value is found.
     */
    private function parseHorsepower(?string $raw): ?int
    {
        if (! $raw) {
            return null;
        }

        if (preg_match('/(\d+)\s*HP/i', $raw, $m)) {
            return (int) $m[1];
        }

        // Fallback: try PS (Pferdestärke) — 1 PS ≈ 0.986 HP, close enough for display
        if (preg_match('/(\d+)\s*PS/i', $raw, $m)) {
            return (int) $m[1];
        }

        return null;
    }
}
