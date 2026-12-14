<?php

namespace App\Http\Controllers\Api\M04;

use App\Http\Controllers\Controller;
use App\Models\XpEvent;
use App\Support\Xp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Module 04 — player Level & XP endpoints. */
class XpController extends Controller
{
    /** GET /api/v2/xp/me — total, level, rank, progress to next, today's earned per source vs caps. */
    public function me(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $summary = Xp::summary((int) $user->id);

        return response()->json(['status' => true, 'data' => $summary + [
            'today' => Xp::today((int) $user->id),
            'enabled' => \App\Support\Settings::enabled('xp'),
        ]]);
    }

    /** GET /api/v2/xp/history?page=&perPage= — own XP ledger, newest first. */
    public function history(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        $perPage = max(1, min(50, (int) $request->query('perPage', 20)));
        $page = max(1, (int) $request->query('page', 1));
        $q = XpEvent::where('user_id', $user->id);
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('id')->forPage($page, $perPage)->get()->map(fn (XpEvent $e) => self::row($e, false));

        return response()->json(['status' => true, 'data' => ['results' => $rows, 'total' => $total, 'page' => $page, 'perPage' => $perPage]]);
    }

    /** GET /api/v2/xp/levels — public level/rank table + rules. */
    public function levels(): JsonResponse
    {
        return response()->json(['status' => true, 'data' => Xp::table()])->header('Cache-Control', 'public, max-age=60');
    }

    /** GET /api/v2/xp/users?ids=1,2,3 — public level badges for leaderboards/profiles (max 200 ids). */
    public function users(Request $request): JsonResponse
    {
        $ids = array_slice(array_filter(explode(',', (string) $request->query('ids', '')), 'ctype_digit'), 0, 200);

        return response()->json(['status' => true, 'data' => Xp::publicFor($ids)]);
    }

    public static function row(XpEvent $e, bool $admin): array
    {
        $meta = (array) ($e->meta ?? []);
        $source = $e->source ?? Xp::sourceFor((string) $e->reason) ?? ($meta['source'] ?? null);
        $out = [
            'id' => (string) $e->id,
            'amount' => (int) $e->amount,
            'reason' => (string) $e->reason,
            'source' => $source,
            'label' => Xp::LABELS[$source] ?? ucfirst(str_replace(['_', '.'], ' ', (string) $e->reason)),
            'capped' => $meta['capped'] ?? null,
            'requested' => isset($meta['requested']) ? (int) $meta['requested'] : null,
            'detail' => $meta['matchName'] ?? ($meta['note'] ?? null),
            'kills' => isset($meta['kills']) ? (int) $meta['kills'] : null,
            'createdAt' => $e->created_at?->toIso8601String(),
        ];
        if ($admin) {
            $out['idempotencyKey'] = $e->idempotency_key;
            $out['meta'] = $meta ?: null;
            $out['isDemo'] = (bool) ($e->is_demo ?? false);
            $out['userId'] = (string) $e->user_id;
        }

        return $out;
    }
}
