<?php

namespace App\Models;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ApiResource(
    shortName: 'Plan',
    description: 'Subscription plans with their request limits.',
    formats: ['jsonld' => ['application/ld+json'], 'json' => ['application/json']],
    operations: [
        new GetCollection(
            uriTemplate: '/plans',
            description: 'List all active subscription plans.',
        ),
        new Get(
            uriTemplate: '/plans/{id}',
            description: 'Get a single plan by ID.',
        ),
    ],
    paginationEnabled: false,
)]
class Plan extends Model
{
    /** @use HasFactory<\Database\Factories\PlanFactory> */
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'price_cents',
        'req_per_min',
        'req_per_period',
        'vin_per_period',
        'vin_req_per_min',
        'vin_batch_enabled',
        'vin_extended_enabled',
        'batch_decode_limit',
        'max_api_keys',
        'period_type',
        'stripe_price_id',
        'stripe_product_id',
        'is_active',
    ];

    protected $casts = [
        'is_active'            => 'boolean',
        'price_cents'          => 'integer',
        'max_api_keys'         => 'integer',
        'vin_per_period'       => 'integer',
        'vin_req_per_min'      => 'integer',
        'vin_batch_enabled'    => 'boolean',
        'vin_extended_enabled' => 'boolean',
        'batch_decode_limit'   => 'integer',
    ];

    /**
     * Never expose Stripe IDs to API consumers.
     */
    protected $hidden = [
        'stripe_price_id',
        'stripe_product_id',
    ];

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }
}
