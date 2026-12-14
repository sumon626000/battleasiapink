<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 12 — selected cover + crop + history */
class UserCoverSelection extends Model
{
    protected $table = 'user_cover_selections';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'crop' => 'array', 'history' => 'array', 'is_demo' => 'boolean',
        ];
    }
}
