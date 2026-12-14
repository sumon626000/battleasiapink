<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Module 18 — immutable dispute history (status, evidence, decision, appeal, outcome). */
class DisputeEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'dispute_events';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Dispute history is immutable'));
        static::deleting(fn () => throw new LogicException('Dispute history is immutable'));
    }

    protected function casts(): array
    {
        return ['meta' => 'array', 'is_internal' => 'boolean', 'created_at' => 'datetime'];
    }
}
