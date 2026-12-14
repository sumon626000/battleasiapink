<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 07 — a match a squad played together (recorded by SquadService::onSquadMatchCompleted). */
class SquadMatch extends Model
{
    protected $table = 'squad_matches';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['member_ids' => 'array', 'won' => 'boolean', 'is_demo' => 'boolean', 'placement' => 'integer'];
    }
}
