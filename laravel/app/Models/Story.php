<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Story extends Model
{
    protected $table = 'stories';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['viewers' => 'array', 'stickers' => 'array', 'poll' => 'array', 'reactions' => 'array', 'expires_at' => 'datetime', 'total_views' => 'integer'];
    }
}
