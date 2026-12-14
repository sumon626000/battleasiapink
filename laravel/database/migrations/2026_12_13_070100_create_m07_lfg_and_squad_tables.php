<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 07 — Squad Finder (LFG) + persistent squads.
 *
 * Decision: persistent squads EXTEND the existing engagement squad model (`engagement_squads`,
 * `user_engagement_squads`, `squad_chat_messages`) so there is only ONE squad concept in the product
 * (the Earn "Squad" tab, the Flutter app and the new squad pages all read the same rows).
 * Existing columns are untouched; everything below is additive. Portable MySQL + Postgres.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('engagement_squads', function (Blueprint $table) {
            $table->string('tag', 8)->nullable();
            $table->string('game_key', 20)->nullable();
            $table->string('mode', 10)->default('squad');           // duo | squad
            $table->string('logo', 255)->nullable();
            $table->string('description', 300)->nullable();
            $table->boolean('recruiting')->default(false);
            $table->string('privacy', 10)->default('private');      // public (listed) | private (invite only)
            $table->unsignedSmallInteger('max_size')->nullable();   // null = settings default for the mode
            $table->string('region', 20)->nullable();
            $table->string('language', 10)->nullable();
            $table->string('status', 16)->default('active');        // active | disbanded
            $table->timestamp('disbanded_at')->nullable();
            $table->string('disband_reason', 300)->nullable();
            $table->unsignedBigInteger('disbanded_by')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->index(['status', 'privacy', 'game_key'], 'eng_squads_status_privacy_game_idx');
        });

        Schema::table('user_engagement_squads', function (Blueprint $table) {
            $table->string('role', 12)->default('member');          // captain | member
            $table->string('game_role', 30)->nullable();            // IGL, Fragger, ...
            $table->boolean('is_demo')->default(false);
            $table->index('squad_id', 'user_eng_squads_squad_idx');
        });

        Schema::create('lfg_posts', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('squad_id')->nullable();
            $table->string('game_key', 20);
            $table->string('mode', 10);                             // solo | duo | squad
            $table->json('roles_needed')->nullable();
            $table->unsignedSmallInteger('level_min')->nullable();
            $table->unsignedSmallInteger('level_max')->nullable();
            $table->string('region', 20)->nullable();
            $table->string('language', 10)->nullable();
            $table->timestamp('play_at')->nullable();               // null = now
            $table->boolean('voice_chat')->default(false);
            $table->string('note', 500)->nullable();
            $table->unsignedSmallInteger('slots')->default(1);
            $table->unsignedSmallInteger('slots_filled')->default(0);
            $table->string('status', 12)->default('open');          // open | filled | closed | expired | removed
            $table->timestamp('expires_at');
            $table->timestamp('expiring_notified_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('removed_reason', 300)->nullable();
            $table->unsignedBigInteger('removed_by')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['status', 'game_key', 'expires_at'], 'lfg_posts_status_game_exp_idx');
            $table->index(['user_id', 'created_at'], 'lfg_posts_user_created_idx');
            $table->index('squad_id', 'lfg_posts_squad_idx');
        });

        Schema::create('lfg_applications', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('post_id')->nullable();      // application to an LFG post …
            $table->unsignedBigInteger('squad_id')->nullable();     // … and/or a join request to a squad
            $table->unsignedBigInteger('applicant_id');
            $table->string('role', 30)->nullable();
            $table->string('message', 300)->nullable();
            $table->string('status', 12)->default('pending');       // pending | accepted | declined | withdrawn | cancelled
            $table->string('status_reason', 120)->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['post_id', 'status'], 'lfg_apps_post_status_idx');
            $table->index(['squad_id', 'status'], 'lfg_apps_squad_status_idx');
            $table->index(['applicant_id', 'status'], 'lfg_apps_applicant_status_idx');
        });

        Schema::create('squad_invites', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('squad_id');
            $table->unsignedBigInteger('inviter_id');
            $table->unsignedBigInteger('invitee_id')->nullable();   // direct (username) invite; null = link invite
            $table->string('kind', 8)->default('direct');           // direct | link
            $table->string('status', 12)->default('pending');       // pending | accepted | declined | revoked | expired
            $table->timestamp('expires_at');
            $table->unsignedInteger('uses')->default(0);
            $table->unsignedInteger('max_uses')->default(1);
            $table->timestamp('responded_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['squad_id', 'status'], 'squad_invites_squad_status_idx');
            $table->index(['invitee_id', 'status'], 'squad_invites_invitee_status_idx');
        });

        Schema::create('squad_matches', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('squad_id');
            $table->unsignedBigInteger('match_id');
            $table->integer('placement')->nullable();
            $table->boolean('won')->default(false);
            $table->json('member_ids')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique(['squad_id', 'match_id'], 'squad_matches_squad_match_uq');
            $table->index('match_id', 'squad_matches_match_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('squad_matches');
        Schema::dropIfExists('squad_invites');
        Schema::dropIfExists('lfg_applications');
        Schema::dropIfExists('lfg_posts');
        Schema::table('user_engagement_squads', function (Blueprint $table) {
            $table->dropIndex('user_eng_squads_squad_idx');
            $table->dropColumn(['role', 'game_role', 'is_demo']);
        });
        Schema::table('engagement_squads', function (Blueprint $table) {
            $table->dropIndex('eng_squads_status_privacy_game_idx');
            $table->dropColumn(['tag', 'game_key', 'mode', 'logo', 'description', 'recruiting', 'privacy', 'max_size', 'region',
                'language', 'status', 'disbanded_at', 'disband_reason', 'disbanded_by', 'is_demo']);
        });
    }
};
