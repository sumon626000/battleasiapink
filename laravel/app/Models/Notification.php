<?php

namespace App\Models;

use App\Support\Realtime;
use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    protected $table = 'notifications';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'premium_only' => 'boolean',
        ];
    }

    /** Push a live new-notification event to the recipient(s) on creation. */
    protected static function booted(): void
    {
        static::created(function (Notification $n): void {
            $payload = [
                'id' => (string) $n->id,
                'title' => $n->title,
                'message' => $n->message,
                'type' => $n->type,
                'createdAt' => optional($n->created_at)->toIso8601String(),
            ];
            if ($n->recipient_id) {
                Realtime::toUser($n->recipient_id, 'new-notification', $payload);
            } else {
                Realtime::broadcast('new-notification', $payload);
            }
        });
    }
}
