<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Module 18 — append-only ticket history (status / assignment / escalation …). Never updated or deleted. */
class SupportTicketEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'support_ticket_events';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Support ticket events are immutable'));
        static::deleting(fn () => throw new LogicException('Support ticket events are immutable'));
    }

    protected function casts(): array
    {
        return ['meta' => 'array', 'is_internal' => 'boolean', 'created_at' => 'datetime'];
    }
}
