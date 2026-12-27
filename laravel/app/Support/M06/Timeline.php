<?php

namespace App\Support\M06;

use App\Models\BalanceHistory;
use App\Models\DepositHistory;
use App\Models\ShopOrder;
use App\Models\User;
use App\Models\UserTransferHistory;
use App\Models\WalletHold;
use App\Models\WithdrawalHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Module 06 — unified transaction timeline (deposits, withdrawals, transfers, shop orders, and every other balance
 * movement from balance_histories: match fees/prizes, rewards, refunds, adjustments). Used by the player wallet
 * (owner-scoped) and the admin transaction search (all users, demo excluded unless asked).
 *
 * Pagination over the union: each source returns its newest page*perPage rows; they are merged by time and sliced.
 */
class Timeline
{
    public const KINDS = ['deposit', 'withdrawal', 'transfer', 'order', 'game', 'reward'];

    /**
     * @param array{userId?:int|null, kind?:string, status?:string, q?:string, from?:string, to?:string, page?:int,
     *              perPage?:int, showDemo?:bool, admin?:bool} $f
     * @return array{results:list<array>, total:int, page:int, perPage:int, lastPage:int}
     */
    public static function query(array $f): array
    {
        $page = max(1, (int) ($f['page'] ?? 1));
        $per = max(1, min(100, (int) ($f['perPage'] ?? 20)));
        $take = min(5000, $page * $per);
        $kind = (string) ($f['kind'] ?? '');
        $kinds = $kind && in_array($kind, self::KINDS, true) ? [$kind] : self::KINDS;
        // Gaming shop purchases use balance receipts, separate from BAC pack orders.
        if ($kind === 'order') {
            $kinds[] = 'market';
        }
        $q = trim((string) ($f['q'] ?? ''));
        $refKind = null;
        $refId = null;
        if (preg_match('/^(DEP|WDR|TRF|ORD|BAL)-0*(\d+)$/i', $q, $m)) {
            $refKind = ['DEP' => 'deposit', 'WDR' => 'withdrawal', 'TRF' => 'transfer', 'ORD' => 'order', 'BAL' => 'balance'][strtoupper($m[1])];
            $refId = (int) $m[2];
        }

        $rows = [];
        $total = 0;
        foreach ($kinds as $k) {
            if ($refKind && ! ($refKind === $k || ($refKind === 'balance' && in_array($k, ['game', 'reward', 'market'], true)))) {
                continue;
            }
            $b = self::source($k, $f, $q, $refId);
            if (! $b) {
                continue;
            }
            $total += (clone $b)->count();
            foreach ($b->orderByDesc('created_at')->orderByDesc('id')->limit($take)->get() as $r) {
                $rows[] = self::row($k === 'market' ? 'reward' : $k, $r, $f['userId'] ?? null);
            }
        }
        usort($rows, fn ($a, $b) => strcmp((string) $b['createdAt'], (string) $a['createdAt']) ?: strcmp($b['key'], $a['key']));
        $slice = array_slice($rows, ($page - 1) * $per, $per);
        if (! empty($f['admin']) && $slice) {
            $ids = [];
            foreach ($slice as $r) {
                $ids[] = $r['userId'];
                if (! empty($r['counterpartyId'])) {
                    $ids[] = $r['counterpartyId'];
                }
            }
            $names = User::whereIn('id', array_unique(array_filter($ids)))->pluck('username', 'id');
            foreach ($slice as &$r) {
                $r['username'] = $names[$r['userId']] ?? null;
            }
            unset($r);
        }

        return ['results' => array_values($slice), 'total' => $total, 'page' => $page, 'perPage' => $per, 'lastPage' => max(1, (int) ceil($total / $per))];
    }

    private static function dates(Builder $b, array $f): Builder
    {
        if (! empty($f['from']) && strtotime((string) $f['from'])) {
            $b->where('created_at', '>=', Carbon::parse((string) $f['from'])->startOfDay());
        }
        if (! empty($f['to']) && strtotime((string) $f['to'])) {
            $b->where('created_at', '<=', Carbon::parse((string) $f['to'])->endOfDay());
        }

        return $b;
    }

    private static function statusIn(string $status, string $kind): ?array
    {
        if ($status === '') {
            return null;
        }
        $map = [
            'pending' => ['deposit' => ['pending'], 'withdrawal' => ['pending', 'processing'], 'transfer' => [], 'order' => ['pending']],
            'on_hold' => ['deposit' => [], 'withdrawal' => ['on_hold'], 'transfer' => ['on_hold'], 'order' => []],
            'completed' => ['deposit' => ['completed'], 'withdrawal' => ['completed'], 'transfer' => ['completed'], 'order' => ['completed', 'paid', 'delivered']],
            'rejected' => ['deposit' => ['rejected'], 'withdrawal' => ['rejected'], 'transfer' => ['rejected'], 'order' => ['rejected', 'cancelled', 'failed']],
        ];

        return $map[$status][$kind] ?? [$status];
    }

    private static function source(string $k, array $f, string $q, ?int $refId): ?Builder
    {
        $uid = $f['userId'] ?? null;
        $demo = ! empty($f['showDemo']);
        $status = (string) ($f['status'] ?? '');
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';

        if ($k === 'deposit') {
            $b = DepositHistory::query()->when($uid, fn ($x) => $x->where('user_id', $uid))->when(! $demo, fn ($x) => $x->where('is_demo', false));
            if (($s = self::statusIn($status, $k)) !== null) {
                $s ? $b->whereIn('status', $s) : $b->whereRaw('1 = 0');
            }
            if ($refId) {
                $b->whereKey($refId);
            } elseif ($q !== '') {
                $b->where(fn ($x) => $x->where('transaction_id', 'like', $like)->orWhere('from_address', 'like', $like)->orWhere('coupon_code', 'like', $like));
            }

            return self::dates($b, $f);
        }
        if ($k === 'withdrawal') {
            $b = WithdrawalHistory::query()->when($uid, fn ($x) => $x->where('user_id', $uid))->when(! $demo, fn ($x) => $x->where('is_demo', false));
            if (($s = self::statusIn($status, $k)) !== null) {
                $s ? $b->whereIn('status', $s) : $b->whereRaw('1 = 0');
            }
            if ($refId) {
                $b->whereKey($refId);
            } elseif ($q !== '') {
                $b->where(fn ($x) => $x->where('transaction_hash', 'like', $like)->orWhere('wallet_address', 'like', $like)->orWhere('wallet_type', 'like', $like));
            }

            return self::dates($b, $f);
        }
        if ($k === 'transfer') {
            $b = UserTransferHistory::query()->when($uid, fn ($x) => $x->where(fn ($y) => $y->where('sender_id', $uid)->orWhere('recipient_id', $uid)))
                ->when(! $demo, fn ($x) => $x->where('is_demo', false));
            if (($s = self::statusIn($status, $k)) !== null) {
                $s ? $b->whereIn('status', $s) : $b->whereRaw('1 = 0');
            }
            if ($refId) {
                $b->whereKey($refId);
            } elseif ($q !== '') {
                $ids = User::where('username', 'like', $like)->limit(50)->pluck('id');
                $b->where(fn ($x) => $x->where('note', 'like', $like)->orWhereIn('sender_id', $ids)->orWhereIn('recipient_id', $ids));
            }

            return self::dates($b, $f);
        }
        if ($k === 'order') {
            if ($q !== '' && ! $refId) {
                return null;
            }
            $b = ShopOrder::query()->when($uid, fn ($x) => $x->where('user_id', $uid));
            if (! $demo && ($dIds = Demo::userIds())) {
                $b->whereNotIn('user_id', $dIds);
            }
            if (($s = self::statusIn($status, $k)) !== null) {
                $s ? $b->whereIn('status', $s) : $b->whereRaw('1 = 0');
            }
            if ($refId) {
                $b->whereKey($refId);
            }

            return self::dates($b, $f);
        }
        // game / reward: balance movements not represented by a deposit / withdrawal / transfer record
        if ($status !== '' && $status !== 'completed') {
            return null;
        }
        if ($q !== '' && ! $refId) {
            return null;
        }
        $b = BalanceHistory::query()->when($uid, fn ($x) => $x->where('user_id', $uid))
            ->whereNull('detail->depositId')->whereNull('detail->withdrawalId')->whereNull('detail->transferId');
        if (! $demo && ($dIds = Demo::userIds())) {
            $b->whereNotIn('user_id', $dIds);
        }
        if ($refId) {
            $b->whereKey($refId);
        }
        $shopReasons = ['market_purchase', 'market_refund'];
        if ($k === 'market') {
            return self::dates($b->whereIn('detail->reason', $shopReasons), $f);
        }
        if ($k === 'reward' && ($f['kind'] ?? '') === 'reward') {
            $b->where(fn ($query) => $query->whereNull('detail->reason')->orWhereNotIn('detail->reason', $shopReasons));
        }
        $game = fn ($x) => $x->where('type', 'like', 'match%')->orWhere('type', 'like', 'duel%')->orWhere('detail->reason', 'like', 'match%');
        $k === 'game' ? $b->where($game) : $b->whereNot($game);

        return self::dates($b, $f);
    }

    private static function row(string $k, $r, ?int $me): array
    {
        $base = ['key' => $k.':'.$r->id, 'kind' => $k, 'id' => (string) $r->id, 'createdAt' => $r->created_at?->toIso8601String(), 'receipt' => true];
        if ($k === 'deposit') {
            return $base + [
                'reference' => Money::ref('deposit', $r->id), 'userId' => (int) $r->user_id,
                'title' => 'Deposit'.($r->payment_channel ? ' · '.(Present::deposit($r)['channelName'] ?? '') : ''),
                'status' => $r->status, 'direction' => 'in',
                'amountBac' => Money::r((float) $r->coin_amount + (float) $r->bonus_coins), 'bonusBac' => (float) $r->bonus_coins, 'feeBac' => (float) $r->fee_bac,
                'fiatAmount' => $r->payment_amount !== null ? (float) $r->payment_amount : null, 'currency' => $r->payment_currency,
                'txid' => $r->transaction_id, 'note' => $r->rejection_reason, 'isDemo' => (bool) $r->is_demo,
            ];
        }
        if ($k === 'withdrawal') {
            $hold = $r->hold_id ? WalletHold::find($r->hold_id) : null;

            return $base + [
                'reference' => Money::ref('withdrawal', $r->id), 'userId' => (int) $r->user_id,
                'title' => 'Withdrawal · '.(Present::withdrawal($r)['channelName'] ?? $r->wallet_type),
                'status' => $r->status, 'direction' => 'out',
                'amountBac' => -1 * (float) $r->coin_amount, 'feeBac' => (float) $r->fee_bac, 'netBac' => $r->net_bac !== null ? (float) $r->net_bac : null,
                'fiatAmount' => $r->currency_amount !== null ? (float) $r->currency_amount : null, 'currency' => $r->currency_type,
                'txid' => $r->transaction_hash, 'note' => $r->rejection_reason === 'cancelled_by_user' ? 'Cancelled by you' : $r->rejection_reason,
                'hold' => $hold ? ['status' => $hold->status, 'reasons' => array_map(fn ($x) => $x['rule'] ?? '', $hold->reasons ?: [])] : null,
                'isDemo' => (bool) $r->is_demo,
            ];
        }
        if ($k === 'transfer') {
            $out = $me === null || (int) $r->sender_id === (int) $me;
            $other = $out ? $r->recipient_id : $r->sender_id;
            $name = User::whereKey($other)->value('username');

            return $base + [
                'reference' => Money::ref('transfer', $r->id), 'userId' => (int) ($me ?? $r->sender_id),
                'counterpartyId' => (int) $other, 'counterparty' => $name,
                'title' => ($out ? 'Sent to ' : 'Received from ').'@'.($name ?: '—'),
                'status' => $r->status, 'direction' => $out ? 'out' : 'in',
                'amountBac' => $out ? -1 * (float) $r->total_debited : (float) $r->amount, 'feeBac' => $out ? (float) $r->fee_amount : 0,
                'note' => $r->note, 'isDemo' => (bool) $r->is_demo,
            ];
        }
        if ($k === 'order') {
            return $base + [
                'reference' => Money::ref('order', $r->id), 'userId' => (int) $r->user_id,
                'title' => 'Shop order · '.number_format((float) $r->amount).' BAC pack',
                'status' => $r->status, 'direction' => 'in', 'amountBac' => (float) $r->amount,
                'fiatAmount' => (float) $r->price, 'currency' => $r->payment_method ?: null, 'isDemo' => false,
            ];
        }
        $d = (array) ($r->detail ?? []);
        $reason = (string) ($d['reason'] ?? $r->type);

        return $base + [
            'reference' => Money::ref('balance', $r->id), 'userId' => (int) $r->user_id,
            'title' => self::label($r->type, $reason, (string) ($d['note'] ?? $d['missionTitle'] ?? '')),
            'status' => 'completed', 'direction' => (float) $r->amount >= 0 ? 'in' : 'out',
            'amountBac' => (float) $r->amount, 'balanceAfter' => (float) $r->balance_after,
            'matchId' => isset($d['matchId']) ? (string) $d['matchId'] : null, 'isDemo' => false,
        ];
    }

    public static function label(string $type, string $reason, string $note = ''): string
    {
        $map = ['match_entry_fee' => 'Match entry fee', 'match_entry' => 'Match entry fee', 'match_leave_refund' => 'Match leave refund',
            'match_entry_refund' => 'Match entry refund', 'match_winnings' => 'Match prize', 'match_reward' => 'Match reward',
            'profile_reward' => 'Profile completion reward', 'engagement' => 'Mission reward', 'premium' => 'Premium membership',
            'refund' => 'Refund', 'admin_adjustment' => 'Admin adjustment', 'referral_commission' => 'Referral commission'];
        $base = $map[$reason] ?? $map[$type] ?? ucfirst(str_replace('_', ' ', $reason ?: $type));

        return $note !== '' ? $base.' · '.$note : $base;
    }
}
