<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 10 — referral & ambassador system. */
class ReferralAppeal extends Model
{
    protected $table = 'referral_appeals';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime', 'is_demo' => 'boolean',
        ];
    }
}
