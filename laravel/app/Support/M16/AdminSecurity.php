<?php

namespace App\Support\M16;

use App\Models\LoginAttempt;
use App\Models\LoginSession;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\Events;
use App\Support\Settings;
use App\Support\UserSerializer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * W4 — admin / staff account security on top of Module 16:
 *  - admin sessions = login_sessions rows with client 'admin' (sid claim in the admin JWT), own idle/absolute timeouts;
 *  - admin sign-in throttle (email+IP) + account lockout (any IP), 2FA challenge with client 'admin';
 *  - 2FA policy (Settings `account_security.admin_2fa_required` + per-role list) and the enrolment gate;
 *  - re-auth for admin security actions (password always + authenticator code when 2FA is on).
 * The 2FA secret, recovery codes and TOTP replay guard are the SAME user columns as player 2FA (one authenticator per account).
 */
class AdminSecurity
{
    public const CLIENT = 'admin';

    public const GATE_CODE = 'admin_2fa_enrolment_required';

    /** Admin API paths reachable while enrolment is forced (everything else → 403 GATE_CODE). */
    private const ENROLMENT_PATHS = [
        'api/v3/users/auth/me',
        'api/v3/users/auth/logout',
        'api/v3/admin-security/me',
        'api/v3/admin-security/me/2fa/setup',
        'api/v3/admin-security/me/2fa/confirm',
    ];

    // ------------------------------------------------------------------ policy

    /** Why 2FA is required for this staff account: 'all' | 'role' | null. */
    public static function requiredBy(User $user): ?string
    {
        if (! $user->isAdminRole()) {
            return null;
        }
        if ((bool) Settings::get('account_security.admin_2fa_required', false)) {
            return 'all';
        }
        $roles = array_map(fn ($r) => strtolower(trim((string) $r)), (array) Settings::get('account_security.admin_2fa_required_roles', []));
        $roles = array_filter($roles, fn ($r) => $r !== '');
        if (! $roles) {
            return null;
        }
        $mine = array_filter([strtolower((string) $user->role_type), strtolower(trim((string) ($user->role_name ?? '')))]);

        return array_intersect($roles, $mine) ? 'role' : null;
    }

    public static function mustEnrol(User $user): bool
    {
        return self::requiredBy($user) !== null && ! TwoFactor::enabled($user);
    }

    public static function enrolmentAllowedPath(Request $request): bool
    {
        return in_array(trim($request->path(), '/'), self::ENROLMENT_PATHS, true);
    }

    public static function gateResponse(): JsonResponse
    {
        return response()->json(['status' => false, 'code' => self::GATE_CODE, 'enrolmentRequired' => true,
            'message' => 'Two-factor authentication is required for staff accounts. Set up your authenticator to continue.'], 403);
    }

    /** Compact status used by sign-in payloads and /me. */
    public static function status(User $user, ?string $sid = null): array
    {
        $required = self::requiredBy($user);

        return [
            'twoFactorEnabled' => TwoFactor::enabled($user),
            'twoFactorEnabledAt' => optional($user->two_factor_enabled_at)->toIso8601String(),
            'twoFactorRequired' => $required !== null,
            'requiredBy' => $required,
            'enrolmentRequired' => $required !== null && ! TwoFactor::enabled($user),
            'recoveryCodesLeft' => TwoFactor::enabled($user) ? TwoFactor::remainingCodes($user) : 0,
            'recoveryCodesTotal' => (int) Settings::get('account_security.recovery_code_count', 10),
            'recoveryCodesGeneratedAt' => optional($user->recovery_codes_generated_at)->toIso8601String(),
            'sessionTracked' => $sid !== null && $sid !== '',
            'idleMinutes' => self::idleMinutes(),
            'absoluteMinutes' => self::absoluteMinutes(),
        ];
    }

    public static function idleMinutes(): int
    {
        return max(5, (int) Settings::get('account_security.admin_session_idle_minutes', 120));
    }

    public static function absoluteMinutes(): int
    {
        return max(15, (int) Settings::get('account_security.admin_session_absolute_minutes', 720));
    }

    // ------------------------------------------------------------------ sessions

    /** jwt.admin sid check: must be a live session of this user AND an admin-scoped one. Null = OK, else error code. */
    public static function checkSession(string $sid, User $user): ?string
    {
        $client = LoginSession::where('sid', $sid)->value('client');
        if ($client !== null && $client !== self::CLIENT) {
            return 'session_scope'; // player/shop/app session tokens cannot call admin APIs
        }

        return AccountSessions::check($sid, $user);
    }

    /** Admin idle/absolute expiry (called from AccountSessions::isExpired for client=admin rows). */
    public static function isExpired(LoginSession $s): bool
    {
        $now = now();
        $last = $s->last_active_at ?? $s->created_at;
        if ($last && $last->lt($now->copy()->subMinutes(self::idleMinutes()))) {
            return true;
        }
        $first = $s->first_login_at ?? $s->created_at;

        return (bool) ($first && $first->lt($now->copy()->subMinutes(self::absoluteMinutes())));
    }

    /** Active admin sessions of a user (newest first). */
    public static function activeSessions(User $user)
    {
        return LoginSession::where('user_id', $user->id)->where('client', self::CLIENT)->whereNull('revoked_at')->whereNotNull('sid')
            ->orderByDesc('last_active_at')->orderByDesc('id')->get()
            ->reject(fn ($s) => AccountSessions::isExpired($s))->values();
    }

    public static function serializeSession(LoginSession $s, ?string $currentSid, bool $full = false): array
    {
        $row = AccountSessions::serialize($s, $currentSid, $full);
        $row['mfaMethod'] = $s->mfa_method ?: null;
        $row['idleExpiresAt'] = optional(($s->last_active_at ?? $s->created_at)?->copy()->addMinutes(self::idleMinutes()))->toIso8601String();
        $row['absoluteExpiresAt'] = optional(($s->first_login_at ?? $s->created_at)?->copy()->addMinutes(self::absoluteMinutes()))->toIso8601String();
        $row['expired'] = ! $s->revoked_at && AccountSessions::isExpired($s);

        return $row;
    }

    /**
     * Successful admin sign-in: tracked admin session (sid), attempt log, new-device alert, audit row, payload + cookies.
     * $method = password | totp | recovery.
     */
    public static function issue(User $user, Request $request, string $method, array $extra = []): JsonResponse
    {
        $device = Device::parse($request->userAgent(), self::CLIENT);
        $hash = Device::hash($device);
        $hadAny = LoginSession::where('user_id', $user->id)->where('client', self::CLIENT)->exists();
        $known = $hadAny && LoginSession::where('user_id', $user->id)->where('client', self::CLIENT)->where('device_hash', $hash)->exists();

        $pair = AccountSessions::start($user, $request, ['client' => self::CLIENT, 'silent' => true]);
        $session = $pair['session'];
        LoginSession::whereKey($session->id)->update(['mfa_method' => $method]);
        SecurityLog::attempt($request, $user, (string) $user->email, true, 'admin_ok', $pair['sid']);
        $label = Device::label($device);
        $loc = Device::location($request, $user);

        if ($hadAny && ! $known && (bool) Settings::get('account_security.admin_new_device_alerts', true)) {
            SecurityLog::event((int) $user->id, 'admin_new_device_login', 'warning', ['device' => $label], $request, $pair['sid']);
            self::emit('admin.new_device_login', $user, [
                'device' => $label, 'location' => AccountSessions::locationLabel($loc['country'], $loc['city']),
                'ip' => Device::maskIp($request->ip()), 'method' => self::methodLabel($method),
                'entity_type' => 'session', 'entity_id' => (string) $session->id,
            ], "admin-session:{$pair['sid']}:new_device");
        }
        Audit::log((int) $user->id, 'admin_security.signin', 'login_session', (string) $session->id, [], [
            'mfa' => $method, 'device' => $label, 'newDevice' => $hadAny && ! $known,
        ], null, ['ipMasked' => Device::maskIp($request->ip())]);

        $res = response()->json(array_merge([
            'status' => true,
            'token' => $pair['accessToken'],
            'refreshToken' => $pair['refreshToken'],
            'session' => ['accessToken' => $pair['accessToken'], 'refreshToken' => $pair['refreshToken']],
            'user' => UserSerializer::serialize($user->fresh() ?? $user),
            'adminSecurity' => self::status($user, $pair['sid']),
        ], $extra));

        return self::cookies($res, $pair['accessToken'], $pair['refreshToken']);
    }

    public static function cookies(JsonResponse $response, string $access, string $refresh): JsonResponse
    {
        $secure = app()->isProduction();
        $sameSite = $secure ? 'strict' : 'lax';

        return $response
            ->withCookie(cookie(config('battleasia.cookie.admin_access'), $access, 15, '/', null, $secure, true, false, $sameSite))
            ->withCookie(cookie(config('battleasia.cookie.admin_refresh'), $refresh, 7 * 24 * 60, '/', null, $secure, true, false, $sameSite));
    }

    public static function methodLabel(string $method): string
    {
        return match ($method) {
            'totp' => 'password + authenticator code',
            'recovery' => 'password + recovery code',
            'refresh_upgrade' => 'an existing sign-in',
            default => 'password only',
        };
    }

    /**
     * After a 2FA change: bump the token version (kills every other token — legacy + sid, admin + player), revoke the
     * user's other sessions, and hand the CURRENT admin session a fresh pair (a new tracked session for legacy tokens).
     *
     * @return array{accessToken:string,refreshToken:string}
     */
    public static function rotateKeepCurrent(User $user, Request $request, string $reason, string $mfa): array
    {
        $sid = (string) ($request->attributes->get('sid') ?? '');
        self::rotate($user);
        AccountSessions::revokeAll($user, $sid !== '' ? $sid : null, $reason, (int) $user->id);
        $user->refresh();
        if ($sid !== '') {
            LoginSession::where('sid', $sid)->update(['mfa_method' => $mfa, 'last_active_at' => now()]);

            return \App\Support\Jwt::pair((string) $user->id, $user->tokenVersion(), $sid);
        }
        $pair = AccountSessions::start($user, $request, ['client' => self::CLIENT, 'silent' => true]);
        LoginSession::whereKey($pair['session']->id)->update(['mfa_method' => $mfa]);

        return ['accessToken' => $pair['accessToken'], 'refreshToken' => $pair['refreshToken']];
    }

    // ------------------------------------------------------------------ throttle + lockout

    /** 429 when too many admin sign-in failures for this email + IP inside the window. */
    public static function throttled(Request $request, string $email): ?JsonResponse
    {
        $max = (int) Settings::get('account_security.admin_login_max_failures', 5);
        $mins = (int) Settings::get('account_security.admin_login_window_minutes', 15);
        $start = now()->subMinutes($mins);
        // A successful sign-in from this IP, or a staff "clear lockout", resets the count.
        $ok = LoginAttempt::where('email', strtolower($email))->where('created_at', '>=', $start)
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('reason', 'admin_ok')->where('ip', $request->ip()))->orWhere('reason', 'admin_lockout_cleared'))
            ->max('created_at');
        $fails = LoginAttempt::where('success', false)->where('created_at', '>=', $ok ? \Illuminate\Support\Carbon::parse($ok)->addSecond() : $start)
            ->whereIn('reason', ['admin_bad_password', 'admin_unknown_user', 'admin_2fa_failed'])
            ->where('email', strtolower($email))->where('ip', $request->ip())->count();
        if ($fails >= $max) {
            return response()->json(['status' => false, 'message' => "Too many failed sign-in attempts. Try again in {$mins} minutes.",
                'retryAfter' => $mins * 60], 429)->header('Retry-After', (string) ($mins * 60));
        }

        return null;
    }

    /** Seconds until the account lockout ends, or 0 when not locked out. Counts failures from ANY IP. */
    public static function lockoutSeconds(User $user): int
    {
        $max = (int) Settings::get('account_security.admin_lockout_failures', 10);
        $mins = (int) Settings::get('account_security.admin_lockout_minutes', 30);
        $rows = LoginAttempt::where('user_id', $user->id)->where('success', false)
            ->whereIn('reason', ['admin_bad_password', 'admin_2fa_failed'])
            ->where('created_at', '>=', self::lockoutWindowStart($user, $mins))
            ->orderByDesc('created_at')->limit($max)->pluck('created_at');
        if ($rows->count() < $max) {
            return 0;
        }
        $oldest = \Illuminate\Support\Carbon::parse($rows->last());

        return max(1, (int) now()->diffInSeconds($oldest->copy()->addMinutes($mins), false));
    }

    /** Failures only count after the window start AND after the last successful admin sign-in / staff "clear lockout". */
    private static function lockoutWindowStart(User $user, int $mins): \Illuminate\Support\Carbon
    {
        $start = now()->subMinutes($mins);
        $reset = LoginAttempt::where('user_id', $user->id)->whereIn('reason', ['admin_ok', 'admin_lockout_cleared'])
            ->where('created_at', '>=', $start)->max('created_at');

        return $reset ? \Illuminate\Support\Carbon::parse($reset)->addSecond() : $start;
    }

    /** Staff action: end a lockout now (marker row in login_attempts; history is kept). */
    public static function clearLockout(User $user, Request $request): void
    {
        SecurityLog::attempt($request, $user, (string) $user->email, false, 'admin_lockout_cleared');
    }

    public static function lockedOutResponse(int $seconds): JsonResponse
    {
        $m = (int) ceil($seconds / 60);

        return response()->json(['status' => false, 'accountLockedOut' => true, 'retryAfter' => $seconds,
            'message' => "This staff account is temporarily locked after too many failed attempts. Try again in {$m} minute(s) or ask a super admin."], 423)
            ->header('Retry-After', (string) $seconds);
    }

    /** Record a failed admin sign-in step; fires the lockout alert + audit exactly when the threshold is reached. */
    public static function failure(Request $request, ?User $user, string $email, string $reason): void
    {
        SecurityLog::attempt($request, $user, $email, false, $reason);
        if (! $user || ! in_array($reason, ['admin_bad_password', 'admin_2fa_failed'], true)) {
            return;
        }
        $max = (int) Settings::get('account_security.admin_lockout_failures', 10);
        $mins = (int) Settings::get('account_security.admin_lockout_minutes', 30);
        $n = LoginAttempt::where('user_id', $user->id)->where('success', false)
            ->whereIn('reason', ['admin_bad_password', 'admin_2fa_failed'])
            ->where('created_at', '>=', self::lockoutWindowStart($user, $mins))->count();
        if ($n === $max) {
            SecurityLog::event((int) $user->id, 'admin_login_lockout', 'critical', ['failures' => $n], $request);
            Audit::log(null, 'admin_security.lockout', 'user', (string) $user->id, [], ['failures' => $n, 'minutes' => $mins],
                'automatic: too many failed admin sign-ins', ['ipMasked' => Device::maskIp($request->ip())]);
            self::emit('admin.login_lockout', $user, ['count' => (string) $n, 'minutes' => (string) $mins, 'ip' => Device::maskIp($request->ip())],
                'admin-lockout:'.$user->id.':'.now()->format('YmdHi'));
        }
    }

    // ------------------------------------------------------------------ re-auth

    /**
     * Re-authentication for admin security actions: the account password EVERY time, plus an authenticator
     * (or, when $allowRecovery, a recovery) code when 2FA is on. Rate-limited (8 failures / 15 min per user).
     * Returns null when OK, else a 403/429 response. On success returns the 2FA method used via $used.
     */
    public static function reauth(Request $request, User $user, bool $allowRecovery = false, ?string &$used = null): ?JsonResponse
    {
        $limiter = 'w4:admin-reauth:'.$user->id;
        if (RateLimiter::tooManyAttempts($limiter, 8)) {
            return response()->json(['status' => false, 'message' => 'Too many failed confirmations. Try again later.',
                'retryAfter' => RateLimiter::availableIn($limiter)], 429);
        }
        $password = (string) $request->input('password', '');
        $code = trim((string) $request->input('code', ''));
        $twoFa = TwoFactor::enabled($user);
        if ($password === '' || ($twoFa && $code === '')) {
            return response()->json(['status' => false, 'reauthRequired' => true, 'reauthMethod' => $twoFa ? 'password+totp' : 'password',
                'message' => $twoFa ? 'Enter your password and authenticator code' : 'Enter your password',
                'errors' => array_filter(['password' => $password === '' ? 'Required' : null, 'code' => $twoFa && $code === '' ? 'Required' : null])], 403);
        }
        if (! Hash::check($password, (string) $user->password)) {
            RateLimiter::hit($limiter, 900);
            SecurityLog::event((int) $user->id, 'admin_reauth_failed', 'warning', ['step' => 'password'], $request);

            return response()->json(['status' => false, 'reauthRequired' => true, 'message' => 'Incorrect password', 'errors' => ['password' => 'Incorrect password']], 403);
        }
        if ($twoFa) {
            $used = $allowRecovery ? TwoFactor::verifyAny($user, $code) : (TwoFactor::verifyTotp($user, $code) ? 'totp' : null);
            if (! $used) {
                RateLimiter::hit($limiter, 900);
                SecurityLog::event((int) $user->id, 'admin_reauth_failed', 'warning', ['step' => 'code'], $request);

                return response()->json(['status' => false, 'reauthRequired' => true, 'message' => 'Invalid authenticator code', 'errors' => ['code' => 'Invalid code']], 403);
            }
        } else {
            $used = 'password';
        }
        RateLimiter::clear($limiter);

        return null;
    }

    // ------------------------------------------------------------------ staff targeting

    /**
     * Guard for actions on ANOTHER staff account: the actor needs $perm, and only a super admin (role_type admin)
     * may act on a super admin. Returns a 403 response or null.
     */
    public static function denyStaffTarget(Request $request, User $target, string $perm): ?JsonResponse
    {
        if ($deny = AdminAccess::deny($request, $perm)) {
            return $deny;
        }
        $actor = $request->attributes->get('authUser');
        if ($target->role_type === 'admin' && (! $actor instanceof User || $actor->role_type !== 'admin')) {
            return response()->json(['status' => false, 'message' => 'Only a super admin can manage a super admin account'], 403);
        }

        return null;
    }

    // ------------------------------------------------------------------ misc

    public static function emit(string $event, User $user, array $data = [], ?string $key = null): void
    {
        try {
            Events::emit($event, (int) $user->id, $data + ['time' => now()->toDayDateTimeString().' UTC'], $key);
        } catch (Throwable $e) {
            Log::warning("{$event} emit failed: ".$e->getMessage());
        }
    }

    /** Bump the token version (kills every legacy + sid token of the user) — used after 2FA changes. */
    public static function rotate(User $user): void
    {
        $user->token_version = $user->tokenVersion() + 1;
        $user->save(); // step-up windows are keyed by token version, so they die too
    }
}
