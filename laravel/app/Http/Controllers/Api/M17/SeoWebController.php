<?php

namespace App\Http\Controllers\Api\M17;

use App\Http\Controllers\Controller;
use App\Support\M17\Locales;
use App\Support\M17\Seo;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Module 17 — web (non-/api) SEO endpoints: /robots.txt, /sitemap.xml and the bot prerender /__seo/{path}.
 * Production: the docroot .htaccess rewrites robots/sitemap and crawler requests for SPA routes to seo-entry.php, which
 * prefixes the URI with /__seo and boots Laravel (see deploy/hostinger-m17/). On any error the untouched index.html is served.
 */
class SeoWebController extends Controller
{
    public function robots(Request $r): Response
    {
        try {
            $body = Seo::robots($r->getHost());
        } catch (\Throwable $e) {
            report($e);
            // W3: never answer robots.txt with a 5xx (Google then treats the whole site as disallowed).
            $body = str_starts_with(strtolower($r->getHost()), 'admin.') ? "User-agent: *\nDisallow: /\n" : "User-agent: *\nAllow: /\n";
        }

        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    public function sitemap(): Response
    {
        try {
            return response(Seo::sitemap(), 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=600']);
        } catch (\Throwable $e) {
            report($e);

            return response('', 503, ['Retry-After' => '3600', 'Cache-Control' => 'no-store']); // W3: transient, crawlers retry
        }
    }

    public function render(Request $r, string $path = ''): Response
    {
        $file = Seo::indexPath();
        $html = $file ? (string) file_get_contents($file) : '';
        $headers = ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'public, max-age=300', 'Vary' => 'User-Agent', 'X-Robots-Tag' => 'all'];
        if ($html === '') {
            return response('<!doctype html><title>BattleAsia</title><p>Loading…</p>', 503, $headers);
        }
        try {
            $full = '/'.ltrim($path, '/');
            if ($redirect = Seo::redirectFor($full)) {
                Seo::hitRedirect($redirect);
                $to = $redirect->to_path;
                $qs = $r->getQueryString();

                return response('', in_array((int) $redirect->status_code, [301, 302, 307, 308], true) ? (int) $redirect->status_code : 301,
                    ['Location' => $to.($qs && ! str_contains($to, '?') ? '?'.$qs : '')]);
            }
            if (Settings::get('seo.prerender_mode', 'bots') === 'off') {
                return response($html, 200, $headers);
            }
            $m = Seo::resolve($full, Locales::fromQuery($r));
            $headers['X-Robots-Tag'] = $m['robots'];

            return response(Seo::inject($html, $m), $m['status'], $headers);
        } catch (\Throwable $e) {
            report($e);

            return response($html, 200, $headers); // never break the site because of SEO
        }
    }
}
