<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\DepositHistory;
use App\Models\Game;
use App\Models\GameMatch;
use App\Models\MatchParticipant;
use App\Models\User;
use App\Models\WithdrawalHistory;
use App\Support\LiveStats;
use App\Support\PlayerStats;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    private const PUBLIC_CACHE_KEY = 'public-dashboard';

    private const PUBLIC_CACHE_TTL_SECONDS = 45;

    /**
     * GET /v3/public/dashboard — public stats for the player landing.
     * Port of getPublicDashboardStats() in api/src/utils/public-dashboard.ts,
     * plus the legacy keys (totalPlayers, playersOnline, ...) kept for older consumers.
     */
    public function publicDashboard(): JsonResponse
    {
        $data = Cache::remember(self::PUBLIC_CACHE_KEY, self::PUBLIC_CACHE_TTL_SECONDS, fn () => $this->buildPublicDashboard());

        // Cast at response time (not inside the cached payload — the cache store
        // only round-trips plain arrays) so an empty map serialises as {} like Node.
        foreach (['liveCountByGame', 'upcomingCountByGame', 'participantsByGame'] as $key) {
            $data[$key] = (object) ($data[$key] ?? []);
        }

        // Module 15: genuine live counters (heartbeat presence, tz-aware "today", real statuses). Additive fields;
        // `playersOnline` used to be an estimate (2% of players) and now carries the real online count.
        $live = LiveStats::counters();
        $data['platform'] = array_merge((array) ($data['platform'] ?? []), [
            'onlineUsers' => $live['online'],
            'matchesToday' => $live['tournamentsToday'],
            'activeMatches' => $live['activeMatches'],
            'openMatches' => $live['openMatches'],
            'nextTournamentAt' => $live['nextTournamentAt'],
        ]);
        $data['online'] = $live['online'];
        $data['playersOnline'] = $live['online'];
        $data['tournamentsToday'] = $live['tournamentsToday'];
        $data['nextTournamentAt'] = $live['nextTournamentAt'];
        $data['serverTime'] = (int) floor(microtime(true) * 1000);

        return response()->json(['status' => true, 'data' => $data]);
    }

    /** @return array<string, mixed> */
    private function buildPublicDashboard(): array
    {
        $players = User::where('role_type', 'player')->count();
        $matchesToday = GameMatch::whereDate('created_at', today())->count();
        $prizePaid = (float) WithdrawalHistory::where('status', 'completed')->sum('coin_amount');

        $ongoingList = $this->ongoingMatchList(8);
        $highPrizeList = $this->visibleOpenMatches(12);

        $liveByGame = $this->countByGame(GameMatch::where('status', 'start'));
        $upcomingByGame = $this->countByGame(GameMatch::where('status', 'active'));

        $participantsAgg = MatchParticipant::query()
            ->join('matches', 'matches.id', '=', 'match_participants.match_id')
            ->whereIn('matches.status', ['active', 'start'])
            ->groupBy('matches.game_id')
            ->selectRaw('matches.game_id as game_id, count(*) as total')
            ->pluck('total', 'game_id');

        $gameNames = $this->gameNames(
            $liveByGame->keys()->merge($upcomingByGame->keys())->merge($participantsAgg->keys())
        );

        return [
            // ---- Node parity ----
            'platform' => [
                'totalWinnings' => PlayerStats::totalWinningsPaid(),
                'processedMatches' => GameMatch::where('status', 'complete')->count(),
                'ongoingMatches' => GameMatch::where('status', 'start')->count(),
                'todayJoinedUsers' => $this->countTodayJoinedUsers(),
            ],
            'liveCountByGame' => $this->byGameName($liveByGame, $gameNames),
            'upcomingCountByGame' => $this->byGameName($upcomingByGame, $gameNames),
            'participantsByGame' => $this->byGameName($participantsAgg, $gameNames),
            'topProfitPlayers' => PlayerStats::top('totalWinnings', 11),
            'topPlayers' => PlayerStats::top('totalKills', 11),
            'ongoingMatches' => $this->matchSummaries($ongoingList),
            'highPrizeMatches' => $this->matchSummaries($highPrizeList),

            // ---- legacy keys (older landing widgets) ----
            'totalPlayers' => $players,
            'playersOnline' => max(0, (int) round($players * 0.02)),
            'matchesToday' => $matchesToday,
            'prizePaid' => $prizePaid,
            'ongoingTournaments' => GameMatch::whereIn('status', ['active', 'start'])->count(),
        ];
    }

    /** Players created since the start of today in Asia/Dhaka (excluding testplayer* accounts). */
    private function countTodayJoinedUsers(): int
    {
        $start = Carbon::now('Asia/Dhaka')->startOfDay()->setTimezone(config('app.timezone', 'UTC'));

        return User::where('role_type', 'player')
            ->where('created_at', '>=', $start)
            ->whereRaw('LOWER(username) NOT LIKE ?', ['testplayer%'])
            ->count();
    }

    /** @return Collection<int|string, int> game_id => count */
    private function countByGame(Builder $query): Collection
    {
        return $query->groupBy('game_id')
            ->selectRaw('game_id, count(*) as total')
            ->pluck('total', 'game_id')
            ->map(fn ($n) => (int) $n);
    }

    /** @return Collection<string, string> game id => name */
    private function gameNames(Collection $ids): Collection
    {
        $ids = $ids->filter(fn ($id) => $id !== null && $id !== '')->unique()->values();
        if ($ids->isEmpty()) {
            return collect();
        }

        return Game::whereIn('id', $ids->all())->pluck('name', 'id')->mapWithKeys(fn ($name, $id) => [(string) $id => $name]);
    }

    /** @return array<string, int> */
    private function byGameName(Collection $counts, Collection $names): array
    {
        $out = [];
        foreach ($counts as $gameId => $count) {
            $name = $names->get((string) $gameId);
            if ($name) {
                $out[$name] = (int) $count;
            }
        }

        return $out;
    }

    /** Newest open rooms first, then fill with the highest prize so a fresh match is not hidden. */
    private function visibleOpenMatches(int $limit = 12): Collection
    {
        $newest = GameMatch::whereIn('status', ['active', 'start'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
        if ($newest->count() >= $limit) {
            return $newest;
        }

        $byPrize = GameMatch::whereIn('status', ['active', 'start'])
            ->whereNotIn('id', $newest->pluck('id')->all())
            ->orderByRaw('(entry_fee * total_player) desc')
            ->orderByDesc('created_at')
            ->limit($limit - $newest->count())
            ->get();

        return $newest->concat($byPrize);
    }

    /** One highest-prize match per game for the given statuses (up to $limit titles). */
    private function topMatchPerGame(array $statuses, int $limit): Collection
    {
        return GameMatch::whereIn('status', $statuses)
            ->orderByRaw('(entry_fee * total_player) desc')
            ->orderBy('match_schedule')
            ->get()
            ->unique('game_id')
            ->sortByDesc(fn (GameMatch $m) => (float) $m->entry_fee * (int) $m->total_player)
            ->take($limit)
            ->values();
    }

    /** Real rooms used to fill the live rail: live first, then open, then finished. */
    private function matchFill(string $status, int $limit, array $excludeIds): Collection
    {
        if ($limit <= 0) {
            return collect();
        }
        $q = GameMatch::where('status', $status);
        if ($excludeIds) {
            $q->whereNotIn('id', $excludeIds);
        }
        if ($status === 'complete') {
            $q->orderByDesc('match_schedule');
        } else {
            $q->orderByRaw('(entry_fee * total_player) desc')->orderBy('match_schedule');
        }

        return $q->limit($limit)->get();
    }

    /** Live battles rail: live rooms first (one per game), then open rooms, then finished rooms. */
    private function ongoingMatchList(int $limit = 5): Collection
    {
        $picked = $this->topMatchPerGame(['start'], $limit);

        foreach (['start', 'active', 'complete'] as $status) {
            if ($picked->count() >= $limit) {
                break;
            }
            $picked = $picked->concat($this->matchFill($status, $limit - $picked->count(), $picked->pluck('id')->all()));
        }

        return $picked->take($limit)->values();
    }

    /** @return array<int, array<string, mixed>> */
    private function matchSummaries(Collection $matches): array
    {
        if ($matches->isEmpty()) {
            return [];
        }

        $counts = MatchParticipant::whereIn('match_id', $matches->pluck('id')->all())
            ->groupBy('match_id')
            ->selectRaw('match_id, count(*) as total')
            ->pluck('total', 'match_id');
        $names = $this->gameNames($matches->pluck('game_id'));

        return $matches->map(fn (GameMatch $m) => [
            'id' => (string) $m->id,
            'gameId' => (string) $m->game_id,
            'matchName' => $m->match_name,
            'teamType' => $m->team_type,
            'gameMode' => $m->game_mode,
            'matchSchedule' => $m->match_schedule?->toIso8601String(),
            'status' => $m->status,
            'entryFee' => (float) $m->entry_fee,
            'perKill' => (float) $m->per_kill,
            'totalPlayer' => (int) $m->total_player,
            'prizeEstimate' => round((float) $m->entry_fee * (int) $m->total_player, 1),
            'banner' => $m->banner ?: '',
            'gameName' => $names->get((string) $m->game_id) ?? '',
            'participantsCount' => (int) ($counts[$m->id] ?? 0),
        ])->all();
    }

    /** Admin dashboard. */
    public function dashboard(): JsonResponse
    {
        return response()->json([
            'status' => true,
            'data' => [
                'users' => [
                    'total' => User::count(),
                    'players' => User::where('role_type', 'player')->count(),
                    'verified' => User::where('email_verified', true)->count(),
                    'premium' => User::where('is_premium', true)->count(),
                ],
                'deposits' => [
                    'pending' => DepositHistory::where('status', 'pending')->count(),
                    'pendingAmount' => (float) DepositHistory::where('status', 'pending')->sum('coin_amount'),
                    'completedAmount' => (float) DepositHistory::where('status', 'completed')->sum('coin_amount'),
                ],
                'withdrawals' => [
                    'pending' => WithdrawalHistory::where('status', 'pending')->count(),
                    'pendingAmount' => (float) WithdrawalHistory::where('status', 'pending')->sum('coin_amount'),
                    'completedAmount' => (float) WithdrawalHistory::where('status', 'completed')->sum('coin_amount'),
                ],
                'matches' => [
                    'total' => GameMatch::count(),
                    'active' => GameMatch::whereIn('status', ['active', 'start'])->count(),
                    'participants' => MatchParticipant::count(),
                ],
                'revenue' => [
                    'coinsInWallets' => (float) User::sum('balance'),
                ],
            ],
        ]);
    }
}
