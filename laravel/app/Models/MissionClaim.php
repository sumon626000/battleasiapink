<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 03/05 (missions & spin). */
class MissionClaim extends Model
{
    protected $table = 'mission_claims';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rewards' => 'array', 'granted' => 'array', 'risk_flags' => 'array', 'reviewed_at' => 'datetime', 'credited_at' => 'datetime', 'is_demo' => 'boolean', 'seq' => 'integer'];
    }
}
