<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 17 — search log row (recent searches + insights). */
class SearchQuery extends Model
{
    protected $table = 'search_queries';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return ['hidden' => 'boolean', 'created_at' => 'datetime'];
    }
}
