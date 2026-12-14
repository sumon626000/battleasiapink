<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 10 — referral & ambassador system. */
class ReferralEvent extends Model
{
    protected $table = 'referral_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'risk_score' => 'integer', 'matches_completed' => 'integer', 'matches_required' => 'integer', 'verified_at' => 'datetime',
            'qualified_at' => 'datetime', 'reviewed_at' => 'datetime', 'credited_at' => 'datetime', 'expires_at' => 'datetime',
            'next_check_at' => 'datetime', 'legacy' => 'boolean', 'is_demo' => 'boolean',
        ];
    }
}
