<?php

namespace App\Http\Controllers\Api\M10;

use App\Http\Controllers\Controller;
use App\Models\Ambassador;
use App\Models\AmbassadorApplication;
use App\Models\ReferralAppeal;
use App\Models\ReferralCampaign;
use App\Models\ReferralCode;
use App\Models\ReferralEvent;
use App\Models\ReferralHistory;
use App\Models\ReferralReward;
use App\Models\User;
use App\Support\Audit;
use App\Support\M10\Referral;
use App\Support\M10\ReferralEngine;
use App\Support\M10\ReferralRewardTypes;
use App\Support\M10\ReferralStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Module 10 — player referral API (/api/v2/referral/*) + the legacy wallet/engagement referral endpoints it now serves. */
class ReferralController extends Controller
{
    private function user(Request $request): User
    {
        return $request->attributes->get('authUser');
    }

    private function off(string $what = 'Referral program'): JsonResponse
    {
        return response()->json(['status' => false, 'message' => "{$what} is currently disabled"], 403);
    }

    private function fail(string $msg, int $code = 422, array $errors = []): JsonResponse
    {
        return response()->json(['status' => false, 'message' => $msg] + ($errors ? ['errors' => $errors] : []), $code);
    }

    /** Public config used by the referral page + admin live preview. */
    public static function publicConfig(): array
    {
        $c = Referral::cfg();
        $types = ReferralRewardTypes::availability();
        $preview = function ($list) use ($types) {
            return array_values(array_map(fn ($r) => $r + ['label' => ReferralRewardTypes::label($r['type'], $r['amount'], $r['ref']), 'available' => $types[$r['type']]['available'] ?? false],
                ReferralRewardTypes::normalise($list)[0]));
        };

        return [
            'enabled' => Referral::on(),
            'features' => [
                'codes' => (bool) $c['codes_enabled'], 'rewards' => (bool) $c['rewards_enabled'], 'milestones' => (bool) $c['milestones_enabled'],
                'leaderboard' => (bool) $c['leaderboard_enabled'], 'ambassador' => (bool) $c['ambassador_enabled'], 'campaigns' => (bool) $c['campaigns_enabled'],
                'appeals' => (bool) $c['appeals_enabled'], 'deepLinks' => (bool) $c['deep_links_enabled'], 'squadChallenge' => (bool) $c['squad_challenge_enabled'],
                'commission' => (bool) $c['commission_enabled'], 'customCodes' => (bool) $c['custom_codes_enabled'],
            ],
            'rules' => [
                'qualifyMatches' => (int) $c['qualify_matches'], 'minAccountAgeHours' => (int) $c['min_account_age_hours'],
                'requireEmail' => (bool) $c['require_email_verified'], 'uidRequirement' => $c['uid_requirement'], 'requirePhone' => (bool) $c['require_phone_verified'],
                'holdHours' => (int) $c['hold_hours'], 'claimMethod' => $c['claim_method'], 'attributionDays' => (int) $c['attribution_days'],
                'linkExpiryDays' => (int) $c['link_expiry_days'], 'commissionRate' => (float) $c['commission_rate'], 'lateApplyHours' => (int) $c['late_apply_hours'],
                'appealWindowDays' => (int) $c['appeal_window_days'], 'customCodeMin' => (int) $c['custom_code_min_length'], 'customCodeMax' => (int) $c['custom_code_max_length'],
                'ambassadorMinAudience' => (int) $c['ambassador_min_audience'],
            ],
            'rewards' => ['inviter' => $preview($c['inviter_rewards']), 'invitee' => $preview($c['invitee_rewards']), 'squad' => $preview($c['squad_challenge_rewards'])],
            'leaderboardPeriods' => array_values(array_intersect(['daily', 'weekly', 'monthly', 'all'], (array) $c['leaderboard_periods'])),
            'appearance' => [
                'pageTitle' => $c['page_title'], 'pageLead' => $c['page_lead'], 'bannerText' => $c['banner_text'], 'bannerLink' => $c['banner_link'],
                'cardTitle' => $c['invite_card_title'], 'cardSubtitle' => $c['invite_card_subtitle'], 'shareText' => $c['share_text'],
                'actionLabel' => $c['action_label'], 'steps' => array_values((array) $c['how_steps']), 'faq' => array_values((array) $c['faq']),
            ],
        ];
    }

    // GET /v2/referral/config (public)
    public function config(): JsonResponse
    {
        return response()->json(['status' => true, 'data' => self::publicConfig()]);
    }

    // GET /v2/referral/resolve/{code} (public — sign-up auto-fill validation)
    public function resolve(string $code): JsonResponse
    {
        if (! Referral::on('codes_enabled')) {
            return response()->json(['status' => true, 'data' => ['valid' => false]]);
        }
        $r = Referral::resolve($code);
        if (! $r) {
            return response()->json(['status' => true, 'data' => ['valid' => false]]);
        }
        $campaign = Referral::campaignFor($r['user'], null, $r['campaign_id']);

        return response()->json(['status' => true, 'data' => [
            'valid' => true, 'code' => $r['code'], 'kind' => $r['kind'],
            'inviter' => ['username' => $r['user']->username, 'avatar' => $r['user']->avatar ?: ''],
            'campaign' => $campaign && $campaign->visibility === 'public' ? ['name' => $campaign->name, 'banner' => $campaign->banner_text] : null,
            'rewards' => self::publicConfig()['rewards']['invitee'],
        ]]);
    }

    // POST /v2/referral/click (public, throttled)
    public function click(Request $request): JsonResponse
    {
        $code = (string) $request->input('code', '');
        $target = (string) $request->input('target', '');
        if ($target !== '' && ! preg_match('#^(match|squad|game)(/\d{1,12})?$#', $target)) {
            $target = '';
        }
        $c = Referral::click($request, $code, $target ?: null);

        return response()->json(['status' => true, 'data' => ['recorded' => (bool) $c]]);
    }

    // GET /v2/referral/me
    public function me(Request $request): JsonResponse
    {
        $u = $this->user($request);
        $code = Referral::ensureCode($u);
        $extra = ReferralCode::where('user_id', $u->id)->orderByDesc('id')->get()->map(fn ($c) => [
            'id' => (string) $c->id, 'code' => $c->code, 'kind' => $c->kind, 'status' => $c->status, 'reason' => $c->review_reason,
            'expiresAt' => $c->expires_at?->toIso8601String(),
        ])->values();
        $asInvitee = ReferralEvent::where('referred_user_id', $u->id)->first();
        if ($asInvitee && $asInvitee->status === 'pending' && (! $asInvitee->next_check_at || $asInvitee->next_check_at->isPast())) {
            $asInvitee = ReferralEngine::evaluate((int) $asInvitee->id) ?? $asInvitee; // keep the invitee's own journey fresh
        }
        $inviter = $u->referred_by ? User::find($u->referred_by, ['id', 'username', 'avatar']) : null;
        $hours = (int) Referral::cfg('late_apply_hours', 72);
        $lateUntil = $u->created_at ? $u->created_at->copy()->addHours($hours) : null;
        $amb = Ambassador::where('user_id', $u->id)->first();
        $campaign = $asInvitee?->campaign_id ? ReferralCampaign::find($asInvitee->campaign_id) : null;
        $activeCampaigns = Referral::on('campaigns_enabled') ? ReferralCampaign::where('status', 'active')->where('visibility', 'public')
            ->where(fn ($w) => $w->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderByDesc('priority')->limit(3)->get()->map(fn ($c) => ['id' => (string) $c->id, 'name' => $c->name, 'description' => $c->description,
                'banner' => $c->banner_text, 'endsAt' => $c->ends_at?->toIso8601String()])->values() : [];

        return response()->json(['status' => true, 'data' => [
            'username' => $u->username,
            'code' => $code,
            'codes' => $extra,
            'shareCode' => $amb && $amb->status === 'active' ? $amb->code : ($extra->firstWhere(fn ($c) => $c['status'] === 'active' && $c['kind'] === 'custom')['code'] ?? $code),
            'stats' => ReferralStats::dashboard($u),
            'milestones' => ReferralEngine::milestonesFor($u),
            'invitedBy' => $inviter ? [
                'username' => $inviter->username, 'avatar' => $inviter->avatar ?: '',
                'journey' => $asInvitee ? ReferralStats::journey($asInvitee, (int) $u->id) : null,
                'campaign' => $campaign?->name,
            ] : null,
            'lateApply' => [
                'allowed' => ! $u->referred_by && $hours > 0 && $lateUntil && $lateUntil->isFuture(),
                'until' => $lateUntil?->toIso8601String(),
            ],
            'ambassador' => $amb ? ['status' => $amb->status, 'code' => $amb->code] : null,
            'campaigns' => $activeCampaigns,
            'config' => self::publicConfig(),
        ]]);
    }

    // GET /v2/referral/invites?bucket=&page=&perPage=
    public function invites(Request $request): JsonResponse
    {
        $u = $this->user($request);
        $per = max(1, min(50, (int) $request->query('perPage', 20)));
        $page = max(1, (int) $request->query('page', 1));
        $q = ReferralEvent::where('referrer_id', $u->id);
        switch ((string) $request->query('bucket', '')) {
            case 'qualified':
                $q->whereNotNull('qualified_at')->whereIn('status', ['pending', 'credited'])->whereIn('stage', ['review', 'credited']);
                break;
            case 'pending':
                $q->where('status', 'pending')->where(fn ($w) => $w->whereNull('qualified_at')->orWhereNotIn('stage', ['review', 'credited']));
                break;
            case 'held':
                $q->where('status', 'held');
                break;
            case 'rejected':
                $q->whereIn('status', ['rejected', 'reversed', 'expired']);
                break;
        }
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('id')->skip(($page - 1) * $per)->limit($per)->get()->map(fn ($e) => ReferralStats::journey($e, (int) $u->id))->values();

        return response()->json(['status' => true, 'data' => ['results' => $rows, 'total' => $total, 'page' => $page, 'perPage' => $per]]);
    }

    // GET /v2/referral/invites/{id}
    public function invite(Request $request, string $id): JsonResponse
    {
        $u = $this->user($request);
        $e = ReferralEvent::whereKey((int) $id)->where(fn ($q) => $q->where('referrer_id', $u->id)->orWhere('referred_user_id', $u->id))->first();
        if (! $e) {
            return $this->fail('Referral not found', 404);
        }

        return response()->json(['status' => true, 'data' => ReferralStats::journey($e, (int) $u->id, true)]);
    }

    // GET /v2/referral/rewards?page=&status=
    public function rewards(Request $request): JsonResponse
    {
        $u = $this->user($request);
        $per = max(1, min(50, (int) $request->query('perPage', 20)));
        $page = max(1, (int) $request->query('page', 1));
        $q = ReferralReward::where('user_id', $u->id)->when($request->query('status'), fn ($w, $s) => $w->where('status', $s));
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('id')->skip(($page - 1) * $per)->limit($per)->get()->map(fn ($r) => ReferralStats::reward($r))->values();
        $commission = ReferralHistory::where('referrer_id', $u->id)->orderByDesc('id')->limit(10)->get()->map(fn ($h) => [
            'id' => 'c'.$h->id, 'amount' => (float) $h->commission_amount, 'depositAmount' => (float) $h->deposit_amount, 'rate' => (float) $h->commission_rate,
            'friend' => User::whereKey($h->referred_user_id)->value('username'), 'createdAt' => $h->created_at?->toIso8601String(),
        ])->values();

        return response()->json(['status' => true, 'data' => ['results' => $rows, 'total' => $total, 'page' => $page, 'commissions' => $commission]]);
    }

    // POST /v2/referral/rewards/{id}/claim
    public function claimReward(Request $request, string $id): JsonResponse
    {
        if (! Referral::on('rewards_enabled')) {
            return $this->off('Referral rewards');
        }
        $u = $this->user($request);
        [$code, $msg] = ReferralEngine::claim((int) $id, (int) $u->id);
        $r = ReferralReward::find((int) $id);

        return response()->json(['status' => $code === 200, 'message' => $msg, 'data' => $r && (int) $r->user_id === (int) $u->id ? [
            'reward' => ReferralStats::reward($r), 'balance' => (float) User::whereKey($u->id)->value('balance'),
        ] : null], $code);
    }

    // POST /v2/referral/milestones/{key}/claim  (also served on the legacy /v2/engagement/referral/claim/{key})
    public function claimMilestone(Request $request, string $key): JsonResponse
    {
        $u = $this->user($request);
        [$code, $msg, $balance] = ReferralEngine::claimMilestone((int) $u->id, $key);
        if ($code !== 200) {
            return response()->json(['status' => false, 'message' => $msg], $code);
        }

        return response()->json(['status' => true, 'message' => $msg, 'data' => ['balanceAfter' => $balance, 'milestones' => ReferralEngine::milestonesFor($u->fresh())]]);
    }

    // GET /v2/referral/leaderboard?period=
    public function leaderboard(Request $request): JsonResponse
    {
        if (! Referral::on('leaderboard_enabled')) {
            return $this->off('Referral leaderboard');
        }
        $periods = array_values(array_intersect(['daily', 'weekly', 'monthly', 'all'], (array) Referral::cfg('leaderboard_periods', [])));
        $period = (string) $request->query('period', $periods[0] ?? 'all');
        if (! in_array($period, $periods, true)) {
            return $this->fail('Unknown leaderboard period', 422, ['period' => 'Use one of: '.implode(', ', $periods)]);
        }
        $u = $request->attributes->get('authUser');

        return response()->json(['status' => true, 'data' => ReferralStats::leaderboard($period, $u ? (int) $u->id : null) + ['periods' => $periods]]);
    }

    // POST /v2/referral/apply-code {code}
    public function applyCode(Request $request): JsonResponse
    {
        if (! Referral::on('codes_enabled')) {
            return $this->off('Referral codes');
        }
        $code = trim((string) $request->input('code', ''));
        if ($code === '') {
            return $this->fail('Enter a referral code', 422, ['code' => 'Required']);
        }
        [$ok, $msg, $status] = Referral::applyLate($this->user($request), $code, $request);

        return response()->json(['status' => $ok, 'message' => $msg], $status);
    }

    // POST /v2/referral/custom-code {code}
    public function requestCustomCode(Request $request): JsonResponse
    {
        if (! Referral::on('codes_enabled') || ! Referral::on('custom_codes_enabled')) {
            return $this->off('Custom codes');
        }
        $u = $this->user($request);
        $code = strtoupper(trim((string) $request->input('code', '')));
        $min = (int) Referral::cfg('custom_code_min_length', 4);
        $max = (int) Referral::cfg('custom_code_max_length', 16);
        if (! preg_match('/^[A-Z0-9]+$/', $code)) {
            return $this->fail('Use letters and digits only', 422, ['code' => 'Letters and digits only']);
        }
        if (strlen($code) < $min || strlen($code) > $max) {
            return $this->fail("Code must be {$min}–{$max} characters", 422, ['code' => "{$min}–{$max} characters"]);
        }
        foreach ((array) Referral::cfg('blocked_words', []) as $w) {
            if ($w !== '' && str_contains(strtolower($code), strtolower((string) $w))) {
                return $this->fail('This code contains a reserved word', 422, ['code' => 'Reserved word']);
            }
        }
        if (ReferralCode::where('user_id', $u->id)->where('kind', 'custom')->where('status', 'pending')->exists()) {
            return $this->fail('You already have a code waiting for review', 409);
        }
        if (Referral::codeTaken($code, (int) $u->id) || User::whereRaw('LOWER(username) = ?', [strtolower($code)])->where('id', '!=', $u->id)->exists()) {
            return $this->fail('This code is already taken', 409, ['code' => 'Taken']);
        }
        $auto = ! Referral::cfg('custom_code_requires_approval', true);
        $row = DB::transaction(function () use ($u, $code, $auto) {
            if ($auto) {
                ReferralCode::where('user_id', $u->id)->where('kind', 'custom')->where('status', 'active')->update(['status' => 'disabled']);
            }

            return ReferralCode::create(['user_id' => $u->id, 'code' => $code, 'code_lc' => strtolower($code), 'kind' => 'custom',
                'status' => $auto ? 'active' : 'pending', 'reviewed_at' => $auto ? now() : null]);
        });
        Audit::log((int) $u->id, 'referral.custom_code_requested', 'referral_code', (string) $row->id, [], ['code' => $code, 'status' => $row->status]);

        return response()->json(['status' => true, 'message' => $auto ? 'Custom code activated' : 'Custom code submitted for review',
            'data' => ['id' => (string) $row->id, 'code' => $row->code, 'status' => $row->status]], 201);
    }

    // GET /v2/referral/ambassador
    public function ambassador(Request $request): JsonResponse
    {
        $u = $this->user($request);
        $amb = Ambassador::where('user_id', $u->id)->first();
        $app = AmbassadorApplication::where('user_id', $u->id)->orderByDesc('id')->first();
        $perf = null;
        if ($amb) {
            $a = ReferralStats::analytics(['ambassadorId' => $amb->id, 'from' => $amb->approved_at?->toDateString() ?? now()->subDays(29)->toDateString()]);
            $perf = ['clicks' => $a['clicks'], 'registrations' => $a['registrations'], 'qualified' => $a['qualified'], 'conversion' => $a['conversion'],
                'bacCredited' => $a['cost']['bac']['total'] ?? 0, 'budgetTotal' => (float) $amb->budget_total, 'budgetUsed' => (float) $amb->budget_used];
        }
        $reapplyDays = (int) Referral::cfg('ambassador_reapply_days', 30);
        $canApply = Referral::on('ambassador_enabled') && ! $amb && (! $app || $app->status === 'withdrawn'
            || ($app->status === 'rejected' && $app->reviewed_at && $app->reviewed_at->lte(now()->subDays($reapplyDays))));

        return response()->json(['status' => true, 'data' => [
            'enabled' => Referral::on('ambassador_enabled'),
            'canApply' => $canApply,
            'minAudience' => (int) Referral::cfg('ambassador_min_audience', 500),
            'application' => $app ? ['id' => (string) $app->id, 'status' => $app->status, 'channelType' => $app->channel_type, 'channelUrl' => $app->channel_url,
                'audienceSize' => (int) $app->audience_size, 'reason' => $app->review_reason, 'createdAt' => $app->created_at?->toIso8601String(),
                'reviewedAt' => $app->reviewed_at?->toIso8601String(),
                'reapplyAt' => $app->status === 'rejected' && $app->reviewed_at ? $app->reviewed_at->copy()->addDays($reapplyDays)->toIso8601String() : null] : null,
            'ambassador' => $amb ? ['status' => $amb->status, 'code' => $amb->code, 'link' => Referral::inviteLink($amb->code),
                'campaign' => $amb->campaign_id ? ReferralCampaign::whereKey($amb->campaign_id)->value('name') : null, 'performance' => $perf] : null,
        ]]);
    }

    // POST /v2/referral/ambassador/apply
    public function ambassadorApply(Request $request): JsonResponse
    {
        if (! Referral::on('ambassador_enabled')) {
            return $this->off('Ambassador program');
        }
        $u = $this->user($request);
        $types = ['youtube', 'facebook', 'tiktok', 'twitch', 'instagram', 'discord', 'other'];
        $type = strtolower((string) $request->input('channelType', ''));
        $url = trim((string) $request->input('channelUrl', ''));
        $aud = (int) $request->input('audienceSize', 0);
        $msg = trim((string) $request->input('message', ''));
        $games = array_slice(array_values(array_filter(array_map(fn ($g) => mb_substr(trim((string) $g), 0, 40), (array) $request->input('games', [])))), 0, 10);
        $errors = [];
        if (! in_array($type, $types, true)) {
            $errors['channelType'] = 'Choose a platform';
        }
        if (! filter_var($url, FILTER_VALIDATE_URL) || ! preg_match('#^https?://#i', $url) || strlen($url) > 255) {
            $errors['channelUrl'] = 'Enter a valid channel link (https://…)';
        }
        if ($aud < 0 || $aud > 1000000000) {
            $errors['audienceSize'] = 'Invalid audience size';
        }
        if (mb_strlen($msg) > 1000) {
            $errors['message'] = 'Max 1000 characters';
        }
        if ($errors) {
            return $this->fail('Please fix the highlighted fields', 422, $errors);
        }
        $res = DB::transaction(function () use ($u, $type, $url, $aud, $msg, $games) {
            User::whereKey($u->id)->lockForUpdate()->first();
            if (Ambassador::where('user_id', $u->id)->exists()) {
                return [409, 'You are already an ambassador', null];
            }
            $last = AmbassadorApplication::where('user_id', $u->id)->orderByDesc('id')->first();
            if ($last && $last->status === 'pending') {
                return [409, 'Your application is already under review', null];
            }
            $days = (int) Referral::cfg('ambassador_reapply_days', 30);
            if ($last && $last->status === 'rejected' && $last->reviewed_at && $last->reviewed_at->gt(now()->subDays($days))) {
                return [429, 'You can re-apply after '.$last->reviewed_at->copy()->addDays($days)->toDateString(), null];
            }
            $app = AmbassadorApplication::create(['user_id' => $u->id, 'channel_type' => $type, 'channel_url' => $url, 'audience_size' => $aud,
                'games' => $games, 'country' => $u->country ?: null, 'message' => $msg ?: null, 'status' => 'pending']);

            return [201, 'Application submitted', $app];
        });
        if ($res[2]) {
            Audit::log((int) $u->id, 'referral.ambassador_applied', 'ambassador_application', (string) $res[2]->id, [], ['channelType' => $type, 'audienceSize' => $aud]);
        }

        return response()->json(['status' => $res[0] === 201, 'message' => $res[1], 'data' => $res[2] ? ['id' => (string) $res[2]->id, 'status' => 'pending'] : null], $res[0]);
    }

    // GET /v2/referral/appeals
    public function appeals(Request $request): JsonResponse
    {
        $u = $this->user($request);
        $rows = ReferralAppeal::where('user_id', $u->id)->orderByDesc('id')->limit(50)->get()->map(fn ($a) => [
            'id' => (string) $a->id, 'eventId' => $a->event_id ? (string) $a->event_id : null, 'rewardId' => $a->reward_id ? (string) $a->reward_id : null,
            'message' => $a->message, 'status' => $a->status, 'resolution' => $a->resolution,
            'createdAt' => $a->created_at?->toIso8601String(), 'resolvedAt' => $a->resolved_at?->toIso8601String(),
        ])->values();

        return response()->json(['status' => true, 'data' => ['results' => $rows]]);
    }

    // POST /v2/referral/appeals {eventId?, rewardId?, message}
    public function appeal(Request $request): JsonResponse
    {
        if (! Referral::on('appeals_enabled')) {
            return $this->off('Appeals');
        }
        $u = $this->user($request);
        $msg = trim((string) $request->input('message', ''));
        if (mb_strlen($msg) < 10 || mb_strlen($msg) > 1000) {
            return $this->fail('Describe the problem in 10–1000 characters', 422, ['message' => '10–1000 characters']);
        }
        $eventId = $request->input('eventId') ? (int) $request->input('eventId') : null;
        $rewardId = $request->input('rewardId') ? (int) $request->input('rewardId') : null;
        $window = (int) Referral::cfg('appeal_window_days', 14);
        $event = null;
        $reward = null;
        if ($rewardId) {
            $reward = ReferralReward::whereKey($rewardId)->where('user_id', $u->id)->first();
            if (! $reward) {
                return $this->fail('Reward not found', 404);
            }
            if (! in_array($reward->status, ['rejected', 'reversed', 'held', 'expired'], true)) {
                return $this->fail('Only held, rejected, reversed or expired rewards can be appealed');
            }
            if ($reward->updated_at && $reward->updated_at->lt(now()->subDays($window))) {
                return $this->fail("Appeals must be sent within {$window} days");
            }
            $eventId = $reward->event_id;
        }
        if ($eventId) {
            $event = ReferralEvent::whereKey($eventId)->where(fn ($q) => $q->where('referrer_id', $u->id)->orWhere('referred_user_id', $u->id))->first();
            if (! $event) {
                return $this->fail('Referral not found', 404);
            }
            if (! $reward && ! in_array($event->status, ['rejected', 'reversed', 'held', 'expired'], true)) {
                return $this->fail('Only held, rejected, reversed or expired referrals can be appealed');
            }
            if (! $reward && ($event->reviewed_at ?? $event->updated_at)?->lt(now()->subDays($window))) {
                return $this->fail("Appeals must be sent within {$window} days");
            }
        }
        if (! $event && ! $reward) {
            return $this->fail('Choose the referral or reward to appeal', 422, ['eventId' => 'Required']);
        }
        $res = DB::transaction(function () use ($u, $eventId, $rewardId, $msg) {
            User::whereKey($u->id)->lockForUpdate()->first();
            $dupe = ReferralAppeal::where('user_id', $u->id)->where(fn ($q) => $q->when($rewardId, fn ($w) => $w->where('reward_id', $rewardId), fn ($w) => $w->where('event_id', $eventId)->whereNull('reward_id')))
                ->whereIn('status', ['open', 'rejected'])->exists();
            if ($dupe) {
                return [409, 'You already appealed this decision', null];
            }
            if (ReferralAppeal::where('user_id', $u->id)->where('status', 'open')->count() >= (int) Referral::cfg('appeal_max_open', 3)) {
                return [429, 'Too many open appeals — wait for a reply first', null];
            }

            return [201, 'Appeal sent — our team will review it', ReferralAppeal::create(['user_id' => $u->id, 'event_id' => $eventId, 'reward_id' => $rewardId, 'message' => $msg, 'status' => 'open'])];
        });
        if ($res[2]) {
            Audit::log((int) $u->id, 'referral.appeal_opened', 'referral_appeal', (string) $res[2]->id, [], ['eventId' => $eventId, 'rewardId' => $rewardId]);
        }

        return response()->json(['status' => $res[0] === 201, 'message' => $res[1], 'data' => $res[2] ? ['id' => (string) $res[2]->id] : null], $res[0]);
    }

    // ------------------------------------------------------------------ legacy contract (wallet routes delegate here)

    /** GET /v2/users/referral-stats — Node/APK contract kept; numbers now come from the referral system. */
    public function legacyStats(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $count = User::where('referred_by', $user->id)->count();
        $commission = (float) ReferralHistory::where('referrer_id', $user->id)->sum('commission_amount');
        $d = ReferralStats::dashboard($user);
        $earned = round($commission + $d['earnings']['rewardBac'], 2);

        return response()->json(['status' => true, 'data' => [
            'totalReferrals' => $count,
            'totalEarned' => $earned,
            'referralCode' => Referral::ensureCode($user),
            // 0 while deposit commission is switched off (Settings Hub referral.commission_enabled, default off)
            'commissionRate' => Referral::on('commission_enabled') ? (float) Referral::cfg('commission_rate', 10) : 0.0,
            'network' => $count,
            'active' => $d['qualified'],
            'activeReferrals' => User::where('referred_by', $user->id)->where('status', true)->count(),
            'totalEarnings' => $earned,
            'paidEarnings' => (float) ReferralHistory::where('referrer_id', $user->id)->where('status', 'paid')->sum('commission_amount') + $d['earnings']['rewardBac'],
            'referralMilestones' => ReferralEngine::milestonesFor($user),
            // M10 additions
            'qualifiedReferrals' => $d['qualified'],
            'pendingReferrals' => $d['pending'],
            'heldReferrals' => $d['held'],
            'rejectedReferrals' => $d['rejected'],
            'rewardEarnings' => $d['earnings'],
        ]]);
    }

    /** GET /v2/users/referral-settings */
    public function legacySettings(): JsonResponse
    {
        return response()->json(['status' => true, 'data' => [
            'commissionRate' => Referral::on('commission_enabled') ? (float) Referral::cfg('commission_rate', 10) : 0.0,
            'commissionEnabled' => Referral::on('commission_enabled'),
            'enabled' => Referral::on(),
            'qualifyMatches' => (int) Referral::cfg('qualify_matches', 3),
        ]]);
    }
}
