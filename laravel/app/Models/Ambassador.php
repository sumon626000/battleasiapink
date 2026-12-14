<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 10 — referral & ambassador system. */
class Ambassador extends Model
{
    protected $table = 'ambassadors';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'inviter_rewards' => 'array', 'budget_total' => 'float', 'budget_used' => 'float', 'approved_at' => 'datetime', 'is_demo' => 'boolean',
        ];
    }
}
