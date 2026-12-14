<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Module 18 — support tickets (lifecycle + SLA), messages (public + internal notes), immutable event history,
// private attachments (sniffed / hashed / re-encoded) and staff canned replies. Portable MySQL + Postgres.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('number', 24)->nullable()->unique('sup_tickets_number_uq');
            $table->unsignedBigInteger('user_id');
            $table->string('category', 40)->default('technical');
            $table->string('subject', 200);
            $table->string('priority', 16)->default('normal'); // low|normal|high|urgent
            $table->string('status', 24)->default('new');      // new|open|assigned|in_progress|waiting_user|escalated|resolved|closed|reopened
            $table->unsignedBigInteger('assignee_id')->nullable();
            $table->json('tags')->nullable();
            $table->string('linked_type', 32)->nullable();     // match|transaction|deposit|withdrawal|order|dispute|...
            $table->string('linked_id', 64)->nullable();
            $table->unsignedBigInteger('conversation_id')->nullable(); // wrapped live-chat conversation (APK bridge)
            $table->unsignedBigInteger('dispute_id')->nullable();
            $table->unsignedBigInteger('merged_into_id')->nullable();
            $table->string('channel', 16)->default('web');     // web|apk|chat|staff
            $table->timestamp('sla_due_at')->nullable();       // first-response target
            $table->timestamp('resolution_due_at')->nullable();
            $table->timestamp('sla_breached_at')->nullable();
            $table->timestamp('first_response_at')->nullable();
            $table->timestamp('last_user_reply_at')->nullable();
            $table->timestamp('last_staff_reply_at')->nullable();
            $table->timestamp('user_read_at')->nullable();
            $table->timestamp('escalated_at')->nullable();
            $table->unsignedInteger('escalation_level')->default(0);
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedInteger('reopened_count')->default(0);
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('rating_comment', 1000)->nullable();
            $table->timestamp('rated_at')->nullable();
            $table->boolean('legal_hold')->default(false);
            $table->timestamp('purged_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'status'], 'sup_tickets_user_status_idx');
            $table->index(['status', 'priority'], 'sup_tickets_status_prio_idx');
            $table->index('assignee_id', 'sup_tickets_assignee_idx');
            $table->index(['linked_type', 'linked_id'], 'sup_tickets_linked_idx');
            $table->index('sla_due_at', 'sup_tickets_sla_idx');
            $table->index('conversation_id', 'sup_tickets_conv_idx');
        });

        Schema::create('support_ticket_messages', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('ticket_id');
            $table->unsignedBigInteger('author_id')->nullable(); // null = system
            $table->string('author_type', 12)->default('user'); // user|staff|system
            $table->boolean('is_internal')->default(false);     // staff-only note, never serialized for users
            $table->text('body')->nullable();                    // sanitized plain text
            $table->json('attachments')->nullable();             // [attachment ids]
            $table->unsignedBigInteger('source_chat_message_id')->nullable(); // mirrored from/to support_messages
            $table->unsignedBigInteger('canned_reply_id')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();

            $table->index(['ticket_id', 'id'], 'sup_msgs_ticket_idx');
            $table->index('source_chat_message_id', 'sup_msgs_chat_idx');
        });

        Schema::create('support_ticket_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('ticket_id');
            $table->string('type', 32);                // created|status|assigned|priority|tags|escalated|reopened|rated|merged|legal_hold|sla_breach|linked|purged
            $table->string('from_value', 64)->nullable();
            $table->string('to_value', 64)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_type', 12)->default('system'); // user|staff|system
            $table->string('reason', 500)->nullable();
            $table->boolean('is_internal')->default(false);
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['ticket_id', 'id'], 'sup_events_ticket_idx');
        });

        Schema::create('support_attachments', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('uploader_id');
            $table->string('owner_type', 16)->nullable();  // ticket|dispute (null = uploaded, not yet attached)
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->unsignedBigInteger('message_id')->nullable();
            $table->string('purpose', 16)->default('ticket'); // ticket|dispute
            $table->string('disk', 16)->default('local');
            $table->string('path', 255)->nullable();        // private storage path (never public)
            $table->string('original_name', 120)->nullable();
            $table->string('mime', 80);
            $table->unsignedBigInteger('size');
            $table->string('sha256', 64);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('scan_status', 16)->default('clean'); // clean|rejected|purged
            $table->string('scan_note', 255)->nullable();
            $table->boolean('is_internal')->default(false);
            $table->boolean('is_demo')->default(false);
            $table->timestamp('purged_at')->nullable();
            $table->timestamps();

            $table->index(['owner_type', 'owner_id'], 'sup_att_owner_idx');
            $table->index('uploader_id', 'sup_att_uploader_idx');
            $table->index('sha256', 'sup_att_sha_idx');
        });

        Schema::create('support_canned_replies', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('title', 120);
            $table->string('category', 40)->nullable();
            $table->string('locale', 8)->default('en');
            $table->text('body');
            $table->string('shortcut', 40)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('use_count')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_canned_replies');
        Schema::dropIfExists('support_attachments');
        Schema::dropIfExists('support_ticket_events');
        Schema::dropIfExists('support_ticket_messages');
        Schema::dropIfExists('support_tickets');
    }
};
