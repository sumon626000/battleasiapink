<?php

namespace App\Support\M10;

/** Module 10 — bulk-clear the open risk flags of a journey (admin approval). */
class ReferralRiskFlagHelper
{
    public static function clearOpen(int $eventId, int $actorId, string $why): void
    {
        \App\Models\ReferralRiskFlag::where('event_id', $eventId)->where('status', 'open')
            ->update(['status' => 'cleared', 'resolved_by' => $actorId, 'resolved_at' => now(), 'resolution' => mb_substr($why, 0, 255)]);
    }
}
