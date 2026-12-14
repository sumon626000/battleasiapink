<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 10 — referral & ambassador system. */
class ReferralCode extends Model
{
    protected $table = 'referral_codes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime', 'reviewed_at' => 'datetime', 'is_demo' => 'boolean',
        ];
    }
}
