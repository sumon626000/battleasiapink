<?php

namespace App\Http\Controllers\Api\M19;

use App\Http\Controllers\Controller;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M19\Health;
use App\Support\M19\Maintenance;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Module 19 — maintenance windows. Permission `system.maintenance`. Every change audited with a reason. */
class MaintenanceAdminController extends Controller
{
    use Responds;

    private const LOCALES = ['en', 'bn', 'hi', 'ur', 'zh'];

    /** GET /v3/system/maintenance?demo=1 */
    public function index(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.maintenance')) {
            return $deny;
        }
        $rows = DB::table('maintenance_windows')->when(! $request->boolean('demo'), fn ($q) => $q->where('is_demo', false))
            ->orderByDesc('starts_at')->limit(100)->get()->map(fn ($r) => Maintenance::serialize($r));

        return $this->ok([
            'windows' => $rows,
            'state' => Maintenance::state(),
            'public' => Maintenance::publicStatus($request),
            'modules' => Maintenance::modules(),
            'locales' => self::LOCALES,
            'settings' => [
                'bypassRoles' => Settings::get('system.maintenance_bypass_roles'), 'allowIps' => Settings::get('system.maintenance_allow_ips'),
                'readOnlyBlockAllWrites' => (bool) Settings::get('system.read_only_block_all_writes'), 'announceHours' => (int) Settings::get('system.announce_hours'),
                'defaultMessage' => Settings::get('system.default_message'),
            ],
            'yourIp' => $request->ip(),
            'serverTime' => now()->toIso8601String(),
        ]);
    }

    /** POST /v3/system/maintenance {title, mode, modules[], messages{}, startsAt|null(=now), endsAt|null, durationMinutes?, announce, allowIps[], reason} */
    public function store(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.maintenance')) {
            return $deny;
        }
        [$data, $errors] = $this->validated($request, null);
        if ($errors) {
            return $this->fail('Please fix the highlighted fields', 422, $errors);
        }
        $reason = $data['_reason'];
        unset($data['_reason']);
        $actor = AdminAccess::actorId($request);
        $now = now();
        $id = DB::table('maintenance_windows')->insertGetId($data + ['created_by' => $actor, 'updated_by' => $actor, 'is_demo' => false, 'created_at' => $now, 'updated_at' => $now]);
        Maintenance::forget();
        Health::forget();
        $row = DB::table('maintenance_windows')->find($id);
        Audit::log($actor, 'system.maintenance.scheduled', 'maintenance_window', (string) $id, [], Maintenance::serialize($row), $reason);

        return $this->ok(Maintenance::serialize($row), 201);
    }

    /** PUT /v3/system/maintenance/{id} — only scheduled or active windows. */
    public function update(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.maintenance')) {
            return $deny;
        }
        $row = DB::table('maintenance_windows')->find((int) $id);
        if (! $row || $row->is_demo) {
            return $this->fail('Window not found', 404);
        }
        $before = Maintenance::serialize($row);
        if (! in_array($before['status'], ['scheduled', 'active'], true)) {
            return $this->fail('Finished or cancelled windows cannot be edited', 409);
        }
        [$data, $errors] = $this->validated($request, $row);
        if ($errors) {
            return $this->fail('Please fix the highlighted fields', 422, $errors);
        }
        unset($data['_reason']);
        DB::table('maintenance_windows')->where('id', $row->id)->update($data + ['updated_by' => AdminAccess::actorId($request), 'updated_at' => now()]);
        Maintenance::forget();
        Health::forget();
        $after = Maintenance::serialize(DB::table('maintenance_windows')->find($row->id));
        Audit::log(AdminAccess::actorId($request), 'system.maintenance.updated', 'maintenance_window', (string) $row->id, $before, $after, $this->reason($request));

        return $this->ok($after);
    }

    /** POST /v3/system/maintenance/{id}/end {reason} — end an active window now (or cancel a scheduled one). */
    public function end(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.maintenance')) {
            return $deny;
        }
        $row = DB::table('maintenance_windows')->find((int) $id);
        if (! $row || $row->is_demo) {
            return $this->fail('Window not found', 404);
        }
        $reason = $this->reason($request);
        if ($reason === null) {
            return $this->fail('A reason is required', 422, ['reason' => 'Required']);
        }
        $before = Maintenance::serialize($row);
        if ($before['status'] === 'active') {
            DB::table('maintenance_windows')->where('id', $row->id)->update(['ended_at' => now(), 'updated_by' => AdminAccess::actorId($request), 'updated_at' => now()]);
            $action = 'system.maintenance.ended';
        } elseif ($before['status'] === 'scheduled') {
            DB::table('maintenance_windows')->where('id', $row->id)->update(['cancelled_at' => now(), 'updated_by' => AdminAccess::actorId($request), 'updated_at' => now()]);
            $action = 'system.maintenance.cancelled';
        } else {
            return $this->fail('This window is already over', 409);
        }
        Maintenance::forget();
        Health::forget();
        $after = Maintenance::serialize(DB::table('maintenance_windows')->find($row->id));
        Audit::log(AdminAccess::actorId($request), $action, 'maintenance_window', (string) $row->id, ['status' => $before['status']], ['status' => $after['status']], $reason);

        return $this->ok($after);
    }

    /** @return array{0:array,1:array} */
    private function validated(Request $request, ?object $existing): array
    {
        $errors = [];
        $reason = $this->reason($request);
        if ($reason === null) {
            $errors['reason'] = 'A reason is required (saved in the audit log)';
        }
        $title = trim((string) $request->input('title', $existing->title ?? ''));
        if ($title === '' || mb_strlen($title) > 191) {
            $errors['title'] = 'Title is required (max 191 characters)';
        }
        $mode = (string) $request->input('mode', $existing->mode ?? 'full');
        if (! in_array($mode, Maintenance::MODES, true)) {
            $errors['mode'] = 'Unknown mode';
        }
        $modules = array_values(array_unique(array_map('strval', (array) $request->input('modules', $existing ? json_decode((string) $existing->modules, true) : []))));
        if ($mode === 'modules') {
            $bad = array_diff($modules, Maintenance::modules());
            if (! $modules || $bad) {
                $errors['modules'] = $bad ? 'Unknown module: '.implode(', ', $bad) : 'Pick at least one module';
            }
        } else {
            $modules = [];
        }
        $messages = [];
        foreach ((array) $request->input('messages', $existing ? json_decode((string) $existing->messages, true) : []) as $loc => $msg) {
            $msg = trim((string) $msg);
            if ($msg === '') {
                continue;
            }
            if (! in_array($loc, self::LOCALES, true)) {
                $errors['messages'] = 'Unknown language: '.$loc;
                continue;
            }
            if (mb_strlen($msg) > 500) {
                $errors['messages.'.$loc] = 'Max 500 characters';
            }
            $messages[$loc] = strip_tags($msg);
        }
        $starts = null;
        $ends = null;
        try {
            $sv = $request->input('startsAt', $existing ? $existing->starts_at : null);
            $starts = $sv ? Carbon::parse($sv) : now();
            if ($existing && Carbon::parse($existing->starts_at)->lte(now())) {
                $starts = Carbon::parse($existing->starts_at); // already started: start time is fixed
            } elseif (! $existing && $starts->lt(now()->subMinutes(5))) {
                $errors['startsAt'] = 'Start time is in the past';
            }
        } catch (Throwable) {
            $errors['startsAt'] = 'Invalid date';
        }
        try {
            if ($request->filled('durationMinutes')) {
                $mins = (int) $request->input('durationMinutes');
                if ($mins < 1 || $mins > 10080) {
                    $errors['durationMinutes'] = '1 minute to 7 days';
                } elseif ($starts) {
                    $ends = $starts->copy()->addMinutes($mins);
                }
            } else {
                $ev = $request->exists('endsAt') ? $request->input('endsAt') : ($existing->ends_at ?? null);
                $ends = $ev ? Carbon::parse($ev) : null;
            }
            if ($ends && $starts && $ends->lte($starts)) {
                $errors['endsAt'] = 'End must be after the start';
            }
            if ($ends && $ends->lte(now())) {
                $errors['endsAt'] = 'End time is in the past';
            }
        } catch (Throwable) {
            $errors['endsAt'] = 'Invalid date';
        }
        $ips = [];
        foreach ((array) $request->input('allowIps', $existing ? json_decode((string) $existing->allow_ips, true) : []) as $ip) {
            $ip = trim((string) $ip);
            if ($ip === '') {
                continue;
            }
            if (! filter_var($ip, FILTER_VALIDATE_IP)) {
                $errors['allowIps'] = 'Invalid IP: '.$ip;
            }
            $ips[] = $ip;
        }

        return [[
            'title' => $title, 'mode' => $mode, 'modules' => json_encode($modules), 'messages' => json_encode((object) $messages),
            'starts_at' => $starts, 'ends_at' => $ends,
            'announce' => $request->has('announce') ? $request->boolean('announce') : (bool) ($existing->announce ?? true),
            'allow_ips' => json_encode(array_values(array_unique($ips))), '_reason' => $reason,
        ], $errors];
    }
}
