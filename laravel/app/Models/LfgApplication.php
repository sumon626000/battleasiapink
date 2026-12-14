<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 07 — application to an LFG post or join request to a squad (consent-based). */
class LfgApplication extends Model
{
    protected $table = 'lfg_applications';

    protected $guarded = ['id'];

    public const STATUSES = ['pending', 'accepted', 'declined', 'withdrawn', 'cancelled'];

    protected function casts(): array
    {
        return ['is_demo' => 'boolean', 'decided_at' => 'datetime'];
    }
}
