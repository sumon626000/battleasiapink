<?php

namespace App\Http\Controllers\Api\M20;

use App\Http\Controllers\Controller;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M20\Analytics;
use App\Support\M20\Rollup;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Module 20 — analytics API (`/api/v3/analytics/*`, jwt.admin + analytics.view).
 * Common query params: from, to (YYYY-MM-DD, platform timezone), granularity (day|week|month), country (ISO2),
 * game (id), platform (web|app), includeDemo (1 = include demo data; default excluded).
 */
class AnalyticsController extends Controller
{
    private function guard(Request $r): array
    {
        if ($deny = AdminAccess::deny($r, 'analytics.view')) {
            return [null, $deny];
        }
        [$p, $err] = Analytics::params($r->query());
        if ($err) {
            return [null, response()->json(['status' => false, 'message' => (string) reset($err), 'errors' => $err], 422)];
        }

        return [$p, null];
    }

    private function ok(mixed $data): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $data]);
    }

    public function options(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'analytics.view')) {
            return $deny;
        }

        return $this->ok(Analytics::options() + ['rollup' => ['lastRun' => Rollup::lastRun(), 'enabled' => (bool) Settings::get('analytics.use_rollup', true)]]);
    }

    public function overview(Request $r): JsonResponse
    {
        [$p, $deny] = $this->guard($r);

        return $deny ?? $this->ok(Analytics::overview($p));
    }

    public function series(Request $r): JsonResponse
    {
        [$p, $deny] = $this->guard($r);
        if ($deny) {
            return $deny;
        }
        $metrics = array_values(array_filter(explode(',', (string) $r->query('metrics', $r->query('metric', 'signups')))));
        $bad = array_diff($metrics, array_keys(Analytics::METRICS));
        if (! $metrics || $bad || count($metrics) > 6) {
            return response()->json(['status' => false, 'message' => 'Unknown metric', 'errors' => ['metrics' => 'Up to 6 of: '.implode(', ', array_keys(Analytics::METRICS))]], 422);
        }

        return $this->ok(['series' => array_map(fn ($m) => Analytics::series($m, $p), $metrics), 'params' => $p]);
    }

    public function funnel(Request $r): JsonResponse
    {
        [$p, $deny] = $this->guard($r);

        return $deny ?? $this->ok(Analytics::funnel($p));
    }

    public function cohorts(Request $r): JsonResponse
    {
        [$p, $deny] = $this->guard($r);

        return $deny ?? $this->ok(Analytics::cohorts($p, (int) $r->query('weeks', 8)));
    }

    public function revenue(Request $r): JsonResponse
    {
        [$p, $deny] = $this->guard($r);

        return $deny ?? $this->ok(Analytics::revenue($p));
    }

    public function roi(Request $r): JsonResponse
    {
        [$p, $deny] = $this->guard($r);

        return $deny ?? $this->ok(Analytics::roi($p));
    }

    /** POST /rollup {days?} — run the rollup now (settings.edit or analytics.view + audit). */
    public function rollup(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'analytics.view')) {
            return $deny;
        }
        $days = max(1, min(60, (int) $r->input('days', (int) Settings::get('analytics.rollup_days_back', 3))));
        $presence = Rollup::capturePresence();
        $res = Rollup::rollDays($days);
        Audit::log(AdminAccess::actorId($r), 'analytics.rollup_run', 'analytics', null, [], $res + ['presence' => $presence]);

        return $this->ok($res + ['presence' => $presence, 'lastRun' => Rollup::lastRun()]);
    }

    /** GET /export?type=series|funnel|cohorts|revenue|roi (+ metrics for series) — CSV, formula-injection safe, audited. */
    public function export(Request $r): StreamedResponse|JsonResponse
    {
        [$p, $deny] = $this->guard($r);
        if ($deny) {
            return $deny;
        }
        $type = (string) $r->query('type', 'series');
        $rows = [];
        switch ($type) {
            case 'series':
                $metrics = array_values(array_intersect(explode(',', (string) $r->query('metrics', 'signups')), array_keys(Analytics::METRICS)));
                if (! $metrics) {
                    return response()->json(['status' => false, 'message' => 'Unknown metric'], 422);
                }
                $series = array_map(fn ($m) => Analytics::series($m, $p), $metrics);
                $rows[] = array_merge(['period_start'], $metrics);
                foreach ($series[0]['points'] as $i => $pt) {
                    $rows[] = array_merge([$pt['t']], array_map(fn ($s) => $s['points'][$i]['v'] ?? 0, $series));
                }
                break;
            case 'funnel':
                $f = Analytics::funnel($p);
                $rows[] = ['step', 'players', 'pct_of_signups', 'pct_of_previous'];
                foreach ($f['steps'] as $s) {
                    $rows[] = [$s['label'], $s['count'], $s['pctOfStart'], $s['pctOfPrev']];
                }
                break;
            case 'cohorts':
                $c = Analytics::cohorts($p, (int) $r->query('weeks', 8));
                $rows[] = array_merge(['cohort_week', 'size'], array_map(fn ($n) => 'week_'.$n.'_pct', range(0, $c['weeks'] - 1)));
                foreach ($c['rows'] as $row) {
                    $rows[] = array_merge([$row['cohort'], $row['size']], array_map(fn ($cell) => $cell === null ? '' : $cell['pct'], $row['weeks']));
                }
                break;
            case 'revenue':
                $rv = Analytics::revenue($p);
                $rows[] = ['section', 'item', 'bac', 'entries'];
                foreach ($rv['revenue']['bySource'] as $s) {
                    $rows[] = ['revenue', $s['source'], $s['bac'], $s['entries']];
                }
                foreach ($rv['costs']['items'] as $c) {
                    $rows[] = ['cost', $c['account'].' / '.$c['type'], $c['bac'], $c['entries']];
                }
                $rows[] = ['flow', 'deposits', $rv['flows']['depositsBac'], ''];
                $rows[] = ['flow', 'withdrawals', $rv['flows']['withdrawalsBac'], ''];
                $rows[] = ['flow', 'prizes', $rv['costs']['prizesBac'], ''];
                foreach ($rv['flows']['depositsFiat'] as $f) {
                    $rows[] = ['deposits_fiat', $f['currency'], $f['bac'], $f['count'].' (paid '.$f['amount'].' '.$f['currency'].')'];
                }
                break;
            case 'roi':
                $roi = Analytics::roi($p);
                $rows[] = ['program', 'measure', 'value'];
                foreach (['referral', 'missions'] as $prog) {
                    foreach ((array) ($roi[$prog] ?? []) as $k => $v) {
                        if ($k === 'note') {
                            continue;
                        }
                        if (is_array($v)) {
                            foreach ($v as $k2 => $v2) {
                                $rows[] = [$prog, $k.'.'.$k2, $v2];
                            }
                        } else {
                            $rows[] = [$prog, $k, $v];
                        }
                    }
                }
                break;
            default:
                return response()->json(['status' => false, 'message' => 'Unknown export type', 'errors' => ['type' => 'series, funnel, cohorts, revenue or roi']], 422);
        }
        $max = (int) Settings::get('analytics.export_max_rows', 20000);
        $rows = array_slice($rows, 0, $max + 1);
        Audit::log(AdminAccess::actorId($r), 'analytics.exported', 'analytics', $type, [], ['rows' => count($rows) - 1], null, ['params' => $p]);
        $name = 'battleasia-'.$type.'-'.$p['from'].'_'.$p['to'].($p['includeDemo'] ? '-with-demo' : '').'.csv';

        return response()->streamDownload(function () use ($rows, $p) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['# BattleAsia analytics', 'from '.$p['from'], 'to '.$p['to'], 'timezone '.\App\Support\M20\Time::tz(), $p['includeDemo'] ? 'INCLUDES DEMO DATA' : 'real data only', 'generated '.now()->toIso8601String()]);
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => self::cell($v), $row));
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    private static function cell(mixed $v): string
    {
        $s = is_bool($v) ? ($v ? 'true' : 'false') : (string) ($v ?? '');
        if ($s !== '' && ! is_numeric($s) && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $s = "'".$s;
        }

        return $s;
    }

    /** GET /verify — KPI self-check: rollup vs live for the last closed days (used by the UI "data check"). */
    public function verify(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'analytics.view')) {
            return $deny;
        }
        $to = \App\Support\M20\Time::today()->subDay()->toDateString();
        $from = \App\Support\M20\Time::today()->subDays(7)->toDateString();
        $p = ['from' => $from, 'to' => $to, 'granularity' => 'day', 'country' => null, 'game' => null, 'platform' => null, 'includeDemo' => false];
        $out = [];
        foreach (array_keys(Analytics::METRICS) as $m) {
            $live = array_sum(Analytics::liveDaily($m, $p));
            $roll = (float) DB::table('analytics_daily')->where('metric', $m)->where('dim', 'all')->whereBetween('day', [$from, $to])->sum('value');
            $rolled = DB::table('analytics_daily')->where('metric', $m)->where('dim', 'all')->whereBetween('day', [$from, $to])->count();
            $out[] = ['metric' => $m, 'live' => round($live, 2), 'rollup' => round($roll, 2), 'daysRolled' => $rolled, 'match' => abs($live - $roll) < 0.01];
        }

        return $this->ok(['from' => $from, 'to' => $to, 'results' => $out]);
    }
}
