<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Catalog vehicle performance indexes.
     *
     * All DDL runs against the vehicles_sqlite connection (main_new_v2.sqlite).
     *
     * Indexes added:
     *   1. idx_catalog_vehicle_browse_valid  — partial index on (year_from, id)
     *      WHERE (year_to IS NULL OR year_from <= year_to)
     *      Eliminates the SCAN + USE TEMP B-TREE FOR ORDER BY on unfiltered
     *      browse (otherwise ~8.7ms COUNT + ~30ms SELECT per page).
     *
     *   2. idx_catalog_vehicle_power_hp      — single-column on power_hp
     *      Enables index range scan for ?power_hp_min/max filters.
     *
     *   3. idx_catalog_vehicle_displacement  — single-column on displacement_cc
     *      Enables index range scan for ?displacement_min/max filters.
     */
    public function up(): void
    {
        $conn = DB::connection('vehicles_sqlite');

        // 1. Partial index for unfiltered-browse ORDER BY year_from DESC, id ASC.
        //    The WHERE clause mirrors the ETL-guard applied in VehicleController:
        //    ->whereRaw('(cv.year_to IS NULL OR cv.year_from <= cv.year_to)')
        //    SQLite will use this index for any query whose WHERE includes the same
        //    condition (or a superset of it).
        $conn->statement(<<<'SQL'
            CREATE INDEX IF NOT EXISTS idx_catalog_vehicle_browse_valid
            ON catalog_vehicle(year_from DESC, id ASC)
            WHERE (year_to IS NULL OR year_from <= year_to)
        SQL);

        // 2. Power range filter support.
        $conn->statement(<<<'SQL'
            CREATE INDEX IF NOT EXISTS idx_catalog_vehicle_power_hp
            ON catalog_vehicle(power_hp)
        SQL);

        // 3. Displacement range filter support.
        $conn->statement(<<<'SQL'
            CREATE INDEX IF NOT EXISTS idx_catalog_vehicle_displacement
            ON catalog_vehicle(displacement_cc)
        SQL);
    }

    public function down(): void
    {
        $conn = DB::connection('vehicles_sqlite');

        $conn->statement('DROP INDEX IF EXISTS idx_catalog_vehicle_browse_valid');
        $conn->statement('DROP INDEX IF EXISTS idx_catalog_vehicle_power_hp');
        $conn->statement('DROP INDEX IF EXISTS idx_catalog_vehicle_displacement');
    }
};
