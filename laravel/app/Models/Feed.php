<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Feed extends Model
{
    protected $table = 'feeds';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'media_urls' => 'array', 'hashtags' => 'array',
            'premium_only' => 'boolean', 'pinned_at' => 'datetime',
            'total_views' => 'integer', 'total_shares' => 'integer',
            'total_comments' => 'integer', 'total_likes' => 'integer',
        ];
    }
}
