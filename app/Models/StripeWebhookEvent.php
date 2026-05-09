<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StripeWebhookEvent extends Model
{
    /** @use HasFactory<\Database\Factories\StripeWebhookEventFactory> */
    use HasFactory;

    protected $table = 'stripe_webhook_events';

    protected $fillable = [
        'provider_event_id',
        'stripe_type',
        'stripe_status',
        'processed_at',
        'error_text',
        'payload',
    ];

    protected $casts = [
        'processed_at' => 'datetime',
        'payload' => 'array',
    ];
}
