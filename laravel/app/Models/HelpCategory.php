<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 18 / 07 — help center category. */
class HelpCategory extends Model
{
    protected $table = 'help_categories';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['translations' => 'array', 'is_active' => 'boolean'];
    }
}
