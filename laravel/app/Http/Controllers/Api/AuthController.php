<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\PasswordChangedMail;
use App\Mail\WelcomeMail;
use App\Models\LoginSession;
use App\Models\User;
use App\Support\Jwt;
use App\Support\UserSerializer;
use App\Support\VerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class AuthController extends Controller
{
    // ---- GET /check-email ----
    public function checkEmail(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->query('email', '')));
        if (! $email || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['status' => false, 'available' => false, 'message' => 'Invalid email'], 400);
        }

        $existing = User::where('email', $email)->first(['email', 'email_verified']);
        if (! $existing) {
            return response()->json(['status' => true, 'available' => true]);
        }
        if (! $existing->email_verified) {
            return response()->json([
                'status' => true,
                'available' => false,
                'pending' => true,
                'message' => 'Email verification is pending',
            ]);
        }

        return response()->json(['status' => true, 'available' => false, 'message' => 'Email already registered']);
    }

    // ---- POST /signup ----
    public function signup(Request $request): JsonResponse
    {
        $d = $request->all();
        $email = strtolower(trim((string) ($d['email'] ?? '')));
        $password = (string) ($d['password'] ?? '');
        $username = trim((string) ($d['username'] ?? ''));
        $countryCode = (string) ($d['countryCode'] ?? '');
        $mobileNo = (string) ($d['mobileNo'] ?? '');
        $pubgId = (string) ($d['pubgId'] ?? '');
        $gameServer = (string) ($d['gameServer'] ?? '');
        $referredBy = trim((string) ($d['referredBy'] ?? ''));

        if (! $email || ! $password || ! $username || ! $countryCode || ! $mobileNo || ! $pubgId || ! $gameServer) {
            return response()->json(['status' => false, 'message' => 'All required fields must be provided'], 400);
        }
        if (strlen($password) < 8) {
            return response()->json(['status' => false, 'message' => 'Password must be at least 8 characters'], 400);
        }
        if (! in_array($gameServer, config('battleasia.valid_game_servers'), true)) {
            return response()->json(['status' => false, 'message' => 'Invalid game server'], 400);
        }

        $existing = User::where('email', $email)->orWhere('username', $username)->first();
        if ($existing) {
            if (! $existing->email_verified && $existing->email === $email) {
                VerificationService::save($email, 'signup');

                return response()->json([
                    'status' => false,
                    'message' => 'Email verification is pending. A new code has been sent.',
                    'emailVerificationPending' => true,
                    'email' => $email,
                ], 409);
            }
            if ($existing->email === $email) {
                return response()->json(['status' => false, 'message' => 'Email already registered'], 409);
            }

            return response()->json(['status' => false, 'message' => 'Username already taken'], 409);
        }

        $referrerId = null;
        if ($referredBy) {
            // Module 10: case-insensitive code / custom / ambassador code / username (Node parity), self-referral blocked
            $referrerId = \App\Support\M10\Referral::referrerIdForSignup($referredBy, $email, $username);
        }

        $newUser = User::create([
            'email' => $email,
            'username' => $username,
            'password' => Hash::make($password),
            'status' => false,
            'email_verified' => false,
            'balance' => 0,
            'pubg_id' => trim($pubgId),
            'game_server' => $gameServer,
            'country_code' => preg_replace('/\D/', '', $countryCode),
            'mobile_no' => preg_replace('/\D/', '', $mobileNo),
            'referral_code' => $this->generateReferralCode($username),
            'referred_by' => $referrerId,
            'role_type' => 'player',
            'role_name' => 'Player',
            'role_permissions' => [],
            'privacy' => $this->defaultPrivacy(),
            // Module 16: password metadata for the security checklist
            'password_changed_at' => now(),
            'password_strength_ok' => \App\Support\M16\PasswordPolicy::check($password, $username, $email)['ok'],
        ]);

        // Module 10: referral journey row (registration step) + click attribution; never throws
        \App\Support\M10\Referral::onSignup($newUser, $referredBy, $request, 'code', ($d['referralTarget'] ?? null) ? (string) $d['referralTarget'] : null);

        VerificationService::save($email, 'signup');

        return response()->json([
            'status' => true,
            'emailVerificationRequired' => true,
            'email' => $email,
            'message' => 'Account created. Please verify your email.',
        ]);
    }

    // ---- POST /signin ----
    public function signin(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        $password = (string) $request->input('password', '');

        if (! $email || ! $password) {
            return response()->json(['status' => false, 'message' => 'Email and password are required'], 400);
        }
        // Module 16: failed sign-in throttling (per email + IP, Settings Hub)
        if ($throttled = \App\Support\M16\AuthFlow::throttled($request, $email)) {
            return $throttled;
        }

        $user = User::where('email', $email)->first();
        if (! $user || ! Hash::check($password, $user->password)) {
            \App\Support\M16\AuthFlow::failure($request, $user, $email, $user ? 'bad_password' : 'unknown_user');

            return response()->json(['status' => false, 'message' => 'Invalid email or password'], 401);
        }

        if (! $user->status && $user->email_verified === false) {
            VerificationService::save($user->email, 'signup');

            return response()->json([
                'status' => false,
                'message' => 'Email verification required',
                'emailVerificationRequired' => true,
                'email' => $user->email,
            ], 403);
        }
        if (! $user->status) {
            \App\Support\M16\AuthFlow::failure($request, $user, $email, 'disabled');

            return response()->json(['status' => false, 'message' => 'Account is disabled'], 403);
        }
        // Module 16: emergency-locked accounts and two-factor challenge (users without 2FA see no change)
        if ($user->locked_at) {
            \App\Support\M16\AuthFlow::failure($request, $user, $email, 'locked');

            return \App\Support\M16\AuthFlow::lockedResponse();
        }
        if (\App\Support\M16\TwoFactor::enabled($user)) {
            return \App\Support\M16\AuthFlow::challengeOrIssue($user, $request);
        }

        $pair = $this->createLoginSession($user, $request);

        return $this->withAuthCookies(response()->json([
            'status' => true,
            'token' => $pair['accessToken'],
            'refreshToken' => $pair['refreshToken'],
            'session' => ['accessToken' => $pair['accessToken'], 'refreshToken' => $pair['refreshToken']],
            'user' => UserSerializer::serialize($user),
            'balance' => ['balance' => (float) ($user->balance ?? 0)],
        ]), $pair['accessToken'], $pair['refreshToken']);
    }

    // ---- POST /logout ----
    public function logout(Request $request): JsonResponse
    {
        $token = $this->anyToken($request);
        if ($token) {
            $payload = Jwt::verify($token);
            if ($payload && ! empty($payload['userId'])) {
                $user = User::find($payload['userId']);
                if ($user && ! empty($payload['sid'])) {
                    // Module 16: a session-bound token signs out only its own session.
                    $own = LoginSession::where('sid', (string) $payload['sid'])->where('user_id', $user->id)->first();
                    if ($own) {
                        \App\Support\M16\AccountSessions::revoke($own, 'logout', null, false);
                    }
                } elseif ($user && (! isset($payload['ver']) || (int) $payload['ver'] === $user->tokenVersion())) {
                    $user->increment('token_version');
                    LoginSession::where('user_id', $user->id)->delete();
                }
            }
        }

        return $this->clearAuthCookies(response()->json(['status' => true, 'message' => 'Logged out']));
    }

    // ---- POST /refresh ----
    public function refresh(Request $request): JsonResponse
    {
        $token = $this->pickRefresh($request);
        if (! $token) {
            return response()->json(['status' => false, 'message' => 'Invalid token'], 401);
        }
        $payload = Jwt::verify($token);
        if (! $payload || empty($payload['userId']) || ($payload['typ'] ?? null) !== 'refresh') {
            return response()->json(['status' => false, 'message' => 'Invalid token'], 401);
        }
        $user = User::find($payload['userId']);
        if (! $user || ! $user->status) {
            return response()->json(['status' => false, 'message' => 'Invalid token'], 401);
        }
        if (isset($payload['ver']) && (int) $payload['ver'] !== $user->tokenVersion()) {
            return response()->json(['status' => false, 'message' => 'Invalid token'], 401);
        }

        // Module 16: session-bound refresh tokens are rejected once their session is revoked/expired;
        // legacy (pre-sid) refresh tokens are upgraded to a tracked session.
        if (! empty($payload['sid'])) {
            $pair = \App\Support\M16\AccountSessions::refresh((string) $payload['sid'], $user);
            if (! $pair) {
                return response()->json(['status' => false, 'message' => 'Session expired. Please sign in again.', 'code' => 'session_revoked'], 401);
            }
        } elseif ($user->locked_at) {
            return response()->json(['status' => false, 'message' => 'Invalid token'], 401);
        } else {
            $started = \App\Support\M16\AccountSessions::start($user, $request, ['silent' => true]);
            $pair = ['accessToken' => $started['accessToken'], 'refreshToken' => $started['refreshToken']];
        }

        return $this->withAuthCookies(response()->json([
            'status' => true,
            'token' => $pair['accessToken'],
            'refreshToken' => $pair['refreshToken'],
            'data' => ['token' => $pair['accessToken']],
            'session' => ['accessToken' => $pair['accessToken'], 'refreshToken' => $pair['refreshToken']],
        ]), $pair['accessToken'], $pair['refreshToken']);
    }

    // ---- POST /verify-email-signup ----
    public function verifyEmailSignup(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        $code = trim((string) $request->input('code', ''));
        if (! $email || ! $code) {
            return response()->json(['status' => false, 'message' => 'Email and code are required'], 400);
        }

        $user = User::where('email', $email)->first();
        if (! $user || $user->email_verified) {
            return response()->json(['status' => false, 'message' => 'Invalid or expired verification code'], 400);
        }

        $result = VerificationService::check($email, 'signup', $code, true);
        if (! $result['ok']) {
            return response()->json(['status' => false, 'message' => $result['message']], $result['status']);
        }

        $user->email_verified = true;
        $user->status = true;
        $user->save();
        \App\Support\M10\Referral::hookUser((int) $user->id); // Module 10: verification step of the referral journey

        try {
            Mail::to($user->email)->send(new WelcomeMail($user->display_name ?: $user->username));
        } catch (Throwable $e) {
            Log::warning('welcome mail failed: '.$e->getMessage());
        }

        $pair = $this->createLoginSession($user, $request);

        return $this->withAuthCookies(response()->json([
            'status' => true,
            'emailVerified' => true,
            'token' => $pair['accessToken'],
            'refreshToken' => $pair['refreshToken'],
            'session' => ['accessToken' => $pair['accessToken'], 'refreshToken' => $pair['refreshToken']],
            'user' => UserSerializer::serialize($user),
        ]), $pair['accessToken'], $pair['refreshToken']);
    }

    // ---- POST /resend-verification-code ----
    public function resendVerification(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        $sent = ['status' => true, 'message' => 'If an unverified account exists, a verification code has been sent'];
        if (! $email) {
            return response()->json(['status' => false, 'message' => 'Email is required'], 400);
        }
        $user = User::where('email', $email)->first();
        if (! $user || $user->email_verified) {
            return response()->json($sent);
        }
        VerificationService::save($email, 'signup');

        return response()->json($sent);
    }

    // ---- POST /forgot-password ----
    public function forgotPassword(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        if (! $email) {
            return response()->json(['status' => false, 'message' => 'Email is required'], 400);
        }
        $user = User::where('email', $email)->first();
        if ($user) {
            VerificationService::save($email, 'reset');
        }

        return response()->json(['status' => true, 'message' => 'If the email exists, a reset code has been sent']);
    }

    // ---- POST /verify-reset-code ----
    public function verifyResetCode(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        $code = trim((string) $request->input('code', ''));
        if (! $email || ! $code) {
            return response()->json(['status' => false, 'message' => 'Email and code are required'], 400);
        }
        $result = VerificationService::check($email, 'reset', $code, false);
        if (! $result['ok']) {
            return response()->json(['status' => false, 'codeValid' => false, 'message' => $result['message']], $result['status']);
        }

        return response()->json(['status' => true, 'codeValid' => true, 'message' => 'Code verified']);
    }

    // ---- POST /reset-password ----
    public function resetPassword(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        $code = trim((string) $request->input('code', ''));
        $newPassword = (string) $request->input('newPassword', '');
        if (! $email || ! $code || ! $newPassword) {
            return response()->json(['status' => false, 'message' => 'Email, code, and new password are required'], 400);
        }
        if (strlen($newPassword) < 8) {
            return response()->json(['status' => false, 'message' => 'Password must be at least 8 characters'], 400);
        }

        $result = VerificationService::check($email, 'reset', $code, true);
        if (! $result['ok']) {
            return response()->json(['status' => false, 'message' => $result['message']], $result['status']);
        }
        $user = User::where('email', $email)->first();
        if (! $user) {
            return response()->json(['status' => false, 'message' => 'Invalid or expired verification code'], 400);
        }

        $user->password = Hash::make($newPassword);
        $user->increment('token_version');
        // Module 16: password metadata, unlock an emergency-locked account, close all sessions
        $wasLocked = (bool) $user->locked_at;
        $user->password_changed_at = now();
        $user->password_strength_ok = \App\Support\M16\PasswordPolicy::check($newPassword, $user->username, $user->email)['ok'];
        $user->locked_at = null;
        $user->locked_reason = null;
        $user->save();
        \App\Support\M16\AccountSessions::revokeAll($user, null, 'password_reset');
        \App\Support\M16\SecurityLog::event((int) $user->id, 'password_reset', 'warning', [], $request);
        if ($wasLocked) {
            \App\Support\M16\SecurityLog::event((int) $user->id, 'account_unlocked', 'info', ['via' => 'password_reset'], $request);
            try {
                \App\Support\Events::emit('account.recovered', (int) $user->id, ['time' => now()->toDayDateTimeString().' UTC']);
            } catch (Throwable $e) {
                Log::warning('recovered event failed: '.$e->getMessage());
            }
        }

        try {
            Mail::to($user->email)->send(new PasswordChangedMail($user->email, $user->display_name ?: $user->username, $request->ip()));
        } catch (Throwable $e) {
            Log::warning('password-changed mail failed: '.$e->getMessage());
        }

        return response()->json(['status' => true, 'message' => 'Password reset successful']);
    }

    // ---- GET /me (auth) ----
    public function me(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');

        return response()->json(['status' => true, 'user' => UserSerializer::serialize($user)]);
    }

    // ---- POST /verify-password (auth) ----
    public function verifyPassword(Request $request): JsonResponse
    {
        $password = trim((string) $request->input('password', ''));
        if (! $password) {
            return response()->json(['status' => false, 'message' => 'Password is required'], 400);
        }
        $user = $request->attributes->get('authUser');
        if (! Hash::check($password, $user->password)) {
            return response()->json(['status' => false, 'message' => 'Password confirmation failed'], 403);
        }

        return response()->json(['status' => true, 'data' => ['ok' => true]]);
    }

    // ===================== helpers =====================

    private function createLoginSession(User $user, Request $request): array
    {
        // Module 16: real revocable session (sid claim in both tokens) + login history + new-device alert.
        $started = \App\Support\M16\AccountSessions::start($user, $request);

        return ['accessToken' => $started['accessToken'], 'refreshToken' => $started['refreshToken']];
    }

    private function generateReferralCode(string $username): string
    {
        // Module 10: admin-configurable code format (Settings Hub `referral.code_format`), unique across all code kinds
        return \App\Support\M10\Referral::generateCode($username);
    }

    private function defaultPrivacy(): array
    {
        return [
            'profile' => 'public',
            'hideActivity' => false,
            'hideOnline' => false,
            'hideStats' => false,
            'hideStories' => false,
            'hideFollowers' => false,
        ];
    }

    private function anyToken(Request $request): ?string
    {
        $header = $request->header('Authorization');
        if ($header) {
            return str_starts_with($header, 'Bearer ') ? substr($header, 7) : $header;
        }

        return $request->input('refresh')
            ?? $request->input('refreshToken')
            ?? $request->input('token')
            ?? $request->cookie(config('battleasia.cookie.refresh'))
            ?? $request->cookie(config('battleasia.cookie.access'));
    }

    private function pickRefresh(Request $request): ?string
    {
        foreach ([
            (string) $request->input('refresh', ''),
            (string) $request->input('refreshToken', ''),
            (string) $request->cookie(config('battleasia.cookie.refresh'), ''),
            (string) $request->cookie(config('battleasia.cookie.admin_refresh'), ''),
            (string) $request->input('token', ''),
        ] as $candidate) {
            $candidate = trim($candidate);
            if (! $candidate) {
                continue;
            }
            $payload = Jwt::verify($candidate);
            if ($payload && ! empty($payload['userId']) && ($payload['typ'] ?? null) === 'refresh') {
                return $candidate;
            }
        }

        return null;
    }

    private function withAuthCookies(JsonResponse $response, string $access, string $refresh): JsonResponse
    {
        $secure = app()->isProduction();
        $sameSite = $secure ? 'strict' : 'lax';

        return $response
            ->withCookie(cookie(config('battleasia.cookie.access'), $access, 15, '/', null, $secure, true, false, $sameSite))
            ->withCookie(cookie(config('battleasia.cookie.refresh'), $refresh, 7 * 24 * 60, '/', null, $secure, true, false, $sameSite));
    }

    private function clearAuthCookies(JsonResponse $response): JsonResponse
    {
        foreach ([
            config('battleasia.cookie.access'),
            config('battleasia.cookie.refresh'),
            config('battleasia.cookie.admin_access'),
            config('battleasia.cookie.admin_refresh'),
        ] as $name) {
            $response->withCookie(cookie()->forget($name, '/'));
        }

        return $response;
    }
}
