<?php

namespace App\Support\M03;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** Modules 03/05 named rate limiters — per player (jwt.auth sets authUser before route throttles), IP fallback. */
class RateLimits
{
    public static function register(): void
    {
        $key = fn (Request $r, string $p) => $p.':'.(($u = $r->attributes->get('authUser')) ? 'u'.$u->id : 'ip'.$r->ip());
        RateLimiter::for('m03-read', fn (Request $r) => Limit::perMinute(120)->by($key($r, 'm03r')));
        RateLimiter::for('m03-claim', fn (Request $r) => Limit::perMinute(30)->by($key($r, 'm03c')));
        RateLimiter::for('m05-play', fn (Request $r) => Limit::perMinute(30)->by($key($r, 'm05p')));
    }
}
