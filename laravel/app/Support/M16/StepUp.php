<?php

namespace App\Support\M16;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Module 16 — step-up re-authentication for sensitive actions.
 * 2FA off: current `password` required. 2FA on: a fresh authenticator `code` is required (password alone is not enough).
 * A successful step-up opens a short window (Settings `stepup_window_minutes`) bound to user + session.
 */
class StepUp
{
    /** Returns null when allowed, else a 403/429 JSON response. $always = ignore the window. */
    public static function require(Request $request, User $user, bool $always = false): ?JsonResponse
    {
        $key = self::key($request, $user);
        if (! $always && Cache::get($key)) {
            return null;
        }
        $limiterKey = 'm16:stepup-fail:'.$user->id;
        if (RateLimiter::tooManyAttempts($limiterKey, 8)) {
            return response()->json(['status' => false, 'message' => 'Too many failed confirmations. Try again later.',
                'retryAfter' => RateLimiter::availableIn($limiterKey)], 429);
        }
        $password = (string) ($request->input('password') ?? $request->input('currentPassword') ?? '');
        $code = trim((string) $request->input('code', ''));
        $twoFa = TwoFactor::enabled($user);

        if ($password === '' && $code === '') {
            return self::needed($twoFa);
        }
        $ok = $twoFa
            ? ($code !== '' && TwoFactor::verifyTotp($user, $code))
            : ($password !== '' && Hash::check($password, $user->password));
        if (! $ok) {
            RateLimiter::hit($limiterKey, 900);
            SecurityLog::event((int) $user->id, 'reauth_failed', 'warning', [], $request);

            return response()->json(['status' => false, 'message' => $twoFa ? 'Invalid authenticator code' : 'Incorrect password',
                'reauthRequired' => true, 'reauthMethod' => $twoFa ? 'totp' : 'password'], 403);
        }
        RateLimiter::clear($limiterKey);
        self::grant($request, $user);

        return null;
    }

    public static function grant(Request $request, User $user): void
    {
        $mins = (int) Settings::get('account_security.stepup_window_minutes', 5);
        if ($mins > 0) {
            Cache::put(self::key($request, $user), true, now()->addMinutes($mins));
        }
    }

    public static function forget(Request $request, User $user): void
    {
        Cache::forget(self::key($request, $user));
    }

    public static function active(Request $request, User $user): bool
    {
        return (bool) Cache::get(self::key($request, $user));
    }

    private static function needed(bool $twoFa): JsonResponse
    {
        return response()->json(['status' => false, 'message' => 'Please confirm it is you', 'reauthRequired' => true,
            'reauthMethod' => $twoFa ? 'totp' : 'password'], 403);
    }

    private static function key(Request $request, User $user): string
    {
        return 'm16:stepup:'.$user->id.':'.($request->attributes->get('sid') ?: 'legacy').':'.$user->tokenVersion();
    }
}
