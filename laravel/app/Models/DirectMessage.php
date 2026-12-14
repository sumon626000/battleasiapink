<?php

namespace App\Models;

use App\Support\Realtime;
use Illuminate\Database\Eloquent\Model;

class DirectMessage extends Model
{
    protected $table = 'direct_messages';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['attachments' => 'array', 'read_by' => 'array', 'reactions' => 'array'];
    }

    /** Live DM to the conversation (dm) room. */
    protected static function booted(): void
    {
        static::created(function (DirectMessage $msg): void {
            Realtime::toRoom('dm:'.$msg->conversation_id, 'new-message', [
                'id' => (string) $msg->id,
                'conversationId' => (string) $msg->conversation_id,
                'senderId' => (string) $msg->sender_id,
                'body' => $msg->body,
                'createdAt' => optional($msg->created_at)->toIso8601String(),
            ]);
        });
    }
}
