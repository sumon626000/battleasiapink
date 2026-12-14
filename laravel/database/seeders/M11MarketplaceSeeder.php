<?php

namespace Database\Seeders;

use App\Models\MarketCategory;
use App\Models\MarketSupplier;
use Illuminate\Database\Seeder;

/**
 * Module 11 — reference data, SAFE IN PRODUCTION: insert-if-missing game categories for the 5 live games + gift cards /
 * subscriptions, and the "manual" supplier. No products, prices or stock (the client enters the real catalogue).
 * Never overwrites admin edits.  php artisan db:seed --class=M11MarketplaceSeeder --force
 */
class M11MarketplaceSeeder extends Seeder
{
    public function run(): void
    {
        $cats = [
            ['pubg-mobile', 'PUBG Mobile', 'game', 'pubg', '/assets/games/pubg.webp', 10],
            ['free-fire', 'Free Fire', 'game', 'freefire', '/assets/games/freefire.webp', 20],
            ['mobile-legends', 'Mobile Legends', 'game', 'mlbb', '/assets/games/mlbb.webp', 30],
            ['cod-mobile', 'Call of Duty Mobile', 'game', 'cod', '/assets/games/cod.webp', 40],
            ['valorant', 'Valorant', 'game', 'valorant', '/assets/games/valorant.webp', 50],
            ['gift-cards', 'Gift cards & vouchers', 'category', null, '', 60],
            ['subscriptions', 'Subscriptions & memberships', 'category', null, '', 70],
        ];
        foreach ($cats as [$slug, $name, $kind, $game, $img, $sort]) {
            MarketCategory::firstOrCreate(['slug' => $slug], [
                'name' => $name, 'kind' => $kind, 'game_key' => $game, 'icon' => $img, 'banner' => $img, 'sort_order' => $sort, 'is_active' => true,
            ]);
        }
        MarketSupplier::firstOrCreate(['code' => 'manual'], ['name' => 'Manual (staff)', 'driver' => 'manual', 'is_active' => true]);
        $this->command?->info('M11 marketplace reference data ok ('.MarketCategory::count().' categories).');
    }
}
