<?php

namespace App\Http\Controllers\Api\M16;

use App\Http\Controllers\Controller;
use App\Models\LoginAttempt;
use App\Models\LoginSession;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M16\AccountSessions;
use App\Support\M16\AdminSecurity;
use App\Support\M16\Device;
use App\Support\M16\SecurityLog;
use App\Support\M16\TwoFactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * W4 — staff account security for super admins / authorised staff:
 *   account-security.staff-sessions   → list staff, their admin sessions + sign-ins, sign out a session / all sessions
 *   account-security.staff-2fa-reset  → reset another staff member's 2FA (lost device)
 * Only a super admin (role_type admin) may act on a super admin. Reason required; audited; the staff member is notified.
 */
class StaffSecurityController extends Controller
{
    private function reason(Request $request): ?string
    {
        $r = trim((string) $request->input('reason', ''));

        return mb_strlen($r) >= 3 ? mb_substr($r, 0, 500) : null;
    }

    private function needReason(): JsonResponse
    {
        return response()->json(['status' => false, 'message' => 'A reason is required', 'errors' => ['reason' => 'Required (min 3 characters)']], 422);
    }

    private function staff(string $id): ?User
    {
        $u = ctype_digit($id) ? User::find((int) $id) : null;

        return $u && $u->isAdminRole() ? $u : null;
    }

    private function notFound(): JsonResponse
    {
        return response()->json(['status' => false, 'message' => 'Staff account not found'], 404);
    }

    private function actorLabel(Request $request): string
    {
        $a = $request->attributes->get('authUser');

        return $a instanceof User ? ($a->role_type === 'admin' ? 'a super admin' : 'a staff administrator').' ('.$a->email.')' : 'a super admin';
    }

    // GET /api/v3/admin-security/staff?q=
    public function index(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'account-security.staff-sessions')) {
            return $deny;
        }
        $q = trim((string) $request->query('q', ''));
        $users = User::whereIn('role_type', ['admin', 'official', 'agent'])
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('email', 'like', '%'.$q.'%')->orWhere('username', 'like', '%'.$q.'%')))
            ->orderByRaw("CASE WHEN role_type = 'admin' THEN 0 WHEN role_type = 'official' THEN 1 ELSE 2 END")->orderBy('id')
            ->limit(200)->get();
        $ids = $users->pluck('id');
        $sessions = LoginSession::whereIn('user_id', $ids)->where('client', AdminSecurity::CLIENT)->whereNull('revoked_at')->whereNotNull('sid')->get()
            ->reject(fn ($s) => AccountSessions::isExpired($s))->groupBy('user_id');
        $last = LoginAttempt::whereIn('user_id', $ids)->where('success', true)->where('reason', 'admin_ok')
            ->selectRaw('user_id, MAX(created_at) as at')->groupBy('user_id')->pluck('at', 'user_id');

        $rows = $users->map(function (User $u) use ($sessions, $last) {
            $req = AdminSecurity::requiredBy($u);

            return [
                'id' => (string) $u->id,
                'email' => $u->email,
                'username' => $u->username,
                'roleType' => $u->role_type,
                'roleName' => $u->role_name,
                'status' => (bool) $u->status,
                'twoFactorEnabled' => TwoFactor::enabled($u),
                'twoFactorEnabledAt' => optional($u->two_factor_enabled_at)->toIso8601String(),
                'twoFactorRequired' => $req !== null,
                'requiredBy' => $req,
                'enrolmentPending' => $req !== null && ! TwoFactor::enabled($u),
                'activeAdminSessions' => isset($sessions[$u->id]) ? $sessions[$u->id]->count() : 0,
                'lastAdminSigninAt' => isset($last[$u->id]) ? \Illuminate\Support\Carbon::parse($last[$u->id])->toIso8601String() : null,
                'lockedOutSeconds' => AdminSecurity::lockoutSeconds($u),
            ];
        })->values();

        return response()->json(['status' => true, 'data' => [
            'staff' => $rows,
            'summary' => [
                'total' => $rows->count(),
                'withTwoFactor' => $rows->where('twoFactorEnabled', true)->count(),
                'enrolmentPending' => $rows->where('enrolmentPending', true)->count(),
                'activeSessions' => $rows->sum('activeAdminSessions'),
            ],
            'policy' => [
                'requiredForAll' => (bool) \App\Support\Settings::get('account_security.admin_2fa_required', false),
                'requiredRoles' => array_values((array) \App\Support\Settings::get('account_security.admin_2fa_required_roles', [])),
                'idleMinutes' => AdminSecurity::idleMinutes(),
                'absoluteMinutes' => AdminSecurity::absoluteMinutes(),
            ],
        ]]);
    }

    // GET /api/v3/admin-security/staff/{id}/sessions
    public function sessions(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'account-security.staff-sessions')) {
            return $deny;
        }
        $u = $this->staff($id);
        if (! $u) {
            return $this->notFound();
        }
        $currentSid = $request->attributes->get('sid');
        $active = AdminSecurity::activeSessions($u)->map(fn ($s) => AdminSecurity::serializeSession($s, $currentSid ? (string) $currentSid : null, true))->values();
        $recent = LoginSession::where('user_id', $u->id)->where('client', AdminSecurity::CLIENT)->whereNotNull('revoked_at')
            ->orderByDesc('revoked_at')->limit(10)->get()->map(fn ($s) => AdminSecurity::serializeSession($s, null, true))->values();
        $signins = LoginAttempt::where('user_id', $u->id)->where('reason', 'like', 'admin_%')->orderByDesc('id')->limit(25)->get()
            ->map(fn ($a) => ['id' => (string) $a->id, 'success' => (bool) $a->success, 'reason' => $a->reason, 'ip' => $a->ip,
                'device' => Device::label(['os' => $a->os, 'browser' => $a->browser]), 'at' => optional($a->created_at)->toIso8601String()])->values();

        return response()->json(['status' => true, 'data' => ['active' => $active, 'recentlyRevoked' => $recent, 'signins' => $signins]]);
    }

    // POST /api/v3/admin-security/staff/{id}/sessions/{sessionId}/revoke {reason}
    public function revoke(Request $request, string $id, string $sessionId): JsonResponse
    {
        $u = $this->staff($id);
        if (! $u) {
            return $this->notFound();
        }
        if ($deny = AdminSecurity::denyStaffTarget($request, $u, 'account-security.staff-sessions')) {
            return $deny;
        }
        if (! ($reason = $this->reason($request))) {
            return $this->needReason();
        }
        $s = ctype_digit($sessionId) ? LoginSession::whereKey((int) $sessionId)->where('user_id', $u->id)->where('client', AdminSecurity::CLIENT)->first() : null;
        if (! $s) {
            return response()->json(['status' => false, 'message' => 'Session not found'], 404);
        }
        if ($s->revoked_at) {
            return response()->json(['status' => false, 'message' => 'Session already signed out'], 409);
        }
        $actor = AdminAccess::actorId($request);
        AccountSessions::revoke($s, 'staff: '.mb_substr($reason, 0, 100), $actor, false);
        AccountSessions::audit($actor, 'admin_security.staff_session_revoked', $s, $reason);
        AdminSecurity::emit('admin.session_revoked', $u, [
            'device' => Device::label(['os' => $s->os ?: 'Unknown', 'browser' => $s->browser ?: 'device']), 'by' => $this->actorLabel($request),
            'entity_type' => 'session', 'entity_id' => (string) $s->id,
        ], "admin-session:{$s->sid}:revoked");

        return response()->json(['status' => true, 'message' => 'Admin session signed out']);
    }

    // POST /api/v3/admin-security/staff/{id}/sessions/revoke-all {reason, password[, code]}
    public function revokeAll(Request $request, string $id): JsonResponse
    {
        $u = $this->staff($id);
        if (! $u) {
            return $this->notFound();
        }
        if ($deny = AdminSecurity::denyStaffTarget($request, $u, 'account-security.staff-sessions')) {
            return $deny;
        }
        if (! ($reason = $this->reason($request))) {
            return $this->needReason();
        }
        $actor = User::find(AdminAccess::actorId($request));
        if ((string) $actor->id === (string) $u->id) {
            return response()->json(['status' => false, 'message' => 'Use "Sign out other sessions" on your own Security page'], 422);
        }
        if ($deny = AdminSecurity::reauth($request, $actor)) {
            return $deny;
        }
        $n = AccountSessions::revokeAll($u, null, 'staff: '.mb_substr($reason, 0, 100), (int) $actor->id);
        AdminSecurity::rotate($u); // also kills legacy (pre-sid) tokens
        SecurityLog::event((int) $u->id, 'admin_sessions_revoked_by_staff', 'critical', ['count' => $n], $request);
        Audit::log((int) $actor->id, 'admin_security.staff_sessions_revoked_all', 'user', (string) $u->id, [], ['revoked' => $n, 'tokenVersionBumped' => true], $reason);
        AdminSecurity::emit('admin.session_revoked', $u, ['device' => 'all devices', 'by' => $this->actorLabel($request)],
            'admin-revoke-all:'.$u->id.':'.now()->format('YmdHis'));

        return response()->json(['status' => true, 'message' => "Signed out {$n} session(s); every token of this account is now invalid", 'revoked' => $n]);
    }

    // POST /api/v3/admin-security/staff/{id}/lockout/clear {reason}
    public function clearLockout(Request $request, string $id): JsonResponse
    {
        $u = $this->staff($id);
        if (! $u) {
            return $this->notFound();
        }
        if ($deny = AdminSecurity::denyStaffTarget($request, $u, 'account-security.staff-sessions')) {
            return $deny;
        }
        if (! ($reason = $this->reason($request))) {
            return $this->needReason();
        }
        $before = AdminSecurity::lockoutSeconds($u);
        if ($before <= 0) {
            return response()->json(['status' => false, 'message' => 'This staff account is not locked out'], 409);
        }
        AdminSecurity::clearLockout($u, $request);
        SecurityLog::event((int) $u->id, 'admin_lockout_cleared', 'warning', [], $request);
        Audit::log(AdminAccess::actorId($request), 'admin_security.lockout_cleared', 'user', (string) $u->id, ['lockedOutSeconds' => $before], ['lockedOutSeconds' => 0], $reason);

        return response()->json(['status' => true, 'message' => 'Lockout cleared']);
    }

    // POST /api/v3/admin-security/staff/{id}/2fa/reset {reason, password[, code]}
    public function resetTwoFactor(Request $request, string $id): JsonResponse
    {
        $u = $this->staff($id);
        if (! $u) {
            return $this->notFound();
        }
        if ($deny = AdminSecurity::denyStaffTarget($request, $u, 'account-security.staff-2fa-reset')) {
            return $deny;
        }
        if (! ($reason = $this->reason($request))) {
            return $this->needReason();
        }
        $actor = User::find(AdminAccess::actorId($request));
        if ((string) $actor->id === (string) $u->id) {
            return response()->json(['status' => false, 'message' => 'You cannot reset your own 2FA here. Use your Security page, or the CLI recovery command.'], 422);
        }
        if (! TwoFactor::enabled($u)) {
            return response()->json(['status' => false, 'message' => 'Two-factor is not enabled for this staff account'], 409);
        }
        if ($deny = AdminSecurity::reauth($request, $actor)) {
            return $deny;
        }
        TwoFactor::disable($u);
        $n = AccountSessions::revokeAll($u, null, 'staff: 2fa reset', (int) $actor->id);
        AdminSecurity::rotate($u);
        SecurityLog::event((int) $u->id, 'admin_two_factor_reset_by_staff', 'critical', [], $request);
        Audit::log((int) $actor->id, 'admin_security.2fa_reset', 'user', (string) $u->id, ['twoFactor' => true], ['twoFactor' => false, 'sessionsRevoked' => $n], $reason);
        AdminSecurity::emit('admin.two_factor_reset', $u, ['by' => $this->actorLabel($request)], 'admin-2fa-reset:'.$u->id.':'.now()->format('YmdHis'));

        return response()->json(['status' => true, 'message' => 'Two-factor reset; the staff member was signed out everywhere and must enrol again if 2FA is required']);
    }
}
