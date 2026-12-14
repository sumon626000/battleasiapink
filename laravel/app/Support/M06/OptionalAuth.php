<?php

namespace App\Support\M06;

use App\Models\User;
use App\Support\Jwt;
use Illuminate\Http\Request;

/** Module 06 — resolve the signed-in user on PUBLIC endpoints (calculator / coupon check). Never throws. */
class OptionalAuth
{
    public static function user(Request $r): ?User
    {
        $u = $r->attributes->get('authUser');
        if ($u instanceof User) {
            return $u;
        }
        $h = (string) $r->header('Authorization', '');
        $t = str_starts_with($h, 'Bearer ') ? substr($h, 7) : (string) $r->cookie(config('battleasia.cookie.access'), '');
        if ($t === '') {
            return null;
        }
        $p = Jwt::verify($t);
        if (! $p || empty($p['userId']) || ($p['typ'] ?? null) === 'refresh') {
            return null;
        }
        $user = User::find($p['userId']);
        if (! $user || ! $user->status || (isset($p['ver']) && (int) $p['ver'] !== $user->tokenVersion())) {
            return null;
        }
        if (! empty($p['sid']) && \App\Support\M16\AccountSessions::check((string) $p['sid'], $user) !== null) {
            return null;
        }

        return $user;
    }
}
