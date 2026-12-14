<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShopItem extends Model
{
    protected $table = 'shop_items';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'price' => 'float',
            'original_price' => 'float',
            'discount_percent' => 'integer',
            'payment_options' => 'array',
            'is_active' => 'boolean',
            // Module 06
            'bonus_bac' => 'float',
            'active_from' => 'datetime',
            'active_until' => 'datetime',
            'per_user_limit' => 'integer',
            'sort_order' => 'integer',
            'is_demo' => 'boolean',
        ];
    }
}
