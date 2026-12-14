<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Module 01 — room release override, rules override, end/publish timestamps, series/round (bracket) on matches;
// team number + confirmed game identity snapshot on participants; proof/dispute link columns on disputes.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            $table->integer('room_release_minutes')->nullable();
            $table->json('rules_override')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('results_published_at')->nullable();
            $table->string('series_key', 64)->nullable();
            $table->unsignedInteger('round_no')->nullable();
            $table->string('round_label', 60)->nullable();
            $table->index('series_key', 'matches_series_key_idx');
        });

        Schema::table('match_participants', function (Blueprint $table) {
            $table->unsignedInteger('team_no')->nullable();
            $table->unsignedBigInteger('identity_id')->nullable();
            $table->string('game_uid', 64)->nullable();
            $table->string('game_ign', 64)->nullable();
            $table->timestamp('identity_confirmed_at')->nullable();
        });

        Schema::table('disputes', function (Blueprint $table) {
            $table->unsignedBigInteger('proof_id')->nullable();
            $table->string('category', 40)->nullable();
            $table->text('description')->nullable();
            $table->timestamp('deadline_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->index('match_id', 'disputes_match_idx');
        });
    }

    public function down(): void
    {
        Schema::table('disputes', function (Blueprint $table) {
            $table->dropIndex('disputes_match_idx');
            $table->dropColumn(['proof_id', 'category', 'description', 'deadline_at', 'is_demo']);
        });
        Schema::table('match_participants', function (Blueprint $table) {
            $table->dropColumn(['team_no', 'identity_id', 'game_uid', 'game_ign', 'identity_confirmed_at']);
        });
        Schema::table('matches', function (Blueprint $table) {
            $table->dropIndex('matches_series_key_idx');
            $table->dropColumn(['room_release_minutes', 'rules_override', 'ended_at', 'results_published_at', 'series_key', 'round_no', 'round_label']);
        });
    }
};
