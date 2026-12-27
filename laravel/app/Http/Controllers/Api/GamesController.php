<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\GameMatch;
use App\Models\MatchChatMessage;
use App\Models\MatchParticipant;
use App\Models\MatchReport;
use App\Models\User;
use App\Support\Jwt;
use App\Support\Realtime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class GamesController extends Controller
{
    // ---- GET /v2/games ----
    public function games(): JsonResponse
    {
        $games = Game::orderBy('coming_soon')->orderBy('name')->get();

        return response()->json([
            'status' => true,
            'data' => $games->map(fn (Game $g) => $this->serializeGame($g))->all(),
        ]);
    }

    private function recentWinners(): JsonResponse
    {
        // Include published results before settlement and legacy completed matches.
        $matches = GameMatch::query()
            ->select(['id','game_id','match_name','status','results','results_published_at','ended_at','match_schedule'])
            ->whereNotNull('results')
            ->whereIn('status', ['active','start','complete'])
            ->where(fn ($q) => $q->whereNotNull('results_published_at')->orWhere('status', 'complete'))
            ->orderByRaw('COALESCE(results_published_at, ended_at, match_schedule) DESC')
            ->orderByDesc('id')->lazy(20);

        $rows = [];
        foreach ($matches as $match) {
            $winner = collect($match->results)->first(fn ($p) =>
                ($p['status'] ?? '') === 'winner' && (int) ($p['placement'] ?? 0) === 1 && ! empty($p['playerName'])
            );
            if (! $winner) {
                continue;
            }
            $rows[] = [
                'id' => (string) $match->id, 'gameId' => (string) $match->game_id,
                'matchName' => $match->match_name, 'status' => $match->status,
                'resultsPublishedAt' => $match->results_published_at?->toIso8601String(),
                'endedAt' => $match->ended_at?->toIso8601String(),
                'matchSchedule' => $match->match_schedule?->toIso8601String(),
                'results' => [array_intersect_key($winner, array_flip([
                    'userId','playerName','avatar','status','placement','winPrize','bonus','placePoint','refund',
                ]))],
            ];
            if (count($rows) === 8) {
                break;
            }
        }
        return response()->json(['status' => true, 'data' => $rows])->header('Cache-Control', 'no-store');
    }

    // ---- GET /v2/games/matches?gameId=&status= ----
    public function matches(Request $request): JsonResponse
    {
        if ($request->boolean('recentWinners')) {
            return $this->recentWinners();
        }
        $q = GameMatch::query();

        // Node: status in active|start|complete unless a specific status is requested.
        $status = (string) $request->query('status', '');
        if ($status !== '' && in_array($status, ['active', 'deactive', 'start', 'complete', 'cancel'], true)) {
            $q->where('status', $status);
        } else {
            $q->whereIn('status', ['active', 'start', 'complete']);
        }

        $gameId = $request->query('gameId', $request->query('game_id'));
        if ($gameId !== null && $gameId !== '') {
            $q->where('game_id', $this->resolveGameId((string) $gameId));
        }
        if ($type = (string) $request->query('matchType', $request->query('type', ''))) {
            if (in_array($type, ['free', 'paid'], true)) {
                $q->where('match_type', $type);
            }
        }
        if ($mode = (string) $request->query('gameMode', '')) {
            if (in_array($mode, ['classic', 'tdm'], true)) {
                $q->where('game_mode', $mode);
            }
        }
        if ($team = (string) $request->query('teamType', '')) {
            $q->where('team_type', $team);
        }

        $limit = max(1, min(200, (int) $request->query('limit', 200)));
        $matches = $q->orderByDesc('id')->limit($limit)->get();

        $names = Game::whereIn('id', $matches->pluck('game_id')->unique())->pluck('name', 'id');
        $ids = $matches->pluck('id');
        $counts = MatchParticipant::whereIn('match_id', $ids)
            ->select('match_id', DB::raw('count(*) as c'))->groupBy('match_id')->pluck('c', 'match_id');

        $viewer = $this->optionalUser($request);
        $joined = $viewer
            ? MatchParticipant::whereIn('match_id', $ids)->where('user_id', $viewer->id)->pluck('match_id')->map(fn ($v) => (int) $v)->all()
            : [];

        return response()->json([
            'status' => true,
            'data' => $matches->map(function (GameMatch $m) use ($names, $counts, $joined) {
                $row = $this->serializeMatchPublic($m, $names[$m->game_id] ?? '');
                $row['participantsCount'] = (int) ($counts[$m->id] ?? 0);
                $row['isJoined'] = in_array((int) $m->id, $joined, true);
                $row += \App\Support\M01\Tournament::matchExtras($m, false); // M01

                return $row;
            })->all(),
        ]);
    }

    /** Accept a numeric id, or a package name / id prefix / name slug the FE may pass. */
    private function resolveGameId(string $raw): int
    {
        if (ctype_digit($raw)) {
            return (int) $raw;
        }
        $g = Game::where('package_name', $raw)
            ->orWhereRaw('lower(id_prefix) = ?', [strtolower($raw)])
            ->orWhereRaw("lower(replace(name, ' ', '')) = ?", [strtolower(str_replace(' ', '', $raw))])
            ->first(['id']);

        return $g ? (int) $g->id : 0;
    }

    /** Viewer from a bearer token when the route is public (no jwt.auth). */
    private function optionalUser(Request $request): ?User
    {
        if ($u = $request->attributes->get('authUser')) {
            return $u;
        }
        $header = (string) $request->header('Authorization', '');
        $token = str_starts_with($header, 'Bearer ') ? substr($header, 7) : ($header ?: $request->cookie(config('battleasia.cookie.access')));
        if (! $token) {
            return null;
        }
        $payload = Jwt::verify($token);
        if (! $payload || empty($payload['userId']) || ($payload['typ'] ?? null) === 'refresh') {
            return null;
        }

        return User::find($payload['userId']);
    }

    // ---- GET /v2/games/matches/{id}/chat (authed, participants only) ----
    public function chat(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $match = GameMatch::find($id);
        if (! $match) {
            return response()->json(['status' => false, 'message' => 'Match not found'], 404);
        }
        if (! MatchParticipant::where('match_id', $match->id)->where('user_id', $user->id)->exists()) {
            return response()->json(['status' => false, 'message' => 'Join the match first'], 403);
        }
        $rows = MatchChatMessage::where('match_id', $match->id)->orderBy('id')->limit(200)->get();

        return response()->json(['status' => true, 'data' => $rows->map(fn ($r) => $this->serializeChat($r))->all()]);
    }

    // ---- POST /v2/games/matches/{id}/chat ----
    public function sendChat(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $message = trim((string) $request->input('message', ''));
        if ($message === '') {
            return response()->json(['status' => false, 'message' => 'Message required'], 400);
        }
        $match = GameMatch::find($id);
        if (! $match) {
            return response()->json(['status' => false, 'message' => 'Match not found'], 404);
        }
        if (! MatchParticipant::where('match_id', $match->id)->where('user_id', $user->id)->exists()) {
            return response()->json(['status' => false, 'message' => 'Join the match first'], 403);
        }
        $row = MatchChatMessage::create([
            'match_id' => $match->id,
            'user_id' => $user->id,
            'username' => mb_substr((string) ($user->username ?: 'Player'), 0, 40),
            'message' => mb_substr($message, 0, 500),
        ]);
        $data = $this->serializeChat($row);
        Realtime::toRoom('match:'.$match->id, 'match-chat', $data + ['matchId' => (string) $match->id]);

        return response()->json(['status' => true, 'data' => $data]);
    }

    private function serializeChat(MatchChatMessage $r): array
    {
        return [
            'id' => (string) $r->id,
            'userId' => (string) $r->user_id,
            'username' => $r->username ?: 'Player',
            'message' => $r->message,
            'createdAt' => $r->created_at?->toIso8601String(),
        ];
    }

    // ---- POST /v2/games/matches/{id}/report ----
    public function report(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $target = trim((string) $request->input('targetUserId', $request->input('target_user_id', '')));
        if ($target === '' || ! ctype_digit($target)) {
            return response()->json(['status' => false, 'message' => 'targetUserId required'], 400);
        }
        if ((int) $target === (int) $user->id) {
            return response()->json(['status' => false, 'message' => 'Cannot report yourself'], 400);
        }
        $match = GameMatch::find($id);
        if (! $match) {
            return response()->json(['status' => false, 'message' => 'Match not found'], 404);
        }
        $reason = mb_substr(trim((string) $request->input('reason', 'collusion')) ?: 'collusion', 0, 80);
        $detail = mb_substr(trim((string) $request->input('detail', '')), 0, 1000);

        $row = MatchReport::firstOrCreate(
            ['match_id' => $match->id, 'reporter_id' => $user->id, 'target_user_id' => (int) $target],
            ['reason' => $reason, 'detail' => $detail, 'status' => 'open'],
        );

        return response()->json(['status' => true, 'data' => ['id' => (string) $row->id, 'status' => $row->status]]);
    }

    // ---- GET /v2/games/matches/{id} ----
    public function matchDetail(Request $request, string $id): JsonResponse
    {
        $match = GameMatch::find($id);
        if (! $match) {
            return response()->json(['status' => false, 'message' => 'Match not found'], 404);
        }
        $gameName = Game::whereKey($match->game_id)->value('name') ?? '';

        // Include private room info only if the viewer has joined. The route is public,
        // so read the optional bearer token (authUser is never set here).
        $joined = false;
        $user = $this->optionalUser($request);
        if ($user) {
            $joined = MatchParticipant::where('match_id', $match->id)->where('user_id', $user->id)->exists();
        }

        $data = $joined ? $this->serializeMatch($match, $gameName) : $this->serializeMatchPublic($match, $gameName);
        $data = \App\Support\M01\Tournament::gateRoom($match, $data) + \App\Support\M01\Tournament::matchExtras($match); // M01: room release + deadlines + rules
        $data['participantsCount'] = MatchParticipant::where('match_id', $match->id)->count();
        $data['isJoined'] = $joined;
        // Roster (Node parity) — the app's room-seats sheet reads data.participants.
        $rosterLimit = min(max((int) $match->total_player ?: 100, 1), 200);
        $data['participants'] = MatchParticipant::where('match_id', $match->id)
            ->orderBy('joined_at')->orderBy('id')->limit($rosterLimit)->get()
            ->map(fn (MatchParticipant $p) => [
                'id' => (string) $p->id,
                'userId' => (string) $p->user_id,
                'username' => $p->username,
                'pubgId' => $p->pubg_id,
                'avatar' => $p->avatar ?: '',
                'joinedAt' => $p->joined_at?->toIso8601String(),
                'ready' => (bool) $p->ready,
                'teamNo' => $p->team_no, 'gameUid' => $p->game_uid, 'ign' => $p->game_ign, // M01
            ])->all();

        return response()->json(['status' => true, 'data' => $data]);
    }

    // ---- GET /v2/games/matches/{id}/result ----
    public function matchResult(string $id): JsonResponse
    {
        $match = GameMatch::find($id);
        if (! $match) {
            return response()->json(['status' => false, 'message' => 'Match not found'], 404);
        }
        $gameName = Game::whereKey($match->game_id)->value('name') ?? '';
        $data = $this->serializeMatchPublic($match, $gameName);
        $data += \App\Support\M01\Tournament::matchExtras($match, false); // M01
        $data['results'] = $match->results ?: [];

        // Node parity: web + app read data.participants (one row per result entry).
        $parts = MatchParticipant::where('match_id', $match->id)->get()->keyBy(fn ($p) => (string) $p->id);
        $rows = [];
        foreach ((array) $match->results as $r) {
            if (! is_array($r)) {
                continue;
            }
            $p = $parts->get((string) ($r['participantId'] ?? ''));
            $rows[] = [
                'id' => $p ? (string) $p->id : (string) ($r['participantId'] ?? ''),
                'userId' => (string) ($r['userId'] ?? ($p?->user_id ?? '')),
                'username' => (string) (($r['playerName'] ?? '') ?: ($p?->username ?: 'Player')),
                'avatar' => (string) (($r['avatar'] ?? '') ?: ($p?->avatar ?? '')),
                'pubgId' => (string) (($r['pubgId'] ?? '') ?: ($p?->pubg_id ?? '')),
                'status' => (string) ($r['status'] ?? 'lose'),
                'placement' => isset($r['placement']) ? (int) $r['placement'] : null,
                'kills' => (int) ($r['kills'] ?? 0),
                'points' => (float) ($r['points'] ?? 0),
                'placePoint' => (float) ($r['placePoint'] ?? 0),
                'winPrize' => (float) ($r['winPrize'] ?? 0),
                'bonus' => (float) ($r['bonus'] ?? 0),
                'refund' => (float) ($r['refund'] ?? 0),
                'entryFee' => (float) ($p?->entry_fee ?? $match->entry_fee),
            ];
        }
        if (! $rows) {
            foreach ($parts as $p) {
                $rows[] = [
                    'id' => (string) $p->id,
                    'userId' => (string) $p->user_id,
                    'username' => $p->username,
                    'avatar' => $p->avatar ?: '',
                    'pubgId' => $p->pubg_id ?: '',
                    'status' => (int) $p->placement === 1 ? 'winner' : 'lose',
                    'placement' => $p->placement,
                    'kills' => (int) $p->kills,
                    'points' => (float) $p->points,
                    'placePoint' => 0.0, 'winPrize' => 0.0, 'bonus' => 0.0, 'refund' => 0.0,
                    'entryFee' => (float) $p->entry_fee,
                ];
            }
        }
        $data['participants'] = $rows;
        $data['participantsCount'] = $parts->count();

        return response()->json(['status' => true, 'data' => $data]);
    }

    // ---- GET /v2/games/matches/{id}/room (authed) ----
    public function room(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $match = GameMatch::find($id);
        if (! $match) {
            return response()->json(['status' => false, 'message' => 'Match not found'], 404);
        }
        $joined = MatchParticipant::where('match_id', $match->id)->where('user_id', $user->id)->exists();
        if (! $joined) {
            return response()->json(['status' => false, 'message' => 'Join the match to see the room'], 403);
        }

        // M01: credentials only from the release time (roomReleaseAt) — empty strings before that.
        $released = \App\Support\M01\Tournament::roomReleased($match);
        $times = \App\Support\M01\Tournament::matchExtras($match, false);

        return response()->json([
            'status' => true,
            'data' => [
                'roomId' => $released ? ($match->room_id ?: '') : '',
                'password' => $released ? ($match->password ?: '') : '',
                'released' => $released,
                'roomReleaseAt' => $times['roomReleaseAt'],
                'startsAt' => $times['startsAt'],
                'serverTime' => $times['serverTime'],
                'matchPrivateDescription' => $released ? ($match->match_private_description ?: '') : '',
            ],
        ]);
    }

    // ---- POST /v2/games/matches/{id}/check-join (authed) ----
    public function checkJoin(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $match = GameMatch::find($id);
        if (! $match) {
            return response()->json(['status' => false, 'message' => 'Match not found'], 404);
        }

        // M03 tickets (Wave 2 integration): an available ticket that covers the fee makes the balance check moot.
        $m03Ticket = (float) $match->entry_fee > 0 ? \App\Support\M03\Rewards::ticketFor((int) $user->id, $match) : null;
        $m03UseTicket = $m03Ticket && filter_var($request->input('useTicket', false), FILTER_VALIDATE_BOOLEAN);
        [$canJoin, $reason] = $this->joinEligibility($match, $user, $m03UseTicket);
        if ($canJoin && ($m01Block = \App\Support\M01\Tournament::joinBlocker($match, $user, \App\Support\M01\Tournament::isLegacyClient($request)))) {
            [$canJoin, $reason] = [false, $m01Block]; // M01: identity / registration deadline
        }

        return response()->json(['status' => true, 'data' => [
            'canJoin' => $canJoin,
            'reason' => $reason,
            'issues' => $reason ? [$reason] : [], // Node/web contract
            'isJoined' => MatchParticipant::where('match_id', $match->id)->where('user_id', $user->id)->exists(),
            'balance' => (float) $user->balance,
            'entryFee' => (float) $match->entry_fee,
            // M03 additions: the join dialog offers "Use ticket" when one covers this match
            'ticketAvailable' => (bool) $m03Ticket,
            'ticket' => $m03Ticket ? ['id' => (string) $m03Ticket->id, 'title' => $m03Ticket->title ?? null, 'maxEntryFee' => (float) $m03Ticket->max_entry_fee,
                'expiresAt' => $m03Ticket->expires_at?->toIso8601String()] : null,
            'canJoinWithTicket' => $m03Ticket ? ($canJoin || ($reason === 'Insufficient balance' && $this->joinEligibility($match, $user, true)[0]
                && ! \App\Support\M01\Tournament::joinBlocker($match, $user, \App\Support\M01\Tournament::isLegacyClient($request)))) : false,
        ]]);
    }

    // ---- POST /v2/games/matches/{id}/join (authed) ----
    public function join(Request $request, string $id): JsonResponse
    {
        $authUser = $request->attributes->get('authUser');
        $match = GameMatch::find($id);
        if (! $match) {
            return response()->json(['status' => false, 'message' => 'Match not found'], 404);
        }
        if (! in_array($match->status, ['active', 'start'], true)) {
            return response()->json(['status' => false, 'message' => 'Match is not open'], 400);
        }
        if ($match->premium_only && ! $authUser->isPremiumActive()) {
            return response()->json(['status' => false, 'message' => 'Premium members only'], 403);
        }
        $m01Legacy = \App\Support\M01\Tournament::isLegacyClient($request); // older APK: no confirmIdentity param -> pre-M01 join
        if ($m01Block = \App\Support\M01\Tournament::joinBlocker($match, $authUser, $m01Legacy)) { // M01: game identity + registration deadline
            return response()->json(['status' => false, 'message' => $m01Block, 'code' => 'join_blocked'], 422);
        }
        $m01Confirmed = filter_var($request->input('confirmIdentity', false), FILTER_VALIDATE_BOOLEAN);
        $m03UseTicket = filter_var($request->input('useTicket', false), FILTER_VALIDATE_BOOLEAN); // M03: opt-in free-entry ticket

        try {
            $newBalance = DB::transaction(function () use ($match, $authUser, $m01Confirmed, $m03UseTicket) {
                $user = User::whereKey($authUser->id)->lockForUpdate()->first();

                $already = MatchParticipant::where('match_id', $match->id)->where('user_id', $user->id)->exists();
                if ($already) {
                    abort(409, 'Already joined');
                }

                $count = MatchParticipant::where('match_id', $match->id)->count();
                if ($match->total_player > 0 && $count >= $match->total_player) {
                    abort(400, 'Match is full');
                }

                $fee = (float) $match->entry_fee;
                if ($fee > 0 && \App\Support\M03\Rewards::consumeTicketForJoin((int) $user->id, $match, $m03UseTicket)) { $fee = 0.0; } // M03 ticket (rolls back with the join)
                if ((float) $user->balance < $fee) {
                    abort(400, 'Insufficient balance');
                }

                $m01Before = (float) $user->balance;
                if ($fee > 0) {
                    $user->balance = (float) $user->balance - $fee;
                    $user->save();
                }

                $m01Participant = MatchParticipant::create([
                    'match_id' => $match->id,
                    'user_id' => $user->id,
                    'username' => $user->username,
                    'email' => $user->email,
                    'avatar' => $user->avatar,
                    'pubg_id' => $user->pubg_id,
                    'entry_fee' => $fee,
                    'joined_at' => now(),
                ]);
                \App\Support\M01\Tournament::afterJoin($match, $m01Participant, $user, $m01Before, $m01Confirmed); // M01: identity snapshot + ledger + event

                return (float) $user->balance;
            });
        } catch (HttpException $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage()], $e->getStatusCode());
        }

        if ($m01Legacy) { // W1 integration: record that this join came from a legacy client without identity confirmation
            \App\Support\Audit::log($authUser->id, 'tournament.legacy_join_unconfirmed', 'match', (string) $match->id, [], [], null, ['client' => 'legacy', 'userAgent' => mb_substr((string) $request->userAgent(), 0, 120)]);
        }
        \App\Support\Xp::hook($authUser->id, 'match_join', "match_join:{$match->id}:{$authUser->id}", ['matchId' => (string) $match->id, 'matchName' => $match->match_name]); // M04 XP (never throws)

        return response()->json(['status' => true, 'message' => 'Joined', 'data' => ['balance' => $newBalance]]);
    }

    // ---- POST /v2/games/matches/{id}/leave (authed) ----
    public function leave(Request $request, string $id): JsonResponse
    {
        $authUser = $request->attributes->get('authUser');
        $match = GameMatch::find($id);
        if (! $match) {
            return response()->json(['status' => false, 'message' => 'Match not found'], 404);
        }
        if (! in_array($match->status, ['active', 'start'], true)) {
            return response()->json(['status' => false, 'message' => 'Match already started'], 400);
        }
        $m01Mine = MatchParticipant::where('match_id', $match->id)->where('user_id', $authUser->id)->exists();
        if ($m01Mine && ($m01Block = \App\Support\M01\Tournament::leaveBlocker($match))) { // M01: cancel/refund cut-off
            return response()->json(['status' => false, 'message' => $m01Block, 'code' => 'leave_cutoff'], 422);
        }

        $newBalance = DB::transaction(function () use ($match, $authUser) {
            $user = User::whereKey($authUser->id)->lockForUpdate()->first();
            $participant = MatchParticipant::where('match_id', $match->id)->where('user_id', $user->id)->first();
            if (! $participant) {
                return (float) $user->balance;
            }
            $refund = (float) $participant->entry_fee;
            \App\Support\M03\Rewards::restoreTicketOnLeave((int) $user->id, (int) $match->id); // M03: give a used ticket back
            $m01Before = (float) $user->balance;
            if ($refund > 0) {
                $user->balance = (float) $user->balance + $refund;
                $user->save();
            }
            \App\Support\M01\Tournament::afterLeave($match, $participant, $user, $m01Before); // M01: ledger + refund event
            $participant->delete();

            return (float) $user->balance;
        });

        return response()->json(['status' => true, 'message' => 'Left match', 'data' => ['balance' => $newBalance]]);
    }

    // ---- POST|PATCH /v2/games/matches/{id}/ready (authed) ----
    public function ready(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $participant = MatchParticipant::where('match_id', $id)->where('user_id', $user->id)->first();
        if (! $participant) {
            return response()->json(['status' => false, 'message' => 'You have not joined this match'], 400);
        }
        // App/web send {ready: bool}; only toggle when the caller omits it.
        $participant->ready = $request->has('ready')
            ? filter_var($request->input('ready'), FILTER_VALIDATE_BOOLEAN)
            : ! $participant->ready;
        $participant->save();

        return response()->json(['status' => true, 'data' => ['ready' => $participant->ready]]);
    }

    // ---- GET /v2/games/matches/history/me (authed) ----
    public function myHistory(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');

        return response()->json(['status' => true, 'data' => ['results' => \App\Support\MatchHistory::forUser($user->id)]]);
    }

    // ---- GET /v2/games/matches/history/user/{userId} ----
    public function userHistory(string $userId): JsonResponse
    {
        return response()->json(['status' => true, 'data' => ['results' => ctype_digit($userId) ? \App\Support\MatchHistory::forUser($userId) : []]]);
    }

    // ===================== helpers =====================

    private function joinEligibility(GameMatch $match, ?User $user, bool $ticketCoversFee = false): array
    {
        if (! in_array($match->status, ['active', 'start'], true)) {
            return [false, 'Match is not open'];
        }
        if (! $user) {
            return [false, 'Sign in to join'];
        }
        if (MatchParticipant::where('match_id', $match->id)->where('user_id', $user->id)->exists()) {
            return [false, 'Already joined'];
        }
        $count = MatchParticipant::where('match_id', $match->id)->count();
        if ($match->total_player > 0 && $count >= $match->total_player) {
            return [false, 'Match is full'];
        }
        if (! $ticketCoversFee && (float) $user->balance < (float) $match->entry_fee) {
            return [false, 'Insufficient balance'];
        }
        if ($match->premium_only && ! $user->isPremiumActive()) {
            return [false, 'Premium members only'];
        }

        return [true, null];
    }

    private function serializeGame(Game $g): array
    {
        $id = (string) $g->id;

        return [
            '_id' => $id,
            'id' => $id,
            'name' => $g->name,
            'packageName' => $g->package_name,
            'image' => $g->image ?: '',
            'logo' => $g->logo ?: '',
            'canCreateChallenge' => (bool) $g->can_create_challenge,
            'status' => $g->status,
            'comingSoon' => (bool) $g->coming_soon,
            'idPrefix' => $g->id_prefix,
            'rules' => $g->rules ?: '',
            'createdAt' => $g->created_at?->toIso8601String(),
            'updatedAt' => $g->updated_at?->toIso8601String(),
        ];
    }

    private function serializeMatch(GameMatch $m, string $gameName = ''): array
    {
        $id = (string) $m->id;

        return [
            '_id' => $id,
            'id' => $id,
            'gameId' => (string) $m->game_id,
            'gameName' => $gameName,
            'gameMode' => $m->game_mode,
            'roomId' => $m->room_id,
            'password' => $m->password,
            'matchName' => $m->match_name,
            'matchUrl' => $m->match_url,
            'matchSchedule' => $m->match_schedule?->toIso8601String(),
            'killRateType' => $m->kill_rate_type,
            'entryFee' => (float) $m->entry_fee,
            'totalPlayer' => (int) $m->total_player,
            'teamType' => $m->team_type,
            'perKill' => (float) $m->per_kill,
            'matchType' => $m->match_type,
            'map' => $m->map,
            'banner' => $m->banner ?: '',
            'prizeDescription' => $m->prize_description ?: '',
            'matchSponsor' => $m->match_sponsor ?: '',
            'matchDescription' => $m->match_description ?: '',
            'matchPrivateDescription' => $m->match_private_description ?: '',
            'resultDescription' => $m->result_description ?: '',
            'resultScreenshots' => $m->result_screenshots ?: [],
            'premiumOnly' => (bool) $m->premium_only,
            'platformFeePercent' => (float) $m->platform_fee_percent,
            'status' => $m->status,
            'results' => $m->results ?: [],
            'createdAt' => $m->created_at?->toIso8601String(),
            'updatedAt' => $m->updated_at?->toIso8601String(),
        ];
    }

    private function serializeMatchPublic(GameMatch $m, string $gameName = ''): array
    {
        $data = $this->serializeMatch($m, $gameName);
        unset($data['roomId'], $data['password'], $data['matchPrivateDescription']);

        return $data;
    }
}
