<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 11 — marketplace: encrypted voucher / gift code inventory */
class MarketCode extends Model
{
    protected $table = 'market_codes';

    protected $guarded = ['id'];

    protected $hidden = ['code_enc', 'code_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'delivered_at' => 'datetime', 'is_demo' => 'boolean', 'variant_id' => 'integer', 'order_item_id' => 'integer'];
    }
}
