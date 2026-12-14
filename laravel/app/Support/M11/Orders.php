<?php

namespace App\Support\M11;

use App\Models\BalanceHistory;
use App\Models\MarketCode;
use App\Models\MarketOrder;
use App\Models\MarketOrderEvent;
use App\Models\MarketOrderItem;
use App\Models\MarketProduct;
use App\Models\MarketVariant;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Support\Audit;
use App\Support\Events;
use App\Support\Ledger;
use App\Support\M11\Suppliers\Suppliers;
use App\Support\Realtime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Module 11 — order lifecycle. Money path (all inside DB::transaction + row locks, idempotent ledger keys):
 *   checkout   user:{id}:wallet      -> platform:market_escrow   (payment HELD)          key mkt-pay:{orderKey}
 *   delivered  platform:market_escrow -> platform:market_revenue (item SETTLED)          key mkt-settle:{itemId}
 *   fail/cancel platform:market_escrow -> user:{id}:wallet       (item RELEASED, once)   key mkt-refund:{itemId}
 *   dispute    platform:market_revenue -> user wallet            (M18 outcome, capped by SupportLinks)
 * Item states: pending -> processing -> delivered | failed | cancelled. Order status is derived from its items plus
 * the staff flags on_hold / action_required. Every change writes an append-only market_order_events row.
 */
final class Orders
{
    public const ESCROW = 'platform:market_escrow';

    public const REVENUE = 'platform:market_revenue';

    public const ACTIVE = ['pending', 'processing'];

    // ------------------------------------------------------------------ checkout

    /**
     * @param  array<int, array{variantId:mixed, quantity:mixed, fields:mixed}>  $lines
     * @return array{order: MarketOrder, duplicate: bool}
     */
    public static function checkout(User $user, array $lines, string $clientKey, ?float $expectedTotal, ?string $note, ?Request $req = null): array
    {
        if (! preg_match('/^[A-Za-z0-9._:-]{8,100}$/', $clientKey)) {
            throw new MarketError('A valid Idempotency-Key header is required', 422, 'idempotency_key');
        }
        $uid = (int) $user->id;
        $key = "mkt:{$uid}:{$clientKey}";
        $existing = MarketOrder::where('idempotency_key', $key)->first();
        if ($existing) {
            return ['order' => $existing, 'duplicate' => true];
        }
        if (! Catalog::s('enabled', true)) {
            throw new MarketError('The gaming shop is currently unavailable', 403, 'disabled');
        }
        if (! Catalog::s('checkout_enabled', true)) {
            throw new MarketError((string) Catalog::s('closed_message', 'Checkout is paused'), 503, 'checkout_closed');
        }
        $maxLines = (int) Catalog::s('max_items_per_order', 10);
        $maxQty = (int) Catalog::s('max_quantity_per_item', 10);
        if (! $lines || count($lines) > $maxLines) {
            throw new MarketError('Add between 1 and '.$maxLines.' items', 422, 'items');
        }
        $parsed = [];
        foreach (array_values($lines) as $i => $l) {
            $vid = (int) (is_array($l) ? ($l['variantId'] ?? 0) : 0);
            $qty = (int) (is_array($l) ? ($l['quantity'] ?? 1) : 0);
            if ($vid <= 0) {
                throw new MarketError('Choose a package for item '.($i + 1), 422, 'items', ["items.$i.variantId" => 'Choose a package']);
            }
            if ($qty < 1 || $qty > $maxQty) {
                throw new MarketError('Quantity must be 1–'.$maxQty, 422, 'quantity', ["items.$i.quantity" => 'Quantity must be 1–'.$maxQty]);
            }
            $parsed[] = ['i' => $i, 'variantId' => $vid, 'qty' => $qty, 'fields' => is_array($l) ? ($l['fields'] ?? []) : []];
        }

        $result = DB::transaction(function () use ($uid, $key, $parsed, $expectedTotal, $note, $req) {
            $u = User::whereKey($uid)->lockForUpdate()->first();
            if ($dup = MarketOrder::where('idempotency_key', $key)->first()) { // same key committed while we waited
                return ['order' => $dup, 'duplicate' => true];
            }
            $daily = (int) Catalog::s('daily_order_limit', 20);
            if ($daily > 0 && MarketOrder::where('user_id', $uid)->where('created_at', '>=', now()->startOfDay())->count() >= $daily) {
                throw new MarketError('Daily order limit reached ('.$daily.'). Try again tomorrow.', 429, 'daily_limit');
            }

            // lock variants in id order (deadlock-safe), then validate every line against fresh rows
            $ids = array_values(array_unique(array_column($parsed, 'variantId')));
            sort($ids);
            $variants = [];
            foreach ($ids as $vid) {
                $v = MarketVariant::whereKey($vid)->lockForUpdate()->first();
                if ($v) {
                    $variants[$vid] = $v;
                }
            }
            $products = [];
            $wanted = []; // variantId => qty in this cart
            $productWanted = [];
            $built = [];
            $subtotal = 0.0;
            $total = 0.0;
            foreach ($parsed as $l) {
                $i = $l['i'];
                $v = $variants[$l['variantId']] ?? null;
                $p = $v ? ($products[$v->product_id] ??= MarketProduct::find($v->product_id)) : null;
                if (! $v || ! $p || ! $v->is_active || ! Catalog::isVisible($p)) {
                    throw new MarketError('This item is no longer available', 409, 'unavailable', ["items.$i.variantId" => 'No longer available']);
                }
                $gameKey = Catalog::gameKeyFor($p);
                [$clean, $errs] = Catalog::validateFields(Catalog::fieldsFor($p, $gameKey), $l['fields'], $gameKey);
                if ($errs) {
                    $fe = [];
                    foreach ($errs as $k => $m) {
                        $fe["items.$i.fields.$k"] = $m;
                    }
                    throw new MarketError(reset($errs), 422, 'fields', $fe);
                }
                $qty = $l['qty'];
                $wanted[$v->id] = ($wanted[$v->id] ?? 0) + $qty;
                $productWanted[$p->id] = ($productWanted[$p->id] ?? 0) + $qty;
                if (! Catalog::inStock($v, $wanted[$v->id])) {
                    throw new MarketError($v->stock_available > 0 ? 'Only '.$v->stock_available.' left of '.$v->name : $v->name.' is sold out', 409, 'out_of_stock',
                        ["items.$i.quantity" => 'Not enough stock'], ['available' => max(0, (int) $v->stock_available)]);
                }
                self::checkLimits($uid, $p, $v, $wanted[$v->id], $productWanted[$p->id], $i);
                $price = Catalog::price($v, $wanted[$v->id]);
                $lineTotal = Catalog::r($price['final'] * $qty);
                $subtotal += $price['list'] * $qty;
                $total += $lineTotal;
                $built[] = compact('i', 'v', 'p', 'qty', 'clean', 'price', 'lineTotal', 'gameKey');
            }
            $subtotal = Catalog::r($subtotal);
            $total = Catalog::r($total);
            $cap = (float) Catalog::s('max_order_bac', 0);
            if ($cap > 0 && $total > $cap) {
                throw new MarketError('Order total is above the limit of '.Catalog::fmt($cap), 422, 'max_order');
            }
            if ($expectedTotal !== null && abs($expectedTotal - $total) > 0.001) {
                throw new MarketError('Prices changed — the new total is '.Catalog::fmt($total).'. Review and confirm again.', 409, 'price_changed', [], ['total' => $total]);
            }
            $before = Catalog::r((float) $u->balance);
            if ($before + 0.0001 < $total) {
                throw new MarketError('Insufficient balance: you need '.Catalog::fmt($total).' and have '.Catalog::fmt($before).'.', 402, 'insufficient',
                    [], ['needBac' => $total, 'balanceBac' => $before, 'shortBac' => Catalog::r($total - $before)]);
            }
            $holds = self::riskHolds($u, $total);

            $after = Catalog::r($before - $total);
            $rates = Catalog::displayRates();
            $order = MarketOrder::create([
                'order_no' => self::newOrderNo(), 'user_id' => $uid, 'status' => $holds ? 'on_hold' : 'pending', 'payment_status' => 'held',
                'items_count' => count($built), 'subtotal_bac' => $subtotal, 'discount_bac' => Catalog::r($subtotal - $total), 'total_bac' => $total,
                'display_rate' => $rates ?: null, 'idempotency_key' => $key, 'balance_before' => $before, 'balance_after' => $after,
                'hold_reasons' => $holds ?: null, 'client_ip' => $req?->ip(), 'buyer_note' => $note ? mb_substr(strip_tags($note), 0, 500) : null,
                'due_at' => now()->addMinutes((int) Catalog::s('delivery_sla_minutes', 60)),
            ]);
            if ($total > 0) {
                $u->balance = $after;
                $u->save();
                $led = Ledger::transfer(Ledger::userWallet($uid), self::ESCROW, $total, $uid, 'market_order', (string) $order->id, 'mkt-pay:'.$key);
                $order->ledger_entry_id = $led->id;
                $order->save();
                BalanceHistory::create([
                    'user_id' => $uid, 'amount' => -$total, 'type' => 'withdraw', 'balance_before' => $before, 'balance_after' => $after,
                    'detail' => ['reason' => 'market_purchase', 'kind' => 'market_purchase', 'note' => 'Gaming shop order '.$order->order_no,
                        'orderId' => (string) $order->id, 'orderNo' => $order->order_no],
                ]);
            }
            foreach ($built as $b) {
                /** @var MarketVariant $v */
                $v = $b['v'];
                $p = $b['p'];
                $costBac = Catalog::costBac($v->cost_amount !== null ? (float) $v->cost_amount : null, $v->cost_currency);
                $item = MarketOrderItem::create([
                    'order_id' => $order->id, 'user_id' => $uid, 'product_id' => $p->id, 'variant_id' => $v->id,
                    'product_name' => $p->name, 'variant_name' => $v->name, 'sku' => $v->sku, 'game_key' => $b['gameKey'],
                    'delivery_method' => $p->delivery_method, 'quantity' => $b['qty'],
                    'unit_list_bac' => $b['price']['list'], 'unit_price_bac' => $b['price']['final'],
                    'discount_bac' => Catalog::r($b['price']['saved'] * $b['qty']), 'total_bac' => $b['lineTotal'],
                    'discount_applied' => $b['price']['discount'] !== null,
                    'price_snapshot' => ['list' => $b['price']['list'], 'final' => $b['price']['final'], 'discount' => $b['price']['discount'],
                        'cost' => $v->cost_amount !== null ? (float) $v->cost_amount : null, 'costCurrency' => $v->cost_currency, 'costBac' => $costBac,
                        'units' => (int) $v->units, 'bonusUnits' => (int) $v->bonus_units, 'at' => now()->toIso8601String()],
                    'account_fields' => $b['clean'] ?: null, 'status' => 'pending', 'supplier_id' => $p->supplier_id,
                ]);
                self::reserve($v, $item, $b['qty']);
                if ($b['price']['discount'] !== null && $v->discount_quota !== null) {
                    $v->discount_used = (int) $v->discount_used + $b['qty'];
                    $v->save();
                }
            }
            self::event($order, null, 'placed', null, $order->status, $uid, 'user', null, true, ['total' => $total, 'items' => count($built)]);
            if ($holds) {
                self::event($order, null, 'on_hold', null, 'on_hold', null, 'system', 'Security review before delivery', true, ['rules' => $holds]);
            }
            Audit::log($uid, 'market.order_placed', 'market_order', (string) $order->id, ['balance' => $before], ['balance' => $after, 'total' => $total],
                null, ['orderNo' => $order->order_no, 'holds' => array_column($holds, 'rule')]);
            self::emit($order, 'market.order_placed', ['amount' => Catalog::fmt($total)], 'placed');
            if ($holds) {
                self::emit($order, 'market.order_on_hold', ['amount' => Catalog::fmt($total)], 'hold');
            } else {
                self::autoDeliverCodes($order);
            }

            return ['order' => $order->fresh(), 'duplicate' => false];
        });

        if (! $result['duplicate']) {
            self::pushBalance($uid);
            if ($result['order']->status !== 'on_hold') {
                foreach (MarketOrderItem::where('order_id', $result['order']->id)->whereIn('status', self::ACTIVE)->get() as $it) {
                    Suppliers::dispatch($it);
                }
            }
        }

        return $result;
    }

    /** Variant / product per-user limits (lifetime + daily), counting earlier non-refunded orders + this cart. */
    private static function checkLimits(int $uid, MarketProduct $p, MarketVariant $v, int $variantQty, int $productQty, int $i): void
    {
        $live = fn () => MarketOrderItem::where('user_id', $uid)->whereNotIn('status', ['failed', 'cancelled']);
        if ((int) $v->per_user_limit > 0) {
            $had = (int) $live()->where('variant_id', $v->id)->sum('quantity');
            if ($had + $variantQty > (int) $v->per_user_limit) {
                throw new MarketError('Purchase limit: '.$v->per_user_limit.' per player for '.$v->name.($had ? ' (you already bought '.$had.')' : ''), 422, 'purchase_limit',
                    ["items.$i.quantity" => 'Over the purchase limit'], ['limit' => (int) $v->per_user_limit, 'used' => $had]);
            }
        }
        if ((int) $p->per_user_limit > 0) {
            $had = (int) $live()->where('product_id', $p->id)->sum('quantity');
            if ($had + $productQty > (int) $p->per_user_limit) {
                throw new MarketError('Purchase limit: '.$p->per_user_limit.' per player for '.$p->name, 422, 'purchase_limit',
                    ["items.$i.quantity" => 'Over the purchase limit'], ['limit' => (int) $p->per_user_limit, 'used' => $had]);
            }
        }
        if ((int) $p->per_user_daily_limit > 0) {
            $had = (int) $live()->where('product_id', $p->id)->where('created_at', '>=', now()->startOfDay())->sum('quantity');
            if ($had + $productQty > (int) $p->per_user_daily_limit) {
                throw new MarketError('Daily limit: '.$p->per_user_daily_limit.' per player per day for '.$p->name, 422, 'purchase_limit',
                    ["items.$i.quantity" => 'Over the daily limit'], ['limit' => (int) $p->per_user_daily_limit, 'used' => $had]);
            }
        }
    }

    /** @return list<array{rule:string, detail:string}> */
    public static function riskHolds(User $u, float $total): array
    {
        if (! Catalog::s('hold_enabled', true)) {
            return [];
        }
        $out = [];
        $th = (float) Catalog::s('hold_amount_threshold_bac', 0);
        if ($th > 0 && $total >= $th) {
            $out[] = ['rule' => 'amount_threshold', 'detail' => 'Order '.Catalog::fmt($total).' is at least '.Catalog::fmt($th)];
        }
        $vc = (int) Catalog::s('hold_velocity_count', 0);
        if ($vc > 0) {
            $mins = max(1, (int) Catalog::s('hold_velocity_minutes', 10));
            $n = MarketOrder::where('user_id', $u->id)->where('created_at', '>=', now()->subMinutes($mins))->count();
            if ($n + 1 >= $vc) {
                $out[] = ['rule' => 'velocity', 'detail' => ($n + 1).' orders within '.$mins.' minutes'];
            }
        }
        $age = (int) Catalog::s('hold_new_account_hours', 0);
        if ($age > 0 && $u->created_at && $u->created_at->gt(now()->subHours($age))) {
            $out[] = ['rule' => 'new_account', 'detail' => 'Account younger than '.$age.' hours'];
        }
        $ch = (int) Catalog::s('hold_recent_security_change_hours', 0);
        if ($ch > 0) {
            try {
                $types = (array) \App\Support\Settings::get('wallet.hold_recent_change_events', ['password_changed', 'email_changed', 'phone_changed', 'wallet_pin_changed']);
                $ev = $types ? SecurityEvent::where('user_id', $u->id)->whereIn('type', $types)->where('created_at', '>=', now()->subHours($ch))->orderByDesc('id')->first() : null;
                if ($ev) {
                    $out[] = ['rule' => 'recent_security_change', 'detail' => str_replace('_', ' ', (string) $ev->type).' within '.$ch.' hours'];
                }
            } catch (Throwable) {
            }
        }

        return $out;
    }

    private static function reserve(MarketVariant $v, MarketOrderItem $item, int $qty): void
    {
        if ($v->stock_mode === 'unlimited') {
            return;
        }
        if ($v->stock_mode === 'codes') {
            $codes = MarketCode::where('variant_id', $v->id)->where('status', 'available')
                ->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->orderBy('id')->limit($qty)->lockForUpdate()->get();
            if ($codes->count() < $qty) {
                throw new MarketError($v->name.' is sold out', 409, 'out_of_stock', [], ['available' => $codes->count()]);
            }
            MarketCode::whereIn('id', $codes->pluck('id'))->update(['status' => 'reserved', 'order_item_id' => $item->id, 'updated_at' => now()]);
        }
        $v->stock_available = (int) $v->stock_available - $qty;
        $v->stock_reserved = (int) $v->stock_reserved + $qty;
        $v->save();
    }

    /** Instant delivery of reserved inventory codes (only when not on hold and the setting is on). Inside a transaction. */
    private static function autoDeliverCodes(MarketOrder $order): void
    {
        if (! Catalog::s('instant_code_delivery', true) || $order->status === 'on_hold' || $order->is_demo) {
            return;
        }
        foreach (MarketOrderItem::where('order_id', $order->id)->where('status', 'pending')->where('delivery_method', 'code')->get() as $it) {
            $n = MarketCode::where('order_item_id', $it->id)->where('status', 'reserved')->count();
            if ($n >= (int) $it->quantity) {
                self::settleItem($order, $it, null, ['note' => 'Delivered instantly from stock', 'auto' => true]);
            }
        }
        self::recompute($order);
    }

    // ------------------------------------------------------------------ state changes (each in its own transaction)

    /** Staff picks the order up: pending items -> processing. */
    public static function claim(int $orderId, User $staff): MarketOrder
    {
        return DB::transaction(function () use ($orderId, $staff) {
            $o = self::lockOrder($orderId);
            if (! in_array($o->status, ['pending', 'processing', 'action_required'], true)) {
                throw new MarketError('Only pending orders can be picked up (this one is '.str_replace('_', ' ', $o->status).')', 409, 'bad_state');
            }
            $from = $o->status;
            $o->assigned_to = $staff->id;
            $o->claimed_at ??= now();
            $o->save();
            MarketOrderItem::where('order_id', $o->id)->where('status', 'pending')->update(['status' => 'processing', 'updated_at' => now()]);
            self::event($o, null, 'claimed', $from, 'processing', (int) $staff->id, 'staff', null, false, ['assignee' => $staff->username]);
            self::recompute($o);
            if ($from === 'pending') {
                self::emit($o, 'market.order_processing', [], 'processing');
            }
            Audit::log((int) $staff->id, 'market.order_claimed', 'market_order', (string) $o->id, ['status' => $from], ['status' => $o->status]);

            return $o;
        });
    }

    public static function assign(int $orderId, ?int $assigneeId, User $staff, ?string $reason): MarketOrder
    {
        return DB::transaction(function () use ($orderId, $assigneeId, $staff, $reason) {
            $o = self::lockOrder($orderId);
            $before = $o->assigned_to;
            $o->assigned_to = $assigneeId;
            $o->save();
            self::event($o, null, 'assigned', null, null, (int) $staff->id, 'staff', $reason, false, ['from' => $before, 'to' => $assigneeId]);
            Audit::log((int) $staff->id, 'market.order_assigned', 'market_order', (string) $o->id, ['assigned_to' => $before], ['assigned_to' => $assigneeId], $reason);

            return $o;
        });
    }

    public static function releaseHold(int $orderId, User $staff, string $reason): MarketOrder
    {
        $o = DB::transaction(function () use ($orderId, $staff, $reason) {
            $o = self::lockOrder($orderId);
            if ($o->status !== 'on_hold') {
                throw new MarketError('This order is not on hold', 409, 'bad_state');
            }
            $o->status = 'pending';
            $o->save();
            self::event($o, null, 'hold_released', 'on_hold', 'pending', (int) $staff->id, 'staff', $reason, false);
            Audit::log((int) $staff->id, 'market.hold_released', 'market_order', (string) $o->id, ['status' => 'on_hold'], ['status' => 'pending'], $reason);
            self::autoDeliverCodes($o);

            return $o->fresh();
        });
        foreach (MarketOrderItem::where('order_id', $o->id)->whereIn('status', self::ACTIVE)->get() as $it) {
            Suppliers::dispatch($it);
        }

        return $o;
    }

    /** Reject a held order = fail every open item and refund it. */
    public static function rejectHold(int $orderId, User $staff, string $reason): MarketOrder
    {
        $o = MarketOrder::find($orderId);
        if (! $o) {
            throw new MarketError('Order not found', 404, 'not_found');
        }
        if ($o->status !== 'on_hold') {
            throw new MarketError('This order is not on hold', 409, 'bad_state');
        }
        foreach (MarketOrderItem::where('order_id', $o->id)->whereIn('status', self::ACTIVE)->pluck('id') as $iid) {
            self::failItem((int) $iid, $staff, $reason, 'failed');
        }

        return $o->fresh();
    }

    public static function actionRequired(int $orderId, User $staff, string $reason): MarketOrder
    {
        return DB::transaction(function () use ($orderId, $staff, $reason) {
            $o = self::lockOrder($orderId);
            if (! in_array($o->status, ['pending', 'processing'], true)) {
                throw new MarketError('Only open orders can ask the buyer for action', 409, 'bad_state');
            }
            $from = $o->status;
            $o->status = 'action_required';
            $o->public_note = mb_substr($reason, 0, 2000);
            $o->save();
            self::event($o, null, 'action_required', $from, 'action_required', (int) $staff->id, 'staff', $reason, true);
            self::emit($o, 'market.action_required', ['reason' => $reason], 'action:'.now()->timestamp);
            Audit::log((int) $staff->id, 'market.action_required', 'market_order', (string) $o->id, ['status' => $from], ['status' => 'action_required'], $reason);

            return $o;
        });
    }

    public static function note(int $orderId, User $staff, string $body, bool $public): MarketOrder
    {
        return DB::transaction(function () use ($orderId, $staff, $body, $public) {
            $o = self::lockOrder($orderId);
            if ($public) {
                $o->public_note = mb_substr($body, 0, 2000);
            } else {
                $o->internal_note = trim(((string) $o->internal_note)."\n".now()->format('Y-m-d H:i').' '.$staff->username.': '.mb_substr($body, 0, 1000));
            }
            $o->save();
            self::event($o, null, $public ? 'public_note' : 'internal_note', null, null, (int) $staff->id, 'staff', $body, $public);

            return $o;
        });
    }

    /**
     * Mark an item delivered (staff). Needs proof: inventory codes, typed codes, a supplier reference or a proof file.
     *
     * @param  array{codes?:array, useInventory?:bool, note?:?string, supplierRef?:?string, supplierCost?:?float, supplierCostCurrency?:?string, proofPath?:?string}  $in
     */
    public static function deliverItem(int $itemId, User $staff, array $in): MarketOrderItem
    {
        return DB::transaction(function () use ($itemId, $staff, $in) {
            $it0 = MarketOrderItem::find($itemId);
            if (! $it0) {
                throw new MarketError('Item not found', 404, 'not_found');
            }
            $o = self::lockOrder((int) $it0->order_id);
            $it = MarketOrderItem::whereKey($itemId)->lockForUpdate()->first();
            if ($it->status === 'delivered') {
                throw new MarketError('Already delivered — nothing changed', 409, 'already_delivered');
            }
            if (! in_array($it->status, self::ACTIVE, true)) {
                throw new MarketError('This item is '.$it->status.' and cannot be delivered', 409, 'bad_state');
            }
            if ($o->status === 'on_hold') {
                throw new MarketError('Release the security hold before delivering', 409, 'on_hold');
            }
            if ($o->is_demo) {
                throw new MarketError('Demo orders cannot be fulfilled', 409, 'demo');
            }
            $codes = array_values(array_filter(array_map(fn ($c) => mb_substr(trim((string) $c), 0, 200), (array) ($in['codes'] ?? []))));
            $reserved = MarketCode::where('order_item_id', $it->id)->where('status', 'reserved')->count();
            $useInv = ! empty($in['useInventory']) || ($reserved > 0 && ! $codes);
            $ref = trim((string) ($in['supplierRef'] ?? ''));
            if (! $codes && ! ($useInv && $reserved >= (int) $it->quantity) && $ref === '' && empty($in['proofPath'])) {
                throw new MarketError('Add delivery proof: a supplier reference, the code(s) or a screenshot', 422, 'proof_required', ['supplierRef' => 'Proof is required']);
            }
            if ($codes && count($codes) > 50) {
                throw new MarketError('At most 50 codes per item', 422, 'codes');
            }
            $it->delivery_note = isset($in['note']) && $in['note'] !== '' ? mb_substr(strip_tags((string) $in['note']), 0, 1000) : $it->delivery_note;
            if ($codes) {
                $it->delivery_payload = Crypt::encryptString(json_encode(['codes' => $codes]));
            }
            if ($ref !== '') {
                $it->supplier_ref = mb_substr($ref, 0, 120);
            }
            if (isset($in['supplierCost']) && $in['supplierCost'] !== null && $in['supplierCost'] !== '') {
                $it->supplier_cost = round(max(0, (float) $in['supplierCost']), 4);
                $it->supplier_cost_currency = strtoupper(mb_substr((string) ($in['supplierCostCurrency'] ?? 'BDT'), 0, 10));
            }
            if (! empty($in['proofPath'])) {
                $it->proof_path = (string) $in['proofPath'];
            }
            $it->save();
            self::settleItem($o, $it, $staff, ['note' => $it->delivery_note, 'codes' => count($codes), 'inventory' => $useInv]);
            self::recompute($o);
            Audit::log((int) $staff->id, 'market.item_delivered', 'market_order_item', (string) $it->id, ['status' => 'processing'], ['status' => 'delivered'], null,
                ['orderNo' => $o->order_no, 'supplierRef' => $it->supplier_ref, 'typedCodes' => count($codes), 'proof' => (bool) $it->proof_path]);

            return $it->fresh();
        });
    }

    /** Settle one item: escrow -> revenue, stock reserved -> sold, codes delivered. Caller holds the order lock. */
    private static function settleItem(MarketOrder $o, MarketOrderItem $it, ?User $staff, array $meta): void
    {
        $amount = Catalog::r((float) $it->total_bac - (float) $it->refunded_bac);
        if ($amount > 0 && ! $o->is_demo) {
            $led = Ledger::transfer(self::ESCROW, self::REVENUE, $amount, (int) $o->user_id, 'market_settle', (string) $it->id, 'mkt-settle:'.$it->id);
            $it->settle_ledger_id = $led->id;
            $o->settled_bac = Catalog::r((float) $o->settled_bac + $amount);
        }
        $from = $it->status;
        $it->status = 'delivered';
        $it->delivered_at = now();
        $it->delivered_by = $staff?->id;
        $it->save();
        MarketCode::where('order_item_id', $it->id)->where('status', 'reserved')->update(['status' => 'delivered', 'delivered_at' => now(), 'updated_at' => now()]);
        $v = MarketVariant::whereKey($it->variant_id)->lockForUpdate()->first();
        if ($v && $v->stock_mode !== 'unlimited') {
            $v->stock_reserved = max(0, (int) $v->stock_reserved - (int) $it->quantity);
        }
        if ($v) {
            $v->stock_sold = (int) $v->stock_sold + (int) $it->quantity;
            $v->save();
        }
        MarketProduct::whereKey($it->product_id)->increment('sold_count', (int) $it->quantity);
        $o->save();
        self::event($o, (int) $it->id, 'item_delivered', $from, 'delivered', $staff?->id, $staff ? 'staff' : 'system', $meta['note'] ?? null, true,
            array_diff_key($meta, ['note' => 1]) + ['amount' => $amount]);
        self::emit($o, 'market.order_delivered', ['items' => $it->variant_name.' × '.$it->quantity, 'note' => (string) ($it->delivery_note ?? '')], 'delivered:'.$it->id);
    }

    /** Fail / cancel one open item and return its BAC exactly once. */
    public static function failItem(int $itemId, ?User $actor, string $reason, string $to = 'failed', string $actorType = 'staff'): MarketOrderItem
    {
        return DB::transaction(function () use ($itemId, $actor, $reason, $to, $actorType) {
            $it0 = MarketOrderItem::find($itemId);
            if (! $it0) {
                throw new MarketError('Item not found', 404, 'not_found');
            }
            $o = self::lockOrder((int) $it0->order_id);
            $it = MarketOrderItem::whereKey($itemId)->lockForUpdate()->first();
            if (in_array($it->status, ['failed', 'cancelled'], true)) {
                throw new MarketError('Already '.$it->status.' and refunded — nothing changed', 409, 'already_refunded');
            }
            if ($it->status === 'delivered') {
                throw new MarketError('Delivered items cannot be failed; open a dispute to refund', 409, 'delivered');
            }
            $amount = Catalog::r((float) $it->total_bac - (float) $it->refunded_bac);
            if ($amount > 0 && ! $o->is_demo) {
                $u = User::whereKey($o->user_id)->lockForUpdate()->first();
                $key = 'mkt-refund:'.$it->id;
                if (! \App\Models\LedgerEntry::where('idempotency_key', $key)->exists()) {
                    $before = Catalog::r((float) $u->balance);
                    $u->balance = Catalog::r($before + $amount);
                    $u->save();
                    $led = Ledger::transfer(self::ESCROW, Ledger::userWallet($u->id), $amount, (int) $u->id, 'market_refund', (string) $it->id, $key);
                    $it->refund_ledger_id = $led->id;
                    BalanceHistory::create([
                        'user_id' => $u->id, 'amount' => $amount, 'type' => 'deposit', 'balance_before' => $before, 'balance_after' => $u->balance,
                        'performed_by' => $actor?->id,
                        'detail' => ['reason' => 'market_refund', 'kind' => 'market_refund', 'note' => 'Refund - gaming shop order '.$o->order_no.' ('.$it->variant_name.')',
                            'orderId' => (string) $o->id, 'orderNo' => $o->order_no, 'itemId' => (string) $it->id],
                    ]);
                }
                $it->refunded_bac = Catalog::r((float) $it->refunded_bac + $amount);
                $o->refunded_bac = Catalog::r((float) $o->refunded_bac + $amount);
            }
            $from = $it->status;
            $it->status = $to;
            $it->failed_reason = mb_substr($reason, 0, 500);
            $it->save();
            // stock + discount quota restore
            $v = MarketVariant::whereKey($it->variant_id)->lockForUpdate()->first();
            if ($v) {
                if ($v->stock_mode !== 'unlimited') {
                    $released = $v->stock_mode === 'codes'
                        ? MarketCode::where('order_item_id', $it->id)->where('status', 'reserved')->update(['status' => 'available', 'order_item_id' => null, 'updated_at' => now()])
                        : (int) $it->quantity;
                    $v->stock_reserved = max(0, (int) $v->stock_reserved - (int) $it->quantity);
                    $v->stock_available = (int) $v->stock_available + (int) $released;
                }
                if ($it->discount_applied && $v->discount_quota !== null) {
                    $v->discount_used = max(0, (int) $v->discount_used - (int) $it->quantity);
                }
                $v->save();
            }
            $o->save();
            self::event($o, (int) $it->id, 'item_'.$to, $from, $to, $actor?->id, $actorType, $reason, true, ['refund' => $amount]);
            self::recompute($o);
            if ($actor) {
                Audit::log((int) $actor->id, 'market.item_'.$to, 'market_order_item', (string) $it->id, ['status' => $from], ['status' => $to, 'refund' => $amount], $reason,
                    ['orderNo' => $o->order_no]);
            }
            self::emit($o, $to === 'cancelled' ? 'market.order_cancelled' : 'market.order_failed',
                ['items' => $it->variant_name.' × '.$it->quantity, 'amount' => Catalog::fmt($amount), 'reason' => $reason], $to.':'.$it->id);

            return $it->fresh();
        });
    }

    /** Buyer cancels before staff picked the order up (all items still pending). */
    public static function buyerCancel(int $orderId, User $user): MarketOrder
    {
        $o = MarketOrder::find($orderId);
        if (! $o || (int) $o->user_id !== (int) $user->id) {
            throw new MarketError('Order not found', 404, 'not_found');
        }
        if (in_array($o->status, ['cancelled', 'failed'], true)) {
            throw new MarketError('This order is already '.$o->status.' and refunded', 409, 'already_closed');
        }
        if (! Catalog::s('buyer_cancel_enabled', true)) {
            throw new MarketError('Cancellation is not available; contact support', 403, 'cancel_disabled');
        }
        if (! in_array($o->status, ['pending', 'on_hold'], true) || $o->claimed_at
            || MarketOrderItem::where('order_id', $o->id)->where('status', '!=', 'pending')->exists()) {
            throw new MarketError('This order is already being processed and can no longer be cancelled. Contact support if something is wrong.', 409, 'too_late');
        }
        if ($o->is_demo) {
            throw new MarketError('Demo orders cannot be changed', 409, 'demo');
        }
        foreach (MarketOrderItem::where('order_id', $o->id)->where('status', 'pending')->pluck('id') as $iid) {
            self::failItem((int) $iid, $user, 'Cancelled by buyer', 'cancelled', 'user');
        }

        return $o->fresh();
    }

    /** Owner-only code reveal (decrypts inventory + typed codes). Audited; marks first view. */
    public static function revealCodes(MarketOrderItem $it, ?int $viewerId, bool $staff = false): array
    {
        $codes = [];
        foreach (MarketCode::where('order_item_id', $it->id)->where('status', 'delivered')->orderBy('id')->get() as $c) {
            try {
                $codes[] = ['code' => Crypt::decryptString($c->code_enc), 'expiresAt' => $c->expires_at?->toIso8601String()];
            } catch (Throwable) {
                $codes[] = ['code' => null, 'error' => 'unreadable'];
            }
        }
        if ($it->delivery_payload) {
            try {
                foreach ((array) (json_decode(Crypt::decryptString($it->delivery_payload), true)['codes'] ?? []) as $c) {
                    $codes[] = ['code' => (string) $c, 'expiresAt' => null];
                }
            } catch (Throwable) {
            }
        }
        if (! $staff && ! $it->code_viewed_at) {
            MarketOrderItem::whereKey($it->id)->update(['code_viewed_at' => now()]);
        }
        Audit::log($viewerId, $staff ? 'market.codes_viewed_by_staff' : 'market.codes_revealed', 'market_order_item', (string) $it->id, [], [], null, ['count' => count($codes)]);

        return $codes;
    }

    // ------------------------------------------------------------------ derived state

    public static function recompute(MarketOrder $o): void
    {
        $items = MarketOrderItem::where('order_id', $o->id)->get(['status']);
        $by = $items->countBy('status');
        $active = ($by['pending'] ?? 0) + ($by['processing'] ?? 0);
        $delivered = $by['delivered'] ?? 0;
        $from = $o->status;
        if ($active > 0) {
            if (! in_array($o->status, ['on_hold', 'action_required'], true)) {
                $o->status = ($by['processing'] ?? 0) > 0 || $o->claimed_at ? 'processing' : 'pending';
                if ($delivered > 0 || ($by['failed'] ?? 0) + ($by['cancelled'] ?? 0) > 0) {
                    $o->status = 'processing';
                }
            }
            $o->payment_status = (float) $o->settled_bac > 0 ? 'partially_settled' : 'held';
        } else {
            $o->status = $delivered === $items->count() ? 'delivered'
                : ($delivered > 0 ? 'partially_delivered' : (($by['cancelled'] ?? 0) === $items->count() ? 'cancelled' : 'failed'));
            $o->payment_status = (float) $o->settled_bac <= 0 ? 'released' : ($delivered === $items->count() ? 'settled' : 'partially_settled');
            $o->completed_at ??= now();
        }
        $o->refund_status = (float) $o->refunded_bac <= 0 ? 'none' : ((float) $o->refunded_bac + 0.0001 >= (float) $o->total_bac ? 'refunded' : 'partially_refunded');
        $o->save();
        if ($from !== $o->status) {
            self::event($o, null, 'status', $from, $o->status, null, 'system', null, true);
        }
    }

    // ------------------------------------------------------------------ helpers

    private static function lockOrder(int $id): MarketOrder
    {
        $o = MarketOrder::whereKey($id)->lockForUpdate()->first();
        if (! $o) {
            throw new MarketError('Order not found', 404, 'not_found');
        }

        return $o;
    }

    public static function newOrderNo(): string
    {
        for ($i = 0; $i < 5; $i++) {
            $no = 'MO-'.now()->format('ymd').'-'.strtoupper(Str::random(5));
            if (! MarketOrder::where('order_no', $no)->exists()) {
                return $no;
            }
        }

        return 'MO-'.now()->format('ymdHis').'-'.strtoupper(Str::random(6));
    }

    public static function event(MarketOrder $o, ?int $itemId, string $type, ?string $from, ?string $to, ?int $actorId, string $actorType, ?string $reason, bool $public, array $meta = []): void
    {
        MarketOrderEvent::create([
            'order_id' => $o->id, 'item_id' => $itemId, 'type' => $type, 'from_status' => $from, 'to_status' => $to,
            'actor_id' => $actorId, 'actor_type' => $actorType, 'reason' => $reason !== null ? mb_substr($reason, 0, 2000) : null,
            'is_public' => $public, 'meta' => $meta ?: null, 'created_at' => now(),
        ]);
    }

    private static function emit(MarketOrder $o, string $event, array $vars, string $suffix): void
    {
        if ($o->is_demo) {
            return;
        }
        try {
            $names = MarketOrderItem::where('order_id', $o->id)->get(['variant_name', 'quantity'])->map(fn ($i) => $i->variant_name.' × '.$i->quantity)->implode(', ');
            Events::emit($event, (int) $o->user_id, $vars + ['order' => $o->order_no, 'items' => $names, 'amount' => Catalog::fmt((float) $o->total_bac),
                'reason' => '', 'note' => '', 'entity_type' => 'market_order', 'entity_id' => (string) $o->id], 'mkt:'.$o->id.':'.$suffix);
        } catch (Throwable $e) {
            Log::warning('M11 emit '.$event.' failed: '.$e->getMessage());
        }
    }

    private static function pushBalance(int $uid): void
    {
        try {
            Realtime::balance($uid, (float) User::whereKey($uid)->value('balance'));
        } catch (Throwable) {
        }
    }

    public static function pushBalanceFor(int $uid): void
    {
        self::pushBalance($uid);
    }
}
