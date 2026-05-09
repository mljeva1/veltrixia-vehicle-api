<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * @deprecated LEGACY — NOT USED BY ANY ACTIVE ROUTE OR CONTROLLER.
 *
 * This service is dead code. Do not wire it into new routes or providers.
 *
 * Why it is broken:
 *   - Queries `vehicle_index` table, which does not exist in the active
 *     database (`main_new_v2.sqlite` via `vehicles_sqlite` connection).
 *     `vehicle_index` only exists in the old `vehicles.sqlite` (5,000 rows).
 *   - All three active VIN routes use \App\Services\CatalogVinService instead:
 *       POST /api/v1/vin/decode         → VinController       → CatalogVinService
 *       POST /api/v1/vin/decode/batch   → VinController       → CatalogVinService
 *       POST /api/public/vin-check      → PublicVinCheckController → CatalogVinService
 *
 * Retained for reference only. Safe to remove in a future cleanup pass.
 *
 * Original doc:
 * Local VIN lookup service backed by the vehicles.sqlite database.
 *
 * Decodes a VIN without hitting any external API by resolving:
 *   1. Make      — WMI lookup (6-char prefix first, 3-char fallback → vpic_wmi)
 *                  Make name priority: vpic_make.Name → manufacturer_make_alias → vpic_manufacturer.Name
 *   2. Model year — position 10 of the VIN (standard ISO 3779 year encoding)
 *   3. Candidates — vehicle_index rows matching make + year range,
 *                   optionally narrowed by fuel, doors, or power hints
 *   4. Cache      — results stored in vin_lookup_cache (keyed on VIN, unique)
 *
 * Intended to be tried BEFORE the NHTSA VinDecoderService so that API quota
 * is preserved.  The calling controller should fall back to VinDecoderService
 * when this service returns null or a low-confidence result.
 *
 * @see \App\Services\VinDecoderService   NHTSA fallback
 */
class LocalVinLookupService
{
    private const VCONN        = 'vehicles_sqlite';
    private const CACHE_DAYS   = 90;   // days before a cache row expires

    /**
     * VIN position-10 (index 9) → possible model years.
     * Letters repeat in 30-year cycles (1980 → 2010); digits are unambiguous.
     * I, O, Q are never used per ISO 3779.
     *
     * @var array<string, list<int>>
     */
    private const YEAR_MAP = [
        'A' => [1980, 2010], 'B' => [1981, 2011], 'C' => [1982, 2012],
        'D' => [1983, 2013], 'E' => [1984, 2014], 'F' => [1985, 2015],
        'G' => [1986, 2016], 'H' => [1987, 2017], 'J' => [1988, 2018],
        'K' => [1989, 2019], 'L' => [1990, 2020], 'M' => [1991, 2021],
        'N' => [1992, 2022], 'P' => [1993, 2023], 'R' => [1994, 2024],
        'S' => [1995, 2025], 'T' => [1996, 2026], 'V' => [1997, 2027],
        'W' => [1998, 2028], 'X' => [1999, 2029], 'Y' => [2000, 2030],
        '1' => [2001], '2' => [2002], '3' => [2003], '4' => [2004],
        '5' => [2005], '6' => [2006], '7' => [2007], '8' => [2008],
        '9' => [2009],
    ];

    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Decode a VIN using local data only.
     *
     * @param  string        $vin         17-char VIN (already uppercased + validated)
     * @param  array{
     *           fuel?:  string|null,
     *           doors?: int|null,
     *           power?: int|null,
     *         }              $hints       Optional spec hints to tighten candidate list
     * @return array{
     *           vin:           string,
     *           make:          string|null,
     *           model_years:   list<int>,
     *           best_year:     int|null,
     *           wmi:           string|null,
     *           wmi_length:    int|null,
     *           vehicle_type:  string|null,
     *           candidates:    list<array>,
     *           best_vehicle_id: int|null,
     *           confidence:    float,
     *           cached:        bool,
     *           note:          string|null,
     *         }|null
     */
    public function decode(string $vin, array $hints = []): ?array
    {
        // ── 1. Return cached result if fresh ─────────────────────────────────
        $cached = $this->loadCache($vin);
        if ($cached !== null) {
            return array_merge($cached, ['cached' => true]);
        }

        // ── 2. WMI resolution ─────────────────────────────────────────────────
        $wmiRow    = null;
        $wmiLength = null;

        // Try 6-char WMI first (manufacturers producing > 500 vehicles/year
        // have a 6-char extended WMI per ISO 3780: chars 1–3 + 12–14)
        $wmi6 = substr($vin, 0, 3) . substr($vin, 11, 3);
        $wmiRow = $this->lookupWmi($wmi6);
        if ($wmiRow !== null) {
            $wmiLength = 6;
        }

        // Fallback to standard 3-char WMI
        if ($wmiRow === null) {
            $wmi3   = substr($vin, 0, 3);
            $wmiRow = $this->lookupWmi($wmi3);
            if ($wmiRow !== null) {
                $wmiLength = 3;
            }
        }

        // ── 3. Make name ──────────────────────────────────────────────────────
        $make         = null;
        $vehicleType  = null;
        $note         = null;

        if ($wmiRow !== null) {
            $make        = $this->resolveMakeName($wmiRow);
            $vehicleType = $this->resolveVehicleType($wmiRow->VehicleTypeId ?? null);
        }

        if ($make === null) {
            $note = 'WMI not found in local database';
        }

        // ── 4. Model year from position 10 (index 9) ──────────────────────────
        $yearChar   = strtoupper($vin[9] ?? '');
        $modelYears = self::YEAR_MAP[$yearChar] ?? [];

        // Pick the most plausible year (closest to current era without being future)
        $bestYear = $this->pickBestYear($modelYears);

        // ── 5. Candidate vehicles from vehicle_index ──────────────────────────
        $candidates = [];
        if ($make !== null && $bestYear !== null) {
            $candidates = $this->findCandidates($make, $modelYears, $hints);
        }

        $bestVehicleId = count($candidates) > 0 ? ($candidates[0]['vehicle_id'] ?? null) : null;

        // ── 6. Confidence score ───────────────────────────────────────────────
        $confidence = $this->computeConfidence($wmiRow, $wmiLength, $make, $bestYear, $candidates);

        // ── 7. Build result ───────────────────────────────────────────────────
        $result = [
            'vin'             => $vin,
            'make'            => $make,
            'model_years'     => $modelYears,
            'best_year'       => $bestYear,
            'wmi'             => $wmiRow ? $wmiRow->Wmi : null,
            'wmi_length'      => $wmiLength,
            'vehicle_type'    => $vehicleType,
            'candidates'      => $candidates,
            'best_vehicle_id' => $bestVehicleId,
            'confidence'      => $confidence,
            'cached'          => false,
            'note'            => $note,
        ];

        // ── 8. Persist to cache ──────────────────────────────────────────────
        $this->saveCache($vin, $result);

        return $result;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // WMI helpers
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Look up a WMI code (3 or 6 chars) in vpic_wmi.
     * Returns the row object or null if not found.
     */
    private function lookupWmi(string $wmi): ?object
    {
        return DB::connection(self::VCONN)
            ->table('vpic_wmi')
            ->where('Wmi', $wmi)
            ->first();
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Make resolution
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Resolve the display make name from a vpic_wmi row.
     *
     * Priority:
     *   1. vpic_make.Name    — when MakeId is populated (most accurate)
     *   2. manufacturer_make_alias.make_name  — community / OEM alias table
     *   3. vpic_manufacturer.Name — raw manufacturer name (verbose, fallback)
     *
     * @return string|null
     */
    private function resolveMakeName(object $wmiRow): ?string
    {
        // 1. vpic_make — preferred
        if (! empty($wmiRow->MakeId)) {
            $make = DB::connection(self::VCONN)
                ->table('vpic_make')
                ->where('Id', (int) $wmiRow->MakeId)
                ->value('Name');

            if ($make) {
                return (string) $make;
            }
        }

        // 2. manufacturer_make_alias — needs manufacturer name first
        if (! empty($wmiRow->ManufacturerId)) {
            $mfrName = DB::connection(self::VCONN)
                ->table('vpic_manufacturer')
                ->where('Id', (int) $wmiRow->ManufacturerId)
                ->value('Name');

            if ($mfrName) {
                $alias = DB::connection(self::VCONN)
                    ->table('manufacturer_make_alias')
                    ->whereRaw('LOWER(manufacturer_name) = LOWER(?)', [$mfrName])
                    ->value('make_name');

                if ($alias) {
                    return (string) $alias;
                }

                // 3. Use the raw manufacturer name as last resort
                return (string) $mfrName;
            }
        }

        return null;
    }

    /**
     * Resolve the vehicle type name from vpic_vehicle_type.
     */
    private function resolveVehicleType(?int $typeId): ?string
    {
        if ($typeId === null || $typeId === 0) {
            return null;
        }

        return DB::connection(self::VCONN)
            ->table('vpic_vehicle_type')
            ->where('Id', $typeId)
            ->value('Name');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Candidate lookup
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Find matching vehicle_index rows for a given make + year list.
     *
     * The make name is normalised (lowercase, trimmed) for comparison against
     * vehicle_index.make_norm which stores normalised names.
     *
     * Hint matching (all optional, tolerance-based):
     *   fuel    — exact lowercase match on fuel_type
     *   doors   — ±0 exact match
     *   power   — ±15% tolerance on power_hp
     *
     * Results are ordered by best year proximity then by vehicle_id,
     * max 20 candidates returned.
     *
     * @param  list<int>  $modelYears   All possible years from position-10 decoding
     * @param  array      $hints        Optional {fuel, doors, power}
     * @return list<array<string,mixed>>
     */
    private function findCandidates(string $makeName, array $modelYears, array $hints): array
    {
        if (empty($modelYears)) {
            return [];
        }

        $makeNorm = strtolower(trim($makeName));
        $query    = DB::connection(self::VCONN)->table('vehicle_index');

        // Make match — normalised lowercase equality
        $query->whereRaw('LOWER(make_norm) = ?', [$makeNorm]);

        // Year range — at least one candidate year must fall within the period
        if (count($modelYears) === 1) {
            $y = $modelYears[0];
            $query->where('year_from', '<=', $y)
                  ->where(function ($q) use ($y) {
                      $q->whereNull('year_to')
                        ->orWhere('year_to', '>=', $y);
                  });
        } else {
            // Multiple possible years — accept a row if ANY of them fits
            $query->where(function ($q) use ($modelYears) {
                foreach ($modelYears as $y) {
                    $q->orWhere(function ($inner) use ($y) {
                        $inner->where('year_from', '<=', $y)
                              ->where(function ($q2) use ($y) {
                                  $q2->whereNull('year_to')
                                     ->orWhere('year_to', '>=', $y);
                              });
                    });
                }
            });
        }

        // Optional spec hints
        if (! empty($hints['fuel'])) {
            $query->whereRaw('LOWER(fuel_type) = ?', [strtolower($hints['fuel'])]);
        }

        if (! empty($hints['doors'])) {
            $query->where('doors', (int) $hints['doors']);
        }

        if (! empty($hints['power'])) {
            $hp  = (int) $hints['power'];
            $tol = max(10, (int) round($hp * 0.15));
            $query->whereBetween('power_hp', [$hp - $tol, $hp + $tol]);
        }

        $rows = $query
            ->orderBy('year_from')
            ->orderBy('vehicle_id')
            ->limit(20)
            ->get();

        return $rows->map(fn ($r) => (array) $r)->all();
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Year helpers
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Pick the most plausible single model year when the encoding is ambiguous.
     *
     * Prefers the later cycle if it's not more than 1 year in the future;
     * otherwise falls back to the earlier cycle.
     * Returns null if the list is empty.
     */
    private function pickBestYear(array $years): ?int
    {
        if (empty($years)) {
            return null;
        }

        if (count($years) === 1) {
            return $years[0];
        }

        $currentYear = (int) date('Y');

        // Prefer the most recent year that is ≤ current year + 1 (allow next-MY)
        foreach (array_reverse($years) as $y) {
            if ($y <= $currentYear + 1) {
                return $y;
            }
        }

        return $years[0];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Confidence
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Compute a 0.0–1.0 confidence score for this decode result.
     *
     * Scoring basis:
     *   0.95  6-char WMI resolved + make name      + ≥1 candidate in period
     *   0.85  6-char WMI resolved + make name      + no candidates
     *   0.75  3-char WMI resolved + make name      + ≥1 candidate in period
     *   0.60  3-char WMI resolved + make name      + no candidates
     *   0.30  WMI found, make name resolution failed
     *   0.00  no WMI match
     */
    private function computeConfidence(
        ?object $wmiRow,
        ?int    $wmiLength,
        ?string $make,
        ?int    $bestYear,
        array   $candidates,
    ): float {
        if ($wmiRow === null) {
            return 0.0;
        }

        if ($make === null) {
            return 0.30;
        }

        $hasCandidates = count($candidates) > 0;

        if ($wmiLength === 6) {
            return $hasCandidates ? 0.95 : 0.85;
        }

        // 3-char WMI
        return $hasCandidates ? 0.75 : 0.60;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Cache helpers
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Load a fresh cache row for the given VIN.
     * Returns null if not found or expired.
     */
    private function loadCache(string $vin): ?array
    {
        $row = DB::connection(self::VCONN)
            ->table('vin_lookup_cache')
            ->where('vin', $vin)
            ->first();

        if (! $row) {
            return null;
        }

        // Check expiry
        if ($row->expires_at && strtotime($row->expires_at) < time()) {
            return null;
        }

        return [
            'vin'             => $row->vin,
            'make'            => $row->make,
            'model_years'     => $row->year !== null ? [(int) $row->year] : [],
            'best_year'       => $row->year !== null ? (int) $row->year : null,
            'wmi'             => null,
            'wmi_length'      => null,
            'vehicle_type'    => null,
            'candidates'      => $row->candidates_json
                                    ? (json_decode($row->candidates_json, true) ?? [])
                                    : [],
            'best_vehicle_id' => $row->best_vehicle_id,
            'confidence'      => (float) ($row->confidence ?? 0),
            'note'            => $row->note,
        ];
    }

    /**
     * Upsert a lookup result into vin_lookup_cache.
     * Uses INSERT OR REPLACE so re-decoding a VIN refreshes the row.
     */
    private function saveCache(string $vin, array $result): void
    {
        try {
            $now     = date('Y-m-d H:i:s');
            $expires = date('Y-m-d H:i:s', strtotime('+' . self::CACHE_DAYS . ' days'));

            DB::connection(self::VCONN)
                ->table('vin_lookup_cache')
                ->updateOrInsert(
                    ['vin' => $vin],
                    [
                        'make'           => $result['make'],
                        'year'           => $result['best_year'],
                        'best_vehicle_id'=> $result['best_vehicle_id'],
                        'confidence'     => $result['confidence'],
                        'status'         => $result['confidence'] >= 0.6 ? 'resolved' : 'partial',
                        'candidates_json'=> ! empty($result['candidates'])
                                               ? json_encode($result['candidates'])
                                               : null,
                        'signals_json'   => json_encode([
                            'wmi'        => $result['wmi'],
                            'wmi_length' => $result['wmi_length'],
                            'year_char'  => ! empty($vin[9]) ? strtoupper($vin[9]) : null,
                            'model_years'=> $result['model_years'],
                        ]),
                        'note'       => $result['note'],
                        'created_at' => $now,
                        'updated_at' => $now,
                        'expires_at' => $expires,
                    ],
                );
        } catch (\Throwable $e) {
            // Cache write failures are non-fatal — log and continue.
            Log::warning('[LocalVinLookup] Cache write failed', [
                'vin'   => $vin,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
