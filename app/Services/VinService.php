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
 * Offline VIN decode service.
 *
 * Decodes a 17-character VIN entirely from the local vehicles.sqlite database
 * without calling any external API.  Implements the pipeline defined in the
 * API spec (sections B + C):
 *
 *   1. Validate + normalise VIN
 *   2. Parse WMI / VDS / VIS components
 *   3. Decode model-year candidates from position 10
 *   4. WMI lookup → make, manufacturer, country, vehicle type
 *   5. Candidate shortlist from vehicle_index (make + year range)
 *   6. Pattern-hint scoring from vin_pattern_stats (soft bonus only)
 *   7. Per-candidate scoring (base + year + pattern + optional hints)
 *   8. Confidence = clamp(score/100, 0.10, 0.99)
 *   9. Cache check before, cache upsert after compute
 *
 * Returns the structured response shape from spec section C.
 */
class VinService
{
    private const VCONN          = 'vehicles_sqlite';
    private const CACHE_DAYS     = 30;
    private const CANDIDATE_LIMIT = 300;
    private const ALT_LIMIT      = 5;

    /**
     * VIN position-10 year code → possible model years.
     * Letters repeat in 30-year cycles (1980 → 2010).
     * I, O, Q are never valid per ISO 3779.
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
    // Public entry point
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Decode a VIN and return the full spec-compliant response array.
     *
     * @param  string        $rawVin   Raw input (will be trimmed + uppercased)
     * @param  array{
     *           fuel_type?:   string|null,
     *           engine_cc?:   int|null,
     *           power_hp?:    int|null,
     *           doors?:       int|null,
     *           drivetrain?:  string|null,
     *           gearbox_type?: string|null,
     *         } $hints       Optional spec hints supplied by the caller
     * @return array  Always returns the response array; validation errors set status=error.
     */
    public function decode(string $rawVin, array $hints = []): array
    {
        $vin = strtoupper(trim($rawVin));

        // ── 1. Validate ───────────────────────────────────────────────────────
        $validationError = $this->validate($vin);
        if ($validationError !== null) {
            return $this->errorResponse($vin, $validationError);
        }

        // ── 2. Parse components ───────────────────────────────────────────────
        $wmiCode   = substr($vin, 0, 3);
        $vds       = substr($vin, 3, 6);
        $vis       = substr($vin, 9, 8);
        $yearCode  = strtoupper($vin[9]);
        $plantCode = $vin[10];
        $serial    = substr($vin, 11, 6);

        // ── 3. Model year decode ──────────────────────────────────────────────
        $yearCandidates = self::YEAR_MAP[$yearCode] ?? [];
        $decodedYear    = $this->pickBestYear($yearCandidates);
        $yearConfidence = count($yearCandidates) === 1 ? 0.7 : 0.5;

        // ── 9a. Cache check ───────────────────────────────────────────────────
        $cached = $this->loadCache($vin);
        if ($cached !== null) {
            return $cached;
        }

        // ── 4. WMI lookup ─────────────────────────────────────────────────────
        $wmiInfo = $this->lookupWmi($wmiCode);

        // ── 5. Candidate shortlist ────────────────────────────────────────────
        $makeNorm   = $wmiInfo ? $this->resolveVehicleIndexMake($wmiInfo['make'] ?? null) : null;
        $candidates = [];

        if ($makeNorm !== null && $decodedYear !== null) {
            $candidates = $this->findCandidates($makeNorm, $decodedYear);

            // Spec: if primary year yields no candidates, try each other candidate year in turn.
            if (empty($candidates) && count($yearCandidates) > 1) {
                foreach ($yearCandidates as $altYear) {
                    if ($altYear === $decodedYear) {
                        continue;
                    }
                    $candidates = $this->findCandidates($makeNorm, $altYear);
                    if (! empty($candidates)) {
                        $decodedYear = $altYear;
                        break;
                    }
                }
            }
        }

        // ── 6. Pattern hint ───────────────────────────────────────────────────
        $patternHint = $this->loadPatternHint($wmiCode, $vds, $decodedYear ?? 0);

        // ── 7. Score candidates ───────────────────────────────────────────────
        $scored = $this->scoreCandidates($candidates, $decodedYear, $patternHint, $hints);

        // Sort descending by score
        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);

        $best         = $scored[0] ?? null;
        $alternatives = array_values(array_slice($scored, 0, self::ALT_LIMIT));

        // ── 8. Confidence ─────────────────────────────────────────────────────
        $rawScore   = $best ? $best['score'] : 0;
        $confidence = empty($scored) ? 0.0 : min(0.99, max(0.10, $rawScore / 100));

        // Determine status
        $status = $this->computeStatus($wmiInfo, $scored, $confidence);

        // Build signals
        $signals = $this->buildSignals($patternHint, $hints, $best);

        // ── Build response ────────────────────────────────────────────────────
        $response = [
            'vin'    => $vin,
            'status' => $status,
            'cached' => false,
            'core'   => [
                'format_valid' => true,
                'wmi'          => [
                    'code'         => $wmiCode,
                    'make'         => $wmiInfo['make']         ?? null,
                    'manufacturer' => $wmiInfo['manufacturer'] ?? null,
                    'country'      => $wmiInfo['country']      ?? null,
                    'vehicle_type' => $wmiInfo['vehicle_type'] ?? null,
                ],
                'vds' => [
                    'raw' => $vds,
                ],
                'vis' => [
                    'raw'             => $vis,
                    'year_code'       => $yearCode,
                    'year_candidates' => $yearCandidates,
                    'year'            => $decodedYear,
                    'year_confidence' => $yearConfidence,
                    'plant_code'      => $plantCode,
                    'serial'          => $serial,
                ],
            ],
            'match'   => [
                'best_vehicle_id' => $best ? $best['vehicle_id'] : null,
                'confidence'      => round($confidence, 4),
                'alternatives'    => array_map(
                    fn ($c) => [
                        'vehicle_id' => $c['vehicle_id'],
                        'score'      => round(min(0.99, max(0.10, $c['score'] / 100)), 4),
                    ],
                    $alternatives
                ),
            ],
            'signals' => $signals,
        ];

        // ── 9b. Cache save ────────────────────────────────────────────────────
        $this->saveCache($vin, $response, $alternatives);

        return $response;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Validation
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Returns null if valid, or an error string if not.
     *
     * NOTE: Check-digit (position 9) is intentionally NOT validated.
     * North-American VINs use ISO 3779 weighted check digit, but many European
     * manufacturers (VW, Audi, BMW, …) use position 9 as a filler ('Z' or '0')
     * that carries no check value per EU convention.  Hard-failing here would
     * wrongly reject large numbers of valid European VINs.
     */
    public function validate(string $vin): ?string
    {
        if (strlen($vin) !== 17) {
            return 'VIN must be exactly 17 characters.';
        }

        if (preg_match('/[IOQ]/', $vin)) {
            return 'VIN must not contain the letters I, O, or Q.';
        }

        if (! preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', $vin)) {
            return 'VIN contains invalid characters.';
        }

        return null;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Year decode
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * From a list of candidate years, pick the most plausible one.
     * Prefers years in [1980..(currentYear+1)], choosing the most recent.
     */
    private function pickBestYear(array $candidates): ?int
    {
        if (empty($candidates)) {
            return null;
        }

        $maxAllowed = (int) date('Y') + 1;

        $valid = array_filter($candidates, fn (int $y) => $y >= 1980 && $y <= $maxAllowed);

        if (empty($valid)) {
            return max($candidates);
        }

        return (int) max($valid);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // WMI lookup
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Look up a WMI in vpic_wmi and resolve make, manufacturer, country, vehicle_type.
     *
     * @return array{make: string|null, manufacturer: string|null, country: string|null, vehicle_type: string|null}|null
     */
    private function lookupWmi(string $wmi): ?array
    {
        $row = DB::connection(self::VCONN)
            ->table('vpic_wmi')
            ->where('Wmi', $wmi)
            ->first();

        if (! $row) {
            return null;
        }

        // Resolve make name
        $make = null;
        if ($row->MakeId) {
            $make = DB::connection(self::VCONN)
                ->table('vpic_make')
                ->where('Id', $row->MakeId)
                ->value('Name');
        }

        // Check manufacturer_make_alias if make is null
        if ($make === null && $row->ManufacturerId) {
            $mfrName = DB::connection(self::VCONN)
                ->table('vpic_manufacturer')
                ->where('Id', $row->ManufacturerId)
                ->value('Name');

            if ($mfrName) {
                $alias = DB::connection(self::VCONN)
                    ->table('manufacturer_make_alias')
                    ->where('manufacturer_name', $mfrName)
                    ->value('make_name');

                $make = $alias ?? $mfrName;
            }
        }

        // Manufacturer full name
        $manufacturer = null;
        if ($row->ManufacturerId) {
            $manufacturer = DB::connection(self::VCONN)
                ->table('vpic_manufacturer')
                ->where('Id', $row->ManufacturerId)
                ->value('Name');
        }

        // Country
        $country = null;
        if ($row->CountryId) {
            $country = DB::connection(self::VCONN)
                ->table('vpic_country')
                ->where('Id', $row->CountryId)
                ->value('Name');
        }

        // Vehicle type
        $vehicleType = null;
        if ($row->VehicleTypeId) {
            $vehicleType = DB::connection(self::VCONN)
                ->table('vpic_vehicle_type')
                ->where('Id', $row->VehicleTypeId)
                ->value('Name');
        }

        return [
            'make'         => $make,
            'manufacturer' => $manufacturer,
            'country'      => $country,
            'vehicle_type' => $vehicleType,
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Make name resolution
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Resolve a raw WMI make name (e.g. "AUDI AG", "BMW GROUP", "Alfa Romeo SPA")
     * to the exact string stored in vehicle_index.make_norm.
     *
     * Strategy: try progressively shorter prefixes (remove one trailing word at a
     * time) until a matching make_norm row is found.  This handles corporate
     * suffixes (AG, GmbH, Group, Inc, Ltd, Motors, etc.) of any length without
     * maintaining a hard-coded allowlist.
     *
     * Returns null only if even the single-word prefix has no match.
     */
    private function resolveVehicleIndexMake(?string $rawMake): ?string
    {
        if ($rawMake === null || trim($rawMake) === '') {
            return null;
        }

        // Split on whitespace and dots (handles "S.A.", "S.p.A." etc.)
        $name  = strtolower(trim($rawMake));
        $words = preg_split('/[\s.]+/', $name, -1, PREG_SPLIT_NO_EMPTY);

        if (empty($words)) {
            return null;
        }

        // Try longest → shortest prefix, stopping at first DB hit
        for ($len = count($words); $len >= 1; $len--) {
            $candidate = implode(' ', array_slice($words, 0, $len));

            $exists = DB::connection(self::VCONN)
                ->table('vehicle_index')
                ->where('make_norm', $candidate)
                ->exists();

            if ($exists) {
                return $candidate;
            }
        }

        // No match at any prefix length – return the full lowercased name so
        // findCandidates() simply comes back empty rather than crashing.
        return $name;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Candidate search
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Find vehicle_index rows matching make_norm + a single candidate year.
     *
     * The spec requires checking each year candidate individually:
     *   WHERE make_norm = ? AND ? BETWEEN year_from AND COALESCE(year_to, 9999)
     *
     * The caller iterates over year candidates and stops at the first non-empty
     * result set.  Scoring then applies the primary decoded year to add +20
     * to candidates whose production range actually includes that year.
     *
     * @return list<array>  Each item has all vehicle_index columns.
     */
    private function findCandidates(string $makeNorm, int $year): array
    {
        $rows = DB::connection(self::VCONN)
            ->table('vehicle_index')
            ->where('make_norm', $makeNorm)
            ->where('year_from', '<=', $year)
            ->where(function ($q) use ($year) {
                // COALESCE(year_to, 9999) >= year
                $q->whereNull('year_to')
                  ->orWhere('year_to', '>=', $year);
            })
            ->limit(self::CANDIDATE_LIMIT)
            ->get();

        return $rows->map(fn ($r) => (array) $r)->all();
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Pattern hint
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Query vin_pattern_stats for soft scoring hints.
     * Returns null if no usable stats found (total_cnt < 30).
     *
     * @return array{used: bool, top_models: list<array{model: string, p: float, n: int}>}
     */
    private function loadPatternHint(string $wmi, string $vds, int $year): array
    {
        if ($year === 0) {
            return ['used' => false, 'top_models' => []];
        }

        $rows = DB::connection(self::VCONN)
            ->select(
                'SELECT model, cnt, total_cnt, ROUND(cnt * 1.0 / total_cnt, 4) AS p
                 FROM vin_pattern_stats
                 WHERE wmi = ? AND vds = ? AND year = ?
                 ORDER BY cnt DESC
                 LIMIT 5',
                [$wmi, $vds, $year]
            );

        if (empty($rows)) {
            return ['used' => false, 'top_models' => []];
        }

        // Only use if the top row has sufficient total sample size
        $totalCnt = (int) ($rows[0]->total_cnt ?? 0);
        if ($totalCnt < 30) {
            return [
                'used'       => false,
                'top_models' => array_map(fn ($r) => [
                    'model' => $r->model,
                    'p'     => (float) $r->p,
                    'n'     => (int)   $r->cnt,
                ], $rows),
            ];
        }

        return [
            'used'       => true,
            'top_models' => array_map(fn ($r) => [
                'model' => $r->model,
                'p'     => (float) $r->p,
                'n'     => (int)   $r->cnt,
            ], $rows),
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Scoring
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Score each candidate from vehicle_index and return a list with `score` appended.
     *
     * Scoring rules:
     *  - base 50  (make already guaranteed by WMI match)
     *  - +20 if decodedYear is within the vehicle's year range
     *  - Pattern bonus (if patternHint.used and total_cnt >= 30):
     *      model_norm == top_pattern_model → p>=0.70:+25 | p>=0.50:+12 | p>=0.30:+5
     *  - Per hint (+5 match, -3 mismatch, 0 if candidate field is null):
     *      fuel_type, engine_cc, power_hp (±15%), doors, drivetrain, gearbox_type
     *
     * @param  list<array>  $candidates
     * @param  int|null     $decodedYear
     * @param  array        $patternHint
     * @param  array        $hints
     * @return list<array>
     */
    private function scoreCandidates(
        array $candidates,
        ?int $decodedYear,
        array $patternHint,
        array $hints
    ): array {
        if (empty($candidates)) {
            return [];
        }

        $topPatternModel = null;
        $topPatternP     = 0.0;
        if ($patternHint['used'] && ! empty($patternHint['top_models'])) {
            $topPatternModel = $patternHint['top_models'][0]['model'];
            $topPatternP     = (float) $patternHint['top_models'][0]['p'];
        }

        $scored = [];

        foreach ($candidates as $c) {
            $score = 50; // base (make match)

            // Year range check
            $yearFrom = isset($c['year_from']) ? (int) $c['year_from'] : null;
            $yearTo   = isset($c['year_to'])   ? (int) $c['year_to']   : null;

            if ($decodedYear !== null && $yearFrom !== null) {
                $inRange = $decodedYear >= $yearFrom
                    && ($yearTo === null || $decodedYear <= $yearTo);
                if ($inRange) {
                    $score += 20;
                }
            }

            // Pattern bonus
            if ($topPatternModel !== null && ($c['model_norm'] ?? '') === $topPatternModel) {
                if ($topPatternP >= 0.70) {
                    $score += 25;
                } elseif ($topPatternP >= 0.50) {
                    $score += 12;
                } elseif ($topPatternP >= 0.30) {
                    $score += 5;
                }
            }

            // Hint-based adjustments
            foreach ($this->hintChecks($c, $hints) as $hintResult) {
                $score += $hintResult; // +5, -3, or 0
            }

            $scored[] = array_merge($c, ['score' => $score]);
        }

        return $scored;
    }

    /**
     * Calculate per-hint deltas for one candidate.
     * Returns an array of integers (each +5, -3, or 0).
     */
    private function hintChecks(array $candidate, array $hints): array
    {
        $deltas = [];

        // fuel_type
        if (isset($hints['fuel_type']) && $hints['fuel_type'] !== null) {
            $hintFuel = strtolower(trim((string) $hints['fuel_type']));
            $candFuel = isset($candidate['fuel_type'])
                ? strtolower(trim((string) $candidate['fuel_type'])) : null;

            if ($candFuel === null) {
                $deltas[] = 0;
            } elseif ($candFuel === $hintFuel) {
                $deltas[] = 5;
            } else {
                $deltas[] = -3;
            }
        }

        // engine_cc (exact match)
        if (isset($hints['engine_cc']) && $hints['engine_cc'] !== null) {
            $hintCc = (int) $hints['engine_cc'];
            $candCc = isset($candidate['engine_cc']) && $candidate['engine_cc'] !== null
                ? (int) $candidate['engine_cc'] : null;

            if ($candCc === null) {
                $deltas[] = 0;
            } elseif ($candCc === $hintCc) {
                $deltas[] = 5;
            } else {
                $deltas[] = -3;
            }
        }

        // power_hp (±15% tolerance)
        if (isset($hints['power_hp']) && $hints['power_hp'] !== null) {
            $hintHp = (int) $hints['power_hp'];
            $candHp = isset($candidate['power_hp']) && $candidate['power_hp'] !== null
                ? (int) $candidate['power_hp'] : null;

            if ($candHp === null) {
                $deltas[] = 0;
            } else {
                $tolerance = $hintHp * 0.15;
                if (abs($candHp - $hintHp) <= $tolerance) {
                    $deltas[] = 5;
                } else {
                    $deltas[] = -3;
                }
            }
        }

        // doors (exact)
        if (isset($hints['doors']) && $hints['doors'] !== null) {
            $hintDoors = (int) $hints['doors'];
            $candDoors = isset($candidate['doors']) && $candidate['doors'] !== null
                ? (int) $candidate['doors'] : null;

            if ($candDoors === null) {
                $deltas[] = 0;
            } elseif ($candDoors === $hintDoors) {
                $deltas[] = 5;
            } else {
                $deltas[] = -3;
            }
        }

        // drivetrain (exact, normalised lowercase)
        if (isset($hints['drivetrain']) && $hints['drivetrain'] !== null) {
            $hintDT = strtolower(trim((string) $hints['drivetrain']));
            $candDT = isset($candidate['drivetrain'])
                ? strtolower(trim((string) $candidate['drivetrain'])) : null;

            if ($candDT === null) {
                $deltas[] = 0;
            } elseif ($candDT === $hintDT) {
                $deltas[] = 5;
            } else {
                $deltas[] = -3;
            }
        }

        // gearbox_type (exact, normalised lowercase)
        if (isset($hints['gearbox_type']) && $hints['gearbox_type'] !== null) {
            $hintGT = strtolower(trim((string) $hints['gearbox_type']));
            $candGT = isset($candidate['gearbox_type'])
                ? strtolower(trim((string) $candidate['gearbox_type'])) : null;

            if ($candGT === null) {
                $deltas[] = 0;
            } elseif ($candGT === $hintGT) {
                $deltas[] = 5;
            } else {
                $deltas[] = -3;
            }
        }

        return $deltas;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Status + signals helpers
    // ─────────────────────────────────────────────────────────────────────────

    private function computeStatus(?array $wmiInfo, array $scored, float $confidence): string
    {
        if (empty($scored) || $wmiInfo === null) {
            return 'unmatched';
        }

        if ($confidence >= 0.60) {
            return 'ok';
        }

        return 'partial';
    }

    /**
     * Build the signals block from hints and pattern hint.
     */
    private function buildSignals(array $patternHint, array $hints, ?array $best): array
    {
        $matchedBy = [];
        $mismatch  = [];
        $unknown   = [];

        if ($best !== null) {
            $hintFields = ['fuel_type', 'engine_cc', 'power_hp', 'doors', 'drivetrain', 'gearbox_type'];

            foreach ($hintFields as $field) {
                if (! isset($hints[$field]) || $hints[$field] === null) {
                    continue;
                }

                $hintVal = $hints[$field];
                $candVal = $best[$field] ?? null;

                if ($candVal === null) {
                    $unknown[] = $field;
                } else {
                    $matched = false;

                    if ($field === 'power_hp') {
                        $tolerance = (int) $hintVal * 0.15;
                        $matched   = abs((int) $candVal - (int) $hintVal) <= $tolerance;
                    } elseif (is_string($candVal)) {
                        $matched = strtolower(trim((string) $candVal)) === strtolower(trim((string) $hintVal));
                    } else {
                        $matched = $candVal == $hintVal;
                    }

                    if ($matched) {
                        $matchedBy[] = $field;
                    } else {
                        $mismatch[] = $field;
                    }
                }
            }
        }

        return [
            'pattern_hint' => $patternHint,
            'matched_by'   => $matchedBy,
            'mismatch'     => $mismatch,
            'unknown'      => $unknown,
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Cache
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Load a cached VIN decode result.  Returns null if not cached or expired.
     *
     * WMI detail fields (manufacturer, country, vehicle_type) are not stored in
     * the cache table, so we re-query the vpic_ tables on cache hits.  This is a
     * single index lookup and negligibly cheap compared to re-running the full
     * matching pipeline.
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

        if ($row->expires_at && strtotime((string) $row->expires_at) < time()) {
            return null; // expired
        }

        $candidates = $row->candidates_json
            ? (json_decode((string) $row->candidates_json, true) ?? [])
            : [];

        $signals    = $row->signals_json
            ? (json_decode((string) $row->signals_json, true) ?? [])
            : ['pattern_hint' => ['used' => false, 'top_models' => []], 'matched_by' => [], 'mismatch' => [], 'unknown' => []];

        // Re-look up full WMI details (cheap index hit, fills manufacturer/country/vehicle_type).
        $wmiInfo = $this->lookupWmi(substr($vin, 0, 3));

        return [
            'vin'    => $vin,
            'status' => (string) ($row->status ?? 'ok'),
            'cached' => true,
            'core'   => [
                'format_valid' => true,
                'wmi'          => [
                    'code'         => substr($vin, 0, 3),
                    'make'         => $wmiInfo['make']         ?? $row->make ?? null,
                    'manufacturer' => $wmiInfo['manufacturer'] ?? null,
                    'country'      => $wmiInfo['country']      ?? null,
                    'vehicle_type' => $wmiInfo['vehicle_type'] ?? null,
                ],
                'vds' => ['raw' => substr($vin, 3, 6)],
                'vis' => [
                    'raw'             => substr($vin, 9, 8),
                    'year_code'       => strtoupper($vin[9]),
                    'year_candidates' => self::YEAR_MAP[strtoupper($vin[9])] ?? [],
                    'year'            => $row->year !== null ? (int) $row->year : null,
                    'year_confidence' => count(self::YEAR_MAP[strtoupper($vin[9])] ?? []) === 1 ? 0.7 : 0.5,
                    'plant_code'      => $vin[10],
                    'serial'          => substr($vin, 11, 6),
                ],
            ],
            'match'   => [
                'best_vehicle_id' => $row->best_vehicle_id !== null ? (int) $row->best_vehicle_id : null,
                'confidence'      => round((float) ($row->confidence ?? 0), 4),
                'alternatives'    => $candidates,
            ],
            'signals' => $signals,
        ];
    }

    /**
     * Upsert a decode result into vin_lookup_cache for future requests.
     */
    private function saveCache(string $vin, array $response, array $alternatives): void
    {
        try {
            $now     = date('Y-m-d H:i:s');
            $expires = date('Y-m-d H:i:s', strtotime('+' . self::CACHE_DAYS . ' days'));

            // Trim alternatives to top 10 for storage; normalize score to 0.0-1.0 float.
            $top10 = array_slice(
                array_map(fn ($c) => [
                    'vehicle_id' => $c['vehicle_id'] ?? null,
                    'score'      => round(min(0.99, max(0.10, ($c['score'] ?? 0) / 100)), 4),
                ], $alternatives),
                0,
                10
            );

            DB::connection(self::VCONN)
                ->table('vin_lookup_cache')
                ->updateOrInsert(
                    ['vin' => $vin],
                    [
                        'make'            => $response['core']['wmi']['make']             ?? null,
                        'year'            => $response['core']['vis']['year']             ?? null,
                        'best_vehicle_id' => $response['match']['best_vehicle_id']        ?? null,
                        'confidence'      => $response['match']['confidence']             ?? 0,
                        'status'          => $response['status'],
                        'candidates_json' => ! empty($top10) ? json_encode($top10) : null,
                        'signals_json'    => json_encode($response['signals']            ?? []),
                        'note'            => $this->buildCacheNote($response),
                        'created_at'      => $now,
                        'updated_at'      => $now,
                        'expires_at'      => $expires,
                    ]
                );
        } catch (\Throwable $e) {
            Log::warning('VinService: failed to write vin_lookup_cache', [
                'vin'   => $vin,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Build a short human-readable note describing the decode outcome.
     * Stored in vin_lookup_cache.note for diagnostics and customer support.
     */
    private function buildCacheNote(array $response): string
    {
        $status = $response['status'] ?? 'unmatched';
        $make   = $response['core']['wmi']['make'] ?? 'unknown make';
        $year   = $response['core']['vis']['year'] ?? '?';
        $conf   = $response['match']['confidence'] ?? 0;
        $bestId = $response['match']['best_vehicle_id'] ?? null;

        if ($status === 'ok') {
            return sprintf(
                'Matched %s %s → vehicle_id=%d (confidence %.0f%%)',
                $make, $year, $bestId, $conf * 100
            );
        }

        if ($status === 'partial') {
            return sprintf(
                'Partial match for %s %s → vehicle_id=%s (confidence %.0f%%); year may be ambiguous',
                $make, $year, $bestId ?? 'none', $conf * 100
            );
        }

        return sprintf(
            'No match for WMI=%s year=%s; no candidates in vehicle_index',
            $response['core']['wmi']['code'] ?? '?', $year
        );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Error helper
    // ─────────────────────────────────────────────────────────────────────────

    private function errorResponse(string $vin, string $message): array
    {
        return [
            'vin'     => $vin,
            'status'  => 'error',
            'cached'  => false,
            'error'   => $message,
            'core'    => ['format_valid' => false],
            'match'   => ['best_vehicle_id' => null, 'confidence' => 0.0, 'alternatives' => []],
            'signals' => ['pattern_hint' => ['used' => false, 'top_models' => []], 'matched_by' => [], 'mismatch' => [], 'unknown' => []],
        ];
    }
}
