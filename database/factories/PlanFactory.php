<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Plan>
 */
class PlanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code'                 => $this->faker->unique()->slug(2),
            'name'                 => $this->faker->words(2, true),
            'price_cents'          => $this->faker->randomElement([0, 999, 2999, 9999]),
            'req_per_min'          => 60,
            'req_per_period'       => 10000,
            'vin_per_period'       => 500,
            'vin_req_per_min'      => 10,
            'vin_batch_enabled'    => false,
            'vin_extended_enabled' => false,
            'batch_decode_limit'   => 0,
            'max_api_keys'         => 3,
            'period_type'          => 'calendar_month',
            'stripe_price_id'      => 'price_' . $this->faker->regexify('[A-Za-z0-9]{24}'),
            'stripe_product_id'    => 'prod_' . $this->faker->regexify('[A-Za-z0-9]{14}'),
            'is_active'            => true,
        ];
    }
}
