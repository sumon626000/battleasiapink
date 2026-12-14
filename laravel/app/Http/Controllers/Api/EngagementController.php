<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BalanceHistory;
use App\Models\EngagementBadge;
use App\Models\EngagementClaimOffer;
use App\Models\EngagementMission;
use App\Models\EngagementSquad;
use App\Models\SquadChatMessage;
use App\Models\User;
use App\Models\UserClaimOffer;
use App\Models\UserEngagementBadge;
use App\Models\UserEngagementProgress;
use App\Models\UserEngagementSquad;
use App\Models\UserEngagementState;
use App\Support\Ledger;
use App\Support\ReferralMilestones;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EngagementController extends Controller
{
    private function user(Request $r): User
    {
        return $r->attributes->get('authUser');
    }

    private function state(User $u): UserEngagementState
    {
        return UserEngagementState::firstOrCreate(['user_id' => $u->id]);
    }

    /** Credit BAC safely (lock + ledger + balance history). Returns new balance. */
    private function credit(User $u, float $amount, string $type, string $refType, string $refId): float
    {
        if ($amount <= 0) {
            return (float) $u->balance;
        }

        return DB::transaction(function () use ($u, $amount, $type, $refType, $refId) {
            $row = User::whereKey($u->id)->lockForUpdate()->first();
            $before = (float) $row->balance;
            $after = $before + $amount;
            $row->balance = $after;
            $row->save();
            Ledger::transfer('platform:rewards', Ledger::userWallet($row->id), $amount, (int) $row->id, $refType, $refId, $refType.':'.$refId);
            BalanceHistory::create([
                'user_id' => $row->id, 'amount' => $amount, 'type' => $type,
                'balance_before' => $before, 'balance_after' => $after,
                'detail' => ['refType' => $refType, 'refId' => $refId],
            ]);

            return $after;
        });
    }

    private function seasonTiers(): array
    {
        $tiers = [];
        for ($i = 1; $i <= 10; $i++) {
            $tiers[] = ['level' => $i, 'xpRequired' => $i * 100, 'freeReward' => ['bacAmount' => $i * 10], 'plusReward' => ['bacAmount' => $i * 25]];
        }

        return $tiers;
    }

    private function welcomeDefs(): array
    {
        return [
            ['key' => 'verify', 'title' => 'Verify your email', 'bacAmount' => 10],
            ['key' => 'first_join', 'title' => 'Join your first match', 'bacAmount' => 25],
            ['key' => 'first_deposit', 'title' => 'Make your first top-up', 'bacAmount' => 50],
            ['key' => 'invite', 'title' => 'Invite a friend', 'bacAmount' => 20],
        ];
    }

    // ---- GET /home ----
    public function home(Request $request): JsonResponse
    {
        $u = $this->user($request);
        $s = $this->state($u);
        $today = now()->toDateString();

        // Missions — M03: progress computed from real data, period-aware progress rows (id = legacy progressId).
        $missions = [];
        $liveMissions = \App\Support\Settings::enabled('missions') ? \App\Support\M03\Missions::live()->get() : collect();
        \App\Support\M03\Missions::prime($u, $liveMissions); // M13: batch claims/progress (N+1 fix)
        foreach ($liveMissions as $m) {
            $st = \App\Support\M03\Missions::state($u, $m);
            $bac = \App\Support\M03\Rewards::bacOf(\App\Support\M03\Missions::rewardsOf($m));
            $missions[] = [
                'id' => $st['progressId'],
                'status' => $st['state'] === 'claimable' ? 'completed' : (in_array($st['state'], ['claimed', 'on_hold', 'rejected'], true) ? 'claimed' : 'in_progress'),
                'progress' => (int) $st['progress'],
                'target' => (int) $st['target'],
                'mission' => [
                    'title' => $m->title,
                    'description' => $m->description,
                    'reward' => ['bacAmount' => $bac, 'label' => \App\Support\M03\Rewards::summaryText(\App\Support\M03\Missions::rewardsOf($m))],
                ],
                // M03 additions
                'missionId' => $st['id'], 'category' => $st['category'], 'state' => $st['state'], 'rewards' => $st['rewards'],
                'cooldownEndsAt' => $st['cooldownEndsAt'], 'resetsAt' => $st['resetsAt'], 'hold' => $st['hold'],
            ];
        }
        \App\Support\M03\Missions::unprime();

        $streakClaimedToday = $s->last_streak_claim_at && $s->last_streak_claim_at->toDateString() === $today;
        $spunToday = $s->last_spin_at && $s->last_spin_at->toDateString() === $today;
        $calendar = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = now()->subDays($i)->toDateString();
            $calendar[] = ['date' => $d, 'checkedIn' => $i === 0 ? ! $streakClaimedToday : false, 'claimed' => false, 'isToday' => $i === 0];
        }

        $squadRow = UserEngagementSquad::where('user_id', $u->id)->first();
        $squad = null;
        if ($squadRow) {
            $sq = EngagementSquad::find($squadRow->squad_id);
            if ($sq) {
                $memberIds = UserEngagementSquad::where('squad_id', $sq->id)->pluck('user_id');
                $members = User::whereIn('id', $memberIds)->pluck('username')->map(fn ($n) => ['username' => $n])->values();
                $squad = [
                    'id' => (string) $sq->id, 'name' => $sq->name, 'inviteCode' => $sq->invite_code,
                    'isOwner' => (int) $sq->owner_id === (int) $u->id, 'members' => $members,
                ];
            }
        }

        $seasonClaims = $s->season_claims ?? [];
        $tiers = [];
        foreach ($this->seasonTiers() as $t) {
            $key = $t['level'];
            $tiers[] = array_merge($t, [
                'canClaimFree' => $s->season_xp >= $t['xpRequired'] && empty($seasonClaims['free'][$key]),
                'canClaimPlus' => false,
                'claimedFree' => ! empty($seasonClaims['free'][$key]),
                'claimedPlus' => ! empty($seasonClaims['plus'][$key]),
            ]);
        }

        $welcomeClaims = $s->welcome_claims ?? [];
        $milestones = array_map(fn ($w) => [
            'key' => $w['key'], 'title' => $w['title'], 'bacAmount' => $w['bacAmount'],
            'claimed' => ! empty($welcomeClaims[$w['key']]),
            'canClaim' => empty($welcomeClaims[$w['key']]),
        ], $this->welcomeDefs());

        $offers = [];
        foreach (EngagementClaimOffer::where('active', true)->orderBy('id')->get() as $o) {
            $claimed = UserClaimOffer::where('user_id', $u->id)->where('offer_id', $o->id)->exists();
            $full = $o->max_claims !== null && $o->claimed_count >= $o->max_claims;
            $offers[] = [
                'id' => (string) $o->id, 'title' => $o->title, 'description' => $o->description,
                'bacAmount' => (float) $o->bac_amount,
                'startsAt' => optional($o->starts_at)->toIso8601String(),
                'endsAt' => optional($o->ends_at)->toIso8601String(),
                'status' => $claimed ? 'claimed' : ($full ? 'full' : 'open'),
                'canClaim' => ! $claimed && ! $full,
            ];
        }

        $xp = \App\Support\Xp::summary((int) $u->id); // M04: XP ledger is the source of truth for level/rank
        $progressPct = (int) $xp['progress']['pct'];

        return response()->json(['status' => true, 'data' => [
            'settings' => ['enabled' => true, 'streakEnabled' => true],
            'missions' => $missions,
            'streak' => [
                'enabled' => true, 'currentStreak' => (int) $s->streak, 'longestStreak' => (int) $s->longest_streak,
                'canClaim' => ! $streakClaimedToday, 'claimedToday' => $streakClaimedToday,
                'todayReward' => 5, 'calendar' => $calendar,
            ],
            'luckySpin' => $this->legacySpinBlock($u), // M05: queue-based wheel
            'squadChallenge' => [
                'enabled' => true, 'title' => 'Squad challenge', 'description' => 'Win matches together to earn BAC.',
                'winCount' => $squad ? (int) (EngagementSquad::find($squadRow->squad_id)->win_count ?? 0) : 0,
                'targetWins' => 10, 'canClaim' => false, 'status' => $squad ? 'active' : 'none', 'squad' => $squad,
            ],
            'seasonPass' => [
                'enabled' => true, 'title' => 'Season pass', 'xp' => (int) $s->season_xp,
                'currentTier' => (int) $s->season_tier, 'claimableCount' => 0, 'active' => true, 'isPlus' => false,
                'tiers' => $tiers,
            ],
            'welcome' => ['enabled' => true, 'milestones' => $milestones],
            'weeklyArena' => ['enabled' => true, 'title' => 'Weekly arena', 'viewerRank' => null],
            'level' => [
                'level' => $xp['level'], 'xp' => $xp['total'], 'progressPct' => $progressPct,
                'xpIntoLevel' => $xp['progress']['xpIntoLevel'], 'xpToNext' => $xp['progress']['xpForLevel'],
                'title' => ['title' => $xp['rank']['name']],
                // M04 additions
                'xpRemaining' => $xp['progress']['xpToNext'], 'nextLevelXp' => $xp['progress']['nextLevelXp'],
                'highestLevel' => $xp['highestLevel'], 'rank' => $xp['rank'], 'nextRank' => $xp['nextRank'],
            ],
            'depositBonusDays' => ['enabled' => false, 'active' => false, 'percent' => 0, 'title' => 'Deposit bonus'],
            'claimOffers' => $offers,
        ]]);
    }

    // ---- GET /badges ----
    public function badges(Request $request): JsonResponse
    {
        $u = $this->user($request);
        $owned = UserEngagementBadge::where('user_id', $u->id)->pluck('badge_id')->all();
        $badges = EngagementBadge::where('active', true)->orderBy('id')->get()->map(fn ($b) => [
            'id' => (string) $b->id, 'title' => $b->title, 'description' => $b->description,
            'threshold' => (int) $b->threshold, 'current' => in_array($b->id, $owned) ? (int) $b->threshold : 0,
            'unlocked' => in_array($b->id, $owned),
        ]);

        return response()->json(['status' => true, 'data' => ['enabled' => true, 'badges' => $badges]]);
    }

    // ---- POST /claim/{progressId} (mission) — M03: routed through the mission engine (limits, budgets, risk hold) ----
    public function claimMission(Request $request, string $progressId): JsonResponse
    {
        $u = $this->user($request);
        $p = ctype_digit($progressId) ? UserEngagementProgress::where('id', $progressId)->where('user_id', $u->id)->first() : null;
        $m = $p ? EngagementMission::find($p->mission_id) : null;
        if (! $p || ! $m) {
            return response()->json(['status' => false, 'message' => 'Nothing to claim'], 400);
        }
        try {
            $idem = $request->header('Idempotency-Key');
            $res = \App\Support\M03\Missions::claim($u, $m, $idem ? (string) $idem : null, $request->ip(), \App\Support\M03\Missions::deviceHash($request));
        } catch (\App\Support\M03\MissionClaimException $e) {
            return $e->toResponse();
        }

        return response()->json(['status' => true, 'message' => $res['claim']->status === 'held' ? 'Your claim is on hold for a quick review' : 'Reward credited', 'data' => [
            'balanceAfter' => $res['balanceAfter'], 'held' => $res['claim']->status === 'held', 'claimStatus' => $res['claim']->status, 'duplicate' => $res['duplicate'],
        ]]);
    }

    // ---- POST /streak/claim ----
    public function claimStreak(Request $request): JsonResponse
    {
        $u = $this->user($request);
        $s = $this->state($u);
        if ($s->last_streak_claim_at && $s->last_streak_claim_at->toDateString() === now()->toDateString()) {
            return response()->json(['status' => false, 'message' => 'Already claimed today'], 400);
        }
        $continues = $s->last_streak_claim_at && $s->last_streak_claim_at->toDateString() === now()->subDay()->toDateString();
        $s->streak = $continues ? $s->streak + 1 : 1;
        $s->longest_streak = max($s->longest_streak, $s->streak);
        $s->last_streak_claim_at = now();
        $s->save();
        $balance = $this->credit($u, 5, 'engagement', 'streak', now()->toDateString());
        \App\Support\Xp::hook($u->id, 'streak_day', 'streak:'.$u->id.':'.now()->toDateString(), ['streak' => (int) $s->streak]); // M04 XP (replaces legacy +10 counter)

        return response()->json(['status' => true, 'data' => ['balanceAfter' => $balance]]);
    }

    // ---- POST /offers/{offerId}/claim ----
    public function claimOffer(Request $request, string $offerId): JsonResponse
    {
        $u = $this->user($request);
        $o = EngagementClaimOffer::where('id', $offerId)->where('active', true)->first();
        if (! $o) {
            return response()->json(['status' => false, 'message' => 'Offer not found'], 404);
        }
        if (UserClaimOffer::where('user_id', $u->id)->where('offer_id', $o->id)->exists()) {
            return response()->json(['status' => false, 'message' => 'Already claimed'], 400);
        }
        UserClaimOffer::create(['user_id' => $u->id, 'offer_id' => $o->id, 'claimed_at' => now()]);
        $o->increment('claimed_count');
        $balance = $this->credit($u, (float) $o->bac_amount, 'engagement', 'offer', (string) $o->id);

        return response()->json(['status' => true, 'data' => ['balanceAfter' => $balance, 'rewardAmount' => (float) $o->bac_amount]]);
    }

    // ---- POST /welcome/claim/{key} ----
    public function claimWelcome(Request $request, string $key): JsonResponse
    {
        $u = $this->user($request);
        $def = collect($this->welcomeDefs())->firstWhere('key', $key);
        if (! $def) {
            return response()->json(['status' => false, 'message' => 'Unknown milestone'], 404);
        }
        $s = $this->state($u);
        $claims = $s->welcome_claims ?? [];
        if (! empty($claims[$key])) {
            return response()->json(['status' => false, 'message' => 'Already claimed'], 400);
        }
        $claims[$key] = now()->toIso8601String();
        $s->welcome_claims = $claims;
        $s->save();
        $balance = $this->credit($u, (float) $def['bacAmount'], 'engagement', 'welcome', $key);

        return response()->json(['status' => true, 'data' => ['balanceAfter' => $balance]]);
    }

    // ---- POST /referral/claim/{key} (tier_5 | tier_10 | tier_25) ----
    public function claimReferral(Request $request, string $key): JsonResponse
    {
        // Module 10: milestones now count QUALIFIED referrals and pay through the referral reward engine
        // (Settings Hub `referral.milestones`); legacy claims in referral_claims stay honoured. Response shape kept.
        $u = $this->user($request);
        $tier = collect(\App\Support\M10\ReferralEngine::milestoneTiers())->firstWhere('key', $key);
        [$code, $msg, $balance] = \App\Support\M10\ReferralEngine::claimMilestone((int) $u->id, $key);
        if ($code !== 200) {
            return response()->json(['status' => false, 'message' => $msg === 'Not enough qualified referrals yet' ? 'Tier is not ready to claim yet' : $msg], $code);
        }
        $bac = 0.0;
        foreach (($tier['rewards'] ?? []) as $rw) {
            $bac += $rw['type'] === 'bac' ? (float) $rw['amount'] : 0;
        }

        return response()->json(['status' => true, 'data' => [
            'rewardAmount' => $bac,
            'balanceAfter' => $balance,
            'referral' => ['enabled' => true, 'referralCount' => ReferralMilestones::referralCount($u), 'tiers' => ReferralMilestones::forUser($u)],
        ]]);
    }

    // ---- POST /weekly/claim ----
    public function claimWeekly(Request $request): JsonResponse
    {
        $u = $this->user($request);
        $s = $this->state($u);
        if ($s->last_weekly_claim_at && $s->last_weekly_claim_at->gt(now()->subDays(7))) {
            return response()->json(['status' => false, 'message' => 'Already claimed this week'], 400);
        }
        $s->last_weekly_claim_at = now();
        $s->save();
        $balance = $this->credit($u, 25, 'engagement', 'weekly', now()->toDateString());

        return response()->json(['status' => true, 'data' => ['balanceAfter' => $balance]]);
    }

    // ---- POST /spin — M05: consumes one queued spin; result decided server-side (weighted, CSPRNG) ----
    public function spin(Request $request): JsonResponse
    {
        $u = $this->user($request);
        try {
            $idem = $request->header('Idempotency-Key');
            $r = \App\Support\M05\Spin::play($u, $idem ? (string) $idem : null, $request->ip(), \App\Support\M03\Missions::deviceHash($request));
        } catch (\App\Support\M03\MissionClaimException $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage(), 'code' => $e->errorCode], 400);
        }

        return response()->json(['status' => true, 'data' => [
            'prizeLabel' => $r['reward']['label'], 'bacAmount' => $r['reward']['type'] === 'bac' ? $r['reward']['amount'] : 0, 'balanceAfter' => $r['balanceAfter'],
            'luckySpin' => $this->legacySpinBlock($u),
            'spin' => $r, // M05 full result (segmentIndex, reward, queued)
        ]]);
    }

    /** Legacy `luckySpin` shape (web + Flutter) backed by the M05 queue + segments. */
    private function legacySpinBlock(User $u): array
    {
        $st = \App\Support\M05\Spin::state($u, 5);

        return [
            'enabled' => $st['enabled'] && count($st['segments']) > 0, 'title' => 'Lucky spin',
            'description' => 'A free spin every '.$st['intervalHours'].' hours — saved spins wait in your queue.',
            'remaining' => $st['queue']['count'], 'dailyFreeSpins' => $st['queue']['cap'],
            'prizes' => array_map(fn ($s) => ['id' => $s['id'], 'label' => $s['label'], 'bacAmount' => $s['rewardType'] === 'bac' ? $s['rewardAmount'] : 0], $st['segments']),
            'recent' => array_map(fn ($h) => ['prizeLabel' => $h['rewardLabel'], 'bacAmount' => $h['rewardType'] === 'bac' ? $h['rewardAmount'] : 0, 'spunAt' => $h['createdAt']], $st['history']),
            // M05 additions
            'nextGrantAt' => $st['nextGrantAt'], 'shouldPopup' => $st['shouldPopup'], 'serverTime' => $st['serverTime'],
        ];
    }

    // ---- POST /season/claim ----
    public function claimSeason(Request $request): JsonResponse
    {
        $u = $this->user($request);
        $level = (int) $request->input('level', 0);
        $track = $request->input('track', 'free') === 'plus' ? 'plus' : 'free';
        $tier = collect($this->seasonTiers())->firstWhere('level', $level);
        if (! $tier) {
            return response()->json(['status' => false, 'message' => 'Invalid tier'], 400);
        }
        $s = $this->state($u);
        if ($s->season_xp < $tier['xpRequired'] && $track === 'free') {
            return response()->json(['status' => false, 'message' => 'Not enough season XP'], 400);
        }
        $claims = $s->season_claims ?? [];
        if (! empty($claims[$track][$level])) {
            return response()->json(['status' => false, 'message' => 'Already claimed'], 400);
        }
        $claims[$track][$level] = now()->toIso8601String();
        $s->season_claims = $claims;
        $s->save();
        $reward = $track === 'plus' ? $tier['plusReward']['bacAmount'] : $tier['freeReward']['bacAmount'];
        $balance = $this->credit($u, (float) $reward, 'engagement', 'season', $track.':'.$level);

        return response()->json(['status' => true, 'data' => ['balanceAfter' => $balance]]);
    }

    // ---- POST /share/claim , GET /share/{matchId} ----
    public function shareStatus(Request $request, string $matchId): JsonResponse
    {
        $u = $this->user($request);
        $claims = $this->state($u)->share_claims ?? [];

        return response()->json(['status' => true, 'data' => [
            'enabled' => true, 'bacAmount' => 3, 'title' => 'Share to earn',
            'claimedForMatch' => ! empty($claims[$matchId]), 'cooldownHours' => 24,
        ]]);
    }

    public function claimShare(Request $request): JsonResponse
    {
        $u = $this->user($request);
        $matchId = (string) $request->input('matchId', '');
        if (! $matchId) {
            return response()->json(['status' => false, 'message' => 'matchId required'], 400);
        }
        $s = $this->state($u);
        $claims = $s->share_claims ?? [];
        if (! empty($claims[$matchId])) {
            return response()->json(['status' => false, 'message' => 'Already claimed'], 400);
        }
        $claims[$matchId] = now()->toIso8601String();
        $s->share_claims = $claims;
        $s->save();
        $balance = $this->credit($u, 3, 'engagement', 'share', $matchId);

        return response()->json(['status' => true, 'data' => [
            'balanceAfter' => $balance, 'rewardAmount' => 3,
            'shareToEarn' => ['enabled' => true, 'bacAmount' => 3, 'claimedForMatch' => true, 'cooldownHours' => 24],
        ]]);
    }

    // ---- Squad ----
    public function squadCreate(Request $request): JsonResponse
    {
        $u = $this->user($request);
        if (UserEngagementSquad::where('user_id', $u->id)->exists()) {
            return response()->json(['status' => false, 'message' => 'Already in a squad'], 400);
        }
        $name = trim((string) $request->input('name', ''));
        if (! $name) {
            return response()->json(['status' => false, 'message' => 'Name required'], 400);
        }
        $sq = EngagementSquad::create(['name' => $name, 'invite_code' => strtoupper(Str::random(6)), 'owner_id' => $u->id]);
        UserEngagementSquad::create(['squad_id' => $sq->id, 'user_id' => $u->id]);

        return response()->json(['status' => true, 'data' => ['id' => (string) $sq->id, 'name' => $sq->name, 'inviteCode' => $sq->invite_code]]);
    }

    public function squadJoin(Request $request): JsonResponse
    {
        $u = $this->user($request);
        if (UserEngagementSquad::where('user_id', $u->id)->exists()) {
            return response()->json(['status' => false, 'message' => 'Already in a squad'], 400);
        }
        $code = strtoupper(trim((string) $request->input('inviteCode', '')));
        $sq = EngagementSquad::where('invite_code', $code)->first();
        if (! $sq) {
            return response()->json(['status' => false, 'message' => 'Squad not found'], 404);
        }
        UserEngagementSquad::create(['squad_id' => $sq->id, 'user_id' => $u->id]);

        return response()->json(['status' => true, 'data' => ['id' => (string) $sq->id, 'name' => $sq->name]]);
    }

    public function squadLeave(Request $request): JsonResponse
    {
        $u = $this->user($request);
        UserEngagementSquad::where('user_id', $u->id)->delete();

        return response()->json(['status' => true]);
    }

    public function squadClaim(Request $request): JsonResponse
    {
        $u = $this->user($request);

        return response()->json(['status' => true, 'data' => ['balanceAfter' => (float) $u->balance]]);
    }

    public function squadChat(Request $request): JsonResponse
    {
        $u = $this->user($request);
        $row = UserEngagementSquad::where('user_id', $u->id)->first();
        if (! $row) {
            return response()->json(['status' => true, 'data' => []]);
        }
        $msgs = SquadChatMessage::where('squad_id', $row->squad_id)->orderBy('id')->limit(100)->get()->map(fn ($m) => [
            'id' => (string) $m->id, 'username' => $m->username, 'body' => $m->body, 'isMine' => (int) $m->user_id === (int) $u->id,
        ]);

        return response()->json(['status' => true, 'data' => $msgs]);
    }

    public function squadChatSend(Request $request): JsonResponse
    {
        $u = $this->user($request);
        $row = UserEngagementSquad::where('user_id', $u->id)->first();
        if (! $row) {
            return response()->json(['status' => false, 'message' => 'Not in a squad'], 400);
        }
        $body = trim((string) $request->input('body', ''));
        if (! $body) {
            return response()->json(['status' => false, 'message' => 'Empty message'], 400);
        }
        $m = SquadChatMessage::create(['squad_id' => $row->squad_id, 'user_id' => $u->id, 'username' => $u->username, 'body' => $body]);

        return response()->json(['status' => true, 'data' => ['id' => (string) $m->id]]);
    }
}
