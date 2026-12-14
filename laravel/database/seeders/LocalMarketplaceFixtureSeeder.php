<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LocalMarketplaceFixtureSeeder extends Seeder
{
    public function run(): void
    {
        $connection = DB::connection();
        if (! app()->environment('local')
            || ! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)
            || ! in_array($connection->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)
            || $connection->getDatabaseName() !== 'battleasia_local') {
            throw new RuntimeException('This fixture requires APP_ENV=local and the loopback battleasia_local database.');
        }

        $expectedVariants = [
            'BA-PUBG-UC' => ['60', '325'],
            'BA-FF-DIA' => ['100', '500'],
            'BA-MLBB-DIA' => ['100', '500'],
            'BA-COD-CP' => ['100', '500'],
            'BA-VAL-VP' => ['100', '500'],
            'BA-GIFT-100' => ['100', '500'],
        ];
        $variantSkus = [];
        foreach ($expectedVariants as $sku => $suffixes) {
            foreach ($suffixes as $suffix) {
                $variantSkus[] = "$sku-$suffix";
            }
        }

        $connection->transaction(function () use ($connection, $expectedVariants, $variantSkus) {
            $products = $connection->table('market_products')->whereIn('sku', array_keys($expectedVariants));
            $variants = $connection->table('market_variants')->whereIn('sku', $variantSkus);
            $productCount = (clone $products)->count();
            $variantCount = (clone $variants)->count();

            if ($productCount === count($expectedVariants) && $variantCount === count($variantSkus)
                && (clone $products)->where('is_demo', true)->count() === $productCount
                && (clone $variants)->where('is_demo', true)->count() === $variantCount) {
                $this->command?->info('Local marketplace fixture already exists.');

                return;
            }

            if ($productCount || $variantCount) {
                throw new RuntimeException('Partial or conflicting marketplace fixture found. Use an initialized local demo database.');
            }

            $sql = file_get_contents(database_path('demo/seed-marketplace.sql'));
            if ($sql === false) {
                throw new RuntimeException('Missing marketplace fixture SQL.');
            }
            foreach (explode(';', $sql) as $statement) {
                if (trim($statement) !== '') {
                    $connection->unprepared($statement);
                }
            }
        });
    }
}
