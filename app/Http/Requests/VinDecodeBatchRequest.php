<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the batch VIN decode request envelope.
 *
 * Per-item VIN format is validated loosely here (string, size:17).
 * Character-level validity (I/O/Q exclusion, charset) is enforced by
 * CatalogVinService per item so each result can carry a status=invalid
 * entry rather than rejecting the whole batch.
 */
class VinDecodeBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Normalize VINs in batch: strip spaces, dashes before validation
        $items = $this->input('items', []);
        if (is_array($items)) {
            foreach ($items as &$item) {
                if (is_array($item) && isset($item['vin']) && is_string($item['vin'])) {
                    // Remove spaces, dashes, underscores
                    $normalized = preg_replace('/[\s\-_]+/', '', $item['vin']);
                    $item['vin'] = trim($normalized);
                }
            }
            $this->merge(['items' => $items]);
        }
    }

    public function rules(): array
    {
        return [
            'items'              => ['required', 'array', 'min:1', 'max:50'],
            'items.*.vin'        => ['required', 'string', 'size:17'],
            'items.*.model_year' => ['sometimes', 'nullable', 'integer', 'min:1900', 'max:' . (date('Y') + 2)],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required'        => 'The items array is required.',
            'items.max'             => 'A maximum of 50 VINs may be submitted per request.',
            'items.*.vin.required'  => 'Each item must include a vin field.',
            'items.*.vin.size'      => 'Each VIN must be exactly 17 characters. Invalid VINs in batch will be returned with status=invalid.',
        ];
    }

    public function getRegion(): string
    {
        $region = strtoupper(trim((string) $this->header('X-Region', 'GLOBAL')));
        return in_array($region, ['GLOBAL', 'EU', 'NA', 'APAC', 'LATAM', 'MEA'], true)
            ? $region
            : 'GLOBAL';
    }

    /** @return list<array{vin: string, model_year: int|null}> */
    public function getItems(): array
    {
        return array_map(function (array $item): array {
            return [
                'vin'        => strtoupper(trim((string) ($item['vin'] ?? ''))),
                'model_year' => isset($item['model_year']) ? (int) $item['model_year'] : null,
            ];
        }, $this->validated('items'));
    }
}
