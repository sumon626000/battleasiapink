<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Fire-and-forget bridge to the standalone Node socket.io server.
 * Never throws — realtime is best-effort; the REST response is the source of truth.
 */
class Realtime
{
    public static function toUser(string|int $userId, string $event, array $payload = []): void
    {
        self::send([['event' => $event, 'user' => (string) $userId, 'payload' => $payload]]);
    }

    public static function toRoom(string $room, string $event, array $payload = []): void
    {
        self::send([['event' => $event, 'room' => $room, 'payload' => $payload]]);
    }

    public static function broadcast(string $event, array $payload = []): void
    {
        self::send([['event' => $event, 'broadcast' => true, 'payload' => $payload]]);
    }

    public static function balance(string|int $userId, float $balance): void
    {
        self::toUser($userId, 'balance-updated', ['balance' => $balance]);
    }

    /** @param array<int,array<string,mixed>> $messages */
    public static function send(array $messages): void
    {
        if (trim((string) config('battleasia.realtime.url')) === '') {
            return; // realtime disabled (no socket server on this host)
        }
        try {
            Http::timeout(1)
                ->withHeaders(['x-emit-secret' => config('battleasia.realtime.secret')])
                ->post(rtrim((string) config('battleasia.realtime.url'), '/').'/emit', $messages);
        } catch (Throwable) {
            // best-effort only
        }
    }
}
