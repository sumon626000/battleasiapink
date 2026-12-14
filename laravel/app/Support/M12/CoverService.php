<?php

namespace App\Support\M12;

use App\Models\BalanceHistory;
use App\Models\Cover;
use App\Models\CoverCategory;
use App\Models\CoverFavorite;
use App\Models\CoverPurchase;
use App\Models\CoverReport;
use App\Models\CoverUpload;
use App\Models\User;
use App\Models\UserCover;
use App\Models\UserCoverSelection;
use App\Support\Audit;
use App\Support\Events;
use App\Support\Ledger;
use App\Support\Media;
use App\Support\Settings;
use App\Support\UploadStorage;
use App\Support\Xp;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Module 12 — profile covers: catalog access rules, unlock engine, BAC purchases, entitlements, selection, custom
 * uploads + moderation. Other modules grant covers through:
 *
 *   CoverService::grant($userId, $coverId, 'mission'|'achievement'|'tournament'|..., 'Won Winter Cup');   // idempotent
 *
 * Errors are thrown as CoverError (message is user-safe, ->status is the HTTP code, ->code a machine key).
 */
final class CoverService
{
    public const UNLOCK_TYPES = ['free', 'bac', 'premium', 'rank', 'xp', 'mission', 'achievement', 'tournament', 'limited'];

    public const SOURCES = ['purchase', 'premium', 'rank', 'xp', 'mission', 'achievement', 'tournament', 'limited', 'admin', 'demo', 'reward'];

    public const AUTO_TYPES = ['rank', 'xp', 'mission', 'achievement'];

    /** Demo seeding sets this so no notifications are sent. */
    public static bool $silent = false;

    private static function emit(string $event, int $userId, array $data, string $key): void
    {
        if (self::$silent) {
            return;
        }
        Events::emit($event, $userId, $data, $key);
    }

    // ------------------------------------------------------------------ settings / urls

    public static function settings(): array
    {
        return Settings::module('covers');
    }

    public static function enabled(): bool
    {
        return Settings::enabled('covers');
    }

    /** Public URL for an uploads-root relative path ("covers/x.webp"). */
    public static function url(?string $rel): ?string
    {
        $rel = (string) $rel;
        if ($rel === '') {
            return null;
        }
        $cdn = rtrim((string) config('battleasia.uploads.cdn_url', ''), '/');

        return $cdn.'/api/uploads/'.ltrim($rel, '/');
    }

    public static function privateDir(int $userId): string
    {
        $dir = storage_path('app/private/m12-covers/'.$userId);
        if (! is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }

        return $dir;
    }

    public static function privatePath(string $rel): ?string
    {
        if ($rel === '' || str_contains($rel, '..')) {
            return null;
        }
        $abs = storage_path('app/private/'.ltrim($rel, '/'));

        return is_file($abs) ? $abs : null;
    }

    // ------------------------------------------------------------------ crop

    /** {x,y,zoom}: x/y = focal point (object-position %) 0..100, zoom 1..3. */
    public static function cleanCrop(mixed $crop): array
    {
        $c = is_array($crop) ? $crop : [];
        $num = fn ($v, $d) => is_numeric($v) ? (float) $v : $d;

        return [
            'x' => round(max(0, min(100, $num($c['x'] ?? null, 50))), 2),
            'y' => round(max(0, min(100, $num($c['y'] ?? null, 50))), 2),
            'zoom' => round(max(1, min(3, $num($c['zoom'] ?? null, 1))), 3),
        ];
    }

    // ------------------------------------------------------------------ context + access

    /** Everything needed to evaluate access for one user (one query per source). */
    public static function context(?User $user): array
    {
        if (! $user) {
            return ['user' => null, 'uid' => 0];
        }
        $uid = (int) $user->id;
        $summary = ['level' => 1, 'total' => 0, 'rank' => ['key' => 'rookie', 'minLevel' => 1]];
        try {
            $summary = Xp::summary($uid);
        } catch (Throwable $e) {
            Log::warning('covers: xp summary failed', ['e' => $e->getMessage()]);
        }
        $ents = UserCover::where('user_id', $uid)->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderByDesc('id')->get()->keyBy('cover_id');

        return [
            'user' => $user,
            'uid' => $uid,
            'premium' => $user->isPremiumActive(),
            'level' => (int) ($summary['level'] ?? 1),
            'xp' => (int) ($summary['total'] ?? 0),
            'rankKey' => (string) ($summary['rank']['key'] ?? 'rookie'),
            'ranks' => Xp::ranks(),
            'badges' => DB::table('user_engagement_badges')->where('user_id', $uid)->whereNotNull('unlocked_at')->pluck('badge_id')->map(fn ($v) => (int) $v)->all(),
            'missions' => DB::table('user_engagement_progress')->where('user_id', $uid)->where('status', 'claimed')->pluck('mission_id')->map(fn ($v) => (int) $v)->all(),
            'ents' => $ents,
            'favorites' => CoverFavorite::where('user_id', $uid)->pluck('cover_id')->map(fn ($v) => (int) $v)->all(),
        ];
    }

    public static function priceOf(Cover $c, ?Carbon $now = null): array
    {
        $now ??= now();
        $list = round((float) $c->price_bac, 2);
        $active = $c->discount_type && (float) $c->discount_value > 0
            && (! $c->discount_starts_at || $c->discount_starts_at->lte($now))
            && (! $c->discount_ends_at || $c->discount_ends_at->gt($now));
        $amount = 0.0;
        if ($active) {
            $amount = $c->discount_type === 'percent'
                ? round($list * min(100, (float) $c->discount_value) / 100, 2)
                : min($list, round((float) $c->discount_value, 2));
        }

        return [
            'list' => $list,
            'final' => round(max(0, $list - $amount), 2),
            'discount' => $active ? [
                'type' => $c->discount_type, 'value' => (float) $c->discount_value, 'amount' => $amount,
                'startsAt' => $c->discount_starts_at?->toIso8601String(), 'endsAt' => $c->discount_ends_at?->toIso8601String(),
            ] : null,
        ];
    }

    private static function rankByKey(array $ranks, string $key): ?array
    {
        foreach ($ranks as $r) {
            if ($r['key'] === $key) {
                return $r;
            }
        }

        return null;
    }

    /**
     * Requirement check for criteria-based covers. Returns [met(bool), reason(string), progress(?array)].
     * Criteria keys: rank, level, min_level, xp, mission_id, missions, badge_id, badges, note.
     */
    public static function criteriaMet(Cover $c, array $ctx): array
    {
        $cr = is_array($c->unlock_criteria) ? $c->unlock_criteria : [];
        if (! $ctx['uid']) {
            return [false, 'Sign in to unlock', null];
        }
        $checks = [];
        if (! empty($cr['rank'])) {
            $r = self::rankByKey($ctx['ranks'], (string) $cr['rank']);
            $need = $r ? (int) $r['minLevel'] : 1;
            $checks[] = [$ctx['level'] >= $need, 'Reach '.($r['name'] ?? Str::headline((string) $cr['rank'])).' rank (level '.$need.')', ['current' => $ctx['level'], 'target' => $need, 'unit' => 'level']];
        }
        foreach (['level', 'min_level'] as $k) {
            if (! empty($cr[$k])) {
                $need = (int) $cr[$k];
                $checks[] = [$ctx['level'] >= $need, 'Reach level '.$need, ['current' => $ctx['level'], 'target' => $need, 'unit' => 'level']];
            }
        }
        if (! empty($cr['xp'])) {
            $need = (int) $cr['xp'];
            $checks[] = [$ctx['xp'] >= $need, 'Earn '.number_format($need).' XP', ['current' => $ctx['xp'], 'target' => $need, 'unit' => 'xp']];
        }
        if (! empty($cr['mission_id'])) {
            $mid = (int) $cr['mission_id'];
            $title = (string) (DB::table('engagement_missions')->where('id', $mid)->value('title') ?? ('#'.$mid));
            $checks[] = [in_array($mid, $ctx['missions'], true), 'Complete the mission “'.$title.'”', null];
        }
        if (! empty($cr['missions'])) {
            $need = (int) $cr['missions'];
            $checks[] = [count($ctx['missions']) >= $need, 'Complete '.$need.' missions', ['current' => count($ctx['missions']), 'target' => $need, 'unit' => 'missions']];
        }
        if (! empty($cr['badge_id'])) {
            $bid = (int) $cr['badge_id'];
            $title = (string) (DB::table('engagement_badges')->where('id', $bid)->value('title') ?? ('#'.$bid));
            $checks[] = [in_array($bid, $ctx['badges'], true), 'Unlock the “'.$title.'” achievement', null];
        }
        if (! empty($cr['badges'])) {
            $need = (int) $cr['badges'];
            $checks[] = [count($ctx['badges']) >= $need, 'Unlock '.$need.' achievements', ['current' => count($ctx['badges']), 'target' => $need, 'unit' => 'achievements']];
        }
        if ($checks === []) {
            return [false, 'Requirements not configured', null];
        }
        foreach ($checks as [$ok, $reason, $progress]) {
            if (! $ok) {
                return [false, $reason, $progress];
            }
        }

        return [true, '', null];
    }

    /** Is this catalog cover visible to the user in the gallery (owned covers are always visible in My collection)? */
    public static function visibleTo(Cover $c, array $ctx, ?Carbon $now = null): bool
    {
        $now ??= now();
        if ($c->archived_at) {
            return false;
        }
        if ($c->visibility === 'hidden') {
            return false;
        }
        if ($c->visibility === 'targeted') {
            $t = is_array($c->targeting) ? $c->targeting : [];
            $ids = array_map('intval', (array) ($t['user_ids'] ?? []));
            $okIds = $ids === [] || in_array($ctx['uid'], $ids, true);
            $okLevel = empty($t['min_level']) || ($ctx['uid'] && $ctx['level'] >= (int) $t['min_level']);
            $okPrem = empty($t['premium_only']) || ($ctx['premium'] ?? false);
            if (! ($okIds && $okLevel && $okPrem && $ctx['uid'])) {
                return false;
            }
        }
        if ($c->available_from && $c->available_from->gt($now)) {
            return false;
        }

        return true;
    }

    /** Full access state for one cover. */
    public static function access(Cover $c, array $ctx, ?Carbon $now = null, ?int $ownersCount = null): array
    {
        $now ??= now();
        $ent = $ctx['uid'] ? ($ctx['ents'][$c->id] ?? null) : null;
        $price = self::priceOf($c, $now);
        $ended = $c->available_until && $c->available_until->lte($now);
        $soldOut = $c->edition_limit && $ownersCount !== null && $ownersCount >= $c->edition_limit;
        $out = [
            'owned' => false, 'state' => 'locked', 'source' => null, 'expiresAt' => null,
            'lockCode' => null, 'lockReason' => null, 'progress' => null, 'canPurchase' => false, 'canClaim' => false,
            'soldOut' => (bool) $soldOut, 'ended' => (bool) $ended,
        ];
        if ($ent) {
            return array_merge($out, ['owned' => true, 'state' => 'owned', 'source' => $ent->source, 'expiresAt' => $ent->expires_at?->toIso8601String()]);
        }
        if ($c->unlock_type === 'free') {
            if ($ended) {
                return array_merge($out, ['state' => 'unavailable', 'lockCode' => 'ended', 'lockReason' => 'No longer available']);
            }

            return array_merge($out, ['owned' => true, 'state' => 'free', 'source' => 'free']);
        }
        if ($c->unlock_type === 'premium' && ($ctx['premium'] ?? false)) {
            return array_merge($out, ['owned' => true, 'state' => 'owned', 'source' => 'premium',
                'expiresAt' => $ctx['user']?->premium_expires_at?->toIso8601String()]);
        }
        if (! $ctx['uid']) {
            return array_merge($out, ['lockCode' => 'signin', 'lockReason' => 'Sign in to unlock']);
        }
        if ($ended) {
            return array_merge($out, ['state' => 'unavailable', 'lockCode' => 'ended', 'lockReason' => 'Offer ended']);
        }
        if ($soldOut) {
            return array_merge($out, ['state' => 'unavailable', 'lockCode' => 'sold_out', 'lockReason' => 'Sold out']);
        }

        switch ($c->unlock_type) {
            case 'bac':
                $cr = is_array($c->unlock_criteria) ? $c->unlock_criteria : [];
                $hasReq = array_intersect(array_keys(array_filter($cr)), ['rank', 'level', 'min_level', 'xp', 'mission_id', 'missions', 'badge_id', 'badges']) !== [];
                if ($hasReq) {
                    [$met, $reason, $progress] = self::criteriaMet($c, $ctx);
                    if (! $met) {
                        return array_merge($out, ['lockCode' => 'requirement', 'lockReason' => $reason.' to buy', 'progress' => $progress]);
                    }
                }
                $bal = (float) ($ctx['user']->balance ?? 0);

                return array_merge($out, ['state' => 'purchasable', 'canPurchase' => true,
                    'lockCode' => $bal < $price['final'] ? 'insufficient' : 'price',
                    'lockReason' => $bal < $price['final'] ? 'Not enough BAC' : 'Buy for '.self::fmt($price['final']).' BAC']);
            case 'premium':
                return array_merge($out, ['lockCode' => 'premium', 'lockReason' => 'Included with Premium']);
            case 'tournament':
                $note = (string) ($c->unlock_criteria['note'] ?? '');

                return array_merge($out, ['lockCode' => 'tournament', 'lockReason' => $note !== '' ? 'Tournament reward: '.$note : 'Tournament reward']);
            case 'limited':
                return array_merge($out, ['state' => 'claimable', 'canClaim' => true, 'lockCode' => 'claim', 'lockReason' => 'Free to claim while available']);
            default: // rank / xp / mission / achievement
                [$met, $reason, $progress] = self::criteriaMet($c, $ctx);
                if ($met) {
                    // eligible but not yet granted (auto-unlock runs on gallery read) -> claimable
                    return array_merge($out, ['state' => 'claimable', 'canClaim' => true, 'lockCode' => 'claim', 'lockReason' => 'Unlocked — claim it']);
                }

                return array_merge($out, ['lockCode' => $c->unlock_type, 'lockReason' => $reason, 'progress' => $progress]);
        }
    }

    public static function fmt(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, '.', ','), '0'), '.');
    }

    /** Active owner counts for limited-supply covers. @return array<int,int> */
    public static function ownerCounts(array $coverIds): array
    {
        if ($coverIds === []) {
            return [];
        }

        return UserCover::whereIn('cover_id', $coverIds)->whereNull('revoked_at')
            ->selectRaw('cover_id, COUNT(DISTINCT user_id) as n')->groupBy('cover_id')->pluck('n', 'cover_id')
            ->map(fn ($v) => (int) $v)->all();
    }

    public static function present(Cover $c, ?array $ctx = null, ?array $cats = null, ?array $owners = null, bool $admin = false): array
    {
        $price = self::priceOf($c);
        $crit = is_array($c->unlock_criteria) ? $c->unlock_criteria : [];
        $row = [
            'id' => (string) $c->id,
            'slug' => $c->slug,
            'name' => $c->name,
            'description' => $c->description,
            'categoryId' => $c->category_id ? (string) $c->category_id : null,
            'category' => $cats[$c->category_id] ?? null,
            'tags' => array_values((array) ($c->tags ?? [])),
            'type' => $c->type,
            'imageUrl' => self::url($c->image_path),
            'thumbUrl' => self::url($c->thumb_path ?: $c->static_path),
            'staticUrl' => self::url($c->static_path ?: $c->image_path),
            'width' => $c->width, 'height' => $c->height, 'bytes' => $c->bytes, 'frames' => $c->frames, 'durationMs' => $c->duration_ms,
            'unlockType' => $c->unlock_type,
            'criteria' => array_intersect_key($crit, array_flip(['rank', 'level', 'min_level', 'xp', 'mission_id', 'missions', 'badge_id', 'badges', 'note'])),
            'price' => $price,
            'isLimited' => $c->is_limited,
            'editionLimit' => $c->edition_limit,
            'remaining' => $c->edition_limit ? max(0, $c->edition_limit - (int) ($owners[$c->id] ?? 0)) : null,
            'availableFrom' => $c->available_from?->toIso8601String(),
            'availableUntil' => $c->available_until?->toIso8601String(),
            'entitlementDays' => $c->entitlement_days,
            'featured' => $c->is_featured,
            'isDefault' => $c->is_default,
            'sortOrder' => $c->sort_order,
            'createdAt' => $c->created_at?->toIso8601String(),
        ];
        if ($ctx !== null) {
            $row['access'] = self::access($c, $ctx, null, $owners[$c->id] ?? 0);
            $row['favorite'] = in_array((int) $c->id, $ctx['favorites'] ?? [], true);
        }
        if ($admin) {
            $row += [
                'visibility' => $c->visibility, 'targeting' => $c->targeting ?: new \stdClass, 'archived' => (bool) $c->archived_at,
                'archivedAt' => $c->archived_at?->toIso8601String(), 'isDemo' => $c->is_demo,
                'rawCriteria' => $crit ?: new \stdClass, 'discountType' => $c->discount_type, 'discountValue' => (float) $c->discount_value,
                'discountStartsAt' => $c->discount_starts_at?->toIso8601String(), 'discountEndsAt' => $c->discount_ends_at?->toIso8601String(),
                'priceBac' => (float) $c->price_bac, 'owners' => (int) ($owners[$c->id] ?? 0),
            ];
        }

        return $row;
    }

    /** @return array<int, array{id:string,slug:string,name:string,style:string}> */
    public static function categoryMap(): array
    {
        return CoverCategory::orderBy('sort_order')->get()->mapWithKeys(fn ($c) => [$c->id => [
            'id' => (string) $c->id, 'slug' => $c->slug, 'name' => $c->name, 'style' => $c->style,
        ]])->all();
    }

    // ------------------------------------------------------------------ unlock engine

    /**
     * Lazy eligibility: grant every rank/xp/mission/achievement cover the user now qualifies for (idempotent key
     * "auto:{uid}:{cover}", so a revoked auto-grant is never re-created). Returns the number of new grants.
     */
    public static function autoUnlock(array &$ctx, ?Collection $covers = null): int
    {
        if (! $ctx['uid']) {
            return 0;
        }
        $covers ??= Cover::whereNull('archived_at')->whereIn('unlock_type', self::AUTO_TYPES)->get();
        $owners = self::ownerCounts($covers->whereNotNull('edition_limit')->pluck('id')->all());
        $n = 0;
        foreach ($covers as $c) {
            if (! in_array($c->unlock_type, self::AUTO_TYPES, true) || isset($ctx['ents'][$c->id]) || ! self::visibleTo($c, $ctx)) {
                continue;
            }
            if ($c->available_until && $c->available_until->isPast()) {
                continue;
            }
            if ($c->edition_limit && ($owners[$c->id] ?? 0) >= $c->edition_limit) {
                continue;
            }
            [$met] = self::criteriaMet($c, $ctx);
            if (! $met) {
                continue;
            }
            $label = match ($c->unlock_type) {
                'rank' => 'Rank reached', 'xp' => 'XP milestone reached', 'mission' => 'Mission completed', default => 'Achievement unlocked',
            };
            $res = self::grant($ctx['uid'], (int) $c->id, $c->unlock_type, $label, null, null, "auto:{$ctx['uid']}:{$c->id}");
            if ($res['entitlement'] && ! $res['entitlement']->revoked_at) {
                $ctx['ents'][$c->id] = $res['entitlement'];
            }
            if ($res['created']) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * Grant a cover (idempotent). Public API for other modules (missions, achievements, tournaments, rewards).
     *
     * @return array{entitlement: ?UserCover, created: bool}
     */
    public static function grant(int $userId, int $coverId, string $source, ?string $reason = null, ?int $actorId = null, ?Carbon $expiresAt = null, ?string $key = null): array
    {
        $source = in_array($source, self::SOURCES, true) ? $source : 'reward';
        $cover = Cover::find($coverId);
        if (! $cover || ! User::whereKey($userId)->exists()) {
            throw new CoverError('Cover or user not found', 404, 'not_found');
        }
        $key ??= "grant:{$source}:{$userId}:{$coverId}";
        $existing = UserCover::where('idempotency_key', $key)->first();
        if ($existing) {
            return ['entitlement' => $existing, 'created' => false];
        }
        $active = UserCover::where('user_id', $userId)->where('cover_id', $coverId)->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->first();
        if ($active) {
            return ['entitlement' => $active, 'created' => false];
        }
        if (! $expiresAt && $cover->entitlement_days && $source !== 'admin') {
            $expiresAt = now()->addDays($cover->entitlement_days);
        }
        $inserted = DB::table('user_covers')->insertOrIgnore([
            'user_id' => $userId, 'cover_id' => $coverId, 'source' => $source, 'granted_by' => $actorId,
            'reason' => $reason !== null ? Str::limit($reason, 290, '') : null, 'expires_at' => $expiresAt,
            'idempotency_key' => $key, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $ent = UserCover::where('idempotency_key', $key)->first();
        if ($inserted && $ent) {
            Audit::log($actorId, 'covers.granted', 'user_cover', (string) $ent->id, [], [
                'user_id' => $userId, 'cover_id' => $coverId, 'source' => $source, 'expires_at' => $expiresAt?->toIso8601String(),
            ], $reason, ['automatic' => $actorId === null]);
            try {
                if ($source === 'admin' || $source === 'tournament' || $source === 'reward') {
                    self::emit('covers.granted', $userId, ['cover' => $cover->name, 'reason' => (string) $reason,
                        'entity_type' => 'cover', 'entity_id' => (string) $coverId], "cover-grant:{$ent->id}");
                } elseif ($source !== 'purchase' && $source !== 'demo' && Settings::get('covers.notify_unlocks', true)) {
                    self::emit('covers.unlocked', $userId, ['cover' => $cover->name, 'source' => (string) ($reason ?: 'Unlocked'),
                        'entity_type' => 'cover', 'entity_id' => (string) $coverId], "cover-unlock:{$ent->id}");
                }
            } catch (Throwable $e) {
                Log::warning('covers: grant notify failed', ['e' => $e->getMessage()]);
            }
        }

        return ['entitlement' => $ent, 'created' => (bool) $inserted];
    }

    /** Claim a free-to-claim limited cover or an eligible-but-ungranted unlock. */
    public static function claim(User $user, int $coverId): UserCover
    {
        $ctx = self::context($user);
        $c = Cover::find($coverId);
        if (! $c || ! self::visibleTo($c, $ctx)) {
            throw new CoverError('Cover not found', 404, 'not_found');
        }
        $owners = self::ownerCounts([(int) $c->id]);
        $acc = self::access($c, $ctx, null, $owners[$c->id] ?? 0);
        if ($acc['owned']) {
            throw new CoverError('You already own this cover', 409, 'already_owned');
        }
        if (! $acc['canClaim']) {
            throw new CoverError($acc['lockReason'] ?: 'This cover cannot be claimed', 422, $acc['lockCode'] ?: 'locked');
        }

        return DB::transaction(function () use ($c, $user) {
            $locked = Cover::whereKey($c->id)->lockForUpdate()->first();
            if ($locked->edition_limit && (self::ownerCounts([(int) $c->id])[$c->id] ?? 0) >= $locked->edition_limit) {
                throw new CoverError('Sold out', 409, 'sold_out');
            }
            $source = $c->unlock_type === 'limited' ? 'limited' : $c->unlock_type;
            $key = $c->unlock_type === 'limited' ? "claim:{$user->id}:{$c->id}" : "auto:{$user->id}:{$c->id}";
            $res = self::grant((int) $user->id, (int) $c->id, $source, $c->unlock_type === 'limited' ? 'Limited edition claimed' : 'Unlocked', null, null, $key);
            if (! $res['entitlement'] || $res['entitlement']->revoked_at) {
                throw new CoverError('This cover was removed from your collection and cannot be claimed again', 409, 'revoked');
            }

            return $res['entitlement'];
        });
    }

    // ------------------------------------------------------------------ purchase / refund

    /**
     * BAC purchase. Server-side price + eligibility, atomic debit + entitlement + receipt, idempotent per key.
     *
     * @return array{purchase: CoverPurchase, duplicate: bool}
     */
    public static function purchase(User $user, int $coverId, string $clientKey, ?float $expectedPrice = null): array
    {
        if (! preg_match('/^[A-Za-z0-9._:-]{8,100}$/', $clientKey)) {
            throw new CoverError('A valid Idempotency-Key header is required', 422, 'idempotency_key');
        }
        $uid = (int) $user->id;
        $key = "cover-purchase:{$uid}:{$clientKey}";
        $dup = function () use ($key, $coverId): ?array {
            $p = CoverPurchase::where('idempotency_key', $key)->first();
            if (! $p) {
                return null;
            }
            if ((int) $p->cover_id !== $coverId) {
                throw new CoverError('This Idempotency-Key was already used for another purchase', 409, 'idempotency_conflict');
            }

            return ['purchase' => $p, 'duplicate' => true];
        };
        if ($hit = $dup()) {
            return $hit;
        }

        $result = DB::transaction(function () use ($uid, $coverId, $key, $dup, $expectedPrice) {
            $u = User::whereKey($uid)->lockForUpdate()->first();
            if ($hit = $dup()) { // a concurrent request with the same key committed while we waited for the lock
                return $hit;
            }
            $c = Cover::whereKey($coverId)->lockForUpdate()->first();
            $ctx = self::context($u);
            if (! $c || ! self::visibleTo($c, $ctx)) {
                throw new CoverError('Cover not found', 404, 'not_found');
            }
            if ($c->unlock_type !== 'bac') {
                throw new CoverError('This cover is not sold for BAC', 422, 'not_for_sale');
            }
            $owners = self::ownerCounts([(int) $c->id]);
            $acc = self::access($c, $ctx, null, $owners[$c->id] ?? 0);
            if ($acc['owned']) {
                throw new CoverError('You already own this cover — no charge was made', 409, 'already_owned');
            }
            if (! $acc['canPurchase']) {
                throw new CoverError($acc['lockReason'] ?: 'Not available', 422, $acc['lockCode'] ?: 'locked');
            }
            $limit = (int) Settings::get('covers.daily_purchase_limit', 20);
            if ($limit > 0 && CoverPurchase::where('user_id', $uid)->where('created_at', '>=', now()->startOfDay())->count() >= $limit) {
                throw new CoverError('Daily cover purchase limit reached. Try again tomorrow.', 429, 'daily_limit');
            }
            $price = self::priceOf($c);
            $final = $price['final'];
            if ($expectedPrice !== null && abs($expectedPrice - $final) > 0.001) {
                throw new CoverError('The price changed to '.self::fmt($final).' BAC. Review and confirm again.', 409, 'price_changed');
            }
            $before = round((float) $u->balance, 2);
            if ($before + 0.0001 < $final) {
                throw new CoverError('Insufficient balance: you need '.self::fmt($final).' BAC and have '.self::fmt($before).' BAC', 402, 'insufficient');
            }
            $receipt = 'CV-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
            $ledgerId = null;
            $bhId = null;
            $after = $before;
            if ($final > 0) {
                $after = round($before - $final, 2);
                $u->balance = $after;
                $u->save();
                $ledger = Ledger::transfer(Ledger::userWallet($uid), 'platform:fees', $final, $uid, 'cover_purchase', (string) $c->id, $key);
                $ledgerId = $ledger->id;
                $bh = BalanceHistory::create([
                    'user_id' => $uid, 'amount' => -$final, 'type' => 'withdraw',
                    'balance_before' => $before, 'balance_after' => $after,
                    'detail' => ['reason' => 'cover_purchase', 'kind' => 'cover_purchase', 'note' => 'Cover: '.$c->name,
                        'coverId' => (string) $c->id, 'receipt' => $receipt],
                ]);
                $bhId = $bh->id;
            }
            $p = CoverPurchase::create([
                'receipt_no' => $receipt, 'user_id' => $uid, 'cover_id' => $c->id, 'cover_name' => $c->name,
                'list_price' => $price['list'], 'discount_amount' => round($price['list'] - $final, 2), 'price_paid' => $final,
                'discount' => $price['discount'], 'balance_before' => $before, 'balance_after' => $after,
                'ledger_entry_id' => $ledgerId, 'balance_history_id' => $bhId, 'idempotency_key' => $key, 'status' => 'paid',
            ]);
            $ent = self::grant($uid, (int) $c->id, 'purchase', 'Purchased ('.$receipt.')', null, null, "purchase:{$p->id}");
            if ($ent['entitlement']) {
                $ent['entitlement']->purchase_id = $p->id;
                $ent['entitlement']->save();
            }
            Audit::log($uid, 'covers.purchased', 'cover_purchase', (string) $p->id, ['balance' => $before], ['balance' => $after, 'price' => $final], null,
                ['cover_id' => $c->id, 'receipt' => $receipt, 'list' => $price['list']]);
            self::emit('covers.purchased', $uid, [
                'cover' => $c->name, 'amount' => self::fmt($final).' BAC', 'receipt' => $receipt, 'time' => now()->toDayDateTimeString(),
                'entity_type' => 'cover_purchase', 'entity_id' => (string) $p->id,
            ], "cover-purchase:{$p->id}");

            return ['purchase' => $p, 'duplicate' => false];
        });

        return $result;
    }

    /** Admin refund: credit back through the ledger (new rows), mark receipt refunded, revoke the entitlement. */
    public static function refund(int $purchaseId, string $reason, int $actorId, bool $override = false): CoverPurchase
    {
        return DB::transaction(function () use ($purchaseId, $reason, $actorId, $override) {
            $p = CoverPurchase::whereKey($purchaseId)->lockForUpdate()->first();
            if (! $p) {
                throw new CoverError('Purchase not found', 404, 'not_found');
            }
            if ($p->status !== 'paid') {
                throw new CoverError('This purchase was already refunded', 409, 'already_refunded');
            }
            $window = (int) Settings::get('covers.refund_window_hours', 72);
            if (! $override && $window > 0 && $p->created_at->copy()->addHours($window)->isPast()) {
                throw new CoverError("Outside the {$window}h refund window — tick “override” with a reason to refund anyway", 422, 'window');
            }
            $u = User::whereKey($p->user_id)->lockForUpdate()->first();
            $refundLedger = null;
            $amount = round((float) $p->price_paid, 2);
            if ($amount > 0 && ! $p->is_demo) {
                $before = round((float) $u->balance, 2);
                $u->balance = round($before + $amount, 2);
                $u->save();
                $refundLedger = Ledger::transfer('platform:fees', Ledger::userWallet($u->id), $amount, (int) $u->id, 'cover_refund', (string) $p->id, "cover-refund:{$p->id}")->id;
                BalanceHistory::create([
                    'user_id' => $u->id, 'amount' => $amount, 'type' => 'deposit', 'balance_before' => $before, 'balance_after' => $u->balance,
                    'detail' => ['reason' => 'cover_refund', 'note' => 'Refund - Cover: '.$p->cover_name, 'receipt' => $p->receipt_no, 'coverId' => (string) $p->cover_id],
                ]);
            }
            $p->status = 'refunded';
            $p->refunded_at = now();
            $p->refunded_by = $actorId;
            $p->refund_reason = Str::limit($reason, 290, '');
            $p->refund_ledger_entry_id = $refundLedger;
            $p->save();
            foreach (UserCover::where('purchase_id', $p->id)->whereNull('revoked_at')->get() as $ent) {
                self::revokeRow($ent, 'Refunded: '.$reason, $actorId, false);
            }
            Audit::log($actorId, 'covers.refunded', 'cover_purchase', (string) $p->id, ['status' => 'paid'], ['status' => 'refunded', 'amount' => $amount], $reason,
                ['user_id' => $p->user_id, 'override' => $override]);
            self::emit('covers.refunded', (int) $p->user_id, ['cover' => $p->cover_name, 'amount' => self::fmt($amount).' BAC', 'receipt' => $p->receipt_no,
                'reason' => $reason, 'entity_type' => 'cover_purchase', 'entity_id' => (string) $p->id], "cover-refund:{$p->id}");

            return $p;
        });
    }

    public static function revoke(int $entitlementId, string $reason, ?int $actorId): UserCover
    {
        return DB::transaction(function () use ($entitlementId, $reason, $actorId) {
            $ent = UserCover::whereKey($entitlementId)->lockForUpdate()->first();
            if (! $ent) {
                throw new CoverError('Entitlement not found', 404, 'not_found');
            }
            if ($ent->revoked_at) {
                throw new CoverError('Already revoked', 409, 'already_revoked');
            }
            self::revokeRow($ent, $reason, $actorId, true);

            return $ent;
        });
    }

    private static function revokeRow(UserCover $ent, string $reason, ?int $actorId, bool $notify): void
    {
        $ent->revoked_at = now();
        $ent->revoked_by = $actorId;
        $ent->revoke_reason = Str::limit($reason, 290, '');
        $ent->save();
        Audit::log($actorId, 'covers.revoked', 'user_cover', (string) $ent->id, ['revoked' => false], ['revoked' => true],
            $reason, ['user_id' => $ent->user_id, 'cover_id' => $ent->cover_id, 'source' => $ent->source]);
        self::refreshMirror((int) $ent->user_id);
        if ($notify) {
            $name = (string) Cover::whereKey($ent->cover_id)->value('name');
            self::emit('covers.revoked', (int) $ent->user_id, ['cover' => $name, 'reason' => $reason,
                'entity_type' => 'cover', 'entity_id' => (string) $ent->cover_id], "cover-revoke:{$ent->id}");
        }
    }

    // ------------------------------------------------------------------ selection

    public static function defaultCover(): ?Cover
    {
        return Cover::where('is_default', true)->whereNull('archived_at')->orderBy('id')->first();
    }

    /** What a profile shows: selected cover/upload if still allowed, else the default, else null (brand gradient). */
    public static function resolve(int $userId): array
    {
        $sel = UserCoverSelection::where('user_id', $userId)->first();
        $crop = self::cleanCrop($sel?->crop);
        if ($sel && self::enabled()) {
            if ($sel->upload_id) {
                $up = CoverUpload::find($sel->upload_id);
                if ($up && $up->user_id === $userId && self::uploadDisplayable($up)) {
                    return self::shape('upload', (string) $up->id, 'Custom cover', $up->type, $up->public_path, $up->public_static_path, $up->public_thumb_path, $crop);
                }
            } elseif ($sel->cover_id) {
                $c = Cover::find($sel->cover_id);
                $user = User::find($userId);
                if ($c && $user) {
                    $ctx = self::context($user);
                    if (self::access($c, $ctx)['owned']) {
                        return self::shape('cover', (string) $c->id, $c->name, $c->type, $c->image_path, $c->static_path, $c->thumb_path, $crop);
                    }
                }
            }
        }
        $def = self::enabled() ? self::defaultCover() : null;
        if ($def) {
            return self::shape('default', (string) $def->id, $def->name, $def->type, $def->image_path, $def->static_path, $def->thumb_path, self::cleanCrop(null));
        }

        return ['kind' => 'none', 'id' => null, 'name' => null, 'type' => 'static', 'url' => null, 'staticUrl' => null, 'thumbUrl' => null, 'crop' => self::cleanCrop(null)];
    }

    private static function shape(string $kind, string $id, string $name, string $type, ?string $img, ?string $static, ?string $thumb, array $crop): array
    {
        return ['kind' => $kind, 'id' => $id, 'name' => $name, 'type' => $type,
            'url' => self::url($img), 'staticUrl' => self::url($static ?: $img), 'thumbUrl' => self::url($thumb ?: $static ?: $img), 'crop' => $crop];
    }

    public static function uploadDisplayable(CoverUpload $up): bool
    {
        if (! $up->public_path) {
            return false;
        }
        if ($up->status === 'approved') {
            return true;
        }
        if ($up->status === 'reported') {
            $hide = (int) Settings::get('covers.auto_hide_reports', 5);

            return ! ($hide > 0 && $up->report_count >= $hide);
        }

        return false;
    }

    /** Keep legacy users.cover_url (APK / old clients) in sync with what the profile shows. */
    public static function refreshMirror(int $userId): void
    {
        try {
            $r = self::resolve($userId);
            DB::table('users')->where('id', $userId)->update(['cover_url' => (string) ($r['kind'] === 'none' ? '' : ($r['staticUrl'] ?? ''))]);
        } catch (Throwable $e) {
            Log::warning('covers: mirror failed', ['e' => $e->getMessage()]);
        }
    }

    /**
     * Save the selection. $coverId / $uploadId null => reset to default. Previous selection goes into history.
     */
    public static function select(User $user, ?int $coverId, ?int $uploadId, mixed $crop): UserCoverSelection
    {
        $uid = (int) $user->id;
        $crop = self::cleanCrop($crop);
        if ($coverId) {
            $c = Cover::find($coverId);
            $ctx = self::context($user);
            if (! $c) {
                throw new CoverError('Cover not found', 404, 'not_found');
            }
            if (! self::access($c, $ctx)['owned']) {
                throw new CoverError('You do not own this cover yet', 403, 'not_owned');
            }
            if ($c->archived_at && ! isset($ctx['ents'][$c->id])) {
                throw new CoverError('This cover is no longer available', 422, 'archived');
            }
        }
        if ($uploadId) {
            $up = CoverUpload::find($uploadId);
            if (! $up || (int) $up->user_id !== $uid) {
                throw new CoverError('Upload not found', 404, 'not_found');
            }
            if (! self::uploadDisplayable($up)) {
                throw new CoverError('This upload is not approved yet — your current cover stays until it is', 422, 'not_approved');
            }
        }

        $sel = DB::transaction(function () use ($uid, $coverId, $uploadId, $crop) {
            $sel = UserCoverSelection::where('user_id', $uid)->lockForUpdate()->first() ?? new UserCoverSelection(['user_id' => $uid, 'history' => []]);
            $before = ['coverId' => $sel->cover_id, 'uploadId' => $sel->upload_id, 'crop' => $sel->crop];
            $same = (int) $sel->cover_id === (int) $coverId && (int) $sel->upload_id === (int) $uploadId;
            if (! $same && ($sel->cover_id || $sel->upload_id)) {
                $hist = array_values(array_filter((array) ($sel->history ?? []), fn ($h) => ! (
                    ((int) ($h['coverId'] ?? 0) === (int) $sel->cover_id && $sel->cover_id) || ((int) ($h['uploadId'] ?? 0) === (int) $sel->upload_id && $sel->upload_id))));
                array_unshift($hist, ['coverId' => $sel->cover_id ? (string) $sel->cover_id : null, 'uploadId' => $sel->upload_id ? (string) $sel->upload_id : null,
                    'crop' => self::cleanCrop($sel->crop), 'at' => now()->toIso8601String()]);
                $sel->history = array_slice($hist, 0, max(1, (int) Settings::get('covers.history_size', 8)));
            }
            $sel->cover_id = $coverId ?: null;
            $sel->upload_id = $uploadId ?: null;
            $sel->crop = $crop;
            $sel->save();
            Audit::log($uid, 'covers.selected', 'user_cover_selection', (string) $sel->id, $before,
                ['coverId' => $sel->cover_id, 'uploadId' => $sel->upload_id, 'crop' => $crop]);

            return $sel;
        });
        self::refreshMirror($uid);

        return $sel;
    }

    // ------------------------------------------------------------------ uploads

    public static function uploadRules(bool $admin = false): array
    {
        $s = self::settings();
        if ($admin) {
            return ['formats' => ['jpeg', 'png', 'webp', 'gif'], 'max_bytes' => 15 << 20, 'min_width' => 600, 'min_height' => 150,
                'max_width' => 8000, 'max_height' => 8000, 'allow_animated' => true, 'max_frames' => (int) $s['animated_max_frames'],
                'max_duration_ms' => (int) $s['animated_max_seconds'] * 1000, 'max_animated_bytes' => (int) $s['animated_max_kb'] * 1024];
        }

        return [
            'formats' => (array) $s['upload_formats'],
            'max_bytes' => max((int) $s['upload_max_kb'], ! empty($s['animated_upload_enabled']) ? (int) $s['animated_max_kb'] : 0) * 1024,
            'min_width' => (int) $s['upload_min_width'], 'min_height' => (int) $s['upload_min_height'],
            'max_width' => (int) $s['upload_max_width'], 'max_height' => (int) $s['upload_max_height'],
            'allow_animated' => (bool) $s['animated_upload_enabled'],
            'max_frames' => (int) $s['animated_max_frames'], 'max_duration_ms' => (int) $s['animated_max_seconds'] * 1000,
            'max_animated_bytes' => (int) $s['animated_max_kb'] * 1024,
        ];
    }

    /**
     * Validate + process an image into $dir: full, static, thumb. Returns the stored file names + metadata.
     * Static: re-encoded WebP (metadata stripped). Animated GIF: sanitised GIF + WebP first frame + WebP thumb.
     */
    public static function processImage(string $src, string $dir, string $base, array $rules): array
    {
        $info = Media::inspect($src, $rules);
        $s = self::settings();
        if (! $info['animated'] && (int) $info['bytes'] > (int) $s['upload_max_kb'] * 1024 && ($rules['max_bytes'] ?? 0) < (15 << 20)) {
            throw new RuntimeException('File is too large (max '.Media::humanBytes((int) $s['upload_max_kb'] * 1024).')');
        }
        $opts = ['max_width' => (int) $s['output_max_width'], 'max_height' => 2400, 'quality' => (int) $s['webp_quality'], 'target_bytes' => (int) $s['target_kb'] * 1024];
        $thumbOpts = ['max_width' => (int) $s['thumb_width'], 'max_height' => 1200, 'quality' => 72, 'target_bytes' => 40 * 1024];
        $out = ['type' => $info['animated'] ? 'animated' : 'static', 'sha256' => $info['sha256'], 'mime' => $info['mime'], 'originalBytes' => $info['bytes'],
            'frames' => $info['frames'], 'durationMs' => $info['duration_ms']];
        if ($info['animated']) {
            $g = Media::sanitizeGif($src, "{$dir}/{$base}.gif");
            $st = Media::encodeWebp($src, "{$dir}/{$base}-static.webp", $opts);
            Media::encodeWebp($src, "{$dir}/{$base}-thumb.webp", $thumbOpts);
            if (Media::hasScriptPayload("{$dir}/{$base}.gif")) {
                @unlink("{$dir}/{$base}.gif");
                throw new RuntimeException('File contains embedded code and was blocked');
            }
            $out += ['full' => "{$base}.gif", 'static' => "{$base}-static.webp", 'thumb' => "{$base}-thumb.webp",
                'width' => $g['width'], 'height' => $g['height'], 'bytes' => $g['bytes'], 'staticBytes' => $st['bytes']];
        } else {
            $full = Media::encodeWebp($src, "{$dir}/{$base}.webp", $opts);
            Media::encodeWebp($src, "{$dir}/{$base}-thumb.webp", $thumbOpts);
            $out += ['full' => "{$base}.webp", 'static' => "{$base}.webp", 'thumb' => "{$base}-thumb.webp",
                'width' => $full['width'], 'height' => $full['height'], 'bytes' => $full['bytes']];
        }

        return $out;
    }

    public static function upload(User $user, UploadedFile $file, mixed $crop, bool $apply): CoverUpload
    {
        $s = self::settings();
        if (empty($s['custom_upload_enabled'])) {
            throw new CoverError('Custom cover uploads are turned off', 403, 'uploads_off');
        }
        if (! $file->isValid()) {
            throw new CoverError(UploadStorage::uploadErrorMessage($file), 422, 'upload_error');
        }
        $uid = (int) $user->id;
        if (CoverUpload::where('user_id', $uid)->where('status', 'pending')->count() >= (int) $s['max_pending_uploads']) {
            throw new CoverError('You already have '.(int) $s['max_pending_uploads'].' cover(s) waiting for review', 429, 'pending_limit');
        }
        if (CoverUpload::where('user_id', $uid)->where('created_at', '>=', now()->subDay())->count() >= (int) $s['daily_upload_limit']) {
            throw new CoverError('Daily upload limit reached. Try again tomorrow.', 429, 'daily_limit');
        }
        $dir = self::privateDir($uid);
        $base = now()->format('YmdHis').'-'.bin2hex(random_bytes(5));
        try {
            $proc = self::processImage($file->getRealPath(), $dir, $base, self::uploadRules());
        } catch (RuntimeException $e) {
            foreach (glob($dir.'/'.$base.'*') ?: [] as $f) {
                @unlink($f);
            }
            Audit::log($uid, 'covers.upload_blocked', 'cover_upload', null, [], [], $e->getMessage(),
                ['client_name' => Str::limit((string) $file->getClientOriginalName(), 80, ''), 'size' => (int) $file->getSize()]);
            throw new CoverError($e->getMessage(), 422, 'invalid_file');
        }
        // keep the original privately until moderation (evidence/recovery); deleted on approval
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$proc['mime']] ?? 'bin';
        $origName = "{$base}-orig.{$ext}";
        @copy($file->getRealPath(), "{$dir}/{$origName}");
        $rel = "m12-covers/{$uid}/";

        $up = CoverUpload::create([
            'user_id' => $uid, 'status' => 'pending', 'type' => $proc['type'],
            'original_path' => $rel.$origName, 'processed_path' => $rel.$proc['full'], 'static_path' => $rel.$proc['static'], 'thumb_path' => $rel.$proc['thumb'],
            'original_mime' => $proc['mime'], 'original_bytes' => $proc['originalBytes'], 'width' => $proc['width'], 'height' => $proc['height'],
            'bytes' => $proc['bytes'], 'frames' => $proc['frames'], 'duration_ms' => $proc['durationMs'], 'sha256' => $proc['sha256'],
            'crop' => self::cleanCrop($crop), 'apply_on_approve' => $apply,
        ]);
        Audit::log($uid, 'covers.upload_submitted', 'cover_upload', (string) $up->id, [], ['status' => 'pending', 'type' => $up->type, 'bytes' => $up->bytes]);
        if (empty($s['require_moderation'])) {
            $up = self::moderate($up, 'approve', 'Auto-approved (moderation off)', null);
        }

        return $up;
    }

    private static function publish(CoverUpload $up): void
    {
        $dir = UploadStorage::folderDir('cover-uploads');
        $token = bin2hex(random_bytes(10));
        $map = [];
        foreach (['processed_path' => 'public_path', 'static_path' => 'public_static_path', 'thumb_path' => 'public_thumb_path'] as $from => $to) {
            $src = self::privatePath((string) $up->{$from});
            if (! $src) {
                throw new CoverError('Processed file is missing', 500, 'missing_file');
            }
            $ext = pathinfo($src, PATHINFO_EXTENSION);
            $suffix = $to === 'public_path' ? '' : ($to === 'public_static_path' ? '-s' : '-t');
            if ($to === 'public_static_path' && $up->static_path === $up->processed_path) {
                $map[$to] = $map['public_path'];

                continue;
            }
            $name = "{$up->user_id}-{$token}{$suffix}.{$ext}";
            if (! @copy($src, "{$dir}/{$name}")) {
                throw new CoverError('Could not publish the cover', 500, 'publish_failed');
            }
            $map[$to] = "cover-uploads/{$name}";
        }
        foreach ($map as $k => $v) {
            $up->{$k} = $v;
        }
    }

    private static function unpublish(CoverUpload $up): void
    {
        foreach (array_unique(array_filter([$up->public_path, $up->public_static_path, $up->public_thumb_path])) as $rel) {
            $abs = UploadStorage::resolve($rel);
            if ($abs) {
                @unlink($abs);
            }
        }
        $up->public_path = $up->public_static_path = $up->public_thumb_path = null;
    }

    /**
     * Moderation. approve (pending/rejected/reported) | reject (pending) | remove (approved/reported) | keep (reported → approved).
     */
    public static function moderate(CoverUpload $up, string $action, ?string $reason, ?int $actorId): CoverUpload
    {
        $reason = trim((string) $reason);
        $before = ['status' => $up->status];
        $prev = $up->status;
        $allowed = [
            'approve' => ['pending', 'rejected', 'reported', 'removed'],
            'reject' => ['pending'],
            'remove' => ['approved', 'reported'],
            'keep' => ['reported'],
        ];
        if (! isset($allowed[$action])) {
            throw new CoverError('Unknown action', 422, 'action');
        }
        if (! in_array($prev, $allowed[$action], true)) {
            throw new CoverError("Cannot {$action} an upload that is {$prev}", 409, 'state');
        }
        if (in_array($action, ['reject', 'remove'], true) && mb_strlen($reason) < 3) {
            throw new CoverError('A reason is required', 422, 'reason');
        }
        DB::transaction(function () use ($up, $action, $reason, $actorId, $prev) {
            if ($action === 'approve' || $action === 'keep') {
                if (! $up->public_path) {
                    self::publish($up);
                }
                $up->status = 'approved';
                $up->reason = null;
                if ($action === 'keep') {
                    CoverReport::where('upload_id', $up->id)->where('status', 'open')->update(['status' => 'dismissed', 'resolved_by' => $actorId,
                        'resolution' => Str::limit($reason ?: 'Reviewed — no violation', 290, ''), 'resolved_at' => now()]);
                    $up->report_count = 0;
                }
            } else {
                self::unpublish($up);
                $up->status = $action === 'reject' ? 'rejected' : 'removed';
                $up->reason = Str::limit($reason, 290, '');
                if ($action === 'remove') {
                    CoverReport::where('upload_id', $up->id)->where('status', 'open')->update(['status' => 'actioned', 'resolved_by' => $actorId,
                        'resolution' => Str::limit($reason, 290, ''), 'resolved_at' => now()]);
                }
            }
            $up->moderator_id = $actorId;
            $up->moderated_at = now();
            $up->save();
        });
        Audit::log($actorId, 'covers.upload_'.$action, 'cover_upload', (string) $up->id, $before, ['status' => $up->status], $reason ?: null, ['user_id' => $up->user_id]);

        $uid = (int) $up->user_id;
        if ($action === 'approve' && $prev === 'pending') {
            $orig = self::privatePath((string) $up->original_path);
            if ($orig && ! $up->is_demo) {
                @unlink($orig); // processed copy is what we keep; original only needed until review
            }
            if ($up->apply_on_approve) {
                $user = User::find($uid);
                if ($user) {
                    try {
                        self::select($user, null, (int) $up->id, $up->crop);
                    } catch (Throwable $e) {
                        Log::warning('covers: apply on approve failed', ['e' => $e->getMessage()]);
                    }
                }
            }
            self::emit('covers.upload_approved', $uid, ['upload' => '#'.$up->id, 'entity_type' => 'cover_upload', 'entity_id' => (string) $up->id], "cover-upload:{$up->id}:approved");
        } elseif ($action === 'reject' || $action === 'remove') {
            self::refreshMirror($uid);
            self::emit('covers.upload_rejected', $uid, ['upload' => '#'.$up->id, 'reason' => $reason,
                'appeal' => (string) Settings::get('covers.appeal_text', ''), 'entity_type' => 'cover_upload', 'entity_id' => (string) $up->id],
                "cover-upload:{$up->id}:{$action}");
        } else {
            self::refreshMirror($uid);
        }

        return $up->fresh();
    }

    public static function presentUpload(CoverUpload $up, bool $admin = false): array
    {
        $row = [
            'id' => (string) $up->id, 'status' => $up->status, 'type' => $up->type, 'width' => $up->width, 'height' => $up->height,
            'bytes' => $up->bytes, 'frames' => $up->frames, 'durationMs' => $up->duration_ms, 'crop' => self::cleanCrop($up->crop),
            'applyOnApprove' => $up->apply_on_approve, 'reason' => $up->reason, 'reportCount' => $up->report_count,
            'url' => self::url($up->public_path), 'staticUrl' => self::url($up->public_static_path), 'thumbUrl' => self::url($up->public_thumb_path),
            'privateThumb' => '/api/v2/covers/uploads/'.$up->id.'/image?v=thumb',
            'privateFull' => '/api/v2/covers/uploads/'.$up->id.'/image?v=full',
            'moderatedAt' => $up->moderated_at?->toIso8601String(), 'createdAt' => $up->created_at?->toIso8601String(),
            'displayable' => self::uploadDisplayable($up),
        ];
        if ($admin) {
            $row['userId'] = (string) $up->user_id;
            $row['originalMime'] = $up->original_mime;
            $row['originalBytes'] = $up->original_bytes;
            $row['sha256'] = $up->sha256;
            $row['moderatorId'] = $up->moderator_id ? (string) $up->moderator_id : null;
            $row['isDemo'] = $up->is_demo;
            $row['privateThumb'] = '/api/v3/covers/uploads/'.$up->id.'/image?v=thumb';
            $row['privateFull'] = '/api/v3/covers/uploads/'.$up->id.'/image?v=full';
        }

        return $row;
    }

    /** Report another player's custom cover. */
    public static function report(User $reporter, int $targetUserId, string $reason, string $details): CoverReport
    {
        if ((int) $reporter->id === $targetUserId) {
            throw new CoverError('You cannot report your own cover', 422, 'self');
        }
        $sel = UserCoverSelection::where('user_id', $targetUserId)->first();
        $up = $sel?->upload_id ? CoverUpload::find($sel->upload_id) : null;
        if (! $up || ! self::uploadDisplayable($up)) {
            throw new CoverError('Only custom covers can be reported', 422, 'not_custom');
        }
        if (CoverReport::where('reporter_id', $reporter->id)->where('upload_id', $up->id)->exists()) {
            throw new CoverError('You already reported this cover', 409, 'duplicate');
        }

        return DB::transaction(function () use ($reporter, $targetUserId, $reason, $details, $up) {
            $r = CoverReport::create(['reporter_id' => $reporter->id, 'target_user_id' => $targetUserId, 'upload_id' => $up->id,
                'reason' => $reason, 'details' => Str::limit($details, 490, ''), 'status' => 'open']);
            $u = CoverUpload::whereKey($up->id)->lockForUpdate()->first();
            $u->report_count = (int) $u->report_count + 1;
            if ($u->status === 'approved' && $u->report_count >= (int) Settings::get('covers.report_threshold', 1)) {
                $u->status = 'reported';
            }
            $u->save();
            Audit::log((int) $reporter->id, 'covers.reported', 'cover_upload', (string) $up->id, [], ['report_count' => $u->report_count], $reason);
            if (! self::uploadDisplayable($u)) {
                self::refreshMirror($targetUserId);
            }

            return $r;
        });
    }
}
