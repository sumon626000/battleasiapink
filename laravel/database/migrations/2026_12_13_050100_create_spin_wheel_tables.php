<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module 05 — Spin Wheel upgrade: admin segments (weighted), per-user spin queue, results (reward audit) and
 * popup/snooze state. Portable MySQL 8 + Postgres.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('spin_segments')) {
            Schema::create('spin_segments', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->string('label', 60);
                $t->string('color', 40)->default('violet');                 // theme token (violet|gold|...) or #hex
                $t->string('reward_type', 20)->default('bac');              // bac | xp | coupon | ticket | spin | badge | none
                $t->decimal('reward_amount', 20, 2)->default(0);
                $t->json('reward_meta')->nullable();                        // coupon {type,value,days} / ticket {maxEntryFee,gameId,days} / badge {badgeId}
                $t->unsignedInteger('weight')->default(1);
                $t->boolean('active')->default(true);
                $t->integer('sort_order')->default(0);
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->index(['active', 'sort_order'], 'spin_segments_active_sort_idx');
            });
            // Default wheel = the previous hard-coded prizes (2/5/10/20 BAC) + a few non-BAC rewards.
            $now = now();
            $rows = [
                ['label' => '2 BAC', 'color' => 'violet', 'reward_type' => 'bac', 'reward_amount' => 2, 'weight' => 35],
                ['label' => '+20 XP', 'color' => 'gold', 'reward_type' => 'xp', 'reward_amount' => 20, 'weight' => 25],
                ['label' => '5 BAC', 'color' => 'violet-deep', 'reward_type' => 'bac', 'reward_amount' => 5, 'weight' => 20],
                ['label' => 'Try again', 'color' => 'lavender', 'reward_type' => 'none', 'reward_amount' => 0, 'weight' => 10],
                ['label' => '10 BAC', 'color' => 'violet', 'reward_type' => 'bac', 'reward_amount' => 10, 'weight' => 6],
                ['label' => 'Free spin', 'color' => 'gold', 'reward_type' => 'spin', 'reward_amount' => 1, 'weight' => 3],
                ['label' => '20 BAC', 'color' => 'violet-deep', 'reward_type' => 'bac', 'reward_amount' => 20, 'weight' => 1],
            ];
            foreach ($rows as $i => $r) {
                DB::table('spin_segments')->insert($r + ['active' => true, 'sort_order' => $i + 1, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        if (! Schema::hasTable('user_spin_queue')) {
            Schema::create('user_spin_queue', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('user_id');
                $t->string('source', 20)->default('interval');              // interval | mission | spin | admin
                $t->string('source_ref', 64)->nullable();
                $t->timestamp('granted_at');
                $t->timestamp('expires_at')->nullable();
                $t->string('status', 20)->default('queued');                // queued | used | expired
                $t->timestamp('used_at')->nullable();
                $t->unsignedBigInteger('result_id')->nullable();
                $t->string('idempotency_key', 150)->nullable();
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->unique(['idempotency_key'], 'spin_queue_idem_uq');
                $t->index(['user_id', 'status', 'granted_at'], 'spin_queue_user_status_idx');
            });
        }

        if (! Schema::hasTable('spin_results')) {
            Schema::create('spin_results', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('user_id');
                $t->unsignedBigInteger('queue_id');
                $t->unsignedBigInteger('segment_id')->nullable();
                $t->unsignedInteger('segment_index')->default(0);
                $t->json('segment')->nullable();                            // snapshot {label,color,rewardType,amount,weight}
                $t->json('wheel')->nullable();                              // segment ids in wheel order at spin time
                $t->string('reward_type', 20);
                $t->decimal('reward_amount', 20, 2)->default(0);
                $t->string('reward_label', 120)->nullable();
                $t->string('reward_ref', 64)->nullable();
                $t->string('idempotency_key', 120)->nullable();
                $t->string('ip', 64)->nullable();
                $t->string('device_hash', 64)->nullable();
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->unique(['queue_id'], 'spin_results_queue_uq');
                $t->unique(['idempotency_key'], 'spin_results_idem_uq');
                $t->index(['user_id', 'created_at'], 'spin_results_user_created_idx');
                $t->index(['created_at'], 'spin_results_created_idx');
            });
        }

        if (! Schema::hasTable('user_spin_state')) {
            Schema::create('user_spin_state', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('user_id');
                $t->timestamp('last_grant_at')->nullable();
                $t->timestamp('snoozed_until')->nullable();
                $t->timestamp('popup_dismissed_at')->nullable();
                $t->timestamp('legacy_imported_at')->nullable();
                $t->timestamps();
                $t->unique(['user_id'], 'user_spin_state_user_uq');
            });
        }
    }

    public function down(): void
    {
        foreach (['user_spin_state', 'spin_results', 'user_spin_queue', 'spin_segments'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
