<?php

namespace App\Http\Controllers\Api\M18;

use App\Http\Controllers\Controller;
use App\Models\HelpArticle;
use App\Models\HelpCategory;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M18\SupportConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** Module 18 / 07 — Help center: public FAQ / articles (localized, searchable) + admin CMS. */
class HelpCenterController extends Controller
{
    private const LOCALES = ['en', 'bn', 'zh', 'hi', 'ur'];

    private const ICONS = ['help', 'account', 'wallet', 'tournament', 'shop', 'referral', 'technical', 'shield', 'rooms', 'fairplay'];

    private function ok(mixed $data, int $code = 200): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $data], $code);
    }

    private function fail(string $message, int $code = 400, array $errors = []): JsonResponse
    {
        return response()->json(['status' => false, 'message' => $message] + ($errors ? ['errors' => $errors] : []), $code);
    }

    private function locale(Request $r): string
    {
        $l = strtolower(substr((string) ($r->query('locale') ?: $r->header('Accept-Language', 'en')), 0, 2));

        return in_array($l, self::LOCALES, true) ? $l : 'en';
    }

    private function catOut(HelpCategory $c, string $loc, int $count = 0): array
    {
        $tr = (array) (($c->translations ?: [])[$loc] ?? []);

        return ['id' => (string) $c->id, 'slug' => $c->slug, 'title' => ($tr['title'] ?? '') ?: $c->title,
            'description' => ($tr['description'] ?? '') ?: (string) $c->description, 'icon' => $c->icon,
            'supportCategory' => $c->support_category, 'articleCount' => $count];
    }

    private function artOut(HelpArticle $a, string $loc, bool $full, ?HelpCategory $cat = null): array
    {
        $tr = (array) (($a->translations ?: [])[$loc] ?? []);
        $title = ($tr['title'] ?? '') ?: $a->title;
        $body = ($tr['body'] ?? '') ?: $a->body;
        $out = ['id' => (string) $a->id, 'slug' => $a->slug, 'title' => $title,
            'excerpt' => ($tr['excerpt'] ?? '') ?: ($a->excerpt ?: mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($body))), 0, 160)),
            'categoryId' => $a->category_id ? (string) $a->category_id : null, 'categorySlug' => $cat?->slug, 'categoryTitle' => $cat ? $this->catOut($cat, $loc)['title'] : null,
            'supportCategory' => $cat?->support_category,
            'tags' => array_values(array_filter(array_map('trim', explode(',', (string) $a->tags)))), 'isFeatured' => (bool) $a->is_featured,
            'locale' => ($tr['title'] ?? '') ? $loc : 'en', 'updatedAt' => $a->updated_at?->toIso8601String()];
        if ($full) {
            $out['body'] = $body;
            $out['helpfulYes'] = (int) $a->helpful_yes;
            $out['helpfulNo'] = (int) $a->helpful_no;
        }

        return $out;
    }

    // ------------------------------------------------------------------ public

    /** GET /v2/help/categories */
    public function categories(Request $r): JsonResponse
    {
        if (! SupportConfig::get('help_center_enabled', true)) {
            return $this->ok([]);
        }
        $loc = $this->locale($r);
        $counts = HelpArticle::where('is_published', true)->selectRaw('category_id, count(*) as n')->groupBy('category_id')->pluck('n', 'category_id');

        return $this->ok(HelpCategory::where('is_active', true)->orderBy('sort')->orderBy('id')->get()
            ->map(fn ($c) => $this->catOut($c, $loc, (int) ($counts[$c->id] ?? 0)))->all());
    }

    /** GET /v2/help/articles?q&category&featured&limit */
    public function articles(Request $r): JsonResponse
    {
        if (! SupportConfig::get('help_center_enabled', true)) {
            return $this->ok(['results' => [], 'total' => 0]);
        }
        $loc = $this->locale($r);
        $q = HelpArticle::where('is_published', true);
        $activeCats = HelpCategory::where('is_active', true)->get()->keyBy('id');
        $q->where(fn ($w) => $w->whereNull('category_id')->orWhereIn('category_id', $activeCats->keys()));
        if ($cs = $r->query('category')) {
            $cat = $activeCats->firstWhere('slug', (string) $cs);
            $q->where('category_id', $cat?->id ?? 0);
        }
        if ($r->boolean('featured')) {
            $q->where('is_featured', true);
        }
        $term = mb_strtolower(trim(mb_substr((string) $r->query('q', ''), 0, 80)));
        if ($term !== '') {
            foreach (array_slice(array_filter(preg_split('/\s+/u', $term) ?: []), 0, 6) as $word) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $word).'%';
                $q->where('search_text', 'like', $like);
            }
        }
        $limit = max(1, min(100, (int) $r->query('limit', 50)));
        $rows = $q->orderByDesc('is_featured')->orderBy('sort')->orderByDesc('views')->limit($limit)->get();
        if ($term !== '') { // rank title hits first
            $rows = $rows->sortByDesc(fn ($a) => str_contains(mb_strtolower($this->artOut($a, $loc, false)['title']), $term) ? 1 : 0)->values();
        }

        return $this->ok(['results' => $rows->map(fn ($a) => $this->artOut($a, $loc, false, $activeCats->get($a->category_id)))->all(), 'total' => $rows->count()]);
    }

    /** GET /v2/help/articles/{slug} */
    public function article(Request $r, string $slug): JsonResponse
    {
        $a = HelpArticle::where('slug', $slug)->where('is_published', true)->first();
        if (! $a || ! SupportConfig::get('help_center_enabled', true)) {
            return $this->fail('Article not found', 404);
        }
        $cat = $a->category_id ? HelpCategory::find($a->category_id) : null;
        if ($cat && ! $cat->is_active) {
            return $this->fail('Article not found', 404);
        }
        $ip = (string) $r->ip();
        if (! RateLimiter::tooManyAttempts("m18:view:{$a->id}:{$ip}", 1)) {
            RateLimiter::hit("m18:view:{$a->id}:{$ip}", 3600);
            HelpArticle::whereKey($a->id)->increment('views');
        }
        $loc = $this->locale($r);
        $related = HelpArticle::where('is_published', true)->where('id', '!=', $a->id)->where('category_id', $a->category_id)->orderBy('sort')->limit(4)->get();

        return $this->ok($this->artOut($a, $loc, true, $cat) + ['related' => $related->map(fn ($x) => $this->artOut($x, $loc, false, $cat))->all()]);
    }

    /** POST /v2/help/articles/{slug}/feedback {helpful: bool} — once per IP per article per day. */
    public function feedback(Request $r, string $slug): JsonResponse
    {
        $a = HelpArticle::where('slug', $slug)->where('is_published', true)->first();
        if (! $a) {
            return $this->fail('Article not found', 404);
        }
        $key = 'm18:helpful:'.$a->id.':'.sha1((string) $r->ip());
        if (RateLimiter::tooManyAttempts($key, 1)) {
            return $this->fail('Thanks — we already have your feedback', 429);
        }
        RateLimiter::hit($key, 86400);
        HelpArticle::whereKey($a->id)->increment($r->boolean('helpful') ? 'helpful_yes' : 'helpful_no');

        return $this->ok(['recorded' => true]);
    }

    // ------------------------------------------------------------------ admin CMS (v3, support.manage)

    public function adminIndex(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.view')) {
            return $deny;
        }
        $cats = HelpCategory::orderBy('sort')->orderBy('id')->get();
        $arts = HelpArticle::orderBy('category_id')->orderBy('sort')->orderBy('id')->get();

        return $this->ok([
            'categories' => $cats->map(fn ($c) => ['id' => (string) $c->id, 'slug' => $c->slug, 'title' => $c->title, 'description' => $c->description,
                'icon' => $c->icon, 'supportCategory' => $c->support_category, 'translations' => (object) ($c->translations ?: []), 'sort' => (int) $c->sort,
                'isActive' => (bool) $c->is_active, 'articleCount' => $arts->where('category_id', $c->id)->count()])->all(),
            'articles' => $arts->map(fn ($a) => ['id' => (string) $a->id, 'categoryId' => $a->category_id ? (string) $a->category_id : null, 'slug' => $a->slug,
                'title' => $a->title, 'body' => $a->body, 'excerpt' => $a->excerpt, 'tags' => $a->tags, 'translations' => (object) ($a->translations ?: []),
                'isPublished' => (bool) $a->is_published, 'isFeatured' => (bool) $a->is_featured, 'sort' => (int) $a->sort, 'views' => (int) $a->views,
                'helpfulYes' => (int) $a->helpful_yes, 'helpfulNo' => (int) $a->helpful_no, 'updatedAt' => $a->updated_at?->toIso8601String()])->all(),
            'locales' => self::LOCALES, 'icons' => self::ICONS,
            'supportCategories' => array_map(fn ($c) => ['key' => $c['key'], 'label' => $c['label']], SupportConfig::categories()),
        ]);
    }

    private function translations(mixed $raw, array $fields): array
    {
        $out = [];
        foreach ((array) $raw as $loc => $tr) {
            if (! in_array($loc, self::LOCALES, true) || $loc === 'en' || ! is_array($tr)) {
                continue;
            }
            $row = [];
            foreach ($fields as $f => $max) {
                $v = trim((string) ($tr[$f] ?? ''));
                if ($v !== '') {
                    $row[$f] = mb_substr($f === 'body' ? self::cleanBody($v) : strip_tags($v), 0, $max);
                }
            }
            if ($row) {
                $out[$loc] = $row;
            }
        }

        return $out;
    }

    /** Article bodies are plain text with light markdown (rendered as text on the client) — strip any HTML. */
    private static function cleanBody(string $v): string
    {
        return SupportConfig::clean($v, 20000);
    }

    public function saveCategory(Request $r, ?string $id = null): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.manage')) {
            return $deny;
        }
        $c = $id ? HelpCategory::find((int) $id) : new HelpCategory();
        if (! $c) {
            return $this->fail('Category not found', 404);
        }
        $title = trim(strip_tags((string) $r->input('title', $c->title)));
        if (mb_strlen($title) < 2) {
            return $this->fail('Title is required', 422, ['title' => 'Title is required']);
        }
        $slug = Str::slug((string) ($r->input('slug') ?: $c->slug ?: $title)) ?: 'category';
        if (HelpCategory::where('slug', $slug)->where('id', '!=', $c->id ?? 0)->exists()) {
            return $this->fail('Slug already in use', 422, ['slug' => 'Slug already in use']);
        }
        $before = $c->exists ? $c->only(['title', 'slug', 'is_active', 'sort']) : [];
        $icon = (string) $r->input('icon', $c->icon ?: 'help');
        $sc = $r->input('supportCategory', $c->support_category);
        $c->fill([
            'title' => mb_substr($title, 0, 120), 'slug' => mb_substr($slug, 0, 64),
            'description' => mb_substr(strip_tags((string) $r->input('description', $c->description)), 0, 300),
            'icon' => in_array($icon, self::ICONS, true) ? $icon : 'help',
            'support_category' => $sc && SupportConfig::category((string) $sc) ? (string) $sc : null,
            'translations' => $r->has('translations') ? $this->translations($r->input('translations'), ['title' => 120, 'description' => 300]) : ($c->translations ?: []),
            'sort' => (int) $r->input('sort', $c->sort ?? 0), 'is_active' => $r->has('isActive') ? $r->boolean('isActive') : ($c->is_active ?? true),
        ]);
        $c->save();
        Audit::log(AdminAccess::actorId($r), $id ? 'help.category_updated' : 'help.category_created', 'help_category', (string) $c->id, $before, $c->only(['title', 'slug', 'is_active', 'sort']));

        return $this->ok(['id' => (string) $c->id], $id ? 200 : 201);
    }

    public function deleteCategory(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.manage')) {
            return $deny;
        }
        $c = HelpCategory::find((int) $id);
        if (! $c) {
            return $this->fail('Category not found', 404);
        }
        if (HelpArticle::where('category_id', $c->id)->exists()) {
            return $this->fail('Move or delete the articles in this category first', 409);
        }
        $c->delete();
        Audit::log(AdminAccess::actorId($r), 'help.category_deleted', 'help_category', (string) $id, ['title' => $c->title], []);

        return $this->ok(['deleted' => true]);
    }

    public function saveArticle(Request $r, ?string $id = null): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.manage')) {
            return $deny;
        }
        $a = $id ? HelpArticle::find((int) $id) : new HelpArticle();
        if (! $a) {
            return $this->fail('Article not found', 404);
        }
        $title = trim(strip_tags((string) $r->input('title', $a->title)));
        $body = self::cleanBody((string) $r->input('body', $a->body));
        $errors = [];
        if (mb_strlen($title) < 4) {
            $errors['title'] = 'Title is required (min 4 characters)';
        }
        if (mb_strlen($body) < 10) {
            $errors['body'] = 'Body is required (min 10 characters)';
        }
        $catId = $r->has('categoryId') ? ($r->input('categoryId') ? (int) $r->input('categoryId') : null) : $a->category_id;
        if ($catId && ! HelpCategory::whereKey($catId)->exists()) {
            $errors['categoryId'] = 'Unknown category';
        }
        $slug = Str::slug((string) ($r->input('slug') ?: $a->slug ?: $title)) ?: 'article';
        if (HelpArticle::where('slug', $slug)->where('id', '!=', $a->id ?? 0)->exists()) {
            $errors['slug'] = 'Slug already in use';
        }
        if ($errors) {
            return $this->fail('Please fix the highlighted fields', 422, $errors);
        }
        $before = $a->exists ? $a->only(['title', 'slug', 'is_published', 'category_id']) : [];
        $a->fill([
            'category_id' => $catId, 'slug' => mb_substr($slug, 0, 120), 'title' => mb_substr($title, 0, 200), 'body' => $body,
            'excerpt' => mb_substr(strip_tags((string) $r->input('excerpt', $a->excerpt)), 0, 300) ?: null,
            'tags' => mb_substr(implode(',', array_filter(array_map(fn ($t) => preg_replace('/[^\pL\pN _-]/u', '', trim((string) $t)), is_array($r->input('tags')) ? $r->input('tags') : explode(',', (string) $r->input('tags', $a->tags))))), 0, 300),
            'translations' => $r->has('translations') ? $this->translations($r->input('translations'), ['title' => 200, 'body' => 20000, 'excerpt' => 300]) : ($a->translations ?: []),
            'is_published' => $r->has('isPublished') ? $r->boolean('isPublished') : ($a->is_published ?? true),
            'is_featured' => $r->has('isFeatured') ? $r->boolean('isFeatured') : ($a->is_featured ?? false),
            'sort' => (int) $r->input('sort', $a->sort ?? 0), 'updated_by' => AdminAccess::actorId($r),
        ]);
        $a->save();
        Audit::log(AdminAccess::actorId($r), $id ? 'help.article_updated' : 'help.article_created', 'help_article', (string) $a->id, $before, $a->only(['title', 'slug', 'is_published', 'category_id']));

        return $this->ok(['id' => (string) $a->id, 'slug' => $a->slug], $id ? 200 : 201);
    }

    public function deleteArticle(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.manage')) {
            return $deny;
        }
        $a = HelpArticle::find((int) $id);
        if (! $a) {
            return $this->fail('Article not found', 404);
        }
        $a->delete();
        Audit::log(AdminAccess::actorId($r), 'help.article_deleted', 'help_article', (string) $id, ['title' => $a->title, 'slug' => $a->slug], []);

        return $this->ok(['deleted' => true]);
    }
}
