<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the `manufacturer_make_alias` table in vehicles.sqlite.
 *
 * This table is used by the legacy VinService / LocalVinLookupService to map
 * raw NHTSA manufacturer names (e.g. "HYUNDAI MOTOR CO") to the canonical
 * make_name values stored in catalog_vehicle (e.g. "Hyundai").
 *
 * NOTE: CatalogVinService — the only active VIN service — does NOT query this
 * table. It uses the static WMI_MAKE constant for make resolution. These seeds
 * are provided to correct the alias table should the legacy services ever be
 * reactivated, and to satisfy the seeding requirement from the reliability pass.
 *
 * Run with: php artisan db:seed --class=ManufacturerMakeAliasSeeder
 */
class ManufacturerMakeAliasSeeder extends Seeder
{
    /**
     * Raw NHTSA manufacturer_name → canonical make_name mappings.
     *
     * Each entry is upserted (insert or ignore) to be idempotent.
     */
    private const ALIASES = [
        ['manufacturer_name' => 'HYUNDAI MOTOR CO',              'make_name' => 'Hyundai'],
        ['manufacturer_name' => 'HYUNDAI MOTOR COMPANY',         'make_name' => 'Hyundai'],
        ['manufacturer_name' => 'KIA CORPORATION',               'make_name' => 'Kia'],
        ['manufacturer_name' => 'FORD MOTOR COMPANY',            'make_name' => 'Ford'],
        ['manufacturer_name' => 'TESLA, INC.',                   'make_name' => 'Tesla'],
        ['manufacturer_name' => 'AUTOMOBILI LAMBORGHINI SPA',    'make_name' => 'Lamborghini'],
        ['manufacturer_name' => 'Mercedes-Benz Cars',            'make_name' => 'Mercedes Benz'],
        ['manufacturer_name' => 'VOLKSWAGEN AG',                 'make_name' => 'Volkswagen'],
        ['manufacturer_name' => 'VOLKSWAGEN GROUP OF AMERICA',   'make_name' => 'Volkswagen'],
        ['manufacturer_name' => 'BMW AG',                        'make_name' => 'BMW'],
        ['manufacturer_name' => 'BAYERISCHE MOTOREN WERKE AG',   'make_name' => 'BMW'],
        ['manufacturer_name' => 'AUDI AG',                       'make_name' => 'Audi'],
        ['manufacturer_name' => 'TOYOTA MOTOR CORPORATION',      'make_name' => 'Toyota'],
        ['manufacturer_name' => 'HONDA MOTOR CO., LTD.',         'make_name' => 'Honda'],
        ['manufacturer_name' => 'NISSAN MOTOR CO., LTD.',        'make_name' => 'Nissan'],
        ['manufacturer_name' => 'RENAULT S.A.S.',                'make_name' => 'Renault'],
        ['manufacturer_name' => 'PEUGEOT',                       'make_name' => 'Peugeot'],
        ['manufacturer_name' => 'CITROEN',                       'make_name' => 'Citroen'],
        ['manufacturer_name' => 'SKODA AUTO A.S.',               'make_name' => 'Skoda'],
        ['manufacturer_name' => 'SEAT S.A.',                     'make_name' => 'Seat'],
    ];

    public function run(): void
    {
        $conn = DB::connection('vehicles_sqlite');

        foreach (self::ALIASES as $alias) {
            // Idempotent: skip if this manufacturer_name already has a mapping
            $exists = $conn->table('manufacturer_make_alias')
                ->where('manufacturer_name', $alias['manufacturer_name'])
                ->exists();

            if (! $exists) {
                $conn->table('manufacturer_make_alias')->insert($alias);
            }
        }

        $this->command->info('ManufacturerMakeAliasSeeder: ' . count(self::ALIASES) . ' aliases upserted.');
    }
}
