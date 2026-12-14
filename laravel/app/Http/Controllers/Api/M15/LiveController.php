<?php

namespace App\Http\Controllers\Api\M15;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\LiveStats;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Module 15 — server clock, presence heartbeat and cheap live public counters. */
class LiveController extends Controller
{
    /** GET /api/v2/time — server UTC time in ms for client clock-offset sync. Never cached. */
    public function time(): JsonResponse
    {
        $ms = (int) floor(microtime(true) * 1000);

        return response()->json([
            'status' => true,
            'data' => [
                'serverTime' => $ms,
                'iso' => gmdate('Y-m-d\TH:i:s', intdiv($ms, 1000)).sprintf('.%03dZ', $ms % 1000),
                'timezone' => LiveStats::timezone(),
            ],
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * POST /api/v2/presence/heartbeat (jwt.auth, throttled) — marks the signed-in player as online.
     * Writes `last_seen_at` at most every 15s per user so frequent tabs do not hammer the DB.
     */
    public function heartbeat(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('authUser');
        $now = now();
        $wrote = false;
        if (! $user->last_seen_at || $user->last_seen_at->lt($now->copy()->subSeconds(15))) {
            // Direct update: no model events / updated_at churn for a presence ping.
            User::whereKey($user->id)->update(['last_seen_at' => $now]);
            $wrote = true;
        }

        return response()->json([
            'status' => true,
            'data' => [
                'serverTime' => (int) floor(microtime(true) * 1000),
                'online' => true,
                'recorded' => $wrote,
                // never let a misconfigured interval exceed the online window (player would flicker offline)
                'nextInSeconds' => min(
                    max(20, min(300, (int) Settings::get('motion.heartbeat_interval_seconds', 45))),
                    max(20, LiveStats::presenceWindowSeconds() - 15)
                ),
                'windowSeconds' => LiveStats::presenceWindowSeconds(),
            ],
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * GET /api/v2/live/summary?since=<version> — public live counters for polling.
     * ETag = counter version; `If-None-Match` match => 304 (no body). With a known `since`, `changed` lists only the
     * keys that differ (counters still carries the full snapshot so a client can never drift).
     */
    public function summary(Request $request): Response|JsonResponse
    {
        $counters = LiveStats::counters();
        $version = LiveStats::version($counters);
        $etag = '"'.$version.'"';
        $serverTime = (int) floor(microtime(true) * 1000);

        $inm = trim((string) $request->header('If-None-Match', ''));
        if ($inm !== '' && in_array($etag, array_map('trim', explode(',', $inm)), true)) {
            return response('', 304)
                ->header('ETag', $etag)
                ->header('X-Server-Time', (string) $serverTime)
                ->header('Cache-Control', 'no-cache');
        }

        $since = $request->query('since');
        $changed = LiveStats::changedSince(is_string($since) ? $since : null, $counters);

        return response()->json([
            'status' => true,
            'data' => [
                'version' => $version,
                'serverTime' => $serverTime,
                'full' => $changed === null,
                'changed' => $changed ?? array_keys($counters),
                'counters' => $counters,
                'pollSeconds' => max(10, min(600, (int) Settings::get('motion.poll_interval_seconds', 30))),
            ],
        ])->header('ETag', $etag)->header('Cache-Control', 'no-cache');
    }
}
