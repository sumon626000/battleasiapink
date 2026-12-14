<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 12 — cover category */
class CoverCategory extends Model
{
    protected $table = 'cover_categories';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean', 'is_demo' => 'boolean', 'archived_at' => 'datetime', 'sort_order' => 'integer',
        ];
    }
}
