<?php

namespace App\Http\Resources;

/**
 * Transforms a catalog_vehicle DB row (stdClass from a raw DB query) into
 * the API response shape for the vehicle list endpoint.
 *
 * Using a plain static transformer (not extending JsonResource) because the
 * list query returns raw stdClass objects — there is no Eloquent model
 * instantiation per row, keeping list performance fast.
 */
class VehicleListResource
{
    public static function fromRow(object $row): array
    {
        return [
            'id'                 => (int) $row->id,
            'make'               => $row->make_name,
            'make_slug'          => $row->make_slug,
            'model'              => $row->model_name,
            'model_slug'         => $row->model_slug,
            'generation'         => $row->generation_name,
            'generation_slug'    => $row->generation_slug,
            'variant'            => $row->variant_name,
            'variant_slug'       => $row->variant_slug,
            'platform_code'      => $row->platform_code ?? null,
            'body_type'          => $row->body_type,
            'body_doors'         => $row->body_doors !== null ? (int) $row->body_doors : null,
            'seats'              => $row->seats !== null ? (int) $row->seats : null,
            'year_from'          => (int) $row->year_from,
            'year_to'            => $row->year_to !== null ? (int) $row->year_to : null,
            'market_region'      => $row->market_region,
            'fuel_type'          => $row->fuel_type,
            'displacement_cc'    => $row->displacement_cc !== null ? (int) $row->displacement_cc : null,
            'cylinders'          => $row->cylinders !== null ? (int) $row->cylinders : null,
            'aspiration'         => $row->aspiration ?? null,
            'engine_code'        => $row->engine_code ?? null,
            'engine_family'      => $row->engine_family ?? null,
            'power_hp'           => $row->power_hp !== null ? (float) $row->power_hp : null,
            'power_kw'           => $row->power_kw !== null ? (float) $row->power_kw : null,
            'torque_nm'          => $row->torque_nm !== null ? (float) $row->torque_nm : null,
            'drivetrain'         => $row->drivetrain ?? null,
            'transmission_type'  => $row->transmission_type ?? null,
            'transmission_gears' => $row->transmission_gears !== null ? (int) $row->transmission_gears : null,
            'is_electrified'     => (bool) $row->is_electrified,
            'emission_standard'  => $row->emission_standard ?? null,
            'vehicle_class'      => $row->vehicle_class ?? null,
        ];
    }
}
