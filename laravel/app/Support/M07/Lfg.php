<?php

namespace App\Support\M07;

use App\Models\LfgApplication;
use App\Models\LfgPost;
use App\Models\User;
use App\Models\UserBlock;
use App\Support\Events;
use App\Support\M01\Tournament;
use App\Support\Settings;
use App\Support\Xp;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Module 07 — Squad Finder helpers shared by the player + admin controllers, the sweep command and SquadService:
 * settings access, text moderation (sanitize + word/link filter), block graph, public user cards, post serializer
 * and the post lifecycle side effects (cancel pending applications, notifications).
 */
class Lfg
{
    public const SITE = 'https://battleasia.gg';

    /** @var array<int, array<int,int>> per-request memo of block sets */
    private static array $blockMemo = [];

    // ------------------------------------------------------------------ settings

    public static function setting(string $key, mixed $default = null): mixed
    {
        return Settings::get('lfg.'.$key, $default);
    }

    public static function enabled(): bool
    {
        return Settings::enabled('lfg');
    }

    public static function squadsEnabled(): bool
    {
        return self::enabled() && (bool) self::setting('squads_enabled', true);
    }

    /** Game keys enabled for Squad Finder (subset of the M01 game keys). */
    public static function games(): array
    {
        $raw = self::setting('games', Tournament::GAME_KEYS);
        $out = array_values(array_intersect(Tournament::GAME_KEYS, is_array($raw) ? $raw : []));

        return $out ?: Tournament::GAME_KEYS;
    }

    public static function gameLabel(?string $key): string
    {
        return Tournament::GAME_LABELS[$key ?? ''] ?? 'Any game';
    }

    /** ['pubg' => ['IGL', ...], ...] cleaned (strings, unique, max 30 chars, max 12 per game). */
    public static function rolesPerGame(): array
    {
        $raw = self::setting('roles_per_game', []);
        $out = [];
        foreach (Tournament::GAME_KEYS as $g) {
            $list = is_array($raw) && isset($raw[$g]) && is_array($raw[$g]) ? $raw[$g] : [];
            $clean = [];
            foreach ($list as $r) {
                $r = trim(mb_substr(strip_tags((string) $r), 0, 30));
                if ($r !== '' && ! in_array($r, $clean, true)) {
                    $clean[] = $r;
                }
            }
            $out[$g] = array_slice($clean, 0, 12);
        }

        return $out;
    }

    public static function regions(): array
    {
        $raw = self::setting('regions', []);

        return array_values(array_filter(array_map(fn ($r) => trim(mb_substr((string) $r, 0, 20)), is_array($raw) ? $raw : [])));
    }

    /** [['code' => 'bn', 'label' => 'Bangla'], ...] from "code:Label" items. */
    public static function languages(): array
    {
        $raw = self::setting('languages', []);
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $item) {
            $parts = explode(':', (string) $item, 2);
            $code = strtolower(trim(substr($parts[0], 0, 10)));
            if ($code === '' || ! preg_match('/^[a-z-]+$/', $code)) {
                continue;
            }
            $out[] = ['code' => $code, 'label' => trim($parts[1] ?? $code) ?: $code];
        }

        return $out;
    }

    /** Max squad size for a mode (incl. substitutes). */
    public static function maxSquadSize(string $mode): int
    {
        $raw = self::setting('max_squad_size', ['duo' => 3, 'squad' => 6]);
        $v = is_array($raw) ? (int) ($raw[$mode] ?? $raw['squad'] ?? 6) : 6;

        return max(2, min(20, $v));
    }

    /** Settings + lists the player UI needs (create sheet, filters). */
    public static function clientConfig(): array
    {
        $ranks = Xp::ranks();
        $rankRows = [];
        foreach ($ranks as $i => $r) {
            $next = $ranks[$i + 1]['minLevel'] ?? null;
            $rankRows[] = ['key' => $r['key'], 'name' => $r['name'], 'tone' => $r['tone'], 'minLevel' => (int) $r['minLevel'], 'maxLevel' => $next !== null ? (int) $next - 1 : null];
        }
        $roles = self::rolesPerGame();

        return [
            'enabled' => self::enabled(),
            'squadsEnabled' => self::squadsEnabled(),
            'games' => array_map(fn ($g) => ['key' => $g, 'name' => self::gameLabel($g), 'roles' => $roles[$g] ?? []], self::games()),
            'modes' => LfgPost::MODES,
            'regions' => self::regions(),
            'languages' => self::languages(),
            'ranks' => $rankRows,
            'limits' => [
                'maxOpenPosts' => (int) self::setting('max_open_posts', 2),
                'postCooldownSeconds' => (int) self::setting('post_cooldown_seconds', 300),
                'maxPostsPerDay' => (int) self::setting('max_posts_per_day', 10),
                'defaultExpiryHours' => (int) self::setting('default_expiry_hours', 6),
                'maxExpiryHours' => (int) self::setting('max_expiry_hours', 48),
                'maxScheduleDays' => (int) self::setting('max_schedule_days', 7),
                'noteMax' => (int) self::setting('note_max_length', 280),
                'maxSlots' => (int) self::setting('max_slots', 4),
                'messageMax' => (int) self::setting('application_message_max', 160),
                'maxPendingApplications' => (int) self::setting('max_pending_applications', 10),
                'enforceLevelRange' => (bool) self::setting('enforce_level_range', true),
                'nameMin' => (int) self::setting('name_min', 3),
                'nameMax' => (int) self::setting('name_max', 24),
                'tagMax' => (int) self::setting('tag_max', 5),
                'logoMaxKb' => (int) self::setting('logo_max_kb', 512),
                'chatMax' => (int) self::setting('chat_max_length', 500),
                'maxSquadSize' => ['duo' => self::maxSquadSize('duo'), 'squad' => self::maxSquadSize('squad')],
                'inviteExpiryHours' => (int) self::setting('invite_expiry_hours', 72),
                'linkExpiryHours' => (int) self::setting('link_expiry_hours', 48),
            ],
            'serverTime' => now()->toIso8601String(),
        ];
    }

    // ------------------------------------------------------------------ moderation

    /**
     * Sanitize user text and run the admin word/link filter.
     * Returns [ok, cleanText, errorMessage]. Empty text is OK (callers check "required").
     */
    public static function clean(?string $text, int $max, bool $multiline = false): array
    {
        $t = strip_tags((string) $text);
        $t = html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = strip_tags($t);
        // drop control chars (keep \n when multiline), zero-width + bidi override chars
        $t = (string) preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', '', $t);
        $t = (string) preg_replace($multiline ? '/[^\P{C}\n]/u' : '/\p{C}/u', ' ', $t);
        $t = $multiline ? (string) preg_replace("/\n{3,}/", "\n\n", (string) preg_replace('/[ \t]+/', ' ', $t)) : (string) preg_replace('/\s+/u', ' ', $t);
        $t = trim($t);
        if (mb_strlen($t) > $max) {
            return [false, $t, "Keep it under {$max} characters"];
        }
        if ($t === '') {
            return [true, '', null];
        }
        if (self::setting('block_links', true) && self::hasLink($t)) {
            return [false, $t, 'Links and contact handles are not allowed here'];
        }
        $words = self::setting('word_filter', []);
        foreach (is_array($words) ? $words : [] as $w) {
            $pattern = self::wordPattern((string) $w);
            if ($pattern === null) {
                continue;
            }
            if (preg_match($pattern, $t)) {
                if (self::setting('filter_action', 'reject') !== 'mask') {
                    return [false, $t, 'Please keep it friendly — that wording is not allowed'];
                }
                $t = (string) preg_replace_callback($pattern, fn ($m) => str_repeat('*', max(3, mb_strlen($m[0]))), $t);
            }
        }

        return [true, $t, null];
    }

    public static function hasLink(string $t): bool
    {
        return (bool) preg_match(
            '~(https?://|www\.|t\.me/|telegram\.me|discord\.gg|discord\.com/invite|wa\.me|chat\.whatsapp|bit\.ly|tinyurl|'
            .'\b[a-z0-9-]{2,}\.(com|net|org|gg|io|me|xyz|link|ly|co|in|bd|info|site|online|app|shop|store|live|tv|top)\b)~i',
            $t
        );
    }

    /** Whole-word, case-insensitive pattern with common leetspeak swaps; null for empty words. */
    public static function wordPattern(string $word): ?string
    {
        $word = mb_strtolower(trim($word));
        if ($word === '' || mb_strlen($word) > 40) {
            return null;
        }
        $map = ['a' => '[a@4]', 'e' => '[e3]', 'i' => '[i1!l|]', 'o' => '[o0]', 's' => '[s$5]', 't' => '[t7]', 'g' => '[g9]', 'b' => '[b8]'];
        $body = '';
        foreach (mb_str_split($word) as $ch) {
            $body .= ($map[$ch] ?? preg_quote($ch, '~')).'+';
        }

        return '~(?<![\p{L}\p{N}])'.$body.'(?![\p{L}\p{N}])~iu';
    }

    // ------------------------------------------------------------------ blocks + users

    /** Ids the user blocked OR who blocked the user (both directions hide each other). */
    public static function blockedIds(int $userId): array
    {
        if (! isset(self::$blockMemo[$userId])) {
            $a = UserBlock::where('blocker_id', $userId)->pluck('blocked_id')->all();
            $b = UserBlock::where('blocked_id', $userId)->pluck('blocker_id')->all();
            self::$blockMemo[$userId] = array_values(array_unique(array_map('intval', array_merge($a, $b))));
        }

        return self::$blockMemo[$userId];
    }

    public static function isBlocked(int $a, int $b): bool
    {
        return in_array($b, self::blockedIds($a), true);
    }

    public static function forgetBlocks(): void
    {
        self::$blockMemo = [];
    }

    /**
     * Public cards (never email/phone/balance): id, username, displayName, avatar, level/rank.
     *
     * @param  array<int|string>  $ids
     * @return array<string, array<string,mixed>>
     */
    public static function userCards(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (! $ids) {
            return [];
        }
        $xp = Xp::publicFor($ids);
        $out = [];
        foreach (User::whereIn('id', $ids)->get(['id', 'username', 'display_name', 'avatar']) as $u) {
            $x = $xp[(string) $u->id] ?? null;
            $out[(string) $u->id] = [
                'id' => (string) $u->id,
                'username' => (string) $u->username,
                'displayName' => (string) ($u->display_name ?: $u->username),
                'avatar' => (string) ($u->avatar ?? ''),
                'level' => (int) ($x['level'] ?? 1),
                'rankName' => $x['rankName'] ?? null,
                'tone' => $x['tone'] ?? null,
            ];
        }

        return $out;
    }

    public static function userLevel(int $userId): int
    {
        return (int) (Xp::publicFor([$userId])[(string) $userId]['level'] ?? 1);
    }

    // ------------------------------------------------------------------ posts

    /** Status as seen right now (open posts past expiry read as expired before the sweep runs). */
    public static function effectiveStatus(LfgPost $p): string
    {
        if (in_array($p->status, ['open', 'filled'], true) && $p->expires_at && $p->expires_at->isPast()) {
            return 'expired';
        }

        return (string) $p->status;
    }

    /**
     * @param  array<string, array<string,mixed>>  $cards
     * @param  array<string, array<string,mixed>>  $myApps  post id => application row (viewer's)
     */
    public static function serializePost(LfgPost $p, ?int $viewerId, array $cards = [], array $myApps = [], array $squads = []): array
    {
        $ranks = Xp::ranks();
        $rankName = fn (?int $lv) => $lv ? Xp::rankFor($lv, $ranks)['name'] : null;
        $app = $myApps[(string) $p->id] ?? null;
        $squad = $p->squad_id ? ($squads[(string) $p->squad_id] ?? null) : null;

        return [
            'id' => (string) $p->id,
            'author' => $cards[(string) $p->user_id] ?? ['id' => (string) $p->user_id, 'username' => 'player', 'displayName' => 'Player', 'avatar' => '', 'level' => 1],
            'isMine' => $viewerId !== null && (int) $p->user_id === $viewerId,
            'game' => $p->game_key,
            'gameName' => self::gameLabel($p->game_key),
            'mode' => $p->mode,
            'roles' => array_values($p->roles_needed ?? []),
            'levelMin' => $p->level_min,
            'levelMax' => $p->level_max,
            'rankMin' => $rankName($p->level_min),
            'rankMax' => $rankName($p->level_max),
            'region' => $p->region,
            'language' => $p->language,
            'playAt' => $p->play_at?->toIso8601String(),
            'isNow' => $p->play_at === null || $p->play_at->lte(now()->addMinutes(30)),
            'voiceChat' => (bool) $p->voice_chat,
            'note' => (string) ($p->note ?? ''),
            'slots' => (int) $p->slots,
            'slotsFilled' => (int) $p->slots_filled,
            'slotsLeft' => max(0, (int) $p->slots - (int) $p->slots_filled),
            'status' => self::effectiveStatus($p),
            'expiresAt' => $p->expires_at?->toIso8601String(),
            'createdAt' => $p->created_at?->toIso8601String(),
            'squad' => $squad,
            'myApplication' => $app,
            'isDemo' => (bool) $p->is_demo,
        ];
    }

    /** Serialize a page of posts with batched user/squad/application lookups. */
    public static function serializePosts(iterable $posts, ?int $viewerId): array
    {
        $posts = collect($posts);
        if ($posts->isEmpty()) {
            return [];
        }
        $cards = self::userCards($posts->pluck('user_id')->all());
        $myApps = [];
        if ($viewerId) {
            foreach (LfgApplication::where('applicant_id', $viewerId)->whereIn('post_id', $posts->pluck('id'))->orderBy('id')->get() as $a) {
                $myApps[(string) $a->post_id] = ['id' => (string) $a->id, 'status' => $a->status, 'role' => $a->role];
            }
        }
        $squads = SquadService::miniCards($posts->pluck('squad_id')->filter()->all());

        return $posts->map(fn (LfgPost $p) => self::serializePost($p, $viewerId, $cards, $myApps, $squads))->values()->all();
    }

    /** Cancel every pending application of a post (post closed / expired / filled / removed). */
    public static function cancelPending(LfgPost $p, string $reason): int
    {
        return LfgApplication::where('post_id', $p->id)->where('status', 'pending')
            ->update(['status' => 'cancelled', 'status_reason' => mb_substr($reason, 0, 120), 'decided_at' => now(), 'updated_at' => now()]);
    }

    /** Notify without ever breaking the calling flow. */
    public static function notify(string $event, int $userId, array $data, ?string $key = null): void
    {
        try {
            Events::emit($event, $userId, $data, $key);
        } catch (Throwable $e) {
            Log::warning('M07 notify failed', ['event' => $event, 'user' => $userId, 'error' => $e->getMessage()]);
        }
    }

    public static function fmtWhen(?CarbonInterface $t): string
    {
        return $t ? $t->diffForHumans() : '';
    }
}
