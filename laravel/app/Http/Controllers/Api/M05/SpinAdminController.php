<?php

namespace App\Http\Controllers\Api\M05;

use App\Http\Controllers\Controller;
use App\Models\SpinResult;
use App\Models\SpinSegment;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M05\Spin;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Module 05 — admin spin wheel: segments CRUD (weights → probability), history, distribution stats, manual grants. */
class SpinAdminController extends Controller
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

    private function list(): array
    {
        $all = SpinSegment::orderBy('sort_order')->orderBy('id')->get();
        $total = (int) $all->where('active', true)->sum('weight');
        $i = 0;

        return $all->map(function ($s) use (&$i, $total) {
            $row = Spin::presentSegment($s, $s->active ? $i : -1, $total) + ['isDemo' => (bool) $s->is_demo];
            if ($s->active) {
                $i++;
            }

            return $row;
        })->all();
    }

    /** GET /v3/spin/segments */
    public function segments(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'spin.view')) {
            return $deny;
        }
        $s = Settings::module('spin');

        return response()->json(['status' => true, 'data' => [
            'segments' => $this->list(), 'colors' => Spin::COLORS, 'rewardTypes' => Spin::REWARD_TYPES,
            'badges' => \App\Models\EngagementBadge::orderBy('title')->get(['id', 'title'])->map(fn ($b) => ['id' => (string) $b->id, 'title' => $b->title]),
            'settings' => ['enabled' => Settings::enabled('spin'), 'intervalHours' => (int) $s['interval_hours'], 'queueCap' => (int) $s['queue_cap'],
                'autoPopup' => (bool) $s['auto_popup'], 'animationMs' => (int) $s['animation_ms'], 'easing' => (string) $s['easing'], 'turns' => (int) $s['turns'], 'tickSound' => (bool) $s['tick_sound']],
            'version' => Settings::version('spin'),
        ]]);
    }

    private function save(Request $request, ?SpinSegment $cur): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'spin.edit')) {
            return $deny;
        }
        try {
            $data = Spin::normalizeSegment($request->all(), $cur);
        } catch (InvalidArgumentException $e) {
            return $this->err($e->getMessage(), ['segment' => $e->getMessage()]);
        }
        $before = $cur ? $cur->only(array_keys($data)) : [];
        if (! $cur && SpinSegment::count() >= 24) {
            return $this->err('A wheel can have at most 24 segments');
        }
        if ($cur) {
            $cur->update($data);
            $seg = $cur->fresh();
        } else {
            $data['sort_order'] = $data['sort_order'] ?: ((int) SpinSegment::max('sort_order') + 1);
            $seg = SpinSegment::create($data);
        }
        Audit::log(AdminAccess::actorId($request), $cur ? 'spin.segment_updated' : 'spin.segment_created', 'spin_segment', (string) $seg->id, $before, $seg->only(array_keys($data)), $this->reason($request));

        return response()->json(['status' => true, 'data' => ['segments' => $this->list()]], $cur ? 200 : 201);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->save($request, null);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $s = SpinSegment::find($id);

        return $s ? $this->save($request, $s) : $this->err('Segment not found', [], 404);
    }

    /** DELETE /v3/spin/segments/{id} — results keep their own snapshot, so history stays intact. */
    public function destroy(Request $request, int $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'spin.edit')) {
            return $deny;
        }
        $s = SpinSegment::find($id);
        if (! $s) {
            return $this->err('Segment not found', [], 404);
        }
        if (SpinSegment::where('active', true)->where('id', '!=', $s->id)->where('weight', '>', 0)->count() < 2 && $s->active) {
            return $this->err('The wheel needs at least 2 active segments with weight', [], 409);
        }
        $snap = $s->toArray();
        $s->delete();
        Audit::log(AdminAccess::actorId($request), 'spin.segment_deleted', 'spin_segment', (string) $id, $snap, [], $this->reason($request));

        return response()->json(['status' => true, 'data' => ['segments' => $this->list()]]);
    }

    /** PUT /v3/spin/segments/order {ids:[...]} */
    public function reorder(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'spin.edit')) {
            return $deny;
        }
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('ids', []))));
        if (! $ids) {
            return $this->err('ids required');
        }
        $before = SpinSegment::orderBy('sort_order')->pluck('id')->all();
        DB::transaction(function () use ($ids) {
            foreach ($ids as $i => $id) {
                SpinSegment::whereKey($id)->update(['sort_order' => $i + 1]);
            }
        });
        Audit::log(AdminAccess::actorId($request), 'spin.segments_reordered', 'spin_segment', null, ['order' => $before], ['order' => $ids], $this->reason($request));

        return response()->json(['status' => true, 'data' => ['segments' => $this->list()]]);
    }

    /** GET /v3/spin/history?user=&page — reward audit of every spin. */
    public function history(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'spin.view')) {
            return $deny;
        }
        $q = SpinResult::query()->orderByDesc('id');
        if ($uq = trim((string) $request->query('user', ''))) {
            $uid = ctype_digit($uq) ? (int) $uq : (int) User::where('username', $uq)->orWhere('email', mb_strtolower($uq))->value('id');
            $q->where('user_id', $uid);
        }
        if ($t = $request->query('type')) {
            $q->where('reward_type', (string) $t);
        }
        $per = max(1, min(100, (int) $request->query('perPage', 25)));
        $page = max(1, (int) $request->query('page', 1));
        $total = (clone $q)->count();
        $rows = $q->forPage($page, $per)->get();
        $users = User::whereIn('id', $rows->pluck('user_id')->unique())->pluck('username', 'id');

        return response()->json(['status' => true, 'data' => [
            'results' => $rows->map(fn ($r) => [
                'id' => (string) $r->id, 'userId' => (string) $r->user_id, 'username' => $users[$r->user_id] ?? null,
                'segment' => $r->segment, 'segmentIndex' => (int) $r->segment_index, 'rewardType' => $r->reward_type,
                'rewardAmount' => (float) $r->reward_amount, 'rewardLabel' => $r->reward_label, 'rewardRef' => $r->reward_ref,
                'queueId' => (string) $r->queue_id, 'ip' => $r->ip, 'isDemo' => (bool) $r->is_demo, 'createdAt' => $r->created_at?->toIso8601String(),
            ]),
            'total' => $total, 'page' => $page, 'perPage' => $per,
        ]]);
    }

    /** GET /v3/spin/stats?days=7 — actual landing share per segment vs configured probability. */
    public function stats(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'spin.view')) {
            return $deny;
        }
        $days = max(1, min(90, (int) $request->query('days', 7)));
        $since = now()->subDays($days);
        $counts = SpinResult::where('created_at', '>=', $since)->selectRaw('segment_id, count(*) as n')->groupBy('segment_id')->pluck('n', 'segment_id');
        $total = (int) $counts->sum();
        $segs = $this->list();

        return response()->json(['status' => true, 'data' => [
            'days' => $days, 'total' => $total,
            'queued' => (int) DB::table('user_spin_queue')->where('status', 'queued')->count(),
            'segments' => array_map(fn ($s) => $s + ['hits' => (int) ($counts[(int) $s['id']] ?? 0), 'actual' => $total ? round(($counts[(int) $s['id']] ?? 0) * 100 / $total, 2) : 0], $segs),
        ]]);
    }

    /** POST /v3/spin/grant {user, count (1-10), reason} — manual spins (support / compensation). */
    public function grant(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'spin.grant')) {
            return $deny;
        }
        $uq = trim((string) $request->input('user', ''));
        $u = $uq === '' ? null : (ctype_digit($uq) ? User::find((int) $uq) : User::where('username', $uq)->orWhere('email', mb_strtolower($uq))->first());
        $count = (int) $request->input('count', 1);
        $reason = $this->reason($request);
        $errors = [];
        if (! $u) {
            $errors['user'] = 'User not found';
        }
        if ($count < 1 || $count > 10) {
            $errors['count'] = '1–10';
        }
        if (! $reason) {
            $errors['reason'] = 'At least 3 characters';
        }
        if ($errors) {
            return $this->err('Please fix the highlighted fields', $errors);
        }
        $idem = (string) ($request->header('Idempotency-Key') ?: '');
        $ids = [];
        for ($i = 0; $i < $count; $i++) {
            $ids[] = Spin::enqueue((int) $u->id, 'admin', (string) AdminAccess::actorId($request), $idem !== '' ? "admin-spin:{$idem}:{$i}" : null, true);
        }
        Audit::log(AdminAccess::actorId($request), 'spin.granted', 'user', (string) $u->id, [], ['count' => $count, 'queueIds' => $ids], $reason);

        return response()->json(['status' => true, 'data' => ['queued' => Spin::queuedCount((int) $u->id), 'granted' => count(array_filter($ids))]]);
    }
}
