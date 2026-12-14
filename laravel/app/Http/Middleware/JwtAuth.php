<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Jwt;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class JwtAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $this->extractToken($request);
        if (! $token) {
            return response()->json(['status' => false, 'message' => 'Unauthorized'], 401);
        }

        $payload = Jwt::verify($token);
        if (! $payload || empty($payload['userId']) || ($payload['typ'] ?? null) === 'refresh') {
            return response()->json(['status' => false, 'message' => 'Invalid token'], 401);
        }

        $user = User::find($payload['userId']);
        if (! $user || ! $user->status) {
            return response()->json(['status' => false, 'message' => 'Unauthorized'], 401);
        }
        if (isset($payload['ver']) && (int) $payload['ver'] !== $user->tokenVersion()) {
            return response()->json(['status' => false, 'message' => 'Invalid token'], 401);
        }
        // Module 16: tokens carrying a session id must belong to a live (not revoked/expired) session.
        if (! empty($payload['sid'])) {
            $sessionError = \App\Support\M16\AccountSessions::check((string) $payload['sid'], $user);
            if ($sessionError !== null) {
                return response()->json(['status' => false, 'message' => 'Session expired. Please sign in again.', 'code' => $sessionError], 401);
            }
            $request->attributes->set('sid', (string) $payload['sid']);
        }

        $request->attributes->set('userId', (string) $user->id);
        $request->attributes->set('authUser', $user);

        return $next($request);
    }

    private function extractToken(Request $request): ?string
    {
        $header = $request->header('Authorization');
        if ($header) {
            return str_starts_with($header, 'Bearer ') ? substr($header, 7) : $header;
        }

        return $request->cookie(config('battleasia.cookie.access'))
            ?? $request->cookie(config('battleasia.cookie.admin_access'));
    }
}
