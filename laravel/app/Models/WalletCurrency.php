<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 06 — wallet currency (code, symbol, decimals, countries). */
class WalletCurrency extends Model
{
    protected $table = 'wallet_currencies';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'auto_rate' => 'boolean', 'countries' => 'array', 'decimals' => 'integer', 'sort' => 'integer', 'is_demo' => 'boolean'];
    }
}
