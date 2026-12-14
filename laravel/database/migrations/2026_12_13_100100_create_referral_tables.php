<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 10 — Advanced Referral & Ambassador System.
 * Additive only: users.referral_code / users.referred_by and referral_histories (deposit commission) are kept as-is.
 * Portable MySQL + Postgres (no pg-only types, explicit short index names).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Extra codes per user: custom (vanity, admin-approved), ambassador codes. The primary code stays in users.referral_code.
        Schema::create('referral_codes', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->string('code', 40);
            $table->string('code_lc', 40); // lower-case copy for case-insensitive unique lookups
            $table->string('kind', 20)->default('custom'); // custom|ambassador
            $table->string('status', 20)->default('pending'); // pending|active|rejected|disabled
            $table->timestamp('expires_at')->nullable();
            $table->unsignedBigInteger('ambassador_id')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_reason', 255)->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique('code_lc', 'ref_codes_code_uq');
            $table->index(['user_id', 'status'], 'ref_codes_user_idx');
        });

        Schema::create('referral_campaigns', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name', 120);
            $table->string('slug', 60);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('draft'); // draft|active|paused|archived
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->json('audience')->nullable(); // {countries[], games[], minReferrerLevel, ambassadorOnly, codes[]}
            $table->integer('priority')->default(0);
            $table->json('inviter_rewards')->nullable(); // null = module defaults
            $table->json('invitee_rewards')->nullable();
            $table->unsignedInteger('qualify_matches')->nullable(); // null = module default
            $table->json('milestones')->nullable();
            $table->string('leaderboard_period', 20)->default('monthly');
            $table->string('visibility', 20)->default('public'); // public|hidden|ambassador
            $table->string('banner_text', 255)->nullable();
            $table->decimal('budget_total', 20, 2)->default(0); // 0 = unlimited
            $table->decimal('budget_used', 20, 2)->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique('slug', 'ref_campaigns_slug_uq');
            $table->index(['status', 'priority'], 'ref_campaigns_status_idx');
        });

        Schema::create('ambassador_applications', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->string('channel_type', 20); // youtube|facebook|tiktok|twitch|instagram|discord|other
            $table->string('channel_url', 255);
            $table->unsignedInteger('audience_size')->default(0);
            $table->json('games')->nullable();
            $table->string('country', 2)->nullable();
            $table->text('message')->nullable();
            $table->string('status', 20)->default('pending'); // pending|approved|rejected|withdrawn
            $table->string('review_reason', 255)->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['user_id', 'status'], 'amb_apps_user_idx');
            $table->index('status', 'amb_apps_status_idx');
        });

        Schema::create('ambassadors', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('application_id')->nullable();
            $table->string('code', 40);
            $table->string('status', 20)->default('active'); // active|paused|revoked
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->decimal('budget_total', 20, 2)->default(0); // 0 = unlimited
            $table->decimal('budget_used', 20, 2)->default(0);
            $table->json('inviter_rewards')->nullable(); // override for the ambassador side
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique('user_id', 'ambassadors_user_uq');
            $table->index('status', 'ambassadors_status_idx');
        });

        // One journey row per referred player (Registration → Verification → Qualified Activity → Review → Credited).
        Schema::create('referral_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('referrer_id');
            $table->unsignedBigInteger('referred_user_id');
            $table->string('code_used', 40)->default('');
            $table->string('source', 20)->default('code'); // code|link|ambassador|deeplink|late|legacy
            $table->unsignedBigInteger('ambassador_id')->nullable();
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->unsignedBigInteger('click_id')->nullable();
            $table->string('stage', 20)->default('registered'); // registered|verified|qualified|review|credited
            $table->string('status', 20)->default('pending'); // pending|held|rejected|reversed|credited|expired
            $table->string('status_reason', 255)->nullable();
            $table->unsignedInteger('risk_score')->default(0);
            $table->unsignedInteger('matches_completed')->default(0);
            $table->unsignedInteger('matches_required')->default(0);
            $table->string('signup_ip_hash', 64)->nullable();
            $table->string('signup_device_hash', 64)->nullable();
            $table->string('country', 8)->nullable();
            $table->string('deep_link', 60)->nullable(); // match/12 | squad/3 | game/1
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('qualified_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('credited_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('next_check_at')->nullable();
            $table->boolean('legacy')->default(false);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique('referred_user_id', 'ref_events_referred_uq');
            $table->index(['referrer_id', 'status'], 'ref_events_referrer_idx');
            $table->index(['status', 'stage'], 'ref_events_status_idx');
            $table->index('qualified_at', 'ref_events_qualified_idx');
            $table->index('campaign_id', 'ref_events_campaign_idx');
            $table->index('ambassador_id', 'ref_events_amb_idx');
            $table->index('created_at', 'ref_events_created_idx');
        });

        // Append-only status history of a journey.
        Schema::create('referral_event_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('event_id');
            $table->string('from_stage', 20)->nullable();
            $table->string('to_stage', 20)->nullable();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->string('reason', 255)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index('event_id', 'ref_event_logs_event_idx');
        });

        Schema::create('referral_rewards', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('event_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->string('side', 20); // inviter|invitee|milestone|squad|ambassador
            $table->string('kind', 20); // bac|xp|badge|coupon|ticket|spin
            $table->decimal('amount', 20, 2)->default(0);
            $table->string('ref', 120)->nullable(); // badge id / coupon template / ticket type
            $table->string('status', 20)->default('pending'); // pending|held|ready|credited|rejected|reversed|unavailable|expired
            $table->string('status_reason', 255)->nullable();
            $table->string('idempotency_key', 120);
            $table->string('claim_method', 10)->default('auto'); // auto|manual
            $table->timestamp('hold_until')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->unsignedBigInteger('ambassador_id')->nullable();
            $table->string('milestone_key', 40)->nullable();
            $table->boolean('requires_dual')->default(false);
            $table->unsignedBigInteger('first_approved_by')->nullable();
            $table->timestamp('first_approved_at')->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->unsignedBigInteger('ledger_entry_id')->nullable();
            $table->unsignedBigInteger('reversal_ledger_entry_id')->nullable();
            $table->timestamp('credited_at')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->json('meta')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique('idempotency_key', 'ref_rewards_idem_uq');
            $table->index(['user_id', 'status'], 'ref_rewards_user_idx');
            $table->index(['status', 'hold_until'], 'ref_rewards_status_idx');
            $table->index('event_id', 'ref_rewards_event_idx');
            $table->index('credited_at', 'ref_rewards_credited_idx');
        });

        // Unique visitors per code per day (ip/ua are stored hashed only).
        Schema::create('referral_clicks', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('referrer_id');
            $table->string('code', 40);
            $table->unsignedBigInteger('ambassador_id')->nullable();
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->string('target', 60)->nullable();
            $table->string('visitor_hash', 64);
            $table->date('day');
            $table->unsignedBigInteger('converted_user_id')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamp('created_at')->nullable();
            $table->unique(['code', 'visitor_hash', 'day'], 'ref_clicks_uniq');
            $table->index(['referrer_id', 'day'], 'ref_clicks_referrer_idx');
            $table->index('day', 'ref_clicks_day_idx');
        });

        Schema::create('referral_risk_flags', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('event_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('referrer_id');
            $table->string('kind', 30);
            $table->unsignedInteger('weight')->default(0);
            $table->json('detail')->nullable();
            $table->string('status', 20)->default('open'); // open|cleared|confirmed
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->string('resolution', 255)->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique(['event_id', 'kind'], 'ref_risk_event_kind_uq');
            $table->index(['status', 'kind'], 'ref_risk_status_idx');
        });

        Schema::create('referral_appeals', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('event_id')->nullable();
            $table->unsignedBigInteger('reward_id')->nullable();
            $table->text('message');
            $table->string('status', 20)->default('open'); // open|accepted|rejected
            $table->text('resolution')->nullable();
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['user_id', 'status'], 'ref_appeals_user_idx');
            $table->index('status', 'ref_appeals_status_idx');
        });

        // Dual approval for large financial changes (budgets, reward config increases).
        Schema::create('referral_change_requests', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('kind', 30); // campaign_budget|ambassador_budget|reward_config
            $table->string('entity_id', 40)->nullable();
            $table->json('before')->nullable();
            $table->json('after');
            $table->decimal('amount', 20, 2)->default(0);
            $table->string('reason', 255);
            $table->string('status', 20)->default('pending'); // pending|approved|rejected|cancelled
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_reason', 255)->nullable();
            $table->timestamps();
            $table->index('status', 'ref_changes_status_idx');
        });
    }

    public function down(): void
    {
        foreach ([
            'referral_change_requests', 'referral_appeals', 'referral_risk_flags', 'referral_clicks', 'referral_rewards',
            'referral_event_logs', 'referral_events', 'ambassadors', 'ambassador_applications', 'referral_campaigns', 'referral_codes',
        ] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
