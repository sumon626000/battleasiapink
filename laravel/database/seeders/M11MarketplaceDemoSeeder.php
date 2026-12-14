<?php

namespace Database\Seeders;

use App\Models\MarketCategory;
use App\Models\MarketCode;
use App\Models\MarketOrder;
use App\Models\MarketOrderEvent;
use App\Models\MarketOrderItem;
use App\Models\MarketProduct;
use App\Models\MarketReview;
use App\Models\MarketSupplier;
use App\Models\MarketVariant;
use App\Models\User;
use App\Support\M11\Orders;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;

/**
 * DEMO ONLY (SEED_DEMO=true). Module 11: demo-flagged gaming shop catalogue (all 5 games + gift cards / subscriptions),
 * product-wise discounts + flash sales, limited stock, obviously fake voucher codes (DEMO-…), demo suppliers, and
 * history-only demo orders / reviews for the demo players (@battleasia.demo). Moves NO money (no ledger rows).
 * Idempotent. Remove with `php artisan ba:m11-demo-cleanup`.
 *   SEED_DEMO=true php artisan db:seed --class=M11MarketplaceDemoSeeder      (M11_DEMO_ORDERS=120 to change the order count)
 */
class M11MarketplaceDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! filter_var(env('SEED_DEMO', getenv('SEED_DEMO') ?: false), FILTER_VALIDATE_BOOLEAN)) {
            $this->command?->warn('M11MarketplaceDemoSeeder skipped (set SEED_DEMO=true).');

            return;
        }
        (new M11MarketplaceSeeder())->run();
        $cat = MarketCategory::pluck('id', 'slug');

        foreach ([['demo-unipin', 'Demo UniPin (sandbox)', 'manual'], ['demo-codashop', 'Demo Codashop (sandbox)', 'http_api'], ['demo-seagm', 'Demo SEAGM (sandbox)', 'http_api'],
            ['demo-gift-wholesale', 'Demo Gift Wholesale', 'manual'], ['demo-local-reseller', 'Demo Local Reseller', 'manual']] as [$code, $name, $drv]) {
            MarketSupplier::firstOrCreate(['code' => $code], ['name' => $name, 'driver' => $drv, 'is_active' => true, 'is_demo' => true, 'notes' => 'Demo supplier — no real API']);
        }
        $sup = MarketSupplier::pluck('id', 'code');

        $now = now();
        $uid = fn (string $help) => [['key' => 'uid', 'label' => 'Player ID (UID)', 'type' => 'text', 'required' => true, 'placeholder' => 'e.g. 5123456789', 'help' => $help, 'source' => 'uid', 'regex' => '', 'maxLength' => 64, 'options' => []],
            ['key' => 'ign', 'label' => 'In-game name', 'type' => 'text', 'required' => false, 'placeholder' => '', 'help' => '', 'source' => 'ign', 'regex' => '', 'maxLength' => 32, 'options' => []]];
        $mlbb = [['key' => 'uid', 'label' => 'User ID', 'type' => 'number', 'required' => true, 'placeholder' => '12345678', 'help' => 'Profile → User ID', 'source' => 'uid', 'regex' => '^\d{6,12}$', 'maxLength' => 12, 'options' => []],
            ['key' => 'zone', 'label' => 'Zone ID', 'type' => 'number', 'required' => true, 'placeholder' => '1234', 'help' => 'Number in brackets next to the User ID', 'source' => null, 'regex' => '^\d{3,5}$', 'maxLength' => 5, 'options' => []]];
        $email = [['key' => 'email', 'label' => 'Account email (for the invite)', 'type' => 'email', 'required' => true, 'placeholder' => 'you@example.com', 'help' => 'We never ask for your password', 'source' => null, 'regex' => '', 'maxLength' => 120, 'options' => []]];
        $region = [['key' => 'region', 'label' => 'Store region', 'type' => 'select', 'required' => true, 'placeholder' => '', 'help' => 'Codes only work in their region', 'source' => null, 'regex' => '', 'maxLength' => 20, 'options' => ['Global', 'US', 'BD', 'IN']]];

        // [slug, name, category, type, delivery, supplier, image, fields, featured, variants[[name, units, bonus, price, discType, discVal, ends(h)|null, stockMode, stock, cost, quota]], extra]
        $P = [
            ['pubg-uc', 'PUBG Mobile UC', 'pubg-mobile', 'topup', 'manual', 'demo-unipin', '/assets/games/pubg.webp', $uid('Profile → tap your avatar → ID'), true, [
                ['60 UC', 60, 0, 110, 'none', 0, null, 'unlimited', 0, 95, null], ['325 UC', 300, 25, 600, 'percent', 10, 72, 'limited', 52, 470, null],
                ['660 UC', 600, 60, 1180, 'percent', 5, 30, 'unlimited', 0, 940, 200], ['1800 UC', 1500, 300, 2950, 'fixed', 250, 6, 'unlimited', 0, 2400, 50],
                ['3850 UC', 3000, 850, 5900, 'none', 0, null, 'limited', 8, 4800, null]], ['sold' => 1248, 'eta' => 15]],
            ['pubg-royale-pass', 'PUBG Royale Pass', 'pubg-mobile', 'item', 'manual', 'demo-unipin', '/assets/games/pubg.webp', $uid(''), false, [
                ['Elite Pass', 0, 0, 1000, 'none', 0, null, 'unlimited', 0, 800, null], ['Elite Pass Plus', 0, 0, 2600, 'percent', 15, 48, 'unlimited', 0, 2100, null]], ['eta' => 30]],
            ['ff-diamonds', 'Free Fire Diamonds', 'free-fire', 'topup', 'manual', 'demo-codashop', '/assets/games/freefire.webp', $uid('Tap your avatar → copy UID'), true, [
                ['100 Diamonds', 100, 0, 95, 'none', 0, null, 'unlimited', 0, 80, null], ['310 Diamonds', 310, 0, 290, 'percent', 8, 24, 'unlimited', 0, 245, null],
                ['520 Diamonds', 520, 0, 500, 'percent', 20, 96, 'limited', 120, 410, 300], ['1060 Diamonds', 1060, 0, 980, 'none', 0, null, 'unlimited', 0, 820, null],
                ['2180 Diamonds', 2180, 0, 1990, 'fixed', 150, 12, 'unlimited', 0, 1680, null]], ['eta' => 10]],
            ['ff-weekly', 'Free Fire Weekly Membership', 'free-fire', 'subscription', 'manual', 'demo-codashop', '/assets/games/freefire.webp', $uid(''), false, [
                ['Weekly Membership', 450, 0, 170, 'none', 0, null, 'unlimited', 0, 140, null], ['Monthly Membership', 2600, 0, 790, 'percent', 10, 120, 'unlimited', 0, 650, null]], ['validity' => 7, 'eta' => 20]],
            ['mlbb-diamonds', 'Mobile Legends Diamonds', 'mobile-legends', 'topup', 'manual', 'demo-seagm', '/assets/games/mlbb.webp', $mlbb, true, [
                ['86 Diamonds', 78, 8, 140, 'none', 0, null, 'unlimited', 0, 115, null], ['172 Diamonds', 156, 16, 275, 'percent', 12, 48, 'unlimited', 0, 225, null],
                ['257 Diamonds', 234, 23, 410, 'none', 0, null, 'unlimited', 0, 335, null], ['706 Diamonds', 625, 81, 1090, 'percent', 7, 168, 'limited', 40, 900, null],
                ['2195 Diamonds', 1860, 335, 3300, 'none', 0, null, 'unlimited', 0, 2750, null]], ['eta' => 15]],
            ['mlbb-twilight', 'MLBB Twilight Pass', 'mobile-legends', 'item', 'manual', 'demo-seagm', '/assets/games/mlbb.webp', $mlbb, false, [
                ['Twilight Pass', 0, 0, 1150, 'percent', 10, 36, 'unlimited', 0, 950, null]], ['eta' => 30]],
            ['codm-cp', 'COD Mobile CP', 'cod-mobile', 'topup', 'manual', 'demo-local-reseller', '/assets/games/cod.webp', $uid('Settings → Legal and privacy → UID'), true, [
                ['80 CP', 80, 0, 120, 'none', 0, null, 'unlimited', 0, 98, null], ['420 CP', 400, 20, 590, 'percent', 10, 60, 'unlimited', 0, 480, null],
                ['880 CP', 800, 80, 1180, 'none', 0, null, 'unlimited', 0, 960, null], ['2400 CP', 2000, 400, 2950, 'fixed', 200, 8, 'limited', 15, 2420, null]], ['eta' => 20]],
            ['codm-battle-pass', 'COD Mobile Battle Pass', 'cod-mobile', 'item', 'manual', 'demo-local-reseller', '/assets/games/cod.webp', $uid(''), false, [
                ['Battle Pass', 0, 0, 640, 'none', 0, null, 'unlimited', 0, 520, null], ['Battle Pass Bundle', 0, 0, 1550, 'percent', 15, 72, 'unlimited', 0, 1260, null]], ['eta' => 30]],
            ['valorant-points', 'Valorant Points', 'valorant', 'topup', 'code', 'demo-gift-wholesale', '/assets/games/valorant.webp', [], true, [
                ['475 VP', 475, 0, 560, 'none', 0, null, 'codes', 12, 450, null], ['1000 VP', 1000, 0, 1120, 'percent', 10, 30, 'codes', 10, 900, null],
                ['2050 VP', 2050, 0, 2240, 'none', 0, null, 'codes', 6, 1820, null]], ['eta' => 1, 'region' => 'Asia-Pacific']],
            ['google-play', 'Google Play Gift Card', 'gift-cards', 'gift_card', 'code', 'demo-gift-wholesale', '', $region, true, [
                ['$5 card', 5, 0, 640, 'none', 0, null, 'codes', 20, 600, null], ['$10 card', 10, 0, 1270, 'percent', 5, 48, 'codes', 15, 1190, null],
                ['$25 card', 25, 0, 3150, 'none', 0, null, 'codes', 8, 2980, null]], ['eta' => 1]],
            ['steam-wallet', 'Steam Wallet Code', 'gift-cards', 'gift_card', 'code', 'demo-gift-wholesale', '', $region, false, [
                ['$5 code', 5, 0, 650, 'none', 0, null, 'codes', 12, 600, null], ['$20 code', 20, 0, 2560, 'percent', 8, 10, 'codes', 6, 2400, null]], ['eta' => 1]],
            ['playstation-plus', 'PlayStation Plus Essential', 'subscriptions', 'subscription', 'code', 'demo-gift-wholesale', '', $region, false, [
                ['1 month', 1, 0, 1150, 'none', 0, null, 'codes', 5, 1050, null], ['3 months', 3, 0, 3100, 'percent', 10, 168, 'codes', 4, 2900, null]], ['validity' => 30, 'eta' => 1]],
            ['xbox-game-pass', 'Xbox Game Pass Ultimate', 'subscriptions', 'subscription', 'code', 'demo-gift-wholesale', '', $region, false, [
                ['1 month', 1, 0, 1950, 'none', 0, null, 'codes', 6, 1780, null]], ['validity' => 30, 'eta' => 1]],
            ['discord-nitro', 'Discord Nitro', 'subscriptions', 'subscription', 'manual', 'demo-gift-wholesale', '', $email, false, [
                ['Nitro Basic · 1 month', 1, 0, 450, 'none', 0, null, 'unlimited', 0, 380, null], ['Nitro · 1 month', 1, 0, 1250, 'percent', 10, 24, 'unlimited', 0, 1080, null],
                ['Nitro · 12 months', 12, 0, 12500, 'fixed', 1000, 240, 'unlimited', 0, 10800, 20]], ['validity' => 30, 'eta' => 60]],
        ];

        $made = 0;
        foreach ($P as $si => [$slug, $name, $catSlug, $type, $delivery, $supCode, $img, $fields, $featured, $variants, $extra]) {
            $slugFull = 'demo-'.$slug;
            if (MarketProduct::where('slug', $slugFull)->exists()) {
                // kept by a previous cleanup because real (test) orders reference it — show it again
                MarketProduct::where('slug', $slugFull)->where('is_demo', true)->where('status', 'archived')->update(['status' => 'active']);

                continue;
            }
            $p = MarketProduct::create([
                'category_id' => $cat[$catSlug], 'supplier_id' => $sup[$supCode] ?? null, 'slug' => $slugFull, 'sku' => 'DEMO-'.strtoupper(str_replace('-', '', $slug)),
                'name' => $name, 'subtitle' => 'Demo product · test data only', 'product_type' => $type, 'delivery_method' => $delivery,
                'description' => "Demo listing for testing the BattleAsia gaming shop. Nothing here is delivered for real.\n\nDelivery: ".($delivery === 'code' ? 'instant code in My Orders' : 'our team tops up the account you enter'),
                'rules' => "• Double-check your ID before paying.\n• We never ask for your password or OTP.\n• Delivery times are estimates.",
                'delivery_eta_minutes' => $extra['eta'] ?? 30, 'region' => $extra['region'] ?? null, 'validity_days' => $extra['validity'] ?? null,
                'image' => $img, 'banner' => $img, 'fields' => $fields, 'status' => 'active', 'is_featured' => $featured, 'sort_order' => $si * 10,
                'per_user_daily_limit' => $type === 'gift_card' ? 5 : 0, 'is_demo' => true, 'sold_count' => (int) ($extra['sold'] ?? 0),
            ]);
            foreach ($variants as $vi => [$vn, $units, $bonus, $price, $dt, $dv, $endsH, $mode, $stock, $cost, $quota]) {
                $v = MarketVariant::create([
                    'product_id' => $p->id, 'sku' => $p->sku.'-'.($vi + 1), 'name' => $vn, 'units' => $units, 'bonus_units' => $bonus, 'price_bac' => $price,
                    'cost_amount' => $cost, 'cost_currency' => 'BDT', 'discount_type' => $dt, 'discount_value' => $dv,
                    'discount_starts_at' => $dt !== 'none' ? $now->copy()->subHours(2) : null, 'discount_ends_at' => $dt !== 'none' && $endsH ? $now->copy()->addHours($endsH) : null,
                    'discount_quota' => $quota, 'discount_label' => $dt !== 'none' ? ($endsH && $endsH <= 12 ? 'Flash sale' : 'Limited offer') : null,
                    'stock_mode' => $mode, 'stock_available' => $mode === 'limited' ? $stock : 0, 'low_stock_threshold' => $mode === 'unlimited' ? 0 : 5,
                    'per_user_limit' => $mode === 'limited' ? 5 : 0, 'sort_order' => $vi, 'is_demo' => true,
                ]);
                if ($mode === 'codes') {
                    for ($k = 1; $k <= $stock; $k++) {
                        $code = 'DEMO-'.strtoupper(substr(str_replace('-', '', $slug), 0, 5)).'-'.str_pad((string) ($vi + 1), 2, '0', STR_PAD_LEFT).'-'.str_pad((string) $k, 4, '0', STR_PAD_LEFT).'-NOTREAL';
                        MarketCode::create(['variant_id' => $v->id, 'code_enc' => Crypt::encryptString($code), 'code_hash' => hash('sha256', $code), 'last4' => substr($code, -4),
                            'status' => 'available', 'batch' => 'DEMO', 'is_demo' => true]);
                    }
                    $v->stock_available = $stock;
                    $v->save();
                }
            }
            $made++;
        }

        $orders = $this->orders();
        $this->command?->info("M11 demo: {$made} products created, {$orders} demo orders.");
    }

    /** History-only demo orders (no ledger, no balance change) + reviews for demo players. */
    private function orders(): int
    {
        if (MarketOrder::where('is_demo', true)->exists()) {
            return 0;
        }
        $users = User::where('email', 'like', '%@battleasia.demo')->pluck('id')->all();
        if (! $users) {
            $this->command?->warn('No demo players (@battleasia.demo) — run DemoPlayersSeeder first for demo orders.');

            return 0;
        }
        $variants = MarketVariant::where('is_demo', true)->get();
        $products = MarketProduct::where('is_demo', true)->get()->keyBy('id');
        $n = max(0, (int) env('M11_DEMO_ORDERS', 120));
        $statuses = ['delivered' => 60, 'processing' => 8, 'pending' => 8, 'on_hold' => 4, 'failed' => 8, 'cancelled' => 5, 'partially_delivered' => 4, 'action_required' => 3];
        $bag = [];
        foreach ($statuses as $s => $w) {
            $bag = array_merge($bag, array_fill(0, $w, $s));
        }
        $bodies = ['Fast delivery, thanks!', 'Got it in 10 minutes.', 'Good price with the discount.', 'Smooth, will buy again.', 'Took a bit longer than ETA but arrived.', 'Great service', ''];
        $made = 0;
        for ($i = 0; $i < $n; $i++) {
            $status = $bag[array_rand($bag)];
            $at = now()->subMinutes(random_int(30, 60 * 24 * 45));
            $lines = $status === 'partially_delivered' ? 2 : (random_int(1, 10) > 8 ? 2 : 1);
            $o = MarketOrder::create([
                'order_no' => 'MO-DEMO-'.str_pad((string) ($i + 1), 5, '0', STR_PAD_LEFT), 'user_id' => $users[array_rand($users)], 'status' => $status,
                'payment_status' => 'held', 'items_count' => $lines, 'idempotency_key' => 'demo:m11:'.$i, 'is_demo' => true,
                'hold_reasons' => $status === 'on_hold' ? [['rule' => 'amount_threshold', 'detail' => 'Demo hold']] : null,
                'due_at' => $at->copy()->addHour(), 'created_at' => $at, 'updated_at' => $at,
            ]);
            $sub = 0;
            $tot = 0;
            $settled = 0;
            $refunded = 0;
            for ($l = 0; $l < $lines; $l++) {
                $v = $variants->random();
                $p = $products[$v->product_id];
                $qty = random_int(1, 10) > 8 ? 2 : 1;
                $unit = (float) $v->price_bac;
                $final = $v->discount_type === 'percent' ? round($unit * (1 - $v->discount_value / 100), 2) : ($v->discount_type === 'fixed' ? $unit - $v->discount_value : $unit);
                $iStatus = match ($status) {
                    'delivered' => 'delivered', 'failed' => 'failed', 'cancelled' => 'cancelled', 'partially_delivered' => $l === 0 ? 'delivered' : 'failed',
                    'processing', 'action_required' => 'processing', default => 'pending',
                };
                $lt = round($final * $qty, 2);
                MarketOrderItem::create([
                    'order_id' => $o->id, 'user_id' => $o->user_id, 'product_id' => $p->id, 'variant_id' => $v->id, 'product_name' => $p->name, 'variant_name' => $v->name,
                    'sku' => $v->sku, 'game_key' => \App\Models\MarketCategory::whereKey($p->category_id)->value('game_key'), 'delivery_method' => $p->delivery_method,
                    'quantity' => $qty, 'unit_list_bac' => $unit, 'unit_price_bac' => $final, 'discount_bac' => round(($unit - $final) * $qty, 2), 'total_bac' => $lt,
                    'refunded_bac' => in_array($iStatus, ['failed', 'cancelled'], true) ? $lt : 0, 'discount_applied' => $final < $unit,
                    'price_snapshot' => ['list' => $unit, 'final' => $final, 'costBac' => (float) $v->cost_amount, 'costCurrency' => 'BDT'],
                    'account_fields' => $p->delivery_method === 'code' ? null : ['uid' => (string) random_int(510000000, 589999999)],
                    'status' => $iStatus, 'delivery_note' => $iStatus === 'delivered' ? 'Demo delivery (nothing was sent)' : null,
                    'supplier_id' => $p->supplier_id, 'supplier_ref' => $iStatus === 'delivered' ? 'DEMO-REF-'.random_int(10000, 99999) : null,
                    'delivered_at' => $iStatus === 'delivered' ? $at->copy()->addMinutes(random_int(3, 90)) : null,
                    'failed_reason' => $iStatus === 'failed' ? 'Demo: supplier out of stock' : ($iStatus === 'cancelled' ? 'Cancelled by buyer' : null),
                    'is_demo' => true, 'created_at' => $at, 'updated_at' => $at,
                ]);
                $sub += $unit * $qty;
                $tot += $lt;
                if ($iStatus === 'delivered') {
                    $settled += $lt;
                }
                if (in_array($iStatus, ['failed', 'cancelled'], true)) {
                    $refunded += $lt;
                }
            }
            $o->forceFill(['subtotal_bac' => round($sub, 2), 'discount_bac' => round($sub - $tot, 2), 'total_bac' => round($tot, 2), 'settled_bac' => round($settled, 2),
                'refunded_bac' => round($refunded, 2), 'claimed_at' => in_array($status, ['pending', 'on_hold'], true) ? null : $at->copy()->addMinutes(2)])->save();
            Orders::recompute($o);
            if (in_array($status, ['action_required'], true)) {
                $o->status = 'action_required';
                $o->public_note = 'Demo: please confirm your Zone ID';
                $o->save();
            }
            MarketOrderEvent::create(['order_id' => $o->id, 'type' => 'placed', 'to_status' => 'pending', 'actor_type' => 'user', 'is_public' => true, 'meta' => ['demo' => true], 'created_at' => $at]);
            // demo review on some delivered items
            foreach (MarketOrderItem::where('order_id', $o->id)->where('status', 'delivered')->get() as $it) {
                if (random_int(1, 10) <= 6) {
                    MarketReview::create(['product_id' => $it->product_id, 'user_id' => $o->user_id, 'order_item_id' => $it->id, 'rating' => [5, 5, 5, 4, 4, 3][array_rand([5, 5, 5, 4, 4, 3])],
                        'body' => $bodies[array_rand($bodies)] ?: null, 'is_demo' => true, 'created_at' => $it->delivered_at, 'updated_at' => $it->delivered_at]);
                }
            }
            $made++;
        }
        foreach ($products as $p) {
            \App\Http\Controllers\Api\M11\MarketController::refreshRating((int) $p->id);
            $units = (int) MarketOrderItem::where('product_id', $p->id)->where('status', 'delivered')->sum('quantity');
            if ($units > (int) $p->sold_count) {
                $p->sold_count = $units;
                $p->save();
            }
        }

        return $made;
    }
}
