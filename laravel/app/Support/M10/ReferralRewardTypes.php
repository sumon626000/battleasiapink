<?php

namespace App\Support\M10;

use App\Models\BalanceHistory;
use App\Models\ReferralReward;
use App\Models\User;
use App\Support\Ledger;
use App\Support\Xp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Module 10 — grants / revokes one reward of a given type. Called INSIDE the engine's DB transaction with the
 * reward row locked. BAC goes through the ledger (Ledger::transfer + BalanceHistory) with a unique idempotency key.
 *
 * coupon / ticket / spin are fulfilled into tables owned by Modules 3/5 (`user_coupons`, `user_tickets`,
 * `user_spin_queue`). They are only offered when that table exists with a `user_id` column; otherwise the
 * type is reported as unavailable in admin and such rewards are stored with status `unavailable`.
 */
class ReferralRewardTypes
{
    public const TYPES = ['bac', 'xp', 'badge', 'coupon', 'ticket', 'spin'];

    public const LABELS = ['bac' => 'BAC', 'xp' => 'XP', 'badge' => 'Badge', 'coupon' => 'Coupon', 'ticket' => 'Ticket', 'spin' => 'Free spin'];

    /** Candidate fulfilment tables per external type (first existing wins). */
    private const TABLES = [
        'coupon' => ['user_coupons'],
        'ticket' => ['user_tickets'],
        'spin' => ['user_spin_queue'],
    ];

    /** @return array<string,array{type:string,label:string,available:bool,reason:?string,table:?string}> */
    public static function availability(): array
    {
        $out = [];
        foreach (self::TYPES as $t) {
            $table = null;
            $reason = null;
            $ok = true;
            if ($t === 'badge') {
                $ok = Schema::hasTable('user_engagement_badges') && DB::table('engagement_badges')->where('active', true)->exists();
                $reason = $ok ? null : 'No active badge exists (Engagement → Badges)';
            } elseif (isset(self::TABLES[$t])) {
                $table = self::tableFor($t);
                $ok = $table !== null && class_exists(\App\Support\M03\Rewards::class);
                $reason = $ok ? null : 'Not available yet — the '.self::LABELS[$t].' inventory (Module 3/5) is not installed';
            }
            $out[$t] = ['type' => $t, 'label' => self::LABELS[$t], 'available' => $ok, 'reason' => $reason, 'table' => $table];
        }

        return $out;
    }

    public static function available(string $type): bool
    {
        return (self::availability()[$type]['available'] ?? false) === true;
    }

    public static function tableFor(string $type): ?string
    {
        foreach (self::TABLES[$type] ?? [] as $t) {
            if (Schema::hasTable($t) && Schema::hasColumn($t, 'user_id')) {
                return $t;
            }
        }

        return null;
    }

    /** Normalise + validate a reward list from settings/campaigns. @return array{0:array,1:array<string>} */
    public static function normalise(mixed $list): array
    {
        $out = [];
        $errors = [];
        foreach ((array) $list as $i => $row) {
            if (! is_array($row)) {
                $errors[] = "Reward #".($i + 1).' must be an object';

                continue;
            }
            $type = strtolower((string) ($row['type'] ?? ''));
            $amount = (float) ($row['amount'] ?? 0);
            if (! in_array($type, self::TYPES, true)) {
                $errors[] = 'Reward #'.($i + 1).": unknown type '{$type}'";

                continue;
            }
            if ($amount <= 0 || $amount > 10000000) {
                $errors[] = 'Reward #'.($i + 1).': amount must be greater than 0';

                continue;
            }
            if ($type !== 'bac') {
                $amount = (float) (int) round($amount);
            }
            if ($type === 'badge' && empty($row['ref'])) {
                $errors[] = 'Reward #'.($i + 1).': badge rewards need "ref" (badge id)';

                continue;
            }
            $item = ['type' => $type, 'amount' => round($amount, 2), 'ref' => isset($row['ref']) ? substr((string) $row['ref'], 0, 120) : null];
            if ($type === 'coupon') {
                $cv = round((float) ($row['couponValue'] ?? 0), 2);
                $ct = ($row['couponType'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
                if ($cv <= 0 || ($ct === 'percent' && $cv > 100)) {
                    $errors[] = 'Reward #'.($i + 1).': coupon needs "couponValue" > 0 (percent ≤ 100)';

                    continue;
                }
                $item['amount'] = (float) max(1, min(10, (int) $amount));
                $item += ['couponType' => $ct, 'couponValue' => $cv, 'couponMinSpend' => max(0, round((float) ($row['couponMinSpend'] ?? 0), 2)),
                    'days' => max(1, min(365, (int) ($row['days'] ?? 14)))];
            } elseif ($type === 'ticket') {
                $item['amount'] = (float) max(1, min(10, (int) $amount));
                $item += ['maxEntryFee' => max(0, round((float) ($row['maxEntryFee'] ?? 0), 2)), 'gameId' => ! empty($row['gameId']) ? (int) $row['gameId'] : null,
                    'days' => max(1, min(365, (int) ($row['days'] ?? 14)))];
            } elseif ($type === 'spin') {
                $item['amount'] = (float) max(1, min(10, (int) $amount));
            }
            $out[] = $item;
        }

        return [$out, $errors];
    }

    public static function label(string $kind, float $amount, ?string $ref = null): string
    {
        $n = $kind === 'bac' ? rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.') : (string) (int) $amount;

        return match ($kind) {
            'bac' => "{$n} BAC",
            'xp' => "{$n} XP",
            'badge' => 'Badge'.($ref ? " #{$ref}" : ''),
            'spin' => $n.' free spin'.((int) $amount === 1 ? '' : 's'),
            'ticket' => $n.' ticket'.((int) $amount === 1 ? '' : 's'),
            'coupon' => 'Coupon'.($ref ? " {$ref}" : ''),
            default => "{$n} {$kind}",
        };
    }

    /**
     * Grant a reward (inside the caller's transaction, reward row locked). Returns meta to store on the reward.
     * Throws RuntimeException('unavailable: …') when the type cannot be fulfilled.
     */
    public static function grant(ReferralReward $r): array
    {
        $uid = (int) $r->user_id;
        $key = 'referral-reward:'.$r->idempotency_key;

        switch ($r->kind) {
            case 'bac':
                $user = User::whereKey($uid)->lockForUpdate()->first();
                if (! $user) {
                    throw new RuntimeException('unavailable: user not found');
                }
                $existing = \App\Models\LedgerEntry::where('idempotency_key', $key)->first();
                if ($existing) {
                    return ['ledgerEntryId' => $existing->id, 'replayed' => true];
                }
                $before = (float) $user->balance;
                $user->balance = round($before + $r->amount, 2);
                $user->save();
                $entry = Ledger::transfer('platform:referral', Ledger::userWallet($uid), (float) $r->amount, $uid, 'referral_reward', (string) $r->id, $key);
                BalanceHistory::create([
                    'user_id' => $uid, 'amount' => (float) $r->amount, 'type' => 'earning',
                    'balance_before' => $before, 'balance_after' => (float) $user->balance,
                    'detail' => [
                        'reason' => $r->side === 'milestone' ? 'engagement_referral_reward' : 'referral_bonus',
                        'referralRewardId' => (string) $r->id, 'side' => $r->side,
                        'referralTierTitle' => $r->meta['milestoneTitle'] ?? null,
                        'note' => 'Referral reward ('.$r->side.')',
                    ],
                ]);

                return ['ledgerEntryId' => $entry->id];

            case 'xp':
                $ev = Xp::award($uid, 'referral_qualified', (int) $r->amount, $key, ['referralRewardId' => (string) $r->id, 'side' => $r->side]);

                return ['xpEventId' => $ev->id, 'xpAwarded' => (int) $ev->amount, 'xpCapped' => $ev->meta['capped'] ?? null];

            case 'badge':
                $badgeId = (int) $r->ref;
                if (! $badgeId || ! DB::table('engagement_badges')->where('id', $badgeId)->exists()) {
                    throw new RuntimeException('unavailable: badge not found');
                }
                DB::table('user_engagement_badges')->insertOrIgnore([
                    'user_id' => $uid, 'badge_id' => $badgeId, 'unlocked_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);

                return ['badgeId' => $badgeId];

            default:
                $table = self::tableFor($r->kind);
                if (! $table || ! class_exists(\App\Support\M03\Rewards::class)) {
                    throw new RuntimeException('unavailable: '.self::LABELS[$r->kind].' inventory not installed');
                }
                $params = (array) ($r->meta['params'] ?? []);
                if ($r->kind === 'coupon' && empty($params['couponValue'])) {
                    throw new RuntimeException('unavailable: coupon reward has no value configured');
                }
                // Module 03 owns coupons / match tickets / spin queue: grant through its idempotent helper.
                $g = \App\Support\M03\Rewards::grant($uid, ['type' => $r->kind, 'amount' => (int) $r->amount] + $params, 'referral:'.$r->idempotency_key,
                    ['source' => 'referral', 'ref' => (string) $r->id, 'title' => 'Referral reward', 'demo' => (bool) $r->is_demo]);

                return ['table' => $table, 'rowIds' => $g['ref'] ?? null, 'grantLabel' => $g['label'] ?? null];
        }
    }

    /** Correction for a credited reward (new rows only — the original ledger/XP rows are never edited). */
    public static function revoke(ReferralReward $r, bool $allowNegative): array
    {
        $uid = (int) $r->user_id;
        $key = 'referral-reversal:'.$r->id;
        switch ($r->kind) {
            case 'bac':
                $user = User::whereKey($uid)->lockForUpdate()->first();
                $existing = \App\Models\LedgerEntry::where('idempotency_key', $key)->first();
                if ($existing) {
                    return ['reversalLedgerEntryId' => $existing->id, 'replayed' => true];
                }
                $before = (float) $user->balance;
                $take = $allowNegative ? (float) $r->amount : max(0.0, min((float) $r->amount, $before));
                $shortfall = round((float) $r->amount - $take, 2);
                $entryId = null;
                if ($take > 0) {
                    $user->balance = round($before - $take, 2);
                    $user->save();
                    $entry = Ledger::transfer(Ledger::userWallet($uid), 'platform:referral', $take, $uid, 'referral_reversal', (string) $r->id, $key);
                    $entryId = $entry->id;
                    BalanceHistory::create([
                        'user_id' => $uid, 'amount' => $take, 'type' => 'withdraw',
                        'balance_before' => $before, 'balance_after' => (float) $user->balance,
                        'detail' => ['reason' => 'referral_reversal', 'referralRewardId' => (string) $r->id, 'note' => 'Referral reward reversed'],
                    ]);
                }

                return ['reversalLedgerEntryId' => $entryId, 'reversed' => $take, 'shortfall' => $shortfall];

            case 'xp':
                $awarded = (int) ($r->meta['xpAwarded'] ?? $r->amount);
                if ($awarded > 0) {
                    $ev = Xp::award($uid, 'referral_reversal', -$awarded, $key, ['referralRewardId' => (string) $r->id]);

                    return ['xpReversalEventId' => $ev->id, 'reversed' => $awarded];
                }

                return ['reversed' => 0];

            case 'badge':
                $n = DB::table('user_engagement_badges')->where('user_id', $uid)->where('badge_id', (int) $r->ref)->delete();

                return ['badgeRemoved' => $n > 0];

            default:
                $table = $r->meta['table'] ?? self::tableFor($r->kind);
                $ids = array_filter(array_map('intval', explode(',', (string) ($r->meta['rowIds'] ?? ''))));
                if ($table && $ids && Schema::hasTable($table)) {
                    // only items the player has not used yet can be taken back
                    $open = $r->kind === 'spin' ? ['queued'] : ($r->kind === 'ticket' ? ['available'] : ['active']);
                    $n = DB::table($table)->whereIn('id', $ids)->where('user_id', $uid)->whereIn('status', $open)
                        ->update(['status' => $r->kind === 'spin' ? 'expired' : 'revoked', 'updated_at' => now()]);

                    return ['revoked' => $n, 'alreadyUsed' => count($ids) - $n];
                }

                return ['revoked' => 0, 'note' => 'Item could not be revoked automatically'];
        }
    }
}
