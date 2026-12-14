<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserTransferHistory extends Model
{
    protected $table = 'user_transfer_histories';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'fee_amount' => 'float',
            'fee_percent' => 'float',
            'total_debited' => 'float',
            'is_demo' => 'boolean', // Module 06
        ];
    }
}
