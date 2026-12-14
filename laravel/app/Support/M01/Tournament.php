<?php

namespace App\Support\M01;

use App\Models\BalanceHistory;
use App\Models\Game;
use App\Models\GameMatch;
use App\Models\MatchParticipant;
use App\Models\MatchProof;
use App\Models\MatchProofEvent;
use App\Models\User;
use App\Models\UserGameIdentity;
use App\Support\Events;
use App\Support\Ledger;
use App\Support\Settings;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Module 01 — Tournament & Match System domain helpers.
 *
 * Small static hooks called from the existing GamesController / Admin MatchController (so those files only gain
 * one-line calls) plus the logic used by the M01 controllers and the `ba:match-reminders` command.
 * Every business rule comes from Settings (`config/modules/tournament.php`).
 */
class Tournament
{
    public const GAME_KEYS = ['pubg', 'freefire', 'cod', 'mlbb', 'valorant'];

    public const GAME_LABELS = [
        'pubg' => 'PUBG Mobile', 'freefire' => 'Free Fire', 'cod' => 'Call of Duty Mobile',
        'mlbb' => 'Mobile Legends', 'valorant' => 'Valorant Mobile',
    ];

    // ------------------------------------------------------------------ settings

    public static function setting(string $key, mixed $default = null): mixed
    {
        return Settings::get('tournament.'.$key, $default);
    }

    // ------------------------------------------------------------------ games

    /** Same mapping as the player web `gameKey()` (src/lib/games.ts). */
    public static function gameKey(?Game $g): string
    {
        if (! $g) {
            return 'arena';
        }
        $blob = strtolower($g->package_name.' '.$g->name.' '.$g->id_prefix);
        if (str_contains($blob, 'pubg') || str_contains($blob, 'tencent.ig')) {
            return 'pubg';
        }
        if (str_contains($blob, 'free fire') || str_contains($blob, 'freefire') || str_contains($blob, 'dts.')) {
            return 'freefire';
        }
        if (str_contains($blob, 'call of duty') || str_contains($blob, 'activision') || preg_match('/\bcod\b/', $blob)) {
            return 'cod';
        }
        if (str_contains($blob, 'valorant')) {
            return 'valorant';
        }
        if (str_contains($blob, 'legend')) {
            return 'mlbb';
        }

        return 'arena';
    }

    public static function gameKeyForMatch(GameMatch $m): string
    {
        static $cache = [];
        $id = (int) $m->game_id;
        if (! array_key_exists($id, $cache)) {
            $cache[$id] = self::gameKey(Game::find($id));
        }

        return $cache[$id];
    }

    /** solo|duo|squad (scoring/team size); rules also know tdm. */
    public static function mode(GameMatch $m): string
    {
        $t = strtolower((string) $m->team_type);

        return match (true) {
            str_contains($t, 'squad') || str_contains($t, '4') || str_contains($t, '5v5') => 'squad',
            str_contains($t, 'duo') || str_contains($t, '2') => 'duo',
            default => 'solo',
        };
    }

    // ------------------------------------------------------------------ times & deadlines

    public static function releaseMinutes(GameMatch $m): int
    {
        return $m->room_release_minutes !== null ? max(0, (int) $m->room_release_minutes) : (int) self::setting('room_release_minutes', 15);
    }

    /** @return array<string, CarbonInterface|null> */
    public static function times(GameMatch $m): array
    {
        $start = $m->match_schedule ? Carbon::parse($m->match_schedule) : null;
        $end = $m->ended_at ? Carbon::parse($m->ended_at)
            : ($start ? $start->copy()->addMinutes((int) self::setting('match_duration_minutes', 30)) : null);
        $disputeFrom = $m->results_published_at ? Carbon::parse($m->results_published_at) : $end;
        if ($disputeFrom && $end && $disputeFrom->lt($end)) {
            $disputeFrom = $end;
        }

        return [
            'startsAt' => $start,
            'roomReleaseAt' => $start?->copy()->subMinutes(self::releaseMinutes($m)),
            'joinClosesAt' => $start?->copy()->subMinutes((int) self::setting('join_close_minutes', 0)),
            'leaveCutoffAt' => $start?->copy()->subMinutes((int) self::setting('leave_cutoff_minutes', 30)),
            'endAt' => $end,
            'proofOpensAt' => $end,
            'proofClosesAt' => $end?->copy()->addMinutes((int) self::setting('proof_window_minutes', 120)),
            'disputeClosesAt' => $disputeFrom?->copy()->addMinutes((int) self::setting('dispute_window_minutes', 1440)),
        ];
    }

    public static function roomReleased(GameMatch $m): bool
    {
        if (in_array($m->status, ['start', 'complete'], true)) {
            return true;
        }
        $at = self::times($m)['roomReleaseAt'];

        return $at === null || now()->gte($at);
    }

    public static function proofWindowOpen(GameMatch $m): ?string
    {
        if ($m->status === 'cancel' || $m->entries_refunded) {
            return 'This match was cancelled';
        }
        $t = self::times($m);
        if ($t['proofOpensAt'] && now()->lt($t['proofOpensAt']) && $m->status !== 'complete' && ! $m->ended_at) {
            return 'Proof upload opens when the match ends ('.$t['proofOpensAt']->toIso8601String().')';
        }
        if ($t['proofClosesAt'] && now()->gt($t['proofClosesAt'])) {
            return 'The proof submission window closed at '.$t['proofClosesAt']->toIso8601String();
        }

        return null;
    }

    public static function disputeWindowOpen(GameMatch $m): ?string
    {
        $t = self::times($m);
        if ($t['endAt'] && now()->lt($t['endAt']) && ! $m->ended_at && ! in_array($m->status, ['complete', 'cancel'], true)) {
            return 'Disputes open after the match ends';
        }
        if ($t['disputeClosesAt'] && now()->gt($t['disputeClosesAt'])) {
            return 'The dispute window closed at '.$t['disputeClosesAt']->toIso8601String();
        }

        return null;
    }

    private static function iso(?CarbonInterface $c): ?string
    {
        return $c?->toIso8601String();
    }

    /** Extra (additive) fields merged into every match payload (web + Flutter keep their old fields). */
    public static function matchExtras(GameMatch $m, bool $withRules = true): array
    {
        $t = self::times($m);
        $out = [
            'gameKey' => self::gameKeyForMatch($m),
            'mode' => self::mode($m),
            'roomReleaseMinutes' => self::releaseMinutes($m),
            'roomReleaseMinutesOverride' => $m->room_release_minutes,
            'roomReleased' => self::roomReleased($m),
            'serverTime' => now()->toIso8601String(),
            'seriesKey' => $m->series_key,
            'roundNo' => $m->round_no,
            'roundLabel' => $m->round_label,
            'endedAt' => self::iso($m->ended_at ? Carbon::parse($m->ended_at) : null),
            'resultsPublishedAt' => self::iso($m->results_published_at ? Carbon::parse($m->results_published_at) : null),
        ];
        foreach ($t as $k => $v) {
            $out[$k] = self::iso($v);
        }
        if ($withRules) {
            $out['rulesList'] = self::rulesFor($m);
            $out['rulesOverride'] = $m->rules_override ?: null;
        }

        return $out;
    }

    // ------------------------------------------------------------------ rules

    /** 3–5 visual rules: match override → game+mode → game default → default+mode → default default. */
    public static function rulesFor(GameMatch $m): array
    {
        $override = $m->rules_override;
        if (is_array($override) && $override) {
            return self::cleanRules($override);
        }
        $rules = (array) self::setting('rules', []);
        $game = self::gameKeyForMatch($m);
        $modes = strtolower((string) $m->game_mode) === 'tdm' ? ['tdm', self::mode($m)] : [self::mode($m)];
        foreach ([$game, 'default'] as $g) {
            foreach ([...$modes, 'default'] as $mode) {
                $list = $rules[$g][$mode] ?? null;
                if (is_array($list) && $list) {
                    return self::cleanRules($list);
                }
            }
        }

        return [];
    }

    public static function cleanRules(array $list): array
    {
        $out = [];
        foreach ($list as $r) {
            if (! is_array($r) || trim((string) ($r['title'] ?? '')) === '') {
                continue;
            }
            $out[] = [
                'icon' => preg_replace('/[^a-z_-]/', '', strtolower((string) ($r['icon'] ?? 'shield'))) ?: 'shield',
                'title' => mb_substr(trim((string) $r['title']), 0, 80),
                'text' => mb_substr(trim((string) ($r['text'] ?? '')), 0, 300),
            ];
        }

        return array_slice($out, 0, 5);
    }

    // ------------------------------------------------------------------ identities

    public static function identityRule(string $gameKey): array
    {
        $rules = (array) self::setting('identity_rules', []);
        $r = is_array($rules[$gameKey] ?? null) ? $rules[$gameKey] : [];

        return [
            'gameKey' => $gameKey,
            'gameLabel' => self::GAME_LABELS[$gameKey] ?? ucfirst($gameKey),
            'uidLabel' => (string) ($r['uid_label'] ?? 'Game UID'),
            'uidRegex' => (string) ($r['uid_regex'] ?? '^[A-Za-z0-9#_.-]{4,40}$'),
            'uidHelp' => (string) ($r['uid_help'] ?? ''),
            'ignMin' => max(1, (int) ($r['ign_min'] ?? 2)),
            'ignMax' => min(64, max(1, (int) ($r['ign_max'] ?? 24))),
        ];
    }

    /** @return array<string,string> field => message (empty when valid) */
    public static function validateIdentity(string $gameKey, string $uid, string $ign): array
    {
        $rule = self::identityRule($gameKey);
        $errors = [];
        $regex = '~'.str_replace('~', '\~', $rule['uidRegex']).'~u';
        $ok = @preg_match($regex, $uid);
        if ($uid === '' || mb_strlen($uid) > 64) {
            $errors['uid'] = $rule['uidLabel'].' is required';
        } elseif ($ok === false) {
            Log::warning('M01 invalid identity regex for '.$gameKey);
        } elseif ($ok === 0) {
            $errors['uid'] = 'Invalid '.$rule['uidLabel'].($rule['uidHelp'] ? ' — '.$rule['uidHelp'] : '');
        }
        $len = mb_strlen($ign);
        if ($len < $rule['ignMin'] || $len > $rule['ignMax']) {
            $errors['ign'] = "In-game name must be {$rule['ignMin']}–{$rule['ignMax']} characters";
        } elseif (preg_match('/[\x00-\x1F<>]/u', $ign)) {
            $errors['ign'] = 'In-game name contains invalid characters';
        }

        return $errors;
    }

    /**
     * The player's identity for a game. With the legacy switch on, a valid profile `pubg_id` is copied into a PUBG
     * identity on first use (so the Android app and older accounts keep working).
     */
    public static function identityFor(User $user, string $gameKey, bool $allowLegacy = true): ?UserGameIdentity
    {
        $row = UserGameIdentity::where('user_id', $user->id)->where('game_key', $gameKey)->first();
        if ($row || ! $allowLegacy || $gameKey !== 'pubg' || ! self::setting('identity_legacy_pubg_id', true)) {
            return $row;
        }
        $uid = trim((string) $user->pubg_id);
        $ign = mb_substr(trim((string) ($user->display_name ?: $user->username)), 0, self::identityRule('pubg')['ignMax']);
        if ($uid === '' || self::validateIdentity('pubg', $uid, $ign)) {
            return null;
        }
        if (UserGameIdentity::where('game_key', 'pubg')->where('uid', $uid)->exists()) {
            return null; // uid claimed by someone else
        }
        try {
            return UserGameIdentity::create([
                'user_id' => $user->id, 'game_key' => 'pubg', 'game_id' => Game::where('package_name', 'com.tencent.ig')->value('id'),
                'uid' => $uid, 'ign' => $ign, 'status' => 'active', 'source' => 'legacy',
            ]);
        } catch (Throwable) {
            return UserGameIdentity::where('user_id', $user->id)->where('game_key', $gameKey)->first();
        }
    }

    public static function serializeIdentity(UserGameIdentity $i): array
    {
        $cooldown = (int) self::setting('identity_edit_cooldown_days', 7);
        $editableAt = ($cooldown > 0 && $i->last_changed_at) ? $i->last_changed_at->copy()->addDays($cooldown) : null;
        $lockedVerified = $i->status === 'verified' && self::setting('identity_edit_locked_when_verified', true);

        return [
            'id' => (string) $i->id,
            'gameKey' => $i->game_key,
            'gameLabel' => self::GAME_LABELS[$i->game_key] ?? $i->game_key,
            'gameId' => $i->game_id ? (string) $i->game_id : null,
            'uid' => $i->uid,
            'ign' => $i->ign,
            'status' => $i->status,
            'verified' => $i->status === 'verified',
            'verifiedAt' => $i->verified_at?->toIso8601String(),
            'rejectionReason' => $i->rejection_reason,
            'source' => $i->source,
            'editable' => ! $lockedVerified && (! $editableAt || now()->gte($editableAt)),
            'editableAt' => $lockedVerified ? null : $editableAt?->toIso8601String(),
            'lockedReason' => $lockedVerified ? 'verified' : (($editableAt && now()->lt($editableAt)) ? 'cooldown' : null),
            'createdAt' => $i->created_at?->toIso8601String(),
            'updatedAt' => $i->updated_at?->toIso8601String(),
        ];
    }

    // ------------------------------------------------------------------ join / leave hooks (GamesController)

    /**
     * Legacy client = a join / check-join request that does not carry the `confirmIdentity` parameter at all (the
     * live Android APK). With `tournament.legacy_clients_allowed` on, such joins skip the identity gate (pre-M01
     * behaviour). Web clients always send the parameter and keep the strict flow.
     */
    public static function isLegacyClient(\Illuminate\Http\Request $request): bool
    {
        return ! $request->has('confirmIdentity') && (bool) self::setting('legacy_clients_allowed', true);
    }

    /** Extra join check (null = OK). Also used by check-join. `$legacy` = older app without identity confirmation. */
    public static function joinBlocker(GameMatch $m, User $user, bool $legacy = false): ?string
    {
        $t = self::times($m);
        if ($t['joinClosesAt'] && (int) self::setting('join_close_minutes', 0) > 0 && now()->gte($t['joinClosesAt']) && $m->status === 'active') {
            return 'Registration closed at '.$t['joinClosesAt']->toIso8601String();
        }
        if (! $legacy && self::setting('identity_required', true)) {
            $key = self::gameKeyForMatch($m);
            if ($key !== 'arena') {
                $id = self::identityFor($user, $key);
                if (! $id) {
                    return 'Add your '.self::identityRule($key)['uidLabel'].' and in-game name before joining';
                }
                if ($id->status === 'rejected') {
                    return 'Your '.(self::GAME_LABELS[$key] ?? 'game').' UID was rejected — update it before joining';
                }
            }
        }

        return null;
    }

    /**
     * Inside the join transaction, right after the participant row is created: snapshot the confirmed identity,
     * write the entry-fee ledger movement + balance history. Idempotent per participant.
     */
    public static function afterJoin(GameMatch $m, MatchParticipant $p, User $user, float $balanceBefore, bool $confirmed): void
    {
        $key = self::gameKeyForMatch($m);
        $identity = $key !== 'arena' ? self::identityFor($user, $key) : null;
        if ($identity && $identity->status === 'rejected') {
            $identity = null; // only reachable for legacy clients (strict flow blocks rejected identities): keep the profile pubg_id
        }
        if ($identity) {
            $p->identity_id = $identity->id;
            $p->game_uid = $identity->uid;
            $p->game_ign = $identity->ign;
            $p->pubg_id = $identity->uid; // roster "game ID" column (legacy name) shows the confirmed per-game UID
        }
        if ($confirmed) {
            $p->identity_confirmed_at = now();
        }
        $p->save();

        $fee = round((float) $p->entry_fee, 2);
        if ($fee > 0) {
            Ledger::transfer(Ledger::userWallet($user->id), "match:{$m->id}:pool", $fee, (int) $user->id, 'match_join', (string) $m->id, "join-{$m->id}-{$p->id}");
            BalanceHistory::create([
                // type/reason follow the legacy contract the APK + shop history read (`withdraw` / `match_entry_fee`)
                'user_id' => $user->id, 'amount' => -$fee, 'type' => 'withdraw',
                'balance_before' => $balanceBefore, 'balance_after' => (float) $user->balance,
                'detail' => ['reason' => 'match_entry_fee', 'kind' => 'match_entry', 'matchId' => (string) $m->id, 'matchName' => $m->match_name, 'note' => (string) $m->match_name],
            ]);
        }

        self::emit('tournament.joined', (int) $user->id, $m, [
            'start_time' => $m->match_schedule ? Carbon::parse($m->match_schedule)->format('M j, g:i A').' UTC' : 'TBD',
            'entry_fee' => $fee > 0 ? number_format($fee, 2).' BAC' : 'Free',
            'uid' => (string) ($p->game_uid ?: '-'), 'ign' => (string) ($p->game_ign ?: $user->username),
        ], "match:{$m->id}:joined:{$p->id}");
    }

    /** Leave/refund cut-off (null = allowed). */
    public static function leaveBlocker(GameMatch $m): ?string
    {
        $t = self::times($m);
        if ($t['leaveCutoffAt'] && now()->gte($t['leaveCutoffAt'])) {
            $mins = (int) self::setting('leave_cutoff_minutes', 30);

            return "Leaving with a refund closed {$mins} minutes before the start (".$t['leaveCutoffAt']->toIso8601String().')';
        }

        return null;
    }

    /** Inside the leave transaction, before the participant row is deleted. */
    public static function afterLeave(GameMatch $m, MatchParticipant $p, User $user, float $balanceBefore): void
    {
        $fee = round((float) $p->entry_fee, 2);
        if ($fee <= 0) {
            return;
        }
        Ledger::transfer("match:{$m->id}:pool", Ledger::userWallet($user->id), $fee, (int) $user->id, 'match_leave_refund', (string) $m->id, "leave-{$m->id}-{$p->id}");
        BalanceHistory::create([
            'user_id' => $user->id, 'amount' => $fee, 'type' => 'deposit',
            'balance_before' => $balanceBefore, 'balance_after' => (float) $user->balance,
            'detail' => ['reason' => 'match_leave_refund', 'matchId' => (string) $m->id, 'matchName' => $m->match_name, 'note' => 'Refund - '.$m->match_name],
        ]);
        self::emit('tournament.refund', (int) $user->id, $m, ['amount' => number_format($fee, 2).' BAC', 'reason' => 'You left the match'], "match:{$m->id}:leave:{$p->id}");
    }

    /** M01 columns accepted from the admin match form (camelCase or snake_case). */
    public static function adminAttributes(\Illuminate\Http\Request $request): array
    {
        $a = \App\Support\Input::pick($request, ['room_release_minutes', 'rules_override', 'series_key', 'round_no', 'round_label']);
        if (array_key_exists('room_release_minutes', $a)) {
            $v = $a['room_release_minutes'];
            $a['room_release_minutes'] = ($v === null || $v === '') ? null : max(0, min(1440, (int) $v));
        }
        if (array_key_exists('rules_override', $a)) {
            $v = $a['rules_override'];
            if (is_string($v)) {
                $v = json_decode($v, true);
            }
            $a['rules_override'] = is_array($v) && $v ? self::cleanRules($v) : null;
        }
        if (array_key_exists('series_key', $a)) {
            $v = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($a['series_key'] ?? ''));
            $a['series_key'] = $v !== '' ? mb_substr($v, 0, 64) : null;
        }
        if (array_key_exists('round_no', $a)) {
            $a['round_no'] = ($a['round_no'] === null || $a['round_no'] === '') ? null : max(1, min(50, (int) $a['round_no']));
        }
        if (array_key_exists('round_label', $a)) {
            $v = trim((string) ($a['round_label'] ?? ''));
            $a['round_label'] = $v !== '' ? mb_substr($v, 0, 60) : null;
        }

        return $a;
    }

    /** Strip room secrets from a joined-player payload until the release time. */
    public static function gateRoom(GameMatch $m, array $data): array
    {
        if (! self::roomReleased($m)) {
            foreach (['roomId', 'password'] as $k) {
                if (array_key_exists($k, $data)) {
                    $data[$k] = '';
                }
            }
            if (array_key_exists('matchPrivateDescription', $data)) {
                $data['matchPrivateDescription'] = '';
            }
        }

        return $data;
    }

    // ------------------------------------------------------------------ admin flow hooks (Admin MatchController)

    /** After the admin result sheet is saved: stamp publish time + emit tournament.result_published once. */
    public static function afterResultsSaved(GameMatch $m): void
    {
        try {
            if (! $m->results || $m->results_published_at) {
                return;
            }
            $m->results_published_at = now();
            if (! $m->ended_at) {
                $m->ended_at = now();
            }
            $m->saveQuietly();
            foreach (MatchParticipant::where('match_id', $m->id)->get() as $p) {
                self::emit('tournament.result_published', (int) $p->user_id, $m, [
                    'placement' => $p->placement ? '#'.$p->placement : '-', 'kills' => (string) (int) $p->kills,
                ], "match:{$m->id}:results", 'result');
            }
        } catch (Throwable $e) {
            Log::error('M01 afterResultsSaved: '.$e->getMessage());
        }
    }

    /** Called before distribution; returns an error message when the payout must be blocked. */
    public static function payoutBlocker(GameMatch $m): ?string
    {
        if (! self::setting('require_verified_proof_for_payout', false)) {
            return null;
        }
        $missing = [];
        foreach ((array) $m->results as $r) {
            $r = (array) $r;
            $prize = (float) ($r['winPrize'] ?? 0) + (float) ($r['bonus'] ?? 0) + (float) ($r['placePoint'] ?? 0);
            if ($prize <= 0) {
                continue;
            }
            $uid = $r['userId'] ?? MatchParticipant::where('match_id', $m->id)->whereKey($r['participantId'] ?? 0)->value('user_id');
            if (! $uid || ! MatchProof::where('match_id', $m->id)->where('user_id', $uid)->whereIn('status', ['verified', 'credited'])->exists()) {
                $missing[] = (string) (($r['playerName'] ?? '') ?: $uid);
            }
        }

        return $missing ? 'Verified proof missing for: '.implode(', ', array_slice($missing, 0, 10)) : null;
    }

    /**
     * Inside the distribute-winnings transaction (after credits): verified proofs → credited, prize events.
     * Idempotent: only verified proofs move; event keys are per match/user.
     *
     * @param  array<int,float>  $credits  user_id => amount credited
     */
    public static function afterWinningsDistributed(GameMatch $m, array $credits): void
    {
        foreach (MatchProof::where('match_id', $m->id)->where('status', 'verified')->get() as $proof) {
            $amount = (float) ($credits[(int) $proof->user_id] ?? 0);
            self::transitionProof($proof, 'credited', null, 'system', $amount > 0 ? 'Prize '.number_format($amount, 2).' BAC credited' : 'Results settled', [
                'credited_at' => now(), 'credited_amount' => $amount,
            ]);
        }
        foreach ($credits as $userId => $amount) {
            if ($amount > 0) {
                self::emit('tournament.prize_credited', (int) $userId, $m, ['amount' => number_format($amount, 2).' BAC'], "match:{$m->id}:prize", 'wallet');
            }
        }
        if (! $m->results_published_at) {
            self::afterResultsSaved($m);
        }
    }

    /** After entries were refunded (match cancelled). Idempotent per match/user. */
    public static function afterRefund(GameMatch $m): void
    {
        try {
            foreach (MatchParticipant::where('match_id', $m->id)->get() as $p) {
                self::emit('tournament.cancelled', (int) $p->user_id, $m, [], "match:{$m->id}:cancelled");
                $fee = round((float) $p->entry_fee, 2);
                if ($fee > 0) {
                    self::emit('tournament.refund', (int) $p->user_id, $m, ['amount' => number_format($fee, 2).' BAC', 'reason' => 'Match cancelled'], "match:{$m->id}:refund:{$p->user_id}", 'wallet');
                }
            }
        } catch (Throwable $e) {
            Log::error('M01 afterRefund: '.$e->getMessage());
        }
    }

    // ------------------------------------------------------------------ proofs

    public static function transitionProof(MatchProof $proof, string $to, ?int $actorId, string $actorType, ?string $note = null, array $extra = []): MatchProof
    {
        $from = $proof->status;
        $proof->fill($extra);
        $proof->status = $to;
        $proof->save();
        MatchProofEvent::create([
            'proof_id' => $proof->id, 'from_status' => $from, 'to_status' => $to,
            'actor_id' => $actorId, 'actor_type' => $actorType, 'note' => $note, 'created_at' => now(),
        ]);

        return $proof;
    }

    public static function serializeProof(MatchProof $p, bool $admin = false): array
    {
        $out = [
            'id' => (string) $p->id,
            'matchId' => (string) $p->match_id,
            'participantId' => $p->participant_id ? (string) $p->participant_id : null,
            'userId' => (string) $p->user_id,
            'status' => $p->status,
            'files' => array_values((array) $p->files),
            'note' => $p->note ?: '',
            'reviewNote' => $p->review_note ?: '',
            'rejectionReason' => $p->rejection_reason ?: '',
            'submittedAt' => $p->submitted_at?->toIso8601String(),
            'reviewedAt' => $p->reviewed_at?->toIso8601String(),
            'creditedAt' => $p->credited_at?->toIso8601String(),
            'creditedAmount' => $p->credited_amount,
            'disputeId' => $p->dispute_id ? (string) $p->dispute_id : null,
            'submitCount' => (int) $p->submit_count,
            'isDemo' => (bool) $p->is_demo,
            'history' => $p->events()->get()->map(fn (MatchProofEvent $e) => [
                'from' => $e->from_status, 'to' => $e->to_status, 'actorType' => $e->actor_type,
                'actorId' => $admin && $e->actor_id ? (string) $e->actor_id : null,
                'note' => $e->note ?: '', 'at' => $e->created_at?->toIso8601String(),
            ])->all(),
        ];
        if ($admin) {
            $out['reviewerId'] = $p->reviewer_id ? (string) $p->reviewer_id : null;
        }

        return $out;
    }

    // ------------------------------------------------------------------ points table

    public static function scoringFor(string $mode): array
    {
        $all = (array) self::setting('scoring', []);
        $s = is_array($all[$mode] ?? null) ? $all[$mode] : (is_array($all['solo'] ?? null) ? $all['solo'] : []);

        return [
            'placement' => array_values(array_map('floatval', (array) ($s['placement'] ?? []))),
            'kill' => (float) ($s['kill'] ?? 1),
        ];
    }

    /** Result rows for a match: from match.results (admin sheet) else participant placement/kills. */
    private static function resultRows(GameMatch $m): array
    {
        $parts = MatchParticipant::where('match_id', $m->id)->get();
        $byId = $parts->keyBy(fn ($p) => (string) $p->id);
        $byUser = $parts->keyBy(fn ($p) => (string) $p->user_id);
        $rows = [];
        $seen = [];
        foreach ((array) $m->results as $r) {
            if (! is_array($r)) {
                continue;
            }
            $p = $byId->get((string) ($r['participantId'] ?? '')) ?? $byUser->get((string) ($r['userId'] ?? ''));
            $key = $p ? 'p'.$p->id : 'r'.count($rows);
            $seen[$key] = true;
            $rows[] = [
                'participantId' => $p ? (string) $p->id : (string) ($r['participantId'] ?? ''),
                'userId' => $p ? (string) $p->user_id : (string) ($r['userId'] ?? ''),
                'username' => (string) (($r['playerName'] ?? '') ?: ($p?->username ?: 'Player')),
                'avatar' => (string) (($r['avatar'] ?? '') ?: ($p?->avatar ?? '')),
                'gameUid' => (string) ($p?->game_uid ?: ($r['pubgId'] ?? ($p?->pubg_id ?? ''))),
                'ign' => (string) ($p?->game_ign ?? ''),
                'teamNo' => $p?->team_no ?? (isset($r['teamNo']) ? (int) $r['teamNo'] : null),
                'placement' => isset($r['placement']) && $r['placement'] !== null ? (int) $r['placement'] : ($p?->placement),
                'kills' => (int) ($r['kills'] ?? ($p?->kills ?? 0)),
            ];
        }
        foreach ($parts as $p) {
            if (isset($seen['p'.$p->id])) {
                continue;
            }
            $rows[] = [
                'participantId' => (string) $p->id, 'userId' => (string) $p->user_id, 'username' => $p->username ?: 'Player',
                'avatar' => $p->avatar ?: '', 'gameUid' => (string) ($p->game_uid ?: $p->pubg_id), 'ign' => (string) ($p->game_ign ?? ''),
                'teamNo' => $p->team_no, 'placement' => $p->placement, 'kills' => (int) $p->kills,
            ];
        }

        return $rows;
    }

    /**
     * Points table for one match. Solo: one row per player. Duo/Squad: grouped by team number (admin-assigned),
     * falling back to "same placement = same team"; placement points count once per team, kill points per kill.
     */
    public static function standings(GameMatch $m): array
    {
        $mode = self::mode($m);
        $scoring = self::scoringFor($mode);
        $rows = self::resultRows($m);
        $placePts = fn (?int $place) => ($place !== null && $place >= 1) ? (float) ($scoring['placement'][$place - 1] ?? 0) : 0.0;

        $groups = [];
        foreach ($rows as $r) {
            if ($mode === 'solo') {
                $gk = 'p'.$r['participantId'];
            } elseif ($r['teamNo']) {
                $gk = 't'.$r['teamNo'];
            } elseif ($r['placement']) {
                $gk = 'place'.$r['placement'];
            } else {
                $gk = 'p'.$r['participantId'];
            }
            $groups[$gk][] = $r;
        }

        $out = [];
        foreach ($groups as $gk => $members) {
            $placement = null;
            foreach ($members as $mm) {
                if ($mm['placement'] !== null && ($placement === null || $mm['placement'] < $placement)) {
                    $placement = (int) $mm['placement'];
                }
            }
            $kills = array_sum(array_column($members, 'kills'));
            $pp = $placePts($placement);
            $kp = round($kills * $scoring['kill'], 2);
            $teamNo = $members[0]['teamNo'] ?? null;
            $out[] = [
                'key' => $gk,
                'teamNo' => $teamNo,
                'name' => $mode === 'solo' ? $members[0]['username'] : ($teamNo ? 'Team '.$teamNo : ($placement ? 'Team #'.$placement : $members[0]['username'])),
                'placement' => $placement,
                'kills' => $kills,
                'placementPoints' => $pp,
                'killPoints' => $kp,
                'total' => round($pp + $kp, 2),
                'members' => array_map(fn ($mm) => [
                    'participantId' => $mm['participantId'], 'userId' => $mm['userId'], 'username' => $mm['username'],
                    'avatar' => $mm['avatar'], 'gameUid' => $mm['gameUid'], 'ign' => $mm['ign'], 'kills' => $mm['kills'],
                ], $members),
            ];
        }
        usort($out, fn ($a, $b) => [$b['total'], $b['kills'], $a['placement'] ?? 999] <=> [$a['total'], $a['kills'], $b['placement'] ?? 999]);
        foreach ($out as $i => &$row) {
            $row['rank'] = $i + 1;
        }
        unset($row);

        return [
            'matchId' => (string) $m->id,
            'mode' => $mode,
            'scoring' => $scoring,
            'hasResults' => (bool) array_filter($rows, fn ($r) => $r['placement'] !== null || $r['kills'] > 0),
            'rows' => $out,
        ];
    }

    /** Multi-round tournament (matches sharing series_key): rounds + cumulative standings. */
    public static function series(string $seriesKey): array
    {
        $matches = GameMatch::where('series_key', $seriesKey)->orderBy('round_no')->orderBy('match_schedule')->orderBy('id')->get();
        $rounds = [];
        $total = [];
        foreach ($matches as $m) {
            $st = self::standings($m);
            $rn = (int) ($m->round_no ?: 1);
            $rounds[$rn]['roundNo'] = $rn;
            $rounds[$rn]['label'] = $m->round_label ?: 'Round '.$rn;
            $rounds[$rn]['matches'][] = [
                'id' => (string) $m->id, 'matchName' => $m->match_name, 'status' => $m->status,
                'matchSchedule' => $m->match_schedule?->toIso8601String(),
                'top' => array_map(fn ($r) => ['name' => $r['name'], 'total' => $r['total'], 'rank' => $r['rank']], array_slice($st['rows'], 0, 4)),
                'hasResults' => $st['hasResults'],
            ];
            foreach ($st['rows'] as $r) {
                // cumulative identity: solo → user; team → team number (or name)
                $k = $st['mode'] === 'solo' ? 'u'.($r['members'][0]['userId'] ?? $r['key']) : ($r['teamNo'] ? 't'.$r['teamNo'] : 'n'.$r['name']);
                $total[$k] ??= ['key' => $k, 'name' => $r['name'], 'teamNo' => $r['teamNo'], 'matches' => 0, 'kills' => 0, 'placementPoints' => 0, 'killPoints' => 0, 'total' => 0, 'members' => $r['members']];
                $total[$k]['matches']++;
                $total[$k]['kills'] += $r['kills'];
                $total[$k]['placementPoints'] += $r['placementPoints'];
                $total[$k]['killPoints'] += $r['killPoints'];
                $total[$k]['total'] = round($total[$k]['total'] + $r['total'], 2);
            }
        }
        $table = array_values($total);
        usort($table, fn ($a, $b) => [$b['total'], $b['kills']] <=> [$a['total'], $a['kills']]);
        foreach ($table as $i => &$row) {
            $row['rank'] = $i + 1;
        }
        unset($row);
        ksort($rounds);

        return ['seriesKey' => $seriesKey, 'rounds' => array_values($rounds), 'standings' => $table, 'matchCount' => $matches->count()];
    }

    // ------------------------------------------------------------------ events

    /** Events::emit wrapper that never breaks the money/match flow. */
    public static function emit(string $event, int $userId, GameMatch $m, array $data, string $key, string $cta = 'detail'): void
    {
        try {
            $gameName = (string) (Game::whereKey($m->game_id)->value('name') ?? '');
            $url = match ($cta) {
                'result' => "https://battleasia.gg/user/play/{$m->id}/result",
                'wallet' => 'https://battleasia.gg/user/wallet',
                default => "https://battleasia.gg/user/play/{$m->id}/detail",
            };
            Events::emit($event, $userId, $data + [
                'match' => (string) $m->match_name, 'game' => $gameName,
                'entity_type' => 'match', 'entity_id' => (string) $m->id, 'cta_url' => $url,
            ], $key);
        } catch (Throwable $e) {
            Log::error("M01 emit {$event} failed: ".$e->getMessage());
        }
    }
}
