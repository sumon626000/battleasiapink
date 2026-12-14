<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module 03 — Missions & Rewards. Upgrades the existing engagement mission tables (additive columns) and adds
 * claims (with review/hold), reward grants (budget + history), budget counters, user coupons and user tickets.
 * Portable MySQL 8 + Postgres. Explicit short index names.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('engagement_missions', function (Blueprint $t) {
            if (! Schema::hasColumn('engagement_missions', 'category')) {
                $t->string('category', 20)->default('milestone');          // daily | weekly | milestone
                $t->string('goal_type', 40)->default('matches_joined');
                $t->json('goal_params')->nullable();                        // {gameId?, minEntryFee?}
                $t->json('rewards')->nullable();                            // [{type, amount, ...}]
                $t->boolean('repeatable')->default(false);                  // can complete N times per period
                $t->unsignedInteger('daily_claim_limit')->default(0);       // 0 = no extra limit
                $t->unsignedInteger('lifetime_claim_limit')->default(0);    // 0 = unlimited
                $t->unsignedInteger('cooldown_minutes')->default(0);
                $t->json('conditions')->nullable();                         // {verified:[email,phone,identity,kyc], minAccountAgeDays, minLevel}
                $t->timestamp('starts_at')->nullable();
                $t->timestamp('ends_at')->nullable();
                $t->timestamp('paused_at')->nullable();
                $t->string('pause_reason', 200)->nullable();
                $t->integer('sort_order')->default(0);
                $t->string('icon', 40)->nullable();
                $t->boolean('is_demo')->default(false);
            }
        });
        // Legacy kinds -> goal types (existing live missions keep working as lifetime milestones).
        DB::table('engagement_missions')->where('kind', 'play')->update(['goal_type' => 'matches_joined']);
        DB::table('engagement_missions')->where('kind', 'kills')->update(['goal_type' => 'kills']);
        DB::table('engagement_missions')->where('kind', 'win')->update(['goal_type' => 'wins']);
        DB::table('engagement_missions')->where('kind', 'refer')->update(['goal_type' => 'referrals']);

        Schema::table('user_engagement_progress', function (Blueprint $t) {
            if (! Schema::hasColumn('user_engagement_progress', 'period_key')) {
                $t->string('period_key', 20)->default('all');
                $t->unsignedInteger('claims_count')->default(0);
                $t->timestamp('completed_at')->nullable();
                $t->timestamp('last_claimed_at')->nullable();
                $t->boolean('notified')->default(false);
                $t->boolean('is_demo')->default(false);
            }
        });
        if (! Schema::hasIndex('user_engagement_progress', 'uep_user_mission_period_uq')) {
            Schema::table('user_engagement_progress', fn (Blueprint $t) => $t->unique(['user_id', 'mission_id', 'period_key'], 'uep_user_mission_period_uq'));
        }
        if (Schema::hasIndex('user_engagement_progress', 'user_engagement_progress_user_id_mission_id_unique')) {
            Schema::table('user_engagement_progress', fn (Blueprint $t) => $t->dropUnique('user_engagement_progress_user_id_mission_id_unique'));
        }

        if (! Schema::hasTable('mission_claims')) {
            Schema::create('mission_claims', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('user_id');
                $t->unsignedBigInteger('mission_id');
                $t->unsignedBigInteger('progress_id')->nullable();
                $t->string('period_key', 20);
                $t->unsignedInteger('seq')->default(1);                    // nth claim of this mission in this period
                $t->string('status', 20)->default('credited');             // credited | held | rejected
                $t->json('rewards')->nullable();                            // snapshot of what is / would be paid
                $t->json('granted')->nullable();                            // what was actually credited
                $t->string('idempotency_key', 120)->nullable();
                $t->string('ip', 64)->nullable();
                $t->string('device_hash', 64)->nullable();
                $t->json('risk_flags')->nullable();
                $t->string('hold_reason', 255)->nullable();
                $t->unsignedBigInteger('fraud_hold_id')->nullable();
                $t->unsignedBigInteger('reviewed_by')->nullable();
                $t->timestamp('reviewed_at')->nullable();
                $t->string('review_reason', 255)->nullable();
                $t->timestamp('credited_at')->nullable();
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->unique(['user_id', 'mission_id', 'period_key', 'seq'], 'mclaims_user_mission_seq_uq');
                $t->unique(['idempotency_key'], 'mclaims_idem_uq');
                $t->index(['status', 'created_at'], 'mclaims_status_created_idx');
                $t->index(['user_id', 'created_at'], 'mclaims_user_created_idx');
                $t->index(['ip', 'created_at'], 'mclaims_ip_created_idx');
                $t->index(['device_hash', 'created_at'], 'mclaims_device_created_idx');
            });
        }

        if (! Schema::hasTable('engagement_reward_grants')) {
            Schema::create('engagement_reward_grants', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('user_id');
                $t->string('source', 20);                                   // mission | spin | admin
                $t->string('source_ref', 64)->nullable();                   // mission_claims.id / spin_results.id
                $t->string('reward_type', 20);                              // xp | bac | badge | coupon | ticket | spin
                $t->decimal('amount', 20, 2)->default(0);
                $t->string('label', 120)->nullable();
                $t->string('ref', 64)->nullable();                          // ledger id / coupon id / ticket id / badge id / xp event id
                $t->string('idempotency_key', 150)->nullable();
                $t->json('meta')->nullable();
                $t->boolean('is_demo')->default(false);
                $t->timestamp('created_at')->nullable();
                $t->unique(['idempotency_key'], 'egrants_idem_uq');
                $t->index(['user_id', 'created_at'], 'egrants_user_created_idx');
                $t->index(['source', 'reward_type', 'created_at'], 'egrants_src_type_created_idx');
            });
        }

        if (! Schema::hasTable('reward_budget_counters')) {
            Schema::create('reward_budget_counters', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->string('scope', 20);                                    // missions | spin
                $t->string('reward_type', 20);
                $t->string('period_key', 20);                               // d:YYYY-MM-DD | w:YYYY-MM-DD
                $t->decimal('used', 20, 2)->default(0);
                $t->timestamps();
                $t->unique(['scope', 'reward_type', 'period_key'], 'rbudget_scope_type_period_uq');
            });
        }

        if (! Schema::hasTable('user_coupons')) {
            Schema::create('user_coupons', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('user_id');
                $t->string('code', 40);
                $t->string('type', 20)->default('percent');                 // percent | fixed
                $t->decimal('value', 20, 2)->default(0);
                $t->decimal('min_spend', 20, 2)->default(0);
                $t->string('scope', 20)->default('shop');                   // shop | wallet
                $t->string('title', 120)->nullable();
                $t->string('source', 20)->default('mission');               // mission | spin | admin
                $t->string('source_ref', 64)->nullable();
                $t->string('status', 20)->default('active');                // active | used | expired | revoked
                $t->timestamp('expires_at')->nullable();
                $t->timestamp('used_at')->nullable();
                $t->string('used_ref', 64)->nullable();
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->unique(['code'], 'user_coupons_code_uq');
                $t->index(['user_id', 'status'], 'user_coupons_user_status_idx');
            });
        }

        if (! Schema::hasTable('user_tickets')) {
            Schema::create('user_tickets', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('user_id');
                $t->string('code', 40);
                $t->string('title', 120)->nullable();
                $t->unsignedBigInteger('game_id')->nullable();              // null = any game
                $t->decimal('max_entry_fee', 20, 2)->default(0);            // covers matches with entry_fee <= this
                $t->string('source', 20)->default('mission');
                $t->string('source_ref', 64)->nullable();
                $t->string('status', 20)->default('available');             // available | used | expired | revoked
                $t->timestamp('expires_at')->nullable();
                $t->timestamp('used_at')->nullable();
                $t->unsignedBigInteger('used_match_id')->nullable();
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->unique(['code'], 'user_tickets_code_uq');
                $t->index(['user_id', 'status'], 'user_tickets_user_status_idx');
            });
        }
    }

    public function down(): void
    {
        foreach (['user_tickets', 'user_coupons', 'reward_budget_counters', 'engagement_reward_grants', 'mission_claims'] as $t) {
            Schema::dropIfExists($t);
        }
        // Column additions on engagement_missions / user_engagement_progress are left in place (additive, harmless).
    }
};
