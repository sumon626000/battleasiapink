<?php

namespace App\Support\M11;

use App\Models\Dispute;
use App\Models\MarketOrder;
use App\Models\MarketOrderItem;
use App\Support\M18\Disputes;
use App\Support\M18\Linked;
use Throwable;

/**
 * Module 11 ⇄ Module 18: a marketplace order can be linked from a support ticket / dispute as `market_order:{id}`.
 * Dispute refunds come out of `platform:market_revenue` (the order was already settled) and are capped at
 * settled BAC minus earlier dispute refunds, so the same money can never be returned twice. The order row is updated
 * inside M18's own money transaction (the 'account' call), so ledger + order stay consistent.
 */
final class SupportLinks
{
    public const TYPE = 'market_order';

    public static function register(): void
    {
        if (! class_exists(Linked::class)) {
            return;
        }
        Linked::register(self::TYPE, [self::class, 'resolve'], [self::class, 'listFor']);
        Disputes::registerRefundSource(self::TYPE, [self::class, 'refundSource']);
    }

    public static function resolve(string $id, ?int $userId): ?array
    {
        if (! ctype_digit($id)) {
            return null;
        }
        try {
            $o = MarketOrder::find((int) $id);
        } catch (Throwable) {
            return null; // table missing before migration
        }
        if (! $o || ($userId !== null && (int) $o->user_id !== $userId)) {
            return null;
        }
        $names = MarketOrderItem::where('order_id', $o->id)->orderBy('id')->limit(3)->get(['product_name', 'variant_name', 'quantity'])
            ->map(fn ($i) => $i->variant_name.' × '.$i->quantity)->implode(', ');

        return ['type' => self::TYPE, 'id' => (string) $o->id, 'label' => mb_substr('Order '.$o->order_no.($names ? ' · '.$names : ''), 0, 160),
            'sub' => 'Gaming shop · '.str_replace('_', ' ', (string) $o->status), 'amount' => round((float) $o->total_bac - (float) $o->refunded_bac, 2),
            'at' => $o->created_at?->toIso8601String(), 'userId' => (string) $o->user_id,
            'meta' => ['orderNo' => $o->order_no, 'status' => $o->status, 'paymentStatus' => $o->payment_status, 'settledBac' => (float) $o->settled_bac,
                'refundedBac' => (float) $o->refunded_bac, 'disputeRefundableBac' => self::refundable($o)]];
    }

    public static function listFor(int $userId, int $limit = 20): array
    {
        try {
            $ids = MarketOrder::where('user_id', $userId)->orderByDesc('id')->limit($limit)->pluck('id')->all();
        } catch (Throwable) {
            return [];
        }

        return array_values(array_filter(array_map(fn ($id) => self::resolve((string) $id, $userId), $ids)));
    }

    public static function refundable(MarketOrder $o): float
    {
        return max(0, round((float) $o->settled_bac - (float) $o->dispute_refunded_bac, 2));
    }

    /** M18 refund source. mode 'validate' => null|error string; mode 'account' => ledger account to pay from. */
    public static function refundSource(Dispute $d, float $amount, string $mode)
    {
        if ($mode === 'validate') {
            $o = MarketOrder::find((int) $d->linked_id);
            if (! $o || (int) $o->user_id !== (int) $d->user_id) {
                return 'The linked order no longer belongs to this player; a refund is not possible';
            }
            if ($o->is_demo) {
                return 'Demo orders cannot be refunded';
            }
            $max = self::refundable($o);
            if ($max <= 0) {
                return 'Nothing delivered on this order is left to refund (undelivered items are refunded automatically when they fail)';
            }
            if ($amount > $max + 0.0001) {
                return 'A refund cannot exceed the delivered, not yet refunded amount ('.number_format($max, 2).' BAC)';
            }

            return null;
        }
        // 'account' — runs inside M18's DB::transaction: record the refund on the order atomically with the ledger row
        $o = MarketOrder::whereKey((int) $d->linked_id)->lockForUpdate()->first();
        if ($o) {
            $o->dispute_refunded_bac = round((float) $o->dispute_refunded_bac + $amount, 2);
            $o->refunded_bac = round((float) $o->refunded_bac + $amount, 2);
            $o->refund_status = $o->refunded_bac + 0.0001 >= (float) $o->total_bac ? 'refunded' : 'partially_refunded';
            $o->save();
            Orders::event($o, null, 'dispute_refund', null, null, null, 'staff', 'Refund after dispute '.($d->case_number ?: 'D-'.$d->id), true,
                ['amount' => $amount, 'disputeId' => (string) $d->id]);
        }

        return 'platform:market_revenue';
    }
}
