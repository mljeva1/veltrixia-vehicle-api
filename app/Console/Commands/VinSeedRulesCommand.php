<?php

namespace App\Console\Commands;

use App\Services\CatalogVinService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Bootstraps vin_pattern_rule from WMI_MAKE + catalog_vehicle.
 *
 * Inserts one low-confidence GLOBAL rule per unique WMI in WMI_MAKE,
 * narrowed by the make's actual year range in the catalog.
 *
 * These are seed rules only (confidence_weight=0.4, rule_source=AUTO_WMI,
 * sample_size=0). They will never trigger high_confidence or exact status —
 * that requires verified OEM rules (confidence_weight ≥ 0.55 or a vehicle_id
 * pin).
 *
 * Usage:
 *   php artisan vin:seed-rules              # insert missing rules
 *   php artisan vin:seed-rules --dry-run    # preview without writing
 *   php artisan vin:seed-rules --force      # re-insert even if rule exists
 */
class VinSeedRulesCommand extends Command
{
    protected $signature = 'vin:seed-rules
                            {--dry-run  : Preview changes without touching the database}
                            {--force    : Overwrite existing AUTO_WMI rules}';

    protected $description = 'Seed vin_pattern_rule from WMI_MAKE static map + catalog year ranges';

    private const CONN            = 'vehicles_sqlite';
    private const CONFIDENCE      = 0.4;
    private const RULE_SOURCE     = 'HEURISTIC';
    private const SAMPLE_SIZE     = 0;

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $force  = (bool) $this->option('force');

        $wmiMap  = CatalogVinService::WMI_MAKE;
        $now     = now()->toDateTimeString();

        // Deduplicate: multiple WMIs can map to the same make. We track which
        // WMIs we've already queued so no wmi appears more than once.
        $inserted = 0;
        $skipped  = 0;
        $missing  = 0;   // WMI's make has no catalog rows

        $rows = [];   // batch for table display

        foreach ($wmiMap as $wmi => $makeName) {
            $makeSlug = $this->toSlug($makeName);

            // Determine if a rule for this WMI already exists
            $existing = DB::connection(self::CONN)
                ->table('vin_pattern_rule')
                ->where('wmi', $wmi)
                ->where('market_region', 'GLOBAL')
                ->exists();

            if ($existing && ! $force) {
                $skipped++;
                $rows[] = [$wmi, $makeName, '—', '—', 'SKIP (exists)'];
                continue;
            }

            // Determine year range from catalog
            $yearRange = DB::connection(self::CONN)
                ->table('catalog_vehicle')
                ->where('make_slug', $makeSlug)
                ->where('status', 'ACTIVE')
                ->selectRaw('MIN(year_from) as min_year, MAX(COALESCE(year_to, year_from)) as max_year')
                ->first();

            if ($yearRange === null || $yearRange->min_year === null) {
                $missing++;
                $rows[] = [$wmi, $makeName, '—', '—', 'SKIP (no catalog rows)'];
                continue;
            }

            $minYear = (int) $yearRange->min_year;
            $maxYear = (int) $yearRange->max_year;

            if (! $dryRun) {
                if ($existing && $force) {
                    DB::connection(self::CONN)
                        ->table('vin_pattern_rule')
                        ->where('wmi', $wmi)
                        ->where('market_region', 'GLOBAL')
                        ->where('rule_source', self::RULE_SOURCE)
                        ->update([
                            'make_name'         => $makeName,
                            'valid_from_year'   => $minYear,
                            'valid_to_year'     => $maxYear,
                            'confidence_weight' => self::CONFIDENCE,
                            'sample_size'       => self::SAMPLE_SIZE,
                            'updated_at'        => $now,
                        ]);
                } else {
                    DB::connection(self::CONN)
                        ->table('vin_pattern_rule')
                        ->insert([
                            'market_region'     => 'GLOBAL',
                            'wmi'               => $wmi,
                            'vds_pattern'       => null,
                            'vis_pattern'       => null,
                            'year_code'         => null,
                            'plant_code'        => null,
                            'vehicle_id'        => null,
                            'make_name'         => $makeName,
                            'model_name'        => null,
                            'generation_name'   => null,
                            'body_type'         => null,
                            'fuel_type'         => null,
                            'drivetrain'        => null,
                            'engine_code'       => null,
                            'engine_family'     => null,
                            'transmission_type' => null,
                            'transmission_gears'=> null,
                            'valid_from_year'   => $minYear,
                            'valid_to_year'     => $maxYear,
                            'confidence_weight' => self::CONFIDENCE,
                            'rule_source'       => self::RULE_SOURCE,
                            'sample_size'       => self::SAMPLE_SIZE,
                            'last_verified_at'  => null,
                            'created_at'        => $now,
                            'updated_at'        => $now,
                        ]);
                }
            }

            $inserted++;
            $action = $dryRun ? 'DRY RUN' : ($existing ? 'UPDATED' : 'INSERTED');
            $rows[] = [$wmi, $makeName, (string) $minYear, (string) $maxYear, $action];
        }

        $this->table(
            ['WMI', 'Make', 'Year from', 'Year to', 'Action'],
            $rows
        );

        $prefix = $dryRun ? '[DRY RUN] ' : '';
        $this->info("{$prefix}Done. Inserted/updated: {$inserted} | Skipped (exists): {$skipped} | Skipped (no catalog): {$missing}");

        return self::SUCCESS;
    }

    /** Mirror of CatalogVinService::toSlug() for standalone use. */
    private function toSlug(string $value): string
    {
        $s = strtolower(trim($value));
        $s = preg_replace('/[\s_]+/', '-', $s) ?? $s;
        $s = preg_replace('/[^a-z0-9\-]/', '', $s) ?? $s;
        $s = preg_replace('/-{2,}/', '-', $s) ?? $s;
        return trim($s, '-');
    }
}
