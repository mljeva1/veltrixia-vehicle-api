<?php

namespace App\OpenApi;

use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\OpenApi\Model\MediaType;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\PathItem;
use ApiPlatform\OpenApi\Model\RequestBody;
use ApiPlatform\OpenApi\Model\Response;
use ApiPlatform\OpenApi\OpenApi;
use App\Models\Plan;

/**
 * Decorates the default OpenApiFactory to inject plain Laravel routes that are
 * invisible to API Platform's auto-discovery (vehicles, brands, VIN endpoints).
 *
 * Overrides API Platform's auto-generated vehicle paths with accurate schemas
 * that reflect the catalog_vehicle / catalog_specs / catalog_text structure.
 *
 * Currently adds/overrides:
 *   GET  /api/v1/vehicles          — paginated + filtered vehicle collection
 *   GET  /api/v1/vehicles/{id}     — full vehicle detail with specs and text
 *   GET  /api/v1/brands            — list all brands with vehicle counts
 *   POST /api/v1/vin/decode        — decode a single VIN (offline catalog only)
 *   POST /api/v1/vin/decode/batch  — batch decode up to 50 VINs (offline catalog only)
 */
final class OpenApiDecorator implements OpenApiFactoryInterface
{
    public function __construct(
        private readonly OpenApiFactoryInterface $inner,
    ) {}

    public function __invoke(array $context = []): OpenApi
    {
        $openApi = ($this->inner)($context);

        $openApi = $this->addSecuritySchemes($openApi);
        $this->addVehiclesListPath($openApi);
        $this->addVehiclesDetailPath($openApi);
        $this->addBrandsPath($openApi);
        $this->addVinDecodePath($openApi);
        $this->addVinDecodeBatchPath($openApi);

        return $openApi;
    }

    // ─────────────────────────────────────────────────────────────────────────

    private function addSecuritySchemes(OpenApi $openApi): OpenApi
    {
        return $openApi;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // GET /api/v1/vehicles
    // ─────────────────────────────────────────────────────────────────────────

    private function addVehiclesListPath(OpenApi $openApi): void
    {
        $params = [
            $this->qp('q',                   'string',  'Full-text search across make, model, generation, variant, fuel type, and year. Supports multi-word queries.'),
            $this->qp('make',                'string',  'Filter by brand name (case-insensitive). Accepts plain name or hyphenated slug: "Alfa Romeo" or "alfa-romeo".'),
            $this->qp('model',               'string',  'Filter by model name or slug.'),
            $this->qp('generation',          'string',  'Filter by generation name or slug, e.g. "stelvio-2017".'),
            $this->qp('body_type',           'string',  'Filter by body type (case-insensitive). DB values: SUV, SEDAN, HATCHBACK, COUPE, ESTATE, CONVERTIBLE, PICKUP, VAN, MINIVAN, CROSSOVER.'),
            $this->qp('fuel_type',           'string',  'Filter by fuel type. Accepted: petrol, diesel, hybrid (matches all hybrid variants), full_hybrid, mild_hybrid, plug_in_hybrid, cng, lpg, flex_fuel, electric.'),
            $this->qp('drivetrain',          'string',  'Filter by drivetrain. Accepted: fwd, rwd, awd, 4wd (same as 4x4).'),
            $this->qp('transmission_type',   'string',  'Filter by gearbox type. Accepted: auto (= automatic), manual, cvt, dct, reduction_gear.'),
            $this->qp('year',                'integer', 'Return variants whose production period includes this exact year (year_from ≤ year ≤ year_to).'),
            $this->qp('year_from',           'integer', 'Return variants whose production start year is ≥ this value.'),
            $this->qp('year_to',             'integer', 'Return variants whose production end year is ≤ this value. Open-ended (still in production) variants are excluded.'),
            $this->qp('power_hp_min',        'integer', 'Minimum peak power in HP (inclusive).'),
            $this->qp('power_hp_max',        'integer', 'Maximum peak power in HP (inclusive).'),
            $this->qp('displacement_cc_min', 'integer', 'Minimum engine displacement in cc (inclusive).'),
            $this->qp('displacement_cc_max', 'integer', 'Maximum engine displacement in cc (inclusive).'),
            $this->qp('market_region',       'string',  'Filter by market region, e.g. GLOBAL, EU, NA.'),
            $this->qp('sort',                'string',  'Sort order. relevance (default when ?q= present), year_desc (default otherwise), year_asc, power_desc, power_asc, make_asc, model_asc.'),
            $this->qp('per_page',            'integer', 'Results per page (1–100, default 20).'),
            $this->qp('page',                'integer', 'Page number (default 1).'),
        ];

        $listItemSchema = new \ArrayObject([
            'type'       => 'object',
            'properties' => [
                'id'                 => ['type' => 'integer',  'example' => 1],
                'make'               => ['type' => 'string',   'example' => 'Alfa Romeo'],
                'make_slug'          => ['type' => 'string',   'example' => 'alfa-romeo'],
                'model'              => ['type' => 'string',   'example' => 'Stelvio'],
                'model_slug'         => ['type' => 'string',   'example' => 'stelvio'],
                'generation'         => ['type' => 'string',   'example' => 'Stelvio 2017'],
                'generation_slug'    => ['type' => 'string',   'example' => 'stelvio-2017'],
                'variant'            => ['type' => 'string',   'example' => '2.9 V6 AWD Quadrifoglio'],
                'variant_slug'       => ['type' => 'string',   'example' => '2-9-v6-awd-quadrifoglio'],
                'platform_code'      => ['type' => 'string',   'nullable' => true, 'example' => null],
                'body_type'          => ['type' => 'string',   'example' => 'SUV'],
                'body_doors'         => ['type' => 'integer',  'nullable' => true, 'example' => 5],
                'seats'              => ['type' => 'integer',  'nullable' => true, 'example' => 5],
                'year_from'          => ['type' => 'integer',  'example' => 2017],
                'year_to'            => ['type' => 'integer',  'nullable' => true, 'example' => 2020],
                'market_region'      => ['type' => 'string',   'example' => 'GLOBAL'],
                'fuel_type'          => ['type' => 'string',   'example' => 'PETROL'],
                'displacement_cc'    => ['type' => 'integer',  'nullable' => true, 'example' => 2891],
                'cylinders'          => ['type' => 'integer',  'nullable' => true, 'example' => 6],
                'aspiration'         => ['type' => 'string',   'nullable' => true, 'example' => 'TWIN_TURBO'],
                'engine_code'        => ['type' => 'string',   'nullable' => true, 'example' => 'DTFS'],
                'engine_family'      => ['type' => 'string',   'nullable' => true, 'example' => 'EA288'],
                'power_hp'           => ['type' => 'number',   'nullable' => true, 'example' => 503.0],
                'power_kw'           => ['type' => 'number',   'nullable' => true, 'example' => 375.0],
                'torque_nm'          => ['type' => 'number',   'nullable' => true, 'example' => 600.0],
                'drivetrain'         => ['type' => 'string',   'nullable' => true, 'example' => 'AWD'],
                'transmission_type'  => ['type' => 'string',   'nullable' => true, 'example' => 'AUTOMATIC'],
                'transmission_gears' => ['type' => 'integer',  'nullable' => true, 'example' => 8],
                'is_electrified'     => ['type' => 'boolean',  'example' => false],
                'emission_standard'  => ['type' => 'string',   'nullable' => true, 'example' => 'EURO 6'],
                'vehicle_class'      => ['type' => 'string',   'nullable' => true],
            ],
        ]);

        $responseSchema = new \ArrayObject([
            'application/json' => new MediaType(
                schema: new \ArrayObject([
                    'type'       => 'object',
                    'properties' => [
                        'data'  => [
                            'type'  => 'array',
                            'items' => $listItemSchema,
                        ],
                        'meta'  => [
                            'type'       => 'object',
                            'properties' => [
                                'current_page' => ['type' => 'integer', 'example' => 1],
                                'per_page'     => ['type' => 'integer', 'example' => 20],
                                'total'        => ['type' => 'integer', 'example' => 55881],
                                'last_page'    => ['type' => 'integer', 'example' => 2795],
                                'from'         => ['type' => 'integer', 'nullable' => true, 'example' => 1],
                                'to'           => ['type' => 'integer', 'nullable' => true, 'example' => 20],
                            ],
                        ],
                        'links' => [
                            'type'       => 'object',
                            'properties' => [
                                'first' => ['type' => 'string',  'example' => '/api/v1/vehicles?page=1'],
                                'prev'  => ['type' => 'string',  'nullable' => true],
                                'next'  => ['type' => 'string',  'nullable' => true, 'example' => '/api/v1/vehicles?page=2'],
                                'last'  => ['type' => 'string',  'example' => '/api/v1/vehicles?page=2795'],
                            ],
                        ],
                    ],
                ]),
            ),
        ]);

        $operation = new Operation(
            operationId:  'getVehicles',
            tags:         ['Vehicles'],
            parameters:   $params,
            responses: [
                200 => new Response(description: 'Paginated vehicle collection.', content: $responseSchema),
                401 => new Response(description: 'Missing or invalid API key.'),
                422 => new Response(description: 'Invalid query parameter.'),
                429 => new Response(description: 'Rate limit exceeded.'),
            ],
            summary:     'List and search vehicles',
            description: "Returns a paginated list of vehicle variants from the catalog.\n\n"
                       . "Each item represents one distinct engine/trim variant combination. "
                       . "Use **GET /api/v1/vehicles/{id}** to retrieve full specs and generated summaries.\n\n"
                       . "**Plan limits**\n"
                       . $this->buildPlanLimitsTable('vehicle'),
            security: [['API Key (Bearer)' => []]],
        );

        $openApi->getPaths()->addPath('/api/v1/vehicles', new PathItem(get: $operation));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // GET /api/v1/vehicles/{id}
    // ─────────────────────────────────────────────────────────────────────────

    private function addVehiclesDetailPath(OpenApi $openApi): void
    {
        $idParam = new Parameter(
            name:        'id',
            in:          'path',
            description: 'Numeric vehicle ID from catalog_vehicle.',
            required:    true,
            schema:      ['type' => 'integer', 'example' => 1],
        );

        $responseSchema = new \ArrayObject([
            'application/json' => new MediaType(
                schema: new \ArrayObject([
                    'type'       => 'object',
                    'properties' => [
                        'data' => [
                            'type'       => 'object',
                            'properties' => [
                                // ── Identity ─────────────────────────────────
                                'id'                 => ['type' => 'integer',  'example' => 1],
                                'make'               => ['type' => 'string',   'example' => 'Alfa Romeo'],
                                'make_slug'          => ['type' => 'string',   'example' => 'alfa-romeo'],
                                'model'              => ['type' => 'string',   'example' => 'Stelvio'],
                                'model_slug'         => ['type' => 'string',   'example' => 'stelvio'],
                                'generation'         => ['type' => 'string',   'example' => 'Stelvio 2017'],
                                'generation_slug'    => ['type' => 'string',   'example' => 'stelvio-2017'],
                                'generation_detail'  => ['type' => 'string',   'nullable' => true, 'example' => null],
                                'variant'            => ['type' => 'string',   'example' => '2.9 V6 AWD Quadrifoglio'],
                                'variant_slug'       => ['type' => 'string',   'example' => '2-9-v6-awd-quadrifoglio'],
                                'platform_code'      => ['type' => 'string',   'nullable' => true, 'example' => null],
                                'vehicle_class'      => ['type' => 'string',   'nullable' => true, 'example' => null],
                                'canonical_key'      => ['type' => 'string',   'nullable' => true, 'example' => null],

                                // ── Body / production ─────────────────────────
                                'body_type'          => ['type' => 'string',   'example' => 'SUV'],
                                'body_doors'         => ['type' => 'integer',  'nullable' => true, 'example' => 5],
                                'seats'              => ['type' => 'integer',  'nullable' => true, 'example' => 5],
                                'year_from'          => ['type' => 'integer',  'example' => 2017],
                                'year_to'            => ['type' => 'integer',  'nullable' => true, 'example' => 2020],
                                'market_region'      => ['type' => 'string',   'example' => 'GLOBAL'],

                                // ── Engine / powertrain ───────────────────────
                                'fuel_type'          => ['type' => 'string',   'example' => 'PETROL'],
                                'displacement_cc'    => ['type' => 'integer',  'nullable' => true, 'example' => 2891],
                                'cylinders'          => ['type' => 'integer',  'nullable' => true, 'example' => 6],
                                'valves_total'       => ['type' => 'integer',  'nullable' => true, 'example' => 24],
                                'aspiration'         => ['type' => 'string',   'nullable' => true, 'example' => 'TWIN_TURBO'],
                                'engine_layout'      => ['type' => 'string',   'nullable' => true, 'example' => 'V'],
                                'engine_position'    => ['type' => 'string',   'nullable' => true, 'example' => 'FRONT'],
                                'engine_family'      => ['type' => 'string',   'nullable' => true, 'example' => null],
                                'engine_code'        => ['type' => 'string',   'nullable' => true, 'example' => null],
                                'power_hp'           => ['type' => 'number',   'nullable' => true, 'example' => 503.0],
                                'power_kw'           => ['type' => 'number',   'nullable' => true, 'example' => 375.0],
                                'torque_nm'          => ['type' => 'number',   'nullable' => true, 'example' => 600.0],
                                'is_electrified'     => ['type' => 'boolean',  'example' => false],
                                'emission_standard'  => ['type' => 'string',   'nullable' => true, 'example' => 'EURO 6'],
                                'drivetrain'         => ['type' => 'string',   'nullable' => true, 'example' => 'AWD'],
                                'transmission_type'  => ['type' => 'string',   'nullable' => true, 'example' => 'AUTOMATIC'],
                                'transmission_gears' => ['type' => 'integer',  'nullable' => true, 'example' => 8],

                                // ── Specs (catalog_specs) ─────────────────────
                                'specs'  => [
                                    'type'        => 'object',
                                    'nullable'    => true,
                                    'description' => 'Physical dimensions, performance figures, efficiency data, and chassis details from catalog_specs.',
                                    'properties'  => [
                                        'length_mm'                         => ['type' => 'integer', 'nullable' => true],
                                        'width_mm'                          => ['type' => 'integer', 'nullable' => true],
                                        'width_with_mirrors_mm'             => ['type' => 'integer', 'nullable' => true],
                                        'height_mm'                         => ['type' => 'integer', 'nullable' => true],
                                        'wheelbase_mm'                      => ['type' => 'integer', 'nullable' => true],
                                        'front_track_mm'                    => ['type' => 'integer', 'nullable' => true],
                                        'rear_track_mm'                     => ['type' => 'integer', 'nullable' => true],
                                        'ground_clearance_mm'               => ['type' => 'integer', 'nullable' => true],
                                        'curb_weight_kg'                    => ['type' => 'number',  'nullable' => true],
                                        'dry_weight_kg'                     => ['type' => 'number',  'nullable' => true],
                                        'gross_weight_kg'                   => ['type' => 'number',  'nullable' => true],
                                        'trunk_capacity_l'                  => ['type' => 'number',  'nullable' => true],
                                        'trunk_capacity_max_l'              => ['type' => 'number',  'nullable' => true],
                                        'fuel_tank_l'                       => ['type' => 'number',  'nullable' => true],
                                        'adblue_tank_l'                     => ['type' => 'number',  'nullable' => true],
                                        'seats_front_rear_layout'           => ['type' => 'string',  'nullable' => true],
                                        'turning_circle_m'                  => ['type' => 'number',  'nullable' => true],
                                        'drag_coefficient'                  => ['type' => 'number',  'nullable' => true],
                                        'top_speed_kph'                     => ['type' => 'number',  'nullable' => true],
                                        'acceleration_0_100_s'              => ['type' => 'number',  'nullable' => true],
                                        'acceleration_0_60_mph_s'           => ['type' => 'number',  'nullable' => true],
                                        'acceleration_0_1000m_s'            => ['type' => 'number',  'nullable' => true],
                                        'city_consumption_l_100km'          => ['type' => 'number',  'nullable' => true],
                                        'highway_consumption_l_100km'       => ['type' => 'number',  'nullable' => true],
                                        'combined_consumption_l_100km'      => ['type' => 'number',  'nullable' => true],
                                        'combined_consumption_wltp_l_100km' => ['type' => 'number',  'nullable' => true],
                                        'co2_g_km'                          => ['type' => 'number',  'nullable' => true],
                                        'co2_wltp_g_km'                     => ['type' => 'number',  'nullable' => true],
                                        'battery_capacity_kwh'              => ['type' => 'number',  'nullable' => true],
                                        'electric_range_km'                 => ['type' => 'number',  'nullable' => true],
                                        'electric_range_wltp_km'            => ['type' => 'number',  'nullable' => true],
                                        'avg_energy_use_kwh_100km'          => ['type' => 'number',  'nullable' => true],
                                        'total_system_power_hp'             => ['type' => 'number',  'nullable' => true],
                                        'total_system_power_kw'             => ['type' => 'number',  'nullable' => true],
                                        'total_system_torque_nm'            => ['type' => 'number',  'nullable' => true],
                                        'total_electric_power_hp'           => ['type' => 'number',  'nullable' => true],
                                        'total_electric_torque_nm'          => ['type' => 'number',  'nullable' => true],
                                        'number_of_electric_motors'         => ['type' => 'integer', 'nullable' => true],
                                        'front_suspension'                  => ['type' => 'string',  'nullable' => true],
                                        'rear_suspension'                   => ['type' => 'string',  'nullable' => true],
                                        'front_brakes'                      => ['type' => 'string',  'nullable' => true],
                                        'rear_brakes'                       => ['type' => 'string',  'nullable' => true],
                                        'front_tyre'                        => ['type' => 'string',  'nullable' => true],
                                        'rear_tyre'                         => ['type' => 'string',  'nullable' => true],
                                        'steering_type'                     => ['type' => 'string',  'nullable' => true],
                                        'steering_turns_lock_to_lock'       => ['type' => 'number',  'nullable' => true],
                                        'approach_angle_deg'                => ['type' => 'number',  'nullable' => true],
                                        'departure_angle_deg'               => ['type' => 'number',  'nullable' => true],
                                        'breakover_angle_deg'               => ['type' => 'number',  'nullable' => true],
                                        'max_towing_kg'                     => ['type' => 'number',  'nullable' => true],
                                        'euro_ncap_rating'                  => ['type' => 'string',  'nullable' => true],
                                    ],
                                ],

                                // ── Text (catalog_text) ───────────────────────
                                'text'   => [
                                    'type'        => 'object',
                                    'nullable'    => true,
                                    'description' => 'LLM-generated display copy and editorial summaries from catalog_text.',
                                    'properties'  => [
                                        'display_title'      => ['type' => 'string', 'example' => '2017–2020 Alfa Romeo Stelvio Quadrifoglio'],
                                        'short_summary'      => ['type' => 'string'],
                                        'market_summary'     => ['type' => 'string', 'nullable' => true],
                                        'powertrain_summary' => ['type' => 'string', 'nullable' => true],
                                        'body_summary'       => ['type' => 'string', 'nullable' => true],
                                        'use_case_tags'      => ['type' => 'array',  'items' => ['type' => 'string'], 'example' => ['sport', 'suv']],
                                        'search_keywords'    => ['type' => 'string', 'nullable' => true],
                                    ],
                                ],

                                // ── Metadata ──────────────────────────────────
                                'completeness_score' => ['type' => 'number',  'nullable' => true, 'example' => 0.87],
                                'source_confidence'  => ['type' => 'number',  'nullable' => true, 'example' => null],
                                'status'             => ['type' => 'string',  'example' => 'ACTIVE'],
                                'created_at'         => ['type' => 'string',  'example' => '2026-03-19 12:25:21'],
                                'updated_at'         => ['type' => 'string',  'example' => '2026-03-19 12:25:21'],
                            ],
                        ],
                    ],
                ]),
            ),
        ]);

        $operation = new Operation(
            operationId:  'getVehicle',
            tags:         ['Vehicles'],
            parameters:   [$idParam],
            responses: [
                200 => new Response(description: 'Full vehicle detail.', content: $responseSchema),
                401 => new Response(description: 'Missing or invalid API key.'),
                404 => new Response(description: 'Vehicle not found.'),
                429 => new Response(description: 'Rate limit exceeded.'),
            ],
            summary:     'Get full vehicle detail',
            description: "Returns a single vehicle variant with complete spec data, performance figures, "
                       . "efficiency data, chassis details, and LLM-generated editorial summaries.\n\n"
                       . "- `specs` — from `catalog_specs` (dimensions, performance, efficiency, chassis)\n"
                       . "- `text`  — from `catalog_text` (display title, summaries, use-case tags)\n\n"
                       . "Use the **vehicle list** endpoint to discover IDs.",
            security: [['API Key (Bearer)' => []]],
        );

        $openApi->getPaths()->addPath('/api/v1/vehicles/{id}', new PathItem(get: $operation));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // GET /api/v1/brands
    // ─────────────────────────────────────────────────────────────────────────

    private function addBrandsPath(OpenApi $openApi): void
    {
        $responseSchema = new \ArrayObject([
            'application/json' => new MediaType(
                schema: new \ArrayObject([
                    'type'  => 'array',
                    'items' => [
                        'type'       => 'object',
                        'properties' => [
                            'slug'          => ['type' => 'string',  'example' => 'alfa-romeo'],
                            'name'          => ['type' => 'string',  'example' => 'Alfa Romeo'],
                            'vehicle_count' => ['type' => 'integer', 'example' => 312],
                        ],
                        'required' => ['slug', 'name', 'vehicle_count'],
                    ],
                    'example' => [
                        ['slug' => 'audi',        'name' => 'Audi',        'vehicle_count' => 2812],
                        ['slug' => 'bmw',         'name' => 'BMW',         'vehicle_count' => 2560],
                        ['slug' => 'alfa-romeo',  'name' => 'Alfa Romeo',  'vehicle_count' => 312],
                    ],
                ]),
            ),
        ]);

        $operation = new Operation(
            operationId:  'getBrands',
            tags:         ['Brands'],
            responses: [
                200 => new Response(
                    description: 'All brands ordered by vehicle count (descending).',
                    content:     $responseSchema,
                ),
            ],
            summary:     'List all vehicle brands',
            description: "Returns every distinct brand in the catalog together with its vehicle variant count.\n\n"
                       . "- `slug` — URL-safe identifier, hyphen-separated (e.g. `alfa-romeo`). "
                       . "Use this as the `?make=` filter value on the vehicle list endpoint.\n"
                       . "- `name` — Display name.\n"
                       . "- `vehicle_count` — Total engine/trim variants for this brand.\n\n"
                       . "**No authentication required.** Cached for 1 hour.",
        );

        // Register under /api/v1/brands (canonical) and /api/brands (legacy alias)
        $openApi->getPaths()->addPath('/api/v1/brands', new PathItem(get: $operation));
        $openApi->getPaths()->addPath('/api/brands',    new PathItem(get: $operation));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // POST /api/v1/vin/decode
    // ─────────────────────────────────────────────────────────────────────────

    private function addVinDecodePath(OpenApi $openApi): void
    {
        $requestBody = new RequestBody(
            description: 'VIN to decode',
            content: new \ArrayObject([
                'application/json' => new MediaType(
                    schema: new \ArrayObject([
                        'type'     => 'object',
                        'required' => ['vin'],
                        'properties' => [
                            'vin' => [
                                'type'        => 'string',
                                'pattern'     => '^[A-HJ-NPR-Z0-9]{17}$',
                                'example'     => 'WAUZZZ8K9DA123456',
                                'description' => '17-character VIN (ISO 3779). Letters I, O, Q are not allowed.',
                            ],
                            'model_year' => [
                                'type'        => 'integer',
                                'minimum'     => 1900,
                                'maximum'     => (int) date('Y') + 2,
                                'nullable'    => true,
                                'example'     => 2013,
                                'description' => 'Optional model-year hint. Overrides the year derived from VIN position 10.',
                            ],
                        ],
                    ]),
                ),
            ]),
            required: true,
        );

        $candidateShape = [
            'type'       => 'object',
            'properties' => [
                'vehicle_id'        => ['type' => 'integer',  'example' => 12345],
                'make'              => ['type' => 'string',   'example' => 'Audi'],
                'make_slug'         => ['type' => 'string',   'example' => 'audi'],
                'model'             => ['type' => 'string',   'example' => 'A4'],
                'model_slug'        => ['type' => 'string',   'example' => 'a4'],
                'generation'        => ['type' => 'string',   'nullable' => true, 'example' => 'B8'],
                'variant'           => ['type' => 'string',   'nullable' => true, 'example' => '2.0 TDI'],
                'year_from'         => ['type' => 'integer',  'example' => 2012],
                'year_to'           => ['type' => 'integer',  'nullable' => true, 'example' => 2015],
                'fuel_type'         => ['type' => 'string',   'nullable' => true, 'example' => 'DIESEL'],
                'body_type'         => ['type' => 'string',   'nullable' => true, 'example' => 'SEDAN'],
                'drivetrain'        => ['type' => 'string',   'nullable' => true, 'example' => 'FWD'],
                'transmission_type' => ['type' => 'string',   'nullable' => true, 'example' => 'AUTOMATIC'],
                'confidence'        => ['type' => 'number',   'format' => 'float', 'example' => 0.85],
            ],
        ];

        $successSchema = new \ArrayObject([
            'application/json' => new MediaType(
                schema: new \ArrayObject([
                    'type'       => 'object',
                    'properties' => [
                        'data' => [
                            'type'       => 'object',
                            'properties' => [
                                'input' => [
                                    'type'       => 'object',
                                    'properties' => [
                                        'vin'    => ['type' => 'string',  'example' => 'WAUZZZ8K9DA123456'],
                                        'region' => ['type' => 'string',  'example' => 'GLOBAL'],
                                    ],
                                ],
                                'decoded' => [
                                    'type'       => 'object',
                                    'properties' => [
                                        'wmi'             => ['type' => 'string',  'example' => 'WAU'],
                                        'make'            => ['type' => 'string',  'nullable' => true, 'example' => 'Audi'],
                                        'region_guess'    => ['type' => 'string',  'nullable' => true, 'example' => 'EU'],
                                        'year_code'       => ['type' => 'string',  'example' => 'D'],
                                        'year_candidates' => ['type' => 'array',   'items' => ['type' => 'integer'], 'example' => [1983, 2013]],
                                        'year'            => ['type' => 'integer', 'nullable' => true, 'example' => 2013],
                                        'plant_code'      => ['type' => 'string',  'example' => 'Z'],
                                        'serial'          => ['type' => 'string',  'example' => '456'],
                                    ],
                                ],
                                'best_match' => array_merge($candidateShape, ['nullable' => true]),
                                'candidates' => [
                                    'type'  => 'array',
                                    'items' => $candidateShape,
                                ],
                                'meta' => [
                                    'type'       => 'object',
                                    'properties' => [
                                        'status'           => ['type' => 'string', 'enum' => ['exact', 'high_confidence', 'candidates', 'unresolved'], 'example' => 'high_confidence'],
                                        'cached'           => ['type' => 'boolean', 'example' => false],
                                        'decode_region'    => ['type' => 'string',  'example' => 'GLOBAL'],
                                        'wmi_rule_matched' => ['type' => 'boolean', 'example' => true],
                                        'rule_source'      => ['type' => 'string',  'nullable' => true, 'example' => 'MANUAL'],
                                        'checksum_valid'   => ['type' => 'boolean', 'example' => true],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ]),
            ),
        ]);

        $operation = new Operation(
            operationId:  'decodeVin',
            tags:         ['VIN Decode'],
            summary:      'Decode a single VIN',
            description:  "Decodes a 17-character VIN against the offline vehicle catalog.\n\n"
                        . "**Decode pipeline:**\n"
                        . "1. Check `vin_decode_cache` (30-day TTL) — cached hits return instantly.\n"
                        . "2. Parse VIN: WMI, year code, plant code, check digit.\n"
                        . "3. Match `vin_pattern_rule` by WMI (3-char + 6-char ISO 3780) filtered by `X-Region`.\n"
                        . "4. Score `catalog_vehicle` candidates; rank by confidence.\n"
                        . "5. Return status: `exact` (≥ 0.85 + direct rule match), `high_confidence` (≥ 0.65), `candidates`, or `unresolved`.\n\n"
                        . "**Headers:** `X-Region: GLOBAL | EU | NA | APAC | LATAM | MEA` (default: GLOBAL)\n\n"
                        . "**Plan limits**\n"
                        . $this->buildPlanLimitsTable('vin'),
            requestBody:  $requestBody,
            responses: [
                200 => new Response(description: 'VIN decoded successfully.', content: $successSchema),
                402 => new Response(description: 'No active subscription.'),
                422 => new Response(description: 'Validation error — invalid VIN format.'),
                429 => new Response(description: 'Rate limit exceeded.'),
            ],
            security: [['API Key (Bearer)' => []]],
        );

        $openApi->getPaths()->addPath('/api/v1/vin/decode', new PathItem(post: $operation));
    }

    // ─────────────────────────────────────────────────────────────────────────
    // POST /api/v1/vin/decode/batch
    // ─────────────────────────────────────────────────────────────────────────

    private function addVinDecodeBatchPath(OpenApi $openApi): void
    {
        $requestBody = new RequestBody(
            description: 'Batch of VINs to decode (max 50)',
            content: new \ArrayObject([
                'application/json' => new MediaType(
                    schema: new \ArrayObject([
                        'type'     => 'object',
                        'required' => ['items'],
                        'properties' => [
                            'items' => [
                                'type'     => 'array',
                                'minItems' => 1,
                                'maxItems' => 50,
                                'items'    => [
                                    'type'       => 'object',
                                    'required'   => ['vin'],
                                    'properties' => [
                                        'vin'        => ['type' => 'string', 'pattern' => '^[A-HJ-NPR-Z0-9]{17}$', 'example' => 'WAUZZZ8K9DA123456'],
                                        'model_year' => ['type' => 'integer', 'minimum' => 1900, 'maximum' => (int) date('Y') + 2, 'nullable' => true, 'example' => 2013],
                                    ],
                                ],
                                'example' => [
                                    ['vin' => 'WAUZZZ8K9DA123456', 'model_year' => 2013],
                                    ['vin' => '1HGBH41JXMN109186'],
                                ],
                            ],
                        ],
                    ]),
                ),
            ]),
            required: true,
        );

        $successSchema = new \ArrayObject([
            'application/json' => new MediaType(
                schema: new \ArrayObject([
                    'type'       => 'object',
                    'properties' => [
                        'count'   => ['type' => 'integer', 'example' => 2],
                        'region'  => ['type' => 'string',  'example' => 'GLOBAL'],
                        'results' => [
                            'type'  => 'array',
                            'items' => [
                                'type'        => 'object',
                                'description' => 'Per-VIN result. Same shape as POST /api/v1/vin/decode. Invalid VINs carry status=invalid with null best_match and empty candidates.',
                                'properties'  => [
                                    'data' => [
                                        'type'       => 'object',
                                        'properties' => [
                                            'input'      => ['type' => 'object', 'properties' => ['vin' => ['type' => 'string', 'example' => 'WAUZZZ8K9DA123456'], 'region' => ['type' => 'string', 'example' => 'GLOBAL']]],
                                            'decoded'    => ['type' => 'object', 'nullable' => true, 'description' => 'Parsed VIN fields: wmi, make, year_code, year_candidates, year, plant_code, serial, region_guess.'],
                                            'best_match' => ['type' => 'object', 'nullable' => true, 'description' => 'Highest-scored catalog candidate with confidence score.'],
                                            'candidates' => ['type' => 'array',  'items' => ['type' => 'object'], 'description' => 'Top 5 candidates sorted by confidence descending.'],
                                            'meta'       => [
                                                'type'       => 'object',
                                                'properties' => [
                                                    'status'           => ['type' => 'string', 'enum' => ['exact', 'high_confidence', 'candidates', 'unresolved', 'invalid'], 'example' => 'unresolved'],
                                                    'cached'           => ['type' => 'boolean', 'example' => false],
                                                    'decode_region'    => ['type' => 'string', 'example' => 'GLOBAL'],
                                                    'wmi_rule_matched' => ['type' => 'boolean', 'example' => false],
                                                    'rule_source'      => ['type' => 'string', 'nullable' => true],
                                                    'checksum_valid'   => ['type' => 'boolean', 'example' => true],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ]),
            ),
        ]);

        $operation = new Operation(
            operationId:  'decodeVinBatch',
            tags:         ['VIN Decode'],
            summary:      'Batch decode up to 50 VINs',
            description:  "Decodes up to **50 VINs in a single request** using the offline vehicle catalog.\n\n"
                        . "- **Pro / Premium plan only.** Free/Basic plans receive HTTP 403.\n"
                        . "- Each result has the same shape as `POST /api/v1/vin/decode`.\n"
                        . "- Malformed VINs return `data.meta.status = \"invalid\"` inline — one bad VIN does not fail the whole batch.\n"
                        . "- Cached VINs (30-day TTL) are served instantly.\n"
                        . "- Each item consumes **1 VIN quota unit**.\n\n"
                        . "**Headers:** `X-Region: GLOBAL | EU | NA | APAC | LATAM | MEA` (default: GLOBAL)\n\n"
                        . "**Plan limits**\n"
                        . $this->buildPlanLimitsTable('vin'),
            requestBody:  $requestBody,
            responses: [
                200 => new Response(description: 'Batch decoded. HTTP 200 even when individual items are invalid.', content: $successSchema),
                402 => new Response(description: 'No active subscription.'),
                403 => new Response(description: 'Batch VIN decoding not available on your plan.'),
                422 => new Response(description: 'Validation error — exceeded 50-item limit or missing items array.'),
                429 => new Response(description: 'Rate limit exceeded.'),
            ],
            security: [['API Key (Bearer)' => []]],
        );

        $openApi->getPaths()->addPath('/api/v1/vin/decode/batch', new PathItem(post: $operation));
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Build a Markdown plan-limits table dynamically from the Plans table so
     * the documentation never drifts out of sync with actual configuration.
     *
     * @param  'vin'|'vehicle'  $metric
     */
    private function buildPlanLimitsTable(string $metric = 'vehicle'): string
    {
        try {
            $plans = Plan::where('is_active', true)->orderBy('id')->get();

            if ($plans->isEmpty()) {
                return '';
            }

            if ($metric === 'vin') {
                $header = "| Plan | VINs / period | VINs / min | Batch | Extended fields |\n"
                        . "|------|:---:|:---:|:---:|:---:|\n";

                $rows = $plans->map(function ($p) {
                    $perPeriod = $p->vin_per_period > 0 ? number_format((int) $p->vin_per_period) : '∞';
                    $perMin    = $p->vin_req_per_min > 0 ? (int) $p->vin_req_per_min : ($p->req_per_min > 0 ? (int) $p->req_per_min : '∞');
                    $batch     = $p->vin_batch_enabled ? '✓' : '✗';
                    $extended  = $p->vin_extended_enabled ? '✓' : '✗';

                    return "| {$p->name} | {$perPeriod} | {$perMin} | {$batch} | {$extended} |";
                })->implode("\n");

                return $header . $rows;
            }

            $header = "| Plan | Requests / period | Req / min |\n"
                    . "|------|:---:|:---:|\n";

            $rows = $plans->map(function ($p) {
                $perPeriod = $p->req_per_period > 0 ? number_format((int) $p->req_per_period) : '∞';
                $perMin    = $p->req_per_min > 0 ? (int) $p->req_per_min : '∞';

                return "| {$p->name} | {$perPeriod} | {$perMin} |";
            })->implode("\n");

            return $header . $rows;

        } catch (\Throwable) {
            return '';
        }
    }

    // ─────────────────────────────────────────────────────────────────────────

    /** Build a query parameter object for a GET operation. */
    private function qp(string $name, string $type, string $description): Parameter
    {
        return new Parameter(
            name:        $name,
            in:          'query',
            description: $description,
            required:    false,
            schema:      ['type' => $type],
        );
    }
}
