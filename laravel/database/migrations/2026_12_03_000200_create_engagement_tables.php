<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('engagement_missions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('title');
            $table->string('description')->default('');
            $table->decimal('reward_bac', 20, 2)->default(0);
            $table->unsignedInteger('target')->default(1);
            $table->string('kind')->default('generic');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('user_engagement_progress', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('mission_id');
            $table->unsignedInteger('progress')->default(0);
            $table->string('status')->default('in_progress'); // in_progress | ready | claimed
            $table->timestamps();
            $table->unique(['user_id', 'mission_id']);
        });

        Schema::create('engagement_badges', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('title');
            $table->string('description')->default('');
            $table->unsignedInteger('threshold')->default(1);
            $table->string('icon')->default('');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('user_engagement_badges', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('badge_id');
            $table->timestamp('unlocked_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'badge_id']);
        });

        Schema::create('engagement_claim_offers', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('title');
            $table->string('description')->default('');
            $table->decimal('bac_amount', 20, 2)->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('max_claims')->nullable();
            $table->unsignedInteger('claimed_count')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('user_claim_offers', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('offer_id');
            $table->timestamp('claimed_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'offer_id']);
        });

        Schema::create('engagement_squads', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('invite_code')->unique();
            $table->unsignedBigInteger('owner_id');
            $table->unsignedInteger('win_count')->default(0);
            $table->timestamps();
        });

        Schema::create('user_engagement_squads', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('squad_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
            $table->unique('user_id');
        });

        Schema::create('squad_chat_messages', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('squad_id')->index();
            $table->unsignedBigInteger('user_id');
            $table->string('username')->nullable();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('user_engagement_state', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->unique();
            $table->unsignedInteger('level')->default(1);
            $table->unsignedInteger('xp')->default(0);
            $table->unsignedInteger('streak')->default(0);
            $table->unsignedInteger('longest_streak')->default(0);
            $table->unsignedInteger('season_xp')->default(0);
            $table->unsignedInteger('season_tier')->default(0);
            $table->timestamp('last_spin_at')->nullable();
            $table->timestamp('last_streak_claim_at')->nullable();
            $table->timestamp('last_weekly_claim_at')->nullable();
            $table->json('welcome_claims')->nullable();
            $table->json('season_claims')->nullable();
            $table->json('share_claims')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'user_engagement_state', 'squad_chat_messages', 'user_engagement_squads', 'engagement_squads',
            'user_claim_offers', 'engagement_claim_offers', 'user_engagement_badges', 'engagement_badges',
            'user_engagement_progress', 'engagement_missions',
        ] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
