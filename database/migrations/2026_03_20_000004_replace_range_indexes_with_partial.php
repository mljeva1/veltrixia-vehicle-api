<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Replace the plain (non-partial) power_hp and displacement_cc indexes
     * with partial equivalents that include the ETL-guard condition.
     *
     * Problem: plain single-column indexes on power_hp / displacement_cc
     * require SQLite to re-read each matching table row to evaluate
     *   (year_to IS NULL OR year_from <= year_to)
     * which is applied in every query against these fields.
     * With 32 K rows matching a typical power range, that is 32 K random
     * table accesses — ~78 ms on the dev SQLite file.
     *
     * Fix: partial indexes with the same WHERE clause.  The index now only
     * contains the 55 881 valid rows.  SQLite recognises that the WHERE
     * condition is already satisfied by the partial index and skips the
     * table lookup entirely, making COUNT(*) a pure index scan.
     *
     * Expected improvement: power_hp range COUNT ~78 ms → ~3–8 ms.
     */
    public function up(): void
    {
        $conn = DB::connection('vehicles_sqlite');

        // Drop the plain indexes created in the previous migration.
        $conn->statement('DROP INDEX IF EXISTS idx_catalog_vehicle_power_hp');
        $conn->statement('DROP INDEX IF EXISTS idx_catalog_vehicle_displacement');

        // Recreate as partial indexes (same WHERE as the ETL guard in
        // VehicleController: ->whereRaw('(cv.year_to IS NULL OR cv.year_from <= cv.year_to)'))
        $conn->statement(<<<'SQL'
            CREATE INDEX IF NOT EXISTS idx_catalog_vehicle_power_valid
            ON catalog_vehicle(power_hp)
            WHERE (year_to IS NULL OR year_from <= year_to)
        SQL);

        $conn->statement(<<<'SQL'
            CREATE INDEX IF NOT EXISTS idx_catalog_vehicle_displacement_valid
            ON catalog_vehicle(displacement_cc)
            WHERE (year_to IS NULL OR year_from <= year_to)
        SQL);
    }

    public function down(): void
    {
        $conn = DB::connection('vehicles_sqlite');

        $conn->statement('DROP INDEX IF EXISTS idx_catalog_vehicle_power_valid');
        $conn->statement('DROP INDEX IF EXISTS idx_catalog_vehicle_displacement_valid');

        // Restore the original plain indexes.
        $conn->statement('CREATE INDEX IF NOT EXISTS idx_catalog_vehicle_power_hp ON catalog_vehicle(power_hp)');
        $conn->statement('CREATE INDEX IF NOT EXISTS idx_catalog_vehicle_displacement ON catalog_vehicle(displacement_cc)');
    }
};
