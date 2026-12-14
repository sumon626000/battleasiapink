<?php

namespace App\Support\M10;

use App\Models\Ambassador;
use App\Models\BalanceHistory;
use App\Models\LedgerEntry;
use App\Models\ReferralCampaign;
use App\Models\ReferralEvent;
use App\Models\ReferralHistory;
use App\Models\ReferralReward;
use App\Models\User;
use App\Models\UserEngagementState;
use App\Support\Audit;
use App\Support\Events;
use App\Support\Ledger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Module 10 — qualification + reward engine.
 * Journey: registered → verified → qualified → review → credited. Status: pending | held | rejected | reversed | credited | expired.
 * Every transition takes a row lock (`lockForUpdate`) and is logged in referral_event_logs. Rewards are unique per
 * idempotency key; crediting locks the reward row (concurrent claims credit exactly once) and goes through the ledger.
 */
class ReferralEngine
{
    // ------------------------------------------------------------------ qualification

    /** Re-evaluate one journey. Safe to call any number of times (scheduler + hooks). */
    public static function evaluate(int $eventId): ?ReferralEvent
    {
        if (! Referral::on()) {
            return null;
        }
        $after = [];
        $event = DB::transaction(function () use ($eventId, &$after) {
            $e = ReferralEvent::whereKey($eventId)->lockForUpdate()->first();
            if (! $e || $e->status !== 'pending') {
                return $e;
            }
            $cfg = Referral::cfg();
            $u = User::find($e->referred_user_id);
            if (! $u) {
                self::setStatus($e, 'rejected', 'Invited account no longer exists', null);

                return $e;
            }

            // registered → verified
            if ($e->stage === 'registered') {
                $missing = self::verificationMissing($u, $cfg);
                if ($missing) {
                    if ($e->expires_at && $e->expires_at->isPast()) {
                        self::setStatus($e, 'expired', 'Not verified within the attribution window', null);

                        return $e;
                    }
                    $e->status_reason = 'Waiting for: '.implode(', ', $missing);
                    $e->next_check_at = now()->addMinutes(30);
                    $e->save();

                    return $e;
                }
                self::setStage($e, 'verified', 'Account verified', null);
                $e->verified_at = now();
                $e->save();
                $after[] = fn () => Events::emit('referral.verified', (int) $e->referrer_id, [
                    'friend' => (string) $u->username, 'entity_type' => 'referral_event', 'entity_id' => (string) $e->id,
                ], "referral:{$e->id}:verified");
            }

            // squad challenge (both played the same completed match) — independent of qualification
            if (in_array($e->stage, ['verified', 'qualified', 'review', 'credited'], true)) {
                $after[] = fn () => self::squadChallenge($e->id);
            }

            // verified → qualified
            if ($e->stage === 'verified') {
                $stats = self::matchStats($e);
                $required = (int) ($e->matches_required ?: ($cfg['qualify_matches'] ?? 3));
                $e->matches_completed = $stats['count'];
                $ageH = (int) ($cfg['min_account_age_hours'] ?? 0);
                $ageOk = ! $u->created_at || $u->created_at->lte(now()->subHours($ageH));
                if ($stats['count'] < $required || ! $ageOk) {
                    if ($e->expires_at && $e->expires_at->isPast()) {
                        self::setStatus($e, 'expired', "Did not finish {$required} matches within the attribution window", null);

                        return $e;
                    }
                    $parts = [];
                    if ($stats['count'] < $required) {
                        $parts[] = "{$stats['count']}/{$required} matches completed";
                    }
                    if (! $ageOk) {
                        $parts[] = 'account must be '.$ageH.' h old';
                    }
                    $e->status_reason = 'Waiting for: '.implode(', ', $parts);
                    $e->next_check_at = now()->addMinutes(60);
                    $e->save();

                    return $e;
                }
                self::setStage($e, 'qualified', "Completed {$stats['count']} matches", null);
                $e->qualified_at = now();
                $e->save();
            }

            // qualified → review (risk check) → rewards
            if ($e->stage === 'qualified') {
                $risk = ReferralRisk::assess($e);
                $e->risk_score = $risk['score'];
                $labels = array_map(fn ($k) => ReferralRisk::LABELS[$k] ?? $k, array_keys($risk['flags']));
                $reject = (int) ($cfg['risk_reject_threshold'] ?? 0);
                $hold = (int) ($cfg['risk_hold_threshold'] ?? 50);
                if ($reject > 0 && $risk['score'] >= $reject && $risk['nonIp']) {
                    self::setStage($e, 'review', 'Automatic risk review', null);
                    self::setStatus($e, 'rejected', 'Risk check: '.implode('; ', $labels), null);

                    return $e;
                }
                if ($risk['score'] >= $hold && $risk['nonIp']) {
                    self::setStage($e, 'review', 'Automatic risk review', null);
                    self::setStatus($e, 'held', 'Held for review: '.implode('; ', $labels), null);
                    $after[] = fn () => Events::emit('referral.reward_held', (int) $e->referrer_id, [
                        'reward' => 'referral reward', 'reason' => 'manual review', 'entity_type' => 'referral_event', 'entity_id' => (string) $e->id,
                    ], "referral:{$e->id}:held");

                    return $e;
                }
                self::setStage($e, 'review', $risk['flags'] ? 'Risk check passed (low score: '.implode('; ', $labels).')' : 'Risk check passed', null);
                // low-score signals are kept for analytics but do not clutter the review queue
                \App\Models\ReferralRiskFlag::where('event_id', $e->id)->where('status', 'open')
                    ->update(['status' => 'cleared', 'resolution' => 'Below the hold threshold (automatic)', 'resolved_at' => now()]);
                $e->status_reason = null;
                $e->save();
                self::createRewards($e, null);
                $friend = (string) $u->username;
                $after[] = function () use ($e, $friend) {
                    Events::emit('referral.qualified', (int) $e->referrer_id, [
                        'friend' => $friend, 'hold_hours' => (string) (int) Referral::cfg('hold_hours', 24),
                        'entity_type' => 'referral_event', 'entity_id' => (string) $e->id,
                    ], "referral:{$e->id}:qualified");
                    self::milestoneCheck((int) $e->referrer_id);
                };
            }

            if ($e->stage === 'review') {
                self::syncEventCompletion($e);
            }

            return $e;
        });
        foreach ($after as $fn) {
            try {
                $fn();
            } catch (Throwable $ex) {
                Log::warning('referral after-commit failed: '.$ex->getMessage());
            }
        }
        if ($event && $event->stage === 'review' && $event->status === 'pending') {
            self::processEventRewards((int) $event->id);
        }

        return $event?->fresh();
    }

    /** @return array<int,string> human list of what is still missing */
    public static function verificationMissing(User $u, array $cfg): array
    {
        $missing = [];
        if (($cfg['require_email_verified'] ?? true) && ! $u->email_verified) {
            $missing[] = 'email verification';
        }
        $uidReq = (string) ($cfg['uid_requirement'] ?? 'any');
        if ($uidReq !== 'none') {
            $has = false;
            if (Schema::hasTable('user_game_identities')) {
                $q = DB::table('user_game_identities')->where('user_id', $u->id);
                $q = $uidReq === 'verified' ? $q->where('status', 'verified') : $q->whereIn('status', ['active', 'verified']);
                $has = $q->exists();
            }
            if (! $has && $uidReq === 'any' && trim((string) $u->pubg_id) !== '') {
                $has = true; // legacy profile UID
            }
            if (! $has) {
                $missing[] = $uidReq === 'verified' ? 'verified game UID' : 'game UID';
            }
        }
        if (($cfg['require_phone_verified'] ?? false) && ! $u->phone_verified_at) {
            $missing[] = 'phone verification';
        }

        return $missing;
    }

    /** Completed matches of the invited player since sign-up (eligible games only) + abnormal-activity counters. */
    public static function matchStats(ReferralEvent $e): array
    {
        $games = array_values(array_filter(array_map('intval', (array) Referral::cfg('eligible_games', []))));
        $q = DB::table('match_participants as p')->join('matches as m', 'm.id', '=', 'p.match_id')
            ->where('p.user_id', $e->referred_user_id)
            ->where(fn ($w) => $w->where('m.status', 'complete')->orWhere('m.winnings_distributed', true))
            ->where('p.created_at', '>=', $e->created_at);
        if ($games) {
            $q->whereIn('m.game_id', $games);
        }
        $rows = $q->select('p.match_id', 'p.kills', 'p.placement')->get();
        $ids = $rows->pluck('match_id')->unique()->values()->all();
        $sizes = $ids ? DB::table('match_participants')->whereIn('match_id', $ids)->groupBy('match_id')
            ->selectRaw('match_id, COUNT(*) as n')->pluck('n', 'match_id')->all() : [];
        $tiny = 0;
        $noActivity = 0;
        foreach ($rows as $r) {
            if ((int) ($sizes[$r->match_id] ?? 0) <= 2) {
                $tiny++;
            }
            if ((int) $r->kills === 0 && $r->placement === null) {
                $noActivity++;
            }
        }
        $shared = $ids ? DB::table('match_participants')->whereIn('match_id', $ids)->where('user_id', $e->referrer_id)->count() : 0;

        return ['count' => count($ids), 'tiny' => $tiny, 'noActivity' => $noActivity, 'sharedWithInviter' => $shared];
    }

    // ------------------------------------------------------------------ transitions

    public static function setStage(ReferralEvent $e, string $stage, ?string $reason, ?int $actorId): void
    {
        if ($e->stage === $stage) {
            return;
        }
        Referral::log($e, $e->stage, $stage, $e->status, $e->status, $reason, $actorId);
        $e->stage = $stage;
        $e->save();
    }

    public static function setStatus(ReferralEvent $e, string $status, ?string $reason, ?int $actorId): void
    {
        Referral::log($e, $e->stage, $e->stage, $e->status, $status, $reason, $actorId);
        $e->status = $status;
        $e->status_reason = $reason ? mb_substr($reason, 0, 255) : null;
        if ($actorId) {
            $e->reviewed_at = now();
            $e->reviewed_by = $actorId;
        }
        if ($status === 'credited') {
            $e->credited_at = now();
            $e->stage = 'credited';
        }
        $e->save();
    }

    // ------------------------------------------------------------------ rewards

    /** Reward lists for one journey: [inviterSide, inviterList, inviteeList]. */
    public static function rewardPlan(ReferralEvent $e): array
    {
        $cfg = Referral::cfg();
        $campaign = $e->campaign_id ? ReferralCampaign::find($e->campaign_id) : null;
        $amb = $e->ambassador_id ? Ambassador::find($e->ambassador_id) : null;
        $inviter = $cfg['inviter_rewards'] ?? [];
        $invitee = $cfg['invitee_rewards'] ?? [];
        $side = 'inviter';
        if ($campaign && is_array($campaign->inviter_rewards)) {
            $inviter = $campaign->inviter_rewards;
        }
        if ($campaign && is_array($campaign->invitee_rewards)) {
            $invitee = $campaign->invitee_rewards;
        }
        if ($amb) {
            $side = 'ambassador';
            $inviter = is_array($amb->inviter_rewards) && $amb->inviter_rewards ? $amb->inviter_rewards : ($cfg['ambassador_inviter_rewards'] ?? $inviter);
        }

        return [$side, ReferralRewardTypes::normalise($inviter)[0], ReferralRewardTypes::normalise($invitee)[0]];
    }

    /** Create the reward rows of a qualified journey (unique keys — re-running creates nothing new). */
    public static function createRewards(ReferralEvent $e, ?int $actorId, bool $skipHold = false): int
    {
        $cfg = Referral::cfg();
        if (! ($cfg['rewards_enabled'] ?? true)) {
            Referral::log($e, $e->stage, $e->stage, $e->status, $e->status, 'Rewards are switched off — journey recorded without rewards', $actorId);

            return 0;
        }
        if ($e->legacy && ! ($cfg['reward_legacy_referrals'] ?? false)) {
            Referral::log($e, $e->stage, $e->stage, $e->status, $e->status, 'Referral made before the rewards program — counted, not rewarded', $actorId);

            return 0;
        }
        [$side, $inviter, $invitee] = self::rewardPlan($e);
        $n = 0;
        foreach ([[$side, (int) $e->referrer_id, $inviter], ['invitee', (int) $e->referred_user_id, $invitee]] as [$s, $uid, $list]) {
            foreach ($list as $i => $item) {
                $n += self::makeReward($uid, $s, $item, "ev{$e->id}:{$s}:{$i}:{$item['type']}", [
                    'event_id' => $e->id, 'campaign_id' => $e->campaign_id, 'ambassador_id' => $s === 'ambassador' ? $e->ambassador_id : null,
                    'is_demo' => (bool) $e->is_demo,
                ], $skipHold) ? 1 : 0;
            }
        }

        return $n;
    }

    /** Insert one reward row; returns true when newly created. */
    public static function makeReward(int $userId, string $side, array $item, string $key, array $extra = [], bool $skipHold = false, array $meta = []): bool
    {
        $cfg = Referral::cfg();
        $type = $item['type'];
        $amount = (float) $item['amount'];
        $available = ReferralRewardTypes::available($type);
        $hold = $skipHold ? 0 : (int) ($cfg['hold_hours'] ?? 24);
        $dual = (float) ($cfg['dual_approval_bac'] ?? 0);
        $row = ReferralReward::firstOrCreate(['idempotency_key' => $key], array_merge([
            'user_id' => $userId, 'side' => $side, 'kind' => $type, 'amount' => $amount, 'ref' => $item['ref'] ?? null,
            'status' => $available ? 'pending' : 'unavailable',
            'status_reason' => $available ? ($hold > 0 ? "On hold for {$hold} h" : null) : (ReferralRewardTypes::availability()[$type]['reason'] ?? 'Unavailable'),
            'claim_method' => $side === 'milestone' ? 'auto' : (($cfg['claim_method'] ?? 'auto') === 'manual' ? 'manual' : 'auto'),
            'hold_until' => now()->addHours($hold),
            'requires_dual' => $type === 'bac' && $dual > 0 && $amount >= $dual,
            'meta' => ($meta + (array_diff_key($item, array_flip(['type', 'amount', 'ref'])) ? ['params' => array_diff_key($item, array_flip(['type', 'amount', 'ref']))] : [])) ?: null,
        ], $extra));
        if ($row->wasRecentlyCreated && $available && $hold > 0 && $side !== 'milestone') {
            $label = ReferralRewardTypes::label($type, $amount, $row->ref);
            DB::afterCommit(fn () => self::quietEmit('referral.reward_pending', $userId, [
                'reward' => $label, 'release' => $row->hold_until?->timezone(Referral::tz())->format('M j, Y H:i'),
                'entity_type' => 'referral_reward', 'entity_id' => (string) $row->id,
            ], "referral-reward:{$row->id}:pending"));
        }

        return $row->wasRecentlyCreated;
    }

    /** Process every due reward of one journey. */
    public static function processEventRewards(int $eventId): void
    {
        foreach (ReferralReward::where('event_id', $eventId)->where('status', 'pending')->pluck('id') as $id) {
            self::process((int) $id);
        }
        $e = ReferralEvent::find($eventId);
        if ($e) {
            DB::transaction(function () use ($eventId) {
                $e = ReferralEvent::whereKey($eventId)->lockForUpdate()->first();
                if ($e) {
                    self::syncEventCompletion($e);
                }
            });
        }
    }

    /** Journey is "credited" once no reward of it is still open. */
    public static function syncEventCompletion(ReferralEvent $e): void
    {
        if ($e->stage !== 'review' || $e->status !== 'pending') {
            return;
        }
        $rows = ReferralReward::where('event_id', $e->id)->whereIn('side', ['inviter', 'ambassador', 'invitee'])->pluck('status')->all();
        if (! $rows) {
            // no rewards configured (or legacy) — the journey is complete
            if (! ReferralReward::where('event_id', $e->id)->exists()) {
                self::setStatus($e, 'credited', 'Qualified (no reward attached)', null);
            }

            return;
        }
        $open = array_intersect($rows, ['pending', 'ready', 'held']);
        if (! $open) {
            self::setStatus($e, 'credited', 'All rewards processed', null);
        }
    }

    /**
     * Move one pending reward forward: hold time → limits/budgets → ready (manual claim) or credited (auto).
     * Returns the resulting status.
     */
    public static function process(int $rewardId): ?string
    {
        $after = null;
        $status = DB::transaction(function () use ($rewardId, &$after) {
            $r = ReferralReward::whereKey($rewardId)->lockForUpdate()->first();
            if (! $r || $r->status !== 'pending') {
                return $r?->status;
            }
            if ($r->hold_until && $r->hold_until->isFuture()) {
                return 'pending';
            }
            if ($r->event_id) {
                $e = ReferralEvent::find($r->event_id);
                if ($e && in_array($e->status, ['rejected', 'reversed', 'expired'], true)) {
                    self::rewardStatus($r, 'rejected', 'Referral '.$e->status, null);

                    return 'rejected';
                }
                if ($e && $e->status === 'held') {
                    return 'pending';
                }
            }
            $block = self::limitCheck($r);
            if ($block) {
                [$to, $why] = $block;
                if ($to === 'pending') {
                    $r->status_reason = $why;
                    $r->save();

                    return 'pending';
                }
                self::rewardStatus($r, 'held', $why, null);
                $after = fn () => self::quietEmit('referral.reward_held', (int) $r->user_id, [
                    'reward' => ReferralRewardTypes::label($r->kind, $r->amount, $r->ref), 'reason' => $why,
                    'entity_type' => 'referral_reward', 'entity_id' => (string) $r->id,
                ], "referral-reward:{$r->id}:held");

                return 'held';
            }
            if ($r->requires_dual) {
                self::rewardStatus($r, 'held', 'Large reward — needs approval by two admins', null);

                return 'held';
            }
            if ($r->claim_method === 'manual') {
                $days = (int) Referral::cfg('reward_expiry_days', 30);
                $r->expires_at = $days > 0 ? now()->addDays($days) : null;
                self::rewardStatus($r, 'ready', 'Ready to claim', null);
                $after = fn () => self::quietEmit('referral.reward_ready', (int) $r->user_id, [
                    'reward' => ReferralRewardTypes::label($r->kind, $r->amount, $r->ref), 'entity_type' => 'referral_reward', 'entity_id' => (string) $r->id,
                ], "referral-reward:{$r->id}:ready");

                return 'ready';
            }
            $after = self::creditLocked($r, null);

            return $r->status;
        });
        if ($after) {
            try {
                $after();
            } catch (Throwable $e) {
                Log::warning('referral reward notify failed: '.$e->getMessage());
            }
        }

        return $status;
    }

    /** @return array{0:string,1:string}|null [pending|held, reason] when a limit / budget blocks crediting */
    public static function limitCheck(ReferralReward $r): ?array
    {
        $cfg = Referral::cfg();
        if (in_array($r->side, ['inviter', 'ambassador'], true) && $r->event_id) {
            $base = fn () => ReferralReward::where('user_id', $r->user_id)->whereIn('side', ['inviter', 'ambassador'])->where('status', 'credited')
                ->where('event_id', '!=', $r->event_id);
            $tzNow = now(Referral::tz());
            $day = (int) ($cfg['daily_limit'] ?? 0);
            if ($day > 0 && $base()->where('credited_at', '>=', $tzNow->copy()->startOfDay()->utc())->distinct()->count('event_id') >= $day) {
                return ['pending', 'Daily limit reached — will be credited after the limit resets'];
            }
            $month = (int) ($cfg['monthly_limit'] ?? 0);
            if ($month > 0 && $base()->where('credited_at', '>=', $tzNow->copy()->startOfMonth()->utc())->distinct()->count('event_id') >= $month) {
                return ['pending', 'Monthly limit reached — will be credited next month'];
            }
            $life = (int) ($cfg['lifetime_limit'] ?? 0);
            if ($life > 0 && $base()->distinct()->count('event_id') >= $life) {
                return ['held', 'Lifetime referral reward limit reached'];
            }
            $cool = (int) ($cfg['cooldown_minutes'] ?? 0);
            if ($cool > 0 && $base()->where('credited_at', '>=', now()->subMinutes($cool))->exists()) {
                return ['pending', "Cooldown — next reward after {$cool} min"];
            }
        }
        if ($r->kind === 'bac') {
            $cap = (float) ($cfg['per_user_bac_cap'] ?? 0);
            if ($cap > 0 && in_array($r->side, ['inviter', 'ambassador', 'milestone', 'squad'], true)) {
                $got = (float) ReferralReward::where('user_id', $r->user_id)->where('kind', 'bac')->where('status', 'credited')->sum('amount');
                if ($got + $r->amount > $cap + 0.001) {
                    return ['held', 'Per-player referral BAC cap reached'];
                }
            }
            $budget = (float) ($cfg['total_budget_bac'] ?? 0);
            if ($budget > 0) {
                $spent = (float) ReferralReward::where('kind', 'bac')->where('status', 'credited')->sum('amount');
                if ($spent + $r->amount > $budget + 0.001) {
                    return ['held', 'Program budget exhausted'];
                }
            }
            if ($r->campaign_id && ($c = ReferralCampaign::find($r->campaign_id)) && $c->budget_total > 0 && $c->budget_used + $r->amount > $c->budget_total + 0.001) {
                return ['held', 'Campaign budget exhausted'];
            }
            if ($r->ambassador_id && ($a = Ambassador::find($r->ambassador_id)) && $a->budget_total > 0 && $a->budget_used + $r->amount > $a->budget_total + 0.001) {
                return ['held', 'Ambassador budget exhausted'];
            }
        }

        return null;
    }

    public static function rewardStatus(ReferralReward $r, string $status, ?string $reason, ?int $actorId): void
    {
        $r->status = $status;
        $r->status_reason = $reason ? mb_substr($reason, 0, 255) : null;
        if ($actorId) {
            $r->decided_by = $actorId;
        }
        $r->save();
    }

    /**
     * Credit a reward whose row is ALREADY locked by the caller's transaction. Returns an after-commit callback.
     * Unavailable types end in status `unavailable` (nothing granted).
     */
    public static function creditLocked(ReferralReward $r, ?int $actorId): ?\Closure
    {
        try {
            $meta = ReferralRewardTypes::grant($r);
        } catch (RuntimeException $ex) {
            if (str_starts_with($ex->getMessage(), 'unavailable')) {
                self::rewardStatus($r, 'unavailable', ucfirst(trim(substr($ex->getMessage(), 12))) ?: 'Unavailable', $actorId);

                return null;
            }
            throw $ex;
        }
        $r->meta = array_merge((array) $r->meta, $meta);
        $r->ledger_entry_id = $meta['ledgerEntryId'] ?? null;
        $r->credited_at = now();
        self::rewardStatus($r, 'credited', null, $actorId);
        if ($r->kind === 'bac') {
            if ($r->campaign_id) {
                ReferralCampaign::whereKey($r->campaign_id)->increment('budget_used', (float) $r->amount);
            }
            if ($r->ambassador_id) {
                Ambassador::whereKey($r->ambassador_id)->increment('budget_used', (float) $r->amount);
            }
        }
        $uid = (int) $r->user_id;
        $label = ReferralRewardTypes::label($r->kind, $r->amount, $r->ref);
        $id = $r->id;
        $side = $r->side;
        $eventId = $r->event_id;

        return function () use ($uid, $label, $id, $side, $eventId) {
            self::quietEmit('referral.reward_credited', $uid, ['reward' => $label, 'side' => $side,
                'entity_type' => 'referral_reward', 'entity_id' => (string) $id], "referral-reward:{$id}:credited");
            if ($eventId) {
                DB::transaction(function () use ($eventId) {
                    $e = ReferralEvent::whereKey($eventId)->lockForUpdate()->first();
                    if ($e) {
                        self::syncEventCompletion($e);
                    }
                });
            }
        };
    }

    /** Player claim (manual claim method). Concurrent claims: the row lock makes exactly one succeed. */
    public static function claim(int $rewardId, int $userId): array
    {
        $after = null;
        $res = DB::transaction(function () use ($rewardId, $userId, &$after) {
            $r = ReferralReward::whereKey($rewardId)->where('user_id', $userId)->lockForUpdate()->first();
            if (! $r) {
                return [404, 'Reward not found'];
            }
            if ($r->status === 'credited') {
                return [409, 'Reward already claimed'];
            }
            if ($r->status !== 'ready') {
                return [422, 'This reward is not ready to claim ('.$r->status.')'];
            }
            if ($r->expires_at && $r->expires_at->isPast()) {
                self::rewardStatus($r, 'expired', 'Claim window ended', null);

                return [410, 'This reward expired'];
            }
            $after = self::creditLocked($r, null);

            return $r->status === 'credited' ? [200, 'Reward credited'] : [422, $r->status_reason ?: 'Reward unavailable'];
        });
        if ($after) {
            $after();
        }

        return $res;
    }

    // ------------------------------------------------------------------ admin decisions

    /**
     * Admin decision on a reward. $action approve|reject|reverse|hold. Dual approval for BAC ≥ setting on approve/reverse.
     * @return array{0:int,1:string,2:?ReferralReward}
     */
    public static function decideReward(int $rewardId, string $action, int $actorId, string $reason): array
    {
        $after = null;
        $before = null;
        $out = DB::transaction(function () use ($rewardId, $action, $actorId, $reason, &$after, &$before) {
            $r = ReferralReward::whereKey($rewardId)->lockForUpdate()->first();
            if (! $r) {
                return [404, 'Reward not found', null];
            }
            $before = ['status' => $r->status, 'reason' => $r->status_reason];
            $dualAt = (float) Referral::cfg('dual_approval_bac', 0);
            $needsDual = $r->kind === 'bac' && $dualAt > 0 && $r->amount >= $dualAt;
            $label = ReferralRewardTypes::label($r->kind, $r->amount, $r->ref);

            switch ($action) {
                case 'hold':
                    if (! in_array($r->status, ['pending', 'ready'], true)) {
                        return [422, 'Only pending or ready rewards can be held', $r];
                    }
                    self::rewardStatus($r, 'held', $reason, $actorId);

                    return [200, 'Reward held', $r];

                case 'approve':
                    if (! in_array($r->status, ['held', 'pending', 'ready'], true)) {
                        return [422, 'Only held, pending or ready rewards can be approved', $r];
                    }
                    if ($needsDual && $r->status !== 'ready') {
                        if (! $r->first_approved_by) {
                            $r->first_approved_by = $actorId;
                            $r->first_approved_at = now();
                            $r->status = 'held';
                            $r->status_reason = 'Approved by 1 of 2 admins — waiting for a second approval';
                            $r->save();

                            return [202, 'First approval recorded — a second admin must approve', $r];
                        }
                        if ((int) $r->first_approved_by === $actorId) {
                            return [409, 'A different admin must give the second approval', $r];
                        }
                    }
                    if ($r->claim_method === 'manual' && $r->status !== 'ready') {
                        $days = (int) Referral::cfg('reward_expiry_days', 30);
                        $r->expires_at = $days > 0 ? now()->addDays($days) : null;
                        $r->hold_until = now();
                        self::rewardStatus($r, 'ready', 'Approved: '.$reason, $actorId);

                        return [200, 'Approved — the player can claim it now', $r];
                    }
                    $after = self::creditLocked($r, $actorId);

                    return [200, $r->status === 'credited' ? 'Approved and credited' : ('Not credited: '.$r->status_reason), $r];

                case 'reject':
                    if (! in_array($r->status, ['held', 'pending', 'ready', 'unavailable'], true)) {
                        return [422, 'Only open rewards can be rejected (use reverse for credited ones)', $r];
                    }
                    self::rewardStatus($r, 'rejected', $reason, $actorId);
                    $uid = (int) $r->user_id;
                    $after = fn () => self::quietEmit('referral.reward_rejected', $uid, ['reward' => $label, 'reason' => $reason,
                        'entity_type' => 'referral_reward', 'entity_id' => (string) $r->id], "referral-reward:{$r->id}:rejected");

                    return [200, 'Reward rejected', $r];

                case 'reverse':
                    if ($r->status !== 'credited') {
                        return [422, 'Only credited rewards can be reversed', $r];
                    }
                    if ($needsDual) {
                        $pending = (array) ($r->meta['reversalRequestedBy'] ?? []);
                        if (! $pending) {
                            $r->meta = array_merge((array) $r->meta, ['reversalRequestedBy' => [$actorId], 'reversalReason' => $reason]);
                            $r->save();

                            return [202, 'Reversal requested — a second admin must confirm', $r];
                        }
                        if (in_array($actorId, $pending, true)) {
                            return [409, 'A different admin must confirm the reversal', $r];
                        }
                    }
                    $meta = ReferralRewardTypes::revoke($r, (bool) Referral::cfg('reversal_allow_negative', false));
                    $r->meta = array_merge((array) $r->meta, ['reversal' => $meta]);
                    $r->reversal_ledger_entry_id = $meta['reversalLedgerEntryId'] ?? null;
                    $r->reversed_at = now();
                    if ($r->kind === 'bac') {
                        $back = (float) ($meta['reversed'] ?? $r->amount);
                        if ($r->campaign_id) {
                            ReferralCampaign::whereKey($r->campaign_id)->decrement('budget_used', $back);
                        }
                        if ($r->ambassador_id) {
                            Ambassador::whereKey($r->ambassador_id)->decrement('budget_used', $back);
                        }
                    }
                    self::rewardStatus($r, 'reversed', $reason, $actorId);
                    $uid = (int) $r->user_id;
                    $after = fn () => self::quietEmit('referral.reward_reversed', $uid, ['reward' => $label, 'reason' => $reason,
                        'entity_type' => 'referral_reward', 'entity_id' => (string) $r->id], "referral-reward:{$r->id}:reversed");

                    return [200, 'Reward reversed (correction entry written)', $r];
            }

            return [422, 'Unknown action', $r];
        });
        if ($out[2]) {
            Audit::log($actorId, 'referral.reward_'.$action, 'referral_reward', (string) $rewardId, (array) $before,
                ['status' => $out[2]->status, 'reason' => $out[2]->status_reason, 'http' => $out[0]], $reason,
                ['userId' => $out[2]->user_id, 'kind' => $out[2]->kind, 'amount' => $out[2]->amount]);
        }
        if ($after) {
            $after();
        }

        return $out;
    }

    /**
     * Admin decision on a whole journey: hold | approve | reject | reverse | recheck.
     * @return array{0:int,1:string,2:?ReferralEvent}
     */
    public static function decideEvent(int $eventId, string $action, int $actorId, string $reason): array
    {
        $before = null;
        $rewardIds = [];
        $out = DB::transaction(function () use ($eventId, $action, $actorId, $reason, &$before, &$rewardIds) {
            $e = ReferralEvent::whereKey($eventId)->lockForUpdate()->first();
            if (! $e) {
                return [404, 'Referral not found', null];
            }
            $before = ['stage' => $e->stage, 'status' => $e->status, 'reason' => $e->status_reason];
            switch ($action) {
                case 'hold':
                    if ($e->status !== 'pending') {
                        return [422, 'Only pending referrals can be held', $e];
                    }
                    self::setStatus($e, 'held', $reason, $actorId);
                    ReferralReward::where('event_id', $e->id)->whereIn('status', ['pending', 'ready'])->update(['status' => 'held', 'status_reason' => 'Referral held: '.$reason]);

                    return [200, 'Referral held', $e];

                case 'approve':
                    if (! in_array($e->status, ['held', 'rejected', 'expired'], true)) {
                        return [422, 'Only held, rejected or expired referrals can be approved', $e];
                    }
                    ReferralRiskFlagHelper::clearOpen($e->id, $actorId, 'Referral approved: '.$reason);
                    if (in_array($e->stage, ['registered', 'verified'], true)) {
                        // not qualified yet: re-open the journey (window restarts) instead of paying out
                        self::setStatus($e, 'pending', 'Re-opened by admin: '.$reason, $actorId);
                        $e->expires_at = now()->addDays(max(1, (int) Referral::cfg('attribution_days', 30)));
                        $e->save();

                        return [200, 'Referral re-opened — it will be rewarded when it qualifies', $e];
                    }
                    if (! $e->qualified_at) {
                        $e->qualified_at = now();
                    }
                    self::setStage($e, 'review', 'Approved by admin', $actorId);
                    self::setStatus($e, 'pending', 'Approved: '.$reason, $actorId);
                    self::createRewards($e, $actorId, true);
                    ReferralReward::where('event_id', $e->id)->whereIn('status', ['held', 'rejected'])->whereNull('reversed_at')
                        ->update(['status' => 'pending', 'hold_until' => now(), 'status_reason' => 'Approved by admin']);
                    $rewardIds = ReferralReward::where('event_id', $e->id)->where('status', 'pending')->pluck('id')->all();

                    return [200, 'Referral approved — rewards are being credited', $e];

                case 'reject':
                    if (! in_array($e->status, ['pending', 'held'], true)) {
                        return [422, 'Only pending or held referrals can be rejected', $e];
                    }
                    self::setStatus($e, 'rejected', $reason, $actorId);
                    ReferralReward::where('event_id', $e->id)->whereIn('status', ['pending', 'ready', 'held', 'unavailable'])
                        ->update(['status' => 'rejected', 'status_reason' => $reason, 'decided_by' => $actorId]);

                    return [200, 'Referral rejected', $e];

                case 'reverse':
                    if (! in_array($e->status, ['credited', 'pending', 'held'], true)) {
                        return [422, 'This referral cannot be reversed', $e];
                    }
                    self::setStatus($e, 'reversed', $reason, $actorId);
                    ReferralReward::where('event_id', $e->id)->whereIn('status', ['pending', 'ready', 'held', 'unavailable'])
                        ->update(['status' => 'rejected', 'status_reason' => 'Referral reversed: '.$reason, 'decided_by' => $actorId]);
                    $rewardIds = ReferralReward::where('event_id', $e->id)->where('status', 'credited')->pluck('id')->all();

                    return [200, 'Referral reversed', $e];

                case 'recheck':
                    return [200, 'Re-checked', $e];
            }

            return [422, 'Unknown action', $e];
        });
        $e = $out[2];
        if ($e) {
            Audit::log($actorId, 'referral.event_'.$action, 'referral_event', (string) $eventId, (array) $before,
                ['stage' => $e->stage, 'status' => $e->status, 'reason' => $e->status_reason], $reason, ['referrerId' => $e->referrer_id, 'userId' => $e->referred_user_id]);
            if ($out[0] === 200) {
                if ($action === 'reverse') {
                    $notes = [];
                    foreach ($rewardIds as $rid) {
                        $res = self::decideReward((int) $rid, 'reverse', $actorId, 'Referral reversed: '.$reason);
                        if ($res[0] === 202) {
                            $notes[] = "reward #{$rid} needs a second admin to confirm the reversal";
                        }
                    }
                    if ($notes) {
                        $out[1] .= ' — '.implode('; ', $notes);
                    }
                    self::milestoneCheck((int) $e->referrer_id);
                } elseif ($action === 'approve' && in_array($e->stage, ['registered', 'verified'], true)) {
                    self::evaluate((int) $e->id);
                } elseif ($action === 'approve') {
                    foreach ($rewardIds as $rid) {
                        self::process((int) $rid);
                    }
                    self::processEventRewards((int) $e->id);
                    self::milestoneCheck((int) $e->referrer_id);
                } elseif ($action === 'recheck') {
                    self::evaluate((int) $e->id);
                }
                if ($action === 'reject') {
                    self::quietEmit('referral.reward_rejected', (int) $e->referrer_id, ['reward' => 'referral reward', 'reason' => $reason,
                        'entity_type' => 'referral_event', 'entity_id' => (string) $e->id], "referral:{$e->id}:rejected:".md5($reason));
                }
            }
            $out[2] = $e->fresh();
        }

        return $out;
    }

    // ------------------------------------------------------------------ squad challenge

    public static function squadChallenge(int $eventId): void
    {
        if (! Referral::on('squad_challenge_enabled') || ! Referral::on('rewards_enabled')) {
            return;
        }
        $e = ReferralEvent::find($eventId);
        if (! $e || in_array($e->status, ['rejected', 'reversed', 'held', 'expired'], true)) {
            return;
        }
        if ($e->legacy && ! Referral::cfg('reward_legacy_referrals', false)) {
            return;
        }
        // Prefer a Module 07 squad match (both players in the same squad AND the same team, recorded by
        // SquadService::onSquadMatchCompleted); fall back to any completed match both played (original behaviour).
        $via = 'squad';
        $shared = Schema::hasTable('squad_matches') ? DB::table('squad_matches')
            ->whereJsonContains('member_ids', (int) $e->referred_user_id)->whereJsonContains('member_ids', (int) $e->referrer_id)
            ->where('created_at', '>=', $e->created_at)->orderBy('id')->value('match_id') : null;
        if (! $shared) {
            $via = 'match';
        }
        $shared = $shared ?: DB::table('match_participants as a')
            ->join('match_participants as b', 'a.match_id', '=', 'b.match_id')
            ->join('matches as m', 'm.id', '=', 'a.match_id')
            ->where('a.user_id', $e->referred_user_id)->where('b.user_id', $e->referrer_id)
            ->where(fn ($w) => $w->where('m.status', 'complete')->orWhere('m.winnings_distributed', true))
            ->where('a.created_at', '>=', $e->created_at)
            ->value('a.match_id');
        if (! $shared) {
            return;
        }
        [$list] = ReferralRewardTypes::normalise(Referral::cfg('squad_challenge_rewards', []));
        DB::transaction(function () use ($e, $list, $shared, $via) {
            foreach ([(int) $e->referrer_id, (int) $e->referred_user_id] as $uid) {
                foreach ($list as $i => $item) {
                    self::makeReward($uid, 'squad', $item, "squad:ev{$e->id}:u{$uid}:{$i}:{$item['type']}", [
                        'event_id' => $e->id, 'campaign_id' => $e->campaign_id, 'is_demo' => (bool) $e->is_demo,
                    ], false, ['matchId' => (string) $shared, 'via' => $via]);
                }
            }
        });
    }

    // ------------------------------------------------------------------ milestones

    /** Qualified referrals counted for milestones + leaderboards (held / rejected / reversed / expired never count). */
    public static function qualifiedCount(int $userId, ?int $campaignId = null): int
    {
        return ReferralEvent::where('referrer_id', $userId)->whereNotNull('qualified_at')
            ->whereIn('status', ['pending', 'credited'])->whereIn('stage', ['review', 'credited'])
            ->when($campaignId, fn ($q) => $q->where('campaign_id', $campaignId))
            ->count();
    }

    /** Milestone tiers from settings: [{key, threshold, title, description, rewards[]}] sorted by threshold. */
    public static function milestoneTiers(): array
    {
        $out = [];
        foreach ((array) Referral::cfg('milestones', []) as $i => $m) {
            if (! is_array($m) || (int) ($m['threshold'] ?? 0) < 1) {
                continue;
            }
            $key = preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($m['key'] ?? ''))) ?: 'tier_'.(int) $m['threshold'];
            $out[] = ['key' => $key, 'threshold' => (int) $m['threshold'], 'title' => (string) ($m['title'] ?? "{$m['threshold']} qualified friends"),
                'description' => (string) ($m['description'] ?? ''), 'icon' => (string) ($m['icon'] ?? ''),
                'rewards' => ReferralRewardTypes::normalise($m['rewards'] ?? [])[0]];
        }
        usort($out, fn ($a, $b) => $a['threshold'] <=> $b['threshold']);

        return $out;
    }

    /** Player milestone state (legacy claims in user_engagement_state.referral_claims are honoured). */
    public static function milestonesFor(User $u): array
    {
        if (! Referral::on('milestones_enabled')) {
            return [];
        }
        $count = self::qualifiedCount((int) $u->id);
        $claims = (array) (UserEngagementState::firstOrCreate(['user_id' => $u->id])->referral_claims ?? []);
        $out = [];
        foreach (self::milestoneTiers() as $t) {
            $claimed = ! empty($claims[$t['key']]) || ReferralReward::where('idempotency_key', "ms:{$u->id}:{$t['key']}:0")->whereIn('status', ['credited', 'pending', 'held'])->exists();
            $ready = ! $claimed && $count >= $t['threshold'];
            $bac = 0.0;
            foreach ($t['rewards'] as $rw) {
                if ($rw['type'] === 'bac') {
                    $bac += $rw['amount'];
                }
            }
            $out[] = [
                'key' => $t['key'], 'title' => $t['title'], 'description' => $t['description'], 'icon' => $t['icon'],
                'target' => $t['threshold'], 'threshold' => $t['threshold'], 'bacAmount' => $bac,
                'rewards' => array_map(fn ($rw) => $rw + ['label' => ReferralRewardTypes::label($rw['type'], $rw['amount'], $rw['ref'])], $t['rewards']),
                'progress' => min($count, $t['threshold']), 'current' => $count,
                'claimed' => $claimed, 'claimedAt' => $claimed ? ($claims[$t['key']] ?? null) : null,
                'status' => $claimed ? 'claimed' : ($ready ? 'ready' : 'locked'), 'canClaim' => $ready,
            ];
        }

        return $out;
    }

    /** Claim one milestone (idempotent; concurrent claims serialise on the engagement-state row). */
    public static function claimMilestone(int $userId, string $key): array
    {
        if (! Referral::on('milestones_enabled')) {
            return [400, 'Referral milestones are disabled', null];
        }
        $tier = collect(self::milestoneTiers())->firstWhere('key', $key);
        if (! $tier) {
            return [400, 'Invalid referral tier', null];
        }
        $afters = [];
        $res = DB::transaction(function () use ($userId, $tier, &$afters) {
            UserEngagementState::firstOrCreate(['user_id' => $userId]);
            $s = UserEngagementState::where('user_id', $userId)->lockForUpdate()->first();
            $claims = (array) ($s->referral_claims ?? []);
            if (! empty($claims[$tier['key']])) {
                return [400, 'Already claimed'];
            }
            if (self::qualifiedCount($userId) < $tier['threshold']) {
                return [400, 'Not enough qualified referrals yet'];
            }
            $claims[$tier['key']] = now()->toIso8601String();
            $s->referral_claims = $claims;
            $s->save();
            $u = User::find($userId);
            foreach ($tier['rewards'] as $i => $item) {
                $k = "ms:{$userId}:{$tier['key']}:{$i}";
                self::makeReward($userId, 'milestone', $item, $k, ['milestone_key' => $tier['key'], 'is_demo' => (bool) ($u?->email && str_ends_with((string) $u->email, '.demo'))],
                    true, ['milestoneTitle' => $tier['title']]);
                $r = ReferralReward::where('idempotency_key', $k)->lockForUpdate()->first();
                if ($r && $r->status === 'pending') {
                    $block = self::limitCheck($r);
                    if ($block && $block[0] === 'held') {
                        self::rewardStatus($r, 'held', $block[1], null);
                    } elseif ($r->requires_dual) {
                        self::rewardStatus($r, 'held', 'Large reward — needs approval by two admins', null);
                    } else {
                        $afters[] = self::creditLocked($r, null);
                    }
                }
            }

            return [200, 'Milestone claimed'];
        });
        foreach (array_filter($afters) as $fn) {
            $fn();
        }
        $bal = (float) User::whereKey($userId)->value('balance');

        return [$res[0], $res[1], $bal];
    }

    /** Notify newly reached milestones; auto-claim when configured. */
    public static function milestoneCheck(int $userId): void
    {
        try {
            if (! Referral::on('milestones_enabled')) {
                return;
            }
            $u = User::find($userId);
            if (! $u) {
                return;
            }
            foreach (self::milestonesFor($u) as $m) {
                if ($m['status'] !== 'ready') {
                    continue;
                }
                Events::emit('referral.milestone_reached', $userId, ['milestone' => $m['title'], 'threshold' => (string) $m['threshold'],
                    'entity_type' => 'referral_milestone', 'entity_id' => $m['key']], "referral-ms:{$userId}:{$m['key']}");
                if (Referral::cfg('milestone_claim', 'manual') === 'auto') {
                    self::claimMilestone($userId, $m['key']);
                }
            }
        } catch (Throwable $e) {
            Log::warning('referral milestoneCheck failed: '.$e->getMessage());
        }
    }

    // ------------------------------------------------------------------ deposit commission (single level)

    public static function depositCommission(int $depositorId, float $amount, string $depositId, string $source = 'manual'): ?array
    {
        if (! Referral::on('commission_enabled') || $amount <= 0) {
            return null;
        }
        $depositor = User::find($depositorId);
        if (! $depositor || ! $depositor->referred_by || (int) $depositor->referred_by === $depositorId) {
            return null;
        }
        $referrer = User::find($depositor->referred_by);
        if (! $referrer || ! $referrer->status) {
            return null;
        }
        if (Referral::cfg('commission_requires_qualified', false)) {
            $ok = ReferralEvent::where('referred_user_id', $depositorId)->whereNotNull('qualified_at')->whereIn('status', ['pending', 'credited'])->exists();
            if (! $ok) {
                return null;
            }
        }
        $rate = (float) Referral::cfg('commission_rate', 10);
        $commission = round($amount * $rate / 100, 2);
        $max = (float) Referral::cfg('commission_max_per_deposit', 0);
        if ($max > 0) {
            $commission = min($commission, $max);
        }
        if ($commission <= 0) {
            return null;
        }
        $key = "referral:{$source}:{$depositId}";
        if (LedgerEntry::where('idempotency_key', $key)->exists()) {
            return ['replayed' => true];
        }
        $res = DB::transaction(function () use ($referrer, $depositor, $amount, $rate, $commission, $key, $depositId, $source) {
            $u = User::whereKey($referrer->id)->lockForUpdate()->first();
            if (LedgerEntry::where('idempotency_key', $key)->exists()) {
                return ['replayed' => true];
            }
            $h = ReferralHistory::create([
                'referrer_id' => $u->id, 'referred_user_id' => $depositor->id, 'deposit_amount' => $amount, 'commission_rate' => $rate,
                'commission_amount' => $commission, 'deposit_source' => $source, 'status' => 'paid',
            ]);
            $before = (float) $u->balance;
            $u->balance = round($before + $commission, 2);
            $u->save();
            Ledger::transfer('platform:reserve', Ledger::userWallet($u->id), $commission, (int) $u->id, 'referral_commission', $depositId, $key);
            BalanceHistory::create([
                'user_id' => $u->id, 'amount' => $commission, 'type' => 'earning', 'balance_before' => $before, 'balance_after' => (float) $u->balance,
                'detail' => ['reason' => 'referral_commission', 'referralHistoryId' => (string) $h->id, 'referredUserId' => (string) $depositor->id,
                    'referredUsername' => $depositor->username, 'depositAmount' => $amount, 'commissionRate' => $rate, 'depositId' => $depositId],
            ]);

            return ['historyId' => $h->id, 'commission' => $commission];
        });
        if (! empty($res['historyId'])) {
            self::quietEmit('referral.commission', (int) $referrer->id, ['amount' => rtrim(rtrim(number_format($commission, 2, '.', ''), '0'), '.').' BAC',
                'friend' => (string) $depositor->username, 'entity_type' => 'referral_commission', 'entity_id' => (string) $res['historyId']], "referral-commission:{$key}");
        }

        return $res;
    }

    // ------------------------------------------------------------------ scheduler

    /** ba:referral-tick — evaluate open journeys, release matured rewards, expire unclaimed ones. */
    public static function tick(int $limit = 300): array
    {
        $stats = ['evaluated' => 0, 'processed' => 0, 'expired' => 0];
        if (! Referral::on()) {
            return $stats;
        }
        $ids = ReferralEvent::where('status', 'pending')
            ->where(fn ($q) => $q->whereNull('next_check_at')->orWhere('next_check_at', '<=', now())->orWhere('stage', 'review'))
            ->orderBy('next_check_at')->limit($limit)->pluck('id');
        foreach ($ids as $id) {
            self::evaluate((int) $id);
            $stats['evaluated']++;
        }
        $rids = ReferralReward::where('status', 'pending')->where(fn ($q) => $q->whereNull('hold_until')->orWhere('hold_until', '<=', now()))
            ->orderBy('id')->limit($limit)->pluck('id');
        foreach ($rids as $rid) {
            self::process((int) $rid);
            $stats['processed']++;
        }
        $stats['expired'] = ReferralReward::where('status', 'ready')->whereNotNull('expires_at')->where('expires_at', '<', now())
            ->update(['status' => 'expired', 'status_reason' => 'Claim window ended', 'updated_at' => now()]);

        return $stats;
    }

    public static function quietEmit(string $event, int $userId, array $data, ?string $key): void
    {
        try {
            Events::emit($event, $userId, $data, $key);
        } catch (Throwable $e) {
            Log::warning("referral emit {$event} failed: ".$e->getMessage());
        }
    }
}
