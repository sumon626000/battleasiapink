<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 03/05 (missions & spin). */
class EngagementRewardGrant extends Model
{
    protected $table = 'engagement_reward_grants';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['amount' => 'float', 'meta' => 'array', 'is_demo' => 'boolean', 'created_at' => 'datetime'];
    }
}
