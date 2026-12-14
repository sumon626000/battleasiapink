<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DepositHistory extends Model
{
    protected $table = 'deposit_histories';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'coin_amount' => 'float',
            'payment_amount' => 'float',
            'coupon_value' => 'float',
            'bonus_coins' => 'float',
            'processed_at' => 'datetime',
            // Module 06
            'fee_bac' => 'float',
            'rate_snapshot' => 'array',
            'fee_snapshot' => 'array',
            'client_meta' => 'array',
            'is_demo' => 'boolean',
        ];
    }
}
