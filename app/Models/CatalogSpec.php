<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Eloquent model for catalog_specs in main_new_v2.sqlite.
 *
 * Exactly one row per catalog_vehicle. Contains structured physical specs,
 * performance figures, efficiency data, and chassis details derived from
 * the raw source. All measurements use SI units unless noted otherwise.
 *
 * @property int         $vehicle_id              FK → catalog_vehicle.id
 * @property int|null    $length_mm
 * @property int|null    $width_mm
 * @property int|null    $width_with_mirrors_mm
 * @property int|null    $height_mm
 * @property int|null    $wheelbase_mm
 * @property int|null    $front_track_mm
 * @property int|null    $rear_track_mm
 * @property int|null    $ground_clearance_mm
 * @property float|null  $curb_weight_kg
 * @property float|null  $dry_weight_kg
 * @property float|null  $gross_weight_kg
 * @property float|null  $trunk_capacity_l
 * @property float|null  $trunk_capacity_max_l
 * @property float|null  $fuel_tank_l
 * @property float|null  $adblue_tank_l
 * @property string|null $seats_front_rear_layout  e.g. "2+3"
 * @property float|null  $turning_circle_m
 * @property float|null  $drag_coefficient
 * @property float|null  $top_speed_kph
 * @property float|null  $acceleration_0_100_s
 * @property float|null  $acceleration_0_60_mph_s
 * @property float|null  $acceleration_0_1000m_s
 * @property float|null  $city_consumption_l_100km
 * @property float|null  $highway_consumption_l_100km
 * @property float|null  $combined_consumption_l_100km
 * @property float|null  $city_consumption_nedc_l_100km
 * @property float|null  $highway_consumption_nedc_l_100km
 * @property float|null  $combined_consumption_nedc_l_100km
 * @property float|null  $combined_consumption_wltp_l_100km
 * @property float|null  $co2_g_km
 * @property float|null  $co2_wltp_g_km
 * @property float|null  $battery_capacity_kwh
 * @property float|null  $electric_range_km
 * @property float|null  $electric_range_wltp_km
 * @property float|null  $avg_energy_use_kwh_100km
 * @property float|null  $total_system_power_hp
 * @property float|null  $total_system_power_kw
 * @property float|null  $total_system_torque_nm
 * @property float|null  $total_electric_power_hp
 * @property float|null  $total_electric_torque_nm
 * @property int|null    $number_of_electric_motors
 * @property string|null $front_suspension
 * @property string|null $rear_suspension
 * @property string|null $front_brakes
 * @property string|null $rear_brakes
 * @property string|null $front_tyre
 * @property string|null $rear_tyre
 * @property float|null  $front_wheel_width_in
 * @property float|null  $rear_wheel_width_in
 * @property string|null $steering_type
 * @property float|null  $steering_turns_lock_to_lock
 * @property float|null  $approach_angle_deg
 * @property float|null  $departure_angle_deg
 * @property float|null  $breakover_angle_deg
 * @property float|null  $max_towing_kg
 * @property string|null $euro_ncap_rating
 */
class CatalogSpec extends Model
{
    protected $connection = 'vehicles_sqlite';

    protected $table = 'catalog_specs';

    public $timestamps = false;

    protected $primaryKey = 'vehicle_id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $casts = [
        'vehicle_id'                        => 'integer',
        'length_mm'                         => 'integer',
        'width_mm'                          => 'integer',
        'width_with_mirrors_mm'             => 'integer',
        'height_mm'                         => 'integer',
        'wheelbase_mm'                       => 'integer',
        'front_track_mm'                    => 'integer',
        'rear_track_mm'                     => 'integer',
        'ground_clearance_mm'               => 'integer',
        'curb_weight_kg'                    => 'float',
        'dry_weight_kg'                     => 'float',
        'gross_weight_kg'                   => 'float',
        'trunk_capacity_l'                  => 'float',
        'trunk_capacity_max_l'              => 'float',
        'fuel_tank_l'                       => 'float',
        'adblue_tank_l'                     => 'float',
        'turning_circle_m'                  => 'float',
        'drag_coefficient'                  => 'float',
        'top_speed_kph'                     => 'float',
        'acceleration_0_100_s'              => 'float',
        'acceleration_0_60_mph_s'           => 'float',
        'acceleration_0_1000m_s'            => 'float',
        'city_consumption_l_100km'          => 'float',
        'highway_consumption_l_100km'       => 'float',
        'combined_consumption_l_100km'      => 'float',
        'city_consumption_nedc_l_100km'     => 'float',
        'highway_consumption_nedc_l_100km'  => 'float',
        'combined_consumption_nedc_l_100km' => 'float',
        'combined_consumption_wltp_l_100km' => 'float',
        'co2_g_km'                          => 'float',
        'co2_wltp_g_km'                     => 'float',
        'battery_capacity_kwh'              => 'float',
        'electric_range_km'                 => 'float',
        'electric_range_wltp_km'            => 'float',
        'avg_energy_use_kwh_100km'          => 'float',
        'total_system_power_hp'             => 'float',
        'total_system_power_kw'             => 'float',
        'total_system_torque_nm'            => 'float',
        'total_electric_power_hp'           => 'float',
        'total_electric_torque_nm'          => 'float',
        'number_of_electric_motors'         => 'integer',
        'front_wheel_width_in'              => 'float',
        'rear_wheel_width_in'               => 'float',
        'steering_turns_lock_to_lock'       => 'float',
        'approach_angle_deg'                => 'float',
        'departure_angle_deg'               => 'float',
        'breakover_angle_deg'               => 'float',
        'max_towing_kg'                     => 'float',
    ];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id', 'id');
    }
}
