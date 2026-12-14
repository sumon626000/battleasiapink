<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 16 — security_events. */
class SecurityEvent extends Model
{
    protected $table = 'security_events';

    protected $guarded = ['id'];

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['meta' => 'array', 'is_demo' => 'boolean', 'created_at' => 'datetime'];
    }
}
