<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Eloquent model for catalog_vehicle in main_new_v2.sqlite.
 *
 * One row per engine/trim variant (make × model × generation × variant × period × region).
 * All filterable fields are inline on this table — no JOINs needed for basic queries.
 * Extended spec data lives in CatalogSpec (1:1) and CatalogText (1:1).
 *
 * @property int         $id
 * @property int         $source_row_id
 * @property string      $make_name          e.g. "Alfa Romeo"
 * @property string      $make_slug          e.g. "alfa-romeo"
 * @property string      $model_name         e.g. "Stelvio"
 * @property string      $model_slug         e.g. "stelvio"
 * @property string      $generation_name    e.g. "Stelvio 2017"
 * @property string      $generation_slug    e.g. "stelvio-2017"
 * @property string|null $generation_detail
 * @property string|null $platform_code
 * @property string      $variant_name       e.g. "2.9 V6 AWD Quadrifoglio"
 * @property string      $variant_slug       e.g. "2-9-v6-awd-quadrifoglio"
 * @property string      $body_type          UPPERCASE: SUV, SEDAN, HATCHBACK, …
 * @property int|null    $body_doors
 * @property int|null    $seats
 * @property int         $year_from
 * @property int|null    $year_to            null = still in production
 * @property string      $market_region      e.g. "GLOBAL", "EU", "NA"
 * @property string      $fuel_type          UPPERCASE: PETROL, DIESEL, FULL_HYBRID, …
 * @property string|null $engine_layout      e.g. "V6"
 * @property string|null $engine_position    e.g. "FRONT"
 * @property string|null $engine_family
 * @property string|null $engine_code
 * @property int|null    $displacement_cc
 * @property string|null $aspiration         e.g. "TWIN_TURBO"
 * @property int|null    $cylinders
 * @property int|null    $valves_total
 * @property string|null $drivetrain         UPPERCASE: AWD, FWD, RWD, 4X4
 * @property string|null $transmission_type  UPPERCASE: AUTOMATIC, MANUAL, CVT, DCT
 * @property int|null    $transmission_gears
 * @property float|null  $power_hp
 * @property float|null  $power_kw
 * @property float|null  $torque_nm
 * @property string|null $emission_standard  e.g. "EURO 6"
 * @property bool        $is_electrified
 * @property string|null $vehicle_class
 * @property float       $source_confidence
 * @property float       $completeness_score
 * @property string      $canonical_key
 * @property string      $status             Always "ACTIVE"
 */
class Vehicle extends Model
{
    protected $connection = 'vehicles_sqlite';

    protected $table = 'catalog_vehicle';

    public $timestamps = false;

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $casts = [
        'body_doors'         => 'integer',
        'seats'              => 'integer',
        'year_from'          => 'integer',
        'year_to'            => 'integer',
        'displacement_cc'    => 'integer',
        'cylinders'          => 'integer',
        'valves_total'       => 'integer',
        'transmission_gears' => 'integer',
        'power_hp'           => 'float',
        'power_kw'           => 'float',
        'torque_nm'          => 'float',
        'is_electrified'     => 'boolean',
        'source_confidence'  => 'float',
        'completeness_score' => 'float',
    ];

    // ─────────────────────────────────────────────────────────────────────────

    public function spec(): HasOne
    {
        return $this->hasOne(CatalogSpec::class, 'vehicle_id', 'id');
    }

    public function text(): HasOne
    {
        return $this->hasOne(CatalogText::class, 'vehicle_id', 'id');
    }

    public function searchIndex(): HasOne
    {
        return $this->hasOne(VehicleIndex::class, 'vehicle_id', 'id');
    }
}
