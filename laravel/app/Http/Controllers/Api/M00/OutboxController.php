<?php

namespace App\Http\Controllers\Api\M00;

use App\Http\Controllers\Controller;
use App\Models\NotificationOutbox;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Throwable;

/** Foundation (M00) — notification outbox monitor + controlled resend (permission notifications.templates). */
class OutboxController extends Controller
{
    private const PERM = 'notifications.templates';

    public function index(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, self::PERM)) {
            return $deny;
        }
        $perPage = max(1, min(200, (int) $request->query('perPage', 25)));
        $page = max(1, (int) $request->query('page', 1));
        $q = NotificationOutbox::query();
        foreach (['status', 'channel', 'event', 'category'] as $f) {
            if (($v = trim((string) $request->query($f, ''))) !== '') {
                $q->where($f, $v);
            }
        }
        if (($u = trim((string) $request->query('user', ''))) !== '') {
            if (ctype_digit($u)) {
                $q->where('user_id', (int) $u);
            } else {
                $q->where(fn ($w) => $w->where('to_address', 'like', '%'.$u.'%')
                    ->orWhereIn('user_id', User::where('username', 'like', '%'.$u.'%')->limit(200)->pluck('id')));
            }
        }
        foreach (['from' => '>=', 'to' => '<='] as $p => $op) {
            $raw = (string) $request->query($p, '');
            if ($raw !== '') {
                try {
                    $d = Carbon::parse($raw);
                    $q->where('created_at', $op, $p === 'from' ? $d->startOfDay() : $d->endOfDay());
                } catch (Throwable) {
                    // ignore bad date
                }
            }
        }
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('id')->forPage($page, $perPage)->get();
        $names = User::whereIn('id', $rows->pluck('user_id')->filter()->unique())->pluck('username', 'id');
        $counts = NotificationOutbox::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        return response()->json(['status' => true, 'data' => [
            'results' => $rows->map(fn (NotificationOutbox $o) => [
                'id' => (string) $o->id,
                'event' => $o->event,
                'userId' => $o->user_id ? (string) $o->user_id : null,
                'username' => $o->user_id ? ($names[$o->user_id] ?? null) : null,
                'channel' => $o->channel,
                'category' => $o->category,
                'essential' => (bool) $o->essential,
                'locale' => $o->locale,
                'to' => $this->maskEmail($o->to_address),
                'subject' => $o->subject,
                'status' => $o->status,
                'attempts' => (int) $o->attempts,
                'nextAttemptAt' => $o->next_attempt_at?->toIso8601String(),
                'sentAt' => $o->sent_at?->toIso8601String(),
                'providerMessageId' => $o->provider_message_id,
                'lastError' => $o->last_error,
                'suppressedReason' => $o->suppressed_reason,
                'resendCount' => (int) $o->resend_count,
                'createdAt' => $o->created_at?->toIso8601String(),
            ])->all(),
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'counts' => $counts,
        ]]);
    }

    public function resend(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, self::PERM)) {
            return $deny;
        }
        $row = NotificationOutbox::find((int) $id);
        if (! $row) {
            return response()->json(['status' => false, 'message' => 'Outbox row not found'], 404);
        }
        if ($row->channel !== 'email' || $row->status !== 'failed' || ! $row->user_id) {
            return response()->json(['status' => false, 'message' => 'Only failed event emails can be resent'], 422);
        }
        $reason = trim((string) $request->input('reason', ''));
        if (mb_strlen($reason) < 3) {
            return response()->json(['status' => false, 'message' => 'A resend reason is required', 'errors' => ['reason' => 'A resend reason is required']], 422);
        }
        $updated = NotificationOutbox::whereKey($row->id)->where('status', 'failed')->update([
            'status' => 'queued', 'attempts' => 0, 'next_attempt_at' => now(), 'last_error' => null,
            'resend_count' => (int) $row->resend_count + 1, 'updated_at' => now(),
        ]);
        if (! $updated) {
            return response()->json(['status' => false, 'message' => 'Row changed meanwhile; refresh'], 409);
        }
        Audit::log(AdminAccess::actorId($request), 'notification_outbox.resent', 'notification_outbox', (string) $row->id,
            ['status' => 'failed', 'attempts' => (int) $row->attempts], ['status' => 'queued'], $reason, ['event' => $row->event]);

        return response()->json(['status' => true, 'message' => 'Re-queued; it will be sent on the next scheduler run']);
    }

    private function maskEmail(?string $email): ?string
    {
        if (! $email || ! str_contains($email, '@')) {
            return $email;
        }
        [$local, $domain] = explode('@', $email, 2);

        return mb_substr($local, 0, 2).str_repeat('•', max(1, min(6, mb_strlen($local) - 2))).'@'.$domain;
    }
}
