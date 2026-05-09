<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates and normalises query parameters for GET /api/v1/vehicles.
 *
 * Enum normalisation:
 *   - fuel_type, drivetrain, transmission_type, sort → lowercased before
 *     validation (client may send "Petrol", "PETROL", "petrol" — all accepted)
 *   - DB values are uppercase; accessor helpers return the canonical DB string.
 */
class VehicleListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    // ─────────────────────────────────────────────────────────────────────────

    public function rules(): array
    {
        return [
            'q'                   => ['sometimes', 'string', 'max:200'],
            'make'                => ['sometimes', 'string', 'max:100'],
            'model'               => ['sometimes', 'string', 'max:100'],
            'generation'          => ['sometimes', 'string', 'max:100'],
            'body_type'           => ['sometimes', 'string', 'max:50'],
            'fuel_type'           => ['sometimes', 'string',
                'in:petrol,diesel,hybrid,full_hybrid,mild_hybrid,plug_in_hybrid,cng,lpg,flex_fuel,electric'],
            'drivetrain'          => ['sometimes', 'string', 'in:fwd,rwd,awd,4wd,4x4'],
            'transmission_type'   => ['sometimes', 'string',
                'in:auto,automatic,manual,cvt,dct,reduction_gear'],
            'year'                => ['sometimes', 'integer', 'min:1900', 'max:2100'],
            'year_from'           => ['sometimes', 'integer', 'min:1900', 'max:2100'],
            'year_to'             => ['sometimes', 'integer', 'min:1900', 'max:2100'],
            'power_hp_min'        => ['sometimes', 'integer', 'min:1', 'max:5000'],
            'power_hp_max'        => ['sometimes', 'integer', 'min:1', 'max:5000'],
            'displacement_cc_min' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'displacement_cc_max' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'market_region'       => ['sometimes', 'string', 'max:50'],
            'sort'                => ['sometimes', 'string',
                'in:relevance,year_desc,year_asc,power_desc,power_asc,make_asc,model_asc'],
            'per_page'            => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page'                => ['sometimes', 'integer', 'min:1', 'max:100000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        // Lowercase before validation so the 'in:' rules match regardless of casing.
        foreach (['fuel_type', 'drivetrain', 'transmission_type', 'sort'] as $key) {
            if ($this->has($key) && is_string($this->input($key))) {
                $this->merge([$key => strtolower(trim((string) $this->input($key)))]);
            }
        }
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            // Ensure year_from <= year_to if both provided
            $yearFrom = $this->input('year_from');
            $yearTo = $this->input('year_to');
            if ($yearFrom !== null && $yearTo !== null && (int)$yearFrom > (int)$yearTo) {
                $validator->errors()->add('year_from', 'year_from must not exceed year_to.');
            }

            // Ensure power_hp_min <= power_hp_max if both provided
            $powerMin = $this->input('power_hp_min');
            $powerMax = $this->input('power_hp_max');
            if ($powerMin !== null && $powerMax !== null && (int)$powerMin > (int)$powerMax) {
                $validator->errors()->add('power_hp_min', 'power_hp_min must not exceed power_hp_max.');
            }

            // Ensure displacement_cc_min <= displacement_cc_max if both provided
            $displMin = $this->input('displacement_cc_min');
            $displMax = $this->input('displacement_cc_max');
            if ($displMin !== null && $displMax !== null && (int)$displMin > (int)$displMax) {
                $validator->errors()->add('displacement_cc_min', 'displacement_cc_min must not exceed displacement_cc_max.');
            }
        });

    }

    // ─────────────────────────────────────────────────────────────────────────
    // Accessors used by VehicleController
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Effective sort mode.
     * Default: 'relevance' when ?q= is present, 'year_desc' otherwise.
     */
    public function getSort(): string
    {
        return $this->validated('sort', $this->filled('q') ? 'relevance' : 'year_desc');
    }

    public function getPerPage(): int
    {
        return (int) ($this->validated('per_page') ?? 20);
    }

    public function getPage(): int
    {
        return max(1, (int) ($this->validated('page') ?? 1));
    }

    /**
     * Map fuel_type input to the DB uppercase value(s).
     *
     * "hybrid" expands to all three hybrid variants so a single query filter
     * returns FULL_HYBRID, MILD_HYBRID, and PLUG_IN_HYBRID rows.
     *
     * @return list<string>  Empty = no fuel_type filter.
     */
    public function getFuelTypes(): array
    {
        $val = $this->validated('fuel_type') ?? null;

        if ($val === null) {
            return [];
        }

        return match ($val) {
            'hybrid'         => ['FULL_HYBRID', 'MILD_HYBRID', 'PLUG_IN_HYBRID'],
            'petrol'         => ['PETROL'],
            'diesel'         => ['DIESEL'],
            'full_hybrid'    => ['FULL_HYBRID'],
            'mild_hybrid'    => ['MILD_HYBRID'],
            'plug_in_hybrid' => ['PLUG_IN_HYBRID'],
            'cng'            => ['CNG'],
            'lpg'            => ['LPG'],
            'flex_fuel'      => ['FLEX_FUEL'],
            default          => [],   // 'electric' or unrecognised → yields no results
        };
    }

    /**
     * Normalise drivetrain input to the DB uppercase value.
     * "4wd" and "4x4" both map to the DB value "4X4".
     */
    public function getDrivetrain(): ?string
    {
        $val = $this->validated('drivetrain') ?? null;

        if ($val === null) {
            return null;
        }

        return match ($val) {
            '4wd', '4x4' => '4X4',
            default      => strtoupper($val),   // fwd→FWD, rwd→RWD, awd→AWD
        };
    }

    /**
     * Normalise transmission_type input to the DB uppercase value.
     * "auto" is accepted as an alias for "automatic".
     */
    public function getTransmissionType(): ?string
    {
        $val = $this->validated('transmission_type') ?? null;

        if ($val === null) {
            return null;
        }

        return match ($val) {
            'auto', 'automatic' => 'AUTOMATIC',
            'reduction_gear'    => 'REDUCTION_GEAR',
            default             => strtoupper($val),   // manual→MANUAL, cvt→CVT, dct→DCT
        };
    }

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Convert a user-supplied make/model/generation string to a slug that
     * matches the *_slug columns in catalog_vehicle.
     *
     * "Alfa Romeo" → "alfa-romeo"
     * "BMW"        → "bmw"
     * "100 type C3" → "100-type-c3"
     */
    public static function toSlug(string $value): string
    {
        $slug = strtolower(trim($value));
        $slug = preg_replace('/[\s_]+/', '-', $slug);
        $slug = preg_replace('/[^a-z0-9\-]/', '', $slug);
        $slug = preg_replace('/-{2,}/', '-', $slug);

        return trim($slug, '-');
    }
}
