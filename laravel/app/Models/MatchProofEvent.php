<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 01 — append-only status history of a match proof. */
class MatchProofEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'match_proof_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
