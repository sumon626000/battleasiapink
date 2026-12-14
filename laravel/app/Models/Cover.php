<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 12 — catalog cover */
class Cover extends Model
{
    protected $table = 'covers';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'tags' => 'array', 'unlock_criteria' => 'array', 'targeting' => 'array', 'price_bac' => 'float', 'discount_value' => 'float',
            'discount_starts_at' => 'datetime', 'discount_ends_at' => 'datetime', 'available_from' => 'datetime', 'available_until' => 'datetime',
            'archived_at' => 'datetime', 'is_limited' => 'boolean', 'is_featured' => 'boolean', 'is_default' => 'boolean', 'is_demo' => 'boolean',
            'width' => 'integer', 'height' => 'integer', 'bytes' => 'integer', 'frames' => 'integer', 'duration_ms' => 'integer',
            'edition_limit' => 'integer', 'entitlement_days' => 'integer', 'sort_order' => 'integer',
        ];
    }
}
