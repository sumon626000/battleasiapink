<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 16 — user_recovery_codes. */
class UserRecoveryCode extends Model
{
    protected $table = 'user_recovery_codes';

    protected $guarded = ['id'];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['used_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
