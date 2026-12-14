<?php

namespace App\Http\Controllers\Api\M01;

use App\Http\Controllers\Controller;
use App\Models\Dispute;
use App\Models\Game;
use App\Models\GameMatch;
use App\Models\MatchParticipant;
use App\Models\MatchProof;
use App\Models\User;
use App\Models\UserGameIdentity;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M01\Tournament;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Module 01 — admin: proof review queue, points table / teams, end match, game identity lookup. */
class AdminTournamentController extends Controller
{
    private function fail(string $message, int $code = 400, array $errors = []): JsonResponse
    {
        return response()->json(array_filter(['status' => false, 'message' => $message, 'errors' => $errors ?: null], fn ($v) => $v !== null), $code);
    }

    private function ok(mixed $data, int $code = 200): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $data], $code);
    }

    // ------------------------------------------------------------------ proofs

    /** GET /v3/m01/proofs?status=&matchId=&q=&page=&perPage= */
    public function proofs(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'matches.view')) {
            return $deny;
        }
        $q = MatchProof::query();
        $status = (string) $request->query('status', 'pending_review');
        if ($status !== '' && $status !== 'all' && in_array($status, MatchProof::STATUSES, true)) {
            $q->where('status', $status);
        }
        if ($mid = $request->query('matchId')) {
            $q->where('match_id', (int) $mid);
        }
        if ($s = trim((string) $request->query('q', ''))) {
            $userIds = User::where('username', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")->limit(200)->pluck('id');
            $matchIds = GameMatch::where('match_name', 'like', "%{$s}%")->limit(200)->pluck('id');
            $q->where(fn ($w) => $w->whereIn('user_id', $userIds)->orWhereIn('match_id', $matchIds));
        }
        $total = (clone $q)->count();
        $per = max(1, min(100, (int) $request->query('perPage', 25)));
        $page = max(1, (int) $request->query('page', 1));
        $rows = $q->orderBy($status === 'pending_review' ? 'submitted_at' : 'updated_at', $status === 'pending_review' ? 'asc' : 'desc')
            ->skip(($page - 1) * $per)->limit($per)->get();

        $counts = MatchProof::select('status', DB::raw('count(*) as c'))->groupBy('status')->pluck('c', 'status');

        return $this->ok([
            'results' => $this->decorate($rows),
            'total' => $total, 'page' => $page, 'perPage' => $per,
            'counts' => collect(MatchProof::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)])->all(),
        ]);
    }

    private function decorate($rows): array
    {
        $users = User::whereIn('id', $rows->pluck('user_id')->unique())->get(['id', 'username', 'email', 'avatar'])->keyBy('id');
        $matches = GameMatch::whereIn('id', $rows->pluck('match_id')->unique())->get()->keyBy('id');
        $parts = MatchParticipant::whereIn('id', $rows->pluck('participant_id')->filter()->unique())->get()->keyBy('id');
        $games = Game::pluck('name', 'id');

        return $rows->map(function (MatchProof $p) use ($users, $matches, $parts, $games) {
            $u = $users->get($p->user_id);
            $m = $matches->get($p->match_id);
            $pt = $parts->get($p->participant_id);
            $result = null;
            foreach ((array) ($m?->results) as $r) {
                if (is_array($r) && ((string) ($r['participantId'] ?? '') === (string) $p->participant_id || (string) ($r['userId'] ?? '') === (string) $p->user_id)) {
                    $result = ['placement' => $r['placement'] ?? null, 'kills' => (int) ($r['kills'] ?? 0),
                        'prize' => round((float) ($r['winPrize'] ?? 0) + (float) ($r['bonus'] ?? 0) + (float) ($r['placePoint'] ?? 0), 2)];
                    break;
                }
            }

            return Tournament::serializeProof($p, true) + [
                'username' => $u?->username ?: 'Player', 'email' => $u?->email, 'avatar' => $u?->avatar ?: '',
                'gameUid' => $pt?->game_uid ?: $pt?->pubg_id, 'ign' => $pt?->game_ign,
                'match' => $m ? ['id' => (string) $m->id, 'matchName' => $m->match_name, 'gameName' => (string) ($games[$m->game_id] ?? ''),
                    'status' => $m->status, 'matchSchedule' => $m->match_schedule?->toIso8601String(), 'winningsDistributed' => (bool) $m->winnings_distributed] : null,
                'result' => $result,
            ];
        })->all();
    }

    /** GET /v3/m01/proofs/{id} */
    public function proof(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'matches.view')) {
            return $deny;
        }
        $p = MatchProof::find($id);

        return $p ? $this->ok($this->decorate(collect([$p]))[0]) : $this->fail('Proof not found', 404);
    }

    /** POST /v3/m01/proofs/{id}/verify {note?} */
    public function verify(Request $request, string $id): JsonResponse
    {
        return $this->review($request, $id, 'verified');
    }

    /** POST /v3/m01/proofs/{id}/reject {reason} */
    public function reject(Request $request, string $id): JsonResponse
    {
        return $this->review($request, $id, 'rejected');
    }

    private function review(Request $request, string $id, string $to): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'matches.result')) {
            return $deny;
        }
        $reason = trim((string) $request->input('reason', ''));
        $note = trim((string) $request->input('note', ''));
        if ($to === 'rejected' && mb_strlen($reason) < 3) {
            return $this->fail('A rejection reason is required', 422, ['reason' => 'Required (min 3 characters)']);
        }
        $actor = AdminAccess::actorId($request);
        $res = DB::transaction(function () use ($id, $to, $reason, $note, $actor) {
            $p = MatchProof::whereKey($id)->lockForUpdate()->first();
            if (! $p) {
                return 'notfound';
            }
            if ($p->status === $to) {
                return $p; // idempotent
            }
            if ($p->status === 'credited') {
                return 'credited';
            }
            $before = ['status' => $p->status];
            Tournament::transitionProof($p, $to, $actor, 'admin', $to === 'rejected' ? $reason : ($note ?: 'Verified'), [
                'reviewer_id' => $actor, 'reviewed_at' => now(), 'review_note' => $note ?: null,
                'rejection_reason' => $to === 'rejected' ? mb_substr($reason, 0, 500) : null,
            ]);
            // Winnings already paid for this match → verified proof is immediately credited.
            $m = GameMatch::find($p->match_id);
            if ($to === 'verified' && $m && $m->winnings_distributed) {
                Tournament::transitionProof($p, 'credited', null, 'system', 'Winnings were already distributed', ['credited_at' => now()]);
            }
            Audit::log($actor, 'tournament.proof_'.$to, 'match_proof', (string) $p->id, $before, ['status' => $p->status], $to === 'rejected' ? $reason : ($note ?: null), ['matchId' => $p->match_id]);
            if ($m) {
                Tournament::emit('tournament.proof_reviewed', (int) $p->user_id, $m, [
                    'status' => $to === 'rejected' ? 'Rejected' : 'Verified',
                    'reason' => $to === 'rejected' ? 'Reason: '.$reason.'. You can upload a new proof while the window is open.' : '',
                ], "proof:{$p->id}:{$to}:".$p->events()->count(), 'result');
            }

            return $p;
        });
        if ($res === 'notfound') {
            return $this->fail('Proof not found', 404);
        }
        if ($res === 'credited') {
            return $this->fail('This proof is already credited and cannot change', 409);
        }

        return $this->ok($this->decorate(collect([$res->fresh()]))[0]);
    }

    // ------------------------------------------------------------------ matches

    /** GET /v3/m01/matches/{id}/standings */
    public function standings(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'matches.view')) {
            return $deny;
        }
        $m = GameMatch::find($id);
        if (! $m) {
            return $this->fail('Match not found', 404);
        }
        $data = Tournament::standings($m);
        $data['series'] = $m->series_key ? Tournament::series($m->series_key) : null;
        $data['participants'] = MatchParticipant::where('match_id', $m->id)->orderBy('team_no')->orderBy('joined_at')->get()->map(fn ($p) => [
            'id' => (string) $p->id, 'userId' => (string) $p->user_id, 'username' => $p->username, 'teamNo' => $p->team_no,
            'gameUid' => $p->game_uid ?: $p->pubg_id, 'ign' => $p->game_ign, 'identityConfirmedAt' => $p->identity_confirmed_at?->toIso8601String(),
        ])->all();

        return $this->ok($data);
    }

    /** PUT /v3/m01/matches/{id}/teams {assignments:[{participantId, teamNo|null}], reason?} */
    public function teams(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'matches.result')) {
            return $deny;
        }
        $m = GameMatch::find($id);
        if (! $m) {
            return $this->fail('Match not found', 404);
        }
        $list = $request->input('assignments');
        if (! is_array($list) || ! array_is_list($list)) {
            return $this->fail('assignments array is required', 422, ['assignments' => 'Required']);
        }
        $changed = [];
        foreach ($list as $a) {
            $pid = (int) ($a['participantId'] ?? 0);
            $team = $a['teamNo'] ?? null;
            $team = ($team === null || $team === '') ? null : (int) $team;
            if ($team !== null && ($team < 1 || $team > 100)) {
                return $this->fail('Team numbers must be 1–100', 422, ['assignments' => 'teamNo out of range']);
            }
            $p = MatchParticipant::where('match_id', $m->id)->whereKey($pid)->first();
            if ($p && $p->team_no !== $team) {
                $changed[$pid] = [$p->team_no, $team];
                $p->team_no = $team;
                $p->save();
            }
        }
        if ($changed) {
            Audit::log(AdminAccess::actorId($request), 'tournament.teams_assigned', 'match', (string) $m->id,
                array_map(fn ($c) => $c[0], $changed), array_map(fn ($c) => $c[1], $changed), $request->input('reason'));
        }

        return $this->ok(['changed' => count($changed)] + Tournament::standings($m));
    }

    /** POST /v3/m01/matches/{id}/end — stamp the end time (opens the proof window now). */
    public function endMatch(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'matches.edit')) {
            return $deny;
        }
        $m = GameMatch::find($id);
        if (! $m) {
            return $this->fail('Match not found', 404);
        }
        if ($m->ended_at) {
            return $this->ok(Tournament::matchExtras($m, false)); // idempotent
        }
        if ($m->status === 'cancel') {
            return $this->fail('Match is cancelled', 400);
        }
        $m->ended_at = now();
        $m->save();
        Audit::log(AdminAccess::actorId($request), 'tournament.match_ended', 'match', (string) $m->id, ['endedAt' => null], ['endedAt' => $m->ended_at->toIso8601String()], $request->input('reason'));

        return $this->ok(Tournament::matchExtras($m, false));
    }

    // ------------------------------------------------------------------ identities

    /** GET /v3/m01/identities?q=&gameKey=&status=&page= */
    public function identities(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'users.view')) {
            return $deny;
        }
        $q = UserGameIdentity::query();
        if (($g = (string) $request->query('gameKey', '')) && in_array($g, Tournament::GAME_KEYS, true)) {
            $q->where('game_key', $g);
        }
        if (($st = (string) $request->query('status', '')) && in_array($st, ['active', 'verified', 'rejected'], true)) {
            $q->where('status', $st);
        }
        if ($s = trim((string) $request->query('q', ''))) {
            $userIds = User::where('username', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")->limit(500)->pluck('id');
            $q->where(fn ($w) => $w->where('uid', 'like', "%{$s}%")->orWhere('ign', 'like', "%{$s}%")->orWhereIn('user_id', $userIds));
        }
        $total = (clone $q)->count();
        $per = max(1, min(100, (int) $request->query('perPage', 25)));
        $page = max(1, (int) $request->query('page', 1));
        $rows = $q->orderByDesc('updated_at')->skip(($page - 1) * $per)->limit($per)->get();
        $users = User::whereIn('id', $rows->pluck('user_id')->unique())->get(['id', 'username', 'email'])->keyBy('id');

        return $this->ok([
            'results' => $rows->map(fn ($r) => Tournament::serializeIdentity($r) + [
                'userId' => (string) $r->user_id, 'username' => $users->get($r->user_id)?->username, 'email' => $users->get($r->user_id)?->email,
                'changeCount' => (int) $r->change_count, 'lastChangedAt' => $r->last_changed_at?->toIso8601String(), 'isDemo' => (bool) $r->is_demo,
            ])->all(),
            'total' => $total, 'page' => $page, 'perPage' => $per,
        ]);
    }

    /** POST /v3/m01/identities/{id}/verify | /reject {reason} | PUT /v3/m01/identities/{id} {uid, ign, reason} */
    public function verifyIdentity(Request $request, string $id): JsonResponse
    {
        return $this->setIdentityStatus($request, $id, 'verified');
    }

    public function rejectIdentity(Request $request, string $id): JsonResponse
    {
        return $this->setIdentityStatus($request, $id, 'rejected');
    }

    private function setIdentityStatus(Request $request, string $id, string $to): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'users.edit')) {
            return $deny;
        }
        $row = UserGameIdentity::find($id);
        if (! $row) {
            return $this->fail('Identity not found', 404);
        }
        $reason = trim((string) $request->input('reason', ''));
        if ($to === 'rejected' && mb_strlen($reason) < 3) {
            return $this->fail('A rejection reason is required', 422, ['reason' => 'Required']);
        }
        $before = ['status' => $row->status];
        $row->fill([
            'status' => $to,
            'verified_at' => $to === 'verified' ? now() : null,
            'verified_by' => AdminAccess::actorId($request),
            'rejection_reason' => $to === 'rejected' ? mb_substr($reason, 0, 255) : null,
        ])->save();
        Audit::log(AdminAccess::actorId($request), 'tournament.identity_'.$to, 'user_game_identity', (string) $row->id, $before, ['status' => $to], $reason ?: null);

        return $this->ok(Tournament::serializeIdentity($row));
    }

    public function updateIdentity(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'users.edit')) {
            return $deny;
        }
        $row = UserGameIdentity::find($id);
        if (! $row) {
            return $this->fail('Identity not found', 404);
        }
        $reason = trim((string) $request->input('reason', ''));
        if (mb_strlen($reason) < 3) {
            return $this->fail('A reason is required', 422, ['reason' => 'Required']);
        }
        $uid = trim((string) $request->input('uid', $row->uid));
        $ign = trim((string) $request->input('ign', $row->ign));
        if ($errors = Tournament::validateIdentity($row->game_key, $uid, $ign)) {
            return $this->fail(reset($errors), 422, $errors);
        }
        if (UserGameIdentity::where('game_key', $row->game_key)->where('uid', $uid)->whereKeyNot($row->id)->exists()) {
            return $this->fail('UID already linked to another account', 409, ['uid' => 'In use']);
        }
        $before = ['uid' => $row->uid, 'ign' => $row->ign];
        $row->fill(['uid' => $uid, 'ign' => $ign, 'last_changed_at' => now(), 'change_count' => $row->change_count + 1])->save();
        Audit::log(AdminAccess::actorId($request), 'tournament.identity_admin_edit', 'user_game_identity', (string) $row->id, $before, ['uid' => $uid, 'ign' => $ign], $reason);

        return $this->ok(Tournament::serializeIdentity($row));
    }

    /** GET /v3/m01/disputes?matchId= — minimal list of match disputes (full desk = Module 18). */
    public function disputes(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'matches.view')) {
            return $deny;
        }
        $q = Dispute::query()->where('category', 'match_result');
        if ($mid = $request->query('matchId')) {
            $q->where('match_id', (int) $mid);
        }

        return $this->ok($q->orderByDesc('id')->limit(100)->get()->map(fn ($d) => [
            'id' => (string) $d->id, 'reference' => 'D-'.$d->id, 'userId' => (string) $d->user_id, 'matchId' => (string) $d->match_id,
            'proofId' => $d->proof_id ? (string) $d->proof_id : null, 'status' => $d->status, 'subject' => $d->subject,
            'description' => $d->description, 'createdAt' => $d->created_at?->toIso8601String(),
        ])->all());
    }
}
