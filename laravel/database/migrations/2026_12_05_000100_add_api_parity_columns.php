<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Columns/tables the Node API had that the frontends rely on:
 * - matches.total_kills (TDM kill target sent by the admin match form)
 * - match_chat_messages (match-room chat)
 * - match_reports.target_user_id/detail (player "report" button)
 * - stories.* extras + story_highlights (story react / poll / highlight)
 * - direct_messages.reactions (DM react)
 * - user_engagement_state.referral_claims (referral milestone claims)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('matches', function (Blueprint $table) {
            $table->unsignedInteger('total_kills')->nullable()->after('map');
        });

        Schema::create('match_chat_messages', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('match_id');
            $table->unsignedBigInteger('user_id');
            $table->string('username', 40)->default('Player');
            $table->string('message', 500);
            $table->timestamps();
            $table->index(['match_id', 'created_at']);
        });

        Schema::table('match_reports', function (Blueprint $table) {
            $table->unsignedBigInteger('target_user_id')->nullable()->after('reporter_id');
            $table->text('detail')->nullable()->after('reason');
            $table->unique(['match_id', 'reporter_id', 'target_user_id'], 'match_reports_unique_report');
        });

        Schema::table('stories', function (Blueprint $table) {
            $table->string('overlay_text')->default('')->after('caption');
            $table->json('stickers')->nullable()->after('overlay_text');
            $table->json('poll')->nullable()->after('stickers');
            $table->json('reactions')->nullable()->after('viewers');
        });

        Schema::create('story_highlights', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->index();
            $table->string('media_url');
            $table->string('media_type')->default('image');
            $table->string('overlay_text')->default('');
            $table->string('caption')->default('');
            $table->unsignedBigInteger('source_story_id')->nullable();
            $table->timestamps();
        });

        Schema::table('direct_messages', function (Blueprint $table) {
            $table->json('reactions')->nullable()->after('read_by');
        });

        Schema::table('user_engagement_state', function (Blueprint $table) {
            $table->json('referral_claims')->nullable()->after('share_claims');
        });
    }

    public function down(): void
    {
        Schema::table('user_engagement_state', fn (Blueprint $t) => $t->dropColumn('referral_claims'));
        Schema::table('direct_messages', fn (Blueprint $t) => $t->dropColumn('reactions'));
        Schema::dropIfExists('story_highlights');
        Schema::table('stories', fn (Blueprint $t) => $t->dropColumn(['overlay_text', 'stickers', 'poll', 'reactions']));
        Schema::table('match_reports', function (Blueprint $t) {
            $t->dropUnique('match_reports_unique_report');
            $t->dropColumn(['target_user_id', 'detail']);
        });
        Schema::dropIfExists('match_chat_messages');
        Schema::table('matches', fn (Blueprint $t) => $t->dropColumn('total_kills'));
    }
};
