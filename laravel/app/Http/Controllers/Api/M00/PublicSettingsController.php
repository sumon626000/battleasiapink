<?php

namespace App\Http\Controllers\Api\M00;

use App\Http\Controllers\Controller;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;

/** Foundation (M00) — GET /api/v2/settings/public: only fields flagged `public: true` (+ each module's `enabled`). */
class PublicSettingsController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(['status' => true, 'data' => Settings::publicValues()])
            ->header('Cache-Control', 'public, max-age=30');
    }
}
