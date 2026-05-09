<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ApiUsageRollup>
 */
class ApiUsageRollupFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'api_key_id'      => \App\Models\ApiKey::factory(),
            'usage_period_id' => \App\Models\UsagePeriod::factory(),
            'metric'          => $this->faker->randomElement(['vehicle', 'vin']),
            'requests'        => $this->faker->numberBetween(1, 100),
            'last_request_at' => now(),
        ];
    }
}
