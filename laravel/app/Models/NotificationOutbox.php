<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Foundation (M00): transactional outbox row (one per event + user + channel + idempotency key). */
class NotificationOutbox extends Model
{
    protected $table = 'notification_outbox';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'essential' => 'boolean',
            'attempts' => 'integer',
            'resend_count' => 'integer',
            'next_attempt_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }
}
