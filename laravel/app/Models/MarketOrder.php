<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 11 — marketplace: order (money lives in the ledger; this row references it) */
class MarketOrder extends Model
{
    protected $table = 'market_orders';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['subtotal_bac' => 'float', 'discount_bac' => 'float', 'total_bac' => 'float', 'settled_bac' => 'float', 'refunded_bac' => 'float', 'dispute_refunded_bac' => 'float', 'balance_before' => 'float', 'balance_after' => 'float', 'display_rate' => 'array', 'hold_reasons' => 'array', 'items_count' => 'integer', 'is_demo' => 'boolean', 'due_at' => 'datetime', 'claimed_at' => 'datetime', 'completed_at' => 'datetime', 'user_id' => 'integer', 'assigned_to' => 'integer'];
    }
}
