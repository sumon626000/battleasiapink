<?php

namespace App\Support\M16;

use App\Models\LoginAttempt;
use App\Models\User;
use App\Support\Events;
use App\Support\Settings;
use App\Support\UserSerializer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Module 16 — sign-in helpers shared by AuthController::signin, /signin/2fa and any future OAuth finish flow:
 * failed-login throttling, locked accounts, 2FA challenge, and issuing the normal sign-in payload (with sid tokens).
 */
class AuthFlow
{
    /** 429 when too many failures for this email+IP in the window. */
    public static function throttled(Request $request, string $email): ?JsonResponse
    {
        $max = (int) Settings::get('account_security.login_max_failures', 8);
        $mins = (int) Settings::get('account_security.login_failure_window_minutes', 15);
        $since = now()->subMinutes($mins);
        $fails = LoginAttempt::where('success', false)->where('created_at', '>=', $since)
            ->whereIn('reason', ['bad_password', 'unknown_user', '2fa_failed'])
            ->where(fn ($q) => $q->where('email', strtolower($email))->where('ip', $request->ip()))
            ->count();
        if ($fails >= $max) {
            return response()->json(['status' => false, 'message' => "Too many failed sign-in attempts. Try again in {$mins} minutes.",
                'retryAfter' => $mins * 60], 429)->header('Retry-After', (string) ($mins * 60));
        }

        return null;
    }

    public static function failure(Request $request, ?User $user, string $email, string $reason): void
    {
        SecurityLog::attempt($request, $user, $email, false, $reason);
        if (! $user || ! in_array($reason, ['bad_password', '2fa_failed'], true)) {
            return;
        }
        // Suspicious login alert: exactly when the failure count in the window hits the threshold.
        $max = (int) Settings::get('account_security.login_max_failures', 8);
        $since = now()->subMinutes((int) Settings::get('account_security.login_failure_window_minutes', 15));
        $n = LoginAttempt::where('user_id', $user->id)->where('success', false)->where('created_at', '>=', $since)
            ->whereIn('reason', ['bad_password', '2fa_failed'])->count();
        if ($n === $max) {
            SecurityLog::event((int) $user->id, 'suspicious_login', 'critical', ['failures' => $n], $request);
            try {
                Events::emit('account.suspicious_login', (int) $user->id, [
                    'count' => (string) $n, 'ip' => Device::maskIp($request->ip()), 'time' => now()->toDayDateTimeString().' UTC',
                ], 'suspicious:'.$user->id.':'.now()->format('YmdH'));
            } catch (Throwable $e) {
                Log::warning('suspicious login event failed: '.$e->getMessage());
            }
        }
    }

    public static function lockedResponse(): JsonResponse
    {
        return response()->json(['status' => false, 'accountLocked' => true,
            'message' => 'This account is locked for your protection. Reset your password to unlock it, or contact support.'], 423);
    }

    /** 2FA users get a challenge; everyone else gets the normal payload. */
    public static function challengeOrIssue(User $user, Request $request, array $extra = []): JsonResponse
    {
        if (TwoFactor::enabled($user)) {
            $token = TwoFactor::createChallenge($user, SecurityLog::clientHint($request), $request->ip());
            SecurityLog::attempt($request, $user, (string) $user->email, false, '2fa_required');

            return response()->json([
                'status' => false,
                'twoFactorRequired' => true,
                'challengeToken' => $token,
                'expiresIn' => (int) Settings::get('account_security.challenge_ttl_minutes', 5) * 60,
                'message' => \App\Support\LegacyClient::isApk($request)
                    ? 'Two-factor authentication is enabled. Sign in on battleasia.gg or update the app.' // old APK has no 2FA step
                    : 'Enter the 6-digit code from your authenticator app',
            ]);
        }

        return self::issue($user, $request, $extra);
    }

    /** The normal sign-in payload (same shape as AuthController::signin) + auth cookies. */
    public static function issue(User $user, Request $request, array $extra = []): JsonResponse
    {
        $pair = AccountSessions::start($user, $request);
        $res = response()->json(array_merge([
            'status' => true,
            'token' => $pair['accessToken'],
            'refreshToken' => $pair['refreshToken'],
            'session' => ['accessToken' => $pair['accessToken'], 'refreshToken' => $pair['refreshToken']],
            'user' => UserSerializer::serialize($user),
            'balance' => ['balance' => (float) ($user->balance ?? 0)],
        ], $extra));

        return self::cookies($res, $pair['accessToken'], $pair['refreshToken']);
    }

    public static function cookies(JsonResponse $response, string $access, string $refresh): JsonResponse
    {
        $secure = app()->isProduction();
        $sameSite = $secure ? 'strict' : 'lax';

        return $response
            ->withCookie(cookie(config('battleasia.cookie.access'), $access, 15, '/', null, $secure, true, false, $sameSite))
            ->withCookie(cookie(config('battleasia.cookie.refresh'), $refresh, 7 * 24 * 60, '/', null, $secure, true, false, $sameSite));
    }
}
