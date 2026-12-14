<?php

namespace App\Http\Controllers\Api\M07;

use App\Http\Controllers\Controller;
use App\Models\EngagementSquad;
use App\Models\LfgApplication;
use App\Models\LfgPost;
use App\Models\SocialReport;
use App\Models\SquadChatMessage;
use App\Models\User;
use App\Models\UserEngagementSquad;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M01\Tournament;
use App\Support\M07\Lfg;
use App\Support\M07\SquadError;
use App\Support\M07\SquadService;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Module 07 — admin moderation for Squad Finder posts, squads, their reports and the roles-per-game list. */
class AdminLfgController extends Controller
{
    use RespondsM07;

    private const REPORT_TYPES = ['lfg_post', 'squad'];

    /** GET /api/v3/lfg/stats */
    public function stats(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'lfg.view')) {
            return $deny;
        }

        return $this->ok([
            'openPosts' => LfgPost::where('status', 'open')->where('expires_at', '>', now())->count(),
            'postsToday' => LfgPost::where('created_at', '>', now()->subDay())->count(),
            'pendingApplications' => LfgApplication::where('status', 'pending')->count(),
            'acceptedToday' => LfgApplication::where('status', 'accepted')->where('decided_at', '>', now()->subDay())->count(),
            'activeSquads' => EngagementSquad::where('status', 'active')->count(),
            'recruitingSquads' => EngagementSquad::where('status', 'active')->where('recruiting', true)->count(),
            'openReports' => SocialReport::whereIn('target_type', self::REPORT_TYPES)->where('status', 'open')->count(),
            'enabled' => Lfg::enabled(),
        ]);
    }

    /** GET /api/v3/lfg/posts?status&game&q&reported=1&demo=0|1&page&perPage */
    public function posts(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'lfg.view')) {
            return $deny;
        }
        [$page, $per] = $this->pageParams($request, 25, 100);
        $q = LfgPost::query();
        $st = (string) $request->query('status', '');
        if ($st === 'expired') {
            $q->where(fn ($w) => $w->where('status', 'expired')->orWhere(fn ($x) => $x->whereIn('status', ['open', 'filled'])->where('expires_at', '<=', now())));
        } elseif (in_array($st, LfgPost::STATUSES, true)) {
            $q->where('status', $st);
            if (in_array($st, ['open', 'filled'], true)) {
                $q->where('expires_at', '>', now());
            }
        }
        $game = (string) $request->query('game', '');
        if (in_array($game, Tournament::GAME_KEYS, true)) {
            $q->where('game_key', $game);
        }
        $term = trim((string) $request->query('q', ''));
        if ($term !== '') {
            $like = '%'.mb_strtolower(mb_substr($term, 0, 60)).'%';
            $uids = User::whereRaw('LOWER(username) LIKE ?', [$like])->limit(200)->pluck('id');
            $q->where(fn ($w) => $w->whereIn('user_id', $uids)->orWhereRaw('LOWER(note) LIKE ?', [$like])->orWhere('id', ctype_digit($term) ? (int) $term : 0));
        }
        $reportedIds = SocialReport::where('target_type', 'lfg_post')->where('status', 'open')->pluck('target_id');
        if ($request->boolean('reported')) {
            $q->whereIn('id', $reportedIds);
        }
        if ($request->query('demo') !== null && $request->query('demo') !== '') {
            $q->where('is_demo', $request->boolean('demo'));
        }
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('id')->forPage($page, $per)->get();
        $reports = SocialReport::where('target_type', 'lfg_post')->whereIn('target_id', $rows->pluck('id'))
            ->select('target_id', DB::raw('COUNT(*) as n'), DB::raw("SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) as open_n"))
            ->groupBy('target_id')->get()->keyBy('target_id');
        $apps = LfgApplication::whereIn('post_id', $rows->pluck('id'))->select('post_id', DB::raw('COUNT(*) as n'))->groupBy('post_id')->pluck('n', 'post_id');
        $out = Lfg::serializePosts($rows, null);
        foreach ($out as &$r) {
            $id = (int) $r['id'];
            $p = $rows->firstWhere('id', $id);
            $r['reports'] = (int) ($reports[$id]->n ?? 0);
            $r['openReports'] = (int) ($reports[$id]->open_n ?? 0);
            $r['applications'] = (int) ($apps[$id] ?? 0);
            $r['rawStatus'] = $p->status;
            $r['removedReason'] = $p->removed_reason;
        }
        unset($r);

        return $this->ok(['results' => $out, 'total' => $total, 'page' => $page, 'perPage' => $per]);
    }

    /** POST /api/v3/lfg/posts/{id}/remove {reason} */
    public function removePost(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'lfg.moderate')) {
            return $deny;
        }
        $reason = trim((string) $request->input('reason', ''));
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 300) {
            return $this->fail('A reason (3–300 characters) is required', 422, 'validation', ['reason' => 'required']);
        }
        $p = LfgPost::find($id);
        if (! $p) {
            return $this->fail('Post not found', 404, 'not_found');
        }
        if ($p->status === 'removed') {
            return $this->fail('Post is already removed', 409, 'already_removed');
        }
        $actor = AdminAccess::actorId($request);
        DB::transaction(function () use ($p, $reason, $actor) {
            $before = ['status' => $p->status];
            $p->status = 'removed';
            $p->removed_reason = $reason;
            $p->removed_by = $actor;
            $p->closed_at = now();
            $p->save();
            Lfg::cancelPending($p, 'Post removed by a moderator');
            SocialReport::where('target_type', 'lfg_post')->where('target_id', $p->id)->where('status', 'open')->update(['status' => 'resolved', 'updated_at' => now()]);
            Audit::log($actor, 'lfg.post_removed', 'lfg_post', (string) $p->id, $before, ['status' => 'removed'], $reason, ['author_id' => $p->user_id]);
        });
        Lfg::notify('lfg.post_removed', (int) $p->user_id, ['game' => Lfg::gameLabel($p->game_key), 'reason' => $reason,
            'entity_type' => 'lfg_post', 'entity_id' => (string) $p->id], "lfg:post:{$p->id}:removed");

        return $this->ok(['id' => (string) $p->id, 'status' => 'removed'], 200, 'Post removed');
    }

    /** GET /api/v3/lfg/squads?status&game&q&page */
    public function squads(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'lfg.view')) {
            return $deny;
        }
        [$page, $per] = $this->pageParams($request, 25, 100);
        $q = EngagementSquad::query();
        $st = (string) $request->query('status', '');
        if (in_array($st, ['active', 'disbanded'], true)) {
            $q->where('status', $st);
        }
        $game = (string) $request->query('game', '');
        if (in_array($game, Tournament::GAME_KEYS, true)) {
            $q->where('game_key', $game);
        }
        $term = trim((string) $request->query('q', ''));
        if ($term !== '') {
            $like = '%'.mb_strtolower(mb_substr($term, 0, 60)).'%';
            $q->where(fn ($w) => $w->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(tag) LIKE ?', [$like])->orWhere('id', ctype_digit($term) ? (int) $term : 0));
        }
        if ($request->boolean('reported')) {
            $q->whereIn('id', SocialReport::where('target_type', 'squad')->where('status', 'open')->pluck('target_id'));
        }
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('id')->forPage($page, $per)->get();
        $counts = UserEngagementSquad::whereIn('squad_id', $rows->pluck('id'))->select('squad_id', DB::raw('COUNT(*) as n'))->groupBy('squad_id')->pluck('n', 'squad_id')->all();
        $cards = Lfg::userCards($rows->pluck('owner_id')->all());
        $reports = SocialReport::where('target_type', 'squad')->where('status', 'open')->whereIn('target_id', $rows->pluck('id'))
            ->select('target_id', DB::raw('COUNT(*) as n'))->groupBy('target_id')->pluck('n', 'target_id');

        return $this->ok(['results' => $rows->map(fn ($s) => array_merge(SquadService::serialize($s, null, false, $counts, $cards), [
            'openReports' => (int) ($reports[$s->id] ?? 0), 'disbandReason' => $s->disband_reason,
            'disbandedAt' => $s->disbanded_at ? (string) $s->disbanded_at : null,
        ]))->values()->all(), 'total' => $total, 'page' => $page, 'perPage' => $per]);
    }

    /** GET /api/v3/lfg/squads/{id} — members, recent chat (moderation), reports. */
    public function squad(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'lfg.view')) {
            return $deny;
        }
        $s = EngagementSquad::find($id);
        if (! $s) {
            return $this->fail('Squad not found', 404, 'not_found');
        }
        $data = SquadService::serialize($s, null, true);
        $data['disbandReason'] = $s->disband_reason;
        $data['chat'] = SquadChatMessage::where('squad_id', $s->id)->orderByDesc('id')->limit(40)->get()->reverse()->values()
            ->map(fn ($m) => ['id' => (string) $m->id, 'username' => $m->username, 'body' => $m->body, 'createdAt' => $m->created_at?->toIso8601String()])->all();
        $data['reports'] = $this->serializeReports(SocialReport::where('target_type', 'squad')->where('target_id', $s->id)->orderByDesc('id')->limit(30)->get());

        return $this->ok($data);
    }

    /** POST /api/v3/lfg/squads/{id}/disband {reason} */
    public function disbandSquad(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'lfg.moderate')) {
            return $deny;
        }
        $reason = trim((string) $request->input('reason', ''));
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 300) {
            return $this->fail('A reason (3–300 characters) is required', 422, 'validation', ['reason' => 'required']);
        }
        $s = EngagementSquad::find($id);
        if (! $s) {
            return $this->fail('Squad not found', 404, 'not_found');
        }
        try {
            SquadService::disband($s, AdminAccess::actorId($request), $reason, true);
        } catch (SquadError $e) {
            return $this->failSquad($e);
        }
        SocialReport::where('target_type', 'squad')->where('target_id', $s->id)->where('status', 'open')->update(['status' => 'resolved', 'updated_at' => now()]);

        return $this->ok(['id' => (string) $s->id, 'status' => 'disbanded'], 200, 'Squad disbanded');
    }

    /** GET /api/v3/lfg/reports?status=open|resolved&type=lfg_post|squad&page */
    public function reports(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'lfg.view')) {
            return $deny;
        }
        [$page, $per] = $this->pageParams($request, 25, 100);
        $q = SocialReport::whereIn('target_type', self::REPORT_TYPES);
        $type = (string) $request->query('type', '');
        if (in_array($type, self::REPORT_TYPES, true)) {
            $q->where('target_type', $type);
        }
        $st = (string) $request->query('status', 'open');
        if (in_array($st, ['open', 'reviewing', 'resolved'], true)) {
            $q->where('status', $st);
        }
        $total = (clone $q)->count();

        return $this->ok(['results' => $this->serializeReports($q->orderByDesc('id')->forPage($page, $per)->get()), 'total' => $total, 'page' => $page, 'perPage' => $per]);
    }

    /** POST /api/v3/lfg/reports/{id}/resolve {action: dismiss|remove, reason} */
    public function resolveReport(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'lfg.moderate')) {
            return $deny;
        }
        $r = SocialReport::whereIn('target_type', self::REPORT_TYPES)->find($id);
        if (! $r) {
            return $this->fail('Report not found', 404, 'not_found');
        }
        $action = (string) $request->input('action', 'dismiss');
        $reason = trim((string) $request->input('reason', ''));
        if (! in_array($action, ['dismiss', 'remove'], true) || mb_strlen($reason) < 3 || mb_strlen($reason) > 300) {
            return $this->fail('Pick an action and give a reason (3–300 characters)', 422, 'validation', ['reason' => 'required']);
        }
        if ($action === 'remove') {
            $res = $r->target_type === 'lfg_post' ? $this->removePost($request, (string) $r->target_id) : $this->disbandSquad($request, (string) $r->target_id);
            if ($res->getStatusCode() >= 400 && $res->getStatusCode() !== 409) {
                return $res;
            }
        }
        $before = ['status' => $r->status];
        $r->status = 'resolved';
        $r->save();
        Audit::log(AdminAccess::actorId($request), 'lfg.report_resolved', 'social_report', (string) $r->id, $before, ['status' => 'resolved', 'action' => $action], $reason,
            ['target_type' => $r->target_type, 'target_id' => $r->target_id]);

        return $this->ok(['id' => (string) $r->id, 'status' => 'resolved'], 200, $action === 'remove' ? 'Removed and resolved' : 'Report dismissed');
    }

    /** GET /api/v3/lfg/roles */
    public function roles(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'lfg.view')) {
            return $deny;
        }

        return $this->ok([
            'games' => array_map(fn ($g) => ['key' => $g, 'name' => Lfg::gameLabel($g)], Tournament::GAME_KEYS),
            'roles' => Lfg::rolesPerGame(),
            'version' => Settings::version('lfg'),
        ]);
    }

    /** PUT /api/v3/lfg/roles {roles:{game:[..]}, reason} — saved through the Settings Hub (versioned + audited). */
    public function saveRoles(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'lfg.moderate')) {
            return $deny;
        }
        $reason = trim((string) $request->input('reason', ''));
        if (mb_strlen($reason) < 3) {
            return $this->fail('A reason is required', 422, 'validation', ['reason' => 'required']);
        }
        $raw = $request->input('roles');
        if (! is_array($raw)) {
            return $this->fail('roles must be an object of game -> list', 422, 'validation', ['roles' => 'invalid']);
        }
        $clean = [];
        $errors = [];
        foreach (Tournament::GAME_KEYS as $g) {
            $list = $raw[$g] ?? [];
            if (! is_array($list)) {
                $errors[$g] = 'Must be a list';
                continue;
            }
            $seen = [];
            foreach ($list as $role) {
                $role = trim(strip_tags((string) $role));
                if ($role === '') {
                    continue;
                }
                if (mb_strlen($role) > 30 || ! preg_match('/^[\p{L}\p{N} .&\/+-]+$/u', $role)) {
                    $errors[$g] = 'Invalid role name: '.mb_substr($role, 0, 30);
                    continue;
                }
                if (! in_array(mb_strtolower($role), array_map('mb_strtolower', $seen), true)) {
                    $seen[] = $role;
                }
            }
            if (count($seen) > 12) {
                $errors[$g] = 'Up to 12 roles per game';
            }
            $clean[$g] = $seen;
        }
        if ($errors) {
            return $this->fail(reset($errors), 422, 'validation', $errors);
        }
        try {
            $res = Settings::update('lfg', ['roles_per_game' => $clean], $reason, AdminAccess::actorId($request));
        } catch (ValidationException $e) {
            return $this->fail('Invalid roles', 422, 'validation', array_map(fn ($m) => is_array($m) ? ($m[0] ?? '') : $m, $e->errors()));
        }

        return $this->ok(['roles' => Lfg::rolesPerGame(), 'version' => $res['version'] ?? Settings::version('lfg')], 200, 'Roles saved');
    }

    private function serializeReports($rows): array
    {
        $posts = LfgPost::whereIn('id', $rows->where('target_type', 'lfg_post')->pluck('target_id'))->get()->keyBy('id');
        $squads = EngagementSquad::whereIn('id', $rows->where('target_type', 'squad')->pluck('target_id'))->get()->keyBy('id');
        $users = User::whereIn('id', $rows->pluck('reporter_id')->merge($posts->pluck('user_id'))->merge($squads->pluck('owner_id'))->filter())->pluck('username', 'id');

        return $rows->map(function ($r) use ($posts, $squads, $users) {
            $target = null;
            if ($r->target_type === 'lfg_post' && ($p = $posts[$r->target_id] ?? null)) {
                $target = ['id' => (string) $p->id, 'label' => Lfg::gameLabel($p->game_key).' · '.$p->mode, 'text' => (string) ($p->note ?? ''),
                    'owner' => $users[$p->user_id] ?? null, 'status' => $p->status];
            } elseif ($r->target_type === 'squad' && ($s = $squads[$r->target_id] ?? null)) {
                $target = ['id' => (string) $s->id, 'label' => $s->name.($s->tag ? ' ['.$s->tag.']' : ''), 'text' => (string) ($s->description ?? ''),
                    'owner' => $users[$s->owner_id] ?? null, 'status' => $s->status];
            }

            return [
                'id' => (string) $r->id, 'type' => $r->target_type, 'targetId' => (string) $r->target_id, 'target' => $target,
                'reason' => $r->reason, 'details' => (string) ($r->details ?? ''), 'status' => $r->status,
                'reporter' => $users[$r->reporter_id] ?? null, 'createdAt' => $r->created_at?->toIso8601String(),
            ];
        })->values()->all();
    }
}
