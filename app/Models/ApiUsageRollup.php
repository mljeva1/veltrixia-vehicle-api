<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiUsageRollup extends Model
{
    /** @use HasFactory<\Database\Factories\ApiUsageRollupFactory> */
    use HasFactory;

    protected $table = 'api_usage_rollups';

    protected $fillable = [
        'api_key_id',
        'usage_period_id',
        'metric',
        'requests',
        'last_request_at',
    ];

    protected $casts = [
        'last_request_at' => 'datetime',
    ];

    public function apiKey(): BelongsTo
    {
        return $this->belongsTo(ApiKey::class);
    }

    public function usagePeriod(): BelongsTo
    {
        return $this->belongsTo(UsagePeriod::class);
    }
}
