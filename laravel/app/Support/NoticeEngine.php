<?php

namespace App\Support;

use App\Models\Notice;
use App\Models\NoticeUserState;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Module 08 — notice targeting, schedule + frequency evaluation and safe body rendering.
 * All targeting is evaluated server-side; the client only renders what this returns.
 */
class NoticeEngine
{
    public const BODY_MAX = 5000;

    /** Match statuses that count as "upcoming / live" for game targeting. */
    public const OPEN_MATCH_STATUSES = ['active', 'start'];

    /** @var array<int, array> per-request user context cache */
    private static array $ctxCache = [];

    // ------------------------------------------------------------------ auth

    /** Resolve the signed-in player from a bearer token / auth cookie without failing for guests. */
    public static function optionalUser(Request $request): ?User
    {
        $user = $request->attributes->get('authUser');
        if ($user instanceof User) {
            return $user;
        }
        $header = (string) $request->header('Authorization', '');
        $token = $header !== '' ? (str_starts_with($header, 'Bearer ') ? substr($header, 7) : $header) : null;
        $token = $token ?: $request->cookie(config('battleasia.cookie.access'));
        if (! $token || $token === 'null' || $token === 'undefined') {
            return null;
        }
        try {
            $payload = Jwt::verify($token);
        } catch (Throwable) {
            return null;
        }
        if (! $payload || empty($payload['userId']) || ($payload['typ'] ?? null) === 'refresh') {
            return null;
        }
        $user = User::find($payload['userId']);
        if (! $user || ! $user->status) {
            return null;
        }
        if (isset($payload['ver']) && (int) $payload['ver'] !== $user->tokenVersion()) {
            return null;
        }

        return $user;
    }

    // ------------------------------------------------------------------ queries

    /** Active + started + not expired. */
    public static function liveQuery(): Builder
    {
        $now = now();

        return Notice::query()
            ->where('active', true)
            ->where(fn ($q) => $q->whereNull('start_at')->orWhere('start_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('expire_at')->orWhere('expire_at', '>', $now));
    }

    /**
     * Live notices targeted at $user (or a guest when null), highest priority first.
     *
     * @return Collection<int, Notice>
     */
    public static function targetedLive(?User $user, ?string $placement = null): Collection
    {
        $rows = self::liveQuery()->orderByDesc('priority')->orderByDesc('id')->limit(300)->get();

        return $rows->filter(fn (Notice $n) => self::targets($n, $user, $placement))->values();
    }

    // ------------------------------------------------------------------ targeting

    /** Player facts used by targeting: level, tiers, games and matches played. */
    public static function userContext(User $user): array
    {
        if (isset(self::$ctxCache[$user->id])) {
            return self::$ctxCache[$user->id];
        }

        $level = null;
        $tiers = [$user->is_premium ? 'premium' : 'free'];
        $levelSource = 'none';
        try {
            // Module 4 (XP & levels) owns `user_levels`; it may not exist yet — guard every column.
            if (\Illuminate\Support\Facades\Cache::remember('m13:schema:user_levels.user_id', 3600, fn () => Schema::hasTable('user_levels') && Schema::hasColumn('user_levels', 'user_id'))) { // M13: cache schema probe
                $row = DB::table('user_levels')->where('user_id', $user->id)->first();
                if ($row) {
                    foreach (['level', 'current_level'] as $col) {
                        if (isset($row->{$col}) && is_numeric($row->{$col})) {
                            $level = (int) $row->{$col};
                            $levelSource = 'user_levels';
                            break;
                        }
                    }
                    foreach (['tier', 'rank_key', 'tier_key', 'rank_tier', 'tier_name'] as $col) {
                        if (! empty($row->{$col}) && is_string($row->{$col})) {
                            $tiers[] = strtolower(trim($row->{$col}));
                            break;
                        }
                    }
                } else {
                    $level = 0;
                    $levelSource = 'user_levels';
                }
            }
        } catch (Throwable) {
            // table being migrated by another module right now — treat as unknown level
        }

        $days = max(1, (int) Settings::get('notices.game_recent_days', 30));
        $since = now()->subDays($days);
        $matchIds = [];
        $gameIds = [];
        try {
            $rows = DB::table('match_participants as p')
                ->join('matches as m', 'm.id', '=', 'p.match_id')
                ->where('p.user_id', $user->id)
                ->orderByDesc('p.id')
                ->limit(2000)
                ->get(['p.match_id', 'm.game_id', 'm.status', 'p.joined_at', 'p.created_at']);
            foreach ($rows as $r) {
                $matchIds[(int) $r->match_id] = true;
                $joined = $r->joined_at ?? $r->created_at;
                $recent = $joined && strtotime((string) $joined) >= $since->getTimestamp();
                if ($recent || in_array((string) $r->status, self::OPEN_MATCH_STATUSES, true)) {
                    $gameIds[(int) $r->game_id] = true;
                }
            }
        } catch (Throwable) {
            // keep empty
        }

        return self::$ctxCache[$user->id] = [
            'level' => $level,
            'levelSource' => $levelSource,
            'tiers' => array_values(array_unique($tiers)),
            'gameIds' => array_keys($gameIds),
            'matchIds' => array_keys($matchIds),
        ];
    }

    public static function forgetContext(?int $userId = null): void
    {
        if ($userId === null) {
            self::$ctxCache = [];
        } else {
            unset(self::$ctxCache[$userId]);
        }
    }

    public static function targets(Notice $n, ?User $user, ?string $placement = null): bool
    {
        $c = (array) ($n->criteria ?: []);
        $placements = array_values(array_filter((array) ($c['placements'] ?? [])));
        if ($placement && $placements && ! in_array($placement, $placements, true)) {
            return false;
        }

        if ($n->audience === 'all') {
            return true;
        }
        if (! $user) {
            return false;
        }
        if ($n->audience === 'logged_in') {
            return true;
        }

        $ctx = self::userContext($user);
        switch ($n->audience) {
            case 'level':
                $lvl = (int) ($ctx['level'] ?? 0);
                $min = isset($c['min_level']) && $c['min_level'] !== null ? (int) $c['min_level'] : null;
                $max = isset($c['max_level']) && $c['max_level'] !== null ? (int) $c['max_level'] : null;
                if ($min !== null && $lvl < $min) {
                    return false;
                }
                if ($max !== null && $lvl > $max) {
                    return false;
                }

                return $min !== null || $max !== null;
            case 'tier':
                $want = array_map(fn ($t) => strtolower((string) $t), (array) ($c['tiers'] ?? []));

                return (bool) array_intersect($want, $ctx['tiers']);
            case 'game':
                $want = array_map('intval', (array) ($c['game_ids'] ?? []));

                return (bool) array_intersect($want, $ctx['gameIds']);
            case 'match':
                $want = array_map('intval', (array) ($c['match_ids'] ?? []));

                return (bool) array_intersect($want, $ctx['matchIds']);
        }

        return false;
    }

    /** Count of users a notice currently reaches (for admin stats; guests excluded). */
    public static function reach(Notice $n): ?int
    {
        $c = (array) ($n->criteria ?: []);
        $users = DB::table('users')->where('status', true);
        switch ($n->audience) {
            case 'all':
            case 'logged_in':
                return $users->count();
            case 'match':
                $ids = array_map('intval', (array) ($c['match_ids'] ?? []));

                return $ids ? (int) DB::table('match_participants')->whereIn('match_id', $ids)->distinct()->count('user_id') : 0;
            case 'game':
                $ids = array_map('intval', (array) ($c['game_ids'] ?? []));
                if (! $ids) {
                    return 0;
                }
                $since = now()->subDays(max(1, (int) Settings::get('notices.game_recent_days', 30)));

                return (int) DB::table('match_participants as p')->join('matches as m', 'm.id', '=', 'p.match_id')
                    ->whereIn('m.game_id', $ids)
                    ->where(fn ($q) => $q->whereIn('m.status', self::OPEN_MATCH_STATUSES)->orWhere('p.joined_at', '>=', $since)->orWhere('p.created_at', '>=', $since))
                    ->distinct()->count('p.user_id');
            case 'tier':
                $want = array_map('strtolower', (array) ($c['tiers'] ?? []));
                $only = array_diff($want, ['premium', 'free']);
                if ($only) {
                    return null; // custom tiers live in Module 4's table — not estimated here
                }
                if (in_array('premium', $want, true) && in_array('free', $want, true)) {
                    return $users->count();
                }

                return in_array('premium', $want, true) ? $users->where('is_premium', true)->count() : $users->where('is_premium', false)->count();
        }

        return null; // level: depends on Module 4 data
    }

    // ------------------------------------------------------------------ frequency

    /** Should a banner/modal be shown now given the user's state? */
    public static function frequencyAllows(Notice $n, ?NoticeUserState $s, ?CarbonInterface $now = null): bool
    {
        $now = $now ?: now();
        if (! $s) {
            return true;
        }
        switch ($n->frequency) {
            case 'every_hours':
                $hours = max(1, (int) ($n->frequency_hours ?: 24));
                if (! $s->last_shown_at) {
                    return true;
                }

                return $s->last_shown_at->lte($now->copy()->subHours($hours));
            case 'until_dismissed':
                return ! $s->dismissed_at || ! $n->dismissible;
            case 'once':
            default:
                return ! $s->seen_at && ! $s->dismissed_at;
        }
    }

    /** When will an every_hours notice next be eligible (for the client's timers)? */
    public static function nextEligibleAt(Notice $n, ?NoticeUserState $s): ?string
    {
        if ($n->frequency !== 'every_hours' || ! $s || ! $s->last_shown_at) {
            return null;
        }

        return $s->last_shown_at->copy()->addHours(max(1, (int) ($n->frequency_hours ?: 24)))->toIso8601String();
    }

    // ------------------------------------------------------------------ body + url

    /** Strip HTML, normalise newlines and length. Stored body is plain "markdown-lite" text. */
    public static function sanitizeBody(?string $body): string
    {
        $body = (string) $body;
        $body = preg_replace('/<\s*(script|style|iframe|object|embed)[^>]*>.*?<\s*\/\s*\1\s*>/is', '', $body) ?? '';
        $body = preg_replace('/<br\s*\/?>/i', "\n", $body) ?? '';
        $body = strip_tags($body);
        $body = html_entity_decode($body, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $body = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $body) ?? '';
        $body = preg_replace("/\n{3,}/", "\n\n", $body) ?? '';

        return mb_substr(trim($body), 0, self::BODY_MAX);
    }

    /** Markdown-lite -> safe HTML: **bold**, *italic*, `code`, [label](url), "- " lists, paragraphs, line breaks. */
    public static function renderBody(?string $body): string
    {
        $body = trim((string) $body);
        if ($body === '') {
            return '';
        }
        $blocks = preg_split("/\n{2,}/", $body) ?: [];
        $out = [];
        foreach ($blocks as $block) {
            $lines = explode("\n", $block);
            $isList = count(array_filter($lines, fn ($l) => preg_match('/^\s*[-*•]\s+/', $l))) === count($lines);
            if ($isList) {
                $items = array_map(fn ($l) => '<li>'.self::inline(preg_replace('/^\s*[-*•]\s+/', '', $l) ?? '').'</li>', $lines);
                $out[] = '<ul>'.implode('', $items).'</ul>';
            } else {
                $out[] = '<p>'.implode('<br>', array_map(fn ($l) => self::inline($l), $lines)).'</p>';
            }
        }

        return implode('', $out);
    }

    private static function inline(string $text): string
    {
        $s = htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $links = [];
        $s = preg_replace_callback('/\[([^\]]{1,120})\]\(([^)\s]{1,500})\)/', function ($m) use (&$links) {
            $url = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (self::actionUrlError($url) !== null) {
                return $m[1];
            }
            $external = ! str_starts_with($url, '/');
            $attrs = 'href="'.htmlspecialchars($url, ENT_QUOTES | ENT_HTML5, 'UTF-8').'"'.($external ? ' target="_blank" rel="noopener noreferrer"' : '');
            $key = "\u{E000}".count($links)."\u{E001}";
            $links[$key] = '<a '.$attrs.'>'.$m[1].'</a>';

            return $key;
        }, $s) ?? $s;
        $s = preg_replace('/`([^`]{1,200})`/', '<code>$1</code>', $s) ?? $s;
        $s = preg_replace('/\*\*([^*]{1,500})\*\*/', '<strong>$1</strong>', $s) ?? $s;
        $s = preg_replace('/(?<![\w*])\*([^*\n]{1,500})\*(?![\w*])/', '<em>$1</em>', $s) ?? $s;
        $s = preg_replace('/(?<![\w_])_([^_\n]{1,500})_(?![\w_])/', '<em>$1</em>', $s) ?? $s;

        return strtr($s, $links);
    }

    /** null when the URL is a safe internal path ("/user/play") or an https URL; otherwise an error message. */
    public static function actionUrlError(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        if (mb_strlen($url) > 500) {
            return 'Link is too long (max 500 characters).';
        }
        if (str_starts_with($url, '/')) {
            if (str_starts_with($url, '//') || preg_match('/[\s\\\\<>"\']/', $url)) {
                return 'Internal links must be a path like /user/play.';
            }

            return null;
        }
        $parts = parse_url($url);
        if (! $parts || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return 'Link must be an internal path (/user/...) or an https:// URL.';
        }
        if (preg_match('/[\s<>"\']/', $url)) {
            return 'Link contains invalid characters.';
        }

        return null;
    }

    // ------------------------------------------------------------------ presentation

    /** Player-facing shape. */
    public static function present(Notice $n, ?NoticeUserState $s = null): array
    {
        $url = $n->action_url ?: null;

        return [
            'id' => (string) $n->id,
            'title' => $n->title,
            'body' => (string) $n->body,
            'bodyHtml' => self::renderBody($n->body),
            'displayMode' => $n->display_mode,
            'type' => $n->type,
            'colour' => $n->colour,
            'icon' => $n->icon,
            'imageUrl' => $n->image_url ?: null,
            'actionLabel' => $n->action_label ?: null,
            'actionUrl' => $url,
            'actionExternal' => $url ? ! str_starts_with($url, '/') : false,
            'priority' => (int) $n->priority,
            'frequency' => $n->frequency,
            'frequencyHours' => $n->frequency === 'every_hours' ? (int) ($n->frequency_hours ?: 24) : null,
            'dismissible' => (bool) $n->dismissible,
            'essential' => $n->type === 'danger',
            'startAt' => $n->start_at?->toIso8601String(),
            'expireAt' => $n->expire_at?->toIso8601String(),
            'createdAt' => $n->created_at?->toIso8601String(),
            'state' => $s ? [
                'seenAt' => $s->seen_at?->toIso8601String(),
                'lastShownAt' => $s->last_shown_at?->toIso8601String(),
                'readAt' => $s->read_at?->toIso8601String(),
                'dismissedAt' => $s->dismissed_at?->toIso8601String(),
                'showCount' => (int) $s->show_count,
                'nextEligibleAt' => self::nextEligibleAt($n, $s),
            ] : null,
            'isRead' => (bool) ($s?->read_at),
        ];
    }

    public static function clientSettings(): array
    {
        return [
            'enabled' => Settings::enabled('notices'),
            'maxModalsPerSession' => (int) Settings::get('notices.max_modals_per_session', 1),
            'maxBanners' => (int) Settings::get('notices.max_banners', 3),
            'bannerPosition' => (string) Settings::get('notices.banner_position', 'below_header'),
            'gameplaySuppression' => (bool) Settings::get('notices.gameplay_suppression', true),
            'guestNotices' => (bool) Settings::get('notices.guest_notices', true),
            'pollMinutes' => (int) Settings::get('notices.poll_minutes', 5),
        ];
    }
}
