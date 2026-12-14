<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 11 — marketplace: product */
class MarketProduct extends Model
{
    protected $table = 'market_products';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['fields' => 'array', 'is_featured' => 'boolean', 'is_demo' => 'boolean', 'publish_at' => 'datetime', 'rating_avg' => 'float', 'rating_count' => 'integer', 'sold_count' => 'integer', 'per_user_limit' => 'integer', 'per_user_daily_limit' => 'integer', 'delivery_eta_minutes' => 'integer', 'validity_days' => 'integer', 'sort_order' => 'integer', 'category_id' => 'integer', 'supplier_id' => 'integer'];
    }
}
