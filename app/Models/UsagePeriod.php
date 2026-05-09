<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UsagePeriod extends Model
{
    /** @use HasFactory<\Database\Factories\UsagePeriodFactory> */
    use HasFactory;

    protected $table = 'usage_periods';

    protected $fillable = [
        'user_id',
        'period_start',
        'period_end',
        'period_key',
        'period_status',
    ];

    protected $casts = [
        'period_start' => 'datetime',
        'period_end' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rollups(): HasMany
    {
        return $this->hasMany(ApiUsageRollup::class);
    }
}
