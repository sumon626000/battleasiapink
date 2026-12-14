<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EngagementSquad extends Model
{
    protected $table = 'engagement_squads';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['win_count' => 'integer'];
    }
}
