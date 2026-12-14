<?php

namespace App\Support\M11;

use App\Models\MarketCategory;
use App\Models\MarketProduct;
use App\Models\MarketVariant;
use App\Support\M01\Tournament;
use App\Support\M06\Rates;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Module 11 — catalogue rules: visibility, product-wise pricing (no cart tiers), stock view, dynamic order-form schema,
 * serializers. All money is BAC with 2 decimals; display currencies are a guide only (M06 rates).
 */
final class Catalog
{
    public const TYPES = ['topup', 'gift_card', 'voucher', 'subscription', 'item'];

    public const DELIVERY = ['manual', 'code', 'supplier'];

    public const STATUSES = ['draft', 'active', 'paused', 'archived'];

    public const STOCK_MODES = ['unlimited', 'limited', 'codes'];

    public const FIELD_TYPES = ['text', 'number', 'email', 'select'];

    /** Field keys/labels that would collect credentials — never allowed (spec 11.1). */
    private const FORBIDDEN_FIELD = '/pass(word)?|passcode|\botp\b|\bpin\b|cvv|secret|2fa|security\s*code|login\s*code/i';

    public static function s(string $key, $default = null)
    {
        return Settings::get('marketplace.'.$key, $default);
    }

    public static function r(float $n): float
    {
        return round($n + 0.0, 2);
    }

    public static function fmt(float $n): string
    {
        return number_format($n, 2).' BAC';
    }

    // ------------------------------------------------------------------ visibility

    /** Product query restricted to what players may see/buy right now. */
    public static function visibleProducts(): Builder
    {
        $activeCats = MarketCategory::where('is_active', true)->pluck('parent_id', 'id');
        $ok = $activeCats->filter(fn ($parent) => $parent === null || $activeCats->has($parent))->keys()->all();

        return MarketProduct::query()->where('status', 'active')
            ->where(fn ($w) => $w->whereNull('publish_at')->orWhere('publish_at', '<=', now()))
            ->whereIn('category_id', $ok ?: [0]);
    }

    public static function isVisible(MarketProduct $p): bool
    {
        if ($p->status !== 'active' || ($p->publish_at && $p->publish_at->isFuture())) {
            return false;
        }
        $c = MarketCategory::find($p->category_id);
        if (! $c || ! $c->is_active) {
            return false;
        }
        if ($c->parent_id) {
            $parent = MarketCategory::find($c->parent_id);

            return (bool) ($parent && $parent->is_active);
        }

        return true;
    }

    /** game_key of the product's category (or its parent). */
    public static function gameKeyFor(MarketProduct $p): ?string
    {
        $c = MarketCategory::find($p->category_id);
        if (! $c) {
            return null;
        }
        if ($c->game_key) {
            return $c->game_key;
        }

        return $c->parent_id ? MarketCategory::whereKey($c->parent_id)->value('game_key') : null;
    }

    // ------------------------------------------------------------------ pricing

    /**
     * Per-unit price right now. Discount = product-wise only (percent or fixed BAC), active inside its window and while
     * its unit quota lasts ($qty units must fit in the remaining quota, else the regular price applies).
     *
     * @return array{list:float,final:float,saved:float,discount:?array}
     */
    public static function price(MarketVariant $v, int $qty = 1, ?Carbon $now = null): array
    {
        $now ??= now();
        $list = self::r((float) $v->price_bac);
        $quotaLeft = $v->discount_quota === null ? null : max(0, (int) $v->discount_quota - (int) $v->discount_used);
        $active = in_array($v->discount_type, ['percent', 'fixed'], true) && (float) $v->discount_value > 0
            && (! $v->discount_starts_at || $v->discount_starts_at->lte($now))
            && (! $v->discount_ends_at || $v->discount_ends_at->gt($now))
            && ($quotaLeft === null || $quotaLeft >= max(1, $qty));
        $amount = 0.0;
        if ($active) {
            $amount = $v->discount_type === 'percent'
                ? self::r($list * min(100, (float) $v->discount_value) / 100)
                : min($list, self::r((float) $v->discount_value));
        }
        $final = self::r(max(0, $list - $amount));

        return [
            'list' => $list,
            'final' => $final,
            'saved' => self::r($list - $final),
            'discount' => $active && $amount > 0 ? [
                'type' => $v->discount_type, 'value' => (float) $v->discount_value, 'amount' => self::r($amount),
                'percent' => $list > 0 ? (int) round($amount / $list * 100) : 0,
                'label' => $v->discount_label ?: null,
                'startsAt' => $v->discount_starts_at?->toIso8601String(), 'endsAt' => $v->discount_ends_at?->toIso8601String(),
                'quotaLeft' => $quotaLeft,
            ] : null,
        ];
    }

    /** Scheduled (not yet started) offer, for "starts in" labels. */
    public static function upcomingOffer(MarketVariant $v): ?array
    {
        if (! in_array($v->discount_type, ['percent', 'fixed'], true) || (float) $v->discount_value <= 0 || ! $v->discount_starts_at || $v->discount_starts_at->lte(now())) {
            return null;
        }

        return ['type' => $v->discount_type, 'value' => (float) $v->discount_value, 'startsAt' => $v->discount_starts_at->toIso8601String()];
    }

    /** Approximate fiat prices for the configured display currencies (M06 current rates). */
    public static function approx(float $bac, ?array $rates = null): array
    {
        $rates ??= self::displayRates();
        $out = [];
        foreach ($rates as $code => $r) {
            if ($r['bacPerUnit'] > 0) {
                $out[$code] = round($bac / $r['bacPerUnit'], $r['decimals']);
            }
        }

        return $out;
    }

    /** @return array<string, array{bacPerUnit: float, decimals: int}> */
    public static function displayRates(): array
    {
        static $memo = null;
        if ($memo !== null) {
            return $memo;
        }
        $memo = [];
        foreach ((array) self::s('display_currencies', ['BDT', 'USD']) as $code) {
            $code = strtoupper(trim((string) $code));
            try {
                $r = Rates::current($code);
                $c = Rates::currency($code);
            } catch (Throwable) {
                continue;
            }
            if ($r && (float) $r->bac_per_unit > 0) {
                $memo[$code] = ['bacPerUnit' => (float) $r->bac_per_unit, 'decimals' => $c ? (int) $c->decimals : 2];
            }
        }

        return $memo;
    }

    /** BAC equivalent of a supplier cost (rate snapshot at the time it is called). */
    public static function costBac(?float $amount, ?string $currency): ?float
    {
        if ($amount === null || $amount <= 0) {
            return null;
        }
        $code = strtoupper((string) ($currency ?: 'BAC'));
        if ($code === 'BAC') {
            return self::r($amount);
        }
        try {
            $r = Rates::current($code);
        } catch (Throwable) {
            return null;
        }

        return $r && (float) $r->bac_per_unit > 0 ? self::r($amount * (float) $r->bac_per_unit) : null;
    }

    // ------------------------------------------------------------------ stock

    public static function stockView(MarketVariant $v): array
    {
        $limited = $v->stock_mode !== 'unlimited';
        $avail = max(0, (int) $v->stock_available);

        return [
            'mode' => $v->stock_mode,
            'available' => $limited && self::s('show_stock', true) ? $avail : null,
            'soldOut' => $limited && $avail <= 0,
            'low' => $limited && $avail > 0 && (int) $v->low_stock_threshold > 0 && $avail <= (int) $v->low_stock_threshold,
        ];
    }

    public static function inStock(MarketVariant $v, int $qty): bool
    {
        return $v->stock_mode === 'unlimited' || (int) $v->stock_available >= $qty;
    }

    // ------------------------------------------------------------------ order form fields

    /** Default form for a product: game top-ups ask for UID (+ IGN); others ask for nothing (codes are shown in-app). */
    public static function defaultFields(?string $gameKey, string $type): array
    {
        if ($gameKey && in_array($type, ['topup', 'item', 'subscription'], true)) {
            $rule = Tournament::identityRule($gameKey);

            return [
                ['key' => 'uid', 'label' => $rule['uidLabel'] ?: 'Player ID (UID)', 'type' => 'text', 'required' => true, 'placeholder' => '', 'help' => $rule['uidHelp'] ?? '', 'source' => 'uid', 'regex' => '', 'maxLength' => 64, 'options' => []],
                ['key' => 'ign', 'label' => 'In-game name', 'type' => 'text', 'required' => false, 'placeholder' => '', 'help' => 'Helps staff double-check the account', 'source' => 'ign', 'regex' => '', 'maxLength' => 32, 'options' => []],
            ];
        }

        return [];
    }

    public static function fieldsFor(MarketProduct $p, ?string $gameKey = null): array
    {
        $f = is_array($p->fields) ? $p->fields : null;

        return $f !== null ? array_values($f) : self::defaultFields($gameKey ?? self::gameKeyFor($p), (string) $p->product_type);
    }

    /**
     * Normalise an admin-supplied field schema. Returns [fields, errorMessage|null].
     *
     * @return array{0: array, 1: ?string}
     */
    public static function normalizeFields($raw): array
    {
        if ($raw === null) {
            return [[], null];
        }
        if (! is_array($raw) || count($raw) > 8) {
            return [[], 'Up to 8 order form fields'];
        }
        $out = [];
        $keys = [];
        foreach (array_values($raw) as $i => $f) {
            if (! is_array($f)) {
                return [[], 'Field '.($i + 1).' is invalid'];
            }
            $key = strtolower(preg_replace('/[^a-z0-9_]/i', '', (string) ($f['key'] ?? '')) ?? '');
            $label = trim(strip_tags((string) ($f['label'] ?? '')));
            if ($key === '' || $label === '' || strlen($key) > 30 || mb_strlen($label) > 60) {
                return [[], 'Field '.($i + 1).' needs a key (a-z, 0-9, _) and a label'];
            }
            if (preg_match(self::FORBIDDEN_FIELD, $key.' '.$label)) {
                return [[], 'Field “'.$label.'” would collect a password / OTP / PIN — never allowed'];
            }
            if (isset($keys[$key])) {
                return [[], 'Duplicate field key “'.$key.'”'];
            }
            $keys[$key] = true;
            $type = in_array($f['type'] ?? 'text', self::FIELD_TYPES, true) ? $f['type'] : 'text';
            $regex = trim((string) ($f['regex'] ?? ''));
            if ($regex !== '' && @preg_match('~'.str_replace('~', '\~', $regex).'~u', '') === false) {
                return [[], 'Field “'.$label.'” has an invalid pattern'];
            }
            $options = array_values(array_filter(array_map(fn ($o) => mb_substr(trim(strip_tags((string) $o)), 0, 60), (array) ($f['options'] ?? []))));
            if ($type === 'select' && ! $options) {
                return [[], 'Field “'.$label.'” needs options'];
            }
            $out[] = [
                'key' => $key, 'label' => $label, 'type' => $type, 'required' => (bool) ($f['required'] ?? true),
                'placeholder' => mb_substr(strip_tags((string) ($f['placeholder'] ?? '')), 0, 80),
                'help' => mb_substr(strip_tags((string) ($f['help'] ?? '')), 0, 160),
                'source' => in_array($f['source'] ?? null, ['uid', 'ign'], true) ? $f['source'] : null,
                'regex' => mb_substr($regex, 0, 200), 'maxLength' => max(1, min(120, (int) ($f['maxLength'] ?? 64))),
                'options' => array_slice($options, 0, 30),
            ];
        }

        return [$out, null];
    }

    /**
     * Validate buyer input against the product form. UID fields fall back to the M01 per-game UID rule.
     *
     * @return array{0: array<string,string>, 1: array<string,string>} [clean values, field errors]
     */
    public static function validateFields(array $fields, $input, ?string $gameKey): array
    {
        $input = is_array($input) ? $input : [];
        $clean = [];
        $errors = [];
        foreach ($fields as $f) {
            $k = $f['key'];
            $v = trim((string) (is_scalar($input[$k] ?? null) ? $input[$k] : ''));
            if ($v === '') {
                if (! empty($f['required'])) {
                    $errors[$k] = $f['label'].' is required';
                }

                continue;
            }
            if (mb_strlen($v) > (int) ($f['maxLength'] ?? 64) || preg_match('/[\x00-\x1F<>]/u', $v)) {
                $errors[$k] = $f['label'].' is invalid';

                continue;
            }
            $regex = (string) ($f['regex'] ?? '');
            if ($regex === '' && ($f['source'] ?? null) === 'uid' && $gameKey) {
                $regex = Tournament::identityRule($gameKey)['uidRegex'];
            }
            if ($regex !== '' && @preg_match('~'.str_replace('~', '\~', $regex).'~u', $v) !== 1) {
                $errors[$k] = 'Invalid '.$f['label'].($f['help'] ? ' — '.$f['help'] : '');

                continue;
            }
            if ($f['type'] === 'email' && ! filter_var($v, FILTER_VALIDATE_EMAIL)) {
                $errors[$k] = 'Enter a valid email';

                continue;
            }
            if ($f['type'] === 'number' && ! preg_match('/^\d{1,40}$/', $v)) {
                $errors[$k] = $f['label'].' must be digits only';

                continue;
            }
            if ($f['type'] === 'select' && ! in_array($v, (array) $f['options'], true)) {
                $errors[$k] = 'Choose a valid '.$f['label'];

                continue;
            }
            $clean[$k] = $v;
        }

        return [$clean, $errors];
    }

    /** "5123456789" -> "512****789", emails keep the domain. */
    public static function mask(string $v): string
    {
        if (str_contains($v, '@')) {
            [$a, $d] = explode('@', $v, 2);

            return mb_substr($a, 0, 2).str_repeat('*', max(2, mb_strlen($a) - 2)).'@'.$d;
        }
        $n = mb_strlen($v);
        if ($n <= 4) {
            return str_repeat('*', $n);
        }
        $keep = $n >= 9 ? 3 : 2;

        return mb_substr($v, 0, $keep).str_repeat('*', $n - $keep * 2).mb_substr($v, -$keep);
    }

    public static function maskFields(?array $fields, array $schema = []): array
    {
        $labels = [];
        foreach ($schema as $f) {
            $labels[$f['key']] = $f['label'];
        }
        $out = [];
        foreach ((array) $fields as $k => $v) {
            $out[] = ['key' => (string) $k, 'label' => $labels[$k] ?? ucfirst(str_replace('_', ' ', (string) $k)), 'value' => self::mask((string) $v)];
        }

        return $out;
    }

    // ------------------------------------------------------------------ serializers

    public static function category(MarketCategory $c, array $counts = []): array
    {
        return [
            'id' => (string) $c->id, 'parentId' => $c->parent_id ? (string) $c->parent_id : null, 'slug' => $c->slug, 'name' => $c->name,
            'description' => (string) $c->description, 'kind' => $c->kind, 'gameKey' => $c->game_key, 'icon' => $c->icon, 'banner' => $c->banner,
            'featured' => (bool) $c->is_featured, 'productCount' => (int) ($counts[$c->id] ?? 0),
        ];
    }

    /**
     * @param  Collection<int, MarketVariant>  $variants
     */
    public static function product(MarketProduct $p, Collection $variants, ?MarketCategory $cat = null, array $ctx = []): array
    {
        $cat ??= MarketCategory::find($p->category_id);
        $gameKey = $cat?->game_key ?: ($cat?->parent_id ? MarketCategory::whereKey($cat->parent_id)->value('game_key') : null);
        $rates = $ctx['rates'] ?? self::displayRates();
        $vs = [];
        $bestUnit = null;
        foreach ($variants as $v) {
            if (! $v->is_active) {
                continue;
            }
            $pr = self::price($v);
            $units = (int) $v->units + (int) $v->bonus_units;
            $unitPrice = $units > 0 ? round($pr['final'] / $units, 4) : null;
            if ($unitPrice !== null && ($bestUnit === null || $unitPrice < $bestUnit)) {
                $bestUnit = $unitPrice;
            }
            $vs[] = [
                'id' => (string) $v->id, 'sku' => $v->sku, 'name' => $v->name, 'units' => (int) $v->units, 'bonusUnits' => (int) $v->bonus_units,
                'priceBac' => $pr['list'], 'finalBac' => $pr['final'], 'savedBac' => $pr['saved'], 'discount' => $pr['discount'],
                'upcomingOffer' => self::upcomingOffer($v), 'unitPriceBac' => $unitPrice, 'stock' => self::stockView($v),
                'perUserLimit' => (int) $v->per_user_limit, 'approx' => self::approx($pr['final'], $rates),
            ];
        }
        $multi = count(array_filter($vs, fn ($x) => $x['unitPriceBac'] !== null)) > 1;
        foreach ($vs as &$x) {
            $x['bestValue'] = $multi && $x['unitPriceBac'] !== null && abs($x['unitPriceBac'] - (float) $bestUnit) < 0.00001;
        }
        unset($x);
        $finals = array_column($vs, 'finalBac');
        $discounts = array_filter(array_column($vs, 'discount'));
        $ends = array_filter(array_map(fn ($d) => $d['endsAt'] ?? null, $discounts));
        sort($ends);
        $out = [
            'id' => (string) $p->id, 'slug' => $p->slug, 'sku' => $p->sku, 'name' => $p->name, 'subtitle' => (string) $p->subtitle,
            'type' => $p->product_type, 'deliveryMethod' => $p->delivery_method, 'etaMinutes' => (int) $p->delivery_eta_minutes,
            'region' => $p->region, 'platform' => $p->platform, 'validityDays' => $p->validity_days,
            'image' => $p->image, 'banner' => $p->banner, 'featured' => (bool) $p->is_featured,
            'category' => $cat ? ['id' => (string) $cat->id, 'slug' => $cat->slug, 'name' => $cat->name] : null,
            'gameKey' => $gameKey,
            'rating' => self::s('reviews_enabled', true) ? ['avg' => round((float) $p->rating_avg, 2), 'count' => (int) $p->rating_count] : null,
            'soldCount' => self::s('show_sold_count', true) ? (int) $p->sold_count : null,
            'fromBac' => $finals ? min($finals) : null,
            'maxDiscountPercent' => $discounts ? max(array_map(fn ($d) => (int) $d['percent'], $discounts)) : 0,
            'offerEndsAt' => self::s('show_countdown', true) ? ($ends[0] ?? null) : null,
            'soldOut' => $vs !== [] && count(array_filter($vs, fn ($x) => ! $x['stock']['soldOut'])) === 0,
            'variantCount' => count($vs),
            'isDemo' => (bool) $p->is_demo,
        ];
        if (! empty($ctx['wishlist'])) {
            $out['wishlisted'] = in_array((int) $p->id, $ctx['wishlist'], true);
        }
        if (! empty($ctx['full'])) {
            $out += [
                'description' => (string) $p->description, 'rules' => (string) $p->rules,
                'perUserLimit' => (int) $p->per_user_limit, 'perUserDailyLimit' => (int) $p->per_user_daily_limit,
                'fields' => array_map(fn ($f) => array_diff_key($f, ['regex' => 1]) + ['pattern' => $f['regex'] ?? ''], self::fieldsFor($p, $gameKey)),
                'seo' => ['title' => $p->seo_title ?: $p->name, 'description' => $p->seo_description ?: mb_substr(strip_tags((string) $p->description), 0, 160)],
                'variants' => $vs,
            ];
        } else {
            $out['variants'] = array_map(fn ($x) => array_intersect_key($x, array_flip(['id', 'name', 'finalBac', 'priceBac', 'discount', 'stock', 'bestValue'])), $vs);
        }

        return $out;
    }
}
