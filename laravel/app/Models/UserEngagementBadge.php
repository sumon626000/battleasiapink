<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserEngagementBadge extends Model
{
    protected $table = 'user_engagement_badges';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['unlocked_at' => 'datetime'];
    }
}
