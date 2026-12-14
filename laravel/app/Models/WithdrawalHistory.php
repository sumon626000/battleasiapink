<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WithdrawalHistory extends Model
{
    protected $table = 'withdrawal_histories';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'coin_amount' => 'float',
            'currency_amount' => 'float',
            'processed_at' => 'datetime',
            // Module 06
            'fee_bac' => 'float',
            'net_bac' => 'float',
            'rate_snapshot' => 'array',
            'fee_snapshot' => 'array',
            'is_demo' => 'boolean',
        ];
    }
}
