<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 06 — promo code use per deposit (reserved -> consumed | released). */
class WalletPromoRedemption extends Model
{
    protected $table = 'wallet_promo_redemptions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['bonus_bac' => 'float', 'is_demo' => 'boolean'];
    }
}
