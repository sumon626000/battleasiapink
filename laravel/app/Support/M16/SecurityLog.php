<?php

namespace App\Support\M16;

use App\Models\LoginAttempt;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Module 16 — user-visible security event trail + login attempt history (success + failures). Never throws. */
class SecurityLog
{
    public static function event(int $userId, string $type, string $severity = 'info', array $meta = [], ?Request $request = null, ?string $sid = null): void
    {
        try {
            $request ??= request();
            SecurityEvent::create([
                'user_id' => $userId,
                'type' => mb_substr($type, 0, 60),
                'severity' => in_array($severity, ['info', 'warning', 'critical'], true) ? $severity : 'info',
                'sid' => $sid ?? ($request?->attributes->get('sid')),
                'ip_masked' => Device::maskIp($request?->ip()),
                'meta' => $meta ?: null,
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('security event failed: '.$e->getMessage());
        }
    }

    public static function attempt(Request $request, ?User $user, string $email, bool $success, string $reason, ?string $sid = null): void
    {
        try {
            $d = Device::parse($request->userAgent(), self::clientHint($request));
            $loc = Device::location($request, $user);
            LoginAttempt::create([
                'user_id' => $user?->id,
                'email' => mb_substr(strtolower($email), 0, 191) ?: null,
                'success' => $success,
                'reason' => $reason,
                'ip' => $request->ip(),
                'ip_masked' => Device::maskIp($request->ip()),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
                'device_type' => $d['device_type'],
                'os' => $d['os'],
                'browser' => $d['browser'],
                'country' => $loc['country'],
                'sid' => $sid,
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('login attempt log failed: '.$e->getMessage());
        }
    }

    public static function clientHint(Request $request): ?string
    {
        $c = strtolower((string) ($request->header('X-Client') ?? $request->input('client', '')));

        return in_array($c, ['web', 'shop', 'app', 'admin'], true) ? $c : null;
    }
}
