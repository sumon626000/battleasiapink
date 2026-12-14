<?php

namespace App\Http\Controllers\Api\M11;

use App\Http\Controllers\Controller;
use App\Models\MarketCategory;
use App\Models\MarketOrder;
use App\Models\MarketOrderItem;
use App\Models\MarketProduct;
use App\Models\MarketReview;
use App\Models\MarketVariant;
use App\Models\MarketWishlist;
use App\Models\User;
use App\Support\M01\Tournament;
use App\Support\M06\OptionalAuth;
use App\Support\M11\Catalog;
use App\Support\M11\MarketError;
use App\Support\M11\Orders;
use App\Support\M11\Present;
use App\Support\M16\WalletPin;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/** Module 11 — Gaming Shop, player side (catalogue public; orders / wishlist / reviews owner-scoped). */
class MarketController extends Controller
{
    private function ok($data, int $status = 200): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $data], $status);
    }

    private function user(Request $r): User
    {
        return $r->attributes->get('authUser');
    }

    private function guard(): ?JsonResponse
    {
        return Settings::enabled('marketplace') ? null : response()->json(['status' => false, 'code' => 'disabled', 'message' => 'The gaming shop is currently unavailable'], 403);
    }

    private function wishIds(?User $u): array
    {
        return $u && Catalog::s('wishlist_enabled', true) ? MarketWishlist::where('user_id', $u->id)->pluck('product_id')->map(fn ($x) => (int) $x)->all() : [];
    }

    /** @param \Illuminate\Support\Collection<int, MarketProduct> $products */
    private function cards($products, ?User $u, bool $full = false): array
    {
        $variants = MarketVariant::whereIn('product_id', $products->pluck('id'))->where('is_active', true)->orderBy('sort_order')->orderBy('price_bac')->get()->groupBy('product_id');
        $cats = MarketCategory::whereIn('id', $products->pluck('category_id')->unique())->get()->keyBy('id');
        $ctx = ['wishlist' => $u ? ($this->wishIds($u) ?: [-1]) : [], 'rates' => Catalog::displayRates(), 'full' => $full];

        return $products->map(fn ($p) => Catalog::product($p, $variants[$p->id] ?? collect(), $cats[$p->category_id] ?? null, $ctx))->values()->all();
    }

    // ------------------------------------------------------------------ public

    /** GET /v2/market/home */
    public function home(Request $r): JsonResponse
    {
        if ($g = $this->guard()) {
            return $g;
        }
        $u = OptionalAuth::user($r);
        $cats = MarketCategory::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
        $counts = Catalog::visibleProducts()->selectRaw('category_id, count(*) as n')->groupBy('category_id')->pluck('n', 'category_id')->all();
        foreach ($cats as $c) { // roll sub-category counts into parents
            if ($c->parent_id && isset($counts[$c->id])) {
                $counts[$c->parent_id] = ($counts[$c->parent_id] ?? 0) + $counts[$c->id];
            }
        }
        $featured = Catalog::visibleProducts()->where('is_featured', true)->orderBy('sort_order')->limit(8)->get();
        $dealIds = MarketVariant::where('is_active', true)->whereIn('discount_type', ['percent', 'fixed'])->where('discount_value', '>', 0)
            ->where(fn ($w) => $w->whereNull('discount_starts_at')->orWhere('discount_starts_at', '<=', now()))
            ->where(fn ($w) => $w->whereNull('discount_ends_at')->orWhere('discount_ends_at', '>', now()))
            ->pluck('product_id')->unique()->all();
        $deals = Catalog::visibleProducts()->whereIn('id', $dealIds ?: [0])->orderBy('sort_order')->limit(12)->get();
        $best = Catalog::visibleProducts()->where('sold_count', '>', 0)->orderByDesc('sold_count')->limit(8)->get();

        return $this->ok([
            'serverTime' => now()->toIso8601String(),
            'settings' => $this->publicSettings(),
            'categories' => $cats->map(fn ($c) => Catalog::category($c, $counts))->values()->all(),
            'featured' => $this->cards($featured, $u),
            'deals' => array_values(array_filter($this->cards($deals, $u), fn ($p) => $p['maxDiscountPercent'] > 0)),
            'bestSellers' => Catalog::s('show_sold_count', true) ? $this->cards($best, $u) : [],
            'feed' => Catalog::s('show_recent_feed', true) ? $this->feedRows(8) : [],
            'balance' => $u ? round((float) $u->balance, 2) : null,
        ]);
    }

    private function publicSettings(): array
    {
        $s = Settings::module('marketplace');
        $keys = ['enabled', 'checkout_enabled', 'closed_message', 'announcement', 'show_sold_count', 'show_stock', 'show_countdown', 'show_recent_feed',
            'reviews_enabled', 'wishlist_enabled', 'max_items_per_order', 'max_quantity_per_item', 'require_wallet_pin', 'buyer_cancel_enabled', 'dispute_window_days'];

        return array_intersect_key($s, array_flip($keys)) + ['displayRates' => Catalog::displayRates()];
    }

    /** GET /v2/market/products?category=slug&game=key&type=&q=&sort=popular|new|price_asc|price_desc|discount&deals=1&available=1&min=&max=&affordable=1&page&perPage */
    public function products(Request $r): JsonResponse
    {
        if ($g = $this->guard()) {
            return $g;
        }
        $u = OptionalAuth::user($r);
        $q = Catalog::visibleProducts();
        if ($slug = (string) $r->query('category', '')) {
            $cat = MarketCategory::where('slug', $slug)->first();
            $ids = $cat ? MarketCategory::where('parent_id', $cat->id)->pluck('id')->push($cat->id)->all() : [0];
            $q->whereIn('category_id', $ids);
        }
        if ($game = (string) $r->query('game', '')) {
            $roots = MarketCategory::where('game_key', $game)->pluck('id');
            $ids = MarketCategory::whereIn('parent_id', $roots)->pluck('id')->merge($roots)->all();
            $q->whereIn('category_id', $ids ?: [0]);
        }
        if (in_array($t = (string) $r->query('type', ''), Catalog::TYPES, true)) {
            $q->where('product_type', $t);
        }
        if ($s = trim(mb_substr((string) $r->query('q', ''), 0, 60))) {
            $like = '%'.mb_strtolower(str_replace(['%', '_'], ['\%', '\_'], $s)).'%';
            $q->where(fn ($w) => $w->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(sku) LIKE ?', [$like])->orWhereRaw('LOWER(COALESCE(subtitle, \'\')) LIKE ?', [$like]));
        }
        $products = $q->orderBy('sort_order')->orderBy('id')->limit(500)->get();
        $cards = $this->cards($products, $u);
        $min = is_numeric($r->query('min')) ? (float) $r->query('min') : null;
        $max = is_numeric($r->query('max')) ? (float) $r->query('max') : null;
        $bal = $u ? (float) $u->balance : null;
        $cards = array_values(array_filter($cards, function ($c) use ($r, $min, $max, $bal) {
            if ($c['fromBac'] === null) {
                return false;
            }
            if ($r->boolean('deals') && $c['maxDiscountPercent'] <= 0) {
                return false;
            }
            if ($r->boolean('available') && $c['soldOut']) {
                return false;
            }
            if ($min !== null && $c['fromBac'] < $min) {
                return false;
            }
            if ($max !== null && $c['fromBac'] > $max) {
                return false;
            }

            return ! ($r->boolean('affordable') && $bal !== null && $c['fromBac'] > $bal);
        }));
        $sort = (string) $r->query('sort', 'popular');
        usort($cards, fn ($a, $b) => match ($sort) {
            'price_asc' => $a['fromBac'] <=> $b['fromBac'],
            'price_desc' => $b['fromBac'] <=> $a['fromBac'],
            'discount' => $b['maxDiscountPercent'] <=> $a['maxDiscountPercent'],
            'new' => (int) $b['id'] <=> (int) $a['id'],
            'rating' => ($b['rating']['avg'] ?? 0) <=> ($a['rating']['avg'] ?? 0),
            default => [(int) $b['featured'], (int) ($b['soldCount'] ?? 0)] <=> [(int) $a['featured'], (int) ($a['soldCount'] ?? 0)],
        });
        $per = max(1, min(60, (int) $r->query('perPage', 24)));
        $page = max(1, (int) $r->query('page', 1));
        $total = count($cards);

        return $this->ok(['results' => array_slice($cards, ($page - 1) * $per, $per), 'total' => $total, 'page' => $page, 'lastPage' => max(1, (int) ceil($total / $per)),
            'serverTime' => now()->toIso8601String()]);
    }

    /** GET /v2/market/products/{slug} */
    public function product(Request $r, string $slug): JsonResponse
    {
        if ($g = $this->guard()) {
            return $g;
        }
        $p = MarketProduct::where('slug', $slug)->first();
        if (! $p || ! Catalog::isVisible($p)) {
            return response()->json(['status' => false, 'message' => 'Product not found'], 404);
        }
        $u = OptionalAuth::user($r);
        $card = $this->cards(collect([$p]), $u, true)[0];
        $cat = MarketCategory::find($p->category_id);
        $related = Catalog::visibleProducts()->where('category_id', $p->category_id)->where('id', '!=', $p->id)->orderBy('sort_order')->limit(4)->get();

        return $this->ok($card + [
            'serverTime' => now()->toIso8601String(),
            'breadcrumb' => array_values(array_filter([
                $cat && $cat->parent_id ? Catalog::category(MarketCategory::find($cat->parent_id)) : null,
                $cat ? Catalog::category($cat) : null,
            ])),
            'related' => $this->cards($related, $u),
            'reviews' => Catalog::s('reviews_enabled', true) ? $this->reviewRows($p->id, 5) : [],
            'balance' => $u ? round((float) $u->balance, 2) : null,
            'settings' => $this->publicSettings(),
        ]);
    }

    /** GET /v2/market/products/{slug}/reviews?page */
    public function reviews(Request $r, string $slug): JsonResponse
    {
        $p = MarketProduct::where('slug', $slug)->first();
        if (! $p || ! Catalog::isVisible($p) || ! Catalog::s('reviews_enabled', true)) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        $page = max(1, (int) $r->query('page', 1));
        $dist = MarketReview::where('product_id', $p->id)->where('status', 'published')->selectRaw('rating, count(*) as n')->groupBy('rating')->pluck('n', 'rating');

        return $this->ok(['results' => $this->reviewRows($p->id, 20, ($page - 1) * 20), 'avg' => round((float) $p->rating_avg, 2), 'count' => (int) $p->rating_count,
            'distribution' => collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($s) => [$s => (int) ($dist[$s] ?? 0)])->all()]);
    }

    private function reviewRows(int $productId, int $limit, int $offset = 0): array
    {
        $rows = MarketReview::where('product_id', $productId)->where('status', 'published')->orderByDesc('id')->offset($offset)->limit($limit)->get();
        $names = User::whereIn('id', $rows->pluck('user_id'))->pluck('username', 'id');

        return $rows->map(fn ($x) => ['id' => (string) $x->id, 'rating' => (int) $x->rating, 'body' => (string) $x->body, 'verified' => (bool) $x->order_item_id,
            'author' => Catalog::mask((string) ($names[$x->user_id] ?? 'player')), 'at' => $x->created_at?->toIso8601String()])->all();
    }

    /** GET /v2/market/feed — anonymised, real delivered items only. */
    public function feed(): JsonResponse
    {
        if (! Settings::enabled('marketplace') || ! Catalog::s('show_recent_feed', true)) {
            return $this->ok([]);
        }

        return $this->ok($this->feedRows(12));
    }

    private function feedRows(int $limit): array
    {
        $rows = MarketOrderItem::where('status', 'delivered')->orderByDesc('delivered_at')->limit($limit)->get(['user_id', 'variant_name', 'product_name', 'quantity', 'delivered_at', 'is_demo']);
        $names = User::whereIn('id', $rows->pluck('user_id'))->pluck('username', 'id');

        return $rows->map(fn ($x) => ['who' => Catalog::mask((string) ($names[$x->user_id] ?? 'player')), 'item' => $x->variant_name, 'product' => $x->product_name,
            'quantity' => (int) $x->quantity, 'at' => $x->delivered_at?->toIso8601String(), 'isDemo' => (bool) $x->is_demo])->all();
    }

    // ------------------------------------------------------------------ authed

    /** GET /v2/market/prefill?game=pubg — the player's saved M01 UID/IGN for a game. */
    public function prefill(Request $r): JsonResponse
    {
        $game = (string) $r->query('game', '');
        if (! preg_match('/^[a-z0-9_-]{2,20}$/', $game)) {
            return $this->ok(null);
        }
        $i = Tournament::identityFor($this->user($r), $game);

        return $this->ok($i ? ['uid' => $i->uid, 'ign' => $i->ign, 'status' => $i->status, 'gameKey' => $game] : null);
    }

    /** POST /v2/market/quote {items:[{variantId, quantity}]} — server prices for the cart (nothing is charged). */
    public function quote(Request $r): JsonResponse
    {
        if ($g = $this->guard()) {
            return $g;
        }
        $lines = array_slice((array) $r->input('items', []), 0, 50);
        $out = [];
        $total = 0.0;
        $subtotal = 0.0;
        foreach ($lines as $i => $l) {
            $v = MarketVariant::find((int) ($l['variantId'] ?? 0));
            $p = $v ? MarketProduct::find($v->product_id) : null;
            $qty = max(1, (int) ($l['quantity'] ?? 1));
            if (! $v || ! $p || ! $v->is_active || ! Catalog::isVisible($p)) {
                $out[] = ['index' => $i, 'variantId' => (string) ($l['variantId'] ?? ''), 'available' => false, 'error' => 'No longer available'];

                continue;
            }
            $price = Catalog::price($v, $qty);
            $line = Catalog::r($price['final'] * $qty);
            $ok = Catalog::inStock($v, $qty);
            if ($ok) {
                $total += $line;
                $subtotal += $price['list'] * $qty;
            }
            $out[] = ['index' => $i, 'variantId' => (string) $v->id, 'productSlug' => $p->slug, 'productName' => $p->name, 'variantName' => $v->name,
                'image' => $p->image, 'quantity' => $qty, 'unitListBac' => $price['list'], 'unitPriceBac' => $price['final'], 'lineTotalBac' => $line,
                'discount' => $price['discount'], 'available' => $ok, 'error' => $ok ? null : ($v->stock_available > 0 ? 'Only '.$v->stock_available.' left' : 'Sold out'),
                'stock' => Catalog::stockView($v)];
        }
        $u = $this->user($r);

        return $this->ok(['lines' => $out, 'subtotalBac' => Catalog::r($subtotal), 'discountBac' => Catalog::r($subtotal - $total), 'totalBac' => Catalog::r($total),
            'balance' => round((float) $u->balance, 2), 'approx' => Catalog::approx(Catalog::r($total)), 'pinRequired' => Catalog::s('require_wallet_pin', true) && WalletPin::has(User::find($u->id)),
            'serverTime' => now()->toIso8601String()]);
    }

    /** POST /v2/market/orders  Idempotency-Key header; {items:[{variantId, quantity, fields:{}}], expectedTotal?, note?, walletPin?} */
    public function checkout(Request $r): JsonResponse
    {
        $u = $this->user($r);
        $key = (string) $r->header('Idempotency-Key', (string) $r->input('idempotencyKey', ''));
        $limKey = 'm11-checkout:'.$u->id;
        if (RateLimiter::tooManyAttempts($limKey, 20)) {
            return response()->json(['status' => false, 'code' => 'rate_limited', 'message' => 'Too many checkout attempts. Wait a minute.'], 429);
        }
        RateLimiter::hit($limKey, 60);
        // replay of an already-committed key returns the same order before any PIN prompt
        if ($key !== '' && ($dup = MarketOrder::where('idempotency_key', "mkt:{$u->id}:{$key}")->first())) {
            return $this->ok(['order' => Present::order($dup), 'duplicate' => true]);
        }
        if (Catalog::s('require_wallet_pin', true) && ($deny = WalletPin::guard($r, $u))) {
            return $deny;
        }
        try {
            $expected = $r->input('expectedTotal');
            $res = Orders::checkout($u, (array) $r->input('items', []), $key, is_numeric($expected) ? (float) $expected : null,
                $r->input('note') !== null ? (string) $r->input('note') : null, $r);
        } catch (MarketError $e) {
            return $e->toResponse();
        }

        return $this->ok(['order' => Present::order($res['order']), 'duplicate' => $res['duplicate'],
            'balance' => (float) \App\Models\User::whereKey($u->id)->value('balance')], $res['duplicate'] ? 200 : 201);
    }

    /** GET /v2/market/orders?status=&q=&game=&from=&to=&page */
    public function orders(Request $r): JsonResponse
    {
        $u = $this->user($r);
        $q = MarketOrder::where('user_id', $u->id);
        $status = (string) $r->query('status', '');
        if ($status === 'open') {
            $q->whereIn('status', ['pending', 'on_hold', 'processing', 'action_required']);
        } elseif ($status !== '' && preg_match('/^[a-z_]{3,24}$/', $status)) {
            $q->where('status', $status);
        }
        if ($s = trim(mb_substr((string) $r->query('q', ''), 0, 60))) {
            $like = '%'.mb_strtolower(str_replace(['%', '_'], ['\%', '\_'], $s)).'%';
            $q->where(fn ($w) => $w->whereRaw('LOWER(order_no) LIKE ?', [$like])
                ->orWhereIn('id', MarketOrderItem::where('user_id', $u->id)->where(fn ($x) => $x->whereRaw('LOWER(product_name) LIKE ?', [$like])->orWhereRaw('LOWER(variant_name) LIKE ?', [$like]))->select('order_id')));
        }
        if ($game = (string) $r->query('game', '')) {
            $q->whereIn('id', MarketOrderItem::where('user_id', $u->id)->where('game_key', $game)->select('order_id'));
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $r->query('from'))) {
            $q->where('created_at', '>=', $r->query('from').' 00:00:00');
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $r->query('to'))) {
            $q->where('created_at', '<=', $r->query('to').' 23:59:59');
        }
        $total = (clone $q)->count();
        $per = 15;
        $page = max(1, (int) $r->query('page', 1));
        $rows = $q->orderByDesc('id')->offset(($page - 1) * $per)->limit($per)->get();
        $counts = MarketOrder::where('user_id', $u->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return $this->ok(['results' => $rows->map(fn ($o) => Present::order($o, false, false))->all(), 'total' => $total, 'page' => $page,
            'lastPage' => max(1, (int) ceil($total / $per)), 'counts' => $counts]);
    }

    private function ownOrder(Request $r, string $id): ?MarketOrder
    {
        $o = ctype_digit($id) ? MarketOrder::find((int) $id) : MarketOrder::where('order_no', $id)->first();

        return $o && (int) $o->user_id === (int) $this->user($r)->id ? $o : null;
    }

    /** GET /v2/market/orders/{id} (id or order number) */
    public function order(Request $r, string $id): JsonResponse
    {
        $o = $this->ownOrder($r, $id);
        if (! $o) {
            return response()->json(['status' => false, 'message' => 'Order not found'], 404);
        }

        return $this->ok(Present::order($o) + ['serverTime' => now()->toIso8601String()]);
    }

    /** POST /v2/market/orders/{id}/cancel */
    public function cancel(Request $r, string $id): JsonResponse
    {
        $o = $this->ownOrder($r, $id);
        if (! $o) {
            return response()->json(['status' => false, 'message' => 'Order not found'], 404);
        }
        try {
            $o = Orders::buyerCancel((int) $o->id, $this->user($r));
        } catch (MarketError $e) {
            return $e->toResponse();
        }
        Orders::pushBalanceFor((int) $o->user_id);

        return $this->ok(Present::order($o));
    }

    /** GET /v2/market/orders/{id}/items/{itemId}/codes — owner only, delivered items only. */
    public function codes(Request $r, string $id, string $itemId): JsonResponse
    {
        $o = $this->ownOrder($r, $id);
        $it = $o ? MarketOrderItem::where('order_id', $o->id)->whereKey((int) $itemId)->first() : null;
        if (! $it) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        $lim = 'm11-codes:'.$o->user_id;
        if (RateLimiter::tooManyAttempts($lim, 30)) {
            return response()->json(['status' => false, 'message' => 'Too many requests'], 429);
        }
        RateLimiter::hit($lim, 600);
        if ($it->status !== 'delivered') {
            return response()->json(['status' => false, 'code' => 'not_delivered', 'message' => 'Codes appear here once the item is delivered'], 409);
        }

        return response()->json(['status' => true, 'data' => ['codes' => Orders::revealCodes($it, (int) $o->user_id), 'note' => $it->delivery_note]])
            ->header('Cache-Control', 'no-store');
    }

    /** GET /v2/market/orders/{id}/items/{itemId}/proof — the delivery screenshot staff attached (owner only). */
    public function proof(Request $r, string $id, string $itemId)
    {
        $o = $this->ownOrder($r, $id);
        $it = $o ? MarketOrderItem::where('order_id', $o->id)->whereKey((int) $itemId)->where('status', 'delivered')->first() : null;

        return MarketAdminController::streamProof($it);
    }

    /** POST /v2/market/orders/{id}/items/{itemId}/review {rating 1-5, body?} */
    public function review(Request $r, string $id, string $itemId): JsonResponse
    {
        if (! Catalog::s('reviews_enabled', true)) {
            return response()->json(['status' => false, 'message' => 'Reviews are turned off'], 403);
        }
        $o = $this->ownOrder($r, $id);
        $it = $o ? MarketOrderItem::where('order_id', $o->id)->whereKey((int) $itemId)->first() : null;
        if (! $it) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        $rating = (int) $r->input('rating', 0);
        $body = trim(strip_tags((string) $r->input('body', '')));
        if ($rating < 1 || $rating > 5) {
            return response()->json(['status' => false, 'message' => 'Choose 1–5 stars', 'errors' => ['rating' => 'Choose 1–5 stars']], 422);
        }
        if (mb_strlen($body) > 600) {
            return response()->json(['status' => false, 'message' => 'Keep it under 600 characters', 'errors' => ['body' => 'Too long']], 422);
        }
        if ($it->status !== 'delivered' || ! $it->delivered_at || $it->delivered_at->lt(now()->subDays((int) Catalog::s('review_window_days', 30)))) {
            return response()->json(['status' => false, 'code' => 'not_eligible', 'message' => 'Only delivered items can be reviewed, within the review window'], 409);
        }
        if (MarketReview::where('order_item_id', $it->id)->exists()) {
            return response()->json(['status' => false, 'code' => 'already_reviewed', 'message' => 'You already reviewed this item'], 409);
        }
        try {
            $rev = DB::transaction(function () use ($it, $rating, $body, $o) {
                $rev = MarketReview::create(['product_id' => $it->product_id, 'user_id' => $o->user_id, 'order_item_id' => $it->id, 'rating' => $rating, 'body' => $body ?: null]);
                self::refreshRating((int) $it->product_id);

                return $rev;
            });
        } catch (\Illuminate\Database\QueryException) {
            return response()->json(['status' => false, 'code' => 'already_reviewed', 'message' => 'You already reviewed this item'], 409);
        }

        return $this->ok(['id' => (string) $rev->id, 'rating' => $rating], 201);
    }

    public static function refreshRating(int $productId): void
    {
        $agg = MarketReview::where('product_id', $productId)->where('status', 'published')->selectRaw('count(*) as n, avg(rating) as a')->first();
        MarketProduct::whereKey($productId)->update(['rating_count' => (int) ($agg->n ?? 0), 'rating_avg' => round((float) ($agg->a ?? 0), 2)]);
    }

    /** GET /v2/market/wishlist */
    public function wishlist(Request $r): JsonResponse
    {
        $u = $this->user($r);
        $ids = $this->wishIds($u);
        $products = Catalog::visibleProducts()->whereIn('id', $ids ?: [0])->get();

        return $this->ok($this->cards($products, $u));
    }

    /** POST|DELETE /v2/market/wishlist/{productId} */
    public function wish(Request $r, string $productId): JsonResponse
    {
        if (! Catalog::s('wishlist_enabled', true)) {
            return response()->json(['status' => false, 'message' => 'Wishlist is turned off'], 403);
        }
        $u = $this->user($r);
        $p = MarketProduct::find((int) $productId);
        if (! $p || ! Catalog::isVisible($p)) {
            return response()->json(['status' => false, 'message' => 'Product not found'], 404);
        }
        if ($r->isMethod('delete')) {
            MarketWishlist::where('user_id', $u->id)->where('product_id', $p->id)->delete();

            return $this->ok(['wishlisted' => false]);
        }
        if (MarketWishlist::where('user_id', $u->id)->count() >= 200) {
            return response()->json(['status' => false, 'message' => 'Wishlist is full (200)'], 422);
        }
        MarketWishlist::firstOrCreate(['user_id' => $u->id, 'product_id' => $p->id]);

        return $this->ok(['wishlisted' => true]);
    }
}
