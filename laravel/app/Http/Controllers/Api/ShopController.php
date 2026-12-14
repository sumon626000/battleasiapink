<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CoinRate;
use App\Models\ShopItem;
use App\Models\ShopOrder;
use App\Support\Input;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShopController extends Controller
{
    /** Node: USD list price per BAC used to derive package prices. */
    private const USD_PER_BAC = 0.05;

    // ================= BAC packages =================

    // GET /api/v4/shop/items  (public; admin passes includeInactive=true)
    public function items(Request $request): JsonResponse
    {
        $q = ShopItem::query();
        if ($request->query('includeInactive') !== 'true') {
            $q->where('is_active', true);
            // Module 06: hide packages outside their active window
            $q->where(fn ($w) => $w->whereNull('active_from')->orWhere('active_from', '<=', now()))
                ->where(fn ($w) => $w->whereNull('active_until')->orWhere('active_until', '>', now()));
        }
        if ($cat = (string) $request->query('category', '')) {
            $q->where('badge', $cat);
        }
        $type = (string) $request->query('type', $request->query('status', ''));
        if (in_array($type, ['available', 'soldout'], true)) {
            $q->where('status', $type);
        }
        if ($s = trim((string) $request->query('search', ''))) {
            $q->where(function ($w) use ($s) {
                $w->where('symbol', 'like', "%{$s}%")->orWhere('badge', 'like', "%{$s}%");
            });
        }
        $total = (clone $q)->count();
        $limit = max(1, min(200, (int) $request->query('limit', 100)));
        $items = $q->orderBy('amount')->limit($limit)->get();

        return response()->json([
            'status' => true,
            'data' => $items->map(fn ($i) => $this->serializeItem($i))->all(),
            'pagination' => ['total' => $total],
        ]);
    }

    // GET /api/v4/shop/items/{id}  (public)
    public function item(string $id): JsonResponse
    {
        $item = ShopItem::find($id);
        if (! $item) {
            return response()->json(['status' => false, 'message' => 'Shop item not found'], 404);
        }

        return response()->json(['status' => true, 'data' => $this->serializeItem($item)]);
    }

    // POST /api/v4/shop/items  (admin)
    public function storeItem(Request $request): JsonResponse
    {
        $amount = $this->readAmount($request->input('amount'));
        $discount = $this->readDiscount(Input::get($request, 'discount_percent'));
        if ($amount === null || $discount === null) {
            return response()->json(['status' => false, 'message' => 'Enter a BAC amount and a discount from 0 to 90'], 400);
        }
        $image = $this->readImage($request->input('image'));
        if ($image === null) {
            return response()->json(['status' => false, 'message' => 'Image must be an uploaded shop file'], 400);
        }
        if (ShopItem::where('symbol', 'BAC')->where('amount', $amount)->exists()) {
            return response()->json(['status' => false, 'message' => 'A pack with this BAC amount already exists'], 409);
        }

        $isActive = $request->input('isActive', $request->input('is_active', true));
        $item = ShopItem::create([
            'amount' => $amount,
            'badge' => (string) ($request->input('badge') ?: 'None'),
            ...$this->pricesFor($amount, $discount),
            'symbol' => 'BAC',
            'payment_options' => $request->input('paymentOptions', $request->input('payment_options', ['bkash', 'nagad', 'crypto'])),
            'image' => $image,
            'is_active' => filter_var($isActive, FILTER_VALIDATE_BOOLEAN),
            'status' => 'available',
        ]);

        return response()->json(['status' => true, 'data' => $this->serializeItem($item)], 201);
    }

    // PUT /api/v4/shop/items/{id}  (admin)
    public function updateItem(Request $request, string $id): JsonResponse
    {
        $item = ShopItem::find($id);
        if (! $item) {
            return response()->json(['status' => false, 'message' => 'Shop item not found'], 404);
        }
        $amount = $request->exists('amount') ? $this->readAmount($request->input('amount')) : (int) round((float) $item->amount);
        $discount = Input::has($request, 'discount_percent') ? $this->readDiscount(Input::get($request, 'discount_percent')) : (float) $item->discount_percent;
        if ($amount === null || $discount === null) {
            return response()->json(['status' => false, 'message' => 'Enter a BAC amount and a discount from 0 to 90'], 400);
        }
        if ($request->exists('image')) {
            $image = $this->readImage($request->input('image'));
            if ($image === null) {
                return response()->json(['status' => false, 'message' => 'Image must be an uploaded shop file'], 400);
            }
            $item->image = $image;
        }
        if (ShopItem::where('symbol', 'BAC')->where('amount', $amount)->where('id', '!=', $item->id)->exists()) {
            return response()->json(['status' => false, 'message' => 'A pack with this BAC amount already exists'], 409);
        }

        $item->amount = $amount;
        $item->fill($this->pricesFor($amount, $discount));
        if ($request->exists('badge')) {
            $item->badge = (string) ($request->input('badge') ?: 'None');
        }
        if (Input::has($request, 'is_active')) {
            $item->is_active = filter_var(Input::get($request, 'is_active'), FILTER_VALIDATE_BOOLEAN);
        }
        if (in_array($request->input('status'), ['available', 'soldout'], true)) {
            $item->status = $request->input('status');
        }
        $item->save();

        return response()->json(['status' => true, 'data' => $this->serializeItem($item)]);
    }

    // DELETE /api/v4/shop/items/{id}  (admin)
    public function destroyItem(string $id): JsonResponse
    {
        $item = ShopItem::find($id);
        if (! $item) {
            return response()->json(['status' => false, 'message' => 'Shop item not found'], 404);
        }
        $item->delete();

        return response()->json(['status' => true, 'message' => 'Shop item deleted']);
    }

    private function readAmount($raw): ?int
    {
        if (! is_numeric($raw)) {
            return null;
        }
        $n = (float) $raw;
        if ($n <= 0 || $n > 1_000_000) {
            return null;
        }

        return (int) round($n);
    }

    private function readDiscount($raw): ?float
    {
        if ($raw === null || $raw === '') {
            return 0.0;
        }
        if (! is_numeric($raw)) {
            return null;
        }
        $d = (float) $raw;
        if ($d < 0 || $d > 90) {
            return null;
        }

        return round($d, 1);
    }

    /** '' allowed; otherwise an /uploads/ or /assets/ path (no traversal). null = rejected. */
    private function readImage($raw): ?string
    {
        $v = trim((string) ($raw ?? ''));
        if ($v === '') {
            return '';
        }
        if (str_contains($v, '..') || str_contains($v, '\\')) {
            return null;
        }
        $path = parse_url($v, PHP_URL_PATH) ?: '';
        if (str_starts_with($path, '/uploads/') || str_starts_with($path, '/api/uploads/') || str_starts_with($path, '/assets/') || str_starts_with($path, '/storage/')) {
            return mb_substr($v, 0, 500);
        }

        return null;
    }

    private function pricesFor(int $amount, float $discount): array
    {
        $original = round($amount * self::USD_PER_BAC, 2);
        $price = round($original * (1 - $discount / 100), 2);

        return ['price' => $price, 'original_price' => $original, 'discount_percent' => (int) round($discount)];
    }

    // ================= Coin rates =================

    // GET /api/v4/shop/coins  (admin) — Node: { results, count }
    public function coinRates(): JsonResponse
    {
        $rows = CoinRate::orderBy('region')->orderBy('currency')->get()->map(fn ($r) => $this->serializeRate($r))->all();

        return response()->json(['status' => true, 'data' => ['results' => $rows, 'count' => count($rows)]]);
    }

    // GET /api/v4/shop/coins/public and /api/v3/shop/coins/public — active rates as a flat list
    public function coinRatesPublic(): JsonResponse
    {
        $rows = CoinRate::where('is_active', true)->orderBy('region')->orderBy('currency')->get()->map(fn ($r) => $this->serializeRate($r))->all();

        return response()->json(['status' => true, 'data' => $rows]);
    }

    // POST /api/v4/shop/coins  (admin)
    public function storeCoinRate(Request $request): JsonResponse
    {
        $region = strtolower(trim((string) $request->input('region', '')));
        $currency = strtoupper(trim((string) $request->input('currency', '')));
        $rate = $request->input('rate');
        if ($region === '' || $currency === '' || $rate === null || $rate === '') {
            return response()->json(['status' => false, 'message' => 'Region, currency and rate are required'], 400);
        }
        if (! is_numeric($rate) || (float) $rate < 0) {
            return response()->json(['status' => false, 'message' => 'Rate must be a non-negative number'], 400);
        }
        if (CoinRate::where('region', $region)->where('currency', $currency)->exists()) {
            return response()->json(['status' => false, 'message' => 'Coin rate already exists for this region/currency'], 409);
        }
        $row = CoinRate::create([
            'region' => $region,
            'currency' => $currency,
            'rate' => $currency === 'BDT' ? 1 : (float) $rate, // base lock: 1 BAC = 1 BDT
            'is_active' => filter_var(Input::get($request, 'is_active', true), FILTER_VALIDATE_BOOLEAN),
        ]);

        return response()->json(['status' => true, 'data' => $this->serializeRate($row)], 201);
    }

    // PUT /api/v4/shop/coins/{id}  (admin)
    public function updateCoinRate(Request $request, string $id): JsonResponse
    {
        $row = CoinRate::find($id);
        if (! $row) {
            return response()->json(['status' => false, 'message' => 'Coin rate not found'], 404);
        }
        if ($request->filled('region')) {
            $row->region = strtolower(trim((string) $request->input('region')));
        }
        if ($request->filled('currency')) {
            $row->currency = strtoupper(trim((string) $request->input('currency')));
        }
        if ($request->input('rate') !== null && $request->input('rate') !== '') {
            $rate = $request->input('rate');
            if (! is_numeric($rate) || (float) $rate < 0) {
                return response()->json(['status' => false, 'message' => 'Rate must be a non-negative number'], 400);
            }
            $row->rate = (float) $rate;
        }
        if ($row->currency === 'BDT') {
            $row->rate = 1;
        }
        if (Input::has($request, 'is_active')) {
            $row->is_active = filter_var(Input::get($request, 'is_active'), FILTER_VALIDATE_BOOLEAN);
        }
        if (CoinRate::where('region', $row->region)->where('currency', $row->currency)->where('id', '!=', $row->id)->exists()) {
            return response()->json(['status' => false, 'message' => 'Coin rate already exists for this region/currency'], 409);
        }
        $row->save();

        return response()->json(['status' => true, 'data' => $this->serializeRate($row)]);
    }

    // DELETE /api/v4/shop/coins/{id}  (admin)
    public function destroyCoinRate(string $id): JsonResponse
    {
        $row = CoinRate::find($id);
        if (! $row) {
            return response()->json(['status' => false, 'message' => 'Coin rate not found'], 404);
        }
        $row->delete();

        return response()->json(['status' => true, 'message' => 'Coin rate deleted']);
    }

    // ================= Orders =================

    // POST /api/v3/shop/orders/checkout  (authed)
    public function checkout(Request $request): JsonResponse
    {
        $userId = $request->attributes->get('userId');
        $itemId = $request->input('itemId');
        $paymentMethod = (string) $request->input('paymentMethod', '');

        $item = ShopItem::find($itemId);
        if (! $item || ! $item->is_active) {
            return response()->json(['status' => false, 'message' => 'Item not available'], 400);
        }

        $order = ShopOrder::create([
            'user_id' => $userId,
            'item_id' => $item->id,
            'amount' => $item->amount,
            'price' => $item->price,
            'payment_method' => $paymentMethod,
            'status' => 'pending',
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Order placed. Awaiting payment confirmation.',
            'data' => ['order' => $this->serializeOrder($order)],
        ]);
    }

    // GET /api/v3/shop/orders/me  (authed)
    public function myOrders(Request $request): JsonResponse
    {
        $userId = $request->attributes->get('userId');
        $orders = ShopOrder::where('user_id', $userId)->orderByDesc('id')->get();

        return response()->json([
            'status' => true,
            'data' => ['results' => $orders->map(fn ($o) => $this->serializeOrder($o))->all()],
        ]);
    }

    // ================= serializers =================

    private function serializeItem(ShopItem $i): array
    {
        $id = (string) $i->id;

        return [
            '_id' => $id,
            'id' => $id,
            'amount' => (float) $i->amount,
            'badge' => $i->badge,
            'price' => (float) $i->price,
            'originalPrice' => $i->original_price !== null ? (float) $i->original_price : null,
            'discountPercent' => (int) $i->discount_percent,
            'symbol' => $i->symbol ?: 'BAC',
            'paymentOptions' => $i->payment_options ?: [],
            'image' => $i->image ?: '',
            'isActive' => (bool) $i->is_active,
            'status' => $i->status ?: 'available',
            'createdAt' => $i->created_at?->toIso8601String(),
            'updatedAt' => $i->updated_at?->toIso8601String(),
        ];
    }

    private function serializeRate(CoinRate $r): array
    {
        $id = (string) $r->id;

        return [
            '_id' => $id,
            'id' => $id,
            'region' => $r->region,
            'currency' => $r->currency,
            'rate' => (float) $r->rate,
            'isActive' => (bool) $r->is_active,
            'createdAt' => $r->created_at?->toIso8601String(),
            'updatedAt' => $r->updated_at?->toIso8601String(),
        ];
    }

    private function serializeOrder(ShopOrder $o): array
    {
        $id = (string) $o->id;

        return [
            '_id' => $id,
            'id' => $id,
            'userId' => (string) $o->user_id,
            'itemId' => $o->item_id !== null ? (string) $o->item_id : null,
            'amount' => (float) $o->amount,
            'price' => (float) $o->price,
            'paymentMethod' => $o->payment_method,
            'status' => $o->status,
            'createdAt' => $o->created_at?->toIso8601String(),
            'updatedAt' => $o->updated_at?->toIso8601String(),
        ];
    }
}
