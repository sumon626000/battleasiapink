<?php

namespace App\Http\Controllers\Api\M08;

use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\GameMatch;
use App\Models\Notice;
use App\Models\NoticeUserState;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\NoticeEngine;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** Module 08 — admin CRUD, activation, duplicate, preview, read/dismiss log and stats for notices. */
class AdminNoticeController extends Controller
{
    private const AUDIT_FIELDS = ['title', 'body', 'display_mode', 'type', 'colour', 'icon', 'image_url', 'action_label', 'action_url',
        'audience', 'criteria', 'start_at', 'expire_at', 'priority', 'frequency', 'frequency_hours', 'dismissible', 'active'];

    // ------------------------------------------------------------------ list / show

    public function index(Request $request): JsonResponse
    {
        if ($deny = $this->deny($request, false)) {
            return $deny;
        }
        $q = Notice::query();
        if ($s = trim((string) $request->query('q', ''))) {
            $like = '%'.mb_strtolower($s).'%';
            $q->where(fn ($w) => $w->whereRaw('LOWER(title) LIKE ?', [$like])->orWhereRaw('LOWER(COALESCE(body, \'\')) LIKE ?', [$like]));
        }
        foreach (['mode' => 'display_mode', 'type' => 'type', 'audience' => 'audience'] as $param => $col) {
            if ($v = (string) $request->query($param, '')) {
                $q->where($col, $v);
            }
        }
        if ($request->query('demo') === '1') {
            $q->where('is_demo', true);
        } elseif ($request->query('demo') === '0') {
            $q->where('is_demo', false);
        }

        $now = now();
        $counts = [
            'live' => (clone $q)->where('active', true)->where(fn ($w) => $w->whereNull('start_at')->orWhere('start_at', '<=', $now))
                ->where(fn ($w) => $w->whereNull('expire_at')->orWhere('expire_at', '>', $now))->count(),
            'scheduled' => (clone $q)->where('active', true)->where('start_at', '>', $now)->count(),
            'expired' => (clone $q)->where('active', true)->where('expire_at', '<=', $now)->count(),
            'inactive' => (clone $q)->where('active', false)->count(),
        ];
        $counts['all'] = array_sum($counts);

        switch ((string) $request->query('status', '')) {
            case 'live':
                $q->where('active', true)->where(fn ($w) => $w->whereNull('start_at')->orWhere('start_at', '<=', $now))
                    ->where(fn ($w) => $w->whereNull('expire_at')->orWhere('expire_at', '>', $now));
                break;
            case 'scheduled':
                $q->where('active', true)->where('start_at', '>', $now);
                break;
            case 'expired':
                $q->where('active', true)->where('expire_at', '<=', $now);
                break;
            case 'inactive':
                $q->where('active', false);
                break;
        }

        $perPage = min(100, max(1, (int) $request->query('perPage', 25)));
        $page = max(1, (int) $request->query('page', 1));
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('active')->orderByDesc('priority')->orderByDesc('id')->forPage($page, $perPage)->get();
        $stats = $this->statCounts($rows->pluck('id')->all());

        return response()->json(['status' => true, 'data' => [
            'results' => $rows->map(fn (Notice $n) => $this->serialize($n, $stats[$n->id] ?? null))->values(),
            'total' => $total, 'page' => $page, 'perPage' => $perPage, 'counts' => $counts,
        ]]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        if ($deny = $this->deny($request, false)) {
            return $deny;
        }
        $n = Notice::find((int) $id);
        if (! $n) {
            return $this->notFound();
        }
        $stats = $this->statCounts([$n->id]);

        return response()->json(['status' => true, 'data' => $this->serialize($n, $stats[$n->id] ?? null)]);
    }

    /** Options for the editor: games, recent matches, tiers, level support, enums. */
    public function meta(Request $request): JsonResponse
    {
        if ($deny = $this->deny($request, false)) {
            return $deny;
        }
        $hasLevels = false;
        $tiers = ['free', 'premium'];
        try {
            if (Schema::hasTable('user_levels')) {
                $hasLevels = Schema::hasColumn('user_levels', 'level') || Schema::hasColumn('user_levels', 'current_level');
                foreach (['tier', 'rank_key', 'tier_key', 'rank_tier', 'tier_name'] as $col) {
                    if (Schema::hasColumn('user_levels', $col)) {
                        $tiers = array_values(array_unique(array_merge($tiers, DB::table('user_levels')->whereNotNull($col)
                            ->distinct()->limit(50)->pluck($col)->map(fn ($t) => strtolower((string) $t))->all())));
                        break;
                    }
                }
            }
        } catch (Throwable) {
            // Module 4 not ready
        }

        return response()->json(['status' => true, 'data' => [
            'modes' => Notice::MODES, 'types' => Notice::TYPES, 'colours' => Notice::COLOURS, 'icons' => Notice::ICONS,
            'audiences' => Notice::AUDIENCES, 'frequencies' => Notice::FREQUENCIES, 'placements' => Notice::PLACEMENTS,
            'hasLevels' => $hasLevels,
            'tiers' => $tiers,
            'games' => Game::orderBy('name')->get(['id', 'name'])->map(fn ($g) => ['id' => (string) $g->id, 'name' => $g->name]),
            'matches' => GameMatch::orderByDesc('id')->limit(80)->get(['id', 'match_name', 'game_id', 'status', 'match_schedule'])
                ->map(fn ($m) => ['id' => (string) $m->id, 'name' => $m->match_name ?: ('Match #'.$m->id), 'gameId' => (string) $m->game_id,
                    'status' => $m->status, 'schedule' => $m->match_schedule ? Carbon::parse($m->match_schedule)->toIso8601String() : null]),
            'settings' => NoticeEngine::clientSettings(),
        ]]);
    }

    // ------------------------------------------------------------------ write

    public function store(Request $request): JsonResponse
    {
        if ($deny = $this->deny($request, true)) {
            return $deny;
        }
        [$data, $errors] = $this->validated($request, null);
        if ($errors) {
            return $this->invalid($errors);
        }
        $actor = AdminAccess::actorId($request);
        $n = Notice::create($data + ['created_by' => $actor, 'updated_by' => $actor, 'is_demo' => false]);
        Audit::log($actor, 'notices.created', 'notice', (string) $n->id, [], $this->auditable($n), $this->reason($request));

        return response()->json(['status' => true, 'data' => $this->serialize($n->fresh())], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        if ($deny = $this->deny($request, true)) {
            return $deny;
        }
        $n = Notice::find((int) $id);
        if (! $n) {
            return $this->notFound();
        }
        [$data, $errors] = $this->validated($request, $n);
        if ($errors) {
            return $this->invalid($errors);
        }
        $before = $this->auditable($n);
        $n->fill($data + ['updated_by' => AdminAccess::actorId($request)])->save();
        $after = $this->auditable($n->fresh());
        [$b, $a] = $this->diff($before, $after);
        if ($a || $b) {
            Audit::log(AdminAccess::actorId($request), 'notices.updated', 'notice', (string) $n->id, $b, $a, $this->reason($request));
        }

        return response()->json(['status' => true, 'data' => $this->serialize($n->fresh(), $this->statCounts([$n->id])[$n->id] ?? null)]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        if ($deny = $this->deny($request, true)) {
            return $deny;
        }
        $n = Notice::find((int) $id);
        if (! $n) {
            return $this->notFound();
        }
        $reason = $this->reason($request);
        if (! $reason) {
            return $this->invalid(['reason' => 'A reason is required to delete a notice.']);
        }
        $before = $this->auditable($n);
        $states = NoticeUserState::where('notice_id', $n->id)->count();
        DB::transaction(function () use ($n) {
            NoticeUserState::where('notice_id', $n->id)->delete();
            $n->delete();
        });
        Audit::log(AdminAccess::actorId($request), 'notices.deleted', 'notice', (string) $id, $before, [], $reason, ['states_removed' => $states]);

        return response()->json(['status' => true, 'data' => ['deleted' => true]]);
    }

    public function activate(Request $request, string $id): JsonResponse
    {
        return $this->setActive($request, $id, true);
    }

    public function deactivate(Request $request, string $id): JsonResponse
    {
        return $this->setActive($request, $id, false);
    }

    public function duplicate(Request $request, string $id): JsonResponse
    {
        if ($deny = $this->deny($request, true)) {
            return $deny;
        }
        $n = Notice::find((int) $id);
        if (! $n) {
            return $this->notFound();
        }
        $actor = AdminAccess::actorId($request);
        $copy = $n->replicate(['legacy_key', 'created_at', 'updated_at']);
        $copy->title = mb_substr('Copy of '.$n->title, 0, 160);
        $copy->active = false;   // copies start inactive so they never go live by accident
        $copy->is_demo = false;
        $copy->created_by = $actor;
        $copy->updated_by = $actor;
        $copy->save();
        Audit::log($actor, 'notices.duplicated', 'notice', (string) $copy->id, [], $this->auditable($copy), $this->reason($request), ['source_id' => $n->id]);

        return response()->json(['status' => true, 'data' => $this->serialize($copy->fresh())], 201);
    }

    /** POST /preview — validate a draft and return exactly what players would get (rendered body included). Nothing is saved. */
    public function preview(Request $request): JsonResponse
    {
        if ($deny = $this->deny($request, false)) {
            return $deny;
        }
        [$data, $errors] = $this->validated($request, null);
        $n = new Notice($data);
        $n->id = 0;
        $n->created_at = now();

        return response()->json(['status' => true, 'data' => ['notice' => NoticeEngine::present($n), 'errors' => (object) $errors,
            'status' => $n->status(), 'reach' => NoticeEngine::reach($n)]]);
    }

    // ------------------------------------------------------------------ log + stats

    /** GET /{id}/log?filter=seen|read|dismissed&q=&page= — per-user read/dismiss log. */
    public function log(Request $request, string $id): JsonResponse
    {
        if ($deny = $this->deny($request, false)) {
            return $deny;
        }
        $n = Notice::find((int) $id);
        if (! $n) {
            return $this->notFound();
        }
        $q = NoticeUserState::query()->from('notice_user_states as s')
            ->leftJoin('users as u', 'u.id', '=', 's.user_id')
            ->where('s.notice_id', $n->id)
            ->select(['s.*', 'u.username', 'u.display_name', 'u.email']);
        match ((string) $request->query('filter', '')) {
            'read' => $q->whereNotNull('s.read_at'),
            'unread' => $q->whereNull('s.read_at'),
            'dismissed' => $q->whereNotNull('s.dismissed_at'),
            'seen' => $q->whereNotNull('s.seen_at'),
            default => null,
        };
        if ($s = trim((string) $request->query('q', ''))) {
            $like = '%'.mb_strtolower($s).'%';
            $q->where(fn ($w) => $w->whereRaw('LOWER(u.username) LIKE ?', [$like])->orWhereRaw('LOWER(u.email) LIKE ?', [$like])
                ->orWhere('s.user_id', ctype_digit($s) ? (int) $s : -1));
        }
        $perPage = min(100, max(1, (int) $request->query('perPage', 25)));
        $page = max(1, (int) $request->query('page', 1));
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('s.updated_at')->forPage($page, $perPage)->get();

        return response()->json(['status' => true, 'data' => [
            'results' => $rows->map(fn ($r) => [
                'userId' => (string) $r->user_id,
                'username' => $r->username,
                'displayName' => $r->display_name,
                'email' => $r->email ? $this->maskEmail($r->email) : null,
                'seenAt' => $r->seen_at?->toIso8601String(),
                'lastShownAt' => $r->last_shown_at?->toIso8601String(),
                'readAt' => $r->read_at?->toIso8601String(),
                'dismissedAt' => $r->dismissed_at?->toIso8601String(),
                'showCount' => (int) $r->show_count,
                'device' => $r->last_device,
            ])->values(),
            'total' => $total, 'page' => $page, 'perPage' => $perPage,
        ]]);
    }

    public function stats(Request $request, string $id): JsonResponse
    {
        if ($deny = $this->deny($request, false)) {
            return $deny;
        }
        $n = Notice::find((int) $id);
        if (! $n) {
            return $this->notFound();
        }
        $c = $this->statCounts([$n->id])[$n->id] ?? $this->zeroStats();
        $days = [];
        $since = now()->subDays(13)->startOfDay();
        foreach (NoticeUserState::where('notice_id', $n->id)->where(fn ($w) => $w->where('seen_at', '>=', $since)->orWhere('read_at', '>=', $since)->orWhere('dismissed_at', '>=', $since))
            ->get(['seen_at', 'read_at', 'dismissed_at']) as $s) {
            foreach (['seen' => $s->seen_at, 'read' => $s->read_at, 'dismissed' => $s->dismissed_at] as $k => $t) {
                if ($t && $t->gte($since)) {
                    $d = $t->toDateString();
                    $days[$d][$k] = ($days[$d][$k] ?? 0) + 1;
                }
            }
        }
        $timeline = [];
        for ($i = 13; $i >= 0; $i--) {
            $d = now()->subDays($i)->toDateString();
            $timeline[] = ['date' => $d, 'seen' => $days[$d]['seen'] ?? 0, 'read' => $days[$d]['read'] ?? 0, 'dismissed' => $days[$d]['dismissed'] ?? 0];
        }
        $reach = NoticeEngine::reach($n);

        return response()->json(['status' => true, 'data' => $c + [
            'reach' => $reach,
            'readRate' => $c['seen'] > 0 ? round($c['read'] / $c['seen'] * 100, 1) : 0,
            'dismissRate' => $c['seen'] > 0 ? round($c['dismissed'] / $c['seen'] * 100, 1) : 0,
            'timeline' => $timeline,
            'status' => $n->status(),
        ]]);
    }

    // ------------------------------------------------------------------ helpers

    private function setActive(Request $request, string $id, bool $active): JsonResponse
    {
        if ($deny = $this->deny($request, true)) {
            return $deny;
        }
        $n = Notice::find((int) $id);
        if (! $n) {
            return $this->notFound();
        }
        if ($n->active !== $active) {
            $n->active = $active;
            $n->updated_by = AdminAccess::actorId($request);
            $n->save();
            Audit::log(AdminAccess::actorId($request), $active ? 'notices.activated' : 'notices.deactivated', 'notice', (string) $n->id,
                ['active' => ! $active], ['active' => $active], $this->reason($request));
        }

        return response()->json(['status' => true, 'data' => $this->serialize($n->fresh(), $this->statCounts([$n->id])[$n->id] ?? null)]);
    }

    /**
     * Validate + normalise the editor payload (camelCase or snake_case keys).
     *
     * @return array{0: array, 1: array<string, string>}
     */
    private function validated(Request $request, ?Notice $existing): array
    {
        $in = fn (string $camel, string $snake, $default = null) => $request->has($camel) ? $request->input($camel)
            : ($request->has($snake) ? $request->input($snake) : ($existing ? $existing->{$snake} : $default));
        $errors = [];
        $d = [];

        $d['title'] = trim(strip_tags((string) $in('title', 'title', '')));
        if ($d['title'] === '') {
            $errors['title'] = 'Title is required.';
        } elseif (mb_strlen($d['title']) > 160) {
            $errors['title'] = 'Title must be 160 characters or fewer.';
        }
        $rawBody = (string) $in('body', 'body', '');
        if (mb_strlen($rawBody) > NoticeEngine::BODY_MAX) {
            $errors['body'] = 'Message must be '.NoticeEngine::BODY_MAX.' characters or fewer.';
        }
        $d['body'] = NoticeEngine::sanitizeBody($rawBody);

        $enum = function (string $camel, string $snake, array $allowed, string $default, string $label) use ($in, &$errors) {
            $v = (string) $in($camel, $snake, $default);
            if (! in_array($v, $allowed, true)) {
                $errors[$camel] = $label.' must be one of: '.implode(', ', $allowed).'.';

                return $default;
            }

            return $v;
        };
        $d['display_mode'] = $enum('displayMode', 'display_mode', Notice::MODES, 'modal', 'Display mode');
        $d['type'] = $enum('type', 'type', Notice::TYPES, 'info', 'Type');
        $d['colour'] = $enum('colour', 'colour', Notice::COLOURS, 'violet', 'Colour');
        $icon = $in('icon', 'icon', null);
        $d['icon'] = $icon === null || $icon === '' ? null : (in_array($icon, Notice::ICONS, true) ? $icon : null);
        if ($icon !== null && $icon !== '' && $d['icon'] === null) {
            $errors['icon'] = 'Unknown icon.';
        }
        $d['audience'] = $enum('audience', 'audience', Notice::AUDIENCES, 'all', 'Audience');
        $d['frequency'] = $enum('frequency', 'frequency', Notice::FREQUENCIES, 'once', 'Frequency');

        $img = trim((string) $in('imageUrl', 'image_url', ''));
        if ($img !== '' && ! str_starts_with($img, '/') && NoticeEngine::actionUrlError($img) !== null) {
            $errors['imageUrl'] = 'Image must be an uploaded file path or an https:// URL.';
        }
        $d['image_url'] = $img !== '' ? mb_substr($img, 0, 500) : null;

        $label = trim(strip_tags((string) $in('actionLabel', 'action_label', '')));
        $url = trim((string) $in('actionUrl', 'action_url', ''));
        if (mb_strlen($label) > 60) {
            $errors['actionLabel'] = 'Button label must be 60 characters or fewer.';
        }
        if ($err = NoticeEngine::actionUrlError($url)) {
            $errors['actionUrl'] = $err;
        }
        if ($label !== '' && $url === '') {
            $errors['actionUrl'] = 'Add a link for the action button.';
        }
        if ($url !== '' && $label === '') {
            $errors['actionLabel'] = 'Add a label for the action button.';
        }
        $d['action_label'] = $label !== '' ? $label : null;
        $d['action_url'] = $url !== '' ? $url : null;

        $prio = $in('priority', 'priority', 0);
        if (! is_numeric($prio) || (int) $prio < -100 || (int) $prio > 1000) {
            $errors['priority'] = 'Priority must be a number between -100 and 1000.';
        }
        $d['priority'] = is_numeric($prio) ? (int) $prio : 0;

        $hours = $in('frequencyHours', 'frequency_hours', null);
        if ($d['frequency'] === 'every_hours') {
            if (! is_numeric($hours) || (int) $hours < 1 || (int) $hours > 720) {
                $errors['frequencyHours'] = 'Hours must be between 1 and 720.';
            }
            $d['frequency_hours'] = is_numeric($hours) ? (int) $hours : 24;
        } else {
            $d['frequency_hours'] = null;
        }

        $d['dismissible'] = filter_var($in('dismissible', 'dismissible', true), FILTER_VALIDATE_BOOL);
        $d['active'] = filter_var($in('active', 'active', true), FILTER_VALIDATE_BOOL);
        if (! $d['dismissible'] && $d['display_mode'] === 'modal' && ! $d['action_url']) {
            $errors['dismissible'] = 'A non-dismissible modal needs an action button, otherwise players get stuck.';
        }

        foreach (['startAt' => 'start_at', 'expireAt' => 'expire_at'] as $camel => $snake) {
            $raw = $request->has($camel) ? $request->input($camel) : ($request->has($snake) ? $request->input($snake) : null);
            if ($raw === null && ! $request->has($camel) && ! $request->has($snake) && $existing) {
                $d[$snake] = $existing->{$snake};

                continue;
            }
            if ($raw === null || $raw === '') {
                $d[$snake] = null;

                continue;
            }
            try {
                $d[$snake] = Carbon::parse((string) $raw)->setTimezone(config('app.timezone'));
            } catch (Throwable) {
                $errors[$camel] = 'Invalid date/time.';
                $d[$snake] = null;
            }
        }
        if ($d['start_at'] && $d['expire_at'] && $d['expire_at']->lte($d['start_at'])) {
            $errors['expireAt'] = 'Expiry must be after the start time.';
        }

        [$criteria, $cErr] = $this->criteria($request, $existing, $d['audience']);
        $d['criteria'] = $criteria;
        $errors += $cErr;

        return [$d, $errors];
    }

    /** @return array{0: array|null, 1: array<string,string>} */
    private function criteria(Request $request, ?Notice $existing, string $audience): array
    {
        $raw = $request->has('criteria') ? (array) $request->input('criteria', []) : (array) ($existing?->criteria ?: []);
        $get = fn (string $camel, string $snake) => $raw[$camel] ?? $raw[$snake] ?? null;
        $errors = [];
        $out = [];

        $placements = array_values(array_unique(array_filter(array_map('strval', (array) ($get('placements', 'placements') ?? [])))));
        if (array_diff($placements, Notice::PLACEMENTS)) {
            $errors['criteria.placements'] = 'Placements must be among: '.implode(', ', Notice::PLACEMENTS).'.';
        }
        if ($placements) {
            $out['placements'] = array_values(array_intersect($placements, Notice::PLACEMENTS));
        }

        switch ($audience) {
            case 'level':
                $min = $get('minLevel', 'min_level');
                $max = $get('maxLevel', 'max_level');
                $min = $min === '' ? null : $min;
                $max = $max === '' ? null : $max;
                if ($min === null && $max === null) {
                    $errors['criteria.minLevel'] = 'Set a minimum and/or maximum level.';
                }
                foreach (['minLevel' => $min, 'maxLevel' => $max] as $k => $v) {
                    if ($v !== null && (! is_numeric($v) || (int) $v < 0 || (int) $v > 1000)) {
                        $errors['criteria.'.$k] = 'Level must be between 0 and 1000.';
                    }
                }
                if (is_numeric($min) && is_numeric($max) && (int) $max < (int) $min) {
                    $errors['criteria.maxLevel'] = 'Max level must be at least the min level.';
                }
                $out['min_level'] = is_numeric($min) ? (int) $min : null;
                $out['max_level'] = is_numeric($max) ? (int) $max : null;
                break;
            case 'tier':
                $tiers = array_values(array_unique(array_filter(array_map(fn ($t) => strtolower(trim((string) $t)), (array) ($get('tiers', 'tiers') ?? [])))));
                if (! $tiers) {
                    $errors['criteria.tiers'] = 'Pick at least one tier.';
                }
                foreach ($tiers as $t) {
                    if (! preg_match('/^[a-z0-9_\- ]{1,40}$/', $t)) {
                        $errors['criteria.tiers'] = 'Invalid tier name.';
                    }
                }
                $out['tiers'] = array_slice($tiers, 0, 20);
                break;
            case 'game':
                $ids = array_values(array_unique(array_map('intval', (array) ($get('gameIds', 'game_ids') ?? []))));
                $ids = array_values(array_filter($ids));
                if (! $ids) {
                    $errors['criteria.gameIds'] = 'Pick at least one game.';
                } elseif (Game::whereIn('id', $ids)->count() !== count($ids)) {
                    $errors['criteria.gameIds'] = 'Unknown game selected.';
                }
                $out['game_ids'] = $ids;
                break;
            case 'match':
                $ids = array_values(array_filter(array_unique(array_map('intval', (array) ($get('matchIds', 'match_ids') ?? [])))));
                if (! $ids) {
                    $errors['criteria.matchIds'] = 'Pick at least one match.';
                } elseif (GameMatch::whereIn('id', $ids)->count() !== count($ids)) {
                    $errors['criteria.matchIds'] = 'Unknown match selected.';
                }
                $out['match_ids'] = array_slice($ids, 0, 100);
                break;
        }

        return [$out ?: null, $errors];
    }

    private function serialize(Notice $n, ?array $stats = null): array
    {
        $c = (array) ($n->criteria ?: []);

        return [
            'id' => (string) $n->id,
            'title' => $n->title,
            'body' => (string) $n->body,
            'bodyHtml' => NoticeEngine::renderBody($n->body),
            'displayMode' => $n->display_mode,
            'type' => $n->type,
            'colour' => $n->colour,
            'icon' => $n->icon,
            'imageUrl' => $n->image_url,
            'actionLabel' => $n->action_label,
            'actionUrl' => $n->action_url,
            'audience' => $n->audience,
            'criteria' => [
                'minLevel' => $c['min_level'] ?? null,
                'maxLevel' => $c['max_level'] ?? null,
                'tiers' => $c['tiers'] ?? [],
                'gameIds' => array_map('strval', $c['game_ids'] ?? []),
                'matchIds' => array_map('strval', $c['match_ids'] ?? []),
                'placements' => $c['placements'] ?? [],
            ],
            'startAt' => $n->start_at?->toIso8601String(),
            'expireAt' => $n->expire_at?->toIso8601String(),
            'priority' => (int) $n->priority,
            'frequency' => $n->frequency,
            'frequencyHours' => $n->frequency_hours,
            'dismissible' => (bool) $n->dismissible,
            'active' => (bool) $n->active,
            'status' => $n->status(),
            'isDemo' => (bool) $n->is_demo,
            'legacyKey' => $n->legacy_key,
            'createdBy' => $n->created_by ? (string) $n->created_by : null,
            'createdByName' => $n->created_by ? User::whereKey($n->created_by)->value('username') : null,
            'createdAt' => $n->created_at?->toIso8601String(),
            'updatedAt' => $n->updated_at?->toIso8601String(),
            'stats' => $stats ?? $this->zeroStats(),
        ];
    }

    /** @return array<int, array{seen:int, read:int, dismissed:int, impressions:int}> */
    private function statCounts(array $ids): array
    {
        if (! $ids) {
            return [];
        }
        $rows = DB::table('notice_user_states')->whereIn('notice_id', $ids)->groupBy('notice_id')->get([
            'notice_id',
            DB::raw('SUM(CASE WHEN seen_at IS NOT NULL THEN 1 ELSE 0 END) as seen'),
            DB::raw('SUM(CASE WHEN read_at IS NOT NULL THEN 1 ELSE 0 END) as read_count'),
            DB::raw('SUM(CASE WHEN dismissed_at IS NOT NULL THEN 1 ELSE 0 END) as dismissed'),
            DB::raw('SUM(show_count) as impressions'),
        ]);
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->notice_id] = ['seen' => (int) $r->seen, 'read' => (int) $r->read_count, 'dismissed' => (int) $r->dismissed, 'impressions' => (int) $r->impressions];
        }

        return $out;
    }

    private function zeroStats(): array
    {
        return ['seen' => 0, 'read' => 0, 'dismissed' => 0, 'impressions' => 0];
    }

    private function auditable(Notice $n): array
    {
        $out = [];
        foreach (self::AUDIT_FIELDS as $f) {
            $v = $n->{$f};
            $out[$f] = $v instanceof \DateTimeInterface ? Carbon::instance($v)->toIso8601String() : $v;
        }

        return $out;
    }

    private function diff(array $before, array $after): array
    {
        $b = [];
        $a = [];
        foreach ($after as $k => $v) {
            if (json_encode($before[$k] ?? null) !== json_encode($v)) {
                $b[$k] = $before[$k] ?? null;
                $a[$k] = $v;
            }
        }

        return [$b, $a];
    }

    private function reason(Request $request): ?string
    {
        $r = trim((string) $request->input('reason', ''));

        return $r !== '' ? mb_substr($r, 0, 500) : null;
    }

    private function maskEmail(string $email): string
    {
        [$u, $d] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($u, 0, 2).str_repeat('*', max(1, mb_strlen($u) - 2)).'@'.$d;
    }

    /** View: notices.view | notices.manage | notifications.send. Manage: notices.manage | notifications.send. */
    private function deny(Request $request, bool $manage): ?JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $user = $user instanceof User ? $user : null;
        $keys = $manage ? ['notices.manage', 'notifications.send'] : ['notices.view', 'notices.manage', 'notifications.send'];
        foreach ($keys as $k) {
            if (AdminAccess::allows($user, $k)) {
                return null;
            }
        }

        return response()->json(['status' => false, 'message' => 'Forbidden: missing permission '.($manage ? 'notices.manage' : 'notices.view')], 403);
    }

    private function invalid(array $errors): JsonResponse
    {
        return response()->json(['status' => false, 'message' => reset($errors) ?: 'Invalid input', 'errors' => $errors], 422);
    }

    private function notFound(): JsonResponse
    {
        return response()->json(['status' => false, 'message' => 'Notice not found'], 404);
    }
}
