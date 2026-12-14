<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * DEMO ONLY (SEED_DEMO=true). Module 10: referral journeys between demo players
 * (`demo-player-*@battleasia.demo`) in every state (pending / held / credited / rejected / reversed / expired),
 * display-only credited rewards (NO ledger rows, NO balance changes), a demo campaign, an ambassador + application,
 * risk flags, an appeal and unique clicks — so the player page, leaderboard and admin center have data.
 * All rows are `is_demo = true`; re-running is a no-op (keys are fixed). Never touches real users.
 *
 *   SEED_DEMO=true php artisan db:seed --class=M10ReferralDemoSeeder
 *   php artisan ba:referral-demo-clean      (cleanup: deletes ONLY demo referral rows)
 */
class M10ReferralDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! filter_var(env('SEED_DEMO', getenv('SEED_DEMO') ?: false), FILTER_VALIDATE_BOOLEAN)) {
            $this->command?->warn('M10ReferralDemoSeeder skipped (set SEED_DEMO=true).');

            return;
        }
        $ids = DB::table('users')->where('email', 'like', 'demo-player-%@'.DemoPlayersSeeder::EMAIL_DOMAIN)->orderBy('id')->pluck('id')->all();
        if (count($ids) < 12) {
            $this->command?->warn('Need at least 12 demo players — run DemoPlayersSeeder first.');

            return;
        }
        $now = now();

        // Campaign (demo)
        $campaignId = DB::table('referral_campaigns')->where('slug', 'demo-squad-season')->value('id');
        if (! $campaignId) {
            $campaignId = DB::table('referral_campaigns')->insertGetId([
                'name' => 'Squad Season (demo)', 'slug' => 'demo-squad-season', 'description' => 'Bring your squad — bonus BAC for every qualified friend.',
                'status' => 'active', 'starts_at' => $now->copy()->subDays(20), 'ends_at' => $now->copy()->addDays(40),
                'audience' => json_encode(['countries' => ['BD', 'IN', 'PK', 'LK', 'NP']]), 'priority' => 10,
                'inviter_rewards' => json_encode([['type' => 'bac', 'amount' => 25], ['type' => 'xp', 'amount' => 120]]),
                'invitee_rewards' => json_encode([['type' => 'xp', 'amount' => 60], ['type' => 'spin', 'amount' => 1]]),
                'leaderboard_period' => 'monthly', 'visibility' => 'public', 'banner_text' => 'Squad Season: +25 BAC per qualified friend',
                'budget_total' => 5000, 'budget_used' => 0, 'is_demo' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // Ambassador (first demo player) + a pending application (second)
        [$amb, $r2, $r3] = [$ids[0], $ids[1], $ids[2]];
        $appId = DB::table('ambassador_applications')->where('user_id', $amb)->where('is_demo', true)->value('id')
            ?? DB::table('ambassador_applications')->insertGetId([
                'user_id' => $amb, 'channel_type' => 'youtube', 'channel_url' => 'https://youtube.com/@demo-shadowstrike', 'audience_size' => 18000,
                'games' => json_encode(['PUBG Mobile']), 'country' => 'BD', 'message' => 'Daily scrim streams (demo).', 'status' => 'approved',
                'review_reason' => 'Demo ambassador', 'reviewed_at' => $now->copy()->subDays(15), 'is_demo' => true,
                'created_at' => $now->copy()->subDays(16), 'updated_at' => $now->copy()->subDays(15),
            ]);
        if (! DB::table('ambassador_applications')->where('user_id', $r2)->where('is_demo', true)->exists()) {
            DB::table('ambassador_applications')->insert([
                'user_id' => $r2, 'channel_type' => 'tiktok', 'channel_url' => 'https://tiktok.com/@demo-noscope', 'audience_size' => 4200,
                'games' => json_encode(['PUBG Mobile', 'Free Fire']), 'country' => 'BD', 'message' => 'Short clips + tips (demo).',
                'status' => 'pending', 'is_demo' => true, 'created_at' => $now->copy()->subDays(1), 'updated_at' => $now->copy()->subDays(1),
            ]);
        }
        $ambId = DB::table('ambassadors')->where('user_id', $amb)->value('id');
        if (! $ambId) {
            $ambId = DB::table('ambassadors')->insertGetId([
                'user_id' => $amb, 'application_id' => $appId, 'code' => 'DEMOSHADOW', 'status' => 'active', 'campaign_id' => $campaignId,
                'budget_total' => 2000, 'budget_used' => 0, 'inviter_rewards' => json_encode([['type' => 'bac', 'amount' => 30], ['type' => 'xp', 'amount' => 150]]),
                'notes' => 'Demo ambassador', 'approved_at' => $now->copy()->subDays(15), 'is_demo' => true,
                'created_at' => $now->copy()->subDays(15), 'updated_at' => $now->copy()->subDays(15),
            ]);
        }
        DB::table('referral_codes')->insertOrIgnore([
            ['user_id' => $amb, 'code' => 'DEMOSHADOW', 'code_lc' => 'demoshadow', 'kind' => 'ambassador', 'status' => 'active', 'ambassador_id' => $ambId,
                'is_demo' => true, 'created_at' => $now, 'updated_at' => $now],
            ['user_id' => $r3, 'code' => 'DEMORAFI', 'code_lc' => 'demorafi', 'kind' => 'custom', 'status' => 'pending', 'ambassador_id' => null,
                'is_demo' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        // Journeys: [referrer, status, stage, matches, risk, reason, daysAgo]
        $plan = [
            [$amb, 'credited', 'credited', 3, 0, 'All rewards processed', 26], [$amb, 'credited', 'credited', 3, 10, 'All rewards processed', 22],
            [$amb, 'credited', 'credited', 4, 0, 'All rewards processed', 18], [$amb, 'credited', 'credited', 3, 0, 'All rewards processed', 12],
            [$amb, 'credited', 'credited', 5, 0, 'All rewards processed', 6], [$amb, 'credited', 'credited', 3, 0, 'All rewards processed', 2],
            [$amb, 'pending', 'verified', 1, 0, 'Waiting for: 1/3 matches completed', 1], [$amb, 'held', 'review', 3, 60, 'Held for review: Same device & network as the inviter', 3],
            [$r2, 'credited', 'credited', 3, 0, 'All rewards processed', 9], [$r2, 'credited', 'credited', 3, 0, 'All rewards processed', 4],
            [$r2, 'pending', 'registered', 0, 0, 'Waiting for: email verification', 0], [$r2, 'rejected', 'review', 3, 100, 'Self-referral (same phone as the inviter)', 8],
            [$r3, 'credited', 'credited', 3, 0, 'All rewards processed', 15], [$r3, 'reversed', 'credited', 3, 70, 'Reversed: duplicate account confirmed', 20],
            [$r3, 'expired', 'verified', 0, 0, 'Attribution window ended before qualifying', 40], [$r3, 'pending', 'verified', 2, 0, 'Waiting for: 2/3 matches completed', 2],
        ];
        $invitees = array_values(array_diff(array_slice($ids, 3), [$amb, $r2, $r3]));
        $n = 0;
        foreach ($plan as $i => [$ref, $status, $stage, $matches, $risk, $reason, $ago]) {
            $uid = $invitees[$i] ?? null;
            if (! $uid) {
                break;
            }
            if (DB::table('referral_events')->where('referred_user_id', $uid)->exists()) {
                continue; // idempotent: never overwrite an existing journey
            }
            $at = $now->copy()->subDays($ago)->subHours($i);
            $isAmb = $ref === $amb;
            $evId = DB::table('referral_events')->insertGetId([
                'referrer_id' => $ref, 'referred_user_id' => $uid, 'code_used' => $isAmb ? 'DEMOSHADOW' : 'DEMO'.$ref,
                'source' => $isAmb ? 'ambassador' : ($i % 3 === 0 ? 'link' : 'code'), 'ambassador_id' => $isAmb ? $ambId : null,
                'campaign_id' => $isAmb ? null : $campaignId, 'stage' => $stage, 'status' => $status, 'status_reason' => $reason,
                'risk_score' => $risk, 'matches_completed' => $matches, 'matches_required' => 3, 'country' => 'BD',
                'deep_link' => $i % 4 === 0 ? 'squad' : null,
                'verified_at' => $stage !== 'registered' ? $at->copy()->addHour() : null,
                'qualified_at' => in_array($stage, ['review', 'credited'], true) ? $at->copy()->addDay() : null,
                'reviewed_at' => in_array($status, ['rejected', 'reversed', 'held'], true) ? $at->copy()->addDays(2) : null,
                'credited_at' => $stage === 'credited' ? $at->copy()->addDays(1)->addHours(2) : null,
                'expires_at' => $at->copy()->addDays(30), 'is_demo' => true, 'created_at' => $at, 'updated_at' => $at,
            ]);
            DB::table('users')->where('id', $uid)->whereNull('referred_by')->update(['referred_by' => $ref]);
            foreach ([['registered', 'pending', 'Signed up (demo)'], ['verified', 'pending', 'Account verified'], ['qualified', 'pending', 'Completed 3 matches']] as $k => [$s, $st, $why]) {
                if ($k === 0 || ($k === 1 && $stage !== 'registered') || ($k === 2 && in_array($stage, ['review', 'credited'], true))) {
                    DB::table('referral_event_logs')->insert(['event_id' => $evId, 'to_stage' => $s, 'to_status' => $st, 'reason' => $why, 'created_at' => $at->copy()->addHours($k)]);
                }
            }
            DB::table('referral_event_logs')->insert(['event_id' => $evId, 'to_stage' => $stage, 'to_status' => $status, 'reason' => $reason, 'created_at' => $at->copy()->addDays(1)]);

            // display-only rewards (no ledger / balance / XP rows)
            if (in_array($status, ['credited', 'reversed', 'held'], true)) {
                $rewards = [[$ref, 'inviter', 'bac', $isAmb ? 30 : 25], [$ref, 'inviter', 'xp', $isAmb ? 150 : 120], [$uid, 'invitee', 'xp', 60], [$uid, 'invitee', 'spin', 1]];
                foreach ($rewards as $j => [$ru, $side, $kind, $amt]) {
                    $rs = $status === 'credited' ? 'credited' : ($status === 'reversed' ? 'reversed' : 'held');
                    DB::table('referral_rewards')->insertOrIgnore([
                        'event_id' => $evId, 'user_id' => $ru, 'side' => $side, 'kind' => $kind, 'amount' => $amt, 'status' => $rs,
                        'status_reason' => $rs === 'held' ? 'Held for risk review' : ($rs === 'reversed' ? 'Referral reversed' : null),
                        'idempotency_key' => "DEMO-ref-{$evId}-{$j}", 'claim_method' => 'auto', 'campaign_id' => $isAmb ? null : $campaignId,
                        'ambassador_id' => $isAmb ? $ambId : null, 'credited_at' => $rs !== 'held' ? $at->copy()->addDay() : null,
                        'reversed_at' => $rs === 'reversed' ? $at->copy()->addDays(3) : null, 'meta' => json_encode(['demo' => true, 'displayOnly' => true]),
                        'is_demo' => true, 'created_at' => $at->copy()->addDay(), 'updated_at' => $at->copy()->addDay(),
                    ]);
                }
            }
            if ($risk >= 50) {
                $kind = $status === 'rejected' ? 'self_referral' : ($status === 'reversed' ? 'duplicate_uid' : 'device_ip');
                DB::table('referral_risk_flags')->insertOrIgnore([
                    'event_id' => $evId, 'user_id' => $uid, 'referrer_id' => $ref, 'kind' => $kind, 'weight' => $risk,
                    'detail' => json_encode(['demo' => true]), 'status' => $status === 'held' ? 'open' : 'confirmed',
                    'is_demo' => true, 'created_at' => $at, 'updated_at' => $at,
                ]);
            }
            if ($status === 'rejected') {
                DB::table('referral_appeals')->insert([
                    'user_id' => $ref, 'event_id' => $evId, 'message' => 'He is my cousin, we share a family phone. Please review again. (demo)',
                    'status' => 'open', 'is_demo' => true, 'created_at' => $at->copy()->addDays(2), 'updated_at' => $at->copy()->addDays(2),
                ]);
            }
            $n++;
        }

        // Unique clicks over the last 14 days (hashed visitor ids, demo-flagged)
        for ($d = 0; $d < 14; $d++) {
            foreach ([[$amb, 'DEMOSHADOW', 6], [$r2, 'DEMO'.$r2, 3], [$r3, 'DEMO'.$r3, 2]] as [$ref, $code, $per]) {
                for ($k = 0; $k < $per - ($d % 3); $k++) {
                    DB::table('referral_clicks')->insertOrIgnore([
                        'referrer_id' => $ref, 'code' => $code, 'ambassador_id' => $ref === $amb ? $ambId : null, 'target' => $k % 2 ? 'squad' : null,
                        'visitor_hash' => hash('sha256', "demo-click-{$ref}-{$d}-{$k}"), 'day' => $now->copy()->subDays($d)->toDateString(),
                        'is_demo' => true, 'created_at' => $now->copy()->subDays($d),
                    ]);
                }
            }
        }
        $this->command?->info("M10 referral demo: {$n} journeys seeded (display-only rewards, no ledger).");
    }
}
