<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Module 18 — full dispute desk on top of the minimal M01 `disputes` table (existing columns untouched):
// case number, generic link (linked_type/id), reviewer, deadlines, decision, appeal, legal hold.
// `dispute_events` = append-only decision/status history. `dispute_outcomes` = financial / result-correction
// actions executed through the ledger, unique per (dispute, action, round) so a refund can never run twice.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('disputes', function (Blueprint $table) {
            $table->string('case_number', 24)->nullable();
            $table->string('linked_type', 32)->nullable();
            $table->string('linked_id', 64)->nullable();
            $table->unsignedBigInteger('ticket_id')->nullable();
            $table->string('priority', 16)->default('normal');
            $table->unsignedBigInteger('reviewer_id')->nullable();
            $table->timestamp('decision_due_at')->nullable();
            $table->string('decision', 16)->nullable();          // upheld|partial|rejected
            $table->text('decision_reason')->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->string('appeal_status', 16)->nullable();     // pending|upheld|denied
            $table->text('appeal_reason')->nullable();
            $table->timestamp('appealed_at')->nullable();
            $table->timestamp('appeal_deadline_at')->nullable();
            $table->unsignedBigInteger('appeal_reviewer_id')->nullable();
            $table->text('appeal_decision_reason')->nullable();
            $table->timestamp('appeal_decided_at')->nullable();
            $table->string('outcome_action', 24)->nullable();    // none|refund|result_correction|compensation
            $table->string('outcome_status', 16)->nullable();    // pending|executed|failed|not_required
            $table->string('outcome_ref', 64)->nullable();       // ledger entry id of the executed action
            $table->boolean('legal_hold')->default(false);
            $table->timestamp('closed_at')->nullable();
            $table->index(['linked_type', 'linked_id'], 'disputes_linked_idx');
            $table->index(['status', 'reviewer_id'], 'disputes_status_reviewer_idx');
            $table->index('ticket_id', 'disputes_ticket_idx');
        });

        // Backfill existing (M01) rows: case number + generic link.
        foreach (DB::table('disputes')->whereNull('case_number')->get(['id', 'match_id']) as $d) {
            DB::table('disputes')->where('id', $d->id)->update([
                'case_number' => 'D-'.$d->id,
                'linked_type' => $d->match_id ? 'match' : null,
                'linked_id' => $d->match_id ? (string) $d->match_id : null,
            ]);
        }

        Schema::create('dispute_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('dispute_id');
            $table->string('type', 32);   // opened|status|assigned|evidence|note|decision|appeal|appeal_decision|outcome|legal_hold|deadline
            $table->string('from_value', 64)->nullable();
            $table->string('to_value', 64)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_type', 12)->default('system');
            $table->text('reason')->nullable();
            $table->boolean('is_internal')->default(false);
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['dispute_id', 'id'], 'dispute_events_dispute_idx');
        });

        Schema::create('dispute_outcomes', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('dispute_id');
            $table->unsignedInteger('round')->default(1);        // 1 = decision, 2 = appeal decision
            $table->string('action', 24);                        // refund|result_correction|compensation
            $table->decimal('amount', 20, 2)->default(0);
            $table->unsignedBigInteger('user_id');
            $table->string('status', 16)->default('pending');    // pending|executed|failed|cancelled
            $table->string('idempotency_key', 120);
            $table->unsignedBigInteger('ledger_entry_id')->nullable();
            $table->unsignedBigInteger('balance_history_id')->nullable();
            $table->json('payload')->nullable();                 // e.g. corrected placement/kills (original result never edited)
            $table->unsignedBigInteger('requested_by')->nullable();
            $table->unsignedBigInteger('executed_by')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->string('error', 255)->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique('idempotency_key', 'dispute_outcomes_idem_uq');
            $table->unique(['dispute_id', 'round', 'action'], 'dispute_outcomes_once_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispute_outcomes');
        Schema::dropIfExists('dispute_events');
        Schema::table('disputes', function (Blueprint $table) {
            $table->dropIndex('disputes_linked_idx');
            $table->dropIndex('disputes_status_reviewer_idx');
            $table->dropIndex('disputes_ticket_idx');
            $table->dropColumn(['case_number', 'linked_type', 'linked_id', 'ticket_id', 'priority', 'reviewer_id', 'decision_due_at',
                'decision', 'decision_reason', 'decided_by', 'decided_at', 'appeal_status', 'appeal_reason', 'appealed_at',
                'appeal_deadline_at', 'appeal_reviewer_id', 'appeal_decision_reason', 'appeal_decided_at', 'outcome_action',
                'outcome_status', 'outcome_ref', 'legal_hold', 'closed_at']);
        });
    }
};
