<?php

namespace App\Support;

use Firebase\JWT\JWT as FirebaseJwt;
use Firebase\JWT\Key;
use Throwable;

/**
 * JWT helper mirroring the Node service: HS256 tokens with claims
 * { userId, typ: 'access'|'refresh', ver }. Access 15m, refresh 7d.
 */
class Jwt
{
    protected static function secret(): string
    {
        return (string) config('battleasia.jwt_secret');
    }

    public static function signAccess(string $userId, int $ver = 0, ?string $sid = null): string
    {
        return self::sign($userId, 'access', $ver, (int) config('battleasia.jwt_access_ttl'), $sid);
    }

    public static function signRefresh(string $userId, int $ver = 0, ?string $sid = null): string
    {
        return self::sign($userId, 'refresh', $ver, (int) config('battleasia.jwt_refresh_ttl'), $sid);
    }

    /** Module 16: optional `sid` claim binds the token to a revocable login_sessions row. */
    protected static function sign(string $userId, string $typ, int $ver, int $ttl, ?string $sid = null): string
    {
        $now = time();
        $payload = [
            'userId' => $userId,
            'typ' => $typ,
            'ver' => $ver,
            'iat' => $now,
            'exp' => $now + $ttl,
        ];
        if ($sid !== null && $sid !== '') {
            $payload['sid'] = $sid;
        }

        return FirebaseJwt::encode($payload, self::secret(), 'HS256');
    }

    /** Returns decoded payload array or null on any failure/expiry. */
    public static function verify(string $token): ?array
    {
        try {
            $decoded = FirebaseJwt::decode($token, new Key(self::secret(), 'HS256'));

            return json_decode(json_encode($decoded), true);
        } catch (Throwable) {
            return null;
        }
    }

    public static function pair(string $userId, int $ver = 0, ?string $sid = null): array
    {
        return [
            'accessToken' => self::signAccess($userId, $ver, $sid),
            'refreshToken' => self::signRefresh($userId, $ver, $sid),
        ];
    }
}
