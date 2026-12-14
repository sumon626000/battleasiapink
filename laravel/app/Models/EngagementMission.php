<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EngagementMission extends Model
{
    protected $table = 'engagement_missions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reward_bac' => 'float', 'target' => 'integer', 'active' => 'boolean', // M03 additions below
            'goal_params' => 'array', 'rewards' => 'array', 'conditions' => 'array', 'repeatable' => 'boolean', 'daily_claim_limit' => 'integer',
            'lifetime_claim_limit' => 'integer', 'cooldown_minutes' => 'integer', 'starts_at' => 'datetime', 'ends_at' => 'datetime',
            'paused_at' => 'datetime', 'sort_order' => 'integer', 'is_demo' => 'boolean'];
    }
}
