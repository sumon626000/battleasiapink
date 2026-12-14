<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foundation (M00) — unified events / notifications (Module 14 core):
 * templates (+ versions), transactional outbox, per-user preferences.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notification_templates')) {
            Schema::create('notification_templates', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('event', 100);
                $table->string('channel', 20); // email | in_app | push
                $table->string('locale', 10)->default('en');
                $table->string('subject', 255)->nullable();
                $table->text('body')->nullable();
                $table->boolean('enabled')->default(true);
                $table->unsignedInteger('version')->default(1);
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->unique(['event', 'channel', 'locale'], 'notification_templates_event_channel_locale_uq');
            });
        }

        if (! Schema::hasTable('notification_template_versions')) {
            Schema::create('notification_template_versions', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('template_id');
                $table->unsignedInteger('version');
                $table->string('subject', 255)->nullable();
                $table->text('body')->nullable();
                $table->boolean('enabled')->default(true);
                $table->string('reason', 500)->nullable();
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->unique(['template_id', 'version'], 'notification_template_versions_tpl_ver_uq');
            });
        }

        if (! Schema::hasTable('notification_outbox')) {
            Schema::create('notification_outbox', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('event', 100);
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('channel', 20);
                $table->string('locale', 10)->default('en');
                $table->string('category', 30)->nullable();
                $table->boolean('essential')->default(false);
                $table->string('idempotency_key', 150);
                $table->string('to_address', 255)->nullable();
                $table->json('payload')->nullable();
                // queued | sending | sent | failed | suppressed (providers/webhooks may add accepted, delivered, bounced, complained)
                $table->string('status', 20)->default('queued');
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->timestamp('next_attempt_at')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->string('provider_message_id', 255)->nullable();
                $table->unsignedInteger('template_version')->nullable();
                $table->string('subject', 255)->nullable();
                $table->text('last_error')->nullable();
                $table->string('suppressed_reason', 100)->nullable();
                $table->unsignedSmallInteger('resend_count')->default(0);
                $table->timestamps();
                $table->unique(['event', 'user_id', 'channel', 'idempotency_key'], 'notification_outbox_idem_uq');
                $table->index(['status', 'next_attempt_at'], 'notification_outbox_status_next_idx');
                $table->index(['user_id', 'created_at'], 'notification_outbox_user_created_idx');
            });
        }

        if (! Schema::hasTable('notification_preferences')) {
            Schema::create('notification_preferences', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id');
                $table->string('category', 30); // account | wallet | ... | marketing | _global
                $table->string('channel', 20);  // in_app | email | push | _all
                $table->boolean('enabled')->default(true);
                $table->string('digest', 10)->default('instant'); // instant | daily | weekly
                $table->string('quiet_hours_start', 5)->nullable(); // HH:MM (user timezone)
                $table->string('quiet_hours_end', 5)->nullable();
                $table->string('timezone', 64)->nullable();
                $table->string('locale', 10)->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'category', 'channel'], 'notification_preferences_user_cat_chan_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notification_outbox');
        Schema::dropIfExists('notification_template_versions');
        Schema::dropIfExists('notification_templates');
    }
};
