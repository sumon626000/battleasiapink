<?php

namespace App\Support;

use App\Models\GameMatch;
use App\Models\MatchParticipant;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Per-player statistics derived from completed matches' `results` JSON.
 *
 * Port of api/src/utils/leaderboard.ts (getLeaderboardEntries) and the
 * aggregatePlayerStats() helper in api/src/utils/public-dashboard.ts.
 *
 * Results rows are loaded into PHP and grouped in a Collection — portable
 * across MySQL (prod) and Postgres (dev) without JSON SQL functions.
 */
class PlayerStats
{
    public const PERIODS = ['all', 'weekly', 'monthly'];

    private const LEADERBOARD_TTL_SECONDS = 30;

    /** Usernames that are never surfaced on the public dashboard rails. */
    private const DEMO_USERNAME_BLOCKLIST = ['testplayer', 'demouser', 'demo'];

    /**
     * GET /v2/users/leaderboard — ranked rows (cached 30s per period).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function leaderboard(string $period = 'all', int $limit = 50): array
    {
        $period = in_array($period, self::PERIODS, true) ? $period : 'all';

        return Cache::remember(
            "leaderboard:{$period}:{$limit}",
            self::LEADERBOARD_TTL_SECONDS,
            fn () => self::buildLeaderboard($period, $limit),
        );
    }

    /**
     * Top players for the public dashboard (port of aggregatePlayerStats()).
     *
     * @param  'totalWinnings'|'totalKills'  $sortField
     * @return array<int, array<string, mixed>>
     */
    public static function top(string $sortField = 'totalWinnings', int $limit = 5): array
    {
        $sortField = $sortField === 'totalKills' ? 'totalKills' : 'totalWinnings';

        // Node: winnings here are winPrize + bonus (no placePoint).
        $rows = self::aggregate('all', false)
            ->sortByDesc($sortField)
            ->take($limit + 10)
            ->values();

        $users = self::usersFor($rows);

        return $rows
            ->filter(function (array $row) use ($users) {
                $user = $users->get($row['userId']);
                $username = ($user?->username ?: $row['username']) ?: '';

                return ! self::isDemoUsername((string) $username);
            })
            ->take($limit)
            ->values()
            ->map(function (array $row) use ($users, $sortField) {
                $user = $users->get($row['userId']);
                $row['username'] = $user?->username ?: $row['username'];
                $row['avatar'] = (trim((string) ($user?->avatar ?? '')) !== '' ? trim((string) $user->avatar) : $row['avatar']) ?: '';

                $extra = $sortField === 'totalKills'
                    ? ['averageScore' => round($row['totalKills'] / max($row['totalMatches'], 1), 1)]
                    : [];

                return self::toTopPlayer($row, $extra);
            })
            ->all();
    }

    /**
     * Sum of winPrize + bonus across every result entry of completed matches
     * (the Node "platform.totalWinnings" aggregate; no participant lookup).
     */
    public static function totalWinningsPaid(): float
    {
        $total = 0.0;
        foreach (self::completedMatchesWithResults() as $match) {
            foreach ((array) $match->results as $r) {
                if (! is_array($r)) {
                    continue;
                }
                $total += (float) ($r['winPrize'] ?? 0) + (float) ($r['bonus'] ?? 0);
            }
        }

        return round($total, 1);
    }

    /**
     * Completed matches that have at least one result row, optionally limited
     * to matches scheduled on/after $start.
     *
     * @return Collection<int, GameMatch>
     */
    public static function completedMatchesWithResults(?CarbonInterface $start = null): Collection
    {
        $q = GameMatch::query()
            ->select(['id', 'game_id', 'match_schedule', 'results'])
            ->where('status', 'complete')
            ->whereNotNull('results');
        if ($start) {
            $q->where('match_schedule', '>=', $start);
        }

        return $q->orderByDesc('match_schedule')
            ->get()
            ->filter(fn (GameMatch $m) => is_array($m->results) && count($m->results) > 0)
            ->values();
    }

    /**
     * Group result rows by resolved user.
     *
     * Each row: userId, username, avatar, totalWinnings, totalMatches,
     * totalKills, wins, lastPlayed (ISO-8601|null).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function aggregate(string $period = 'all', bool $includePlacePoint = true): Collection
    {
        $matches = self::completedMatchesWithResults(self::periodStart($period));

        // Resolve results.participantId -> match_participants.user_id in one query.
        $participantIds = [];
        foreach ($matches as $m) {
            foreach ((array) $m->results as $r) {
                if (is_array($r) && ! empty($r['participantId']) && is_numeric($r['participantId'])) {
                    $participantIds[] = (int) $r['participantId'];
                }
            }
        }
        $participantUser = $participantIds
            ? MatchParticipant::whereIn('id', array_unique($participantIds))->pluck('user_id', 'id')
            : collect();

        $stats = [];
        // Matches are ordered newest first, so the first snapshot seen per user is the latest.
        foreach ($matches as $m) {
            $playedAt = $m->match_schedule?->toIso8601String();
            foreach ((array) $m->results as $r) {
                if (! is_array($r)) {
                    continue;
                }
                $userId = null;
                if (! empty($r['participantId']) && is_numeric($r['participantId'])) {
                    $userId = $participantUser->get((int) $r['participantId']);
                }
                if ($userId === null && ! empty($r['userId']) && is_numeric($r['userId'])) {
                    $userId = (int) $r['userId'];
                }
                if ($userId === null) {
                    continue;
                }
                $userId = (string) $userId;

                $winnings = (float) ($r['winPrize'] ?? 0) + (float) ($r['bonus'] ?? 0);
                if ($includePlacePoint) {
                    $winnings += (float) ($r['placePoint'] ?? 0);
                }

                if (! isset($stats[$userId])) {
                    $stats[$userId] = [
                        'userId' => $userId,
                        'username' => (string) ($r['playerName'] ?? ''),
                        'avatar' => (string) ($r['avatar'] ?? ''),
                        'totalWinnings' => 0.0,
                        'totalMatches' => 0,
                        'totalKills' => 0,
                        'wins' => 0,
                        'lastPlayed' => null,
                    ];
                }
                $s = &$stats[$userId];
                $s['totalWinnings'] += $winnings;
                $s['totalMatches']++;
                $s['totalKills'] += (int) ($r['kills'] ?? 0);
                $s['wins'] += (($r['status'] ?? '') === 'winner') ? 1 : 0;
                if ($playedAt && ($s['lastPlayed'] === null || $playedAt > $s['lastPlayed'])) {
                    $s['lastPlayed'] = $playedAt;
                }
                unset($s);
            }
        }

        return collect(array_values($stats));
    }

    // ===================== internals =====================

    /** @return array<int, array<string, mixed>> */
    private static function buildLeaderboard(string $period, int $limit): array
    {
        $rows = self::aggregate($period, true)
            ->map(function (array $row) {
                $row['totalScore'] = $row['totalWinnings'] + $row['totalKills'] * 5;

                return $row;
            })
            ->sortByDesc('totalScore')
            ->take($limit)
            ->values();

        $users = self::usersFor($rows);

        return $rows->map(function (array $row, int $index) use ($users) {
            $user = $users->get($row['userId']);
            $gamesPlayed = $row['totalMatches'] ?: 1;
            $totalScore = round($row['totalScore'], 1);
            $rank = $index + 1;
            $userAvatar = trim((string) ($user?->avatar ?? ''));

            return [
                'id' => $row['userId'],
                '_id' => $row['userId'],
                'rank' => $rank,
                'username' => ($user?->username ?: $row['username']) ?: 'Player',
                // Profile photo is the source of truth — uploaded avatars win over match snapshots.
                'avatar' => $userAvatar !== '' ? $userAvatar : ($row['avatar'] ?: null),
                'totalScore' => $totalScore,
                'totalWinnings' => round($row['totalWinnings'], 1),
                'totalMatches' => $row['totalMatches'],
                'gamesPlayed' => $row['totalMatches'],
                'averageScore' => round($totalScore / $gamesPlayed, 1),
                'badge' => self::badgeForRank($rank),
                'level' => min(99, intdiv($row['totalMatches'], 3) + 1),
                'lastPlayed' => $row['lastPlayed'],
                'totalKills' => $row['totalKills'],
                'wins' => $row['wins'] ?: 0,
            ];
        })->all();
    }

    /** @return array<string, mixed> */
    private static function toTopPlayer(array $row, array $extra = []): array
    {
        $totalMatches = $row['totalMatches'] ?: 1;

        return [
            'userId' => (string) $row['userId'],
            'username' => $row['username'] ?: 'Player',
            'avatar' => $row['avatar'] ?: null,
            'totalWinnings' => round($row['totalWinnings'], 1),
            'totalMatches' => $row['totalMatches'],
            'totalKills' => $row['totalKills'],
            'winRate' => $extra['winRate'] ?? round(($row['wins'] / $totalMatches) * 100, 1),
            'averageScore' => $extra['averageScore'] ?? round($row['totalKills'] / $totalMatches, 1),
            'lastPlayed' => $row['lastPlayed'],
        ];
    }

    /** @return Collection<string, User> keyed by string id */
    private static function usersFor(Collection $rows): Collection
    {
        $ids = $rows->pluck('userId')->unique()->values()->all();
        if (! $ids) {
            return collect();
        }

        return User::whereIn('id', $ids)
            ->get(['id', 'username', 'avatar'])
            ->keyBy(fn (User $u) => (string) $u->id);
    }

    private static function periodStart(string $period): ?CarbonInterface
    {
        return match ($period) {
            'weekly' => now()->subDays(7),
            'monthly' => now()->subDays(30),
            default => null,
        };
    }

    private static function badgeForRank(int $rank): string
    {
        if ($rank === 1) {
            return 'Champion';
        }
        if ($rank <= 3) {
            return 'Elite';
        }
        if ($rank <= 10) {
            return 'Pro';
        }

        return 'Rookie';
    }

    private static function isDemoUsername(string $username): bool
    {
        $name = strtolower(trim($username));
        if ($name === '') {
            return true;
        }
        if (in_array($name, self::DEMO_USERNAME_BLOCKLIST, true)) {
            return true;
        }

        return (bool) preg_match('/^testplayer\d*$/', $name);
    }
}
