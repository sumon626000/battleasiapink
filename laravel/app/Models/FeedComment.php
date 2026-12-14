<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FeedComment extends Model
{
    protected $table = 'feed_comments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['likes' => 'integer'];
    }
}
