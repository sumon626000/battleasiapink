<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 10 — referral & ambassador system. */
class ReferralCampaign extends Model
{
    protected $table = 'referral_campaigns';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime', 'ends_at' => 'datetime', 'audience' => 'array', 'inviter_rewards' => 'array', 'invitee_rewards' => 'array',
            'milestones' => 'array', 'budget_total' => 'float', 'budget_used' => 'float', 'priority' => 'integer', 'is_demo' => 'boolean',
        ];
    }
}
