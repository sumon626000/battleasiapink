<?php
/**
 * BattleAsia Module 17 — SEO entry for the static SPA docroots (Hostinger shared hosting).
 *
 * The docroot .htaccess rewrites ONLY these requests here:
 *   - /robots.txt and /sitemap.xml (every docroot; Laravel answers per host)
 *   - page requests from crawler / link-preview user agents (player docroot only)
 * Real visitors keep getting the static index.html; nothing else changes.
 *
 * Laravel route `/__seo/{path}` returns the SPA index.html with per-route title, meta, Open Graph, hreflang,
 * canonical and JSON-LD injected plus a small text snapshot. Any failure there falls back to the untouched index.html.
 */
declare(strict_types=1);

$uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$path = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');
$query = (string) (parse_url($uri, PHP_URL_QUERY) ?: '');

// Find Laravel: ~/domains/battleasia.gg/laravel, looking up from this docroot (public_html, public_html/shop, ...).
$laravel = null;
for ($dir = __DIR__, $i = 0; $i < 4; $i++, $dir = dirname($dir)) {
    if (is_file($dir.'/laravel/public/index.php')) {
        $laravel = $dir.'/laravel/public/index.php';
        break;
    }
}

$fallback = static function () use ($path): void {
    if ($path === '/robots.txt') {
        header('Content-Type: text/plain; charset=utf-8');
        echo "User-agent: *\nAllow: /\n";
        return;
    }
    $index = __DIR__.'/index.html';
    if (is_file($index)) {
        header('Content-Type: text/html; charset=utf-8');
        readfile($index);
        return;
    }
    http_response_code(404);
};

if ($laravel === null) {
    $fallback();
    return;
}

if ($path !== '/robots.txt' && $path !== '/sitemap.xml') {
    $rewritten = '/__seo'.($path === '/' ? '' : $path);
    $_SERVER['REQUEST_URI'] = $rewritten.($query !== '' ? '?'.$query : '');
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

require $laravel;
