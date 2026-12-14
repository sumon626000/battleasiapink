<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentChannel extends Model
{
    protected $table = 'payment_channels';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean',
            // Module 06
            'countries' => 'array', 'min_bac' => 'float', 'max_bac' => 'float', 'fee_fixed_bac' => 'float',
            'fee_percent' => 'float', 'est_confirm_minutes' => 'integer', 'sort' => 'integer', 'is_demo' => 'boolean'];
    }
}
