<?php

namespace App\Http\Controllers\Api\M18;

use App\Http\Controllers\Controller;
use App\Models\Dispute;
use App\Models\DisputeOutcome;
use App\Models\SupportCannedReply;
use App\Models\SupportConversation;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M16\Mask;
use App\Support\M18\Disputes;
use App\Support\M18\Linked;
use App\Support\M18\SupportConfig;
use App\Support\M18\Tickets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Module 18 — staff workspace (behind jwt.admin). Permission keys:
 *   support.view (queues, tickets, customer history) · support.reply (reply, notes, status, priority, tags, escalate, merge)
 *   support.assign · support.disputes (dispute desk, notes, status) · support.decide (decisions + appeals)
 *   support.refund (execute refunds / corrections) · support.manage (canned replies, help center, legal hold, settings)
 */
class AdminSupportDeskController extends Controller
{
    private function ok(mixed $data, int $code = 200): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $data], $code);
    }

    private function fail(string $message, int $code = 400, array $errors = []): JsonResponse
    {
        return response()->json(['status' => false, 'message' => $message] + ($errors ? ['errors' => $errors] : []), $code);
    }

    private function staff(Request $r): User
    {
        return $r->attributes->get('authUser');
    }

    private function ticketOr404(string $id): SupportTicket|JsonResponse
    {
        return SupportTicket::find((int) $id) ?? $this->fail('Ticket not found', 404);
    }

    private function staffNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        return $ids ? User::whereIn('id', $ids)->pluck('username', 'id')->all() : [];
    }

    // ================================================================== queues

    /** GET /v3/support/tickets?queue&status&priority&category&assignee&tag&q&sla&linkedType&channel&demo&sort&page&perPage */
    public function tickets(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.view')) {
            return $deny;
        }
        $me = (int) $this->staff($r)->id;
        $q = SupportTicket::query()->whereNull('merged_into_id');
        $queue = (string) $r->query('queue', 'active');
        match ($queue) {
            'active' => $q->whereIn('status', SupportConfig::ACTIVE),
            'mine' => $q->where('assignee_id', $me)->whereIn('status', SupportConfig::ACTIVE),
            'unassigned' => $q->whereNull('assignee_id')->whereIn('status', SupportConfig::ACTIVE),
            'escalated' => $q->where('status', 'escalated'),
            'waiting' => $q->where('status', 'waiting_user'),
            'breached' => $q->whereIn('status', SupportConfig::ACTIVE)->where(fn ($w) => $w->whereNotNull('sla_breached_at')
                ->orWhere(fn ($x) => $x->whereNull('first_response_at')->where('sla_due_at', '<', now()))
                ->orWhere('resolution_due_at', '<', now())),
            'resolved' => $q->where('status', 'resolved'),
            'closed' => $q->where('status', 'closed'),
            default => null,
        };
        foreach (['status' => 'status', 'priority' => 'priority', 'category' => 'category', 'linkedType' => 'linked_type', 'channel' => 'channel'] as $param => $col) {
            if (($v = (string) $r->query($param, '')) !== '') {
                $q->whereIn($col, explode(',', $v));
            }
        }
        if (($a = (string) $r->query('assignee', '')) !== '') {
            $a === 'none' ? $q->whereNull('assignee_id') : $q->where('assignee_id', $a === 'me' ? $me : (int) $a);
        }
        if (($tag = (string) $r->query('tag', '')) !== '') {
            $tag = preg_replace('/[^a-z0-9_-]/', '', strtolower($tag));
            $q->whereRaw((DB::getDriverName() === 'pgsql' ? 'CAST(tags AS TEXT)' : 'CAST(tags AS CHAR)').' LIKE ?', ['%"'.$tag.'"%']);
        }
        if (($sla = (string) $r->query('sla', '')) === 'due_soon') {
            $soon = now()->addMinutes((int) SupportConfig::get('due_soon_minutes', 60));
            $q->whereNull('first_response_at')->whereBetween('sla_due_at', [now(), $soon]);
        } elseif ($sla === 'breached') {
            $q->whereNotNull('sla_breached_at');
        }
        if ($r->has('demo')) {
            $q->where('is_demo', $r->boolean('demo'));
        }
        if (($term = trim((string) $r->query('q', ''))) !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower(mb_substr($term, 0, 80))).'%';
            $userIds = User::whereRaw('LOWER(username) LIKE ?', [$like])->orWhereRaw('LOWER(email) LIKE ?', [$like])->limit(200)->pluck('id');
            $msgTickets = SupportTicketMessage::whereRaw('LOWER(body) LIKE ?', [$like])->limit(300)->pluck('ticket_id');
            $q->where(fn ($w) => $w->whereRaw('LOWER(number) LIKE ?', [$like])->orWhereRaw('LOWER(subject) LIKE ?', [$like])
                ->orWhereIn('user_id', $userIds)->orWhereIn('id', $msgTickets)->orWhere('linked_id', $term));
        }
        $counts = [];
        $base = SupportTicket::query()->whereNull('merged_into_id');
        $counts['active'] = (clone $base)->whereIn('status', SupportConfig::ACTIVE)->count();
        $counts['mine'] = (clone $base)->where('assignee_id', $me)->whereIn('status', SupportConfig::ACTIVE)->count();
        $counts['unassigned'] = (clone $base)->whereNull('assignee_id')->whereIn('status', SupportConfig::ACTIVE)->count();
        $counts['escalated'] = (clone $base)->where('status', 'escalated')->count();
        $counts['waiting'] = (clone $base)->where('status', 'waiting_user')->count();
        $counts['breached'] = (clone $base)->whereIn('status', SupportConfig::ACTIVE)->where(fn ($w) => $w->whereNotNull('sla_breached_at')
            ->orWhere(fn ($x) => $x->whereNull('first_response_at')->where('sla_due_at', '<', now()))->orWhere('resolution_due_at', '<', now()))->count();
        $counts['resolved'] = (clone $base)->where('status', 'resolved')->count();
        $counts['closed'] = (clone $base)->where('status', 'closed')->count();

        $per = max(10, min(100, (int) $r->query('perPage', 25)));
        $page = max(1, (int) $r->query('page', 1));
        $total = (clone $q)->count();
        $sort = (string) $r->query('sort', 'sla');
        if ($sort === 'newest') {
            $q->orderByDesc('id');
        } elseif ($sort === 'updated') {
            $q->orderByDesc('updated_at');
        } else {
            $q->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")
                ->orderByRaw('CASE WHEN first_response_at IS NULL THEN sla_due_at ELSE resolution_due_at END ASC')->orderBy('id');
        }
        $rows = $q->forPage($page, $per)->get();
        $users = User::whereIn('id', $rows->pluck('user_id'))->get(['id', 'username', 'email', 'avatar'])->keyBy('id');
        $names = $this->staffNames($rows->pluck('assignee_id')->all());

        return $this->ok([
            'results' => $rows->map(function (SupportTicket $t) use ($users, $names) {
                $u = $users->get($t->user_id);
                $last = SupportTicketMessage::where('ticket_id', $t->id)->orderByDesc('id')->first();

                return Tickets::base($t, true) + [
                    'username' => $u?->username, 'email' => $u ? Mask::email((string) $u->email) : null, 'avatar' => $u?->avatar,
                    'assigneeName' => $t->assignee_id ? ($names[$t->assignee_id] ?? null) : null,
                    'preview' => $last ? mb_substr((string) $last->body, 0, 140) : '', 'lastFrom' => $last?->author_type, 'lastInternal' => (bool) $last?->is_internal,
                    'messageCount' => SupportTicketMessage::where('ticket_id', $t->id)->count(),
                ];
            })->all(),
            'total' => $total, 'page' => $page, 'perPage' => $per, 'counts' => $counts,
        ]);
    }

    /** GET /v3/support/tickets/{id} — full ticket incl. internal notes, history, customer history, staff list. */
    public function ticket(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.view')) {
            return $deny;
        }
        $t = $this->ticketOr404($id);
        if ($t instanceof JsonResponse) {
            return $t;
        }
        $viewer = $this->staff($r);
        $u = User::find($t->user_id);
        $history = SupportTicket::where('user_id', $t->user_id)->where('id', '!=', $t->id)->orderByDesc('id')->limit(10)->get();
        $msgs = SupportTicketMessage::where('ticket_id', $t->id)->orderBy('id')->get();
        $names = $this->staffNames([$t->assignee_id]);

        return $this->ok(Tickets::base($t, true) + [
            'assigneeName' => $t->assignee_id ? ($names[$t->assignee_id] ?? null) : null,
            'user' => $u ? ['id' => (string) $u->id, 'username' => $u->username, 'displayName' => $u->display_name, 'email' => Mask::email((string) $u->email),
                'avatar' => $u->avatar, 'balance' => (float) $u->balance, 'status' => $u->status, 'joinedAt' => $u->created_at?->toIso8601String(),
                'lastSeenAt' => $u->last_seen_at ? (string) $u->last_seen_at : null, 'kycStatus' => $u->kyc_status, 'locked' => (bool) $u->locked_at] : null,
            'linked' => Linked::resolve($t->linked_type, $t->linked_id, null),
            'messages' => $msgs->map(fn ($m) => Tickets::message($m, $viewer, true))->all(),
            'timeline' => Tickets::timeline($t, true),
            'customerHistory' => [
                'tickets' => $history->map(fn ($h) => ['id' => (string) $h->id, 'number' => $h->number, 'subject' => $h->subject, 'status' => $h->status,
                    'statusLabel' => SupportConfig::statusLabel($h->status), 'category' => $h->category, 'rating' => $h->rating, 'createdAt' => $h->created_at?->toIso8601String()])->all(),
                'ticketCount' => SupportTicket::where('user_id', $t->user_id)->count(),
                'disputes' => Dispute::where('user_id', $t->user_id)->orderByDesc('id')->limit(5)->get()->map(fn ($d) => Disputes::summary($d))->all(),
                'avgRating' => round((float) SupportTicket::where('user_id', $t->user_id)->whereNotNull('rating')->avg('rating'), 2) ?: null,
                'chats' => SupportConversation::where('user_id', $t->user_id)->count(),
            ],
            'dispute' => $t->dispute_id ? Disputes::summary(Dispute::find($t->dispute_id)) : null,
            'allowedStatuses' => array_values(array_filter(SupportConfig::STATUSES, fn ($s) => Tickets::staffMay($t->status, $s))),
            'reopen' => Tickets::reopenState($t),
        ]);
    }

    /** POST /v3/support/tickets {userId, category, subject, body, priority?, linkedType?, linkedId?} — open a ticket on behalf of a player. */
    public function createForUser(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.reply')) {
            return $deny;
        }
        $u = User::find((int) $r->input('userId'));
        if (! $u) {
            return $this->fail('Player not found', 422, ['userId' => 'Player not found']);
        }
        [$t, $err, $fields] = Tickets::safeCreate($u, $r->only(['category', 'subject', 'body', 'priority', 'linkedType', 'linkedId']), 'staff', $this->staff($r));

        return $t ? $this->ok(['id' => (string) $t->id, 'number' => $t->number], 201) : $this->fail((string) $err, 422, $fields);
    }

    /** POST /v3/support/tickets/{id}/messages {body, internal, attachmentIds[], statusAfter?, cannedReplyId?} */
    public function reply(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.reply')) {
            return $deny;
        }
        $t = $this->ticketOr404($id);
        if ($t instanceof JsonResponse) {
            return $t;
        }
        if ($t->merged_into_id) {
            return $this->fail('Ticket was merged; reply on the target ticket', 409);
        }
        $status = $r->input('statusAfter') ?: null;
        if (in_array($status, ['escalated', 'closed', 'reopened'], true)) {
            return $this->fail('Use the status action for that change (a reason is required)', 422);
        }
        [$msg, $err] = Tickets::staffReply($t, $this->staff($r), (string) $r->input('body', ''), $r->boolean('internal'),
            (array) $r->input('attachmentIds', []), $status, $r->input('cannedReplyId') ? (int) $r->input('cannedReplyId') : null);
        if (! $msg) {
            return $this->fail((string) $err, 422);
        }
        if ($status === 'resolved') {
            Tickets::notifyStatus($t->fresh(), 'resolved', null);
        }

        return $this->ticket($r, $id);
    }

    /** POST /v3/support/tickets/{id}/status {status, reason} */
    public function status(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.reply')) {
            return $deny;
        }
        $t = $this->ticketOr404($id);
        if ($t instanceof JsonResponse) {
            return $t;
        }
        if ($err = Tickets::changeStatus($t, (string) $r->input('status', ''), $this->staff($r), $r->input('reason'))) {
            return $this->fail($err, 422);
        }

        return $this->ticket($r, $id);
    }

    /** POST /v3/support/tickets/{id}/assign {assigneeId|null, reason?} */
    public function assign(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.assign')) {
            return $deny;
        }
        $t = $this->ticketOr404($id);
        if ($t instanceof JsonResponse) {
            return $t;
        }
        $aid = $r->input('assigneeId');
        $aid = $aid === 'me' ? (int) $this->staff($r)->id : ($aid ? (int) $aid : null);
        if ($err = Tickets::assign($t, $aid, $this->staff($r), $r->input('reason'))) {
            return $this->fail($err, 422);
        }

        return $this->ticket($r, $id);
    }

    /** POST /v3/support/tickets/{id}/priority {priority, reason?} */
    public function priority(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.reply')) {
            return $deny;
        }
        $t = $this->ticketOr404($id);
        if ($t instanceof JsonResponse) {
            return $t;
        }
        if ($err = Tickets::setPriority($t, (string) $r->input('priority', ''), $this->staff($r), $r->input('reason'))) {
            return $this->fail($err, 422);
        }

        return $this->ticket($r, $id);
    }

    /** PUT /v3/support/tickets/{id}/tags {tags[]} */
    public function tags(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.reply')) {
            return $deny;
        }
        $t = $this->ticketOr404($id);
        if ($t instanceof JsonResponse) {
            return $t;
        }
        Tickets::setTags($t, (array) $r->input('tags', []), $this->staff($r));

        return $this->ticket($r, $id);
    }

    /** POST /v3/support/tickets/{id}/escalate {reason} */
    public function escalate(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.reply')) {
            return $deny;
        }
        $t = $this->ticketOr404($id);
        if ($t instanceof JsonResponse) {
            return $t;
        }
        if ($err = Tickets::escalate($t, $this->staff($r), (string) $r->input('reason', ''))) {
            return $this->fail($err, 422);
        }

        return $this->ticket($r, $id);
    }

    /** POST /v3/support/tickets/{id}/merge {targetId|targetNumber, reason} */
    public function merge(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.reply')) {
            return $deny;
        }
        $t = $this->ticketOr404($id);
        if ($t instanceof JsonResponse) {
            return $t;
        }
        $target = $r->input('targetNumber') ? SupportTicket::where('number', strtoupper(trim((string) $r->input('targetNumber'))))->first()
            : SupportTicket::find((int) $r->input('targetId'));
        if (! $target) {
            return $this->fail('Target ticket not found', 422, ['target' => 'Target ticket not found']);
        }
        if ($err = Tickets::merge($t, $target, $this->staff($r), (string) $r->input('reason', ''))) {
            return $this->fail($err, 422);
        }

        return $this->ticket($r, (string) $target->id);
    }

    /** POST /v3/support/tickets/{id}/legal-hold {hold, reason} */
    public function legalHold(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.manage')) {
            return $deny;
        }
        $t = $this->ticketOr404($id);
        if ($t instanceof JsonResponse) {
            return $t;
        }
        if ($err = Tickets::setLegalHold($t, $r->boolean('hold'), $this->staff($r), (string) $r->input('reason', ''))) {
            return $this->fail($err, 422);
        }

        return $this->ticket($r, $id);
    }

    /** POST /v3/support/tickets/{id}/dispute {reason} — open a dispute case from the ticket. */
    public function toDispute(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.disputes')) {
            return $deny;
        }
        $t = $this->ticketOr404($id);
        if ($t instanceof JsonResponse) {
            return $t;
        }
        if (mb_strlen(trim((string) $r->input('reason', ''))) < 5) {
            return $this->fail('A reason is required (min 5 characters)', 422);
        }
        [$d, $err] = Disputes::fromTicket($t, $this->staff($r), (string) $r->input('reason'));

        return $d ? $this->ok(['id' => (string) $d->id, 'caseNumber' => $d->case_number], 201) : $this->fail((string) $err, 422);
    }

    /** POST /v3/support/tickets/bulk {ids[], action: assign|status|priority|tag, value, reason?} */
    public function bulk(Request $r): JsonResponse
    {
        $action = (string) $r->input('action', '');
        $perm = $action === 'assign' ? 'support.assign' : 'support.reply';
        if ($deny = AdminAccess::deny($r, $perm)) {
            return $deny;
        }
        $ids = array_slice(array_values(array_unique(array_map('intval', (array) $r->input('ids', [])))), 0, 100);
        if (! $ids || ! in_array($action, ['assign', 'status', 'priority', 'tag'], true)) {
            return $this->fail('Choose tickets and an action', 422);
        }
        $value = $r->input('value');
        $staff = $this->staff($r);
        $done = 0;
        $errors = [];
        foreach (SupportTicket::whereIn('id', $ids)->get() as $t) {
            $err = match ($action) {
                'assign' => Tickets::assign($t, $value === 'me' ? (int) $staff->id : ($value ? (int) $value : null), $staff, $r->input('reason') ?: 'Bulk assign'),
                'status' => Tickets::changeStatus($t, (string) $value, $staff, $r->input('reason')),
                'priority' => Tickets::setPriority($t, (string) $value, $staff, $r->input('reason') ?: 'Bulk priority'),
                'tag' => (function () use ($t, $value, $staff) {
                    Tickets::setTags($t, [...(array) ($t->tags ?: []), (string) $value], $staff);

                    return null;
                })(),
            };
            $err ? $errors[$t->number] = $err : $done++;
        }

        return $this->ok(['updated' => $done, 'errors' => (object) $errors]);
    }

    /** POST /v3/support/conversations/{id}/convert {category, subject?} — wrap a live chat as a ticket. */
    public function convertChat(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.reply')) {
            return $deny;
        }
        $c = SupportConversation::find((int) $id);
        if (! $c) {
            return $this->fail('Conversation not found', 404);
        }
        [$t, $err] = Tickets::convertChat($c, $this->staff($r), (string) $r->input('category', ''), $r->input('subject'));

        return $t ? $this->ok(['id' => (string) $t->id, 'number' => $t->number], 201) : $this->fail((string) $err, 422);
    }

    /** GET /v3/support/conversations/{id}/ticket — is this chat wrapped? */
    public function chatTicket(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.view')) {
            return $deny;
        }
        $t = SupportTicket::where('conversation_id', (int) $id)->first();

        return $this->ok($t ? ['id' => (string) $t->id, 'number' => $t->number, 'status' => $t->status] : null);
    }

    // ================================================================== staff, workload

    /** GET /v3/support/staff — assignable staff + open load. */
    public function staffList(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.view')) {
            return $deny;
        }
        $staff = User::whereIn('role_type', ['admin', 'official', 'agent'])->orderBy('username')->limit(300)->get(['id', 'username', 'avatar', 'role_type', 'role_permissions', 'role_name']);
        $load = SupportTicket::whereIn('status', SupportConfig::ACTIVE)->whereNotNull('assignee_id')->selectRaw('assignee_id, count(*) as n')->groupBy('assignee_id')->pluck('n', 'assignee_id');

        return $this->ok($staff->filter(fn ($u) => AdminAccess::allows($u, 'support.view'))->map(fn ($u) => [
            'id' => (string) $u->id, 'username' => $u->username, 'avatar' => $u->avatar, 'role' => $u->role_name ?: $u->role_type,
            'open' => (int) ($load[$u->id] ?? 0), 'canDecide' => AdminAccess::allows($u, 'support.decide'),
            'canReviewDisputes' => AdminAccess::allows($u, 'support.disputes'),
        ])->values()->all());
    }

    /** GET /v3/support/workload?days=30 — per-agent open/SLA/CSAT + totals. */
    public function workload(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.view')) {
            return $deny;
        }
        $days = max(1, min(365, (int) $r->query('days', 30)));
        $since = now()->subDays($days);
        $active = SupportTicket::whereIn('status', SupportConfig::ACTIVE)->whereNull('merged_into_id')->get(['id', 'assignee_id', 'priority', 'status', 'sla_due_at', 'first_response_at', 'sla_breached_at', 'resolution_due_at', 'created_at']);
        $recent = SupportTicket::where('created_at', '>=', $since)->whereNull('merged_into_id')->get(['id', 'assignee_id', 'status', 'rating', 'first_response_at', 'created_at', 'resolved_at', 'sla_breached_at', 'category']);
        $agents = [];
        $touch = function ($id) use (&$agents) {
            $k = $id ? (string) $id : 'unassigned';
            $agents[$k] ??= ['assigneeId' => $id ? (string) $id : null, 'open' => 0, 'breachedOpen' => 0, 'escalated' => 0, 'waitingUser' => 0,
                'resolved' => 0, 'ratings' => 0, 'ratingSum' => 0, 'firstResponseMinutes' => [], 'breachedTotal' => 0];

            return $k;
        };
        foreach ($active as $t) {
            $k = $touch($t->assignee_id);
            $agents[$k]['open']++;
            $breached = $t->sla_breached_at || (! $t->first_response_at && $t->sla_due_at && now()->gt($t->sla_due_at)) || ($t->resolution_due_at && now()->gt($t->resolution_due_at));
            $agents[$k]['breachedOpen'] += $breached ? 1 : 0;
            $agents[$k]['escalated'] += $t->status === 'escalated' ? 1 : 0;
            $agents[$k]['waitingUser'] += $t->status === 'waiting_user' ? 1 : 0;
        }
        foreach ($recent as $t) {
            $k = $touch($t->assignee_id);
            $agents[$k]['resolved'] += in_array($t->status, ['resolved', 'closed'], true) ? 1 : 0;
            if ($t->rating) {
                $agents[$k]['ratings']++;
                $agents[$k]['ratingSum'] += (int) $t->rating;
            }
            if ($t->first_response_at) {
                $agents[$k]['firstResponseMinutes'][] = $t->created_at->diffInMinutes($t->first_response_at, true);
            }
            $agents[$k]['breachedTotal'] += $t->sla_breached_at ? 1 : 0;
        }
        $names = $this->staffNames(array_keys($agents));
        $rows = [];
        foreach ($agents as $a) {
            $fr = $a['firstResponseMinutes'];
            sort($fr);
            $rows[] = ['assigneeId' => $a['assigneeId'], 'name' => $a['assigneeId'] ? ($names[(int) $a['assigneeId']] ?? 'Staff #'.$a['assigneeId']) : 'Unassigned',
                'open' => $a['open'], 'breachedOpen' => $a['breachedOpen'], 'escalated' => $a['escalated'], 'waitingUser' => $a['waitingUser'],
                'resolved' => $a['resolved'], 'csat' => $a['ratings'] ? round($a['ratingSum'] / $a['ratings'], 2) : null, 'ratings' => $a['ratings'],
                'medianFirstResponseMinutes' => $fr ? (int) $fr[intdiv(count($fr), 2)] : null, 'breachedTotal' => $a['breachedTotal']];
        }
        usort($rows, fn ($x, $y) => $y['open'] <=> $x['open']);
        $rated = $recent->whereNotNull('rating');
        $frAll = $recent->filter(fn ($t) => $t->first_response_at)->map(fn ($t) => $t->created_at->diffInMinutes($t->first_response_at, true))->sort()->values();
        $dist = [];
        foreach ([1, 2, 3, 4, 5] as $s) {
            $dist[(string) $s] = $rated->where('rating', $s)->count();
        }
        $byStatus = [];
        foreach (SupportConfig::STATUSES as $s) {
            $byStatus[$s] = SupportTicket::where('status', $s)->whereNull('merged_into_id')->count();
        }
        $byCategory = SupportTicket::whereIn('status', SupportConfig::ACTIVE)->selectRaw('category, count(*) as n')->groupBy('category')->pluck('n', 'category');

        return $this->ok([
            'days' => $days, 'agents' => $rows,
            'totals' => [
                'open' => $active->count(), 'unassigned' => $active->whereNull('assignee_id')->count(),
                'breachedOpen' => array_sum(array_column($rows, 'breachedOpen')), 'escalated' => $active->where('status', 'escalated')->count(),
                'created' => $recent->count(), 'resolved' => $recent->whereIn('status', ['resolved', 'closed'])->count(),
                'csat' => $rated->count() ? round($rated->avg('rating'), 2) : null, 'ratings' => $rated->count(),
                'csatPositivePct' => $rated->count() ? (int) round($rated->where('rating', '>=', 4)->count() * 100 / $rated->count()) : null,
                'medianFirstResponseMinutes' => $frAll->count() ? (int) $frAll[intdiv($frAll->count(), 2)] : null,
                'slaMetPct' => $recent->count() ? (int) round(($recent->count() - $recent->whereNotNull('sla_breached_at')->count()) * 100 / $recent->count()) : null,
                'openDisputes' => Dispute::whereIn('status', Disputes::ACTIVE)->count(),
                'pendingAppeals' => Dispute::where('appeal_status', 'pending')->count(),
                'pendingOutcomes' => DisputeOutcome::where('status', 'pending')->count(),
            ],
            'ratingDistribution' => $dist, 'byStatus' => $byStatus, 'byCategory' => $byCategory,
            'generatedAt' => now()->toIso8601String(),
        ]);
    }

    // ================================================================== canned replies

    public function canned(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.view')) {
            return $deny;
        }
        $q = SupportCannedReply::query()->orderBy('category')->orderBy('title');
        if (! $r->boolean('all')) {
            $q->where('is_active', true);
        }

        return $this->ok($q->get()->map(fn ($c) => ['id' => (string) $c->id, 'title' => $c->title, 'category' => $c->category, 'locale' => $c->locale,
            'body' => $c->body, 'shortcut' => $c->shortcut, 'isActive' => (bool) $c->is_active, 'useCount' => (int) $c->use_count,
            'updatedAt' => $c->updated_at?->toIso8601String()])->all());
    }

    public function saveCanned(Request $r, ?string $id = null): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.manage')) {
            return $deny;
        }
        $c = $id ? SupportCannedReply::find((int) $id) : new SupportCannedReply();
        if (! $c) {
            return $this->fail('Canned reply not found', 404);
        }
        $title = trim(strip_tags((string) $r->input('title', $c->title)));
        $body = SupportConfig::clean((string) $r->input('body', $c->body), 8000);
        $errors = [];
        if (mb_strlen($title) < 2) {
            $errors['title'] = 'Title is required';
        }
        if (mb_strlen($body) < 5) {
            $errors['body'] = 'Body is required (min 5 characters)';
        }
        $cat = $r->has('category') ? ($r->input('category') ?: null) : $c->category;
        if ($cat && ! SupportConfig::category((string) $cat)) {
            $errors['category'] = 'Unknown category';
        }
        if ($errors) {
            return $this->fail('Please fix the highlighted fields', 422, $errors);
        }
        $before = $c->exists ? $c->only(['title', 'body', 'is_active']) : [];
        $c->fill(['title' => mb_substr($title, 0, 120), 'body' => $body, 'category' => $cat,
            'locale' => in_array($r->input('locale', $c->locale ?: 'en'), ['en', 'bn', 'zh', 'hi', 'ur'], true) ? $r->input('locale', $c->locale ?: 'en') : 'en',
            'shortcut' => mb_substr(preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $r->input('shortcut', $c->shortcut))), 0, 40) ?: null,
            'is_active' => $r->has('isActive') ? $r->boolean('isActive') : ($c->is_active ?? true),
            'updated_by' => AdminAccess::actorId($r)]);
        if (! $c->exists) {
            $c->created_by = AdminAccess::actorId($r);
        }
        $c->save();
        Audit::log(AdminAccess::actorId($r), $id ? 'support.canned_updated' : 'support.canned_created', 'support_canned_reply', (string) $c->id, $before, $c->only(['title', 'body', 'is_active']));

        return $this->ok(['id' => (string) $c->id], $id ? 200 : 201);
    }

    public function deleteCanned(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.manage')) {
            return $deny;
        }
        $c = SupportCannedReply::find((int) $id);
        if (! $c) {
            return $this->fail('Canned reply not found', 404);
        }
        $c->is_active = false;
        $c->save();
        Audit::log(AdminAccess::actorId($r), 'support.canned_disabled', 'support_canned_reply', (string) $c->id, ['is_active' => true], ['is_active' => false]);

        return $this->ok(['disabled' => true]);
    }

    // ================================================================== disputes desk

    /** GET /v3/support/disputes?status&queue&reviewer&linkedType&q&page */
    public function disputes(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.disputes')) {
            return $deny;
        }
        $me = (int) $this->staff($r)->id;
        $q = Dispute::query();
        $queue = (string) $r->query('queue', 'active');
        match ($queue) {
            'active' => $q->whereIn('status', Disputes::ACTIVE),
            'mine' => $q->where(fn ($w) => $w->where('reviewer_id', $me)->orWhere('appeal_reviewer_id', $me))->whereIn('status', Disputes::ACTIVE),
            'unassigned' => $q->whereNull('reviewer_id')->whereIn('status', Disputes::ACTIVE),
            'appeals' => $q->where('appeal_status', 'pending'),
            'outcome_pending' => $q->where('outcome_status', 'pending'),
            'overdue' => $q->whereIn('status', Disputes::ACTIVE)->where('decision_due_at', '<', now()),
            'decided' => $q->whereIn('status', ['resolved', 'rejected']),
            'closed' => $q->where('status', 'closed'),
            default => null,
        };
        if (($s = (string) $r->query('status', '')) !== '') {
            $q->whereIn('status', explode(',', $s));
        }
        if (($lt = (string) $r->query('linkedType', '')) !== '') {
            $q->where('linked_type', $lt);
        }
        if (($rv = (string) $r->query('reviewer', '')) !== '') {
            $rv === 'none' ? $q->whereNull('reviewer_id') : $q->where('reviewer_id', $rv === 'me' ? $me : (int) $rv);
        }
        if (($term = trim((string) $r->query('q', ''))) !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower(mb_substr($term, 0, 80))).'%';
            $uids = User::whereRaw('LOWER(username) LIKE ?', [$like])->orWhereRaw('LOWER(email) LIKE ?', [$like])->limit(200)->pluck('id');
            $q->where(fn ($w) => $w->whereRaw('LOWER(case_number) LIKE ?', [$like])->orWhereRaw('LOWER(subject) LIKE ?', [$like])
                ->orWhereIn('user_id', $uids)->orWhere('linked_id', $term));
        }
        $counts = [
            'active' => Dispute::whereIn('status', Disputes::ACTIVE)->count(),
            'mine' => Dispute::where(fn ($w) => $w->where('reviewer_id', $me)->orWhere('appeal_reviewer_id', $me))->whereIn('status', Disputes::ACTIVE)->count(),
            'unassigned' => Dispute::whereNull('reviewer_id')->whereIn('status', Disputes::ACTIVE)->count(),
            'appeals' => Dispute::where('appeal_status', 'pending')->count(),
            'outcome_pending' => Dispute::where('outcome_status', 'pending')->count(),
            'overdue' => Dispute::whereIn('status', Disputes::ACTIVE)->where('decision_due_at', '<', now())->count(),
            'decided' => Dispute::whereIn('status', ['resolved', 'rejected'])->count(),
            'closed' => Dispute::where('status', 'closed')->count(),
        ];
        $per = max(10, min(100, (int) $r->query('perPage', 25)));
        $page = max(1, (int) $r->query('page', 1));
        $total = (clone $q)->count();
        $rows = $q->orderByRaw("CASE WHEN appeal_status = 'pending' THEN 0 ELSE 1 END")->orderByRaw('decision_due_at IS NULL')->orderBy('decision_due_at')->orderByDesc('id')->forPage($page, $per)->get();
        $users = User::whereIn('id', $rows->pluck('user_id'))->get(['id', 'username', 'avatar'])->keyBy('id');
        $names = $this->staffNames($rows->pluck('reviewer_id')->all());

        return $this->ok(['results' => $rows->map(fn ($d) => Disputes::summary($d) + [
            'username' => $users->get($d->user_id)?->username, 'avatar' => $users->get($d->user_id)?->avatar,
            'reviewerId' => $d->reviewer_id ? (string) $d->reviewer_id : null, 'reviewerName' => $d->reviewer_id ? ($names[$d->reviewer_id] ?? null) : null,
            'legalHold' => (bool) $d->legal_hold, 'isDemo' => (bool) $d->is_demo,
            'evidenceCount' => \App\Models\SupportAttachment::where('owner_type', 'dispute')->where('owner_id', $d->id)->count(),
            'overdue' => in_array($d->status, Disputes::ACTIVE, true) && $d->decision_due_at && now()->gt($d->decision_due_at),
        ])->all(), 'total' => $total, 'page' => $page, 'perPage' => $per, 'counts' => $counts]);
    }

    private function disputeOr404(string $id): Dispute|JsonResponse
    {
        return Dispute::find((int) $id) ?? $this->fail('Case not found', 404);
    }

    public function dispute(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.disputes')) {
            return $deny;
        }
        $d = $this->disputeOr404($id);
        if ($d instanceof JsonResponse) {
            return $d;
        }
        $staff = $this->staff($r);

        return $this->ok(Disputes::forStaff($d, $staff) + [
            'permissions' => ['decide' => AdminAccess::allows($staff, 'support.decide'), 'refund' => AdminAccess::allows($staff, 'support.refund'),
                'manage' => AdminAccess::allows($staff, 'support.manage'), 'assign' => AdminAccess::allows($staff, 'support.assign')],
            'limits' => ['maxRefund' => (float) SupportConfig::get('max_refund_bac', 5000), 'secondApprover' => (bool) SupportConfig::get('refund_second_approver', false),
                'appealDifferentReviewer' => (bool) SupportConfig::get('appeal_different_reviewer', true)],
            'ticket' => $d->ticket_id ? (fn ($t) => $t ? ['id' => (string) $t->id, 'number' => $t->number, 'status' => $t->status] : null)(SupportTicket::find($d->ticket_id)) : null,
        ]);
    }

    public function disputeAssign(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.disputes')) {
            return $deny;
        }
        $d = $this->disputeOr404($id);
        if ($d instanceof JsonResponse) {
            return $d;
        }
        $rid = $r->input('reviewerId');
        $rid = $rid === 'me' ? (int) $this->staff($r)->id : ($rid ? (int) $rid : null);
        if ($rid !== (int) $this->staff($r)->id && ($deny = AdminAccess::deny($r, 'support.assign'))) {
            return $deny;
        }
        if ($err = Disputes::assign($d, $rid, $this->staff($r), $r->input('reason'))) {
            return $this->fail($err, 422);
        }

        return $this->dispute($r, $id);
    }

    public function disputeStatus(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.disputes')) {
            return $deny;
        }
        $d = $this->disputeOr404($id);
        if ($d instanceof JsonResponse) {
            return $d;
        }
        if ($err = Disputes::setStatus($d, (string) $r->input('status', ''), $this->staff($r), $r->input('reason'), $r->input('extendHours') ? (int) $r->input('extendHours') : null)) {
            return $this->fail($err, 422);
        }

        return $this->dispute($r, $id);
    }

    public function disputeNote(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.disputes')) {
            return $deny;
        }
        $d = $this->disputeOr404($id);
        if ($d instanceof JsonResponse) {
            return $d;
        }
        if ($err = Disputes::note($d, $this->staff($r), (string) $r->input('body', ''))) {
            return $this->fail($err, 422);
        }

        return $this->dispute($r, $id);
    }

    /** POST /v3/support/disputes/{id}/decision {decision: upheld|partial|rejected, reason, outcome:{action, amount, placement?, kills?, note?}, execute?: bool} */
    public function decide(Request $r, string $id, bool $appeal = false): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.decide')) {
            return $deny;
        }
        $d = $this->disputeOr404($id);
        if ($d instanceof JsonResponse) {
            return $d;
        }
        if ($d->legal_hold) {
            return $this->fail('The case is on legal hold; decisions are frozen', 423);
        }
        $staff = $this->staff($r);
        [$err, $outcome] = Disputes::decide($d, $staff, (string) $r->input('decision', ''), (string) $r->input('reason', ''), (array) $r->input('outcome', []), $appeal);
        if ($err) {
            return $this->fail($err, str_contains($err, 'immutable') || str_contains($err, 'already') ? 409 : 422);
        }
        $execution = null;
        if ($outcome && $r->boolean('execute', true) && AdminAccess::allows($staff, 'support.refund')
            && ! (SupportConfig::get('refund_second_approver', false))) {
            [$xErr, $o, $already] = Disputes::execute($outcome, $staff);
            $execution = ['error' => $xErr, 'already' => $already, 'ledgerRef' => $o?->ledger_entry_id ? 'L-'.$o->ledger_entry_id : null];
        }
        $res = $this->dispute($r, $id);
        $payload = $res->getData(true);
        $payload['execution'] = $execution;

        return response()->json($payload);
    }

    public function appealDecision(Request $r, string $id): JsonResponse
    {
        return $this->decide($r, $id, true);
    }

    /** POST /v3/support/disputes/{id}/outcomes/{outcomeId}/execute — idempotent: a second call never moves money again. */
    public function execute(Request $r, string $id, string $outcomeId): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.refund')) {
            return $deny;
        }
        $o = DisputeOutcome::whereKey((int) $outcomeId)->where('dispute_id', (int) $id)->first();
        if (! $o) {
            return $this->fail('Outcome not found', 404);
        }
        [$err, $o, $already] = Disputes::execute($o, $this->staff($r));
        if ($err) {
            return $this->fail($err, 422);
        }
        if ($already) {
            return response()->json(['status' => false, 'code' => 'already_executed',
                'message' => 'Already executed — ledger reference L-'.$o->ledger_entry_id.'. No money was moved again.',
                'data' => ['ledgerRef' => $o->ledger_entry_id ? 'L-'.$o->ledger_entry_id : null]], 409);
        }
        $payload = $this->dispute($r, $id)->getData(true);
        $payload['execution'] = ['error' => null, 'already' => false, 'ledgerRef' => $o->ledger_entry_id ? 'L-'.$o->ledger_entry_id : null];

        return response()->json($payload);
    }

    /** POST /v3/support/disputes/{id}/outcomes/{outcomeId}/cancel {reason} — cancel a not-yet-executed outcome. */
    public function cancelOutcome(Request $r, string $id, string $outcomeId): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.decide')) {
            return $deny;
        }
        $reason = trim((string) $r->input('reason', ''));
        if (mb_strlen($reason) < 3) {
            return $this->fail('A reason is required', 422);
        }
        $done = DB::transaction(function () use ($id, $outcomeId, $r, $reason) {
            $o = DisputeOutcome::whereKey((int) $outcomeId)->where('dispute_id', (int) $id)->lockForUpdate()->first();
            if (! $o || $o->status !== 'pending') {
                return false;
            }
            $o->status = 'cancelled';
            $o->error = mb_substr($reason, 0, 255);
            $o->save();
            $d = Dispute::find((int) $id);
            $d->outcome_status = 'cancelled';
            $d->save();
            Disputes::event($d, 'outcome', 'pending', 'cancelled', (int) $this->staff($r)->id, 'staff', $reason, true, ['action' => $o->action, 'amount' => (float) $o->amount]);

            return true;
        });
        if (! $done) {
            return $this->fail('Only a pending outcome can be cancelled', 409);
        }
        Audit::log((int) $this->staff($r)->id, 'support.dispute_outcome_cancelled', 'dispute', $id, [], ['outcomeId' => $outcomeId], $reason);

        return $this->dispute($r, $id);
    }

    public function disputeLegalHold(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.manage')) {
            return $deny;
        }
        $d = $this->disputeOr404($id);
        if ($d instanceof JsonResponse) {
            return $d;
        }
        if ($err = Disputes::setLegalHold($d, $r->boolean('hold'), $this->staff($r), (string) $r->input('reason', ''))) {
            return $this->fail($err, 422);
        }

        return $this->dispute($r, $id);
    }

    /** POST /v3/support/attachments/{id}/link — fresh signed URL for staff (evidence viewer refresh). */
    public function attachmentLink(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'support.view')) {
            return $deny;
        }
        $a = \App\Models\SupportAttachment::find((int) $id);
        if (! $a || ! \App\Support\M18\Attachments::canView($a, $this->staff($r))) {
            return $this->fail('Not found', 404);
        }
        Audit::log((int) $this->staff($r)->id, 'support.evidence_viewed', 'support_attachment', (string) $a->id, [], [], null, ['owner' => $a->owner_type.':'.$a->owner_id]);

        return $this->ok(\App\Support\M18\Attachments::serialize($a, $this->staff($r)));
    }
}
