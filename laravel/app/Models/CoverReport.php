<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 12 — report of a custom cover */
class CoverReport extends Model
{
    protected $table = 'cover_reports';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime', 'is_demo' => 'boolean',
        ];
    }
}
