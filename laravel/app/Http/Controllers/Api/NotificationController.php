<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\NotificationRead;
use App\Models\User;
use App\Support\Events;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Player in-app notification inbox (used by the web apps AND the Flutter app — keep the response shape additive).
 * Module 07 "smart notifications": every row carries a normalised `categoryKey`; `?category=` filters the list and
 * the response includes per-category totals / unread counts.
 */
class NotificationController extends Controller
{
    /** Legacy free-form categories -> unified event categories. */
    private const LEGACY_MAP = [
        'general' => 'system', 'announcement' => 'support', 'announcements' => 'support', 'maintenance' => 'system',
        'match' => 'tournament', 'matches' => 'tournament', 'game' => 'tournament', 'games' => 'tournament', 'room' => 'tournament',
        'payment' => 'wallet', 'payments' => 'wallet', 'deposit' => 'wallet', 'withdraw' => 'wallet', 'withdrawal' => 'wallet', 'bac' => 'wallet',
        'order' => 'shop', 'orders' => 'shop', 'promo' => 'marketing', 'promotion' => 'marketing', 'offer' => 'marketing', 'offers' => 'marketing',
        'security' => 'account', 'profile' => 'account', 'social' => 'system', 'refer' => 'referral', 'referrals' => 'referral',
    ];

    public static function categoryKey(?string $category): string
    {
        $c = strtolower(trim((string) $category));
        if (in_array($c, Events::CATEGORIES, true)) {
            return $c;
        }

        return self::LEGACY_MAP[$c] ?? 'system';
    }

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('authUser');

        // Up to 300 recent rows feed the per-category counters; at most 100 are returned (unchanged legacy cap).
        $rows = $this->visible($user)->orderByDesc('id')->limit(300)->get();
        $readIds = NotificationRead::where('user_id', $user->id)
            ->whereIn('notification_id', $rows->pluck('id'))
            ->pluck('notification_id')
            ->all();
        $readSet = array_flip($readIds);

        $all = $rows->map(fn (Notification $n) => [
            '_id' => (string) $n->id,
            'id' => (string) $n->id,
            'title' => $n->title,
            'message' => $n->message,
            'subject' => $n->subject,
            'category' => $n->category,
            'categoryKey' => self::categoryKey($n->category),
            'type' => $n->type,
            'avatarUrl' => $n->avatar_url,
            'entityType' => $n->entity_type,
            'entityId' => $n->entity_id ? (string) $n->entity_id : null,
            'isRead' => isset($readSet[$n->id]),
            'isUnRead' => ! isset($readSet[$n->id]),
            'createdAt' => $n->created_at?->toIso8601String(),
        ]);

        $cats = [];
        foreach (Events::CATEGORIES as $key) {
            $cats[$key] = ['key' => $key, 'label' => Events::CATEGORY_LABELS[$key] ?? ucfirst($key), 'total' => 0, 'unread' => 0];
        }
        foreach ($all as $r) {
            $cats[$r['categoryKey']]['total']++;
            if (! $r['isRead']) {
                $cats[$r['categoryKey']]['unread']++;
            }
        }

        $category = strtolower(trim((string) $request->query('category', '')));
        $filtered = $category !== '' && $category !== 'all' ? $all->where('categoryKey', $category) : $all;
        if ($request->query('filter') === 'unread') {
            $filtered = $filtered->where('isRead', false);
        }
        $results = $filtered->take(100)->values()->all();
        $unread = count(array_filter($results, fn ($r) => ! $r['isRead']));

        return response()->json(['status' => true, 'data' => [
            'results' => $results,
            'unread' => $unread,
            'unreadTotal' => $all->where('isRead', false)->count(),
            'category' => $category !== '' ? $category : 'all',
            'categories' => array_values($cats),
            'unreadByCategory' => array_map(fn ($c) => $c['unread'], $cats),
        ]]);
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        NotificationRead::updateOrCreate(
            ['notification_id' => (int) $id, 'user_id' => $user->id],
            ['read_at' => now()]
        );

        return response()->json(['status' => true]);
    }

    /** PATCH /read-all[?category=wallet] — optional category limits which rows are marked. */
    public function markAllRead(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('authUser');
        $category = strtolower(trim((string) $request->query('category', $request->input('category', ''))));

        $rows = $this->visible($user)->get(['id', 'category']);
        if ($category !== '' && $category !== 'all') {
            $rows = $rows->filter(fn ($n) => self::categoryKey($n->category) === $category);
        }
        $ids = $rows->pluck('id')->all();
        $already = array_flip(NotificationRead::where('user_id', $user->id)->whereIn('notification_id', $ids)->pluck('notification_id')->all());
        $now = now();
        $insert = [];
        foreach ($ids as $nid) {
            if (! isset($already[$nid])) {
                $insert[] = ['notification_id' => $nid, 'user_id' => $user->id, 'read_at' => $now, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        foreach (array_chunk($insert, 500) as $chunk) {
            NotificationRead::query()->insertOrIgnore($chunk);
        }

        return response()->json(['status' => true, 'data' => ['marked' => count($insert)]]);
    }

    private function visible(User $user)
    {
        return Notification::query()->where(function ($q) use ($user) {
            $q->where('target', 'all')
                ->orWhere('recipient_id', $user->id);
            if ($user->is_premium) {
                $q->orWhere('target', 'premium');
            }
        });
    }
}
