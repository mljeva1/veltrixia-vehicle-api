<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a single VIN decode request.
 *
 * VIN rules enforced:
 *   - Exactly 17 characters
 *   - Only valid ISO 3779 characters (A-Z excluding I, O, Q; and 0-9)
 *   - model_year optional override for position-10 year derivation
 */
class VinDecodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Normalize VIN: strip spaces, dashes, and convert lowercase to uppercase
        if ($this->has('vin') && is_string($this->input('vin'))) {
            $vin = $this->input('vin');
            // Remove spaces, dashes, and underscores before validation
            $normalized = preg_replace('/[\s\-_]+/', '', $vin);
            $this->merge(['vin' => trim($normalized)]);
        }
    }

    public function rules(): array
    {
        return [
            'vin'        => ['required', 'string', 'size:17', 'regex:/^[A-HJ-NPR-Z0-9]{17}$/i'],
            'model_year' => ['sometimes', 'nullable', 'integer', 'min:1900', 'max:' . (date('Y') + 2)],
        ];
    }

    public function messages(): array
    {
        return [
            'vin.required' => 'VIN is required.',
            'vin.size'     => 'VIN must be exactly 17 characters. Remove spaces/dashes and try again.',
            'vin.regex'    => 'VIN contains invalid characters. Valid characters are A-H, J-N, P-R, S-Z and 0-9 (I, O, Q not allowed per ISO 3779).',
        ];
    }

    public function getVin(): string
    {
        return strtoupper(trim((string) $this->validated('vin')));
    }

    public function getModelYear(): ?int
    {
        $y = $this->validated('model_year');
        return $y !== null ? (int) $y : null;
    }

    public function getRegion(): string
    {
        $region = strtoupper(trim((string) $this->header('X-Region', 'GLOBAL')));
        return in_array($region, ['GLOBAL', 'EU', 'NA', 'APAC', 'LATAM', 'MEA'], true)
            ? $region
            : 'GLOBAL';
    }
}
