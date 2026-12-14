<?php

namespace App\Http\Controllers\Api\M11;

use App\Http\Controllers\Controller;
use App\Models\LedgerEntry;
use App\Models\MarketCategory;
use App\Models\MarketCode;
use App\Models\MarketOrder;
use App\Models\MarketOrderItem;
use App\Models\MarketProduct;
use App\Models\MarketReview;
use App\Models\MarketSupplier;
use App\Models\MarketVariant;
use App\Models\MarketVariantHistory;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M01\Tournament;
use App\Support\M11\Catalog;
use App\Support\M11\MarketError;
use App\Support\M11\Orders;
use App\Support\M11\Present;
use App\Support\M11\Suppliers\Suppliers;
use App\Support\Media;
use App\Support\UploadStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Module 11 — admin: catalogue (categories / products / variants / images), pricing + product-wise discounts, stock and
 * encrypted code inventory, suppliers, fulfilment desk (claim / deliver with proof / fail + refund / holds), orders search
 * + CSV, reviews moderation, analytics. Permissions: marketplace.view | catalog | inventory | fulfil | refund | reports | codes | settings.
 */
class MarketAdminController extends Controller
{
    private function deny(Request $r, string ...$perms): ?JsonResponse
    {
        $u = $r->attributes->get('authUser');
        foreach ($perms as $p) {
            if (AdminAccess::allows($u instanceof User ? $u : null, $p)) {
                return null;
            }
        }

        return response()->json(['status' => false, 'message' => 'Forbidden: missing permission '.implode(' or ', $perms)], 403);
    }

    private function me(Request $r): User
    {
        return $r->attributes->get('authUser');
    }

    private function ok($data, int $status = 200): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $data], $status);
    }

    private function invalid(array $errors, string $msg = 'Check the highlighted fields'): JsonResponse
    {
        return response()->json(['status' => false, 'message' => $msg, 'errors' => $errors], 422);
    }

    private function reason(Request $r, int $min = 3): ?string
    {
        $v = trim(strip_tags((string) $r->input('reason', '')));

        return mb_strlen($v) >= $min ? mb_substr($v, 0, 500) : null;
    }

    private function noReason(): JsonResponse
    {
        return $this->invalid(['reason' => 'A reason is required (3+ characters)'], 'A reason is required');
    }

    private function date(?string $v): ?Carbon
    {
        if ($v === null || trim($v) === '') {
            return null;
        }
        try {
            return Carbon::parse($v)->utc();
        } catch (Throwable) {
            return null;
        }
    }

    // ================================================================== meta

    /** GET /v3/market/meta */
    public function meta(Request $r): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.view')) {
            return $d;
        }
        $staff = User::whereIn('role_type', ['admin', 'official'])->orderBy('username')->limit(200)->get(['id', 'username']);

        return $this->ok([
            'games' => collect(Tournament::GAME_LABELS)->map(fn ($l, $k) => ['key' => $k, 'label' => $l])->values()->all(),
            'categories' => MarketCategory::orderBy('sort_order')->orderBy('name')->get()->map(fn ($c) => Catalog::category($c) + ['isActive' => (bool) $c->is_active, 'sortOrder' => (int) $c->sort_order, 'isDemo' => (bool) $c->is_demo])->all(),
            'suppliers' => MarketSupplier::orderBy('name')->get()->map(fn ($s) => $this->supplierRow($s))->all(),
            'drivers' => Suppliers::list(),
            'staff' => $staff->map(fn ($u) => ['id' => (string) $u->id, 'username' => $u->username])->all(),
            'enums' => ['types' => Catalog::TYPES, 'delivery' => Catalog::DELIVERY, 'statuses' => Catalog::STATUSES, 'stockModes' => Catalog::STOCK_MODES,
                'fieldTypes' => Catalog::FIELD_TYPES, 'currencies' => \App\Models\WalletCurrency::orderBy('code')->pluck('code')->all()],
            'me' => (string) $this->me($r)->id,
        ]);
    }

    // ================================================================== categories

    /** POST /v3/market/categories, PUT /v3/market/categories/{id} */
    public function categorySave(Request $r, ?string $id = null): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.catalog')) {
            return $d;
        }
        $c = $id ? MarketCategory::find((int) $id) : new MarketCategory();
        if (! $c) {
            return response()->json(['status' => false, 'message' => 'Category not found'], 404);
        }
        $before = $c->exists ? $c->only(['name', 'slug', 'parent_id', 'game_key', 'is_active', 'sort_order']) : [];
        $errors = [];
        if ($r->exists('name') || ! $c->exists) {
            $name = trim(strip_tags((string) $r->input('name', '')));
            if ($name === '' || mb_strlen($name) > 120) {
                $errors['name'] = 'Name is required (max 120)';
            }
            $c->name = $name;
        }
        $slug = Str::slug((string) ($r->input('slug') ?: ($c->slug ?: $c->name)));
        if ($slug === '' || MarketCategory::where('slug', $slug)->where('id', '!=', (int) $c->id)->exists()) {
            $errors['slug'] = 'Slug is empty or already used';
        }
        $c->slug = mb_substr($slug, 0, 80);
        if ($r->exists('parentId')) {
            $pid = $r->input('parentId') ? (int) $r->input('parentId') : null;
            $parent = $pid ? MarketCategory::find($pid) : null;
            if ($pid && (! $parent || $parent->parent_id || $pid === (int) $c->id)) {
                $errors['parentId'] = 'Parent must be an existing top-level category';
            }
            $c->parent_id = $pid;
        }
        if ($r->exists('gameKey')) {
            $gk = $r->input('gameKey') ?: null;
            if ($gk !== null && ! preg_match('/^[a-z0-9_-]{2,20}$/', (string) $gk)) {
                $errors['gameKey'] = 'Invalid game key';
            }
            $c->game_key = $gk;
        }
        foreach (['description' => 2000] as $k => $max) {
            if ($r->exists($k)) {
                $c->{$k} = mb_substr(strip_tags((string) $r->input($k, '')), 0, $max);
            }
        }
        foreach (['icon', 'banner'] as $k) {
            if ($r->exists($k)) {
                $img = $this->imagePath($r->input($k));
                if ($img === null) {
                    $errors[$k] = 'Use an uploaded image or an /assets/ path';
                }
                $c->{$k} = (string) $img;
            }
        }
        $c->kind = in_array($r->input('kind', $c->kind ?: 'category'), ['game', 'category'], true) ? $r->input('kind', $c->kind ?: 'category') : 'category';
        if ($r->exists('sortOrder')) {
            $c->sort_order = (int) $r->input('sortOrder');
        }
        if ($r->exists('isActive')) {
            $c->is_active = $r->boolean('isActive');
        }
        if ($r->exists('featured')) {
            $c->is_featured = $r->boolean('featured');
        }
        if ($errors) {
            return $this->invalid($errors);
        }
        $c->save();
        Audit::log((int) $this->me($r)->id, $id ? 'market.category_updated' : 'market.category_created', 'market_category', (string) $c->id, $before,
            $c->only(['name', 'slug', 'parent_id', 'game_key', 'is_active', 'sort_order']));

        return $this->ok(Catalog::category($c) + ['isActive' => (bool) $c->is_active, 'sortOrder' => (int) $c->sort_order], $id ? 200 : 201);
    }

    /** DELETE /v3/market/categories/{id} — only when empty (otherwise hide it). */
    public function categoryDelete(Request $r, string $id): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.catalog')) {
            return $d;
        }
        $c = MarketCategory::find((int) $id);
        if (! $c) {
            return response()->json(['status' => false, 'message' => 'Category not found'], 404);
        }
        if (MarketProduct::where('category_id', $c->id)->exists() || MarketCategory::where('parent_id', $c->id)->exists()) {
            return response()->json(['status' => false, 'message' => 'This category has products or sub-categories — hide it instead of deleting'], 409);
        }
        $c->delete();
        Audit::log((int) $this->me($r)->id, 'market.category_deleted', 'market_category', (string) $id, ['name' => $c->name], []);

        return $this->ok(['deleted' => true]);
    }

    // ================================================================== products

    /** GET /v3/market/products?q&status&category&page&showDemo */
    public function products(Request $r): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.view')) {
            return $d;
        }
        $q = MarketProduct::query();
        if (! $r->boolean('showDemo')) {
            $q->where('is_demo', false);
        }
        if (in_array($s = (string) $r->query('status', ''), Catalog::STATUSES, true)) {
            $q->where('status', $s);
        } elseif ($s !== 'all') {
            $q->where('status', '!=', 'archived');
        }
        if ($cat = (int) $r->query('category', 0)) {
            $q->whereIn('category_id', MarketCategory::where('parent_id', $cat)->pluck('id')->push($cat));
        }
        if ($term = trim(mb_substr((string) $r->query('q', ''), 0, 60))) {
            $like = '%'.mb_strtolower(str_replace(['%', '_'], ['\%', '\_'], $term)).'%';
            $q->where(fn ($w) => $w->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(sku) LIKE ?', [$like])
                ->orWhereIn('id', MarketVariant::whereRaw('LOWER(sku) LIKE ?', [$like])->select('product_id')));
        }
        $total = (clone $q)->count();
        $per = 25;
        $page = max(1, (int) $r->query('page', 1));
        $rows = $q->orderBy('sort_order')->orderByDesc('id')->offset(($page - 1) * $per)->limit($per)->get();
        $variants = MarketVariant::whereIn('product_id', $rows->pluck('id'))->orderBy('sort_order')->orderBy('price_bac')->get()->groupBy('product_id');
        $cats = MarketCategory::pluck('name', 'id');

        return $this->ok(['results' => $rows->map(fn ($p) => $this->productRow($p, $variants[$p->id] ?? collect(), $cats))->all(),
            'total' => $total, 'page' => $page, 'lastPage' => max(1, (int) ceil($total / $per))]);
    }

    private function productRow(MarketProduct $p, $variants, $cats = null, bool $full = false): array
    {
        $low = Catalog::s('low_stock_alert', true);
        $row = [
            'id' => (string) $p->id, 'slug' => $p->slug, 'sku' => $p->sku, 'name' => $p->name, 'subtitle' => (string) $p->subtitle,
            'categoryId' => (string) $p->category_id, 'categoryName' => $cats[$p->category_id] ?? null, 'supplierId' => $p->supplier_id ? (string) $p->supplier_id : null,
            'type' => $p->product_type, 'deliveryMethod' => $p->delivery_method, 'etaMinutes' => (int) $p->delivery_eta_minutes, 'status' => $p->status,
            'publishAt' => $p->publish_at?->toIso8601String(), 'featured' => (bool) $p->is_featured, 'image' => $p->image, 'banner' => $p->banner,
            'soldCount' => (int) $p->sold_count, 'rating' => ['avg' => (float) $p->rating_avg, 'count' => (int) $p->rating_count], 'sortOrder' => (int) $p->sort_order,
            'isDemo' => (bool) $p->is_demo, 'updatedAt' => $p->updated_at?->toIso8601String(),
            'variants' => $variants->map(function (MarketVariant $v) use ($low) {
                $pr = Catalog::price($v);

                return [
                    'id' => (string) $v->id, 'sku' => $v->sku, 'name' => $v->name, 'units' => (int) $v->units, 'bonusUnits' => (int) $v->bonus_units,
                    'priceBac' => (float) $v->price_bac, 'finalBac' => $pr['final'], 'discountActive' => $pr['discount'] !== null,
                    'costAmount' => $v->cost_amount, 'costCurrency' => $v->cost_currency, 'costBac' => Catalog::costBac($v->cost_amount !== null ? (float) $v->cost_amount : null, $v->cost_currency),
                    'discountType' => $v->discount_type, 'discountValue' => (float) $v->discount_value, 'discountStartsAt' => $v->discount_starts_at?->toIso8601String(),
                    'discountEndsAt' => $v->discount_ends_at?->toIso8601String(), 'discountQuota' => $v->discount_quota, 'discountUsed' => (int) $v->discount_used,
                    'discountLabel' => $v->discount_label, 'stockMode' => $v->stock_mode, 'stockAvailable' => (int) $v->stock_available,
                    'stockReserved' => (int) $v->stock_reserved, 'stockSold' => (int) $v->stock_sold, 'lowStockThreshold' => (int) $v->low_stock_threshold,
                    'lowStock' => $low && $v->stock_mode !== 'unlimited' && (int) $v->stock_available <= (int) $v->low_stock_threshold,
                    'perUserLimit' => (int) $v->per_user_limit, 'isActive' => (bool) $v->is_active, 'sortOrder' => (int) $v->sort_order, 'supplierSku' => $v->supplier_sku,
                ];
            })->values()->all(),
        ];
        if ($full) {
            $row += ['description' => (string) $p->description, 'rules' => (string) $p->rules, 'region' => $p->region, 'platform' => $p->platform,
                'validityDays' => $p->validity_days, 'fields' => $p->fields, 'effectiveFields' => Catalog::fieldsFor($p), 'perUserLimit' => (int) $p->per_user_limit,
                'perUserDailyLimit' => (int) $p->per_user_daily_limit, 'seoTitle' => $p->seo_title, 'seoDescription' => $p->seo_description,
                'visibleNow' => Catalog::isVisible($p)];
        }

        return $row;
    }

    /** GET /v3/market/products/{id} */
    public function product(Request $r, string $id): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.view')) {
            return $d;
        }
        $p = MarketProduct::find((int) $id);
        if (! $p) {
            return response()->json(['status' => false, 'message' => 'Product not found'], 404);
        }

        return $this->ok($this->productRow($p, MarketVariant::where('product_id', $p->id)->orderBy('sort_order')->orderBy('price_bac')->get(), MarketCategory::pluck('name', 'id'), true));
    }

    /** POST /v3/market/products, PUT /v3/market/products/{id} */
    public function productSave(Request $r, ?string $id = null): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.catalog')) {
            return $d;
        }
        $p = $id ? MarketProduct::find((int) $id) : new MarketProduct();
        if (! $p) {
            return response()->json(['status' => false, 'message' => 'Product not found'], 404);
        }
        $before = $p->exists ? $p->only(['name', 'status', 'category_id', 'delivery_method', 'per_user_limit', 'per_user_daily_limit', 'publish_at', 'is_featured']) : [];
        $e = [];
        $str = function (string $in, string $col, int $max, bool $required = false) use ($r, $p, &$e) {
            if ($r->exists($in) || (! $p->exists && $required)) {
                $v = trim(strip_tags((string) $r->input($in, '')));
                if ($required && $v === '') {
                    $e[$in] = 'Required';
                }
                $p->{$col} = $v === '' && ! $required ? null : mb_substr($v, 0, $max);
            }
        };
        $str('name', 'name', 160, true);
        $str('subtitle', 'subtitle', 200);
        $str('description', 'description', 6000);
        $str('rules', 'rules', 4000);
        $str('region', 'region', 60);
        $str('platform', 'platform', 60);
        $str('seoTitle', 'seo_title', 160);
        $str('seoDescription', 'seo_description', 300);
        if ($r->exists('categoryId') || ! $p->exists) {
            $cid = (int) $r->input('categoryId', 0);
            if (! MarketCategory::whereKey($cid)->exists()) {
                $e['categoryId'] = 'Choose a category';
            }
            $p->category_id = $cid;
        }
        $slug = Str::slug((string) ($r->input('slug') ?: ($p->slug ?: $p->name)));
        if ($slug === '' || MarketProduct::where('slug', $slug)->where('id', '!=', (int) $p->id)->exists()) {
            $e['slug'] = 'Slug is empty or already used';
        }
        $p->slug = mb_substr($slug, 0, 120);
        $sku = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($r->input('sku') ?: ($p->sku ?: 'P-'.strtoupper(Str::random(6))))) ?? '');
        if ($sku === '' || MarketProduct::where('sku', $sku)->where('id', '!=', (int) $p->id)->exists()) {
            $e['sku'] = 'SKU is empty or already used';
        }
        $p->sku = mb_substr($sku, 0, 60);
        foreach ([['type', 'product_type', Catalog::TYPES, 'topup'], ['deliveryMethod', 'delivery_method', Catalog::DELIVERY, 'manual'], ['status', 'status', Catalog::STATUSES, 'draft']] as [$in, $col, $allowed, $def]) {
            if ($r->exists($in) || ! $p->exists) {
                $v = (string) $r->input($in, $p->{$col} ?: $def);
                if (! in_array($v, $allowed, true)) {
                    $e[$in] = 'Invalid value';
                }
                $p->{$col} = $v;
            }
        }
        foreach ([['etaMinutes', 'delivery_eta_minutes', 0, 100000], ['perUserLimit', 'per_user_limit', 0, 100000], ['perUserDailyLimit', 'per_user_daily_limit', 0, 100000],
            ['sortOrder', 'sort_order', -100000, 100000]] as [$in, $col, $min, $max]) {
            if ($r->exists($in)) {
                $v = $r->input($in);
                if (! is_numeric($v) || (int) $v < $min || (int) $v > $max) {
                    $e[$in] = "Enter a whole number {$min}–{$max}";
                }
                $p->{$col} = (int) $v;
            }
        }
        if ($r->exists('validityDays')) {
            $p->validity_days = $r->input('validityDays') ? max(1, (int) $r->input('validityDays')) : null;
        }
        if ($r->exists('supplierId')) {
            $sid = $r->input('supplierId') ? (int) $r->input('supplierId') : null;
            if ($sid && ! MarketSupplier::whereKey($sid)->exists()) {
                $e['supplierId'] = 'Unknown supplier';
            }
            $p->supplier_id = $sid;
        }
        if ($r->exists('publishAt')) {
            $p->publish_at = $r->input('publishAt') ? $this->date((string) $r->input('publishAt')) : null;
        }
        if ($r->exists('featured')) {
            $p->is_featured = $r->boolean('featured');
        }
        foreach (['image', 'banner'] as $k) {
            if ($r->exists($k)) {
                $img = $this->imagePath($r->input($k));
                if ($img === null) {
                    $e[$k] = 'Use an uploaded image or an /assets/ path';
                }
                $p->{$k} = (string) $img;
            }
        }
        if ($r->exists('fields')) {
            if ($r->input('fields') === null) {
                $p->fields = null; // use the default form for the category
            } else {
                [$fields, $ferr] = Catalog::normalizeFields($r->input('fields'));
                if ($ferr) {
                    $e['fields'] = $ferr;
                }
                $p->fields = $fields;
            }
        }
        if ($p->exists && $p->status === 'archived' && $r->input('status') !== 'archived' && $r->exists('status') && $before['status'] === 'archived') {
            // un-archive is allowed explicitly
        }
        if ($e) {
            return $this->invalid($e);
        }
        $p->save();
        Audit::log((int) $this->me($r)->id, $id ? 'market.product_updated' : 'market.product_created', 'market_product', (string) $p->id, $before,
            $p->only(['name', 'status', 'category_id', 'delivery_method', 'per_user_limit', 'per_user_daily_limit', 'publish_at', 'is_featured']));

        return $this->product($r, (string) $p->id)->setStatusCode($id ? 200 : 201);
    }

    /** POST /v3/market/products/{id}/duplicate — copy as a draft (variants included, stock/codes/sales not copied). */
    public function productDuplicate(Request $r, string $id): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.catalog')) {
            return $d;
        }
        $p = MarketProduct::find((int) $id);
        if (! $p) {
            return response()->json(['status' => false, 'message' => 'Product not found'], 404);
        }
        $copy = DB::transaction(function () use ($p) {
            $sfx = strtolower(Str::random(4));
            $n = $p->replicate(['rating_avg', 'rating_count', 'sold_count']);
            $n->name = mb_substr($p->name.' (copy)', 0, 160);
            $n->slug = mb_substr($p->slug, 0, 110).'-'.$sfx;
            $n->sku = mb_substr($p->sku, 0, 50).'-'.strtoupper($sfx);
            $n->status = 'draft';
            $n->is_featured = false;
            $n->rating_avg = 0;
            $n->rating_count = 0;
            $n->sold_count = 0;
            $n->save();
            foreach (MarketVariant::where('product_id', $p->id)->get() as $v) {
                $nv = $v->replicate(['stock_available', 'stock_reserved', 'stock_sold', 'discount_used']);
                $nv->product_id = $n->id;
                $nv->sku = mb_substr($v->sku, 0, 50).'-'.strtoupper($sfx);
                $nv->stock_available = 0;
                $nv->stock_reserved = 0;
                $nv->stock_sold = 0;
                $nv->discount_used = 0;
                $nv->save();
            }

            return $n;
        });
        Audit::log((int) $this->me($r)->id, 'market.product_duplicated', 'market_product', (string) $copy->id, [], ['from' => $p->id]);

        return $this->product($r, (string) $copy->id)->setStatusCode(201);
    }

    // ================================================================== variants

    /** POST /v3/market/products/{id}/variants, PUT /v3/market/variants/{id} */
    public function variantSave(Request $r, ?string $productId = null, ?string $id = null): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.catalog')) {
            return $d;
        }
        $v = $id ? MarketVariant::find((int) $id) : new MarketVariant();
        if (! $v) {
            return response()->json(['status' => false, 'message' => 'Variant not found'], 404);
        }
        if (! $v->exists) {
            $p = MarketProduct::find((int) $productId);
            if (! $p) {
                return response()->json(['status' => false, 'message' => 'Product not found'], 404);
            }
            $v->product_id = $p->id;
        }
        $priceKeys = ['price_bac', 'cost_amount', 'cost_currency'];
        $discKeys = ['discount_type', 'discount_value', 'discount_starts_at', 'discount_ends_at', 'discount_quota', 'discount_label'];
        $before = $v->exists ? $v->only([...$priceKeys, ...$discKeys, 'stock_mode', 'is_active', 'per_user_limit']) : [];
        $e = [];
        if ($r->exists('name') || ! $v->exists) {
            $name = trim(strip_tags((string) $r->input('name', '')));
            if ($name === '') {
                $e['name'] = 'Required';
            }
            $v->name = mb_substr($name, 0, 120);
        }
        $sku = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($r->input('sku') ?: ($v->sku ?: 'V-'.strtoupper(Str::random(7))))) ?? '');
        if ($sku === '' || MarketVariant::where('sku', $sku)->where('id', '!=', (int) $v->id)->exists()) {
            $e['sku'] = 'SKU is empty or already used';
        }
        $v->sku = mb_substr($sku, 0, 60);
        foreach ([['units', 'units', 0, 100000000], ['bonusUnits', 'bonus_units', 0, 100000000], ['perUserLimit', 'per_user_limit', 0, 100000],
            ['lowStockThreshold', 'low_stock_threshold', 0, 1000000], ['sortOrder', 'sort_order', -100000, 100000]] as [$in, $col, $min, $max]) {
            if ($r->exists($in)) {
                $x = $r->input($in);
                if (! is_numeric($x) || (int) $x < $min || (int) $x > $max) {
                    $e[$in] = "Enter a whole number {$min}–{$max}";
                }
                $v->{$col} = (int) $x;
            }
        }
        if ($r->exists('priceBac') || ! $v->exists) {
            $x = $r->input('priceBac');
            if (! is_numeric($x) || (float) $x < 0 || (float) $x > 10000000) {
                $e['priceBac'] = 'Enter a BAC price (0–10,000,000)';
            }
            $v->price_bac = round((float) $x, 2);
        }
        if ($r->exists('costAmount')) {
            $x = $r->input('costAmount');
            if ($x !== null && $x !== '' && (! is_numeric($x) || (float) $x < 0)) {
                $e['costAmount'] = 'Cost must be 0 or more';
            }
            $v->cost_amount = $x === null || $x === '' ? null : round((float) $x, 4);
        }
        if ($r->exists('costCurrency')) {
            $v->cost_currency = $r->input('costCurrency') ? strtoupper(mb_substr(preg_replace('/[^A-Za-z]/', '', (string) $r->input('costCurrency')) ?? '', 0, 10)) : null;
        }
        if ($r->exists('discountType')) {
            $t = (string) $r->input('discountType');
            if (! in_array($t, ['none', 'percent', 'fixed'], true)) {
                $e['discountType'] = 'none, percent or fixed';
            }
            $v->discount_type = $t;
        }
        if ($r->exists('discountValue')) {
            $x = $r->input('discountValue');
            $v->discount_value = is_numeric($x) ? round((float) $x, 2) : 0;
        }
        if ($v->discount_type === 'percent' && ((float) $v->discount_value <= 0 || (float) $v->discount_value > 95)) {
            $e['discountValue'] = 'Percent must be 0.01–95';
        }
        if ($v->discount_type === 'fixed' && ((float) $v->discount_value <= 0 || (float) $v->discount_value >= (float) $v->price_bac)) {
            $e['discountValue'] = 'Fixed discount must be above 0 and below the price';
        }
        foreach ([['discountStartsAt', 'discount_starts_at'], ['discountEndsAt', 'discount_ends_at']] as [$in, $col]) {
            if ($r->exists($in)) {
                $v->{$col} = $r->input($in) ? $this->date((string) $r->input($in)) : null;
            }
        }
        if ($v->discount_starts_at && $v->discount_ends_at && $v->discount_ends_at->lte($v->discount_starts_at)) {
            $e['discountEndsAt'] = 'End must be after start';
        }
        if ($r->exists('discountQuota')) {
            $x = $r->input('discountQuota');
            $v->discount_quota = $x === null || $x === '' ? null : max(0, (int) $x);
        }
        if ($r->boolean('resetDiscountUsed')) {
            $v->discount_used = 0;
        }
        if ($r->exists('discountLabel')) {
            $v->discount_label = $r->input('discountLabel') ? mb_substr(strip_tags((string) $r->input('discountLabel')), 0, 40) : null;
        }
        if ($r->exists('stockMode') || ! $v->exists) {
            $m = (string) $r->input('stockMode', $v->stock_mode ?: 'unlimited');
            if (! in_array($m, Catalog::STOCK_MODES, true)) {
                $e['stockMode'] = 'Invalid stock mode';
            } elseif ($v->exists && $m !== $v->stock_mode && (int) $v->stock_reserved > 0) {
                $e['stockMode'] = 'Finish the open orders of this package before switching stock mode';
            } elseif ($v->exists && $m !== $v->stock_mode) {
                $v->stock_available = $m === 'codes' ? MarketCode::where('variant_id', $v->id)->where('status', 'available')->count() : 0;
            }
            $v->stock_mode = $m;
        }
        if ($r->exists('isActive')) {
            $v->is_active = $r->boolean('isActive');
        }
        if ($r->exists('supplierSku')) {
            $v->supplier_sku = $r->input('supplierSku') ? mb_substr((string) $r->input('supplierSku'), 0, 80) : null;
        }
        if ($e) {
            return $this->invalid($e);
        }
        $actor = (int) $this->me($r)->id;
        $reason = $this->reason($r, 1);
        DB::transaction(function () use ($v, $before, $priceKeys, $discKeys, $actor, $reason) {
            $v->save();
            $after = $v->only([...$priceKeys, ...$discKeys, 'stock_mode', 'is_active', 'per_user_limit']);
            $norm = fn ($a) => array_map(fn ($x) => $x instanceof \DateTimeInterface ? Carbon::instance($x)->toIso8601String() : $x, $a);
            foreach (['price' => $priceKeys, 'discount' => $discKeys] as $kind => $keys) {
                $b = $norm(array_intersect_key($before, array_flip($keys)));
                $a = $norm(array_intersect_key($after, array_flip($keys)));
                if ($b != $a) {
                    MarketVariantHistory::create(['variant_id' => $v->id, 'product_id' => $v->product_id, 'kind' => $kind, 'before' => $b ?: null, 'after' => $a,
                        'reason' => $reason, 'actor_id' => $actor, 'created_at' => now()]);
                }
            }
        });
        Audit::log($actor, $id ? 'market.variant_updated' : 'market.variant_created', 'market_variant', (string) $v->id, $before,
            $v->only([...$priceKeys, ...$discKeys, 'stock_mode', 'is_active', 'per_user_limit']), $reason);

        return $this->product($r, (string) $v->product_id)->setStatusCode($id ? 200 : 201);
    }

    public function variantUpdate(Request $r, string $id): JsonResponse
    {
        return $this->variantSave($r, null, $id);
    }

    /** POST /v3/market/variants/{id}/stock {delta, reason} — limited stock only. */
    public function stockAdjust(Request $r, string $id): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.inventory')) {
            return $d;
        }
        $reason = $this->reason($r);
        if (! $reason) {
            return $this->noReason();
        }
        $delta = (int) $r->input('delta', 0);
        if ($delta === 0 || abs($delta) > 1000000) {
            return $this->invalid(['delta' => 'Enter a non-zero change']);
        }
        try {
            $v = DB::transaction(function () use ($id, $delta, $reason, $r) {
                $v = MarketVariant::whereKey((int) $id)->lockForUpdate()->first();
                if (! $v) {
                    throw new MarketError('Variant not found', 404, 'not_found');
                }
                if ($v->stock_mode !== 'limited') {
                    throw new MarketError($v->stock_mode === 'codes' ? 'Code stock changes by importing or voiding codes' : 'Unlimited stock has no count', 409, 'mode');
                }
                $before = (int) $v->stock_available;
                if ($before + $delta < 0) {
                    throw new MarketError('Only '.$before.' available to remove', 422, 'negative');
                }
                $v->stock_available = $before + $delta;
                $v->save();
                MarketVariantHistory::create(['variant_id' => $v->id, 'product_id' => $v->product_id, 'kind' => 'stock', 'before' => ['available' => $before],
                    'after' => ['available' => $v->stock_available], 'delta' => $delta, 'reason' => $reason, 'actor_id' => $this->me($r)->id, 'created_at' => now()]);

                return $v;
            });
        } catch (MarketError $e) {
            return $e->toResponse();
        }
        Audit::log((int) $this->me($r)->id, 'market.stock_adjusted', 'market_variant', (string) $v->id, [], ['delta' => $delta, 'available' => $v->stock_available], $reason);

        return $this->ok(['stockAvailable' => (int) $v->stock_available]);
    }

    /** GET /v3/market/variants/{id}/codes?status — masked (last 4 only). */
    public function codes(Request $r, string $id): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.inventory')) {
            return $d;
        }
        $q = MarketCode::where('variant_id', (int) $id);
        if (in_array($s = (string) $r->query('status', ''), ['available', 'reserved', 'delivered', 'void'], true)) {
            $q->where('status', $s);
        }
        $counts = MarketCode::where('variant_id', (int) $id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $rows = $q->orderByDesc('id')->limit(200)->get();

        return $this->ok(['counts' => $counts, 'results' => $rows->map(fn ($c) => ['id' => (string) $c->id, 'masked' => '••••'.$c->last4, 'status' => $c->status,
            'batch' => $c->batch, 'orderItemId' => $c->order_item_id ? (string) $c->order_item_id : null, 'expiresAt' => $c->expires_at?->toIso8601String(),
            'createdAt' => $c->created_at?->toIso8601String(), 'isDemo' => (bool) $c->is_demo])->all()]);
    }

    /** POST /v3/market/variants/{id}/codes {codes: "text/CSV"} or multipart file — encrypted at rest, duplicates skipped. */
    public function codesImport(Request $r, string $id): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.inventory')) {
            return $d;
        }
        $reason = $this->reason($r) ?? 'Code import';
        $text = (string) $r->input('codes', '');
        $file = $r->file('file');
        if ($file instanceof UploadedFile) {
            if (! $file->isValid() || $file->getSize() > 2 * 1024 * 1024) {
                return $this->invalid(['file' => 'CSV/TXT up to 2 MB']);
            }
            $text = (string) file_get_contents($file->getRealPath());
        }
        $rows = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $line) {
            $cols = str_getcsv(trim($line), ',', '"', '\\');
            $code = trim((string) ($cols[0] ?? ''));
            if ($code === '' || in_array(strtolower($code), ['code', 'codes', 'voucher'], true)) {
                continue;
            }
            if (mb_strlen($code) > 200 || preg_match('/[\x00-\x1F]/', $code)) {
                return $this->invalid(['codes' => 'Invalid code on a line (control characters or over 200 chars)']);
            }
            $exp = isset($cols[1]) && trim((string) $cols[1]) !== '' ? $this->date(trim((string) $cols[1])) : null;
            $rows[] = [$code, $exp];
        }
        if (! $rows) {
            return $this->invalid(['codes' => 'Paste at least one code (one per line, optional ,expiry-date)']);
        }
        if (count($rows) > 5000) {
            return $this->invalid(['codes' => 'At most 5,000 codes per import']);
        }
        $batch = mb_substr(trim((string) $r->input('batch', '')) ?: 'B-'.now()->format('ymdHi'), 0, 60);
        try {
            $res = DB::transaction(function () use ($id, $rows, $batch, $r, $reason) {
                $v = MarketVariant::whereKey((int) $id)->lockForUpdate()->first();
                if (! $v) {
                    throw new MarketError('Variant not found', 404, 'not_found');
                }
                if ($v->stock_mode !== 'codes') {
                    throw new MarketError('Switch this package to “code inventory” stock first', 409, 'mode');
                }
                $existing = MarketCode::where('variant_id', $v->id)->pluck('code_hash')->flip();
                $added = 0;
                $dupes = 0;
                $seen = [];
                foreach ($rows as [$code, $exp]) {
                    $h = hash('sha256', $code);
                    if (isset($existing[$h]) || isset($seen[$h])) {
                        $dupes++;

                        continue;
                    }
                    $seen[$h] = true;
                    MarketCode::create(['variant_id' => $v->id, 'code_enc' => Crypt::encryptString($code), 'code_hash' => $h,
                        'last4' => mb_substr($code, -4), 'status' => 'available', 'batch' => $batch, 'expires_at' => $exp, 'imported_by' => $this->me($r)->id]);
                    $added++;
                }
                $before = (int) $v->stock_available;
                $v->stock_available = $before + $added;
                $v->save();
                MarketVariantHistory::create(['variant_id' => $v->id, 'product_id' => $v->product_id, 'kind' => 'codes', 'before' => ['available' => $before],
                    'after' => ['available' => $v->stock_available, 'batch' => $batch, 'duplicates' => $dupes], 'delta' => $added, 'reason' => $reason,
                    'actor_id' => $this->me($r)->id, 'created_at' => now()]);

                return ['added' => $added, 'duplicates' => $dupes, 'available' => (int) $v->stock_available, 'batch' => $batch];
            });
        } catch (MarketError $e) {
            return $e->toResponse();
        }
        Audit::log((int) $this->me($r)->id, 'market.codes_imported', 'market_variant', (string) $id, [], $res, $reason); // never the codes

        return $this->ok($res, 201);
    }

    /** POST /v3/market/codes/{id}/void {reason} — only unsold codes. */
    public function codeVoid(Request $r, string $id): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.inventory')) {
            return $d;
        }
        $reason = $this->reason($r);
        if (! $reason) {
            return $this->noReason();
        }
        try {
            DB::transaction(function () use ($id, $reason, $r) {
                $c0 = MarketCode::find((int) $id);
                if (! $c0) {
                    throw new MarketError('Code not found', 404, 'not_found');
                }
                $v = MarketVariant::whereKey($c0->variant_id)->lockForUpdate()->first();
                $c = MarketCode::whereKey($c0->id)->lockForUpdate()->first();
                if ($c->status !== 'available') {
                    throw new MarketError('Only available (unsold) codes can be voided', 409, 'bad_state');
                }
                $c->status = 'void';
                $c->save();
                $v->stock_available = max(0, (int) $v->stock_available - 1);
                $v->save();
                MarketVariantHistory::create(['variant_id' => $v->id, 'product_id' => $v->product_id, 'kind' => 'codes', 'before' => null,
                    'after' => ['voided' => '••••'.$c->last4, 'available' => $v->stock_available], 'delta' => -1, 'reason' => $reason, 'actor_id' => $this->me($r)->id, 'created_at' => now()]);
            });
        } catch (MarketError $e) {
            return $e->toResponse();
        }
        Audit::log((int) $this->me($r)->id, 'market.code_voided', 'market_code', (string) $id, [], [], $reason);

        return $this->ok(['voided' => true]);
    }

    /** GET /v3/market/variants/{id}/history */
    public function history(Request $r, string $id): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.view')) {
            return $d;
        }
        $rows = MarketVariantHistory::where('variant_id', (int) $id)->orderByDesc('id')->limit(200)->get();
        $names = User::whereIn('id', $rows->pluck('actor_id')->filter())->pluck('username', 'id');

        return $this->ok($rows->map(fn ($h) => ['id' => (string) $h->id, 'kind' => $h->kind, 'before' => $h->before, 'after' => $h->after, 'delta' => $h->delta,
            'reason' => $h->reason, 'actor' => $h->actor_id ? ($names[$h->actor_id] ?? '#'.$h->actor_id) : 'system', 'at' => $h->created_at?->toIso8601String()])->all());
    }

    // ================================================================== media

    /** POST /v3/market/media (multipart file) — product / category images, re-encoded to WebP via App\Support\Media. */
    public function media(Request $r): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.catalog')) {
            return $d;
        }
        $f = $r->file('file');
        if (! $f instanceof UploadedFile || ! $f->isValid()) {
            return $this->invalid(['file' => 'Choose an image']);
        }
        $hasM13 = class_exists(\App\Support\M13\MediaPipeline::class);
        try {
            if ($hasM13) {
                // W3: M13 disk guard (507 when storage is full); admins are exempt from per-user quotas.
                \App\Support\M13\MediaPipeline::reserve($this->me($r), 'market', (int) $f->getSize());
            }
            Media::inspect($f->getRealPath(), ['formats' => ['jpeg', 'png', 'webp'], 'max_bytes' => 5 << 20, 'min_width' => 64, 'min_height' => 64,
                'max_width' => 6000, 'max_height' => 6000, 'allow_animated' => false]);
            $name = (int) floor(microtime(true) * 1000).'-'.bin2hex(random_bytes(4)).'.webp';
            $kind = $r->input('kind') === 'banner' ? 'banner' : 'image';
            $out = Media::encodeWebp($f->getRealPath(), UploadStorage::folderDir('market').'/'.$name,
                $kind === 'banner' ? ['max_width' => 1600, 'max_height' => 900, 'quality' => 80, 'target_bytes' => 350 * 1024]
                    : ['max_width' => 800, 'max_height' => 800, 'quality' => 82, 'target_bytes' => 150 * 1024]);
        } catch (RuntimeException $e) {
            return $this->invalid(['file' => $e->getMessage()], $e->getMessage());
        }
        if ($hasM13) {
            // W3: book the file in M13 media_assets (storage report, savings, orphan scan bookkeeping). Never throws.
            \App\Support\M13\MediaPipeline::record('market/'.$name, [
                'folder' => 'market', 'owner_id' => (int) $this->me($r)->id, 'mime' => 'image/webp', 'kind' => 'image',
                'profile' => $kind === 'banner' ? 'banner' : 'product', 'bytes' => (int) ($out['bytes'] ?? 0), 'original_bytes' => (int) $f->getSize(),
                'width' => $out['width'] ?? null, 'height' => $out['height'] ?? null, 'protected' => false, 'source' => 'upload',
                'sha256' => hash_file('sha256', UploadStorage::folderDir('market').'/'.$name) ?: null,
                'original_sha256' => hash_file('sha256', (string) $f->getRealPath()) ?: null,
            ]);
        }
        $url = UploadStorage::publicUrl('market', $name);
        Audit::log((int) $this->me($r)->id, 'market.media_uploaded', 'market_media', $name, [], ['url' => $url]);

        return $this->ok(['url' => $url], 201);
    }

    private function imagePath($raw): ?string
    {
        $v = trim((string) ($raw ?? ''));
        if ($v === '') {
            return '';
        }
        if (str_contains($v, '..') || str_contains($v, '\\')) {
            return null;
        }
        $path = parse_url($v, PHP_URL_PATH) ?: '';
        foreach (['/api/uploads/', '/uploads/', '/assets/', '/covers/'] as $pre) {
            if (str_starts_with($path, $pre)) {
                return mb_substr($v, 0, 500);
            }
        }

        return null;
    }

    // ================================================================== suppliers

    private function supplierRow(MarketSupplier $s): array
    {
        return ['id' => (string) $s->id, 'code' => $s->code, 'name' => $s->name, 'driver' => $s->driver, 'isActive' => (bool) $s->is_active,
            'hasCredentials' => (bool) $s->credentials, 'config' => $s->config ?: (object) [], 'contact' => $s->contact, 'notes' => $s->notes, 'isDemo' => (bool) $s->is_demo,
            'products' => MarketProduct::where('supplier_id', $s->id)->count()];
    }

    /** GET /v3/market/suppliers */
    public function suppliers(Request $r): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.view')) {
            return $d;
        }

        return $this->ok(['results' => MarketSupplier::orderBy('name')->get()->map(fn ($s) => $this->supplierRow($s))->all(), 'drivers' => Suppliers::list()]);
    }

    /** POST /v3/market/suppliers, PUT /v3/market/suppliers/{id} — credentials are write-only (blank = keep, "__clear__" = clear). */
    public function supplierSave(Request $r, ?string $id = null): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.inventory')) {
            return $d;
        }
        $s = $id ? MarketSupplier::find((int) $id) : new MarketSupplier();
        if (! $s) {
            return response()->json(['status' => false, 'message' => 'Supplier not found'], 404);
        }
        $e = [];
        if ($r->exists('name') || ! $s->exists) {
            $s->name = mb_substr(trim(strip_tags((string) $r->input('name', ''))), 0, 120);
            if ($s->name === '') {
                $e['name'] = 'Required';
            }
        }
        $code = strtolower(preg_replace('/[^a-z0-9_-]/i', '', (string) ($r->input('code') ?: ($s->code ?: Str::slug((string) $s->name)))) ?? '');
        if ($code === '' || MarketSupplier::where('code', $code)->where('id', '!=', (int) $s->id)->exists()) {
            $e['code'] = 'Code is empty or already used';
        }
        $s->code = mb_substr($code, 0, 40);
        if ($r->exists('driver') || ! $s->exists) {
            $drv = (string) $r->input('driver', 'manual');
            if (! in_array($drv, array_column(Suppliers::list(), 'key'), true)) {
                $e['driver'] = 'Unknown driver';
            }
            $s->driver = $drv;
        }
        foreach (['contact' => 190, 'notes' => 2000] as $k => $max) {
            if ($r->exists($k)) {
                $s->{$k} = mb_substr(strip_tags((string) $r->input($k, '')), 0, $max) ?: null;
            }
        }
        if ($r->exists('isActive')) {
            $s->is_active = $r->boolean('isActive');
        }
        if ($r->exists('config') && is_array($r->input('config'))) {
            $s->config = array_slice(array_map(fn ($x) => is_scalar($x) ? mb_substr((string) $x, 0, 300) : null, $r->input('config')), 0, 20);
        }
        $credChanged = false;
        if ($r->exists('credentials')) {
            $c = $r->input('credentials');
            if ($c === '__clear__') {
                $s->credentials = null;
                $credChanged = true;
            } elseif (is_array($c)) {
                $merged = Suppliers::credentials($s);
                foreach ($c as $k => $val) {
                    if (is_string($k) && preg_match('/^[a-z0-9_]{1,40}$/', $k) && is_scalar($val) && (string) $val !== '') {
                        $merged[$k] = mb_substr((string) $val, 0, 500);
                        $credChanged = true;
                    }
                }
                $s->credentials = $merged ? Crypt::encryptString(json_encode($merged)) : null;
            }
        }
        if ($e) {
            return $this->invalid($e);
        }
        $s->save();
        Audit::log((int) $this->me($r)->id, $id ? 'market.supplier_updated' : 'market.supplier_created', 'market_supplier', (string) $s->id, [],
            ['name' => $s->name, 'driver' => $s->driver, 'active' => $s->is_active, 'credentials' => $credChanged ? 'changed' : 'unchanged']);

        return $this->ok($this->supplierRow($s), $id ? 200 : 201);
    }

    // ================================================================== orders / fulfilment

    private function orderQuery(Request $r)
    {
        $q = MarketOrder::query();
        if (! $r->boolean('showDemo')) {
            $q->where('is_demo', false);
        }
        $st = (string) $r->query('status', '');
        if ($st === 'queue') {
            $q->whereIn('status', ['pending', 'processing', 'action_required']);
        } elseif ($st === 'overdue') {
            $q->whereIn('status', ['pending', 'processing', 'action_required'])->where('due_at', '<', now());
        } elseif ($st === 'mine') {
            $q->whereIn('status', ['pending', 'processing', 'action_required', 'on_hold'])->where('assigned_to', $this->me($r)->id);
        } elseif ($st !== '' && $st !== 'all' && preg_match('/^[a-z_]{3,24}$/', $st)) {
            $q->where('status', $st);
        }
        if ($term = trim(mb_substr((string) $r->query('q', ''), 0, 80))) {
            $like = '%'.mb_strtolower(str_replace(['%', '_'], ['\%', '\_'], $term)).'%';
            $users = User::whereRaw('LOWER(username) LIKE ?', [$like])->orWhereRaw('LOWER(email) LIKE ?', [$like])->orWhere('account_number', $term)->limit(200)->pluck('id');
            $items = MarketOrderItem::whereRaw('LOWER(product_name) LIKE ?', [$like])->orWhereRaw('LOWER(variant_name) LIKE ?', [$like])
                ->orWhereRaw('LOWER(sku) LIKE ?', [$like])->orWhereRaw('LOWER(CAST(account_fields AS CHAR(500))) LIKE ?', [$like])
                ->orWhereRaw('LOWER(COALESCE(supplier_ref, \'\')) LIKE ?', [$like])->limit(2000)->pluck('order_id');
            $q->where(fn ($w) => $w->whereRaw('LOWER(order_no) LIKE ?', [$like])->orWhereIn('user_id', $users)->orWhereIn('id', $items));
        }
        if ($a = (string) $r->query('assignee', '')) {
            $a === 'none' ? $q->whereNull('assigned_to') : $q->where('assigned_to', (int) $a);
        }
        if ($game = (string) $r->query('game', '')) {
            $q->whereIn('id', MarketOrderItem::where('game_key', $game)->select('order_id'));
        }
        if ($pid = (int) $r->query('product', 0)) {
            $q->whereIn('id', MarketOrderItem::where('product_id', $pid)->select('order_id'));
        }
        if ($uid = (int) $r->query('user', 0)) {
            $q->where('user_id', $uid);
        }
        if ($f = $this->date((string) $r->query('from', ''))) {
            $q->where('created_at', '>=', $f->startOfDay());
        }
        if ($t = $this->date((string) $r->query('to', ''))) {
            $q->where('created_at', '<=', $t->endOfDay());
        }

        return $q;
    }

    /** GET /v3/market/orders?status=queue|overdue|mine|on_hold|...&q&assignee&game&product&user&from&to&page&showDemo */
    public function orders(Request $r): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.view', 'marketplace.fulfil')) {
            return $d;
        }
        $q = $this->orderQuery($r);
        $total = (clone $q)->count();
        $per = max(5, min(100, (int) $r->query('perPage', 25)));
        $page = max(1, (int) $r->query('page', 1));
        $sortQueue = in_array((string) $r->query('status', ''), ['queue', 'overdue', 'mine', 'on_hold', 'pending', 'processing'], true);
        $rows = ($sortQueue ? $q->orderBy('due_at')->orderBy('id') : $q->orderByDesc('id'))->offset(($page - 1) * $per)->limit($per)->get();
        $base = MarketOrder::query();
        if (! $r->boolean('showDemo')) {
            $base->where('is_demo', false);
        }
        $counts = (clone $base)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->all();
        $counts['queue'] = (int) (($counts['pending'] ?? 0) + ($counts['processing'] ?? 0) + ($counts['action_required'] ?? 0));
        $counts['overdue'] = (clone $base)->whereIn('status', ['pending', 'processing', 'action_required'])->where('due_at', '<', now())->count();
        $counts['mine'] = (clone $base)->whereIn('status', ['pending', 'processing', 'action_required', 'on_hold'])->where('assigned_to', $this->me($r)->id)->count();

        return $this->ok(['results' => $rows->map(fn ($o) => Present::order($o, true, false))->all(), 'total' => $total, 'page' => $page,
            'lastPage' => max(1, (int) ceil($total / $per)), 'counts' => $counts, 'serverTime' => now()->toIso8601String()]);
    }

    /** GET /v3/market/orders/export — CSV (formula-safe), same filters. */
    public function export(Request $r): Response
    {
        if ($d = $this->deny($r, 'marketplace.reports')) {
            return $d;
        }
        $rows = $this->orderQuery($r)->orderByDesc('id')->limit(20000)->get();
        $users = User::whereIn('id', $rows->pluck('user_id')->unique())->pluck('username', 'id');
        $items = MarketOrderItem::whereIn('order_id', $rows->pluck('id'))->get()->groupBy('order_id');
        $safe = fn ($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$v : $v;
        $out = fopen('php://temp', 'r+');
        fputcsv($out, ['order_no', 'created_at', 'user', 'status', 'payment', 'refund', 'items', 'subtotal_bac', 'discount_bac', 'total_bac', 'settled_bac', 'refunded_bac', 'assigned_to', 'completed_at', 'is_demo'], ',', '"', '\\');
        foreach ($rows as $o) {
            $desc = ($items[$o->id] ?? collect())->map(fn ($i) => $i->variant_name.' x'.$i->quantity.' ['.$i->status.']')->implode('; ');
            fputcsv($out, array_map($safe, [$o->order_no, $o->created_at?->toIso8601String(), $users[$o->user_id] ?? $o->user_id, $o->status, $o->payment_status, $o->refund_status,
                $desc, $o->subtotal_bac, $o->discount_bac, $o->total_bac, $o->settled_bac, $o->refunded_bac, $o->assigned_to, $o->completed_at?->toIso8601String(), $o->is_demo ? 1 : 0]), ',', '"', '\\');
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);
        Audit::log((int) $this->me($r)->id, 'market.orders_exported', 'market_order', null, [], ['rows' => $rows->count()], null, ['filters' => $r->query()]);

        return response($csv, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="market-orders-'.now()->format('Ymd-His').'.csv"']);
    }

    /** GET /v3/market/orders/{id} */
    public function order(Request $r, string $id): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.view', 'marketplace.fulfil')) {
            return $d;
        }
        $o = ctype_digit($id) ? MarketOrder::find((int) $id) : MarketOrder::where('order_no', $id)->first();
        if (! $o) {
            return response()->json(['status' => false, 'message' => 'Order not found'], 404);
        }
        $linked = class_exists(\App\Models\Dispute::class) ? \App\Models\Dispute::where('linked_type', 'market_order')->where('linked_id', (string) $o->id)->get(['id', 'case_number', 'status']) : collect();
        $tickets = class_exists(\App\Models\SupportTicket::class) ? \App\Models\SupportTicket::where('linked_type', 'market_order')->where('linked_id', (string) $o->id)->get(['id', 'number', 'status']) : collect();

        return $this->ok(Present::order($o, true) + [
            'disputes' => $linked->map(fn ($x) => ['id' => (string) $x->id, 'caseNumber' => $x->case_number, 'status' => $x->status])->all(),
            'tickets' => $tickets->map(fn ($x) => ['id' => (string) $x->id, 'number' => $x->number ?? null, 'status' => $x->status])->all(),
            'serverTime' => now()->toIso8601String(),
        ]);
    }

    private function act(Request $r, string $perm, callable $fn): JsonResponse
    {
        if ($d = $this->deny($r, $perm)) {
            return $d;
        }
        try {
            $res = $fn();
        } catch (MarketError $e) {
            return $e->toResponse();
        }
        $o = $res instanceof MarketOrder ? $res : MarketOrder::find($res->order_id);
        Orders::pushBalanceFor((int) $o->user_id);

        return $this->ok(Present::order($o->fresh(), true));
    }

    public function claim(Request $r, string $id): JsonResponse
    {
        return $this->act($r, 'marketplace.fulfil', fn () => Orders::claim((int) $id, $this->me($r)));
    }

    public function assign(Request $r, string $id): JsonResponse
    {
        return $this->act($r, 'marketplace.fulfil', function () use ($r, $id) {
            $to = $r->input('assigneeId') ? (int) $r->input('assigneeId') : null;
            if ($to && ! User::whereKey($to)->whereIn('role_type', ['admin', 'official'])->exists()) {
                throw new MarketError('Choose a staff member', 422, 'assignee');
            }

            return Orders::assign((int) $id, $to, $this->me($r), $this->reason($r, 1));
        });
    }

    public function release(Request $r, string $id): JsonResponse
    {
        $reason = $this->reason($r);

        return $reason ? $this->act($r, 'marketplace.fulfil', fn () => Orders::releaseHold((int) $id, $this->me($r), $reason)) : $this->noReason();
    }

    public function rejectHold(Request $r, string $id): JsonResponse
    {
        $reason = $this->reason($r);

        return $reason ? $this->act($r, 'marketplace.refund', fn () => Orders::rejectHold((int) $id, $this->me($r), $reason)) : $this->noReason();
    }

    public function actionRequired(Request $r, string $id): JsonResponse
    {
        $reason = $this->reason($r);

        return $reason ? $this->act($r, 'marketplace.fulfil', fn () => Orders::actionRequired((int) $id, $this->me($r), $reason)) : $this->noReason();
    }

    public function note(Request $r, string $id): JsonResponse
    {
        $body = trim(strip_tags((string) $r->input('body', '')));
        if ($body === '') {
            return $this->invalid(['body' => 'Write a note']);
        }

        return $this->act($r, 'marketplace.fulfil', fn () => Orders::note((int) $id, $this->me($r), $body, $r->boolean('public')));
    }

    /** POST /v3/market/items/{id}/deliver (JSON or multipart: codes[] | codesText, useInventory, note, supplierRef, supplierCost, supplierCostCurrency, proof file) */
    public function deliver(Request $r, string $id): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.fulfil')) {
            return $d;
        }
        $it = MarketOrderItem::find((int) $id);
        if (! $it) {
            return response()->json(['status' => false, 'message' => 'Item not found'], 404);
        }
        $proofPath = null;
        $f = $r->file('proof');
        if ($f instanceof UploadedFile) {
            try {
                if (! $f->isValid()) {
                    throw new RuntimeException('Upload failed');
                }
                Media::inspect($f->getRealPath(), ['formats' => ['jpeg', 'png', 'webp'], 'max_bytes' => 5 << 20, 'max_width' => 8000, 'max_height' => 8000, 'allow_animated' => false]);
                $dir = storage_path('app/private/market-proofs/'.(int) $it->order_id);
                if (! is_dir($dir)) {
                    @mkdir($dir, 0775, true);
                }
                $name = $it->id.'-'.bin2hex(random_bytes(6)).'.webp';
                Media::encodeWebp($f->getRealPath(), $dir.'/'.$name, ['max_width' => 1600, 'max_height' => 1600, 'quality' => 80]);
                $proofPath = 'market-proofs/'.(int) $it->order_id.'/'.$name;
            } catch (RuntimeException $e) {
                return $this->invalid(['proof' => $e->getMessage()], $e->getMessage());
            }
        }
        $codes = $r->input('codes');
        if (! is_array($codes)) {
            $codes = preg_split('/\r\n|\r|\n/', (string) ($r->input('codesText', '') ?: '')) ?: [];
        }
        $cost = $r->input('supplierCost');

        return $this->act($r, 'marketplace.fulfil', fn () => Orders::deliverItem((int) $id, $this->me($r), [
            'codes' => $codes, 'useInventory' => $r->boolean('useInventory'), 'note' => $r->input('note'), 'supplierRef' => $r->input('supplierRef'),
            'supplierCost' => is_numeric($cost) ? (float) $cost : null, 'supplierCostCurrency' => $r->input('supplierCostCurrency'), 'proofPath' => $proofPath,
        ]));
    }

    /** POST /v3/market/items/{id}/fail {reason} — refunds the item's BAC exactly once. */
    public function fail(Request $r, string $id): JsonResponse
    {
        $reason = $this->reason($r);

        return $reason ? $this->act($r, 'marketplace.refund', fn () => Orders::failItem((int) $id, $this->me($r), $reason, 'failed')) : $this->noReason();
    }

    /** GET /v3/market/items/{id}/codes — staff reveal (audited). */
    public function itemCodes(Request $r, string $id): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.codes')) {
            return $d;
        }
        $it = MarketOrderItem::find((int) $id);
        if (! $it) {
            return response()->json(['status' => false, 'message' => 'Item not found'], 404);
        }

        return response()->json(['status' => true, 'data' => ['codes' => Orders::revealCodes($it, (int) $this->me($r)->id, true)]])->header('Cache-Control', 'no-store');
    }

    /** GET /v3/market/items/{id}/proof — private delivery screenshot. */
    public function proof(Request $r, string $id)
    {
        if ($d = $this->deny($r, 'marketplace.view', 'marketplace.fulfil')) {
            return $d;
        }
        $it = MarketOrderItem::find((int) $id);

        return self::streamProof($it);
    }

    public static function streamProof(?MarketOrderItem $it)
    {
        $path = $it?->proof_path ? storage_path('app/private/'.$it->proof_path) : null;
        if (! $path || ! is_file($path) || ! str_starts_with((string) realpath($path), (string) realpath(storage_path('app/private/market-proofs')))) {
            return response()->json(['status' => false, 'message' => 'No proof file'], 404);
        }

        return response()->file($path, ['Content-Type' => 'image/webp', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; sandbox"]);
    }

    // ================================================================== reviews

    /** GET /v3/market/reviews?status&product&page */
    public function reviews(Request $r): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.view')) {
            return $d;
        }
        $q = MarketReview::query();
        if (! $r->boolean('showDemo')) {
            $q->where('is_demo', false);
        }
        if (in_array($s = (string) $r->query('status', ''), ['published', 'hidden'], true)) {
            $q->where('status', $s);
        }
        if ($p = (int) $r->query('product', 0)) {
            $q->where('product_id', $p);
        }
        $total = (clone $q)->count();
        $page = max(1, (int) $r->query('page', 1));
        $rows = $q->orderByDesc('id')->offset(($page - 1) * 25)->limit(25)->get();
        $names = User::whereIn('id', $rows->pluck('user_id'))->pluck('username', 'id');
        $products = MarketProduct::whereIn('id', $rows->pluck('product_id'))->pluck('name', 'id');

        return $this->ok(['results' => $rows->map(fn ($x) => ['id' => (string) $x->id, 'productId' => (string) $x->product_id, 'product' => $products[$x->product_id] ?? null,
            'user' => $names[$x->user_id] ?? null, 'rating' => (int) $x->rating, 'body' => (string) $x->body, 'status' => $x->status, 'isDemo' => (bool) $x->is_demo,
            'at' => $x->created_at?->toIso8601String()])->all(), 'total' => $total, 'page' => $page, 'lastPage' => max(1, (int) ceil($total / 25))]);
    }

    /** POST /v3/market/reviews/{id}/status {status: published|hidden, reason} */
    public function reviewStatus(Request $r, string $id): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.catalog')) {
            return $d;
        }
        $reason = $this->reason($r);
        if (! $reason) {
            return $this->noReason();
        }
        $rev = MarketReview::find((int) $id);
        $to = (string) $r->input('status');
        if (! $rev || ! in_array($to, ['published', 'hidden'], true)) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        $from = $rev->status;
        $rev->status = $to;
        $rev->save();
        MarketController::refreshRating((int) $rev->product_id);
        Audit::log((int) $this->me($r)->id, 'market.review_'.$to, 'market_review', (string) $rev->id, ['status' => $from], ['status' => $to], $reason);

        return $this->ok(['id' => (string) $rev->id, 'status' => $to]);
    }

    // ================================================================== analytics

    /** GET /v3/market/overview?from&to&showDemo */
    public function overview(Request $r): JsonResponse
    {
        if ($d = $this->deny($r, 'marketplace.reports', 'marketplace.view')) {
            return $d;
        }
        $from = ($this->date((string) $r->query('from', '')) ?? now()->subDays(29))->copy()->startOfDay();
        $to = ($this->date((string) $r->query('to', '')) ?? now())->copy()->endOfDay();
        $demo = $r->boolean('showDemo');
        $oq = MarketOrder::whereBetween('created_at', [$from, $to]);
        if (! $demo) {
            $oq->where('is_demo', false);
        }
        $orders = $oq->get(['id', 'status', 'total_bac', 'discount_bac', 'subtotal_bac', 'settled_bac', 'refunded_bac', 'dispute_refunded_bac', 'created_at', 'user_id']);
        $items = MarketOrderItem::whereIn('order_id', $orders->pluck('id'))->get(['order_id', 'product_id', 'product_name', 'game_key', 'quantity', 'total_bac', 'refunded_bac',
            'status', 'price_snapshot', 'supplier_cost', 'supplier_cost_currency', 'delivered_by']);
        $gross = $orders->sum('total_bac');
        $settled = $orders->sum('settled_bac');
        $disputeRefunds = $orders->sum('dispute_refunded_bac');
        $revenue = 0.0;
        $cost = 0.0;
        $costKnown = 0;
        $deliveredCount = 0;
        $byProduct = [];
        $byGame = [];
        $byStaff = [];
        foreach ($items as $it) {
            if ($it->status !== 'delivered') {
                continue;
            }
            $deliveredCount++;
            $rev = (float) $it->total_bac;
            $revenue += $rev;
            $c = $it->supplier_cost !== null ? Catalog::costBac((float) $it->supplier_cost, $it->supplier_cost_currency)
                : (isset($it->price_snapshot['costBac']) && $it->price_snapshot['costBac'] !== null ? (float) $it->price_snapshot['costBac'] * (int) $it->quantity : null);
            if ($c !== null) {
                $cost += $c;
                $costKnown++;
            }
            $k = (int) $it->product_id;
            $byProduct[$k] ??= ['productId' => (string) $k, 'name' => $it->product_name, 'units' => 0, 'revenueBac' => 0.0, 'costBac' => 0.0];
            $byProduct[$k]['units'] += (int) $it->quantity;
            $byProduct[$k]['revenueBac'] += $rev;
            $byProduct[$k]['costBac'] += (float) $c;
            $g = $it->game_key ?: 'other';
            $byGame[$g] = ($byGame[$g] ?? 0) + $rev;
            if ($it->delivered_by) {
                $byStaff[$it->delivered_by] = ($byStaff[$it->delivered_by] ?? 0) + 1;
            }
        }
        usort($byProduct, fn ($a, $b) => $b['revenueBac'] <=> $a['revenueBac']);
        $series = [];
        foreach ($orders as $o) {
            $day = $o->created_at->format('Y-m-d');
            $series[$day] ??= ['date' => $day, 'orders' => 0, 'grossBac' => 0.0];
            $series[$day]['orders']++;
            $series[$day]['grossBac'] += (float) $o->total_bac;
        }
        ksort($series);
        $names = User::whereIn('id', array_keys($byStaff))->pluck('username', 'id');
        $low = MarketVariant::where('stock_mode', '!=', 'unlimited')->where('is_active', true)->whereColumn('stock_available', '<=', 'low_stock_threshold')
            ->when(! $demo, fn ($q) => $q->where('is_demo', false))->limit(20)->get();
        $pnames = MarketProduct::whereIn('id', $low->pluck('product_id'))->pluck('name', 'id');
        $ledger = function (string $acct) {
            $in = (float) LedgerEntry::where('credit_account', $acct)->sum('amount');
            $out = (float) LedgerEntry::where('debit_account', $acct)->sum('amount');

            return round($in - $out, 2);
        };
        $queue = MarketOrder::where('is_demo', false)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return $this->ok([
            'from' => $from->toDateString(), 'to' => $to->toDateString(), 'showDemo' => $demo,
            'totals' => [
                'orders' => $orders->count(), 'buyers' => $orders->pluck('user_id')->unique()->count(),
                'grossBac' => round($gross, 2), 'listBac' => round($orders->sum('subtotal_bac'), 2), 'discountBac' => round($orders->sum('discount_bac'), 2),
                'refundedBac' => round($orders->sum('refunded_bac'), 2), 'settledBac' => round($settled, 2), 'disputeRefundsBac' => round($disputeRefunds, 2),
                'netBac' => round($settled - $disputeRefunds, 2), 'deliveredItems' => $deliveredCount, 'deliveredRevenueBac' => round($revenue, 2),
                'costBac' => round($cost, 2), 'costCoverage' => $deliveredCount ? round($costKnown / $deliveredCount * 100) : 0,
                'marginBac' => round($revenue - $cost, 2), 'marginPercent' => $revenue > 0 && $costKnown ? round(($revenue - $cost) / $revenue * 100, 1) : null,
            ],
            'statusCounts' => $orders->countBy('status')->all(),
            'series' => array_values(array_map(fn ($x) => ['date' => $x['date'], 'orders' => $x['orders'], 'grossBac' => round($x['grossBac'], 2)], $series)),
            'topProducts' => array_map(fn ($x) => ['productId' => $x['productId'], 'name' => $x['name'], 'units' => $x['units'], 'revenueBac' => round($x['revenueBac'], 2),
                'costBac' => round($x['costBac'], 2)], array_slice($byProduct, 0, 10)),
            'byGame' => collect($byGame)->map(fn ($v, $k) => ['game' => $k, 'revenueBac' => round($v, 2)])->sortByDesc('revenueBac')->values()->all(),
            'byStaff' => collect($byStaff)->map(fn ($n, $id) => ['staff' => $names[$id] ?? '#'.$id, 'delivered' => $n])->sortByDesc('delivered')->values()->all(),
            'lowStock' => $low->map(fn ($v) => ['variantId' => (string) $v->id, 'productId' => (string) $v->product_id, 'product' => $pnames[$v->product_id] ?? '', 'name' => $v->name,
                'available' => (int) $v->stock_available, 'threshold' => (int) $v->low_stock_threshold, 'mode' => $v->stock_mode])->all(),
            'queue' => ['pending' => (int) ($queue['pending'] ?? 0), 'processing' => (int) ($queue['processing'] ?? 0), 'onHold' => (int) ($queue['on_hold'] ?? 0),
                'actionRequired' => (int) ($queue['action_required'] ?? 0),
                'overdue' => MarketOrder::where('is_demo', false)->whereIn('status', ['pending', 'processing', 'action_required'])->where('due_at', '<', now())->count()],
            'ledger' => ['escrowBac' => $ledger(Orders::ESCROW), 'revenueBac' => $ledger(Orders::REVENUE)],
            'generatedAt' => now()->toIso8601String(),
        ]);
    }
}
