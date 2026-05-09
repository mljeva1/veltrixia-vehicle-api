<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Plan;

class PlanSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // ── Free ─────────────────────────────────────────────────────────────
        Plan::updateOrCreate(
            ['code' => 'free'],
            [
                'name'                 => 'Free',
                'price_cents'          => 0,
                'req_per_min'          => 10,
                'req_per_period'       => 500,
                'vin_per_period'       => 50,
                'vin_req_per_min'      => 5,
                'vin_batch_enabled'    => false,
                'vin_extended_enabled' => false,
                'batch_decode_limit'   => 0,
                'max_api_keys'         => 1,
                'period_type'          => 'billing_period',
                'stripe_price_id'      => null,
                'stripe_product_id'    => null,
                'is_active'            => true,
            ]
        );

        // ── Basic ($29/mo) ───────────────────────────────────────────────────
        Plan::updateOrCreate(
            ['code' => 'basic'],
            [
                'name'                 => 'Basic',
                'price_cents'          => 2900,
                'req_per_min'          => 60,
                'req_per_period'       => 10_000,
                'vin_per_period'       => 1_000,
                'vin_req_per_min'      => 20,
                'vin_batch_enabled'    => false,
                'vin_extended_enabled' => false,
                'batch_decode_limit'   => 0,
                'max_api_keys'         => 2,
                'period_type'          => 'billing_period',
                'stripe_price_id'      => env('STRIPE_PRICE_BASIC'),
                'stripe_product_id'    => 'prod_U2qX6XsqG9MH1Y',
                'is_active'            => true,
            ]
        );

        // ── Pro ($59/mo) ─────────────────────────────────────────────────────
        Plan::updateOrCreate(
            ['code' => 'pro'],
            [
                'name'                 => 'Pro',
                'price_cents'          => 5900,
                'req_per_min'          => 300,
                'req_per_period'       => 100_000,
                'vin_per_period'       => 10_000,
                'vin_req_per_min'      => 60,
                'vin_batch_enabled'    => true,
                'vin_extended_enabled' => true,
                'batch_decode_limit'   => 50,
                'max_api_keys'         => 3,
                'period_type'          => 'billing_period',
                'stripe_price_id'      => env('STRIPE_PRICE_PRO'),
                'stripe_product_id'    => 'prod_U2qc8HcHFwB3Zb',
                'is_active'            => true,
            ]
        );

        // ── Premium ($99/mo) ─────────────────────────────────────────────────
        Plan::updateOrCreate(
            ['code' => 'biz'],
            [
                'name'                 => 'Premium',
                'price_cents'          => 9900,
                'req_per_min'          => 600,
                'req_per_period'       => 250_000,
                'vin_per_period'       => 30_000,
                'vin_req_per_min'      => 120,
                'vin_batch_enabled'    => true,
                'vin_extended_enabled' => true,
                'batch_decode_limit'   => 50,
                'max_api_keys'         => 5,
                'period_type'          => 'billing_period',
                'stripe_price_id'      => env('STRIPE_PRICE_BIZ'),
                'stripe_product_id'    => 'prod_U2qesWD7Lyn0VD',
                'is_active'            => true,
            ]
        );
    }
}
