<?php

namespace App\Http\Controllers\Api\M08;

use App\Http\Controllers\Controller;
use App\Models\Notice;
use App\Models\NoticeUserState;
use App\Models\User;
use App\Support\NoticeEngine;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Module 08 — player notice endpoints (banner / modal / notice center). */
class NoticeController extends Controller
{
    /** GET /api/v2/notices/active?context=shell|landing|shop — optional auth; what to show right now. */
    public function active(Request $request): JsonResponse
    {
        $settings = NoticeEngine::clientSettings();
        $placement = in_array($request->query('context'), Notice::PLACEMENTS, true) ? (string) $request->query('context') : null;
        $user = NoticeEngine::optionalUser($request);
        $empty = ['enabled' => $settings['enabled'], 'guest' => $user === null, 'banners' => [], 'modals' => [], 'inboxUnread' => 0, 'liveIds' => [],
            'settings' => $settings, 'serverTime' => now()->toIso8601String()];

        if (! $settings['enabled'] || (! $user && ! $settings['guestNotices'])) {
            return response()->json(['status' => true, 'data' => $empty]);
        }

        $notices = NoticeEngine::targetedLive($user, $placement);
        $states = $user ? $this->statesFor($user->id, $notices->pluck('id')->all()) : [];

        $banners = [];
        $modals = [];
        $unread = 0;
        foreach ($notices as $n) {
            $s = $states[$n->id] ?? null;
            if ($user && ! $s?->read_at) {
                $unread++;
            }
            if ($n->display_mode === 'inbox') {
                continue;
            }
            // Guests: server returns every eligible all-audience notice; the browser applies frequency from local state.
            if ($user && ! NoticeEngine::frequencyAllows($n, $s)) {
                continue;
            }
            $row = NoticeEngine::present($n, $s);
            if ($n->display_mode === 'banner') {
                $banners[] = $row;
            } else {
                $modals[] = $row;
            }
        }

        $data = $empty;
        $data['banners'] = array_slice($banners, 0, max(0, $settings['maxBanners']));
        $data['modals'] = $modals;
        $data['inboxUnread'] = $unread;
        // every live notice targeted at this viewer — lets the client drop banners an admin deactivated mid-session
        $data['liveIds'] = $notices->pluck('id')->map(fn ($id) => (string) $id)->values()->all();

        return response()->json(['status' => true, 'data' => $data]);
    }

    /** GET /api/v2/notices/inbox?filter=all|unread&page=1 — notice center (every live notice targeted at the player). */
    public function inbox(Request $request): JsonResponse
    {
        $user = $this->user($request);
        if (! Settings::enabled('notices')) {
            return response()->json(['status' => true, 'data' => ['results' => [], 'unread' => 0, 'total' => 0, 'enabled' => false]]);
        }
        $notices = NoticeEngine::targetedLive($user);
        $states = $this->statesFor($user->id, $notices->pluck('id')->all());
        $all = $notices->map(fn (Notice $n) => NoticeEngine::present($n, $states[$n->id] ?? null))->values();
        $unread = $all->where('isRead', false)->count();
        if ($request->query('filter') === 'unread') {
            $all = $all->where('isRead', false)->values();
        }
        // newest first inside the center (priority still breaks ties for pinned items)
        $all = $all->sortByDesc(fn ($r) => sprintf('%s|%010d', $r['startAt'] ?: $r['createdAt'], $r['priority']))->values();
        $perPage = min(50, max(1, (int) $request->query('perPage', 20)));
        $page = max(1, (int) $request->query('page', 1));

        return response()->json(['status' => true, 'data' => [
            'results' => $all->slice(($page - 1) * $perPage, $perPage)->values(),
            'total' => $all->count(),
            'page' => $page,
            'perPage' => $perPage,
            'unread' => $unread,
            'enabled' => true,
        ]]);
    }

    /** GET /api/v2/notices/unread-count — cheap badge poll. */
    public function unreadCount(Request $request): JsonResponse
    {
        $user = $this->user($request);
        if (! Settings::enabled('notices')) {
            return response()->json(['status' => true, 'data' => ['unread' => 0]]);
        }
        $ids = NoticeEngine::targetedLive($user)->pluck('id')->all();
        $read = $ids ? NoticeUserState::where('user_id', $user->id)->whereIn('notice_id', $ids)->whereNotNull('read_at')->count() : 0;

        return response()->json(['status' => true, 'data' => ['unread' => max(0, count($ids) - $read)]]);
    }

    public function seen(Request $request, string $id): JsonResponse
    {
        return $this->mark($request, $id, 'seen');
    }

    public function read(Request $request, string $id): JsonResponse
    {
        return $this->mark($request, $id, 'read');
    }

    public function dismiss(Request $request, string $id): JsonResponse
    {
        return $this->mark($request, $id, 'dismiss');
    }

    /** POST /api/v2/notices/read-all */
    public function readAll(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $ids = NoticeEngine::targetedLive($user)->pluck('id')->all();
        $now = now();
        $count = 0;
        DB::transaction(function () use ($ids, $user, $now, &$count) {
            foreach ($ids as $nid) {
                $s = NoticeUserState::firstOrNew(['notice_id' => $nid, 'user_id' => $user->id]);
                if (! $s->read_at) {
                    $s->read_at = $now;
                    $s->save();
                    $count++;
                }
            }
        });

        return response()->json(['status' => true, 'data' => ['marked' => $count, 'unread' => 0]]);
    }

    // ------------------------------------------------------------------

    private function mark(Request $request, string $id, string $action): JsonResponse
    {
        $user = $this->user($request);
        $notice = Notice::find((int) $id);
        if (! $notice || ! NoticeEngine::targets($notice, $user)) {
            return response()->json(['status' => false, 'message' => 'Notice not found'], 404);
        }
        if ($action === 'seen' && $notice->status() !== 'live') {
            return response()->json(['status' => false, 'message' => 'Notice is not live'], 409);
        }
        if ($action === 'dismiss' && ! $notice->dismissible) {
            return response()->json(['status' => false, 'message' => 'This notice cannot be dismissed'], 422);
        }

        $now = now();
        $device = mb_substr((string) $request->header('User-Agent', ''), 0, 120);
        $state = DB::transaction(function () use ($notice, $user, $action, $now, $device) {
            $s = NoticeUserState::where('notice_id', $notice->id)->where('user_id', $user->id)->lockForUpdate()->first();
            if (! $s) {
                // insert-or-ignore keeps the unique key race-safe across two devices
                NoticeUserState::query()->insertOrIgnore([
                    'notice_id' => $notice->id, 'user_id' => $user->id, 'show_count' => 0, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $s = NoticeUserState::where('notice_id', $notice->id)->where('user_id', $user->id)->lockForUpdate()->first();
            }
            if ($action === 'seen') {
                // the same display reported twice (two tabs / StrictMode) within 10s counts once
                if (! $s->last_shown_at || $s->last_shown_at->lt($now->copy()->subSeconds(10))) {
                    $s->show_count = (int) $s->show_count + 1;
                    $s->last_shown_at = $now;
                }
                $s->seen_at = $s->seen_at ?: $now;
            } elseif ($action === 'read') {
                $s->seen_at = $s->seen_at ?: $now;
                $s->read_at = $s->read_at ?: $now;
            } else {
                $s->seen_at = $s->seen_at ?: $now;
                $s->read_at = $s->read_at ?: $now;
                $s->dismissed_at = $now;
            }
            $s->last_device = $device ?: $s->last_device;
            $s->save();

            return $s;
        });

        return response()->json(['status' => true, 'data' => NoticeEngine::present($notice, $state)]);
    }

    /** @return array<int, NoticeUserState> */
    private function statesFor(int $userId, array $noticeIds): array
    {
        if (! $noticeIds) {
            return [];
        }

        return NoticeUserState::where('user_id', $userId)->whereIn('notice_id', $noticeIds)->get()->keyBy('notice_id')->all();
    }

    private function user(Request $request): User
    {
        return $request->attributes->get('authUser');
    }
}
