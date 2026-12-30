<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PublicationGroup extends Model
{
    protected $table = 'publication_groups';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $casts = [
        'sort_index' => 'integer',
        'is_digital_group' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function publications(): HasMany
    {
        return $this->hasMany(Publication::class, 'group_id', 'id')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function books(): HasMany
    {
        return $this->hasMany(Book::class, 'group_id', 'id')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id');
    }
}
