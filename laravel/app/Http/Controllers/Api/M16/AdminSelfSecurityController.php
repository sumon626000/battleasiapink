<?php

namespace App\Http\Controllers\Api\M16;

use App\Http\Controllers\Controller;
use App\Models\LoginAttempt;
use App\Models\LoginSession;
use App\Models\User;
use App\Support\Audit;
use App\Support\M16\AccountSessions;
use App\Support\M16\AdminSecurity;
use App\Support\M16\Device;
use App\Support\M16\SecurityLog;
use App\Support\M16\Totp;
use App\Support\M16\TwoFactor;
use App\Support\Settings;
use App\Support\UserSerializer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * W4 — the signed-in admin's own security: "My account → Security" in admin.battleasia.gg.
 * 2FA enrolment (password re-auth), confirm (rotates tokens, signs out other sessions), disable (password + code),
 * recovery code regeneration (password + code), own admin sessions (list / sign out one / sign out others).
 */
class AdminSelfSecurityController extends Controller
{
    private function me(Request $request): User
    {
        return User::findOrFail($request->attributes->get('authUser')->id);
    }

    private function sid(Request $request): ?string
    {
        $sid = $request->attributes->get('sid');

        return $sid ? (string) $sid : null;
    }

    // GET /api/v3/admin-security/me
    public function show(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $sid = $this->sid($request);
        $data = AdminSecurity::status($u, $sid);
        if (! $data['enrolmentRequired']) {
            $data['sessions'] = AdminSecurity::activeSessions($u)->map(fn ($s) => AdminSecurity::serializeSession($s, $sid))->values();
            $data['recentSignins'] = LoginAttempt::where('user_id', $u->id)->where('reason', 'like', 'admin_%')
                ->orderByDesc('id')->limit(15)->get()->map(fn ($a) => [
                    'id' => (string) $a->id, 'success' => (bool) $a->success, 'reason' => $a->reason,
                    'ip' => $a->ip_masked, 'device' => Device::label(['os' => $a->os, 'browser' => $a->browser]),
                    'at' => optional($a->created_at)->toIso8601String(),
                ])->values();
        }
        $data['account'] = ['email' => $u->email, 'role' => $u->role_type, 'roleName' => $u->role_name];

        return response()->json(['status' => true, 'data' => $data]);
    }

    // POST /api/v3/admin-security/me/2fa/setup {password}
    public function setup(Request $request): JsonResponse
    {
        $u = $this->me($request);
        if (TwoFactor::enabled($u)) {
            return response()->json(['status' => false, 'message' => 'Two-factor is already on'], 409);
        }
        if ($deny = AdminSecurity::reauth($request, $u)) {
            return $deny;
        }
        $secret = Totp::generateSecret();
        $u->two_factor_pending_secret = Crypt::encryptString($secret);
        $u->save();
        $issuer = trim((string) Settings::get('account_security.totp_issuer', 'BattleAsia')).' Admin';

        return response()->json(['status' => true, 'data' => [
            'secret' => $secret, // shown once, only to the owner, during enrolment
            'otpauthUri' => Totp::uri($secret, (string) $u->email, $issuer),
            'issuer' => $issuer,
            'account' => (string) $u->email,
        ]]);
    }

    // POST /api/v3/admin-security/me/2fa/confirm {code}
    public function confirm(Request $request): JsonResponse
    {
        $u = $this->me($request);
        if (TwoFactor::enabled($u)) {
            return response()->json(['status' => false, 'message' => 'Two-factor is already on'], 409);
        }
        $secret = TwoFactor::secret($u, true);
        if (! $secret) {
            return response()->json(['status' => false, 'message' => 'Start the setup first (confirm your password)'], 409);
        }
        $step = Totp::verify($secret, (string) $request->input('code', ''));
        if ($step === null) {
            SecurityLog::event((int) $u->id, 'admin_2fa_confirm_failed', 'info', [], $request);

            return response()->json(['status' => false, 'message' => 'That code is not valid. Check the time on your phone and try again.', 'errors' => ['code' => 'Invalid code']], 422);
        }
        DB::table('users')->where('id', $u->id)->update([
            'two_factor_secret' => Crypt::encryptString($secret), 'two_factor_pending_secret' => null,
            'two_factor_enabled_at' => now(), 'two_factor_last_step' => $step,
        ]);
        $u->refresh();
        $codes = TwoFactor::regenerateCodes($u);
        $pair = AdminSecurity::rotateKeepCurrent($u, $request, 'admin 2fa enabled', 'totp');
        SecurityLog::event((int) $u->id, 'admin_two_factor_enabled', 'warning', [], $request);
        Audit::log((int) $u->id, 'admin_security.2fa_enabled', 'user', (string) $u->id, ['twoFactor' => false], ['twoFactor' => true],
            null, ['ipMasked' => Device::maskIp($request->ip())]);
        AdminSecurity::emit('admin.two_factor_enabled', $u, ['ip' => Device::maskIp($request->ip())]);

        return AdminSecurity::cookies(response()->json(['status' => true, 'message' => 'Two-factor authentication is on', 'data' => [
            'recoveryCodes' => $codes,
            'security' => AdminSecurity::status($u->fresh(), $this->sid($request) ?? 'new'),
            'user' => UserSerializer::serialize($u->fresh()),
        ], 'token' => $pair['accessToken'], 'refreshToken' => $pair['refreshToken'],
            'session' => ['accessToken' => $pair['accessToken'], 'refreshToken' => $pair['refreshToken']]]), $pair['accessToken'], $pair['refreshToken']);
    }

    // POST /api/v3/admin-security/me/2fa/disable {password, code}  — password AND (authenticator or recovery code), always
    public function disable(Request $request): JsonResponse
    {
        $u = $this->me($request);
        if (! TwoFactor::enabled($u)) {
            return response()->json(['status' => false, 'message' => 'Two-factor is not on'], 409);
        }
        if (AdminSecurity::requiredBy($u) !== null) {
            return response()->json(['status' => false, 'requiredByPolicy' => true,
                'message' => 'Two-factor is required for your staff role and cannot be turned off. Regenerate recovery codes or ask a super admin to reset it if you changed phones.'], 409);
        }
        $used = null;
        if ($deny = AdminSecurity::reauth($request, $u, true, $used)) {
            return $deny;
        }
        TwoFactor::disable($u);
        $pair = AdminSecurity::rotateKeepCurrent($u, $request, 'admin 2fa disabled', 'password');
        SecurityLog::event((int) $u->id, 'admin_two_factor_disabled', 'critical', ['via' => $used], $request);
        Audit::log((int) $u->id, 'admin_security.2fa_disabled', 'user', (string) $u->id, ['twoFactor' => true], ['twoFactor' => false],
            null, ['via' => $used, 'ipMasked' => Device::maskIp($request->ip())]);
        AdminSecurity::emit('admin.two_factor_disabled', $u, ['ip' => Device::maskIp($request->ip())]);

        return AdminSecurity::cookies(response()->json(['status' => true, 'message' => 'Two-factor authentication is off', 'data' => [
            'security' => AdminSecurity::status($u->fresh(), $this->sid($request) ?? 'new'),
            'user' => UserSerializer::serialize($u->fresh()),
        ], 'token' => $pair['accessToken'], 'refreshToken' => $pair['refreshToken'],
            'session' => ['accessToken' => $pair['accessToken'], 'refreshToken' => $pair['refreshToken']]]), $pair['accessToken'], $pair['refreshToken']);
    }

    // POST /api/v3/admin-security/me/recovery-codes/regenerate {password, code}
    public function regenerate(Request $request): JsonResponse
    {
        $u = $this->me($request);
        if (! TwoFactor::enabled($u)) {
            return response()->json(['status' => false, 'message' => 'Turn on two-factor first'], 409);
        }
        if ($deny = AdminSecurity::reauth($request, $u)) {
            return $deny;
        }
        $codes = TwoFactor::regenerateCodes($u);
        SecurityLog::event((int) $u->id, 'admin_recovery_codes_regenerated', 'warning', [], $request);
        Audit::log((int) $u->id, 'admin_security.recovery_regenerated', 'user', (string) $u->id, [], ['count' => count($codes)]);
        AdminSecurity::emit('admin.recovery_codes_regenerated', $u);

        return response()->json(['status' => true, 'data' => ['recoveryCodes' => $codes, 'security' => AdminSecurity::status($u, $this->sid($request))]]);
    }

    // GET /api/v3/admin-security/me/sessions
    public function sessions(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $sid = $this->sid($request);

        return response()->json(['status' => true, 'data' => [
            'current' => $sid !== null ? 'tracked' : 'legacy',
            'sessions' => AdminSecurity::activeSessions($u)->map(fn ($s) => AdminSecurity::serializeSession($s, $sid))->values(),
        ]]);
    }

    // DELETE /api/v3/admin-security/me/sessions/{id}
    public function revoke(Request $request, string $id): JsonResponse
    {
        $u = $this->me($request);
        $s = ctype_digit($id) ? LoginSession::whereKey((int) $id)->where('user_id', $u->id)->where('client', AdminSecurity::CLIENT)->first() : null;
        if (! $s) {
            return response()->json(['status' => false, 'message' => 'Session not found'], 404);
        }
        if ($s->revoked_at) {
            return response()->json(['status' => false, 'message' => 'Session already signed out'], 409);
        }
        $current = $s->sid === $this->sid($request);
        AccountSessions::revoke($s, $current ? 'logout' : 'signed out by owner', (int) $u->id, false);
        Audit::log((int) $u->id, 'admin_security.own_session_revoked', 'login_session', (string) $s->id, ['revokedAt' => null], ['revokedAt' => now()->toIso8601String()]);

        return response()->json(['status' => true, 'message' => 'Session signed out', 'current' => $current]);
    }

    // POST /api/v3/admin-security/me/sessions/end-others
    public function endOthers(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $sid = $this->sid($request);
        $n = 0;
        foreach (AdminSecurity::activeSessions($u) as $s) {
            if ($s->sid !== $sid) {
                $n += AccountSessions::revoke($s, 'signed out by owner', (int) $u->id, false) ? 1 : 0;
            }
        }
        Audit::log((int) $u->id, 'admin_security.own_sessions_revoked', 'user', (string) $u->id, [], ['revoked' => $n]);

        return response()->json(['status' => true, 'message' => "Signed out {$n} other admin session(s)", 'revoked' => $n]);
    }
}
