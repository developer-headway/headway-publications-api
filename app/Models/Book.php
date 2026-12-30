<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Book extends Model
{
    protected $table = 'books';

    public $incrementing = false;

    public $timestamps = false;

    protected $casts = [
        'id' => 'integer',
        'pages' => 'integer',
        'reader_pdf_pages' => 'integer',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(PublicationGroup::class, 'group_id', 'id');
    }

    public function publication(): HasOne
    {
        return $this->hasOne(Publication::class, 'digital_id', 'id');
    }
}
