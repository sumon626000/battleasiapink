<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Game extends Model
{
    protected $table = 'games';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'can_create_challenge' => 'boolean',
            'coming_soon' => 'boolean',
        ];
    }
}
