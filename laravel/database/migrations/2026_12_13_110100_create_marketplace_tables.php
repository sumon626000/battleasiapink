<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 11 — BAC Gaming Marketplace (shop.battleasia.gg "Gaming Shop").
 * Separate from the legacy BAC package shop (`shop_items` / `shop_orders`, used by the APK), which is untouched.
 * Money never lives here: payments are Ledger entries (user wallet -> platform:market_escrow -> platform:market_revenue
 * or back to the user). These tables only reference ledger ids. Portable MySQL + Postgres; explicit short index names.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('market_categories')) {
            Schema::create('market_categories', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('parent_id')->nullable();
                $t->string('slug', 80);
                $t->string('name', 120);
                $t->text('description')->nullable();
                $t->string('kind', 20)->default('category'); // game | category
                $t->string('game_key', 20)->nullable();      // M01 identity key (pubg|freefire|cod|mlbb|valorant|...)
                $t->string('icon', 500)->default('');
                $t->string('banner', 500)->default('');
                $t->integer('sort_order')->default(0);
                $t->boolean('is_active')->default(true);
                $t->boolean('is_featured')->default(false);
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->unique('slug', 'mkt_cat_slug_uq');
                $t->index(['parent_id', 'sort_order'], 'mkt_cat_parent_idx');
            });
        }

        if (! Schema::hasTable('market_suppliers')) {
            Schema::create('market_suppliers', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->string('code', 40);
                $t->string('name', 120);
                $t->string('driver', 30)->default('manual');
                $t->boolean('is_active')->default(true);
                $t->text('credentials')->nullable();          // encrypted JSON (Crypt::encryptString), never serialized
                $t->json('config')->nullable();               // non-secret options (base url, timeout, ...)
                $t->string('contact', 190)->nullable();
                $t->text('notes')->nullable();
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->unique('code', 'mkt_sup_code_uq');
            });
        }

        if (! Schema::hasTable('market_products')) {
            Schema::create('market_products', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('category_id');
                $t->unsignedBigInteger('supplier_id')->nullable();
                $t->string('slug', 120);
                $t->string('sku', 60);
                $t->string('name', 160);
                $t->string('subtitle', 200)->nullable();
                $t->text('description')->nullable();
                $t->text('rules')->nullable();
                $t->string('product_type', 20)->default('topup');      // topup|gift_card|voucher|subscription|item
                $t->string('delivery_method', 20)->default('manual');  // manual|code|supplier
                $t->unsignedInteger('delivery_eta_minutes')->default(30);
                $t->string('region', 60)->nullable();
                $t->string('platform', 60)->nullable();
                $t->unsignedInteger('validity_days')->nullable();
                $t->string('image', 500)->default('');
                $t->string('banner', 500)->default('');
                $t->json('fields')->nullable();                        // dynamic order form schema
                $t->string('status', 20)->default('draft');            // draft|active|paused|archived
                $t->timestamp('publish_at')->nullable();
                $t->boolean('is_featured')->default(false);
                $t->unsignedInteger('per_user_limit')->default(0);       // lifetime units (0 = none)
                $t->unsignedInteger('per_user_daily_limit')->default(0); // units per day (0 = none)
                $t->integer('sort_order')->default(0);
                $t->string('seo_title', 160)->nullable();
                $t->string('seo_description', 300)->nullable();
                $t->decimal('rating_avg', 4, 2)->default(0);
                $t->unsignedInteger('rating_count')->default(0);
                $t->unsignedInteger('sold_count')->default(0);         // derived from delivered units; never hand-edited
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->unique('slug', 'mkt_prod_slug_uq');
                $t->unique('sku', 'mkt_prod_sku_uq');
                $t->index(['status', 'category_id'], 'mkt_prod_status_cat_idx');
            });
        }

        if (! Schema::hasTable('market_variants')) {
            Schema::create('market_variants', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('product_id');
                $t->string('sku', 60);
                $t->string('name', 120);
                $t->unsignedInteger('units')->default(0);
                $t->unsignedInteger('bonus_units')->default(0);
                $t->decimal('price_bac', 20, 2)->default(0);
                $t->decimal('cost_amount', 20, 4)->nullable();         // supplier cost in cost_currency
                $t->string('cost_currency', 10)->nullable();
                $t->string('discount_type', 10)->default('none');      // none|percent|fixed
                $t->decimal('discount_value', 20, 2)->default(0);
                $t->timestamp('discount_starts_at')->nullable();
                $t->timestamp('discount_ends_at')->nullable();
                $t->unsignedInteger('discount_quota')->nullable();     // units sold at the sale price (null = unlimited)
                $t->unsignedInteger('discount_used')->default(0);
                $t->string('discount_label', 40)->nullable();
                $t->string('stock_mode', 12)->default('unlimited');    // unlimited|limited|codes
                $t->integer('stock_available')->default(0);
                $t->integer('stock_reserved')->default(0);
                $t->integer('stock_sold')->default(0);
                $t->unsignedInteger('low_stock_threshold')->default(0);
                $t->unsignedInteger('per_user_limit')->default(0);
                $t->boolean('is_active')->default(true);
                $t->integer('sort_order')->default(0);
                $t->string('supplier_sku', 80)->nullable();
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->unique('sku', 'mkt_var_sku_uq');
                $t->index(['product_id', 'sort_order'], 'mkt_var_prod_idx');
            });
        }

        if (! Schema::hasTable('market_codes')) {
            Schema::create('market_codes', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('variant_id');
                $t->text('code_enc');                                  // Crypt::encryptString
                $t->string('code_hash', 64);                           // sha256 (dedupe), never the code itself
                $t->string('last4', 8)->default('');
                $t->string('status', 12)->default('available');        // available|reserved|delivered|void
                $t->unsignedBigInteger('order_item_id')->nullable();
                $t->string('batch', 60)->nullable();
                $t->timestamp('expires_at')->nullable();
                $t->unsignedBigInteger('imported_by')->nullable();
                $t->timestamp('delivered_at')->nullable();
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->unique(['variant_id', 'code_hash'], 'mkt_code_var_hash_uq');
                $t->index(['variant_id', 'status'], 'mkt_code_var_status_idx');
                $t->index('order_item_id', 'mkt_code_item_idx');
            });
        }

        if (! Schema::hasTable('market_orders')) {
            Schema::create('market_orders', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->string('order_no', 24);
                $t->unsignedBigInteger('user_id');
                $t->string('status', 24)->default('pending');
                $t->string('payment_status', 20)->default('held');     // held|settled|partially_settled|released
                $t->string('refund_status', 20)->default('none');      // none|partially_refunded|refunded
                $t->unsignedInteger('items_count')->default(0);
                $t->decimal('subtotal_bac', 20, 2)->default(0);        // list price total
                $t->decimal('discount_bac', 20, 2)->default(0);
                $t->decimal('total_bac', 20, 2)->default(0);           // charged
                $t->decimal('settled_bac', 20, 2)->default(0);         // released to revenue on delivery
                $t->decimal('refunded_bac', 20, 2)->default(0);        // all refunds (fail/cancel + dispute)
                $t->decimal('dispute_refunded_bac', 20, 2)->default(0); // refunds after settlement (M18 outcomes)
                $t->string('display_currency', 10)->nullable();
                $t->json('display_rate')->nullable();
                $t->string('idempotency_key', 140);
                $t->unsignedBigInteger('ledger_entry_id')->nullable();
                $t->decimal('balance_before', 20, 2)->default(0);
                $t->decimal('balance_after', 20, 2)->default(0);
                $t->unsignedBigInteger('assigned_to')->nullable();
                $t->string('priority', 10)->default('normal');
                $t->json('hold_reasons')->nullable();
                $t->string('client_ip', 45)->nullable();
                $t->string('buyer_note', 500)->nullable();
                $t->text('public_note')->nullable();
                $t->text('internal_note')->nullable();
                $t->timestamp('due_at')->nullable();
                $t->timestamp('claimed_at')->nullable();
                $t->timestamp('completed_at')->nullable();
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->unique('order_no', 'mkt_ord_no_uq');
                $t->unique('idempotency_key', 'mkt_ord_idem_uq');
                $t->index(['user_id', 'created_at'], 'mkt_ord_user_idx');
                $t->index(['status', 'created_at'], 'mkt_ord_status_idx');
                $t->index('assigned_to', 'mkt_ord_assignee_idx');
            });
        }

        if (! Schema::hasTable('market_order_items')) {
            Schema::create('market_order_items', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('order_id');
                $t->unsignedBigInteger('user_id');
                $t->unsignedBigInteger('product_id');
                $t->unsignedBigInteger('variant_id');
                $t->string('product_name', 160);
                $t->string('variant_name', 120);
                $t->string('sku', 60);
                $t->string('game_key', 20)->nullable();
                $t->string('delivery_method', 20)->default('manual');
                $t->unsignedInteger('quantity')->default(1);
                $t->decimal('unit_list_bac', 20, 2)->default(0);
                $t->decimal('unit_price_bac', 20, 2)->default(0);
                $t->decimal('discount_bac', 20, 2)->default(0);
                $t->decimal('total_bac', 20, 2)->default(0);
                $t->decimal('refunded_bac', 20, 2)->default(0);
                $t->boolean('discount_applied')->default(false);
                $t->json('price_snapshot')->nullable();
                $t->json('account_fields')->nullable();               // UID/IGN/zone... (no secrets accepted)
                $t->string('status', 20)->default('pending');          // pending|processing|delivered|failed|cancelled
                $t->text('delivery_payload')->nullable();              // encrypted JSON: codes typed by staff
                $t->text('delivery_note')->nullable();                 // customer visible
                $t->unsignedBigInteger('supplier_id')->nullable();
                $t->string('supplier_ref', 120)->nullable();
                $t->decimal('supplier_cost', 20, 4)->nullable();
                $t->string('supplier_cost_currency', 10)->nullable();
                $t->string('proof_path', 300)->nullable();             // private disk
                $t->unsignedBigInteger('delivered_by')->nullable();
                $t->timestamp('delivered_at')->nullable();
                $t->string('failed_reason', 500)->nullable();
                $t->unsignedBigInteger('settle_ledger_id')->nullable();
                $t->unsignedBigInteger('refund_ledger_id')->nullable();
                $t->timestamp('code_viewed_at')->nullable();
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->index('order_id', 'mkt_item_order_idx');
                $t->index(['user_id', 'variant_id'], 'mkt_item_user_var_idx');
                $t->index(['product_id', 'status'], 'mkt_item_prod_status_idx');
            });
        }

        if (! Schema::hasTable('market_order_events')) {
            Schema::create('market_order_events', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('order_id');
                $t->unsignedBigInteger('item_id')->nullable();
                $t->string('type', 40);
                $t->string('from_status', 24)->nullable();
                $t->string('to_status', 24)->nullable();
                $t->unsignedBigInteger('actor_id')->nullable();
                $t->string('actor_type', 10)->default('system');       // user|staff|system
                $t->text('reason')->nullable();
                $t->boolean('is_public')->default(true);
                $t->json('meta')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->index(['order_id', 'id'], 'mkt_evt_order_idx');
            });
        }

        if (! Schema::hasTable('market_reviews')) {
            Schema::create('market_reviews', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('product_id');
                $t->unsignedBigInteger('user_id');
                $t->unsignedBigInteger('order_item_id')->nullable();
                $t->unsignedTinyInteger('rating');
                $t->text('body')->nullable();
                $t->string('status', 12)->default('published');       // published|hidden
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->unique('order_item_id', 'mkt_rev_item_uq');
                $t->index(['product_id', 'status'], 'mkt_rev_prod_idx');
            });
        }

        if (! Schema::hasTable('market_wishlists')) {
            Schema::create('market_wishlists', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('user_id');
                $t->unsignedBigInteger('product_id');
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->unique(['user_id', 'product_id'], 'mkt_wish_user_prod_uq');
            });
        }

        if (! Schema::hasTable('market_variant_history')) {
            Schema::create('market_variant_history', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('variant_id');
                $t->unsignedBigInteger('product_id');
                $t->string('kind', 12);                                // price|discount|stock|codes|status
                $t->json('before')->nullable();
                $t->json('after')->nullable();
                $t->integer('delta')->nullable();
                $t->string('reason', 300)->nullable();
                $t->unsignedBigInteger('actor_id')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->index(['variant_id', 'id'], 'mkt_vh_var_idx');
            });
        }
    }

    public function down(): void
    {
        foreach (['market_variant_history', 'market_wishlists', 'market_reviews', 'market_order_events', 'market_order_items',
            'market_orders', 'market_codes', 'market_variants', 'market_products', 'market_suppliers', 'market_categories'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
