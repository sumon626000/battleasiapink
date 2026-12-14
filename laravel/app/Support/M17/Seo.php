<?php

namespace App\Support\M17;

use App\Models\SeoPage;
use App\Models\SeoRedirect;
use App\Support\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Module 17 — SEO: per-route meta (title, description, canonical, OG/Twitter, hreflang, robots, JSON-LD), static HTML
 * snapshot for crawlers, meta-injected index.html (the "prerender" for a static SPA without Node), sitemap.xml, robots.txt
 * and redirects for changed public URLs.
 */
class Seo
{
    private const LEGAL_SECTIONS = [
        'privacy' => ['who', 'accounts', 'matches', 'payments', 'social', 'cookies', 'sharing', 'requests'],
        'terms' => ['who', 'play', 'rooms', 'bac', 'earn', 'results', 'referral', 'eligibility'],
    ];

    public static function base(): string
    {
        return rtrim((string) Settings::get('seo.base_url', 'https://battleasia.gg'), '/');
    }

    /** Bundled player string (with DB override) for server-side text. */
    public static function tr(string $locale, string $key, string $fallback = ''): string
    {
        foreach (Locales::chain($locale) as $l) {
            $v = Translations::overrides('player', $l)[$key] ?? Translations::bundled('player', $l)[$key] ?? '';
            if (trim((string) $v) !== '') {
                return (string) $v;
            }
        }

        return $fallback;
    }

    public static function normalizePath(string $path): string
    {
        $path = '/'.ltrim(parse_url($path, PHP_URL_PATH) ?: '/', '/');
        $path = preg_replace('#/+#', '/', $path);

        return strlen($path) > 1 ? rtrim($path, '/') : $path;
    }

    public static function isNoindexPath(string $path): bool
    {
        foreach ((array) Settings::get('seo.noindex_prefixes', []) as $p) {
            $p = (string) $p;
            if ($p !== '' && ($path === rtrim($p, '/') || str_starts_with($path, rtrim($p, '/').'/') || (str_ends_with($p, '/') && str_starts_with($path, $p)))) {
                return true;
            }
        }

        return (bool) preg_match('#^/(user|auth|profile|r)(/|$)#', $path);
    }

    public static function redirectFor(string $path): ?SeoRedirect
    {
        if (! Schema::hasTable('seo_redirects')) {
            return null;
        }

        return SeoRedirect::where('from_path', self::normalizePath($path))->where('is_active', true)->first();
    }

    public static function hitRedirect(SeoRedirect $r): void
    {
        SeoRedirect::whereKey($r->id)->update(['hits' => DB::raw('hits + 1'), 'last_hit_at' => now()]);
    }

    private static function abs(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        return str_starts_with($url, 'http') ? $url : self::base().'/'.ltrim($url, '/');
    }

    private static function fullTitle(string $title, bool $home = false): string
    {
        if ($home || $title === '') {
            return $title !== '' ? $title : (string) Settings::get('seo.default_title', 'BattleAsia');
        }

        return str_replace('{title}', $title, (string) Settings::get('seo.title_template', '{title} · BattleAsia'));
    }

    private static function org(): array
    {
        $o = (array) Settings::get('seo.organization', []);

        return array_filter(['@type' => 'Organization', 'name' => $o['name'] ?? 'BattleAsia', 'url' => self::base().'/',
            'logo' => $o['logo'] ?? null, 'sameAs' => array_values(array_filter((array) ($o['sameAs'] ?? [])))]);
    }

    /**
     * Resolve meta + snapshot for a public path.
     *
     * @return array{status:int,path:string,locale:string,title:string,description:string,canonical:string,image:string,robots:string,ogType:string,alternates:array,jsonLd:array,snapshot:array,redirect:?array}
     */
    public static function resolve(string $rawPath, string $locale): array
    {
        $path = self::normalizePath($rawPath);
        $ck = 'm17:seo:'.md5($path.'|'.$locale).':v'.Cms::cacheVersion().':'.Translations::version('player', $locale).':'.(int) Cache::get('m17:seo:ver', 1);
        $mins = (int) Settings::get('seo.cache_minutes', 10);
        $fn = fn () => self::build($path, $locale);

        return $mins > 0 ? Cache::remember($ck, $mins * 60, $fn) : $fn();
    }

    public static function bump(): void
    {
        Cache::forever('m17:seo:ver', (int) Cache::get('m17:seo:ver', 1) + 1);
        Cache::forget('m17:sitemap');
    }

    private static function build(string $path, string $locale): array
    {
        $site = (string) Settings::get('seo.site_name', 'BattleAsia');
        $m = ['status' => 200, 'path' => $path, 'locale' => $locale, 'title' => '', 'description' => '', 'image' => '', 'ogType' => 'website',
            'robots' => 'index,follow', 'jsonLd' => [], 'snapshot' => ['h1' => '', 'lead' => '', 'html' => '', 'items' => []], 'redirect' => null, 'home' => false];
        $desc = (string) Settings::get('seo.default_description', '');

        if (in_array($path, ['/', '/dashboard'], true)) {
            $m['home'] = true;
            $m['title'] = self::tr($locale, 'seo.title', (string) Settings::get('seo.default_title', $site));
            $m['description'] = self::tr($locale, 'seo.desc', $desc);
            $m['jsonLd'][] = ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => $site, 'url' => self::base().'/',
                'inLanguage' => $locale, 'potentialAction' => ['@type' => 'SearchAction', 'target' => self::base().'/search?q={search_term_string}', 'query-input' => 'required name=search_term_string']];
            $m['jsonLd'][] = ['@context' => 'https://schema.org'] + self::org();
            $m['snapshot']['h1'] = $m['title'];
            $m['snapshot']['lead'] = $m['description'];
            $m['snapshot']['items'] = array_merge(
                array_map(fn ($t) => ['title' => $t['title'], 'url' => $t['url'], 'text' => $t['text']], array_slice(self::upcoming(null, 8), 0, 8)),
                [['title' => self::tr($locale, 'm17.seo.helpTitle', 'Help center'), 'url' => '/help', 'text' => ''],
                    ['title' => self::tr($locale, 'legal.privacyTitle', 'Privacy policy'), 'url' => '/privacy-policy', 'text' => ''],
                    ['title' => self::tr($locale, 'legal.termsTitle', 'Terms'), 'url' => '/terms-and-conditions', 'text' => '']]);
        } elseif ($path === '/support') {
            $m['title'] = self::tr($locale, 'm17.seo.supportTitle', 'Support');
            $m['description'] = self::tr($locale, 'm17.seo.supportDesc', 'Get help with matches, BAC wallet, withdrawals and your account.');
            $m['snapshot']['h1'] = $m['title'];
            $m['snapshot']['lead'] = $m['description'];
        } elseif (in_array($path, ['/privacy-policy', '/terms-and-conditions'], true)) {
            $kind = $path === '/privacy-policy' ? 'privacy' : 'terms';
            $cms = Cms::publicEntry('legal', $kind, $locale);
            if ($cms) {
                $f = $cms['fields'];
                $m['title'] = (string) ($cms['seo']['title'] ?? $f['title']);
                $m['description'] = (string) ($cms['seo']['description'] ?? Markdown::plain((string) ($f['lead'] ?: $f['intro']), 300));
                $m['snapshot']['h1'] = (string) $f['title'];
                $m['snapshot']['lead'] = (string) $f['lead'];
                $m['snapshot']['html'] = implode('', array_map(fn ($s) => '<h2>'.e($s['heading']).'</h2>'.($s['body_html'] ?? ''), (array) $f['sections']));
            } else {
                $m['title'] = self::tr($locale, "legal.{$kind}Title", ucfirst($kind));
                $m['description'] = Markdown::plain(self::tr($locale, "legal.{$kind}Body", $desc), 300);
                $m['snapshot']['h1'] = $m['title'];
                $m['snapshot']['lead'] = self::tr($locale, "legal.{$kind}Intro");
                $m['snapshot']['html'] = implode('', array_map(fn ($id) => '<h2>'.e(self::tr($locale, "legal.{$kind}.{$id}")).'</h2><p>'.e(self::tr($locale, "legal.{$kind}.{$id}Body")).'</p>', self::LEGAL_SECTIONS[$kind]));
            }
            $m['ogType'] = 'article';
        } elseif (preg_match('#^/p/([a-z0-9-]{2,80})$#', $path, $mm)) {
            $cms = Cms::publicEntry('page', $mm[1], $locale) ?? Cms::publicEntry('legal', $mm[1], $locale);
            if (! $cms) {
                return self::notFound($m, $locale);
            }
            $f = $cms['fields'];
            $m['title'] = (string) ($cms['seo']['title'] ?? $f['title']);
            $m['description'] = (string) ($cms['seo']['description'] ?? Markdown::plain((string) ($f['subtitle'] ?? '') ?: (string) ($f['body'] ?? $f['lead'] ?? ''), 300));
            $m['image'] = (string) ($cms['seo']['image'] ?? ($f['image'] ?? ''));
            $m['ogType'] = 'article';
            $m['snapshot'] = ['h1' => (string) $f['title'], 'lead' => (string) ($f['subtitle'] ?? $f['lead'] ?? ''), 'html' => (string) ($f['body_html'] ?? ''), 'items' => []];
            if (! empty($cms['seo']['noindex'])) {
                $m['robots'] = 'noindex,follow';
            }
            $m['jsonLd'][] = ['@context' => 'https://schema.org', '@type' => 'WebPage', 'name' => $m['title'], 'url' => self::base().$path, 'dateModified' => $cms['updatedAt'], 'inLanguage' => $cms['locale']];
        } elseif (preg_match('#^/games/([a-z0-9-]{2,80})$#', $path, $mm)) {
            $cms = Cms::publicEntry('game', $mm[1], $locale);
            $game = null;
            if ($cms && ! empty($cms['fields']['game_id'])) {
                $game = DB::table('games')->where('id', (int) $cms['fields']['game_id'])->first();
            }
            if (! $cms) {
                $game = DB::table('games')->where('status', 'active')->get()->first(fn ($g) => Str::slug((string) $g->name) === $mm[1]);
                if (! $game) {
                    return self::notFound($m, $locale);
                }
            }
            $f = $cms['fields'] ?? [];
            $name = (string) ($f['title'] ?? $game->name ?? '');
            $m['title'] = (string) ($cms['seo']['title'] ?? str_replace('{0}', $name, self::tr($locale, 'm17.seo.gameTitle', '{0} tournaments')));
            $m['description'] = (string) ($cms['seo']['description'] ?? (($f['tagline'] ?? '') ?: str_replace('{0}', $name, self::tr($locale, 'm17.seo.gameDesc', 'Join {0} rooms and tournaments on BattleAsia. Play, earn BAC and climb the season board.'))));
            $m['image'] = (string) ($cms['seo']['image'] ?? (($f['image'] ?? '') ?: ($game->image ?? '')));
            $events = self::upcoming($game ? (int) $game->id : null, 12);
            $m['snapshot'] = ['h1' => $name, 'lead' => $m['description'], 'html' => (string) ($f['body_html'] ?? ''), 'items' => $events];
            if ($events) {
                $m['jsonLd'][] = ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => $m['title'],
                    'itemListElement' => array_map(fn ($ev, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => self::base().$ev['url']], $events, array_keys($events))];
            }
        } elseif ($path === '/tournaments') {
            $m['title'] = self::tr($locale, 'm17.seo.tournamentsTitle', 'Upcoming tournaments');
            $m['description'] = self::tr($locale, 'm17.seo.tournamentsDesc', 'Browse upcoming PUBG Mobile, Free Fire, COD Mobile and MLBB rooms and tournaments. Entry fees, prizes and schedules.');
            $m['snapshot'] = ['h1' => $m['title'], 'lead' => $m['description'], 'html' => '', 'items' => self::upcoming(null, 30)];
        } elseif (preg_match('#^/tournaments/(\d{1,12})$#', $path, $mm)) {
            $t = DB::table('matches as m')->leftJoin('games as g', 'g.id', '=', 'm.game_id')->where('m.id', (int) $mm[1])
                ->whereIn('m.status', ['active', 'start', 'complete'])->select('m.*', 'g.name as game_name')->first();
            if (! $t) {
                return self::notFound($m, $locale);
            }
            $name = $t->match_name ?: (($t->game_name ?: 'Match').' #'.$t->id);
            $m['title'] = $name.($t->game_name && ! str_contains($name, (string) $t->game_name) ? ' — '.$t->game_name : '');
            $m['description'] = Markdown::plain(trim(implode(' · ', array_filter([$t->game_name, ucfirst((string) $t->team_type), $t->map,
                $t->match_schedule ? date('j M Y H:i', strtotime($t->match_schedule)).' UTC' : null,
                (float) $t->entry_fee > 0 ? rtrim(rtrim(number_format((float) $t->entry_fee, 2, '.', ''), '0'), '.').' BAC entry' : 'Free entry',
                $t->prize_description]))).'. '.Markdown::plain((string) $t->match_description, 160), 300);
            $m['image'] = (string) ($t->banner ?: '');
            $m['ogType'] = 'website';
            $m['snapshot'] = ['h1' => $name, 'lead' => $m['description'], 'html' => '', 'items' => []];
            $status = ['active' => 'https://schema.org/EventScheduled', 'start' => 'https://schema.org/EventScheduled', 'complete' => 'https://schema.org/EventScheduled'][$t->status];
            if ($t->match_schedule) {
                $ev = ['@context' => 'https://schema.org', '@type' => 'Event', 'name' => $name, 'startDate' => date(DATE_ATOM, strtotime($t->match_schedule)),
                    'eventStatus' => $status, 'eventAttendanceMode' => 'https://schema.org/OnlineEventAttendanceMode',
                    'location' => ['@type' => 'VirtualLocation', 'url' => self::base().$path],
                    'organizer' => self::org(), 'description' => $m['description'], 'url' => self::base().$path];
                if ($m['image']) {
                    $ev['image'] = [self::abs($m['image'])];
                }
                if ((float) $t->entry_fee <= 0) {
                    $ev['isAccessibleForFree'] = true;
                }
                $m['jsonLd'][] = $ev;
            }
        } elseif ($path === '/help') {
            $m['title'] = self::tr($locale, 'm17.seo.helpTitle', 'Help center');
            $m['description'] = self::tr($locale, 'm17.seo.helpDesc', 'Answers about matches, rooms, BAC wallet, deposits, withdrawals, referrals and your account.');
            $items = Schema::hasTable('help_articles') ? DB::table('help_articles')->where('is_published', true)->orderByDesc('is_featured')->orderBy('sort')->limit(40)->get()
                ->map(fn ($a) => ['title' => self::helpTitle($a, $locale), 'url' => '/help/'.$a->slug, 'text' => ''])->all() : [];
            $m['snapshot'] = ['h1' => $m['title'], 'lead' => $m['description'], 'html' => '', 'items' => $items];
        } elseif (preg_match('#^/help/([a-z0-9-]{1,120})$#', $path, $mm)) {
            $a = Schema::hasTable('help_articles') ? DB::table('help_articles')->where('slug', $mm[1])->where('is_published', true)->first() : null;
            if (! $a) {
                return self::notFound($m, $locale);
            }
            $tr = (array) ((json_decode((string) $a->translations, true) ?: [])[$locale] ?? []);
            $body = (string) (($tr['body'] ?? '') ?: $a->body);
            $m['title'] = self::helpTitle($a, $locale);
            $m['description'] = Markdown::plain(strip_tags((string) (($tr['excerpt'] ?? '') ?: ($a->excerpt ?: $body))), 300);
            $m['ogType'] = 'article';
            $m['snapshot'] = ['h1' => $m['title'], 'lead' => '', 'html' => Markdown::render(strip_tags($body)), 'items' => []];
            $m['jsonLd'][] = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => [['@type' => 'Question', 'name' => $m['title'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => Markdown::plain(strip_tags($body), 2000)]]]];
        } elseif ($path === '/search') {
            $m['title'] = self::tr($locale, 'm17.search.title', 'Search');
            $m['description'] = $desc;
            $m['robots'] = 'noindex,follow';
        } elseif (self::isNoindexPath($path)) {
            $m['title'] = (string) Settings::get('seo.default_title', $site);
            $m['description'] = $desc;
            $m['robots'] = 'noindex,nofollow';
            $m['home'] = true; // plain default title, no template
        } else {
            return self::notFound($m, $locale);
        }

        return self::finish($m, $path, $locale);
    }

    private static function helpTitle(object $a, string $locale): string
    {
        $tr = (array) ((json_decode((string) $a->translations, true) ?: [])[$locale] ?? []);

        return (string) (($tr['title'] ?? '') ?: $a->title);
    }

    private static function notFound(array $m, string $locale): array
    {
        $m['status'] = 404;
        $m['robots'] = 'noindex,follow';
        $m['title'] = self::tr($locale, 'legal.notFoundTitle', 'Page not found');
        $m['description'] = self::tr($locale, 'legal.notFoundBody', '');
        $m['snapshot'] = ['h1' => $m['title'], 'lead' => $m['description'], 'html' => '', 'items' => [['title' => 'BattleAsia', 'url' => '/', 'text' => '']]];

        return self::finish($m, $m['path'], $locale);
    }

    /** Apply admin overrides (seo_pages), defaults, canonical, hreflang, noindex prefixes. */
    private static function finish(array $m, string $path, string $locale): array
    {
        $ov = Schema::hasTable('seo_pages') ? SeoPage::where('path', $path)->first() : null;
        if ($ov) {
            foreach (Locales::chain($locale) as $l) {
                $row = (array) (($ov->meta ?? [])[$l] ?? []);
                if (! empty($row['title']) && empty($m['_t'])) {
                    $m['title'] = (string) $row['title'];
                    $m['_t'] = true;
                }
                if (! empty($row['description']) && empty($m['_d'])) {
                    $m['description'] = (string) $row['description'];
                    $m['_d'] = true;
                }
            }
            unset($m['_t'], $m['_d']);
            if ($ov->og_image) {
                $m['image'] = $ov->og_image;
            }
            if ($ov->noindex) {
                $m['robots'] = 'noindex,follow';
            }
        }
        if ($m['status'] === 200 && self::isNoindexPath($path)) {
            $m['robots'] = 'noindex,nofollow';
        }
        $m['rawTitle'] = $m['title'];
        $m['title'] = self::fullTitle($m['title'], $m['home']);
        $m['description'] = Markdown::plain($m['description'] ?: (string) Settings::get('seo.default_description', ''), 300);
        $m['image'] = self::abs($m['image'] ?: (string) Settings::get('seo.default_og_image', '')) ?? '';
        $default = Locales::default();
        $canonPath = $m['home'] ? '/' : $path;
        $m['canonical'] = $ov && $ov->canonical ? (string) self::abs($ov->canonical) : self::base().$canonPath.($locale !== $default ? '?lang='.$locale : '');
        $m['alternates'] = [];
        if ($m['status'] === 200 && str_starts_with($m['robots'], 'index') && Settings::get('seo.hreflang', true)) {
            foreach (Locales::enabled() as $l) {
                $m['alternates'][] = ['hreflang' => $l, 'href' => self::base().$canonPath.($l !== $default ? '?lang='.$l : '')];
            }
            $m['alternates'][] = ['hreflang' => 'x-default', 'href' => self::base().$canonPath];
        }
        $m['rtl'] = Locales::isRtl($locale);
        unset($m['home']);

        return $m;
    }

    /** Upcoming public tournaments for lists/snapshots. */
    public static function upcoming(?int $gameId, int $limit): array
    {
        $q = DB::table('matches as m')->leftJoin('games as g', 'g.id', '=', 'm.game_id')->whereIn('m.status', ['active', 'start'])
            ->select('m.id', 'm.match_name', 'm.match_schedule', 'm.entry_fee', 'm.team_type', 'm.map', 'm.status', 'g.name as game_name');
        if ($gameId) {
            $q->where('m.game_id', $gameId);
        }

        return $q->orderByRaw('CASE WHEN m.match_schedule IS NULL THEN 1 ELSE 0 END')->orderBy('m.match_schedule')->limit($limit)->get()
            ->map(fn ($t) => ['title' => $t->match_name ?: (($t->game_name ?: 'Match').' #'.$t->id), 'url' => '/tournaments/'.$t->id,
                'text' => trim(implode(' · ', array_filter([$t->game_name, ucfirst((string) $t->team_type), $t->map, $t->match_schedule ? date('j M H:i', strtotime($t->match_schedule)).' UTC' : null]))),
                'schedule' => $t->match_schedule ? date(DATE_ATOM, strtotime($t->match_schedule)) : null])->all();
    }

    // ------------------------------------------------------------------ HTML injection (prerender)

    public static function indexPath(): ?string
    {
        $cands = array_filter([(string) Settings::get('seo.spa_index_path', ''), env('SEO_SPA_INDEX') ?: null,
            base_path('../public_html/index.html'), base_path('../battleasia.gg/dist/index.html'), base_path('../battleasia.gg/index.html')]);
        foreach ($cands as $p) {
            if (is_file($p)) {
                return $p;
            }
        }

        return null;
    }

    public static function headTags(array $m): string
    {
        $h = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $site = (string) Settings::get('seo.site_name', 'BattleAsia');
        $og = ['ar' => 'ar', 'en' => 'en_GB', 'bn' => 'bn_BD', 'hi' => 'hi_IN', 'ur' => 'ur_PK', 'zh' => 'zh_CN'][$m['locale']] ?? 'en_GB';
        $tags = [
            '<title>'.$h($m['title']).'</title>',
            '<meta name="description" content="'.$h($m['description']).'" />',
            '<meta name="robots" content="'.$h($m['robots']).'" />',
            '<link rel="canonical" href="'.$h($m['canonical']).'" />',
            '<meta property="og:site_name" content="'.$h($site).'" />',
            '<meta property="og:type" content="'.$h($m['ogType']).'" />',
            '<meta property="og:title" content="'.$h($m['title']).'" />',
            '<meta property="og:description" content="'.$h($m['description']).'" />',
            '<meta property="og:url" content="'.$h($m['canonical']).'" />',
            '<meta property="og:image" content="'.$h($m['image']).'" />',
            '<meta property="og:locale" content="'.$h($og).'" />',
            '<meta name="twitter:card" content="summary_large_image" />',
            '<meta name="twitter:title" content="'.$h($m['title']).'" />',
            '<meta name="twitter:description" content="'.$h($m['description']).'" />',
            '<meta name="twitter:image" content="'.$h($m['image']).'" />',
        ];
        if ($tw = (string) Settings::get('seo.twitter_handle', '')) {
            $tags[] = '<meta name="twitter:site" content="'.$h($tw).'" />';
        }
        foreach ($m['alternates'] as $a) {
            $tags[] = '<link rel="alternate" hreflang="'.$h($a['hreflang']).'" href="'.$h($a['href']).'" />';
        }
        foreach ($m['jsonLd'] as $ld) {
            $tags[] = '<script type="application/ld+json">'.json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP).'</script>';
        }

        return implode("\n    ", $tags);
    }

    public static function snapshotHtml(array $m): string
    {
        $h = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = $m['snapshot'];
        $out = '<main class="seo-snapshot" data-seo-snapshot><h1>'.$h($s['h1'] ?: $m['rawTitle']).'</h1>';
        if ($s['lead']) {
            $out .= '<p>'.$h($s['lead']).'</p>';
        }
        if ($s['html']) {
            $out .= '<article>'.$s['html'].'</article>'; // already sanitized (Markdown::render / escaped)
        }
        if ($s['items']) {
            $out .= '<ul>';
            foreach ($s['items'] as $it) {
                $out .= '<li><a href="'.$h($it['url']).'">'.$h($it['title']).'</a>'.($it['text'] ? ' — '.$h($it['text']) : '').'</li>';
            }
            $out .= '</ul>';
        }
        $out .= '<nav><a href="/">BattleAsia</a> · <a href="/tournaments">Tournaments</a> · <a href="/help">Help</a> · <a href="/privacy-policy">Privacy</a> · <a href="/terms-and-conditions">Terms</a></nav></main>';

        return $out;
    }

    /** index.html with this route's head tags + crawler snapshot inside #root (React replaces it on mount). */
    public static function inject(string $html, array $m, bool $withSnapshot = true): string
    {
        $patterns = ['#<title>.*?</title>\s*#is', '#<meta\s+name="(description|robots|twitter:[a-z:]+)"[^>]*>\s*#i', '#<meta\s+property="og:[a-z:_]+"[^>]*>\s*#i',
            '#<link\s+rel="canonical"[^>]*>\s*#i', '#<link\s+rel="alternate"\s+hreflang[^>]*>\s*#i', '#<script\s+type="application/ld\+json">.*?</script>\s*#is'];
        $html = preg_replace($patterns, '', $html) ?? $html;
        $html = preg_replace('#</head>#i', '    '.self::headTags($m)."\n  </head>", $html, 1) ?? $html;
        $dir = $m['rtl'] ? 'rtl' : 'ltr';
        $html = preg_replace('#<html([^>]*)\slang="[^"]*"#i', '<html$1 lang="'.$m['locale'].'" dir="'.$dir.'"', $html, 1) ?? $html;
        if ($withSnapshot) {
            $html = preg_replace('#<div id="root">\s*</div>#i', '<div id="root">'.self::snapshotHtml($m).'</div>', $html, 1) ?? $html;
        }

        return $html;
    }

    // ------------------------------------------------------------------ sitemap / robots

    public static function sitemap(): string
    {
        $mins = max(1, (int) Settings::get('seo.cache_minutes', 10));

        return Cache::remember('m17:sitemap', $mins * 60, function () {
            $src = (array) Settings::get('seo.sitemap_sources', []);
            $urls = [];
            $add = function (string $path, ?string $lastmod, string $freq, string $prio) use (&$urls) {
                if (Seo::isNoindexPath($path)) {
                    return;
                }
                $urls[$path] = ['path' => $path, 'lastmod' => $lastmod ? date('Y-m-d', strtotime($lastmod)) : null, 'freq' => $freq, 'prio' => $prio];
            };
            if (in_array('static', $src, true)) {
                $add('/', null, 'daily', '1.0');
                $add('/tournaments', null, 'hourly', '0.9');
                $add('/help', null, 'weekly', '0.6');
                $add('/support', null, 'monthly', '0.5');
                $add('/privacy-policy', null, 'yearly', '0.3');
                $add('/terms-and-conditions', null, 'yearly', '0.3');
            }
            if (Schema::hasTable('cms_entries')) {
                $types = array_filter(['page' => in_array('pages', $src, true), 'legal' => in_array('pages', $src, true), 'game' => in_array('games', $src, true)]);
                foreach (\App\Models\CmsEntry::whereIn('type', array_keys($types))->where('status', 'published')->get() as $e) {
                    $rev = \App\Models\CmsRevision::find($e->published_revision_id);
                    if ($rev && empty(($rev->seo ?? [])['en']['noindex']) && ($url = Cms::urlFor($e))) {
                        $add($url, $e->published_at?->toDateString(), $e->type === 'game' ? 'daily' : 'monthly', $e->type === 'game' ? '0.8' : '0.5');
                    }
                }
            }
            if (in_array('games', $src, true)) {
                foreach (DB::table('games')->where('status', 'active')->get() as $g) {
                    $slug = Str::slug((string) $g->name);
                    if ($slug !== '' && ! isset($urls['/games/'.$slug])) {
                        $add('/games/'.$slug, $g->updated_at, 'daily', '0.7');
                    }
                }
            }
            if (in_array('tournaments', $src, true)) {
                $days = (int) Settings::get('seo.sitemap_tournament_days', 30);
                foreach (DB::table('matches')->whereIn('status', ['active', 'start', 'complete'])
                    ->where(fn ($w) => $w->whereIn('status', ['active', 'start'])->orWhere('updated_at', '>=', now()->subDays($days)))
                    ->orderByDesc('id')->limit(2000)->get(['id', 'updated_at', 'status']) as $t) {
                    $add('/tournaments/'.$t->id, $t->updated_at, $t->status === 'complete' ? 'monthly' : 'hourly', $t->status === 'complete' ? '0.4' : '0.7');
                }
            }
            if (in_array('help', $src, true) && Schema::hasTable('help_articles')) {
                foreach (DB::table('help_articles')->where('is_published', true)->get(['slug', 'updated_at']) as $a) {
                    $add('/help/'.$a->slug, $a->updated_at, 'monthly', '0.5');
                }
            }
            foreach (Schema::hasTable('seo_pages') ? SeoPage::all() : [] as $p) {
                if ($p->noindex || ! $p->in_sitemap) {
                    unset($urls[$p->path]);
                } elseif (isset($urls[$p->path])) {
                    $urls[$p->path]['freq'] = $p->changefreq ?: $urls[$p->path]['freq'];
                    $urls[$p->path]['prio'] = $p->priority !== null ? number_format((float) $p->priority, 1) : $urls[$p->path]['prio'];
                } else {
                    $add($p->path, $p->updated_at?->toDateString(), $p->changefreq ?: 'weekly', $p->priority !== null ? number_format((float) $p->priority, 1) : '0.5');
                }
            }
            $base = Seo::base();
            $default = Locales::default();
            $locales = Settings::get('seo.hreflang', true) ? Locales::enabled() : [];
            $x = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n";
            foreach ($urls as $u) {
                $loc = htmlspecialchars($base.$u['path'], ENT_XML1);
                $x .= "  <url><loc>{$loc}</loc>";
                if ($u['lastmod']) {
                    $x .= "<lastmod>{$u['lastmod']}</lastmod>";
                }
                $x .= "<changefreq>{$u['freq']}</changefreq><priority>{$u['prio']}</priority>";
                foreach ($locales as $l) {
                    $href = htmlspecialchars($base.$u['path'].($l !== $default ? '?lang='.$l : ''), ENT_XML1);
                    $x .= "<xhtml:link rel=\"alternate\" hreflang=\"{$l}\" href=\"{$href}\"/>";
                }
                $x .= "</url>\n";
            }

            return $x.'</urlset>'."\n";
        });
    }

    public static function robots(string $host): string
    {
        $host = strtolower($host);
        if (str_starts_with($host, 'admin.')) {
            return "User-agent: *\nDisallow: /\n";
        }
        if (str_starts_with($host, 'shop.')) {
            return "User-agent: *\nDisallow: /user\nDisallow: /auth\nDisallow: /checkout\nDisallow: /wallet\nDisallow: /api/\nAllow: /\n";
        }
        $lines = ['User-agent: *', 'Allow: /'];
        foreach ((array) Settings::get('seo.noindex_prefixes', []) as $p) {
            if (($p = trim((string) $p)) !== '') {
                $lines[] = 'Disallow: '.$p;
            }
        }
        $lines[] = 'Disallow: /profile';
        $lines[] = 'Disallow: /__seo';
        $extra = trim((string) Settings::get('seo.robots_extra', ''));

        return implode("\n", array_unique($lines))."\n".($extra !== '' ? "\n".$extra."\n" : '')."\nSitemap: ".self::base()."/sitemap.xml\n";
    }
}
