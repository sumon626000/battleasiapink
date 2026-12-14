<?php

namespace App\Http\Controllers\Api\M12;

use App\Http\Controllers\Controller;
use App\Models\Cover;
use App\Models\CoverCategory;
use App\Models\CoverFavorite;
use App\Models\CoverPurchase;
use App\Models\CoverReport;
use App\Models\CoverUpload;
use App\Models\User;
use App\Models\UserCover;
use App\Models\UserCoverSelection;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M12\CoverError;
use App\Support\M12\CoverService;
use App\Support\UploadStorage;
use App\Support\Xp;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Module 12 — admin: catalog (categories + covers), moderation queues, reports, entitlements, purchases/refunds, analytics.
 * Permissions: covers.view (read) · covers.edit (catalog) · covers.moderate (uploads/reports) · covers.grant (grant/revoke/refund).
 */
class CoverAdminController extends Controller
{
    /** 403 unless the admin has at least one of the permissions. */
    private function denyAny(Request $request, string ...$perms): ?JsonResponse
    {
        $user = $request->attributes->get('authUser');
        foreach ($perms as $p) {
            if (AdminAccess::allows($user instanceof User ? $user : null, $p)) {
                return null;
            }
        }

        return response()->json(['status' => false, 'message' => 'Forbidden: missing permission '.implode(' or ', $perms)], 403);
    }

    private function err(CoverError $e): JsonResponse
    {
        return response()->json(['status' => false, 'message' => $e->getMessage(), 'code' => $e->key], $e->status);
    }

    private function invalid(array $errors, string $msg = 'Check the highlighted fields'): JsonResponse
    {
        return response()->json(['status' => false, 'message' => $msg, 'errors' => $errors], 422);
    }

    private function reason(Request $r, int $min = 3): ?string
    {
        $reason = trim((string) $r->input('reason', ''));

        return mb_strlen($reason) >= $min ? Str::limit($reason, 290, '') : null;
    }

    private function bool(mixed $v): bool
    {
        return filter_var($v, FILTER_VALIDATE_BOOLEAN);
    }

    private function json(mixed $v): mixed
    {
        if (is_string($v)) {
            $v = trim($v);
            if ($v === '') {
                return null;
            }
            $d = json_decode($v, true);

            return json_last_error() === JSON_ERROR_NONE ? $d : '__invalid__';
        }

        return $v;
    }

    private function date(mixed $v): Carbon|false|null
    {
        if ($v === null || $v === '') {
            return null;
        }
        try {
            return Carbon::parse((string) $v);
        } catch (Throwable) {
            return false;
        }
    }

    private function findUser(string $q): ?User
    {
        $q = trim($q);
        if ($q === '') {
            return null;
        }
        if (ctype_digit($q)) {
            return User::find((int) $q);
        }

        return User::where('email', mb_strtolower($q))->orWhere('username', $q)->first();
    }

    private function userCards(array $ids): array
    {
        return User::whereIn('id', array_unique(array_filter($ids)))->get(['id', 'username', 'email', 'avatar'])
            ->mapWithKeys(fn ($u) => [$u->id => ['id' => (string) $u->id, 'username' => $u->username, 'email' => $u->email, 'avatar' => $u->avatar ?? '']])->all();
    }

    // ================================================================= overview / analytics

    /** GET /api/v3/covers/overview */
    public function overview(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'covers.view')) {
            return $deny;
        }
        $demo = $this->bool($request->query('includeDemo', false));
        $p = CoverPurchase::query()->when(! $demo, fn ($q) => $q->where('is_demo', false));
        $byType = Cover::whereNull('archived_at')->selectRaw('unlock_type, COUNT(*) as n')->groupBy('unlock_type')->pluck('n', 'unlock_type');
        $topSelected = UserCoverSelection::whereNotNull('cover_id')->when(! $demo, fn ($q) => $q->where('is_demo', false))
            ->selectRaw('cover_id, COUNT(*) as n')->groupBy('cover_id')->orderByDesc('n')->limit(8)->pluck('n', 'cover_id');
        $topSold = (clone $p)->where('status', 'paid')->selectRaw('cover_id, COUNT(*) as n, SUM(price_paid) as revenue')->groupBy('cover_id')
            ->orderByDesc('n')->limit(8)->get();
        $names = Cover::whereIn('id', $topSelected->keys()->merge($topSold->pluck('cover_id')))->pluck('name', 'id');
        $sources = UserCover::whereNull('revoked_at')->when(! $demo, fn ($q) => $q->where('is_demo', false))
            ->selectRaw('source, COUNT(*) as n')->groupBy('source')->pluck('n', 'source');
        $daily = (clone $p)->where('created_at', '>=', now()->subDays(13)->startOfDay())->get(['created_at', 'price_paid', 'status'])
            ->groupBy(fn ($r) => $r->created_at->toDateString());
        $series = [];
        for ($i = 13; $i >= 0; $i--) {
            $d = now()->subDays($i)->toDateString();
            $rows = $daily[$d] ?? collect();
            $series[] = ['date' => $d, 'purchases' => $rows->count(), 'revenue' => round((float) $rows->where('status', 'paid')->sum('price_paid'), 2)];
        }

        return response()->json(['status' => true, 'data' => [
            'enabled' => CoverService::enabled(),
            'catalog' => [
                'covers' => Cover::whereNull('archived_at')->count(), 'archived' => Cover::whereNotNull('archived_at')->count(),
                'animated' => Cover::whereNull('archived_at')->where('type', 'animated')->count(),
                'categories' => CoverCategory::whereNull('archived_at')->count(), 'byUnlockType' => $byType,
                'default' => optional(CoverService::defaultCover())->only(['id', 'name']),
            ],
            'purchases' => [
                'count' => (clone $p)->count(), 'paid' => (clone $p)->where('status', 'paid')->count(),
                'refunded' => (clone $p)->where('status', 'refunded')->count(),
                'revenue' => round((float) (clone $p)->where('status', 'paid')->sum('price_paid'), 2),
                'discountGiven' => round((float) (clone $p)->where('status', 'paid')->sum('discount_amount'), 2),
                'series' => $series,
                'top' => $topSold->map(fn ($r) => ['coverId' => (string) $r->cover_id, 'name' => $names[$r->cover_id] ?? '#'.$r->cover_id, 'count' => (int) $r->n, 'revenue' => round((float) $r->revenue, 2)])->all(),
            ],
            'unlocks' => $sources,
            'usage' => [
                'selections' => UserCoverSelection::where(fn ($q) => $q->whereNotNull('cover_id')->orWhereNotNull('upload_id'))->when(! $demo, fn ($q) => $q->where('is_demo', false))->count(),
                'customSelected' => UserCoverSelection::whereNotNull('upload_id')->when(! $demo, fn ($q) => $q->where('is_demo', false))->count(),
                'favorites' => CoverFavorite::when(! $demo, fn ($q) => $q->where('is_demo', false))->count(),
                'top' => $topSelected->map(fn ($n, $id) => ['coverId' => (string) $id, 'name' => $names[$id] ?? '#'.$id, 'count' => (int) $n])->values()->all(),
            ],
            'moderation' => CoverUpload::selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
            'openReports' => CoverReport::where('status', 'open')->count(),
            'includeDemo' => $demo,
        ]]);
    }

    // ================================================================= categories

    private function presentCategory(CoverCategory $c, array $counts = []): array
    {
        return ['id' => (string) $c->id, 'slug' => $c->slug, 'name' => $c->name, 'description' => $c->description, 'style' => $c->style,
            'sortOrder' => $c->sort_order, 'isActive' => $c->is_active, 'archived' => (bool) $c->archived_at, 'isDemo' => $c->is_demo,
            'covers' => (int) ($counts[$c->id] ?? 0)];
    }

    /** GET /api/v3/covers/categories */
    public function categories(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'covers.view')) {
            return $deny;
        }
        $counts = Cover::whereNull('archived_at')->selectRaw('category_id, COUNT(*) as n')->groupBy('category_id')->pluck('n', 'category_id')->all();

        return response()->json(['status' => true, 'data' => ['results' => CoverCategory::orderBy('sort_order')->orderBy('name')->get()
            ->map(fn ($c) => $this->presentCategory($c, $counts))->all()]]);
    }

    /** POST /api/v3/covers/categories · PUT /api/v3/covers/categories/{id} */
    public function saveCategory(Request $request, ?string $id = null): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'covers.edit')) {
            return $deny;
        }
        $cat = $id ? CoverCategory::find((int) $id) : new CoverCategory;
        if (! $cat) {
            return response()->json(['status' => false, 'message' => 'Category not found'], 404);
        }
        $errors = [];
        $name = trim(strip_tags((string) $request->input('name', $cat->name ?? '')));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            $errors['name'] = 'Name must be 2–80 characters';
        }
        $slug = Str::slug((string) ($request->input('slug') ?: $name));
        if ($slug === '' || CoverCategory::where('slug', $slug)->when($cat->id, fn ($q) => $q->where('id', '!=', $cat->id))->exists()) {
            $errors['slug'] = 'Slug is empty or already used';
        }
        $styles = ['general', 'game', 'cyber', 'fantasy', 'minimal', 'tournament', 'achievement', 'rank', 'limited', 'premium', 'seasonal'];
        $style = (string) $request->input('style', $cat->style ?? 'general');
        if (! in_array($style, $styles, true)) {
            $errors['style'] = 'Unknown style';
        }
        if ($errors) {
            return $this->invalid($errors);
        }
        $before = $cat->exists ? $cat->only(['name', 'slug', 'style', 'sort_order', 'is_active']) : [];
        $cat->fill([
            'name' => $name, 'slug' => $slug, 'style' => $style,
            'description' => Str::limit(strip_tags((string) $request->input('description', $cat->description ?? '')), 300, ''),
            'sort_order' => (int) $request->input('sortOrder', $cat->sort_order ?? 0),
            'is_active' => $request->has('isActive') ? $this->bool($request->input('isActive')) : ($cat->is_active ?? true),
        ]);
        $cat->save();
        Audit::log(AdminAccess::actorId($request), $id ? 'covers.category_updated' : 'covers.category_created', 'cover_category', (string) $cat->id,
            $before, $cat->only(['name', 'slug', 'style', 'sort_order', 'is_active']), $this->reason($request, 1));

        return response()->json(['status' => true, 'message' => 'Category saved', 'data' => $this->presentCategory($cat)], $id ? 200 : 201);
    }

    /** POST /api/v3/covers/categories/{id}/archive {archived:bool} */
    public function archiveCategory(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'covers.edit')) {
            return $deny;
        }
        $cat = CoverCategory::find((int) $id);
        if (! $cat) {
            return response()->json(['status' => false, 'message' => 'Category not found'], 404);
        }
        $arch = $this->bool($request->input('archived', true));
        $cat->archived_at = $arch ? now() : null;
        $cat->is_active = ! $arch;
        $cat->save();
        Audit::log(AdminAccess::actorId($request), $arch ? 'covers.category_archived' : 'covers.category_restored', 'cover_category', (string) $cat->id, [], [], $this->reason($request, 1));

        return response()->json(['status' => true, 'message' => $arch ? 'Category archived (owned covers stay with their owners)' : 'Category restored', 'data' => $this->presentCategory($cat)]);
    }

    // ================================================================= covers

    /** GET /api/v3/covers/items?q&category&unlock&status=active|archived|all&type&page&perPage */
    public function items(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'covers.view')) {
            return $deny;
        }
        $q = Cover::query();
        $status = (string) $request->query('status', 'active');
        if ($status === 'active') {
            $q->whereNull('archived_at');
        } elseif ($status === 'archived') {
            $q->whereNotNull('archived_at');
        }
        if ($s = trim((string) $request->query('q', ''))) {
            $like = '%'.mb_strtolower($s).'%';
            $q->where(fn ($w) => $w->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(slug) LIKE ?', [$like]));
        }
        if ($c = $request->query('category')) {
            $q->where('category_id', (int) $c);
        }
        if ($u = $request->query('unlock')) {
            $q->where('unlock_type', (string) $u);
        }
        if ($t = $request->query('type')) {
            $q->where('type', (string) $t);
        }
        if ($request->query('featured')) {
            $q->where('is_featured', true);
        }
        $perPage = max(1, min(100, (int) $request->query('perPage', 30)));
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('is_featured')->orderBy('sort_order')->orderByDesc('id')
            ->forPage(max(1, (int) $request->query('page', 1)), $perPage)->get();
        $owners = CoverService::ownerCounts($rows->pluck('id')->all());
        $cats = CoverService::categoryMap();

        return response()->json(['status' => true, 'data' => [
            'results' => $rows->map(fn ($c) => CoverService::present($c, null, $cats, $owners, true))->all(),
            'total' => $total, 'perPage' => $perPage, 'page' => max(1, (int) $request->query('page', 1)),
            'ranks' => array_map(fn ($r) => ['key' => $r['key'], 'name' => $r['name'], 'minLevel' => $r['minLevel']], Xp::ranks()),
            'missions' => DB::table('engagement_missions')->orderBy('id')->limit(200)->get(['id', 'title'])->map(fn ($m) => ['id' => (string) $m->id, 'title' => $m->title]),
            'badges' => DB::table('engagement_badges')->orderBy('id')->limit(200)->get(['id', 'title'])->map(fn ($m) => ['id' => (string) $m->id, 'title' => $m->title]),
        ]]);
    }

    /** Validate cover fields from JSON or multipart. @return array{0: array, 1: array} */
    private function coverFields(Request $r, ?Cover $c): array
    {
        $e = [];
        $d = [];
        $has = fn (string $k) => $r->has($k);
        $creating = ! $c;
        if ($creating || $has('name')) {
            $name = trim(strip_tags((string) $r->input('name', '')));
            if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
                $e['name'] = 'Name must be 2–100 characters';
            }
            $d['name'] = $name;
        }
        if ($creating || $has('slug')) {
            $slug = Str::slug((string) ($r->input('slug') ?: ($d['name'] ?? $c?->name ?? '')));
            if ($slug === '' || Cover::where('slug', $slug)->when($c, fn ($q) => $q->where('id', '!=', $c->id))->exists()) {
                if ($creating && ! $r->input('slug') && $slug !== '') {
                    $slug .= '-'.strtolower(Str::random(4));
                } else {
                    $e['slug'] = 'Slug is empty or already used';
                }
            }
            $d['slug'] = $slug;
        }
        if ($has('description')) {
            $d['description'] = Str::limit(strip_tags((string) $r->input('description', '')), 500, '');
        }
        if ($has('categoryId')) {
            $cid = $r->input('categoryId');
            if ($cid !== null && $cid !== '' && ! CoverCategory::whereKey((int) $cid)->exists()) {
                $e['categoryId'] = 'Unknown category';
            }
            $d['category_id'] = $cid ? (int) $cid : null;
        }
        if ($has('tags')) {
            $tags = $this->json($r->input('tags'));
            if (is_string($r->input('tags')) && $tags === '__invalid__') {
                $tags = array_map('trim', explode(',', (string) $r->input('tags')));
            }
            $d['tags'] = array_slice(array_values(array_filter(array_map(fn ($t) => Str::limit(strip_tags((string) $t), 30, ''), (array) $tags))), 0, 20);
        }
        $type = $has('unlockType') ? (string) $r->input('unlockType') : ($c->unlock_type ?? 'free');
        if (! in_array($type, CoverService::UNLOCK_TYPES, true)) {
            $e['unlockType'] = 'Unknown unlock type';
        }
        if ($creating || $has('unlockType')) {
            $d['unlock_type'] = $type;
        }
        if ($has('priceBac') || $creating) {
            $price = $r->input('priceBac', 0);
            if (! is_numeric($price) || $price < 0 || $price > 1000000) {
                $e['priceBac'] = 'Price must be 0–1,000,000 BAC';
            }
            $d['price_bac'] = round((float) $price, 2);
        }
        $priceNow = $d['price_bac'] ?? (float) ($c->price_bac ?? 0);
        if ($type === 'bac' && $priceNow <= 0) {
            $e['priceBac'] = 'BAC covers need a price above 0';
        }
        if ($has('discountType')) {
            $dt = (string) $r->input('discountType');
            $dt = $dt === '' || $dt === 'none' ? null : $dt;
            if ($dt !== null && ! in_array($dt, ['percent', 'fixed'], true)) {
                $e['discountType'] = 'percent or fixed';
            }
            $d['discount_type'] = $dt;
        }
        if ($has('discountValue')) {
            $dv = $r->input('discountValue', 0);
            $dt = $d['discount_type'] ?? $c?->discount_type;
            if (! is_numeric($dv) || $dv < 0 || ($dt === 'percent' && $dv > 100) || ($dt === 'fixed' && $dv > $priceNow)) {
                $e['discountValue'] = $dt === 'percent' ? 'Percent must be 0–100' : 'Discount cannot exceed the price';
            }
            $d['discount_value'] = round((float) $dv, 2);
        }
        foreach (['discountStartsAt' => 'discount_starts_at', 'discountEndsAt' => 'discount_ends_at', 'availableFrom' => 'available_from', 'availableUntil' => 'available_until'] as $in => $col) {
            if ($has($in)) {
                $v = $this->date($r->input($in));
                if ($v === false) {
                    $e[$in] = 'Invalid date';
                } else {
                    $d[$col] = $v;
                }
            }
        }
        $ds = $d['discount_starts_at'] ?? $c?->discount_starts_at;
        $de = $d['discount_ends_at'] ?? $c?->discount_ends_at;
        if ($ds && $de && $de->lte($ds)) {
            $e['discountEndsAt'] = 'Discount must end after it starts';
        }
        $af = $d['available_from'] ?? $c?->available_from;
        $au = $d['available_until'] ?? $c?->available_until;
        if ($af && $au && $au->lte($af)) {
            $e['availableUntil'] = 'Availability must end after it starts';
        }
        if ($has('criteria') || $creating || $has('unlockType')) {
            $crit = $this->json($r->input('criteria', $c?->unlock_criteria ?? []));
            if ($crit === '__invalid__' || ($crit !== null && ! is_array($crit))) {
                $e['criteria'] = 'Criteria must be a JSON object';
                $crit = [];
            }
            $crit = array_intersect_key((array) $crit, array_flip(['rank', 'level', 'min_level', 'xp', 'mission_id', 'missions', 'badge_id', 'badges', 'note']));
            foreach (['level', 'min_level', 'xp', 'mission_id', 'missions', 'badge_id', 'badges'] as $k) {
                if (isset($crit[$k]) && $crit[$k] !== '' && $crit[$k] !== null) {
                    if (! is_numeric($crit[$k]) || (int) $crit[$k] < 1) {
                        $e['criteria'] = "{$k} must be a positive number";
                    }
                    $crit[$k] = (int) $crit[$k];
                } else {
                    unset($crit[$k]);
                }
            }
            if (! empty($crit['rank'])) {
                $keys = array_column(Xp::ranks(), 'key');
                if (! in_array($crit['rank'], $keys, true)) {
                    $e['criteria'] = 'Unknown rank (use one of: '.implode(', ', $keys).')';
                }
            } else {
                unset($crit['rank']);
            }
            if (! empty($crit['mission_id']) && ! DB::table('engagement_missions')->where('id', $crit['mission_id'])->exists()) {
                $e['criteria'] = 'Unknown mission';
            }
            if (! empty($crit['badge_id']) && ! DB::table('engagement_badges')->where('id', $crit['badge_id'])->exists()) {
                $e['criteria'] = 'Unknown achievement';
            }
            if (isset($crit['note'])) {
                $crit['note'] = Str::limit(strip_tags((string) $crit['note']), 120, '');
            }
            $need = ['rank' => ['rank', 'level', 'min_level'], 'xp' => ['xp', 'level', 'min_level'], 'mission' => ['mission_id', 'missions'], 'achievement' => ['badge_id', 'badges']][$type] ?? null;
            if ($need && ! array_intersect($need, array_keys($crit))) {
                $e['criteria'] = 'Set a requirement: '.implode(' / ', $need);
            }
            $d['unlock_criteria'] = $crit;
        }
        if ($has('entitlementDays')) {
            $v = $r->input('entitlementDays');
            $d['entitlement_days'] = ($v === null || $v === '' || (int) $v === 0) ? null : max(1, min(3650, (int) $v));
        }
        if ($has('isLimited')) {
            $d['is_limited'] = $this->bool($r->input('isLimited'));
        }
        if ($has('editionLimit')) {
            $v = $r->input('editionLimit');
            $d['edition_limit'] = ($v === null || $v === '' || (int) $v === 0) ? null : max(1, min(10000000, (int) $v));
        }
        if ($has('visibility')) {
            $v = (string) $r->input('visibility');
            if (! in_array($v, ['public', 'hidden', 'targeted'], true)) {
                $e['visibility'] = 'public, hidden or targeted';
            }
            $d['visibility'] = $v;
        }
        if ($has('targeting')) {
            $t = $this->json($r->input('targeting'));
            if ($t === '__invalid__' || ($t !== null && ! is_array($t))) {
                $e['targeting'] = 'Targeting must be a JSON object';
                $t = [];
            }
            $t = (array) $t;
            $d['targeting'] = array_filter([
                'user_ids' => array_values(array_unique(array_map('intval', array_filter((array) ($t['user_ids'] ?? []), 'is_numeric')))),
                'min_level' => isset($t['min_level']) ? max(0, (int) $t['min_level']) : null,
                'premium_only' => ! empty($t['premium_only']),
            ]);
        }
        if ($has('featured')) {
            $d['is_featured'] = $this->bool($r->input('featured'));
        }
        if ($has('sortOrder')) {
            $d['sort_order'] = (int) $r->input('sortOrder');
        }
        if ($has('isDefault')) {
            $d['is_default'] = $this->bool($r->input('isDefault'));
            if ($d['is_default'] && $type !== 'free') {
                $e['isDefault'] = 'Only a free cover can be the default';
            }
        }

        return [$d, $e];
    }

    /** Process an uploaded asset into the public covers folder. */
    private function storeAsset(UploadedFile $file, string $slug): array
    {
        if (! $file->isValid()) {
            throw new RuntimeException(UploadStorage::uploadErrorMessage($file));
        }
        $dir = UploadStorage::folderDir('covers');
        $base = Str::limit($slug, 50, '').'-'.bin2hex(random_bytes(4));
        try {
            $p = CoverService::processImage($file->getRealPath(), $dir, $base, CoverService::uploadRules(true));
        } catch (RuntimeException $e) {
            foreach (glob($dir.'/'.$base.'*') ?: [] as $f) {
                @unlink($f);
            }
            throw $e;
        }

        return ['type' => $p['type'], 'image_path' => 'covers/'.$p['full'], 'static_path' => 'covers/'.$p['static'], 'thumb_path' => 'covers/'.$p['thumb'],
            'width' => $p['width'], 'height' => $p['height'], 'bytes' => $p['bytes'], 'frames' => $p['frames'], 'duration_ms' => $p['durationMs']];
    }

    /** POST /api/v3/covers/items (multipart, file required) · POST /api/v3/covers/items/{id} (update, file optional = replace asset) */
    public function saveItem(Request $request, ?string $id = null): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'covers.edit')) {
            return $deny;
        }
        $cover = $id ? Cover::find((int) $id) : null;
        if ($id && ! $cover) {
            return response()->json(['status' => false, 'message' => 'Cover not found'], 404);
        }
        [$data, $errors] = $this->coverFields($request, $cover);
        $file = $request->file('file');
        if (! $cover && ! $file instanceof UploadedFile) {
            $errors['file'] = 'Upload the cover image (JPG, PNG, WebP or GIF)';
        }
        if ($errors) {
            return $this->invalid($errors);
        }
        $oldFiles = [];
        if ($file instanceof UploadedFile) {
            try {
                $asset = $this->storeAsset($file, $data['slug'] ?? $cover->slug);
            } catch (RuntimeException $e) {
                return $this->invalid(['file' => $e->getMessage()], $e->getMessage());
            }
            if ($cover) {
                $oldFiles = array_unique(array_filter([$cover->image_path, $cover->static_path, $cover->thumb_path]));
            }
            $data += $asset;
        }
        $actor = AdminAccess::actorId($request);
        $before = $cover ? array_intersect_key($cover->getAttributes(), $data) : [];
        $cover = DB::transaction(function () use ($cover, $data, $actor) {
            $c = $cover ?? new Cover(['created_by' => $actor]);
            if (! empty($data['is_default'])) {
                Cover::where('is_default', true)->when($c->id, fn ($q) => $q->where('id', '!=', $c->id))->update(['is_default' => false]);
            }
            $c->fill($data);
            $c->save();

            return $c;
        });
        Audit::log($actor, $id ? 'covers.cover_updated' : 'covers.cover_created', 'cover', (string) $cover->id, $before,
            array_intersect_key($cover->getAttributes(), $data), $this->reason($request, 1));
        if ($oldFiles) {
            // refresh mirrors for users showing this cover, then drop the replaced files
            foreach (UserCoverSelection::where('cover_id', $cover->id)->pluck('user_id') as $uid) {
                CoverService::refreshMirror((int) $uid);
            }
            foreach ($oldFiles as $rel) {
                if (! in_array($rel, [$cover->image_path, $cover->static_path, $cover->thumb_path], true) && ($abs = UploadStorage::resolve($rel))) {
                    @unlink($abs);
                }
            }
        }

        return response()->json(['status' => true, 'message' => 'Cover saved',
            'data' => CoverService::present($cover->fresh(), null, CoverService::categoryMap(), CoverService::ownerCounts([(int) $cover->id]), true)], $id ? 200 : 201);
    }

    /** POST /api/v3/covers/items/{id}/archive {archived:bool, reason} */
    public function archiveItem(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'covers.edit')) {
            return $deny;
        }
        $c = Cover::find((int) $id);
        if (! $c) {
            return response()->json(['status' => false, 'message' => 'Cover not found'], 404);
        }
        $arch = $this->bool($request->input('archived', true));
        $c->archived_at = $arch ? now() : null;
        if ($arch) {
            $c->is_default = false;
        }
        $c->save();
        Audit::log(AdminAccess::actorId($request), $arch ? 'covers.cover_archived' : 'covers.cover_restored', 'cover', (string) $c->id, [], [], $this->reason($request, 1));

        return response()->json(['status' => true, 'message' => $arch ? 'Archived — hidden from the store; owners keep it' : 'Restored']);
    }

    /** POST /api/v3/covers/items/bulk {ids[], action: feature|unfeature|archive|restore|hide|show|discount|clear_discount|category, value?, reason} */
    public function bulk(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'covers.edit')) {
            return $deny;
        }
        $ids = array_values(array_unique(array_map('intval', array_filter((array) $request->input('ids', []), 'is_numeric'))));
        $action = (string) $request->input('action', '');
        if (! $ids || count($ids) > 500) {
            return $this->invalid(['ids' => 'Select 1–500 covers']);
        }
        $reason = $this->reason($request);
        if (! $reason) {
            return $this->invalid(['reason' => 'A reason is required for bulk changes']);
        }
        $q = Cover::whereIn('id', $ids);
        $v = $request->input('value');
        switch ($action) {
            case 'feature': case 'unfeature':
                $n = $q->update(['is_featured' => $action === 'feature']);
                break;
            case 'archive':
                $n = $q->update(['archived_at' => now(), 'is_default' => false]);
                break;
            case 'restore':
                $n = $q->update(['archived_at' => null]);
                break;
            case 'hide': case 'show':
                $n = $q->update(['visibility' => $action === 'hide' ? 'hidden' : 'public']);
                break;
            case 'discount':
                $pct = is_array($v) ? ($v['percent'] ?? null) : $v;
                if (! is_numeric($pct) || $pct <= 0 || $pct > 100) {
                    return $this->invalid(['value' => 'Percent 1–100']);
                }
                $ends = is_array($v) ? $this->date($v['endsAt'] ?? null) : null;
                $starts = is_array($v) ? $this->date($v['startsAt'] ?? null) : null;
                if ($ends === false || $starts === false) {
                    return $this->invalid(['value' => 'Invalid date']);
                }
                $n = $q->where('unlock_type', 'bac')->update(['discount_type' => 'percent', 'discount_value' => round((float) $pct, 2),
                    'discount_starts_at' => $starts ?: now(), 'discount_ends_at' => $ends]);
                break;
            case 'clear_discount':
                $n = $q->update(['discount_type' => null, 'discount_value' => 0, 'discount_starts_at' => null, 'discount_ends_at' => null]);
                break;
            case 'category':
                if (! CoverCategory::whereKey((int) $v)->exists()) {
                    return $this->invalid(['value' => 'Unknown category']);
                }
                $n = $q->update(['category_id' => (int) $v]);
                break;
            default:
                return $this->invalid(['action' => 'Unknown action']);
        }
        Audit::log(AdminAccess::actorId($request), 'covers.bulk_'.$action, 'cover', implode(',', array_slice($ids, 0, 40)), [], ['count' => $n, 'value' => $v], $reason);

        return response()->json(['status' => true, 'message' => "{$n} cover(s) updated", 'data' => ['updated' => $n]]);
    }

    // ================================================================= moderation

    /** GET /api/v3/covers/uploads?status=pending|approved|rejected|reported|removed|all&user&page */
    public function uploads(Request $request): JsonResponse
    {
        if ($deny = $this->denyAny($request, 'covers.view', 'covers.moderate')) {
            return $deny;
        }
        $status = (string) $request->query('status', 'pending');
        $q = CoverUpload::query()->where('status', '!=', 'withdrawn');
        if ($status !== 'all') {
            $q->where('status', $status);
        }
        if ($u = $request->query('user')) {
            $user = $this->findUser((string) $u);
            $q->where('user_id', $user?->id ?? 0);
        }
        $perPage = max(1, min(60, (int) $request->query('perPage', 24)));
        $total = (clone $q)->count();
        $rows = $q->orderBy($status === 'pending' ? 'id' : 'updated_at', $status === 'pending' ? 'asc' : 'desc')
            ->forPage(max(1, (int) $request->query('page', 1)), $perPage)->get();
        $users = $this->userCards($rows->pluck('user_id')->merge($rows->pluck('moderator_id'))->all());
        $reports = CoverReport::whereIn('upload_id', $rows->pluck('id'))->orderByDesc('id')->get()->groupBy('upload_id');
        $repUsers = $this->userCards($reports->flatten()->pluck('reporter_id')->all());

        return response()->json(['status' => true, 'data' => [
            'results' => $rows->map(fn ($u) => CoverService::presentUpload($u, true) + [
                'user' => $users[$u->user_id] ?? null, 'moderator' => $users[$u->moderator_id] ?? null,
                'reports' => ($reports[$u->id] ?? collect())->map(fn ($r) => ['id' => (string) $r->id, 'reason' => $r->reason, 'details' => $r->details,
                    'status' => $r->status, 'reporter' => $repUsers[$r->reporter_id] ?? null, 'createdAt' => $r->created_at?->toIso8601String()])->values()->all(),
            ])->all(),
            'total' => $total, 'perPage' => $perPage,
            'counts' => CoverUpload::selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
            'presetReasons' => array_values((array) CoverService::settings()['rejection_reasons']),
        ]]);
    }

    /** GET /api/v3/covers/uploads/{id}/image?v=thumb|full|static|original */
    public function uploadImage(Request $request, string $id): Response
    {
        if ($deny = $this->denyAny($request, 'covers.view', 'covers.moderate')) {
            return $deny;
        }
        $up = CoverUpload::find((int) $id);
        if (! $up) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }

        return CoverController::streamPrivate($up, (string) $request->query('v', 'thumb'));
    }

    /** POST /api/v3/covers/uploads/{id}/moderate {action: approve|reject|remove|keep, reason} */
    public function moderate(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'covers.moderate')) {
            return $deny;
        }
        $up = CoverUpload::find((int) $id);
        if (! $up) {
            return response()->json(['status' => false, 'message' => 'Upload not found'], 404);
        }
        try {
            $up = CoverService::moderate($up, (string) $request->input('action', ''), (string) $request->input('reason', ''), AdminAccess::actorId($request));
        } catch (CoverError $e) {
            return $this->err($e);
        }

        return response()->json(['status' => true, 'message' => 'Upload '.$up->status, 'data' => CoverService::presentUpload($up, true)]);
    }

    /** GET /api/v3/covers/reports?status=open|actioned|dismissed|all */
    public function reports(Request $request): JsonResponse
    {
        if ($deny = $this->denyAny($request, 'covers.view', 'covers.moderate')) {
            return $deny;
        }
        $status = (string) $request->query('status', 'open');
        $rows = CoverReport::query()->when($status !== 'all', fn ($q) => $q->where('status', $status))->orderByDesc('id')->limit(200)->get();
        $users = $this->userCards($rows->pluck('reporter_id')->merge($rows->pluck('target_user_id'))->all());

        return response()->json(['status' => true, 'data' => ['results' => $rows->map(fn ($r) => [
            'id' => (string) $r->id, 'uploadId' => $r->upload_id ? (string) $r->upload_id : null, 'reason' => $r->reason, 'details' => $r->details,
            'status' => $r->status, 'resolution' => $r->resolution, 'reporter' => $users[$r->reporter_id] ?? null, 'target' => $users[$r->target_user_id] ?? null,
            'createdAt' => $r->created_at?->toIso8601String(), 'resolvedAt' => $r->resolved_at?->toIso8601String(),
        ])->all()]]);
    }

    // ================================================================= entitlements

    /** GET /api/v3/covers/entitlements?user&cover&source&state=active|revoked|all&page */
    public function entitlements(Request $request): JsonResponse
    {
        if ($deny = $this->denyAny($request, 'covers.view', 'covers.grant')) {
            return $deny;
        }
        $q = UserCover::query();
        if ($u = $request->query('user')) {
            $q->where('user_id', $this->findUser((string) $u)?->id ?? 0);
        }
        if ($c = $request->query('cover')) {
            $q->where('cover_id', (int) $c);
        }
        if ($s = $request->query('source')) {
            $q->where('source', (string) $s);
        }
        $state = (string) $request->query('state', 'all');
        if ($state === 'active') {
            $q->whereNull('revoked_at');
        } elseif ($state === 'revoked') {
            $q->whereNotNull('revoked_at');
        }
        $perPage = max(1, min(100, (int) $request->query('perPage', 30)));
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('id')->forPage(max(1, (int) $request->query('page', 1)), $perPage)->get();
        $users = $this->userCards($rows->pluck('user_id')->merge($rows->pluck('granted_by'))->merge($rows->pluck('revoked_by'))->all());
        $covers = Cover::whereIn('id', $rows->pluck('cover_id'))->get(['id', 'name', 'thumb_path', 'static_path'])->keyBy('id');

        return response()->json(['status' => true, 'data' => ['total' => $total, 'perPage' => $perPage, 'results' => $rows->map(fn ($e) => [
            'id' => (string) $e->id, 'user' => $users[$e->user_id] ?? ['id' => (string) $e->user_id], 'coverId' => (string) $e->cover_id,
            'coverName' => $covers[$e->cover_id]->name ?? '#'.$e->cover_id, 'thumbUrl' => CoverService::url($covers[$e->cover_id]->thumb_path ?? null),
            'source' => $e->source, 'reason' => $e->reason, 'grantedBy' => $users[$e->granted_by] ?? null, 'expiresAt' => $e->expires_at?->toIso8601String(),
            'revokedAt' => $e->revoked_at?->toIso8601String(), 'revokedBy' => $users[$e->revoked_by] ?? null, 'revokeReason' => $e->revoke_reason,
            'purchaseId' => $e->purchase_id ? (string) $e->purchase_id : null, 'isDemo' => $e->is_demo, 'createdAt' => $e->created_at?->toIso8601String(),
        ])->all()]]);
    }

    /** POST /api/v3/covers/entitlements {user, coverId, reason, expiresAt?, source?} (Idempotency-Key header honoured) */
    public function grant(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'covers.grant')) {
            return $deny;
        }
        $errors = [];
        $user = $this->findUser((string) $request->input('user', ''));
        if (! $user) {
            $errors['user'] = 'User not found (id, username or email)';
        }
        $cover = Cover::find((int) $request->input('coverId'));
        if (! $cover) {
            $errors['coverId'] = 'Cover not found';
        }
        $reason = $this->reason($request);
        if (! $reason) {
            $errors['reason'] = 'A reason (min 3 characters) is required';
        }
        $exp = $this->date($request->input('expiresAt'));
        if ($exp === false || ($exp && $exp->isPast())) {
            $errors['expiresAt'] = 'Expiry must be a future date';
        }
        $source = (string) $request->input('source', 'admin');
        if (! in_array($source, ['admin', 'tournament', 'mission', 'achievement', 'reward'], true)) {
            $errors['source'] = 'admin, tournament, mission, achievement or reward';
        }
        if ($errors) {
            return $this->invalid($errors);
        }
        $active = UserCover::where('user_id', $user->id)->where('cover_id', $cover->id)->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->first();
        if ($active) {
            return response()->json(['status' => false, 'message' => 'This player already owns the cover', 'code' => 'already_owned'], 409);
        }
        $idem = trim((string) $request->header('Idempotency-Key', ''));
        $key = 'admin:'.$user->id.':'.$cover->id.':'.($idem !== '' ? Str::limit($idem, 60, '') : Str::uuid());
        try {
            $res = CoverService::grant((int) $user->id, (int) $cover->id, $source, $reason, AdminAccess::actorId($request), $exp ?: null, $key);
        } catch (CoverError $e) {
            return $this->err($e);
        }

        return response()->json(['status' => true, 'message' => $res['created'] ? 'Cover granted' : 'Already granted (same Idempotency-Key)',
            'data' => ['id' => (string) $res['entitlement']->id, 'duplicate' => ! $res['created']]], $res['created'] ? 201 : 200);
    }

    /** POST /api/v3/covers/entitlements/{id}/revoke {reason} */
    public function revoke(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'covers.grant')) {
            return $deny;
        }
        $reason = $this->reason($request);
        if (! $reason) {
            return $this->invalid(['reason' => 'A reason (min 3 characters) is required']);
        }
        $ent = UserCover::find((int) $id);
        if ($ent && $ent->purchase_id && CoverPurchase::whereKey($ent->purchase_id)->where('status', 'paid')->exists() && ! $this->bool($request->input('withoutRefund'))) {
            return response()->json(['status' => false, 'code' => 'purchased',
                'message' => 'This cover was bought with BAC. Refund the purchase instead, or confirm “revoke without refund”.'], 409);
        }
        try {
            CoverService::revoke((int) $id, $reason, AdminAccess::actorId($request));
        } catch (CoverError $e) {
            return $this->err($e);
        }

        return response()->json(['status' => true, 'message' => 'Entitlement revoked']);
    }

    // ================================================================= purchases

    /** GET /api/v3/covers/purchases?user&status&includeDemo&page */
    public function purchases(Request $request): JsonResponse
    {
        if ($deny = $this->denyAny($request, 'covers.view', 'covers.grant')) {
            return $deny;
        }
        $q = CoverPurchase::query();
        if (! $this->bool($request->query('includeDemo', false))) {
            $q->where('is_demo', false);
        }
        if ($u = $request->query('user')) {
            $q->where('user_id', $this->findUser((string) $u)?->id ?? 0);
        }
        if ($s = $request->query('status')) {
            $q->where('status', (string) $s);
        }
        if ($r = trim((string) $request->query('receipt', ''))) {
            $q->where('receipt_no', strtoupper($r));
        }
        $perPage = max(1, min(100, (int) $request->query('perPage', 30)));
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('id')->forPage(max(1, (int) $request->query('page', 1)), $perPage)->get();
        $users = $this->userCards($rows->pluck('user_id')->merge($rows->pluck('refunded_by'))->all());
        $window = (int) CoverService::settings()['refund_window_hours'];

        return response()->json(['status' => true, 'data' => ['total' => $total, 'perPage' => $perPage, 'refundWindowHours' => $window, 'results' => $rows->map(fn ($p) => [
            'id' => (string) $p->id, 'receiptNo' => $p->receipt_no, 'user' => $users[$p->user_id] ?? ['id' => (string) $p->user_id],
            'coverId' => (string) $p->cover_id, 'coverName' => $p->cover_name, 'listPrice' => (float) $p->list_price,
            'discountAmount' => (float) $p->discount_amount, 'pricePaid' => (float) $p->price_paid, 'discount' => $p->discount,
            'balanceBefore' => (float) $p->balance_before, 'balanceAfter' => (float) $p->balance_after,
            'ledgerEntryId' => $p->ledger_entry_id ? (string) $p->ledger_entry_id : null, 'status' => $p->status,
            'refundedAt' => $p->refunded_at?->toIso8601String(), 'refundedBy' => $users[$p->refunded_by] ?? null, 'refundReason' => $p->refund_reason,
            'refundLedgerEntryId' => $p->refund_ledger_entry_id ? (string) $p->refund_ledger_entry_id : null,
            'inWindow' => $window <= 0 || $p->created_at->copy()->addHours($window)->isFuture(),
            'isDemo' => $p->is_demo, 'createdAt' => $p->created_at?->toIso8601String(),
        ])->all()]]);
    }

    /** POST /api/v3/covers/purchases/{id}/refund {reason, override?} */
    public function refund(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'covers.grant')) {
            return $deny;
        }
        $reason = $this->reason($request, 5);
        if (! $reason) {
            return $this->invalid(['reason' => 'A reason (min 5 characters) is required']);
        }
        try {
            $p = CoverService::refund((int) $id, $reason, (int) AdminAccess::actorId($request), $this->bool($request->input('override', false)));
        } catch (CoverError $e) {
            return $this->err($e);
        }

        return response()->json(['status' => true, 'message' => 'Refunded '.CoverService::fmt((float) $p->price_paid).' BAC and removed the cover', 'data' => ['status' => $p->status]]);
    }
}
