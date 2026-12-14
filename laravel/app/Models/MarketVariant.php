<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 11 — marketplace: variant / denomination (price, product-wise discount, stock) */
class MarketVariant extends Model
{
    protected $table = 'market_variants';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['price_bac' => 'float', 'cost_amount' => 'float', 'discount_value' => 'float', 'discount_starts_at' => 'datetime', 'discount_ends_at' => 'datetime', 'discount_quota' => 'integer', 'discount_used' => 'integer', 'stock_available' => 'integer', 'stock_reserved' => 'integer', 'stock_sold' => 'integer', 'low_stock_threshold' => 'integer', 'per_user_limit' => 'integer', 'units' => 'integer', 'bonus_units' => 'integer', 'is_active' => 'boolean', 'is_demo' => 'boolean', 'sort_order' => 'integer', 'product_id' => 'integer'];
    }
}
