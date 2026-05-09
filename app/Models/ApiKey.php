<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;


class ApiKey extends Model
{
    /** @use HasFactory<\Database\Factories\ApiKeyFactory> */
    use HasFactory;

    protected $table = 'api_keys';

    protected $fillable = [
        'user_id',
        'name',
        'prefix',
        'key_hash',
        'revoked_at',
        'last_used_at',
    ];

    protected $casts = [
        'revoked_at' => 'datetime',
        'last_used_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function usageRollups(): HasMany
    {
        return $this->hasMany(ApiUsageRollup::class);
    }

    public function isRevoked(): bool
    {
        return !is_null($this->revoked_at);
    }
}
