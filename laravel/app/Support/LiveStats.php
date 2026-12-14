<?php

namespace App\Support;

use App\Models\GameMatch;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Module 15 — genuine live public counters (no simulated growth).
 *
 * - online: distinct signed-in players whose authenticated heartbeat (`users.last_seen_at`) is newer than
 *   `motion.presence_window_seconds`.
 * - tournamentsToday: matches scheduled (match_schedule, or created_at when unscheduled) inside "today" in the
 *   configured timezone (`core.default_timezone`), excluding cancelled/deactivated rooms.
 * - activeMatches: rooms whose status is `start` (live); openMatches: status `active` (registration open).
 * - nextTournamentAt: earliest future match_schedule of an open room (server timestamp for countdowns).
 */
class LiveStats
{
    private const CACHE_KEY = 'm15:live-summary';

    private const CACHE_TTL_SECONDS = 10;

    private const SNAPSHOT_TTL_SECONDS = 900;

    /** Keys whose values are counts (integers). */
    public const COUNTERS = ['online', 'tournamentsToday', 'activeMatches', 'openMatches', 'todayJoins', 'processedMatches'];

    /** @return array<string, int|float|string|null> */
    public static function counters(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL_SECONDS, fn () => self::build());
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public static function timezone(): string
    {
        $tz = (string) Settings::get('core.default_timezone', 'Asia/Dhaka');

        return in_array($tz, timezone_identifiers_list(), true) ? $tz : 'Asia/Dhaka';
    }

    public static function presenceWindowSeconds(): int
    {
        return max(60, min(900, (int) Settings::get('motion.presence_window_seconds', 120)));
    }

    public static function onlineCount(): int
    {
        return User::where('last_seen_at', '>=', now()->subSeconds(self::presenceWindowSeconds()))
            ->where('status', true)
            ->count();
    }

    /** @return array<string, int|float|string|null> */
    private static function build(): array
    {
        $tz = self::timezone();
        $appTz = config('app.timezone', 'UTC');
        $start = Carbon::now($tz)->startOfDay()->setTimezone($appTz);
        $end = Carbon::now($tz)->endOfDay()->setTimezone($appTz);

        $tournamentsToday = GameMatch::whereNotIn('status', ['cancel', 'deactive'])
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('match_schedule', [$start, $end])
                    ->orWhere(fn ($q2) => $q2->whereNull('match_schedule')->whereBetween('created_at', [$start, $end]));
            })
            ->count();

        $next = GameMatch::where('status', 'active')
            ->where('match_schedule', '>', now())
            ->orderBy('match_schedule')
            ->value('match_schedule');
        $nextAt = $next ? Carbon::parse($next) : null;

        $todayJoins = User::where('role_type', 'player')
            ->where('created_at', '>=', $start)
            ->whereRaw('LOWER(username) NOT LIKE ?', ['testplayer%'])
            ->count();

        return [
            'online' => self::onlineCount(),
            'tournamentsToday' => $tournamentsToday,
            'activeMatches' => GameMatch::where('status', 'start')->count(),
            'openMatches' => GameMatch::where('status', 'active')->count(),
            'todayJoins' => $todayJoins,
            'processedMatches' => GameMatch::where('status', 'complete')->count(),
            'nextTournamentAt' => $nextAt?->toIso8601String(),
            'nextTournamentAtMs' => $nextAt ? $nextAt->getTimestampMs() : null,
            'timezone' => $tz,
        ];
    }

    /** Stable hash of a counter snapshot (used as ETag / `since` token). Remembers the snapshot for diffing. */
    public static function version(array $counters): string
    {
        ksort($counters);
        $hash = substr(sha1(json_encode($counters)), 0, 16);
        Cache::put('m15:live-snap:'.$hash, $counters, self::SNAPSHOT_TTL_SECONDS);

        return $hash;
    }

    /** Keys that changed since the snapshot identified by $since; null when the snapshot is unknown (send all). */
    public static function changedSince(?string $since, array $counters): ?array
    {
        if (! $since || ! preg_match('/^[a-f0-9]{16}$/', $since)) {
            return null;
        }
        $old = Cache::get('m15:live-snap:'.$since);
        if (! is_array($old)) {
            return null;
        }
        $changed = [];
        foreach ($counters as $k => $v) {
            if (! array_key_exists($k, $old) || $old[$k] !== $v) {
                $changed[] = $k;
            }
        }

        return $changed;
    }
}
