<?php

namespace App\Http\Controllers\Api\M12;

use App\Http\Controllers\Controller;
use App\Models\Cover;
use App\Models\CoverCategory;
use App\Models\CoverFavorite;
use App\Models\CoverPurchase;
use App\Models\CoverUpload;
use App\Models\User;
use App\Models\UserCoverSelection;
use App\Support\M12\CoverError;
use App\Support\M12\CoverService;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/** Module 12 — player cover gallery, collection, purchase, selection, uploads. */
class CoverController extends Controller
{
    private function user(Request $request): User
    {
        return $request->attributes->get('authUser');
    }

    private function err(CoverError $e): JsonResponse
    {
        return response()->json(['status' => false, 'message' => $e->getMessage(), 'code' => $e->key], $e->status);
    }

    private function off(): ?JsonResponse
    {
        return CoverService::enabled() ? null : response()->json(['status' => false, 'message' => 'Profile covers are currently disabled', 'code' => 'disabled'], 403);
    }

    private function publicConfig(): array
    {
        $s = CoverService::settings();

        return [
            'enabled' => CoverService::enabled(),
            'customUpload' => (bool) $s['custom_upload_enabled'],
            'animatedUpload' => (bool) $s['animated_upload_enabled'],
            'formats' => array_values((array) $s['upload_formats']),
            'maxKb' => (int) $s['upload_max_kb'],
            'animatedMaxKb' => (int) $s['animated_max_kb'],
            'animatedMaxSeconds' => (int) $s['animated_max_seconds'],
            'minWidth' => (int) $s['upload_min_width'], 'minHeight' => (int) $s['upload_min_height'],
            'maxWidth' => (int) $s['upload_max_width'], 'maxHeight' => (int) $s['upload_max_height'],
            'refundPolicy' => (string) $s['refund_policy'],
            'appealText' => (string) $s['appeal_text'],
            'historySize' => (int) $s['history_size'],
            'requireModeration' => (bool) $s['require_moderation'],
        ];
    }

    /** GET /api/v2/covers/profile/{userId} (public) — what a profile shows (cover + crop). */
    public function forProfile(string $userId): JsonResponse
    {
        if (! ctype_digit($userId) || ! User::whereKey((int) $userId)->exists()) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }

        return response()->json(['status' => true, 'data' => CoverService::resolve((int) $userId)])
            ->header('Cache-Control', 'public, max-age=30');
    }

    /** GET /api/v2/covers/categories */
    public function categories(): JsonResponse
    {
        $rows = CoverCategory::where('is_active', true)->whereNull('archived_at')->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn ($c) => ['id' => (string) $c->id, 'slug' => $c->slug, 'name' => $c->name, 'description' => $c->description, 'style' => $c->style]);

        return response()->json(['status' => true, 'data' => ['results' => $rows]]);
    }

    /**
     * GET /api/v2/covers?tab=all|collection|favorites&category=&unlock=&q=&sort=featured|newest|price_asc|price_desc|name&page&perPage
     * Runs the lazy unlock engine first so newly-qualified rank/XP/mission/achievement covers appear as owned.
     */
    public function index(Request $request): JsonResponse
    {
        if ($off = $this->off()) {
            return $off;
        }
        $user = $this->user($request);
        $ctx = CoverService::context($user);
        $newUnlocks = CoverService::autoUnlock($ctx);

        $activeCats = CoverCategory::where('is_active', true)->whereNull('archived_at')->pluck('id')->map(fn ($v) => (int) $v)->all();
        $cats = CoverService::categoryMap();
        $all = Cover::query()->get();
        $owners = CoverService::ownerCounts($all->whereNotNull('edition_limit')->pluck('id')->all());
        $tab = (string) $request->query('tab', 'all');
        $q = mb_strtolower(trim((string) $request->query('q', '')));
        $cat = (string) $request->query('category', '');
        $unlock = (string) $request->query('unlock', '');
        $now = now();

        $rows = [];
        $ownedCount = 0;
        foreach ($all as $c) {
            $ownedEnt = isset($ctx['ents'][$c->id]);
            $catOk = ! $c->category_id || in_array((int) $c->category_id, $activeCats, true);
            $visible = $catOk && CoverService::visibleTo($c, $ctx, $now);
            if ($c->available_until && $c->available_until->lte($now) && ! $ownedEnt) {
                $visible = false; // ended offers disappear from the store, never from collections
            }
            if (! $visible && ! $ownedEnt) {
                continue;
            }
            $acc = CoverService::access($c, $ctx, $now, $owners[$c->id] ?? 0);
            if ($acc['owned']) {
                $ownedCount++;
            }
            if ($tab === 'collection' && ! $acc['owned']) {
                continue;
            }
            if ($tab === 'favorites' && ! in_array((int) $c->id, $ctx['favorites'], true)) {
                continue;
            }
            if ($tab === 'all' && ! $visible) {
                continue;
            }
            if ($cat !== '' && (string) $c->category_id !== $cat && ($cats[$c->category_id]['slug'] ?? null) !== $cat) {
                continue;
            }
            if ($unlock !== '') {
                $ok = match ($unlock) {
                    'animated' => $c->type === 'animated',
                    'limited' => $c->is_limited || $c->unlock_type === 'limited',
                    'owned' => $acc['owned'],
                    'locked' => ! $acc['owned'],
                    'discount' => CoverService::priceOf($c, $now)['discount'] !== null,
                    default => $c->unlock_type === $unlock,
                };
                if (! $ok) {
                    continue;
                }
            }
            if ($q !== '') {
                $hay = mb_strtolower($c->name.' '.$c->description.' '.implode(' ', (array) ($c->tags ?? [])).' '.($cats[$c->category_id]['name'] ?? ''));
                if (! str_contains($hay, $q)) {
                    continue;
                }
            }
            $rows[] = $c;
        }

        $sort = (string) $request->query('sort', 'featured');
        usort($rows, function (Cover $a, Cover $b) use ($sort) {
            $pa = CoverService::priceOf($a)['final'];
            $pb = CoverService::priceOf($b)['final'];

            return match ($sort) {
                'newest' => [$b->created_at?->getTimestamp(), $b->id] <=> [$a->created_at?->getTimestamp(), $a->id],
                'price_asc' => [$pa, $a->sort_order, $a->id] <=> [$pb, $b->sort_order, $b->id],
                'price_desc' => [$pb, $a->sort_order, $a->id] <=> [$pa, $b->sort_order, $b->id],
                'name' => strcasecmp($a->name, $b->name),
                default => [(int) ! $a->is_featured, $a->sort_order, $a->id] <=> [(int) ! $b->is_featured, $b->sort_order, $b->id],
            };
        });

        $perPage = max(1, min(60, (int) $request->query('perPage', 24)));
        $page = max(1, (int) $request->query('page', 1));
        $total = count($rows);
        $slice = array_slice($rows, ($page - 1) * $perPage, $perPage);

        return response()->json(['status' => true, 'data' => [
            'results' => array_map(fn ($c) => CoverService::present($c, $ctx, $cats, $owners), $slice),
            'total' => $total, 'page' => $page, 'perPage' => $perPage,
            'newUnlocks' => $newUnlocks,
            'balance' => round((float) $user->fresh()->balance, 2),
            'serverTime' => now()->toIso8601String(),
            'counts' => [
                'collection' => $ownedCount,
                'favorites' => count($ctx['favorites']),
            ],
        ]]);
    }

    /** GET /api/v2/covers/me — current selection + resolved cover + history + uploads + config. */
    public function me(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $sel = UserCoverSelection::where('user_id', $user->id)->first();
        $histIds = collect((array) ($sel?->history ?? []));
        $coverIds = $histIds->pluck('coverId')->filter()->map(fn ($v) => (int) $v)->all();
        $uploadIds = $histIds->pluck('uploadId')->filter()->map(fn ($v) => (int) $v)->all();
        $ctx = CoverService::context($user);
        $cats = CoverService::categoryMap();
        $covers = Cover::whereIn('id', $coverIds)->get()->keyBy('id');
        $uploads = CoverUpload::whereIn('id', $uploadIds)->get()->keyBy('id');
        $history = [];
        foreach ($histIds as $h) {
            if (! empty($h['coverId']) && ($c = $covers[(int) $h['coverId']] ?? null)) {
                $p = CoverService::present($c, $ctx, $cats);
                $history[] = ['kind' => 'cover', 'cover' => $p, 'crop' => $h['crop'] ?? null, 'at' => $h['at'] ?? null, 'available' => $p['access']['owned']];
            } elseif (! empty($h['uploadId']) && ($u = $uploads[(int) $h['uploadId']] ?? null)) {
                $history[] = ['kind' => 'upload', 'upload' => CoverService::presentUpload($u), 'crop' => $h['crop'] ?? null, 'at' => $h['at'] ?? null,
                    'available' => CoverService::uploadDisplayable($u)];
            }
        }
        $current = null;
        if ($sel?->cover_id && ($c = Cover::find($sel->cover_id))) {
            $current = CoverService::present($c, $ctx, $cats);
        }

        return response()->json(['status' => true, 'data' => [
            'selection' => $sel ? [
                'coverId' => $sel->cover_id ? (string) $sel->cover_id : null,
                'uploadId' => $sel->upload_id ? (string) $sel->upload_id : null,
                'crop' => CoverService::cleanCrop($sel->crop),
                'updatedAt' => $sel->updated_at?->toIso8601String(),
            ] : null,
            'current' => $current,
            'resolved' => CoverService::resolve((int) $user->id),
            'history' => $history,
            'uploads' => CoverUpload::where('user_id', $user->id)->whereNotIn('status', ['withdrawn'])->orderByDesc('id')->limit(20)->get()
                ->map(fn ($u) => CoverService::presentUpload($u))->all(),
            'config' => $this->publicConfig(),
            'serverTime' => now()->toIso8601String(),
        ]]);
    }

    /** PUT /api/v2/covers/me {coverId?|uploadId?|reset:true, crop{x,y,zoom}} */
    public function select(Request $request): JsonResponse
    {
        if ($off = $this->off()) {
            return $off;
        }
        $user = $this->user($request);
        $reset = filter_var($request->input('reset', false), FILTER_VALIDATE_BOOLEAN);
        $coverId = $request->input('coverId');
        $uploadId = $request->input('uploadId');
        if (! $reset && ! $coverId && ! $uploadId) {
            return response()->json(['status' => false, 'message' => 'Choose a cover, an approved upload, or reset', 'errors' => ['coverId' => 'Required']], 422);
        }
        if ($coverId && $uploadId) {
            return response()->json(['status' => false, 'message' => 'Choose either a cover or an upload', 'errors' => ['coverId' => 'Choose one']], 422);
        }
        foreach (['coverId' => $coverId, 'uploadId' => $uploadId] as $k => $v) {
            if ($v !== null && $v !== '' && ! ctype_digit((string) $v)) {
                return response()->json(['status' => false, 'message' => 'Invalid id', 'errors' => [$k => 'Invalid id']], 422);
            }
        }
        $crop = $request->input('crop');
        if ($crop !== null && ! is_array($crop)) {
            return response()->json(['status' => false, 'message' => 'Invalid crop', 'errors' => ['crop' => 'Must be {x,y,zoom}']], 422);
        }
        try {
            CoverService::select($user, $reset ? null : ($coverId ? (int) $coverId : null), $reset ? null : ($uploadId ? (int) $uploadId : null), $crop);
        } catch (CoverError $e) {
            return $this->err($e);
        }

        return response()->json(['status' => true, 'message' => $reset ? 'Cover reset to default' : 'Cover saved', 'data' => [
            'resolved' => CoverService::resolve((int) $user->id),
            'coverUrl' => (string) User::whereKey($user->id)->value('cover_url'),
        ]]);
    }

    /** POST|DELETE /api/v2/covers/{id}/favorite */
    public function favorite(Request $request, string $id): JsonResponse
    {
        $user = $this->user($request);
        if (! ctype_digit($id) || ! Cover::whereKey((int) $id)->exists()) {
            return response()->json(['status' => false, 'message' => 'Cover not found'], 404);
        }
        if ($request->isMethod('delete')) {
            CoverFavorite::where('user_id', $user->id)->where('cover_id', (int) $id)->delete();

            return response()->json(['status' => true, 'data' => ['favorite' => false]]);
        }
        if (CoverFavorite::where('user_id', $user->id)->count() >= 500) {
            return response()->json(['status' => false, 'message' => 'Favorites limit reached'], 422);
        }
        CoverFavorite::firstOrCreate(['user_id' => $user->id, 'cover_id' => (int) $id]);

        return response()->json(['status' => true, 'data' => ['favorite' => true]]);
    }

    /** POST /api/v2/covers/{id}/purchase  header Idempotency-Key, body {expectedPrice?} */
    public function purchase(Request $request, string $id): JsonResponse
    {
        if ($off = $this->off()) {
            return $off;
        }
        if (! ctype_digit($id)) {
            return response()->json(['status' => false, 'message' => 'Cover not found'], 404);
        }
        $user = $this->user($request);
        $key = (string) ($request->header('Idempotency-Key') ?: $request->input('idempotencyKey', ''));
        $expected = $request->input('expectedPrice');
        try {
            $res = CoverService::purchase($user, (int) $id, $key, is_numeric($expected) ? (float) $expected : null);
        } catch (CoverError $e) {
            return $this->err($e);
        }
        $p = $res['purchase'];

        return response()->json([
            'status' => true,
            'message' => $res['duplicate'] ? 'Already processed — no second charge' : 'Cover purchased',
            'data' => ['duplicate' => $res['duplicate'], 'receipt' => $this->receipt($p), 'balance' => round((float) User::whereKey($user->id)->value('balance'), 2)],
        ], $res['duplicate'] ? 200 : 201);
    }

    /** POST /api/v2/covers/{id}/claim */
    public function claim(Request $request, string $id): JsonResponse
    {
        if ($off = $this->off()) {
            return $off;
        }
        if (! ctype_digit($id)) {
            return response()->json(['status' => false, 'message' => 'Cover not found'], 404);
        }
        try {
            $ent = CoverService::claim($this->user($request), (int) $id);
        } catch (CoverError $e) {
            return $this->err($e);
        }

        return response()->json(['status' => true, 'message' => 'Cover added to your collection', 'data' => [
            'entitlementId' => (string) $ent->id, 'expiresAt' => $ent->expires_at?->toIso8601String(),
        ]], 201);
    }

    private function receipt(CoverPurchase $p): array
    {
        return [
            'id' => (string) $p->id, 'receiptNo' => $p->receipt_no, 'coverId' => (string) $p->cover_id, 'coverName' => $p->cover_name,
            'listPrice' => (float) $p->list_price, 'discountAmount' => (float) $p->discount_amount, 'pricePaid' => (float) $p->price_paid,
            'discount' => $p->discount, 'balanceBefore' => (float) $p->balance_before, 'balanceAfter' => (float) $p->balance_after,
            'status' => $p->status, 'refundedAt' => $p->refunded_at?->toIso8601String(), 'refundReason' => $p->refund_reason,
            'createdAt' => $p->created_at?->toIso8601String(),
        ];
    }

    /** GET /api/v2/covers/purchases — own receipts (purchase history). */
    public function purchases(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $rows = CoverPurchase::where('user_id', $user->id)->orderByDesc('id')->limit(100)->get();

        return response()->json(['status' => true, 'data' => ['results' => $rows->map(fn ($p) => $this->receipt($p))->all()]]);
    }

    /** POST /api/v2/covers/uploads (multipart: file, crop[x|y|zoom] or crop JSON, apply=1) */
    public function upload(Request $request): JsonResponse
    {
        if ($off = $this->off()) {
            return $off;
        }
        $file = $request->file('file');
        if (! $file instanceof UploadedFile) {
            return response()->json(['status' => false, 'message' => 'No file uploaded', 'errors' => ['file' => 'Required']], 422);
        }
        $crop = $request->input('crop');
        if (is_string($crop)) {
            $crop = json_decode($crop, true);
        }
        try {
            $up = CoverService::upload($this->user($request), $file, $crop, filter_var($request->input('apply', true), FILTER_VALIDATE_BOOLEAN));
        } catch (CoverError $e) {
            return $this->err($e);
        }

        return response()->json(['status' => true, 'message' => $up->status === 'approved' ? 'Cover approved' : 'Uploaded — waiting for review. Your current cover stays until it is approved.',
            'data' => CoverService::presentUpload($up)], 201);
    }

    /** GET /api/v2/covers/uploads */
    public function uploads(Request $request): JsonResponse
    {
        $rows = CoverUpload::where('user_id', $this->user($request)->id)->whereNotIn('status', ['withdrawn'])->orderByDesc('id')->limit(50)->get();

        return response()->json(['status' => true, 'data' => ['results' => $rows->map(fn ($u) => CoverService::presentUpload($u))->all()]]);
    }

    /** DELETE /api/v2/covers/uploads/{id} — withdraw a pending upload. */
    public function withdraw(Request $request, string $id): JsonResponse
    {
        $up = ctype_digit($id) ? CoverUpload::where('id', (int) $id)->where('user_id', $this->user($request)->id)->first() : null;
        if (! $up) {
            return response()->json(['status' => false, 'message' => 'Upload not found'], 404);
        }
        if ($up->status !== 'pending') {
            return response()->json(['status' => false, 'message' => 'Only pending uploads can be withdrawn'], 409);
        }
        $up->status = 'withdrawn';
        $up->save();
        \App\Support\Audit::log((int) $up->user_id, 'covers.upload_withdrawn', 'cover_upload', (string) $up->id, ['status' => 'pending'], ['status' => 'withdrawn']);

        return response()->json(['status' => true, 'message' => 'Upload withdrawn']);
    }

    /** GET /api/v2/covers/uploads/{id}/image?v=thumb|full|static — owner only (private, never cached publicly). */
    public function image(Request $request, string $id): Response
    {
        $up = ctype_digit($id) ? CoverUpload::find((int) $id) : null;
        if (! $up || (int) $up->user_id !== (int) $this->user($request)->id) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }

        return self::streamPrivate($up, (string) $request->query('v', 'thumb'));
    }

    public static function streamPrivate(CoverUpload $up, string $variant): Response
    {
        $rel = match ($variant) {
            'full' => $up->processed_path, 'static' => $up->static_path, 'original' => $up->original_path, default => $up->thumb_path,
        };
        $abs = CoverService::privatePath((string) $rel);
        if (! $abs) {
            return response()->json(['status' => false, 'message' => 'File not available'], 404);
        }
        $fmt = \App\Support\Media::sniff($abs);
        $res = new BinaryFileResponse($abs, 200, [], false);
        $res->headers->set('Content-Type', \App\Support\Media::FORMATS[$fmt] ?? 'application/octet-stream');
        $res->headers->set('X-Content-Type-Options', 'nosniff');
        $res->headers->set('Cache-Control', 'private, no-store');
        $res->headers->set('Content-Disposition', 'inline');

        return $res;
    }

    /** POST /api/v2/covers/report {userId, reason, details} */
    public function report(Request $request): JsonResponse
    {
        $reasons = ['nudity', 'violence', 'hate', 'copyright', 'personal_info', 'spam', 'impersonation', 'other'];
        $reason = (string) $request->input('reason', '');
        $target = (string) $request->input('userId', '');
        $errors = [];
        if (! in_array($reason, $reasons, true)) {
            $errors['reason'] = 'Choose a reason';
        }
        if (! ctype_digit($target)) {
            $errors['userId'] = 'Invalid user';
        }
        if ($errors) {
            return response()->json(['status' => false, 'message' => 'Check the form', 'errors' => $errors], 422);
        }
        try {
            CoverService::report($this->user($request), (int) $target, $reason, (string) $request->input('details', ''));
        } catch (CoverError $e) {
            return $this->err($e);
        }

        return response()->json(['status' => true, 'message' => 'Thanks — our moderators will review this cover'], 201);
    }

    /** GET /api/v2/covers/config (public) */
    public function config(): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $this->publicConfig()]);
    }
}
