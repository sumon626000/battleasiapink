<?php

namespace App\Http\Controllers\Api\M03;

use App\Http\Controllers\Controller;
use App\Models\EngagementMission;
use App\Models\EngagementRewardGrant;
use App\Models\MissionClaim;
use App\Models\User;
use App\Models\UserCoupon;
use App\Models\UserTicket;
use App\Support\M03\MissionClaimException;
use App\Support\M03\Missions;
use App\Support\M03\Rewards;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Module 03 — player missions API (jwt.auth). */
class MissionsController extends Controller
{
    private function user(Request $r): User
    {
        return $r->attributes->get('authUser');
    }

    /** GET /api/v2/missions */
    public function index(Request $request): JsonResponse
    {
        return response()->json(['status' => true, 'data' => Missions::overview($this->user($request))]);
    }

    /** POST /api/v2/missions/{id}/claim  (header Idempotency-Key recommended) */
    public function claim(Request $request, string $id): JsonResponse
    {
        $u = $this->user($request);
        $m = ctype_digit($id) ? EngagementMission::find((int) $id) : null;
        if (! $m) {
            return response()->json(['status' => false, 'message' => 'Mission not found', 'code' => 'not_found'], 404);
        }
        $idem = $request->header('Idempotency-Key') ?: $request->input('idempotencyKey');
        try {
            $res = Missions::claim($u, $m, $idem ? (string) $idem : null, $request->ip(), Missions::deviceHash($request));
        } catch (MissionClaimException $e) {
            return $e->toResponse();
        }
        $c = $res['claim'];

        return response()->json(['status' => true, 'message' => $c->status === 'held' ? 'Your claim is on hold for a quick review' : 'Reward credited', 'data' => [
            'claim' => Missions::presentClaim($c, $m->title),
            'duplicate' => $res['duplicate'],
            'held' => $c->status === 'held',
            'balanceAfter' => $res['balanceAfter'],
            'mission' => Missions::state($u, $m),
        ]]);
    }

    /** GET /api/v2/missions/rewards — my coupons, tickets, claim history, reward grants. */
    public function rewards(Request $request): JsonResponse
    {
        $u = $this->user($request);
        UserCoupon::where('user_id', $u->id)->where('status', 'active')->whereNotNull('expires_at')->where('expires_at', '<=', now())->update(['status' => 'expired', 'updated_at' => now()]);
        UserTicket::where('user_id', $u->id)->where('status', 'available')->whereNotNull('expires_at')->where('expires_at', '<=', now())->update(['status' => 'expired', 'updated_at' => now()]);

        $coupons = UserCoupon::where('user_id', $u->id)->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")->orderByDesc('id')->limit(50)->get()->map(fn ($c) => [
            'id' => (string) $c->id, 'code' => $c->code, 'type' => $c->type, 'value' => (float) $c->value, 'minSpend' => (float) $c->min_spend,
            'scope' => $c->scope, 'title' => $c->title, 'source' => $c->source, 'status' => $c->status,
            'expiresAt' => $c->expires_at?->toIso8601String(), 'usedAt' => $c->used_at?->toIso8601String(), 'createdAt' => $c->created_at?->toIso8601String(),
        ]);
        $tickets = UserTicket::where('user_id', $u->id)->orderByRaw("CASE WHEN status = 'available' THEN 0 ELSE 1 END")->orderByDesc('id')->limit(50)->get()->map(fn ($t) => [
            'id' => (string) $t->id, 'code' => $t->code, 'title' => $t->title, 'gameId' => $t->game_id ? (string) $t->game_id : null,
            'maxEntryFee' => (float) $t->max_entry_fee, 'source' => $t->source, 'status' => $t->status, 'usedMatchId' => $t->used_match_id ? (string) $t->used_match_id : null,
            'expiresAt' => $t->expires_at?->toIso8601String(), 'usedAt' => $t->used_at?->toIso8601String(), 'createdAt' => $t->created_at?->toIso8601String(),
        ]);
        $claims = MissionClaim::where('user_id', $u->id)->orderByDesc('id')->limit(30)->get();
        $titles = EngagementMission::whereIn('id', $claims->pluck('mission_id')->unique())->pluck('title', 'id');
        $grants = EngagementRewardGrant::where('user_id', $u->id)->orderByDesc('id')->limit(30)->get()->map(fn ($g) => [
            'id' => (string) $g->id, 'source' => $g->source, 'type' => $g->reward_type, 'amount' => (float) $g->amount, 'label' => $g->label,
            'createdAt' => $g->created_at?->toIso8601String(),
        ]);

        return response()->json(['status' => true, 'data' => [
            'serverTime' => now()->toIso8601String(),
            'coupons' => $coupons, 'tickets' => $tickets,
            'claims' => $claims->map(fn ($c) => [
                'id' => (string) $c->id, 'missionTitle' => $titles[$c->mission_id] ?? 'Mission', 'status' => $c->status,
                'rewards' => Rewards::present((array) $c->rewards),
                // players see a neutral hold message; the rejection reason written by staff is shown as-is
                'holdReason' => $c->status === 'held' ? 'Under review' : null,
                'reviewReason' => $c->status === 'rejected' ? $c->review_reason : null,
                'createdAt' => $c->created_at?->toIso8601String(), 'reviewedAt' => $c->reviewed_at?->toIso8601String(),
            ]),
            'grants' => $grants,
            'counts' => [
                'coupons' => $coupons->where('status', 'active')->count(),
                'tickets' => $tickets->where('status', 'available')->count(),
                'onHold' => $claims->where('status', 'held')->count(),
            ],
        ]]);
    }
}
