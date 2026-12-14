<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShopCoupon extends Model
{
    protected $table = 'shop_coupons';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'value' => 'float',
            'min_coins' => 'float',
            'max_uses' => 'integer',
            'used_count' => 'integer',
            'active' => 'boolean',
            'expires_at' => 'datetime',
        ];
    }
}
