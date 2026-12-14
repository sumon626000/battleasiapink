<?php

namespace App\Http\Controllers\Api\M20;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\M20\CommandCenter;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Module 20 — GET /api/v3/command-center (jwt.admin). One cached snapshot for everyone; sections and inbox rows the
 * admin may not see are removed per request (users.view, payments.view, matches.view, support.view, fraud.view, ...).
 * ?includeDemo=1 adds demo data; ?fresh=1 bypasses the short cache (rate-limited by the route).
 */
class CommandCenterController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $user = $user instanceof User ? $user : null;
        $can = fn (string $p) => AdminAccess::allows($user, $p);
        $demo = in_array((string) $request->query('includeDemo', ''), ['1', 'true'], true);
        $snap = CommandCenter::snapshot($demo, $request->query('fresh') === '1');

        $k = $snap['kpis'];
        $gates = [
            'users' => $can('users.view'), 'money' => $can('payments.view'), 'circulation' => $can('payments.view'),
            'matches' => $can('matches.view'), 'revenue' => $can('payments.view') || $can('analytics.view'),
            'support' => $can('support.view'), 'fraud' => $can('fraud.view'), 'health' => true,
            'storage' => $can('performance.view') || $can('system.health'),
        ];
        foreach ($gates as $section => $ok) {
            if (! $ok) {
                $k[$section] = null;
            }
        }
        $inbox = array_values(array_filter($snap['inbox'], fn ($r) => $can($r['perm'])));

        return response()->json(['status' => true, 'data' => [
            'kpis' => $k, 'inbox' => $inbox,
            'inboxTotal' => array_sum(array_column($inbox, 'count')),
            'generatedAt' => $snap['generatedAt'], 'timezone' => $snap['timezone'], 'includeDemo' => $demo,
            'pollSeconds' => max(10, (int) Settings::get('analytics.poll_seconds', 30)),
            'cacheSeconds' => CommandCenter::ttl(),
            'can' => ['analytics' => $can('analytics.view'), 'fraud' => $can('fraud.view'),
                'health' => $can('system.health'), 'performance' => $can('performance.view')],
        ]]);
    }
}
