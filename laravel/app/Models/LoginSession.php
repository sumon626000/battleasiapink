<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoginSession extends Model
{
    protected $table = 'login_sessions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => 'boolean',
            'expiration' => 'datetime',
            // Module 16 (real sessions)
            'first_login_at' => 'datetime',
            'last_active_at' => 'datetime',
            'revoked_at' => 'datetime',
            'trusted_at' => 'datetime',
            'reported_at' => 'datetime',
            'is_demo' => 'boolean',
        ];
    }
}
