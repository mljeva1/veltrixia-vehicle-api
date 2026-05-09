<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Offline VIN decode service backed by the canonical vehicle catalog.
 *
 * Decode pipeline:
 *   1. Cache hit: return vin_decode_cache row immediately.
 *   2. Parse VIN: WMI, year code, plant code, serial, checksum.
 *   3. Match vin_pattern_rule by WMI (3-char and 6-char ISO 3780) + region.
 *   4a. If rules found: gather + score candidates via gatherCandidates().
 *   4b. If no rules: resolve make via WMI_MAKE; gather candidates via fallbackCandidates()
 *       (confidence capped at 0.60 — status never exceeds 'candidates').
 *   5. Determine status (exact / high_confidence / candidates / unresolved).
 *   6. Persist to vin_decode_cache (30-day TTL).
 *   7. Return structured result.
 */
class CatalogVinService
{
    private const CONN         = 'vehicles_sqlite';
    private const CACHE_DAYS   = 30;
    private const MAX_CANDS    = 150;  // max candidates to pull from DB before scoring

    /**
     * ISO 3779 position-10 year codes; each letter/digit represents two years
     * 30 years apart (the sequence restarts at A in 2010).
     */
    private const YEAR_CODES = [
        'A' => [1980, 2010], 'B' => [1981, 2011], 'C' => [1982, 2012],
        'D' => [1983, 2013], 'E' => [1984, 2014], 'F' => [1985, 2015],
        'G' => [1986, 2016], 'H' => [1987, 2017], 'J' => [1988, 2018],
        'K' => [1989, 2019], 'L' => [1990, 2020], 'M' => [1991, 2021],
        'N' => [1992, 2022], 'P' => [1993, 2023], 'R' => [1994, 2024],
        'S' => [1995, 2025], 'T' => [1996, 2026], 'V' => [1997, 2027],
        'W' => [1998, 2028], 'X' => [1999, 2029], 'Y' => [2000, 2030],
        '1' => [2001, 2031], '2' => [2002, 2032], '3' => [2003, 2033],
        '4' => [2004, 2034], '5' => [2005, 2035], '6' => [2006, 2036],
        '7' => [2007, 2037], '8' => [2008, 2038], '9' => [2009, 2039],
    ];

    /** ISO 3779 check digit transliteration (letters → numeric value). */
    private const TRANSLIT = [
        'A' => 1, 'B' => 2, 'C' => 3, 'D' => 4, 'E' => 5, 'F' => 6, 'G' => 7,
        'H' => 8, 'J' => 1, 'K' => 2, 'L' => 3, 'M' => 4, 'N' => 5,
        'P' => 7, 'R' => 9, 'S' => 2, 'T' => 3, 'U' => 4, 'V' => 5,
        'W' => 6, 'X' => 7, 'Y' => 8, 'Z' => 9,
    ];

    /** Position weights for check digit calculation (position 9 weight = 0 → skipped). */
    private const WEIGHTS = [8, 7, 6, 5, 4, 3, 2, 10, 0, 9, 8, 7, 6, 5, 4, 3, 2];

    /**
     * Known VDS (positions 4–8) platform / generation codes mapped to a
     * canonical make_slug + model_slug.
     *
     * These are well-documented OEM internal codes.  They are used in two ways:
     *   1. extractVdsTokens() strips ZZZ filler and finds meaningful substrings.
     *   2. vdsPatternBoost() rewards candidates whose make+model matches the hint.
     *   3. resolveVdsModelHints() drives a targeted supplement query so the
     *      hinted model rows are always included in the scoring pool.
     *
     * Only include codes you are confident about — false positives raise
     * scores for wrong models.
     */
    private const VDS_GENERATION_MAP = [
        // ── Volkswagen ────────────────────────────────────────────────────────
        '6R' => ['make_slug' => 'volkswagen', 'model_slug' => 'polo'],    // Polo 5 (2009–2017)
        '6N' => ['make_slug' => 'volkswagen', 'model_slug' => 'polo'],    // Polo 3 (1994–2002)
        '9N' => ['make_slug' => 'volkswagen', 'model_slug' => 'polo'],    // Polo 4 (2001–2009)
        'AW' => ['make_slug' => 'volkswagen', 'model_slug' => 'polo'],    // Polo 6 (2017–)
        '6C' => ['make_slug' => 'volkswagen', 'model_slug' => 'polo'],    // Polo 5 facelift
        '1K' => ['make_slug' => 'volkswagen', 'model_slug' => 'golf'],    // Golf 5 (2003–2008)
        '5K' => ['make_slug' => 'volkswagen', 'model_slug' => 'golf'],    // Golf 6 (2008–2012)
        'AU' => ['make_slug' => 'volkswagen', 'model_slug' => 'golf'],    // Golf 7 (2012–2019)
        'BQ' => ['make_slug' => 'volkswagen', 'model_slug' => 'golf'],    // Golf 8 (2019–)
        '3C' => ['make_slug' => 'volkswagen', 'model_slug' => 'passat'],  // Passat B6 (2005–2010)
        '3G' => ['make_slug' => 'volkswagen', 'model_slug' => 'passat'],  // Passat B8 (2014–)
        '1T' => ['make_slug' => 'volkswagen', 'model_slug' => 'touran'],  // Touran 1 (2003–2015)
        '5T' => ['make_slug' => 'volkswagen', 'model_slug' => 'touran'],  // Touran 2 (2015–)
        '5C' => ['make_slug' => 'volkswagen', 'model_slug' => 'beetle'],  // Beetle A5 (2011–2019)
        // ── Audi ──────────────────────────────────────────────────────────────
        '8P' => ['make_slug' => 'audi', 'model_slug' => 'a3'],            // A3 8P (2003–2012)
        '8V' => ['make_slug' => 'audi', 'model_slug' => 'a3'],            // A3 8V (2012–2020)
        '8E' => ['make_slug' => 'audi', 'model_slug' => 'a4'],            // A4 B7 (2004–2008)
        '8K' => ['make_slug' => 'audi', 'model_slug' => 'a4'],            // A4 B8 (2007–2015)
        '4F' => ['make_slug' => 'audi', 'model_slug' => 'a6'],            // A6 C6 (2004–2011)
        '4G' => ['make_slug' => 'audi', 'model_slug' => 'a6'],            // A6 C7 (2011–2018)
        '8T' => ['make_slug' => 'audi', 'model_slug' => 'a5'],            // A5 8T (2007–2016)
        '8J' => ['make_slug' => 'audi', 'model_slug' => 'tt'],            // TT 8J (2006–2014)
        // ── BMW ───────────────────────────────────────────────────────────────
        'E46' => ['make_slug' => 'bmw', 'model_slug' => '3-series'],      // 3 Series E46 (1998–2006)
        'E90' => ['make_slug' => 'bmw', 'model_slug' => '3-series'],      // 3 Series E90 (2005–2011)
        'F30' => ['make_slug' => 'bmw', 'model_slug' => '3-series'],      // 3 Series F30 (2012–2019)
        'G20' => ['make_slug' => 'bmw', 'model_slug' => '3-series'],      // 3 Series G20 (2019–)
        'E39' => ['make_slug' => 'bmw', 'model_slug' => '5-series'],      // 5 Series E39 (1995–2004)
        'E60' => ['make_slug' => 'bmw', 'model_slug' => '5-series'],      // 5 Series E60 (2003–2010)
        'F10' => ['make_slug' => 'bmw', 'model_slug' => '5-series'],      // 5 Series F10 (2010–2017)
        'G30' => ['make_slug' => 'bmw', 'model_slug' => '5-series'],      // 5 Series G30 (2017–)
        // ── Skoda ─────────────────────────────────────────────────────────────
        '5J' => ['make_slug' => 'skoda', 'model_slug' => 'fabia'],        // Fabia 2 (2006–2014)
        '6J' => ['make_slug' => 'skoda', 'model_slug' => 'fabia'],        // Fabia 3 (2014–)
        '5E' => ['make_slug' => 'skoda', 'model_slug' => 'octavia'],      // Octavia 3 (2012–)
    ];

    /**
     * Static WMI (World Manufacturer Identifier) → make_name lookup.
     *
     * Keys are 3-character ISO 3779 WMI codes (positions 1–3 of the VIN).
     * Values are canonical make_name strings matching catalog_vehicle.make_name
     * (toSlug() applied to these values produces the correct make_slug key).
     *
     * Purpose:
     *   1. Populate decoded.make even when vin_pattern_rule has no matching row.
     *   2. Drive fallback candidate matching — query catalog by make + year window.
     *   3. Seed vin_pattern_rule automatically via `php artisan vin:seed-rules`.
     */
    public const WMI_MAKE = [
        // Germany
        'WAU' => 'Audi',          'WUA' => 'Audi',          'TRU' => 'Audi',
        'WBA' => 'BMW',           'WBS' => 'BMW',           'WBY' => 'BMW',
        'WBX' => 'BMW',           'WMW' => 'Mini',
        'WDB' => 'Mercedes Benz', 'WDC' => 'Mercedes Benz', 'WDD' => 'Mercedes Benz',
        'WDE' => 'Mercedes Benz', 'WDF' => 'Mercedes Benz', 'WME' => 'Smart',
        'WVW' => 'Volkswagen',    'WV1' => 'Volkswagen',    'WV2' => 'Volkswagen',
        'WV3' => 'Volkswagen',    'WP0' => 'Porsche',       'WP1' => 'Porsche',
        'W0L' => 'Opel',          'W0V' => 'Opel',          'WF0' => 'Ford',
        'TMB' => 'Skoda',         'TM8' => 'Skoda',
        // Spain
        'VSS' => 'Seat',          'VS6' => 'Seat',          'VSK' => 'Volkswagen',
        'VSD' => 'Cupra',
        // France
        'VF1' => 'Renault',       'VF3' => 'Peugeot',       'VF6' => 'Renault',
        'VF7' => 'Citroen',       'VF8' => 'Peugeot',       'VFA' => 'Alpine',
        'VR1' => 'Renault',
        // Romania
        'UU1' => 'Dacia',
        // Italy
        'ZAR' => 'Alfa Romeo',    'ZFA' => 'Fiat',          'ZFF' => 'Ferrari',
        'ZHW' => 'Lamborghini',   'ZAM' => 'Maserati',      'ZCG' => 'Maserati',
        'ZLA' => 'Lancia',        'ZLD' => 'Lancia',
        // UK
        'SAJ' => 'Jaguar',        'SAL' => 'Land Rover',    'SFD' => 'Land Rover',
        'SAD' => 'Aston Martin',  'SBM' => 'McLaren',       'SCC' => 'Lotus',
        'SCB' => 'Bentley',       'SCE' => 'Bentley',       'SCA' => 'Rolls Royce',
        'SHH' => 'Honda',
        // Sweden
        'YV1' => 'Volvo',         'YV4' => 'Volvo',
        'YK1' => 'Saab',          'YS3' => 'Saab',
        // Czech Republic / Slovakia
        'TR0' => 'Volkswagen',
        // Russia
        'XTA' => 'VAZ',
        // Japan
        'JF1' => 'Subaru',        'JF2' => 'Subaru',
        'JHM' => 'Honda',         'JH4' => 'Acura',
        'JN1' => 'Nissan',        'JN6' => 'Nissan',
        'JT2' => 'Toyota',        'JT3' => 'Toyota',        'JT4' => 'Toyota',
        'JTD' => 'Toyota',        'JTE' => 'Toyota',
        'JTJ' => 'Lexus',         'JTH' => 'Lexus',         'JTN' => 'Lexus',
        'JS1' => 'Suzuki',        'JS2' => 'Suzuki',        'JS3' => 'Suzuki',
        'JA3' => 'Mitsubishi',    'JA4' => 'Mitsubishi',    'JMB' => 'Mitsubishi',
        'JM1' => 'Mazda',         'SB1' => 'Toyota',
        // Korea
        'KMH' => 'Hyundai',       'KMF' => 'Hyundai',
        'KNA' => 'Kia',           'KND' => 'Kia',           'U5Y' => 'Kia',
        'KPT' => 'Ssangyong',     '3KP' => 'Kia',           '8AP' => 'Hyundai',
        // USA / Canada / Mexico
        '1VW' => 'Volkswagen',    '3VW' => 'Volkswagen',    '4US' => 'BMW',
        '1FA' => 'Ford',          '1FB' => 'Ford',          '1FC' => 'Ford',
        '1FD' => 'Ford',          '1FM' => 'Ford',          '1FT' => 'Ford',
        '1G1' => 'Chevrolet',     '1GC' => 'Chevrolet',     '2G1' => 'Chevrolet',
        '1G6' => 'Cadillac',      '1GY' => 'Cadillac',
        '1GT' => 'GMC',
        '1HG' => 'Honda',         '5FN' => 'Honda',         '5J8' => 'Honda',
        '19U' => 'Acura',
        '1N4' => 'Nissan',        '1N6' => 'Nissan',        '5N1' => 'Nissan',
        '2T1' => 'Toyota',        '4T1' => 'Toyota',        '4T3' => 'Toyota',
        '1YV' => 'Mazda',         '4F2' => 'Mazda',
        '5YJ' => 'Tesla',         'LRW' => 'Tesla',         '7SA' => 'Tesla',
        '1J4' => 'Jeep',          '1J8' => 'Jeep',
        '1C4' => 'Dodge',         '1D3' => 'Dodge',         '1B3' => 'Dodge',
        '2B3' => 'Dodge',
        '1C3' => 'Chrysler',      '2C3' => 'Chrysler',
        '1YJ' => 'Saab',
    ];

    /**
     * Decode a single VIN.
     *
     * @param  array<string, mixed>  $hints  Optional caller hints: fuel_type, body_type, drivetrain
     * @return array{data: array<string, mixed>}
     */
    public function decode(
        string  $vin,
        string  $region    = 'GLOBAL',
        ?int    $modelYear = null,
        array   $hints     = [],
    ): array {
        $vin = strtoupper(trim($vin));

        // 1. Cache hit
        $cached = $this->readCache($vin);
        if ($cached !== null) {
            $cached['data']['meta']['cached'] = true;
            return $cached;
        }

        // 2. Parse
        $wmi3           = substr($vin, 0, 3);
        $wmi6           = $wmi3 . substr($vin, 11, 3);  // ISO 3780 extended WMI
        $yearCode       = strtoupper(substr($vin, 9, 1));
        $plantCode      = substr($vin, 10, 1);
        $serial         = substr($vin, 14, 3);
        $yearCandidates = self::YEAR_CODES[$yearCode] ?? [];
        $checksumValid  = $this->verifyChecksum($vin);
        $bestYear       = $this->pickBestYear($yearCandidates, $modelYear);
        $wmiMakeName    = self::WMI_MAKE[$wmi3] ?? null;   // WMI-based make name (fallback)
        $isWeakVin      = $this->isWeakVin($vin);           // masked / anonymised VIN detection
        $vdsTokens      = $this->extractVdsTokens($vin);    // meaningful VDS platform codes

        // 3. Rule match
        $rules = DB::connection(self::CONN)
            ->table('vin_pattern_rule')
            ->whereIn('wmi', array_unique([$wmi3, $wmi6]))
            ->where(function ($q) use ($region) {
                $q->where('market_region', $region)
                  ->orWhere('market_region', 'GLOBAL');
            })
            ->orderByDesc('confidence_weight')
            ->get();

        if ($rules->isEmpty()) {
            // No rule match — attempt WMI-based fallback candidate lookup.
            // Confidence is capped at 0.60 (see fallbackScore) so status is
            // always 'candidates' or 'unresolved', never high_confidence/exact.
            $fallbackCands = [];
            if ($wmiMakeName !== null) {
                $fallbackCands = $this->fallbackCandidates(
                    $wmiMakeName, $yearCandidates, $bestYear, $hints, $region, $vdsTokens
                );
            }

            return $this->finalise(
                vin: $vin,
                region: $region,
                wmi: $wmi3,
                yearCode: $yearCode,
                yearCandidates: $yearCandidates,
                bestYear: $bestYear,
                plantCode: $plantCode,
                serial: $serial,
                checksumValid: $checksumValid,
                regionGuess: null,
                makeName: $wmiMakeName,
                bestMatch: ! empty($fallbackCands) ? $fallbackCands[0] : null,
                candidates: array_slice($fallbackCands, 0, 5),
                status: ! empty($fallbackCands) ? 'candidates' : 'unresolved',
                wmiRuleMatched: false,
                ruleSource: null,
                weakVin: $isWeakVin,
            );
        }

        // 4. Candidates
        $primaryRule = $rules->first();
        $makeName    = $primaryRule->make_name ?? $wmiMakeName;
        $regionGuess = ($primaryRule->market_region !== 'GLOBAL')
            ? $primaryRule->market_region
            : null;

        $candidates = $this->gatherCandidates($rules, $yearCandidates, $bestYear, $hints, $region, $vdsTokens);

        if (empty($candidates)) {
            return $this->finalise(
                vin: $vin,
                region: $region,
                wmi: $wmi3,
                yearCode: $yearCode,
                yearCandidates: $yearCandidates,
                bestYear: $bestYear,
                plantCode: $plantCode,
                serial: $serial,
                checksumValid: $checksumValid,
                regionGuess: $regionGuess,
                makeName: $makeName,
                bestMatch: null,
                candidates: [],
                status: 'unresolved',
                wmiRuleMatched: true,
                ruleSource: $primaryRule->rule_source,
                weakVin: $isWeakVin,
            );
        }

        // 5–6. Score → status
        $best        = $candidates[0];
        $secondScore = $candidates[1]['confidence'] ?? 0.0;
        $status      = $this->resolveStatus($best['confidence'], $best['_rule_vehicle_id'], $secondScore);

        return $this->finalise(
            vin: $vin,
            region: $region,
            wmi: $wmi3,
            yearCode: $yearCode,
            yearCandidates: $yearCandidates,
            bestYear: $bestYear,
            plantCode: $plantCode,
            serial: $serial,
            checksumValid: $checksumValid,
            regionGuess: $regionGuess,
            makeName: $makeName,
            bestMatch: $best,
            candidates: array_slice($candidates, 0, 5),
            status: $status,
            wmiRuleMatched: true,
            ruleSource: $primaryRule->rule_source,
            weakVin: $isWeakVin,
        );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Candidate gathering + scoring
    // ─────────────────────────────────────────────────────────────────────────

    /** @return list<array<string, mixed>> */
    private function gatherCandidates(
        \Illuminate\Support\Collection $rules,
        array $yearCandidates,
        ?int  $bestYear,
        array $hints,
        string $region = 'GLOBAL',
        array $vdsTokens = [],
    ): array {
        $seen       = [];   // vehicle_id → already scored
        $candidates = [];

        foreach ($rules as $rule) {
            $makeSlug = $this->toSlug($rule->make_name);

            $query = DB::connection(self::CONN)
                ->table('catalog_vehicle as cv')
                ->where('cv.status', 'ACTIVE')
                ->where('cv.make_slug', $makeSlug);

            if ($rule->model_name !== null) {
                $query->where('cv.model_slug', $this->toSlug($rule->model_name));
            }
            if ($rule->body_type !== null) {
                $query->where('cv.body_type', strtoupper((string) $rule->body_type));
            }
            if ($rule->fuel_type !== null) {
                $query->where('cv.fuel_type', strtoupper((string) $rule->fuel_type));
            }

            // Year window: candidates whose production range overlaps any year candidate
            if (! empty($yearCandidates)) {
                $minY = min($yearCandidates) - 1;
                $maxY = max($yearCandidates) + 1;
                $query->where('cv.year_from', '<=', $maxY)
                      ->where(function ($sub) use ($minY) {
                          $sub->whereNull('cv.year_to')
                              ->orWhere('cv.year_to', '>=', $minY);
                      });
            }

            // Rule's own valid year bounds
            if ($rule->valid_from_year !== null) {
                $query->where('cv.year_from', '>=', (int) $rule->valid_from_year - 1);
            }
            if ($rule->valid_to_year !== null) {
                $query->where(function ($sub) use ($rule) {
                    $sub->whereNull('cv.year_to')
                        ->orWhere('cv.year_to', '<=', (int) $rule->valid_to_year + 1);
                });
            }

            // When a target year is known, sort by proximity to that year first so
            // the MAX_CANDS budget captures year-relevant rows across all models,
            // rather than only the numerically newest trims.
            $baseQuery = $query->select('cv.*')
                ->whereRaw('(cv.year_to IS NULL OR cv.year_from <= cv.year_to)'); // skip ETL-corrupted rows

            if ($bestYear !== null) {
                $rows = $baseQuery
                    ->orderByRaw('ABS(cv.year_from - ?)', [$bestYear])
                    ->orderByDesc('cv.year_from')
                    ->limit(self::MAX_CANDS)
                    ->get();
            } else {
                $rows = $baseQuery
                    ->orderByDesc('cv.year_from')
                    ->limit(self::MAX_CANDS)
                    ->get();
            }

            foreach ($rows as $row) {
                $vid = (int) $row->id;
                if (isset($seen[$vid])) {
                    continue;
                }
                $seen[$vid] = true;

                $score = $this->score($rule, $row, $yearCandidates, $bestYear, $hints, $region, $vdsTokens);

                $candidates[] = array_merge(
                    $this->candidateShape($row),
                    [
                        'confidence'       => round($score, 4),
                        '_rule_vehicle_id' => $rule->vehicle_id,
                    ]
                );
            }
        }

        // ── VDS supplement query ──────────────────────────────────────────────
        // When VDS tokens identify a specific model, the main loop's MAX_CANDS
        // budget may not fetch those rows (e.g. 398 VW models tied at a single
        // year means only the first N rows by rowid are returned). Run a
        // targeted supplement query for each VDS-hinted model to guarantee
        // those candidates enter the scoring pool.
        if (! empty($vdsTokens) && $rules->isNotEmpty()) {
            $primaryRule     = $rules->first();
            $primaryMakeSlug = $this->toSlug((string) ($primaryRule->make_name ?? ''));

            foreach ($this->resolveVdsModelHints($vdsTokens) as $hint) {
                if ($hint['make_slug'] !== $primaryMakeSlug) {
                    continue;   // Only supplement for the current rule's make
                }

                $suppQ = DB::connection(self::CONN)
                    ->table('catalog_vehicle as cv')
                    ->where('cv.status', 'ACTIVE')
                    ->where('cv.make_slug', $hint['make_slug'])
                    ->where('cv.model_slug', $hint['model_slug'])
                    ->whereRaw('(cv.year_to IS NULL OR cv.year_from <= cv.year_to)');

                if (! empty($yearCandidates)) {
                    $minY = min($yearCandidates) - 1;
                    $maxY = max($yearCandidates) + 1;
                    $suppQ->where('cv.year_from', '<=', $maxY)
                          ->where(function ($sub) use ($minY) {
                              $sub->whereNull('cv.year_to')
                                  ->orWhere('cv.year_to', '>=', $minY);
                          });
                }

                if ($bestYear !== null) {
                    $suppQ->orderByRaw('ABS(cv.year_from - ?)', [$bestYear]);
                } else {
                    $suppQ->orderByDesc('cv.year_from');
                }

                foreach ($suppQ->select('cv.*')->limit(20)->get() as $row) {
                    $vid = (int) $row->id;
                    if (isset($seen[$vid])) {
                        continue;
                    }
                    $seen[$vid] = true;

                    $score = $this->score(
                        $primaryRule, $row, $yearCandidates, $bestYear, $hints, $region, $vdsTokens
                    );
                    $candidates[] = array_merge(
                        $this->candidateShape($row),
                        [
                            'confidence'       => round($score, 4),
                            '_rule_vehicle_id' => $primaryRule->vehicle_id,
                        ]
                    );
                }
            }
        }
        usort($candidates, function ($a, $b) {
            if ($b['confidence'] !== $a['confidence']) {
                return $b['confidence'] <=> $a['confidence'];
            }
            if ($b['year_from'] !== $a['year_from']) {
                return $b['year_from'] <=> $a['year_from'];
            }
            // Prefer candidates with fewer UNKNOWN attribute values
            $unknownsA = (int) ($a['fuel_type'] === 'UNKNOWN')
                       + (int) ($a['drivetrain'] === 'UNKNOWN')
                       + (int) ($a['transmission_type'] === 'UNKNOWN');
            $unknownsB = (int) ($b['fuel_type'] === 'UNKNOWN')
                       + (int) ($b['drivetrain'] === 'UNKNOWN')
                       + (int) ($b['transmission_type'] === 'UNKNOWN');
            return $unknownsA <=> $unknownsB;
        });

        return $this->diversify(array_values($candidates));
    }

    private function score(
        object $rule,
        object $row,
        array  $yearCandidates,
        ?int   $bestYear,
        array  $hints,
        string $region = 'GLOBAL',
        array  $vdsTokens = [],
    ): float {
        $s = 0.0;

        // ── Component 1: WMI base + rule quality (0.30 + 0 to 0.10) ──────────
        // Every match starts at 0.30 (confirmed WMI match).
        // confidence_weight [0.0–1.0] reflects the rule's OEM data quality.
        $s += 0.30;
        $s += 0.10 * (float) $rule->confidence_weight;

        // ── Component 2: Year proximity (−0.10 to +0.25) ─────────────────────
        // When a single bestYear is known, apply a graded distance score:
        //   in range        → +0.25   (VIN year within production window)
        //   dist = 1 year   → +0.10
        //   dist = 2 years  → +0.05
        //   dist > 2 years  → −0.10  (explicit penalty; avoids year-drift winners)
        //
        // When bestYear is null (ambiguous year code), fall back to the old
        // binary check across all yearCandidates — no penalty applied.
        $yFrom = (int) $row->year_from;
        $yTo   = $row->year_to !== null ? (int) $row->year_to : 9999;

        if ($bestYear !== null) {
            if ($bestYear >= $yFrom && $bestYear <= $yTo) {
                $s += 0.25;
            } else {
                $dist = min(abs($bestYear - $yFrom), abs($bestYear - $yTo));
                if ($dist === 1) {
                    $s += 0.10;
                } elseif ($dist === 2) {
                    $s += 0.05;
                } else {
                    $s -= 0.10;
                }
            }
        } else {
            // No single reference year — binary in-range check against all candidates
            foreach ($yearCandidates as $y) {
                if ($y >= $yFrom && $y <= $yTo) {
                    $s += 0.25;
                    break;
                }
            }
        }

        // ── Component 3: Direct vehicle_id pin in rule (0.20) ─────────────────
        // Rule explicitly pins to a single catalog variant — highest-confidence signal.
        if ($rule->vehicle_id !== null && (int) $rule->vehicle_id === (int) $row->id) {
            $s += 0.20;
        }

        // ── Component 4: Caller hints (each max 0.05 / 0.03 / 0.03 / 0.02) ───
        // Hints are optional attributes the caller passes (fuel, body, drivetrain,
        // transmission) which narrowed the decode to a specific variant sub-type.

        // Fuel type match (0.05) — strong discriminator for hybrid vs ICE
        if (! empty($hints['fuel_type']) && strtoupper((string) $row->fuel_type) === strtoupper($hints['fuel_type'])) {
            $s += 0.05;
        }

        // Body type match (0.05) — e.g. estate vs hatchback from the same model
        if (! empty($hints['body_type']) && strtoupper((string) $row->body_type) === strtoupper($hints['body_type'])) {
            $s += 0.05;
        }

        // Drivetrain match (0.03) — e.g. quattro AWD vs FWD; treat 4X4 as AWD-equivalent
        if (! empty($hints['drivetrain'])) {
            $rowDt  = strtoupper((string) $row->drivetrain);
            $hintDt = strtoupper($hints['drivetrain']);
            $drivetrainMatch = $rowDt === $hintDt
                || ($rowDt === '4X4' && $hintDt === 'AWD')
                || ($rowDt === 'AWD' && $hintDt === '4X4');
            if ($drivetrainMatch) {
                $s += 0.03;
            }
        }

        // Transmission type match (0.03) — e.g. DCT / manual discriminator
        if (! empty($hints['transmission_type']) && strtoupper((string) $row->transmission_type) === strtoupper($hints['transmission_type'])) {
            $s += 0.03;
        }

        // ── Component 5: Region match (0.02) ─────────────────────────────────
        // Prefer catalog variants whose market_region matches the decode request
        // region. GLOBAL rows are market-neutral and do not lose points.
        $candidateRegion = strtoupper((string) ($row->market_region ?? 'GLOBAL'));
        if ($region !== 'GLOBAL' && $candidateRegion === $region) {
            $s += 0.02;
        }

        // ── Component 6: Rule model slug alignment (0.02) ────────────────────
        // If the rule specifies a model, confirm the candidate's slug matches.
        if ($rule->model_name !== null && $this->toSlug($rule->model_name) === (string) $row->model_slug) {
            $s += 0.02;
        }

        // ── Component 7: VDS platform/generation code match (0.00 to 0.20) ──
        // Applied when meaningful VDS tokens were extracted (non-filler chars).
        // Rewards candidates whose generation/model matches a known OEM code.
        $s += $this->vdsPatternBoost($vdsTokens, $row);

        // Score is clamped [0.0, 1.0]. Floor prevents negative confidence values
        // from reaching the API response (penalty candidates simply score 0).
        return max(0.0, min(1.0, $s));
    }

    private function resolveStatus(float $score, mixed $ruleVehicleId, float $secondScore = 0.0): string
    {
        if ($score >= 0.85 && $ruleVehicleId !== null) {
            return 'exact';
        }
        if ($score >= 0.65) {
            return 'high_confidence';
        }
        // Strong heuristic: best score ≥ 0.60 AND clearly separated from runner-up
        if ($score >= 0.60 && ($score - $secondScore) >= 0.08) {
            return 'high_confidence';
        }
        return 'candidates';
    }

    /**
     * WMI-only fallback: query catalog_vehicle for a known make + year window.
     *
     * Used when vin_pattern_rule has no matching row but WMI_MAKE resolves the
     * manufacturer. Candidates are scored with fallbackScore(), which hard-caps
     * at 0.60 — so status is always 'candidates', never high_confidence/exact.
     *
     * @return list<array<string, mixed>>
     */
    private function fallbackCandidates(
        string  $makeName,
        array   $yearCandidates,
        ?int    $bestYear,
        array   $hints,
        string  $region = 'GLOBAL',
        array   $vdsTokens = [],
    ): array {
        $makeSlug = $this->toSlug($makeName);

        $query = DB::connection(self::CONN)
            ->table('catalog_vehicle as cv')
            ->where('cv.status', 'ACTIVE')
            ->where('cv.make_slug', $makeSlug);

        // Year window — ±2 yr tolerance to absorb model-year ambiguity
        if (! empty($yearCandidates)) {
            $minY = min($yearCandidates) - 2;
            $maxY = max($yearCandidates) + 2;
            $query->where('cv.year_from', '<=', $maxY)
                  ->where(function ($sub) use ($minY) {
                      $sub->whereNull('cv.year_to')
                          ->orWhere('cv.year_to', '>=', $minY);
                  });
        }

        $rows = $query->select('cv.*')
            ->whereRaw('(cv.year_to IS NULL OR cv.year_from <= cv.year_to)') // skip ETL-corrupted rows
            ->orderByDesc('cv.year_from')
            ->limit(self::MAX_CANDS)
            ->get();

        $candidates = [];
        foreach ($rows as $row) {
            $score        = $this->fallbackScore($row, $yearCandidates, $bestYear, $hints, $region, $vdsTokens);
            $candidates[] = array_merge(
                $this->candidateShape($row),
                [
                    'confidence'       => round($score, 4),
                    '_rule_vehicle_id' => null,   // no rule pin — WMI fallback only
                ]
            );
        }

        usort($candidates, function ($a, $b) {
            if ($b['confidence'] !== $a['confidence']) {
                return $b['confidence'] <=> $a['confidence'];
            }
            if ($b['year_from'] !== $a['year_from']) {
                return $b['year_from'] <=> $a['year_from'];
            }
            // Prefer candidates with fewer UNKNOWN attribute values
            $unknownsA = (int) ($a['fuel_type'] === 'UNKNOWN')
                       + (int) ($a['drivetrain'] === 'UNKNOWN')
                       + (int) ($a['transmission_type'] === 'UNKNOWN');
            $unknownsB = (int) ($b['fuel_type'] === 'UNKNOWN')
                       + (int) ($b['drivetrain'] === 'UNKNOWN')
                       + (int) ($b['transmission_type'] === 'UNKNOWN');
            return $unknownsA <=> $unknownsB;
        });

        return $this->diversify(array_values($candidates));
    }

    /**
     * Score a catalog row against WMI-only decode signals (no verified rule).
     *
     * Hard-capped at 0.60 — prevents high_confidence/exact status from a pure
     * WMI + catalog lookup that has no OEM rule backing.
     *
     * Component breakdown (max raw ≤ 0.60):
     *   Year proximity   0.30 (exact in range) | 0.15 (±2 yr) | 0.08 (±5 yr)
     *   Fuel hint        0.10
     *   Body hint        0.08
     *   Drivetrain hint  0.04
     *   Transmission     0.03
     *   Region match     0.05
     *   ─────────────────────
     *   Cap              0.60
     */
    private function fallbackScore(
        object $row,
        array  $yearCandidates,
        ?int   $bestYear,
        array  $hints,
        string $region = 'GLOBAL',
        array  $vdsTokens = [],
    ): float {
        $s = 0.0;

        $yFrom = (int) $row->year_from;
        $yTo   = $row->year_to !== null ? (int) $row->year_to : 9999;

        // ── Year proximity ────────────────────────────────────────────────────
        $refYear = $bestYear ?? (! empty($yearCandidates) ? max($yearCandidates) : null);
        if ($refYear !== null) {
            if ($refYear >= $yFrom && $refYear <= $yTo) {
                $s += 0.30;   // year falls within production window
            } else {
                $diff = min(abs($refYear - $yFrom), abs($refYear - $yTo));
                if ($diff <= 2) {
                    $s += 0.15;   // within 2 years of range boundary
                } elseif ($diff <= 5) {
                    $s += 0.08;   // within 5 years — loose signal
                }
            }
        }

        // ── Caller hints ──────────────────────────────────────────────────────
        if (! empty($hints['fuel_type']) && strtoupper((string) $row->fuel_type) === strtoupper($hints['fuel_type'])) {
            $s += 0.10;
        }
        if (! empty($hints['body_type']) && strtoupper((string) $row->body_type) === strtoupper($hints['body_type'])) {
            $s += 0.08;
        }
        if (! empty($hints['drivetrain'])) {
            $rowDt  = strtoupper((string) $row->drivetrain);
            $hintDt = strtoupper($hints['drivetrain']);
            $drivetrainMatch = $rowDt === $hintDt
                || ($rowDt === '4X4' && $hintDt === 'AWD')
                || ($rowDt === 'AWD' && $hintDt === '4X4');
            if ($drivetrainMatch) {
                $s += 0.04;
            }
        }
        if (! empty($hints['transmission_type']) && strtoupper((string) $row->transmission_type) === strtoupper($hints['transmission_type'])) {
            $s += 0.03;
        }

        // ── Region preference ─────────────────────────────────────────────────
        $candidateRegion = strtoupper((string) ($row->market_region ?? 'GLOBAL'));
        if ($region !== 'GLOBAL' && $candidateRegion === $region) {
            $s += 0.05;
        }

        // ── VDS platform/generation code match ────────────────────────────────
        $s += $this->vdsPatternBoost($vdsTokens, $row);

        // Honest cap: WMI-only decode cannot claim high-confidence or exact
        return min(0.60, $s);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Response assembly + cache
    // ─────────────────────────────────────────────────────────────────────────

    /** Build final result, persist to cache, and return. */
    private function finalise(
        string  $vin,
        string  $region,
        string  $wmi,
        string  $yearCode,
        array   $yearCandidates,
        ?int    $bestYear,
        string  $plantCode,
        string  $serial,
        bool    $checksumValid,
        ?string $regionGuess,
        ?string $makeName,
        ?array  $bestMatch,
        array   $candidates,
        string  $status,
        bool    $wmiRuleMatched,
        ?string $ruleSource,
        bool    $weakVin = false,
    ): array {
        $bestShape = $bestMatch !== null
            ? array_merge($this->publicCandidate($bestMatch), ['confidence' => $bestMatch['confidence']])
            : null;

        $topCandidates = array_map(
            fn ($c) => array_merge($this->publicCandidate($c), ['confidence' => $c['confidence']]),
            array_slice($candidates, 0, 5)
        );

        $data = [
            'input' => [
                'vin'    => $vin,
                'region' => $region,
            ],
            'decoded' => [
                'wmi'             => $wmi,
                'make'            => $makeName,
                'region_guess'    => $regionGuess,
                'year_code'       => $yearCode,
                'year_candidates' => $yearCandidates,
                'year'            => $bestYear,
                'plant_code'      => $plantCode,
                'serial'          => $serial,
            ],
            'best_match' => $bestShape,
            'candidates' => $topCandidates,
            'meta' => [
                'status'           => $status,
                'cached'           => false,
                'decode_region'    => $region,
                'wmi_rule_matched' => $wmiRuleMatched,
                'rule_source'      => $ruleSource,
                'checksum_valid'   => $checksumValid,
                'weak_vin'         => $weakVin,
            ],
        ];

        // 7. Persist
        $this->writeCache(
            vin: $vin,
            checksumValid: $checksumValid,
            regionGuess: $regionGuess ?? 'GLOBAL',
            bestVehicleId: $bestMatch['vehicle_id'] ?? null,
            bestScore: $bestMatch['confidence'] ?? 0.0,
            status: strtoupper($status),
            topCandidates: $topCandidates,
            decodedData: $data,
        );

        return ['data' => $data];
    }

    /** Public-facing candidate shape (strips internal scoring keys). */
    private function publicCandidate(array $c): array
    {
        return [
            'vehicle_id'        => $c['vehicle_id'],
            'make'              => $c['make'],
            'make_slug'         => $c['make_slug'],
            'model'             => $c['model'],
            'model_slug'        => $c['model_slug'],
            'generation'        => $c['generation'],
            'variant'           => $c['variant'],
            'year_from'         => $c['year_from'],
            'year_to'           => $c['year_to'],
            'fuel_type'         => $c['fuel_type'],
            'body_type'         => $c['body_type'],
            'drivetrain'        => $c['drivetrain'],
            'transmission_type' => $c['transmission_type'],
        ];
    }

    /** Row → internal candidate array (includes all fields needed for scoring). */
    private function candidateShape(object $row): array
    {
        return [
            'vehicle_id'        => (int) $row->id,
            'make'              => $row->make_name,
            'make_slug'         => $row->make_slug,
            'model'             => $row->model_name,
            'model_slug'        => $row->model_slug,
            'generation'        => $row->generation_name,
            'variant'           => $row->variant_name,
            'year_from'         => (int) $row->year_from,
            'year_to'           => $row->year_to !== null ? (int) $row->year_to : null,
            'fuel_type'         => $row->fuel_type,
            'body_type'         => $row->body_type,
            'drivetrain'        => $row->drivetrain,
            'transmission_type' => $row->transmission_type,
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────

    private function readCache(string $vin): ?array
    {
        $row = DB::connection(self::CONN)
            ->table('vin_decode_cache')
            ->where('vin', $vin)
            ->where('expires_at', '>', now()->toDateTimeString())
            ->first();

        if ($row === null) {
            return null;
        }

        $data = json_decode((string) $row->decoded_json, true);
        return is_array($data) ? ['data' => $data] : null;
    }

    private function writeCache(
        string  $vin,
        bool    $checksumValid,
        string  $regionGuess,
        ?int    $bestVehicleId,
        float   $bestScore,
        string  $status,
        array   $topCandidates,
        array   $decodedData,
    ): void {
        $now       = now()->toDateTimeString();
        $expiresAt = now()->addDays(self::CACHE_DAYS)->toDateTimeString();

        $payload = [
            'checksum_valid'      => $checksumValid ? 1 : 0,
            'region_guess'        => $regionGuess,
            'best_vehicle_id'     => $bestVehicleId,
            'best_score'          => $bestScore,
            'status'              => $status,
            'top_candidates_json' => json_encode($topCandidates),
            'decoded_json'        => json_encode($decodedData),
            'expires_at'          => $expiresAt,
            'updated_at'          => $now,
        ];

        $conn  = DB::connection(self::CONN);
        $exists = $conn->table('vin_decode_cache')->where('vin', $vin)->exists();

        if ($exists) {
            // Do NOT update created_at — preserve the original insert timestamp.
            $conn->table('vin_decode_cache')->where('vin', $vin)->update($payload);
        } else {
            $conn->table('vin_decode_cache')->insert(
                array_merge($payload, ['vin' => $vin, 'created_at' => $now])
            );
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Utility helpers
    // ─────────────────────────────────────────────────────────────────────────

    private function pickBestYear(array $yearCandidates, ?int $modelYearOverride): ?int
    {
        if (empty($yearCandidates)) {
            return null;
        }

        if ($modelYearOverride !== null) {
            $best     = null;
            $bestDiff = PHP_INT_MAX;
            foreach ($yearCandidates as $y) {
                $diff = abs($y - $modelYearOverride);
                if ($diff < $bestDiff) {
                    $bestDiff = $diff;
                    $best     = $y;
                }
            }
            return $best;
        }

        // Return the most recent candidate not more than 1 year in the future
        $cutoff = (int) date('Y') + 1;
        $best   = null;
        foreach ($yearCandidates as $y) {
            if ($y <= $cutoff && ($best === null || $y > $best)) {
                $best = $y;
            }
        }
        return $best;
    }

    private function verifyChecksum(string $vin): bool
    {
        $sum = 0;
        for ($i = 0; $i < 17; $i++) {
            $ch    = $vin[$i];
            $val   = is_numeric($ch)
                ? (int) $ch
                : (self::TRANSLIT[$ch] ?? 0);
            $sum  += $val * self::WEIGHTS[$i];
        }
        $remainder = $sum % 11;
        $expected  = $remainder === 10 ? 'X' : (string) $remainder;
        return strtoupper($vin[8]) === $expected;
    }

    /**
     * Extract meaningful platform/generation tokens from the VDS segment
     * (VIN positions 4–9, indices 3–8).
     *
     * European manufacturers fill positions 4–6 with "ZZZ" when the VIN is
     * anonymised or shared internally.  This method strips those filler runs
     * and returns the residual alpha-numeric tokens (≥2 chars) that carry
     * actual model/platform information.
     *
     * Examples:
     *   "ZZZ6RZ" → ["6R"]   (VW Polo 6R)
     *   "8KJMCA" → ["8K"]   (Audi A4 B8)
     *   "E90000" → ["E90"]  (BMW 3 Series E90)
     *
     * @return list<string>  Upper-case tokens, ≥2 chars each
     */
    private function extractVdsTokens(string $vin): array
    {
        $vds = strtoupper(substr($vin, 3, 6));

        // Strip runs of 3+ identical characters (ZZZ, 000, etc.)
        $stripped = preg_replace('/(.)\1{2,}/', '', $vds) ?? $vds;

        // Trim common single-character filler padding from both ends
        $stripped = trim($stripped, 'Z0');

        if (strlen($stripped) < 2) {
            return [];
        }

        // Extract each contiguous alphanumeric run of ≥2 characters
        preg_match_all('/[A-Z0-9]{2,}/', $stripped, $m);
        return array_values($m[0] ?? []);
    }

    /**
     * Resolve VDS tokens to make+model hints via VDS_GENERATION_MAP.
     *
     * Used by gatherCandidates() to build a targeted supplement query that
     * ensures model candidates identified by VDS codes are always in the
     * scoring pool, regardless of the main MAX_CANDS ordering.
     *
     * @param  list<string>  $tokens  Output of extractVdsTokens()
     * @return list<array{make_slug: string, model_slug: string}>
     */
    private function resolveVdsModelHints(array $tokens): array
    {
        $hints  = [];
        $dedupe = [];
        foreach ($tokens as $token) {
            $entry = self::VDS_GENERATION_MAP[$token] ?? null;
            if ($entry === null) {
                continue;
            }
            $key = $entry['make_slug'] . '|' . $entry['model_slug'];
            if (! isset($dedupe[$key])) {
                $hints[]      = $entry;
                $dedupe[$key] = true;
            }
        }
        return $hints;
    }

    /**
     * Score boost for VDS platform/generation code match (0.00 – 0.20).
     *
     * Two complementary signals:
     *   a) Dictionary match: token resolves to make+model in VDS_GENERATION_MAP
     *      AND the candidate's make+model match that hint → +0.20.
     *   b) Generic slug match: token (≥2 chars) appears as a substring in the
     *      candidate's generation_slug or generation_name → +0.10 (≥3 chars)
     *      or +0.07 (exactly 2 chars, more prone to accidental matches).
     *
     * The two signals are OR-ed: only the higher value is applied per token.
     * Dictionary match always dominates when both fire for the same token.
     *
     * @param  list<string>  $tokens  Output of extractVdsTokens()
     */
    private function vdsPatternBoost(array $tokens, object $row): float
    {
        if (empty($tokens)) {
            return 0.0;
        }

        $rowMake = strtolower((string) ($row->make_slug ?? ''));
        $rowModel = strtolower((string) ($row->model_slug ?? ''));
        $rowGen   = strtolower((string) ($row->generation_slug ?? ''));
        $rowGenName = strtolower((string) ($row->generation_name ?? ''));

        $best = 0.0;
        foreach ($tokens as $token) {
            $tl = strtolower($token);

            // a) Dictionary lookup
            $entry = self::VDS_GENERATION_MAP[$token] ?? null;
            if ($entry !== null
                && $entry['make_slug'] === $rowMake
                && $entry['model_slug'] === $rowModel
            ) {
                $best = max($best, 0.20);
                continue;  // Already at max for this token — no need to check slug
            }

            // b) Substring match in generation_slug / generation_name
            if (strlen($token) >= 2
                && (str_contains($rowGen, $tl) || str_contains($rowGenName, $tl))
            ) {
                $slugBoost = strlen($token) >= 3 ? 0.10 : 0.07;
                $best = max($best, $slugBoost);
            }
        }
        return $best;
    }

    /**
     * Detect low-information / anonymised VINs that lack model-level data.
     *
     * European manufacturers anonymise VINs by replacing the VDS (positions 4–8)
     * with ZZZ or other repeated filler characters.  The canonical pattern is
     * three consecutive identical characters starting at position 4 (index 3).
     * These VINs can only resolve make + approximate year — never a specific trim.
     */
    private function isWeakVin(string $vin): bool
    {
        // Canonical European masked pattern: ZZZ at positions 4–6 (indices 3–5)
        if (substr($vin, 3, 3) === 'ZZZ') {
            return true;
        }
        // Any 3+ run of identical characters in the VDS zone (indices 3–7)
        return (bool) preg_match('/(.)\1{2,}/', substr($vin, 3, 5));
    }

    /**
     * Cap the candidates-per-(model, generation) cluster before returning the
     * top-5 to callers.
     *
     * Without this, a single trim cluster (e.g. five variants of the same Beetle
     * generation) occupies all five candidate slots whenever WMI + year alone
     * cannot discriminate between models.  Remaining slots are top-filled from
     * the next-best candidates in confidence order after the cluster cap.
     *
     * @param  list<array<string, mixed>>  $sorted  Confidence-desc sorted candidates
     * @return list<array<string, mixed>>
     */
    private function diversify(array $sorted, int $maxPerCluster = 2, int $total = 5): array
    {
        $clusterCount = [];
        $included     = [];   // vehicle_id → true
        $result       = [];

        foreach ($sorted as $c) {
            $cluster = ($c['model_slug'] ?? '') . '||' . ($c['generation'] ?? '');
            $filled  = $clusterCount[$cluster] ?? 0;

            if ($filled < $maxPerCluster) {
                $result[]                    = $c;
                $included[$c['vehicle_id']] = true;
                $clusterCount[$cluster]      = $filled + 1;
            }

            if (count($result) >= $total) {
                break;
            }
        }

        // Top-up: diversity left fewer than $total — fill with next-best unclaimed candidates
        if (count($result) < $total) {
            foreach ($sorted as $c) {
                if (! isset($included[$c['vehicle_id']])) {
                    $result[] = $c;
                    if (count($result) >= $total) {
                        break;
                    }
                }
            }
        }

        return $result;
    }

    private function toSlug(string $value): string
    {
        $s = strtolower(trim($value));
        $s = preg_replace('/[\s_]+/', '-', $s) ?? $s;
        $s = preg_replace('/[^a-z0-9\-]/', '', $s) ?? $s;
        $s = preg_replace('/-{2,}/', '-', $s) ?? $s;
        return trim($s, '-');
    }
}
