<?php

namespace App\Http\Controllers\Api\M16;

use App\Http\Controllers\Controller;
use App\Models\LoginAttempt;
use App\Models\LoginSession;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Support\Audit;
use App\Support\Events;
use App\Support\M16\AccountSessions;
use App\Support\M16\Device;
use App\Support\M16\SecurityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Module 16C — own sessions, login history and security activity. Every query is scoped to the caller. */
class SessionController extends Controller
{
    private function me(Request $request): User
    {
        return User::findOrFail($request->attributes->get('authUser')->id);
    }

    private function own(Request $request, string $id): ?LoginSession
    {
        if (! ctype_digit($id)) {
            return null;
        }

        return LoginSession::whereKey((int) $id)->where('user_id', $request->attributes->get('authUser')->id)->first();
    }

    // GET /api/v2/account/sessions
    public function index(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $sid = (string) $request->attributes->get('sid', '');
        $rows = AccountSessions::active($u)->map(fn ($s) => AccountSessions::serialize($s, $sid))
            ->sortByDesc(fn ($r) => $r['current'] ? 1 : 0)->values();

        return response()->json(['status' => true, 'data' => [
            'results' => $rows,
            'count' => $rows->count(),
            'currentSessionTracked' => $sid !== '',
            'locationNote' => 'Location is approximate (from your network or profile) and is not proof of identity.',
        ]]);
    }

    // DELETE /api/v2/account/sessions/{id}
    public function revoke(Request $request, string $id): JsonResponse
    {
        $s = $this->own($request, $id);
        if (! $s || $s->revoked_at) {
            return response()->json(['status' => false, 'message' => 'Session not found'], 404);
        }
        $isCurrent = $s->sid && $s->sid === $request->attributes->get('sid');
        AccountSessions::revoke($s, $isCurrent ? 'logout' : 'revoked_by_user');

        return response()->json(['status' => true, 'message' => 'Session signed out', 'current' => (bool) $isCurrent]);
    }

    // POST /api/v2/account/sessions/end-others
    public function endOthers(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $sid = (string) $request->attributes->get('sid', '');
        if ($sid === '') {
            return response()->json(['status' => false, 'message' => 'Sign in again to manage other sessions'], 409);
        }
        $n = AccountSessions::revokeAll($u, $sid, 'ended_by_user');
        if ($n > 0) {
            $this->notify($u, "{$n} other session(s)", 'end-others');
        }

        return response()->json(['status' => true, 'message' => $n ? "Signed out {$n} other session(s)" : 'No other sessions', 'revoked' => $n]);
    }

    // POST /api/v2/account/sessions/logout-all — every session incl. this one + every legacy token
    public function logoutAll(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $n = AccountSessions::revokeAll($u, null, 'logout_all');
        $u->token_version = $u->tokenVersion() + 1;
        $u->save();
        $this->notify($u, 'all devices', 'logout-all');
        SecurityLog::event((int) $u->id, 'logout_all', 'warning', ['revoked' => $n], $request);
        $res = response()->json(['status' => true, 'message' => 'Signed out of all devices', 'revoked' => $n]);
        foreach ([config('battleasia.cookie.access'), config('battleasia.cookie.refresh')] as $name) {
            $res->withCookie(cookie()->forget($name, '/'));
        }

        return $res;
    }

    // POST /api/v2/account/sessions/{id}/trust   DELETE same path = untrust
    public function trust(Request $request, string $id): JsonResponse
    {
        $s = $this->own($request, $id);
        if (! $s || $s->revoked_at) {
            return response()->json(['status' => false, 'message' => 'Session not found'], 404);
        }
        $on = $request->isMethod('post');
        $s->trusted_at = $on ? now() : null;
        $s->save();
        // un-trusting also clears the trust inherited by the same device
        if (! $on && $s->device_hash) {
            LoginSession::where('user_id', $s->user_id)->where('device_hash', $s->device_hash)->update(['trusted_at' => null]);
        }
        SecurityLog::event((int) $s->user_id, $on ? 'device_trusted' : 'device_untrusted', 'info', ['device' => Device::label(['os' => $s->os, 'browser' => $s->browser])], $request);

        return response()->json(['status' => true, 'data' => AccountSessions::serialize($s->fresh(), (string) $request->attributes->get('sid', ''))]);
    }

    // POST /api/v2/account/sessions/{id}/report — "this wasn't me": revoke + security event + audit
    public function report(Request $request, string $id): JsonResponse
    {
        $s = $this->own($request, $id);
        if (! $s) {
            return response()->json(['status' => false, 'message' => 'Session not found'], 404);
        }
        if ($s->sid && $s->sid === $request->attributes->get('sid')) {
            return response()->json(['status' => false, 'message' => 'You cannot report the device you are using'], 422);
        }
        $s->reported_at = now();
        $s->trusted_at = null;
        $s->save();
        AccountSessions::revoke($s, 'reported_unknown', null, false);
        $label = Device::label(['os' => $s->os ?: 'Unknown', 'browser' => $s->browser ?: 'device']);
        SecurityLog::event((int) $s->user_id, 'unknown_device_reported', 'critical', ['device' => $label, 'session' => (string) $s->id, 'ip' => $s->ip_masked], $request);
        Audit::log((int) $s->user_id, 'account.unknown_device_reported', 'login_session', (string) $s->id, [], ['reported' => true], null, ['ip' => $s->ip_masked]);
        try {
            Events::emit('account.unknown_device_reported', (int) $s->user_id, ['device' => $label, 'time' => now()->toDayDateTimeString().' UTC'], "session:{$s->id}:reported");
        } catch (Throwable $e) {
            Log::warning('report event failed: '.$e->getMessage());
        }

        return response()->json(['status' => true, 'message' => 'Device reported and signed out. Change your password now.', 'recommendPasswordChange' => true]);
    }

    // GET /api/v2/account/login-history?page&perPage&status=success|failed
    public function history(Request $request): JsonResponse
    {
        $uid = $request->attributes->get('authUser')->id;
        $per = min(50, max(5, (int) $request->query('perPage', 20)));
        $q = LoginAttempt::where('user_id', $uid)->where('reason', '!=', '2fa_required');
        if ($request->query('status') === 'success') {
            $q->where('success', true);
        } elseif ($request->query('status') === 'failed') {
            $q->where('success', false);
        }
        $p = $q->orderByDesc('id')->paginate($per);

        return response()->json(['status' => true, 'data' => [
            'results' => collect($p->items())->map(fn ($a) => [
                'id' => (string) $a->id,
                'success' => (bool) $a->success,
                'reason' => $a->reason,
                'deviceType' => $a->device_type,
                'os' => $a->os,
                'browser' => $a->browser,
                'ip' => $a->ip_masked,
                'country' => $a->country,
                'createdAt' => optional($a->created_at)->toIso8601String(),
            ]),
            'page' => $p->currentPage(), 'perPage' => $p->perPage(), 'total' => $p->total(), 'lastPage' => $p->lastPage(),
        ]]);
    }

    // GET /api/v2/account/security-events?page
    public function events(Request $request): JsonResponse
    {
        $uid = $request->attributes->get('authUser')->id;
        $p = SecurityEvent::where('user_id', $uid)->orderByDesc('id')->paginate(min(50, max(5, (int) $request->query('perPage', 20))));

        return response()->json(['status' => true, 'data' => [
            'results' => collect($p->items())->map(fn ($e) => [
                'id' => (string) $e->id, 'type' => $e->type, 'severity' => $e->severity, 'ip' => $e->ip_masked,
                'meta' => collect((array) $e->meta)->only(['device', 'reason', 'fields', 'via', 'phone', 'from', 'to', 'revoked', 'otherSessionsRevoked', 'xp', 'bac', 'failures'])->all(),
                'createdAt' => optional($e->created_at)->toIso8601String(),
            ]),
            'page' => $p->currentPage(), 'total' => $p->total(), 'lastPage' => $p->lastPage(),
        ]]);
    }

    private function notify(User $u, string $device, string $kind): void
    {
        try {
            Events::emit('account.session_revoked', (int) $u->id, ['device' => $device, 'time' => now()->toDayDateTimeString().' UTC'],
                "sessions:{$u->id}:{$kind}:".now()->format('YmdHi'));
        } catch (Throwable $e) {
            Log::warning('session revoke notify failed: '.$e->getMessage());
        }
    }
}
