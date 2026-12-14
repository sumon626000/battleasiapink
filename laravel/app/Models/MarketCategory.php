<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 11 — marketplace: game / category tree */
class MarketCategory extends Model
{
    protected $table = 'market_categories';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_featured' => 'boolean', 'is_demo' => 'boolean', 'sort_order' => 'integer', 'parent_id' => 'integer'];
    }
}
