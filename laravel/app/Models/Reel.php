<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Reel extends Model
{
    protected $table = 'reels';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['total_views' => 'integer', 'total_likes' => 'integer', 'total_comments' => 'integer'];
    }
}
