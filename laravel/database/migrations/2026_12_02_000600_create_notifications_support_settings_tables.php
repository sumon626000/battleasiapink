<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('title')->nullable();
            $table->text('message')->nullable();
            $table->string('subject')->nullable();
            $table->string('category')->nullable();
            $table->string('type')->nullable();
            $table->string('avatar_url')->nullable();
            $table->boolean('premium_only')->default(false);
            $table->string('target')->default('all'); // all | selected | premium
            $table->unsignedBigInteger('recipient_id')->nullable()->index();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('entity_type')->nullable();
            $table->string('entity_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['target']);
        });

        Schema::create('notification_reads', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('notification_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['notification_id', 'user_id']);
        });

        Schema::create('support_conversations', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->index();
            $table->string('subject')->nullable();
            $table->string('category')->nullable();
            $table->string('status')->default('open'); // open | closed | pending
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('user_read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('support_messages', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('conversation_id')->index();
            $table->unsignedBigInteger('sender_id')->nullable();
            $table->boolean('is_staff')->default(false);
            $table->text('body')->nullable();
            $table->json('attachments')->nullable();
            $table->timestamps();
        });

        Schema::create('device_push_tokens', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->index();
            $table->string('platform'); // web | android
            $table->string('token', 512);
            $table->timestamps();
            $table->unique(['user_id', 'platform', 'token']);
        });

        Schema::create('app_settings', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('key')->default('global')->unique();
            $table->json('data')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('notification_reads');
        Schema::dropIfExists('support_conversations');
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('device_push_tokens');
        Schema::dropIfExists('app_settings');
    }
};
