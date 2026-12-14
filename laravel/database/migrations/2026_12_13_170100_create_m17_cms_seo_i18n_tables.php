<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Module 17 — Global CMS, Search, SEO & Localization.
// Portable MySQL + Postgres: JSON payloads stored as TEXT (array casts) so LIKE search works on both; short explicit index names.
return new class extends Migration
{
    public function up(): void
    {
        // CMS entry = one editable thing (page, legal page, game landing, banner, FAQ list, footer). Content lives in revisions.
        if (! Schema::hasTable('cms_entries')) {
            Schema::create('cms_entries', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('type', 24);                       // page | legal | game | banner | faq | footer
                $table->string('key', 120);                       // slug / fixed key (privacy, terms, landing, main)
                $table->string('title', 160);                     // admin label
                $table->string('status', 16)->default('draft');   // draft | scheduled | published | archived
                $table->string('placement', 40)->nullable();      // banners: landing_hero | landing_strip | play_top | shop_top
                $table->integer('sort')->default(0);
                $table->unsignedBigInteger('draft_revision_id')->nullable();
                $table->unsignedBigInteger('published_revision_id')->nullable();
                $table->unsignedBigInteger('scheduled_revision_id')->nullable();
                $table->timestamp('publish_at')->nullable();      // scheduled publish time
                $table->timestamp('unpublish_at')->nullable();    // optional end of the display window (banners)
                $table->timestamp('published_at')->nullable();
                $table->timestamp('archived_at')->nullable();
                $table->text('search_text')->nullable();          // lower-cased published text of every locale
                $table->boolean('is_demo')->default(false);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['type', 'key'], 'cms_entries_type_key_uq');
                $table->index(['type', 'status'], 'cms_entries_type_status_idx');
                $table->index('publish_at', 'cms_entries_publish_at_idx');
            });
        }

        // Immutable revisions (every save = new version). content/seo: {"en": {...}, "bn": {...}}.
        if (! Schema::hasTable('cms_revisions')) {
            Schema::create('cms_revisions', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('entry_id');
                $table->unsignedInteger('version');
                $table->text('content');
                $table->text('seo')->nullable();
                $table->string('note', 300)->nullable();
                $table->unsignedInteger('rolled_back_from')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->unique(['entry_id', 'version'], 'cms_rev_entry_version_uq');
            });
        }

        // Append-only publishing history (who published/scheduled/archived/rolled back what, when, why).
        if (! Schema::hasTable('cms_entry_events')) {
            Schema::create('cms_entry_events', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('entry_id');
                $table->unsignedBigInteger('revision_id')->nullable();
                $table->unsignedInteger('version')->nullable();
                $table->string('action', 24);                     // created | saved | published | scheduled | unscheduled | archived | restored | rolled_back | auto_published | auto_unpublished
                $table->string('reason', 300)->nullable();
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['entry_id', 'id'], 'cms_events_entry_idx');
            });
        }

        // Per-route SEO overrides for static/public routes (title/description per locale, canonical, OG image, robots, sitemap).
        if (! Schema::hasTable('seo_pages')) {
            Schema::create('seo_pages', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('path', 191)->unique('seo_pages_path_uq');
                $table->string('label', 120)->nullable();
                $table->text('meta')->nullable();                 // {"en":{"title":..,"description":..},"bn":{..}}
                $table->string('canonical', 500)->nullable();
                $table->string('og_image', 500)->nullable();
                $table->boolean('noindex')->default(false);
                $table->boolean('in_sitemap')->default(true);
                $table->string('changefreq', 10)->nullable();
                $table->decimal('priority', 3, 1)->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('seo_redirects')) {
            Schema::create('seo_redirects', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('from_path', 191)->unique('seo_redirects_from_uq');
                $table->string('to_path', 500);
                $table->unsignedSmallInteger('status_code')->default(301);
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('hits')->default(0);
                $table->timestamp('last_hit_at')->nullable();
                $table->string('note', 300)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        // Translation manager: DB overrides on top of the bundled locale JSON (no rebuild needed).
        if (! Schema::hasTable('translation_overrides')) {
            Schema::create('translation_overrides', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('app', 16);                        // player | shop | admin
                $table->string('locale', 10);
                $table->string('key', 191);
                $table->text('value');
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['app', 'locale', 'key'], 'tr_over_app_loc_key_uq');
                $table->index(['app', 'locale'], 'tr_over_app_loc_idx');
            });
        }

        // Search log: recent searches (per user) + admin insights (top / zero-result queries).
        if (! Schema::hasTable('search_queries')) {
            Schema::create('search_queries', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('q', 120);
                $table->string('q_norm', 120);
                $table->string('type', 20)->default('all');
                $table->unsignedInteger('results')->default(0);
                $table->string('locale', 10)->nullable();
                $table->boolean('hidden')->default(false);        // user cleared it from "recent" (row kept for anonymous insights)
                $table->timestamp('created_at')->nullable();
                $table->index(['user_id', 'created_at'], 'search_q_user_idx');
                $table->index(['q_norm', 'created_at'], 'search_q_norm_idx');
                $table->index('created_at', 'search_q_created_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('search_queries');
        Schema::dropIfExists('translation_overrides');
        Schema::dropIfExists('seo_redirects');
        Schema::dropIfExists('seo_pages');
        Schema::dropIfExists('cms_entry_events');
        Schema::dropIfExists('cms_revisions');
        Schema::dropIfExists('cms_entries');
    }
};
