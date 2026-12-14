<?php

namespace App\Support\M20;

use App\Support\LiveStats;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Module 20 — admin home "operations center".
 * kpis(): headline numbers (users, money, BAC circulation vs ledger, matches, revenue, support, queues).
 * inbox(): every review queue across modules with count + age of the oldest item, deep-linked.
 * Both are computed from source tables (indexed status/created columns), cached for `analytics.kpi_cache_seconds`
 * and shared by every admin; permission filtering happens per request on top of the cached payload.
 * Demo data (demo users, is_demo rows, DEMO- matches) is excluded unless $includeDemo.
 */
class CommandCenter
{
    public static function ttl(): int
    {
        return max(5, (int) Settings::get('analytics.kpi_cache_seconds', 20));
    }

    /** @return array<string,mixed> */
    public static function snapshot(bool $includeDemo = false, bool $fresh = false): array
    {
        $key = 'm20:cc:'.($includeDemo ? 'demo' : 'real');
        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, self::ttl(), fn () => Analytics::plain([
            'kpis' => self::kpis($includeDemo),
            'inbox' => self::inbox($includeDemo),
            'generatedAt' => now()->toIso8601String(),
            'timezone' => Time::tz(),
            'includeDemo' => $includeDemo,
        ]));
    }

    private static function safe(callable $fn, mixed $fallback = null): mixed
    {
        try {
            return $fn();
        } catch (Throwable $e) {
            Log::warning('M20 command center metric failed: '.$e->getMessage());

            return $fallback;
        }
    }

    private static function t(string $table): bool
    {
        static $c = [];

        return $c[$table] ??= Schema::hasTable($table);
    }

    private static function r(float $v): float
    {
        return round($v, 2);
    }

    /** @return array<string,mixed> */
    public static function kpis(bool $demo): array
    {
        $today = Time::today()->toDateString();
        $start = Time::startOf($today);
        $now = now();

        $players = fn () => Demo::excludeUsers(DB::table('users')->where('role_type', 'player'), 'users.id', $demo);

        $users = self::safe(fn () => [
            'online' => (int) $players()->where('last_seen_at', '>=', $now->copy()->subSeconds(LiveStats::presenceWindowSeconds()))->where('status', true)->count(),
            'dau' => (int) $players()->where('last_seen_at', '>=', $start)->count(),
            'wau' => (int) $players()->where('last_seen_at', '>=', $start->copy()->subDays(6))->count(),
            'mau' => (int) $players()->where('last_seen_at', '>=', $start->copy()->subDays(29))->count(),
            'total' => (int) $players()->count(),
            'signupsToday' => (int) $players()->where('created_at', '>=', $start)->count(),
            'signups7d' => (int) $players()->where('created_at', '>=', $start->copy()->subDays(6))->count(),
        ], []);

        $dep = fn () => Demo::exclude(DB::table('deposit_histories'), 'deposit_histories', 'user_id', $demo);
        $wdr = fn () => Demo::exclude(DB::table('withdrawal_histories'), 'withdrawal_histories', 'user_id', $demo);
        $money = self::safe(function () use ($dep, $wdr, $start) {
            $dIn = (float) $dep()->where('status', 'completed')->where(DB::raw('COALESCE(processed_at, created_at)'), '>=', $start)->sum('coin_amount');
            $dCnt = (int) $dep()->where('status', 'completed')->where(DB::raw('COALESCE(processed_at, created_at)'), '>=', $start)->count();
            $wOut = (float) $wdr()->where('status', 'completed')->where(DB::raw('COALESCE(processed_at, created_at)'), '>=', $start)->sum('coin_amount');
            $wCnt = (int) $wdr()->where('status', 'completed')->where(DB::raw('COALESCE(processed_at, created_at)'), '>=', $start)->count();

            return [
                'depositsToday' => self::r($dIn), 'depositsTodayCount' => $dCnt,
                'withdrawalsToday' => self::r($wOut), 'withdrawalsTodayCount' => $wCnt,
                'netToday' => self::r($dIn - $wOut),
                'depositsPending' => (int) $dep()->where('status', 'pending')->count(),
                'depositsPendingBac' => self::r((float) $dep()->where('status', 'pending')->sum('coin_amount')),
                'withdrawalsOpen' => (int) $wdr()->whereIn('status', ['pending', 'processing', 'on_hold'])->count(),
                'withdrawalsOpenBac' => self::r((float) $wdr()->whereIn('status', ['pending', 'processing', 'on_hold'])->sum('coin_amount')),
            ];
        }, []);

        $circulation = self::safe(function () use ($demo) {
            $bal = (float) Demo::excludeUsers(DB::table('users'), 'users.id', $demo)->sum('balance');
            $q = DB::table('ledger_entries');
            if (! $demo) {
                // ledger rows of demo users (should be none: demo seeders move no money) are excluded for consistency
                Demo::excludeUsers($q, 'ledger_entries.user_id', false);
            }
            $row = $q->selectRaw("SUM(CASE WHEN credit_account LIKE 'user:%:wallet' THEN amount ELSE 0 END) AS cin, SUM(CASE WHEN debit_account LIKE 'user:%:wallet' THEN amount ELSE 0 END) AS cout")->first();
            $ledger = (float) ($row->cin ?? 0) - (float) ($row->cout ?? 0);

            return ['walletsBac' => self::r($bal), 'ledgerNetBac' => self::r($ledger), 'differenceBac' => self::r($bal - $ledger),
                'note' => 'A difference is balance that predates the ledger or was edited outside it (see Wallet → Reconciliation).'];
        }, []);

        $matches = self::safe(function () use ($demo, $start, $today) {
            $base = fn () => Demo::excludeMatches(DB::table('matches'), $demo);
            $end = Time::endOf($today);

            return [
                'today' => (int) $base()->whereNotIn('status', ['cancel', 'deactive'])->where(function ($q) use ($start, $end) {
                    $q->whereBetween('match_schedule', [$start, $end])->orWhere(fn ($q2) => $q2->whereNull('match_schedule')->whereBetween('created_at', [$start, $end]));
                })->count(),
                'live' => (int) $base()->where('status', 'start')->count(),
                'open' => (int) $base()->where('status', 'active')->count(),
                'completedToday' => (int) $base()->where('status', 'complete')->where(DB::raw('COALESCE(ended_at, updated_at)'), '>=', $start)->count(),
            ];
        }, []);

        $revenue = self::safe(function () use ($start) {
            $f = fn (Carbon $from) => (float) DB::table('ledger_entries')->where('created_at', '>=', $from)
                ->selectRaw('SUM(CASE WHEN credit_account IN '.Analytics::REVENUE_IN.' THEN amount ELSE 0 END) - SUM(CASE WHEN debit_account IN '.Analytics::REVENUE_IN.' THEN amount ELSE 0 END) AS net')->value('net');

            return ['feesToday' => self::r($f($start)), 'fees30d' => self::r($f($start->copy()->subDays(29)))];
        }, []);
        $market = self::safe(fn () => self::marketplace($start), null);
        if ($market) {
            $revenue['marketplace'] = $market;
        }

        $support = self::safe(function () use ($demo) {
            if (! self::t('support_tickets')) {
                return null;
            }
            $open = fn () => Demo::exclude(DB::table('support_tickets'), 'support_tickets', 'user_id', $demo)->whereNotIn('status', ['resolved', 'closed'])->whereNull('merged_into_id');

            return ['open' => (int) $open()->count(), 'slaBreached' => (int) $open()->whereNotNull('sla_breached_at')->count(),
                'escalated' => (int) $open()->where('status', 'escalated')->count(), 'unassigned' => (int) $open()->whereNull('assignee_id')->count()];
        }, null);

        $fraud = self::safe(function () use ($demo) {
            if (! self::t('fraud_cases')) {
                return null;
            }
            $review = (int) Settings::get('fraud.level_review', 35);

            return [
                'openCases' => (int) Demo::excludeFlag(DB::table('fraud_cases'), 'fraud_cases', $demo)->whereIn('status', ['open', 'investigating', 'actioned'])->count(),
                'highRiskUsers' => (int) Demo::excludeFlag(DB::table('fraud_risk_scores'), 'fraud_risk_scores', $demo)->where('score', '>=', $review)->count(),
            ];
        }, null);

        return [
            'users' => $users, 'money' => $money, 'circulation' => $circulation, 'matches' => $matches,
            'revenue' => $revenue, 'support' => $support, 'fraud' => $fraud,
            'health' => self::health(),
            'storage' => self::storage(),
        ];
    }

    /** M13 disk / plan-quota state (cached 60 s by M13; guarded, never throws). Integration W3. */
    public static function storage(): ?array
    {
        if (! class_exists(\App\Support\M13\StorageReport::class)) {
            return null;
        }
        try {
            $d = \App\Support\M13\StorageReport::diskState();

            return ['usedPercent' => $d['usedPercent'] ?? null, 'free' => $d['free'] ?? null, 'capacity' => $d['capacity'] ?? null,
                'warn' => (bool) ($d['warn'] ?? false), 'blockUploads' => (bool) ($d['blockUploads'] ?? false),
                'source' => $d['source'] ?? null, 'url' => '/system/performance'];
        } catch (Throwable) {
            return null;
        }
    }

    /** M11 marketplace (Wave 3) if its tables exist — guarded, column-agnostic. */
    private static function marketplace(Carbon $start): ?array
    {
        foreach (['market_orders', 'marketplace_orders'] as $t) {
            if (! self::t($t)) {
                continue;
            }
            $amountCol = null;
            foreach (['total_bac', 'amount_bac', 'price_bac', 'total', 'amount'] as $c) {
                if (Schema::hasColumn($t, $c)) {
                    $amountCol = $c;
                    break;
                }
            }
            $q = fn () => DB::table($t)->when(Schema::hasColumn($t, 'is_demo'), fn ($x) => $x->where(fn ($w) => $w->whereNull('is_demo')->orWhere('is_demo', false)));

            return ['table' => $t, 'ordersToday' => (int) $q()->where('created_at', '>=', $start)->count(),
                'gmvToday' => $amountCol ? self::r((float) $q()->where('created_at', '>=', $start)->sum($amountCol)) : null];
        }

        return null;
    }

    /** M19 health summary if the module is installed (guarded; never throws). */
    public static function health(): ?array
    {
        foreach (['App\\Support\\M19\\Health', 'App\\Support\\M19\\HealthService', 'App\\Support\\HealthService', 'App\\Services\\HealthService'] as $cls) {
            if (class_exists($cls) && method_exists($cls, 'summary')) {
                try {
                    $out = $cls::summary();

                    return is_array($out) ? $out : (array) json_decode(json_encode($out), true);
                } catch (Throwable $e) {
                    return ['status' => 'unknown', 'error' => 'Health check failed: '.$e->getMessage()];
                }
            }
        }

        return null;
    }

    /**
     * Every "needs attention" queue: key, module, label, count, oldestAt, ageHours, link, perm.
     *
     * @return list<array<string,mixed>>
     */
    public static function inbox(bool $demo): array
    {
        $defs = [
            ['deposits', 'M06', 'Deposits to review', '/payments/deposit', 'payments.manage', 'deposit_histories', 'user_id',
                fn ($q) => $q->where('status', 'pending')],
            ['withdrawals', 'M06', 'Withdrawals to pay', '/payments/withdrawal', 'payments.manage', 'withdrawal_histories', 'user_id',
                fn ($q) => $q->whereIn('status', ['pending', 'processing'])],
            ['wallet_holds', 'M06', 'Wallet security holds', '/wallet/holds', 'payments.view', 'wallet_holds', 'user_id',
                fn ($q) => $q->where('status', 'on_hold')],
            ['mission_holds', 'M03', 'Held mission claims', '/engagement/missions-center?tab=review', 'missions.view', 'mission_claims', 'user_id',
                fn ($q) => $q->where('status', 'held')],
            ['referral_review', 'M10', 'Referral journeys on hold', '/engagement/referrals?tab=review', 'referral.view', 'referral_events', 'referred_user_id',
                fn ($q) => $q->where('status', 'held')],
            ['referral_rewards', 'M10', 'Referral rewards awaiting approval', '/engagement/referrals?tab=rewards', 'referral.view', 'referral_rewards', 'user_id',
                fn ($q) => $q->where('status', 'held')],
            ['referral_flags', 'M10', 'Referral risk flags', '/engagement/referrals?tab=flags', 'referral.view', 'referral_risk_flags', 'user_id',
                fn ($q) => $q->where('status', 'open')],
            ['referral_appeals', 'M10', 'Referral appeals', '/engagement/referrals?tab=appeals', 'referral.view', 'referral_appeals', 'user_id',
                fn ($q) => $q->where('status', 'open')],
            ['proofs', 'M01', 'Match proofs to verify', '/games/proofs', 'matches.view', 'match_proofs', 'user_id',
                fn ($q) => $q->where('status', 'pending_review')],
            ['tickets_breached', 'M18', 'Tickets past SLA', '/support/tickets?queue=breached', 'support.view', 'support_tickets', 'user_id',
                fn ($q) => $q->whereNotIn('status', ['resolved', 'closed'])->whereNull('merged_into_id')->whereNotNull('sla_breached_at')],
            ['tickets_unassigned', 'M18', 'Unassigned tickets', '/support/tickets?queue=unassigned', 'support.view', 'support_tickets', 'user_id',
                fn ($q) => $q->whereNotIn('status', ['resolved', 'closed'])->whereNull('merged_into_id')->whereNull('assignee_id')],
            ['disputes', 'M18', 'Open disputes', '/support/disputes', 'support.disputes', 'disputes', 'user_id',
                fn ($q) => $q->whereIn('status', ['open', 'reviewing', 'awaiting_info', 'appealed'])],
            ['lfg_reports', 'M07', 'Squad Finder reports', '/community/lfg?tab=reports', 'lfg.view', 'social_reports', 'reporter_id',
                fn ($q) => $q->where('status', 'open')->whereIn('target_type', ['lfg_post', 'squad'])],
            ['social_reports', 'Feed', 'Feed & profile reports', '/feed/social-reports', 'feed.view', 'social_reports', 'reporter_id',
                fn ($q) => $q->where('status', 'open')->whereNotIn('target_type', ['lfg_post', 'squad'])],
            ['cover_uploads', 'M12', 'Custom covers to moderate', '/engagement/covers?tab=moderation', 'covers.view', 'cover_uploads', 'user_id',
                fn ($q) => $q->whereIn('status', ['pending', 'reported'])],
            ['deletion_requests', 'M16', 'Account deletion requests', '/users/deletion-requests', 'account-data.manage', 'account_deletion_requests', 'user_id',
                fn ($q) => $q->where('status', 'pending')],
            ['kyc', 'Integrity', 'KYC to review', '/integrity/kyc', 'users.view', 'kyc_records', 'user_id',
                fn ($q) => $q->where('status', 'pending')],
            ['fraud_cases', 'M20', 'Open fraud cases', '/fraud?tab=cases', 'fraud.view', 'fraud_cases', 'user_id',
                fn ($q) => $q->whereIn('status', ['open', 'investigating'])],
            ['market_orders', 'M11', 'Marketplace orders to fulfil', '/market/orders', 'marketplace.view', 'market_orders', 'user_id',
                fn ($q) => $q->whereIn('status', ['pending', 'on_hold', 'processing'])],
        ];

        $staleHours = (int) Settings::get('analytics.inbox_stale_hours', 24);
        $out = [];
        foreach ($defs as [$key, $module, $label, $link, $perm, $table, $userCol, $filter]) {
            if (! self::t($table)) {
                continue;
            }
            $row = self::safe(function () use ($table, $userCol, $filter, $demo) {
                $q = DB::table($table);
                $filter($q);
                Demo::excludeFlag($q, $table, $demo);
                if (Schema::hasColumn($table, $userCol)) {
                    Demo::excludeUsers($q, $table.'.'.$userCol, $demo);
                }

                return $q->selectRaw('COUNT(*) AS n, MIN(created_at) AS oldest')->first();
            });
            if (! $row) {
                continue;
            }
            $n = (int) $row->n;
            $oldest = $row->oldest ? Carbon::parse($row->oldest) : null;
            $age = $oldest ? round($oldest->diffInMinutes(now()) / 60, 1) : null;
            $out[] = ['key' => $key, 'module' => $module, 'label' => $label, 'count' => $n,
                'oldestAt' => $oldest?->toIso8601String(), 'ageHours' => $n ? $age : null,
                'stale' => $n > 0 && $age !== null && $age >= $staleHours,
                'link' => $link, 'perm' => $perm];
        }
        usort($out, fn ($a, $b) => [$b['count'] > 0, $b['stale'], $b['ageHours'] ?? 0] <=> [$a['count'] > 0, $a['stale'], $a['ageHours'] ?? 0]);

        return $out;
    }
}
