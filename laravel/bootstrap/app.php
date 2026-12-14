<?php

use App\Http\Middleware\JwtAdmin;
use App\Http\Middleware\JwtAuth;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Wave 2 integration: proxy trust from config('battleasia.trusted_proxies') (default none = unchanged).
        $middleware->replace(\Illuminate\Http\Middleware\TrustProxies::class, \App\Http\Middleware\TrustProxiesFromConfig::class);
        $middleware->prependToGroup('api', \App\Http\Middleware\M13PerfSampler::class); // M13: Server-Timing + sampled API latency
        // Module 19: maintenance windows / read-only mode for every API route (admins + allow-listed IPs bypass).
        $middleware->appendToGroup('api', \App\Http\Middleware\M19MaintenanceGate::class);
        $middleware->alias([
            'jwt.auth' => JwtAuth::class,
            'jwt.admin' => JwtAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
