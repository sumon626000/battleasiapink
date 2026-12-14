<?php

namespace Database\Seeders;

use App\Models\EngagementMission;
use App\Models\FraudHold;
use App\Models\MissionClaim;
use App\Models\SpinResult;
use App\Models\SpinSegment;
use App\Models\UserCoupon;
use App\Models\UserSpinQueue;
use App\Models\UserTicket;
use App\Support\M03\Rewards;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * DEMO ONLY (SEED_DEMO=true). Modules 03 + 05: demo missions in every category, demo players' claims in every state
 * (credited / held / rejected) with coupons + tickets, spin queue + spin history. Everything is `is_demo = true`
 * (fraud holds: reason prefixed `DEMO-`). Re-running is a no-op. Never pays BAC (no ledger rows) and never touches real users.
 *
 *   SEED_DEMO=true php artisan db:seed --class=M03MissionsDemoSeeder
 *   php artisan ba:m03-demo-clean          (deletes ONLY these demo rows)
 */
class M03MissionsDemoSeeder extends Seeder
{
    public const MISSIONS = [
        ['Join 2 matches today', 'Any game, any entry fee.', 'daily', 'matches_joined', 2, [['type' => 'xp', 'amount' => 20], ['type' => 'bac', 'amount' => 5]], []],
        ['Get 5 kills today', 'Kills from published results count.', 'daily', 'kills', 5, [['type' => 'xp', 'amount' => 30], ['type' => 'coupon', 'amount' => 1, 'couponType' => 'percent', 'couponValue' => 10, 'days' => 7]], []],
        ['Squad up', 'Play one duo or squad match.', 'daily', 'squad_matches', 1, [['type' => 'ticket', 'amount' => 1, 'maxEntryFee' => 20, 'days' => 7]], []],
        ['Match grinder', 'Every 3 matches joined pays out (3× per day, 30 min cooldown).', 'daily', 'matches_joined', 3, [['type' => 'xp', 'amount' => 15]], ['repeatable' => true, 'daily_claim_limit' => 3, 'cooldown_minutes' => 30]],
        ['Play 10 matches this week', 'Finished matches with a published result.', 'weekly', 'matches_completed', 10, [['type' => 'xp', 'amount' => 100], ['type' => 'bac', 'amount' => 25], ['type' => 'spin', 'amount' => 1]], []],
        ['Win 2 matches this week', 'Finish #1 twice.', 'weekly', 'wins', 2, [['type' => 'bac', 'amount' => 150], ['type' => 'badge', 'amount' => 1, 'badge' => 'Champion']], ['conditions' => ['verified' => ['email']]]],
        ['Verify your game UID', 'Add a game ID and get it verified by staff.', 'milestone', 'identity_verified', 1, [['type' => 'xp', 'amount' => 50], ['type' => 'spin', 'amount' => 1]], ['conditions' => ['verified' => ['email']]]],
        ['Verify your phone', 'Confirm your mobile number with an OTP.', 'milestone', 'phone_verified', 1, [['type' => 'bac', 'amount' => 10]], []],
        ['Complete your profile', 'Reach 80% profile completion.', 'milestone', 'profile_completion', 80, [['type' => 'coupon', 'amount' => 1, 'couponType' => 'fixed', 'couponValue' => 25, 'couponMinSpend' => 100, 'days' => 30]], []],
        ['First victory', 'Win your first match.', 'milestone', 'first_win', 1, [['type' => 'xp', 'amount' => 100], ['type' => 'badge', 'amount' => 1, 'badge' => 'Sharpshooter']], []],
        ['Invite 3 verified friends', 'Friends who sign up with your code and verify their email.', 'milestone', 'referrals', 3, [['type' => 'bac', 'amount' => 30]], ['conditions' => ['verified' => ['email', 'phone']]]],
    ];

    public function run(): void
    {
        if (! filter_var(env('SEED_DEMO', getenv('SEED_DEMO') ?: false), FILTER_VALIDATE_BOOLEAN)) {
            $this->command?->warn('M03MissionsDemoSeeder skipped (set SEED_DEMO=true).');

            return;
        }
        $badges = DB::table('engagement_badges')->pluck('id', 'title');
        $missionIds = [];
        foreach (self::MISSIONS as $i => [$title, $desc, $cat, $goal, $target, $rewards, $extra]) {
            $rewards = array_map(function ($r) use ($badges) {
                if ($r['type'] === 'badge') {
                    $r['badgeId'] = (int) ($badges[$r['badge']] ?? $badges->first());
                    unset($r['badge']);
                }

                return $r;
            }, $rewards);
            $rewards = Rewards::normalize($rewards);
            $m = EngagementMission::where('title', $title)->where('is_demo', true)->first() ?? EngagementMission::create([
                'title' => $title, 'description' => $desc, 'category' => $cat, 'goal_type' => $goal, 'target' => $target,
                'rewards' => $rewards, 'reward_bac' => Rewards::bacOf($rewards), 'kind' => 'generic', 'active' => true,
                'repeatable' => (bool) ($extra['repeatable'] ?? false), 'daily_claim_limit' => (int) ($extra['daily_claim_limit'] ?? 0),
                'cooldown_minutes' => (int) ($extra['cooldown_minutes'] ?? 0), 'conditions' => $extra['conditions'] ?? null,
                'sort_order' => 100 + $i, 'is_demo' => true,
            ]);
            $missionIds[$title] = $m->id;
        }

        $users = DB::table('users')->where('email', 'like', 'demo-player-%@'.DemoPlayersSeeder::EMAIL_DOMAIN)->orderBy('id')->pluck('id')->values();
        if ($users->isEmpty()) {
            $this->command?->warn('No demo players — missions seeded, claims/spins skipped.');

            return;
        }
        $now = now();
        $claims = 0;
        $plan = [
            // [mission title, status, hold reason / review reason]
            ['Join 2 matches today', 'credited', null],
            ['Play 10 matches this week', 'credited', null],
            ['Get 5 kills today', 'credited', null],
            ['Win 2 matches this week', 'held', 'BAC reward above 100'],
            ['Squad up', 'held', '3 players claimed from one device in the window'],
            ['Verify your game UID', 'rejected', 'Same UID used on another account'],
            ['Complete your profile', 'credited', null],
            ['Invite 3 verified friends', 'held', 'Account younger than 2 days; 4 other accounts share sign-in IPs'],
        ];
        foreach ($users->take(12) as $ui => $uid) {
            foreach ($plan as $pi => [$title, $status, $why]) {
                if (($ui + $pi) % 3 === 2) {
                    continue; // vary per player
                }
                $mid = $missionIds[$title];
                $m = EngagementMission::find($mid);
                $at = $now->copy()->subHours(2 + $ui * 3 + $pi);
                $period = match ($m->category) {
                    'daily' => \App\Support\M03\Period::day($at)[2],
                    'weekly' => \App\Support\M03\Period::week($at)[2],
                    default => 'all',
                };
                $key = "DEMO-m03-claim:{$uid}:{$mid}";
                if (MissionClaim::where('idempotency_key', $key)->exists()) {
                    continue;
                }
                $holdId = null;
                if ($status !== 'credited') {
                    $holdId = FraudHold::create(['user_id' => $uid, 'kind' => 'mission_claim', 'status' => $status === 'held' ? 'open' : 'rejected', 'reason' => 'DEMO- Mission "'.$m->title.'": '.($status === 'held' ? $why : 'flagged')])->id;
                }
                $rewards = (array) $m->rewards;
                $granted = [];
                if ($status === 'credited') {
                    foreach ($rewards as $r) {
                        $ref = null;
                        if ($r['type'] === 'coupon') {
                            $ref = UserCoupon::create(['user_id' => $uid, 'code' => Rewards::code('DEMO'), 'type' => $r['couponType'], 'value' => $r['couponValue'], 'min_spend' => $r['couponMinSpend'] ?? 0,
                                'title' => Rewards::label(['amount' => 1] + $r), 'source' => 'mission', 'source_ref' => 'demo', 'status' => $ui % 4 === 0 ? 'used' : 'active',
                                'expires_at' => $at->copy()->addDays((int) ($r['days'] ?? 14)), 'used_at' => $ui % 4 === 0 ? $at->copy()->addHour() : null, 'is_demo' => true])->id;
                        } elseif ($r['type'] === 'ticket') {
                            $ref = UserTicket::create(['user_id' => $uid, 'code' => Rewards::code('DEMO'), 'title' => Rewards::label(['amount' => 1] + $r), 'max_entry_fee' => $r['maxEntryFee'] ?? 0,
                                'source' => 'mission', 'source_ref' => 'demo', 'status' => 'available', 'expires_at' => $at->copy()->addDays((int) ($r['days'] ?? 14)), 'is_demo' => true])->id;
                        }
                        $granted[] = ['type' => $r['type'], 'amount' => $r['amount'], 'label' => Rewards::label($r), 'ref' => $ref ? (string) $ref : null, 'demo' => true];
                        DB::table('engagement_reward_grants')->insertOrIgnore([
                            'user_id' => $uid, 'source' => 'mission', 'source_ref' => 'demo', 'reward_type' => $r['type'], 'amount' => $r['amount'],
                            'label' => Rewards::label($r), 'ref' => $ref ? (string) $ref : null, 'idempotency_key' => "{$key}:{$r['type']}", 'meta' => json_encode(['demo' => true]), 'is_demo' => true, 'created_at' => $at,
                        ]);
                    }
                }
                MissionClaim::create([
                    'user_id' => $uid, 'mission_id' => $mid, 'period_key' => $period, 'seq' => 1, 'status' => $status,
                    'rewards' => $rewards, 'granted' => $granted ?: null, 'idempotency_key' => $key, 'ip' => '203.0.113.'.(10 + $ui % 5),
                    'device_hash' => substr(hash('sha256', 'demo-device-'.($ui % 4)), 0, 64),
                    'risk_flags' => $status === 'credited' ? null : [['rule' => $pi === 3 ? 'high_value' : ($pi === 4 ? 'same_device' : 'account_age'), 'detail' => (string) ($why ?? 'flagged')]],
                    'hold_reason' => $status === 'credited' ? null : (string) ($why ?? 'Same UID used on another account'), 'fraud_hold_id' => $holdId,
                    'reviewed_at' => $status === 'rejected' ? $at->copy()->addHours(1) : null, 'review_reason' => $status === 'rejected' ? $why : null,
                    'credited_at' => $status === 'credited' ? $at : null, 'is_demo' => true, 'created_at' => $at, 'updated_at' => $at,
                ]);
                $claims++;
            }
        }

        // Spin: one queued spin each + a back-dated spin history (snapshot only — no rewards paid).
        $segs = SpinSegment::where('active', true)->orderBy('sort_order')->orderBy('id')->get()->values();
        $spins = 0;
        if ($segs->count() > 1) {
            $total = (int) $segs->sum('weight');
            foreach ($users as $ui => $uid) {
                $qKey = "DEMO-m05-queue:{$uid}";
                if (! UserSpinQueue::where('idempotency_key', $qKey)->exists()) {
                    UserSpinQueue::create(['user_id' => $uid, 'source' => 'interval', 'granted_at' => $now->copy()->subHours(1 + $ui), 'status' => 'queued', 'idempotency_key' => $qKey, 'is_demo' => true]);
                }
                mt_srand(5050 + (int) $uid);
                for ($k = 0; $k < 6; $k++) {
                    $rKey = "DEMO-m05-spin:{$uid}:{$k}";
                    if (SpinResult::where('idempotency_key', $rKey)->exists()) {
                        continue;
                    }
                    $r = mt_rand(1, max(1, $total));
                    $seg = $segs->first(function ($s) use (&$r) {
                        $r -= (int) $s->weight;

                        return $r <= 0;
                    }) ?? $segs->first();
                    $at = $now->copy()->subDays($k + 1)->subMinutes($ui * 7);
                    $q = UserSpinQueue::create(['user_id' => $uid, 'source' => 'interval', 'granted_at' => $at->copy()->subHour(), 'status' => 'used', 'used_at' => $at, 'idempotency_key' => "{$rKey}:q", 'is_demo' => true]);
                    $reward = \App\Support\M05\Spin::rewardOf($seg);
                    $res = SpinResult::create([
                        'user_id' => $uid, 'queue_id' => $q->id, 'segment_id' => $seg->id, 'segment_index' => (int) $segs->search(fn ($s) => $s->id === $seg->id),
                        'segment' => ['label' => $seg->label, 'color' => $seg->color, 'rewardType' => $seg->reward_type, 'rewardAmount' => (float) $seg->reward_amount, 'weight' => (int) $seg->weight],
                        'wheel' => $segs->pluck('id')->all(), 'reward_type' => $seg->reward_type, 'reward_amount' => $reward ? (float) $reward['amount'] : 0,
                        'reward_label' => $reward ? Rewards::label($reward) : $seg->label, 'reward_ref' => 'demo', 'idempotency_key' => $rKey, 'is_demo' => true,
                        'created_at' => $at, 'updated_at' => $at,
                    ]);
                    $q->result_id = $res->id;
                    $q->save();
                    $spins++;
                }
            }
        }
        $this->command?->info("M03/M05 demo: missions ".count($missionIds).", claims +{$claims}, spins +{$spins}.");
    }
}
