<?php

namespace App\Http\Controllers\Api\M05;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\M03\MissionClaimException;
use App\Support\M03\Missions;
use App\Support\M05\Spin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Module 05 — player spin wheel API (jwt.auth). */
class SpinController extends Controller
{
    private function user(Request $r): User
    {
        return $r->attributes->get('authUser');
    }

    /** GET /api/v2/spin — queue, wheel, animation settings, popup flag, history. */
    public function show(Request $request): JsonResponse
    {
        return response()->json(['status' => true, 'data' => Spin::state($this->user($request), min(50, max(1, (int) $request->query('history', 10))))]);
    }

    /** POST /api/v2/spin/play — consumes the oldest queued spin. Header Idempotency-Key strongly recommended. */
    public function play(Request $request): JsonResponse
    {
        $idem = $request->header('Idempotency-Key') ?: $request->input('idempotencyKey');
        try {
            $data = Spin::play($this->user($request), $idem ? (string) $idem : null, $request->ip(), Missions::deviceHash($request));
        } catch (MissionClaimException $e) {
            return $e->toResponse();
        }

        return response()->json(['status' => true, 'data' => $data]);
    }

    /** POST /api/v2/spin/later — "Spin later": keep the spin in the queue and hide the popup. */
    public function later(Request $request): JsonResponse
    {
        return response()->json(['status' => true, 'data' => Spin::snooze($this->user($request))]);
    }
}
