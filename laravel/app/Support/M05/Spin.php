<?php

namespace App\Support\M05;

use App\Models\SpinResult;
use App\Models\SpinSegment;
use App\Models\User;
use App\Models\UserEngagementState;
use App\Models\UserSpinQueue;
use App\Models\UserSpinState;
use App\Support\Audit;
use App\Support\Events;
use App\Support\M03\MissionClaimException;
use App\Support\M03\Period;
use App\Support\M03\Rewards;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Module 05 — spin wheel: lazy interval grants into a per-user queue (capped), server-decided weighted result
 * (random_int), atomic reward credit (Rewards::grant), idempotent plays, popup / snooze state.
 */
class Spin
{
    public const COLORS = ['violet', 'violet-deep', 'violet-soft', 'lavender', 'gold', 'pink', 'emerald', 'sky', 'ink'];

    public const REWARD_TYPES = ['bac', 'xp', 'coupon', 'ticket', 'spin', 'badge', 'none'];

    private static function fail(string $message, int $status, string $code, array $extra = []): never
    {
        throw new MissionClaimException($message, $status, $code, $extra);
    }

    public static function settings(): array
    {
        return Settings::module('spin');
    }

    // ------------------------------------------------------------------ segments

    /** Active wheel, in display order. */
    public static function wheel(): \Illuminate\Support\Collection
    {
        return SpinSegment::where('active', true)->orderBy('sort_order')->orderBy('id')->get();
    }

    public static function presentSegment(SpinSegment $s, int $index, int $totalWeight): array
    {
        return [
            'id' => (string) $s->id, 'index' => $index, 'label' => $s->label, 'color' => $s->color,
            'rewardType' => $s->reward_type, 'rewardAmount' => (float) $s->reward_amount, 'rewardMeta' => $s->reward_meta ?? (object) [],
            'weight' => (int) $s->weight, 'active' => (bool) $s->active, 'sortOrder' => (int) $s->sort_order,
            'probability' => $totalWeight > 0 && $s->active ? round($s->weight * 100 / $totalWeight, 2) : 0.0,
        ];
    }

    /** Reward array (Rewards format) of a segment; null for "none". */
    public static function rewardOf(SpinSegment $s): ?array
    {
        $meta = (array) ($s->reward_meta ?? []);

        return match ($s->reward_type) {
            'bac' => ['type' => 'bac', 'amount' => round((float) $s->reward_amount, 2)],
            'xp' => ['type' => 'xp', 'amount' => (int) $s->reward_amount],
            'spin' => ['type' => 'spin', 'amount' => max(1, (int) $s->reward_amount)],
            'coupon' => ['type' => 'coupon', 'amount' => 1, 'couponType' => ($meta['couponType'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent',
                'couponValue' => (float) ($meta['couponValue'] ?? $s->reward_amount), 'couponMinSpend' => (float) ($meta['couponMinSpend'] ?? 0), 'days' => (int) ($meta['days'] ?? 14)],
            'ticket' => ['type' => 'ticket', 'amount' => 1, 'maxEntryFee' => (float) ($meta['maxEntryFee'] ?? $s->reward_amount), 'gameId' => $meta['gameId'] ?? null, 'days' => (int) ($meta['days'] ?? 14)],
            'badge' => ['type' => 'badge', 'amount' => 1, 'badgeId' => (int) ($meta['badgeId'] ?? 0)],
            default => null,
        };
    }

    /** Validate admin segment input. Throws InvalidArgumentException. */
    public static function normalizeSegment(array $in, ?SpinSegment $cur = null): array
    {
        $label = trim((string) ($in['label'] ?? $cur?->label ?? ''));
        if ($label === '' || mb_strlen($label) > 60) {
            throw new InvalidArgumentException('Label is required (max 60 characters)');
        }
        $color = trim((string) ($in['color'] ?? $cur?->color ?? 'violet'));
        if (! in_array($color, self::COLORS, true) && ! preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            throw new InvalidArgumentException('Colour must be a theme colour ('.implode(', ', self::COLORS).') or #rrggbb');
        }
        $type = (string) ($in['rewardType'] ?? $cur?->reward_type ?? 'bac');
        if (! in_array($type, self::REWARD_TYPES, true)) {
            throw new InvalidArgumentException('Unknown reward type');
        }
        $amount = round((float) ($in['rewardAmount'] ?? $cur?->reward_amount ?? 0), 2);
        $weight = (int) ($in['weight'] ?? $cur?->weight ?? 1);
        if ($weight < 0 || $weight > 1000000) {
            throw new InvalidArgumentException('Weight must be between 0 and 1,000,000');
        }
        $meta = (array) ($in['rewardMeta'] ?? $cur?->reward_meta ?? []);
        $probe = new SpinSegment(['reward_type' => $type, 'reward_amount' => $amount, 'reward_meta' => $meta]);
        if ($type !== 'none') {
            $r = self::rewardOf($probe);
            Rewards::normalize([$r]); // reuses the mission reward validation (amount ranges, badge exists, coupon %)
        } else {
            $amount = 0;
        }

        return [
            'label' => $label, 'color' => $color, 'reward_type' => $type, 'reward_amount' => $amount,
            'reward_meta' => $meta ?: null, 'weight' => $weight,
            'active' => array_key_exists('active', $in) ? (bool) $in['active'] : ($cur?->active ?? true),
            'sort_order' => (int) ($in['sortOrder'] ?? $cur?->sort_order ?? 0),
        ];
    }

    // ------------------------------------------------------------------ queue

    /** Add one spin to a user's queue. Returns the queue id (null when the queue is full or the key was used). */
    public static function enqueue(int $userId, string $source, ?string $ref, ?string $key, bool $ignoreCap = false, bool $demo = false): ?int
    {
        if ($key && ($id = UserSpinQueue::where('idempotency_key', $key)->value('id'))) {
            return (int) $id;
        }
        if (! $ignoreCap) {
            $cap = max(1, (int) Settings::get('spin.queue_cap', 5));
            if (self::queuedCount($userId) >= $cap) {
                return null;
            }
        }
        $days = (int) Settings::get('spin.queue_expiry_days', 0);
        $row = [
            'user_id' => $userId, 'source' => Str::limit($source, 20, ''), 'source_ref' => $ref !== null ? Str::limit($ref, 64, '') : null,
            'granted_at' => now(), 'expires_at' => $days > 0 ? now()->addDays($days) : null, 'status' => 'queued',
            'idempotency_key' => $key ? Str::limit($key, 150, '') : null, 'is_demo' => $demo, 'created_at' => now(), 'updated_at' => now(),
        ];
        if ($key) {
            DB::table('user_spin_queue')->insertOrIgnore($row);

            return (int) UserSpinQueue::where('idempotency_key', $row['idempotency_key'])->value('id') ?: null;
        }

        return (int) DB::table('user_spin_queue')->insertGetId($row);
    }

    public static function queuedCount(int $userId): int
    {
        return UserSpinQueue::where('user_id', $userId)->where('status', 'queued')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count();
    }

    private static function lockState(int $userId): UserSpinState
    {
        DB::table('user_spin_state')->insertOrIgnore(['user_id' => $userId, 'created_at' => now(), 'updated_at' => now()]);

        return UserSpinState::where('user_id', $userId)->lockForUpdate()->firstOrFail();
    }

    /** Lazy interval grants (called on every read / play). Never throws. */
    public static function ensureGrants(int $userId): void
    {
        if (! Settings::enabled('spin')) {
            return;
        }
        try {
            DB::transaction(function () use ($userId) {
                $st = self::lockState($userId);
                UserSpinQueue::where('user_id', $userId)->where('status', 'queued')->whereNotNull('expires_at')->where('expires_at', '<=', now())
                    ->update(['status' => 'expired', 'updated_at' => now()]);
                $hours = max(1, (int) Settings::get('spin.interval_hours', 24));
                $cap = max(1, (int) Settings::get('spin.queue_cap', 5));
                if (! $st->last_grant_at) {
                    // First visit after the upgrade: honour the old "one free spin per day" (no extra spin if already spun today).
                    $legacy = UserEngagementState::where('user_id', $userId)->value('last_spin_at');
                    $st->legacy_imported_at = now();
                    if ($legacy && \Carbon\Carbon::parse($legacy)->gt(now()->subHours($hours))) {
                        $st->last_grant_at = \Carbon\Carbon::parse($legacy);
                    } else {
                        self::enqueue($userId, 'interval', null, null);
                        $st->last_grant_at = now();
                    }
                    $st->save();

                    return;
                }
                $elapsed = $st->last_grant_at->diffInSeconds(now(), false);
                $n = (int) floor($elapsed / ($hours * 3600));
                if ($n < 1) {
                    return;
                }
                $grants = (bool) Settings::get('spin.accumulate_offline', false) ? $n : 1;
                $room = max(0, $cap - self::queuedCount($userId));
                for ($i = 0; $i < min($grants, $room); $i++) {
                    self::enqueue($userId, 'interval', null, null, true);
                }
                $st->last_grant_at = $st->last_grant_at->copy()->addHours($n * $hours);
                $st->save();
            });
        } catch (Throwable $e) {
            report($e);
        }
    }

    // ------------------------------------------------------------------ player state

    public static function state(User $u, int $historyLimit = 10): array
    {
        $s = self::settings();
        $enabled = Settings::enabled('spin');
        if ($enabled) {
            self::ensureGrants((int) $u->id);
        }
        $st = UserSpinState::where('user_id', $u->id)->first();
        $queued = UserSpinQueue::where('user_id', $u->id)->where('status', 'queued')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->orderBy('granted_at')->orderBy('id')->get();
        $hours = max(1, (int) ($s['interval_hours'] ?? 24));
        $next = $st?->last_grant_at ? $st->last_grant_at->copy()->addHours($hours) : now();
        $newest = $queued->max('granted_at');
        $snoozed = $st?->snoozed_until && $st->snoozed_until->isFuture();
        $fresh = $newest && (! $st?->popup_dismissed_at || \Carbon\Carbon::parse($newest)->gt($st->popup_dismissed_at));
        $wheel = self::wheel();
        $total = (int) $wheel->sum('weight');

        return [
            'enabled' => $enabled,
            'serverTime' => now()->toIso8601String(),
            'queue' => [
                'count' => $queued->count(), 'cap' => (int) ($s['queue_cap'] ?? 5),
                'items' => $queued->take(20)->map(fn ($q) => ['id' => (string) $q->id, 'source' => $q->source, 'grantedAt' => $q->granted_at?->toIso8601String(), 'expiresAt' => $q->expires_at?->toIso8601String()])->values(),
            ],
            'intervalHours' => $hours,
            'nextGrantAt' => $next->toIso8601String(),
            'shouldPopup' => $enabled && (bool) ($s['auto_popup'] ?? true) && $queued->count() > 0 && ! $snoozed && $fresh && $wheel->count() > 0,
            'snoozedUntil' => $snoozed ? $st->snoozed_until->toIso8601String() : null,
            'animation' => ['durationMs' => (int) ($s['animation_ms'] ?? 4200), 'easing' => (string) ($s['easing'] ?? 'smooth'), 'turns' => (int) ($s['turns'] ?? 6), 'tickSound' => (bool) ($s['tick_sound'] ?? true)],
            'segments' => $wheel->values()->map(fn ($seg, $i) => self::presentSegment($seg, $i, $total))->all(),
            'history' => self::history((int) $u->id, $historyLimit),
        ];
    }

    public static function history(int $userId, int $limit = 10): array
    {
        return SpinResult::where('user_id', $userId)->orderByDesc('id')->limit($limit)->get()->map(fn ($r) => [
            'id' => (string) $r->id, 'label' => $r->segment['label'] ?? $r->reward_label, 'rewardType' => $r->reward_type,
            'rewardAmount' => (float) $r->reward_amount, 'rewardLabel' => $r->reward_label, 'color' => $r->segment['color'] ?? 'violet',
            'createdAt' => $r->created_at?->toIso8601String(),
        ])->all();
    }

    public static function snooze(User $u): array
    {
        $hours = (int) Settings::get('spin.snooze_hours', 0);
        DB::transaction(function () use ($u, $hours) {
            $st = self::lockState((int) $u->id);
            $st->popup_dismissed_at = now();
            $st->snoozed_until = $hours > 0 ? now()->addHours($hours) : Period::day()[1];
            $st->save();
        });

        return ['snoozedUntil' => UserSpinState::where('user_id', $u->id)->first()?->snoozed_until?->toIso8601String(), 'queued' => self::queuedCount((int) $u->id)];
    }

    // ------------------------------------------------------------------ play

    /** Weighted pick with a CSPRNG. $segments: list of [segment, weight]. */
    public static function pick(array $segments): ?SpinSegment
    {
        $total = 0;
        foreach ($segments as $s) {
            $total += max(0, (int) $s->weight);
        }
        if ($total <= 0) {
            return null;
        }
        $r = random_int(1, $total);
        foreach ($segments as $s) {
            $r -= max(0, (int) $s->weight);
            if ($r <= 0) {
                return $s;
            }
        }

        return null;
    }

    /**
     * Consume the oldest queued spin and pay the server-decided segment.
     * Returns the play payload; duplicate idempotency key => the same payload with duplicate=true.
     */
    public static function play(User $u, ?string $idemKey, ?string $ip, ?string $device): array
    {
        if (! Settings::enabled('spin')) {
            self::fail('The spin wheel is currently off', 403, 'disabled');
        }
        $key = $idemKey ? 'u'.$u->id.':'.Str::limit(preg_replace('/[^A-Za-z0-9_\-:.]/', '', $idemKey), 100, '') : null;
        if ($key && ($dup = SpinResult::where('idempotency_key', $key)->first())) {
            return self::presentPlay($dup, true);
        }
        self::ensureGrants((int) $u->id);

        $result = DB::transaction(function () use ($u, $key, $ip, $device) {
            self::lockState((int) $u->id);  // serialises this player's spins
            if ($key && ($dup = SpinResult::where('idempotency_key', $key)->first())) {
                return [$dup, true];
            }
            $q = UserSpinQueue::where('user_id', $u->id)->where('status', 'queued')
                ->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->orderBy('granted_at')->orderBy('id')->lockForUpdate()->first();
            if (! $q) {
                $st = UserSpinState::where('user_id', $u->id)->first();
                $next = $st?->last_grant_at?->copy()->addHours(max(1, (int) Settings::get('spin.interval_hours', 24)));
                self::fail('No spins left. Next free spin soon.', 409, 'no_spins', ['nextGrantAt' => $next?->toIso8601String(), 'serverTime' => now()->toIso8601String()]);
            }
            $wheel = self::wheel()->values();
            $eligible = [];
            foreach ($wheel as $seg) {
                if ((int) $seg->weight <= 0) {
                    continue;
                }
                $r = self::rewardOf($seg);
                if ($r && Rewards::budgetProblem('spin', [$r])) {
                    continue; // out of budget for this window -> skipped
                }
                $eligible[] = $seg;
            }
            $seg = self::pick($eligible);
            if (! $seg) {
                self::fail('Spin rewards are paused right now. Your spin is saved — try again later.', 503, 'budget_exhausted');
            }
            $reward = self::rewardOf($seg);
            if ($reward && ($problem = Rewards::reserve('spin', [$reward]))) {
                self::fail('Spin rewards are paused right now. Your spin is saved — try again later.', 503, 'budget_exhausted', ['budget' => $problem]);
            }
            $index = (int) $wheel->search(fn ($s) => $s->id === $seg->id);
            $res = SpinResult::create([
                'user_id' => $u->id, 'queue_id' => $q->id, 'segment_id' => $seg->id, 'segment_index' => $index,
                'segment' => ['label' => $seg->label, 'color' => $seg->color, 'rewardType' => $seg->reward_type, 'rewardAmount' => (float) $seg->reward_amount, 'weight' => (int) $seg->weight],
                'wheel' => $wheel->pluck('id')->all(),
                'reward_type' => $seg->reward_type, 'reward_amount' => $reward ? (float) $reward['amount'] : 0,
                'reward_label' => $reward ? Rewards::label($reward) : $seg->label,
                'idempotency_key' => $key, 'ip' => $ip ? Str::limit($ip, 64, '') : null, 'device_hash' => $device, 'is_demo' => (bool) $q->is_demo,
            ]);
            $q->status = 'used';
            $q->used_at = now();
            $q->result_id = $res->id;
            $q->save();
            if ($reward) {
                $g = Rewards::grant((int) $u->id, $reward, "spin:{$res->id}", ['source' => 'spin', 'ref' => (string) $res->id, 'title' => $seg->label, 'demo' => (bool) $q->is_demo]);
                $res->reward_amount = (float) $g['amount'];
                $res->reward_label = $g['label'];
                $res->reward_ref = $g['ref'] ? Str::limit((string) $g['ref'], 64, '') : null;
                $res->save();
                Events::emit('spin.reward_credited', (int) $u->id, ['reward' => $g['label'], 'entity_type' => 'spin_result', 'entity_id' => (string) $res->id], "spin:{$res->id}:credited");
            }
            // Legacy column (old daily spin) kept in step for any reader of user_engagement_state.
            UserEngagementState::where('user_id', $u->id)->update(['last_spin_at' => now()]);
            Audit::log((int) $u->id, 'spin.played', 'spin_result', (string) $res->id, [], ['segment' => $seg->label, 'reward' => $res->reward_label, 'queueId' => $q->id], null, ['userId' => $u->id]);

            return [$res, false];
        });

        return self::presentPlay($result[0], $result[1]);
    }

    public static function presentPlay(SpinResult $r, bool $duplicate): array
    {
        return [
            'resultId' => (string) $r->id,
            'duplicate' => $duplicate,
            'segmentIndex' => (int) $r->segment_index,
            'segmentId' => (string) $r->segment_id,
            'wheel' => array_map('strval', (array) $r->wheel),
            'segment' => $r->segment,
            'reward' => ['type' => $r->reward_type, 'amount' => (float) $r->reward_amount, 'label' => $r->reward_label],
            'queued' => self::queuedCount((int) $r->user_id),
            'balanceAfter' => (float) User::whereKey($r->user_id)->value('balance'),
            'createdAt' => $r->created_at?->toIso8601String(),
        ];
    }
}
