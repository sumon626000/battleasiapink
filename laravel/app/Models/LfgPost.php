<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 07 — Squad Finder (LFG) post. */
class LfgPost extends Model
{
    protected $table = 'lfg_posts';

    protected $guarded = ['id'];

    public const MODES = ['solo', 'duo', 'squad'];

    public const STATUSES = ['open', 'filled', 'closed', 'expired', 'removed'];

    protected function casts(): array
    {
        return [
            'roles_needed' => 'array', 'voice_chat' => 'boolean', 'is_demo' => 'boolean',
            'play_at' => 'datetime', 'expires_at' => 'datetime', 'closed_at' => 'datetime', 'expiring_notified_at' => 'datetime',
            'slots' => 'integer', 'slots_filled' => 'integer', 'level_min' => 'integer', 'level_max' => 'integer',
        ];
    }
}
