<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Jwt;
use App\Support\M16\AccountSessions;
use App\Support\M16\AdminSecurity;
use App\Support\M16\AuthFlow;
use App\Support\M16\SecurityLog;
use App\Support\M16\TwoFactor;
use App\Support\Settings;
use App\Support\UserSerializer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function signin(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        $password = (string) $request->input('password', '');
        if (! $email || ! $password) {
            return response()->json(['status' => false, 'message' => 'Email and password are required'], 400);
        }

        // W4: admin sign-in throttle (email+IP), account lockout (any IP), locked accounts, 2FA challenge, tracked sessions.
        if ($deny = AdminSecurity::throttled($request, $email)) {
            return $deny;
        }
        $user = User::where('email', $email)->first();
        if ($user && $user->isAdminRole() && ($wait = AdminSecurity::lockoutSeconds($user)) > 0) {
            SecurityLog::attempt($request, $user, $email, false, 'admin_locked_out');

            return AdminSecurity::lockedOutResponse($wait);
        }
        if (! $user || ! Hash::check($password, $user->password)) {
            AdminSecurity::failure($request, $user && $user->isAdminRole() ? $user : null, $email, $user ? 'admin_bad_password' : 'admin_unknown_user');

            return response()->json(['status' => false, 'message' => 'Invalid email or password'], 401);
        }
        if (! $user->isAdminRole()) {
            SecurityLog::attempt($request, $user, $email, false, 'admin_not_staff');

            return response()->json(['status' => false, 'message' => 'Not an admin account'], 403);
        }
        if (! $user->status) {
            return response()->json(['status' => false, 'message' => 'Account is disabled'], 403);
        }
        if ($user->locked_at) {
            SecurityLog::attempt($request, $user, $email, false, 'locked');

            return AuthFlow::lockedResponse();
        }
        if (TwoFactor::enabled($user)) {
            $token = TwoFactor::createChallenge($user, AdminSecurity::CLIENT, $request->ip());
            SecurityLog::attempt($request, $user, $email, false, 'admin_2fa_required');

            return response()->json([
                'status' => false,
                'twoFactorRequired' => true,
                'challengeToken' => $token,
                'expiresIn' => (int) Settings::get('account_security.challenge_ttl_minutes', 5) * 60,
                'message' => 'Enter the 6-digit code from your authenticator app',
            ]);
        }

        return AdminSecurity::issue($user, $request, 'password');
    }

    public function refresh(Request $request): JsonResponse
    {
        $token = trim((string) ($request->input('refresh')
            ?? $request->input('refreshToken')
            ?? $request->cookie(config('battleasia.cookie.admin_refresh'))
            ?? $request->cookie(config('battleasia.cookie.refresh'))
            ?? ''));
        $payload = $token ? Jwt::verify($token) : null;
        if (! $payload || empty($payload['userId']) || ($payload['typ'] ?? null) !== 'refresh') {
            return response()->json(['status' => false, 'message' => 'Invalid token'], 401);
        }
        $user = User::find($payload['userId']);
        if (! $user || ! $user->status || ! $user->isAdminRole()) {
            return response()->json(['status' => false, 'message' => 'Invalid token'], 401);
        }
        if (isset($payload['ver']) && (int) $payload['ver'] !== $user->tokenVersion()) {
            return response()->json(['status' => false, 'message' => 'Invalid token'], 401);
        }
        if (! empty($payload['sid'])) {
            // W4: tracked admin session — must be live + admin-scoped; slides the idle timer.
            $sid = (string) $payload['sid'];
            $err = AdminSecurity::checkSession($sid, $user);
            $pair = $err === null ? AccountSessions::refresh($sid, $user) : null;
            if (! $pair) {
                return response()->json(['status' => false, 'message' => 'Session expired. Please sign in again.', 'code' => $err ?? 'session_expired'], 401);
            }
        } else {
            // W4: legacy (pre-sid) admin refresh token — upgrade to a tracked, revocable admin session (keeps working).
            $up = AccountSessions::start($user, $request, ['client' => AdminSecurity::CLIENT, 'silent' => true]);
            \App\Models\LoginSession::whereKey($up['session']->id)->update(['mfa_method' => 'refresh_upgrade']);
            $pair = ['accessToken' => $up['accessToken'], 'refreshToken' => $up['refreshToken']];
        }

        return $this->withAdminCookies(response()->json([
            'status' => true,
            'token' => $pair['accessToken'],
            'refreshToken' => $pair['refreshToken'],
            'data' => ['token' => $pair['accessToken']],
            'session' => ['accessToken' => $pair['accessToken'], 'refreshToken' => $pair['refreshToken']],
        ]), $pair['accessToken'], $pair['refreshToken']);
    }

    public function logout(Request $request): JsonResponse
    {
        // W4: revoke the tracked admin session behind this token (access or refresh), if any. Legacy tokens: cookies only.
        $raw = (string) ($request->bearerToken() ?? $request->input('refreshToken') ?? $request->input('refresh')
            ?? $request->cookie(config('battleasia.cookie.admin_access')) ?? $request->cookie(config('battleasia.cookie.admin_refresh')) ?? '');
        $p = $raw !== '' ? Jwt::verify($raw) : null;
        if (! empty($p['sid']) && ! empty($p['userId'])) {
            $s = \App\Models\LoginSession::where('sid', (string) $p['sid'])->where('user_id', $p['userId'])->where('client', AdminSecurity::CLIENT)->first();
            if ($s) {
                AccountSessions::revoke($s, 'logout', (int) $p['userId'], false);
            }
        }
        $response = response()->json(['status' => true, 'message' => 'Logged out']);
        foreach ([config('battleasia.cookie.admin_access'), config('battleasia.cookie.admin_refresh')] as $name) {
            $response->withCookie(cookie()->forget($name, '/'));
        }

        return $response;
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');

        return response()->json(['status' => true, 'user' => UserSerializer::serialize($user),
            'adminSecurity' => AdminSecurity::status($user, $request->attributes->get('sid'))]); // W4 (additive)
    }

    public function verifyPassword(Request $request): JsonResponse
    {
        $password = trim((string) $request->input('password', ''));
        $user = $request->attributes->get('authUser');
        if (! $password || ! Hash::check($password, $user->password)) {
            return response()->json(['status' => false, 'message' => 'Password confirmation failed'], 403);
        }

        return response()->json(['status' => true, 'data' => ['ok' => true]]);
    }

    public function profile(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $user->fill($request->only(['display_name', 'avatar', 'bio']));
        if ($request->filled('displayName')) {
            $user->display_name = $request->input('displayName');
        }
        $user->save();

        return response()->json(['status' => true, 'user' => UserSerializer::serialize($user)]);
    }

    private function withAdminCookies(JsonResponse $response, string $access, string $refresh): JsonResponse
    {
        $secure = app()->isProduction();
        $sameSite = $secure ? 'strict' : 'lax';

        return $response
            ->withCookie(cookie(config('battleasia.cookie.admin_access'), $access, 15, '/', null, $secure, true, false, $sameSite))
            ->withCookie(cookie(config('battleasia.cookie.admin_refresh'), $refresh, 7 * 24 * 60, '/', null, $secure, true, false, $sameSite));
    }
}
