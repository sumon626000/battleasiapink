<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Module 07 — per-user, per-route rate limit (`->middleware(M07Throttle::class.':20,1')` = 20 per 1 minute).
 * The stock `throttle:x,y` keys by IP and shares one bucket across routes, which would let one busy carrier-NAT
 * address lock out every player behind it; this keys by the JWT user (falls back to IP) and the route.
 */
class M07Throttle
{
    public function handle(Request $request, Closure $next, string $max = '60', string $minutes = '1'): Response
    {
        $user = $request->attributes->get('authUser');
        $who = $user ? 'u'.$user->id : 'ip'.$request->ip();
        $route = $request->route();
        $key = 'm07:'.sha1(($route?->uri() ?? $request->path()).'|'.$request->method().'|'.$who);
        $limit = max(1, (int) $max);
        if (RateLimiter::tooManyAttempts($key, $limit)) {
            $retry = RateLimiter::availableIn($key);

            return response()->json(['status' => false, 'message' => "Too many requests — try again in {$retry}s", 'code' => 'rate_limited'], 429, ['Retry-After' => (string) $retry]);
        }
        RateLimiter::hit($key, max(1, (int) $minutes) * 60);

        return $next($request);
    }
}
