<?php

namespace App\Support\M10;

use App\Models\ReferralAppeal;
use App\Models\ReferralEvent;
use App\Models\ReferralEventLog;
use App\Models\ReferralHistory;
use App\Models\ReferralReward;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Module 10 — player dashboard numbers, journey serialisation, leaderboards and admin analytics. */
class ReferralStats
{
    /** Bucket of a journey for the dashboard: qualified | pending | held | rejected. */
    public static function bucket(ReferralEvent $e): string
    {
        if (in_array($e->status, ['rejected', 'reversed', 'expired'], true)) {
            return 'rejected';
        }
        if ($e->status === 'held') {
            return 'held';
        }
        if ($e->qualified_at && in_array($e->stage, ['review', 'credited'], true)) {
            return 'qualified';
        }

        return 'pending';
    }

    public static function dashboard(User $u): array
    {
        $rows = ReferralEvent::where('referrer_id', $u->id)->get(['id', 'stage', 'status', 'qualified_at']);
        $b = ['qualified' => 0, 'pending' => 0, 'held' => 0, 'rejected' => 0];
        foreach ($rows as $e) {
            $b[self::bucket($e)]++;
        }
        $rewardBase = fn () => ReferralReward::where('user_id', $u->id)->whereIn('side', ['inviter', 'ambassador', 'milestone', 'squad']);
        $bac = (float) $rewardBase()->where('kind', 'bac')->where('status', 'credited')->sum('amount');
        $xp = (int) $rewardBase()->where('kind', 'xp')->where('status', 'credited')->sum('amount');
        $pendingBac = (float) $rewardBase()->where('kind', 'bac')->whereIn('status', ['pending', 'ready', 'held'])->sum('amount');
        $commission = (float) ReferralHistory::where('referrer_id', $u->id)->sum('commission_amount');
        $clicks = (int) DB::table('referral_clicks')->where('referrer_id', $u->id)->count();

        return [
            'totalInvites' => $rows->count(),
            'qualified' => $b['qualified'],
            'pending' => $b['pending'],
            'held' => $b['held'],
            'rejected' => $b['rejected'],
            'clicks' => $clicks,
            'earnings' => ['bac' => round($bac + $commission, 2), 'rewardBac' => round($bac, 2), 'commissionBac' => round($commission, 2), 'xp' => $xp, 'pendingBac' => round($pendingBac, 2)],
            'readyToClaim' => ReferralReward::where('user_id', $u->id)->where('status', 'ready')->count(),
        ];
    }

    /** One journey as the inviter (or the invitee, $asInvitee) sees it. */
    public static function journey(ReferralEvent $e, int $viewerId, bool $withLogs = false): array
    {
        $friendId = $viewerId === (int) $e->referrer_id ? $e->referred_user_id : $e->referrer_id;
        $friend = User::find($friendId, ['id', 'username', 'avatar', 'created_at']);
        $rewards = ReferralReward::where('event_id', $e->id)->where('user_id', $viewerId)->orderBy('id')->get()->map(fn ($r) => self::reward($r))->values();
        $order = array_flip(Referral::STAGES);
        $at = ['registered' => $e->created_at, 'verified' => $e->verified_at, 'qualified' => $e->qualified_at, 'review' => $e->reviewed_at ?? ($e->stage === 'review' || $e->stage === 'credited' ? $e->qualified_at : null), 'credited' => $e->credited_at];
        $cur = $order[$e->stage] ?? 0;
        $steps = [];
        foreach (Referral::STAGES as $i => $s) {
            $steps[] = ['key' => $s, 'done' => $i < $cur || ($i === $cur && ($s === 'registered' || $e->status === 'credited' || $s !== 'review')), 'current' => $i === $cur, 'at' => $at[$s]?->toIso8601String()];
        }
        $appeal = ReferralAppeal::where('event_id', $e->id)->where('user_id', $viewerId)->orderByDesc('id')->first();
        $window = (int) Referral::cfg('appeal_window_days', 14);
        $decidedAt = $e->reviewed_at ?? $e->updated_at;
        $canAppeal = Referral::on('appeals_enabled') && in_array($e->status, ['rejected', 'reversed', 'held', 'expired'], true)
            && (! $appeal || $appeal->status !== 'open') && (! $appeal || $appeal->status !== 'rejected')
            && $decidedAt && $decidedAt->gte(now()->subDays($window));

        $out = [
            'id' => (string) $e->id,
            'role' => $viewerId === (int) $e->referrer_id ? 'inviter' : 'invitee',
            'friend' => $friend ? ['id' => (string) $friend->id, 'username' => $friend->username, 'avatar' => $friend->avatar ?: ''] : null,
            'username' => $friend?->username,
            'joinedAt' => $e->created_at?->toIso8601String(),
            'stage' => $e->stage,
            'status' => $e->status,
            'bucket' => self::bucket($e),
            'reason' => $e->status_reason,
            'source' => $e->source,
            'code' => $e->code_used,
            'matchesCompleted' => (int) $e->matches_completed,
            'matchesRequired' => (int) $e->matches_required,
            'expiresAt' => $e->status === 'pending' && $e->stage !== 'review' ? $e->expires_at?->toIso8601String() : null,
            'steps' => $steps,
            'rewards' => $rewards,
            'appeal' => $appeal ? ['id' => (string) $appeal->id, 'status' => $appeal->status, 'resolution' => $appeal->resolution, 'createdAt' => $appeal->created_at?->toIso8601String()] : null,
            'canAppeal' => $canAppeal,
            'legacy' => (bool) $e->legacy,
        ];
        if ($withLogs) {
            $out['history'] = ReferralEventLog::where('event_id', $e->id)->orderBy('id')->get()->map(fn ($l) => [
                'stage' => $l->to_stage, 'status' => $l->to_status, 'reason' => $l->reason, 'at' => $l->created_at?->toIso8601String(),
            ])->values();
        }

        return $out;
    }

    public static function reward(\App\Models\ReferralReward $r): array
    {
        return [
            'id' => (string) $r->id,
            'eventId' => $r->event_id ? (string) $r->event_id : null,
            'side' => $r->side,
            'type' => $r->kind,
            'amount' => (float) $r->amount,
            'label' => ReferralRewardTypes::label($r->kind, (float) $r->amount, $r->ref),
            'status' => $r->status,
            'reason' => $r->status_reason,
            'claimMethod' => $r->claim_method,
            'holdUntil' => $r->hold_until?->toIso8601String(),
            'expiresAt' => $r->expires_at?->toIso8601String(),
            'creditedAt' => $r->credited_at?->toIso8601String(),
            'reversedAt' => $r->reversed_at?->toIso8601String(),
            'milestone' => $r->milestone_key,
            'canClaim' => $r->status === 'ready' && (! $r->expires_at || $r->expires_at->isFuture()),
            'createdAt' => $r->created_at?->toIso8601String(),
        ];
    }

    /** Leaderboard of qualified referrals. */
    public static function leaderboard(string $period, ?int $viewerId = null, ?int $campaignId = null, ?int $size = null): array
    {
        $size = $size ?: (int) Referral::cfg('leaderboard_size', 50);
        $from = Referral::periodStart($period);
        $q = ReferralEvent::query()->whereNotNull('qualified_at')->whereIn('status', ['pending', 'credited'])->whereIn('stage', ['review', 'credited'])
            ->when($from, fn ($w) => $w->where('qualified_at', '>=', $from))
            ->when($campaignId, fn ($w) => $w->where('campaign_id', $campaignId));
        $agg = (clone $q)->groupBy('referrer_id')->selectRaw('referrer_id, COUNT(*) as qualified, MAX(qualified_at) as last_at')
            ->orderByDesc('qualified')->orderBy('last_at')->limit($size)->get();
        $users = User::whereIn('id', $agg->pluck('referrer_id'))->get(['id', 'username', 'avatar'])->keyBy('id');
        $rows = [];
        foreach ($agg as $i => $a) {
            $u = $users->get($a->referrer_id);
            $rows[] = ['position' => $i + 1, 'userId' => (string) $a->referrer_id, 'username' => $u?->username ?? '—', 'avatar' => $u?->avatar ?: '',
                'qualified' => (int) $a->qualified, 'isMe' => $viewerId && (int) $a->referrer_id === $viewerId];
        }
        $me = null;
        if ($viewerId) {
            $mine = (clone $q)->where('referrer_id', $viewerId)->count();
            $above = $mine > 0 ? (clone $q)->groupBy('referrer_id')->selectRaw('referrer_id, COUNT(*) as n')->havingRaw('COUNT(*) > ?', [$mine])->get()->count() : null;
            $me = ['qualified' => $mine, 'position' => $mine > 0 ? $above + 1 : null];
        }
        $resetsAt = match ($period) {
            'daily' => now(Referral::tz())->addDay()->startOfDay(),
            'weekly' => now(Referral::tz())->addWeek()->startOfWeek(),
            'monthly' => now(Referral::tz())->addMonth()->startOfMonth(),
            default => null,
        };

        return ['period' => $period, 'rows' => $rows, 'me' => $me, 'resetsAt' => $resetsAt?->toIso8601String(), 'timezone' => Referral::tz()];
    }

    /**
     * Admin analytics with filters: from/to (Y-m-d), campaignId, gameId, userId (referrer).
     */
    public static function analytics(array $f): array
    {
        $from = ! empty($f['from']) ? Carbon::parse($f['from'], Referral::tz())->startOfDay()->utc() : now(Referral::tz())->subDays(29)->startOfDay()->utc();
        $to = ! empty($f['to']) ? Carbon::parse($f['to'], Referral::tz())->endOfDay()->utc() : now();
        $ev = fn () => ReferralEvent::query()->whereBetween('created_at', [$from, $to])
            ->when(! empty($f['campaignId']), fn ($q) => $q->where('campaign_id', (int) $f['campaignId']))
            ->when(! empty($f['userId']), fn ($q) => $q->where('referrer_id', (int) $f['userId']))
            ->when(! empty($f['ambassadorId']), fn ($q) => $q->where('ambassador_id', (int) $f['ambassadorId']))
            ->when(! empty($f['gameId']), fn ($q) => $q->whereExists(fn ($s) => $s->from('match_participants as p')->join('matches as m', 'm.id', '=', 'p.match_id')
                ->whereColumn('p.user_id', 'referral_events.referred_user_id')->where('m.game_id', (int) $f['gameId'])));
        $dayFrom = $from->copy()->timezone(Referral::tz())->toDateString();
        $dayTo = $to->copy()->timezone(Referral::tz())->toDateString();
        $clicks = DB::table('referral_clicks')->whereBetween('day', [$dayFrom, $dayTo])
            ->when(! empty($f['campaignId']), fn ($q) => $q->where('campaign_id', (int) $f['campaignId']))
            ->when(! empty($f['userId']), fn ($q) => $q->where('referrer_id', (int) $f['userId']))
            ->when(! empty($f['ambassadorId']), fn ($q) => $q->where('ambassador_id', (int) $f['ambassadorId']))
            ->count();
        $registrations = $ev()->count();
        $verified = $ev()->whereNotNull('verified_at')->count();
        $qualified = $ev()->whereNotNull('qualified_at')->whereIn('status', ['pending', 'credited'])->count();
        $byStatus = $ev()->groupBy('status')->selectRaw('status, COUNT(*) as n')->pluck('n', 'status')->all();
        $eventIds = fn () => $ev()->select('id');

        $rw = fn () => ReferralReward::query()->where(fn ($q) => $q->whereIn('event_id', $eventIds())
            ->orWhere(fn ($m) => $m->whereNull('event_id')->whereBetween('created_at', [$from, $to])->when(! empty($f['userId']), fn ($x) => $x->where('user_id', (int) $f['userId']))
                ->when(! empty($f['campaignId']) || ! empty($f['gameId']) || ! empty($f['ambassadorId']), fn ($x) => $x->whereRaw('1 = 0'))));
        $rewardStatus = $rw()->groupBy('status')->selectRaw('status, COUNT(*) as n, SUM(CASE WHEN kind = ? THEN amount ELSE 0 END) as bac', ['bac'])->get()
            ->mapWithKeys(fn ($r) => [$r->status => ['count' => (int) $r->n, 'bac' => round((float) $r->bac, 2)]])->all();
        $cost = $rw()->where('status', 'credited')->groupBy('kind')->selectRaw('kind, SUM(amount) as total, COUNT(*) as n')->get()
            ->mapWithKeys(fn ($r) => [$r->kind => ['total' => round((float) $r->total, 2), 'count' => (int) $r->n]])->all();
        $commission = (float) ReferralHistory::whereBetween('created_at', [$from, $to])
            ->when(! empty($f['userId']), fn ($q) => $q->where('referrer_id', (int) $f['userId']))->sum('commission_amount');

        // daily series
        $days = [];
        for ($d = $from->copy()->timezone(Referral::tz())->startOfDay(); $d->lte($to->copy()->timezone(Referral::tz())) && count($days) < 400; $d->addDay()) {
            $days[$d->toDateString()] = ['date' => $d->toDateString(), 'clicks' => 0, 'registrations' => 0, 'qualified' => 0, 'bacCredited' => 0.0];
        }
        foreach ($ev()->get(['created_at', 'qualified_at', 'status']) as $e) {
            $k = $e->created_at->copy()->timezone(Referral::tz())->toDateString();
            if (isset($days[$k])) {
                $days[$k]['registrations']++;
            }
            if ($e->qualified_at && in_array($e->status, ['pending', 'credited'], true)) {
                $k2 = $e->qualified_at->copy()->timezone(Referral::tz())->toDateString();
                if (isset($days[$k2])) {
                    $days[$k2]['qualified']++;
                }
            }
        }
        foreach (DB::table('referral_clicks')->whereBetween('day', [$dayFrom, $dayTo])
            ->when(! empty($f['campaignId']), fn ($q) => $q->where('campaign_id', (int) $f['campaignId']))
            ->when(! empty($f['userId']), fn ($q) => $q->where('referrer_id', (int) $f['userId']))
            ->when(! empty($f['ambassadorId']), fn ($q) => $q->where('ambassador_id', (int) $f['ambassadorId']))
            ->groupBy('day')->selectRaw('day, COUNT(*) as n')->get() as $c) {
            $k = substr((string) $c->day, 0, 10);
            if (isset($days[$k])) {
                $days[$k]['clicks'] = (int) $c->n;
            }
        }
        foreach ($rw()->where('status', 'credited')->where('kind', 'bac')->get(['credited_at', 'amount']) as $r) {
            $k = $r->credited_at?->copy()->timezone(Referral::tz())->toDateString();
            if ($k && isset($days[$k])) {
                $days[$k]['bacCredited'] = round($days[$k]['bacCredited'] + (float) $r->amount, 2);
            }
        }

        $budget = (float) Referral::cfg('total_budget_bac', 0);
        $spentAll = (float) ReferralReward::where('kind', 'bac')->where('status', 'credited')->sum('amount');

        return [
            'range' => ['from' => $from->toIso8601String(), 'to' => $to->toIso8601String(), 'timezone' => Referral::tz()],
            'clicks' => $clicks,
            'registrations' => $registrations,
            'verified' => $verified,
            'qualified' => $qualified,
            'conversion' => [
                'clickToRegistration' => $clicks > 0 ? round($registrations / $clicks * 100, 1) : null,
                'registrationToQualified' => $registrations > 0 ? round($qualified / $registrations * 100, 1) : null,
            ],
            'journeys' => [
                'pending' => (int) ($byStatus['pending'] ?? 0), 'held' => (int) ($byStatus['held'] ?? 0), 'credited' => (int) ($byStatus['credited'] ?? 0),
                'rejected' => (int) ($byStatus['rejected'] ?? 0), 'reversed' => (int) ($byStatus['reversed'] ?? 0), 'expired' => (int) ($byStatus['expired'] ?? 0),
            ],
            'rewards' => $rewardStatus,
            'cost' => $cost,
            'commissionBac' => round($commission, 2),
            'budget' => ['total' => $budget, 'spent' => round($spentAll, 2), 'remaining' => $budget > 0 ? round(max(0, $budget - $spentAll), 2) : null],
            'openReview' => [
                'heldJourneys' => ReferralEvent::where('status', 'held')->count(),
                'heldRewards' => ReferralReward::where('status', 'held')->count(),
                'openFlags' => \App\Models\ReferralRiskFlag::where('status', 'open')->count(),
                'openAppeals' => ReferralAppeal::where('status', 'open')->count(),
                'pendingCodes' => \App\Models\ReferralCode::where('status', 'pending')->count(),
                'pendingApplications' => \App\Models\AmbassadorApplication::where('status', 'pending')->count(),
                'pendingChanges' => \App\Models\ReferralChangeRequest::where('status', 'pending')->count(),
            ],
            'series' => array_values($days),
        ];
    }
}
