<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FeedLike extends Model
{
    protected $table = 'feed_likes';

    protected $guarded = ['id'];
}
