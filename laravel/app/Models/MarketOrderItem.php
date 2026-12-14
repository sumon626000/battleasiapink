<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 11 — marketplace: order line (own delivery state) */
class MarketOrderItem extends Model
{
    protected $table = 'market_order_items';

    protected $guarded = ['id'];

    protected $hidden = ['delivery_payload', 'proof_path'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'unit_list_bac' => 'float', 'unit_price_bac' => 'float', 'discount_bac' => 'float', 'total_bac' => 'float', 'refunded_bac' => 'float', 'discount_applied' => 'boolean', 'price_snapshot' => 'array', 'account_fields' => 'array', 'supplier_cost' => 'float', 'delivered_at' => 'datetime', 'code_viewed_at' => 'datetime', 'is_demo' => 'boolean', 'order_id' => 'integer', 'variant_id' => 'integer', 'product_id' => 'integer', 'user_id' => 'integer'];
    }
}
