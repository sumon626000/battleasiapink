<?php

namespace App\Http\Controllers\Api\M18;

use App\Http\Controllers\Controller;
use App\Models\Dispute;
use App\Models\SupportAttachment;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\M18\Attachments;
use App\Support\M18\Disputes;
use App\Support\M18\Linked;
use App\Support\M18\SupportConfig;
use App\Support\M18\Tickets;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** Module 18 — player support center: tickets, attachments (signed URLs), disputes, appeal. Ownership enforced everywhere. */
class SupportDeskController extends Controller
{
    private function ok(mixed $data, int $code = 200): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $data], $code);
    }

    private function fail(string $message, int $code = 400, array $errors = [], ?string $errCode = null): JsonResponse
    {
        $body = ['status' => false, 'message' => $message];
        if ($errors) {
            $body['errors'] = $errors;
        }
        if ($errCode) {
            $body['code'] = $errCode;
        }

        return response()->json($body, $code);
    }

    private function limited(string $bucket, int $userId, int $max, int $decay): ?JsonResponse
    {
        $key = "m18:{$bucket}:{$userId}";
        if (RateLimiter::tooManyAttempts($key, $max)) {
            return response()->json(['status' => false, 'message' => 'Too many requests. Please wait and try again.'], 429)
                ->header('Retry-After', (string) RateLimiter::availableIn($key));
        }
        RateLimiter::hit($key, $decay);

        return null;
    }

    private function user(Request $r): User
    {
        return $r->attributes->get('authUser');
    }

    private function disabled(): ?JsonResponse
    {
        return Settings::enabled('support') ? null : $this->fail('Support center is temporarily unavailable', 503);
    }

    private function ownTicket(Request $r, string $id): ?SupportTicket
    {
        return SupportTicket::whereKey((int) $id)->where('user_id', $this->user($r)->id)->first();
    }

    // ------------------------------------------------------------------ public

    /** GET /v2/support/config */
    public function config(): JsonResponse
    {
        $priorities = [];
        foreach (SupportConfig::PRIORITIES as $p) {
            $priorities[] = ['key' => $p, 'label' => SupportConfig::priorityLabel($p), 'firstResponseMinutes' => SupportConfig::targetMinutes('first', $p),
                'firstResponseLabel' => SupportConfig::humanMinutes(SupportConfig::targetMinutes('first', $p))];
        }

        return $this->ok([
            'enabled' => Settings::enabled('support'),
            'helpCenterEnabled' => (bool) SupportConfig::get('help_center_enabled', true),
            'categories' => array_map(fn ($c) => $c + ['firstResponseLabel' => SupportConfig::humanMinutes(SupportConfig::targetMinutes('first', $c['default_priority']))], SupportConfig::categories(true)),
            'priorities' => $priorities,
            'statuses' => array_map(fn ($s) => ['key' => $s, 'label' => SupportConfig::statusLabel($s)], SupportConfig::STATUSES),
            'linkedTypes' => Linked::types(),
            'disputeLinkedTypes' => array_values((array) SupportConfig::get('dispute_linked_types', Linked::TYPES)),
            'attachments' => [
                'maxBytes' => (int) round(((float) SupportConfig::get('attachment_max_mb', 5)) * 1048576),
                'maxPerMessage' => (int) SupportConfig::get('attachment_max_per_message', 5),
                'types' => array_values((array) SupportConfig::get('attachment_types', [])),
            ],
            'reopenWindowDays' => (int) SupportConfig::get('reopen_window_days', 7),
            'maxReopens' => (int) SupportConfig::get('max_reopens', 2),
            'autoCloseDays' => (int) SupportConfig::get('auto_close_days', 7),
            'surveyEnabled' => (bool) SupportConfig::get('survey_enabled', true),
            'surveyQuestion' => (string) SupportConfig::get('survey_question', ''),
            'messageMax' => (int) SupportConfig::get('message_max', 4000),
            'maxOpenTickets' => (int) SupportConfig::get('max_open_tickets', 5),
            'businessHours' => SupportConfig::get('business_hours_enabled', false) ? SupportConfig::get('business_hours') : null,
            'disputeEvidenceHours' => (int) SupportConfig::get('dispute_evidence_hours', 48),
            'disputeAppealDays' => (int) SupportConfig::get('dispute_appeal_days', 3),
            'contactHint' => (string) SupportConfig::get('contact_hint', ''),
        ]);
    }

    // ------------------------------------------------------------------ summary + tickets

    /** GET /v2/support/summary — counts for badges. */
    public function summary(Request $r): JsonResponse
    {
        $u = $this->user($r);
        $tickets = SupportTicket::where('user_id', $u->id)->whereNull('merged_into_id')->get();
        $unread = 0;
        foreach ($tickets->whereIn('status', [...SupportConfig::ACTIVE, 'resolved']) as $t) {
            $unread += Tickets::unreadForUser($t);
        }

        return $this->ok([
            'open' => $tickets->whereIn('status', SupportConfig::ACTIVE)->count(),
            'waitingForYou' => $tickets->where('status', 'waiting_user')->count(),
            'resolved' => $tickets->where('status', 'resolved')->count(),
            'toRate' => $tickets->whereIn('status', ['resolved', 'closed'])->whereNull('rating')->count(),
            'unread' => $unread,
            'openDisputes' => Dispute::where('user_id', $u->id)->whereIn('status', Disputes::ACTIVE)->count(),
        ]);
    }

    /** GET /v2/support/tickets?status=active|waiting|resolved|closed|all&page */
    public function tickets(Request $r): JsonResponse
    {
        $u = $this->user($r);
        $status = (string) $r->query('status', 'all');
        $q = SupportTicket::where('user_id', $u->id);
        match ($status) {
            'active' => $q->whereIn('status', SupportConfig::ACTIVE),
            'waiting' => $q->where('status', 'waiting_user'),
            'resolved' => $q->where('status', 'resolved'),
            'closed' => $q->where('status', 'closed'),
            default => null,
        };
        if ($lt = $r->query('linkedType')) {
            $q->where('linked_type', (string) $lt)->where('linked_id', (string) $r->query('linkedId', ''));
        }
        $per = max(5, min(50, (int) $r->query('perPage', 20)));
        $page = max(1, (int) $r->query('page', 1));
        $total = (clone $q)->count();
        $rows = $q->orderByRaw("CASE WHEN status = 'waiting_user' THEN 0 WHEN status IN ('resolved','closed') THEN 2 ELSE 1 END")
            ->orderByDesc('updated_at')->forPage($page, $per)->get();

        return $this->ok(['results' => $rows->map(fn ($t) => Tickets::forUserList($t))->all(), 'total' => $total, 'page' => $page, 'perPage' => $per]);
    }

    /** POST /v2/support/tickets {category, subject, body, linkedType?, linkedId?, attachmentIds[]} */
    public function createTicket(Request $r): JsonResponse
    {
        if ($off = $this->disabled()) {
            return $off;
        }
        $u = $this->user($r);
        if ($l = $this->limited('ticket', (int) $u->id, (int) SupportConfig::get('tickets_per_hour', 5), 3600)) {
            return $l;
        }
        $channel = \App\Support\LegacyClient::isApk($r) ? 'apk' : 'web';
        [$t, $err, $fields] = Tickets::safeCreate($u, [
            'category' => (string) $r->input('category', ''), 'subject' => (string) $r->input('subject', ''), 'body' => (string) $r->input('body', ''),
            'linkedType' => $r->input('linkedType'), 'linkedId' => $r->input('linkedId'), 'attachmentIds' => (array) $r->input('attachmentIds', []),
        ], $channel);
        if (! $t) {
            return $this->fail((string) $err, $fields ? 422 : 409, $fields);
        }

        return $this->ok(Tickets::forUserDetail($t->fresh(), $u), 201);
    }

    /** GET /v2/support/tickets/{id} — also marks staff replies read. */
    public function ticket(Request $r, string $id): JsonResponse
    {
        $t = $this->ownTicket($r, $id);
        if (! $t) {
            return $this->fail('Ticket not found', 404);
        }
        $data = Tickets::forUserDetail($t, $this->user($r));
        if (! $r->boolean('peek')) {
            SupportTicket::whereKey($t->id)->update(['user_read_at' => now()]);
        }

        return $this->ok($data);
    }

    /** POST /v2/support/tickets/{id}/messages {body, attachmentIds[]} */
    public function reply(Request $r, string $id): JsonResponse
    {
        $u = $this->user($r);
        if ($l = $this->limited('reply', (int) $u->id, (int) SupportConfig::get('replies_per_minute', 10), 60)) {
            return $l;
        }
        $t = $this->ownTicket($r, $id);
        if (! $t) {
            return $this->fail('Ticket not found', 404);
        }
        [$msg, $err] = Tickets::userReply($t, $u, (string) $r->input('body', ''), (array) $r->input('attachmentIds', []));
        if (! $msg) {
            return $this->fail((string) $err, 422);
        }

        return $this->ok(Tickets::forUserDetail($t->fresh(), $u), 201);
    }

    /** POST /v2/support/tickets/{id}/reopen {reason} */
    public function reopen(Request $r, string $id): JsonResponse
    {
        $u = $this->user($r);
        if ($l = $this->limited('reopen', (int) $u->id, 5, 3600)) {
            return $l;
        }
        $t = $this->ownTicket($r, $id);
        if (! $t) {
            return $this->fail('Ticket not found', 404);
        }
        if ($err = Tickets::reopen($t, $u, (string) $r->input('reason', ''))) {
            return $this->fail($err, 422, [], 'reopen_blocked');
        }

        return $this->ok(Tickets::forUserDetail($t->fresh(), $u));
    }

    /** POST /v2/support/tickets/{id}/rate {rating 1-5, comment?} */
    public function rate(Request $r, string $id): JsonResponse
    {
        $t = $this->ownTicket($r, $id);
        if (! $t) {
            return $this->fail('Ticket not found', 404);
        }
        if ($err = Tickets::rate($t, $this->user($r), (int) $r->input('rating', 0), $r->input('comment'))) {
            return $this->fail($err, str_contains($err, 'already') ? 409 : 422);
        }

        return $this->ok(Tickets::forUserDetail($t->fresh(), $this->user($r)));
    }

    /** POST /v2/support/tickets/{id}/close */
    public function close(Request $r, string $id): JsonResponse
    {
        $t = $this->ownTicket($r, $id);
        if (! $t) {
            return $this->fail('Ticket not found', 404);
        }
        if ($err = Tickets::userClose($t, $this->user($r))) {
            return $this->fail($err, 422);
        }

        return $this->ok(Tickets::forUserDetail($t->fresh(), $this->user($r)));
    }

    // ------------------------------------------------------------------ attachments

    /** POST /v2/support/attachments (multipart file, purpose=ticket|dispute) — validated, sniffed, re-encoded, private. */
    public function upload(Request $r): JsonResponse
    {
        if ($off = $this->disabled()) {
            return $off;
        }
        $u = $this->user($r);
        if ($l = $this->limited('upload', (int) $u->id, (int) SupportConfig::get('uploads_per_hour', 40), 3600)) {
            return $l;
        }
        $file = $r->file('file');
        if (! $file) {
            $maxMb = (float) SupportConfig::get('attachment_max_mb', 5);

            return $this->fail('Choose a file to upload (max '.$maxMb.' MB). Very large files may be rejected by the server.', 422, ['file' => 'File is required']);
        }
        $internal = $u->isAdminRole() && $r->boolean('internal');
        [$att, $err] = Attachments::store($file, $u, (string) $r->input('purpose', 'ticket'), $internal);
        if (! $att) {
            return $this->fail((string) $err, 422, ['file' => (string) $err], 'attachment_rejected');
        }

        return $this->ok(Attachments::serialize($att, $u), 201);
    }

    /** GET /v2/support/files/{id}?exp&v&sig — signed, short-lived, viewer-bound; access re-checked. No JWT needed (works in <img>). */
    public function file(Request $r, string $id): mixed
    {
        $exp = (int) $r->query('exp', 0);
        $viewerId = (int) $r->query('v', 0);
        $sig = (string) $r->query('sig', '');
        if (! $exp || ! $viewerId || $sig === '' || ! hash_equals(Attachments::signature((int) $id, $exp, $viewerId), $sig)) {
            return $this->fail('Invalid link', 403);
        }
        if ($exp < time()) {
            return $this->fail('This link has expired. Reload the page to get a new one.', 410, [], 'link_expired');
        }
        $a = SupportAttachment::find((int) $id);
        $viewer = User::find($viewerId);
        if (! $a || ! Attachments::canView($a, $viewer)) {
            return $this->fail('Not found', 404);
        }
        $path = Attachments::absPath($a);
        if (! is_file($path)) {
            return $this->fail('File is no longer available', 404);
        }
        $inline = str_starts_with($a->mime, 'image/') || str_starts_with($a->mime, 'video/');
        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $a->original_name) ?: 'file';

        return response()->file($path, [
            'Content-Type' => $a->mime,
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.$name.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; media-src 'self'; sandbox",
            'Cache-Control' => 'private, max-age='.max(0, min(300, $exp - time())),
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /** GET /v2/support/linkables?type=match|transaction|deposit|withdrawal|order */
    public function linkables(Request $r): JsonResponse
    {
        $type = (string) $r->query('type', 'match');
        if (! in_array($type, Linked::types(), true)) {
            return $this->fail('Unknown type', 422);
        }

        return $this->ok(Linked::listFor($type, (int) $this->user($r)->id, max(1, min(50, (int) $r->query('limit', 20)))));
    }

    /** GET /v2/support/linkables/resolve?type&id — check + describe one item (deep links). */
    public function resolveLinkable(Request $r): JsonResponse
    {
        $row = Linked::resolve((string) $r->query('type', ''), (string) $r->query('id', ''), (int) $this->user($r)->id);

        return $row ? $this->ok($row) : $this->fail('Not found on your account', 404);
    }

    // ------------------------------------------------------------------ disputes

    /** GET /v2/support/disputes */
    public function disputes(Request $r): JsonResponse
    {
        $rows = Dispute::where('user_id', $this->user($r)->id)->orderByDesc('id')->limit(100)->get();

        return $this->ok($rows->map(fn ($d) => Disputes::summary($d) + ['linked' => Linked::resolve($d->linked_type, $d->linked_id, null)])->all());
    }

    /** POST /v2/support/disputes {linkedType, linkedId, reason, description, attachmentIds[], ticketId?} */
    public function openDispute(Request $r): JsonResponse
    {
        if ($off = $this->disabled()) {
            return $off;
        }
        $u = $this->user($r);
        if ($l = $this->limited('dispute', (int) $u->id, (int) SupportConfig::get('disputes_per_day', 5), 86400)) {
            return $l;
        }
        [$d, $err, $fields] = Disputes::open($u, $r->only(['linkedType', 'linkedId', 'reason', 'description', 'attachmentIds', 'ticketId']));
        if ($err) {
            if (isset($fields['duplicate']) && $d) {
                return response()->json(['status' => false, 'message' => $err, 'code' => 'duplicate', 'data' => Disputes::summary($d)], 409);
            }

            return $this->fail($err, 422, $fields);
        }

        return $this->ok(Disputes::forUser($d, $u), 201);
    }

    /** GET /v2/support/disputes/{id} */
    public function dispute(Request $r, string $id): JsonResponse
    {
        $d = Dispute::whereKey((int) $id)->where('user_id', $this->user($r)->id)->first();

        return $d ? $this->ok(Disputes::forUser($d, $this->user($r))) : $this->fail('Case not found', 404);
    }

    /** POST /v2/support/disputes/{id}/evidence {attachmentIds[], note?} */
    public function evidence(Request $r, string $id): JsonResponse
    {
        $u = $this->user($r);
        if ($l = $this->limited('evidence', (int) $u->id, 20, 3600)) {
            return $l;
        }
        $d = Dispute::whereKey((int) $id)->where('user_id', $u->id)->first();
        if (! $d) {
            return $this->fail('Case not found', 404);
        }
        if ($err = Disputes::addEvidence($d, $u, (array) $r->input('attachmentIds', []), $r->input('note'))) {
            return $this->fail($err, 422);
        }

        return $this->ok(Disputes::forUser($d->fresh(), $u));
    }

    /** POST /v2/support/disputes/{id}/appeal {reason} */
    public function appeal(Request $r, string $id): JsonResponse
    {
        $u = $this->user($r);
        $d = Dispute::whereKey((int) $id)->where('user_id', $u->id)->first();
        if (! $d) {
            return $this->fail('Case not found', 404);
        }
        if ($err = Disputes::appeal($d, $u, (string) $r->input('reason', ''))) {
            return $this->fail($err, str_contains($err, 'already') ? 409 : 422);
        }

        return $this->ok(Disputes::forUser($d->fresh(), $u));
    }
}
