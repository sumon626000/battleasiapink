<?php

namespace App\Support\M19;

use App\Models\User;
use App\Support\Events;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Module 19 — turns health reports into incidents (`system_alerts`) and notifies admins through the M00 event system
 * (`system.health_alert` / `system.health_resolved`, email + in-app) with a per-problem cooldown.
 */
class Alerts
{
    /** Evaluate a full Health::run() report. Returns ['opened'=>n,'notified'=>n,'resolved'=>n]. */
    public static function evaluate(array $report, bool $notify = true): array
    {
        $out = ['opened' => 0, 'notified' => 0, 'resolved' => 0];
        $onWarn = (bool) Settings::get('system.alerts_enabled', true) && (bool) Settings::get('system.alert_on_warning', false);
        $cooldown = (int) Settings::get('system.alert_cooldown_minutes', 120);
        $enabled = $notify && (bool) Settings::get('system.alerts_enabled', true);
        $now = now();

        $problemKeys = [];
        foreach ($report['checks'] as $c) {
            if (! in_array($c['status'], ['warn', 'fail'], true) || $c['key'] === 'maintenance') { // planned maintenance is not an incident
                continue;
            }
            $problemKeys[] = $c['key'];
            $escalated = false;
            $title = $c['label'].': '.$c['value'];
            $detail = (string) ($c['detail'] ?? '');
            $open = DB::table('system_alerts')->where('check_key', $c['key'])->where('status', 'open')->where('is_demo', false)->first();
            if (! $open) {
                $id = DB::table('system_alerts')->insertGetId([
                    'check_key' => $c['key'], 'severity' => $c['status'], 'status' => 'open', 'title' => mb_substr($title, 0, 191),
                    'detail' => mb_substr($detail, 0, 1000), 'first_seen_at' => $now, 'last_seen_at' => $now, 'notify_count' => 0,
                    'is_demo' => false, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $open = DB::table('system_alerts')->find($id);
                $out['opened']++;
            } else {
                // escalate warn -> fail
                DB::table('system_alerts')->where('id', $open->id)->update([
                    'severity' => ($open->severity === 'fail' || $c['status'] === 'fail') ? 'fail' : 'warn',
                    'title' => mb_substr($title, 0, 191), 'detail' => mb_substr($detail, 0, 1000), 'last_seen_at' => $now, 'updated_at' => $now,
                ]);
                $escalated = $open->severity === 'warn' && $c['status'] === 'fail';
                $open = DB::table('system_alerts')->find($open->id);
                if ($escalated) {
                    $open->last_notified_at = null; // escalation ignores the cooldown
                }
            }
            // W3: the cooldown is per CHECK, not per incident row — a check that flaps (resolve → re-open) can not
            // bypass it. Escalation warn → fail still notifies at once.
            $lastForKey = $open->last_notified_at ? null : DB::table('system_alerts')->where('check_key', $c['key'])->where('is_demo', false)
                ->whereNotNull('last_notified_at')->max('last_notified_at');
            $lastSent = $open->last_notified_at ?: $lastForKey;
            if (! empty($escalated)) {
                $lastSent = null;
            }
            $shouldNotify = $enabled && ($c['status'] === 'fail' || $onWarn)
                && (! $lastSent || Carbon::parse($lastSent)->lte($now->copy()->subMinutes($cooldown)));
            if ($shouldNotify) {
                $sent = self::notify('system.health_alert', [
                    'severity' => strtoupper($c['status'] === 'fail' ? 'critical' : 'warning'),
                    'title' => $title, 'detail' => $detail ?: '—',
                ], "m19:alert:{$open->id}:".(int) $open->notify_count);
                if ($sent > 0) {
                    DB::table('system_alerts')->where('id', $open->id)->update([
                        'last_notified_at' => $now, 'notify_count' => (int) $open->notify_count + 1, 'updated_at' => $now,
                    ]);
                    $out['notified']++;
                }
            }
        }

        // Resolve alerts whose check is healthy now.
        $stale = DB::table('system_alerts')->where('status', 'open')->where('is_demo', false)
            ->when($problemKeys, fn ($q) => $q->whereNotIn('check_key', $problemKeys))->get();
        foreach ($stale as $a) {
            DB::table('system_alerts')->where('id', $a->id)->update(['status' => 'resolved', 'resolved_at' => $now, 'updated_at' => $now]);
            $out['resolved']++;
            if ($enabled && (int) $a->notify_count > 0 && (bool) Settings::get('system.alert_on_resolve', true)) {
                self::notify('system.health_resolved', ['title' => $a->title], "m19:alert:{$a->id}:resolved");
            }
        }

        return $out;
    }

    /** @return int number of recipients the event was emitted to */
    private static function notify(string $event, array $vars, string $key): int
    {
        $n = 0;
        $vars['time'] = now()->timezone((string) Settings::get('core.default_timezone', 'Asia/Dhaka'))->toDayDateTimeString();
        $vars['dashboard_url'] = rtrim((string) env('ADMIN_APP_URL', 'https://admin.battleasia.gg'), '/').'/system/health';
        foreach (self::recipients() as $uid) {
            try {
                Events::emit($event, $uid, $vars + ['entity_type' => 'system_alert'], $key.':u'.$uid);
                $n++;
            } catch (Throwable $e) {
                Log::warning('M19 alert emit failed: '.$e->getMessage());
            }
        }

        return $n;
    }

    /** @return int[] */
    public static function recipients(): array
    {
        $emails = array_values(array_filter(array_map(fn ($e) => strtolower(trim((string) $e)), (array) Settings::get('system.alert_recipients', []))));
        $q = User::query()->where('status', true);
        if ($emails) {
            $q->whereIn(DB::raw('lower(email)'), $emails)->whereIn('role_type', ['admin', 'official', 'agent']);
        } else {
            $q->where('role_type', 'admin');
        }

        return $q->limit(20)->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    /** Record a compact snapshot for uptime / history and prune old ones. */
    public static function snapshot(array $report): void
    {
        try {
            DB::table('system_health_snapshots')->insert([
                'status' => $report['status'],
                'checks' => json_encode(array_map(fn ($c) => ['key' => $c['key'], 'status' => $c['status'], 'value' => $c['value']], $report['checks'])),
                'duration_ms' => (int) ($report['durationMs'] ?? 0),
                'is_demo' => false,
                'created_at' => now(),
            ]);
            $days = (int) Settings::get('system.snapshot_retention_days', 30);
            DB::table('system_health_snapshots')->where('created_at', '<', now()->subDays($days))->delete();
        } catch (Throwable $e) {
            Log::warning('M19 snapshot failed: '.$e->getMessage());
        }
    }

    /** Uptime-style ratios from snapshots (ok or warn = up). */
    public static function uptime(): array
    {
        $out = [];
        foreach (['24h' => 1, '7d' => 7, '30d' => 30] as $label => $days) {
            $q = DB::table('system_health_snapshots')->where('is_demo', false)->where('created_at', '>=', now()->subDays($days));
            $total = (int) (clone $q)->count();
            $up = (int) (clone $q)->whereIn('status', ['ok', 'warn'])->count();
            $out[$label] = ['samples' => $total, 'percent' => $total ? round($up / $total * 100, 2) : null];
        }

        return $out;
    }

    public static function serialize(object $a): array
    {
        $iso = fn ($v) => $v ? Carbon::parse($v)->toIso8601String() : null;

        return [
            'id' => (int) $a->id, 'checkKey' => $a->check_key, 'severity' => $a->severity, 'status' => $a->status,
            'title' => $a->title, 'detail' => $a->detail, 'firstSeenAt' => $iso($a->first_seen_at), 'lastSeenAt' => $iso($a->last_seen_at),
            'lastNotifiedAt' => $iso($a->last_notified_at), 'notifyCount' => (int) $a->notify_count, 'resolvedAt' => $iso($a->resolved_at),
            'acknowledgedAt' => $iso($a->acknowledged_at), 'acknowledgedBy' => $a->acknowledged_by ? (int) $a->acknowledged_by : null,
            'isDemo' => (bool) $a->is_demo,
        ];
    }
}
