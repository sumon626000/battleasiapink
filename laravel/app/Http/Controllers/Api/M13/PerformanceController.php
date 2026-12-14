<?php

namespace App\Http\Controllers\Api\M13;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Module 13 — player data-mode preference (saved to the profile) + real-user web-vitals beacon. */
class PerformanceController extends Controller
{
    private const DATA_MODES = ['auto', 'saver', 'high'];

    private const DEVICE_MODES = ['auto', 'lite', 'full'];

    private const VITALS = ['LCP' => 60000, 'FCP' => 60000, 'TTFB' => 60000, 'INP' => 20000, 'CLS' => 10];

    /** GET /api/v2/me/data-mode */
    public function show(Request $request): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $this->present($request->attributes->get('authUser'))])
            ->header('Cache-Control', 'private, no-store');
    }

    /** PUT /api/v2/me/data-mode {dataMode?: auto|saver|high, deviceMode?: auto|lite|full} */
    public function update(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('authUser');
        $errors = [];
        $data = $request->has('dataMode') ? (string) $request->input('dataMode') : null;
        $device = $request->has('deviceMode') ? (string) $request->input('deviceMode') : null;
        if ($data === null && $device === null) {
            $errors['dataMode'] = 'Provide dataMode and/or deviceMode';
        }
        if ($data !== null && ! in_array($data, self::DATA_MODES, true)) {
            $errors['dataMode'] = 'Must be one of: '.implode(', ', self::DATA_MODES);
        }
        if ($device !== null && ! in_array($device, self::DEVICE_MODES, true)) {
            $errors['deviceMode'] = 'Must be one of: '.implode(', ', self::DEVICE_MODES);
        }
        if ($errors) {
            return response()->json(['status' => false, 'message' => 'Validation failed', 'errors' => $errors], 422);
        }
        $before = ['data_mode' => $user->data_mode, 'device_mode' => $user->device_mode];
        $patch = [];
        if ($data !== null) {
            $patch['data_mode'] = $data;
        }
        if ($device !== null) {
            $patch['device_mode'] = $device;
        }
        DB::table('users')->where('id', $user->id)->update($patch);
        $user->forceFill($patch);
        if ($before !== ['data_mode' => $user->data_mode, 'device_mode' => $user->device_mode]) {
            Audit::log((int) $user->id, 'performance.data_mode_changed', 'user', (string) $user->id, $before, $patch);
        }

        return response()->json(['status' => true, 'message' => 'Saved', 'data' => $this->present($user)]);
    }

    private function present(User $u): array
    {
        $default = (string) Settings::get('performance.default_data_mode', 'auto');

        return [
            'dataMode' => $u->data_mode ?: null,
            'deviceMode' => $u->device_mode ?: null,
            'effectiveDataMode' => $u->data_mode ?: $default,
            'defaultDataMode' => $default,
            'liteAuto' => (bool) Settings::get('performance.lite_auto', true),
        ];
    }

    /**
     * POST /api/v2/perf/vitals (public, throttled) — sampled real-user metrics from the web apps.
     * Body: {app: player|shop|admin, page: "/user/feed", device: mobile|desktop, dataMode, metrics: [{name, value}]}
     */
    public function vitals(Request $request): JsonResponse
    {
        $app = (string) $request->input('app', '');
        $metrics = $request->input('metrics');
        if (! in_array($app, ['player', 'shop', 'admin'], true) || ! is_array($metrics) || count($metrics) > 8) {
            return response()->json(['status' => false, 'message' => 'Invalid payload'], 422);
        }
        // route patterns only: strip ids/query so no personal data is stored
        $page = preg_replace('#/\d+(?=/|$)#', '/:id', (string) parse_url((string) $request->input('page', '/'), PHP_URL_PATH)) ?: '/';
        $page = mb_substr(preg_replace('#[^A-Za-z0-9/_:.-]#', '', $page) ?: '/', 0, 120);
        $device = in_array($request->input('device'), ['mobile', 'desktop'], true) ? (string) $request->input('device') : null;
        $mode = in_array($request->input('dataMode'), self::DATA_MODES, true) ? (string) $request->input('dataMode') : null;
        $rows = [];
        foreach ($metrics as $m) {
            $name = strtoupper((string) ($m['name'] ?? ''));
            $value = $m['value'] ?? null;
            if (! isset(self::VITALS[$name]) || ! is_numeric($value) || $value < 0 || $value > self::VITALS[$name]) {
                continue;
            }
            $rows[] = ['kind' => 'vital', 'name' => $name, 'value' => round((float) $value, $name === 'CLS' ? 4 : 1), 'app' => $app,
                'page' => $page, 'device' => $device, 'data_mode' => $mode, 'created_at' => now()];
        }
        if ($rows) {
            DB::table('perf_samples')->insert($rows);
        }

        return response()->json(['status' => true, 'data' => ['accepted' => count($rows)]], 202);
    }
}
