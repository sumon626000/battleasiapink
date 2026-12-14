<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 03/05 (missions & spin). */
class UserTicket extends Model
{
    protected $table = 'user_tickets';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['max_entry_fee' => 'float', 'expires_at' => 'datetime', 'used_at' => 'datetime', 'is_demo' => 'boolean'];
    }
}
