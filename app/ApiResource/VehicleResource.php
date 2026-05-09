<?php

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use App\State\VehicleProvider;

// All query parameters are scoped directly to each operation so that
// the Get (single-item) endpoint only shows its own params and does not
// inherit the collection filters.
#[ApiResource(
    shortName: 'Vehicle',
    formats: ['jsonld' => ['application/ld+json'], 'json' => ['application/json']],
    description: 'Vehicle data with engine specifications. Requires a valid API key (Bearer token or X-API-Key header), obtained after subscribing to a plan.',
    operations: [
        new GetCollection(
            uriTemplate: '/v1/vehicles',
            provider: VehicleProvider::class,
            middleware: ['apikey', 'plan.limits'],
            description: 'List vehicles. Filter by `brand`, `model`, `fuel_type`, `body_type`, `year`, `engine_cc`, `power_hp`, `doors`, `drivetrain`, `gearbox_type`, or full-text `q`. Pass `vin` to run an offline VIN decode instead. Sort with `sort=brand|model|id` and `dir=asc|desc`. Paginate with `per_page` (max 100). Use `/api/brands` to discover available brand names.',
            paginationEnabled: true,
            parameters: [
                'vin' => new QueryParameter(
                    key: 'vin',
                    schema: ['type' => 'string', 'example' => 'WAUZZZ8K9DA123456'],
                    description: 'If provided, returns an offline VIN-decode result instead of the normal vehicle list. All other filters are ignored.',
                ),
                'brand' => new QueryParameter(
                    key: 'brand',
                    schema: ['type' => 'string', 'example' => 'Audi'],
                    description: 'Filter by brand name (case-insensitive). Use GET /api/brands for the full list.',
                ),
                'make' => new QueryParameter(
                    key: 'make',
                    schema: ['type' => 'string', 'example' => 'Audi'],
                    description: 'Alias for `brand`.',
                ),
                'model' => new QueryParameter(
                    key: 'model',
                    schema: ['type' => 'string', 'example' => '100'],
                    description: 'Filter by exact model name (case-insensitive).',
                ),
                'fuel_type' => new QueryParameter(
                    key: 'fuel_type',
                    schema: ['type' => 'string', 'enum' => ['petrol', 'diesel', 'hybrid', 'electric']],
                    description: 'Filter by normalised fuel type (from vehicle_index).',
                ),
                'body_type' => new QueryParameter(
                    key: 'body_type',
                    schema: ['type' => 'string', 'enum' => ['Sedan', 'Estate', 'Hatchback', 'Coupé', 'Cabrio', 'SUV', 'MPV', 'Van', 'Pickup']],
                    description: 'Filter by body style (searched in specs JSON).',
                ),
                'year' => new QueryParameter(
                    key: 'year',
                    schema: ['type' => 'integer', 'example' => 2017, 'minimum' => 1900, 'maximum' => 2030],
                    description: 'Filter for engine variants whose production period includes this year.',
                ),
                'engine_cc' => new QueryParameter(
                    key: 'engine_cc',
                    schema: ['type' => 'integer', 'example' => 1984],
                    description: 'Filter by engine displacement in cubic centimetres (exact match, from vehicle_index).',
                ),
                'power_hp' => new QueryParameter(
                    key: 'power_hp',
                    schema: ['type' => 'integer', 'example' => 150],
                    description: 'Filter by maximum power in HP (exact match, from vehicle_index).',
                ),
                'doors' => new QueryParameter(
                    key: 'doors',
                    schema: ['type' => 'integer', 'example' => 4, 'enum' => [2, 3, 4, 5]],
                    description: 'Filter by number of doors (exact match, from vehicle_index).',
                ),
                'drivetrain' => new QueryParameter(
                    key: 'drivetrain',
                    schema: ['type' => 'string', 'enum' => ['fwd', 'rwd', 'awd', '4wd']],
                    description: 'Filter by drivetrain layout (case-insensitive, from vehicle_index).',
                ),
                'gearbox_type' => new QueryParameter(
                    key: 'gearbox_type',
                    schema: ['type' => 'string', 'enum' => ['auto', 'manual', 'cvt', 'dct']],
                    description: 'Filter by gearbox type (case-insensitive, from vehicle_index).',
                ),
                'q' => new QueryParameter(
                    key: 'q',
                    schema: ['type' => 'string', 'example' => 'V8 Turbo'],
                    description: 'Full-text search across brand, model, generation, engine and engine period.',
                ),
                'sort' => new QueryParameter(
                    key: 'sort',
                    schema: ['type' => 'string', 'enum' => ['id', 'brand', 'model'], 'default' => 'id'],
                    description: 'Sort results by field.',
                ),
                'dir' => new QueryParameter(
                    key: 'dir',
                    schema: ['type' => 'string', 'enum' => ['asc', 'desc'], 'default' => 'asc'],
                    description: 'Sort direction.',
                ),
                'per_page' => new QueryParameter(
                    key: 'per_page',
                    schema: ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 30, 'example' => 30],
                    description: 'Number of items per page (max 100).',
                ),
            ],
        ),
        new Get(
            uriTemplate: '/v1/vehicles/{id}',
            provider: VehicleProvider::class,
            middleware: ['apikey', 'plan.limits'],
            description: 'Get a single vehicle by ID. Pass `include_specs=false` to skip the full specs object.',
            parameters: [
                'include_specs' => new QueryParameter(
                    key: 'include_specs',
                    schema: [
                        'type'    => 'string',
                        'enum'    => ['true', 'false'],
                        'default' => 'true',
                    ],
                    description: 'Whether to include the full specs object. Pass `false` to return only summary fields.',
                ),
            ],
        ),
    ],
)]
class VehicleResource
{
    public function __construct(
        #[ApiProperty(identifier: true, description: 'Unique vehicle ID')]
        public readonly int $id = 0,

        #[ApiProperty(description: 'Vehicle brand / manufacturer')]
        public readonly ?string $brand = null,

        #[ApiProperty(description: 'Vehicle model name')]
        public readonly ?string $model = null,

        #[ApiProperty(description: 'Generation / body series')]
        public readonly ?string $generation = null,

        #[ApiProperty(description: 'Engine code or displacement')]
        public readonly ?string $engine = null,

        #[ApiProperty(description: 'Engine production period, e.g. "(2017 - 2020)"')]
        public readonly ?string $engine_period = null,

        #[ApiProperty(description: 'Normalised fuel type: petrol | diesel | hybrid | electric')]
        public readonly ?string $fuel_type = null,

        #[ApiProperty(description: 'Body style, e.g. Sedan, SUV, Hatchback, Estate')]
        public readonly ?string $body_type = null,

        #[ApiProperty(description: 'Maximum power in HP (integer). Extracted from specs.')]
        public readonly ?int $horsepower = null,

        #[ApiProperty(description: 'Year the engine variant was introduced')]
        public readonly ?int $year_from = null,

        #[ApiProperty(description: 'Year the engine variant was discontinued, null if still in production')]
        public readonly ?int $year_to = null,

        #[ApiProperty(description: 'When the data was scraped')]
        public readonly ?string $scraped_at = null,

        #[ApiProperty(description: 'Full specs (title, meta & specs sections). Included on single-item GET; omit with include_specs=false.')]
        public readonly mixed $details = null,

        // ── Normalised index fields (from vehicle_index) ──────────────────────

        #[ApiProperty(description: 'Lowercase normalised brand name from vehicle_index')]
        public readonly ?string $make_norm = null,

        #[ApiProperty(description: 'Lowercase normalised model name from vehicle_index')]
        public readonly ?string $model_norm = null,

        #[ApiProperty(description: 'Platform / chassis code, e.g. "type c3"')]
        public readonly ?string $platform_code = null,

        #[ApiProperty(description: 'Engine displacement in cc')]
        public readonly ?int $engine_cc = null,

        #[ApiProperty(description: 'Maximum power in HP (from vehicle_index; more reliable than horsepower)')]
        public readonly ?int $power_hp = null,

        #[ApiProperty(description: 'Maximum power in kW')]
        public readonly ?int $power_kw = null,

        #[ApiProperty(description: 'Number of doors')]
        public readonly ?int $doors = null,

        #[ApiProperty(description: 'Drivetrain layout: fwd | rwd | awd | 4wd')]
        public readonly ?string $drivetrain = null,

        #[ApiProperty(description: 'Gearbox type: auto | manual | cvt | dct')]
        public readonly ?string $gearbox_type = null,

        #[ApiProperty(description: 'Number of gearbox speeds')]
        public readonly ?int $gearbox_speeds = null,
    ) {}
}
