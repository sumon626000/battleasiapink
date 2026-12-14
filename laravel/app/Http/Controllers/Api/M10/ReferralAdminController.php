<?php

namespace App\Http\Controllers\Api\M10;

use App\Http\Controllers\Controller;
use App\Models\Ambassador;
use App\Models\AmbassadorApplication;
use App\Models\ReferralAppeal;
use App\Models\ReferralCampaign;
use App\Models\ReferralChangeRequest;
use App\Models\ReferralCode;
use App\Models\ReferralEvent;
use App\Models\ReferralEventLog;
use App\Models\ReferralReward;
use App\Models\ReferralRiskFlag;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\Events;
use App\Support\M10\Referral;
use App\Support\M10\ReferralEngine;
use App\Support\M10\ReferralRewardTypes;
use App\Support\M10\ReferralRisk;
use App\Support\M10\ReferralStats;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Module 10.1 — Referral Management Center (admin, /api/v3/referral/*).
 * Permissions: referral.view (read), referral.manage (settings, campaigns, ambassadors, codes),
 * referral.review (hold/approve/reject/reverse, risk flags, appeals), referral.finance (second approvals, budgets).
 */
class ReferralAdminController extends Controller
{
    private function actor(Request $r): int
    {
        return (int) AdminAccess::actorId($r);
    }

    private function fail(string $msg, int $code = 422, array $errors = []): JsonResponse
    {
        return response()->json(['status' => false, 'message' => $msg] + ($errors ? ['errors' => $errors] : []), $code);
    }

    private function ok(mixed $data, ?string $message = null, int $code = 200): JsonResponse
    {
        return response()->json(['status' => $code < 300, 'data' => $data] + ($message ? ['message' => $message] : []), $code);
    }

    private function reason(Request $r, int $min = 3): ?string
    {
        $reason = trim((string) $r->input('reason', ''));

        return mb_strlen($reason) >= $min && mb_strlen($reason) <= 500 ? $reason : null;
    }

    private function userBrief(?int $id): ?array
    {
        if (! $id) {
            return null;
        }
        $u = User::find($id, ['id', 'username', 'email', 'avatar', 'status', 'created_at']);

        return $u ? ['id' => (string) $u->id, 'username' => $u->username, 'email' => $u->email, 'status' => (bool) $u->status] : ['id' => (string) $id, 'username' => '(deleted)'];
    }

    // ================================================================== overview / analytics

    public function overview(Request $r): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.view')) {
            return $d;
        }
        $f = $r->only(['from', 'to', 'campaignId', 'gameId', 'userId', 'ambassadorId']);
        if (! empty($f['userId']) && ! ctype_digit((string) $f['userId'])) {
            $f['userId'] = User::where('username', $f['userId'])->orWhere('email', $f['userId'])->value('id') ?: -1;
        }
        foreach (['from', 'to'] as $k) {
            if (! empty($f[$k]) && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $f[$k])) {
                return $this->fail('Dates must be YYYY-MM-DD', 422, [$k => 'YYYY-MM-DD']);
            }
        }
        $data = ReferralStats::analytics($f);
        $data['topReferrers'] = ReferralStats::leaderboard('all', null, ! empty($f['campaignId']) ? (int) $f['campaignId'] : null, 10)['rows'];
        $data['campaigns'] = ReferralCampaign::orderByDesc('id')->get(['id', 'name', 'status'])->map(fn ($c) => ['id' => (string) $c->id, 'name' => $c->name, 'status' => $c->status]);
        $data['games'] = DB::table('games')->orderBy('name')->get(['id', 'name'])->map(fn ($g) => ['id' => (string) $g->id, 'name' => $g->name]);

        return $this->ok($data);
    }

    // ================================================================== config (settings + rewards + appearance)

    public function config(Request $r): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.view')) {
            return $d;
        }

        return $this->ok([
            'values' => Settings::adminValues('referral'),
            'version' => Settings::version('referral'),
            'rewardTypes' => array_values(ReferralRewardTypes::availability()),
            'badges' => DB::table('engagement_badges')->where('active', true)->orderBy('id')->get(['id', 'title'])->map(fn ($b) => ['id' => (string) $b->id, 'title' => $b->title]),
            'public' => ReferralController::publicConfig(),
            'riskSignals' => ReferralRisk::LABELS,
            'pendingChanges' => ReferralChangeRequest::where('kind', 'reward_config')->where('status', 'pending')->count(),
        ]);
    }

    /**
     * PUT /v3/referral/config {values:{...}, reason}. Reward lists are validated (types/amounts); raising a BAC reward by
     * ≥ dual_approval_bac creates a change request that a second admin must approve.
     */
    public function updateConfig(Request $r): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.manage')) {
            return $d;
        }
        $values = (array) $r->input('values', []);
        $reason = $this->reason($r);
        if (! $reason) {
            return $this->fail('A reason (3–500 characters) is required', 422, ['reason' => 'Required']);
        }
        if (! $values) {
            return $this->fail('Nothing to save', 422);
        }
        $errors = [];
        foreach (['inviter_rewards', 'invitee_rewards', 'squad_challenge_rewards', 'ambassador_inviter_rewards'] as $k) {
            if (array_key_exists($k, $values)) {
                [$clean, $errs] = ReferralRewardTypes::normalise($values[$k]);
                if ($errs) {
                    $errors[$k] = implode('; ', $errs);
                }
                $values[$k] = $clean;
            }
        }
        if (array_key_exists('milestones', $values)) {
            $seen = [];
            foreach ((array) $values['milestones'] as $i => $m) {
                $t = (int) ($m['threshold'] ?? 0);
                if ($t < 1 || isset($seen[$t])) {
                    $errors['milestones'] = 'Each milestone needs a unique threshold ≥ 1 (row '.($i + 1).')';
                    break;
                }
                $seen[$t] = true;
                [$clean, $errs] = ReferralRewardTypes::normalise($m['rewards'] ?? []);
                if ($errs) {
                    $errors['milestones'] = 'Row '.($i + 1).': '.implode('; ', $errs);
                    break;
                }
                $values['milestones'][$i]['rewards'] = $clean;
                $values['milestones'][$i]['key'] = preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($m['key'] ?? ''))) ?: 'tier_'.$t;
            }
        }
        foreach (['faq' => ['q', 'a'], 'how_steps' => ['title', 'sub']] as $k => [$a, $b]) {
            if (array_key_exists($k, $values)) {
                foreach ((array) $values[$k] as $i => $row) {
                    if (! is_array($row) || trim((string) ($row[$a] ?? '')) === '' || mb_strlen((string) ($row[$a] ?? '')) > 300 || mb_strlen((string) ($row[$b] ?? '')) > 1000) {
                        $errors[$k] = 'Row '.($i + 1)." needs a \"{$a}\" (≤300 chars) and \"{$b}\" (≤1000 chars)";
                        break;
                    }
                }
            }
        }
        if (isset($values['banner_link']) && $values['banner_link'] !== '' && ! preg_match('#^(https://|/)#', (string) $values['banner_link'])) {
            $errors['banner_link'] = 'Use https://… or a site path starting with /';
        }
        if ($errors) {
            return $this->fail('Please fix the highlighted fields', 422, $errors);
        }

        // dual approval: BAC increase per reward ≥ threshold
        $threshold = (float) Referral::cfg('dual_approval_bac', 0);
        $increase = $this->bacIncrease($values);
        if ($threshold > 0 && $increase >= $threshold && ! $r->boolean('changeRequestApproved')) {
            [$clean, $errs] = Settings::validate('referral', $values);
            if ($errs) {
                return $this->fail('Please fix the highlighted fields', 422, $errs);
            }
            $cr = ReferralChangeRequest::create(['kind' => 'reward_config', 'entity_id' => 'referral', 'before' => array_intersect_key(Settings::module('referral'), $values),
                'after' => $values, 'amount' => $increase, 'reason' => $reason, 'status' => 'pending', 'requested_by' => $this->actor($r)]);
            Audit::log($this->actor($r), 'referral.change_requested', 'referral_change_request', (string) $cr->id, $cr->before ?? [], $values, $reason, ['increase' => $increase]);

            return $this->ok(['changeRequestId' => (string) $cr->id, 'pendingApproval' => true], "BAC rewards rise by {$increase} — a second admin must approve this change", 202);
        }
        try {
            $res = Settings::update('referral', $values, $reason, $this->actor($r), 'referral.settings_updated');
        } catch (ValidationException $e) {
            return $this->fail('Please fix the highlighted fields', 422, collect($e->errors())->map(fn ($m) => is_array($m) ? ($m[0] ?? '') : $m)->all());
        }

        return $this->ok(['version' => $res['version'], 'changed' => $res['changed'], 'values' => Settings::adminValues('referral')], 'Saved');
    }

    private function bacIncrease(array $values): float
    {
        $cur = Settings::module('referral');
        $sum = function ($list) {
            $t = 0.0;
            foreach ((array) $list as $x) {
                if (($x['type'] ?? '') === 'bac') {
                    $t += (float) ($x['amount'] ?? 0);
                }
            }

            return $t;
        };
        $max = 0.0;
        foreach (['inviter_rewards', 'invitee_rewards', 'squad_challenge_rewards', 'ambassador_inviter_rewards'] as $k) {
            if (array_key_exists($k, $values)) {
                $max = max($max, $sum($values[$k]) - $sum($cur[$k] ?? []));
            }
        }
        if (array_key_exists('milestones', $values)) {
            $old = collect((array) ($cur['milestones'] ?? []))->keyBy(fn ($m) => (int) ($m['threshold'] ?? 0));
            foreach ((array) $values['milestones'] as $m) {
                $max = max($max, $sum($m['rewards'] ?? []) - $sum($old->get((int) ($m['threshold'] ?? 0))['rewards'] ?? []));
            }
        }

        return round($max, 2);
    }

    // ================================================================== journeys (events)

    public function events(Request $r): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.view')) {
            return $d;
        }
        $per = max(1, min(100, (int) $r->query('perPage', 25)));
        $page = max(1, (int) $r->query('page', 1));
        $q = $this->eventQuery($r);
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('id')->skip(($page - 1) * $per)->limit($per)->get();
        $users = User::whereIn('id', $rows->pluck('referrer_id')->merge($rows->pluck('referred_user_id'))->unique())->get(['id', 'username', 'email'])->keyBy('id');

        return $this->ok(['results' => $rows->map(fn ($e) => $this->eventRow($e, $users))->values(), 'total' => $total, 'page' => $page, 'perPage' => $per,
            'counts' => ReferralEvent::groupBy('status')->selectRaw('status, COUNT(*) as n')->pluck('n', 'status')]);
    }

    private function eventQuery(Request $r)
    {
        $q = ReferralEvent::query();
        foreach (['status', 'stage', 'source'] as $k) {
            if ($v = $r->query($k)) {
                $q->where($k, $v);
            }
        }
        if ($c = $r->query('campaignId')) {
            $q->where('campaign_id', (int) $c);
        }
        if ($a = $r->query('ambassadorId')) {
            $q->where('ambassador_id', (int) $a);
        }
        if ($r->query('risk') === '1') {
            $q->where('risk_score', '>', 0);
        }
        if ($s = trim((string) $r->query('q', ''))) {
            $ids = User::where('username', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")->limit(200)->pluck('id');
            $q->where(fn ($w) => $w->whereIn('referrer_id', $ids)->orWhereIn('referred_user_id', $ids)->orWhere('code_used', $s)
                ->when(ctype_digit($s), fn ($x) => $x->orWhere('id', (int) $s)));
        }
        if ($from = $r->query('from')) {
            $q->where('created_at', '>=', $from);
        }
        if ($to = $r->query('to')) {
            $q->where('created_at', '<=', $to.' 23:59:59');
        }

        return $q;
    }

    private function eventRow(ReferralEvent $e, $users = null): array
    {
        $ref = $users?->get($e->referrer_id);
        $inv = $users?->get($e->referred_user_id);

        return [
            'id' => (string) $e->id,
            'referrer' => $ref ? ['id' => (string) $ref->id, 'username' => $ref->username, 'email' => $ref->email] : $this->userBrief((int) $e->referrer_id),
            'invitee' => $inv ? ['id' => (string) $inv->id, 'username' => $inv->username, 'email' => $inv->email] : $this->userBrief((int) $e->referred_user_id),
            'code' => $e->code_used, 'source' => $e->source, 'stage' => $e->stage, 'status' => $e->status, 'reason' => $e->status_reason,
            'riskScore' => (int) $e->risk_score, 'matches' => (int) $e->matches_completed, 'matchesRequired' => (int) $e->matches_required,
            'campaignId' => $e->campaign_id ? (string) $e->campaign_id : null, 'ambassadorId' => $e->ambassador_id ? (string) $e->ambassador_id : null,
            'legacy' => (bool) $e->legacy, 'isDemo' => (bool) $e->is_demo, 'deepLink' => $e->deep_link,
            'createdAt' => $e->created_at?->toIso8601String(), 'verifiedAt' => $e->verified_at?->toIso8601String(),
            'qualifiedAt' => $e->qualified_at?->toIso8601String(), 'creditedAt' => $e->credited_at?->toIso8601String(), 'expiresAt' => $e->expires_at?->toIso8601String(),
        ];
    }

    public function event(Request $r, string $id): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.view')) {
            return $d;
        }
        $e = ReferralEvent::find((int) $id);
        if (! $e) {
            return $this->fail('Referral not found', 404);
        }
        $row = $this->eventRow($e);
        $row['logs'] = ReferralEventLog::where('event_id', $e->id)->orderBy('id')->get()->map(fn ($l) => [
            'fromStage' => $l->from_stage, 'toStage' => $l->to_stage, 'fromStatus' => $l->from_status, 'toStatus' => $l->to_status,
            'reason' => $l->reason, 'actor' => $l->actor_id ? User::whereKey($l->actor_id)->value('username') : 'system', 'at' => $l->created_at?->toIso8601String(),
        ])->values();
        $row['rewards'] = ReferralReward::where('event_id', $e->id)->orderBy('id')->get()->map(fn ($x) => $this->rewardRow($x))->values();
        $row['flags'] = ReferralRiskFlag::where('event_id', $e->id)->orderBy('id')->get()->map(fn ($f) => $this->flagRow($f))->values();
        $row['appeals'] = ReferralAppeal::where('event_id', $e->id)->orderByDesc('id')->get()->map(fn ($a) => $this->appealRow($a))->values();
        $row['matchStats'] = ReferralEngine::matchStats($e);
        $u = User::find($e->referred_user_id);
        $row['verification'] = $u ? ['missing' => ReferralEngine::verificationMissing($u, Referral::cfg()), 'emailVerified' => (bool) $u->email_verified] : null;
        $row['riskPreview'] = ReferralRisk::assess($e, false);

        return $this->ok($row);
    }

    public function decideEvent(Request $r, string $id, string $action): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.review')) {
            return $d;
        }
        if (! in_array($action, ['hold', 'approve', 'reject', 'reverse', 'recheck'], true)) {
            return $this->fail('Unknown action', 404);
        }
        $reason = $action === 'recheck' ? ($this->reason($r) ?? 'Manual re-check') : $this->reason($r);
        if (! $reason) {
            return $this->fail('A reason (3–500 characters) is required', 422, ['reason' => 'Required']);
        }
        [$code, $msg, $e] = ReferralEngine::decideEvent((int) $id, $action, $this->actor($r), $reason);

        return response()->json(['status' => $code < 300, 'message' => $msg, 'data' => $e ? $this->eventRow($e) : null], $code);
    }

    // ================================================================== rewards / review queue

    private function rewardRow(ReferralReward $x): array
    {
        $dual = (float) Referral::cfg('dual_approval_bac', 0);

        return ReferralStats::reward($x) + [
            'user' => $this->userBrief((int) $x->user_id),
            'idempotencyKey' => $x->idempotency_key,
            'requiresDual' => $x->kind === 'bac' && $dual > 0 && $x->amount >= $dual,
            'firstApprovedBy' => $x->first_approved_by ? User::whereKey($x->first_approved_by)->value('username') : null,
            'reversalRequestedBy' => array_map(fn ($id) => User::whereKey($id)->value('username'), (array) ($x->meta['reversalRequestedBy'] ?? [])),
            'ledgerEntryId' => $x->ledger_entry_id ? (string) $x->ledger_entry_id : null,
            'reversalLedgerEntryId' => $x->reversal_ledger_entry_id ? (string) $x->reversal_ledger_entry_id : null,
            'shortfall' => $x->meta['reversal']['shortfall'] ?? null,
            'campaignId' => $x->campaign_id ? (string) $x->campaign_id : null,
            'ambassadorId' => $x->ambassador_id ? (string) $x->ambassador_id : null,
            'decidedBy' => $x->decided_by ? User::whereKey($x->decided_by)->value('username') : null,
            'isDemo' => (bool) $x->is_demo,
        ];
    }

    public function rewards(Request $r): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.view')) {
            return $d;
        }
        $per = max(1, min(100, (int) $r->query('perPage', 25)));
        $page = max(1, (int) $r->query('page', 1));
        $q = $this->rewardQuery($r);
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('id')->skip(($page - 1) * $per)->limit($per)->get()->map(fn ($x) => $this->rewardRow($x))->values();

        return $this->ok(['results' => $rows, 'total' => $total, 'page' => $page, 'perPage' => $per,
            'counts' => ReferralReward::groupBy('status')->selectRaw('status, COUNT(*) as n')->pluck('n', 'status')]);
    }

    private function rewardQuery(Request $r)
    {
        $q = ReferralReward::query();
        foreach (['status', 'side', 'kind'] as $k) {
            if ($v = $r->query($k)) {
                $q->where($k, $v);
            }
        }
        if ($u = trim((string) $r->query('user', ''))) {
            $ids = ctype_digit($u) ? [(int) $u] : User::where('username', 'like', "%{$u}%")->orWhere('email', 'like', "%{$u}%")->limit(200)->pluck('id')->all();
            $q->whereIn('user_id', $ids);
        }
        if ($e = $r->query('eventId')) {
            $q->where('event_id', (int) $e);
        }
        if ($c = $r->query('campaignId')) {
            $q->where('campaign_id', (int) $c);
        }
        if ($from = $r->query('from')) {
            $q->where('created_at', '>=', $from);
        }
        if ($to = $r->query('to')) {
            $q->where('created_at', '<=', $to.' 23:59:59');
        }

        return $q;
    }

    public function decideReward(Request $r, string $id, string $action): JsonResponse
    {
        if (! in_array($action, ['hold', 'approve', 'reject', 'reverse'], true)) {
            return $this->fail('Unknown action', 404);
        }
        if ($d = AdminAccess::deny($r, 'referral.review')) {
            return $d;
        }
        $reason = $this->reason($r);
        if (! $reason) {
            return $this->fail('A reason (3–500 characters) is required', 422, ['reason' => 'Required']);
        }
        $x = ReferralReward::find((int) $id);
        if (! $x) {
            return $this->fail('Reward not found', 404);
        }
        $dual = (float) Referral::cfg('dual_approval_bac', 0);
        $isSecond = ($action === 'approve' && $x->first_approved_by) || ($action === 'reverse' && ! empty($x->meta['reversalRequestedBy']));
        if ($x->kind === 'bac' && $dual > 0 && $x->amount >= $dual && $isSecond && ($deny = AdminAccess::deny($r, 'referral.finance'))) {
            return $deny;
        }
        [$code, $msg, $row] = ReferralEngine::decideReward((int) $id, $action, $this->actor($r), $reason);

        return response()->json(['status' => $code < 300, 'message' => $msg, 'data' => $row ? $this->rewardRow($row->fresh()) : null], $code);
    }

    // ================================================================== risk flags

    private function flagRow(ReferralRiskFlag $f): array
    {
        return ['id' => (string) $f->id, 'eventId' => (string) $f->event_id, 'kind' => $f->kind, 'label' => ReferralRisk::LABELS[$f->kind] ?? $f->kind,
            'weight' => (int) $f->weight, 'detail' => $f->detail, 'status' => $f->status, 'resolution' => $f->resolution,
            'user' => $this->userBrief((int) $f->user_id), 'referrer' => $this->userBrief((int) $f->referrer_id),
            'resolvedBy' => $f->resolved_by ? User::whereKey($f->resolved_by)->value('username') : null,
            'createdAt' => $f->created_at?->toIso8601String(), 'isDemo' => (bool) $f->is_demo];
    }

    public function flags(Request $r): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.view')) {
            return $d;
        }
        $q = ReferralRiskFlag::query()->when($r->query('status', 'open'), fn ($w, $s) => $s === 'all' ? $w : $w->where('status', $s))
            ->when($r->query('kind'), fn ($w, $k) => $w->where('kind', $k));
        $total = (clone $q)->count();
        $page = max(1, (int) $r->query('page', 1));
        $rows = $q->orderByDesc('weight')->orderByDesc('id')->skip(($page - 1) * 50)->limit(50)->get()->map(fn ($f) => $this->flagRow($f))->values();

        return $this->ok(['results' => $rows, 'total' => $total, 'page' => $page, 'labels' => ReferralRisk::LABELS,
            'thresholds' => ['hold' => (int) Referral::cfg('risk_hold_threshold'), 'reject' => (int) Referral::cfg('risk_reject_threshold')]]);
    }

    public function resolveFlag(Request $r, string $id, string $action): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.review')) {
            return $d;
        }
        if (! in_array($action, ['clear', 'confirm'], true)) {
            return $this->fail('Unknown action', 404);
        }
        $reason = $this->reason($r);
        if (! $reason) {
            return $this->fail('A reason (3–500 characters) is required', 422, ['reason' => 'Required']);
        }
        $f = ReferralRiskFlag::find((int) $id);
        if (! $f) {
            return $this->fail('Flag not found', 404);
        }
        if ($f->status !== 'open') {
            return $this->fail('This flag was already resolved', 409);
        }
        $before = ['status' => $f->status];
        $f->update(['status' => $action === 'clear' ? 'cleared' : 'confirmed', 'resolved_by' => $this->actor($r), 'resolved_at' => now(), 'resolution' => $reason]);
        Audit::log($this->actor($r), 'referral.flag_'.$action, 'referral_risk_flag', (string) $f->id, $before, ['status' => $f->status], $reason, ['eventId' => $f->event_id]);

        return $this->ok($this->flagRow($f), $action === 'clear' ? 'Flag cleared (does not count towards the risk score any more)' : 'Flag confirmed');
    }

    // ================================================================== campaigns

    private function campaignRow(ReferralCampaign $c): array
    {
        $reg = ReferralEvent::where('campaign_id', $c->id)->count();
        $q = ReferralEvent::where('campaign_id', $c->id)->whereNotNull('qualified_at')->whereIn('status', ['pending', 'credited'])->count();

        return ['id' => (string) $c->id, 'name' => $c->name, 'slug' => $c->slug, 'description' => $c->description, 'status' => $c->status,
            'startsAt' => $c->starts_at?->toIso8601String(), 'endsAt' => $c->ends_at?->toIso8601String(), 'audience' => (object) ($c->audience ?? []),
            'priority' => (int) $c->priority, 'inviterRewards' => $c->inviter_rewards, 'inviteeRewards' => $c->invitee_rewards,
            'qualifyMatches' => $c->qualify_matches, 'milestones' => $c->milestones, 'leaderboardPeriod' => $c->leaderboard_period,
            'visibility' => $c->visibility, 'bannerText' => $c->banner_text, 'budgetTotal' => (float) $c->budget_total, 'budgetUsed' => (float) $c->budget_used,
            'registrations' => $reg, 'qualified' => $q, 'isDemo' => (bool) $c->is_demo,
            'pendingBudgetChange' => ReferralChangeRequest::where('kind', 'campaign_budget')->where('entity_id', (string) $c->id)->where('status', 'pending')->exists(),
            'createdAt' => $c->created_at?->toIso8601String(), 'updatedAt' => $c->updated_at?->toIso8601String()];
    }

    public function campaigns(Request $r): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.view')) {
            return $d;
        }
        $q = ReferralCampaign::query()->when($r->query('status'), fn ($w, $s) => $w->where('status', $s));

        return $this->ok(['results' => $q->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'paused' THEN 1 WHEN 'draft' THEN 2 ELSE 3 END")
            ->orderByDesc('priority')->orderByDesc('id')->get()->map(fn ($c) => $this->campaignRow($c))->values()]);
    }

    /** @return array{0:array,1:array} [attributes, errors] */
    private function campaignInput(Request $r, ?ReferralCampaign $c): array
    {
        $e = [];
        $a = [];
        $name = trim((string) $r->input('name', $c?->name ?? ''));
        if ($name === '' || mb_strlen($name) > 120) {
            $e['name'] = 'Name is required (≤120 characters)';
        }
        $a['name'] = $name;
        $a['description'] = mb_substr((string) $r->input('description', $c?->description ?? ''), 0, 2000) ?: null;
        foreach (['startsAt' => 'starts_at', 'endsAt' => 'ends_at'] as $in => $col) {
            if ($r->has($in)) {
                $v = $r->input($in);
                if ($v === null || $v === '') {
                    $a[$col] = null;
                } else {
                    try {
                        $a[$col] = \Illuminate\Support\Carbon::parse((string) $v);
                    } catch (\Throwable) {
                        $e[$in] = 'Invalid date';
                    }
                }
            }
        }
        $s = $a['starts_at'] ?? $c?->starts_at;
        $en = $a['ends_at'] ?? $c?->ends_at;
        if ($s && $en && $en->lte($s)) {
            $e['endsAt'] = 'Expiry must be after the start';
        }
        if ($r->has('audience')) {
            $aud = (array) $r->input('audience', []);
            $a['audience'] = [
                'countries' => array_values(array_filter(array_map(fn ($x) => strtoupper(substr(trim((string) $x), 0, 4)), (array) ($aud['countries'] ?? [])))),
                'minReferrerLevel' => max(0, (int) ($aud['minReferrerLevel'] ?? 0)),
                'ambassadorOnly' => (bool) ($aud['ambassadorOnly'] ?? false),
            ];
        }
        if ($r->has('priority')) {
            $a['priority'] = max(-1000, min(1000, (int) $r->input('priority')));
        }
        foreach (['inviterRewards' => 'inviter_rewards', 'inviteeRewards' => 'invitee_rewards'] as $in => $col) {
            if ($r->has($in)) {
                $v = $r->input($in);
                if ($v === null) {
                    $a[$col] = null;
                } else {
                    [$clean, $errs] = ReferralRewardTypes::normalise($v);
                    if ($errs) {
                        $e[$in] = implode('; ', $errs);
                    }
                    $a[$col] = $clean;
                }
            }
        }
        if ($r->has('qualifyMatches')) {
            $v = $r->input('qualifyMatches');
            $a['qualify_matches'] = $v === null || $v === '' ? null : max(0, min(100, (int) $v));
        }
        if ($r->has('milestones')) {
            $ms = [];
            foreach ((array) $r->input('milestones', []) as $m) {
                if ((int) ($m['threshold'] ?? 0) >= 1) {
                    $ms[] = ['threshold' => (int) $m['threshold'], 'title' => mb_substr((string) ($m['title'] ?? ''), 0, 80)];
                }
            }
            $a['milestones'] = $ms ?: null;
        }
        if ($r->has('leaderboardPeriod')) {
            $p = (string) $r->input('leaderboardPeriod');
            if (! in_array($p, ['daily', 'weekly', 'monthly', 'all'], true)) {
                $e['leaderboardPeriod'] = 'daily, weekly, monthly or all';
            }
            $a['leaderboard_period'] = $p;
        }
        if ($r->has('visibility')) {
            $v = (string) $r->input('visibility');
            if (! in_array($v, ['public', 'hidden', 'ambassador'], true)) {
                $e['visibility'] = 'public, hidden or ambassador';
            }
            $a['visibility'] = $v;
        }
        if ($r->has('bannerText')) {
            $a['banner_text'] = mb_substr((string) $r->input('bannerText'), 0, 255) ?: null;
        }
        if ($r->has('budgetTotal')) {
            $b = (float) $r->input('budgetTotal');
            if ($b < 0 || $b > 1000000000) {
                $e['budgetTotal'] = 'Invalid budget';
            }
            $a['budget_total'] = round($b, 2);
        }

        return [$a, $e];
    }

    public function createCampaign(Request $r): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.manage')) {
            return $d;
        }
        $reason = $this->reason($r) ?? 'Campaign created';
        [$a, $e] = $this->campaignInput($r, null);
        if ($e) {
            return $this->fail('Please fix the highlighted fields', 422, $e);
        }
        $base = Str::slug($a['name']) ?: 'campaign';
        $slug = $base;
        for ($i = 2; ReferralCampaign::where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }
        $budget = (float) ($a['budget_total'] ?? 0);
        $threshold = (float) Referral::cfg('dual_approval_bac', 0);
        $pendingBudget = null;
        if ($threshold > 0 && $budget >= $threshold) {
            $pendingBudget = $budget;
            $a['budget_total'] = 0;
        }
        $c = ReferralCampaign::create($a + ['slug' => $slug, 'status' => 'draft', 'created_by' => $this->actor($r), 'updated_by' => $this->actor($r)]);
        if ($c->budget_total == 0 && $pendingBudget === null) {
            $c->budget_total = 0;
        }
        Audit::log($this->actor($r), 'referral.campaign_created', 'referral_campaign', (string) $c->id, [], $this->campaignRow($c), $reason);
        $msg = 'Campaign created as draft';
        if ($pendingBudget !== null) {
            $this->requestBudget('campaign_budget', (string) $c->id, 0, $pendingBudget, $reason, $this->actor($r));
            $msg .= " — budget {$pendingBudget} BAC needs a second admin's approval";
        }

        return $this->ok($this->campaignRow($c->fresh()), $msg, 201);
    }

    public function updateCampaign(Request $r, string $id): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.manage')) {
            return $d;
        }
        $c = ReferralCampaign::find((int) $id);
        if (! $c) {
            return $this->fail('Campaign not found', 404);
        }
        if ($c->status === 'archived') {
            return $this->fail('Archived campaigns cannot be edited', 409);
        }
        $reason = $this->reason($r);
        if (! $reason) {
            return $this->fail('A reason (3–500 characters) is required', 422, ['reason' => 'Required']);
        }
        [$a, $e] = $this->campaignInput($r, $c);
        if ($e) {
            return $this->fail('Please fix the highlighted fields', 422, $e);
        }
        $before = $this->campaignRow($c);
        $msg = 'Campaign saved';
        if (array_key_exists('budget_total', $a)) {
            $threshold = (float) Referral::cfg('dual_approval_bac', 0);
            $delta = $a['budget_total'] - (float) $c->budget_total;
            if ($threshold > 0 && $delta >= $threshold) {
                $this->requestBudget('campaign_budget', (string) $c->id, (float) $c->budget_total, $a['budget_total'], $reason, $this->actor($r));
                unset($a['budget_total']);
                $msg .= " — the budget increase of {$delta} BAC needs a second admin's approval";
            }
        }
        $c->fill($a + ['updated_by' => $this->actor($r)])->save();
        Audit::log($this->actor($r), 'referral.campaign_updated', 'referral_campaign', (string) $c->id, $before, $this->campaignRow($c), $reason);

        return $this->ok($this->campaignRow($c), $msg);
    }

    public function campaignStatus(Request $r, string $id): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.manage')) {
            return $d;
        }
        $c = ReferralCampaign::find((int) $id);
        if (! $c) {
            return $this->fail('Campaign not found', 404);
        }
        $to = (string) $r->input('status');
        $reason = $this->reason($r);
        if (! $reason) {
            return $this->fail('A reason (3–500 characters) is required', 422, ['reason' => 'Required']);
        }
        $allowed = ['draft' => ['active', 'archived'], 'active' => ['paused', 'archived'], 'paused' => ['active', 'archived'], 'archived' => []];
        if (! in_array($to, $allowed[$c->status] ?? [], true)) {
            return $this->fail("Cannot move a {$c->status} campaign to {$to}", 422, ['status' => 'Allowed: '.implode(', ', $allowed[$c->status] ?? [])]);
        }
        if ($to === 'active' && $c->ends_at && $c->ends_at->isPast()) {
            return $this->fail('This campaign already expired — change the expiry first', 422, ['endsAt' => 'In the past']);
        }
        $before = $c->status;
        $c->update(['status' => $to, 'updated_by' => $this->actor($r)]);
        Audit::log($this->actor($r), 'referral.campaign_'.$to, 'referral_campaign', (string) $c->id, ['status' => $before], ['status' => $to], $reason);

        return $this->ok($this->campaignRow($c), 'Campaign '.$to);
    }

    // ================================================================== change requests (dual approval)

    private function requestBudget(string $kind, string $entityId, float $from, float $to, string $reason, int $actor): ReferralChangeRequest
    {
        $cr = ReferralChangeRequest::create(['kind' => $kind, 'entity_id' => $entityId, 'before' => ['budget_total' => $from], 'after' => ['budget_total' => $to],
            'amount' => round($to - $from, 2), 'reason' => $reason, 'status' => 'pending', 'requested_by' => $actor]);
        Audit::log($actor, 'referral.change_requested', 'referral_change_request', (string) $cr->id, ['budget_total' => $from], ['budget_total' => $to], $reason, ['kind' => $kind, 'entityId' => $entityId]);

        return $cr;
    }

    public function changes(Request $r): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.view')) {
            return $d;
        }
        $rows = ReferralChangeRequest::query()->when($r->query('status', 'pending'), fn ($w, $s) => $s === 'all' ? $w : $w->where('status', $s))
            ->orderByDesc('id')->limit(100)->get()->map(fn ($c) => ['id' => (string) $c->id, 'kind' => $c->kind, 'entityId' => $c->entity_id, 'before' => $c->before,
                'after' => $c->after, 'amount' => (float) $c->amount, 'reason' => $c->reason, 'status' => $c->status,
                'requestedBy' => User::whereKey($c->requested_by)->value('username'), 'requestedById' => (string) $c->requested_by,
                'decidedBy' => $c->decided_by ? User::whereKey($c->decided_by)->value('username') : null, 'decisionReason' => $c->decision_reason,
                'createdAt' => $c->created_at?->toIso8601String(), 'decidedAt' => $c->decided_at?->toIso8601String()])->values();

        return $this->ok(['results' => $rows]);
    }

    public function decideChange(Request $r, string $id, string $action): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.finance')) {
            return $d;
        }
        if (! in_array($action, ['approve', 'reject'], true)) {
            return $this->fail('Unknown action', 404);
        }
        $reason = $this->reason($r);
        if (! $reason) {
            return $this->fail('A reason (3–500 characters) is required', 422, ['reason' => 'Required']);
        }
        $actor = $this->actor($r);
        $res = DB::transaction(function () use ($id, $action, $reason, $actor) {
            $c = ReferralChangeRequest::whereKey((int) $id)->lockForUpdate()->first();
            if (! $c) {
                return [404, 'Change request not found'];
            }
            if ($c->status !== 'pending') {
                return [409, 'Already decided'];
            }
            if ($action === 'approve' && (int) $c->requested_by === $actor) {
                return [409, 'A different admin must approve this change'];
            }
            if ($action === 'approve') {
                if ($c->kind === 'campaign_budget') {
                    ReferralCampaign::whereKey((int) $c->entity_id)->update(['budget_total' => (float) $c->after['budget_total'], 'updated_by' => $actor]);
                } elseif ($c->kind === 'ambassador_budget') {
                    Ambassador::whereKey((int) $c->entity_id)->update(['budget_total' => (float) $c->after['budget_total']]);
                } elseif ($c->kind === 'reward_config') {
                    Settings::update('referral', (array) $c->after, $c->reason.' (approved: '.$reason.')', $actor, 'referral.settings_updated');
                }
            }
            $c->update(['status' => $action === 'approve' ? 'approved' : 'rejected', 'decided_by' => $actor, 'decided_at' => now(), 'decision_reason' => $reason]);
            Audit::log($actor, 'referral.change_'.$action.'d', 'referral_change_request', (string) $c->id, (array) $c->before, (array) $c->after, $reason, ['kind' => $c->kind]);

            return [200, $action === 'approve' ? 'Change approved and applied' : 'Change rejected'];
        });

        return response()->json(['status' => $res[0] === 200, 'message' => $res[1]], $res[0]);
    }

    // ================================================================== ambassadors

    public function applications(Request $r): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.view')) {
            return $d;
        }
        $rows = AmbassadorApplication::query()->when($r->query('status', 'pending'), fn ($w, $s) => $s === 'all' ? $w : $w->where('status', $s))
            ->orderByDesc('id')->limit(200)->get()->map(fn ($a) => [
                'id' => (string) $a->id, 'user' => $this->userBrief((int) $a->user_id), 'channelType' => $a->channel_type, 'channelUrl' => $a->channel_url,
                'audienceSize' => (int) $a->audience_size, 'games' => $a->games ?? [], 'country' => $a->country, 'message' => $a->message, 'status' => $a->status,
                'reason' => $a->review_reason, 'reviewedBy' => $a->reviewed_by ? User::whereKey($a->reviewed_by)->value('username') : null,
                'qualifiedReferrals' => ReferralEngine::qualifiedCount((int) $a->user_id), 'createdAt' => $a->created_at?->toIso8601String(), 'isDemo' => (bool) $a->is_demo,
            ])->values();

        return $this->ok(['results' => $rows, 'counts' => AmbassadorApplication::groupBy('status')->selectRaw('status, COUNT(*) as n')->pluck('n', 'status')]);
    }

    public function decideApplication(Request $r, string $id, string $action): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.manage')) {
            return $d;
        }
        if (! in_array($action, ['approve', 'reject'], true)) {
            return $this->fail('Unknown action', 404);
        }
        $reason = $this->reason($r);
        if (! $reason) {
            return $this->fail('A reason (3–500 characters) is required', 422, ['reason' => 'Required']);
        }
        $actor = $this->actor($r);
        $code = strtoupper(trim((string) $r->input('code', '')));
        if ($action === 'approve' && $code !== '' && (! preg_match('/^[A-Z0-9]{4,40}$/', $code) || Referral::codeTaken($code))) {
            return $this->fail('That code is invalid or already taken', 422, ['code' => 'Invalid or taken']);
        }
        $campaignId = $r->input('campaignId') ? (int) $r->input('campaignId') : null;
        if ($campaignId && ! ReferralCampaign::whereKey($campaignId)->exists()) {
            return $this->fail('Campaign not found', 422, ['campaignId' => 'Not found']);
        }
        $budget = max(0, round((float) $r->input('budgetTotal', 0), 2));
        $res = DB::transaction(function () use ($id, $action, $reason, $actor, $code, $campaignId, $budget) {
            $a = AmbassadorApplication::whereKey((int) $id)->lockForUpdate()->first();
            if (! $a) {
                return [404, 'Application not found', null];
            }
            if ($a->status !== 'pending') {
                return [409, 'Already decided', null];
            }
            $a->update(['status' => $action === 'approve' ? 'approved' : 'rejected', 'review_reason' => $reason, 'reviewed_by' => $actor, 'reviewed_at' => now()]);
            if ($action === 'reject') {
                return [200, 'Application rejected', $a];
            }
            $u = User::find($a->user_id);
            $final = $code !== '' ? $code : Referral::generateCode('AMB'.preg_replace('/[^A-Za-z0-9]/', '', (string) $u?->username));
            $threshold = (float) Referral::cfg('dual_approval_bac', 0);
            $needsSecond = $threshold > 0 && $budget >= $threshold;
            $amb = Ambassador::updateOrCreate(['user_id' => $a->user_id], ['application_id' => $a->id, 'code' => $final, 'status' => 'active', 'campaign_id' => $campaignId,
                'budget_total' => $needsSecond ? 0 : $budget, 'approved_by' => $actor, 'approved_at' => now(), 'is_demo' => (bool) $a->is_demo]);
            ReferralCode::updateOrCreate(['code_lc' => strtolower($final)], ['user_id' => $a->user_id, 'code' => $final, 'kind' => 'ambassador', 'status' => 'active',
                'ambassador_id' => $amb->id, 'reviewed_by' => $actor, 'reviewed_at' => now(), 'is_demo' => (bool) $a->is_demo]);
            if ($needsSecond) {
                $this->requestBudget('ambassador_budget', (string) $amb->id, 0, $budget, $reason, $actor);
            }

            return [200, 'Ambassador approved with code '.$final.($needsSecond ? " — budget {$budget} BAC needs a second admin" : ''), $a];
        });
        if ($res[2]) {
            $a = $res[2];
            Audit::log($actor, 'referral.ambassador_'.($action === 'approve' ? 'approved' : 'rejected'), 'ambassador_application', (string) $a->id, ['status' => 'pending'], ['status' => $a->status], $reason);
            $amb = Ambassador::where('user_id', $a->user_id)->first();
            ReferralEngine::quietEmit('referral.ambassador_status', (int) $a->user_id, ['status' => $a->status, 'reason' => $action === 'reject' ? 'Reason: '.$reason : '',
                'code' => $action === 'approve' ? (string) $amb?->code : '—', 'entity_type' => 'ambassador_application', 'entity_id' => (string) $a->id], "amb-app:{$a->id}:{$a->status}");
        }

        return response()->json(['status' => $res[0] === 200, 'message' => $res[1]], $res[0]);
    }

    public function ambassadors(Request $r): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.view')) {
            return $d;
        }
        $rows = Ambassador::orderByDesc('id')->limit(500)->get()->map(function ($a) {
            $an = ReferralStats::analytics(['ambassadorId' => $a->id, 'from' => ($a->approved_at ?? $a->created_at)?->toDateString()]);

            return ['id' => (string) $a->id, 'user' => $this->userBrief((int) $a->user_id), 'code' => $a->code, 'status' => $a->status,
                'campaignId' => $a->campaign_id ? (string) $a->campaign_id : null, 'campaign' => $a->campaign_id ? ReferralCampaign::whereKey($a->campaign_id)->value('name') : null,
                'budgetTotal' => (float) $a->budget_total, 'budgetUsed' => (float) $a->budget_used, 'inviterRewards' => $a->inviter_rewards, 'notes' => $a->notes,
                'performance' => ['clicks' => $an['clicks'], 'registrations' => $an['registrations'], 'qualified' => $an['qualified'], 'conversion' => $an['conversion'],
                    'bacCost' => $an['cost']['bac']['total'] ?? 0, 'xpCost' => $an['cost']['xp']['total'] ?? 0],
                'pendingBudgetChange' => ReferralChangeRequest::where('kind', 'ambassador_budget')->where('entity_id', (string) $a->id)->where('status', 'pending')->exists(),
                'approvedAt' => $a->approved_at?->toIso8601String(), 'isDemo' => (bool) $a->is_demo];
        })->values();

        return $this->ok(['results' => $rows]);
    }

    public function updateAmbassador(Request $r, string $id): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.manage')) {
            return $d;
        }
        $a = Ambassador::find((int) $id);
        if (! $a) {
            return $this->fail('Ambassador not found', 404);
        }
        $reason = $this->reason($r);
        if (! $reason) {
            return $this->fail('A reason (3–500 characters) is required', 422, ['reason' => 'Required']);
        }
        $before = $a->only(['status', 'campaign_id', 'budget_total', 'inviter_rewards', 'notes']);
        $attrs = [];
        $errors = [];
        if ($r->has('status')) {
            $s = (string) $r->input('status');
            if (! in_array($s, ['active', 'paused', 'revoked'], true)) {
                $errors['status'] = 'active, paused or revoked';
            }
            $attrs['status'] = $s;
        }
        if ($r->has('campaignId')) {
            $c = $r->input('campaignId');
            $attrs['campaign_id'] = $c ? (int) $c : null;
            if ($c && ! ReferralCampaign::whereKey((int) $c)->exists()) {
                $errors['campaignId'] = 'Not found';
            }
        }
        if ($r->has('inviterRewards')) {
            $v = $r->input('inviterRewards');
            if ($v === null) {
                $attrs['inviter_rewards'] = null;
            } else {
                [$clean, $errs] = ReferralRewardTypes::normalise($v);
                if ($errs) {
                    $errors['inviterRewards'] = implode('; ', $errs);
                }
                $attrs['inviter_rewards'] = $clean;
            }
        }
        if ($r->has('notes')) {
            $attrs['notes'] = mb_substr((string) $r->input('notes'), 0, 2000);
        }
        $msg = 'Ambassador updated';
        if ($r->has('budgetTotal')) {
            $b = round((float) $r->input('budgetTotal'), 2);
            if ($b < 0) {
                $errors['budgetTotal'] = 'Invalid budget';
            } else {
                $threshold = (float) Referral::cfg('dual_approval_bac', 0);
                if ($threshold > 0 && $b - (float) $a->budget_total >= $threshold) {
                    $this->requestBudget('ambassador_budget', (string) $a->id, (float) $a->budget_total, $b, $reason, $this->actor($r));
                    $msg .= ' — the budget increase needs a second admin';
                } else {
                    $attrs['budget_total'] = $b;
                }
            }
        }
        if ($errors) {
            return $this->fail('Please fix the highlighted fields', 422, $errors);
        }
        DB::transaction(function () use ($a, $attrs) {
            $a->fill($attrs)->save();
            if (isset($attrs['status'])) {
                ReferralCode::where('ambassador_id', $a->id)->update(['status' => $attrs['status'] === 'active' ? 'active' : 'disabled']);
            }
        });
        Audit::log($this->actor($r), 'referral.ambassador_updated', 'ambassador', (string) $a->id, $before, $a->only(array_keys($before)), $reason);
        if (isset($attrs['status']) && $attrs['status'] !== $before['status']) {
            ReferralEngine::quietEmit('referral.ambassador_status', (int) $a->user_id, ['status' => $attrs['status'], 'reason' => 'Reason: '.$reason, 'code' => $a->code,
                'entity_type' => 'ambassador', 'entity_id' => (string) $a->id], "amb:{$a->id}:{$attrs['status']}:".now()->timestamp);
        }

        return $this->ok(['id' => (string) $a->id, 'status' => $a->status, 'budgetTotal' => (float) $a->budget_total], $msg);
    }

    // ================================================================== custom codes

    public function codes(Request $r): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.view')) {
            return $d;
        }
        $rows = ReferralCode::query()->when($r->query('status', 'pending'), fn ($w, $s) => $s === 'all' ? $w : $w->where('status', $s))
            ->when($r->query('kind'), fn ($w, $k) => $w->where('kind', $k))
            ->orderByDesc('id')->limit(200)->get()->map(fn ($c) => ['id' => (string) $c->id, 'code' => $c->code, 'kind' => $c->kind, 'status' => $c->status,
                'user' => $this->userBrief((int) $c->user_id), 'reason' => $c->review_reason, 'expiresAt' => $c->expires_at?->toIso8601String(),
                'createdAt' => $c->created_at?->toIso8601String(), 'isDemo' => (bool) $c->is_demo])->values();

        return $this->ok(['results' => $rows]);
    }

    public function decideCode(Request $r, string $id, string $action): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.manage')) {
            return $d;
        }
        if (! in_array($action, ['approve', 'reject', 'disable'], true)) {
            return $this->fail('Unknown action', 404);
        }
        $reason = $this->reason($r);
        if (! $reason) {
            return $this->fail('A reason (3–500 characters) is required', 422, ['reason' => 'Required']);
        }
        $c = ReferralCode::find((int) $id);
        if (! $c) {
            return $this->fail('Code not found', 404);
        }
        if ($action !== 'disable' && $c->status !== 'pending') {
            return $this->fail('Already decided', 409);
        }
        $expires = $r->input('expiresAt');
        $before = ['status' => $c->status];
        DB::transaction(function () use ($c, $action, $reason, $r, $expires) {
            if ($action === 'approve') {
                ReferralCode::where('user_id', $c->user_id)->where('kind', 'custom')->where('status', 'active')->update(['status' => 'disabled']);
            }
            $c->update(['status' => match ($action) { 'approve' => 'active', 'reject' => 'rejected', default => 'disabled' },
                'review_reason' => $reason, 'reviewed_by' => $this->actor($r), 'reviewed_at' => now(),
                'expires_at' => $action === 'approve' && $expires ? \Illuminate\Support\Carbon::parse((string) $expires) : $c->expires_at]);
        });
        Audit::log($this->actor($r), 'referral.code_'.$action, 'referral_code', (string) $c->id, $before, ['status' => $c->status, 'code' => $c->code], $reason);
        if ($action !== 'disable') {
            ReferralEngine::quietEmit('referral.custom_code', (int) $c->user_id, ['code' => $c->code, 'status' => $c->status === 'active' ? 'approved' : 'rejected',
                'reason' => $action === 'reject' ? 'Reason: '.$reason : '', 'entity_type' => 'referral_code', 'entity_id' => (string) $c->id], "ref-code:{$c->id}:{$c->status}");
        }

        return $this->ok(['id' => (string) $c->id, 'status' => $c->status], 'Code '.$c->status);
    }

    // ================================================================== appeals

    private function appealRow(ReferralAppeal $a): array
    {
        $e = $a->event_id ? ReferralEvent::find($a->event_id) : null;
        $x = $a->reward_id ? ReferralReward::find($a->reward_id) : null;

        return ['id' => (string) $a->id, 'user' => $this->userBrief((int) $a->user_id), 'eventId' => $a->event_id ? (string) $a->event_id : null,
            'rewardId' => $a->reward_id ? (string) $a->reward_id : null, 'message' => $a->message, 'status' => $a->status, 'resolution' => $a->resolution,
            'event' => $e ? ['status' => $e->status, 'stage' => $e->stage, 'reason' => $e->status_reason, 'riskScore' => (int) $e->risk_score] : null,
            'reward' => $x ? ['status' => $x->status, 'label' => ReferralRewardTypes::label($x->kind, (float) $x->amount, $x->ref), 'reason' => $x->status_reason] : null,
            'resolvedBy' => $a->resolved_by ? User::whereKey($a->resolved_by)->value('username') : null,
            'createdAt' => $a->created_at?->toIso8601String(), 'resolvedAt' => $a->resolved_at?->toIso8601String(), 'isDemo' => (bool) $a->is_demo];
    }

    public function appeals(Request $r): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.view')) {
            return $d;
        }
        $rows = ReferralAppeal::query()->when($r->query('status', 'open'), fn ($w, $s) => $s === 'all' ? $w : $w->where('status', $s))
            ->orderByDesc('id')->limit(200)->get()->map(fn ($a) => $this->appealRow($a))->values();

        return $this->ok(['results' => $rows, 'counts' => ReferralAppeal::groupBy('status')->selectRaw('status, COUNT(*) as n')->pluck('n', 'status')]);
    }

    /** POST appeals/{id}/resolve {decision: accepted|rejected, resolution, reopen?: bool} — accepting re-opens the journey / reward. */
    public function resolveAppeal(Request $r, string $id): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.review')) {
            return $d;
        }
        $decision = (string) $r->input('decision');
        $resolution = trim((string) $r->input('resolution', ''));
        if (! in_array($decision, ['accepted', 'rejected'], true)) {
            return $this->fail('Choose accepted or rejected', 422, ['decision' => 'Required']);
        }
        if (mb_strlen($resolution) < 3 || mb_strlen($resolution) > 1000) {
            return $this->fail('Write a resolution for the player (3–1000 characters)', 422, ['resolution' => 'Required']);
        }
        $actor = $this->actor($r);
        $a = DB::transaction(function () use ($id, $decision, $resolution, $actor) {
            $a = ReferralAppeal::whereKey((int) $id)->lockForUpdate()->first();
            if (! $a || $a->status !== 'open') {
                return $a;
            }
            $a->update(['status' => $decision, 'resolution' => $resolution, 'resolved_by' => $actor, 'resolved_at' => now()]);

            return $a;
        });
        if (! $a) {
            return $this->fail('Appeal not found', 404);
        }
        if ((int) $a->resolved_by !== $actor || $a->status !== $decision) {
            return $this->fail('This appeal was already resolved', 409);
        }
        $follow = null;
        if ($decision === 'accepted') {
            if ($a->reward_id) {
                $x = ReferralReward::find($a->reward_id);
                if ($x && in_array($x->status, ['held', 'rejected', 'expired'], true)) {
                    if ($x->status !== 'held') {
                        $x->update(['status' => 'held', 'status_reason' => 'Appeal accepted — re-opened for approval']);
                    }
                    $follow = ReferralEngine::decideReward((int) $x->id, 'approve', $actor, 'Appeal #'.$a->id.' accepted: '.$resolution)[1];
                }
            } elseif ($a->event_id) {
                $follow = ReferralEngine::decideEvent((int) $a->event_id, 'approve', $actor, 'Appeal #'.$a->id.' accepted: '.$resolution)[1];
            }
        }
        Audit::log($actor, 'referral.appeal_'.$decision, 'referral_appeal', (string) $a->id, ['status' => 'open'], ['status' => $decision], $resolution, ['followUp' => $follow]);
        ReferralEngine::quietEmit('referral.appeal_resolved', (int) $a->user_id, ['status' => $decision, 'resolution' => $resolution,
            'entity_type' => 'referral_appeal', 'entity_id' => (string) $a->id], "ref-appeal:{$a->id}:{$decision}");

        return $this->ok($this->appealRow($a->fresh()), 'Appeal '.$decision.($follow ? ' — '.$follow : ''));
    }

    // ================================================================== CSV exports

    public function export(Request $r, string $kind): StreamedResponse|JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.view')) {
            return $d;
        }
        if (! in_array($kind, ['events', 'rewards', 'clicks', 'analytics', 'ambassadors'], true)) {
            return $this->fail('Unknown export', 404);
        }
        Audit::log($this->actor($r), 'referral.export', 'referral_export', $kind, [], [], null, ['filters' => $r->query()]);
        $safe = fn ($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$v : $v;
        $name = "referral-{$kind}-".now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($kind, $r, $safe) {
            $out = fopen('php://output', 'w');
            $put = fn (array $row) => fputcsv($out, array_map($safe, $row));
            if ($kind === 'events') {
                $put(['id', 'referrer_id', 'referrer', 'invitee_id', 'invitee', 'code', 'source', 'stage', 'status', 'reason', 'risk_score', 'matches', 'campaign_id', 'ambassador_id', 'legacy', 'created_at', 'verified_at', 'qualified_at', 'credited_at']);
                $this->eventQuery($r)->orderBy('id')->chunk(1000, function ($rows) use ($put) {
                    $names = User::whereIn('id', $rows->pluck('referrer_id')->merge($rows->pluck('referred_user_id')))->pluck('username', 'id');
                    foreach ($rows as $e) {
                        $put([$e->id, $e->referrer_id, $names[$e->referrer_id] ?? '', $e->referred_user_id, $names[$e->referred_user_id] ?? '', $e->code_used, $e->source, $e->stage, $e->status,
                            $e->status_reason, $e->risk_score, $e->matches_completed, $e->campaign_id, $e->ambassador_id, $e->legacy ? 1 : 0,
                            $e->created_at?->toIso8601String(), $e->verified_at?->toIso8601String(), $e->qualified_at?->toIso8601String(), $e->credited_at?->toIso8601String()]);
                    }
                });
            } elseif ($kind === 'rewards') {
                $put(['id', 'event_id', 'user_id', 'username', 'side', 'type', 'amount', 'status', 'reason', 'idempotency_key', 'campaign_id', 'ambassador_id', 'ledger_entry_id', 'reversal_ledger_entry_id', 'created_at', 'credited_at', 'reversed_at']);
                $this->rewardQuery($r)->orderBy('id')->chunk(1000, function ($rows) use ($put) {
                    $names = User::whereIn('id', $rows->pluck('user_id'))->pluck('username', 'id');
                    foreach ($rows as $x) {
                        $put([$x->id, $x->event_id, $x->user_id, $names[$x->user_id] ?? '', $x->side, $x->kind, $x->amount, $x->status, $x->status_reason, $x->idempotency_key,
                            $x->campaign_id, $x->ambassador_id, $x->ledger_entry_id, $x->reversal_ledger_entry_id, $x->created_at?->toIso8601String(),
                            $x->credited_at?->toIso8601String(), $x->reversed_at?->toIso8601String()]);
                    }
                });
            } elseif ($kind === 'clicks') {
                $put(['day', 'referrer_id', 'code', 'campaign_id', 'ambassador_id', 'target', 'converted_user_id']);
                DB::table('referral_clicks')->when($r->query('from'), fn ($q, $v) => $q->where('day', '>=', $v))->when($r->query('to'), fn ($q, $v) => $q->where('day', '<=', $v))
                    ->orderBy('id')->chunk(2000, function ($rows) use ($put) {
                        foreach ($rows as $c) {
                            $put([substr((string) $c->day, 0, 10), $c->referrer_id, $c->code, $c->campaign_id, $c->ambassador_id, $c->target, $c->converted_user_id]);
                        }
                    });
            } elseif ($kind === 'ambassadors') {
                $put(['id', 'user_id', 'username', 'code', 'status', 'campaign_id', 'budget_total', 'budget_used', 'clicks', 'registrations', 'qualified', 'bac_cost']);
                foreach (Ambassador::orderBy('id')->get() as $a) {
                    $an = ReferralStats::analytics(['ambassadorId' => $a->id, 'from' => ($a->approved_at ?? $a->created_at)?->toDateString()]);
                    $put([$a->id, $a->user_id, User::whereKey($a->user_id)->value('username'), $a->code, $a->status, $a->campaign_id, $a->budget_total, $a->budget_used,
                        $an['clicks'], $an['registrations'], $an['qualified'], $an['cost']['bac']['total'] ?? 0]);
                }
            } else {
                $an = ReferralStats::analytics($r->only(['from', 'to', 'campaignId', 'gameId', 'userId', 'ambassadorId']));
                $put(['date', 'clicks', 'registrations', 'qualified', 'bac_credited']);
                foreach ($an['series'] as $d) {
                    $put([$d['date'], $d['clicks'], $d['registrations'], $d['qualified'], $d['bacCredited']]);
                }
                $put([]);
                $put(['total', $an['clicks'], $an['registrations'], $an['qualified'], $an['cost']['bac']['total'] ?? 0]);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ================================================================== leaderboard (admin view, any period/campaign)

    public function leaderboard(Request $r): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.view')) {
            return $d;
        }
        $p = (string) $r->query('period', 'all');
        if (! in_array($p, ['daily', 'weekly', 'monthly', 'all'], true)) {
            return $this->fail('Unknown period', 422);
        }

        return $this->ok(ReferralStats::leaderboard($p, null, $r->query('campaignId') ? (int) $r->query('campaignId') : null, 100));
    }

    /** Test notification of a referral event template to the acting admin (appearance live preview helper). */
    public function previewNotification(Request $r): JsonResponse
    {
        if ($d = AdminAccess::deny($r, 'referral.view')) {
            return $d;
        }
        $event = (string) $r->input('event', 'referral.qualified');
        $def = Events::definition($event);
        if (! $def || ($def['category'] ?? '') !== 'referral') {
            return $this->fail('Unknown referral event', 422);
        }
        $tpl = Events::template($event, 'in_app', 'en');
        $vars = array_merge(['name' => 'Player'], (array) ($def['samples'] ?? []));

        return $this->ok(['subject' => Events::render((string) ($tpl['subject'] ?? ''), $vars), 'body' => Events::render((string) ($tpl['body'] ?? ''), $vars),
            'events' => collect(Events::catalog())->filter(fn ($d) => ($d['category'] ?? '') === 'referral')->keys()->values()]);
    }
}
