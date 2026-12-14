<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 03/05 (missions & spin). */
class UserSpinQueue extends Model
{
    protected $table = 'user_spin_queue';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['granted_at' => 'datetime', 'expires_at' => 'datetime', 'used_at' => 'datetime', 'is_demo' => 'boolean'];
    }
}
