<?php

namespace App\Support\M18;

use App\Models\BalanceHistory;
use App\Models\DepositHistory;
use App\Models\GameMatch;
use App\Models\MatchParticipant;
use App\Models\ShopItem;
use App\Models\ShopOrder;
use App\Models\WithdrawalHistory;

/**
 * Module 18 — generic links from a ticket / dispute to the thing it is about (`linked_type` + `linked_id`).
 * Every resolver checks OWNERSHIP: a player can only link their own match entry / transaction / order.
 *
 * Wave 3 (marketplace) can register its own type without touching this file:
 *   Linked::register('market_order', fn (string $id, ?int $userId) => [...describe or null...], fn (int $userId, int $limit) => [...list...]);
 */
final class Linked
{
    /** @var array<string, array{resolve: callable, list: ?callable}> */
    private static array $custom = [];

    public const TYPES = ['match', 'transaction', 'deposit', 'withdrawal', 'order'];

    public static function register(string $type, callable $resolve, ?callable $list = null): void
    {
        self::$custom[$type] = ['resolve' => $resolve, 'list' => $list];
    }

    public static function types(): array
    {
        return array_values(array_unique([...self::TYPES, ...array_keys(self::$custom)]));
    }

    /**
     * Describe a linked entity. $userId = owner check (null = staff, no check).
     *
     * @return array{type:string,id:string,label:string,sub:string,amount:?float,at:?string,userId:?string,meta:array}|null
     */
    public static function resolve(?string $type, ?string $id, ?int $userId = null): ?array
    {
        if (! $type || $id === null || $id === '') {
            return null;
        }
        if (isset(self::$custom[$type])) {
            $r = (self::$custom[$type]['resolve'])((string) $id, $userId);

            return is_array($r) ? $r : null;
        }
        if (! ctype_digit((string) $id)) {
            return null;
        }
        $iid = (int) $id;

        switch ($type) {
            case 'match':
                $m = GameMatch::find($iid);
                if (! $m) {
                    return null;
                }
                $p = $userId !== null ? MatchParticipant::where('match_id', $m->id)->where('user_id', $userId)->first() : null;
                if ($userId !== null && ! $p) {
                    return null;
                }

                return self::row('match', $m->id, (string) $m->match_name, 'Match #'.$m->id.' · '.(string) $m->status,
                    $p ? (float) $p->entry_fee : (float) $m->entry_fee, $m->match_schedule ? (string) $m->match_schedule : null, $p?->user_id,
                    ['entryFee' => (float) ($p->entry_fee ?? $m->entry_fee), 'placement' => $p?->placement, 'kills' => $p?->kills,
                        'status' => $m->status, 'winningsDistributed' => (bool) $m->winnings_distributed, 'entriesRefunded' => (bool) $m->entries_refunded]);
            case 'transaction':
                $b = BalanceHistory::find($iid);
                if (! $b || ($userId !== null && (int) $b->user_id !== $userId)) {
                    return null;
                }
                $d = (array) ($b->detail ?: []);
                $reason = (string) ($d['reason'] ?? $b->type);

                return self::row('transaction', $b->id, ucfirst(str_replace('_', ' ', $reason)), 'Transaction #'.$b->id.' · '.$b->type,
                    (float) $b->amount, $b->created_at?->toIso8601String(), $b->user_id, ['type' => $b->type, 'reason' => $reason]);
            case 'deposit':
                $d = DepositHistory::find($iid);
                if (! $d || ($userId !== null && (int) $d->user_id !== $userId)) {
                    return null;
                }

                return self::row('deposit', $d->id, 'Deposit '.($d->transaction_id ?: '#'.$d->id), 'Deposit #'.$d->id.' · '.$d->status,
                    (float) $d->coin_amount, $d->created_at?->toIso8601String(), $d->user_id, ['status' => $d->status, 'channel' => $d->payment_channel]);
            case 'withdrawal':
                $w = WithdrawalHistory::find($iid);
                if (! $w || ($userId !== null && (int) $w->user_id !== $userId)) {
                    return null;
                }

                return self::row('withdrawal', $w->id, 'Withdrawal #'.$w->id, 'Withdrawal · '.$w->status,
                    (float) $w->coin_amount, $w->created_at?->toIso8601String(), $w->user_id, ['status' => $w->status, 'wallet' => $w->wallet_type]);
            case 'order':
                $o = ShopOrder::find($iid);
                if (! $o || ($userId !== null && (int) $o->user_id !== $userId)) {
                    return null;
                }
                $item = $o->item_id ? ShopItem::find($o->item_id) : null;

                return self::row('order', $o->id, 'Order #'.$o->id.($item?->title ? ' · '.$item->title : ''), 'Order · '.(string) $o->status,
                    (float) $o->price, $o->created_at?->toIso8601String(), $o->user_id, ['status' => $o->status]);
        }

        return null;
    }

    /** Recent linkable items of a type for the player picker. */
    public static function listFor(string $type, int $userId, int $limit = 20): array
    {
        if (isset(self::$custom[$type]) && self::$custom[$type]['list']) {
            return (array) (self::$custom[$type]['list'])($userId, $limit);
        }
        $ids = match ($type) {
            'match' => MatchParticipant::where('user_id', $userId)->orderByDesc('id')->limit($limit)->pluck('match_id')->all(),
            'transaction' => BalanceHistory::where('user_id', $userId)->orderByDesc('id')->limit($limit)->pluck('id')->all(),
            'deposit' => DepositHistory::where('user_id', $userId)->orderByDesc('id')->limit($limit)->pluck('id')->all(),
            'withdrawal' => WithdrawalHistory::where('user_id', $userId)->orderByDesc('id')->limit($limit)->pluck('id')->all(),
            'order' => ShopOrder::where('user_id', $userId)->orderByDesc('id')->limit($limit)->pluck('id')->all(),
            default => [],
        };

        return array_values(array_filter(array_map(fn ($id) => self::resolve($type, (string) $id, $userId), $ids)));
    }

    private static function row(string $type, int|string $id, string $label, string $sub, ?float $amount, ?string $at, mixed $userId, array $meta): array
    {
        return ['type' => $type, 'id' => (string) $id, 'label' => mb_substr($label, 0, 160), 'sub' => $sub, 'amount' => $amount,
            'at' => $at, 'userId' => $userId !== null ? (string) $userId : null, 'meta' => $meta];
    }
}
