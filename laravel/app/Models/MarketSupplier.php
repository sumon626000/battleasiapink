<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 11 — marketplace: supplier (credentials encrypted, hidden) */
class MarketSupplier extends Model
{
    protected $table = 'market_suppliers';

    protected $guarded = ['id'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_demo' => 'boolean', 'config' => 'array'];
    }
}
