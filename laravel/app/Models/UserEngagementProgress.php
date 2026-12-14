<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserEngagementProgress extends Model
{
    protected $table = 'user_engagement_progress';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['progress' => 'integer', 'claims_count' => 'integer', 'completed_at' => 'datetime', 'last_claimed_at' => 'datetime', 'notified' => 'boolean', 'is_demo' => 'boolean']; // M03 additions
    }
}
