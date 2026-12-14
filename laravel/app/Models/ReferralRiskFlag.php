<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 10 — referral & ambassador system. */
class ReferralRiskFlag extends Model
{
    protected $table = 'referral_risk_flags';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'detail' => 'array', 'weight' => 'integer', 'resolved_at' => 'datetime', 'is_demo' => 'boolean',
        ];
    }
}
