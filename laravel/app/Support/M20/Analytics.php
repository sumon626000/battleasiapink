<?php

namespace App\Support\M20;

use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module 20 — analytics engine.
 *
 * Time series are computed per local day (Time::dayExpr) from source tables and then bucketed by day/week/month.
 * Closed days are read from the `analytics_daily` rollup when the request has no demo and at most one filter that
 * the rollup stores (see Rollup::DIMS); today and every other case are computed live. Results are cached briefly.
 * Demo data is excluded everywhere unless include_demo is on.
 *
 * Filters: country (users.country ISO2), game (matches.game_id), platform (web|app, from sign-in sessions).
 */
class Analytics
{
    /**
     * metric => [label, unit, dims supported, additive across days?]
     */
    public const METRICS = [
        'signups' => ['Sign-ups', 'count', ['country'], true],
        'active_users' => ['Active players', 'count', ['country', 'platform'], false],
        'deposits_bac' => ['Deposits credited', 'bac', ['country'], true],
        'deposits_count' => ['Deposits credited (count)', 'count', ['country'], true],
        'withdrawals_bac' => ['Withdrawals paid', 'bac', ['country'], true],
        'net_flow_bac' => ['Net flow (deposits − withdrawals)', 'bac', ['country'], true],
        'revenue_bac' => ['Platform revenue (fees)', 'bac', [], true],
        'prizes_bac' => ['Prizes paid', 'bac', [], true],
        'matches_completed' => ['Matches completed', 'count', ['game'], true],
        'match_entries' => ['Match entries', 'count', ['game', 'country'], true],
        'entry_fees_bac' => ['Entry fees collected', 'bac', ['game', 'country'], true],
        'tickets_opened' => ['Support tickets opened', 'count', ['country'], true],
        'mission_claims' => ['Mission rewards credited', 'count', ['country'], true],
        'referrals_registered' => ['Referred sign-ups', 'count', ['country'], true],
        'referrals_qualified' => ['Referrals qualified', 'count', ['country'], true],
    ];

    public const GRANULARITIES = ['day', 'week', 'month'];

    /** Platform revenue accounts: fees (matches, transfers, withdrawals, covers) + M11 marketplace settled sales. */
    public const REVENUE_ACCOUNTS = ['platform:fees', 'platform:market_revenue'];

    public const REVENUE_IN = "('platform:fees', 'platform:market_revenue')";

    // ------------------------------------------------------------------ params

    /**
     * Normalise + validate request params. Returns [params, errors].
     *
     * @return array{0: array<string,mixed>, 1: array<string,string>}
     */
    public static function params(array $in): array
    {
        $err = [];
        $today = Time::today();
        $to = self::date($in['to'] ?? null) ?? $today;
        $from = self::date($in['from'] ?? null) ?? $to->subDays(29);
        if (($in['from'] ?? '') !== '' && ! self::date($in['from'])) {
            $err['from'] = 'Use YYYY-MM-DD';
        }
        if (($in['to'] ?? '') !== '' && ! self::date($in['to'])) {
            $err['to'] = 'Use YYYY-MM-DD';
        }
        if ($to->gt($today)) {
            $to = $today;
        }
        if ($from->gt($to)) {
            $err['from'] = 'From must be before To';
        }
        $max = max(7, (int) Settings::get('analytics.max_range_days', 400));
        if ($from->diffInDays($to) + 1 > $max) {
            $err['from'] = "Range is limited to {$max} days";
        }
        $gran = (string) ($in['granularity'] ?? 'day');
        if (! in_array($gran, self::GRANULARITIES, true)) {
            $err['granularity'] = 'day, week or month';
        }
        $country = strtoupper(trim((string) ($in['country'] ?? '')));
        if ($country !== '' && ! preg_match('/^[A-Z]{2}$/', $country)) {
            $err['country'] = 'Two-letter country code';
        }
        $game = trim((string) ($in['game'] ?? ''));
        if ($game !== '' && ! ctype_digit($game)) {
            $err['game'] = 'Game id';
        }
        $platform = strtolower(trim((string) ($in['platform'] ?? '')));
        if ($platform === 'apk') {
            $platform = 'app';
        }
        if ($platform !== '' && ! in_array($platform, ['web', 'app'], true)) {
            $err['platform'] = 'web or app';
        }

        return [[
            'from' => $from->toDateString(), 'to' => $to->toDateString(), 'granularity' => $gran,
            'country' => $country ?: null, 'game' => $game !== '' ? (int) $game : null, 'platform' => $platform ?: null,
            'includeDemo' => in_array((string) ($in['includeDemo'] ?? $in['include_demo'] ?? ''), ['1', 'true'], true),
        ], $err];
    }

    private static function date(mixed $v): ?CarbonImmutable
    {
        if (! is_string($v) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }
        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $v, Time::tz());
        } catch (\Throwable) {
            return null;
        }
    }

    private static function cached(string $kind, array $p, callable $fn): array
    {
        $ttl = (int) Settings::get('analytics.analytics_cache_seconds', 120);
        if ($ttl <= 0) {
            return $fn();
        }
        // today's numbers move; keep the TTL short whenever the range reaches today
        if ($p['to'] === Time::today()->toDateString()) {
            $ttl = min($ttl, 60);
        }

        return Cache::remember('m20:an:'.$kind.':'.sha1(json_encode($p)), $ttl, fn () => self::plain($fn()));
    }

    // ------------------------------------------------------------------ time series

    /** @return array<string,mixed> */
    public static function series(string $metric, array $p): array
    {
        return self::cached('series:'.$metric, $p, function () use ($metric, $p) {
            [$label, $unit, $dims] = self::METRICS[$metric];
            $ignored = [];
            foreach (['country', 'game', 'platform'] as $d) {
                if ($p[$d] !== null && ! in_array($d, $dims, true)) {
                    $ignored[] = $d;
                }
            }
            $days = Time::days($p['from'], $p['to']);

            if ($metric === 'active_users' && $p['granularity'] !== 'day') {
                $values = self::activeBuckets($p);
                $source = 'live';
            } else {
                [$daily, $source] = self::dailyValues($metric, $p);
                $values = [];
                foreach ($days as $d) {
                    $b = Time::bucket($d, $p['granularity']);
                    $values[$b] = ($values[$b] ?? 0) + ($daily[$d] ?? 0);
                }
            }
            $points = [];
            foreach ($values as $b => $v) {
                $points[] = ['t' => $b, 'v' => round((float) $v, 2)];
            }
            $vals = array_column($points, 'v');
            $total = $metric === 'active_users' ? null : round(array_sum($vals), 2);

            return ['metric' => $metric, 'label' => $label, 'unit' => $unit, 'granularity' => $p['granularity'],
                'from' => $p['from'], 'to' => $p['to'], 'timezone' => Time::tz(), 'points' => $points,
                'total' => $total, 'max' => $vals ? max($vals) : 0, 'avg' => $vals ? round(array_sum($vals) / count($vals), 2) : 0,
                'source' => $source, 'ignoredFilters' => $ignored, 'includeDemo' => $p['includeDemo'],
                'computedAt' => now()->toIso8601String()];
        });
    }

    /**
     * Per-day values; closed days from the rollup when allowed.
     *
     * @return array{0: array<string,float>, 1: string}
     */
    public static function dailyValues(string $metric, array $p): array
    {
        $dims = array_filter(['country' => $p['country'], 'game' => $p['game'], 'platform' => $p['platform']], fn ($v) => $v !== null);
        $dims = array_intersect_key($dims, array_flip(self::METRICS[$metric][2]));
        $today = Time::today()->toDateString();
        $useRollup = Settings::get('analytics.use_rollup', true) && ! $p['includeDemo'] && count($dims) <= 1
            && Schema::hasTable('analytics_daily') && $p['from'] < $today;
        if ($useRollup) {
            $dim = $dims ? (string) array_key_first($dims) : 'all';
            $dimVal = $dims ? (string) reset($dims) : '';
            if ($dim === 'all' || in_array($dim, Rollup::DIMS[$metric] ?? [], true)) {
                $closedTo = min($p['to'], CarbonImmutable::parse($today)->subDay()->toDateString());
                $rows = DB::table('analytics_daily')->where('metric', $metric)->where('dim', $dim)->where('dim_value', $dimVal)
                    ->whereBetween('day', [$p['from'], $closedTo])->pluck('value', 'day');
                // the rollup marks every computed (metric, day) with an "all" row, so coverage is checked there
                $covered = DB::table('analytics_daily')->where('metric', $metric)->where('dim', 'all')
                    ->whereBetween('day', [$p['from'], $closedTo])->count();
                if ($covered >= count(Time::days($p['from'], $closedTo))) {
                    $out = [];
                    foreach ($rows as $d => $v) {
                        $out[Time::ymd($d)] = (float) $v;
                    }
                    if ($p['to'] >= $today) {
                        $live = self::liveDaily($metric, array_merge($p, ['from' => $today, 'to' => $today]));
                        $out[$today] = $live[$today] ?? 0;
                    }

                    return [$out, 'rollup'];
                }
            }
        }

        return [self::liveDaily($metric, $p), 'live'];
    }

    /** @return array<string,float> day => value computed from source tables */
    public static function liveDaily(string $metric, array $p): array
    {
        $from = Time::startOf($p['from']);
        $to = Time::endOf($p['to']);
        $demo = (bool) $p['includeDemo'];

        if ($metric === 'net_flow_bac') {
            $a = self::liveDaily('deposits_bac', $p);
            $b = self::liveDaily('withdrawals_bac', $p);
            $out = [];
            foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $d) {
                $out[$d] = round(($a[$d] ?? 0) - ($b[$d] ?? 0), 2);
            }

            return $out;
        }

        if ($metric === 'active_users') {
            if (! Schema::hasTable('analytics_user_days')) {
                return [];
            }
            $q = Demo::excludeUsers(DB::table('analytics_user_days'), 'analytics_user_days.user_id', $demo)
                ->whereBetween('day', [$p['from'], $p['to']]);
            if ($p['platform']) {
                $q->where('client', $p['platform']);
            }
            if ($p['country']) {
                $q->whereIn('user_id', fn (Builder $s) => $s->select('id')->from('users')->where('country', $p['country']));
            }
            $out = [];
            foreach ($q->groupBy('day')->selectRaw('day AS d, COUNT(DISTINCT user_id) AS v')->get() as $r) {
                $out[Time::ymd($r->d)] = (float) $r->v;
            }

            return $out;
        }

        [$q, $tsCol, $agg, $userCol] = self::source($metric, $demo, $p);
        if ($q === null) {
            return [];
        }
        $q->where(DB::raw($tsCol), '>=', $from)->where(DB::raw($tsCol), '<=', $to);
        if ($p['country'] && in_array('country', self::METRICS[$metric][2], true) && $userCol) {
            $q->whereIn($userCol, fn (Builder $s) => $s->select('id')->from('users')->where('country', $p['country']));
        }
        $day = Time::dayExpr($tsCol);
        $rows = $q->selectRaw("{$day} AS d, {$agg} AS v")->groupBy(DB::raw($day))->get();
        $out = [];
        foreach ($rows as $r) {
            $out[Time::ymd($r->d)] = (float) $r->v;
        }

        return $out;
    }

    /**
     * Source query per metric: [query, timestamp expression, aggregate, user column for country filter].
     *
     * @return array{0: ?Builder, 1: string, 2: string, 3: ?string}
     */
    private static function source(string $metric, bool $demo, array $p): array
    {
        switch ($metric) {
            case 'signups':
                $q = Demo::excludeUsers(DB::table('users')->where('role_type', 'player'), 'users.id', $demo);

                return [$q, 'users.created_at', 'COUNT(*)', 'users.id'];
            case 'deposits_bac':
            case 'deposits_count':
                $q = Demo::exclude(DB::table('deposit_histories'), 'deposit_histories', 'user_id', $demo)->where('status', 'completed');

                return [$q, 'COALESCE(deposit_histories.processed_at, deposit_histories.created_at)', $metric === 'deposits_bac' ? 'SUM(coin_amount)' : 'COUNT(*)', 'deposit_histories.user_id'];
            case 'withdrawals_bac':
                $q = Demo::exclude(DB::table('withdrawal_histories'), 'withdrawal_histories', 'user_id', $demo)->where('status', 'completed');

                return [$q, 'COALESCE(withdrawal_histories.processed_at, withdrawal_histories.created_at)', 'SUM(coin_amount)', 'withdrawal_histories.user_id'];
            case 'revenue_bac':
                $q = DB::table('ledger_entries')->where(fn ($w) => $w->whereIn('credit_account', self::REVENUE_ACCOUNTS)->orWhereIn('debit_account', self::REVENUE_ACCOUNTS));

                return [$q, 'ledger_entries.created_at', 'SUM(CASE WHEN credit_account IN '.self::REVENUE_IN.' THEN amount ELSE 0 END) - SUM(CASE WHEN debit_account IN '.self::REVENUE_IN.' THEN amount ELSE 0 END)', null];
            case 'prizes_bac':
                $q = Demo::excludeUsers(DB::table('ledger_entries')->where('ref_type', 'match_winnings'), 'ledger_entries.user_id', $demo);

                return [$q, 'ledger_entries.created_at', 'SUM(amount)', null];
            case 'matches_completed':
                $q = Demo::excludeMatches(DB::table('matches')->where('status', 'complete'), $demo);
                if ($p['game']) {
                    $q->where('game_id', $p['game']);
                }

                return [$q, 'COALESCE(matches.ended_at, matches.results_published_at, matches.match_schedule, matches.updated_at)', 'COUNT(*)', null];
            case 'match_entries':
            case 'entry_fees_bac':
                $q = DB::table('match_participants')->join('matches', 'matches.id', '=', 'match_participants.match_id')
                    ->whereNotIn('matches.status', ['cancel', 'deactive']);
                Demo::excludeMatches($q, $demo);
                Demo::excludeUsers($q, 'match_participants.user_id', $demo);
                if ($p['game']) {
                    $q->where('matches.game_id', $p['game']);
                }

                return [$q, 'COALESCE(match_participants.joined_at, match_participants.created_at)', $metric === 'match_entries' ? 'COUNT(*)' : 'SUM(match_participants.entry_fee)', 'match_participants.user_id'];
            case 'tickets_opened':
                if (! Schema::hasTable('support_tickets')) {
                    return [null, '', '', null];
                }

                return [Demo::exclude(DB::table('support_tickets'), 'support_tickets', 'user_id', $demo), 'support_tickets.created_at', 'COUNT(*)', 'support_tickets.user_id'];
            case 'mission_claims':
                if (! Schema::hasTable('mission_claims')) {
                    return [null, '', '', null];
                }
                $q = Demo::exclude(DB::table('mission_claims'), 'mission_claims', 'user_id', $demo)->where('status', 'credited');

                return [$q, 'COALESCE(mission_claims.credited_at, mission_claims.created_at)', 'COUNT(*)', 'mission_claims.user_id'];
            case 'referrals_registered':
            case 'referrals_qualified':
                if (! Schema::hasTable('referral_events')) {
                    return [null, '', '', null];
                }
                $q = Demo::exclude(DB::table('referral_events'), 'referral_events', 'referred_user_id', $demo);
                if ($metric === 'referrals_qualified') {
                    $q->whereNotNull('qualified_at')->where('status', '!=', 'reversed');

                    return [$q, 'referral_events.qualified_at', 'COUNT(*)', 'referral_events.referred_user_id'];
                }

                return [$q, 'referral_events.created_at', 'COUNT(*)', 'referral_events.referred_user_id'];
        }

        return [null, '', '', null];
    }

    /** Distinct active players per week/month bucket. @return array<string,int> */
    private static function activeBuckets(array $p): array
    {
        $out = [];
        foreach (Time::days($p['from'], $p['to']) as $d) {
            $out[Time::bucket($d, $p['granularity'])] = 0;
        }
        if (! Schema::hasTable('analytics_user_days')) {
            return $out;
        }
        $q = Demo::excludeUsers(DB::table('analytics_user_days'), 'analytics_user_days.user_id', $p['includeDemo'])
            ->whereBetween('day', [$p['from'], $p['to']]);
        if ($p['platform']) {
            $q->where('client', $p['platform']);
        }
        if ($p['country']) {
            $q->whereIn('user_id', fn (Builder $s) => $s->select('id')->from('users')->where('country', $p['country']));
        }
        $seen = [];
        foreach ($q->orderBy('id')->select('day', 'user_id')->cursor() as $r) {
            $b = Time::bucket(Time::ymd($r->day), $p['granularity']);
            if (! isset($seen[$b][$r->user_id])) {
                $seen[$b][$r->user_id] = true;
                $out[$b] = ($out[$b] ?? 0) + 1;
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ overview (headline totals for the range)

    public static function overview(array $p): array
    {
        return self::cached('overview', $p, function () use ($p) {
            $tot = [];
            foreach (['signups', 'deposits_bac', 'withdrawals_bac', 'revenue_bac', 'prizes_bac', 'matches_completed', 'match_entries', 'tickets_opened', 'mission_claims', 'referrals_qualified'] as $m) {
                [$d] = self::dailyValues($m, $p);
                $tot[$m] = round(array_sum($d), 2);
            }
            // distinct active players in the whole range
            $q = Demo::excludeUsers(DB::table('analytics_user_days'), 'analytics_user_days.user_id', $p['includeDemo'])->whereBetween('day', [$p['from'], $p['to']]);
            if ($p['platform']) {
                $q->where('client', $p['platform']);
            }
            if ($p['country']) {
                $q->whereIn('user_id', fn (Builder $s) => $s->select('id')->from('users')->where('country', $p['country']));
            }
            $tot['active_users'] = Schema::hasTable('analytics_user_days') ? (int) $q->distinct()->count('user_id') : 0;
            $tot['net_flow_bac'] = round($tot['deposits_bac'] - $tot['withdrawals_bac'], 2);

            return ['params' => $p, 'totals' => $tot, 'metrics' => collect(self::METRICS)->map(fn ($m, $k) => ['key' => $k, 'label' => $m[0], 'unit' => $m[1], 'dims' => $m[2]])->values(),
                'computedAt' => now()->toIso8601String()];
        });
    }

    // ------------------------------------------------------------------ funnel

    /** Sign-ups in range → email verified → first completed deposit → first match entry. */
    public static function funnel(array $p): array
    {
        return self::cached('funnel', $p, function () use ($p) {
            $users = Demo::excludeUsers(DB::table('users')->where('role_type', 'player'), 'users.id', $p['includeDemo'])
                ->where('created_at', '>=', Time::startOf($p['from']))->where('created_at', '<=', Time::endOf($p['to']));
            if ($p['country']) {
                $users->where('country', $p['country']);
            }
            // strictly nested: each step counts players who also completed every earlier step
            $signups = (clone $users)->count();
            $verifiedQ = (clone $users)->where(fn ($w) => $w->where('email_verified', true)->orWhereNotNull('phone_verified_at'));
            $verified = (clone $verifiedQ)->count();
            $depositedQ = (clone $verifiedQ)->whereExists(fn ($e) => $e->selectRaw('1')->from('deposit_histories')
                ->whereColumn('deposit_histories.user_id', 'users.id')->where('deposit_histories.status', 'completed'));
            $deposited = (clone $depositedQ)->count();
            $playedQ = (clone $depositedQ)->whereExists(function ($e) use ($p) {
                $e->selectRaw('1')->from('match_participants')->join('matches', 'matches.id', '=', 'match_participants.match_id')
                    ->whereColumn('match_participants.user_id', 'users.id');
                Demo::excludeMatches($e, $p['includeDemo']);
                if ($p['game']) {
                    $e->where('matches.game_id', $p['game']);
                }
            });
            $played = $playedQ->count();
            $steps = [['key' => 'signup', 'label' => 'Signed up', 'count' => $signups],
                ['key' => 'verified', 'label' => 'Verified email / phone', 'count' => $verified],
                ['key' => 'deposit', 'label' => 'First deposit', 'count' => $deposited],
                ['key' => 'match', 'label' => 'First match', 'count' => $played]];
            $prev = null;
            foreach ($steps as &$s) {
                $s['pctOfStart'] = $signups ? round($s['count'] * 100 / $signups, 1) : 0;
                $s['pctOfPrev'] = $prev === null ? 100 : ($prev ? round($s['count'] * 100 / $prev, 1) : 0);
                $prev = $s['count'];
            }
            unset($s);

            return ['params' => $p, 'steps' => $steps, 'note' => 'Cohort = players who signed up in the range. Steps are nested (each counts players who also did every earlier step); later steps may have happened after the range.',
                'computedAt' => now()->toIso8601String()];
        });
    }

    // ------------------------------------------------------------------ cohorts / retention

    /** Weekly sign-up cohorts; retention = share of the cohort active in week N after sign-up. */
    public static function cohorts(array $p, int $weeks = 8): array
    {
        $weeks = max(2, min(16, $weeks));

        return self::cached('cohorts:'.$weeks, $p, function () use ($p, $weeks) {
            $end = CarbonImmutable::parse($p['to'])->startOfWeek(CarbonImmutable::MONDAY);
            $start = $end->subWeeks($weeks - 1);
            $users = Demo::excludeUsers(DB::table('users')->where('role_type', 'player'), 'users.id', $p['includeDemo'])
                ->where('created_at', '>=', Time::startOf($start->toDateString()))
                ->where('created_at', '<=', Time::endOf($end->addDays(6)->toDateString()));
            if ($p['country']) {
                $users->where('country', $p['country']);
            }
            $tz = Time::tz();
            $cohortOf = [];
            $sizes = [];
            foreach ($users->select('id', 'created_at')->cursor() as $u) {
                $wk = \Carbon\Carbon::parse($u->created_at, config('app.timezone', 'UTC'))->setTimezone($tz)->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString();
                $cohortOf[$u->id] = $wk;
                $sizes[$wk] = ($sizes[$wk] ?? 0) + 1;
            }
            $active = [];
            if ($cohortOf && Schema::hasTable('analytics_user_days')) {
                foreach (array_chunk(array_keys($cohortOf), 1000) as $chunk) {
                    $q = DB::table('analytics_user_days')->whereIn('user_id', $chunk)->where('day', '>=', $start->toDateString());
                    if ($p['platform']) {
                        $q->where('client', $p['platform']);
                    }
                    foreach ($q->select('user_id', 'day')->cursor() as $r) {
                        $cw = CarbonImmutable::parse($cohortOf[$r->user_id]);
                        $n = (int) floor($cw->diffInDays(CarbonImmutable::parse(Time::ymd($r->day)), false) / 7);
                        if ($n >= 0 && $n < $weeks) {
                            $active[$cohortOf[$r->user_id]][$n][$r->user_id] = true;
                        }
                    }
                }
            }
            $today = Time::today();
            $rows = [];
            for ($w = $start; $w->lte($end); $w = $w->addWeek()) {
                $k = $w->toDateString();
                $size = $sizes[$k] ?? 0;
                $cells = [];
                for ($n = 0; $n < $weeks; $n++) {
                    if ($w->addWeeks($n)->gt($today)) {
                        $cells[] = null; // not reached yet
                        continue;
                    }
                    $c = isset($active[$k][$n]) ? count($active[$k][$n]) : 0;
                    $cells[] = ['users' => $c, 'pct' => $size ? round($c * 100 / $size, 1) : 0];
                }
                $rows[] = ['cohort' => $k, 'size' => $size, 'weeks' => $cells];
            }

            return ['params' => $p, 'weeks' => $weeks, 'rows' => $rows, 'computedAt' => now()->toIso8601String(),
                'note' => 'Week 0 = the sign-up week. Active = seen online, signed in or joined a match that day.'];
        });
    }

    // ------------------------------------------------------------------ revenue / financial breakdown

    public static function revenue(array $p): array
    {
        return self::cached('revenue', $p, function () use ($p) {
            $from = Time::startOf($p['from']);
            $to = Time::endOf($p['to']);
            $demo = $p['includeDemo'];
            $fees = DB::table('ledger_entries')->whereBetween('created_at', [$from, $to])
                ->where(fn ($w) => $w->whereIn('credit_account', self::REVENUE_ACCOUNTS)->orWhereIn('debit_account', self::REVENUE_ACCOUNTS))
                ->groupBy('ref_type')
                ->selectRaw('ref_type, SUM(CASE WHEN credit_account IN '.self::REVENUE_IN.' THEN amount ELSE 0 END) AS inc, SUM(CASE WHEN debit_account IN '.self::REVENUE_IN.' THEN amount ELSE 0 END) AS outg, COUNT(*) AS n')
                ->get();
            $bySource = [];
            $feeTotal = 0;
            foreach ($fees as $r) {
                $net = round((float) $r->inc - (float) $r->outg, 2);
                $feeTotal += $net;
                $bySource[] = ['source' => (string) $r->ref_type, 'label' => ucwords(str_replace('_', ' ', (string) $r->ref_type)), 'bac' => $net, 'entries' => (int) $r->n];
            }
            usort($bySource, fn ($a, $b) => $b['bac'] <=> $a['bac']);

            // platform costs (BAC paid out of platform accounts to players), by account + type
            $costs = DB::table('ledger_entries')->whereBetween('created_at', [$from, $to])
                ->whereIn('debit_account', ['platform:rewards', 'platform:referral', 'platform:support_refunds', 'platform:support_compensation', 'platform:adjust'])
                ->where('credit_account', 'like', 'user:%')
                ->groupBy('debit_account', 'ref_type')->selectRaw('debit_account, ref_type, SUM(amount) AS s, COUNT(*) AS n')->get()
                ->map(fn ($r) => ['account' => $r->debit_account, 'type' => $r->ref_type, 'bac' => round((float) $r->s, 2), 'entries' => (int) $r->n])->values();
            $prizes = (float) DB::table('ledger_entries')->whereBetween('created_at', [$from, $to])->where('ref_type', 'match_winnings')->sum('amount');
            $entries = (float) DB::table('ledger_entries')->whereBetween('created_at', [$from, $to])->where('ref_type', 'match_join')->sum('amount')
                - (float) DB::table('ledger_entries')->whereBetween('created_at', [$from, $to])->whereIn('ref_type', ['match_leave_refund', 'match_refund'])->sum('amount');

            $dep = Demo::exclude(DB::table('deposit_histories'), 'deposit_histories', 'user_id', $demo)->where('status', 'completed')
                ->whereBetween(DB::raw('COALESCE(processed_at, created_at)'), [$from, $to]);
            $fiat = (clone $dep)->groupBy('payment_currency')->selectRaw('payment_currency AS c, SUM(payment_amount) AS amt, SUM(coin_amount) AS bac, COUNT(*) AS n')->get()
                ->map(fn ($r) => ['currency' => $r->c ?: '—', 'amount' => round((float) $r->amt, 2), 'bac' => round((float) $r->bac, 2), 'count' => (int) $r->n])->values();
            $depBac = (float) (clone $dep)->sum('coin_amount');
            $wdr = Demo::exclude(DB::table('withdrawal_histories'), 'withdrawal_histories', 'user_id', $demo)->where('status', 'completed')
                ->whereBetween(DB::raw('COALESCE(processed_at, created_at)'), [$from, $to]);
            $wdrBac = (float) (clone $wdr)->sum('coin_amount');
            $wdrFiat = (clone $wdr)->groupBy('currency_type')->selectRaw('currency_type AS c, SUM(currency_amount) AS amt, COUNT(*) AS n')->get()
                ->map(fn ($r) => ['currency' => $r->c ?: '—', 'amount' => round((float) $r->amt, 2), 'count' => (int) $r->n])->values();

            $market = null;
            if (Schema::hasTable('market_orders')) {
                $amountCol = collect(['total_bac', 'amount_bac', 'price_bac', 'total', 'amount'])->first(fn ($c) => Schema::hasColumn('market_orders', $c));
                $mq = DB::table('market_orders')->whereBetween('created_at', [$from, $to]);
                if (Schema::hasColumn('market_orders', 'is_demo') && ! $demo) {
                    $mq->where(fn ($w) => $w->whereNull('is_demo')->orWhere('is_demo', false));
                }
                $market = ['orders' => (clone $mq)->count(), 'gmvBac' => $amountCol ? round((float) (clone $mq)->sum($amountCol), 2) : null,
                    'settledBac' => round((float) DB::table('ledger_entries')->whereBetween('created_at', [$from, $to])->where('credit_account', 'platform:market_revenue')->sum('amount'), 2),
                    'note' => 'Marketplace orders are paid from the wallet into escrow; only settled items move to platform:market_revenue, which is included in platform revenue. Wallet top-ups are never counted as shop revenue.'];
            }

            return ['params' => $p, 'unit' => 'BAC',
                'revenue' => ['totalBac' => round($feeTotal, 2), 'bySource' => $bySource],
                'costs' => ['items' => $costs, 'totalBac' => round((float) $costs->sum('bac'), 2), 'prizesBac' => round($prizes, 2)],
                'flows' => ['depositsBac' => round($depBac, 2), 'withdrawalsBac' => round($wdrBac, 2), 'netBac' => round($depBac - $wdrBac, 2),
                    'entryFeesBac' => round($entries, 2), 'depositsFiat' => $fiat, 'withdrawalsFiat' => $wdrFiat],
                'marketplace' => $market,
                'notes' => ['Revenue = net BAC booked to platform:fees (match/transfer/withdrawal fees, cover sales) and platform:market_revenue (settled marketplace sales), minus refunds from those accounts. Deposits are wallet top-ups, not revenue, so they are never counted twice.',
                    'Fiat amounts are what players paid per currency, at the rate snapshot stored on each deposit.',
                    'Ledger rows carry no demo flag; demo seeders move no money, so ledger figures are real-only by construction.'],
                'computedAt' => now()->toIso8601String()];
        });
    }

    // ------------------------------------------------------------------ ROI

    public static function roi(array $p): array
    {
        return self::cached('roi', $p, function () use ($p) {
            $from = Time::startOf($p['from']);
            $to = Time::endOf($p['to']);
            $demo = $p['includeDemo'];
            $out = ['params' => $p];

            if (Schema::hasTable('referral_events')) {
                $ev = Demo::exclude(DB::table('referral_events'), 'referral_events', 'referred_user_id', $demo)->whereBetween('created_at', [$from, $to]);
                $reg = (clone $ev)->count();
                $qual = (clone $ev)->whereNotNull('qualified_at')->where('status', '!=', 'reversed')->count();
                $refIds = (clone $ev)->whereNotNull('qualified_at')->where('status', '!=', 'reversed')->select('referred_user_id');
                $cost = (float) DB::table('ledger_entries')->whereBetween('created_at', [$from, $to])->where('debit_account', 'platform:referral')->sum('amount')
                    - (float) DB::table('ledger_entries')->whereBetween('created_at', [$from, $to])->where('credit_account', 'platform:referral')->sum('amount');
                $commission = (float) DB::table('ledger_entries')->whereBetween('created_at', [$from, $to])->where('ref_type', 'referral_commission')->sum('amount');
                $deposits = (float) DB::table('deposit_histories')->where('status', 'completed')->whereIn('user_id', $refIds)->sum('coin_amount');
                $fees = (float) DB::table('match_participants')->whereIn('user_id', (clone $ev)->select('referred_user_id'))->sum('entry_fee');
                $total = $cost + $commission;
                $out['referral'] = ['registered' => $reg, 'qualified' => $qual, 'qualifyRate' => $reg ? round($qual * 100 / $reg, 1) : 0,
                    'rewardCostBac' => round($cost, 2), 'commissionBac' => round($commission, 2), 'totalCostBac' => round($total, 2),
                    'costPerQualifiedBac' => $qual ? round($total / $qual, 2) : null,
                    'referredDepositsBac' => round($deposits, 2), 'referredEntryFeesBac' => round($fees, 2),
                    'depositsPerCostBac' => $total > 0 ? round($deposits / $total, 2) : null,
                    'note' => 'Cost = net BAC paid from platform:referral (after reversals) + deposit commission in the range. Referred deposits/entry fees are lifetime values of players referred in the range.'];
            }

            if (Schema::hasTable('mission_claims')) {
                $mc = Demo::exclude(DB::table('mission_claims'), 'mission_claims', 'user_id', $demo)->where('status', 'credited')
                    ->whereBetween(DB::raw('COALESCE(credited_at, created_at)'), [$from, $to]);
                $claims = (clone $mc)->count();
                $claimers = (clone $mc)->distinct()->count('user_id');
                $missionBac = (float) DB::table('ledger_entries')->whereBetween('created_at', [$from, $to])->where('debit_account', 'platform:rewards')->where('ref_type', 'mission')->sum('amount');
                $spinBac = (float) DB::table('ledger_entries')->whereBetween('created_at', [$from, $to])->where('debit_account', 'platform:rewards')->where('ref_type', 'spin')->sum('amount');
                $days = max(1, count(Time::days($p['from'], $p['to'])));
                $lift = null;
                if (Schema::hasTable('analytics_user_days')) {
                    $act = Demo::excludeUsers(DB::table('analytics_user_days'), 'analytics_user_days.user_id', $demo)->whereBetween('day', [$p['from'], $p['to']]);
                    $cDays = (clone $act)->whereIn('user_id', (clone $mc)->select('user_id'))->count();
                    $cUsers = (clone $act)->whereIn('user_id', (clone $mc)->select('user_id'))->distinct()->count('user_id');
                    $oDays = (clone $act)->whereNotIn('user_id', (clone $mc)->select('user_id'))->count();
                    $oUsers = (clone $act)->whereNotIn('user_id', (clone $mc)->select('user_id'))->distinct()->count('user_id');
                    $lift = ['claimerActiveDays' => $cUsers ? round($cDays / $cUsers, 2) : 0, 'otherActiveDays' => $oUsers ? round($oDays / $oUsers, 2) : 0,
                        'claimers' => $cUsers, 'others' => $oUsers, 'rangeDays' => $days];
                }
                $out['missions'] = ['claims' => $claims, 'claimers' => $claimers, 'missionBac' => round($missionBac, 2), 'spinBac' => round($spinBac, 2),
                    'costPerClaimBac' => $claims ? round($missionBac / $claims, 2) : null, 'engagement' => $lift,
                    'note' => 'Engagement compares average active days in the range of players who claimed a mission reward with other active players (correlation, not causation).'];
            }
            $out['computedAt'] = now()->toIso8601String();

            return $out;
        });
    }

    /** Filter option lists for the UI. */
    public static function options(): array
    {
        return Cache::remember('m20:an:options', 300, fn () => self::plain([
            'countries' => DB::table('users')->whereNotNull('country')->where('country', '!=', '')->groupBy('country')
                ->selectRaw('country, COUNT(*) AS n')->orderByDesc('n')->limit(60)->get()->map(fn ($r) => ['code' => $r->country, 'users' => (int) $r->n])->values(),
            'games' => DB::table('games')->orderBy('name')->get(['id', 'name'])->map(fn ($g) => ['id' => (int) $g->id, 'name' => $g->name])->values(),
            'platforms' => [['key' => 'web', 'label' => 'Web'], ['key' => 'app', 'label' => 'Android app (APK)']],
            'metrics' => collect(self::METRICS)->map(fn ($m, $k) => ['key' => $k, 'label' => $m[0], 'unit' => $m[1], 'dims' => $m[2]])->values(),
            'timezone' => Time::tz(),
        ]));
    }

    /** Arrays/scalars only: the cache store refuses to unserialize objects (cache.serializable_classes = false). */
    public static function plain(mixed $v): mixed
    {
        return json_decode(json_encode($v, JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR), true);
    }
}
