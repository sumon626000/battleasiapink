<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 16 — two_factor_challenges. */
class TwoFactorChallenge extends Model
{
    protected $table = 'two_factor_challenges';

    protected $guarded = ['id'];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'consumed_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
