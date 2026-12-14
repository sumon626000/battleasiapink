<?php

namespace App\Http\Middleware;

use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Module 13 — conditional GET + short caching for read endpoints.
 *
 *   ->middleware(M13HttpCache::class.':public')      viewer-independent public data: guests get
 *                                                     `Cache-Control: public, max-age=<ttl>` + ETag (+ optional server
 *                                                     micro-cache); signed-in requests get `private, no-cache` + ETag.
 *   ->middleware(M13HttpCache::class.':revalidate')  private/user data: never publicly cacheable, ETag only (304 saves bytes).
 *
 * Never touches non-GET requests, non-200s, file/stream responses, or responses that already chose `no-store`.
 */
class M13HttpCache
{
    public function handle(Request $request, Closure $next, string $mode = 'revalidate'): Response
    {
        if (! in_array($request->method(), ['GET', 'HEAD'], true) || ! (bool) Settings::get('performance.http_cache', true)) {
            return $next($request);
        }
        $guest = ! $request->headers->has('Authorization');
        $public = $mode === 'public' && $guest;
        $ttl = max(0, (int) Settings::get('performance.public_cache_ttl', 30));
        $micro = max(0, (int) Settings::get('performance.server_microcache_seconds', 10));
        $key = null;

        if ($public && $micro > 0) {
            // W3: the language headers are part of the key (localised public payloads must not leak across locales).
            $lang = strtolower(substr((string) ($request->header('X-Locale') ?: $request->header('Accept-Language', '')), 0, 2));
            $key = 'm13:mc:'.sha1($request->getPathInfo().'?'.$request->getQueryString().'|'.$lang);
            $hit = Cache::get($key);
            if (is_array($hit)) {
                $response = response($hit['body'], 200, ['Content-Type' => $hit['type']]);
                $response->headers->set('X-Cache', 'HIT');

                return $this->finish($request, $response, true, $ttl);
            }
        }

        $response = $next($request);
        if ($response->getStatusCode() !== 200 || $response instanceof BinaryFileResponse || $response instanceof StreamedResponse) {
            return $response;
        }
        $cc = (string) $response->headers->get('Cache-Control', '');
        if (str_contains($cc, 'no-store')) {
            return $response;
        }
        // W3: only a GET may fill the micro-cache — a HEAD response has an empty body (Symfony prepare()), and caching it
        // served empty 200s to every guest for the cache window.
        if ($key !== null && $request->isMethod('GET') && (string) $response->getContent() !== '' && ! $response->headers->has('Set-Cookie')) {
            Cache::put($key, ['body' => (string) $response->getContent(), 'type' => (string) $response->headers->get('Content-Type', 'application/json')], $micro);
            $response->headers->set('X-Cache', 'MISS');
        }

        return $this->finish($request, $response, $public, $ttl);
    }

    private function finish(Request $request, Response $response, bool $public, int $ttl): Response
    {
        if (! $response->headers->has('ETag')) {
            $response->setEtag(substr(sha1((string) $response->getContent()), 0, 24), true);
        }
        if ($public && $ttl > 0) {
            $response->headers->set('Cache-Control', 'public, max-age='.$ttl.', stale-while-revalidate='.$ttl);
        } else {
            // locked rule: private / signed-in responses are never stored by shared caches
            $response->headers->set('Cache-Control', 'private, no-cache');
        }
        $vary = array_filter(array_map('trim', explode(',', (string) $response->headers->get('Vary', ''))));
        foreach (['Authorization', 'Accept-Encoding', 'Accept-Language'] as $v) {
            if (! in_array($v, $vary, true)) {
                $vary[] = $v;
            }
        }
        $response->headers->set('Vary', implode(', ', $vary));
        $response->isNotModified($request); // turns it into an empty 304 when If-None-Match matches

        return $response;
    }
}
