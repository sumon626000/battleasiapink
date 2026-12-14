<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Module 11 — delete ONLY demo marketplace rows (is_demo = true) and their children. Real catalogue / orders untouched. */
class M11DemoCleanup extends Command
{
    protected $signature = 'ba:m11-demo-cleanup {--force : Skip the confirmation}';

    protected $description = 'Delete demo gaming-shop data (products, variants, codes, orders, reviews, suppliers flagged is_demo)';

    public function handle(): int
    {
        $orders = DB::table('market_orders')->where('is_demo', true)->pluck('id');
        $products = DB::table('market_products')->where('is_demo', true)->pluck('id');
        $variants = DB::table('market_variants')->where('is_demo', true)->orWhereIn('product_id', $products)->pluck('id');
        // a demo product that real orders reference is never deleted (it is archived instead)
        $usedByReal = DB::table('market_order_items')->where('is_demo', false)->whereIn('product_id', $products)->pluck('product_id')->unique();
        $this->info(sprintf('Demo rows: %d orders, %d products (%d kept: real orders reference them), %d variants.', $orders->count(), $products->count(), $usedByReal->count(), $variants->count()));
        if (! $this->option('force') && ! $this->confirm('Delete these demo rows?', true)) {
            return self::SUCCESS;
        }
        DB::transaction(function () use ($orders, $products, $variants, $usedByReal) {
            $items = DB::table('market_order_items')->whereIn('order_id', $orders)->pluck('id');
            DB::table('market_reviews')->where('is_demo', true)->delete();
            DB::table('market_order_events')->whereIn('order_id', $orders)->delete();
            DB::table('market_codes')->whereIn('order_item_id', $items)->update(['order_item_id' => null]);
            DB::table('market_order_items')->whereIn('order_id', $orders)->delete();
            DB::table('market_orders')->whereIn('id', $orders)->delete();
            $deletable = $products->diff($usedByReal);
            $dv = DB::table('market_variants')->whereIn('product_id', $deletable)->pluck('id');
            DB::table('market_codes')->whereIn('variant_id', $dv)->delete();
            DB::table('market_variant_history')->whereIn('variant_id', $dv)->delete();
            DB::table('market_variants')->whereIn('id', $dv)->delete();
            DB::table('market_wishlists')->whereIn('product_id', $deletable)->delete();
            DB::table('market_products')->whereIn('id', $deletable)->delete();
            DB::table('market_products')->whereIn('id', $usedByReal)->update(['status' => 'archived']);
            DB::table('market_suppliers')->where('is_demo', true)->whereNotIn('id', DB::table('market_products')->whereNotNull('supplier_id')->pluck('supplier_id'))->delete();
        });
        $this->info('Demo marketplace data removed.');

        return self::SUCCESS;
    }
}
