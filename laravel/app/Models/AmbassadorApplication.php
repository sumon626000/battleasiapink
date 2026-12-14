<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 10 — referral & ambassador system. */
class AmbassadorApplication extends Model
{
    protected $table = 'ambassador_applications';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'games' => 'array', 'audience_size' => 'integer', 'reviewed_at' => 'datetime', 'is_demo' => 'boolean',
        ];
    }
}
