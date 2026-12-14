<?php

namespace Database\Seeders;

use App\Models\Cover;
use App\Models\CoverCategory;
use App\Models\CoverUpload;
use App\Support\M12\CoverArt;
use App\Support\M12\CoverService;
use App\Support\UploadStorage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * DEMO ONLY (SEED_DEMO=true). Module 12: procedurally generated (licence-free) cover catalog + demo ownership.
 *   12 categories · 32 free · 22 BAC · 3 premium · 16 rank · 11 mission/achievement · 6 limited · 3 tournament (12 animated)
 *   + demo players' entitlements, demo purchases (NO ledger / balance change), favorites, selections with history,
 *   custom uploads in every moderation state (pending/approved/rejected/reported/removed) and reports.
 * Every row is_demo = true; slugs/keys start with "demo-"/"DEMO-". Idempotent: re-running skips existing rows.
 *
 *   SEED_DEMO=true php artisan db:seed --class=M12CoversDemoSeeder
 *   php artisan ba:covers-demo-clean          (deletes ONLY demo rows + their files)
 */
class M12CoversDemoSeeder extends Seeder
{
    private const PALETTES = [
        ['#7a2bf5', '#ff4fa3', '#29d8ff'], ['#2459e0', '#29d8ff', '#ffe14f'], ['#0b7285', '#7fe0bd', '#ffffff'], ['#c2410c', '#ffb800', '#fff3c4'],
        ['#be185d', '#7a2bf5', '#ffd1e8'], ['#047857', '#2459e0', '#b8ffe4'], ['#1b0f3b', '#7a2bf5', '#29d8ff'], ['#8a5a00', '#f5c84c', '#fff7d6'],
        ['#b91c1c', '#7a2bf5', '#ffb3b3'], ['#5b21b6', '#06b6d4', '#a7f3d0'], ['#0f172a', '#ec4899', '#22d3ee'], ['#9333ea', '#f97316', '#fde68a'],
    ];

    public function run(): void
    {
        if (! filter_var(env('SEED_DEMO', getenv('SEED_DEMO') ?: false), FILTER_VALIDATE_BOOLEAN)) {
            $this->command?->warn('M12CoversDemoSeeder skipped (set SEED_DEMO=true).');

            return;
        }
        $t0 = microtime(true);
        CoverService::$silent = true; // demo rows never notify anyone
        $cats = $this->categories();
        $made = $this->covers($cats);
        $this->ownership();
        $this->command?->info(sprintf('M12 covers demo: %d new covers, %.1fs', $made, microtime(true) - $t0));
    }

    private function categories(): array
    {
        $defs = [
            ['cyber-neon', 'Cyber & Neon', 'cyber'], ['fantasy', 'Fantasy Realms', 'fantasy'], ['minimal', 'Minimal', 'minimal'],
            ['game-arenas', 'Game Arenas', 'game'], ['tournament', 'Tournament', 'tournament'], ['achievements', 'Achievements', 'achievement'],
            ['ranks', 'Rank Rewards', 'rank'], ['limited', 'Limited Editions', 'limited'], ['premium', 'Premium Collection', 'premium'],
            ['animated', 'Animated FX', 'general'], ['seasonal', 'Seasonal', 'seasonal'], ['abstract', 'Abstract', 'general'],
        ];
        $out = [];
        foreach ($defs as $i => [$slug, $name, $style]) {
            $c = CoverCategory::firstOrCreate(['slug' => 'demo-'.$slug], [
                'name' => $name, 'style' => $style, 'description' => $name.' covers (demo)', 'sort_order' => $i * 10, 'is_demo' => true,
            ]);
            $out[$slug] = $c->id;
        }

        return $out;
    }

    /** @return array<int, array> cover specs */
    private function specs(): array
    {
        $s = [];
        $styles = CoverArt::STYLES;
        $freeCats = ['cyber-neon', 'fantasy', 'minimal', 'game-arenas', 'abstract', 'seasonal'];
        $freeNames = ['Violet Slash', 'Neon Horizon', 'Soft Bokeh', 'Hex Field', 'Moon Ridge', 'Quiet Line', 'Night Sky', 'Tide', 'Sunburst', 'Chevron Run',
            'Circuit Board', 'Speed Stripes', 'Aurora Slash', 'Grid Runner', 'Glow Drift', 'Honeycomb', 'Dusk Peaks', 'Calm Horizon', 'Starfall', 'Ripple',
            'Rally Rays', 'Arrowhead', 'Data Stream', 'Rush Lines', 'Pastel Slash', 'Synthwave', 'Firefly', 'Hive Mind', 'Highlands'];
        foreach ($freeNames as $i => $n) {
            $s[] = ['name' => $n, 'cat' => $freeCats[$i % count($freeCats)], 'style' => $styles[$i % 12], 'pal' => $i % 12, 'unlock' => 'free', 'default' => $i === 0];
        }
        foreach (['Pulse Grid', 'Wave Loop', 'Circuit Flow'] as $i => $n) { // 3 animated free => 32 free
            $s[] = ['name' => $n, 'cat' => 'animated', 'style' => ['neon_grid', 'waves', 'circuit'][$i], 'pal' => 6 + $i, 'unlock' => 'free', 'anim' => true];
        }
        $bacNames = ['Royal Crest', 'Obsidian Grid', 'Crimson Peaks', 'Golden Hour', 'Deep Space', 'Ocean Drive', 'Ember Rays', 'Jade Hive', 'Laser Lines',
            'Midnight Bloom', 'Thunder Run', 'Frost Ridge', 'Solar Flare', 'Nebula', 'Velvet Waves', 'Cobalt Chevrons'];
        foreach ($bacNames as $i => $n) {
            $spec = ['name' => $n, 'cat' => ['premium', 'cyber-neon', 'fantasy', 'game-arenas'][$i % 4], 'style' => $styles[($i + 3) % 12], 'pal' => ($i + 5) % 12,
                'unlock' => 'bac', 'price' => [80, 120, 150, 200, 250, 300, 99, 180][$i % 8], 'featured' => $i < 4];
            if ($i === 0) {
                $spec['discount'] = ['percent', 25, '-2 days', '+3 days'];      // active discount with countdown
            } elseif ($i === 1) {
                $spec['discount'] = ['fixed', 40, '-10 days', '-2 days'];      // expired discount (full price again)
            } elseif ($i === 2) {
                $spec['discount'] = ['percent', 50, '+2 days', '+5 days'];     // scheduled (not yet active)
            } elseif ($i === 3) {
                $spec['discount'] = ['percent', 10, null, null];               // open-ended
            } elseif ($i === 4) {
                $spec['criteria'] = ['min_level' => 10];                       // eligibility gate before purchase
            } elseif ($i === 5) {
                $spec['days'] = 30;                                            // disclosed time-limited entitlement
            }
            $s[] = $spec;
        }
        foreach (['Hyper Grid', 'Surge', 'Starlight', 'Data Rain', 'Shockwave', 'Prism Run'] as $i => $n) { // 6 animated BAC => 22 BAC
            $s[] = ['name' => $n, 'cat' => 'animated', 'style' => ['neon_grid', 'rays', 'stars', 'circuit', 'waves', 'stripes'][$i], 'pal' => ($i + 2) % 12,
                'unlock' => 'bac', 'price' => [150, 220, 260, 180, 300, 240][$i], 'anim' => true, 'featured' => $i === 0,
                'discount' => $i === 1 ? ['percent', 20, '-1 days', '+1 days'] : null];
        }
        foreach (['Premium Prism', 'Premium Nebula', 'Premium Crown'] as $i => $n) {
            $s[] = ['name' => $n, 'cat' => 'premium', 'style' => ['slash', 'stars', 'rays'][$i], 'pal' => 7, 'unlock' => 'premium'];
        }
        $ranks = [['rookie', null], ['challenger', null], ['contender', null], ['elite', null], ['legend', null]];
        $rankCovers = [];
        foreach ($ranks as $r => [$key]) {
            $rankCovers[] = ['name' => ucfirst($key).' Crest', 'crit' => ['rank' => $key]];
            $rankCovers[] = ['name' => ucfirst($key).' Banner', 'crit' => ['rank' => $key]];
        }
        foreach ([3, 8, 15, 22] as $lv) {
            $rankCovers[] = ['name' => 'Level '.$lv.' Badge', 'crit' => ['level' => $lv], 'type' => 'xp'];
        }
        foreach ([1000, 5000] as $xp) {
            $rankCovers[] = ['name' => number_format($xp).' XP Club', 'crit' => ['xp' => $xp], 'type' => 'xp'];
        }
        foreach ($rankCovers as $i => $rc) { // 16 rank/xp
            $s[] = ['name' => $rc['name'], 'cat' => 'ranks', 'style' => ['chevrons', 'rays', 'hex', 'slash'][$i % 4], 'pal' => $i % 12,
                'unlock' => $rc['type'] ?? 'rank', 'criteria' => $rc['crit']];
        }
        $missions = DB::table('engagement_missions')->orderBy('id')->pluck('id')->all();
        $badges = DB::table('engagement_badges')->orderBy('id')->pluck('id')->all();
        $ach = [
            ['First Blood', ['badges' => 1]], ['Collector', ['badges' => 3]], ['Veteran', ['badges' => 5]], ['Hall of Fame', ['badges' => 8]],
            ['Badge Hunter', $badges ? ['badge_id' => $badges[0]] : ['badges' => 2]], ['Iron Will', $badges && count($badges) > 1 ? ['badge_id' => $badges[1]] : ['badges' => 4]],
        ];
        foreach ($ach as $i => [$n, $cr]) {
            $s[] = ['name' => $n, 'cat' => 'achievements', 'style' => ['rays', 'hex', 'chevrons', 'stars', 'bokeh', 'stripes'][$i], 'pal' => ($i + 3) % 12, 'unlock' => 'achievement', 'criteria' => $cr];
        }
        $mis = [['Daily Grinder', ['missions' => 1]], ['Mission Ace', ['missions' => 5]], ['Taskmaster', ['missions' => 10]],
            ['Quest Starter', $missions ? ['mission_id' => $missions[0]] : ['missions' => 2]], ['On Duty', ['missions' => 3]]];
        foreach ($mis as $i => [$n, $cr]) { // 11 mission/achievement
            $s[] = ['name' => $n, 'cat' => 'achievements', 'style' => ['circuit', 'waves', 'neon_grid', 'mountains', 'slash'][$i], 'pal' => ($i + 8) % 12, 'unlock' => 'mission', 'criteria' => $cr];
        }
        $lim = [
            ['Winter Storm', 'claim', '+6 days', 300, false], ['Lunar Festival', 'bac', '+2 days', 50, true], ['Founders Edition', 'bac', '+12 days', 100, false],
            ['Eclipse', 'claim', '+20 hours', null, true], ['Season One', 'bac', '-1 days', 200, false], ['Glitch Drop', 'claim', '+3 days', 3, true],
        ];
        foreach ($lim as $i => [$n, $mode, $until, $limit, $anim]) { // 6 limited (3 animated)
            $s[] = ['name' => $n, 'cat' => 'limited', 'style' => ['stars', 'rays', 'slash', 'neon_grid', 'mountains', 'circuit'][$i], 'pal' => ($i + 4) % 12,
                'unlock' => $mode === 'claim' ? 'limited' : 'bac', 'price' => $mode === 'bac' ? 350 : 0, 'limited' => true, 'until' => $until,
                'edition' => $limit, 'anim' => $anim, 'featured' => $i === 0];
        }
        foreach (['Champion Banner', 'Finalist Stripe', 'MVP Glow'] as $i => $n) {
            $s[] = ['name' => $n, 'cat' => 'tournament', 'style' => ['rays', 'chevrons', 'bokeh'][$i], 'pal' => 3 + $i, 'unlock' => 'tournament',
                'criteria' => ['note' => ['Winner of a BattleAsia Cup', 'Top-4 finish in a Cup', 'Tournament MVP'][$i]]];
        }

        return $s;
    }

    private function covers(array $cats): int
    {
        $dir = UploadStorage::folderDir('covers');
        $tmpDir = storage_path('app/private/m12-demo-src');
        @mkdir($tmpDir, 0770, true);
        $made = 0;
        $hasDefault = Cover::where('is_default', true)->where('is_demo', false)->exists();
        foreach ($this->specs() as $i => $sp) {
            $slug = 'demo-'.\Illuminate\Support\Str::slug($sp['name']);
            if (Cover::where('slug', $slug)->exists()) {
                continue;
            }
            $pal = self::PALETTES[$sp['pal'] % 12];
            $anim = ! empty($sp['anim']);
            $src = $tmpDir.'/'.$slug.($anim ? '.gif' : '.png');
            if ($anim) {
                CoverArt::gif($sp['style'], $pal, 900 + $i, $src);
            } else {
                CoverArt::png($sp['style'], $pal, 900 + $i, $src);
            }
            $p = CoverService::processImage($src, $dir, $slug.'-'.substr(md5($slug), 0, 6), CoverService::uploadRules(true));
            @unlink($src);
            $disc = $sp['discount'] ?? null;
            Cover::create([
                'slug' => $slug, 'category_id' => $cats[$sp['cat']] ?? null, 'name' => $sp['name'],
                'description' => 'Procedurally generated demo cover ('.str_replace('_', ' ', $sp['style']).').',
                'tags' => [$sp['style'], $sp['cat'], $anim ? 'animated' : 'static'], 'type' => $p['type'],
                'image_path' => 'covers/'.$p['full'], 'static_path' => 'covers/'.$p['static'], 'thumb_path' => 'covers/'.$p['thumb'],
                'width' => $p['width'], 'height' => $p['height'], 'bytes' => $p['bytes'], 'frames' => $p['frames'], 'duration_ms' => $p['durationMs'],
                'unlock_type' => $sp['unlock'], 'unlock_criteria' => $sp['criteria'] ?? null, 'price_bac' => $sp['price'] ?? 0,
                'discount_type' => $disc[0] ?? null, 'discount_value' => $disc[1] ?? 0,
                'discount_starts_at' => isset($disc[2]) ? now()->modify($disc[2]) : null, 'discount_ends_at' => isset($disc[3]) ? now()->modify($disc[3]) : null,
                'entitlement_days' => $sp['days'] ?? null, 'is_limited' => ! empty($sp['limited']), 'edition_limit' => $sp['edition'] ?? null,
                'available_from' => ! empty($sp['limited']) ? now()->subDays(7) : null, 'available_until' => isset($sp['until']) ? now()->modify($sp['until']) : null,
                'visibility' => 'public', 'is_featured' => ! empty($sp['featured']), 'is_default' => ! empty($sp['default']) && ! $hasDefault,
                'sort_order' => $i, 'is_demo' => true,
            ]);
            $made++;
        }
        @rmdir($tmpDir);

        return $made;
    }

    private function ownership(): void
    {
        $users = DB::table('users')->where('email', 'like', 'demo-player-%@'.DemoPlayersSeeder::EMAIL_DOMAIN)->orderBy('id')->pluck('id')->all();
        if (! $users) {
            $this->command?->warn('No demo players — run DemoPlayersSeeder first (catalog seeded, ownership skipped).');

            return;
        }
        $covers = Cover::where('is_demo', true)->orderBy('id')->get();
        $bac = $covers->where('unlock_type', 'bac')->values();
        $tour = $covers->where('unlock_type', 'tournament')->values();
        $free = $covers->where('unlock_type', 'free')->values();
        foreach ($users as $n => $uid) {
            mt_srand(1200 + $uid);
            // demo purchases: receipts only — NO ledger entry, NO balance change (isolated from real balances/reports)
            for ($k = 0; $k < 1 + $n % 3; $k++) {
                $c = $bac[($n * 3 + $k) % $bac->count()];
                $key = "DEMO-cover-purchase:{$uid}:{$c->id}";
                if (DB::table('cover_purchases')->where('idempotency_key', $key)->exists()) {
                    continue;
                }
                $price = CoverService::priceOf($c);
                $refunded = $n % 11 === 5 && $k === 0;
                $at = now()->subDays(mt_rand(1, 40))->subMinutes(mt_rand(0, 900));
                $pid = DB::table('cover_purchases')->insertGetId([
                    'receipt_no' => 'DEMO-'.$uid.'-'.$c->id, 'user_id' => $uid, 'cover_id' => $c->id, 'cover_name' => $c->name,
                    'list_price' => $price['list'], 'discount_amount' => round($price['list'] - $price['final'], 2), 'price_paid' => $price['final'],
                    'discount' => $price['discount'] ? json_encode($price['discount']) : null, 'balance_before' => 0, 'balance_after' => 0,
                    'idempotency_key' => $key, 'status' => $refunded ? 'refunded' : 'paid', 'refunded_at' => $refunded ? $at->copy()->addHours(3) : null,
                    'refund_reason' => $refunded ? 'Demo: billing error' : null, 'is_demo' => true, 'created_at' => $at, 'updated_at' => $at,
                ]);
                DB::table('user_covers')->insertOrIgnore([
                    'user_id' => $uid, 'cover_id' => $c->id, 'source' => 'purchase', 'reason' => 'Demo purchase', 'purchase_id' => $pid,
                    'revoked_at' => $refunded ? $at->copy()->addHours(3) : null, 'revoke_reason' => $refunded ? 'Refunded: Demo: billing error' : null,
                    'idempotency_key' => "DEMO-ent:purchase:{$pid}", 'is_demo' => true, 'created_at' => $at, 'updated_at' => $at,
                ]);
            }
            if ($n % 6 === 0 && $tour->count()) {
                $c = $tour[$n % $tour->count()];
                DB::table('user_covers')->insertOrIgnore([
                    'user_id' => $uid, 'cover_id' => $c->id, 'source' => 'tournament', 'reason' => 'Demo: Winter Cup placement',
                    'idempotency_key' => "DEMO-ent:tournament:{$uid}:{$c->id}", 'is_demo' => true, 'created_at' => now()->subDays(5), 'updated_at' => now()->subDays(5),
                ]);
            }
            if ($n === 3) { // revoked example
                $c = $tour[0] ?? $bac[0];
                DB::table('user_covers')->insertOrIgnore([
                    'user_id' => $uid, 'cover_id' => $c->id, 'source' => 'admin', 'reason' => 'Demo grant', 'revoked_at' => now()->subDay(),
                    'revoke_reason' => 'Demo: granted by mistake', 'idempotency_key' => "DEMO-ent:revoked:{$uid}", 'is_demo' => true,
                    'created_at' => now()->subDays(3), 'updated_at' => now()->subDay(),
                ]);
            }
            foreach ([$free[$n % $free->count()], $bac[($n + 5) % $bac->count()], $covers[($n * 7) % $covers->count()]] as $fav) {
                DB::table('cover_favorites')->insertOrIgnore(['user_id' => $uid, 'cover_id' => $fav->id, 'is_demo' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
            if (! DB::table('user_cover_selections')->where('user_id', $uid)->exists()) {
                $owned = DB::table('user_covers')->where('user_id', $uid)->whereNull('revoked_at')->pluck('cover_id')->all();
                $pick = $owned ? $owned[0] : $free[$n % $free->count()]->id;
                $hist = [];
                foreach ([$free[($n + 1) % $free->count()], $free[($n + 2) % $free->count()]] as $h) {
                    $hist[] = ['coverId' => (string) $h->id, 'uploadId' => null, 'crop' => ['x' => 50, 'y' => 50, 'zoom' => 1], 'at' => now()->subDays(mt_rand(2, 20))->toIso8601String()];
                }
                DB::table('user_cover_selections')->insert(['user_id' => $uid, 'cover_id' => $pick,
                    'crop' => json_encode(['x' => mt_rand(30, 70), 'y' => mt_rand(30, 70), 'zoom' => 1 + mt_rand(0, 4) / 10]),
                    'history' => json_encode($hist), 'is_demo' => true, 'created_at' => now(), 'updated_at' => now()]);
                CoverService::refreshMirror((int) $uid);
            }
        }
        $this->uploads($users);
    }

    /** Uploads through the real pipeline, in every moderation state. */
    private function uploads(array $users): void
    {
        if (CoverUpload::where('is_demo', true)->exists()) {
            return;
        }
        $states = ['pending', 'pending', 'pending', 'approved', 'approved', 'rejected', 'rejected', 'reported', 'removed'];
        $reasons = ['rejected' => 'Copyrighted or trademarked material', 'removed' => 'Hate or harassment'];
        foreach ($states as $i => $state) {
            $uid = (int) $users[($i * 2 + 1) % count($users)];
            $dir = CoverService::privateDir($uid);
            $base = 'demo-'.now()->format('YmdHis').'-'.$i;
            $src = $dir.'/'.$base.'-src.png';
            CoverArt::png(CoverArt::STYLES[($i + 4) % 12], self::PALETTES[($i + 6) % 12], 4000 + $i, $src);
            $p = CoverService::processImage($src, $dir, $base, CoverService::uploadRules(true));
            rename($src, $dir.'/'.$base.'-orig.png');
            $rel = "m12-covers/{$uid}/";
            $up = CoverUpload::create([
                'user_id' => $uid, 'status' => 'pending', 'type' => $p['type'], 'original_path' => $rel.$base.'-orig.png',
                'processed_path' => $rel.$p['full'], 'static_path' => $rel.$p['static'], 'thumb_path' => $rel.$p['thumb'],
                'original_mime' => 'image/png', 'original_bytes' => $p['originalBytes'], 'width' => $p['width'], 'height' => $p['height'],
                'bytes' => $p['bytes'], 'sha256' => $p['sha256'], 'crop' => ['x' => 50, 'y' => 45, 'zoom' => 1.1], 'apply_on_approve' => true,
                'is_demo' => true, 'created_at' => now()->subHours(30 - $i * 3),
            ]);
            if ($state === 'pending') {
                continue;
            }
            CoverService::moderate($up, $state === 'rejected' ? 'reject' : 'approve', $reasons[$state] ?? 'Demo approval', null);
            if ($state === 'reported' || $state === 'removed') {
                $reporters = array_values(array_diff($users, [$uid]));
                foreach (array_slice($reporters, 0, 2) as $k => $rid) {
                    DB::table('cover_reports')->insertOrIgnore(['reporter_id' => $rid, 'target_user_id' => $uid, 'upload_id' => $up->id,
                        'reason' => ['copyright', 'hate'][$k], 'details' => 'Demo report', 'status' => 'open', 'is_demo' => true,
                        'created_at' => now()->subHours(2), 'updated_at' => now()->subHours(2)]);
                }
                CoverUpload::whereKey($up->id)->update(['status' => 'reported', 'report_count' => 2]);
                if ($state === 'removed') {
                    CoverService::moderate($up->fresh(), 'remove', $reasons['removed'], null);
                }
            }
        }
    }
}
