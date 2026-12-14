<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 20 — Command Center, Analytics & Fraud.
 *  - analytics_daily: nightly/hourly rollup (day x metric x dimension) of real (non-demo) data.
 *  - analytics_user_days: one row per user per active day (presence capture from users.last_seen_at + logins/joins).
 *  - fraud_risk_scores: cached per-user risk score + explanation (recomputed by ba:fraud-score / on demand).
 *  - fraud_cases + fraud_case_events: case management (append-only history).
 * Portable MySQL + Postgres; explicit short index names.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('analytics_daily')) {
            Schema::create('analytics_daily', function (Blueprint $t) {
                $t->id();
                $t->date('day');
                $t->string('metric', 40);
                $t->string('dim', 20)->default('all');
                $t->string('dim_value', 40)->default('');
                $t->decimal('value', 20, 2)->default(0);
                $t->timestamp('computed_at')->nullable();
                $t->unique(['day', 'metric', 'dim', 'dim_value'], 'an_daily_uq');
                $t->index(['metric', 'dim', 'day'], 'an_daily_metric_idx');
            });
        }

        if (! Schema::hasTable('analytics_user_days')) {
            Schema::create('analytics_user_days', function (Blueprint $t) {
                $t->id();
                $t->date('day');
                $t->unsignedBigInteger('user_id');
                $t->string('client', 10)->nullable();
                $t->unique(['day', 'user_id'], 'an_user_days_uq');
                $t->index('user_id', 'an_user_days_user_idx');
            });
        }

        if (! Schema::hasTable('fraud_risk_scores')) {
            Schema::create('fraud_risk_scores', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id');
                $t->unsignedInteger('score')->default(0);
                $t->string('level', 12)->default('none');
                $t->boolean('ip_only')->default(false);
                $t->json('signals')->nullable();
                $t->unsignedInteger('linked_accounts')->default(0);
                $t->boolean('is_demo')->default(false);
                $t->timestamp('computed_at')->nullable();
                $t->unique('user_id', 'fraud_scores_user_uq');
                $t->index(['score'], 'fraud_scores_score_idx');
            });
        }

        if (! Schema::hasTable('fraud_cases')) {
            Schema::create('fraud_cases', function (Blueprint $t) {
                $t->id();
                $t->string('case_number', 20)->nullable();
                $t->unsignedBigInteger('user_id');
                $t->string('status', 20)->default('open'); // open|investigating|actioned|closed|dismissed
                $t->string('severity', 12)->default('medium'); // low|medium|high|critical
                $t->string('title', 160);
                $t->text('summary')->nullable();
                $t->unsignedInteger('risk_score')->default(0);
                $t->json('risk_snapshot')->nullable();
                $t->unsignedBigInteger('opened_by')->nullable();
                $t->unsignedBigInteger('assigned_to')->nullable();
                $t->unsignedBigInteger('closed_by')->nullable();
                $t->timestamp('closed_at')->nullable();
                $t->string('resolution', 500)->nullable();
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->index(['status', 'created_at'], 'fraud_cases_status_idx');
                $t->index('user_id', 'fraud_cases_user_idx');
            });
        }

        if (! Schema::hasTable('fraud_case_events')) {
            Schema::create('fraud_case_events', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('case_id');
                $t->unsignedBigInteger('actor_id')->nullable();
                $t->string('type', 20); // opened|note|action|status|assigned
                $t->string('action', 40)->nullable();
                $t->text('body')->nullable();
                $t->json('meta')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->index(['case_id', 'id'], 'fraud_case_events_case_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fraud_case_events');
        Schema::dropIfExists('fraud_cases');
        Schema::dropIfExists('fraud_risk_scores');
        Schema::dropIfExists('analytics_user_days');
        Schema::dropIfExists('analytics_daily');
    }
};
