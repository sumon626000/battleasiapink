<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Module 17 — append-only CMS publishing history. */
class CmsEntryEvent extends Model
{
    protected $table = 'cms_entry_events';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('CMS events are append-only'));
        static::deleting(fn () => throw new LogicException('CMS events are append-only'));
    }

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
