<?php

namespace App\Support\M20;

use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Module 20 — rollups.
 *  capturePresence(): users seen today/yesterday (users.last_seen_at) -> analytics_user_days (insert-or-ignore).
 *  backfillActivity(): historical active days from sign-ins, sessions and match joins (insert-or-ignore).
 *  rollDays(): recompute analytics_daily for closed days with an idempotent upsert (re-running gives identical rows).
 * Real data only (Analytics::liveDaily with includeDemo=false).
 */
class Rollup
{
    /** Extra dimensions stored per metric (besides "all"). */
    public const DIMS = [
        'signups' => ['country'],
        'active_users' => ['country', 'platform'],
        'deposits_bac' => ['country'],
        'deposits_count' => ['country'],
        'withdrawals_bac' => ['country'],
        'net_flow_bac' => ['country'],
        'matches_completed' => ['game'],
        'match_entries' => ['game', 'country'],
        'entry_fees_bac' => ['game'],
    ];

    private static function clientOf(?string $c): ?string
    {
        $c = strtolower((string) $c);

        return $c === 'app' || $c === 'apk' || $c === 'android' ? 'app' : ($c === 'web' ? 'web' : null);
    }

    /** @return int rows inserted */
    public static function capturePresence(): int
    {
        $n = 0;
        $today = Time::today();
        foreach ([$today->subDay(), $today] as $d) {
            $day = $d->toDateString();
            $ids = DB::table('users')->whereBetween('last_seen_at', [Time::startOf($day), Time::endOf($day)])->pluck('id')->all();
            $n += self::insertDays($day, $ids);
        }

        return $n;
    }

    /** @param list<int> $ids */
    private static function insertDays(string $day, array $ids, ?array $clients = null): int
    {
        $n = 0;
        foreach (array_chunk($ids, 500) as $chunk) {
            $clients ??= [];
            $missing = array_values(array_diff($chunk, array_keys($clients)));
            if ($missing) {
                // latest session client per user
                $latest = DB::table('login_sessions')->whereIn('user_id', $missing)->groupBy('user_id')->selectRaw('user_id, MAX(id) AS mid');
                foreach (DB::table('login_sessions')->joinSub($latest, 'l', 'l.mid', '=', 'login_sessions.id')->get(['login_sessions.user_id', 'login_sessions.client']) as $r) {
                    $clients[$r->user_id] = self::clientOf($r->client);
                }
            }
            $rows = array_map(fn ($id) => ['day' => $day, 'user_id' => (int) $id, 'client' => $clients[$id] ?? null], $chunk);
            $n += DB::table('analytics_user_days')->insertOrIgnore($rows);
        }

        return $n;
    }

    /** Historical active days from login attempts / sessions / match joins over the last $days days. */
    public static function backfillActivity(int $days): int
    {
        $from = Time::startOf(Time::today()->subDays(max(1, $days))->toDateString());
        $seen = []; // day => [user => client]
        $add = function ($q, string $tsCol, ?string $clientCol) use (&$seen) {
            $day = Time::dayExpr($tsCol);
            $sel = $clientCol ? "{$day} AS d, user_id, MAX({$clientCol}) AS c" : "{$day} AS d, user_id";
            $groups = $clientCol ? [DB::raw($day), 'user_id'] : [DB::raw($day), 'user_id'];
            foreach ($q->whereNotNull('user_id')->selectRaw($sel)->groupBy($groups)->cursor() as $r) {
                $d = Time::ymd($r->d);
                $c = $clientCol ? self::clientOf($r->c ?? null) : null;
                if (! isset($seen[$d][$r->user_id]) || ($seen[$d][$r->user_id] === null && $c)) {
                    $seen[$d][$r->user_id] = $c;
                }
            }
        };
        $add(DB::table('login_attempts')->where('success', true)->where('created_at', '>=', $from), 'created_at', null);
        $add(DB::table('login_sessions')->where('created_at', '>=', $from), 'created_at', 'client');
        $add(DB::table('login_sessions')->whereNotNull('last_active_at')->where('last_active_at', '>=', $from), 'last_active_at', 'client');
        $add(DB::table('match_participants')->where(DB::raw('COALESCE(joined_at, created_at)'), '>=', $from), 'COALESCE(joined_at, created_at)', null);
        $n = 0;
        foreach ($seen as $d => $users) {
            $n += self::insertDays($d, array_keys($users), $users);
        }

        return $n;
    }

    /**
     * Recompute analytics_daily for closed days [today - $daysBack, yesterday]. Idempotent upsert.
     *
     * @return array{from:string,to:string,rows:int}
     */
    public static function rollDays(?int $daysBack = null, ?string $from = null, ?string $to = null): array
    {
        $today = Time::today();
        $to ??= $today->subDay()->toDateString();
        $from ??= $today->subDays(max(1, $daysBack ?? (int) Settings::get('analytics.rollup_days_back', 3)))->toDateString();
        if ($from > $to) {
            return ['from' => $from, 'to' => $to, 'rows' => 0];
        }
        $days = Time::days($from, $to);
        $base = ['from' => $from, 'to' => $to, 'granularity' => 'day', 'country' => null, 'game' => null, 'platform' => null, 'includeDemo' => false];
        $countries = DB::table('users')->whereNotNull('country')->where('country', '!=', '')->groupBy('country')
            ->selectRaw('country, COUNT(*) AS n')->orderByDesc('n')->limit(25)->pluck('country')->all();
        $games = DB::table('games')->pluck('id')->all();
        $now = now();
        $rows = 0;
        foreach (array_keys(Analytics::METRICS) as $metric) {
            $variants = [['all', '', $base]];
            foreach (self::DIMS[$metric] ?? [] as $dim) {
                $vals = match ($dim) {
                    'country' => $countries,
                    'game' => $games,
                    'platform' => ['web', 'app'],
                };
                foreach ($vals as $v) {
                    $variants[] = [$dim, (string) $v, array_merge($base, [$dim => $dim === 'game' ? (int) $v : (string) $v])];
                }
            }
            foreach ($variants as [$dim, $val, $p]) {
                $daily = Analytics::liveDaily($metric, $p);
                $batch = [];
                foreach ($days as $d) {
                    $v = round((float) ($daily[$d] ?? 0), 2);
                    if ($dim !== 'all' && $v == 0.0) {
                        continue; // keep dimension rows sparse; missing = 0
                    }
                    $batch[] = ['day' => $d, 'metric' => $metric, 'dim' => $dim, 'dim_value' => $val, 'value' => $v, 'computed_at' => $now];
                }
                foreach (array_chunk($batch, 500) as $chunk) {
                    DB::table('analytics_daily')->upsert($chunk, ['day', 'metric', 'dim', 'dim_value'], ['value', 'computed_at']);
                    $rows += count($chunk);
                }
                // a dimension value that became 0 after a correction must not keep its old row
                if ($dim !== 'all') {
                    $keep = array_column($batch, 'day');
                    DB::table('analytics_daily')->where('metric', $metric)->where('dim', $dim)->where('dim_value', $val)
                        ->whereBetween('day', [$from, $to])->when($keep, fn ($q) => $q->whereNotIn('day', $keep))->delete();
                }
            }
        }

        return ['from' => $from, 'to' => $to, 'rows' => $rows];
    }

    public static function lastRun(): ?string
    {
        $v = DB::table('analytics_daily')->max('computed_at');

        return $v ? CarbonImmutable::parse($v)->toIso8601String() : null;
    }
}
