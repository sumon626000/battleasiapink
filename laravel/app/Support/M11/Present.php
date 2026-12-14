<?php

namespace App\Support\M11;

use App\Models\MarketCode;
use App\Models\MarketOrder;
use App\Models\MarketOrderEvent;
use App\Models\MarketOrderItem;
use App\Models\MarketProduct;
use App\Models\MarketReview;
use App\Models\MarketSupplier;
use App\Models\User;

/** Module 11 — order serializers. Owner view masks account fields and never includes codes (separate reveal call). */
final class Present
{
    public static function order(MarketOrder $o, bool $staff = false, bool $detail = true): array
    {
        $items = MarketOrderItem::where('order_id', $o->id)->orderBy('id')->get();
        $products = MarketProduct::whereIn('id', $items->pluck('product_id')->unique())->get()->keyBy('id');
        $codeCounts = MarketCode::whereIn('order_item_id', $items->pluck('id'))->where('status', 'delivered')
            ->selectRaw('order_item_id, count(*) as n')->groupBy('order_item_id')->pluck('n', 'order_item_id');
        $reviewed = MarketReview::whereIn('order_item_id', $items->pluck('id'))->pluck('order_item_id')->map(fn ($x) => (int) $x)->all();
        $reviewWindow = (int) Catalog::s('review_window_days', 30);
        $disputeWindow = (int) Catalog::s('dispute_window_days', 14);

        $rows = $items->map(function (MarketOrderItem $it) use ($products, $codeCounts, $reviewed, $reviewWindow, $staff) {
            $p = $products[$it->product_id] ?? null;
            $schema = $p ? Catalog::fieldsFor($p, $it->game_key) : [];
            $row = [
                'id' => (string) $it->id, 'productId' => (string) $it->product_id, 'productSlug' => $p?->slug, 'productName' => $it->product_name,
                'variantId' => (string) $it->variant_id, 'variantName' => $it->variant_name, 'sku' => $it->sku, 'gameKey' => $it->game_key,
                'image' => $p?->image ?: '', 'quantity' => (int) $it->quantity, 'unitListBac' => (float) $it->unit_list_bac, 'unitPriceBac' => (float) $it->unit_price_bac,
                'discountBac' => (float) $it->discount_bac, 'totalBac' => (float) $it->total_bac, 'refundedBac' => (float) $it->refunded_bac,
                'status' => $it->status, 'deliveryMethod' => $it->delivery_method,
                'account' => Catalog::maskFields($it->account_fields, $schema),
                'deliveryNote' => $it->delivery_note, 'hasCodes' => $it->status === 'delivered' && (((int) ($codeCounts[$it->id] ?? 0)) > 0 || (bool) $it->delivery_payload),
                'codeViewedAt' => $it->code_viewed_at?->toIso8601String(), 'deliveredAt' => $it->delivered_at?->toIso8601String(),
                'failedReason' => $it->failed_reason, 'reviewed' => in_array((int) $it->id, $reviewed, true),
                'canReview' => Catalog::s('reviews_enabled', true) && $it->status === 'delivered' && ! in_array((int) $it->id, $reviewed, true)
                    && $it->delivered_at && $it->delivered_at->gt(now()->subDays($reviewWindow)),
            ];
            if ($staff) {
                $row += [
                    'accountRaw' => array_map(fn ($k, $v) => ['key' => (string) $k, 'label' => (string) (collect($schema)->firstWhere('key', $k)['label'] ?? $k), 'value' => (string) $v],
                        array_keys((array) $it->account_fields), array_values((array) $it->account_fields)),
                    'reservedCodes' => MarketCode::where('order_item_id', $it->id)->where('status', 'reserved')->count(),
                    'supplierId' => $it->supplier_id ? (string) $it->supplier_id : null,
                    'supplierName' => $it->supplier_id ? MarketSupplier::whereKey($it->supplier_id)->value('name') : null,
                    'supplierRef' => $it->supplier_ref, 'supplierCost' => $it->supplier_cost, 'supplierCostCurrency' => $it->supplier_cost_currency,
                    'priceSnapshot' => $it->price_snapshot, 'hasProof' => (bool) $it->proof_path, 'hasTypedCodes' => (bool) $it->delivery_payload,
                    'settleLedgerId' => $it->settle_ledger_id, 'refundLedgerId' => $it->refund_ledger_id, 'deliveredBy' => $it->delivered_by,
                ];
            }

            return $row;
        })->all();

        $delivered = $items->where('status', 'delivered');
        $lastDelivery = $delivered->max('delivered_at');
        $out = [
            'id' => (string) $o->id, 'orderNo' => $o->order_no, 'reference' => $o->order_no, 'status' => $o->status, 'paymentStatus' => $o->payment_status,
            'refundStatus' => $o->refund_status, 'itemsCount' => (int) $o->items_count, 'subtotalBac' => (float) $o->subtotal_bac, 'discountBac' => (float) $o->discount_bac,
            'totalBac' => (float) $o->total_bac, 'settledBac' => (float) $o->settled_bac, 'refundedBac' => (float) $o->refunded_bac,
            'createdAt' => $o->created_at?->toIso8601String(), 'completedAt' => $o->completed_at?->toIso8601String(), 'dueAt' => $o->due_at?->toIso8601String(),
            'publicNote' => $o->public_note, 'onHold' => $o->status === 'on_hold',
            'canCancel' => Catalog::s('buyer_cancel_enabled', true) && in_array($o->status, ['pending', 'on_hold'], true) && ! $o->claimed_at
                && $items->every(fn ($i) => $i->status === 'pending') && ! $o->is_demo,
            'canDispute' => $delivered->isNotEmpty() && $lastDelivery && \Illuminate\Support\Carbon::parse($lastDelivery)->gt(now()->subDays($disputeWindow)),
            'isDemo' => (bool) $o->is_demo,
            'items' => $rows,
            'summary' => $items->take(3)->map(fn ($i) => $i->variant_name.' × '.$i->quantity)->implode(', '),
            'image' => ($products[$items->first()?->product_id] ?? null)?->image ?: '',
        ];
        if ($detail) {
            $evq = MarketOrderEvent::where('order_id', $o->id)->orderBy('id');
            if (! $staff) {
                $evq->where('is_public', true);
            }
            $events = $evq->get();
            $names = $staff ? User::whereIn('id', $events->pluck('actor_id')->filter()->unique())->pluck('username', 'id') : collect();
            $out['timeline'] = $events->map(fn (MarketOrderEvent $e) => [
                'id' => (string) $e->id, 'type' => $e->type, 'itemId' => $e->item_id ? (string) $e->item_id : null, 'from' => $e->from_status, 'to' => $e->to_status,
                'reason' => $staff || ! in_array($e->type, ['claimed', 'assigned'], true) ? $e->reason : null,
                'actor' => $staff ? ($e->actor_id ? ($names[$e->actor_id] ?? '#'.$e->actor_id) : $e->actor_type) : $e->actor_type,
                'internal' => ! $e->is_public, 'at' => $e->created_at?->toIso8601String(),
            ] + ($staff ? ['meta' => $e->meta] : []))->all();
        }
        if ($staff) {
            $u = User::find($o->user_id);
            $out += [
                'user' => $u ? ['id' => (string) $u->id, 'username' => $u->username, 'email' => $u->email ? Catalog::mask((string) $u->email) : null,
                    'accountNumber' => $u->account_number, 'balance' => (float) $u->balance, 'createdAt' => $u->created_at?->toIso8601String()] : null,
                'holdReasons' => $o->hold_reasons ?: [], 'internalNote' => $o->internal_note, 'buyerNote' => $o->buyer_note,
                'assignedTo' => $o->assigned_to ? (string) $o->assigned_to : null,
                'assigneeName' => $o->assigned_to ? User::whereKey($o->assigned_to)->value('username') : null,
                'priority' => $o->priority, 'clientIp' => $o->client_ip, 'ledgerEntryId' => $o->ledger_entry_id,
                'balanceBefore' => (float) $o->balance_before, 'balanceAfter' => (float) $o->balance_after, 'displayRate' => $o->display_rate,
                'claimedAt' => $o->claimed_at?->toIso8601String(), 'overdue' => $o->due_at && $o->due_at->isPast() && in_array($o->status, ['pending', 'processing', 'action_required'], true),
                'disputeRefundableBac' => SupportLinks::refundable($o), 'disputeRefundedBac' => (float) $o->dispute_refunded_bac,
                'previousOrders' => MarketOrder::where('user_id', $o->user_id)->where('id', '!=', $o->id)->count(),
            ];
        }

        return $out;
    }
}
