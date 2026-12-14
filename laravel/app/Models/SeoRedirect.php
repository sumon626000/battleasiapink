<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 17 — redirect rule for a changed public URL. */
class SeoRedirect extends Model
{
    protected $table = 'seo_redirects';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'last_hit_at' => 'datetime'];
    }
}
