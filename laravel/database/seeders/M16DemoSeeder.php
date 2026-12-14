<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\M16\Device;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Module 16 — DEMO ONLY (SEED_DEMO=true). Touches ONLY the demo players (demo-player-NN@battleasia.demo):
 * personal info at varied completion levels, security checklist states, ~200 sessions (some revoked), 500+ successful
 * and 100+ failed logins, security events and two pending deletion requests. Every inserted row has is_demo = true
 * (sessions also use sid prefix "DEMO-"). Idempotent: previous demo rows are replaced.
 *   SEED_DEMO=true php artisan db:seed --class=M16DemoSeeder --force
 *   php artisan ba:m16-demo-cleanup     (removes demo rows + resets the demo players' Module 16 columns)
 * Demo wallet PIN (players 05, 10, 15, 20): 258014. Demo player 24 has 2FA with secret DEMODEMODEMODEMODEMODEMODEMODEMO.
 */
class M16DemoSeeder extends Seeder
{
    public const DEMO_PIN = '258014';

    public const DEMO_TOTP_SECRET = 'DEMODEMODEMODEMODEMODEMODEMODEMO';

    public function run(): void
    {
        if (! filter_var(env('SEED_DEMO', getenv('SEED_DEMO') ?: false), FILTER_VALIDATE_BOOLEAN)) {
            $this->command?->warn('M16DemoSeeder skipped (set SEED_DEMO=true).');

            return;
        }
        $users = User::where('email', 'like', 'demo-player-%@battleasia.demo')->orderBy('email')->get();
        if ($users->isEmpty()) {
            $this->command?->warn('No demo players found — run DemoPlayersSeeder first.');

            return;
        }
        mt_srand(16016);
        $ids = $users->pluck('id')->all();
        DB::table('login_sessions')->whereIn('user_id', $ids)->where('is_demo', true)->delete();
        DB::table('login_attempts')->whereIn('user_id', $ids)->where('is_demo', true)->delete();
        DB::table('security_events')->whereIn('user_id', $ids)->where('is_demo', true)->delete();
        DB::table('account_deletion_requests')->whereIn('user_id', $ids)->where('is_demo', true)->delete();

        $agents = [
            ['Mozilla/5.0 (Linux; Android 14; SM-A546E) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36', null],
            ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36', null],
            ['Mozilla/5.0 (Linux; Android 13; Redmi Note 12) Gecko/131.0 Firefox/131.0 Mobile', null],
            ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 Version/17.5 Mobile/15E148 Safari/604.1', null],
            ['Mozilla/5.0 (Macintosh; Intel Mac OS X 14_5) AppleWebKit/605.1.15 Version/17.5 Safari/605.1.15', null],
            ['Dart/3.5 (dart:io) battleasia-app/1.4.0 Android', 'app'],
            ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36 Edg/131.0', null],
        ];
        $places = [
            'BD' => [['Dhaka', 'Dhaka'], ['Khulna', 'Satkhira'], ['Chattogram', "Cox's Bazar"], ['Sylhet', 'Sylhet'], ['Rajshahi', 'Bogura']],
            'IN' => [['', 'Delhi'], ['', 'Mumbai']], 'PK' => [['Punjab', 'Lahore'], ['Sindh', 'Karachi']],
            'LK' => [['Western', 'Colombo']], 'NP' => [['Bagmati', 'Kathmandu']], 'ID' => [['', 'Jakarta']], 'PH' => [['', 'Manila']],
        ];
        $now = now();
        $sessions = [];
        $attempts = [];
        $events = [];
        foreach ($users as $i => $u) {
            $n = $i + 1;
            $cc = strtoupper(preg_match('/^[A-Za-z]{2}$/', (string) $u->country_code) ? $u->country_code : 'BD');
            $place = $places[$cc][$n % count($places[$cc] ?? [1])] ?? ['', ''];
            [$first, $last] = array_pad(explode(' ', (string) $u->display_name, 2), 2, '');
            // completion spread: every 4th player complete, others progressively partial, #6 & #12 nearly empty
            $level = $n % 4 === 0 ? 4 : ($n % 6 === 0 ? 0 : $n % 4);
            $update = [
                'first_name' => $level >= 1 ? $first : null,
                'last_name' => $level >= 1 ? ($last ?: null) : null,
                'country' => $level >= 2 ? $cc : null,
                'region' => $level >= 3 ? ($place[0] ?: null) : null,
                'city' => $level >= 3 ? ($place[1] ?: null) : null,
                'timezone' => $level >= 3 ? ($cc === 'BD' ? 'Asia/Dhaka' : ($cc === 'IN' ? 'Asia/Kolkata' : 'Asia/Karachi')) : null,
                'language' => $level >= 3 ? ($cc === 'BD' ? 'bn' : 'en') : null,
                'gender' => $level >= 4 ? ($n % 3 === 0 ? 'female' : 'male') : null,
                'password_changed_at' => $now->copy()->subDays(10 + $n),
                'password_strength_ok' => $n % 5 !== 3,
                'login_alerts' => $n % 7 !== 0,
                'devices_reviewed_at' => $n % 3 === 0 ? $now->copy()->subDays($n) : null,
                'wallet_pin_hash' => $n % 5 === 0 ? Hash::make(self::DEMO_PIN) : null,
                'wallet_pin_set_at' => $n % 5 === 0 ? $now->copy()->subDays(5) : null,
                'phone_verified_number' => null, 'phone_verified_at' => null,
                'two_factor_secret' => $n === 24 ? Crypt::encryptString(self::DEMO_TOTP_SECRET) : null,
                'two_factor_enabled_at' => $n === 24 ? $now->copy()->subDays(3) : null,
                'two_factor_pending_secret' => null, 'two_factor_last_step' => null,
            ];
            if ($level === 4 && ! $u->mobile_no) {
                $update['mobile_no'] = '17'.str_pad((string) (10000000 + $n * 7919), 8, '0', STR_PAD_LEFT);
            }
            DB::table('users')->where('id', $u->id)->update($update);
            if ($level === 4) {
                // demo-only "verified" phone so the checklist shows every state (never done for real users)
                $mobile = $update['mobile_no'] ?? (string) $u->mobile_no;
                DB::table('users')->where('id', $u->id)->update([
                    'phone_verified_number' => preg_replace('/\D/', '', (string) $u->country_code.$mobile),
                    'phone_verified_at' => $now->copy()->subDays(20),
                ]);
            }

            // ~8 sessions per player: 5 active, 3 revoked
            for ($s = 0; $s < 8; $s++) {
                [$ua, $hint] = $agents[($n + $s) % count($agents)];
                $d = Device::parse($ua, $hint);
                $first = $now->copy()->subDays(mt_rand(1, 40))->subMinutes(mt_rand(0, 1440));
                $last = $first->copy()->addHours(mt_rand(1, 200));
                if ($last->gt($now)) {
                    $last = $now->copy()->subMinutes(mt_rand(1, 600));
                }
                $revoked = $s >= 5;
                $ip = '103.'.mt_rand(4, 250).'.'.mt_rand(0, 255).'.'.mt_rand(1, 254);
                $sessions[] = [
                    'user_id' => $u->id, 'username' => $u->username, 'email' => $u->email, 'role' => 'player', 'status' => ! $revoked,
                    'avatar' => $u->avatar, 'ip' => $ip, 'country' => $cc, 'useragent' => $ua,
                    'expiration' => $revoked ? $last->copy()->addDays(7) : $now->copy()->addDays(6),
                    'created_at' => $first, 'updated_at' => $last,
                    'sid' => 'DEMO-'.$u->id.'-'.$s.'-'.substr(md5($u->email.$s), 0, 10), 'client' => $d['client'],
                    'device_type' => $d['device_type'], 'os' => $d['os'], 'browser' => $d['browser'], 'device_hash' => Device::hash($d),
                    'ip_masked' => Device::maskIp($ip), 'city' => $place[1] ?: null, 'location_source' => 'header',
                    'first_login_at' => $first, 'last_active_at' => $last,
                    'revoked_at' => $revoked ? $last->copy()->addMinutes(30) : null,
                    'revoked_reason' => $revoked ? ['revoked_by_user', 'ended_by_user', 'password_changed'][$s - 5] : null,
                    'revoked_by' => null, 'trusted_at' => $s === 0 ? $first : null, 'reported_at' => null, 'is_demo' => true,
                ];
                if ($revoked) {
                    $events[] = ['user_id' => $u->id, 'type' => 'session_revoked', 'severity' => 'info', 'sid' => null, 'ip_masked' => Device::maskIp($ip),
                        'meta' => json_encode(['device' => Device::label($d), 'reason' => 'revoked_by_user']), 'is_demo' => true, 'created_at' => $last->copy()->addMinutes(30)];
                }
            }
            // 22 successful + 5 failed logins per player (=> 528 / 120 for 24 players)
            for ($a = 0; $a < 27; $a++) {
                [$ua, $hint] = $agents[($n * 3 + $a) % count($agents)];
                $d = Device::parse($ua, $hint);
                $ok = $a % 27 >= 5;
                $ip = '103.'.mt_rand(4, 250).'.'.mt_rand(0, 255).'.'.mt_rand(1, 254);
                $attempts[] = ['user_id' => $u->id, 'email' => $u->email, 'success' => $ok,
                    'reason' => $ok ? 'ok' : ['bad_password', 'bad_password', '2fa_failed', 'bad_password', 'locked'][$a % 5],
                    'ip' => $ip, 'ip_masked' => Device::maskIp($ip), 'user_agent' => $ua, 'device_type' => $d['device_type'], 'os' => $d['os'],
                    'browser' => $d['browser'], 'country' => $cc, 'sid' => null, 'is_demo' => true,
                    'created_at' => $now->copy()->subDays(mt_rand(0, 45))->subMinutes(mt_rand(0, 1440))];
            }
            foreach (['new_device_login' => 'warning', 'profile_updated' => 'info', 'password_changed' => 'warning'] as $type => $sev) {
                $events[] = ['user_id' => $u->id, 'type' => $type, 'severity' => $sev, 'sid' => null, 'ip_masked' => '103.'.mt_rand(4, 250).'.*.*',
                    'meta' => json_encode($type === 'new_device_login' ? ['device' => 'Android · Chrome'] : ($type === 'profile_updated' ? ['fields' => ['city', 'region']] : [])),
                    'is_demo' => true, 'created_at' => $now->copy()->subDays(mt_rand(1, 30))];
            }
            if ($n % 8 === 0) {
                $events[] = ['user_id' => $u->id, 'type' => 'suspicious_login', 'severity' => 'critical', 'sid' => null, 'ip_masked' => '45.'.mt_rand(4, 250).'.*.*',
                    'meta' => json_encode(['failures' => 8]), 'is_demo' => true, 'created_at' => $now->copy()->subDays(mt_rand(1, 10))];
            }
        }
        foreach (array_chunk($sessions, 200) as $c) {
            DB::table('login_sessions')->insert($c);
        }
        foreach (array_chunk($attempts, 300) as $c) {
            DB::table('login_attempts')->insert($c);
        }
        foreach (array_chunk($events, 300) as $c) {
            DB::table('security_events')->insert($c);
        }
        foreach ($users->slice(21, 2) as $u) {
            DB::table('account_deletion_requests')->insert(['user_id' => $u->id, 'status' => 'pending', 'reason' => 'Demo: I am taking a break from gaming.',
                'is_demo' => true, 'created_at' => $now->copy()->subDays(2), 'updated_at' => $now->copy()->subDays(2)]);
        }
        $this->command?->info(sprintf('M16 demo: %d sessions, %d login attempts, %d security events, 2 deletion requests for %d demo players.',
            count($sessions), count($attempts), count($events), $users->count()));
    }
}
