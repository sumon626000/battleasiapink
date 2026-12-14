<?php

namespace App\Support\M20;

use App\Support\ClientIp;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module 20 — unified risk score.
 *
 * Signals come from M16 (sign-ins, security events, locks, reported sessions), device / phone / game-UID / payment /
 * IP clusters, M03 (held/rejected mission claims), M06 (wallet holds), M10 (referral risk flags) and open M20 cases.
 * Every signal has a Settings Hub weight (`fraud.w_*`) and is capped by `fraud.per_signal_cap`. The score only ranks the
 * review queue — nothing is banned automatically. Same-IP evidence alone is capped at `fraud.ip_only_cap` (below
 * "review"): CGNAT, internet cafés and CDN edges make a shared IP no proof of anything.
 */
class Risk
{
    public static function s(string $k, int $d): int
    {
        return (int) Settings::get('fraud.'.$k, $d);
    }

    public static function levelFor(int $score): string
    {
        return match (true) {
            $score >= self::s('level_high', 60) => 'high',
            $score >= self::s('level_review', 35) => 'review',
            $score >= self::s('level_watch', 15) => 'watch',
            default => 'none',
        };
    }

    private static function t(string $table): bool
    {
        static $c = [];

        return $c[$table] ??= Schema::hasTable($table);
    }

    /**
     * Accounts linked to $uid by shared identifiers.
     *
     * @return array{nodes: list<array<string,mixed>>, edges: list<array<string,mixed>>}
     */
    public static function links(int $uid, int $depth = 1): array
    {
        $edges = [];
        $frontier = [$uid];
        $visited = [$uid => true];
        for ($level = 0; $level < max(1, min(2, $depth)); $level++) {
            $next = [];
            foreach ($frontier as $u) {
                foreach (self::directLinks($u) as $e) {
                    $k = min($e['a'], $e['b']).'-'.max($e['a'], $e['b']).'-'.$e['type'].'-'.$e['key'];
                    $edges[$k] = $e;
                    if (! isset($visited[$e['b']])) {
                        $visited[$e['b']] = true;
                        $next[] = $e['b'];
                    }
                }
            }
            $frontier = array_slice($next, 0, 40);
        }
        $ids = array_keys($visited);
        $users = DB::table('users')->whereIn('id', $ids)->get(['id', 'username', 'email', 'locked_at', 'status', 'created_at', 'balance'])->keyBy('id');
        $scores = self::t('fraud_risk_scores') ? DB::table('fraud_risk_scores')->whereIn('user_id', $ids)->pluck('score', 'user_id') : collect();
        $nodes = [];
        foreach ($ids as $id) {
            $u = $users[$id] ?? null;
            $nodes[] = ['id' => (string) $id, 'username' => $u->username ?? ('#'.$id), 'root' => $id === $uid,
                'locked' => (bool) ($u->locked_at ?? false), 'active' => (bool) ($u->status ?? true),
                'demo' => Demo::isDemoEmail($u->email ?? null), 'score' => isset($scores[$id]) ? (int) $scores[$id] : null,
                'createdAt' => isset($u->created_at) ? (string) $u->created_at : null];
        }

        return ['nodes' => $nodes, 'edges' => array_values(array_map(fn ($e) => array_merge($e, ['a' => (string) $e['a'], 'b' => (string) $e['b']]), $edges))];
    }

    /** @return list<array{a:int,b:int,type:string,key:string,label:string,weak:bool}> */
    public static function directLinks(int $uid): array
    {
        $out = [];
        $since = now()->subDays(max(1, self::s('window_days', 30)));
        $push = function ($rows, string $type, string $label, bool $weak = false) use (&$out, $uid) {
            foreach ($rows as $r) {
                if ((int) $r->other === $uid) {
                    continue;
                }
                $out[] = ['a' => $uid, 'b' => (int) $r->other, 'type' => $type, 'key' => (string) $r->k, 'label' => $label, 'weak' => $weak];
            }
        };

        // device — real device ids only (X-Device-Id hashes recorded on mission claims). login_sessions.device_hash is a
        // device CLASS (client|type|os|browser) shared by thousands of players and "ipua…" hashes are IP+UA fallbacks:
        // neither is evidence of a shared device, so both are ignored.
        if (self::t('mission_claims')) {
            $dev = DB::table('mission_claims')->where('user_id', $uid)->whereNotNull('device_hash')->where('device_hash', 'not like', 'ipua%')
                ->distinct()->limit(50)->pluck('device_hash')->all();
            if ($dev) {
                $push(DB::table('mission_claims')->whereIn('device_hash', $dev)->where('user_id', '!=', $uid)
                    ->groupBy('user_id', 'device_hash')->limit(100)->get(['user_id as other', 'device_hash as k']), 'device', 'Same device');
            }
        }

        // phone
        $u = DB::table('users')->where('id', $uid)->first(['phone_verified_number', 'mobile_no']);
        foreach (['phone_verified_number', 'mobile_no'] as $col) {
            $v = trim((string) ($u->{$col} ?? ''));
            if (strlen(preg_replace('/\D/', '', $v)) >= 7) {
                $k = self::mask($v);
                $push(DB::table('users')->where($col, $v)->where('id', '!=', $uid)->limit(50)->pluck('id')->map(fn ($o) => (object) ['other' => $o, 'k' => $k]), 'phone', 'Same phone number');
            }
        }

        // game UID
        if (self::t('user_game_identities')) {
            $ids = DB::table('user_game_identities')->where('user_id', $uid)->whereNotNull('uid')->where('uid', '!=', '')->get(['game_key', 'uid']);
            foreach ($ids as $i) {
                $k = $i->game_key.':'.$i->uid;
                $push(DB::table('user_game_identities')->where('game_key', $i->game_key)->where('uid', $i->uid)->where('user_id', '!=', $uid)
                    ->limit(20)->pluck('user_id')->map(fn ($o) => (object) ['other' => $o, 'k' => $k]), 'uid', 'Same game UID ('.$i->game_key.')');
            }
        }

        // payment accounts (deposit sender / withdrawal destination)
        $from = DB::table('deposit_histories')->where('user_id', $uid)->whereNotNull('from_address')->whereRaw('LENGTH(from_address) >= 4')
            ->distinct()->limit(30)->pluck('from_address')->all();
        $to = DB::table('withdrawal_histories')->where('user_id', $uid)->whereNotNull('wallet_address')->whereRaw('LENGTH(wallet_address) >= 4')
            ->distinct()->limit(30)->pluck('wallet_address')->all();
        $acct = array_values(array_unique(array_merge($from, $to)));
        if ($acct) {
            $push(DB::table('deposit_histories')->whereIn('from_address', $acct)->where('user_id', '!=', $uid)->groupBy('user_id', 'from_address')
                ->limit(50)->get(['user_id as other', 'from_address as k']), 'payment', 'Same payment account');
            $push(DB::table('withdrawal_histories')->whereIn('wallet_address', $acct)->where('user_id', '!=', $uid)->groupBy('user_id', 'wallet_address')
                ->limit(50)->get(['user_id as other', 'wallet_address as k']), 'payment', 'Same payment account');
        }

        // IP (weak) — public, not heavily shared IPs only
        $ips = DB::table('login_sessions')->where('user_id', $uid)->where('created_at', '>=', $since)->whereNotNull('ip')->distinct()->limit(30)->pluck('ip')->all();
        $maxShared = max(2, self::s('shared_ip_max_users', 15));
        foreach ($ips as $ip) {
            if (! ClientIp::isPublic($ip)) {
                continue;
            }
            $others = DB::table('login_sessions')->where('ip', $ip)->where('created_at', '>=', $since)->distinct()->limit($maxShared + 2)->pluck('user_id')->all();
            if (count($others) > $maxShared) {
                continue; // shared/public address — no evidence
            }
            $push(collect($others)->map(fn ($o) => (object) ['other' => $o, 'k' => $ip]), 'ip', 'Same IP address', true);
        }

        // mask payment/phone keys in output
        foreach ($out as &$e) {
            if ($e['type'] === 'payment') {
                $e['key'] = self::mask($e['key']);
            }
            if ($e['type'] === 'ip') {
                $e['key'] = self::maskIp($e['key']);
            }
        }

        return $out;
    }

    public static function mask(string $v): string
    {
        $l = mb_strlen($v);

        return $l <= 6 ? str_repeat('•', $l) : mb_substr($v, 0, 3).'…'.mb_substr($v, -3);
    }

    public static function maskIp(string $ip): string
    {
        return preg_replace('/(\d+)\.(\d+)$/', 'x.x', $ip) ?? $ip;
    }

    /**
     * Score one user with an explanation.
     *
     * @return array{userId:string,score:int,level:string,ipOnly:bool,linkedAccounts:int,signals:list<array<string,mixed>>,computedAt:string}
     */
    public static function score(int $uid): array
    {
        $since = now()->subDays(max(1, self::s('window_days', 30)));
        $cap = max(1, self::s('per_signal_cap', 40));
        $sig = [];
        $add = function (string $key, string $module, string $label, int $points, string $detail, bool $ip = false) use (&$sig, $cap) {
            if ($points <= 0) {
                return;
            }
            $sig[] = ['key' => $key, 'module' => $module, 'label' => $label, 'points' => min($cap, $points), 'detail' => $detail, 'ipOnly' => $ip];
        };

        // ---- M16 sign-in anomalies
        if (self::t('login_attempts')) {
            $fails = DB::table('login_attempts')->where('user_id', $uid)->where('success', false)->where('created_at', '>=', now()->subDay())->count();
            if ($fails >= self::s('failed_login_threshold', 8)) {
                $add('failed_logins', 'M16', 'Many failed sign-ins', self::s('w_failed_logins', 10), "{$fails} failed sign-ins in 24 h");
            }
            $countries = DB::table('login_attempts')->where('user_id', $uid)->where('success', true)->where('created_at', '>=', $since)
                ->whereNotNull('country')->where('country', '!=', '')->distinct()->count('country');
            if ($countries >= self::s('country_hop_threshold', 3)) {
                $add('country_hop', 'M16', 'Sign-ins from many countries', self::s('w_country_hop', 10), "{$countries} countries in ".self::s('window_days', 30).' days');
            }
        }
        if (self::t('security_events')) {
            $sus = DB::table('security_events')->where('user_id', $uid)->where('type', 'suspicious_login')->where('created_at', '>=', $since)->count();
            if ($sus) {
                $add('suspicious_login', 'M16', 'Suspicious sign-in alerts', self::s('w_suspicious_login', 10) * min(3, $sus), "{$sus} alert(s)");
            }
        }
        $rep = DB::table('login_sessions')->where('user_id', $uid)->whereNotNull('reported_at')->where('reported_at', '>=', $since)->count();
        if ($rep) {
            $add('reported_session', 'M16', '"This wasn\'t me" session reports', self::s('w_reported_session', 15) * min(2, $rep), "{$rep} report(s) — the owner may be a victim, check before acting");
        }
        $u = DB::table('users')->where('id', $uid)->first(['locked_at', 'locked_reason']);
        if ($u && $u->locked_at) {
            $add('locked', 'M16', 'Account locked', self::s('w_locked', 10), 'Locked: '.($u->locked_reason ?: 'no reason'));
        }

        // ---- clusters
        $links = self::directLinks($uid);
        $by = [];
        foreach ($links as $e) {
            $by[$e['type']][$e['b']] = true;
        }
        $labels = ['device' => ['shared_device', 'Device shared with other accounts'], 'phone' => ['shared_phone', 'Phone shared with other accounts'],
            'uid' => ['shared_uid', 'Game UID shared with other accounts'], 'payment' => ['shared_payment', 'Payment account shared with other accounts'],
            'ip' => ['shared_ip', 'IP shared with other accounts']];
        foreach ($by as $type => $others) {
            [$k, $label] = $labels[$type];
            $n = count($others);
            $add($k, 'M20', $label, self::s('w_'.$k, 10) * $n, $n.' account(s): #'.implode(', #', array_slice(array_keys($others), 0, 6)), $type === 'ip');
        }

        // ---- M03 missions
        if (self::t('mission_claims')) {
            $mc = DB::table('mission_claims')->where('user_id', $uid)->whereIn('status', ['held', 'rejected'])->where('created_at', '>=', $since)->count();
            if ($mc) {
                $add('mission_held', 'M03', 'Held / rejected mission claims', self::s('w_mission_held', 6) * $mc, "{$mc} claim(s)");
            }
        }
        // ---- M06 wallet holds
        if (self::t('wallet_holds')) {
            $wh = DB::table('wallet_holds')->where('user_id', $uid)->whereIn('status', ['on_hold', 'rejected'])->where('created_at', '>=', $since)->count();
            if ($wh) {
                $add('wallet_hold', 'M06', 'Wallet security holds', self::s('w_wallet_hold', 6) * $wh, "{$wh} hold(s) on hold or rejected");
            }
        }
        // ---- M10 referral flags (open or confirmed), as invitee or inviter
        if (self::t('referral_risk_flags')) {
            $flags = DB::table('referral_risk_flags')->where(fn ($w) => $w->where('user_id', $uid)->orWhere('referrer_id', $uid))
                ->whereIn('status', ['open', 'confirmed'])->get(['kind', 'weight']);
            $nonIp = $flags->filter(fn ($f) => $f->kind !== 'same_ip');
            if ($flags->count()) {
                $pts = (int) round($flags->sum('weight') * self::s('w_referral_flag', 1) / 10);
                $add('referral_flag', 'M10', 'Referral risk flags', $pts, $flags->count().' flag(s): '.$flags->pluck('kind')->unique()->implode(', '), $nonIp->isEmpty());
            }
        }
        // ---- open M20 case
        if (self::t('fraud_cases')) {
            $open = DB::table('fraud_cases')->where('user_id', $uid)->whereIn('status', ['open', 'investigating', 'actioned'])->count();
            if ($open) {
                $add('open_case', 'M20', 'Open fraud case', self::s('w_open_case', 10), "{$open} open case(s)");
            }
        }

        $total = array_sum(array_column($sig, 'points'));
        $nonIpPts = array_sum(array_column(array_filter($sig, fn ($s) => ! $s['ipOnly']), 'points'));
        $ipOnly = $total > 0 && $nonIpPts === 0;
        $score = min(100, $total);
        if ($ipOnly) {
            $score = min($score, self::s('ip_only_cap', 14));
        }
        usort($sig, fn ($a, $b) => $b['points'] <=> $a['points']);

        return ['userId' => (string) $uid, 'score' => $score, 'level' => self::levelFor($score), 'ipOnly' => $ipOnly,
            'linkedAccounts' => count(array_unique(array_column($links, 'b'))), 'signals' => $sig,
            'explanation' => self::explain($score, $sig, $ipOnly), 'computedAt' => now()->toIso8601String()];
    }

    private static function explain(int $score, array $sig, bool $ipOnly): string
    {
        if (! $sig) {
            return 'No risk signals in the window.';
        }
        $top = array_slice(array_map(fn ($s) => $s['label'].' (+'.$s['points'].')', $sig), 0, 3);
        $txt = 'Score '.$score.' from '.count($sig).' signal(s); strongest: '.implode('; ', $top).'.';
        if ($ipOnly) {
            $txt .= ' Only shared-IP evidence: capped — a shared IP alone is not a reason to restrict an account.';
        }

        return $txt;
    }

    /** Recompute + store one user's score. */
    public static function store(int $uid): array
    {
        $r = self::score($uid);
        $email = DB::table('users')->where('id', $uid)->value('email');
        DB::table('fraud_risk_scores')->upsert([[
            'user_id' => $uid, 'score' => $r['score'], 'level' => $r['level'], 'ip_only' => $r['ipOnly'],
            'signals' => json_encode($r['signals']), 'linked_accounts' => $r['linkedAccounts'],
            'is_demo' => Demo::isDemoEmail($email), 'computed_at' => now(),
        ]], ['user_id'], ['score', 'level', 'ip_only', 'signals', 'linked_accounts', 'is_demo', 'computed_at']);

        return $r;
    }

    /** Users with at least one signal source in the window (bounded candidate set). @return list<int> */
    public static function candidates(int $limit = 2000): array
    {
        $since = now()->subDays(max(1, self::s('window_days', 30)));
        $ids = collect();
        $grab = function (string $table, string $col, callable $f) use (&$ids) {
            if (self::t($table)) {
                $q = DB::table($table)->whereNotNull($col);
                $f($q);
                $ids = $ids->merge($q->distinct()->limit(1000)->pluck($col));
            }
        };
        $grab('login_attempts', 'user_id', fn ($q) => $q->where('success', false)->where('created_at', '>=', now()->subDay()));
        $grab('security_events', 'user_id', fn ($q) => $q->where('type', 'suspicious_login')->where('created_at', '>=', $since));
        $grab('login_sessions', 'user_id', fn ($q) => $q->whereNotNull('reported_at'));
        $grab('users', 'id', fn ($q) => $q->whereNotNull('locked_at'));
        $grab('mission_claims', 'user_id', fn ($q) => $q->whereIn('status', ['held', 'rejected'])->where('created_at', '>=', $since));
        $grab('wallet_holds', 'user_id', fn ($q) => $q->whereIn('status', ['on_hold', 'rejected'])->where('created_at', '>=', $since));
        $grab('referral_risk_flags', 'user_id', fn ($q) => $q->whereIn('status', ['open', 'confirmed']));
        $grab('referral_risk_flags', 'referrer_id', fn ($q) => $q->whereIn('status', ['open', 'confirmed']));
        $grab('fraud_cases', 'user_id', fn ($q) => $q->whereIn('status', ['open', 'investigating', 'actioned']));
        $grab('fraud_risk_scores', 'user_id', fn ($q) => $q->where('score', '>', 0)); // re-check previously risky users
        // shared real devices (X-Device-Id on mission claims)
        if (self::t('mission_claims')) {
            $dev = DB::table('mission_claims')->whereNotNull('device_hash')->where('device_hash', 'not like', 'ipua%')
                ->groupBy('device_hash')->havingRaw('COUNT(DISTINCT user_id) > 1')->limit(500)->pluck('device_hash');
            if ($dev->count()) {
                $ids = $ids->merge(DB::table('mission_claims')->whereIn('device_hash', $dev)->distinct()->pluck('user_id'));
            }
        }
        // shared phones / UIDs / payment accounts
        $ids = $ids->merge(DB::table('users as a')->join('users as b', function ($j) {
            $j->on('a.phone_verified_number', '=', 'b.phone_verified_number')->on('a.id', '!=', 'b.id');
        })->whereNotNull('a.phone_verified_number')->limit(500)->pluck('a.id'));
        if (self::t('user_game_identities')) {
            $ids = $ids->merge(DB::table('user_game_identities as a')->join('user_game_identities as b', function ($j) {
                $j->on('a.game_key', '=', 'b.game_key')->on('a.uid', '=', 'b.uid')->on('a.user_id', '!=', 'b.user_id');
            })->limit(500)->pluck('a.user_id'));
        }
        $ids = $ids->merge(DB::table('deposit_histories as a')->join('deposit_histories as b', function ($j) {
            $j->on('a.from_address', '=', 'b.from_address')->on('a.user_id', '!=', 'b.user_id');
        })->whereNotNull('a.from_address')->whereRaw('LENGTH(a.from_address) >= 4')->limit(500)->pluck('a.user_id'));

        return $ids->filter()->map(fn ($v) => (int) $v)->unique()->take($limit)->values()->all();
    }

    /** Recompute every candidate; users no longer risky are reset to 0. @return array{scored:int,flagged:int} */
    public static function recomputeAll(): array
    {
        $flagged = 0;
        $c = self::candidates();
        foreach ($c as $uid) {
            $r = self::store($uid);
            $flagged += $r['score'] >= self::s('level_watch', 15) ? 1 : 0;
        }

        return ['scored' => count($c), 'flagged' => $flagged];
    }
}
