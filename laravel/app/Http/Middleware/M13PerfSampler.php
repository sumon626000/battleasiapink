<?php

namespace App\Http\Middleware;

use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Module 13 — measured API latency. Adds `Server-Timing: app;dur=<ms>` to every API response and records a sampled
 * share (performance.api_sample_percent) into perf_samples after the response is sent (terminate). Never throws.
 */
class M13PerfSampler
{
    private static ?float $start = null;

    public function handle(Request $request, Closure $next): Response
    {
        self::$start = defined('LARAVEL_START') ? LARAVEL_START : microtime(true);
        $response = $next($request);
        $ms = (microtime(true) - self::$start) * 1000;
        $response->headers->set('Server-Timing', 'app;dur='.round($ms, 1), false);

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            $pct = (int) Settings::get('performance.api_sample_percent', 5);
            if ($pct <= 0 || random_int(1, 100) > $pct || self::$start === null) {
                return;
            }
            $route = $request->route();
            $name = $route ? '/'.ltrim((string) $route->uri(), '/') : '(unmatched)';
            $content = $response->getContent();
            DB::table('perf_samples')->insert([
                'kind' => 'api', 'name' => mb_substr($name, 0, 120), 'method' => $request->method(), 'status' => $response->getStatusCode(),
                'value' => round((microtime(true) - self::$start) * 1000, 1), 'bytes' => is_string($content) ? strlen($content) : null,
                'app' => 'api', 'created_at' => now(),
            ]);
        } catch (Throwable) {
            // measurement must never affect requests
        }
    }
}
