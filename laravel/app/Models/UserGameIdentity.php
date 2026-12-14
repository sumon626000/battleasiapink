<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 01 — a player's UID / IGN for one game (unique per user+game and per game+uid). */
class UserGameIdentity extends Model
{
    protected $table = 'user_game_identities';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'last_changed_at' => 'datetime',
            'change_count' => 'integer',
            'is_demo' => 'boolean',
        ];
    }
}
