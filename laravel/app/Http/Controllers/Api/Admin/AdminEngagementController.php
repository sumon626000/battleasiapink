<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSettings;
use App\Models\EngagementBadge;
use App\Models\EngagementClaimOffer;
use App\Models\EngagementMission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminEngagementController extends Controller
{
    private function limit(Request $r): int
    {
        return max(1, min(200, (int) $r->query('limit', 50)));
    }

    // ---- serializers ------------------------------------------------------

    private function mission(EngagementMission $m): array
    {
        return [
            'id' => (string) $m->id,
            '_id' => (string) $m->id,
            'title' => $m->title,
            'description' => $m->description,
            'type' => $m->kind,
            'action' => $m->kind,
            'kind' => $m->kind,
            'targetCount' => (int) $m->target,
            'target' => (int) $m->target,
            'reward' => ['bacAmount' => (float) $m->reward_bac],
            'rewardBac' => (float) $m->reward_bac,
            'active' => (bool) $m->active,
            'createdAt' => $m->created_at?->toIso8601String(),
        ];
    }

    private function badge(EngagementBadge $b): array
    {
        return [
            'id' => (string) $b->id,
            '_id' => (string) $b->id,
            'title' => $b->title,
            'description' => $b->description,
            'key' => $b->icon,
            'criteria' => $b->description,
            'threshold' => (int) $b->threshold,
            'tier' => '',
            'icon' => $b->icon,
            'active' => (bool) $b->active,
            'createdAt' => $b->created_at?->toIso8601String(),
        ];
    }

    private function offer(EngagementClaimOffer $o): array
    {
        return [
            'id' => (string) $o->id,
            '_id' => (string) $o->id,
            'title' => $o->title,
            'description' => $o->description,
            'bacAmount' => (float) $o->bac_amount,
            'startsAt' => $o->starts_at?->toIso8601String(),
            'endsAt' => $o->ends_at?->toIso8601String(),
            'active' => (bool) $o->active,
            'maxClaims' => (int) ($o->max_claims ?? 0),
            'claimedCount' => (int) $o->claimed_count,
            'createdAt' => $o->created_at?->toIso8601String(),
        ];
    }

    // ---- missions (rendered by generic ListPage -> unwrapPage) -----------

    public function missionsIndex(Request $r): JsonResponse
    {
        $rows = EngagementMission::orderByDesc('id')->limit($this->limit($r))->get()
            ->map(fn ($m) => $this->mission($m))->all();

        return response()->json(['status' => true, 'data' => ['results' => $rows, 'total' => count($rows)]]);
    }

    public function missionsStore(Request $r): JsonResponse
    {
        $m = EngagementMission::create($this->missionInput($r));

        return response()->json(['status' => true, 'data' => $this->mission($m)], 201);
    }

    public function missionsUpdate(Request $r, int $id): JsonResponse
    {
        $m = EngagementMission::findOrFail($id);
        $m->update($this->missionInput($r, $m));

        return response()->json(['status' => true, 'data' => $this->mission($m)]);
    }

    public function missionsDestroy(int $id): JsonResponse
    {
        EngagementMission::whereKey($id)->delete();

        return response()->json(['status' => true]);
    }

    private function missionInput(Request $r, ?EngagementMission $m = null): array
    {
        $reward = $r->input('reward.bacAmount', $r->input('rewardBac', $m?->reward_bac ?? 0));

        return array_filter([
            'title' => $r->input('title', $m?->title),
            'description' => $r->input('description', $m?->description ?? ''),
            'reward_bac' => round((float) $reward, 2),
            'target' => (int) $r->input('targetCount', $r->input('target', $m?->target ?? 1)),
            'kind' => $r->input('type', $r->input('kind', $m?->kind ?? 'generic')),
            'active' => $r->boolean('active', $m?->active ?? true),
        ], fn ($v) => $v !== null);
    }

    // ---- badges (generic ListPage) ---------------------------------------

    public function badgesIndex(Request $r): JsonResponse
    {
        $rows = EngagementBadge::orderByDesc('id')->limit($this->limit($r))->get()
            ->map(fn ($b) => $this->badge($b))->all();

        return response()->json(['status' => true, 'data' => ['results' => $rows, 'total' => count($rows)]]);
    }

    public function badgesStore(Request $r): JsonResponse
    {
        $b = EngagementBadge::create($this->badgeInput($r));

        return response()->json(['status' => true, 'data' => $this->badge($b)], 201);
    }

    public function badgesUpdate(Request $r, int $id): JsonResponse
    {
        $b = EngagementBadge::findOrFail($id);
        $b->update($this->badgeInput($r, $b));

        return response()->json(['status' => true, 'data' => $this->badge($b)]);
    }

    public function badgesDestroy(int $id): JsonResponse
    {
        EngagementBadge::whereKey($id)->delete();

        return response()->json(['status' => true]);
    }

    private function badgeInput(Request $r, ?EngagementBadge $b = null): array
    {
        return array_filter([
            'title' => $r->input('title', $b?->title),
            'description' => $r->input('criteria', $r->input('description', $b?->description ?? '')),
            'threshold' => (int) $r->input('threshold', $b?->threshold ?? 1),
            'icon' => $r->input('key', $r->input('icon', $b?->icon ?? '')),
            'active' => $r->boolean('active', $b?->active ?? true),
        ], fn ($v) => $v !== null);
    }

    // ---- claim offers (ClaimOffersPage -> unwrapData, flat array) --------

    public function offersIndex(Request $r): JsonResponse
    {
        $rows = EngagementClaimOffer::orderByDesc('id')->limit($this->limit($r))->get()
            ->map(fn ($o) => $this->offer($o))->all();

        return response()->json(['status' => true, 'data' => $rows]);
    }

    public function offersStore(Request $r): JsonResponse
    {
        $o = EngagementClaimOffer::create($this->offerInput($r));

        return response()->json(['status' => true, 'data' => $this->offer($o)], 201);
    }

    public function offersUpdate(Request $r, int $id): JsonResponse
    {
        $o = EngagementClaimOffer::findOrFail($id);
        $o->update($this->offerInput($r, $o));

        return response()->json(['status' => true, 'data' => $this->offer($o)]);
    }

    public function offersDestroy(int $id): JsonResponse
    {
        EngagementClaimOffer::whereKey($id)->delete();

        return response()->json(['status' => true]);
    }

    private function offerInput(Request $r, ?EngagementClaimOffer $o = null): array
    {
        $max = $r->input('maxClaims', $o?->max_claims ?? 0);

        return array_filter([
            'title' => $r->input('title', $o?->title),
            'description' => $r->input('description', $o?->description ?? ''),
            'bac_amount' => round((float) $r->input('bacAmount', $o?->bac_amount ?? 0), 2),
            'starts_at' => $r->input('startsAt', $o?->starts_at?->toIso8601String()),
            'ends_at' => $r->input('endsAt', $o?->ends_at?->toIso8601String()),
            'max_claims' => (int) $max ?: null,
            'active' => $r->boolean('active', $o?->active ?? true),
        ], fn ($v) => $v !== null);
    }

    // ---- settings (GET/PUT, form 'engagement') ---------------------------

    public function settingsGet(): JsonResponse
    {
        $data = AppSettings::get('engagement', []) ?: [];
        $defaults = [
            'dailyBonusBac' => 5,
            'streakBonusBac' => 10,
            'referralCommissionRate' => 10,
            'missionsEnabled' => true,
            'badgesEnabled' => true,
            'leaderboardEnabled' => true,
        ];

        return response()->json(['status' => true, 'data' => array_merge($defaults, (array) $data)]);
    }

    public function settingsPut(Request $r): JsonResponse
    {
        $settings = AppSettings::global();
        $data = $settings->data ?? [];
        $incoming = $r->except(['_token', '_method']);
        $data['engagement'] = array_merge((array) ($data['engagement'] ?? []), $incoming);
        $settings->data = $data;
        $settings->save();

        return response()->json(['status' => true, 'data' => $data['engagement']]);
    }
}
