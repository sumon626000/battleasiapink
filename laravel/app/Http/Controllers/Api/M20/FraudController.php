<?php

namespace App\Http\Controllers\Api\M20;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M16\StepUp;
use App\Support\M20\Cases;
use App\Support\M20\Demo;
use App\Support\M20\Risk;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Module 20 — fraud & risk center (`/api/v3/fraud/*`, jwt.admin). fraud.view reads; fraud.act opens cases, writes
 * notes, changes status and runs actions (reason required, audited; lock/unlock also need the admin password).
 */
class FraudController extends Controller
{
    private function ok(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $data], $status);
    }

    private function invalid(array $e): JsonResponse
    {
        return response()->json(['status' => false, 'message' => (string) reset($e), 'errors' => $e], 422);
    }

    private function reason(Request $r): ?string
    {
        $x = trim((string) $r->input('reason', ''));

        return mb_strlen($x) >= 5 ? mb_substr($x, 0, 500) : null;
    }

    private function demo(Request $r): bool
    {
        return in_array((string) $r->query('includeDemo', ''), ['1', 'true'], true);
    }

    private function userCard(int $uid): ?array
    {
        $u = DB::table('users')->where('id', $uid)->first(['id', 'username', 'email', 'account_number', 'country', 'created_at', 'last_seen_at', 'balance', 'locked_at', 'status', 'email_verified', 'phone_verified_at', 'kyc_status', 'role_type']);
        if (! $u) {
            return null;
        }
        $email = (string) $u->email;
        $at = strpos($email, '@');

        return ['id' => (string) $u->id, 'username' => $u->username, 'email' => $at > 1 ? mb_substr($email, 0, 2).'…'.mb_substr($email, $at) : $email,
            'accountNumber' => $u->account_number, 'country' => $u->country, 'createdAt' => (string) $u->created_at,
            'lastSeenAt' => $u->last_seen_at ? (string) $u->last_seen_at : null, 'balance' => round((float) $u->balance, 2),
            'locked' => (bool) $u->locked_at, 'active' => (bool) $u->status, 'emailVerified' => (bool) $u->email_verified,
            'phoneVerified' => (bool) $u->phone_verified_at, 'kycStatus' => $u->kyc_status ?: 'none', 'role' => $u->role_type,
            'demo' => Demo::isDemoEmail($email)];
    }

    // ------------------------------------------------------------ queue

    /** GET /queue?level=&q=&page=&includeDemo= — stored scores, highest first. */
    public function queue(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'fraud.view')) {
            return $deny;
        }
        $min = (string) $r->query('level', Settings::get('fraud.queue_min_level', 'watch'));
        $th = ['watch' => Risk::s('level_watch', 15), 'review' => Risk::s('level_review', 35), 'high' => Risk::s('level_high', 60), 'all' => 1][$min] ?? 1;
        $q = DB::table('fraud_risk_scores as s')->join('users as u', 'u.id', '=', 's.user_id')->where('s.score', '>=', $th);
        if (! $this->demo($r)) {
            $q->where('s.is_demo', false);
        }
        if ($term = trim((string) $r->query('q', ''))) {
            $q->where(fn ($w) => ctype_digit($term) ? $w->where('u.id', (int) $term) : $w->where('u.username', 'like', '%'.$term.'%'));
        }
        $per = max(5, min(100, (int) $r->query('perPage', 25)));
        $page = max(1, (int) $r->query('page', 1));
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('s.score')->orderByDesc('s.computed_at')->forPage($page, $per)
            ->get(['s.user_id', 's.score', 's.level', 's.ip_only', 's.signals', 's.linked_accounts', 's.computed_at', 's.is_demo', 'u.username', 'u.locked_at']);
        $open = DB::table('fraud_cases')->whereIn('user_id', $rows->pluck('user_id'))->whereIn('status', ['open', 'investigating', 'actioned'])
            ->groupBy('user_id')->selectRaw('user_id, MAX(id) AS id')->pluck('id', 'user_id');
        $holds = DB::table('fraud_holds')->whereIn('user_id', $rows->pluck('user_id'))->where('status', 'open')->whereIn('kind', ['wallet', 'verification'])
            ->get(['user_id', 'kind'])->groupBy('user_id');

        return $this->ok([
            'results' => $rows->map(function ($x) use ($open, $holds) {
                $sig = json_decode((string) $x->signals, true) ?: [];

                return ['userId' => (string) $x->user_id, 'username' => $x->username, 'score' => (int) $x->score, 'level' => $x->level,
                    'ipOnly' => (bool) $x->ip_only, 'linkedAccounts' => (int) $x->linked_accounts, 'demo' => (bool) $x->is_demo,
                    'topSignals' => array_slice(array_map(fn ($s) => ['label' => $s['label'], 'points' => $s['points'], 'module' => $s['module']], $sig), 0, 3),
                    'openCaseId' => isset($open[$x->user_id]) ? (string) $open[$x->user_id] : null, 'locked' => (bool) $x->locked_at,
                    'holds' => isset($holds[$x->user_id]) ? $holds[$x->user_id]->pluck('kind')->values() : [],
                    'computedAt' => (string) $x->computed_at];
            })->values(),
            'total' => $total, 'page' => $page, 'perPage' => $per,
            'thresholds' => ['watch' => Risk::s('level_watch', 15), 'review' => Risk::s('level_review', 35), 'high' => Risk::s('level_high', 60), 'ipOnlyCap' => Risk::s('ip_only_cap', 14)],
            'lastComputed' => DB::table('fraud_risk_scores')->max('computed_at'),
        ]);
    }

    /** POST /rescore — recompute every candidate now (fraud.act). */
    public function rescoreAll(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'fraud.act')) {
            return $deny;
        }
        $res = Risk::recomputeAll();
        Audit::log(AdminAccess::actorId($r), 'fraud.rescored', 'fraud', null, [], $res);

        return $this->ok($res);
    }

    // ------------------------------------------------------------ user

    /** GET /users/{id} — live score + explanation, restrictions, cases. */
    public function user(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'fraud.view')) {
            return $deny;
        }
        $uid = ctype_digit($id) ? (int) $id : 0;
        $card = $uid ? $this->userCard($uid) : null;
        if (! $card) {
            return response()->json(['status' => false, 'message' => 'User not found'], 404);
        }
        $risk = Risk::store($uid);
        $cases = DB::table('fraud_cases')->where('user_id', $uid)->orderByDesc('id')->limit(20)->get(['id', 'case_number', 'status', 'severity', 'title', 'created_at']);

        return $this->ok(['user' => $card, 'risk' => $risk, 'restrictions' => Cases::restrictions($uid),
            'cases' => $cases->map(fn ($c) => ['id' => (string) $c->id, 'number' => $c->case_number, 'status' => $c->status, 'severity' => $c->severity, 'title' => $c->title, 'createdAt' => (string) $c->created_at])->values(),
            'thresholds' => ['watch' => Risk::s('level_watch', 15), 'review' => Risk::s('level_review', 35), 'high' => Risk::s('level_high', 60)]]);
    }

    /** GET /users/{id}/graph?depth=1|2 — linked accounts by shared device / phone / UID / payment account / IP (weak). */
    public function graph(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'fraud.view')) {
            return $deny;
        }
        if (! ctype_digit($id) || ! DB::table('users')->where('id', (int) $id)->exists()) {
            return response()->json(['status' => false, 'message' => 'User not found'], 404);
        }

        return $this->ok(Risk::links((int) $id, (int) $r->query('depth', 1)) + [
            'legend' => ['device' => 'Same device', 'phone' => 'Same phone', 'uid' => 'Same game UID', 'payment' => 'Same payment account', 'ip' => 'Same IP (weak — never enough alone)'],
        ]);
    }

    // ------------------------------------------------------------ cases

    public function cases(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'fraud.view')) {
            return $deny;
        }
        $q = DB::table('fraud_cases as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id')->leftJoin('users as a', 'a.id', '=', 'c.assigned_to');
        $status = (string) $r->query('status', 'active');
        if ($status === 'active') {
            $q->whereIn('c.status', ['open', 'investigating', 'actioned']);
        } elseif (in_array($status, Cases::STATUSES, true)) {
            $q->where('c.status', $status);
        }
        if (! $this->demo($r)) {
            $q->where('c.is_demo', false);
        }
        if (ctype_digit((string) $r->query('user', ''))) {
            $q->where('c.user_id', (int) $r->query('user'));
        }
        if ($term = trim((string) $r->query('q', ''))) {
            $q->where(fn ($w) => $w->where('c.title', 'like', '%'.$term.'%')->orWhere('c.case_number', 'like', '%'.$term.'%')->orWhere('u.username', 'like', '%'.$term.'%'));
        }
        $counts = DB::table('fraud_cases')->when(! $this->demo($r), fn ($x) => $x->where('is_demo', false))->groupBy('status')->selectRaw('status, COUNT(*) AS n')->pluck('n', 'status');
        $per = max(5, min(100, (int) $r->query('perPage', 25)));
        $page = max(1, (int) $r->query('page', 1));
        $total = (clone $q)->count();
        $rows = $q->orderByRaw("CASE c.severity WHEN 'critical' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")->orderByDesc('c.id')
            ->forPage($page, $per)->get(['c.*', 'u.username', 'a.username as assignee']);

        return $this->ok(['results' => $rows->map(fn ($c) => $this->caseRow($c))->values(), 'total' => $total, 'page' => $page, 'perPage' => $per,
            'counts' => $counts]);
    }

    private function caseRow(object $c): array
    {
        return ['id' => (string) $c->id, 'number' => $c->case_number, 'userId' => (string) $c->user_id, 'username' => $c->username ?? null,
            'status' => $c->status, 'severity' => $c->severity, 'title' => $c->title, 'summary' => $c->summary, 'riskScore' => (int) $c->risk_score,
            'assignedTo' => $c->assigned_to ? (string) $c->assigned_to : null, 'assignee' => $c->assignee ?? null, 'demo' => (bool) $c->is_demo,
            'resolution' => $c->resolution, 'closedAt' => $c->closed_at ? (string) $c->closed_at : null,
            'createdAt' => (string) $c->created_at, 'updatedAt' => (string) $c->updated_at];
    }

    /** POST /cases {userId, title, summary?, severity} */
    public function openCase(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'fraud.act')) {
            return $deny;
        }
        $e = [];
        $uid = (string) $r->input('userId', '');
        if (! ctype_digit($uid)) {
            $e['userId'] = 'Player id is required';
        }
        $title = trim((string) $r->input('title', ''));
        if (mb_strlen($title) < 5 || mb_strlen($title) > 160) {
            $e['title'] = 'Title 5–160 characters';
        }
        $sev = (string) $r->input('severity', 'medium');
        if (! in_array($sev, Cases::SEVERITIES, true)) {
            $e['severity'] = 'low, medium, high or critical';
        }
        $summary = trim((string) $r->input('summary', ''));
        if (mb_strlen($summary) > 4000) {
            $e['summary'] = 'Max 4000 characters';
        }
        if ($e) {
            return $this->invalid($e);
        }
        $existing = DB::table('fraud_cases')->where('user_id', (int) $uid)->whereIn('status', ['open', 'investigating', 'actioned'])->value('id');
        if ($existing) {
            return response()->json(['status' => false, 'code' => 'case_exists', 'caseId' => (string) $existing, 'message' => 'This player already has an open case'], 409);
        }
        [$case, $err] = Cases::open((int) $uid, $title, $summary ?: null, $sev, AdminAccess::actorId($r));
        if ($err) {
            return response()->json(['status' => false, 'message' => $err], 404);
        }

        return $this->ok($this->caseRow($this->loadCase((int) $case->id)), 201);
    }

    public function showCase(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'fraud.view')) {
            return $deny;
        }
        $c = ctype_digit($id) ? DB::table('fraud_cases as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id')->leftJoin('users as a', 'a.id', '=', 'c.assigned_to')
            ->where('c.id', (int) $id)->first(['c.*', 'u.username', 'a.username as assignee']) : null;
        if (! $c) {
            return response()->json(['status' => false, 'message' => 'Case not found'], 404);
        }
        $events = DB::table('fraud_case_events as e')->leftJoin('users as a', 'a.id', '=', 'e.actor_id')->where('e.case_id', $c->id)->orderBy('e.id')
            ->get(['e.*', 'a.username as actor']);
        $snap = json_decode((string) $c->risk_snapshot, true) ?: null;

        return $this->ok(['case' => $this->caseRow($c) + ['riskAtOpen' => $snap], 'user' => $this->userCard((int) $c->user_id),
            'restrictions' => Cases::restrictions((int) $c->user_id), 'risk' => Risk::score((int) $c->user_id),
            'events' => $events->map(fn ($e) => ['id' => (string) $e->id, 'type' => $e->type, 'action' => $e->action, 'body' => $e->body,
                'meta' => json_decode((string) $e->meta, true), 'actor' => $e->actor, 'createdAt' => (string) $e->created_at])->values(),
            'actions' => Cases::ACTIONS, 'canAct' => AdminAccess::allows($r->attributes->get('authUser'), 'fraud.act')]);
    }

    private function loadCase(int $id): object
    {
        return DB::table('fraud_cases as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id')->leftJoin('users as a', 'a.id', '=', 'c.assigned_to')
            ->where('c.id', $id)->first(['c.*', 'u.username', 'a.username as assignee']);
    }

    private function findCase(string $id): ?object
    {
        return ctype_digit($id) ? DB::table('fraud_cases')->where('id', (int) $id)->first() : null;
    }

    /** POST /cases/{id}/notes {body} */
    public function note(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'fraud.act')) {
            return $deny;
        }
        $c = $this->findCase($id);
        if (! $c) {
            return response()->json(['status' => false, 'message' => 'Case not found'], 404);
        }
        $body = trim(strip_tags((string) $r->input('body', '')));
        if (mb_strlen($body) < 2 || mb_strlen($body) > 4000) {
            return $this->invalid(['body' => 'Note 2–4000 characters']);
        }
        Cases::event((int) $c->id, AdminAccess::actorId($r), 'note', $body);
        DB::table('fraud_cases')->where('id', $c->id)->update(['updated_at' => now()]);
        Audit::log(AdminAccess::actorId($r), 'fraud.case_note', 'fraud_case', (string) $c->id, [], ['length' => mb_strlen($body)]);

        return $this->ok(['saved' => true], 201);
    }

    /** PATCH /cases/{id} {status?, severity?, assignedTo?, reason} — closing/dismissing needs a reason (stored as resolution). */
    public function update(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'fraud.act')) {
            return $deny;
        }
        $c = $this->findCase($id);
        if (! $c) {
            return response()->json(['status' => false, 'message' => 'Case not found'], 404);
        }
        $reason = $this->reason($r);
        if (! $reason) {
            return $this->invalid(['reason' => 'A reason is required (min 5 characters)']);
        }
        $set = [];
        $e = [];
        if ($r->has('status')) {
            $s = (string) $r->input('status');
            if (! in_array($s, Cases::STATUSES, true)) {
                $e['status'] = 'Unknown status';
            } elseif ($s !== $c->status) {
                $set['status'] = $s;
                if (in_array($s, ['closed', 'dismissed'], true)) {
                    $set['closed_at'] = now();
                    $set['closed_by'] = AdminAccess::actorId($r);
                    $set['resolution'] = $reason;
                } else {
                    $set['closed_at'] = null;
                }
            }
        }
        if ($r->has('severity')) {
            $s = (string) $r->input('severity');
            in_array($s, Cases::SEVERITIES, true) ? ($s !== $c->severity ? $set['severity'] = $s : null) : $e['severity'] = 'Unknown severity';
        }
        if ($r->has('assignedTo')) {
            $a = $r->input('assignedTo');
            if ($a === null || $a === '') {
                $set['assigned_to'] = null;
            } elseif (! ctype_digit((string) $a) || ! DB::table('users')->where('id', (int) $a)->whereNotNull('role_type')->where('role_type', '!=', 'player')->exists()) {
                $e['assignedTo'] = 'Staff member not found';
            } else {
                $set['assigned_to'] = (int) $a;
            }
        }
        if ($e) {
            return $this->invalid($e);
        }
        if (! $set) {
            return response()->json(['status' => false, 'message' => 'Nothing changed'], 409);
        }
        $before = array_intersect_key((array) $c, $set);
        DB::table('fraud_cases')->where('id', $c->id)->update($set + ['updated_at' => now()]);
        $type = isset($set['status']) ? 'status' : (array_key_exists('assigned_to', $set) ? 'assigned' : 'status');
        Cases::event((int) $c->id, AdminAccess::actorId($r), $type, $reason, null, ['from' => $before, 'to' => array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format(DATE_ATOM) : $v, $set)]);
        Audit::log(AdminAccess::actorId($r), 'fraud.case_updated', 'fraud_case', (string) $c->id, $before, $set, $reason);
        \App\Support\M20\Risk::store((int) $c->user_id);

        return $this->ok($this->caseRow($this->loadCase((int) $c->id)));
    }

    /** POST /cases/{id}/actions {action, reason, password?} */
    public function act(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'fraud.act')) {
            return $deny;
        }
        $c = $this->findCase($id);
        if (! $c) {
            return response()->json(['status' => false, 'message' => 'Case not found'], 404);
        }
        $action = (string) $r->input('action', '');
        if (! in_array($action, Cases::ACTIONS, true)) {
            return $this->invalid(['action' => 'One of '.implode(', ', Cases::ACTIONS)]);
        }
        $reason = $this->reason($r);
        if (! $reason) {
            return $this->invalid(['reason' => 'A reason is required (min 5 characters)']);
        }
        if (in_array($c->status, ['closed', 'dismissed'], true) && ! in_array($action, ['release_wallet', 'clear_verification', 'unlock_account', 'rescore'], true)) {
            return response()->json(['status' => false, 'message' => 'Reopen the case before restricting the account'], 409);
        }
        if (in_array($action, ['lock_account', 'unlock_account'], true)) {
            if ($deny = AdminAccess::deny($r, 'account-security.manage')) {
                return $deny;
            }
            $admin = User::find(AdminAccess::actorId($r));
            if (! $admin) {
                return response()->json(['status' => false, 'message' => 'Forbidden'], 403);
            }
            if ($deny = StepUp::require($r, $admin, true)) {
                return $deny;
            }
        }
        [$code, $payload] = Cases::act($c, $action, $reason, (int) AdminAccess::actorId($r), $r);

        return response()->json($payload, $code);
    }

    /** GET /staff — assignable staff for the case form. */
    public function staff(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'fraud.view')) {
            return $deny;
        }

        return $this->ok(DB::table('users')->where('role_type', '!=', 'player')->whereNotNull('role_type')->orderBy('username')->limit(200)
            ->get(['id', 'username', 'role_name'])->map(fn ($u) => ['id' => (string) $u->id, 'username' => $u->username, 'role' => $u->role_name])->values());
    }
}
