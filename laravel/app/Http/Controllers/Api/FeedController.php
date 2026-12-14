<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Feed;
use App\Models\FeedCategory;
use App\Models\FeedComment;
use App\Models\FeedLike;
use App\Models\Follow;
use App\Models\SavedPost;
use App\Models\User;
use App\Support\Jwt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FeedController extends Controller
{
    /** Resolve the viewer either from the jwt.auth middleware or, on public routes, from a bearer token. */
    private function viewer(Request $request): ?User
    {
        $u = $request->attributes->get('authUser');
        if ($u instanceof User) {
            return $u;
        }
        $header = $request->header('Authorization');
        if ($header) {
            $token = str_starts_with($header, 'Bearer ') ? substr($header, 7) : $header;
            $payload = Jwt::verify($token);
            if ($payload && ! empty($payload['userId']) && ($payload['typ'] ?? null) !== 'refresh') {
                return User::find($payload['userId']);
            }
        }

        return null;
    }

    /** Module 13 (N+1 fix): batch-loaded authors / liked / saved flags for the rows about to be serialized. */
    private array $m13Pre = ['authors' => [], 'liked' => [], 'saved' => [], 'feeds' => []];

    /** Module 13: preload authors + viewer like/save flags for a page of posts (3 queries instead of 3 per post). */
    private function preload(iterable $rows, ?User $viewer): void
    {
        $feedIds = [];
        $authorIds = [];
        foreach ($rows as $f) {
            $feedIds[] = $f->id;
            if ($f->author_id) {
                $authorIds[] = $f->author_id;
            }
        }
        if (! $feedIds) {
            return;
        }
        foreach (User::whereIn('id', array_values(array_unique($authorIds)))->get() as $u) {
            $this->m13Pre['authors'][(string) $u->id] = $u;
        }
        foreach ($feedIds as $fid) {
            $this->m13Pre['feeds'][(string) $fid] = true;
        }
        if ($viewer) {
            foreach (FeedLike::whereIn('feed_id', $feedIds)->where('user_id', $viewer->id)->pluck('feed_id') as $fid) {
                $this->m13Pre['liked'][(string) $fid] = true;
            }
            foreach (SavedPost::whereIn('feed_id', $feedIds)->where('user_id', $viewer->id)->pluck('feed_id') as $fid) {
                $this->m13Pre['saved'][(string) $fid] = true;
            }
        }
    }

    private function serialize(Feed $f, ?User $viewer): array
    {
        $id = (string) $f->id;
        if (isset($this->m13Pre['feeds'][$id])) {
            $author = $f->author_id ? ($this->m13Pre['authors'][(string) $f->author_id] ?? null) : null;
            $likedIds = $viewer && isset($this->m13Pre['liked'][$id]);
            $savedIds = $viewer && isset($this->m13Pre['saved'][$id]);
        } else {
            $author = User::find($f->author_id);
            $likedIds = $viewer ? FeedLike::where('feed_id', $f->id)->where('user_id', $viewer->id)->exists() : false;
            $savedIds = $viewer ? SavedPost::where('feed_id', $f->id)->where('user_id', $viewer->id)->exists() : false;
        }

        return [
            '_id' => $id,
            'id' => $id,
            'authorId' => (string) $f->author_id,
            'author' => [
                'id' => (string) $f->author_id,
                '_id' => (string) $f->author_id,
                'username' => $author?->username ?? $f->author_name,
                'name' => $author?->username ?? $f->author_name,
                'avatar' => $author?->avatar ?? $f->author_avatar ?? '',
                'avatarUrl' => $author?->avatar ?? $f->author_avatar ?? '',
                'displayName' => $author?->display_name ?? '',
                'isPremium' => $author?->isPremiumActive() ?? false,
                'isVerified' => ($author?->isPremiumActive() ?? false) || (bool) ($author?->email_verified ?? false),
            ],
            'authorName' => $f->author_name,
            'authorAvatar' => $f->author_avatar ?? '',
            'categoryId' => $f->category_id ? (string) $f->category_id : null,
            'title' => $f->title ?? '',
            'description' => $f->description ?? '',
            'coverUrl' => $f->cover_url ?? '',
            'postType' => $f->post_type,
            'mediaUrls' => $f->media_urls ?? [],
            'hashtags' => $f->hashtags ?? [],
            'visibility' => $f->visibility,
            'status' => $f->status,
            'premiumOnly' => (bool) $f->premium_only,
            'gameTag' => $f->game_tag ?? '',
            'totals' => [
                'views' => (int) $f->total_views,
                'shares' => (int) $f->total_shares,
                'comments' => (int) $f->total_comments,
                'likes' => (int) $f->total_likes,
            ],
            'totalViews' => (int) $f->total_views,
            'totalLikes' => (int) $f->total_likes,
            'totalComments' => (int) $f->total_comments,
            'isLiked' => (bool) $likedIds,
            'isSaved' => (bool) $savedIds,
            'pinnedAt' => $f->pinned_at?->toIso8601String(),
            'createdAt' => $f->created_at?->toIso8601String(),
            'updatedAt' => $f->updated_at?->toIso8601String(),
        ];
    }

    /**
     * GET /feed?feedMode=all|following|games|fyp&gameTag=&postType=&hashtag=&limit=
     * Pinned posts first (portable NULLS LAST — production is MySQL), then newest.
     */
    public function index(Request $request): JsonResponse
    {
        $viewer = $this->viewer($request);
        $limit = max(1, min(50, (int) $request->query('limit', 50)));
        $mode = (string) $request->query('feedMode', 'all');
        $hashtag = strtolower(ltrim(trim((string) $request->query('hashtag', '')), '#'));

        $q = Feed::where('status', 'published')->where('visibility', 'public');
        if ($mode === 'following' && $viewer) {
            $authorIds = Follow::where('follower_id', $viewer->id)->pluck('following_id')->all();
            $authorIds[] = $viewer->id;
            $q->whereIn('author_id', $authorIds);
        }
        if ($gameTag = trim((string) $request->query('gameTag', ''))) {
            $q->where('game_tag', $gameTag);
        }
        if ($postType = trim((string) $request->query('postType', ''))) {
            $q->where('post_type', $postType);
        }

        $rows = $q->orderByRaw('CASE WHEN pinned_at IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('pinned_at')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($hashtag !== '' ? 300 : $limit)
            ->get();

        if ($hashtag !== '') {
            // hashtags is a JSON column: filter in PHP so the query stays portable across MySQL/Postgres.
            $rows = $rows->filter(fn ($f) => in_array($hashtag, array_map('strtolower', (array) ($f->hashtags ?? [])), true))->take($limit)->values();
        }

        $this->preload($rows, $viewer);

        return response()->json(['status' => true, 'data' => [
            'results' => $rows->map(fn ($f) => $this->serialize($f, $viewer))->all(),
        ]]);
    }

    /**
     * GET /feed/explore — Node shape used by the frontend:
     * { trendingPosts, trendingHashtags: [{tag,count}], recommendedCreators: [{id,username,avatar,likes}] }
     * (`results` kept as an alias of trendingPosts).
     */
    public function explore(Request $request): JsonResponse
    {
        $viewer = $this->viewer($request);
        $limit = max(1, min(50, (int) $request->query('limit', 12)));
        $pool = Feed::where('status', 'published')->where('visibility', 'public')
            ->orderByDesc('total_likes')->orderByDesc('id')->limit(200)->get();

        $this->preload($pool->take($limit), $viewer);
        $trending = $pool->take($limit)->map(fn ($f) => $this->serialize($f, $viewer))->values()->all();

        $tagCounts = [];
        foreach ($pool as $f) {
            foreach ((array) ($f->hashtags ?? []) as $t) {
                $t = strtolower(ltrim((string) $t, '#'));
                if ($t !== '') {
                    $tagCounts[$t] = ($tagCounts[$t] ?? 0) + 1;
                }
            }
        }
        arsort($tagCounts);
        $hashtags = [];
        foreach (array_slice($tagCounts, 0, 12, true) as $tag => $count) {
            $hashtags[] = ['tag' => $tag, 'count' => $count];
        }

        $likesByAuthor = $pool->groupBy('author_id')->map(fn ($g) => (int) $g->sum('total_likes'))->sortDesc();
        $excluded = $viewer ? [(int) $viewer->id] : [];
        if ($viewer) {
            $excluded = array_merge($excluded, Follow::where('follower_id', $viewer->id)->pluck('following_id')->map(fn ($v) => (int) $v)->all());
        }
        $creatorIds = $likesByAuthor->keys()->map(fn ($v) => (int) $v)->reject(fn ($id) => in_array($id, $excluded, true))->take(8)->all();
        $creators = User::whereIn('id', $creatorIds)->get()->keyBy('id');
        $recommended = [];
        foreach ($creatorIds as $id) {
            if ($u = $creators->get($id)) {
                $recommended[] = ['id' => (string) $u->id, '_id' => (string) $u->id, 'username' => $u->username, 'avatar' => $u->avatar ?? '', 'displayName' => $u->display_name ?? '', 'likes' => $likesByAuthor[$id] ?? 0];
            }
        }

        return response()->json(['status' => true, 'data' => [
            'trendingPosts' => $trending,
            'results' => $trending,
            'trendingHashtags' => $hashtags,
            'recommendedCreators' => $recommended,
        ]]);
    }

    public function categories(): JsonResponse
    {
        return response()->json(['status' => true, 'data' => FeedCategory::orderBy('id')->get()->map(fn ($c) => [
            'id' => (string) $c->id, '_id' => (string) $c->id, 'name' => $c->name, 'slug' => $c->slug, 'icon' => $c->icon,
        ])->all()]);
    }

    public function byUser(Request $request, string $userId): JsonResponse
    {
        $viewer = $this->viewer($request);
        $rows = Feed::where('author_id', $userId)->where('status', 'published')->orderByDesc('id')->limit(50)->get();

        $this->preload($rows, $viewer);

        return response()->json(['status' => true, 'data' => [
            'results' => $rows->map(fn ($f) => $this->serialize($f, $viewer))->all(),
        ]]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $f = Feed::find($id);
        if (! $f) {
            return response()->json(['status' => false, 'message' => 'Post not found'], 404);
        }

        return response()->json(['status' => true, 'data' => $this->serialize($f, $this->viewer($request))]);
    }

    /** Node shape: top-level comments (newest first) with `replies` nested oldest-first. */
    public function comments(string $id): JsonResponse
    {
        $rows = FeedComment::where('feed_id', $id)->orderByDesc('id')->limit(200)->get();
        $users = User::whereIn('id', $rows->pluck('user_id')->unique())->get()->keyBy('id');
        $map = fn ($c) => $this->serializeComment($c, $users[$c->user_id] ?? null);

        $replies = [];
        foreach ($rows->whereNotNull('parent_id')->sortBy('id') as $c) {
            $replies[(string) $c->parent_id][] = $map($c);
        }
        $ids = $rows->pluck('id')->map(fn ($v) => (string) $v)->all();
        $top = [];
        foreach ($rows as $c) {
            // orphans (parent outside the window) are shown top-level so nothing disappears
            if ($c->parent_id !== null && in_array((string) $c->parent_id, $ids, true)) {
                continue;
            }
            $top[] = $map($c) + ['replies' => $replies[(string) $c->id] ?? []];
        }

        return response()->json(['status' => true, 'data' => $top]);
    }

    private function serializeComment(FeedComment $c, ?User $u): array
    {
        return [
            'id' => (string) $c->id, '_id' => (string) $c->id,
            'feedId' => (string) $c->feed_id,
            'parentId' => $c->parent_id ? (string) $c->parent_id : null,
            'body' => $c->body, 'content' => $c->body,
            'likes' => (int) $c->likes, 'totalLikes' => (int) $c->likes, 'isLiked' => false,
            'user' => ['id' => (string) $c->user_id, '_id' => (string) $c->user_id, 'username' => $u?->username, 'avatar' => $u?->avatar ?? ''],
            'createdAt' => $c->created_at?->toIso8601String(),
        ];
    }

    // ---- authed ----

    public function store(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $f = Feed::create([
            'author_id' => $user->id,
            'author_name' => $user->username,
            'author_avatar' => $user->avatar,
            'category_id' => $request->input('categoryId'),
            'title' => $request->input('title'),
            'description' => $request->input('description', ''),
            'cover_url' => $request->input('coverUrl'),
            'post_type' => $request->input('postType', 'text'),
            'media_urls' => $request->input('mediaUrls', []),
            'hashtags' => $request->input('hashtags', []),
            'game_tag' => $request->input('gameTag'),
            'visibility' => $request->input('visibility', 'public'),
            'status' => 'published',
        ]);
        \App\Support\Xp::hook($user->id, 'post_create', "post_create:{$f->id}", ['postId' => (string) $f->id]); // M04 XP (never throws)

        return response()->json(['status' => true, 'data' => $this->serialize($f, $user)]);
    }

    public function savedMine(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $ids = SavedPost::where('user_id', $user->id)->pluck('feed_id');
        $rows = Feed::whereIn('id', $ids)->orderByDesc('id')->limit(200)->get(); // M13 pagination cap
        $this->preload($rows, $user);

        return response()->json(['status' => true, 'data' => [
            'results' => $rows->map(fn ($f) => $this->serialize($f, $user))->all(),
        ]]);
    }

    public function addComment(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        // web + app send `content` (Node contract); `body` kept for older clients
        $body = trim((string) ($request->input('content') ?? $request->input('body', '')));
        if ($body === '') {
            return response()->json(['status' => false, 'message' => 'Comment is required'], 400);
        }
        $feed = Feed::find($id);
        if (! $feed) {
            return response()->json(['status' => false, 'message' => 'Post not found'], 404);
        }
        $parentId = $request->input('parentId');
        $c = FeedComment::create([
            'feed_id' => $feed->id, 'user_id' => $user->id, 'body' => $body,
            'parent_id' => $parentId !== null && ctype_digit((string) $parentId) ? (int) $parentId : null,
        ]);
        $feed->increment('total_comments');

        return response()->json(['status' => true, 'data' => $this->serializeComment($c, $user) + [
            'replies' => [],
            'totalComments' => (int) $feed->fresh()->total_comments,
        ]]);
    }

    public function likeComment(Request $request, string $id, string $commentId): JsonResponse
    {
        $c = FeedComment::where('feed_id', $id)->where('id', $commentId)->first();
        if (! $c) {
            return response()->json(['status' => false, 'message' => 'Comment not found'], 404);
        }
        $c->increment('likes');

        $likes = (int) $c->fresh()->likes;

        return response()->json(['status' => true, 'data' => ['likes' => $likes, 'totalLikes' => $likes, 'isLiked' => true]]);
    }

    public function toggleSave(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $existing = SavedPost::where('feed_id', $id)->where('user_id', $user->id)->first();
        if ($existing) {
            $existing->delete();
            $saved = false;
        } else {
            SavedPost::create(['feed_id' => $id, 'user_id' => $user->id]);
            $saved = true;
        }

        return response()->json(['status' => true, 'data' => [
            'saved' => $saved, 'isSaved' => $saved,
            'collectionName' => $saved ? ($request->input('collectionName') ?: null) : null,
        ]]);
    }

    public function toggleLike(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $feed = Feed::find($id);
        if (! $feed) {
            return response()->json(['status' => false, 'message' => 'Post not found'], 404);
        }
        $existing = FeedLike::where('feed_id', $id)->where('user_id', $user->id)->first();
        if ($existing) {
            $existing->delete();
            $feed->decrement('total_likes');
            $liked = false;
        } else {
            FeedLike::create(['feed_id' => $id, 'user_id' => $user->id]);
            $feed->increment('total_likes');
            $liked = true;
        }

        $count = (int) $feed->fresh()->total_likes;

        return response()->json(['status' => true, 'data' => ['liked' => $liked, 'isLiked' => $liked, 'count' => $count, 'totalLikes' => $count]]);
    }

    public function view(string $id): JsonResponse
    {
        Feed::where('id', $id)->increment('total_views');

        return response()->json(['status' => true]);
    }

    public function pin(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $feed = Feed::find($id);
        if (! $feed) {
            return response()->json(['status' => false, 'message' => 'Post not found'], 404);
        }
        if ((string) $feed->author_id !== (string) $user->id && ! $user->isAdminRole()) {
            return response()->json(['status' => false, 'message' => 'Not allowed'], 403);
        }
        $feed->pinned_at = $feed->pinned_at ? null : now();
        $feed->save();

        return response()->json(['status' => true, 'data' => [
            'pinned' => (bool) $feed->pinned_at,
            'pinnedAt' => $feed->pinned_at?->toIso8601String(),
        ]]);
    }
}
