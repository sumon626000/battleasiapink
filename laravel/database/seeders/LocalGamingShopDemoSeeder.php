<?php

namespace Database\Seeders;

use App\Models\MarketCategory;
use App\Models\MarketProduct;
use App\Models\MarketSupplier;
use App\Models\MarketVariant;
use App\Support\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LocalGamingShopDemoSeeder extends Seeder
{
    public function run(): void
    {
        $db = DB::connection();
        if (! app()->environment('local')
            || ! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)
            || ! in_array($db->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)
            || $db->getDatabaseName() !== 'battleasia_local') {
            throw new RuntimeException('The gaming packs require the local battleasia_local database.');
        }

        $catalog = [
            'pubg-mobile' => [
                'PUBG Mobile', 'pubg', 'UC', 'PUBG Player ID',
                [[60, 75], [325, 325], [660, 630], [1800, 1640]],
            ],
            'free-fire' => [
                'Free Fire', 'freefire', 'Diamonds', 'Free Fire Player ID',
                [[100, 90], [310, 255], [520, 410], [1060, 795]],
            ],
            'mobile-legends' => [
                'Mobile Legends', 'mlbb', 'Diamonds', 'Mobile Legends User ID',
                [[86, 95], [172, 175], [257, 255], [706, 650]],
            ],
            'cod-mobile' => [
                'Call of Duty Mobile', 'cod', 'CP', 'COD Mobile Player ID',
                [[80, 100], [420, 405], [880, 790], [2400, 1990]],
            ],
            'valorant' => [
                'Valorant', 'valorant', 'VP', 'Riot ID',
                [[475, 115], [1000, 220], [2050, 430], [3650, 740]],
            ],
        ];

        $db->transaction(function () use ($catalog) {
            $this->call(M11MarketplaceSeeder::class);
            $categories = MarketCategory::whereIn('slug', array_keys($catalog))->where('is_active', true)->pluck('id', 'slug');
            if ($categories->count() !== count($catalog)) {
                throw new RuntimeException('Every demo game needs an active marketplace category.');
            }

            $supplier = MarketSupplier::firstOrCreate(['code' => 'local-game-pack-demo'], [
                'name' => 'Local gaming shop demo',
                'driver' => 'manual',
                'is_active' => true,
                'is_demo' => true,
                'notes' => 'Local sample catalogue. No real top-ups or supplier API.',
            ]);
            if (! $supplier->is_demo) {
                throw new RuntimeException('Conflicting demo supplier code.');
            }

            $position = 0;
            foreach ($catalog as $slug => [$game, $art, $unit, $fieldLabel, $packs]) {
                $fields = [[
                    'key' => 'uid', 'type' => 'text', 'label' => $fieldLabel, 'required' => true,
                    'placeholder' => 'Example player ID', 'source' => 'uid', 'maxLength' => 64,
                ]];
                if ($slug === 'mobile-legends') {
                    $fields[] = [
                        'key' => 'zone', 'type' => 'number', 'label' => 'Server ID', 'required' => true,
                        'placeholder' => '1234', 'maxLength' => 12,
                    ];
                }

                foreach ($packs as $tier => [$units, $price]) {
                    $productSlug = "local-demo-$slug-$units";
                    $sku = 'LOCAL-DEMO-'.strtoupper($art).'-'.$units;
                    $product = MarketProduct::firstOrNew(['slug' => $productSlug]);
                    if ($product->exists && (! $product->is_demo || $product->sku !== $sku)) {
                        throw new RuntimeException("Conflicting demo product: $productSlug");
                    }

                    $image = $art === 'pubg'
                        ? '/assets/gaming-demo/uc-coins.webp'
                        : "/assets/games/$art.webp";
                    $product->fill([
                        'category_id' => $categories[$slug],
                        'supplier_id' => $supplier->id,
                        'sku' => $sku,
                        'name' => "$game · $units $unit",
                        'subtitle' => 'Demo game top-up',
                        'description' => "Try the shop flow for $units $unit in $game. This demo pack does not credit a game account.",
                        'rules' => 'Use a sample player ID. Never enter a game password or payment details.',
                        'product_type' => 'topup',
                        'delivery_method' => 'manual',
                        'region' => 'Global',
                        'image' => $image,
                        'banner' => $image,
                        'fields' => $fields,
                        'status' => 'active',
                        'is_featured' => $tier === 0,
                        'sort_order' => ++$position * 10,
                        'is_demo' => true,
                    ])->save();

                    $this->saveVariant($product, $sku.'-PACK', "$units $unit", $units, $price);
                }
            }

            $this->seedPubgExtras((int) $categories['pubg-mobile'], $supplier->id);

            if (! Settings::enabled('marketplace')) {
                Settings::update('marketplace', ['enabled' => true], 'Enable the local demo gaming catalogue', null);
            }
        });

        $this->command?->info('22 local demo products are ready, including PUBG BC Coin and Royale Pass.');
    }

    private function seedPubgExtras(int $categoryId, int $supplierId): void
    {
        $extras = [
            [
                'local-demo-pubg-bc-coin', 'LOCAL-DEMO-PUBG-BC', 'PUBG BC Coin',
                'bc-coins.webp', 'topup', 5,
                [['60', '60 BC Coin', 60, 65], ['180', '180 BC Coin', 180, 170],
                    ['360', '360 BC Coin', 360, 325], ['720', '720 BC Coin', 720, 615]],
            ],
            [
                'local-demo-pubg-royale-pass', 'LOCAL-DEMO-PUBG-PASS', 'PUBG Royale Pass',
                'royale-pass.webp', 'item', 6,
                [['ELITE', 'Elite Pass', 1, 360], ['ELITE-PLUS', 'Elite Pass Plus', 1, 760]],
            ],
        ];

        foreach ($extras as [$slug, $sku, $name, $art, $type, $sort, $variants]) {
            $product = MarketProduct::firstOrNew(['slug' => $slug]);
            if ($product->exists && (! $product->is_demo || $product->sku !== $sku)) {
                throw new RuntimeException("Conflicting demo product: $slug");
            }
            $image = "/assets/gaming-demo/$art";
            $product->fill([
                'category_id' => $categoryId,
                'supplier_id' => $supplierId,
                'sku' => $sku,
                'name' => $name,
                'subtitle' => 'Demo pack · Pay with BAC',
                'description' => "Preview the checkout flow for $name. This local demo does not credit a real game account.",
                'rules' => 'Use an example player ID. Do not enter a game password or payment details.',
                'product_type' => $type,
                'delivery_method' => 'manual',
                'region' => 'Global',
                'image' => $image,
                'banner' => $image,
                'fields' => [[
                    'key' => 'uid', 'type' => 'text', 'label' => 'PUBG Player ID',
                    'required' => true, 'placeholder' => 'Example player ID',
                    'source' => 'uid', 'maxLength' => 64,
                ]],
                'status' => 'active',
                'is_featured' => true,
                'sort_order' => $sort,
                'is_demo' => true,
            ])->save();

            foreach ($variants as [$suffix, $variantName, $units, $price]) {
                $this->saveVariant($product, "$sku-$suffix", $variantName, $units, $price);
            }
        }
    }

    private function saveVariant(MarketProduct $product, string $sku, string $name, int $units, int $price): void
    {
        $variant = MarketVariant::firstOrNew(['sku' => $sku]);
        if ($variant->exists && (! $variant->is_demo || $variant->product_id !== $product->id)) {
            throw new RuntimeException("Conflicting demo variant: $sku");
        }
        $variant->fill([
            'product_id' => $product->id,
            'name' => $name,
            'units' => $units,
            'price_bac' => $price,
            'discount_type' => 'none',
            'stock_mode' => 'unlimited',
            'is_active' => true,
            'is_demo' => true,
        ])->save();
    }
}
