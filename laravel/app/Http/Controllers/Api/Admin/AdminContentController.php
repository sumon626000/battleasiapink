<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Feed;
use App\Models\FeedCategory;
use App\Models\GameMatch;
use App\Models\MatchParticipant;
use App\Models\Reel;
use App\Models\SocialReport;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AdminContentController extends Controller
{
    private function page(Request $r): array
    {
        return [max(1, (int) $r->query('page', 1)), min(100, max(1, (int) $r->query('limit', 50))), trim((string) $r->query('search', ''))];
    }

    private function iso($v): ?string
    {
        return $v ? $v->toIso8601String() : null;
    }

    // ---------- Feed posts ----------
    public function feedList(Request $r): JsonResponse
    {
        [$page, $limit, $q] = $this->page($r);
        $query = Feed::query()->orderByDesc('id');
        if ($q !== '') {
            $query->where(fn ($w) => $w->where('title', 'like', "%$q%")->orWhere('author_name', 'like', "%$q%"));
        }
        $total = (clone $query)->count();
        $rows = $query->forPage($page, $limit)->get()->map(fn (Feed $f) => [
            'id' => (string) $f->id,
            'title' => $f->title,
            'author' => ['name' => $f->author_name],
            'authorName' => $f->author_name,
            'status' => $f->status,
            'postType' => $f->post_type,
            'totalLikes' => (int) $f->total_likes,
            'pinnedAt' => $this->iso($f->pinned_at),
            'createdAt' => $this->iso($f->created_at),
        ]);

        return response()->json(['status' => true, 'data' => ['results' => $rows, 'total' => $total]]);
    }

    public function feedCreate(Request $r): JsonResponse
    {
        $f = Feed::create([
            'author_id' => (int) ($r->attributes->get('userId')),
            'author_name' => (string) $r->input('authorName', 'Admin'),
            'title' => (string) $r->input('title', ''),
            'description' => (string) $r->input('description', ''),
            'category_id' => $r->input('categoryId'),
            'post_type' => (string) $r->input('postType', 'text'),
            'status' => (string) $r->input('status', 'published'),
            'media_urls' => $r->input('mediaUrls', []),
            'hashtags' => $r->input('hashtags', []),
        ]);

        return response()->json(['status' => true, 'data' => ['id' => (string) $f->id]]);
    }

    public function feedUpdate(Request $r, string $id): JsonResponse
    {
        $f = Feed::find($id);
        if (! $f) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        $f->fill($r->only(['title', 'description', 'status', 'post_type']));
        if ($r->has('status')) {
            $f->status = (string) $r->input('status');
        }
        $f->save();

        return response()->json(['status' => true]);
    }

    public function feedDelete(string $id): JsonResponse
    {
        Feed::where('id', $id)->delete();

        return response()->json(['status' => true]);
    }

    public function feedBulk(Request $r): JsonResponse
    {
        $ids = (array) $r->input('ids', []);
        $action = (string) $r->input('action', '');
        if ($action === 'delete') {
            Feed::whereIn('id', $ids)->delete();
        } elseif (in_array($action, ['publish', 'draft'], true)) {
            Feed::whereIn('id', $ids)->update(['status' => $action === 'publish' ? 'published' : 'draft']);
        }

        return response()->json(['status' => true]);
    }

    public function feedView(string $id): JsonResponse
    {
        Feed::where('id', $id)->increment('total_views');

        return response()->json(['status' => true]);
    }

    // ---------- Feed categories ----------
    public function categories(): JsonResponse
    {
        $rows = FeedCategory::orderBy('name')->get()->map(fn (FeedCategory $c) => [
            'id' => (string) $c->id, 'name' => $c->name, 'slug' => $c->slug, 'icon' => $c->icon,
            'createdAt' => $this->iso($c->created_at),
        ]);

        return response()->json(['status' => true, 'data' => ['results' => $rows, 'total' => $rows->count()]]);
    }

    public function categoryCreate(Request $r): JsonResponse
    {
        $name = (string) $r->input('name', '');
        $c = FeedCategory::create([
            'name' => $name,
            'slug' => Str::slug($name) ?: 'cat-'.uniqid(),
            'icon' => (string) $r->input('icon', ''),
        ]);

        return response()->json(['status' => true, 'data' => ['id' => (string) $c->id]]);
    }

    public function categoryUpdate(Request $r, string $id): JsonResponse
    {
        $c = FeedCategory::find($id);
        if (! $c) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        $c->fill($r->only(['name', 'slug', 'icon']))->save();

        return response()->json(['status' => true]);
    }

    public function categoryDelete(string $id): JsonResponse
    {
        FeedCategory::where('id', $id)->delete();

        return response()->json(['status' => true]);
    }

    // ---------- Reels moderation ----------
    public function reelsAdmin(Request $r): JsonResponse
    {
        [$page, $limit, $q] = $this->page($r);
        $query = Reel::query()->orderByDesc('id');
        if ($q !== '') {
            $query->where('caption', 'like', "%$q%");
        }
        $total = (clone $query)->count();
        $users = User::whereIn('id', (clone $query)->forPage($page, $limit)->pluck('user_id'))->get()->keyBy('id');
        $rows = $query->forPage($page, $limit)->get()->map(fn (Reel $x) => [
            'id' => (string) $x->id,
            'caption' => $x->caption,
            'username' => optional($users->get($x->user_id))->username,
            'totalViews' => (int) $x->total_views,
            'status' => $x->status,
            'createdAt' => $this->iso($x->created_at),
        ]);

        return response()->json(['status' => true, 'data' => ['results' => $rows, 'total' => $total]]);
    }

    public function reelDelete(string $id): JsonResponse
    {
        Reel::where('id', $id)->delete();

        return response()->json(['status' => true]);
    }

    // ---------- Social reports ----------
    public function reports(Request $r): JsonResponse
    {
        [$page, $limit, $q] = $this->page($r);
        $query = SocialReport::query()->orderByDesc('id');
        if ($q !== '') {
            $query->where('reason', 'like', "%$q%");
        }
        $total = (clone $query)->count();
        $reporters = User::whereIn('id', (clone $query)->forPage($page, $limit)->pluck('reporter_id')->filter())->get()->keyBy('id');
        $rows = $query->forPage($page, $limit)->get()->map(fn (SocialReport $s) => [
            'id' => (string) $s->id,
            'reason' => $s->reason,
            'status' => $s->status,
            'targetType' => $s->target_type,
            'reporterUsername' => optional($reporters->get($s->reporter_id))->username,
            'details' => $s->details,
            'createdAt' => $this->iso($s->created_at),
        ]);

        return response()->json(['status' => true, 'data' => ['results' => $rows, 'total' => $total]]);
    }

    public function reportUpdate(Request $r, string $id): JsonResponse
    {
        $s = SocialReport::find($id);
        if (! $s) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        $s->status = (string) $r->input('status', $s->status);
        $s->save();

        return response()->json(['status' => true]);
    }

    // ---------- Participants history ----------
    public function participantsHistory(Request $r): JsonResponse
    {
        [$page, $limit, $q] = $this->page($r);
        $query = MatchParticipant::query()->orderByDesc('id');
        if ($q !== '') {
            $query->where(fn ($w) => $w->where('username', 'like', "%$q%")->orWhere('pubg_id', 'like', "%$q%"));
        }
        $total = (clone $query)->count();
        $parts = $query->forPage($page, $limit)->get();
        $matches = GameMatch::whereIn('id', $parts->pluck('match_id'))->get()->keyBy('id');
        $rows = $parts->map(fn (MatchParticipant $p) => [
            'id' => (string) $p->id,
            'username' => $p->username,
            'matchName' => optional($matches->get($p->match_id))->match_name,
            'pubgId' => $p->pubg_id,
            'entryFee' => (float) $p->entry_fee,
            'kills' => (int) $p->kills,
            'placement' => $p->placement,
            'points' => (int) $p->points,
            'createdAt' => $this->iso($p->created_at),
        ]);

        return response()->json(['status' => true, 'data' => ['results' => $rows, 'total' => $total]]);
    }
}
