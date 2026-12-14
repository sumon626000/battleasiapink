<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 10 — referral & ambassador system. */
class ReferralReward extends Model
{
    protected $table = 'referral_rewards';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount' => 'float', 'hold_until' => 'datetime', 'expires_at' => 'datetime', 'requires_dual' => 'boolean',
            'first_approved_at' => 'datetime', 'credited_at' => 'datetime', 'reversed_at' => 'datetime', 'meta' => 'array', 'is_demo' => 'boolean',
        ];
    }
}
