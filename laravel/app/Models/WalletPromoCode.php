<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 06 — deposit promo code (bonus BAC). */
class WalletPromoCode extends Model
{
    protected $table = 'wallet_promo_codes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['value' => 'float', 'min_bac' => 'float', 'max_bonus_bac' => 'float', 'max_uses' => 'integer', 'per_user_limit' => 'integer', 'used_count' => 'integer', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'enabled' => 'boolean', 'is_demo' => 'boolean'];
    }
}
