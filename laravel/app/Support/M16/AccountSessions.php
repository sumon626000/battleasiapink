<?php

namespace App\Support\M16;

use App\Models\LoginSession;
use App\Models\User;
use App\Support\Audit;
use App\Support\Events;
use App\Support\Jwt;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Module 16C — real server-side sessions. Each sign-in creates a login_sessions row with a random `sid` that is
 * embedded in the access + refresh JWT. JwtAuth / refresh reject tokens whose sid is revoked, deleted or expired.
 * Tokens without a sid (issued before Module 16) are "legacy" and keep working until they expire.
 */
class AccountSessions
{
    /**
     * Create a session + token pair for a successful sign-in.
     *
     * @return array{accessToken:string,refreshToken:string,sid:string,session:LoginSession}
     */
    public static function start(User $user, Request $request, array $opts = []): array
    {
        $device = Device::parse($request->userAgent(), $opts['client'] ?? SecurityLog::clientHint($request));
        $loc = Device::location($request, $user);
        $hash = Device::hash($device);
        $sid = Str::random(40);
        $now = now();

        $seenBefore = LoginSession::where('user_id', $user->id)->where('device_hash', $hash)->exists();
        $trustedDays = (int) Settings::get('account_security.trusted_device_days', 90);
        $trusted = LoginSession::where('user_id', $user->id)->where('device_hash', $hash)
            ->whereNotNull('trusted_at')->where('trusted_at', '>=', $now->copy()->subDays($trustedDays))->exists();

        $session = LoginSession::create([
            'user_id' => $user->id,
            'username' => $user->username,
            'email' => $user->email,
            'role' => $user->role_type,
            'status' => true,
            'avatar' => $user->avatar,
            'ip' => $request->ip(),
            'country' => $loc['country'],
            'useragent' => mb_substr((string) $request->userAgent(), 0, 1000),
            'expiration' => $now->copy()->addSeconds(self::refreshTtl()),
            'sid' => $sid,
            'client' => $device['client'],
            'device_type' => $device['device_type'],
            'os' => $device['os'],
            'browser' => $device['browser'],
            'device_hash' => $hash,
            'ip_masked' => Device::maskIp($request->ip()),
            'city' => $loc['city'],
            'location_source' => $loc['source'],
            'first_login_at' => $now,
            'last_active_at' => $now,
            'trusted_at' => $trusted ? $now : null,
        ]);

        self::enforceLimit($user, $sid);

        if (! ($opts['silent'] ?? false)) {
            SecurityLog::attempt($request, $user, (string) $user->email, true, 'ok', $sid);
            if (! $seenBefore && ! $trusted && (bool) Settings::get('account_security.new_device_alerts', true)
                && LoginSession::where('user_id', $user->id)->where('id', '!=', $session->id)->exists()) {
                SecurityLog::event($user->id, 'new_device_login', 'warning', ['device' => Device::label($device)], $request, $sid);
                if ($user->login_alerts !== false) {
                    try {
                        Events::emit('account.new_device_login', (int) $user->id, [
                            'device' => Device::label($device),
                            'location' => self::locationLabel($loc['country'], $loc['city']),
                            'ip' => Device::maskIp($request->ip()),
                            'time' => $now->toDayDateTimeString().' UTC',
                            'entity_type' => 'session', 'entity_id' => (string) $session->id,
                        ], "session:{$sid}:new_device");
                    } catch (Throwable $e) {
                        Log::warning('new device event failed: '.$e->getMessage());
                    }
                }
            }
        }

        $pair = Jwt::pair((string) $user->id, $user->tokenVersion(), $sid);

        return $pair + ['sid' => $sid, 'session' => $session];
    }

    /**
     * Validate a sid claim for an authenticated request. Returns null when OK, else a short error code.
     * Updates last_active_at (throttled to once a minute per session).
     */
    public static function check(string $sid, User $user, bool $touch = true): ?string
    {
        $s = LoginSession::where('sid', $sid)->first();
        if (! $s || (string) $s->user_id !== (string) $user->id) {
            return 'session_not_found';
        }
        if ($s->revoked_at) {
            return 'session_revoked';
        }
        if (self::isExpired($s)) {
            return 'session_expired';
        }
        if ($touch && (! $s->last_active_at || $s->last_active_at->lt(now()->subSeconds(60)))) {
            LoginSession::whereKey($s->id)->update(['last_active_at' => now()]);
        }

        return null;
    }

    public static function isExpired(LoginSession $s): bool
    {
        $now = now();
        if ($s->expiration && $s->expiration->lt($now)) {
            return true;
        }
        if ($s->client === AdminSecurity::CLIENT) {
            return AdminSecurity::isExpired($s); // W4: admin sessions use minute-based idle/absolute timeouts
        }
        $idle = (int) Settings::get('account_security.session_idle_days', 14);
        $last = $s->last_active_at ?? $s->created_at;
        if ($last && $last->lt($now->copy()->subDays($idle))) {
            return true;
        }
        $abs = (int) Settings::get('account_security.session_absolute_days', 60);
        $first = $s->first_login_at ?? $s->created_at;

        return $first && $first->lt($now->copy()->subDays($abs));
    }

    /** Refresh: re-issue a pair for the same sid and slide the idle expiry. */
    public static function refresh(string $sid, User $user): ?array
    {
        if (self::check($sid, $user, false) !== null) {
            return null;
        }
        LoginSession::where('sid', $sid)->update([
            'last_active_at' => now(),
            'expiration' => now()->addSeconds(self::refreshTtl()),
        ]);

        return Jwt::pair((string) $user->id, $user->tokenVersion(), $sid);
    }

    public static function revoke(LoginSession $s, string $reason, ?int $actorId = null, bool $notify = true): bool
    {
        if ($s->revoked_at) {
            return false;
        }
        $updated = LoginSession::whereKey($s->id)->whereNull('revoked_at')->update([
            'revoked_at' => now(), 'revoked_reason' => mb_substr($reason, 0, 120), 'revoked_by' => $actorId, 'status' => false,
        ]);
        if (! $updated) {
            return false;
        }
        SecurityLog::event((int) $s->user_id, 'session_revoked', 'info', [
            'device' => Device::label(['os' => $s->os, 'browser' => $s->browser]), 'reason' => $reason, 'session' => (string) $s->id,
        ], null, $s->sid);
        if ($notify && $s->sid && ! in_array($reason, ['logout', 'expired'], true)) {
            try {
                Events::emit('account.session_revoked', (int) $s->user_id, [
                    'device' => Device::label(['os' => $s->os ?: 'Unknown', 'browser' => $s->browser ?: 'device']),
                    'time' => now()->toDayDateTimeString().' UTC',
                    'entity_type' => 'session', 'entity_id' => (string) $s->id,
                ], "session:{$s->sid}:revoked");
            } catch (Throwable $e) {
                Log::warning('session revoked event failed: '.$e->getMessage());
            }
        }

        return true;
    }

    /**
     * Revoke every active session of a user except $keepSid. Returns count. Emits ONE notification for the batch.
     */
    public static function revokeAll(User $user, ?string $keepSid, string $reason, ?int $actorId = null): int
    {
        $rows = LoginSession::where('user_id', $user->id)->whereNull('revoked_at')
            ->when($keepSid, fn ($q) => $q->where(fn ($w) => $w->whereNull('sid')->orWhere('sid', '!=', $keepSid)))
            ->get();
        $n = 0;
        foreach ($rows as $s) {
            $n += self::revoke($s, $reason, $actorId, false) ? 1 : 0;
        }

        return $n;
    }

    /** Active (non-revoked, non-expired) sessions of a user, newest activity first. */
    public static function active(User $user)
    {
        return LoginSession::where('user_id', $user->id)->whereNull('revoked_at')->whereNotNull('sid')
            ->orderByDesc('last_active_at')->orderByDesc('id')->get()
            ->reject(fn ($s) => self::isExpired($s))->values();
    }

    private static function enforceLimit(User $user, string $currentSid): void
    {
        $max = (int) Settings::get('account_security.max_sessions', 0);
        if ($max <= 0) {
            return;
        }
        $active = self::active($user);
        if ($active->count() <= $max) {
            return;
        }
        $excess = $active->sortBy(fn ($s) => optional($s->last_active_at)->getTimestamp() ?? 0)
            ->filter(fn ($s) => $s->sid !== $currentSid)->take($active->count() - $max);
        foreach ($excess as $s) {
            self::revoke($s, 'session_limit');
        }
    }

    public static function serialize(LoginSession $s, ?string $currentSid = null, bool $admin = false): array
    {
        $trustedDays = (int) Settings::get('account_security.trusted_device_days', 90);
        $trusted = $s->trusted_at && $s->trusted_at->gte(now()->subDays($trustedDays));
        $row = [
            'id' => (string) $s->id,
            'current' => $currentSid !== null && $s->sid === $currentSid,
            'client' => $s->client ?: 'web',
            'deviceType' => $s->device_type ?: 'desktop',
            'os' => $s->os ?: 'Unknown OS',
            'browser' => $s->browser ?: 'Unknown browser',
            'ip' => $s->ip_masked ?: Device::maskIp($s->ip),
            'country' => $s->country ?: null,
            'city' => $s->city ?: null,
            'locationApproximate' => true,
            'locationSource' => $s->location_source ?: 'profile',
            'firstLoginAt' => optional($s->first_login_at ?? $s->created_at)->toIso8601String(),
            'lastActiveAt' => optional($s->last_active_at ?? $s->updated_at)->toIso8601String(),
            'expiresAt' => optional($s->expiration)->toIso8601String(),
            'trusted' => (bool) $trusted,
            'reported' => (bool) $s->reported_at,
            'revokedAt' => optional($s->revoked_at)->toIso8601String(),
            'revokedReason' => $s->revoked_reason,
            'legacy' => ! $s->sid,
        ];
        if ($admin) {
            $row['ipFull'] = $s->ip; // admins with account-security.view only
            $row['userAgent'] = $s->useragent;
            $row['revokedBy'] = $s->revoked_by ? (string) $s->revoked_by : null;
            $row['isDemo'] = (bool) $s->is_demo;
        }

        return $row;
    }

    public static function locationLabel(?string $country, ?string $city): string
    {
        $parts = array_filter([$city, $country]);

        return $parts ? implode(', ', $parts).' (approx.)' : 'Unknown location';
    }

    public static function refreshTtl(): int
    {
        return (int) config('battleasia.jwt_refresh_ttl', 604800);
    }

    /** Audit helper for admin session actions. */
    public static function audit(?int $actorId, string $action, LoginSession $s, ?string $reason): void
    {
        Audit::log($actorId, $action, 'login_session', (string) $s->id, ['revokedAt' => null], ['revokedAt' => now()->toIso8601String()], $reason, ['userId' => (string) $s->user_id]);
    }
}
