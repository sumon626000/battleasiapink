<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CoinRate extends Model
{
    protected $table = 'coin_rates';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'rate' => 'float',
            'is_active' => 'boolean',
        ];
    }
}
