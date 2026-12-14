<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Module 17 — immutable CMS revision. content/seo = {locale: {field: value}}. */
class CmsRevision extends Model
{
    protected $table = 'cms_revisions';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('CMS revisions are immutable'));
        static::deleting(fn () => throw new LogicException('CMS revisions are immutable'));
    }

    protected function casts(): array
    {
        return ['content' => 'array', 'seo' => 'array', 'created_at' => 'datetime'];
    }
}
