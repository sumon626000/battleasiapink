<?php

namespace App\Support\M18;

use App\Models\BalanceHistory;
use App\Models\Dispute;
use App\Models\DisputeEvent;
use App\Models\DisputeOutcome;
use App\Models\GameMatch;
use App\Models\LedgerEntry;
use App\Models\MatchParticipant;
use App\Models\SupportAttachment;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\Audit;
use App\Support\Events;
use App\Support\Ledger;
use App\Support\M01\Tournament;
use App\Support\Realtime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Module 18 — dispute workflow: separate case with evidence + deadlines, reviewer, decision, appeal and a linked
 * refund / result correction / compensation that is executed ONCE through the ledger (never by editing original
 * match results or ledger rows). History is append-only (`dispute_events`).
 *
 * Statuses: open → reviewing ⇄ awaiting_info → resolved | rejected → (appealed → resolved | rejected) → closed.
 * Decision: upheld | partial (status resolved) or rejected (status rejected).
 */
final class Disputes
{
    public const STATUSES = ['open', 'reviewing', 'awaiting_info', 'resolved', 'rejected', 'appealed', 'closed'];

    public const ACTIVE = ['open', 'reviewing', 'awaiting_info', 'appealed'];

    public const ACTIONS = ['none', 'refund', 'result_correction', 'compensation'];

    /** Linked-type specific refund handlers (Wave 3 marketplace: Disputes::registerRefundSource('market_order', fn ...)). */
    private static array $refundSources = [];

    public static function registerRefundSource(string $linkedType, callable $fn): void
    {
        self::$refundSources[$linkedType] = $fn;
    }

    public static function statusLabel(string $s): string
    {
        return ['open' => 'Open', 'reviewing' => 'Under review', 'awaiting_info' => 'Needs more evidence', 'resolved' => 'Resolved',
            'rejected' => 'Rejected', 'appealed' => 'Appeal under review', 'closed' => 'Closed'][$s] ?? ucfirst($s);
    }

    // ================================================================== model hooks (also used by Module 01 disputes)

    public static function applyDeadlines(Dispute $d): void
    {
        try {
            $d->deadline_at = $d->deadline_at ?: now()->addHours((int) SupportConfig::get('dispute_evidence_hours', 48));
            $d->decision_due_at = $d->decision_due_at ?: now()->addHours((int) SupportConfig::get('dispute_decision_hours', 72));
        } catch (\Throwable) {
            // settings unavailable (e.g. during migrations) — leave nulls
        }
    }

    public static function recordOpened(Dispute $d): void
    {
        try {
            self::event($d, 'opened', null, $d->status, (int) $d->user_id, 'user', $d->description ? mb_substr((string) $d->description, 0, 500) : null, false,
                ['category' => $d->category, 'linked' => $d->linked_type ? $d->linked_type.':'.$d->linked_id : null, 'proofId' => $d->proof_id]);
        } catch (\Throwable $e) {
            Log::warning('M18 dispute opened event failed: '.$e->getMessage());
        }
    }

    // ================================================================== player

    /** @return array{0:?Dispute,1:?string,2:array} */
    public static function open(User $user, array $in): array
    {
        $type = (string) ($in['linkedType'] ?? '');
        $id = (string) ($in['linkedId'] ?? '');
        $errors = [];
        if (! in_array($type, (array) SupportConfig::get('dispute_linked_types', Linked::TYPES), true)) {
            $errors['linkedType'] = 'Choose what you are disputing';
        }
        $linked = $errors ? null : Linked::resolve($type, $id, (int) $user->id);
        if (! $errors && ! $linked) {
            $errors['linkedId'] = 'We could not find that item on your account';
        }
        $reason = SupportConfig::clean($in['reason'] ?? '', 200);
        $desc = SupportConfig::clean($in['description'] ?? '', 4000);
        if (mb_strlen($reason) < 3) {
            $errors['reason'] = 'Tell us what is wrong (min 3 characters)';
        }
        if (mb_strlen($desc) < 10) {
            $errors['description'] = 'Describe what happened (min 10 characters)';
        }
        if ($errors) {
            return [null, 'Please fix the highlighted fields', $errors];
        }
        $active = Dispute::where('user_id', $user->id)->where('linked_type', $type)->where('linked_id', $id)->whereIn('status', self::ACTIVE)->first();
        if ($active) {
            return [$active, 'You already have an open dispute ('.$active->case_number.') for this item', ['duplicate' => (string) $active->id]];
        }
        if ($type === 'match') {
            $m = GameMatch::find((int) $id);
            if ($m && ($block = Tournament::disputeWindowOpen($m))) {
                return [null, $block, ['linkedId' => $block]];
            }
        }
        $ticketId = isset($in['ticketId']) ? (int) $in['ticketId'] : null;
        if ($ticketId && ! SupportTicket::whereKey($ticketId)->where('user_id', $user->id)->exists()) {
            $ticketId = null;
        }
        $category = ['match' => 'match_result', 'transaction' => 'wallet', 'deposit' => 'deposit', 'withdrawal' => 'withdrawal', 'order' => 'order'][$type] ?? $type;
        $err = null;
        try {
            $d = DB::transaction(function () use ($user, $type, $id, $linked, $reason, $desc, $category, $in, $ticketId, &$err) {
                $d = Dispute::create([
                    'user_id' => $user->id, 'status' => 'open', 'category' => $category, 'linked_type' => $type, 'linked_id' => $id,
                    'match_id' => $type === 'match' ? (int) $id : null, 'subject' => mb_substr($reason.' — '.$linked['label'], 0, 250),
                    'description' => $desc, 'ticket_id' => $ticketId, 'priority' => $type === 'match' ? 'normal' : 'high',
                    'is_demo' => (bool) ($in['isDemo'] ?? false),
                ]);
                [$ids, $e] = Attachments::claim((array) ($in['attachmentIds'] ?? []), $user, 'dispute', (int) $d->id);
                if ($e) {
                    $err = $e;
                    throw new \RuntimeException('attachments');
                }
                if ($ids) {
                    self::event($d, 'evidence', null, (string) count($ids), (int) $user->id, 'user', null, false, ['attachmentIds' => $ids]);
                }
                if ($ticketId) {
                    SupportTicket::whereKey($ticketId)->update(['dispute_id' => $d->id]);
                }

                return $d;
            });
        } catch (\RuntimeException) {
            return [null, $err ?: 'Attachment cannot be used', ['attachments' => (string) $err]];
        }
        Events::emit('support.dispute_opened', (int) $user->id, [
            'case' => $d->case_number ?: 'D-'.$d->id, 'subject' => (string) $d->subject,
            'evidence_deadline' => $d->deadline_at?->format('M j, g:i A') ?? '',
            'entity_type' => 'dispute', 'entity_id' => (string) $d->id, 'cta_url' => self::playerUrl($d),
        ], "dispute:{$d->id}:opened:m18");
        Audit::log((int) $user->id, 'support.dispute_opened', 'dispute', (string) $d->id, [], ['linked' => "{$type}:{$id}"], $reason);

        return [$d->fresh(), null, []];
    }

    public static function addEvidence(Dispute $d, User $user, array $attachmentIds, ?string $note): ?string
    {
        if (! in_array($d->status, self::ACTIVE, true)) {
            return 'This case is no longer accepting evidence';
        }
        if ($d->deadline_at && now()->gt($d->deadline_at) && $d->status !== 'appealed') {
            return 'The evidence deadline passed on '.$d->deadline_at->format('M j, g:i A');
        }
        $note = SupportConfig::clean($note, 2000);
        if (! $attachmentIds && $note === '') {
            return 'Add a file or a note';
        }
        [$ids, $err] = Attachments::claim($attachmentIds, $user, 'dispute', (int) $d->id);
        if ($err) {
            return $err;
        }
        self::event($d, 'evidence', null, (string) count($ids), (int) $user->id, 'user', $note !== '' ? $note : null, false, ['attachmentIds' => $ids]);
        if ($d->status === 'awaiting_info') {
            $from = $d->status;
            $d->status = 'reviewing';
            $d->save();
            self::event($d, 'status', $from, 'reviewing', (int) $user->id, 'user', 'Player added evidence');
        }
        if ($d->reviewer_id) {
            try {
                Events::emit('support.staff_escalation', (int) $d->reviewer_id, ['number' => $d->case_number, 'subject' => (string) $d->subject,
                    'priority' => ucfirst((string) $d->priority), 'reason' => 'New evidence from the player', 'entity_type' => 'dispute', 'entity_id' => (string) $d->id,
                    'cta_url' => rtrim((string) env('ADMIN_APP_URL', 'https://admin.battleasia.gg'), '/').'/support/disputes/'.$d->id],
                    "dispute:{$d->id}:evidence:".DisputeEvent::where('dispute_id', $d->id)->max('id'));
            } catch (\Throwable) {
            }
        }

        return null;
    }

    public static function appeal(Dispute $d, User $user, string $reason): ?string
    {
        $state = self::appealState($d);
        if (! $state['allowed']) {
            return $state['reason'];
        }
        $reason = SupportConfig::clean($reason, 2000);
        if (mb_strlen($reason) < 10) {
            return 'Explain why the decision is wrong (min 10 characters)';
        }
        $ok = DB::transaction(function () use ($d, $user, $reason) {
            $row = Dispute::whereKey($d->id)->lockForUpdate()->first();
            if ($row->appeal_status) {
                return false;
            }
            $from = $row->status;
            $row->appeal_status = 'pending';
            $row->appeal_reason = $reason;
            $row->appealed_at = now();
            $row->status = 'appealed';
            $row->decision_due_at = now()->addHours((int) SupportConfig::get('dispute_decision_hours', 72));
            $row->save();
            self::event($row, 'appeal', $from, 'appealed', (int) $user->id, 'user', $reason);
            $d->setRawAttributes($row->getAttributes(), true);

            return true;
        });
        if (! $ok) {
            return 'This case was already appealed';
        }
        Events::emit('support.dispute_appeal', (int) $d->user_id, ['case' => $d->case_number, 'subject' => (string) $d->subject,
            'status' => 'Appeal received', 'reason' => 'A different reviewer will look at your case.', 'entity_type' => 'dispute', 'entity_id' => (string) $d->id,
            'cta_url' => self::playerUrl($d)], "dispute:{$d->id}:appeal");

        return null;
    }

    /** @return array{allowed:bool,reason:?string,until:?string} */
    public static function appealState(Dispute $d): array
    {
        $days = (int) SupportConfig::get('dispute_appeal_days', 3);
        if ($d->appeal_status) {
            return ['allowed' => false, 'reason' => 'This case was already appealed', 'until' => $d->appeal_deadline_at?->toIso8601String()];
        }
        if (! in_array($d->status, ['resolved', 'rejected'], true) || ! $d->decided_at) {
            return ['allowed' => false, 'reason' => 'You can appeal after a decision', 'until' => null];
        }
        if ($days <= 0 || ! $d->appeal_deadline_at || now()->gt($d->appeal_deadline_at)) {
            return ['allowed' => false, 'reason' => 'The appeal window has closed', 'until' => $d->appeal_deadline_at?->toIso8601String()];
        }

        return ['allowed' => true, 'reason' => null, 'until' => $d->appeal_deadline_at->toIso8601String()];
    }

    // ================================================================== staff

    public static function assign(Dispute $d, ?int $reviewerId, User $staff, ?string $reason): ?string
    {
        if ($reviewerId) {
            $r = User::find($reviewerId);
            if (! $r || ! \App\Support\AdminAccess::allows($r, 'support.disputes')) {
                return 'That staff member cannot review disputes';
            }
        }
        $from = $d->reviewer_id;
        DB::transaction(function () use ($d, $reviewerId, $staff, $reason, $from) {
            $row = Dispute::whereKey($d->id)->lockForUpdate()->first();
            $row->reviewer_id = $reviewerId;
            self::event($row, 'assigned', $from ? (string) $from : null, $reviewerId ? (string) $reviewerId : null, (int) $staff->id, 'staff', $reason, true);
            if ($reviewerId && $row->status === 'open') {
                $row->status = 'reviewing';
                self::event($row, 'status', 'open', 'reviewing', (int) $staff->id, 'staff', null);
            }
            $row->save();
            $d->setRawAttributes($row->getAttributes(), true);
        });
        Audit::log((int) $staff->id, 'support.dispute_assigned', 'dispute', (string) $d->id, ['reviewer' => $from], ['reviewer' => $reviewerId], $reason);

        return null;
    }

    /** reviewing | awaiting_info (needs reason; optional new evidence deadline) | closed. */
    public static function setStatus(Dispute $d, string $to, User $staff, ?string $reason, ?int $extendHours = null): ?string
    {
        if (! in_array($to, ['reviewing', 'awaiting_info', 'closed'], true)) {
            return 'Use the decision form to resolve or reject a case';
        }
        if (in_array($to, ['awaiting_info', 'closed'], true) && mb_strlen(trim((string) $reason)) < 3) {
            return 'A reason is required';
        }
        if ($to === 'closed' && ! in_array($d->status, ['resolved', 'rejected'], true)) {
            return 'Only decided cases can be closed';
        }
        if ($to === 'closed' && $d->appeal_status === 'pending') {
            return 'Decide the appeal first';
        }
        if (in_array($to, ['reviewing', 'awaiting_info'], true) && ! in_array($d->status, ['open', 'reviewing', 'awaiting_info'], true)) {
            return 'The case is already decided';
        }
        $from = $d->status;
        if ($from === $to) {
            return 'Case is already '.$to;
        }
        DB::transaction(function () use ($d, $to, $staff, $reason, $extendHours, $from) {
            $row = Dispute::whereKey($d->id)->lockForUpdate()->first();
            $row->status = $to;
            if ($to === 'awaiting_info') {
                $hours = max(1, min(720, $extendHours ?: (int) SupportConfig::get('dispute_evidence_hours', 48)));
                $old = $row->deadline_at;
                $row->deadline_at = now()->addHours($hours);
                self::event($row, 'deadline', $old?->toIso8601String(), $row->deadline_at->toIso8601String(), (int) $staff->id, 'staff', 'Evidence deadline extended');
            }
            if ($to === 'closed') {
                $row->closed_at = now();
            }
            self::event($row, 'status', $from, $to, (int) $staff->id, 'staff', $reason);
            $row->save();
            $d->setRawAttributes($row->getAttributes(), true);
        });
        Audit::log((int) $staff->id, 'support.dispute_status', 'dispute', (string) $d->id, ['status' => $from], ['status' => $to], $reason);
        if ($to === 'awaiting_info') {
            Events::emit('support.dispute_update', (int) $d->user_id, ['case' => $d->case_number, 'subject' => (string) $d->subject,
                'status' => self::statusLabel($to), 'reason' => (string) $reason.' Deadline: '.$d->deadline_at?->format('M j, g:i A'),
                'entity_type' => 'dispute', 'entity_id' => (string) $d->id, 'cta_url' => self::playerUrl($d)], "dispute:{$d->id}:status:{$to}:".DisputeEvent::where('dispute_id', $d->id)->max('id'));
        }

        return null;
    }

    public static function note(Dispute $d, User $staff, string $body): ?string
    {
        $body = SupportConfig::clean($body, 4000);
        if (mb_strlen($body) < 2) {
            return 'Write a note';
        }
        self::event($d, 'note', null, null, (int) $staff->id, 'staff', $body, true);

        return null;
    }

    /**
     * Record the decision (first round) or the appeal decision (round 2). Immutable: a decided round can never be re-decided.
     * $outcome = ['action' => none|refund|result_correction|compensation, 'amount' => float, 'placement' => ?int, 'kills' => ?int, 'note' => ?string]
     *
     * @return array{0:?string,1:?DisputeOutcome}
     */
    public static function decide(Dispute $d, User $staff, string $decision, string $reason, array $outcome, bool $appeal = false): array
    {
        $reason = SupportConfig::clean($reason, 4000);
        if (mb_strlen($reason) < 5) {
            return ['A decision reason is required (min 5 characters)', null];
        }
        $valid = $appeal ? ['upheld', 'denied'] : ['upheld', 'partial', 'rejected'];
        if (! in_array($decision, $valid, true)) {
            return ['Decision must be one of: '.implode(', ', $valid), null];
        }
        if ($appeal) {
            if ($d->appeal_status !== 'pending') {
                return ['There is no pending appeal', null];
            }
            if (SupportConfig::get('appeal_different_reviewer', true) && (int) $d->decided_by === (int) $staff->id) {
                return ['A different reviewer must decide the appeal', null];
            }
        } elseif ($d->decided_at || ! in_array($d->status, ['open', 'reviewing', 'awaiting_info'], true)) {
            return ['This case already has a decision (history is immutable). Use the appeal flow.', null];
        }
        $action = (string) ($outcome['action'] ?? 'none');
        if (! in_array($action, self::ACTIONS, true)) {
            return ['Unknown outcome action', null];
        }
        $grants = $appeal ? $decision === 'upheld' : $decision !== 'rejected';
        if (! $grants) {
            $action = 'none';
        }
        $amount = round((float) ($outcome['amount'] ?? 0), 2);
        $payload = null;
        if ($action !== 'none') {
            if ($err = self::validateOutcome($d, $action, $amount, $outcome)) {
                return [$err, null];
            }
            if ($action === 'result_correction') {
                $payload = array_filter(['placement' => isset($outcome['placement']) ? (int) $outcome['placement'] : null,
                    'kills' => isset($outcome['kills']) ? (int) $outcome['kills'] : null,
                    'note' => SupportConfig::clean($outcome['note'] ?? '', 500) ?: null], fn ($v) => $v !== null);
                $payload['original'] = self::originalResult($d);
            }
        }
        $round = $appeal ? 2 : 1;
        $out = null;
        DB::transaction(function () use ($d, $staff, $decision, $reason, $appeal, $action, $amount, $payload, $round, &$out) {
            $row = Dispute::whereKey($d->id)->lockForUpdate()->first();
            $from = $row->status;
            if ($appeal) {
                $row->appeal_status = $decision;
                $row->appeal_reviewer_id = $staff->id;
                $row->appeal_decision_reason = $reason;
                $row->appeal_decided_at = now();
                $row->status = $decision === 'upheld' ? 'resolved' : ($row->decision === 'rejected' ? 'rejected' : 'resolved');
                self::event($row, 'appeal_decision', 'pending', $decision, (int) $staff->id, 'staff', $reason, false, ['action' => $action, 'amount' => $amount ?: null]);
            } else {
                $row->decision = $decision;
                $row->decision_reason = $reason;
                $row->decided_by = $staff->id;
                $row->decided_at = now();
                $row->reviewer_id = $row->reviewer_id ?: $staff->id;
                $row->status = $decision === 'rejected' ? 'rejected' : 'resolved';
                $days = (int) SupportConfig::get('dispute_appeal_days', 3);
                $row->appeal_deadline_at = $days > 0 ? now()->addDays($days) : null;
                self::event($row, 'decision', $from, $decision, (int) $staff->id, 'staff', $reason, false, ['action' => $action, 'amount' => $amount ?: null]);
            }
            if ($row->status !== $from) {
                self::event($row, 'status', $from, $row->status, (int) $staff->id, 'staff', null);
            }
            if ($action !== 'none') {
                $out = DisputeOutcome::create([
                    'dispute_id' => $row->id, 'round' => $round, 'action' => $action, 'amount' => $amount, 'user_id' => $row->user_id,
                    'status' => 'pending', 'idempotency_key' => "dispute:{$row->id}:r{$round}:{$action}", 'payload' => $payload,
                    'requested_by' => $staff->id, 'is_demo' => (bool) $row->is_demo,
                ]);
                $row->outcome_action = $action;
                $row->outcome_status = 'pending';
            } elseif (! $appeal || $decision === 'upheld') {
                $row->outcome_action = $row->outcome_action ?: 'none';
                $row->outcome_status = $row->outcome_status ?: 'not_required';
            }
            $row->save();
            $d->setRawAttributes($row->getAttributes(), true);
        });
        Audit::log((int) $staff->id, $appeal ? 'support.dispute_appeal_decided' : 'support.dispute_decided', 'dispute', (string) $d->id, [],
            ['decision' => $decision, 'action' => $action, 'amount' => $amount], $reason);
        $outcomeText = $action === 'none' ? 'No financial change' : ucfirst(str_replace('_', ' ', $action)).($amount > 0 ? ' of '.self::bac($amount) : '');
        if ($appeal) {
            Events::emit('support.dispute_appeal', (int) $d->user_id, ['case' => $d->case_number, 'subject' => (string) $d->subject,
                'status' => $decision === 'upheld' ? 'Appeal accepted' : 'Appeal denied', 'reason' => $reason.' Outcome: '.$outcomeText,
                'entity_type' => 'dispute', 'entity_id' => (string) $d->id, 'cta_url' => self::playerUrl($d)], "dispute:{$d->id}:appeal_decision");
        } else {
            Events::emit('support.dispute_decision', (int) $d->user_id, ['case' => $d->case_number, 'subject' => (string) $d->subject,
                'decision' => ucfirst($decision), 'reason' => $reason, 'outcome' => $outcomeText,
                'appeal_deadline' => $d->appeal_deadline_at?->format('M j, g:i A') ?? 'n/a',
                'entity_type' => 'dispute', 'entity_id' => (string) $d->id, 'cta_url' => self::playerUrl($d)], "dispute:{$d->id}:decision");
        }

        return [null, $out];
    }

    /** Checks that run at decision AND execution time (no duplicate refunds, caps). */
    public static function validateOutcome(Dispute $d, string $action, float $amount, array $outcome = []): ?string
    {
        $max = (float) SupportConfig::get('max_refund_bac', 5000);
        if ($amount <= 0 && $action !== 'result_correction') {
            return 'Enter an amount greater than 0';
        }
        if ($amount < 0) {
            return 'Amount cannot be negative';
        }
        if ($amount > $max) {
            return 'Amount is above the per-case limit of '.self::bac($max);
        }
        if ($action === 'result_correction') {
            if ($d->linked_type !== 'match') {
                return 'Result corrections are only for match disputes';
            }
            if (! isset($outcome['placement']) && ! isset($outcome['kills']) && $amount <= 0) {
                return 'Enter the corrected placement / kills and the prize difference';
            }
        }
        if ($action === 'refund') {
            $linked = Linked::resolve($d->linked_type, $d->linked_id, (int) $d->user_id);
            if (isset(self::$refundSources[(string) $d->linked_type])) {
                $r = (self::$refundSources[$d->linked_type])($d, $amount, 'validate');
                if (is_string($r)) {
                    return $r;
                }
            } elseif (! $linked) {
                return 'The linked item no longer belongs to this player; a refund is not possible';
            } elseif ($d->linked_type === 'match') {
                $p = MatchParticipant::where('match_id', (int) $d->linked_id)->where('user_id', $d->user_id)->first();
                $fee = (float) ($p?->entry_fee ?? 0);
                if ($amount > $fee) {
                    return 'A match refund cannot exceed the entry fee ('.self::bac($fee).')';
                }
                if (LedgerEntry::where('idempotency_key', 'refund-'.$d->linked_id.'-'.$d->user_id)->exists()
                    || ($p && LedgerEntry::where('idempotency_key', 'leave-'.$d->linked_id.'-'.$p->id)->exists())) {
                    return 'This entry fee was already refunded by the match workflow';
                }
            } elseif ($amount > abs((float) ($linked['amount'] ?? 0))) {
                return 'A refund cannot exceed the original amount ('.self::bac(abs((float) $linked['amount'])).')';
            } elseif ($d->linked_type === 'withdrawal' && LedgerEntry::where('idempotency_key', 'withdraw-reject-'.$d->linked_id)->exists()) {
                return 'This withdrawal was already refunded when it was rejected';
            }
        }
        // the same item can never be refunded twice, even through a second dispute
        if (in_array($action, ['refund', 'result_correction'], true)) {
            $dup = DisputeOutcome::where('action', $action)->where('user_id', $d->user_id)->whereIn('status', ['executed', 'pending'])
                ->whereIn('dispute_id', Dispute::where('linked_type', $d->linked_type)->where('linked_id', $d->linked_id)->where('user_id', $d->user_id)->pluck('id'))
                ->where('dispute_id', '!=', $d->id)->first();
            if ($dup) {
                return 'A '.str_replace('_', ' ', $action).' for this item already exists on case D-'.$dup->dispute_id;
            }
            $sameCase = DisputeOutcome::where('dispute_id', $d->id)->where('action', $action)->where('status', 'executed')->first();
            if ($sameCase) {
                return 'This case already executed a '.str_replace('_', ' ', $action).' (ledger L-'.$sameCase->ledger_entry_id.')';
            }
        }

        return null;
    }

    /**
     * Execute a pending outcome through the ledger, exactly once.
     *
     * @return array{0:?string,1:?DisputeOutcome,2:bool} [error, outcome, alreadyExecuted]
     */
    public static function execute(DisputeOutcome $o, User $staff): array
    {
        $d = Dispute::find($o->dispute_id);
        if (! $d) {
            return ['Case not found', null, false];
        }
        if ($o->status === 'executed') {
            return [null, $o, true];
        }
        if ($o->status !== 'pending') {
            return ['Outcome is '.$o->status, $o, false];
        }
        if (SupportConfig::get('refund_second_approver', false) && (int) $o->requested_by === (int) $staff->id) {
            return ['A second staff member must execute this financial outcome', $o, false];
        }
        if ($d->legal_hold) {
            return ['The case is on legal hold; financial actions are frozen', $o, false];
        }
        if ($o->action === 'refund' || $o->action === 'result_correction') {
            // re-validate at execution time (another workflow may have refunded meanwhile); skip the "pending on this case" self-match
            $err = self::validateOutcome($d, $o->action, (float) $o->amount, (array) ($o->payload ?: []));
            if ($err) {
                return [$err, $o, false];
            }
        }
        $already = false;
        $error = null;
        DB::transaction(function () use ($o, $d, $staff, &$already, &$error) {
            $row = DisputeOutcome::whereKey($o->id)->lockForUpdate()->first();
            if ($row->status === 'executed') {
                $already = true;
                $o->setRawAttributes($row->getAttributes(), true);

                return;
            }
            $amount = round((float) $row->amount, 2);
            $ledger = null;
            $hist = null;
            if ($amount > 0) {
                if (LedgerEntry::where('idempotency_key', $row->idempotency_key)->exists()) {
                    $already = true; // ledger already has it — never credit twice
                    $ledger = LedgerEntry::where('idempotency_key', $row->idempotency_key)->first();
                } else {
                    $user = User::whereKey($row->user_id)->lockForUpdate()->first();
                    if (! $user) {
                        $error = 'Player not found';

                        return;
                    }
                    $source = match (true) {
                        isset(self::$refundSources[(string) $d->linked_type]) && $row->action === 'refund' => (string) (self::$refundSources[$d->linked_type])($d, $amount, 'account'),
                        $row->action === 'refund' && $d->linked_type === 'match' => 'match:'.$d->linked_id.':pool',
                        $row->action === 'refund' => 'platform:support_refunds',
                        $row->action === 'result_correction' => 'platform:prize_corrections',
                        default => 'platform:support_compensation',
                    };
                    $before = (float) $user->balance;
                    $user->balance = round($before + $amount, 2);
                    $user->save();
                    $ledger = Ledger::transfer($source, Ledger::userWallet($user->id), $amount, (int) $user->id, 'dispute_'.$row->action, (string) $d->id, $row->idempotency_key);
                    $hist = BalanceHistory::create([
                        'user_id' => $user->id, 'amount' => $amount, 'type' => 'deposit', 'balance_before' => $before, 'balance_after' => $user->balance,
                        'performed_by' => $staff->id,
                        'detail' => ['reason' => 'dispute_'.$row->action, 'kind' => 'dispute_'.$row->action, 'disputeId' => (string) $d->id,
                            'case' => $d->case_number, 'note' => 'Dispute '.$d->case_number.': '.str_replace('_', ' ', $row->action),
                            'linked' => $d->linked_type ? $d->linked_type.':'.$d->linked_id : null, 'ledgerKey' => $row->idempotency_key],
                    ]);
                    try {
                        Realtime::balance($user->id, (float) $user->balance);
                    } catch (\Throwable) {
                    }
                }
            }
            $row->status = 'executed';
            $row->executed_by = $staff->id;
            $row->executed_at = now();
            $row->ledger_entry_id = $ledger?->id;
            $row->balance_history_id = $hist?->id;
            $row->save();
            $drow = Dispute::whereKey($d->id)->lockForUpdate()->first();
            $drow->outcome_status = 'executed';
            $drow->outcome_ref = $ledger ? 'L-'.$ledger->id : null;
            $drow->save();
            self::event($drow, 'outcome', 'pending', 'executed', (int) $staff->id, 'staff', null, false,
                ['action' => $row->action, 'amount' => $amount, 'ledgerEntryId' => $ledger?->id, 'balanceHistoryId' => $hist?->id, 'payload' => $row->payload]);
            $o->setRawAttributes($row->getAttributes(), true);
        });
        if ($error) {
            return [$error, $o, false];
        }
        if (! $already) {
            Audit::log((int) $staff->id, 'support.dispute_outcome_executed', 'dispute', (string) $d->id, [],
                ['action' => $o->action, 'amount' => (float) $o->amount, 'ledgerEntryId' => $o->ledger_entry_id], null, ['idempotencyKey' => $o->idempotency_key]);
            if ((float) $o->amount > 0) {
                Events::emit('support.dispute_outcome', (int) $o->user_id, ['case' => $d->case_number, 'amount' => self::bac((float) $o->amount),
                    'action' => ucfirst(str_replace('_', ' ', $o->action)), 'reference' => 'L-'.$o->ledger_entry_id,
                    'entity_type' => 'dispute', 'entity_id' => (string) $d->id], "dispute:{$d->id}:outcome:{$o->id}");
            }
        }

        return [null, $o, $already];
    }

    public static function setLegalHold(Dispute $d, bool $hold, User $staff, string $reason): ?string
    {
        if (mb_strlen(trim($reason)) < 3) {
            return 'A reason is required';
        }
        $before = (bool) $d->legal_hold;
        $d->legal_hold = $hold;
        $d->save();
        self::event($d, 'legal_hold', $before ? 'on' : 'off', $hold ? 'on' : 'off', (int) $staff->id, 'staff', $reason, true);
        Audit::log((int) $staff->id, 'support.dispute_legal_hold', 'dispute', (string) $d->id, ['legalHold' => $before], ['legalHold' => $hold], $reason);

        return null;
    }

    /** Ticket → dispute conversion by staff (keeps the ticket, links both ways). */
    public static function fromTicket(SupportTicket $t, User $staff, string $reason): array
    {
        if ($t->dispute_id) {
            return [Dispute::find($t->dispute_id), null];
        }
        if (! $t->linked_type || ! $t->linked_id) {
            return [null, 'Link the ticket to a match / transaction / order first'];
        }
        $d = Dispute::create([
            'user_id' => $t->user_id, 'status' => 'reviewing', 'category' => $t->linked_type === 'match' ? 'match_result' : $t->linked_type,
            'linked_type' => $t->linked_type, 'linked_id' => $t->linked_id, 'match_id' => $t->linked_type === 'match' ? (int) $t->linked_id : null,
            'subject' => mb_substr($t->subject, 0, 250), 'description' => SupportConfig::clean($reason, 4000), 'ticket_id' => $t->id,
            'reviewer_id' => $staff->id, 'priority' => $t->priority, 'is_demo' => (bool) $t->is_demo,
        ]);
        $t->dispute_id = $d->id;
        $t->save();
        Tickets::event($t, 'linked', null, $d->case_number, (int) $staff->id, 'staff', 'Dispute case opened', false);
        self::event($d, 'note', null, null, (int) $staff->id, 'staff', 'Opened from ticket '.$t->number.': '.$reason, true);
        Audit::log((int) $staff->id, 'support.dispute_from_ticket', 'dispute', (string) $d->id, [], ['ticketId' => $t->id], $reason);
        Events::emit('support.dispute_opened', (int) $t->user_id, ['case' => $d->case_number, 'subject' => (string) $d->subject,
            'evidence_deadline' => $d->deadline_at?->format('M j, g:i A') ?? '', 'entity_type' => 'dispute', 'entity_id' => (string) $d->id,
            'cta_url' => self::playerUrl($d)], "dispute:{$d->id}:opened:m18");

        return [$d->fresh(), null];
    }

    public static function tick(): int
    {
        $n = 0;
        $rows = Dispute::whereIn('status', ['open', 'awaiting_info'])->whereNotNull('deadline_at')->where('deadline_at', '<', now())->limit(200)->get();
        foreach ($rows as $d) {
            $key = $d->deadline_at->toIso8601String();
            if (DisputeEvent::where('dispute_id', $d->id)->where('type', 'deadline')->where('to_value', 'closed:'.$key)->exists()) {
                continue;
            }
            self::event($d, 'deadline', null, 'closed:'.$key, null, 'system', 'Evidence window closed');
            if ($d->status === 'awaiting_info') {
                $d->status = 'reviewing';
                $d->save();
                self::event($d, 'status', 'awaiting_info', 'reviewing', null, 'system', 'Evidence deadline passed');
            }
            $n++;
        }

        return $n;
    }

    // ================================================================== serializers

    public static function summary(?Dispute $d): ?array
    {
        if (! $d) {
            return null;
        }

        return [
            'id' => (string) $d->id, 'caseNumber' => $d->case_number ?: 'D-'.$d->id, 'reference' => $d->case_number ?: 'D-'.$d->id,
            'status' => $d->status, 'statusLabel' => self::statusLabel((string) $d->status), 'category' => $d->category,
            'subject' => $d->subject, 'linkedType' => $d->linked_type, 'linkedId' => $d->linked_id, 'priority' => $d->priority,
            'decision' => $d->decision, 'decidedAt' => $d->decided_at?->toIso8601String(),
            'appealStatus' => $d->appeal_status, 'deadlineAt' => $d->deadline_at?->toIso8601String(),
            'decisionDueAt' => $d->decision_due_at?->toIso8601String(), 'appealDeadlineAt' => $d->appeal_deadline_at?->toIso8601String(),
            'outcomeAction' => $d->outcome_action, 'outcomeStatus' => $d->outcome_status, 'outcomeRef' => $d->outcome_ref,
            'ticketId' => $d->ticket_id ? (string) $d->ticket_id : null,
            'createdAt' => $d->created_at?->toIso8601String(), 'updatedAt' => $d->updated_at?->toIso8601String(),
        ];
    }

    public static function forUser(Dispute $d, User $viewer): array
    {
        $events = DisputeEvent::where('dispute_id', $d->id)->where('is_internal', false)->orderBy('id')->get();
        $evidence = SupportAttachment::where('owner_type', 'dispute')->where('owner_id', $d->id)->where('is_internal', false)->orderBy('id')->get();
        $outcomes = DisputeOutcome::where('dispute_id', $d->id)->orderBy('id')->get();

        return self::summary($d) + [
            'description' => (string) $d->description, 'decisionReason' => $d->decision_reason,
            'appealReason' => $d->appeal_reason, 'appealDecisionReason' => $d->appeal_decision_reason, 'appealedAt' => $d->appealed_at?->toIso8601String(),
            'linked' => Linked::resolve($d->linked_type, $d->linked_id, null),
            'evidence' => $evidence->map(fn ($a) => Attachments::serialize($a, $viewer))->all(),
            'timeline' => $events->map(fn ($e) => self::eventRow($e, false))->all(),
            'outcomes' => $outcomes->map(fn ($o) => self::outcomeRow($o, false))->all(),
            'canAddEvidence' => in_array($d->status, self::ACTIVE, true) && (! $d->deadline_at || now()->lte($d->deadline_at) || $d->status === 'appealed'),
            'appeal' => self::appealState($d),
        ];
    }

    public static function forStaff(Dispute $d, User $viewer): array
    {
        $events = DisputeEvent::where('dispute_id', $d->id)->orderBy('id')->get();
        $evidence = SupportAttachment::where('owner_type', 'dispute')->where('owner_id', $d->id)->orderBy('id')->get();
        $outcomes = DisputeOutcome::where('dispute_id', $d->id)->orderBy('id')->get();
        $ids = array_filter([$d->user_id, $d->reviewer_id, $d->decided_by, $d->appeal_reviewer_id, ...$events->pluck('actor_id')->all()]);
        $names = User::whereIn('id', $ids)->pluck('username', 'id');
        $u = User::find($d->user_id);

        return self::summary($d) + [
            'description' => (string) $d->description, 'decisionReason' => $d->decision_reason, 'decidedBy' => $d->decided_by ? ($names[$d->decided_by] ?? null) : null,
            'decidedById' => $d->decided_by ? (string) $d->decided_by : null,
            'appealReason' => $d->appeal_reason, 'appealDecisionReason' => $d->appeal_decision_reason, 'appealedAt' => $d->appealed_at?->toIso8601String(),
            'appealDecidedAt' => $d->appeal_decided_at?->toIso8601String(), 'appealReviewer' => $d->appeal_reviewer_id ? ($names[$d->appeal_reviewer_id] ?? null) : null,
            'reviewerId' => $d->reviewer_id ? (string) $d->reviewer_id : null, 'reviewerName' => $d->reviewer_id ? ($names[$d->reviewer_id] ?? null) : null,
            'legalHold' => (bool) $d->legal_hold, 'isDemo' => (bool) $d->is_demo, 'proofId' => $d->proof_id ? (string) $d->proof_id : null,
            'user' => $u ? ['id' => (string) $u->id, 'username' => $u->username, 'email' => \App\Support\M16\Mask::email((string) $u->email), 'avatar' => $u->avatar,
                'balance' => (float) $u->balance, 'joinedAt' => $u->created_at?->toIso8601String()] : null,
            'linked' => Linked::resolve($d->linked_type, $d->linked_id, null),
            'originalResult' => self::originalResult($d),
            'evidence' => $evidence->map(fn ($a) => Attachments::serialize($a, $viewer))->all(),
            'timeline' => $events->map(fn ($e) => self::eventRow($e, true, $names))->all(),
            'outcomes' => $outcomes->map(fn ($o) => self::outcomeRow($o, true))->all(),
            'appeal' => self::appealState($d),
        ];
    }

    private static function eventRow(DisputeEvent $e, bool $staff, $names = null): array
    {
        $actor = match ($e->actor_type) {
            'user' => $staff ? ($names[$e->actor_id] ?? 'Player') : 'You',
            'staff' => $staff ? ($names[$e->actor_id] ?? 'Staff') : 'Reviewer',
            default => 'System',
        };
        $meta = (array) ($e->meta ?: []);
        if (! $staff) {
            $meta = array_intersect_key($meta, array_flip(['action', 'amount', 'ledgerEntryId']));
        }

        return ['id' => (string) $e->id, 'type' => $e->type, 'from' => $e->from_value, 'to' => $e->to_value,
            'fromLabel' => $e->type === 'status' && $e->from_value ? self::statusLabel($e->from_value) : $e->from_value,
            'toLabel' => $e->type === 'status' && $e->to_value ? self::statusLabel($e->to_value) : $e->to_value,
            'actorType' => $e->actor_type, 'actorName' => $actor, 'reason' => $e->reason, 'isInternal' => (bool) $e->is_internal,
            'meta' => $meta ?: null, 'at' => $e->created_at?->toIso8601String()];
    }

    private static function outcomeRow(DisputeOutcome $o, bool $staff): array
    {
        return ['id' => (string) $o->id, 'round' => (int) $o->round, 'action' => $o->action, 'amount' => (float) $o->amount, 'status' => $o->status,
            'ledgerRef' => $o->ledger_entry_id ? 'L-'.$o->ledger_entry_id : null, 'executedAt' => $o->executed_at?->toIso8601String(),
            'payload' => $o->payload] + ($staff ? ['idempotencyKey' => $o->idempotency_key, 'ledgerEntryId' => $o->ledger_entry_id ? (string) $o->ledger_entry_id : null,
                'balanceHistoryId' => $o->balance_history_id ? (string) $o->balance_history_id : null, 'requestedBy' => $o->requested_by ? (string) $o->requested_by : null,
                'executedBy' => $o->executed_by ? (string) $o->executed_by : null, 'error' => $o->error] : []);
    }

    private static function originalResult(Dispute $d): ?array
    {
        if ($d->linked_type !== 'match') {
            return null;
        }
        $p = MatchParticipant::where('match_id', (int) $d->linked_id)->where('user_id', $d->user_id)->first();

        return $p ? ['placement' => $p->placement, 'kills' => $p->kills, 'entryFee' => (float) $p->entry_fee] : null;
    }

    public static function event(Dispute $d, string $type, ?string $from, ?string $to, ?int $actorId, string $actorType, ?string $reason = null, bool $internal = false, array $meta = []): void
    {
        DisputeEvent::create(['dispute_id' => $d->id, 'type' => $type, 'from_value' => $from !== null ? mb_substr($from, 0, 64) : null,
            'to_value' => $to !== null ? mb_substr($to, 0, 64) : null, 'actor_id' => $actorId, 'actor_type' => $actorType,
            'reason' => $reason, 'is_internal' => $internal, 'meta' => array_filter($meta, fn ($v) => $v !== null) ?: null, 'created_at' => now()]);
    }

    public static function bac(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2), '0'), '.').' BAC';
    }

    public static function playerUrl(Dispute $d): string
    {
        return rtrim((string) env('PLAYER_APP_URL', 'https://battleasia.gg'), '/').'/user/support/disputes/'.$d->id;
    }
}
