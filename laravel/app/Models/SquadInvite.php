<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 07 — squad invite (direct by username, or a signed expiring deep link). */
class SquadInvite extends Model
{
    protected $table = 'squad_invites';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_demo' => 'boolean', 'expires_at' => 'datetime', 'responded_at' => 'datetime', 'uses' => 'integer', 'max_uses' => 'integer'];
    }
}
