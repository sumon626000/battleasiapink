<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\BalanceHistory;
use App\Models\Game;
use App\Models\GameMatch;
use App\Models\MatchParticipant;
use App\Models\User;
use App\Support\Input;
use App\Support\Ledger;
use App\Support\Realtime;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MatchController extends Controller
{
    private const GAME_COLUMNS = ['name', 'package_name', 'image', 'logo', 'can_create_challenge', 'status', 'coming_soon', 'id_prefix', 'rules'];

    private const MATCH_COLUMNS = [
        'game_id', 'game_mode', 'room_id', 'password', 'match_name', 'match_url', 'match_schedule',
        'kill_rate_type', 'entry_fee', 'total_player', 'team_type', 'per_kill', 'match_type', 'map', 'total_kills',
        'banner', 'prize_description', 'match_sponsor', 'match_description', 'match_private_description',
        'premium_only', 'platform_fee_percent', 'status',
    ];

    // ---------- games ----------
    public function games(Request $request): JsonResponse
    {
        $q = Game::query();
        if ($s = trim((string) $request->query('search', ''))) {
            $q->where(function ($w) use ($s) {
                $w->where('name', 'like', "%{$s}%")->orWhere('package_name', 'like', "%{$s}%")->orWhere('id_prefix', 'like', "%{$s}%");
            });
        }
        $limit = max(1, min(200, (int) $request->query('limit', 100)));
        $rows = $q->orderByDesc('id')->limit($limit)->get()->map(fn ($g) => $this->serializeGame($g));

        return response()->json(['status' => true, 'data' => $rows, 'pagination' => ['total' => $rows->count()]]);
    }

    public function showGame(string $id): JsonResponse
    {
        $g = Game::find($id);
        if (! $g) {
            return response()->json(['status' => false, 'message' => 'Game not found'], 404);
        }

        return response()->json(['status' => true, 'data' => $this->serializeGame($g)]);
    }

    public function storeGame(Request $request): JsonResponse
    {
        $attrs = $this->gameAttributes($request);
        if (empty($attrs['name']) || empty($attrs['package_name']) || empty($attrs['id_prefix'])) {
            return response()->json(['status' => false, 'message' => 'Name, package name and id prefix are required'], 400);
        }
        $g = Game::create($attrs);

        return response()->json(['status' => true, 'data' => $this->serializeGame($g)], 201);
    }

    public function updateGame(Request $request, string $id): JsonResponse
    {
        $g = Game::find($id);
        if (! $g) {
            return response()->json(['status' => false, 'message' => 'Game not found'], 404);
        }
        $g->fill($this->gameAttributes($request))->save();

        return response()->json(['status' => true, 'data' => $this->serializeGame($g)]);
    }

    public function destroyGame(string $id): JsonResponse
    {
        $g = Game::find($id);
        if (! $g) {
            return response()->json(['status' => false, 'message' => 'Game not found'], 404);
        }
        $g->delete();

        return response()->json(['status' => true, 'message' => 'Game deleted']);
    }

    /** Accept camelCase (admin FE / Node contract) and snake_case; Node stored game.status as boolean. */
    private function gameAttributes(Request $request): array
    {
        $attrs = Input::pick($request, self::GAME_COLUMNS);
        foreach (['can_create_challenge', 'coming_soon'] as $b) {
            if (array_key_exists($b, $attrs)) {
                $attrs[$b] = filter_var($attrs[$b], FILTER_VALIDATE_BOOLEAN);
            }
        }
        if (array_key_exists('status', $attrs)) {
            $s = $attrs['status'];
            if (is_bool($s) || is_numeric($s) || in_array(strtolower((string) $s), ['true', 'false'], true)) {
                $attrs['status'] = filter_var($s, FILTER_VALIDATE_BOOLEAN) ? 'active' : 'inactive';
            }
        }
        // ConvertEmptyStringsToNull turns "" into null; these columns are NOT NULL.
        foreach (['name', 'package_name', 'id_prefix', 'image', 'logo'] as $t) {
            if (array_key_exists($t, $attrs)) {
                $attrs[$t] = trim((string) ($attrs[$t] ?? ''));
            }
        }
        if (array_key_exists('rules', $attrs)) {
            $attrs['rules'] = (string) ($attrs['rules'] ?? '');
        }

        return $attrs;
    }

    // ---------- matches ----------
    public function matches(Request $request): JsonResponse
    {
        $q = GameMatch::query();
        if ($s = $request->query('status')) {
            $q->where('status', $s);
        }
        if ($gid = $request->query('gameId', $request->query('game_id'))) {
            $q->where('game_id', $gid);
        }
        if ($search = trim((string) $request->query('search', ''))) {
            $q->where(function ($w) use ($search) {
                $w->where('match_name', 'like', "%{$search}%")->orWhere('room_id', 'like', "%{$search}%")->orWhere('map', 'like', "%{$search}%");
            });
        }
        $total = (clone $q)->count();
        $limit = max(1, min(500, (int) $request->query('limit', 200)));
        $page = max(1, (int) $request->query('page', 1));
        $matches = $q->orderByDesc('id')->skip(($page - 1) * $limit)->limit($limit)->get();

        $names = Game::whereIn('id', $matches->pluck('game_id')->unique())->pluck('name', 'id');
        $joined = MatchParticipant::whereIn('match_id', $matches->pluck('id'))
            ->select('match_id', DB::raw('count(*) as c'))->groupBy('match_id')->pluck('c', 'match_id');

        $rows = $matches->map(function (GameMatch $m) use ($names, $joined) {
            $row = $this->serializeMatch($m, $names[$m->game_id] ?? '', (int) ($joined[$m->id] ?? 0));
            $row['joined'] = $row['participantsCount'];

            return $row;
        });

        return response()->json(['status' => true, 'data' => ['results' => $rows, 'count' => $total], 'pagination' => ['total' => $total]]);
    }

    public function showMatch(string $id): JsonResponse
    {
        $m = GameMatch::find($id);
        if (! $m) {
            return response()->json(['status' => false, 'message' => 'Match not found'], 404);
        }

        return response()->json(['status' => true, 'data' => $this->serializeMatch($m, $this->gameName($m))]);
    }

    public function storeMatch(Request $request): JsonResponse
    {
        $attrs = $this->matchAttributes($request);
        if (empty($attrs['game_id']) || empty($attrs['match_name'])) {
            return response()->json(['status' => false, 'message' => 'Game and match name are required'], 400);
        }
        $game = Game::find($attrs['game_id']);
        if (! $game) {
            return response()->json(['status' => false, 'message' => 'Game not found'], 404);
        }

        // Node defaults for a brand-new match.
        $attrs += [
            'game_mode' => 'classic', 'room_id' => '', 'password' => '', 'match_url' => '',
            'match_schedule' => now(), 'kill_rate_type' => 'automatic', 'entry_fee' => 0, 'total_player' => 100,
            'team_type' => 'solo', 'per_kill' => 1, 'match_type' => 'paid', 'map' => '', 'banner' => '',
            'prize_description' => '', 'match_sponsor' => '', 'match_description' => '', 'match_private_description' => '',
            'premium_only' => false, 'platform_fee_percent' => 5, 'status' => 'active',
        ];
        if ((int) $attrs['total_player'] <= 0) {
            $attrs['total_player'] = 100;
        }

        $m = GameMatch::create($attrs);

        return response()->json(['status' => true, 'data' => $this->serializeMatch($m, $game->name)], 201);
    }

    public function updateMatch(Request $request, string $id): JsonResponse
    {
        $m = GameMatch::find($id);
        if (! $m) {
            return response()->json(['status' => false, 'message' => 'Match not found'], 404);
        }
        $attrs = $this->matchAttributes($request);
        if (array_key_exists('game_id', $attrs) && ! Game::whereKey($attrs['game_id'])->exists()) {
            return response()->json(['status' => false, 'message' => 'Game not found'], 404);
        }

        $requested = $attrs['status'] ?? null;
        if ($requested === 'complete' && ! $m->winnings_distributed && $this->hasUnsettledPayout($m)) {
            return response()->json(['status' => false, 'message' => 'Distribute winnings before marking the match complete'], 400);
        }
        if ($requested === 'cancel' && $m->winnings_distributed && ! $m->entries_refunded) {
            return response()->json(['status' => false, 'message' => 'Cannot refund after winnings were distributed'], 400);
        }
        if ($requested === 'cancel' && ! $m->entries_refunded && ! $m->winnings_distributed
            && MatchParticipant::where('match_id', $m->id)->where('entry_fee', '>', 0)->exists()) {
            $this->refundEntries($m);
            $m->refresh();
        }

        $prevRoom = trim((string) $m->room_id);
        $prevStatus = $m->status;
        $m->fill($attrs)->save();

        $nextRoom = trim((string) $m->room_id);
        $userIds = MatchParticipant::where('match_id', $m->id)->pluck('user_id');
        if ($nextRoom !== '' && $nextRoom !== $prevRoom) {
            foreach ($userIds as $uid) {
                Realtime::toUser($uid, 'match-room-ready', ['matchId' => (string) $m->id, 'matchName' => $m->match_name]);
            }
        } elseif ($prevStatus !== 'start' && $m->status === 'start') {
            foreach ($userIds as $uid) {
                Realtime::toUser($uid, 'match-started', ['matchId' => (string) $m->id, 'matchName' => $m->match_name]);
            }
        }

        return response()->json(['status' => true, 'data' => $this->serializeMatch($m, $this->gameName($m))]);
    }

    public function destroyMatch(string $id): JsonResponse
    {
        $m = GameMatch::find($id);
        if (! $m) {
            return response()->json(['status' => false, 'message' => 'Match not found'], 404);
        }
        if ($this->hasUnsettledPayout($m)) {
            return response()->json(['status' => false, 'message' => 'Refund paid entries or distribute winnings before deleting this match'], 400);
        }
        MatchParticipant::where('match_id', $m->id)->delete();
        $m->delete();

        return response()->json(['status' => true, 'message' => 'Match deleted']);
    }

    /** Normalise the admin form body (camelCase) into column => value. */
    private function matchAttributes(Request $request): array
    {
        $attrs = Input::pick($request, self::MATCH_COLUMNS);

        foreach (['entry_fee', 'per_kill', 'platform_fee_percent'] as $f) {
            if (array_key_exists($f, $attrs)) {
                $attrs[$f] = (float) $attrs[$f];
            }
        }
        foreach (['total_player', 'total_kills'] as $i) {
            if (array_key_exists($i, $attrs)) {
                $attrs[$i] = $attrs[$i] === null || $attrs[$i] === '' ? null : (int) $attrs[$i];
            }
        }
        if (array_key_exists('premium_only', $attrs)) {
            $attrs['premium_only'] = filter_var($attrs['premium_only'], FILTER_VALIDATE_BOOLEAN);
        }
        if (array_key_exists('match_schedule', $attrs)) {
            try {
                $attrs['match_schedule'] = $attrs['match_schedule'] ? Carbon::parse($attrs['match_schedule']) : now();
            } catch (\Throwable) {
                unset($attrs['match_schedule']);
            }
        }
        if (array_key_exists('game_mode', $attrs) && ! in_array($attrs['game_mode'], ['classic', 'tdm'], true)) {
            $attrs['game_mode'] = 'classic';
        }
        if (array_key_exists('kill_rate_type', $attrs) && ! in_array($attrs['kill_rate_type'], ['automatic', 'manual'], true)) {
            $attrs['kill_rate_type'] = 'automatic';
        }
        if (array_key_exists('match_type', $attrs) && ! in_array($attrs['match_type'], ['free', 'paid'], true)) {
            $attrs['match_type'] = 'paid';
        }
        if (array_key_exists('status', $attrs) && ! in_array($attrs['status'], ['active', 'deactive', 'start', 'complete', 'cancel'], true)) {
            unset($attrs['status']);
        }
        foreach (['room_id', 'password', 'match_name', 'match_url', 'map', 'banner', 'prize_description', 'match_sponsor', 'match_description', 'match_private_description', 'team_type'] as $s) {
            if (array_key_exists($s, $attrs)) {
                $attrs[$s] = trim((string) ($attrs[$s] ?? ''));
            }
        }
        if (array_key_exists('total_kills', $attrs) && $attrs['total_kills'] === null) {
            unset($attrs['total_kills']);
        }
        $attrs += \App\Support\M01\Tournament::adminAttributes($request); // M01: room release override, rules, series/round

        return $attrs;
    }

    public function participants(Request $request, string $id): JsonResponse
    {
        $q = MatchParticipant::where('match_id', $id);
        if ($s = trim((string) $request->query('search', ''))) {
            $q->where(function ($w) use ($s) {
                $w->where('username', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")->orWhere('pubg_id', 'like', "%{$s}%");
            });
        }
        $count = (clone $q)->count();
        $limit = max(1, min(500, (int) $request->query('limit', 100)));
        $rows = $q->orderByDesc('joined_at')->limit($limit)->get()->map(fn ($p) => [
            'id' => (string) $p->id, '_id' => (string) $p->id,
            'userId' => (string) $p->user_id, 'username' => $p->username, 'email' => $p->email, 'avatar' => $p->avatar,
            'pubgId' => $p->pubg_id, 'entryFee' => (float) $p->entry_fee,
            'placement' => $p->placement, 'kills' => (int) $p->kills, 'points' => (int) $p->points, 'ready' => (bool) $p->ready,
            'joinedAt' => $p->joined_at?->toIso8601String(),
        ]);

        return response()->json(['status' => true, 'data' => ['participants' => $rows, 'count' => $count]]);
    }

    /** PUT /matches/{id}/entries — admin result sheet (Node: match.results + participant placement/kills). */
    public function entries(Request $request, string $id): JsonResponse
    {
        $m = GameMatch::find($id);
        if (! $m) {
            return response()->json(['status' => false, 'message' => 'Match not found'], 404);
        }
        $entries = $request->input('entries', $request->json()->all());
        if (! is_array($entries) || (count($entries) && ! array_is_list($entries))) {
            return response()->json(['status' => false, 'message' => 'Entries array is required'], 400);
        }

        $m->results = $this->normalizeResults($entries);
        $m->save();
        $this->syncParticipants($m);
        \App\Support\M01\Tournament::afterResultsSaved($m); // M01: result_published event

        return response()->json(['status' => true, 'data' => $this->serializeMatch($m, $this->gameName($m))]);
    }

    /** PUT /matches/{id}/results — description/screenshots (+ optional results). */
    public function setResults(Request $request, string $id): JsonResponse
    {
        $m = GameMatch::find($id);
        if (! $m) {
            return response()->json(['status' => false, 'message' => 'Match not found'], 404);
        }
        if (is_string($request->input('resultDescription', $request->input('result_description')))) {
            $m->result_description = (string) $request->input('resultDescription', $request->input('result_description'));
        }
        $shots = $request->input('screenshots', $request->input('resultScreenshots'));
        if (is_array($shots)) {
            $m->result_screenshots = array_values(array_map('strval', $shots));
        }
        if (is_array($request->input('results'))) {
            $m->results = $this->normalizeResults($request->input('results'));
        }
        if ($request->filled('status') && in_array($request->input('status'), ['active', 'deactive', 'start', 'complete', 'cancel'], true)) {
            $m->status = (string) $request->input('status');
        }
        $m->save();
        $this->syncParticipants($m);
        \App\Support\M01\Tournament::afterResultsSaved($m); // M01: result_published event

        return response()->json(['status' => true, 'data' => $this->serializeMatch($m, $this->gameName($m))]);
    }

    private function normalizeResults(array $entries): array
    {
        $out = [];
        foreach ($entries as $e) {
            if (! is_array($e)) {
                continue;
            }
            $placement = $e['placement'] ?? null;
            $out[] = [
                'participantId' => isset($e['participantId']) ? (string) $e['participantId'] : null,
                'userId' => isset($e['userId']) ? (string) $e['userId'] : null,
                'pubgId' => (string) ($e['pubgId'] ?? ''),
                'playerName' => (string) ($e['playerName'] ?? ''),
                'avatar' => (string) ($e['avatar'] ?? ''),
                'status' => ($e['status'] ?? '') === 'lose' ? 'lose' : 'winner',
                'placement' => $placement === null || $placement === '' ? null : (int) $placement,
                'kills' => (int) ($e['kills'] ?? 0),
                'points' => (float) ($e['points'] ?? 0),
                'placePoint' => (float) ($e['placePoint'] ?? 0),
                'winPrize' => (float) ($e['winPrize'] ?? 0),
                'bonus' => (float) ($e['bonus'] ?? 0),
                'refund' => (float) ($e['refund'] ?? 0),
            ];
        }

        return $out;
    }

    /** Resolve a result row to its MatchParticipant (participantId preferred, userId fallback). */
    private function participantFor(GameMatch $m, array $r): ?MatchParticipant
    {
        if (! empty($r['participantId'])) {
            $p = MatchParticipant::where('match_id', $m->id)->whereKey($r['participantId'])->first();
            if ($p) {
                return $p;
            }
        }
        if (! empty($r['userId'])) {
            return MatchParticipant::where('match_id', $m->id)->where('user_id', $r['userId'])->first();
        }

        return null;
    }

    private function syncParticipants(GameMatch $m): void
    {
        foreach ((array) $m->results as $r) {
            $p = $this->participantFor($m, $r);
            if ($p) {
                $p->placement = $r['placement'] ?? null;
                $p->kills = (int) ($r['kills'] ?? 0);
                $p->points = (int) round((float) ($r['points'] ?? 0));
                $p->save();
            }
        }
    }

    private static function payout(array $r): float
    {
        return round((float) ($r['winPrize'] ?? 0) + (float) ($r['bonus'] ?? 0) + (float) ($r['placePoint'] ?? 0), 2);
    }

    private function hasUnsettledPayout(GameMatch $m): bool
    {
        if ($m->winnings_distributed || $m->entries_refunded) {
            return false;
        }
        if (MatchParticipant::where('match_id', $m->id)->where('entry_fee', '>', 0)->exists()) {
            return true;
        }
        foreach ((array) $m->results as $r) {
            if (self::payout((array) $r) > 0) {
                return true;
            }
        }

        return false;
    }

    public function distributeWinnings(string $id): JsonResponse
    {
        $out = DB::transaction(function () use ($id) {
            $m = GameMatch::whereKey($id)->lockForUpdate()->first();
            if (! $m) {
                return 'notfound';
            }
            if ($m->winnings_distributed) {
                return 'already';
            }
            if ($m01Block = \App\Support\M01\Tournament::payoutBlocker($m)) { // M01: verified proof required (setting)
                return 'blocked:'.$m01Block;
            }
            $m01Credits = [];
            foreach ((array) $m->results as $r) {
                $r = (array) $r;
                $prize = self::payout($r);
                if ($prize <= 0) {
                    continue;
                }
                $p = $this->participantFor($m, $r);
                if (! $p) {
                    continue;
                }
                $user = User::whereKey($p->user_id)->lockForUpdate()->first();
                if (! $user) {
                    continue;
                }
                $before = (float) $user->balance;
                $user->balance = round($before + $prize, 2);
                $user->save();
                $m01Credits[(int) $user->id] = ($m01Credits[(int) $user->id] ?? 0) + $prize;
                Ledger::transfer("match:{$m->id}:pool", Ledger::userWallet($user->id), $prize, (int) $user->id, 'match_winnings', (string) $m->id, "prize-{$m->id}-{$p->id}");
                BalanceHistory::create([
                    'user_id' => $user->id, 'amount' => $prize, 'type' => 'deposit',
                    'balance_before' => $before, 'balance_after' => $user->balance,
                    'detail' => ['reason' => 'match_winnings', 'matchId' => (string) $m->id, 'matchName' => $m->match_name],
                ]);
                Realtime::balance($user->id, (float) $user->balance);
                Realtime::toUser($user->id, 'match-winnings', ['matchId' => (string) $m->id, 'matchName' => $m->match_name, 'amount' => $prize]);
            }
            $m->winnings_distributed = true;
            $m->status = 'complete';
            $m->save();
            \App\Support\M01\Tournament::afterWinningsDistributed($m, $m01Credits); // M01: proofs → credited + prize events

            return $m;
        });
        if ($out instanceof GameMatch) {
            \App\Support\Xp::hookMatchCompleted($out->id); // M04 XP: win + kills (never throws)
            \App\Support\M07\SquadService::onSquadMatchCompleted((int) $out->id); // M07: squad match history + wins (idempotent, never throws)
            \App\Support\M10\Referral::hookMatchCompleted($out->id); // M10: referral qualification (never throws)
        }

        return match (true) {
            $out === 'notfound' => response()->json(['status' => false, 'message' => 'Match not found'], 404),
            $out === 'already' => response()->json(['status' => false, 'message' => 'Winnings already distributed'], 400),
            is_string($out) && str_starts_with($out, 'blocked:') => response()->json(['status' => false, 'message' => substr($out, 8)], 400),
            default => response()->json(['status' => true, 'data' => $this->serializeMatch($out, $this->gameName($out))]),
        };
    }

    public function refund(string $id): JsonResponse
    {
        $m = GameMatch::find($id);
        if (! $m) {
            return response()->json(['status' => false, 'message' => 'Match not found'], 404);
        }
        if ($m->entries_refunded) {
            return response()->json(['status' => false, 'message' => 'Entries already refunded'], 400);
        }
        if ($m->winnings_distributed) {
            return response()->json(['status' => false, 'message' => 'Cannot refund after winnings were distributed'], 400);
        }
        $refunded = $this->refundEntries($m);
        $m->refresh();
        $data = $this->serializeMatch($m, $this->gameName($m));
        $data['refunded'] = $refunded;

        return response()->json(['status' => true, 'data' => $data]);
    }

    /** Refund every paid entry, mark the match cancelled. Returns the number of refunds. */
    private function refundEntries(GameMatch $match): int
    {
        return DB::transaction(function () use ($match) {
            $m = GameMatch::whereKey($match->id)->lockForUpdate()->first();
            if (! $m || $m->entries_refunded) {
                return 0;
            }
            $n = 0;
            foreach (MatchParticipant::where('match_id', $m->id)->get() as $p) {
                $fee = round((float) $p->entry_fee, 2);
                if ($fee <= 0) {
                    continue;
                }
                $user = User::whereKey($p->user_id)->lockForUpdate()->first();
                if (! $user) {
                    continue;
                }
                $before = (float) $user->balance;
                $user->balance = round($before + $fee, 2);
                $user->save();
                Ledger::transfer("match:{$m->id}:pool", Ledger::userWallet($user->id), $fee, (int) $user->id, 'match_join_reversal', (string) $m->id, "refund-{$m->id}-{$p->user_id}");
                BalanceHistory::create([
                    'user_id' => $user->id, 'amount' => $fee, 'type' => 'deposit',
                    'balance_before' => $before, 'balance_after' => $user->balance,
                    'detail' => ['reason' => 'match_entry_refund', 'matchId' => (string) $m->id, 'matchName' => $m->match_name],
                ]);
                Realtime::balance($user->id, (float) $user->balance);
                Realtime::toUser($user->id, 'match-refund', ['matchId' => (string) $m->id, 'matchName' => $m->match_name, 'amount' => $fee]);
                $n++;
            }
            $m->entries_refunded = true;
            $m->status = 'cancel';
            $m->save();
            \App\Support\M01\Tournament::afterRefund($m); // M01: cancelled + refund events

            return $n;
        });
    }

    // ---------- serializers ----------
    private function gameName(GameMatch $m): string
    {
        return (string) (Game::whereKey($m->game_id)->value('name') ?? '');
    }

    private function serializeGame(Game $g): array
    {
        return [
            'id' => (string) $g->id, '_id' => (string) $g->id,
            'name' => $g->name, 'packageName' => $g->package_name, 'image' => $g->image ?: '', 'logo' => $g->logo ?: '',
            'canCreateChallenge' => (bool) $g->can_create_challenge,
            'status' => $g->status !== 'inactive' && $g->status !== 'false' && $g->status !== '0',
            'statusLabel' => $g->status,
            'comingSoon' => (bool) $g->coming_soon, 'idPrefix' => $g->id_prefix, 'rules' => $g->rules ?? '',
            'createdAt' => $g->created_at?->toIso8601String(), 'updatedAt' => $g->updated_at?->toIso8601String(),
        ];
    }

    private function serializeMatch(GameMatch $m, string $gameName = '', ?int $participantsCount = null): array
    {
        return [
            'id' => (string) $m->id, '_id' => (string) $m->id,
            'gameId' => (string) $m->game_id, 'gameName' => $gameName, 'gameMode' => $m->game_mode,
            'roomId' => $m->room_id, 'password' => $m->password,
            'matchName' => $m->match_name, 'matchUrl' => $m->match_url ?: '',
            'matchSchedule' => $m->match_schedule?->toIso8601String(),
            'killRateType' => $m->kill_rate_type,
            'entryFee' => (float) $m->entry_fee, 'totalPlayer' => (int) $m->total_player,
            'teamType' => $m->team_type, 'perKill' => (float) $m->per_kill, 'matchType' => $m->match_type,
            'map' => $m->map, 'totalKills' => $m->total_kills, 'banner' => $m->banner ?: '',
            'prizeDescription' => $m->prize_description ?: '', 'matchSponsor' => $m->match_sponsor ?: '',
            'matchDescription' => $m->match_description ?: '', 'matchPrivateDescription' => $m->match_private_description ?: '',
            'resultDescription' => $m->result_description ?: '', 'resultScreenshots' => $m->result_screenshots ?: [],
            'premiumOnly' => (bool) $m->premium_only, 'platformFeePercent' => (float) $m->platform_fee_percent,
            'status' => $m->status, 'results' => $m->results ?: [],
            'winningsDistributed' => (bool) $m->winnings_distributed, 'entriesRefunded' => (bool) $m->entries_refunded,
            'participantsCount' => $participantsCount ?? MatchParticipant::where('match_id', $m->id)->count(),
            'createdAt' => $m->created_at?->toIso8601String(), 'updatedAt' => $m->updated_at?->toIso8601String(),
        ] + \App\Support\M01\Tournament::matchExtras($m); // M01
    }
}
