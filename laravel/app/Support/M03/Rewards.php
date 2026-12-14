<?php

namespace App\Support\M03;

use App\Models\BalanceHistory;
use App\Models\EngagementBadge;
use App\Models\EngagementRewardGrant;
use App\Models\User;
use App\Models\UserCoupon;
use App\Models\UserTicket;
use App\Support\Ledger;
use App\Support\M05\Spin;
use App\Support\Settings;
use App\Support\Xp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Module 03 — mixed rewards shared by missions and the spin wheel: XP (M04 ledger), BAC (Ledger + BalanceHistory),
 * badge (existing engagement badges), coupon (user_coupons), match ticket (user_tickets) and free spin (spin queue).
 * Every grant is recorded in `engagement_reward_grants` (idempotent) and counted against the per-window budgets.
 */
class Rewards
{
    public const TYPES = ['xp', 'bac', 'badge', 'coupon', 'ticket', 'spin'];

    public const BUDGETED = ['bac', 'xp', 'coupon', 'ticket', 'spin'];

    /** Validate + normalise a rewards list coming from admin input. Throws InvalidArgumentException. */
    public static function normalize(mixed $list): array
    {
        if (! is_array($list)) {
            return [];
        }
        $out = [];
        foreach (array_values($list) as $i => $r) {
            if (! is_array($r)) {
                throw new InvalidArgumentException("Reward #".($i + 1).' is invalid');
            }
            $type = (string) ($r['type'] ?? '');
            if (! in_array($type, self::TYPES, true)) {
                throw new InvalidArgumentException("Reward #".($i + 1).': unknown type');
            }
            $amount = (float) ($r['amount'] ?? ($type === 'bac' || $type === 'xp' ? 0 : 1));
            $row = ['type' => $type];
            switch ($type) {
                case 'bac':
                    if ($amount <= 0 || $amount > 1000000) {
                        throw new InvalidArgumentException('BAC reward must be between 0.01 and 1,000,000');
                    }
                    $row['amount'] = round($amount, 2);
                    break;
                case 'xp':
                    if ($amount < 1 || $amount > 1000000) {
                        throw new InvalidArgumentException('XP reward must be between 1 and 1,000,000');
                    }
                    $row['amount'] = (int) $amount;
                    break;
                case 'badge':
                    $badgeId = (int) ($r['badgeId'] ?? 0);
                    if (! $badgeId || ! EngagementBadge::whereKey($badgeId)->exists()) {
                        throw new InvalidArgumentException('Badge reward needs an existing badge');
                    }
                    $row += ['amount' => 1, 'badgeId' => $badgeId];
                    break;
                case 'coupon':
                    $ct = ($r['couponType'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
                    $cv = round((float) ($r['couponValue'] ?? 0), 2);
                    if ($cv <= 0 || ($ct === 'percent' && $cv > 100)) {
                        throw new InvalidArgumentException('Coupon value must be > 0 (percent ≤ 100)');
                    }
                    $row += ['amount' => max(1, min(10, (int) $amount)), 'couponType' => $ct, 'couponValue' => $cv,
                        'couponMinSpend' => max(0, round((float) ($r['couponMinSpend'] ?? 0), 2)),
                        'days' => max(1, min(365, (int) ($r['days'] ?? Settings::get('missions.coupon_default_days', 14))))];
                    break;
                case 'ticket':
                    $fee = round((float) ($r['maxEntryFee'] ?? 0), 2);
                    if ($fee < 0 || $fee > 1000000) {
                        throw new InvalidArgumentException('Ticket max entry fee is invalid');
                    }
                    $row += ['amount' => max(1, min(10, (int) $amount)), 'maxEntryFee' => $fee,
                        'gameId' => ! empty($r['gameId']) ? (int) $r['gameId'] : null,
                        'days' => max(1, min(365, (int) ($r['days'] ?? Settings::get('missions.ticket_default_days', 14))))];
                    break;
                case 'spin':
                    $row['amount'] = max(1, min(10, (int) $amount));
                    break;
            }
            $out[] = $row;
        }
        if (count($out) > 6) {
            throw new InvalidArgumentException('At most 6 rewards per mission');
        }

        return $out;
    }

    public static function label(array $r): string
    {
        $a = $r['amount'] ?? 0;
        $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.');

        return match ($r['type'] ?? '') {
            'bac' => '+'.$n($a).' BAC',
            'xp' => '+'.(int) $a.' XP',
            'badge' => 'Badge: '.(EngagementBadge::whereKey($r['badgeId'] ?? 0)->value('title') ?? 'badge'),
            'coupon' => ($a > 1 ? $a.'× ' : '').(($r['couponType'] ?? 'percent') === 'fixed' ? $n($r['couponValue'] ?? 0).' BAC bonus coupon' : $n($r['couponValue'] ?? 0).'% bonus coupon'),
            'ticket' => ($a > 1 ? $a.'× ' : '').'Free entry ticket'.(((float) ($r['maxEntryFee'] ?? 0)) > 0 ? ' (≤ '.$n($r['maxEntryFee']).' BAC)' : ' (free matches)'),
            'spin' => '+'.(int) $a.' free spin'.((int) $a > 1 ? 's' : ''),
            default => '—',
        };
    }

    /** Public shape for the player UI. */
    public static function present(array $rewards): array
    {
        return array_map(fn ($r) => $r + ['label' => self::label($r)], $rewards);
    }

    public static function summaryText(array $rewards): string
    {
        return implode(', ', array_map(fn ($r) => self::label($r), $rewards)) ?: '—';
    }

    public static function bacOf(array $rewards): float
    {
        return (float) array_sum(array_map(fn ($r) => ($r['type'] ?? '') === 'bac' ? (float) $r['amount'] : 0, $rewards));
    }

    // ------------------------------------------------------------------ budgets

    /** Cap for a scope/type/window from settings (0 = unlimited). */
    public static function cap(string $scope, string $type, string $window): float
    {
        return (float) Settings::get("{$scope}.budget_{$type}_{$window}", 0);
    }

    /** Budget usage + caps for dashboards. */
    public static function budgets(string $scope): array
    {
        [, $dEnd, $dKey] = Period::day();
        [, $wEnd, $wKey] = Period::week();
        $rows = DB::table('reward_budget_counters')->where('scope', $scope)->whereIn('period_key', [$dKey, $wKey])->get();
        $used = [];
        foreach ($rows as $r) {
            $used[$r->reward_type][$r->period_key] = (float) $r->used;
        }
        $out = [];
        foreach (self::BUDGETED as $type) {
            $out[] = [
                'type' => $type,
                'daily' => ['used' => $used[$type][$dKey] ?? 0.0, 'cap' => self::cap($scope, $type, 'daily'), 'resetsAt' => $dEnd->toIso8601String()],
                'weekly' => ['used' => $used[$type][$wKey] ?? 0.0, 'cap' => self::cap($scope, $type, 'weekly'), 'resetsAt' => $wEnd->toIso8601String()],
            ];
        }

        return $out;
    }

    /** Amount per budget type of a rewards list. */
    private static function amounts(array $rewards): array
    {
        $sum = [];
        foreach ($rewards as $r) {
            $t = $r['type'] ?? '';
            if (in_array($t, self::BUDGETED, true)) {
                $sum[$t] = ($sum[$t] ?? 0) + (float) $r['amount'];
            }
        }

        return $sum;
    }

    /**
     * Would these rewards fit in the budgets? Read-only (no lock) — use reserve() inside the paying transaction.
     * Returns null when OK, else ['type','window','cap','used','resetsAt'].
     */
    public static function budgetProblem(string $scope, array $rewards): ?array
    {
        return self::reserve($scope, $rewards, false);
    }

    /**
     * Check and (when $commit) consume budget atomically. MUST run inside DB::transaction when committing.
     * Counter rows are locked in a fixed order to avoid deadlocks.
     */
    public static function reserve(string $scope, array $rewards, bool $commit = true): ?array
    {
        $amounts = self::amounts($rewards);
        if ($amounts === []) {
            return null;
        }
        ksort($amounts);
        $windows = ['daily' => Period::day(), 'weekly' => Period::week()];
        $locked = [];
        foreach ($amounts as $type => $amount) {
            foreach ($windows as $wName => [, $end, $key]) {
                $cap = self::cap($scope, $type, $wName);
                if ($cap <= 0 && ! $commit) {
                    continue;
                }
                if ($commit) {
                    DB::table('reward_budget_counters')->insertOrIgnore(['scope' => $scope, 'reward_type' => $type, 'period_key' => $key, 'used' => 0, 'created_at' => now(), 'updated_at' => now()]);
                    $row = DB::table('reward_budget_counters')->where('scope', $scope)->where('reward_type', $type)->where('period_key', $key)->lockForUpdate()->first();
                } else {
                    $row = DB::table('reward_budget_counters')->where('scope', $scope)->where('reward_type', $type)->where('period_key', $key)->first();
                }
                $used = (float) ($row->used ?? 0);
                if ($cap > 0 && $used + $amount > $cap + 0.0001) {
                    return ['type' => $type, 'window' => $wName, 'cap' => $cap, 'used' => $used, 'resetsAt' => $end->toIso8601String()];
                }
                if ($commit && $row) {
                    $locked[] = [$row->id, $amount];
                }
            }
        }
        foreach ($locked as [$id, $amount]) {
            DB::table('reward_budget_counters')->where('id', $id)->update(['used' => DB::raw('used + '.((float) $amount)), 'updated_at' => now()]);
        }

        return null;
    }

    /** Admin budget override: count the usage without enforcing caps (inside a transaction). */
    public static function reserveForce(string $scope, array $rewards): void
    {
        foreach (self::amounts($rewards) as $type => $amount) {
            foreach ([Period::day()[2], Period::week()[2]] as $key) {
                DB::table('reward_budget_counters')->insertOrIgnore(['scope' => $scope, 'reward_type' => $type, 'period_key' => $key, 'used' => 0, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('reward_budget_counters')->where('scope', $scope)->where('reward_type', $type)->where('period_key', $key)
                    ->update(['used' => DB::raw('used + '.((float) $amount)), 'updated_at' => now()]);
            }
        }
    }

    // ------------------------------------------------------------------ grants

    /**
     * Pay a list of rewards. Call inside DB::transaction. Idempotent per ($keyBase, index).
     * $ctx: ['title' => mission title / prize label, 'source' => 'mission'|'spin'|'admin', 'ref' => source id, 'demo' => bool]
     *
     * @return array<int,array{type:string,amount:float,label:string,ref:?string}>
     */
    public static function grantAll(int $userId, array $rewards, string $keyBase, array $ctx): array
    {
        $out = [];
        foreach (array_values($rewards) as $i => $r) {
            $out[] = self::grant($userId, $r, "{$keyBase}:r{$i}", $ctx);
        }

        return $out;
    }

    public static function grant(int $userId, array $r, string $key, array $ctx): array
    {
        $existing = EngagementRewardGrant::where('idempotency_key', $key)->first();
        if ($existing) {
            return ['type' => $existing->reward_type, 'amount' => (float) $existing->amount, 'label' => (string) $existing->label, 'ref' => $existing->ref, 'duplicate' => true];
        }
        $source = (string) ($ctx['source'] ?? 'mission');
        $title = (string) ($ctx['title'] ?? '');
        $demo = (bool) ($ctx['demo'] ?? false);
        $type = (string) $r['type'];
        $amount = (float) ($r['amount'] ?? 0);
        $ref = null;
        $meta = [];

        switch ($type) {
            case 'bac':
                $u = User::whereKey($userId)->lockForUpdate()->firstOrFail();
                $before = (float) $u->balance;
                $after = round($before + $amount, 2);
                $u->balance = $after;
                $u->save();
                $entry = Ledger::transfer('platform:rewards', Ledger::userWallet($userId), $amount, $userId, $source === 'spin' ? 'spin' : 'mission', (string) ($ctx['ref'] ?? ''), 'reward:'.$key);
                BalanceHistory::create([
                    'user_id' => $userId, 'amount' => $amount, 'type' => 'engagement', 'balance_before' => $before, 'balance_after' => $after,
                    'detail' => $source === 'spin'
                        ? ['reason' => 'engagement_spin_reward', 'prizeLabel' => $title, 'refType' => 'spin', 'refId' => (string) ($ctx['ref'] ?? '')]
                        : ['reason' => 'engagement_reward', 'missionTitle' => $title, 'refType' => $source, 'refId' => (string) ($ctx['ref'] ?? '')],
                ]);
                $ref = (string) $entry->id;
                $meta['balanceAfter'] = $after;
                break;
            case 'xp':
                $ev = Xp::award($userId, $source === 'mission' ? 'mission.completed' : "{$source}.reward", (int) $amount, 'xp:'.$key, ['note' => $title, 'source' => $source === 'mission' ? null : $source, 'demo' => $demo]);
                $amount = (float) $ev->amount;   // M04 daily caps may reduce mission XP
                $ref = (string) $ev->id;
                if (! empty($ev->meta)) {
                    $m = is_array($ev->meta) ? $ev->meta : (json_decode((string) $ev->meta, true) ?: []);
                    if (! empty($m['capped'])) {
                        $meta['capped'] = $m['capped'];
                        $meta['requested'] = $m['requested'] ?? null;
                    }
                }
                break;
            case 'badge':
                $badgeId = (int) ($r['badgeId'] ?? 0);
                DB::table('user_engagement_badges')->insertOrIgnore(['user_id' => $userId, 'badge_id' => $badgeId, 'unlocked_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
                $ref = (string) $badgeId;
                break;
            case 'coupon':
                $ids = [];
                for ($n = 0; $n < max(1, (int) $amount); $n++) {
                    $c = UserCoupon::create([
                        'user_id' => $userId, 'code' => self::code('CPN'), 'type' => $r['couponType'] ?? 'percent', 'value' => (float) ($r['couponValue'] ?? 0),
                        'min_spend' => (float) ($r['couponMinSpend'] ?? 0), 'scope' => 'shop', 'title' => self::label(['amount' => 1] + $r),
                        'source' => $source, 'source_ref' => (string) ($ctx['ref'] ?? ''), 'status' => 'active',
                        'expires_at' => now()->addDays((int) ($r['days'] ?? 14)), 'is_demo' => $demo,
                    ]);
                    $ids[] = $c->id;
                }
                $ref = implode(',', $ids);
                break;
            case 'ticket':
                $ids = [];
                for ($n = 0; $n < max(1, (int) $amount); $n++) {
                    $t = UserTicket::create([
                        'user_id' => $userId, 'code' => self::code('TKT'), 'title' => self::label(['amount' => 1] + $r), 'game_id' => $r['gameId'] ?? null,
                        'max_entry_fee' => (float) ($r['maxEntryFee'] ?? 0), 'source' => $source, 'source_ref' => (string) ($ctx['ref'] ?? ''),
                        'status' => 'available', 'expires_at' => now()->addDays((int) ($r['days'] ?? 14)), 'is_demo' => $demo,
                    ]);
                    $ids[] = $t->id;
                }
                $ref = implode(',', $ids);
                break;
            case 'spin':
                $ids = [];
                for ($n = 0; $n < max(1, (int) $amount); $n++) {
                    $ids[] = Spin::enqueue($userId, $source, (string) ($ctx['ref'] ?? ''), "spinq:{$key}:{$n}", true, $demo);
                }
                $ref = implode(',', array_filter($ids));
                break;
        }

        $label = self::label(['amount' => $amount] + $r);
        DB::table('engagement_reward_grants')->insertOrIgnore([
            'user_id' => $userId, 'source' => $source, 'source_ref' => (string) ($ctx['ref'] ?? ''), 'reward_type' => $type,
            'amount' => $amount, 'label' => Str::limit($label, 120, ''), 'ref' => $ref, 'idempotency_key' => $key,
            'meta' => $meta ? json_encode($meta) : null, 'is_demo' => $demo, 'created_at' => now(),
        ]);

        return ['type' => $type, 'amount' => $amount, 'label' => $label, 'ref' => $ref] + $meta;
    }

    public static function code(string $prefix): string
    {
        return $prefix.'-'.strtoupper(Str::random(4)).'-'.strtoupper(Str::random(4));
    }

    // ------------------------------------------------------------------ tickets (match join)

    /**
     * Module 1 join hook: consume the best matching available ticket for this match (cheapest that covers the fee).
     * Call INSIDE the join transaction (rolls back with it). Returns the ticket id or null. Never throws.
     */
    public static function consumeTicketForJoin(int $userId, object $match, bool $requested): ?int
    {
        try {
            if (! $requested || ! Settings::enabled('missions') || ! (bool) Settings::get('missions.tickets_enabled', true)) {
                return null;
            }
            $fee = (float) ($match->entry_fee ?? 0);
            $t = UserTicket::where('user_id', $userId)->where('status', 'available')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->where(fn ($q) => $q->whereNull('game_id')->orWhere('game_id', (int) ($match->game_id ?? 0)))
                ->where('max_entry_fee', '>=', $fee)
                ->orderBy('max_entry_fee')->orderBy('expires_at')->lockForUpdate()->first();
            if (! $t) {
                return null;
            }
            $t->status = 'used';
            $t->used_at = now();
            $t->used_match_id = (int) $match->id;
            $t->save();

            return (int) $t->id;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** Module 1 leave hook: give the ticket back if the player leaves a match they joined with it. Never throws. */
    public static function restoreTicketOnLeave(int $userId, int $matchId): void
    {
        try {
            UserTicket::where('user_id', $userId)->where('used_match_id', $matchId)->where('status', 'used')
                ->update(['status' => 'available', 'used_at' => null, 'used_match_id' => null, 'updated_at' => now()]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Available ticket that would cover a match (for check-join UI). */
    public static function ticketFor(int $userId, object $match): ?UserTicket
    {
        if (! Settings::enabled('missions') || ! (bool) Settings::get('missions.tickets_enabled', true)) {
            return null;
        }

        return UserTicket::where('user_id', $userId)->where('status', 'available')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where(fn ($q) => $q->whereNull('game_id')->orWhere('game_id', (int) ($match->game_id ?? 0)))
            ->where('max_entry_fee', '>=', (float) ($match->entry_fee ?? 0))
            ->orderBy('max_entry_fee')->first();
    }
}
