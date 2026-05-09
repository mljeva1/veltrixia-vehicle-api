<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Eloquent model for vehicle_search_index in main_new_v2.sqlite.
 *
 * 1:1 with catalog_vehicle. Contains normalised/lowercased slug columns
 * for indexed filtering and a pre-built full-text search_blob for LIKE
 * queries. Used only when the ?q= parameter is present; all other filters
 * run directly against catalog_vehicle.
 *
 * @property int         $vehicle_id
 * @property string      $q_make             Lowercased slug, e.g. "alfa-romeo"
 * @property string      $q_model            Lowercased slug, e.g. "stelvio"
 * @property string      $q_generation       Generation slug
 * @property string      $q_variant          Variant slug
 * @property string|null $q_engine           e.g. "V6_PETROL 2891 503"
 * @property string      $q_fuel             e.g. "PETROL"
 * @property string      $q_body             e.g. "SUV"
 * @property int         $q_year_from
 * @property int|null    $q_year_to
 * @property string      $q_region           e.g. "GLOBAL"
 * @property float|null  $q_power_hp
 * @property int|null    $q_displacement_cc
 * @property string      $search_blob        Space-joined searchable tokens
 */
class VehicleIndex extends Model
{
    protected $connection = 'vehicles_sqlite';

    protected $table = 'vehicle_search_index';

    public $timestamps = false;

    protected $primaryKey = 'vehicle_id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $casts = [
        'vehicle_id'        => 'integer',
        'q_year_from'       => 'integer',
        'q_year_to'         => 'integer',
        'q_power_hp'        => 'float',
        'q_displacement_cc' => 'integer',
    ];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id', 'id');
    }
}
