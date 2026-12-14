<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 03/05 (missions & spin). */
class UserCoupon extends Model
{
    protected $table = 'user_coupons';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['value' => 'float', 'min_spend' => 'float', 'expires_at' => 'datetime', 'used_at' => 'datetime', 'is_demo' => 'boolean'];
    }
}
