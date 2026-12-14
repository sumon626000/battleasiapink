<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 17 — per-route SEO override. */
class SeoPage extends Model
{
    protected $table = 'seo_pages';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'noindex' => 'boolean', 'in_sitemap' => 'boolean', 'priority' => 'float'];
    }
}
