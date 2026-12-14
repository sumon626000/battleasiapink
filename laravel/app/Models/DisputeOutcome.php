<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 18 — refund / result-correction / compensation executed through the ledger (unique per dispute+round+action). */
class DisputeOutcome extends Model
{
    protected $table = 'dispute_outcomes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'payload' => 'array', 'executed_at' => 'datetime', 'is_demo' => 'boolean'];
    }
}
