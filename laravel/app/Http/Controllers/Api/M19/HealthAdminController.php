<?php

namespace App\Http\Controllers\Api\M19;

use App\Http\Controllers\Controller;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M19\Alerts;
use App\Support\M19\Health;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Module 19 — admin health dashboard, incident history and the M20 summary. Permission `system.health`. */
class HealthAdminController extends Controller
{
    use Responds;

    /** GET /v3/system/health?fresh=1 */
    public function show(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.health')) {
            return $deny;
        }
        $report = Health::run($request->boolean('fresh'));
        $report['uptime'] = Alerts::uptime();
        $report['alertRecipients'] = count(Alerts::recipients());

        return $this->ok($report);
    }

    /** GET /v3/system/health/summary — compact block for the M20 command center. */
    public function summary(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.health')) {
            return $deny;
        }

        return $this->ok(Health::summary());
    }

    /** POST /v3/system/health/check — run checks now, record a snapshot and evaluate alerts (same as the scheduler). */
    public function check(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.health')) {
            return $deny;
        }
        Health::forget();
        $report = Health::run(true);
        Alerts::snapshot($report);
        $res = Alerts::evaluate($report, true);
        Audit::log(AdminAccess::actorId($request), 'system.health.checked', 'system', 'health', [], ['status' => $report['status']] + $res);
        $report['uptime'] = Alerts::uptime();
        $report['alertRecipients'] = count(Alerts::recipients());

        return $this->ok($report, 200, ['alerts' => $res]);
    }

    /** GET /v3/system/alerts?status=open|resolved|all&demo=0|1&page */
    public function alerts(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.health')) {
            return $deny;
        }
        $status = (string) $request->query('status', 'all');
        $q = DB::table('system_alerts')->when(! $request->boolean('demo'), fn ($q) => $q->where('is_demo', false));
        if (in_array($status, ['open', 'resolved'], true)) {
            $q->where('status', $status);
        }
        $per = min(100, max(5, (int) $request->query('perPage', 20)));
        $page = max(1, (int) $request->query('page', 1));
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('first_seen_at')->forPage($page, $per)->get()->map(fn ($a) => Alerts::serialize($a));

        return $this->ok(['results' => $rows, 'total' => $total, 'page' => $page, 'lastPage' => max(1, (int) ceil($total / $per)),
            'openCount' => DB::table('system_alerts')->where('status', 'open')->where('is_demo', false)->count()]);
    }

    /** POST /v3/system/alerts/{id}/ack */
    public function ack(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.health')) {
            return $deny;
        }
        $a = DB::table('system_alerts')->find((int) $id);
        if (! $a) {
            return $this->fail('Alert not found', 404);
        }
        DB::table('system_alerts')->where('id', $a->id)->update(['acknowledged_by' => AdminAccess::actorId($request), 'acknowledged_at' => now(), 'updated_at' => now()]);
        Audit::log(AdminAccess::actorId($request), 'system.alert.acknowledged', 'system_alert', (string) $a->id, [], ['title' => $a->title], $this->reason($request, false));

        return $this->ok(Alerts::serialize(DB::table('system_alerts')->find($a->id)));
    }

    /** GET /v3/system/health/history?hours=24 — snapshots for the status strip (max 500 points). */
    public function history(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.health')) {
            return $deny;
        }
        $hours = min(24 * 30, max(1, (int) $request->query('hours', 24)));
        $rows = DB::table('system_health_snapshots')
            ->when(! $request->boolean('demo'), fn ($q) => $q->where('is_demo', false))
            ->where('created_at', '>=', now()->subHours($hours))->orderBy('created_at')->limit(500)
            ->get(['status', 'created_at', 'duration_ms', 'is_demo'])
            ->map(fn ($r) => ['status' => $r->status, 'at' => Carbon::parse($r->created_at)->toIso8601String(), 'durationMs' => (int) $r->duration_ms, 'isDemo' => (bool) $r->is_demo]);

        return $this->ok(['hours' => $hours, 'points' => $rows]);
    }
}
