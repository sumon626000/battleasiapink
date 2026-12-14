<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 12 — favorite cover */
class CoverFavorite extends Model
{
    protected $table = 'cover_favorites';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_demo' => 'boolean',
        ];
    }
}
