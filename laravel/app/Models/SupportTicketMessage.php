<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 18 — ticket message. `is_internal` notes are staff-only and never serialized for players. */
class SupportTicketMessage extends Model
{
    protected $table = 'support_ticket_messages';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_internal' => 'boolean', 'is_demo' => 'boolean', 'attachments' => 'array'];
    }
}
