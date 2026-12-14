<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Integration (Wave 2) — safe handling of the client IP for anti-abuse rules.
 *
 * `$request->ip()` is REMOTE_ADDR unless TRUSTED_PROXIES is set (bootstrap/app.php). Behind a CDN edge or a carrier
 * CGNAT many unrelated players share one address, so IP-based rules must degrade safely:
 *  - private / reserved / loopback addresses are never used,
 *  - an address seen on more than `battleasia.risk_shared_ip_users` distinct accounts in 24 h is "shared" and ignored,
 *  - IP signals may only HOLD for review (callers' responsibility) — never auto-reject on IP alone.
 */
class ClientIp
{
    public static function isPublic(?string $ip): bool
    {
        return $ip !== null && $ip !== ''
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    /** Public and not a heavily shared address (CDN edge / CGNAT). Cached 10 minutes per IP; never throws. */
    public static function usableForRisk(?string $ip): bool
    {
        if (! self::isPublic($ip)) {
            return false;
        }
        $max = (int) config('battleasia.risk_shared_ip_users', 15);
        if ($max <= 0) {
            return true;
        }
        try {
            $users = (int) Cache::remember('clientip:shared:'.sha1((string) $ip), 600, fn () => DB::table('login_sessions')
                ->where('ip', $ip)->where('created_at', '>=', now()->subDay())->distinct()->count('user_id'));
        } catch (\Throwable) {
            return false; // unknown → do not use the IP as evidence
        }

        return $users <= $max;
    }
}
