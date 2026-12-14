<?php

namespace App\Support\M06;

use App\Models\User;
use App\Support\Events;
use Illuminate\Support\Facades\Log;

/** Module 06 — emits `wallet.*` events (config/events/wallet.php). Never throws into a money flow. */
class WalletEvents
{
    public static function emit(string $event, int $userId, array $vars, string $key, string $entityType, string|int $entityId): void
    {
        try {
            $u = User::find($userId);
            $vars['time'] = $vars['time'] ?? Money::when(now(), $u);
            $vars['entity_type'] = $entityType;
            $vars['entity_id'] = (string) $entityId;
            Events::emit($event, $userId, $vars, $key);
        } catch (\Throwable $e) {
            Log::warning('wallet event failed', ['event' => $event, 'user' => $userId, 'error' => $e->getMessage()]);
        }
    }
}
