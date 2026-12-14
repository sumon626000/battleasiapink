<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReferralHistory extends Model
{
    protected $table = 'referral_histories';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'deposit_amount' => 'float',
            'commission_rate' => 'float',
            'commission_amount' => 'float',
        ];
    }
}
