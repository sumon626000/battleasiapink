<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 16 — location_areas. */
class LocationArea extends Model
{
    protected $table = 'location_areas';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'sort' => 'integer'];
    }
}
