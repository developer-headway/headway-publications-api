<?php

namespace App\Models;

use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Grant extends Model
{
    protected $table = 'grants';

    protected $primaryKey = 'order_id';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    /**
     * Grants are server-authoritative entitlements; set `revoked` explicitly.
     */
    protected $fillable = [
        'order_id',
        'user_id',
        'book_id',
        'starts_at',
        'expires_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'book_id' => 'integer',
        'starts_at' => 'integer',
        'expires_at' => 'integer',
        'revoked' => 'boolean',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class, 'book_id', 'id');
    }

    public function scopeActive(Builder $query, ?int $atMs = null): Builder
    {
        $now = $atMs ?? ApiResponse::nowMs();

        return $query->where('revoked', false)
            ->where(function (Builder $q) use ($now) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
            });
    }
}
