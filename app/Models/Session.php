<?php

namespace App\Models;

use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Maps to Headway's custom API `sessions` table (SHA-256 token hash + CSRF + epoch-ms expiry).
 * Keep Laravel's own `SESSION_DRIVER` on `file`/`cookie`/`redis` so it never clashes with this table.
 */
class Session extends Model
{
    protected $table = 'sessions';

    protected $primaryKey = 'token_hash';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'expires_at',
        'created_at',
    ];

    protected $hidden = [
        'token_hash',
        'csrf',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'expires_at' => 'integer',
        'created_at' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeValid(Builder $query, ?int $atMs = null): Builder
    {
        $now = $atMs ?? ApiResponse::nowMs();

        return $query->where('expires_at', '>', $now);
    }
}
