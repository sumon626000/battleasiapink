<?php

namespace App\Http\Controllers\Api\M04;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserLevel;
use App\Models\XpEvent;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\Settings;
use App\Support\Xp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** Module 04 — admin XP & Levels. All routes behind jwt.admin; permissions xp.view / xp.adjust / xp.edit. */
class XpAdminController extends Controller
{
    private function findUser(string $q): ?User
    {
        $q = trim($q);
        if ($q === '') {
            return null;
        }
        if (ctype_digit($q)) {
            return User::find((int) $q);
        }

        return User::where('email', mb_strtolower($q))->orWhere('username', $q)->first();
    }

    private function userCard(User $u): array
    {
        return [
            'id' => (string) $u->id, 'username' => $u->username, 'email' => $u->email, 'avatar' => $u->avatar ?? '',
        ];
    }

    /** GET /api/v3/xp/config — table + rules + settings version. */
    public function config(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'xp.view')) {
            return $deny;
        }
        $s = Settings::module('xp');

        return response()->json(['status' => true, 'data' => Xp::table() + [
            'rawLevels' => $s['levels'] ?? [], 'rawRanks' => $s['ranks'] ?? [], 'levelUpRewards' => $s['level_up_rewards'] ?? [],
            'notifyLevelUp' => (bool) ($s['notify_level_up'] ?? true), 'dayTimezone' => Xp::tz(),
            'version' => Settings::version('xp'),
            'stats' => [
                'players' => UserLevel::count(),
                'xpToday' => (int) XpEvent::where('created_at', '>=', Xp::dayStart())->where('amount', '>', 0)->sum('amount'),
                'events' => XpEvent::count(),
            ],
        ]]);
    }

    /** PUT /api/v3/xp/config — validated thresholds / ranks / level rewards, saved through the Settings Hub (versioned + audited). */
    public function updateConfig(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'xp.edit')) {
            return $deny;
        }
        $reason = trim((string) $request->input('reason', ''));
        $errors = [];
        if (mb_strlen($reason) < 3) {
            $errors['reason'] = 'A reason (min 3 characters) is required';
        }
        $values = [];
        if ($request->has('levels')) {
            $levels = $request->input('levels');
            if (! is_array($levels) || count($levels) < 2 || count($levels) > 500) {
                $errors['levels'] = 'Provide between 2 and 500 levels';
            } else {
                $clean = [];
                $prevXp = -1;
                foreach (array_values($levels) as $i => $row) {
                    $lv = (int) ($row['level'] ?? 0);
                    $xp = (int) ($row['xp'] ?? -1);
                    if ($lv !== $i + 1) {
                        $errors['levels'] = 'Levels must be numbered 1, 2, 3… without gaps (row '.($i + 1).')';
                        break;
                    }
                    if ($i === 0 && $xp !== 0) {
                        $errors['levels'] = 'Level 1 must start at 0 XP';
                        break;
                    }
                    if ($xp <= $prevXp || $xp > 100000000) {
                        $errors['levels'] = "Level {$lv}: XP must be higher than the previous level";
                        break;
                    }
                    $prevXp = $xp;
                    $clean[] = ['level' => $lv, 'xp' => $xp];
                }
                $values['levels'] = $clean;
            }
        }
        if ($request->has('ranks')) {
            $ranks = $request->input('ranks');
            $tones = ['bronze', 'silver', 'gold', 'platinum', 'diamond', 'master'];
            if (! is_array($ranks) || count($ranks) < 1 || count($ranks) > 20) {
                $errors['ranks'] = 'Provide between 1 and 20 ranks';
            } else {
                $clean = [];
                $keys = [];
                $mins = [];
                foreach (array_values($ranks) as $i => $r) {
                    $key = (string) ($r['key'] ?? '');
                    $name = trim((string) ($r['name'] ?? ''));
                    $min = (int) ($r['min_level'] ?? 0);
                    if (! preg_match('/^[a-z][a-z0-9_]{1,39}$/', $key) || isset($keys[$key])) {
                        $errors['ranks'] = 'Rank '.($i + 1).': key must be unique lower_snake (2–40 chars)';
                        break;
                    }
                    if ($name === '' || mb_strlen($name) > 40) {
                        $errors['ranks'] = 'Rank '.($i + 1).': name is required (max 40)';
                        break;
                    }
                    if ($min < 1 || isset($mins[$min])) {
                        $errors['ranks'] = "Rank {$name}: start level must be ≥ 1 and unique";
                        break;
                    }
                    $keys[$key] = true;
                    $mins[$min] = true;
                    $benefits = array_values(array_filter(array_map(fn ($b) => mb_substr(trim((string) $b), 0, 160), (array) ($r['benefits'] ?? [])), fn ($b) => $b !== ''));
                    $clean[] = [
                        'key' => $key, 'name' => $name, 'min_level' => $min,
                        'tone' => in_array($r['tone'] ?? '', $tones, true) ? $r['tone'] : 'bronze',
                        'badge' => mb_substr(trim((string) ($r['badge'] ?? '')), 0, 4) ?: mb_substr($name, 0, 1),
                        'benefits' => array_slice($benefits, 0, 10),
                    ];
                }
                if (! isset($errors['ranks']) && ! isset($mins[1])) {
                    $errors['ranks'] = 'One rank must start at level 1';
                }
                usort($clean, fn ($a, $b) => $a['min_level'] <=> $b['min_level']);
                $values['ranks'] = $clean;
            }
        }
        if ($request->has('levelUpRewards')) {
            $rw = $request->input('levelUpRewards');
            $clean = [];
            foreach (is_array($rw) ? $rw : [] as $r) {
                $lv = (int) ($r['level'] ?? 0);
                $bac = round((float) ($r['bac'] ?? 0), 2);
                if ($lv < 2 || $bac <= 0 || $bac > 100000) {
                    $errors['levelUpRewards'] = 'Each reward needs a level ≥ 2 and 0 < BAC ≤ 100000';
                    break;
                }
                $clean[$lv] = ['level' => $lv, 'bac' => $bac];
            }
            $values['level_up_rewards'] = array_values($clean);
        }
        if ($request->has('xpPerLevelAfterMax')) {
            $values['xp_per_level_after_max'] = (int) $request->input('xpPerLevelAfterMax');
        }
        if ($values === [] && $errors === []) {
            $errors['levels'] = 'Nothing to save';
        }
        if ($errors !== []) {
            return response()->json(['status' => false, 'message' => reset($errors), 'errors' => $errors], 422);
        }
        try {
            $res = Settings::update('xp', $values, $reason, AdminAccess::actorId($request), 'xp.config_updated');
        } catch (ValidationException $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage(), 'errors' => array_map(fn ($m) => is_array($m) ? $m[0] : $m, $e->errors())], 422);
        }

        return response()->json(['status' => true, 'data' => ['version' => $res['version'] ?? null, 'changed' => $res['changed'] ?? []]]);
    }

    /** GET /api/v3/xp/user?q=<id|username|email> — lookup with state + today. */
    public function user(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'xp.view')) {
            return $deny;
        }
        $u = $this->findUser((string) $request->query('q', ''));
        if (! $u) {
            return response()->json(['status' => false, 'message' => 'User not found'], 404);
        }

        return response()->json(['status' => true, 'data' => [
            'user' => $this->userCard($u), 'xp' => Xp::summary((int) $u->id), 'today' => Xp::today((int) $u->id),
            'ledgerTotal' => Xp::total((int) $u->id),
        ]]);
    }

    /** POST /api/v3/xp/adjust {user, amount, reason} — audited; never lowers the level. */
    public function adjust(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'xp.adjust')) {
            return $deny;
        }
        $errors = [];
        $u = $this->findUser((string) $request->input('user', ''));
        if (! $u) {
            $errors['user'] = 'User not found';
        }
        $raw = $request->input('amount');
        $amount = filter_var($raw, FILTER_VALIDATE_INT);
        if ($amount === false || $amount === 0 || abs((int) $amount) > 1000000) {
            $errors['amount'] = 'Amount must be a non-zero whole number between -1,000,000 and 1,000,000';
        }
        $reason = trim((string) $request->input('reason', ''));
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 300) {
            $errors['reason'] = 'Reason is required (5–300 characters)';
        }
        if ($errors !== []) {
            return response()->json(['status' => false, 'message' => reset($errors), 'errors' => $errors], 422);
        }
        $actor = AdminAccess::actorId($request);
        $idem = $request->header('Idempotency-Key') ?: $request->input('idempotencyKey');
        try {
            [$event, $before, $after] = Xp::adjust((int) $u->id, (int) $amount, $reason, $actor, $idem ? 'admin-adjust:'.mb_substr((string) $idem, 0, 120) : null);
        } catch (InvalidArgumentException $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage(), 'errors' => ['amount' => $e->getMessage()]], 422);
        }
        if ($event->wasRecentlyCreated) {
            Audit::log($actor, 'xp.adjusted', 'user', (string) $u->id,
                ['xp_total' => $before['total'], 'level' => $before['level']],
                ['xp_total' => $after['total'], 'level' => $after['level']],
                $reason, ['amount' => (int) $amount, 'xpEventId' => (string) $event->id]);
        }

        return response()->json(['status' => true, 'data' => [
            'event' => XpController::row($event, true), 'duplicate' => ! $event->wasRecentlyCreated,
            'before' => $before, 'after' => $after, 'user' => $this->userCard($u),
        ]]);
    }

    /** GET /api/v3/xp/history?user=&source=&page=&perPage= */
    public function history(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'xp.view')) {
            return $deny;
        }
        $q = XpEvent::query();
        if (($uq = (string) $request->query('user', '')) !== '') {
            $u = $this->findUser($uq);
            if (! $u) {
                return response()->json(['status' => true, 'data' => ['results' => [], 'total' => 0, 'page' => 1, 'perPage' => 25]]);
            }
            $q->where('user_id', $u->id);
        }
        if (($src = (string) $request->query('source', '')) !== '') {
            $src === 'admin' ? $q->where('reason', 'admin_adjust') : $q->where('source', $src);
        }
        $perPage = max(1, min(100, (int) $request->query('perPage', 25)));
        $page = max(1, (int) $request->query('page', 1));
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('id')->forPage($page, $perPage)->get();
        $names = User::whereIn('id', $rows->pluck('user_id')->unique())->pluck('username', 'id');

        return response()->json(['status' => true, 'data' => [
            'results' => $rows->map(fn ($e) => XpController::row($e, true) + ['username' => $names[$e->user_id] ?? null])->values(),
            'total' => $total, 'page' => $page, 'perPage' => $perPage,
        ]]);
    }

    /** GET /api/v3/xp/leaderboard?page=&perPage= — by lifetime XP. */
    public function leaderboard(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'xp.view')) {
            return $deny;
        }
        $perPage = max(1, min(100, (int) $request->query('perPage', 25)));
        $page = max(1, (int) $request->query('page', 1));
        $total = UserLevel::count();
        $rows = UserLevel::orderByDesc('xp_total')->orderByDesc('level')->orderBy('user_id')->forPage($page, $perPage)->get();
        $users = User::whereIn('id', $rows->pluck('user_id'))->get(['id', 'username', 'email', 'avatar'])->keyBy('id');
        $ranks = Xp::ranks();
        $out = [];
        foreach ($rows as $i => $r) {
            $rank = Xp::rankFor((int) $r->level, $ranks);
            $u = $users[$r->user_id] ?? null;
            $out[] = [
                'position' => ($page - 1) * $perPage + $i + 1, 'userId' => (string) $r->user_id, 'username' => $u?->username, 'email' => $u?->email,
                'avatar' => $u?->avatar ?? '', 'xp' => (int) $r->xp_total, 'level' => (int) $r->level, 'highestLevel' => (int) $r->highest_level,
                'rankKey' => $rank['key'], 'rankName' => $rank['name'], 'tone' => $rank['tone'], 'updatedAt' => $r->updated_at?->toIso8601String(),
            ];
        }

        return response()->json(['status' => true, 'data' => ['results' => $out, 'total' => $total, 'page' => $page, 'perPage' => $perPage]]);
    }
}
