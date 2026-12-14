<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 10 — referral & ambassador system. */
class ReferralChangeRequest extends Model
{
    protected $table = 'referral_change_requests';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'before' => 'array', 'after' => 'array', 'amount' => 'float', 'decided_at' => 'datetime',
        ];
    }
}
