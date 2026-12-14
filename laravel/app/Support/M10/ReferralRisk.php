<?php

namespace App\Support\M10;

use App\Models\ReferralEvent;
use App\Models\ReferralRiskFlag;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module 10 — anti-fraud scoring of a referral at qualification time. Every weight / threshold is a Settings Hub value.
 * Signals: self-referral (same normalised email / phone / game UID as the inviter), same device + IP as the inviter,
 * same IP only (low weight — never a ban reason on its own), game UID or phone used by another account,
 * abnormal qualifying matches, inviter sign-up burst, disposable email domain.
 */
class ReferralRisk
{
    public const LABELS = [
        'self_referral' => 'Self-referral (same email, phone or game UID as the inviter)',
        'device_ip' => 'Same device and network as the inviter',
        'same_ip' => 'Same network (IP) as the inviter',
        'duplicate_uid' => 'Game UID also used by another account',
        'duplicate_phone' => 'Phone number used by another account',
        'abnormal_matches' => 'Abnormal qualifying matches',
        'velocity' => 'Burst of sign-ups for this inviter',
        'disposable_email' => 'Disposable email domain',
    ];

    /** @return array{score:int, flags:array<string,array{weight:int,detail:array}>, nonIp:bool} */
    public static function assess(ReferralEvent $e, bool $persist = true): array
    {
        $cfg = Referral::cfg();
        $u = User::find($e->referred_user_id);
        $ref = User::find($e->referrer_id);
        $flags = [];
        if (! $u || ! $ref) {
            return ['score' => 0, 'flags' => [], 'nonIp' => false];
        }
        $w = fn (string $k) => (int) ($cfg['weight_'.$k] ?? 0);

        // 1. self-referral: same identity as the inviter
        $why = [];
        if (self::normEmail($u->email) === self::normEmail($ref->email)) {
            $why[] = 'email';
        }
        $phone = self::phone($u);
        if ($phone !== '' && $phone === self::phone($ref)) {
            $why[] = 'phone';
        }
        $uids = self::uids($u);
        if ($uids && array_intersect($uids, self::uids($ref))) {
            $why[] = 'game_uid';
        }
        if ($why) {
            $flags['self_referral'] = ['weight' => $w('self_referral'), 'detail' => ['matched' => $why]];
        }

        // 2/3. device + network overlap with the inviter's sessions (IPs compared as keyed hashes)
        $refIps = [];
        $refDevices = [];
        if (Schema::hasTable('login_sessions')) {
            $rows = DB::table('login_sessions')->where('user_id', $ref->id)->orderByDesc('id')->limit(50)->get(['ip', 'device_hash']);
            foreach ($rows as $s) {
                if ($s->ip) {
                    $refIps[Referral::hashIp($s->ip)] = true;
                }
                if (! empty($s->device_hash)) {
                    $refDevices[$s->device_hash] = true;
                }
            }
            $mine = DB::table('login_sessions')->where('user_id', $u->id)->orderByDesc('id')->limit(50)->get(['ip', 'device_hash']);
        } else {
            $mine = collect();
        }
        $myIps = $e->signup_ip_hash ? [$e->signup_ip_hash => true] : [];
        $myDevices = $e->signup_device_hash ? [$e->signup_device_hash => true] : [];
        foreach ($mine as $s) {
            if ($s->ip) {
                $myIps[Referral::hashIp($s->ip)] = true;
            }
            if (! empty($s->device_hash)) {
                $myDevices[$s->device_hash] = true;
            }
        }
        $ipOverlap = (bool) array_intersect_key($myIps, $refIps);
        $deviceOverlap = (bool) array_intersect_key($myDevices, $refDevices);
        if ($ipOverlap && $deviceOverlap) {
            $flags['device_ip'] = ['weight' => $w('device_ip'), 'detail' => ['sharedIp' => true, 'sharedDevice' => true]];
        } elseif ($ipOverlap) {
            $flags['same_ip'] = ['weight' => $w('same_ip'), 'detail' => ['sharedIp' => true, 'note' => 'A shared network alone is never a ban reason']];
        }

        // 4. game UID / phone shared with another (non-inviter) account
        if ($uids) {
            $other = User::where('id', '!=', $u->id)->where('id', '!=', $ref->id)->whereIn('pubg_id', $uids)->limit(3)->pluck('id')->all();
            if (Schema::hasTable('user_game_identities')) {
                $other = array_merge($other, DB::table('user_game_identities')->whereIn('uid', $uids)
                    ->whereNotIn('user_id', [$u->id, $ref->id])->limit(3)->pluck('user_id')->all());
            }
            if ($other) {
                $flags['duplicate_uid'] = ['weight' => $w('duplicate_uid'), 'detail' => ['otherUserIds' => array_values(array_unique($other))]];
            }
        }
        if ($phone !== '') {
            $other = User::where('id', '!=', $u->id)->where('id', '!=', $ref->id)
                ->where('mobile_no', preg_replace('/\D/', '', (string) $u->mobile_no))->limit(3)->pluck('id')->all();
            if ($other) {
                $flags['duplicate_phone'] = ['weight' => $w('duplicate_phone'), 'detail' => ['otherUserIds' => $other]];
            }
        }

        // 5. abnormal qualifying matches
        $m = ReferralEngine::matchStats($e);
        if ($m['count'] > 0 && ($m['tiny'] === $m['count'] || $m['noActivity'] === $m['count'])) {
            $flags['abnormal_matches'] = ['weight' => $w('abnormal_matches'), 'detail' => $m];
        }

        // 6. inviter burst
        $burst = ReferralEvent::where('referrer_id', $ref->id)->where('created_at', '>=', now()->subDay())->count();
        if ($burst > (int) ($cfg['velocity_signups_24h'] ?? 10)) {
            $flags['velocity'] = ['weight' => $w('velocity'), 'detail' => ['signups24h' => $burst]];
        }

        // 7. disposable email
        $domain = strtolower((string) substr(strrchr((string) $u->email, '@') ?: '', 1));
        $disposable = array_map('strtolower', (array) ($cfg['disposable_domains'] ?? []));
        if ($domain !== '' && in_array($domain, $disposable, true)) {
            $flags['disposable_email'] = ['weight' => $w('disposable_email'), 'detail' => ['domain' => $domain]];
        }

        $score = array_sum(array_column($flags, 'weight'));
        $nonIp = (bool) array_diff(array_keys($flags), ['same_ip']);

        if ($persist) {
            foreach ($flags as $kind => $f) {
                $existing = ReferralRiskFlag::where('event_id', $e->id)->where('kind', $kind)->first();
                if (! $existing) {
                    ReferralRiskFlag::create([
                        'event_id' => $e->id, 'user_id' => $u->id, 'referrer_id' => $ref->id, 'kind' => $kind,
                        'weight' => $f['weight'], 'detail' => $f['detail'], 'status' => 'open', 'is_demo' => (bool) $e->is_demo,
                    ]);
                }
            }
            // cleared flags do not count again
            $cleared = ReferralRiskFlag::where('event_id', $e->id)->where('status', 'cleared')->pluck('kind')->all();
            foreach ($cleared as $k) {
                if (isset($flags[$k])) {
                    $score -= $flags[$k]['weight'];
                    unset($flags[$k]);
                }
            }
            $nonIp = (bool) array_diff(array_keys($flags), ['same_ip']);
        }

        return ['score' => max(0, $score), 'flags' => $flags, 'nonIp' => $nonIp];
    }

    public static function normEmail(?string $email): string
    {
        $e = strtolower(trim((string) $email));
        if (! str_contains($e, '@')) {
            return $e;
        }
        [$local, $domain] = explode('@', $e, 2);
        $local = explode('+', $local, 2)[0];
        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $local = str_replace('.', '', $local);
            $domain = 'gmail.com';
        }

        return $local.'@'.$domain;
    }

    private static function phone(User $u): string
    {
        $p = preg_replace('/\D/', '', (string) ($u->phone_verified_number ?: $u->mobile_no));

        return strlen($p) >= 6 ? $p : '';
    }

    /** @return array<int,string> */
    private static function uids(User $u): array
    {
        $out = [];
        if (! empty($u->pubg_id) && strlen(trim((string) $u->pubg_id)) >= 4) {
            $out[] = trim((string) $u->pubg_id);
        }
        if (Schema::hasTable('user_game_identities')) {
            foreach (DB::table('user_game_identities')->where('user_id', $u->id)->pluck('uid') as $uid) {
                if (strlen((string) $uid) >= 4) {
                    $out[] = (string) $uid;
                }
            }
        }

        return array_values(array_unique($out));
    }
}
