<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 12 — cover purchase receipt (financial history: never deleted; refunds are recorded, not erased) */
class CoverPurchase extends Model
{
    protected $table = 'cover_purchases';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'list_price' => 'float', 'discount_amount' => 'float', 'price_paid' => 'float', 'discount' => 'array',
            'balance_before' => 'float', 'balance_after' => 'float', 'refunded_at' => 'datetime', 'is_demo' => 'boolean',
        ];
    }
}
