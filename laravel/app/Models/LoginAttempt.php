<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 16 — login_attempts. */
class LoginAttempt extends Model
{
    protected $table = 'login_attempts';

    protected $guarded = ['id'];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['success' => 'boolean', 'is_demo' => 'boolean', 'created_at' => 'datetime'];
    }
}
