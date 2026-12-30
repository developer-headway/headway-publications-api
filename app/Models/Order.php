<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    public const STATUS_CREATED = 'created';

    public const STATUS_PAID = 'paid';

    public const STATUS_GIFT = 'gift';

    public const STATUS_FAILED = 'failed';

    public const STATUS_REFUNDED = 'refunded';

    protected $table = 'orders';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    /**
     * Monetary amounts and status changes must be assigned server-side only.
     */
    protected $fillable = [
        'id',
        'user_id',
        'plan_id',
        'book_id',
        'currency',
        'created_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'book_id' => 'integer',
        'amount' => 'integer',
        'base_amount' => 'integer',
        'discount_amount' => 'integer',
        'promotion_id' => 'integer',
        'created_at' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id', 'id');
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class, 'book_id', 'id');
    }

    public function grant(): HasOne
    {
        return $this->hasOne(Grant::class, 'order_id', 'id');
    }

    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class, 'promotion_id');
    }
}
