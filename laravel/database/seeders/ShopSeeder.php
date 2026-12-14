<?php

namespace Database\Seeders;

use App\Models\ShopItem;
use Illuminate\Database\Seeder;

class ShopSeeder extends Seeder
{
    public function run(): void
    {
        $packages = [
            ['amount' => 100, 'price' => 100, 'badge' => null, 'discount_percent' => 0],
            ['amount' => 500, 'price' => 500, 'badge' => null, 'discount_percent' => 0],
            ['amount' => 1000, 'price' => 950, 'original_price' => 1000, 'badge' => 'Popular', 'discount_percent' => 5],
            ['amount' => 2500, 'price' => 2300, 'original_price' => 2500, 'badge' => 'Best value', 'discount_percent' => 8],
            ['amount' => 5000, 'price' => 4500, 'original_price' => 5000, 'badge' => 'Best value', 'discount_percent' => 10],
        ];

        foreach ($packages as $p) {
            ShopItem::updateOrCreate(
                ['amount' => $p['amount']],
                array_merge([
                    'symbol' => 'BAC',
                    'payment_options' => ['bkash', 'nagad', 'crypto'],
                    'image' => '',
                    'is_active' => true,
                    'status' => 'available',
                ], $p)
            );
        }
    }
}
