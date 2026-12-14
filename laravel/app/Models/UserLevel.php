<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 04: materialised XP/level state per user. Written only by App\Support\Xp. level/highest_level never decrease. */
class UserLevel extends Model
{
    protected $table = 'user_levels';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['xp_total' => 'integer', 'level' => 'integer', 'highest_level' => 'integer', 'level_up_at' => 'datetime'];
    }
}
