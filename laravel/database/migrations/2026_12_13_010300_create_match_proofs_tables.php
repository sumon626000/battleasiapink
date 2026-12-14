<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Module 01 — result proof (screenshots / videos) with review status + append-only status history.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('match_proofs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('match_id');
            $table->unsignedBigInteger('participant_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->json('files')->nullable(); // [{url, kind: screenshot|video, mime, size, name}]
            $table->text('note')->nullable();
            $table->string('status', 20)->default('pending_review'); // pending_review|verified|rejected|credited
            $table->unsignedBigInteger('reviewer_id')->nullable();
            $table->text('review_note')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('credited_at')->nullable();
            $table->decimal('credited_amount', 20, 2)->nullable();
            $table->unsignedBigInteger('dispute_id')->nullable();
            $table->unsignedInteger('submit_count')->default(1);
            $table->boolean('is_demo')->default(false);
            $table->timestamps();

            $table->unique(['match_id', 'user_id'], 'match_proofs_match_user_unique');
            $table->index(['status', 'created_at'], 'match_proofs_status_idx');
            $table->index('user_id', 'match_proofs_user_idx');
        });

        Schema::create('match_proof_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('proof_id');
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_type', 20)->default('player'); // player|admin|system
            $table->text('note')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('proof_id', 'match_proof_events_proof_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_proof_events');
        Schema::dropIfExists('match_proofs');
    }
};
