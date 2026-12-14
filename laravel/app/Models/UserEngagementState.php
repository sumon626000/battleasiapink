<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserEngagementState extends Model
{
    protected $table = 'user_engagement_state';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['level' => 'integer', 'xp' => 'integer', 'streak' => 'integer', 'longest_streak' => 'integer', 'season_xp' => 'integer', 'season_tier' => 'integer', 'last_spin_at' => 'datetime', 'last_streak_claim_at' => 'datetime', 'last_weekly_claim_at' => 'datetime', 'welcome_claims' => 'array', 'season_claims' => 'array', 'share_claims' => 'array', 'referral_claims' => 'array'];
    }
}
