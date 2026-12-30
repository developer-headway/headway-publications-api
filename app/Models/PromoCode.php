<?php

namespace App\Models;

use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromoCode extends Model
{
    public const KIND_DISCOUNT = 'discount';

    public const KIND_GIFT = 'gift';

    protected $table = 'promo_codes';

    public $timestamps = false;

    /**
     * `code_hash` is never mass-assignable and always hidden from serialization.
     */
    protected $fillable = [
        'label',
        'kind',
        'plan_scope',
        'book_id',
        'discount_type',
        'value',
        'starts_at',
        'expires_at',
        'max_uses',
        'per_user_limit',
        'enabled',
        'code_hint',
        'created_by',
        'created_at',
    ];

    protected $hidden = [
        'code_hash',
    ];

    protected $casts = [
        'id' => 'integer',
        'book_id' => 'integer',
        'value' => 'integer',
        'starts_at' => 'integer',
        'expires_at' => 'integer',
        'max_uses' => 'integer',
        'per_user_limit' => 'integer',
        'enabled' => 'boolean',
        'created_by' => 'integer',
        'created_at' => 'integer',
    ];

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class, 'book_id', 'id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive(Builder $query, ?int $atMs = null): Builder
    {
        $now = $atMs ?? ApiResponse::nowMs();

        return $query->where('enabled', true)
            ->where('starts_at', '<=', $now)
            ->where('expires_at', '>', $now);
    }
}
