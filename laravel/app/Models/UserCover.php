<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 12 — cover entitlement */
class UserCover extends Model
{
    protected $table = 'user_covers';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime', 'revoked_at' => 'datetime', 'is_demo' => 'boolean',
        ];
    }
}
