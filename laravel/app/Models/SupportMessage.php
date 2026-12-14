<?php

namespace App\Models;

use App\Support\Realtime;
use Illuminate\Database\Eloquent\Model;

class SupportMessage extends Model
{
    protected $table = 'support_messages';

    protected $guarded = ['id'];

    /** Live support message to the conversation room + the admin room. */
    protected static function booted(): void
    {
        static::created(function (SupportMessage $msg): void {
            $payload = [
                'id' => (string) $msg->id,
                'conversationId' => (string) $msg->conversation_id,
                'body' => $msg->body,
                'isStaff' => (bool) $msg->is_staff,
                'createdAt' => optional($msg->created_at)->toIso8601String(),
            ];
            Realtime::toRoom('conversation:'.$msg->conversation_id, 'new-message', $payload);
            if (! $msg->is_staff) {
                Realtime::toRoom('admin-room', 'new-support', $payload);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_staff' => 'boolean',
            'attachments' => 'array',
        ];
    }
}
