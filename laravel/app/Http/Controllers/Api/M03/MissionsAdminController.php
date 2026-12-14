<?php

namespace App\Http\Controllers\Api\M03;

use App\Http\Controllers\Controller;
use App\Models\EngagementBadge;
use App\Models\EngagementMission;
use App\Models\EngagementRewardGrant;
use App\Models\Game;
use App\Models\MissionClaim;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M03\Goals;
use App\Support\M03\MissionClaimException;
use App\Support\M03\Missions;
use App\Support\M03\Period;
use App\Support\M03\Rewards;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/** Module 03 — admin missions: CRUD + pause, review queue, budgets, reward history. Behind jwt.admin. */
class MissionsAdminController extends Controller
{
    private function err(string $message, array $errors = [], int $status = 422): JsonResponse
    {
        return response()->json(['status' => false, 'message' => $message, 'errors' => (object) $errors], $status);
    }

    private function reason(Request $r): ?string
    {
        $reason = trim((string) $r->input('reason', ''));

        return mb_strlen($reason) >= 3 ? mb_substr($reason, 0, 300) : null;
    }

    public function present(EngagementMission $m, array $stats = []): array
    {
        return [
            'id' => (string) $m->id,
            'title' => $m->title,
            'description' => $m->description,
            'category' => $m->category,
            'goalType' => $m->goal_type,
            'goalParams' => $m->goal_params ?? (object) [],
            'target' => (int) $m->target,
            'rewards' => Rewards::present(Missions::rewardsOf($m)),
            'repeatable' => (bool) $m->repeatable,
            'dailyClaimLimit' => (int) $m->daily_claim_limit,
            'lifetimeClaimLimit' => (int) $m->lifetime_claim_limit,
            'cooldownMinutes' => (int) $m->cooldown_minutes,
            'conditions' => $m->conditions ?? (object) [],
            'startsAt' => $m->starts_at?->toIso8601String(),
            'endsAt' => $m->ends_at?->toIso8601String(),
            'active' => (bool) $m->active,
            'paused' => $m->paused_at !== null,
            'pausedAt' => $m->paused_at?->toIso8601String(),
            'pauseReason' => $m->pause_reason,
            'sortOrder' => (int) $m->sort_order,
            'icon' => $m->icon,
            'isDemo' => (bool) $m->is_demo,
            'status' => ! $m->active ? 'inactive' : ($m->paused_at ? 'paused' : (($m->starts_at && $m->starts_at->isFuture()) ? 'scheduled' : (($m->ends_at && $m->ends_at->isPast()) ? 'ended' : 'live'))),
            'stats' => $stats,
            'createdAt' => $m->created_at?->toIso8601String(),
            'updatedAt' => $m->updated_at?->toIso8601String(),
        ];
    }

    /** GET /v3/missions/meta */
    public function meta(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'missions.view')) {
            return $deny;
        }

        return response()->json(['status' => true, 'data' => [
            'categories' => Missions::CATEGORIES,
            'goalTypes' => Goals::catalog(),
            'rewardTypes' => Rewards::TYPES,
            'conditions' => array_map(fn ($k) => ['key' => $k, 'label' => Goals::CONDITION_LABELS[$k]], ['email', 'phone', 'identity', 'kyc']),
            'badges' => EngagementBadge::orderBy('title')->get(['id', 'title'])->map(fn ($b) => ['id' => (string) $b->id, 'title' => $b->title]),
            'games' => Game::orderBy('name')->get(['id', 'name'])->map(fn ($g) => ['id' => (string) $g->id, 'name' => $g->name]),
            'timezone' => Period::tz(),
            'resets' => ['daily' => Period::day()[1]->toIso8601String(), 'weekly' => Period::week()[1]->toIso8601String()],
            'enabled' => Settings::enabled('missions'),
        ]]);
    }

    /** GET /v3/missions?category&status&q */
    public function index(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'missions.view')) {
            return $deny;
        }
        $q = EngagementMission::query()->orderBy('sort_order')->orderBy('id');
        if (in_array($request->query('category'), Missions::CATEGORIES, true)) {
            $q->where('category', $request->query('category'));
        }
        if ($s = trim((string) $request->query('q', ''))) {
            $q->where('title', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%');
        }
        $rows = $q->limit(500)->get();
        [$dStart] = Period::day();
        $ids = $rows->pluck('id');
        $agg = MissionClaim::whereIn('mission_id', $ids)->selectRaw('mission_id, status, count(*) as n')->groupBy('mission_id', 'status')->get();
        $today = MissionClaim::whereIn('mission_id', $ids)->where('created_at', '>=', $dStart)->selectRaw('mission_id, count(*) as n')->groupBy('mission_id')->pluck('n', 'mission_id');
        $stats = [];
        foreach ($agg as $a) {
            $stats[$a->mission_id][$a->status] = (int) $a->n;
        }
        $out = $rows->map(fn ($m) => $this->present($m, [
            'credited' => $stats[$m->id]['credited'] ?? 0, 'held' => $stats[$m->id]['held'] ?? 0, 'rejected' => $stats[$m->id]['rejected'] ?? 0, 'today' => (int) ($today[$m->id] ?? 0),
        ]));
        $status = (string) $request->query('status', '');
        if ($status !== '') {
            $out = $out->filter(fn ($m) => $m['status'] === $status);
        }

        return response()->json(['status' => true, 'data' => ['results' => $out->values(), 'total' => $out->count()]]);
    }

    /** Validate input into column values. */
    private function input(Request $r, ?EngagementMission $cur = null): array
    {
        $errors = [];
        $title = trim((string) $r->input('title', $cur?->title ?? ''));
        if ($title === '' || mb_strlen($title) > 120) {
            $errors['title'] = 'Title is required (max 120)';
        }
        $desc = trim((string) $r->input('description', $cur?->description ?? ''));
        if (mb_strlen($desc) > 255) {
            $errors['description'] = 'Max 255 characters';
        }
        $category = (string) $r->input('category', $cur?->category ?? 'daily');
        if (! in_array($category, Missions::CATEGORIES, true)) {
            $errors['category'] = 'Unknown category';
        }
        $goal = (string) $r->input('goalType', $cur?->goal_type ?? 'matches_joined');
        if (! isset(Goals::TYPES[$goal])) {
            $errors['goalType'] = 'Unknown goal type';
        }
        $target = (int) $r->input('target', $cur?->target ?? 1);
        if (in_array($goal, Goals::BINARY, true)) {
            $target = 1;
        }
        if ($target < 1 || $target > 100000 || ($goal === 'profile_completion' && $target > 100)) {
            $errors['target'] = $goal === 'profile_completion' ? 'Target must be 1–100 (%)' : 'Target must be 1–100000';
        }
        $rewards = [];
        try {
            $rewards = Rewards::normalize($r->input('rewards', $cur ? Missions::rewardsOf($cur) : []));
            if ($rewards === []) {
                $errors['rewards'] = 'Add at least one reward';
            }
        } catch (InvalidArgumentException $e) {
            $errors['rewards'] = $e->getMessage();
        }
        $params = (array) $r->input('goalParams', $cur?->goal_params ?? []);
        $params = array_filter([
            'gameId' => ! empty($params['gameId']) ? (int) $params['gameId'] : null,
            'minEntryFee' => isset($params['minEntryFee']) && (float) $params['minEntryFee'] > 0 ? round((float) $params['minEntryFee'], 2) : null,
        ], fn ($v) => $v !== null);
        $cond = (array) $r->input('conditions', $cur?->conditions ?? []);
        $verified = array_values(array_intersect((array) ($cond['verified'] ?? []), ['email', 'phone', 'identity', 'kyc']));
        $cond = array_filter(['verified' => $verified ?: null, 'minAccountAgeDays' => max(0, min(3650, (int) ($cond['minAccountAgeDays'] ?? 0))) ?: null,
            'minLevel' => max(0, min(1000, (int) ($cond['minLevel'] ?? 0))) ?: null], fn ($v) => $v !== null);
        $limits = [];
        foreach (['dailyClaimLimit' => 'daily_claim_limit', 'lifetimeClaimLimit' => 'lifetime_claim_limit', 'cooldownMinutes' => 'cooldown_minutes'] as $in => $col) {
            $v = (int) $r->input($in, $cur?->{$col} ?? 0);
            if ($v < 0 || $v > 1000000) {
                $errors[$in] = 'Must be 0–1,000,000';
            }
            $limits[$col] = $v;
        }
        $dates = [];
        foreach (['startsAt' => 'starts_at', 'endsAt' => 'ends_at'] as $in => $col) {
            $v = $r->has($in) ? $r->input($in) : $cur?->{$col};
            if ($v === null || $v === '') {
                $dates[$col] = null;
                continue;
            }
            try {
                $dates[$col] = $v instanceof Carbon ? $v : Carbon::parse((string) $v);
            } catch (\Throwable) {
                $errors[$in] = 'Invalid date';
            }
        }
        if (! empty($dates['starts_at']) && ! empty($dates['ends_at']) && $dates['ends_at']->lte($dates['starts_at'])) {
            $errors['endsAt'] = 'End must be after start';
        }
        if ($errors) {
            throw new MissionClaimException('Please fix the highlighted fields', 422, 'validation', ['errors' => $errors]);
        }
        $bac = Rewards::bacOf($rewards);

        return [
            'title' => $title, 'description' => $desc, 'category' => $category, 'goal_type' => $goal, 'goal_params' => $params ?: null,
            'target' => $target, 'rewards' => $rewards, 'reward_bac' => $bac, 'kind' => $cur?->kind ?? 'generic',
            'repeatable' => $r->has('repeatable') ? $r->boolean('repeatable') : (bool) ($cur?->repeatable ?? false),
            'conditions' => $cond ?: null, 'active' => $r->has('active') ? $r->boolean('active') : (bool) ($cur?->active ?? true),
            'sort_order' => (int) $r->input('sortOrder', $cur?->sort_order ?? 0),
            'icon' => $r->has('icon') ? (mb_substr((string) $r->input('icon'), 0, 40) ?: null) : $cur?->icon,
        ] + $limits + $dates;
    }

    private function snapshot(EngagementMission $m): array
    {
        return collect($this->present($m))->except(['stats', 'createdAt', 'updatedAt', 'status'])->all();
    }

    /** POST /v3/missions */
    public function store(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'missions.edit')) {
            return $deny;
        }
        try {
            $data = $this->input($request);
        } catch (MissionClaimException $e) {
            return $e->toResponse();
        }
        $m = EngagementMission::create($data);
        Audit::log(AdminAccess::actorId($request), 'missions.created', 'mission', (string) $m->id, [], $this->snapshot($m), $this->reason($request));

        return response()->json(['status' => true, 'data' => $this->present($m)], 201);
    }

    /** PUT /v3/missions/{id} */
    public function update(Request $request, int $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'missions.edit')) {
            return $deny;
        }
        $m = EngagementMission::find($id);
        if (! $m) {
            return $this->err('Mission not found', [], 404);
        }
        $before = $this->snapshot($m);
        try {
            $data = $this->input($request, $m);
        } catch (MissionClaimException $e) {
            return $e->toResponse();
        }
        $m->update($data);
        $after = $this->snapshot($m->fresh());
        $changedB = array_filter($before, fn ($v, $k) => json_encode($v) !== json_encode($after[$k] ?? null), ARRAY_FILTER_USE_BOTH);
        Audit::log(AdminAccess::actorId($request), 'missions.updated', 'mission', (string) $m->id, $changedB, array_intersect_key($after, $changedB), $this->reason($request));

        return response()->json(['status' => true, 'data' => $this->present($m->fresh())]);
    }

    /** POST /v3/missions/{id}/pause  {reason} | /resume */
    public function pause(Request $request, int $id): JsonResponse
    {
        return $this->setPaused($request, $id, true);
    }

    public function resume(Request $request, int $id): JsonResponse
    {
        return $this->setPaused($request, $id, false);
    }

    private function setPaused(Request $request, int $id, bool $pause): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'missions.edit')) {
            return $deny;
        }
        $m = EngagementMission::find($id);
        if (! $m) {
            return $this->err('Mission not found', [], 404);
        }
        $reason = $this->reason($request);
        if ($pause && ! $reason) {
            return $this->err('A reason is required', ['reason' => 'At least 3 characters']);
        }
        $before = ['paused' => $m->paused_at !== null];
        $m->paused_at = $pause ? now() : null;
        $m->pause_reason = $pause ? $reason : null;
        $m->save();
        Audit::log(AdminAccess::actorId($request), $pause ? 'missions.paused' : 'missions.resumed', 'mission', (string) $m->id, $before, ['paused' => $pause], $reason);

        return response()->json(['status' => true, 'data' => $this->present($m)]);
    }

    /** DELETE /v3/missions/{id} — only when no claims exist (otherwise pause / deactivate to keep history). */
    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'missions.edit')) {
            return $deny;
        }
        $m = EngagementMission::find($id);
        if (! $m) {
            return $this->err('Mission not found', [], 404);
        }
        if (MissionClaim::where('mission_id', $m->id)->exists()) {
            return $this->err('This mission has claims. Pause or deactivate it instead to keep the history.', [], 409);
        }
        $snap = $this->snapshot($m);
        \App\Models\UserEngagementProgress::where('mission_id', $m->id)->delete();
        $m->delete();
        Audit::log(AdminAccess::actorId($request), 'missions.deleted', 'mission', (string) $id, $snap, [], $this->reason($request));

        return response()->json(['status' => true]);
    }

    // ------------------------------------------------------------------ review queue

    private function userCard(?User $u): ?array
    {
        return $u ? ['id' => (string) $u->id, 'username' => $u->username, 'email' => $u->email, 'avatar' => $u->avatar ?? '',
            'createdAt' => $u->created_at?->toIso8601String(), 'emailVerified' => (bool) $u->email_verified] : null;
    }

    /** GET /v3/missions/claims?status=held&user=&mission=&page&perPage */
    public function claims(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'missions.view')) {
            return $deny;
        }
        $q = MissionClaim::query()->orderByDesc('id');
        if (in_array($request->query('status'), ['held', 'credited', 'rejected'], true)) {
            $q->where('status', $request->query('status'));
        }
        if ($mid = (int) $request->query('mission', 0)) {
            $q->where('mission_id', $mid);
        }
        if ($uq = trim((string) $request->query('user', ''))) {
            $uid = ctype_digit($uq) ? (int) $uq : (int) User::where('username', $uq)->orWhere('email', mb_strtolower($uq))->value('id');
            $q->where('user_id', $uid);
        }
        $per = max(1, min(100, (int) $request->query('perPage', 25)));
        $page = max(1, (int) $request->query('page', 1));
        $total = (clone $q)->count();
        $rows = $q->forPage($page, $per)->get();
        $users = User::whereIn('id', $rows->pluck('user_id')->unique())->get()->keyBy('id');
        $titles = EngagementMission::whereIn('id', $rows->pluck('mission_id')->unique())->pluck('title', 'id');
        $counts = MissionClaim::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return response()->json(['status' => true, 'data' => [
            'results' => $rows->map(fn ($c) => Missions::presentClaim($c, $titles[$c->mission_id] ?? null, $this->userCard($users[$c->user_id] ?? null)) + ['ip' => $c->ip, 'deviceHash' => $c->device_hash ? substr($c->device_hash, 0, 12) : null]),
            'total' => $total, 'page' => $page, 'perPage' => $per,
            'counts' => ['held' => (int) ($counts['held'] ?? 0), 'credited' => (int) ($counts['credited'] ?? 0), 'rejected' => (int) ($counts['rejected'] ?? 0)],
        ]]);
    }

    /** POST /v3/missions/claims/{id}/approve {reason, overrideBudget?} */
    public function approve(Request $request, int $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'missions.review')) {
            return $deny;
        }
        $reason = $this->reason($request);
        if (! $reason) {
            return $this->err('A reason is required', ['reason' => 'At least 3 characters']);
        }
        try {
            $c = Missions::approve($id, AdminAccess::actorId($request), $reason, $request->boolean('overrideBudget'));
        } catch (MissionClaimException $e) {
            return $e->toResponse();
        }

        return response()->json(['status' => true, 'message' => 'Approved and paid', 'data' => Missions::presentClaim($c, EngagementMission::whereKey($c->mission_id)->value('title'))]);
    }

    /** POST /v3/missions/claims/{id}/reject {reason} */
    public function reject(Request $request, int $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'missions.review')) {
            return $deny;
        }
        $reason = $this->reason($request);
        if (! $reason) {
            return $this->err('A reason is required', ['reason' => 'At least 3 characters']);
        }
        try {
            $c = Missions::reject($id, AdminAccess::actorId($request), $reason);
        } catch (MissionClaimException $e) {
            return $e->toResponse();
        }

        return response()->json(['status' => true, 'message' => 'Rejected', 'data' => Missions::presentClaim($c, EngagementMission::whereKey($c->mission_id)->value('title'))]);
    }

    // ------------------------------------------------------------------ budgets + history

    /** GET /v3/missions/budgets — used vs cap for missions and spin (today + this week). */
    public function budgets(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'missions.view')) {
            return $deny;
        }
        [$dStart] = Period::day();

        return response()->json(['status' => true, 'data' => [
            'timezone' => Period::tz(),
            'serverTime' => now()->toIso8601String(),
            'missions' => Rewards::budgets('missions'),
            'spin' => Rewards::budgets('spin'),
            'today' => [
                'claims' => MissionClaim::where('created_at', '>=', $dStart)->count(),
                'held' => MissionClaim::where('status', 'held')->count(),
                'spins' => \App\Models\SpinResult::where('created_at', '>=', $dStart)->count(),
            ],
        ]]);
    }

    /** GET /v3/missions/grants?source=&type=&user=&page — reward history (audit of every credited reward). */
    public function grants(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'missions.view')) {
            return $deny;
        }
        $q = EngagementRewardGrant::query()->orderByDesc('id');
        if (in_array($request->query('source'), ['mission', 'spin', 'admin'], true)) {
            $q->where('source', $request->query('source'));
        }
        if (in_array($request->query('type'), Rewards::TYPES, true)) {
            $q->where('reward_type', $request->query('type'));
        }
        if ($uq = trim((string) $request->query('user', ''))) {
            $uid = ctype_digit($uq) ? (int) $uq : (int) User::where('username', $uq)->orWhere('email', mb_strtolower($uq))->value('id');
            $q->where('user_id', $uid);
        }
        $per = max(1, min(100, (int) $request->query('perPage', 25)));
        $page = max(1, (int) $request->query('page', 1));
        $total = (clone $q)->count();
        $rows = $q->forPage($page, $per)->get();
        $users = User::whereIn('id', $rows->pluck('user_id')->unique())->pluck('username', 'id');

        return response()->json(['status' => true, 'data' => [
            'results' => $rows->map(fn ($g) => [
                'id' => (string) $g->id, 'userId' => (string) $g->user_id, 'username' => $users[$g->user_id] ?? null, 'source' => $g->source,
                'sourceRef' => $g->source_ref, 'type' => $g->reward_type, 'amount' => (float) $g->amount, 'label' => $g->label, 'ref' => $g->ref,
                'meta' => $g->meta, 'isDemo' => (bool) $g->is_demo, 'createdAt' => $g->created_at?->toIso8601String(),
            ]),
            'total' => $total, 'page' => $page, 'perPage' => $per,
        ]]);
    }
}
