<?php

namespace App\Support\M03;

use App\Models\EngagementMission;
use App\Models\FraudHold;
use App\Models\MissionClaim;
use App\Models\User;
use App\Models\UserEngagementProgress;
use App\Support\Audit;
use App\Support\Events;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Module 03 — mission engine: progress (computed on read), claim (limits, cooldown, conditions, budgets, risk hold,
 * idempotency, row locks), admin review (approve / reject). Rewards are paid by Rewards::grantAll().
 */
class Missions
{
    public const CATEGORIES = ['daily', 'weekly', 'milestone'];

    /** Thrown for a refused claim; $status = HTTP status, $code = machine code, $extra = extra payload. */
    public static function fail(string $message, int $status, string $code, array $extra = []): never
    {
        throw new MissionClaimException($message, $status, $code, $extra);
    }

    /** Rewards of a mission (falls back to the legacy reward_bac column). */
    public static function rewardsOf(EngagementMission $m): array
    {
        $r = is_array($m->rewards) ? $m->rewards : [];
        if ($r === [] && (float) $m->reward_bac > 0) {
            $r = [['type' => 'bac', 'amount' => round((float) $m->reward_bac, 2)]];
        }

        return $r;
    }

    public static function live(): \Illuminate\Database\Eloquent\Builder
    {
        return EngagementMission::query()->where('active', true)->whereNull('paused_at')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderBy('sort_order')->orderBy('id');
    }

    public static function deviceHash(Request $r): string
    {
        $dev = preg_replace('/[^A-Za-z0-9_\-:.]/', '', (string) $r->header('X-Device-Id', ''));
        if ($dev !== '' && strlen($dev) >= 8) {
            return substr(hash('sha256', 'dev|'.$dev), 0, 64);
        }

        // No real device id (e.g. the legacy APK): IP+UA fallback, marked with an "ipua" prefix so the risk rules know it
        // is only an IP signal (every APK shares one UA, so this is NOT a device) — see risk().
        return 'ipua'.substr(hash('sha256', 'ipua|'.$r->ip().'|'.$r->userAgent()), 0, 60);
    }

    // ------------------------------------------------------------------ state

    /**
     * Full state of one mission for a user (progress computed from source data). Optionally syncs the legacy
     * progress row (used by GET /engagement/home and the Flutter app) and fires missions.completed once.
     */
    /**
     * Module 13 (N+1 fix): per-request prefetch of a user's claims + progress rows for a list of missions, used by
     * state() instead of 5 queries per mission. Only list endpoints prime; claim()/approve() never do, so writes always
     * read fresh rows. Call unprime() after the loop.
     *
     * @var array{uid?:int,ids?:array<int,bool>,claims?:\Illuminate\Support\Collection,progress?:\Illuminate\Support\Collection}
     */
    private static array $prime = [];

    public static function prime(User $u, iterable $missions): void
    {
        $ids = [];
        foreach ($missions as $m) {
            $ids[(int) $m->id] = true;
        }
        if (! $ids) {
            self::$prime = [];

            return;
        }
        $claims = MissionClaim::where('user_id', $u->id)->whereIn('mission_id', array_keys($ids))->orderBy('seq')
            ->get(['id', 'mission_id', 'period_key', 'seq', 'status', 'hold_reason', 'review_reason', 'created_at']);
        $progress = UserEngagementProgress::where('user_id', $u->id)->whereIn('mission_id', array_keys($ids))->get();
        self::$prime = [
            'uid' => (int) $u->id,
            'ids' => $ids,
            'claims' => $claims->groupBy(fn ($c) => (int) $c->mission_id),
            'progress' => $progress->keyBy(fn ($p) => (int) $p->mission_id.'|'.$p->period_key),
        ];
    }

    public static function unprime(): void
    {
        self::$prime = [];
    }

    private static function primed(User $u, EngagementMission $m): bool
    {
        return isset(self::$prime['uid'], self::$prime['ids'][(int) $m->id]) && self::$prime['uid'] === (int) $u->id;
    }

    public static function state(User $u, EngagementMission $m, bool $sync = true): array
    {
        $category = in_array($m->category, self::CATEGORIES, true) ? $m->category : 'milestone';
        [$start, $end, $periodKey] = Period::forCategory($category);
        $goal = (string) $m->goal_type;
        $target = max(1, (int) $m->target);
        $windowed = (bool) (Goals::TYPES[$goal][2] ?? true);
        $value = Goals::value($u, $goal, $windowed ? $start : null, $windowed ? $end : null, (array) ($m->goal_params ?? []));

        $primed = self::primed($u, $m);
        $allClaims = $primed ? (self::$prime['claims'][(int) $m->id] ?? collect()) : null;
        $claims = $primed
            ? $allClaims->filter(fn ($c) => (string) $c->period_key === (string) $periodKey)->values()
            : MissionClaim::where('user_id', $u->id)->where('mission_id', $m->id)->where('period_key', $periodKey)
                ->orderBy('seq')->get(['id', 'seq', 'status', 'hold_reason', 'review_reason', 'created_at']);
        $claimsInPeriod = $claims->count();
        $repeatable = (bool) $m->repeatable;
        $completions = $repeatable ? intdiv($value, $target) : ($value >= $target ? 1 : 0);
        $available = max(0, $completions - $claimsInPeriod);
        $progressShown = $repeatable ? max(0, $value - $claimsInPeriod * $target) : $value;
        $progressShown = min($progressShown, $target);

        $last = $claims->last();
        $held = $claims->firstWhere('status', 'held');
        $rejected = $last && $last->status === 'rejected' ? $last : null;

        // Limits
        [$dStart] = Period::day();
        if ($primed) {
            $live = $allClaims->filter(fn ($c) => $c->status !== 'rejected');
            $lifetime = $live->count();
            $today = $live->filter(fn ($c) => $c->created_at && $c->created_at->gte($dStart))->count();
            $lastAt = $live->max('created_at');
        } else {
            $lifetime = MissionClaim::where('user_id', $u->id)->where('mission_id', $m->id)->where('status', '!=', 'rejected')->count();
            $today = MissionClaim::where('user_id', $u->id)->where('mission_id', $m->id)->where('created_at', '>=', $dStart)->where('status', '!=', 'rejected')->count();
            $lastAt = MissionClaim::where('user_id', $u->id)->where('mission_id', $m->id)->where('status', '!=', 'rejected')->max('created_at');
        }
        $cooldownEndsAt = null;
        if ((int) $m->cooldown_minutes > 0 && $lastAt) {
            $c = Carbon::parse($lastAt)->addMinutes((int) $m->cooldown_minutes);
            if ($c->isFuture()) {
                $cooldownEndsAt = $c;
            }
        }
        $limitHit = null;
        if ((int) $m->lifetime_claim_limit > 0 && $lifetime >= (int) $m->lifetime_claim_limit) {
            $limitHit = 'lifetime';
        } elseif ((int) $m->daily_claim_limit > 0 && $today >= (int) $m->daily_claim_limit) {
            $limitHit = 'daily';
        }
        $unmet = Goals::unmetConditions($u, (array) ($m->conditions ?? []));

        if ($available > 0) {
            $state = $unmet ? 'locked' : ($limitHit ? 'limit' : ($cooldownEndsAt ? 'cooldown' : 'claimable'));
        } elseif ($held && ! $repeatable) {
            $state = 'on_hold';
        } elseif ($claimsInPeriod > 0 && ! $repeatable) {
            $state = $rejected ? 'rejected' : 'claimed';
        } elseif ($limitHit && $claimsInPeriod > 0) {
            $state = 'limit';
        } else {
            $state = 'in_progress';
        }

        $rewards = self::rewardsOf($m);
        $out = [
            'id' => (string) $m->id,
            'title' => $m->title,
            'description' => $m->description,
            'category' => $category,
            'goalType' => $goal,
            'goalLabel' => Goals::TYPES[$goal][0] ?? $goal,
            'icon' => $m->icon,
            'target' => $target,
            'progress' => $progressShown,
            'value' => $value,
            'pct' => (int) floor(min(100, $progressShown * 100 / $target)),
            'repeatable' => $repeatable,
            'state' => $state,
            'claimable' => $state === 'claimable',
            'available' => $available,
            'claimsInPeriod' => $claimsInPeriod,
            'rewards' => Rewards::present($rewards),
            'conditions' => (array) ($m->conditions ?? []),
            'unmet' => array_map(fn ($k) => ['key' => $k, 'label' => Goals::CONDITION_LABELS[$k] ?? $k], $unmet),
            'cooldownEndsAt' => $cooldownEndsAt?->toIso8601String(),
            'limit' => ['daily' => (int) $m->daily_claim_limit, 'lifetime' => (int) $m->lifetime_claim_limit, 'usedToday' => $today, 'usedLifetime' => $lifetime, 'hit' => $limitHit],
            'hold' => $held ? ['claimId' => (string) $held->id, 'reason' => 'Under review', 'since' => $held->created_at?->toIso8601String()] : null,
            'rejection' => $rejected ? ['claimId' => (string) $rejected->id, 'reason' => $rejected->review_reason ?: 'Not approved'] : null,
            'periodKey' => $periodKey,
            'resetsAt' => $end?->toIso8601String(),
            'endsAt' => $m->ends_at?->toIso8601String(),
        ];

        if ($sync) {
            $out['progressId'] = (string) self::syncProgress($u, $m, $periodKey, $progressShown, $target, $state, $claimsInPeriod, $rewards);
        }

        return $out;
    }

    /** Keep the legacy user_engagement_progress row in step (id = legacy progressId; status in_progress|completed|claimed). */
    private static function syncProgress(User $u, EngagementMission $m, string $periodKey, int $progress, int $target, string $state, int $claims, array $rewards): int
    {
        $legacy = match ($state) {
            'claimable', 'cooldown', 'limit', 'locked' => 'completed',
            'claimed', 'on_hold', 'rejected' => 'claimed',
            default => 'in_progress',
        };
        if ($state === 'limit' && $claims > 0 && $progress < $target) {
            $legacy = 'claimed';
        }
        $p = self::primed($u, $m) ? (self::$prime['progress'][(int) $m->id.'|'.$periodKey] ?? null) : null;
        $p ??= UserEngagementProgress::firstOrCreate(
            ['user_id' => $u->id, 'mission_id' => $m->id, 'period_key' => $periodKey],
            ['progress' => $progress, 'status' => $legacy]
        );
        $dirty = false;
        if ((int) $p->progress !== $progress) {
            $p->progress = $progress;
            $dirty = true;
        }
        if ($p->status !== $legacy) {
            $p->status = $legacy;
            $dirty = true;
        }
        if ($legacy === 'completed' && ! $p->completed_at) {
            $p->completed_at = now();
            $dirty = true;
        }
        if ($dirty) {
            $p->save();
        }
        if ($state === 'claimable' && ! $p->notified && (bool) Settings::get('missions.notify_completed', true)) {
            $flipped = UserEngagementProgress::whereKey($p->id)->where('notified', false)->update(['notified' => true]);
            if ($flipped) {
                try {
                    Events::emit('missions.completed', (int) $u->id, ['mission' => $m->title, 'rewards' => Rewards::summaryText($rewards), 'entity_type' => 'mission', 'entity_id' => (string) $m->id], "mission-completed:{$p->id}");
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }

        return (int) $p->id;
    }

    /** Player overview: missions grouped by category + server time + reset times. */
    public static function overview(User $u): array
    {
        $enabled = Settings::enabled('missions');
        $live = $enabled ? self::live()->get() : collect();
        self::prime($u, $live);
        try {
            $rows = $live->map(fn ($m) => self::state($u, $m))->all();
        } finally {
            self::unprime();
        }
        [, $dEnd] = Period::day();
        [, $wEnd] = Period::week();
        $groups = [];
        foreach (self::CATEGORIES as $c) {
            $groups[$c] = array_values(array_filter($rows, fn ($r) => $r['category'] === $c));
        }

        return [
            'enabled' => $enabled,
            'serverTime' => now()->toIso8601String(),
            'timezone' => Period::tz(),
            'resets' => ['daily' => $dEnd->toIso8601String(), 'weekly' => $wEnd->toIso8601String()],
            'categories' => $groups,
            'counts' => [
                'claimable' => count(array_filter($rows, fn ($r) => $r['state'] === 'claimable')),
                'onHold' => count(array_filter($rows, fn ($r) => $r['state'] === 'on_hold')),
            ],
        ];
    }

    // ------------------------------------------------------------------ risk

    private static function publicIp(?string $ip): bool
    {
        // public AND not a shared CDN-edge / CGNAT address (App\Support\ClientIp) — IP rules only ever HOLD for review
        return \App\Support\ClientIp::usableForRisk($ip);
    }

    /** Anti-abuse rules. Returns a list of triggered flags [{rule, detail}] (empty = pay normally). */
    public static function risk(User $u, array $rewards, ?string $ip, string $device): array
    {
        $s = Settings::module('missions');
        if (! ($s['risk_enabled'] ?? true)) {
            return [];
        }
        $flags = [];
        $age = (int) ($s['risk_min_account_age_days'] ?? 0);
        if ($age > 0 && $u->created_at && $u->created_at->gt(now()->subDays($age))) {
            $flags[] = ['rule' => 'account_age', 'detail' => "Account younger than {$age} days"];
        }
        $since = now()->subMinutes(max(1, (int) ($s['risk_window_minutes'] ?? 60)));
        $ipMax = (int) ($s['risk_ip_max_users'] ?? 0);
        if ($ipMax > 0 && self::publicIp($ip)) {
            $n = MissionClaim::where('ip', $ip)->where('created_at', '>=', $since)->where('user_id', '!=', $u->id)->distinct()->count('user_id');
            if ($n + 1 > $ipMax) {
                $flags[] = ['rule' => 'same_ip', 'detail' => ($n + 1).' players claimed from one IP in the window'];
            }
        }
        $devMax = (int) ($s['risk_device_max_users'] ?? 0);
        if ($devMax > 0 && $device !== '' && ! str_starts_with($device, 'ipua')) {
            $n = MissionClaim::where('device_hash', $device)->where('created_at', '>=', $since)->where('user_id', '!=', $u->id)->distinct()->count('user_id');
            if ($n + 1 > $devMax) {
                $flags[] = ['rule' => 'same_device', 'detail' => ($n + 1).' players claimed from one device in the window'];
            }
        }
        $linkMax = (int) ($s['risk_linked_accounts_max'] ?? 0);
        if ($linkMax > 0) {
            $ips = DB::table('login_sessions')->where('user_id', $u->id)->where('created_at', '>=', now()->subDays(30))
                ->whereNotNull('ip')->distinct()->pluck('ip')->filter(fn ($i) => self::publicIp((string) $i))->values()->all();
            if ($ips) {
                $n = DB::table('login_sessions')->whereIn('ip', array_slice($ips, 0, 50))->where('user_id', '!=', $u->id)
                    ->where('created_at', '>=', now()->subDays(30))->distinct()->count('user_id');
                if ($n > $linkMax) {
                    $flags[] = ['rule' => 'linked_accounts', 'detail' => "{$n} other accounts share sign-in IPs"];
                }
            }
        }
        $bacOver = (float) ($s['risk_hold_bac_over'] ?? 0);
        if ($bacOver > 0 && Rewards::bacOf($rewards) > $bacOver) {
            $flags[] = ['rule' => 'high_value', 'detail' => 'BAC reward above '.$bacOver];
        }
        if (($s['risk_hold_open_fraud'] ?? true) && FraudHold::where('user_id', $u->id)->where('status', 'open')->where('kind', '!=', 'mission_claim')->exists()) {
            $flags[] = ['rule' => 'open_fraud_hold', 'detail' => 'Player has an open fraud hold'];
        }

        return $flags;
    }

    // ------------------------------------------------------------------ claim

    /**
     * Claim a mission reward. Returns ['claim' => MissionClaim, 'duplicate' => bool, 'balanceAfter' => ?float].
     * Throws MissionClaimException for refusals (not complete, limit, cooldown, budget, conditions...).
     */
    public static function claim(User $u, EngagementMission $m, ?string $idemKey, ?string $ip, string $device): array
    {
        if (! Settings::enabled('missions')) {
            self::fail('Missions are currently disabled', 403, 'disabled');
        }
        $key = $idemKey ? 'u'.$u->id.':'.Str::limit(preg_replace('/[^A-Za-z0-9_\-:.]/', '', $idemKey), 100, '') : null;
        if ($key && ($dup = MissionClaim::where('idempotency_key', $key)->first())) {
            return ['claim' => $dup, 'duplicate' => true, 'balanceAfter' => (float) User::whereKey($u->id)->value('balance')];
        }
        if (! $m->active || $m->paused_at || ($m->starts_at && $m->starts_at->isFuture()) || ($m->ends_at && $m->ends_at->isPast())) {
            self::fail('This mission is not available right now', 409, 'unavailable');
        }

        $result = DB::transaction(function () use ($u, $m, $key, $ip, $device) {
            $user = User::whereKey($u->id)->lockForUpdate()->firstOrFail(); // serialises this player's claims
            if ($key && ($dup = MissionClaim::where('idempotency_key', $key)->first())) {
                return ['claim' => $dup, 'duplicate' => true];
            }
            $st = self::state($user, $m, false);
            if ($st['available'] < 1) {
                if ($st['state'] === 'on_hold') {
                    self::fail('Your claim for this mission is already under review', 409, 'on_hold');
                }
                if (in_array($st['state'], ['claimed', 'rejected'], true) || ($st['claimsInPeriod'] > 0 && ! $st['repeatable'])) {
                    self::fail('Already claimed', 409, 'already_claimed', ['resetsAt' => $st['resetsAt']]);
                }
                self::fail('Mission not completed yet', 409, 'not_complete', ['progress' => $st['progress'], 'target' => $st['target']]);
            }
            if ($st['unmet']) {
                self::fail('Requirements not met: '.implode(', ', array_column($st['unmet'], 'label')), 403, 'conditions', ['unmet' => $st['unmet']]);
            }
            if ($st['limit']['hit']) {
                self::fail($st['limit']['hit'] === 'daily' ? 'Daily claim limit reached for this mission' : 'Lifetime claim limit reached for this mission', 429, 'limit_'.$st['limit']['hit']);
            }
            if ($st['cooldownEndsAt']) {
                self::fail('This mission is on cooldown', 429, 'cooldown', ['cooldownEndsAt' => $st['cooldownEndsAt'], 'serverTime' => now()->toIso8601String()]);
            }
            $perDay = (int) Settings::get('missions.max_claims_per_user_day', 0);
            if ($perDay > 0) {
                [$dStart, $dEnd] = Period::day();
                if (MissionClaim::where('user_id', $user->id)->where('created_at', '>=', $dStart)->where('status', '!=', 'rejected')->count() >= $perDay) {
                    self::fail('You reached the daily mission claim limit', 429, 'limit_user_daily', ['resetsAt' => $dEnd->toIso8601String()]);
                }
            }

            $rewards = self::rewardsOf($m);
            $seq = $st['claimsInPeriod'] + 1;
            $flags = self::risk($user, $rewards, $ip, $device);
            $demo = (bool) $m->is_demo;
            $base = [
                'user_id' => $user->id, 'mission_id' => $m->id, 'period_key' => $st['periodKey'], 'seq' => $seq, 'rewards' => $rewards,
                'idempotency_key' => $key, 'ip' => $ip ? Str::limit($ip, 64, '') : null, 'device_hash' => $device ?: null, 'is_demo' => $demo,
            ];

            if ($flags) {
                $reason = Str::limit(implode('; ', array_column($flags, 'detail')), 250, '');
                $hold = FraudHold::create(['user_id' => $user->id, 'kind' => 'mission_claim', 'status' => 'open', 'reason' => Str::limit('Mission "'.$m->title.'": '.$reason, 250, '')]);
                $claim = MissionClaim::create($base + ['status' => 'held', 'risk_flags' => $flags, 'hold_reason' => $reason, 'fraud_hold_id' => $hold->id]);
                self::bumpProgress($user->id, $m->id, $st['periodKey']);
                Audit::log(null, 'missions.claim_held', 'mission_claim', (string) $claim->id, [], ['status' => 'held', 'flags' => array_column($flags, 'rule')], $reason, ['userId' => $user->id, 'missionId' => $m->id]);
                Events::emit('missions.claim_held', (int) $user->id, ['mission' => $m->title, 'rewards' => Rewards::summaryText($rewards), 'entity_type' => 'mission_claim', 'entity_id' => (string) $claim->id], "mclaim:{$claim->id}:held");

                return ['claim' => $claim, 'duplicate' => false];
            }

            if ($problem = Rewards::reserve('missions', $rewards)) {
                self::fail('Today\'s reward budget for '.strtoupper($problem['type']).' is used up. Try again after the reset.', 409, 'budget_exhausted', ['budget' => $problem]);
            }
            $claim = MissionClaim::create($base + ['status' => 'credited']);
            $granted = Rewards::grantAll((int) $user->id, $rewards, "mclaim:{$claim->id}", ['source' => 'mission', 'ref' => (string) $claim->id, 'title' => $m->title, 'demo' => $demo]);
            self::ruleXp((int) $user->id, $rewards, (int) $claim->id, $demo);
            $claim->granted = $granted;
            $claim->credited_at = now();
            $claim->save();
            self::bumpProgress($user->id, $m->id, $st['periodKey']);
            Events::emit('missions.reward_credited', (int) $user->id, ['mission' => $m->title, 'rewards' => implode(', ', array_column($granted, 'label')), 'entity_type' => 'mission_claim', 'entity_id' => (string) $claim->id], "mclaim:{$claim->id}:credited");

            return ['claim' => $claim, 'duplicate' => false];
        });

        $result['balanceAfter'] = (float) User::whereKey($u->id)->value('balance');

        return $result;
    }

    private static function bumpProgress(int $userId, int $missionId, string $periodKey): void
    {
        UserEngagementProgress::where('user_id', $userId)->where('mission_id', $missionId)->where('period_key', $periodKey)
            ->update(['claims_count' => DB::raw('claims_count + 1'), 'last_claimed_at' => now(), 'status' => 'claimed', 'updated_at' => now()]);
    }

    // ------------------------------------------------------------------ admin review

    /**
     * M04 flat "mission_complete" XP rule (Settings Hub → xp) — kept from the pre-M03 claim flow.
     * Skipped when the mission already carries an explicit XP reward (avoids double XP) and for demo claims.
     */
    private static function ruleXp(int $uid, array $rewards, int $claimId, bool $demo): void
    {
        if ($demo || in_array('xp', array_column($rewards, 'type'), true)) {
            return;
        }
        \App\Support\Xp::hook($uid, 'mission_complete', "mission:claim:{$claimId}", ['claimId' => $claimId]);
    }

    public static function approve(int $claimId, ?int $actorId, string $reason, bool $force = false): MissionClaim
    {
        return DB::transaction(function () use ($claimId, $actorId, $reason, $force) {
            $c = MissionClaim::whereKey($claimId)->lockForUpdate()->first();
            if (! $c) {
                self::fail('Claim not found', 404, 'not_found');
            }
            if ($c->status !== 'held') {
                self::fail('Only held claims can be approved (current: '.$c->status.')', 409, 'not_held');
            }
            $rewards = (array) $c->rewards;
            if (! $force && ($problem = Rewards::reserve('missions', $rewards))) {
                self::fail('Reward budget for '.strtoupper($problem['type']).' is used up. Approve with "override budget" or wait for the reset.', 409, 'budget_exhausted', ['budget' => $problem]);
            }
            if ($force) {
                Rewards::reserveForce('missions', $rewards);
            }
            $m = EngagementMission::find($c->mission_id);
            $title = $m?->title ?? 'Mission';
            $granted = Rewards::grantAll((int) $c->user_id, $rewards, "mclaim:{$c->id}", ['source' => 'mission', 'ref' => (string) $c->id, 'title' => $title, 'demo' => (bool) $c->is_demo]);
            self::ruleXp((int) $c->user_id, $rewards, (int) $c->id, (bool) $c->is_demo);
            $before = ['status' => 'held'];
            $c->status = 'credited';
            $c->granted = $granted;
            $c->credited_at = now();
            $c->reviewed_by = $actorId;
            $c->reviewed_at = now();
            $c->review_reason = Str::limit($reason, 250, '');
            $c->save();
            if ($c->fraud_hold_id) {
                FraudHold::whereKey($c->fraud_hold_id)->update(['status' => 'released', 'updated_at' => now()]);
            }
            Audit::log($actorId, 'missions.claim_approved', 'mission_claim', (string) $c->id, $before, ['status' => 'credited', 'granted' => $granted, 'budgetOverride' => $force], $reason, ['userId' => $c->user_id]);
            Events::emit('missions.claim_approved', (int) $c->user_id, ['mission' => $title, 'rewards' => Rewards::summaryText($rewards), 'entity_type' => 'mission_claim', 'entity_id' => (string) $c->id], "mclaim:{$c->id}:approved");

            return $c;
        });
    }

    public static function reject(int $claimId, ?int $actorId, string $reason): MissionClaim
    {
        return DB::transaction(function () use ($claimId, $actorId, $reason) {
            $c = MissionClaim::whereKey($claimId)->lockForUpdate()->first();
            if (! $c) {
                self::fail('Claim not found', 404, 'not_found');
            }
            if ($c->status !== 'held') {
                self::fail('Only held claims can be rejected (current: '.$c->status.')', 409, 'not_held');
            }
            $c->status = 'rejected';
            $c->reviewed_by = $actorId;
            $c->reviewed_at = now();
            $c->review_reason = Str::limit($reason, 250, '');
            $c->save();
            if ($c->fraud_hold_id) {
                FraudHold::whereKey($c->fraud_hold_id)->update(['status' => 'rejected', 'updated_at' => now()]);
            }
            $title = EngagementMission::whereKey($c->mission_id)->value('title') ?? 'Mission';
            Audit::log($actorId, 'missions.claim_rejected', 'mission_claim', (string) $c->id, ['status' => 'held'], ['status' => 'rejected'], $reason, ['userId' => $c->user_id]);
            Events::emit('missions.claim_rejected', (int) $c->user_id, ['mission' => $title, 'reason' => $reason, 'entity_type' => 'mission_claim', 'entity_id' => (string) $c->id], "mclaim:{$c->id}:rejected");

            return $c;
        });
    }

    /** Admin/player claim serializer. */
    public static function presentClaim(MissionClaim $c, ?string $missionTitle = null, ?array $user = null): array
    {
        return [
            'id' => (string) $c->id,
            'missionId' => (string) $c->mission_id,
            'missionTitle' => $missionTitle,
            'user' => $user,
            'periodKey' => $c->period_key,
            'seq' => (int) $c->seq,
            'status' => $c->status,
            'rewards' => Rewards::present((array) $c->rewards),
            'granted' => $c->granted,
            'riskFlags' => $c->risk_flags,
            'holdReason' => $c->hold_reason,
            'reviewReason' => $c->review_reason,
            'reviewedAt' => $c->reviewed_at?->toIso8601String(),
            'creditedAt' => $c->credited_at?->toIso8601String(),
            'createdAt' => $c->created_at?->toIso8601String(),
            'isDemo' => (bool) $c->is_demo,
        ];
    }
}
