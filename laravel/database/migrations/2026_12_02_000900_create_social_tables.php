<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feed_categories', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('slug')->nullable();
            $table->string('icon')->nullable();
            $table->timestamps();
        });

        Schema::create('feeds', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('author_id')->index();
            $table->string('author_name')->nullable();
            $table->string('author_avatar')->nullable();
            $table->unsignedBigInteger('category_id')->nullable()->index();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->string('cover_url')->nullable();
            $table->string('post_type')->default('text');
            $table->json('media_urls')->nullable();
            $table->json('hashtags')->nullable();
            $table->string('visibility')->default('public');
            $table->string('status')->default('published');
            $table->boolean('premium_only')->default(false);
            $table->unsignedInteger('total_views')->default(0);
            $table->unsignedInteger('total_shares')->default(0);
            $table->unsignedInteger('total_comments')->default(0);
            $table->unsignedInteger('total_likes')->default(0);
            $table->string('game_tag')->nullable();
            $table->timestamp('pinned_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'visibility']);
        });

        Schema::create('feed_comments', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('feed_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->text('body');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->unsignedInteger('likes')->default(0);
            $table->timestamps();
        });

        Schema::create('feed_likes', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('feed_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
            $table->unique(['feed_id', 'user_id']);
        });

        Schema::create('saved_posts', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('feed_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
            $table->unique(['feed_id', 'user_id']);
        });

        Schema::create('stories', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->index();
            $table->string('media_type')->default('image');
            $table->string('media_url')->nullable();
            $table->string('caption')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('total_views')->default(0);
            $table->json('viewers')->nullable();
            $table->timestamps();
        });

        Schema::create('reels', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->index();
            $table->string('video_url')->nullable();
            $table->string('caption')->nullable();
            $table->string('music_title')->nullable();
            $table->unsignedInteger('total_views')->default(0);
            $table->unsignedInteger('total_likes')->default(0);
            $table->unsignedInteger('total_comments')->default(0);
            $table->string('status')->default('published');
            $table->timestamps();
        });

        Schema::create('direct_conversations', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('participant_a')->index();
            $table->unsignedBigInteger('participant_b')->index();
            $table->timestamp('last_message_at')->nullable();
            $table->string('last_message_preview')->nullable();
            $table->unsignedBigInteger('initiated_by')->nullable();
            $table->string('request_status')->default('accepted');
            $table->timestamps();
        });

        Schema::create('direct_messages', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('conversation_id')->index();
            $table->unsignedBigInteger('sender_id');
            $table->text('body')->nullable();
            $table->json('attachments')->nullable();
            $table->json('read_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'direct_messages', 'direct_conversations', 'reels', 'stories',
            'saved_posts', 'feed_likes', 'feed_comments', 'feeds', 'feed_categories',
        ] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
