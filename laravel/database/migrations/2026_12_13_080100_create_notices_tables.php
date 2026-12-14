<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 08 — Advanced User Notice System.
 * `notices` = admin-authored banner / modal / inbox notices with targeting, schedule and frequency.
 * `notice_user_states` = per-user seen/read/dismiss state (server-side so it syncs across devices) + the admin read/dismiss log.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notices')) {
            Schema::create('notices', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('title', 160);
                $table->text('body')->nullable();                       // sanitized markdown-lite source
                $table->string('display_mode', 16)->default('modal');   // banner | modal | inbox
                $table->string('type', 16)->default('info');            // info | success | warning | danger | promo
                $table->string('colour', 16)->default('violet');        // colour key (mapped to theme CSS vars)
                $table->string('icon', 32)->nullable();                 // icon key
                $table->string('image_url', 500)->nullable();
                $table->string('action_label', 60)->nullable();
                $table->string('action_url', 500)->nullable();          // internal path or https URL
                $table->string('audience', 16)->default('all');         // all | logged_in | level | tier | game | match
                $table->json('criteria')->nullable();                   // {min_level,max_level,tiers[],game_ids[],match_ids[],recent_days,placements[]}
                $table->timestamp('start_at')->nullable();
                $table->timestamp('expire_at')->nullable();
                $table->integer('priority')->default(0);                // higher shows first
                $table->string('frequency', 20)->default('once');       // once | every_hours | until_dismissed
                $table->unsignedInteger('frequency_hours')->nullable();
                $table->boolean('dismissible')->default(true);
                $table->boolean('active')->default(true);
                $table->boolean('is_demo')->default(false);
                $table->string('legacy_key', 64)->nullable()->unique(); // e.g. site_notice:v3 (migrated legacy popup)
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->index(['active', 'display_mode'], 'notices_active_mode_idx');
                $table->index(['start_at', 'expire_at'], 'notices_schedule_idx');
                $table->index('is_demo');
            });
        }

        if (! Schema::hasTable('notice_user_states')) {
            Schema::create('notice_user_states', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('notice_id');
                $table->unsignedBigInteger('user_id');
                $table->timestamp('seen_at')->nullable();
                $table->timestamp('last_shown_at')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamp('dismissed_at')->nullable();
                $table->unsignedInteger('show_count')->default(0);
                $table->string('last_device', 120)->nullable();
                $table->timestamps();

                $table->unique(['notice_id', 'user_id'], 'notice_user_states_notice_user_uq');
                $table->index(['user_id', 'read_at'], 'notice_user_states_user_read_idx');
                $table->index(['notice_id', 'dismissed_at'], 'notice_user_states_notice_dismiss_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notice_user_states');
        Schema::dropIfExists('notices');
    }
};
