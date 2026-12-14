<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 17 — CMS entry (content lives in immutable CmsRevision rows). */
class CmsEntry extends Model
{
    protected $table = 'cms_entries';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['publish_at' => 'datetime', 'unpublish_at' => 'datetime', 'published_at' => 'datetime', 'archived_at' => 'datetime', 'is_demo' => 'boolean'];
    }
}
