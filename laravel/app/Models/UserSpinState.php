<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 03/05 (missions & spin). */
class UserSpinState extends Model
{
    protected $table = 'user_spin_state';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_grant_at' => 'datetime', 'snoozed_until' => 'datetime', 'popup_dismissed_at' => 'datetime', 'legacy_imported_at' => 'datetime'];
    }
}
