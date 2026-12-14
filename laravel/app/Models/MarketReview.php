<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 11 — marketplace: verified review (one per delivered item) */
class MarketReview extends Model
{
    protected $table = 'market_reviews';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rating' => 'integer', 'is_demo' => 'boolean'];
    }
}
