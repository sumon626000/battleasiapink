<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module 18 — support ticket (lifecycle, SLA, assignment, rating, legal hold). */
class SupportTicket extends Model
{
    protected $table = 'support_tickets';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'sla_due_at' => 'datetime', 'resolution_due_at' => 'datetime', 'sla_breached_at' => 'datetime',
            'first_response_at' => 'datetime', 'last_user_reply_at' => 'datetime', 'last_staff_reply_at' => 'datetime',
            'user_read_at' => 'datetime', 'escalated_at' => 'datetime', 'resolved_at' => 'datetime', 'closed_at' => 'datetime',
            'rated_at' => 'datetime', 'purged_at' => 'datetime',
            'legal_hold' => 'boolean', 'is_demo' => 'boolean',
            'rating' => 'integer', 'reopened_count' => 'integer', 'escalation_level' => 'integer',
        ];
    }

    public function messages()
    {
        return $this->hasMany(SupportTicketMessage::class, 'ticket_id');
    }

    public function events()
    {
        return $this->hasMany(SupportTicketEvent::class, 'ticket_id');
    }
}
