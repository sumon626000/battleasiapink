<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Module 13 — performance & smart storage. Portable MySQL + PostgreSQL (no engine-specific types, index names ≤ 64).
return new class extends Migration
{
    public function up(): void
    {
        // One row per stored upload (and per scanned legacy file): hashes for safe dedup, sizes for quotas/savings,
        // orphan lifecycle (active → orphan → trashed → purged/restored).
        if (! Schema::hasTable('media_assets')) {
            Schema::create('media_assets', function (Blueprint $t) {
                $t->id();
                $t->string('folder', 40);
                $t->string('path', 191)->unique('media_assets_path_uq');      // "<folder>/<file>" under the uploads root
                $t->string('sha256', 64)->nullable();                          // stored file
                $t->string('original_sha256', 64)->nullable();                 // uploaded bytes (dedup key)
                $t->string('mime', 60)->nullable();
                $t->string('kind', 16)->default('other');                      // image|animated|video|audio|document|other
                $t->string('profile', 24)->nullable();                         // avatar|post|product|banner|...|evidence
                $t->unsignedBigInteger('bytes')->default(0);
                $t->unsignedBigInteger('original_bytes')->default(0);
                $t->unsignedInteger('width')->nullable();
                $t->unsignedInteger('height')->nullable();
                $t->unsignedBigInteger('owner_id')->nullable();
                $t->string('source', 16)->default('upload');                  // upload|scan|optimize
                $t->string('status', 16)->default('active');                  // active|orphan|trashed|purged
                $t->boolean('protected')->default(false);                      // evidence / mandatory record
                $t->timestamp('orphan_since')->nullable();
                $t->timestamp('trashed_at')->nullable();
                $t->string('trash_path', 191)->nullable();
                $t->json('meta')->nullable();
                $t->timestamps();
                $t->index(['owner_id', 'created_at'], 'media_assets_owner_created_idx');
                $t->index(['folder', 'status'], 'media_assets_folder_status_idx');
                $t->index(['owner_id', 'folder', 'original_sha256'], 'media_assets_owner_dedup_idx');
            });
        }

        // Rejected / failed media processing (shown in the admin center).
        if (! Schema::hasTable('media_failures')) {
            Schema::create('media_failures', function (Blueprint $t) {
                $t->id();
                $t->string('folder', 40)->nullable();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->string('stage', 24)->default('validate');                 // validate|encode|quota|disk|optimize
                $t->string('reason', 255);
                $t->string('mime', 60)->nullable();
                $t->unsignedBigInteger('bytes')->nullable();
                $t->timestamp('created_at')->nullable()->index('media_failures_created_idx');
            });
        }

        // Optimize / scan / cleanup / restore runs (history + dry-run results).
        if (! Schema::hasTable('storage_jobs')) {
            Schema::create('storage_jobs', function (Blueprint $t) {
                $t->id();
                $t->string('kind', 24);                                        // scan|cleanup|optimize|restore|purge|rotate|cache_clear
                $t->string('batch', 40)->nullable()->index('storage_jobs_batch_idx');
                $t->boolean('dry_run')->default(false);
                $t->string('status', 16)->default('running');                  // running|ok|failed
                $t->string('trigger', 16)->default('cli');                     // schedule|admin|cli
                $t->unsignedBigInteger('actor_id')->nullable();
                $t->json('stats')->nullable();
                $t->text('error')->nullable();
                $t->timestamp('started_at')->nullable();
                $t->timestamp('finished_at')->nullable();
                $t->timestamps();
                $t->index(['kind', 'created_at'], 'storage_jobs_kind_created_idx');
            });
        }

        // Sampled API latency + real-user web vitals (measured, never invented). Pruned by retention setting.
        if (! Schema::hasTable('perf_samples')) {
            Schema::create('perf_samples', function (Blueprint $t) {
                $t->id();
                $t->string('kind', 12);                                        // api|vital
                $t->string('name', 120);                                       // route pattern | LCP/CLS/INP/FCP/TTFB
                $t->string('method', 8)->nullable();
                $t->unsignedSmallInteger('status')->nullable();
                $t->double('value');                                           // ms (CLS unitless)
                $t->unsignedInteger('bytes')->nullable();
                $t->string('app', 12)->nullable();                             // player|shop|admin|api
                $t->string('page', 120)->nullable();
                $t->string('device', 12)->nullable();                          // mobile|desktop
                $t->string('data_mode', 8)->nullable();
                $t->timestamp('created_at')->nullable();
                $t->index(['kind', 'created_at'], 'perf_samples_kind_created_idx');
            });
        }

        // Data-saver / low-end preference saved to the profile (13.1). Nullable = "use the platform default".
        Schema::table('users', function (Blueprint $t) {
            if (! Schema::hasColumn('users', 'data_mode')) {
                $t->string('data_mode', 8)->nullable();                        // auto|saver|high
            }
            if (! Schema::hasColumn('users', 'device_mode')) {
                $t->string('device_mode', 8)->nullable();                      // auto|lite|full
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            foreach (['data_mode', 'device_mode'] as $c) {
                if (Schema::hasColumn('users', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
        Schema::dropIfExists('perf_samples');
        Schema::dropIfExists('storage_jobs');
        Schema::dropIfExists('media_failures');
        Schema::dropIfExists('media_assets');
    }
};
