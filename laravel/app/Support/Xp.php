<?php

namespace App\Support;

use App\Models\BalanceHistory;
use App\Models\GameMatch;
use App\Models\LedgerEntry;
use App\Models\MatchParticipant;
use App\Models\User;
use App\Models\UserLevel;
use App\Models\XpEvent;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * XP ledger + Level & XP system (foundation stub M00, implemented by Module 04).
 *
 * - `xp_events` is the append-only source of truth (corrections are new negative rows). XP never mixes with BAC.
 * - `user_levels` is the materialised state: xp_total, level (never decreases), rank_key, highest_level.
 * - Rule-based sources (see SOURCES / config/modules/xp.php) get the admin-configured daily caps + cooldowns,
 *   applied server-side inside a per-user row lock. Capped awards are still recorded (amount 0, meta.capped)
 *   so the idempotency key is consumed and the player sees why in their history.
 *
 *   Xp::earn($userId, 'match_join', "match_join:{$matchId}:{$userId}");           // amount from the rule, returns awarded int
 *   Xp::award($userId, 'mission.completed', 50, "mission:{$id}:user:{$userId}");   // explicit amount (still capped if reason is a source)
 *   Xp::hook($userId, 'post_create', "post:{$postId}");                           // never throws (for one-line hooks in other flows)
 */
class Xp
{
    /** Rule-based sources (each has `<source>_xp`, `<source>_daily_cap`, `<source>_cooldown` settings). */
    public const SOURCES = ['match_join', 'match_win', 'kill', 'mission_complete', 'streak_day', 'post_create', 'referral_qualified', 'profile_complete'];

    /** Free-text reasons that map onto a rule source. */
    public const ALIASES = [
        'mission.completed' => 'mission_complete', 'mission.claimed' => 'mission_complete',
        'match.joined' => 'match_join', 'match.won' => 'match_win', 'match.kills' => 'kill',
        'streak.claimed' => 'streak_day', 'post.created' => 'post_create',
        'referral.qualified' => 'referral_qualified', 'profile.completed' => 'profile_complete',
    ];

    public const LABELS = [
        'match_join' => 'Match joined', 'match_win' => 'Match won', 'kill' => 'Kills', 'mission_complete' => 'Mission completed',
        'streak_day' => 'Daily streak', 'post_create' => 'Feed post', 'referral_qualified' => 'Qualified referral',
        'profile_complete' => 'Profile completed', 'admin' => 'Admin adjustment', 'legacy' => 'Earlier XP (migrated)',
    ];

    private static ?bool $hasSourceColumn = null;

    // ------------------------------------------------------------------ awarding

    /**
     * Insert an XP event (foundation signature, unchanged). With an idempotency key the call is safe to repeat
     * (returns the original row with `wasRecentlyCreated === false`). When `$reason` is a rule source (or an alias)
     * and `$amount > 0`, daily caps / cooldowns / module switch apply and the stored `amount` is what was actually
     * awarded (0 when capped; `meta.capped` says why). Negative amounts are corrections and are never capped.
     */
    public static function award(int $userId, string $reason, int $amount, ?string $idempotencyKey = null, array $meta = []): XpEvent
    {
        if ($reason === '') {
            throw new InvalidArgumentException('Xp::award requires a reason');
        }
        $key = $idempotencyKey !== null && $idempotencyKey !== '' ? Str::limit($idempotencyKey, 150, '') : null;
        if ($key !== null && ($existing = XpEvent::where('idempotency_key', $key)->first())) {
            $existing->wasRecentlyCreated = false;

            return $existing;
        }
        $source = self::sourceFor($reason) ?? (isset($meta['source']) && is_string($meta['source']) ? $meta['source'] : null);
        $source = $source !== null ? Str::limit($source, 40, '') : null;

        $levelUp = null;
        $event = DB::transaction(function () use ($userId, $reason, $amount, $key, $meta, $source, &$levelUp) {
            $state = self::lockState($userId);
            if ($key !== null && ($existing = XpEvent::where('idempotency_key', $key)->first())) {
                $existing->wasRecentlyCreated = false;

                return $existing;
            }

            $requested = $amount;
            $capped = null;
            if ($amount > 0 && in_array($source, self::SOURCES, true)) {
                [$amount, $capped] = self::applyLimits($userId, $source, $amount);
            }
            if ($capped !== null) {
                $meta['capped'] = $capped;
                $meta['requested'] = $requested;
            }

            $row = [
                'user_id' => $userId,
                'amount' => $amount,
                'reason' => Str::limit($reason, 100, ''),
                'idempotency_key' => $key,
                'meta' => $meta === [] ? null : json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
                'created_at' => now(),
            ];
            if (self::hasSourceColumn()) {
                $row['source'] = $source;
                $row['is_demo'] = ! empty($meta['demo']) || ($key !== null && str_starts_with($key, 'DEMO-'));
            }
            if ($key === null) {
                $id = DB::table('xp_events')->insertGetId($row);
            } else {
                // Row lock above serialises same-user calls; insertOrIgnore covers a cross-user key collision.
                if (DB::table('xp_events')->insertOrIgnore($row) === 0) {
                    $existing = XpEvent::where('idempotency_key', $key)->firstOrFail();
                    $existing->wasRecentlyCreated = false;

                    return $existing;
                }
                $id = (int) DB::table('xp_events')->where('idempotency_key', $key)->value('id');
            }

            if ($amount !== 0) {
                $state->xp_total = (int) $state->xp_total + $amount;
            }
            $levelUp = self::syncLevel($state);
            $state->save();

            $event = XpEvent::findOrFail($id);
            $event->wasRecentlyCreated = true;

            return $event;
        });

        if ($levelUp !== null) {
            DB::afterCommit(fn () => self::afterLevelUp($userId, $levelUp));
        }

        return $event;
    }

    /**
     * Award the configured rule amount for a source (× units, e.g. kills). Returns the XP actually awarded
     * (0 when capped, on cooldown, disabled, rule is 0, or the idempotency key was already used).
     */
    public static function earn(int $userId, string $source, ?string $idempotencyKey = null, array $meta = [], int $units = 1): int
    {
        $source = self::sourceFor($source) ?? $source;
        if (! in_array($source, self::SOURCES, true)) {
            throw new InvalidArgumentException("Unknown XP source: {$source}");
        }
        if ($units <= 0) {
            return 0;
        }
        $amount = self::rule($source)['xp'] * $units;
        if ($amount <= 0) {
            return 0;
        }
        if ($units > 1) {
            $meta['units'] = $units;
        }
        $event = self::award($userId, $source, $amount, $idempotencyKey, $meta);

        return $event->wasRecentlyCreated ? (int) $event->amount : 0;
    }

    /** Defensive wrapper for one-line hooks inside other modules' flows: never throws, logs failures. */
    public static function hook(int|string|null $userId, string $source, ?string $idempotencyKey = null, array $meta = [], int $units = 1): int
    {
        try {
            if (! $userId) {
                return 0;
            }

            return self::earn((int) $userId, $source, $idempotencyKey, $meta, $units);
        } catch (Throwable $e) {
            Log::warning('Xp hook failed', ['source' => $source, 'user' => $userId, 'key' => $idempotencyKey, 'error' => $e->getMessage()]);

            return 0;
        }
    }

    /**
     * Hook for a completed match (called after admin distributes winnings): match_win for placement #1 and kill XP
     * per participant, from the synced participant rows (falls back to the match result sheet). Never throws.
     */
    public static function hookMatchCompleted(int|string $matchId): void
    {
        try {
            $m = GameMatch::find($matchId);
            if (! $m) {
                return;
            }
            // The admin result sheet is authoritative; synced participant rows fill in anyone not on it.
            $parts = MatchParticipant::where('match_id', $m->id)->get();
            $rows = [];
            foreach ((array) $m->results as $r) {
                $r = (array) $r;
                $uid = (int) ($r['userId'] ?? 0);
                if (! $uid && ! empty($r['participantId'])) {
                    $uid = (int) ($parts->firstWhere('id', (int) $r['participantId'])?->user_id ?? 0);
                }
                if ($uid) {
                    $rows[$uid] = ['placement' => $r['placement'] ?? null, 'kills' => (int) ($r['kills'] ?? 0)];
                }
            }
            foreach ($parts as $p) {
                $rows[(int) $p->user_id] ??= ['placement' => $p->placement, 'kills' => (int) $p->kills];
            }
            $meta = ['matchId' => (string) $m->id, 'matchName' => $m->match_name];
            foreach ($rows as $uid => $r) {
                if ((int) ($r['placement'] ?? 0) === 1) {
                    self::hook($uid, 'match_win', "match_win:{$m->id}:{$uid}", $meta);
                }
                if ($r['kills'] > 0) {
                    self::hook($uid, 'kill', "match_kills:{$m->id}:{$uid}", $meta + ['kills' => $r['kills']], min(500, $r['kills']));
                }
            }
        } catch (Throwable $e) {
            Log::warning('Xp match hook failed', ['match' => $matchId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Admin adjustment (±). Audited by the caller's controller. Never lowers the level; refuses to push the total
     * below zero. Returns [event, before, after].
     *
     * @return array{0: XpEvent, 1: array, 2: array}
     */
    public static function adjust(int $userId, int $amount, string $reason, ?int $actorId, ?string $idempotencyKey = null): array
    {
        if ($amount === 0) {
            throw new InvalidArgumentException('Amount must not be zero');
        }
        $before = self::summary($userId);
        if ($before['total'] + $amount < 0) {
            throw new InvalidArgumentException('Adjustment would make the XP total negative (current total '.$before['total'].')');
        }
        $event = self::award($userId, 'admin_adjust', $amount, $idempotencyKey ?: 'admin-adjust:'.Str::uuid(), [
            'source' => 'admin', 'note' => Str::limit($reason, 300, ''), 'actorId' => $actorId,
        ]);

        return [$event, $before, self::summary($userId)];
    }

    /** Lifetime XP total for a user (sum of the ledger). */
    public static function total(int $userId): int
    {
        return (int) XpEvent::where('user_id', $userId)->sum('amount');
    }

    // ------------------------------------------------------------------ rules & tables

    public static function sourceFor(string $reason): ?string
    {
        $r = self::ALIASES[$reason] ?? $reason;

        return in_array($r, self::SOURCES, true) ? $r : null;
    }

    /** @return array{xp:int, cap:int, cooldown:int} */
    public static function rule(string $source): array
    {
        $s = Settings::module('xp');

        return [
            'xp' => max(0, (int) ($s["{$source}_xp"] ?? 0)),
            'cap' => max(0, (int) ($s["{$source}_daily_cap"] ?? 0)),
            'cooldown' => max(0, (int) ($s["{$source}_cooldown"] ?? 0)),
        ];
    }

    /** @return array<int, array{source:string,label:string,xp:int,dailyCap:int,cooldownSeconds:int}> */
    public static function rules(): array
    {
        $out = [];
        foreach (self::SOURCES as $src) {
            $r = self::rule($src);
            $out[] = ['source' => $src, 'label' => self::LABELS[$src], 'xp' => $r['xp'], 'dailyCap' => $r['cap'], 'cooldownSeconds' => $r['cooldown']];
        }

        return $out;
    }

    public static function globalCap(): int
    {
        return max(0, (int) Settings::get('xp.global_daily_cap', 1000));
    }

    /**
     * Sanitised thresholds: [level => min xp], level 1 = 0, strictly increasing levels, non-decreasing xp.
     *
     * @return array<int,int>
     */
    public static function thresholds(): array
    {
        $raw = Settings::get('xp.levels', []);
        $map = [1 => 0];
        if (is_array($raw)) {
            foreach ($raw as $i => $row) {
                if (is_array($row)) {
                    $lv = (int) ($row['level'] ?? 0);
                    $xp = (int) ($row['xp'] ?? $row['min_xp'] ?? 0);
                } else {
                    $lv = (int) $i + 1;
                    $xp = (int) $row;
                }
                if ($lv >= 2 && $lv <= 1000) {
                    $map[$lv] = max(0, $xp);
                }
            }
        }
        ksort($map);
        // Contiguous levels only; xp must not go down.
        $out = [];
        $prev = 0;
        $expect = 1;
        foreach ($map as $lv => $xp) {
            if ($lv !== $expect) {
                break;
            }
            $prev = $lv === 1 ? 0 : max($prev, $xp);
            $out[$lv] = $prev;
            $expect++;
        }

        return $out;
    }

    public static function stepAfterMax(): int
    {
        return max(0, (int) Settings::get('xp.xp_per_level_after_max', 1000));
    }

    /** Minimum total XP for a level (null = unreachable / beyond the table with no step). */
    public static function levelFloor(int $level, ?array $t = null): ?int
    {
        $t ??= self::thresholds();
        if ($level <= 1) {
            return 0;
        }
        if (isset($t[$level])) {
            return $t[$level];
        }
        $max = (int) array_key_last($t);
        $step = self::stepAfterMax();
        if ($step <= 0) {
            return null;
        }

        return $t[$max] + ($level - $max) * $step;
    }

    public static function levelForXp(int $xp, ?array $t = null): int
    {
        $t ??= self::thresholds();
        $level = 1;
        foreach ($t as $lv => $min) {
            if ($xp >= $min) {
                $level = $lv;
            }
        }
        $max = (int) array_key_last($t);
        $step = self::stepAfterMax();
        if ($level === $max && $step > 0 && $xp > $t[$max]) {
            $level += intdiv($xp - $t[$max], $step);
        }

        return $level;
    }

    /** @return array<int, array{key:string,name:string,minLevel:int,tone:string,badge:string,benefits:array<int,string>}> */
    public static function ranks(): array
    {
        $raw = Settings::get('xp.ranks', []);
        $tones = ['bronze', 'silver', 'gold', 'platinum', 'diamond', 'master'];
        $out = [];
        $seen = [];
        foreach (is_array($raw) ? $raw : [] as $r) {
            if (! is_array($r)) {
                continue;
            }
            $key = Str::slug((string) ($r['key'] ?? $r['name'] ?? ''), '_');
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = [
                'key' => Str::limit($key, 40, ''),
                'name' => Str::limit((string) ($r['name'] ?? Str::headline($key)), 40, ''),
                'minLevel' => max(1, (int) ($r['min_level'] ?? $r['minLevel'] ?? 1)),
                'tone' => in_array($r['tone'] ?? '', $tones, true) ? $r['tone'] : 'bronze',
                'badge' => Str::limit((string) ($r['badge'] ?? mb_substr((string) ($r['name'] ?? $key), 0, 1)), 4, ''),
                'benefits' => array_values(array_map(fn ($b) => Str::limit((string) $b, 160, ''), array_filter((array) ($r['benefits'] ?? []), 'is_scalar'))),
            ];
        }
        if ($out === []) {
            $out[] = ['key' => 'rookie', 'name' => 'Rookie', 'minLevel' => 1, 'tone' => 'bronze', 'badge' => 'R', 'benefits' => []];
        }
        usort($out, fn ($a, $b) => $a['minLevel'] <=> $b['minLevel']);
        $out[0]['minLevel'] = 1;

        return $out;
    }

    public static function rankFor(int $level, ?array $ranks = null): array
    {
        $ranks ??= self::ranks();
        $cur = $ranks[0];
        foreach ($ranks as $r) {
            if ($level >= $r['minLevel']) {
                $cur = $r;
            }
        }

        return $cur;
    }

    /** Public level table: levels with xp range + rank, ranks with level/xp ranges. */
    public static function table(): array
    {
        $t = self::thresholds();
        $ranks = self::ranks();
        $levels = [];
        foreach ($t as $lv => $min) {
            $next = self::levelFloor($lv + 1, $t);
            $levels[] = ['level' => $lv, 'xpMin' => $min, 'xpMax' => $next !== null ? max($min, $next - 1) : null, 'rankKey' => self::rankFor($lv, $ranks)['key']];
        }
        $maxLevel = (int) array_key_last($t);
        $rankRows = [];
        foreach ($ranks as $i => $r) {
            $nextMin = $ranks[$i + 1]['minLevel'] ?? null;
            $xpMin = self::levelFloor($r['minLevel'], $t);
            $xpNext = $nextMin !== null ? self::levelFloor($nextMin, $t) : null;
            $rankRows[] = $r + [
                'maxLevel' => $nextMin !== null ? $nextMin - 1 : null,
                'xpMin' => $xpMin,
                'xpMax' => $xpNext !== null ? $xpNext - 1 : null,
            ];
        }

        return [
            'levels' => $levels,
            'ranks' => $rankRows,
            'maxTableLevel' => $maxLevel,
            'xpPerLevelAfterMax' => self::stepAfterMax(),
            'rules' => self::rules(),
            'globalDailyCap' => self::globalCap(),
            'enabled' => Settings::enabled('xp'),
        ];
    }

    // ------------------------------------------------------------------ state

    /** Read-only summary (creates/backfills the row if missing, applies threshold changes upwards). */
    public static function summary(int $userId): array
    {
        $state = UserLevel::where('user_id', $userId)->first();
        $t = self::thresholds();
        if (! $state || self::levelForXp((int) $state->xp_total, $t) > (int) $state->level) {
            $levelUp = null;
            $state = DB::transaction(function () use ($userId, &$levelUp) {
                $s = self::lockState($userId);
                $levelUp = self::syncLevel($s);
                $s->save();

                return $s;
            });
            if ($levelUp !== null) {
                DB::afterCommit(fn () => self::afterLevelUp($userId, $levelUp));
            }
        }

        return self::present($state, $t);
    }

    public static function present(UserLevel $state, ?array $t = null): array
    {
        $t ??= self::thresholds();
        $ranks = self::ranks();
        $total = (int) $state->xp_total;
        $level = max(1, (int) $state->level);
        $floor = (int) self::levelFloor($level, $t);
        $next = self::levelFloor($level + 1, $t);
        $rank = self::rankFor($level, $ranks);
        $nextRank = null;
        foreach ($ranks as $r) {
            if ($r['minLevel'] > $level) {
                $nextRank = $r;
                break;
            }
        }
        $into = max(0, $total - $floor);
        $span = $next !== null ? max(1, $next - $floor) : 0;
        $pct = $next === null ? 100 : (int) floor(min(100, $into * 100 / $span));

        return [
            'total' => $total,
            'level' => $level,
            'highestLevel' => max($level, (int) $state->highest_level),
            'rank' => $rank,
            'nextRank' => $nextRank ? ['key' => $nextRank['key'], 'name' => $nextRank['name'], 'minLevel' => $nextRank['minLevel'], 'tone' => $nextRank['tone'],
                'xpRequired' => self::levelFloor($nextRank['minLevel'], $t)] : null,
            'progress' => [
                'levelXp' => $floor,
                'nextLevel' => $next !== null ? $level + 1 : null,
                'nextLevelXp' => $next,
                'xpIntoLevel' => $into,
                'xpForLevel' => $span,
                'xpToNext' => $next !== null ? max(0, $next - $total) : 0,
                'pct' => $pct,
            ],
            'levelUpAt' => $state->level_up_at?->toIso8601String(),
        ];
    }

    /** Today's earned XP per source vs caps (+ cooldown remaining). */
    public static function today(int $userId): array
    {
        $start = self::dayStart();
        $rows = XpEvent::where('user_id', $userId)->where('created_at', '>=', $start)->where('amount', '>', 0)
            ->whereNotNull('source')->whereIn('source', self::SOURCES)
            ->selectRaw('source, SUM(amount) as earned, MAX(created_at) as last_at')->groupBy('source')->get()->keyBy('source');
        $sources = [];
        $total = 0;
        foreach (self::SOURCES as $src) {
            $r = self::rule($src);
            $earned = (int) ($rows[$src]->earned ?? 0);
            $total += $earned;
            $cooldownLeft = 0;
            if ($r['cooldown'] > 0) {
                $last = XpEvent::where('user_id', $userId)->where('source', $src)->where('amount', '>', 0)->max('created_at');
                if ($last) {
                    $cooldownLeft = max(0, $r['cooldown'] - (now()->getTimestamp() - Carbon::parse($last)->getTimestamp()));
                }
            }
            $sources[] = [
                'source' => $src, 'label' => self::LABELS[$src], 'xp' => $r['xp'], 'earned' => $earned,
                'dailyCap' => $r['cap'], 'remaining' => $r['cap'] > 0 ? max(0, $r['cap'] - $earned) : null,
                'capReached' => $r['cap'] > 0 && $earned >= $r['cap'],
                'cooldownSeconds' => $r['cooldown'], 'cooldownRemaining' => $cooldownLeft,
            ];
        }
        $g = self::globalCap();

        return [
            'date' => Carbon::now(self::tz())->toDateString(),
            'timezone' => self::tz(),
            'resetsAt' => Carbon::now(self::tz())->addDay()->startOfDay()->toIso8601String(),
            'earned' => $total,
            'globalDailyCap' => $g,
            'globalRemaining' => $g > 0 ? max(0, $g - $total) : null,
            'sources' => $sources,
        ];
    }

    /** Public, privacy-safe level info for many users (leaderboards / profiles). Only reads existing rows. */
    public static function publicFor(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if ($ids === []) {
            return [];
        }
        $ranks = self::ranks();
        $out = [];
        foreach (UserLevel::whereIn('user_id', array_slice($ids, 0, 200))->get() as $s) {
            $r = self::rankFor((int) $s->level, $ranks);
            $out[(string) $s->user_id] = ['level' => (int) $s->level, 'xp' => (int) $s->xp_total, 'rankKey' => $r['key'], 'rankName' => $r['name'], 'tone' => $r['tone'], 'badge' => $r['badge']];
        }
        foreach ($ids as $id) {
            if (! isset($out[(string) $id])) {
                $r = $ranks[0];
                $out[(string) $id] = ['level' => 1, 'xp' => 0, 'rankKey' => $r['key'], 'rankName' => $r['name'], 'tone' => $r['tone'], 'badge' => $r['badge']];
            }
        }

        return $out;
    }

    public static function tz(): string
    {
        $tz = (string) (Settings::get('xp.day_timezone') ?: Settings::get('core.default_timezone') ?: config('app.timezone', 'UTC'));
        try {
            new \DateTimeZone($tz);

            return $tz;
        } catch (Throwable) {
            return 'UTC';
        }
    }

    public static function dayStart(): Carbon
    {
        return Carbon::now(self::tz())->startOfDay()->setTimezone(config('app.timezone', 'UTC'));
    }

    // ------------------------------------------------------------------ internals

    private static function hasSourceColumn(): bool
    {
        return self::$hasSourceColumn ??= Schema::hasColumn('xp_events', 'source');
    }

    /**
     * Create the user's level row if missing (backfilling legacy engagement XP once, idempotently) and lock it.
     * Must be called inside a transaction.
     */
    private static function lockState(int $userId): UserLevel
    {
        $state = UserLevel::where('user_id', $userId)->lockForUpdate()->first();
        if ($state) {
            return $state;
        }
        self::backfillLegacy($userId);
        $total = self::total($userId);
        $t = self::thresholds();
        $level = self::levelForXp($total, $t);
        DB::table('user_levels')->insertOrIgnore([
            'user_id' => $userId, 'xp_total' => $total, 'level' => $level, 'highest_level' => $level,
            'rank_key' => self::rankFor($level)['key'], 'created_at' => now(), 'updated_at' => now(),
        ]);

        return UserLevel::where('user_id', $userId)->lockForUpdate()->firstOrFail();
    }

    /** One-time import of the pre-M04 `user_engagement_state.xp` counter into the ledger (key-idempotent). */
    public static function backfillLegacy(int $userId): int
    {
        if (! Schema::hasTable('user_engagement_state')) {
            return 0;
        }
        $legacy = (int) DB::table('user_engagement_state')->where('user_id', $userId)->value('xp');
        if ($legacy <= 0) {
            return 0;
        }
        $row = [
            'user_id' => $userId, 'amount' => $legacy, 'reason' => 'legacy_engagement_xp',
            'idempotency_key' => "xp-backfill:engagement:{$userId}",
            'meta' => json_encode(['note' => 'Imported from the previous Earn XP counter']), 'created_at' => now(),
        ];
        if (self::hasSourceColumn()) {
            $row['source'] = 'legacy';
        }

        return DB::table('xp_events')->insertOrIgnore($row) > 0 ? $legacy : 0;
    }

    /** @return array{0:int,1:?string} [awardable amount, capped reason] */
    private static function applyLimits(int $userId, string $source, int $amount): array
    {
        if (! Settings::enabled('xp')) {
            return [0, 'disabled'];
        }
        $rule = self::rule($source);
        if ($rule['cooldown'] > 0) {
            $last = XpEvent::where('user_id', $userId)->where('source', $source)->where('amount', '>', 0)->max('created_at');
            if ($last && now()->getTimestamp() - Carbon::parse($last)->getTimestamp() < $rule['cooldown']) {
                return [0, 'cooldown'];
            }
        }
        $start = self::dayStart();
        $capped = null;
        if ($rule['cap'] > 0) {
            $today = (int) XpEvent::where('user_id', $userId)->where('source', $source)->where('created_at', '>=', $start)->where('amount', '>', 0)->sum('amount');
            $left = $rule['cap'] - $today;
            if ($left <= 0) {
                return [0, 'daily_cap'];
            }
            if ($amount > $left) {
                $amount = $left;
                $capped = 'daily_cap_partial';
            }
        }
        $global = self::globalCap();
        if ($global > 0) {
            $today = (int) XpEvent::where('user_id', $userId)->whereIn('source', self::SOURCES)->where('created_at', '>=', $start)->where('amount', '>', 0)->sum('amount');
            $left = $global - $today;
            if ($left <= 0) {
                return [0, 'global_daily_cap'];
            }
            if ($amount > $left) {
                $amount = $left;
                $capped = 'global_daily_cap_partial';
            }
        }

        return [$amount, $capped];
    }

    /** Recompute level (never down). Returns level-up info or null. */
    private static function syncLevel(UserLevel $state): ?array
    {
        $old = max(1, (int) $state->level);
        $oldRank = (string) ($state->rank_key ?: 'rookie');
        $computed = self::levelForXp((int) $state->xp_total);
        $new = max($old, $computed, (int) $state->highest_level);
        $ranks = self::ranks();
        $rank = self::rankFor($new, $ranks);
        $state->level = $new;
        $state->highest_level = max((int) $state->highest_level, $new);
        $state->rank_key = $rank['key'];
        if ($new <= $old) {
            return null;
        }
        $state->level_up_at = now();
        $prevRank = self::rankFor($old, $ranks);

        return [
            'from' => $old, 'to' => $new, 'xp' => (int) $state->xp_total,
            'rank' => $rank, 'previousRank' => $prevRank, 'rankChanged' => $prevRank['key'] !== $rank['key'] && $oldRank !== $rank['key'],
        ];
    }

    /** Post-commit side effects of a level-up: notifications + optional BAC rewards. Never throws. */
    private static function afterLevelUp(int $userId, array $up): void
    {
        if (Settings::get('xp.notify_level_up', true)) {
            try {
                Events::emit('xp.level_up', $userId, [
                    'level' => (string) $up['to'], 'previous_level' => (string) $up['from'], 'rank' => $up['rank']['name'],
                    'xp_total' => number_format($up['xp']), 'entity_type' => 'user_level', 'entity_id' => (string) $userId,
                ], "xp:level_up:{$userId}:{$up['to']}");
                if ($up['rankChanged']) {
                    Events::emit('xp.rank_up', $userId, [
                        'rank' => $up['rank']['name'], 'previous_rank' => $up['previousRank']['name'], 'level' => (string) $up['to'],
                        'benefits' => implode(' · ', $up['rank']['benefits']), 'entity_type' => 'user_level', 'entity_id' => (string) $userId,
                    ], "xp:rank_up:{$userId}:{$up['rank']['key']}");
                }
            } catch (Throwable $e) {
                Log::warning('Xp level-up notification failed', ['user' => $userId, 'error' => $e->getMessage()]);
            }
        }
        foreach ((array) Settings::get('xp.level_up_rewards', []) as $reward) {
            $lv = (int) ($reward['level'] ?? 0);
            $bac = round((float) ($reward['bac'] ?? 0), 2);
            if ($bac > 0 && $bac <= 100000 && $lv > $up['from'] && $lv <= $up['to']) {
                try {
                    self::creditLevelReward($userId, $lv, $bac);
                } catch (Throwable $e) {
                    Log::error('Xp level reward failed', ['user' => $userId, 'level' => $lv, 'error' => $e->getMessage()]);
                }
            }
        }
    }

    /** BAC level reward through the ledger (idempotent per user + level). */
    private static function creditLevelReward(int $userId, int $level, float $bac): void
    {
        $key = "xp-level-reward:{$userId}:{$level}";
        DB::transaction(function () use ($userId, $level, $bac, $key) {
            $user = User::whereKey($userId)->lockForUpdate()->first();
            if (! $user || LedgerEntry::where('idempotency_key', $key)->exists()) {
                return;
            }
            $before = (float) $user->balance;
            $user->balance = round($before + $bac, 2);
            $user->save();
            Ledger::transfer('platform:rewards', Ledger::userWallet($userId), $bac, $userId, 'xp_level_reward', (string) $level, $key);
            BalanceHistory::create([
                'user_id' => $userId, 'amount' => $bac, 'type' => 'engagement',
                'balance_before' => $before, 'balance_after' => $user->balance,
                'detail' => ['reason' => 'xp_level_reward', 'level' => $level],
            ]);
        });
    }
}
