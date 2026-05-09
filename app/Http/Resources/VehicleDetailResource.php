<?php

namespace App\Http\Resources;

/**
 * Transforms the joined catalog_vehicle + catalog_specs + catalog_text result
 * (single stdClass from a raw DB query) into the vehicle detail response.
 *
 * The query aliases cs.vehicle_id → spec_vehicle_id and
 * ct.vehicle_id → text_vehicle_id as sentinel values: if null, that table's
 * LEFT JOIN matched nothing and the corresponding section is null.
 *
 * In practice all 55 k rows have both spec and text records (100% coverage),
 * but we stay defensive with LEFT JOINs to handle future partial imports.
 */
class VehicleDetailResource
{
    public static function fromRow(object $row): array
    {
        return [
            // ── Identity ─────────────────────────────────────────────────────
            'id'               => (int) $row->id,
            'make'             => $row->make_name,
            'make_slug'        => $row->make_slug,
            'model'            => $row->model_name,
            'model_slug'       => $row->model_slug,
            'generation'       => $row->generation_name,
            'generation_slug'  => $row->generation_slug,
            'generation_detail'=> $row->generation_detail ?? null,
            'variant'          => $row->variant_name,
            'variant_slug'     => $row->variant_slug,
            'platform_code'    => $row->platform_code ?? null,
            'vehicle_class'    => $row->vehicle_class ?? null,
            'canonical_key'    => $row->canonical_key,

            // ── Body / production ─────────────────────────────────────────────
            'body_type'        => $row->body_type,
            'body_doors'       => $row->body_doors !== null ? (int) $row->body_doors : null,
            'seats'            => $row->seats !== null ? (int) $row->seats : null,
            'year_from'        => (int) $row->year_from,
            'year_to'          => $row->year_to !== null ? (int) $row->year_to : null,
            'market_region'    => $row->market_region,

            // ── Engine / powertrain ───────────────────────────────────────────
            'fuel_type'          => $row->fuel_type,
            'displacement_cc'    => $row->displacement_cc !== null ? (int) $row->displacement_cc : null,
            'cylinders'          => $row->cylinders !== null ? (int) $row->cylinders : null,
            'valves_total'       => $row->valves_total !== null ? (int) $row->valves_total : null,
            'aspiration'         => $row->aspiration ?? null,
            'engine_layout'      => $row->engine_layout ?? null,
            'engine_position'    => $row->engine_position ?? null,
            'engine_family'      => $row->engine_family ?? null,
            'engine_code'        => $row->engine_code ?? null,
            'power_hp'           => $row->power_hp !== null ? (float) $row->power_hp : null,
            'power_kw'           => $row->power_kw !== null ? (float) $row->power_kw : null,
            'torque_nm'          => $row->torque_nm !== null ? (float) $row->torque_nm : null,
            'is_electrified'     => (bool) $row->is_electrified,
            'emission_standard'  => $row->emission_standard ?? null,
            'drivetrain'         => $row->drivetrain ?? null,
            'transmission_type'  => $row->transmission_type ?? null,
            'transmission_gears' => $row->transmission_gears !== null ? (int) $row->transmission_gears : null,

            // ── Dimensions, performance, efficiency, chassis (catalog_specs) ──
            'specs' => $row->spec_vehicle_id !== null ? self::buildSpecs($row) : null,

            // ── Generated summaries (catalog_text) ────────────────────────────
            'text' => $row->text_vehicle_id !== null ? self::buildText($row) : null,

            // ── Metadata ─────────────────────────────────────────────────────
            'completeness_score' => $row->completeness_score !== null ? (float) $row->completeness_score : null,
            'source_confidence'  => $row->source_confidence !== null ? (float) $row->source_confidence : null,
            'status'             => $row->status,
            'created_at'         => $row->created_at,
            'updated_at'         => $row->updated_at,
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────

    private static function buildSpecs(object $row): array
    {
        return [
            // Dimensions
            'length_mm'                         => self::int($row->length_mm),
            'width_mm'                          => self::int($row->width_mm),
            'width_with_mirrors_mm'             => self::int($row->width_with_mirrors_mm),
            'height_mm'                         => self::int($row->height_mm),
            'wheelbase_mm'                      => self::int($row->wheelbase_mm),
            'front_track_mm'                    => self::int($row->front_track_mm),
            'rear_track_mm'                     => self::int($row->rear_track_mm),
            'ground_clearance_mm'               => self::int($row->ground_clearance_mm),

            // Weight / capacity
            'curb_weight_kg'                    => self::float($row->curb_weight_kg),
            'dry_weight_kg'                     => self::float($row->dry_weight_kg),
            'gross_weight_kg'                   => self::float($row->gross_weight_kg),
            'trunk_capacity_l'                  => self::float($row->trunk_capacity_l),
            'trunk_capacity_max_l'              => self::float($row->trunk_capacity_max_l),
            'fuel_tank_l'                       => self::float($row->fuel_tank_l),
            'adblue_tank_l'                     => self::float($row->adblue_tank_l),
            'seats_front_rear_layout'           => $row->seats_front_rear_layout ?? null,
            'turning_circle_m'                  => self::float($row->turning_circle_m),
            'drag_coefficient'                  => self::float($row->drag_coefficient),

            // Performance
            'top_speed_kph'                     => self::float($row->top_speed_kph),
            'acceleration_0_100_s'              => self::float($row->acceleration_0_100_s),
            'acceleration_0_60_mph_s'           => self::float($row->acceleration_0_60_mph_s),
            'acceleration_0_1000m_s'            => self::float($row->acceleration_0_1000m_s),

            // Efficiency (combustion)
            'city_consumption_l_100km'          => self::float($row->city_consumption_l_100km),
            'highway_consumption_l_100km'       => self::float($row->highway_consumption_l_100km),
            'combined_consumption_l_100km'      => self::float($row->combined_consumption_l_100km),
            'combined_consumption_wltp_l_100km' => self::float($row->combined_consumption_wltp_l_100km),
            'co2_g_km'                          => self::float($row->co2_g_km),
            'co2_wltp_g_km'                     => self::float($row->co2_wltp_g_km),

            // Efficiency (electric / hybrid)
            'battery_capacity_kwh'              => self::float($row->battery_capacity_kwh),
            'electric_range_km'                 => self::float($row->electric_range_km),
            'electric_range_wltp_km'            => self::float($row->electric_range_wltp_km),
            'avg_energy_use_kwh_100km'          => self::float($row->avg_energy_use_kwh_100km),
            'total_system_power_hp'             => self::float($row->total_system_power_hp),
            'total_system_power_kw'             => self::float($row->total_system_power_kw),
            'total_system_torque_nm'            => self::float($row->total_system_torque_nm),
            'total_electric_power_hp'           => self::float($row->total_electric_power_hp),
            'total_electric_torque_nm'          => self::float($row->total_electric_torque_nm),
            'number_of_electric_motors'         => self::int($row->number_of_electric_motors),

            // Chassis
            'front_suspension'                  => $row->front_suspension ?? null,
            'rear_suspension'                   => $row->rear_suspension ?? null,
            'front_brakes'                      => $row->front_brakes ?? null,
            'rear_brakes'                       => $row->rear_brakes ?? null,
            'front_tyre'                        => $row->front_tyre ?? null,
            'rear_tyre'                         => $row->rear_tyre ?? null,
            'steering_type'                     => $row->steering_type ?? null,
            'steering_turns_lock_to_lock'       => self::float($row->steering_turns_lock_to_lock),
            'approach_angle_deg'                => self::float($row->approach_angle_deg),
            'departure_angle_deg'               => self::float($row->departure_angle_deg),
            'breakover_angle_deg'               => self::float($row->breakover_angle_deg),
            'max_towing_kg'                     => self::float($row->max_towing_kg),
            'euro_ncap_rating'                  => $row->euro_ncap_rating ?? null,
        ];
    }

    private static function buildText(object $row): array
    {
        return [
            'display_title'      => $row->display_title,
            'short_summary'      => $row->short_summary,
            'market_summary'     => $row->market_summary ?? null,
            'powertrain_summary' => $row->powertrain_summary ?? null,
            'body_summary'       => $row->body_summary ?? null,
            'use_case_tags'      => json_decode((string) ($row->use_case_tags_json ?? '[]'), true) ?: [],
            'search_keywords'    => $row->search_keywords ?? null,
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────

    private static function int(mixed $val): ?int
    {
        return $val !== null ? (int) $val : null;
    }

    private static function float(mixed $val): ?float
    {
        return $val !== null ? (float) $val : null;
    }
}
