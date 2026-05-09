<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\StripeWebhookEvent>
 */
class StripeWebhookEventFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'provider_event_id' => 'evt_' . $this->faker->regexify('[A-Za-z0-9]{24}'),
            'stripe_type'       => $this->faker->randomElement([
                'customer.subscription.created',
                'customer.subscription.updated',
                'customer.subscription.deleted',
                'invoice.payment_succeeded',
            ]),
            'stripe_status'     => $this->faker->randomElement(['pending', 'processed', 'failed']),
            'processed_at'      => null,
            'error_text'        => null,
            'payload'           => ['id' => 'evt_test', 'type' => 'test'],
        ];
    }
}
