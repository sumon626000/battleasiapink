<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 12 — Advanced profile cover photo system.
 * Catalog (categories + covers), entitlements, purchases (receipts), per-user selection with crop + history,
 * custom uploads with moderation, favorites and reports. Portable MySQL + Postgres (json columns, short index names).
 * `users.cover_url` (legacy) is kept and mirrored from the selection so old clients keep showing the cover.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cover_categories')) {
            Schema::create('cover_categories', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('slug', 80)->unique();
                $table->string('name', 80);
                $table->string('description', 300)->default('');
                $table->string('style', 30)->default('general'); // game|cyber|fantasy|minimal|tournament|achievement|rank|limited|general
                $table->integer('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamp('archived_at')->nullable();
                $table->boolean('is_demo')->default(false);
                $table->timestamps();
                $table->index(['is_active', 'sort_order'], 'cover_cat_active_sort_idx');
            });
        }

        if (! Schema::hasTable('covers')) {
            Schema::create('covers', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('slug', 100)->unique();
                $table->unsignedBigInteger('category_id')->nullable();
                $table->string('name', 100);
                $table->string('description', 500)->default('');
                $table->json('tags')->nullable();
                $table->string('type', 10)->default('static'); // static|animated
                // public asset paths (relative to the uploads root, served at /api/uploads/...)
                $table->string('image_path', 255)->default('');   // full: webp (static) or sanitised gif (animated)
                $table->string('thumb_path', 255)->default('');   // webp thumbnail
                $table->string('static_path', 255)->default('');  // webp static frame (animated fallback; = image for static)
                $table->unsignedInteger('width')->default(0);
                $table->unsignedInteger('height')->default(0);
                $table->unsignedInteger('bytes')->default(0);
                $table->unsignedInteger('frames')->default(1);
                $table->unsignedInteger('duration_ms')->default(0);
                // ownership / pricing
                $table->string('unlock_type', 20)->default('free'); // free|bac|premium|rank|xp|mission|achievement|tournament|limited
                $table->json('unlock_criteria')->nullable();
                $table->decimal('price_bac', 20, 2)->default(0);
                $table->string('discount_type', 10)->nullable();    // percent|fixed
                $table->decimal('discount_value', 20, 2)->default(0);
                $table->timestamp('discount_starts_at')->nullable();
                $table->timestamp('discount_ends_at')->nullable();
                $table->unsignedInteger('entitlement_days')->nullable(); // disclosed time-limited entitlement (null = permanent)
                // availability
                $table->boolean('is_limited')->default(false);
                $table->unsignedInteger('edition_limit')->nullable(); // max owners (limited edition supply)
                $table->timestamp('available_from')->nullable();
                $table->timestamp('available_until')->nullable();
                $table->string('visibility', 12)->default('public'); // public|hidden|targeted
                $table->json('targeting')->nullable(); // {user_ids:[], min_level:int, premium_only:bool}
                $table->boolean('is_featured')->default(false);
                $table->boolean('is_default')->default(false);
                $table->integer('sort_order')->default(0);
                $table->timestamp('archived_at')->nullable();
                $table->boolean('is_demo')->default(false);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->index(['category_id', 'archived_at'], 'covers_cat_arch_idx');
                $table->index(['unlock_type', 'archived_at'], 'covers_unlock_arch_idx');
                $table->index(['is_featured', 'sort_order'], 'covers_feat_sort_idx');
            });
        }

        if (! Schema::hasTable('cover_purchases')) {
            Schema::create('cover_purchases', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('receipt_no', 40)->unique();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('cover_id');
                $table->string('cover_name', 100);
                $table->decimal('list_price', 20, 2);
                $table->decimal('discount_amount', 20, 2)->default(0);
                $table->decimal('price_paid', 20, 2);
                $table->json('discount')->nullable(); // snapshot of the product discount applied
                $table->decimal('balance_before', 20, 2)->default(0);
                $table->decimal('balance_after', 20, 2)->default(0);
                $table->unsignedBigInteger('ledger_entry_id')->nullable();
                $table->unsignedBigInteger('balance_history_id')->nullable();
                $table->string('idempotency_key', 120)->unique();
                $table->string('status', 12)->default('paid'); // paid|refunded
                $table->timestamp('refunded_at')->nullable();
                $table->unsignedBigInteger('refunded_by')->nullable();
                $table->string('refund_reason', 300)->nullable();
                $table->unsignedBigInteger('refund_ledger_entry_id')->nullable();
                $table->boolean('is_demo')->default(false);
                $table->timestamps();
                $table->index(['user_id', 'created_at'], 'cover_purch_user_idx');
                $table->index(['cover_id', 'status'], 'cover_purch_cover_idx');
            });
        }

        if (! Schema::hasTable('user_covers')) {
            Schema::create('user_covers', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('cover_id');
                $table->string('source', 20); // purchase|premium|rank|xp|mission|achievement|tournament|limited|admin|demo
                $table->unsignedBigInteger('granted_by')->nullable();
                $table->string('reason', 300)->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->unsignedBigInteger('revoked_by')->nullable();
                $table->string('revoke_reason', 300)->nullable();
                $table->unsignedBigInteger('purchase_id')->nullable();
                $table->string('idempotency_key', 160)->unique();
                $table->boolean('is_demo')->default(false);
                $table->timestamps();
                $table->index(['user_id', 'cover_id'], 'user_covers_user_cover_idx');
                $table->index(['cover_id', 'revoked_at'], 'user_covers_cover_rev_idx');
            });
        }

        if (! Schema::hasTable('cover_uploads')) {
            Schema::create('cover_uploads', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id');
                $table->string('status', 12)->default('pending'); // pending|approved|rejected|reported|removed|withdrawn
                $table->string('type', 10)->default('static');
                $table->string('original_path', 255)->default(''); // private (storage/app/private/m12-covers)
                $table->string('processed_path', 255)->default(''); // private processed full
                $table->string('static_path', 255)->default('');    // private static frame
                $table->string('thumb_path', 255)->default('');     // private thumb
                $table->string('public_path', 255)->nullable();     // published copy (approved only)
                $table->string('public_static_path', 255)->nullable();
                $table->string('public_thumb_path', 255)->nullable();
                $table->string('original_mime', 40)->default('');
                $table->unsignedInteger('original_bytes')->default(0);
                $table->unsignedInteger('width')->default(0);
                $table->unsignedInteger('height')->default(0);
                $table->unsignedInteger('bytes')->default(0);
                $table->unsignedInteger('frames')->default(1);
                $table->unsignedInteger('duration_ms')->default(0);
                $table->string('sha256', 64)->default('');
                $table->json('crop')->nullable();
                $table->boolean('apply_on_approve')->default(true);
                $table->string('reason', 300)->nullable(); // rejection / removal reason shown to the user
                $table->unsignedBigInteger('moderator_id')->nullable();
                $table->timestamp('moderated_at')->nullable();
                $table->unsignedInteger('report_count')->default(0);
                $table->boolean('is_demo')->default(false);
                $table->timestamps();
                $table->index(['status', 'created_at'], 'cover_uploads_status_idx');
                $table->index(['user_id', 'status'], 'cover_uploads_user_idx');
            });
        }

        if (! Schema::hasTable('user_cover_selections')) {
            Schema::create('user_cover_selections', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id')->unique();
                $table->unsignedBigInteger('cover_id')->nullable();
                $table->unsignedBigInteger('upload_id')->nullable();
                $table->json('crop')->nullable();    // {x,y,zoom} x/y = focal point in % of the image
                $table->json('history')->nullable(); // last N previous selections [{coverId|uploadId, crop, at}]
                $table->boolean('is_demo')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('cover_favorites')) {
            Schema::create('cover_favorites', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('cover_id');
                $table->boolean('is_demo')->default(false);
                $table->timestamps();
                $table->unique(['user_id', 'cover_id'], 'cover_fav_user_cover_uq');
            });
        }

        if (! Schema::hasTable('cover_reports')) {
            Schema::create('cover_reports', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('reporter_id');
                $table->unsignedBigInteger('target_user_id');
                $table->unsignedBigInteger('upload_id')->nullable();
                $table->unsignedBigInteger('cover_id')->nullable();
                $table->string('reason', 40);
                $table->string('details', 500)->default('');
                $table->string('status', 12)->default('open'); // open|actioned|dismissed
                $table->unsignedBigInteger('resolved_by')->nullable();
                $table->string('resolution', 300)->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->boolean('is_demo')->default(false);
                $table->timestamps();
                $table->index(['status', 'created_at'], 'cover_reports_status_idx');
                $table->unique(['reporter_id', 'upload_id'], 'cover_reports_rep_upload_uq');
            });
        }
    }

    public function down(): void
    {
        foreach (['cover_reports', 'cover_favorites', 'user_cover_selections', 'cover_uploads', 'user_covers', 'cover_purchases', 'covers', 'cover_categories'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
