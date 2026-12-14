<?php

namespace App\Http\Middleware;

use App\Support\M19\Maintenance;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Module 19 — maintenance / read-only / module maintenance gate for every API route (see App\Support\M19\Maintenance). */
class M19MaintenanceGate
{
    public function handle(Request $request, Closure $next): Response
    {
        $deny = Maintenance::gate($request);

        return $deny ?? $next($request);
    }
}
