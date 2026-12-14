<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 10 — referral & ambassador system. */
class ReferralClick extends Model
{
    protected $table = 'referral_clicks';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'day' => 'date', 'created_at' => 'datetime', 'is_demo' => 'boolean',
        ];
    }
}
