<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EngagementBadge extends Model
{
    protected $table = 'engagement_badges';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['threshold' => 'integer', 'active' => 'boolean'];
    }
}
