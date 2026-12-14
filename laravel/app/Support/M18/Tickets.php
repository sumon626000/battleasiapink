<?php

namespace App\Support\M18;

use App\Models\Dispute;
use App\Models\SupportAttachment;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\SupportTicketEvent;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\Events;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Module 18 — ticket domain service: lifecycle (New → … → Closed / Reopened) with actor + reason history,
 * SLA targets, assignment, escalation, reopen window, rating, merge, legal hold, retention and the live-chat bridge.
 * Every status change writes an immutable `support_ticket_events` row; staff actions are also audited.
 */
final class Tickets
{
    /** Allowed staff transitions (from => [to...]). Users only reopen / close / implicitly reply. */
    private const STAFF_TRANSITIONS = [
        'new' => ['open', 'assigned', 'in_progress', 'waiting_user', 'escalated', 'resolved', 'closed'],
        'open' => ['assigned', 'in_progress', 'waiting_user', 'escalated', 'resolved', 'closed'],
        'assigned' => ['open', 'in_progress', 'waiting_user', 'escalated', 'resolved', 'closed'],
        'in_progress' => ['open', 'assigned', 'waiting_user', 'escalated', 'resolved', 'closed'],
        'waiting_user' => ['open', 'assigned', 'in_progress', 'escalated', 'resolved', 'closed'],
        'escalated' => ['open', 'assigned', 'in_progress', 'waiting_user', 'resolved', 'closed'],
        'reopened' => ['open', 'assigned', 'in_progress', 'waiting_user', 'escalated', 'resolved', 'closed'],
        'resolved' => ['closed', 'reopened'],
        'closed' => ['reopened'],
    ];

    // ================================================================== create / reply

    /**
     * @return array{0:?SupportTicket,1:?string,2:array<string,string>}
     */
    public static function create(User $user, array $in, string $channel = 'web', ?User $staff = null): array
    {
        $catKey = (string) ($in['category'] ?? '');
        $cat = null;
        foreach (SupportConfig::categories(true) as $c) {
            if ($c['key'] === $catKey) {
                $cat = $c;
            }
        }
        $errors = [];
        if (! $cat) {
            $errors['category'] = 'Choose a category';
        }
        $subject = SupportConfig::clean($in['subject'] ?? '', (int) SupportConfig::get('subject_max', 120));
        $body = SupportConfig::clean($in['body'] ?? '', (int) SupportConfig::get('message_max', 4000));
        if (mb_strlen($subject) < 4) {
            $errors['subject'] = 'Subject is required (min 4 characters)';
        }
        if (mb_strlen($body) < 10) {
            $errors['body'] = 'Describe the problem (min 10 characters)';
        }
        $linkedType = ($in['linkedType'] ?? '') ?: null;
        $linkedId = isset($in['linkedId']) && $in['linkedId'] !== '' ? (string) $in['linkedId'] : null;
        $linked = null;
        if ($linkedType || $linkedId) {
            if (! in_array($linkedType, Linked::types(), true)) {
                $errors['linkedType'] = 'Unknown link type';
            } else {
                $linked = Linked::resolve($linkedType, $linkedId, $staff ? null : (int) $user->id);
                if (! $linked) {
                    $errors['linkedId'] = 'We could not find that item on your account';
                }
            }
        }
        if ($errors) {
            return [null, 'Please fix the highlighted fields', $errors];
        }
        if (! $staff) {
            $openCount = SupportTicket::where('user_id', $user->id)->whereIn('status', SupportConfig::ACTIVE)->count();
            if ($openCount >= (int) SupportConfig::get('max_open_tickets', 5)) {
                return [null, 'You already have '.$openCount.' open tickets. Reply on an existing ticket or wait until one is resolved.', []];
            }
        }
        $priority = $cat['default_priority'];
        if ($staff && in_array($in['priority'] ?? '', SupportConfig::PRIORITIES, true)) {
            $priority = $in['priority'];
        }

        $ticket = DB::transaction(function () use ($user, $cat, $subject, $body, $priority, $linkedType, $linkedId, $channel, $in, $staff, &$errors) {
            $now = now();
            $t = SupportTicket::create([
                'user_id' => $user->id, 'category' => $cat['key'], 'subject' => $subject, 'priority' => $priority, 'status' => 'new',
                'linked_type' => $linkedType, 'linked_id' => $linkedId, 'channel' => $channel, 'tags' => [],
                'sla_due_at' => SupportConfig::addSlaMinutes($now, SupportConfig::targetMinutes('first', $priority)),
                'resolution_due_at' => SupportConfig::addSlaMinutes($now, SupportConfig::targetMinutes('resolution', $priority)),
                'last_user_reply_at' => $now, 'user_read_at' => $now, 'conversation_id' => $in['conversationId'] ?? null,
                'is_demo' => (bool) ($in['isDemo'] ?? false),
            ]);
            $t->number = 'T-'.str_pad((string) $t->id, 6, '0', STR_PAD_LEFT);
            $t->save();
            $msg = SupportTicketMessage::create([
                'ticket_id' => $t->id, 'author_id' => $user->id, 'author_type' => 'user', 'body' => $body, 'attachments' => [],
                'is_demo' => $t->is_demo,
            ]);
            [$ids, $err] = Attachments::claim((array) ($in['attachmentIds'] ?? []), $user, 'ticket', (int) $t->id, (int) $msg->id);
            if ($err) {
                $errors['attachments'] = $err;
                throw new \RuntimeException('attachments');
            }
            if ($ids) {
                $msg->attachments = $ids;
                $msg->save();
            }
            self::event($t, 'created', null, 'new', $staff ? (int) $staff->id : (int) $user->id, $staff ? 'staff' : 'user',
                $staff ? 'Opened by staff for the user' : null, false, ['channel' => $channel, 'linked' => $linkedType ? "{$linkedType}:{$linkedId}" : null]);

            return $t;
        });

        Events::emit('support.ticket_created', (int) $user->id, [
            'number' => $ticket->number, 'subject' => $ticket->subject, 'category' => $cat['label'],
            'first_response' => SupportConfig::humanMinutes(SupportConfig::targetMinutes('first', $ticket->priority)),
            'entity_type' => 'support_ticket', 'entity_id' => (string) $ticket->id, 'cta_url' => self::playerUrl($ticket),
        ], "ticket:{$ticket->id}:created");
        if ($staff) {
            Audit::log((int) $staff->id, 'support.ticket_created_for_user', 'support_ticket', (string) $ticket->id, [], ['userId' => $user->id, 'category' => $ticket->category]);
        }

        return [$ticket, null, []];
    }

    /** Wrap the create() exception for attachment errors. */
    public static function safeCreate(User $user, array $in, string $channel = 'web', ?User $staff = null): array
    {
        $errors = [];
        try {
            return self::create($user, $in, $channel, $staff);
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'attachments') {
                return [null, 'Attachment cannot be used', ['attachments' => 'One of the files cannot be attached. Upload it again.']];
            }
            throw $e;
        }
    }

    /** @return array{0:?SupportTicketMessage,1:?string} */
    public static function userReply(SupportTicket $ticket, User $user, string $rawBody, array $attachmentIds, ?int $sourceChatId = null): array
    {
        $body = SupportConfig::clean($rawBody, (int) SupportConfig::get('message_max', 4000));
        if ($body === '' && ! $attachmentIds) {
            return [null, 'Write a message or attach a file'];
        }
        if ($ticket->merged_into_id) {
            return [null, 'This ticket was merged into another ticket. Reply there.'];
        }
        if ($ticket->status === 'closed') {
            return [null, 'This ticket is closed. Open a new ticket if you still need help.'];
        }
        if ($ticket->status === 'resolved') {
            return [null, 'This ticket is resolved. Reopen it to reply.'];
        }

        $msg = null;
        $err = null;
        try {
        DB::transaction(function () use ($ticket, $user, $body, $attachmentIds, $sourceChatId, &$msg, &$err) {
            $t = SupportTicket::whereKey($ticket->id)->lockForUpdate()->first();
            $msg = SupportTicketMessage::create([
                'ticket_id' => $t->id, 'author_id' => $user->id, 'author_type' => 'user', 'body' => $body, 'attachments' => [],
                'source_chat_message_id' => $sourceChatId,
            ]);
            [$ids, $e] = Attachments::claim($attachmentIds, $user, 'ticket', (int) $t->id, (int) $msg->id);
            if ($e) {
                $err = $e;
                throw new \RuntimeException('attachments');
            }
            if ($ids) {
                $msg->attachments = $ids;
                $msg->save();
            }
            $t->last_user_reply_at = now();
            $t->user_read_at = now();
            if ($t->status === 'waiting_user') {
                $to = $t->assignee_id ? 'in_progress' : 'open';
                self::applyStatus($t, $to, (int) $user->id, 'user', 'User replied');
            }
            $t->save();
            $ticket->setRawAttributes($t->getAttributes(), true);
        });
        } catch (\RuntimeException $e) {
            return [null, $err ?: 'Attachment cannot be used'];
        }
        if ($msg && $ticket->conversation_id && ! $sourceChatId) {
            self::mirrorToChat($ticket, $msg, false);
        }
        if ($msg && $ticket->assignee_id && SupportConfig::get('notify_staff_new_ticket', true)) {
            self::notifyStaff($ticket, (int) $ticket->assignee_id, 'New reply from the player', "ticket:{$ticket->id}:userreply:{$msg->id}");
        }

        return [$msg, $err];
    }

    /** @return array{0:?SupportTicketMessage,1:?string} */
    public static function staffReply(SupportTicket $ticket, User $staff, string $rawBody, bool $internal, array $attachmentIds, ?string $statusAfter, ?int $cannedId = null, ?int $sourceChatId = null): array
    {
        $body = SupportConfig::clean($rawBody, 20000);
        if ($body === '' && ! $attachmentIds) {
            return [null, 'Write a message or attach a file'];
        }
        if ($statusAfter && ! in_array($statusAfter, SupportConfig::STATUSES, true)) {
            return [null, 'Unknown status'];
        }
        $msg = null;
        $err = null;
        try {
            DB::transaction(function () use ($ticket, $staff, $body, $internal, $attachmentIds, $statusAfter, $cannedId, $sourceChatId, &$msg, &$err) {
                $t = SupportTicket::whereKey($ticket->id)->lockForUpdate()->first();
                $msg = SupportTicketMessage::create([
                    'ticket_id' => $t->id, 'author_id' => $staff->id, 'author_type' => 'staff', 'is_internal' => $internal, 'body' => $body,
                    'attachments' => [], 'canned_reply_id' => $cannedId, 'source_chat_message_id' => $sourceChatId,
                ]);
                [$ids, $e] = Attachments::claim($attachmentIds, $staff, 'ticket', (int) $t->id, (int) $msg->id, $internal);
                if ($e) {
                    $err = $e;
                    throw new \RuntimeException('attachments');
                }
                if ($ids) {
                    $msg->attachments = $ids;
                    $msg->save();
                }
                if (! $internal) {
                    $t->first_response_at = $t->first_response_at ?: now();
                    $t->last_staff_reply_at = now();
                    if (! $t->assignee_id) {
                        $t->assignee_id = $staff->id;
                        self::event($t, 'assigned', null, (string) $staff->id, (int) $staff->id, 'staff', 'Auto-assigned on first reply', true);
                    }
                }
                $to = $statusAfter ?: (in_array($t->status, ['new', 'open', 'assigned', 'reopened'], true) && ! $internal ? 'in_progress' : null);
                if ($to && $to !== $t->status) {
                    if (! self::staffMay($t->status, $to)) {
                        $err = 'Cannot move a '.$t->status.' ticket to '.$to;
                        throw new \RuntimeException('status');
                    }
                    self::applyStatus($t, $to, (int) $staff->id, 'staff', $internal ? null : 'Updated with reply');
                }
                $t->save();
                $ticket->setRawAttributes($t->getAttributes(), true);
            });
        } catch (\RuntimeException $e) {
            return [null, $err ?: $e->getMessage()];
        }
        if ($cannedId) {
            \App\Models\SupportCannedReply::whereKey($cannedId)->increment('use_count');
        }
        Audit::log((int) $staff->id, $internal ? 'support.note_added' : 'support.replied', 'support_ticket', (string) $ticket->id, [], ['messageId' => $msg->id, 'status' => $ticket->status]);
        if (! $internal) {
            if ($ticket->conversation_id && ! $sourceChatId) {
                self::mirrorToChat($ticket, $msg, true);
            }
            if (SupportConfig::get('notify_on_reply', true)) {
                Events::emit('support.ticket_replied', (int) $ticket->user_id, [
                    'number' => $ticket->number, 'subject' => $ticket->subject, 'preview' => mb_substr($body, 0, 160),
                    'entity_type' => 'support_ticket', 'entity_id' => (string) $ticket->id, 'cta_url' => self::playerUrl($ticket),
                ], "ticket:{$ticket->id}:reply:{$msg->id}");
            }
        }

        return [$msg, null];
    }

    // ================================================================== lifecycle

    public static function staffMay(string $from, string $to): bool
    {
        return in_array($to, self::STAFF_TRANSITIONS[$from] ?? [], true);
    }

    /** Staff status change (locks, validates, history, notify, audit). @return ?string error */
    public static function changeStatus(SupportTicket $ticket, string $to, User $staff, ?string $reason): ?string
    {
        if (! in_array($to, SupportConfig::STATUSES, true)) {
            return 'Unknown status';
        }
        if (in_array($to, ['escalated', 'closed', 'reopened'], true) && mb_strlen(trim((string) $reason)) < 3) {
            return 'A reason is required for this status';
        }
        $from = $ticket->status;
        $err = null;
        DB::transaction(function () use ($ticket, $to, $staff, $reason, &$err, &$from) {
            $t = SupportTicket::whereKey($ticket->id)->lockForUpdate()->first();
            $from = $t->status;
            if ($from === $to) {
                $err = 'Ticket is already '.$to;

                return;
            }
            if (! self::staffMay($from, $to)) {
                $err = 'Cannot move a '.$from.' ticket to '.$to;

                return;
            }
            if ($to === 'escalated') {
                self::applyEscalation($t, (int) $staff->id, 'staff', (string) $reason);
            } else {
                self::applyStatus($t, $to, (int) $staff->id, 'staff', $reason);
            }
            $t->save();
            $ticket->setRawAttributes($t->getAttributes(), true);
        });
        if ($err) {
            return $err;
        }
        Audit::log((int) $staff->id, 'support.status_changed', 'support_ticket', (string) $ticket->id, ['status' => $from], ['status' => $to], $reason);
        self::notifyStatus($ticket, $to, $reason);
        if ($ticket->conversation_id && in_array($to, ['resolved', 'closed'], true)) {
            SupportConversation::whereKey($ticket->conversation_id)->update(['status' => 'closed']);
        }

        return null;
    }

    /** Mutates $t (caller saves): status + timestamps + history row. */
    public static function applyStatus(SupportTicket $t, string $to, ?int $actorId, string $actorType, ?string $reason, array $meta = []): void
    {
        $from = $t->status;
        $t->status = $to;
        if ($to === 'resolved') {
            $t->resolved_at = now();
        }
        if ($to === 'closed') {
            $t->closed_at = now();
            $t->resolved_at = $t->resolved_at ?: now();
        }
        if ($to === 'reopened') {
            $t->resolved_at = null;
            $t->closed_at = null;
            $t->reopened_count = (int) $t->reopened_count + 1;
            $t->first_response_at = null;
            $t->sla_breached_at = null;
            $t->sla_due_at = SupportConfig::addSlaMinutes(now(), SupportConfig::targetMinutes('first', $t->priority));
            $t->resolution_due_at = SupportConfig::addSlaMinutes(now(), SupportConfig::targetMinutes('resolution', $t->priority));
        }
        self::event($t, 'status', $from, $to, $actorId, $actorType, $reason ? mb_substr($reason, 0, 500) : null, false, $meta);
    }

    private static function applyEscalation(SupportTicket $t, ?int $actorId, string $actorType, string $reason): void
    {
        $t->escalated_at = now();
        $t->escalation_level = (int) $t->escalation_level + 1;
        if (SupportConfig::get('escalation_bump_priority', true)) {
            $i = array_search($t->priority, SupportConfig::PRIORITIES, true);
            $next = SupportConfig::PRIORITIES[min(3, ($i === false ? 1 : $i) + 1)];
            if ($next !== $t->priority) {
                self::event($t, 'priority', $t->priority, $next, $actorId, $actorType, 'Escalation', true);
                $t->priority = $next;
            }
        }
        self::event($t, 'escalated', 'L'.($t->escalation_level - 1), 'L'.$t->escalation_level, $actorId, $actorType, $reason, true);
        if ($t->status !== 'escalated') {
            self::applyStatus($t, 'escalated', $actorId, $actorType, $reason);
        }
    }

    public static function escalate(SupportTicket $ticket, ?User $staff, string $reason): ?string
    {
        if (in_array($ticket->status, ['resolved', 'closed'], true)) {
            return 'Resolved or closed tickets cannot be escalated';
        }
        if (mb_strlen(trim($reason)) < 3) {
            return 'A reason is required';
        }
        DB::transaction(function () use ($ticket, $staff, $reason) {
            $t = SupportTicket::whereKey($ticket->id)->lockForUpdate()->first();
            self::applyEscalation($t, $staff?->id, $staff ? 'staff' : 'system', $reason);
            $t->save();
            $ticket->setRawAttributes($t->getAttributes(), true);
        });
        if ($staff) {
            Audit::log((int) $staff->id, 'support.escalated', 'support_ticket', (string) $ticket->id, [], ['level' => $ticket->escalation_level, 'priority' => $ticket->priority], $reason);
        }
        if ($ticket->assignee_id && SupportConfig::get('escalation_notify_assignee', true)) {
            self::notifyStaff($ticket, (int) $ticket->assignee_id, $reason, "ticket:{$ticket->id}:esc:{$ticket->escalation_level}");
        }

        return null;
    }

    public static function assign(SupportTicket $ticket, ?int $assigneeId, User $staff, ?string $reason): ?string
    {
        if ($assigneeId) {
            $a = User::find($assigneeId);
            if (! $a || ! AdminAccess::allows($a, 'support.view')) {
                return 'That staff member cannot handle support tickets';
            }
        }
        $before = $ticket->assignee_id;
        DB::transaction(function () use ($ticket, $assigneeId, $staff, $reason) {
            $t = SupportTicket::whereKey($ticket->id)->lockForUpdate()->first();
            $from = $t->assignee_id ? (string) $t->assignee_id : null;
            $t->assignee_id = $assigneeId;
            self::event($t, 'assigned', $from, $assigneeId ? (string) $assigneeId : null, (int) $staff->id, 'staff', $reason, true);
            if ($assigneeId && in_array($t->status, ['new', 'open', 'reopened'], true)) {
                self::applyStatus($t, 'assigned', (int) $staff->id, 'staff', null);
            }
            $t->save();
            $ticket->setRawAttributes($t->getAttributes(), true);
        });
        Audit::log((int) $staff->id, 'support.assigned', 'support_ticket', (string) $ticket->id, ['assignee' => $before], ['assignee' => $assigneeId], $reason);
        if ($assigneeId && $assigneeId !== (int) $staff->id) {
            self::notifyStaff($ticket, $assigneeId, 'Assigned to you'.($reason ? ': '.$reason : ''), "ticket:{$ticket->id}:assign:".SupportTicketEvent::where('ticket_id', $ticket->id)->max('id'));
        }

        return null;
    }

    public static function setPriority(SupportTicket $ticket, string $priority, User $staff, ?string $reason): ?string
    {
        if (! in_array($priority, SupportConfig::PRIORITIES, true)) {
            return 'Unknown priority';
        }
        if ($priority === $ticket->priority) {
            return null;
        }
        $from = $ticket->priority;
        DB::transaction(function () use ($ticket, $priority, $staff, $reason, $from) {
            $t = SupportTicket::whereKey($ticket->id)->lockForUpdate()->first();
            $t->priority = $priority;
            if (! $t->first_response_at && ! $t->sla_breached_at) { // re-target the first response SLA (never un-breach a missed target)
                $t->sla_due_at = SupportConfig::addSlaMinutes($t->created_at, SupportConfig::targetMinutes('first', $priority));
            }
            $t->resolution_due_at = SupportConfig::addSlaMinutes($t->created_at, SupportConfig::targetMinutes('resolution', $priority));
            self::event($t, 'priority', $from, $priority, (int) $staff->id, 'staff', $reason, true);
            $t->save();
            $ticket->setRawAttributes($t->getAttributes(), true);
        });
        Audit::log((int) $staff->id, 'support.priority_changed', 'support_ticket', (string) $ticket->id, ['priority' => $from], ['priority' => $priority], $reason);

        return null;
    }

    public static function setTags(SupportTicket $ticket, array $tags, User $staff): void
    {
        $clean = [];
        foreach ($tags as $tag) {
            $tag = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim((string) $tag)));
            if ($tag !== '' && strlen($tag) <= 32) {
                $clean[$tag] = true;
            }
        }
        $clean = array_slice(array_keys($clean), 0, 12);
        $before = (array) ($ticket->tags ?: []);
        if ($before === $clean) {
            return;
        }
        $ticket->tags = $clean;
        $ticket->save();
        self::event($ticket, 'tags', implode(',', $before) ?: null, implode(',', $clean) ?: null, (int) $staff->id, 'staff', null, true);
        Audit::log((int) $staff->id, 'support.tags_changed', 'support_ticket', (string) $ticket->id, ['tags' => $before], ['tags' => $clean]);
    }

    /** User reopen within the policy window. @return ?string error */
    public static function reopen(SupportTicket $ticket, User $user, string $reason): ?string
    {
        if (mb_strlen(trim($reason)) < 3) {
            return 'Tell us why the problem is not solved (min 3 characters)';
        }
        $check = self::reopenState($ticket);
        if (! $check['allowed']) {
            return $check['reason'];
        }
        DB::transaction(function () use ($ticket, $user, $reason) {
            $t = SupportTicket::whereKey($ticket->id)->lockForUpdate()->first();
            self::applyStatus($t, 'reopened', (int) $user->id, 'user', SupportConfig::clean($reason, 500));
            SupportTicketMessage::create(['ticket_id' => $t->id, 'author_id' => $user->id, 'author_type' => 'user',
                'body' => SupportConfig::clean($reason, (int) SupportConfig::get('message_max', 4000)), 'attachments' => []]);
            $t->last_user_reply_at = now();
            $t->save();
            $ticket->setRawAttributes($t->getAttributes(), true);
        });
        Events::emit('support.ticket_reopened', (int) $ticket->user_id, [
            'number' => $ticket->number, 'subject' => $ticket->subject,
            'entity_type' => 'support_ticket', 'entity_id' => (string) $ticket->id, 'cta_url' => self::playerUrl($ticket),
        ], "ticket:{$ticket->id}:reopened:{$ticket->reopened_count}");
        if ($ticket->assignee_id) {
            self::notifyStaff($ticket, (int) $ticket->assignee_id, 'Player reopened the ticket: '.mb_substr($reason, 0, 120), "ticket:{$ticket->id}:reopen-staff:{$ticket->reopened_count}");
        }

        return null;
    }

    /** @return array{allowed:bool,reason:?string,until:?string,left:int} */
    public static function reopenState(SupportTicket $t): array
    {
        $max = (int) SupportConfig::get('max_reopens', 2);
        $days = (int) SupportConfig::get('reopen_window_days', 7);
        $left = max(0, $max - (int) $t->reopened_count);
        if (! in_array($t->status, ['resolved', 'closed'], true) || $t->merged_into_id) {
            return ['allowed' => false, 'reason' => 'Only resolved tickets can be reopened', 'until' => null, 'left' => $left];
        }
        $until = $t->resolved_at ? $t->resolved_at->copy()->addDays($days) : null;
        if ($days <= 0 || ! $until || now()->gt($until)) {
            return ['allowed' => false, 'reason' => 'The reopen window has passed. Open a new ticket and mention '.$t->number.'.', 'until' => $until?->toIso8601String(), 'left' => $left];
        }
        if ($left <= 0) {
            return ['allowed' => false, 'reason' => 'This ticket was already reopened the maximum number of times. Open a new ticket.', 'until' => $until->toIso8601String(), 'left' => 0];
        }

        return ['allowed' => true, 'reason' => null, 'until' => $until->toIso8601String(), 'left' => $left];
    }

    public static function rate(SupportTicket $ticket, User $user, int $rating, ?string $comment): ?string
    {
        if (! SupportConfig::get('survey_enabled', true)) {
            return 'Ratings are turned off';
        }
        if (! in_array($ticket->status, ['resolved', 'closed'], true) || $ticket->merged_into_id) {
            return 'You can rate a ticket after it is resolved';
        }
        if ($ticket->rating) {
            return 'You already rated this ticket';
        }
        if ($rating < 1 || $rating > 5) {
            return 'Rating must be 1 to 5';
        }
        $updated = SupportTicket::whereKey($ticket->id)->whereNull('rating')->update([
            'rating' => $rating, 'rating_comment' => $comment !== null ? SupportConfig::clean($comment, 1000) : null, 'rated_at' => now(), 'updated_at' => now(),
        ]);
        if (! $updated) {
            return 'You already rated this ticket';
        }
        $ticket->refresh();
        self::event($ticket, 'rated', null, (string) $rating, (int) $user->id, 'user', null, false);

        return null;
    }

    public static function userClose(SupportTicket $ticket, User $user): ?string
    {
        if (! in_array($ticket->status, SupportConfig::ACTIVE, true) && $ticket->status !== 'resolved') {
            return 'Ticket is already closed';
        }
        DB::transaction(function () use ($ticket, $user) {
            $t = SupportTicket::whereKey($ticket->id)->lockForUpdate()->first();
            self::applyStatus($t, 'closed', (int) $user->id, 'user', 'Closed by the player');
            $t->save();
            $ticket->setRawAttributes($t->getAttributes(), true);
        });

        return null;
    }

    public static function merge(SupportTicket $source, SupportTicket $target, User $staff, string $reason): ?string
    {
        if ($source->id === $target->id) {
            return 'Choose a different ticket';
        }
        if ((int) $source->user_id !== (int) $target->user_id) {
            return 'Only tickets of the same player can be merged';
        }
        if ($target->merged_into_id || $target->status === 'closed') {
            return 'The target ticket is closed or merged';
        }
        if (mb_strlen(trim($reason)) < 3) {
            return 'A reason is required';
        }
        DB::transaction(function () use ($source, $target, $staff, $reason) {
            $s = SupportTicket::whereKey($source->id)->lockForUpdate()->first();
            $s->merged_into_id = $target->id;
            self::event($s, 'merged', null, $target->number, (int) $staff->id, 'staff', $reason, false);
            if ($s->status !== 'closed') {
                self::applyStatus($s, 'closed', (int) $staff->id, 'staff', 'Merged into '.$target->number);
            }
            $s->save();
            SupportTicketMessage::create(['ticket_id' => $target->id, 'author_id' => null, 'author_type' => 'system',
                'body' => "Ticket {$s->number} (\"{$s->subject}\") was merged into this ticket.", 'attachments' => []]);
            self::event($target, 'merged', $s->number, null, (int) $staff->id, 'staff', $reason, false);
            $source->setRawAttributes($s->getAttributes(), true);
        });
        Audit::log((int) $staff->id, 'support.merged', 'support_ticket', (string) $source->id, [], ['into' => $target->id], $reason);

        return null;
    }

    public static function setLegalHold(SupportTicket $ticket, bool $hold, User $staff, string $reason): ?string
    {
        if (mb_strlen(trim($reason)) < 3) {
            return 'A reason is required';
        }
        $before = (bool) $ticket->legal_hold;
        $ticket->legal_hold = $hold;
        $ticket->save();
        self::event($ticket, 'legal_hold', $before ? 'on' : 'off', $hold ? 'on' : 'off', (int) $staff->id, 'staff', $reason, true);
        Audit::log((int) $staff->id, 'support.legal_hold', 'support_ticket', (string) $ticket->id, ['legalHold' => $before], ['legalHold' => $hold], $reason);

        return null;
    }

    // ================================================================== live chat bridge (APK keeps using /customer-support)

    /** Convert a live-chat conversation into a ticket (history imported, later chat messages mirrored both ways). */
    public static function convertChat(SupportConversation $conv, User $staff, string $category, ?string $subject): array
    {
        $existing = SupportTicket::where('conversation_id', $conv->id)->first();
        if ($existing) {
            return [$existing, null];
        }
        $user = User::find($conv->user_id);
        if (! $user) {
            return [null, 'Player not found'];
        }
        if (! SupportConfig::category($category)) {
            $category = SupportConfig::categories(true)[0]['key'];
        }
        $cat = SupportConfig::category($category);
        $t = DB::transaction(function () use ($conv, $staff, $user, $cat, $subject) {
            $now = now();
            $t = SupportTicket::create([
                'user_id' => $user->id, 'category' => $cat['key'], 'priority' => $cat['default_priority'], 'status' => 'open',
                'subject' => SupportConfig::clean($subject ?: ($conv->subject ?: 'Live chat'), 200), 'channel' => 'chat',
                'conversation_id' => $conv->id, 'tags' => ['live-chat'], 'last_user_reply_at' => $conv->last_message_at ?: $now,
                'sla_due_at' => SupportConfig::addSlaMinutes($now, SupportConfig::targetMinutes('first', $cat['default_priority'])),
                'resolution_due_at' => SupportConfig::addSlaMinutes($now, SupportConfig::targetMinutes('resolution', $cat['default_priority'])),
            ]);
            $t->number = 'T-'.str_pad((string) $t->id, 6, '0', STR_PAD_LEFT);
            $t->save();
            foreach (SupportMessage::where('conversation_id', $conv->id)->orderBy('id')->get() as $m) {
                $att = array_values(array_filter((array) ($m->attachments ?: [])));
                $body = SupportConfig::clean((string) $m->body, 20000);
                if ($att) {
                    $body .= ($body !== '' ? "\n" : '').'[Chat attachment] '.implode(' ', array_map(fn ($a) => is_array($a) ? ($a['url'] ?? '') : (string) $a, $att));
                }
                SupportTicketMessage::create(['ticket_id' => $t->id, 'author_id' => $m->sender_id, 'author_type' => $m->is_staff ? 'staff' : 'user',
                    'body' => $body, 'attachments' => [], 'source_chat_message_id' => $m->id, 'created_at' => $m->created_at, 'updated_at' => $m->created_at]);
            }
            self::event($t, 'created', null, 'open', (int) $staff->id, 'staff', 'Converted from live chat #'.$conv->id, false, ['conversationId' => $conv->id]);

            return $t;
        });
        Audit::log((int) $staff->id, 'support.chat_converted', 'support_ticket', (string) $t->id, [], ['conversationId' => $conv->id]);

        return [$t, null];
    }

    /** Called after a live-chat message is stored (both player + staff branch). Never throws. */
    public static function mirrorFromChat(SupportMessage $m): void
    {
        try {
            $t = SupportTicket::where('conversation_id', $m->conversation_id)->whereNull('merged_into_id')->first();
            if (! $t || SupportTicketMessage::where('source_chat_message_id', $m->id)->exists()) {
                return;
            }
            $author = $m->sender_id ? User::find($m->sender_id) : null;
            if (! $author) {
                return;
            }
            $att = array_values(array_filter((array) ($m->attachments ?: [])));
            $body = (string) $m->body;
            if ($att) {
                $body .= ($body !== '' ? "\n" : '').'[Chat attachment] '.implode(' ', array_map(fn ($a) => is_array($a) ? ($a['url'] ?? '') : (string) $a, $att));
            }
            if ($m->is_staff) {
                self::staffReply($t, $author, $body, false, [], null, null, (int) $m->id);
            } else {
                if (in_array($t->status, ['resolved', 'closed'], true)) {
                    return; // chat after resolution stays in chat only
                }
                self::userReply($t, $author, $body, [], (int) $m->id);
            }
        } catch (\Throwable $e) {
            Log::warning('M18 mirrorFromChat failed: '.$e->getMessage());
        }
    }

    private static function mirrorToChat(SupportTicket $t, SupportTicketMessage $msg, bool $isStaff): void
    {
        try {
            $conv = SupportConversation::find($t->conversation_id);
            if (! $conv) {
                return;
            }
            $chat = SupportMessage::create(['conversation_id' => $conv->id, 'sender_id' => $msg->author_id, 'is_staff' => $isStaff,
                'body' => (string) $msg->body, 'attachments' => []]);
            $msg->source_chat_message_id = $chat->id;
            $msg->save();
            $conv->update(['last_message_at' => now(), 'status' => 'open'] + ($isStaff ? [] : ['user_read_at' => now()]));
        } catch (\Throwable $e) {
            Log::warning('M18 mirrorToChat failed: '.$e->getMessage());
        }
    }

    // ================================================================== scheduler

    /** SLA breach escalation, escalation rules, auto-close, waiting-user auto-resolve, retention purge, orphan cleanup. */
    public static function tick(?callable $log = null): array
    {
        $log ??= fn () => null;
        $stats = ['breached' => 0, 'ruleEscalated' => 0, 'autoClosed' => 0, 'autoResolved' => 0, 'purged' => 0, 'orphans' => 0, 'disputeDeadlines' => 0];
        if (! \App\Support\Settings::enabled('support')) {
            return $stats;
        }
        $now = now();

        // 1. first-response SLA breaches
        $breached = SupportTicket::whereIn('status', SupportConfig::ACTIVE)->whereNull('first_response_at')->whereNull('sla_breached_at')
            ->whereNull('merged_into_id')->where('sla_due_at', '<', $now)->limit(200)->get();
        foreach ($breached as $t) {
            DB::transaction(function () use ($t) {
                $row = SupportTicket::whereKey($t->id)->lockForUpdate()->first();
                if ($row->sla_breached_at || $row->first_response_at) {
                    return;
                }
                $row->sla_breached_at = now();
                self::event($row, 'sla_breach', null, 'first_response', null, 'system', 'First-response target missed', true);
                $row->save();
                $t->setRawAttributes($row->getAttributes(), true);
            });
            $stats['breached']++;
            if (SupportConfig::get('escalate_on_breach', true) && $t->status !== 'escalated') {
                self::escalate($t, null, 'First-response SLA missed');
            }
        }

        // 2. extra escalation rules (unanswered for N minutes)
        foreach ((array) SupportConfig::get('escalation_rules', []) as $rule) {
            $rule = (array) $rule;
            $mins = (int) ($rule['unanswered_minutes'] ?? 0);
            if ($mins <= 0) {
                continue;
            }
            $q = SupportTicket::whereIn('status', ['new', 'open', 'assigned', 'in_progress', 'reopened'])->whereNull('merged_into_id')
                ->where('escalation_level', 0)->where('last_user_reply_at', '<', $now->copy()->subMinutes($mins))
                ->where(fn ($w) => $w->whereNull('last_staff_reply_at')->orWhereColumn('last_staff_reply_at', '<', 'last_user_reply_at'));
            if (! empty($rule['category'])) {
                $q->where('category', (string) $rule['category']);
            }
            if (! empty($rule['priority'])) {
                $q->where('priority', (string) $rule['priority']);
            }
            foreach ($q->limit(100)->get() as $t) {
                self::escalate($t, null, 'Unanswered for '.SupportConfig::humanMinutes($mins).' (escalation rule)');
                $stats['ruleEscalated']++;
            }
        }

        // 3. auto-close resolved tickets after N days
        $closeDays = max(1, (int) SupportConfig::get('auto_close_days', 7));
        foreach (SupportTicket::where('status', 'resolved')->where('resolved_at', '<', $now->copy()->subDays($closeDays))->limit(300)->get() as $t) {
            DB::transaction(function () use ($t, $closeDays) {
                $row = SupportTicket::whereKey($t->id)->lockForUpdate()->first();
                if ($row->status !== 'resolved') {
                    return;
                }
                self::applyStatus($row, 'closed', null, 'system', "Auto-closed {$closeDays} days after resolve");
                $row->save();
            });
            $stats['autoClosed']++;
        }

        // 4. waiting-for-user auto-resolve
        $waitDays = (int) SupportConfig::get('waiting_user_autoclose_days', 0);
        if ($waitDays > 0) {
            foreach (SupportTicket::where('status', 'waiting_user')->where('last_staff_reply_at', '<', $now->copy()->subDays($waitDays))->limit(300)->get() as $t) {
                DB::transaction(function () use ($t, $waitDays) {
                    $row = SupportTicket::whereKey($t->id)->lockForUpdate()->first();
                    if ($row->status !== 'waiting_user') {
                        return;
                    }
                    self::applyStatus($row, 'resolved', null, 'system', "No reply from the player for {$waitDays} days");
                    $row->save();
                    $t->setRawAttributes($row->getAttributes(), true);
                });
                self::notifyStatus($t, 'resolved', null);
                $stats['autoResolved']++;
            }
        }

        // 5. retention purge (never legal hold, never while a linked dispute is on hold)
        $retention = (int) SupportConfig::get('retention_days', 365);
        if ($retention > 0) {
            $rows = SupportTicket::where('status', 'closed')->where('legal_hold', false)->whereNull('purged_at')
                ->where('closed_at', '<', $now->copy()->subDays($retention))->limit(100)->get();
            foreach ($rows as $t) {
                if ($t->dispute_id && Dispute::whereKey($t->dispute_id)->where('legal_hold', true)->exists()) {
                    continue;
                }
                self::purge($t);
                $stats['purged']++;
            }
        }

        // 6. orphan uploads
        $orphanHours = max(1, (int) SupportConfig::get('orphan_upload_hours', 24));
        foreach (SupportAttachment::whereNull('owner_type')->where('created_at', '<', $now->copy()->subHours($orphanHours))->limit(300)->get() as $a) {
            if ($a->path && is_file(Attachments::absPath($a))) {
                @unlink(Attachments::absPath($a));
            }
            $a->delete();
            $stats['orphans']++;
        }

        // 7. dispute deadline housekeeping (evidence window closed -> note in history once)
        $stats['disputeDeadlines'] = Disputes::tick();
        $log($stats);

        return $stats;
    }

    public static function purge(SupportTicket $t): void
    {
        DB::transaction(function () use ($t) {
            SupportTicketMessage::where('ticket_id', $t->id)->update(['body' => '[Removed under the data retention policy]', 'attachments' => json_encode([]), 'updated_at' => now()]);
            foreach (SupportAttachment::where('owner_type', 'ticket')->where('owner_id', $t->id)->whereNull('purged_at')->get() as $a) {
                Attachments::purgeFile($a);
            }
            $t->purged_at = now();
            $t->rating_comment = null;
            $t->save();
            self::event($t, 'purged', null, null, null, 'system', 'Retention policy', true);
        });
    }

    // ================================================================== serializers

    public static function sla(SupportTicket $t): array
    {
        $now = now();
        $active = in_array($t->status, SupportConfig::ACTIVE, true);
        $soon = (int) SupportConfig::get('due_soon_minutes', 60);
        $first = ['dueAt' => $t->sla_due_at?->toIso8601String(), 'doneAt' => $t->first_response_at?->toIso8601String()];
        if ($t->first_response_at) {
            $first['state'] = $t->sla_due_at && $t->first_response_at->gt($t->sla_due_at) ? 'missed' : 'met';
        } elseif (! $active) {
            $first['state'] = 'n/a';
        } elseif ($t->sla_breached_at || ($t->sla_due_at && $now->gt($t->sla_due_at))) {
            $first['state'] = 'breached';
        } elseif ($t->sla_due_at && $now->diffInMinutes($t->sla_due_at, true) <= $soon) {
            $first['state'] = 'due_soon';
        } else {
            $first['state'] = 'pending';
        }
        $res = ['dueAt' => $t->resolution_due_at?->toIso8601String(), 'doneAt' => $t->resolved_at?->toIso8601String()];
        if ($t->resolved_at) {
            $res['state'] = $t->resolution_due_at && $t->resolved_at->gt($t->resolution_due_at) ? 'missed' : 'met';
        } elseif (! $active) {
            $res['state'] = 'n/a';
        } elseif ($t->resolution_due_at && $now->gt($t->resolution_due_at)) {
            $res['state'] = 'breached';
        } elseif ($t->resolution_due_at && $now->diffInMinutes($t->resolution_due_at, true) <= $soon) {
            $res['state'] = 'due_soon';
        } else {
            $res['state'] = 'pending';
        }

        return ['firstResponse' => $first, 'resolution' => $res, 'breachedAt' => $t->sla_breached_at?->toIso8601String(),
            'targetFirstMinutes' => SupportConfig::targetMinutes('first', $t->priority)];
    }

    public static function unreadForUser(SupportTicket $t): int
    {
        return SupportTicketMessage::where('ticket_id', $t->id)->where('is_internal', false)->whereIn('author_type', ['staff', 'system'])
            ->when($t->user_read_at, fn ($q) => $q->where('created_at', '>', $t->user_read_at))->count();
    }

    public static function base(SupportTicket $t, bool $staff): array
    {
        return [
            'id' => (string) $t->id, 'number' => $t->number, 'subject' => $t->subject, 'category' => $t->category,
            'categoryLabel' => SupportConfig::categoryLabel($t->category), 'priority' => $t->priority,
            'priorityLabel' => SupportConfig::priorityLabel($t->priority), 'status' => $t->status,
            'statusLabel' => SupportConfig::statusLabel($t->status),
            'linkedType' => $t->linked_type, 'linkedId' => $t->linked_id, 'disputeId' => $t->dispute_id ? (string) $t->dispute_id : null,
            'mergedIntoId' => $t->merged_into_id ? (string) $t->merged_into_id : null, 'channel' => $t->channel,
            'sla' => self::sla($t), 'reopenedCount' => (int) $t->reopened_count,
            'rating' => $t->rating, 'ratingComment' => $t->rating_comment, 'ratedAt' => $t->rated_at?->toIso8601String(),
            'createdAt' => $t->created_at?->toIso8601String(), 'updatedAt' => $t->updated_at?->toIso8601String(),
            'resolvedAt' => $t->resolved_at?->toIso8601String(), 'closedAt' => $t->closed_at?->toIso8601String(),
            'lastUserReplyAt' => $t->last_user_reply_at?->toIso8601String(), 'lastStaffReplyAt' => $t->last_staff_reply_at?->toIso8601String(),
            'purged' => (bool) $t->purged_at,
        ] + ($staff ? [
            'userId' => (string) $t->user_id, 'assigneeId' => $t->assignee_id ? (string) $t->assignee_id : null, 'tags' => array_values((array) ($t->tags ?: [])),
            'escalationLevel' => (int) $t->escalation_level, 'escalatedAt' => $t->escalated_at?->toIso8601String(),
            'legalHold' => (bool) $t->legal_hold, 'conversationId' => $t->conversation_id ? (string) $t->conversation_id : null, 'isDemo' => (bool) $t->is_demo,
        ] : []);
    }

    public static function forUserList(SupportTicket $t): array
    {
        $last = SupportTicketMessage::where('ticket_id', $t->id)->where('is_internal', false)->orderByDesc('id')->first();

        return self::base($t, false) + [
            'unreadCount' => self::unreadForUser($t),
            'preview' => $last ? mb_substr((string) $last->body, 0, 140) : '',
            'lastFrom' => $last ? $last->author_type : null,
            'lastMessageAt' => $last?->created_at?->toIso8601String(),
        ];
    }

    public static function forUserDetail(SupportTicket $t, User $viewer): array
    {
        $msgs = SupportTicketMessage::where('ticket_id', $t->id)->where('is_internal', false)->orderBy('id')->get();

        return self::forUserList($t) + [
            'linked' => Linked::resolve($t->linked_type, $t->linked_id, null),
            'messages' => $msgs->map(fn ($m) => self::message($m, $viewer, false))->all(),
            'timeline' => self::timeline($t, false),
            'reopen' => self::reopenState($t),
            'canReply' => ! in_array($t->status, ['resolved', 'closed'], true) && ! $t->merged_into_id,
            'canRate' => (bool) SupportConfig::get('survey_enabled', true) && in_array($t->status, ['resolved', 'closed'], true) && ! $t->rating && ! $t->merged_into_id,
            'surveyQuestion' => (string) SupportConfig::get('survey_question', ''),
            'dispute' => $t->dispute_id ? Disputes::summary(Dispute::find($t->dispute_id)) : null,
        ];
    }

    public static function message(SupportTicketMessage $m, User $viewer, bool $staff): array
    {
        static $names = [];
        $name = null;
        if ($m->author_type === 'staff') {
            if ($staff) {
                $names[$m->author_id] ??= User::whereKey($m->author_id)->value('username');
                $name = $names[$m->author_id] ?: 'Staff';
            } else {
                $name = 'BattleAsia Support';
            }
        } elseif ($m->author_type === 'user') {
            $names[$m->author_id] ??= User::whereKey($m->author_id)->value('username');
            $name = $names[$m->author_id] ?: 'Player';
        } else {
            $name = 'System';
        }

        return [
            'id' => (string) $m->id, 'authorType' => $m->author_type, 'authorName' => $name,
            'mine' => (int) $m->author_id === (int) $viewer->id, 'isInternal' => (bool) $m->is_internal, 'body' => (string) $m->body,
            'attachments' => Attachments::serializeMany((array) ($m->attachments ?: []), $viewer, $staff),
            'viaChat' => (bool) $m->source_chat_message_id, 'createdAt' => $m->created_at?->toIso8601String(),
        ] + ($staff ? ['authorId' => $m->author_id ? (string) $m->author_id : null] : []);
    }

    public static function timeline(SupportTicket $t, bool $staff): array
    {
        $rows = SupportTicketEvent::where('ticket_id', $t->id)->when(! $staff, fn ($q) => $q->where('is_internal', false))->orderBy('id')->get();
        $actorIds = $rows->pluck('actor_id')->filter()->unique()->all();
        $names = $staff ? User::whereIn('id', $actorIds)->pluck('username', 'id') : collect();

        return $rows->map(function (SupportTicketEvent $e) use ($staff, $names) {
            $publicReason = in_array($e->type, ['created', 'reopened', 'rated', 'merged'], true)
                || $e->actor_type === 'user'
                || ($e->type === 'status' && in_array($e->to_value, ['waiting_user', 'resolved', 'closed', 'reopened'], true));
            $actor = match ($e->actor_type) {
                'user' => $staff ? ($names[$e->actor_id] ?? 'Player') : 'You',
                'staff' => $staff ? ($names[$e->actor_id] ?? 'Staff') : 'Support team',
                default => 'System',
            };

            return [
                'id' => (string) $e->id, 'type' => $e->type, 'from' => $e->from_value, 'to' => $e->to_value,
                'fromLabel' => $e->type === 'status' && $e->from_value ? SupportConfig::statusLabel($e->from_value) : $e->from_value,
                'toLabel' => $e->type === 'status' && $e->to_value ? SupportConfig::statusLabel($e->to_value) : $e->to_value,
                'actorType' => $e->actor_type, 'actorName' => $actor, 'reason' => ($staff || $publicReason) ? $e->reason : null,
                'isInternal' => (bool) $e->is_internal, 'at' => $e->created_at?->toIso8601String(),
            ] + ($staff ? ['actorId' => $e->actor_id ? (string) $e->actor_id : null, 'meta' => $e->meta] : []);
        })->all();
    }

    // ================================================================== helpers

    public static function event(SupportTicket $t, string $type, ?string $from, ?string $to, ?int $actorId, string $actorType, ?string $reason = null, bool $internal = false, array $meta = []): void
    {
        SupportTicketEvent::create([
            'ticket_id' => $t->id, 'type' => $type, 'from_value' => $from !== null ? mb_substr($from, 0, 64) : null, 'to_value' => $to !== null ? mb_substr($to, 0, 64) : null,
            'actor_id' => $actorId, 'actor_type' => $actorType, 'reason' => $reason !== null ? mb_substr($reason, 0, 500) : null,
            'is_internal' => $internal, 'meta' => array_filter($meta, fn ($v) => $v !== null) ?: null, 'created_at' => now(),
        ]);
    }

    public static function notifyStatus(SupportTicket $t, string $to, ?string $reason): void
    {
        if ($to === 'resolved') {
            Events::emit('support.ticket_resolved', (int) $t->user_id, [
                'number' => $t->number, 'subject' => $t->subject, 'reopen_days' => (string) SupportConfig::get('reopen_window_days', 7),
                'entity_type' => 'support_ticket', 'entity_id' => (string) $t->id, 'cta_url' => self::playerUrl($t),
            ], "ticket:{$t->id}:resolved:{$t->reopened_count}");

            return;
        }
        if (! SupportConfig::get('notify_on_status', true) || in_array($to, ['assigned', 'in_progress', 'open', 'escalated'], true)) {
            return; // internal workflow steps are not pushed to the player
        }
        $publicReason = in_array($to, ['waiting_user', 'closed', 'reopened'], true) ? (string) $reason : '';
        Events::emit('support.ticket_status_changed', (int) $t->user_id, [
            'number' => $t->number, 'subject' => $t->subject, 'status' => SupportConfig::statusLabel($to), 'reason' => $publicReason,
            'entity_type' => 'support_ticket', 'entity_id' => (string) $t->id, 'cta_url' => self::playerUrl($t),
        ], "ticket:{$t->id}:status:{$to}:".SupportTicketEvent::where('ticket_id', $t->id)->max('id'));
    }

    public static function notifyStaff(SupportTicket $t, int $staffId, string $reason, string $key): void
    {
        try {
            Events::emit('support.staff_escalation', $staffId, [
                'number' => $t->number, 'subject' => $t->subject, 'priority' => SupportConfig::priorityLabel($t->priority), 'reason' => mb_substr($reason, 0, 200),
                'entity_type' => 'support_ticket', 'entity_id' => (string) $t->id,
                'cta_url' => rtrim((string) env('ADMIN_APP_URL', 'https://admin.battleasia.gg'), '/').'/support/tickets/'.$t->id,
            ], $key);
        } catch (\Throwable $e) {
            Log::warning('M18 notifyStaff failed: '.$e->getMessage());
        }
    }

    public static function playerUrl(SupportTicket $t): string
    {
        return rtrim((string) env('PLAYER_APP_URL', 'https://battleasia.gg'), '/').'/user/support/tickets/'.$t->id;
    }
}
