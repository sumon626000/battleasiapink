<?php

namespace App\Support\M17;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module 17 — global search. Portable MySQL/Postgres implementation: every term (with synonym alternates) must match
 * LOWER(column) LIKE %term% in one of the type's columns; candidates are scored in PHP (exact > prefix > word-prefix >
 * contains, title > other fields) × per-type weight (Settings Hub `search.weights`). No FULLTEXT index is required, which
 * keeps Bangla/Urdu/Chinese text working on MySQL (whose FULLTEXT tokenizer does not split those scripts).
 *
 * Access control: only public data. Tournaments = listed statuses only; players = active, not locked/deleted/admin,
 * not private (privacy.profile/searchable), never blocked pairs, only username/display name/avatar/level exposed and
 * never matched on email/phone/real name; squads = public + active; LFG = signed-in viewers only; help = published;
 * products = published (Module 11 tables, guarded with Schema::hasTable); pages = published CMS pages/games/legal.
 */
class Search
{
    public const TYPES = ['tournaments', 'games', 'players', 'squads', 'lfg', 'help', 'products', 'pages'];

    private const CANDIDATES = 60;

    public static function normalize(string $q): string
    {
        $q = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $q)));

        return mb_substr($q, 0, 100);
    }

    /** @return list<list<string>> each term with its alternates */
    public static function terms(string $norm): array
    {
        $groups = [];
        foreach ((array) Settings::get('search.synonyms', []) as $g) {
            if (is_array($g)) {
                $groups[] = array_values(array_filter(array_map(fn ($w) => self::normalize((string) $w), $g)));
            }
        }
        $terms = [];
        $rest = ' '.$norm.' ';
        // multi-word synonyms first ("free fire") so they are treated as one term
        foreach ($groups as $g) {
            foreach ($g as $w) {
                if (str_contains($w, ' ') && str_contains($rest, ' '.$w.' ')) {
                    $terms[] = $g;
                    $rest = str_replace(' '.$w.' ', ' ', $rest);
                }
            }
        }
        foreach (array_filter(explode(' ', trim($rest)), fn ($w) => $w !== '') as $w) {
            $alts = [$w];
            foreach ($groups as $g) {
                if (in_array($w, $g, true)) {
                    $alts = array_values(array_unique(array_merge($alts, $g)));
                }
            }
            $terms[] = $alts;
        }

        return array_slice($terms, 0, 6);
    }

    private static function like(string $s): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $s).'%';
    }

    /** Every term must match at least one column (any alternate). */
    private static function where($q, array $terms, array $cols): void
    {
        foreach ($terms as $alts) {
            $q->where(function ($w) use ($alts, $cols) {
                foreach ($cols as $c) {
                    foreach ($alts as $a) {
                        $w->orWhereRaw('LOWER('.$c.') LIKE ?', [self::like($a)]);
                    }
                }
            });
        }
    }

    private static function score(array $terms, string $norm, string $title, string $other = ''): float
    {
        $t = mb_strtolower($title);
        $s = 0.0;
        if ($t === $norm) {
            $s += 100;
        } elseif (str_starts_with($t, $norm)) {
            $s += 60;
        }
        foreach ($terms as $alts) {
            $best = 0;
            foreach ($alts as $a) {
                if (str_starts_with($t, $a)) {
                    $best = max($best, 30);
                } elseif (preg_match('/(^|[\s\-_.])'.preg_quote($a, '/').'/u', $t)) {
                    $best = max($best, 22);
                } elseif (str_contains($t, $a)) {
                    $best = max($best, 14);
                } elseif ($other !== '' && str_contains(mb_strtolower($other), $a)) {
                    $best = max($best, 6);
                }
            }
            $s += $best;
        }

        return $s;
    }

    public static function enabledTypes(?User $viewer): array
    {
        $types = array_values(array_intersect(self::TYPES, (array) Settings::get('search.indexed_types', self::TYPES)));
        if (! $viewer) {
            $types = array_values(array_diff($types, ['lfg']));
            if (Settings::get('search.players_require_login', false)) {
                $types = array_values(array_diff($types, ['players']));
            }
        }

        return $types;
    }

    /**
     * @return array{results:list<array>,total:int,counts:array<string,int>,page:int,perPage:int,pages:int,suggestions:array}
     */
    public static function run(string $q, string $type, string $sort, int $page, int $perPage, ?User $viewer, string $locale, array $filters = []): array
    {
        $norm = self::normalize($q);
        $terms = self::terms($norm);
        $types = self::enabledTypes($viewer);
        $weights = (array) Settings::get('search.weights', []);
        $all = [];
        $counts = [];
        foreach ($types as $t) {
            if ($type !== 'all' && $type !== $t) {
                continue;
            }
            $rows = self::provider($t, $terms, $viewer, $locale, $filters);
            $w = (float) ($weights[$t] ?? 1.0);
            if ($type === 'all' && $w <= 0) {
                continue;
            }
            $counts[$t] = count($rows);
            foreach ($rows as $r) {
                $r['score'] = round(self::score($terms, $norm, $r['title'], $r['_text'] ?? '') * max($w, 0.01) + ($r['_boost'] ?? 0), 2);
                unset($r['_text'], $r['_boost']);
                $all[] = $r;
            }
        }
        usort($all, function ($a, $b) use ($sort) {
            if ($sort === 'newest') {
                return strcmp((string) ($b['date'] ?? ''), (string) ($a['date'] ?? '')) ?: $b['score'] <=> $a['score'];
            }
            if ($sort === 'az') {
                return strcasecmp($a['title'], $b['title']);
            }

            return $b['score'] <=> $a['score'] ?: strcmp((string) ($b['date'] ?? ''), (string) ($a['date'] ?? ''));
        });
        $total = count($all);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);

        return ['results' => array_slice($all, ($page - 1) * $perPage, $perPage), 'total' => $total, 'counts' => $counts,
            'page' => $page, 'perPage' => $perPage, 'pages' => $pages, 'types' => $types,
            'suggestions' => $total === 0 ? self::noResultSuggestions($norm) : []];
    }

    /** Typeahead: best few per type. */
    public static function suggest(string $q, ?User $viewer, string $locale): array
    {
        $norm = self::normalize($q);
        $terms = self::terms($norm);
        $per = (int) Settings::get('search.suggest_per_type', 3);
        $out = [];
        foreach (self::enabledTypes($viewer) as $t) {
            $rows = self::provider($t, $terms, $viewer, $locale, [], 12);
            foreach ($rows as &$r) {
                $r['score'] = self::score($terms, $norm, $r['title'], $r['_text'] ?? '') + ($r['_boost'] ?? 0);
                unset($r['_text'], $r['_boost']);
            }
            unset($r);
            usort($rows, fn ($a, $b) => $b['score'] <=> $a['score']);
            $out = array_merge($out, array_slice($rows, 0, $per));
        }

        return $out;
    }

    /** "Did you mean" from known vocabulary (game names, synonyms, popular queries that had results) + popular searches. */
    public static function noResultSuggestions(string $norm): array
    {
        $vocab = [];
        foreach (DB::table('games')->where('status', 'active')->pluck('name') as $n) {
            $vocab[] = mb_strtolower((string) $n);
        }
        foreach ((array) Settings::get('search.synonyms', []) as $g) {
            foreach ((array) $g as $w) {
                $vocab[] = mb_strtolower((string) $w);
            }
        }
        if (Schema::hasTable('search_queries')) {
            foreach (DB::table('search_queries')->where('results', '>', 0)->where('created_at', '>=', now()->subDays(30))
                ->select('q_norm', DB::raw('count(*) as c'))->groupBy('q_norm')->orderByDesc('c')->limit(200)->pluck('q_norm') as $p) {
                $vocab[] = (string) $p;
            }
        }
        $best = [];
        foreach (array_unique($vocab) as $v) {
            if ($v === '' || $v === $norm || strlen($v) > 60 || strlen($norm) > 60) {
                continue;
            }
            $d = levenshtein($norm, $v);
            $limit = max(1, (int) floor(strlen($norm) / 3));
            if ($d <= $limit || (strlen($norm) >= 3 && str_starts_with($v, $norm))) {
                $best[$v] = $d;
            }
        }
        asort($best);

        return ['didYouMean' => array_slice(array_keys($best), 0, 3), 'popular' => array_values((array) Settings::get('search.popular_fallback', []))];
    }

    // ------------------------------------------------------------------ providers

    private static function provider(string $t, array $terms, ?User $viewer, string $locale, array $filters, int $limit = self::CANDIDATES): array
    {
        if (! $terms) {
            return [];
        }
        try {
            return match ($t) {
                'tournaments' => self::tournaments($terms, $filters, $limit),
                'games' => self::games($terms, $limit),
                'players' => self::players($terms, $viewer, $limit),
                'squads' => self::squads($terms, $limit),
                'lfg' => $viewer ? self::lfg($terms, $limit) : [],
                'help' => self::help($terms, $locale, $limit),
                'products' => self::products($terms, $limit),
                'pages' => Settings::get('cms.pages_in_search', true) ? self::pages($terms, $locale, $limit) : [],
                default => [],
            };
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    private static function tournaments(array $terms, array $filters, int $limit): array
    {
        $statuses = Settings::get('search.include_completed_tournaments', true) ? ['active', 'start', 'complete'] : ['active', 'start'];
        $q = DB::table('matches as m')->leftJoin('games as g', 'g.id', '=', 'm.game_id')->whereIn('m.status', $statuses)
            ->select('m.id', 'm.match_name', 'm.game_id', 'm.match_schedule', 'm.entry_fee', 'm.match_type', 'm.team_type', 'm.map', 'm.status', 'm.banner', 'm.prize_description', 'g.name as game_name', 'm.created_at');
        if (! empty($filters['game'])) {
            $q->where('m.game_id', (int) $filters['game']);
        }
        if (! empty($filters['status']) && in_array($filters['status'], ['upcoming', 'live', 'completed'], true)) {
            $q->where('m.status', ['upcoming' => 'active', 'live' => 'start', 'completed' => 'complete'][$filters['status']]);
        }
        self::where($q, $terms, ['m.match_name', 'g.name', 'm.map', 'm.team_type', 'm.prize_description']);

        return $q->orderByDesc('m.id')->limit($limit)->get()->map(fn ($m) => [
            'type' => 'tournaments', 'id' => (string) $m->id,
            'title' => $m->match_name ?: (($m->game_name ?: 'Match').' #'.$m->id),
            'subtitle' => trim(implode(' · ', array_filter([$m->game_name, ucfirst((string) $m->team_type), $m->map]))),
            'meta' => ['status' => ['active' => 'upcoming', 'start' => 'live', 'complete' => 'completed'][$m->status] ?? $m->status,
                'entryFee' => (float) $m->entry_fee, 'matchType' => $m->match_type, 'gameId' => (string) $m->game_id, 'schedule' => $m->match_schedule ? date(DATE_ATOM, strtotime($m->match_schedule)) : null],
            'image' => $m->banner ?: null,
            'url' => '/tournaments/'.$m->id, 'appUrl' => '/user/play/'.$m->id.'/detail',
            'date' => $m->match_schedule ?: $m->created_at,
            '_text' => trim($m->game_name.' '.$m->map.' '.$m->prize_description),
            '_boost' => $m->status === 'active' ? 8 : ($m->status === 'start' ? 10 : 0),
        ])->all();
    }

    private static function games(array $terms, int $limit): array
    {
        $q = DB::table('games')->where('status', 'active');
        self::where($q, $terms, ['name', 'id_prefix']);
        $slugs = DB::table('cms_entries')->where('type', 'game')->where('status', 'published')->pluck('key')->all();

        return $q->orderBy('id')->limit($limit)->get()->map(function ($g) use ($slugs) {
            $slug = \Illuminate\Support\Str::slug((string) $g->name);

            return ['type' => 'games', 'id' => (string) $g->id, 'title' => (string) $g->name, 'subtitle' => $g->coming_soon ? 'Coming soon' : null,
                'image' => $g->logo ?: ($g->image ?: null), 'meta' => ['comingSoon' => (bool) $g->coming_soon],
                'url' => in_array($slug, $slugs, true) ? '/games/'.$slug : '/user/play/'.$g->id, 'appUrl' => '/user/play/'.$g->id,
                'date' => null, '_boost' => 5];
        })->all();
    }

    /** Players: never matched on email/phone/real name; private and protected accounts excluded. */
    private static function players(array $terms, ?User $viewer, int $limit): array
    {
        $q = DB::table('users as u')->where('u.status', true)->whereNull('u.locked_at')
            ->where(fn ($w) => $w->whereNull('u.role_type')->orWhereNotIn('u.role_type', ['admin', 'official', 'agent']))
            ->select('u.id', 'u.username', 'u.display_name', 'u.avatar', 'u.privacy', 'u.is_premium', 'u.last_seen_at');
        if (Schema::hasTable('account_deletion_requests')) {
            $q->whereNotExists(fn (Builder $s) => $s->from('account_deletion_requests as d')->whereColumn('d.user_id', 'u.id')->whereIn('d.status', ['pending', 'approved', 'completed']));
        }
        if ($viewer) {
            $q->where('u.id', '!=', $viewer->id)
                ->whereNotExists(fn (Builder $s) => $s->from('user_blocks as b')->where(fn ($w) => $w->where(fn ($x) => $x->where('b.blocker_id', $viewer->id)->whereColumn('b.blocked_id', 'u.id'))
                    ->orWhere(fn ($x) => $x->where('b.blocked_id', $viewer->id)->whereColumn('b.blocker_id', 'u.id'))));
        }
        self::where($q, $terms, ['u.username', 'u.display_name']);
        $rows = $q->orderByDesc('u.last_seen_at')->limit($limit * 2)->get();
        $levels = Schema::hasTable('user_levels') ? DB::table('user_levels')->whereIn('user_id', $rows->pluck('id'))->pluck('level', 'user_id') : collect();
        $out = [];
        foreach ($rows as $u) {
            $p = is_string($u->privacy) ? (json_decode($u->privacy, true) ?: []) : (array) ($u->privacy ?? []);
            if (($p['profile'] ?? 'public') === 'private' || ($p['searchable'] ?? true) === false) {
                continue;
            }
            $out[] = ['type' => 'players', 'id' => (string) $u->id, 'title' => (string) $u->username, 'subtitle' => $u->display_name ?: null,
                'image' => $u->avatar ?: null, 'meta' => ['level' => isset($levels[$u->id]) ? (int) $levels[$u->id] : null, 'premium' => (bool) $u->is_premium],
                'url' => '/profile/'.$u->id, 'appUrl' => '/profile/'.$u->id, 'date' => null, '_text' => (string) $u->display_name];
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    private static function squads(array $terms, int $limit): array
    {
        if (! Schema::hasColumn('engagement_squads', 'privacy')) {
            return [];
        }
        $q = DB::table('engagement_squads')->where('privacy', 'public')->where('status', 'active');
        self::where($q, $terms, ['name', 'tag', 'game_key', 'description']);

        return $q->orderByDesc('win_count')->limit($limit)->get()->map(fn ($s) => [
            'type' => 'squads', 'id' => (string) $s->id, 'title' => (string) $s->name,
            'subtitle' => trim(($s->tag ? '['.$s->tag.'] ' : '').($s->game_key ? strtoupper((string) $s->game_key) : '').($s->recruiting ? ' · Recruiting' : '')),
            'image' => $s->logo ?: null, 'meta' => ['recruiting' => (bool) $s->recruiting, 'wins' => (int) $s->win_count, 'game' => $s->game_key],
            'url' => '/user/squads/'.$s->id, 'appUrl' => '/user/squads/'.$s->id, 'date' => $s->updated_at,
            '_text' => (string) $s->description, '_boost' => $s->recruiting ? 4 : 0,
        ])->all();
    }

    private static function lfg(array $terms, int $limit): array
    {
        if (! Schema::hasTable('lfg_posts')) {
            return [];
        }
        $q = DB::table('lfg_posts as p')->leftJoin('users as u', 'u.id', '=', 'p.user_id')->where('p.status', 'open')->where('p.expires_at', '>', now())
            ->select('p.id', 'p.game_key', 'p.mode', 'p.note', 'p.region', 'p.slots', 'p.slots_filled', 'p.created_at', 'u.username');
        self::where($q, $terms, ['p.note', 'p.game_key', 'p.mode', 'p.region']);

        return $q->orderByDesc('p.id')->limit($limit)->get()->map(fn ($p) => [
            'type' => 'lfg', 'id' => (string) $p->id, 'title' => trim(strtoupper((string) $p->game_key).' · '.ucfirst((string) $p->mode).' — '.($p->note ? mb_substr((string) $p->note, 0, 60) : 'Looking for players')),
            'subtitle' => trim(($p->username ? '@'.$p->username.' · ' : '').max(0, $p->slots - $p->slots_filled).' slot(s)'.($p->region ? ' · '.$p->region : '')),
            'image' => null, 'meta' => ['game' => $p->game_key, 'mode' => $p->mode],
            'url' => '/user/lfg?post='.$p->id, 'appUrl' => '/user/lfg?post='.$p->id, 'date' => $p->created_at, '_text' => (string) $p->note,
        ])->all();
    }

    private static function help(array $terms, string $locale, int $limit): array
    {
        if (! Schema::hasTable('help_articles')) {
            return [];
        }
        $q = DB::table('help_articles')->where('is_published', true);
        self::where($q, $terms, ['search_text']);

        return $q->orderByDesc('is_featured')->orderByDesc('views')->limit($limit)->get()->map(function ($a) use ($locale) {
            $tr = (array) ((json_decode((string) $a->translations, true) ?: [])[$locale] ?? []);
            $title = ($tr['title'] ?? '') ?: $a->title;
            $body = ($tr['body'] ?? '') ?: $a->body;

            return ['type' => 'help', 'id' => (string) $a->id, 'title' => (string) $title,
                'subtitle' => Markdown::plain(strip_tags((string) (($tr['excerpt'] ?? '') ?: ($a->excerpt ?: $body))), 140),
                'image' => null, 'meta' => ['featured' => (bool) $a->is_featured],
                'url' => '/help/'.$a->slug, 'appUrl' => '/user/support/articles/'.$a->slug, 'date' => $a->updated_at,
                '_text' => mb_substr((string) $a->search_text, 0, 4000), '_boost' => $a->is_featured ? 3 : 0];
        })->all();
    }

    private static function products(array $terms, int $limit): array
    {
        if (! Schema::hasTable('market_products')) {
            return [];
        }
        // W3: the storefront off switch hides products from search too.
        if (class_exists(\App\Support\M11\Catalog::class) && ! Settings::enabled('marketplace')) {
            return [];
        }
        $tpl = (string) Settings::get('search.product_url_template', 'https://shop.battleasia.gg/user/store/p/{slug}');
        // W3: reuse M11's own visibility rule (status active + publish_at + active category chain) when available.
        $q = class_exists(\App\Support\M11\Catalog::class)
            ? \App\Support\M11\Catalog::visibleProducts()->toBase()
            : DB::table('market_products')->whereIn('status', ['published', 'active', 'live'])
                ->where(fn ($w) => $w->whereNull('publish_at')->orWhere('publish_at', '<=', now()));
        self::where($q, $terms, ['name', 'subtitle', 'sku', 'platform', 'region']);

        return $q->orderByDesc('is_featured')->orderByDesc('sold_count')->limit($limit)->get()->map(fn ($p) => [
            'type' => 'products', 'id' => (string) $p->id, 'title' => (string) $p->name, 'subtitle' => $p->subtitle ?: null,
            'image' => $p->image ?: null, 'meta' => ['featured' => (bool) $p->is_featured, 'rating' => (float) $p->rating_avg],
            'url' => str_replace(['{slug}', '{id}'], [$p->slug, $p->id], $tpl), 'appUrl' => null, 'external' => true, 'date' => $p->updated_at,
            '_text' => (string) $p->description, '_boost' => $p->is_featured ? 4 : 0,
        ])->all();
    }

    private static function pages(array $terms, string $locale, int $limit): array
    {
        $q = DB::table('cms_entries')->whereIn('type', ['page', 'game', 'legal'])->where('status', 'published')->whereNotNull('published_revision_id');
        self::where($q, $terms, ['search_text', 'title']);
        $rows = $q->limit($limit)->get();
        $out = [];
        foreach ($rows as $row) {
            $e = (new \App\Models\CmsEntry)->newFromBuilder($row);
            $rev = \App\Models\CmsRevision::find($e->published_revision_id);
            if (! $rev) {
                continue;
            }
            $loc = Cms::localize($e->type, (array) $rev->content, (array) ($rev->seo ?? []), $locale);
            $f = $loc['fields'];
            $out[] = ['type' => 'pages', 'id' => (string) $e->id, 'title' => (string) ($f['title'] ?? $e->title),
                'subtitle' => Markdown::plain((string) ($f['subtitle'] ?? $f['tagline'] ?? $f['lead'] ?? $f['body'] ?? ''), 140),
                'image' => ($f['image'] ?? '') ?: null, 'meta' => ['kind' => $e->type], 'url' => Cms::urlFor($e), 'appUrl' => null,
                'date' => $e->published_at, '_text' => mb_substr((string) $e->search_text, 0, 4000)];
        }

        return $out;
    }
}
