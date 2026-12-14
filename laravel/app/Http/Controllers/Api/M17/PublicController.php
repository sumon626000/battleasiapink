<?php

namespace App\Http\Controllers\Api\M17;

use App\Http\Controllers\Controller;
use App\Models\SearchQuery;
use App\Models\User;
use App\Support\Jwt;
use App\Support\M17\Cms;
use App\Support\M17\Locales;
use App\Support\M17\Search;
use App\Support\M17\Seo;
use App\Support\M17\Translations;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/** Module 17 — public CMS reads, runtime translations, user locale, global search, SEO meta for the SPA. */
class PublicController extends Controller
{
    private function ok(mixed $data, int $code = 200): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $data], $code);
    }

    private function fail(string $message, int $code = 400, array $errors = []): JsonResponse
    {
        return response()->json(['status' => false, 'message' => $message] + ($errors ? ['errors' => $errors] : []), $code);
    }

    private function viewer(Request $r): ?User
    {
        $u = $r->attributes->get('authUser');
        if ($u instanceof User) {
            return $u;
        }
        $h = (string) $r->header('Authorization', '');
        if (! str_starts_with($h, 'Bearer ')) {
            return null;
        }
        $p = Jwt::verify(substr($h, 7));
        if (! $p || empty($p['userId']) || ($p['typ'] ?? null) === 'refresh') {
            return null;
        }
        $u = User::find($p['userId']);

        return $u && $u->status ? $u : null;
    }

    // ------------------------------------------------------------------ CMS

    /** GET /v2/cms/entries?type=banner&placement=landing_hero&locale=bn */
    public function entries(Request $r): JsonResponse
    {
        $type = (string) $r->query('type', '');
        if (! Cms::type($type)) {
            return $this->fail('Unknown type', 422);
        }
        $placement = $r->query('placement') ? (string) $r->query('placement') : null;

        return $this->ok(Cms::publicList($type, $placement, Locales::fromRequest($r)))->header('Cache-Control', 'public, max-age=60');
    }

    /** GET /v2/cms/entry/{type}/{key}?locale=bn — 404 when nothing is published (client falls back to built-in text). */
    public function entry(Request $r, string $type, string $key): JsonResponse
    {
        if (! Cms::type($type)) {
            return $this->fail('Unknown type', 422);
        }
        $e = Cms::publicEntry($type, $key, Locales::fromRequest($r));

        return $e ? $this->ok($e)->header('Cache-Control', 'public, max-age=60') : $this->fail('Not published', 404);
    }

    /** GET /v2/cms/preview/{token} — signed, short-lived draft preview. */
    public function preview(Request $r, string $token): JsonResponse
    {
        $hit = Cms::verifyPreview($token);
        if (! $hit) {
            return $this->fail('Preview link is invalid or expired', 404);
        }
        [$e, $rev] = $hit;

        return $this->ok(Cms::out($e, $rev, Locales::fromRequest($r)) + ['preview' => true, 'status' => $e->status])->header('Cache-Control', 'no-store');
    }

    // ------------------------------------------------------------------ i18n

    /** GET /v2/i18n/{app}/{locale} — DB overrides for the app bundle (+ version for client caching). */
    public function overrides(Request $r, string $app, string $locale): JsonResponse
    {
        if (! isset(Translations::APPS[$app]) || ! in_array($locale, Locales::ALL, true)) {
            return $this->fail('Unknown app or language', 404);
        }

        return $this->ok(['app' => $app, 'locale' => $locale, 'version' => Translations::version($app, $locale),
            'rtl' => Locales::isRtl($locale), 'enabled' => in_array($locale, Locales::enabled(), true),
            'overrides' => (object) Translations::overrides($app, $locale)])->header('Cache-Control', 'public, max-age=60');
    }

    /** GET /v2/i18n/me (jwt.auth) */
    public function me(Request $r): JsonResponse
    {
        $u = $r->attributes->get('authUser');

        return $this->ok(['locale' => Locales::normalize($u->language) ?: null, 'timezone' => $u->timezone ?: null,
            'defaultTimezone' => (string) Settings::get('localization.default_timezone', 'Asia/Dhaka')]);
    }

    /** PUT /v2/i18n/me {locale?, timezone?} (jwt.auth) — language follows the account across devices. */
    public function updateMe(Request $r): JsonResponse
    {
        $u = $r->attributes->get('authUser');
        $errors = [];
        $changes = [];
        if ($r->exists('locale')) {
            $l = Locales::normalize((string) $r->input('locale'));
            if (! $l || strlen((string) $r->input('locale')) > 5) {
                $errors['locale'] = 'Unsupported language';
            } elseif (Settings::get('localization.sync_user_language', true)) {
                $changes['language'] = $l;
            }
        }
        if ($r->exists('timezone') && $r->input('timezone') !== null && $r->input('timezone') !== '') {
            $tz = (string) $r->input('timezone');
            if (! in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
                $errors['timezone'] = 'Unknown timezone';
            } else {
                $changes['timezone'] = $tz;
            }
        }
        if ($errors) {
            return $this->fail('Validation failed', 422, $errors);
        }
        if ($changes) {
            $u->forceFill($changes)->save();
            if (isset($changes['language']) && \Illuminate\Support\Facades\Schema::hasTable('notification_preferences')) {
                // keep the M00 notification locale (email templates) in step with the UI language
                \App\Models\NotificationPreference::where('user_id', $u->id)->where('category', '_global')->update(['locale' => $changes['language']]);
            }
        }

        return $this->ok(['locale' => Locales::normalize($u->language) ?: null, 'timezone' => $u->timezone ?: null]);
    }

    // ------------------------------------------------------------------ search

    private function throttle(Request $r, string $bucket, int $max): ?JsonResponse
    {
        $key = 'm17:'.$bucket.':'.($r->ip() ?? 'x');
        if (RateLimiter::tooManyAttempts($key, $max)) {
            return $this->fail('Too many searches, slow down a little', 429);
        }
        RateLimiter::hit($key, 60);

        return null;
    }

    /** GET /v2/search?q=&type=all|tournaments|…&sort=relevance|newest|az&page=&perPage=&game=&status= */
    public function search(Request $r): JsonResponse
    {
        if (! Settings::enabled('search')) {
            return $this->fail('Search is currently disabled', 403);
        }
        if ($deny = $this->throttle($r, 'search', 60)) {
            return $deny;
        }
        $q = trim((string) $r->query('q', ''));
        $min = (int) Settings::get('search.min_query_length', 2);
        $type = (string) $r->query('type', 'all');
        if ($type !== 'all' && ! in_array($type, Search::TYPES, true)) {
            return $this->fail('Unknown type', 422, ['type' => 'Unknown type']);
        }
        $sort = in_array($r->query('sort'), ['relevance', 'newest', 'az'], true) ? (string) $r->query('sort') : 'relevance';
        if (mb_strlen($q) < $min) {
            return $this->fail("Type at least {$min} characters", 422, ['q' => "Type at least {$min} characters"]);
        }
        if (mb_strlen($q) > 100) {
            return $this->fail('Query too long', 422, ['q' => 'At most 100 characters']);
        }
        $viewer = $this->viewer($r);
        $locale = Locales::fromRequest($r);
        $per = max(5, min(50, (int) $r->query('perPage', Settings::get('search.per_page', 12))));
        $res = Search::run($q, $type, $sort, (int) $r->query('page', 1), $per, $viewer, $locale,
            ['game' => $r->query('game'), 'status' => $r->query('status')]);
        if (Settings::get('search.log_queries', true) && (int) $r->query('page', 1) <= 1) {
            SearchQuery::create(['user_id' => $viewer?->id, 'q' => mb_substr($q, 0, 120), 'q_norm' => mb_substr(Search::normalize($q), 0, 120),
                'type' => $type, 'results' => $res['total'], 'locale' => $locale, 'created_at' => now()]);
        }

        return $this->ok($res + ['q' => $q, 'type' => $type, 'sort' => $sort]);
    }

    /** GET /v2/search/suggest?q= — typeahead */
    public function suggest(Request $r): JsonResponse
    {
        if (! Settings::enabled('search')) {
            return $this->ok(['q' => '', 'results' => []]);
        }
        if ($deny = $this->throttle($r, 'suggest', 120)) {
            return $deny;
        }
        $q = trim((string) $r->query('q', ''));
        if (mb_strlen($q) < (int) Settings::get('search.min_query_length', 2) || mb_strlen($q) > 100) {
            return $this->ok(['q' => $q, 'results' => []]);
        }
        $viewer = $this->viewer($r);
        $locale = Locales::fromRequest($r);
        $key = 'm17:suggest:'.md5(Search::normalize($q).'|'.$locale.'|'.($viewer ? 'u' : 'g'));
        // players are viewer-specific (blocks), so only cache guest suggestions
        $rows = $viewer ? Search::suggest($q, $viewer, $locale) : Cache::remember($key, 60, fn () => Search::suggest($q, null, $locale));

        return $this->ok(['q' => $q, 'results' => $rows]);
    }

    /** GET /v2/search/recent (jwt.auth) */
    public function recent(Request $r): JsonResponse
    {
        $u = $r->attributes->get('authUser');
        $limit = (int) Settings::get('search.recent_limit', 8);
        $rows = SearchQuery::where('user_id', $u->id)->where('hidden', false)->orderByDesc('id')->limit(80)->get(['q', 'q_norm', 'created_at']);
        $seen = [];
        $out = [];
        foreach ($rows as $row) {
            if (isset($seen[$row->q_norm])) {
                continue;
            }
            $seen[$row->q_norm] = true;
            $out[] = ['q' => $row->q, 'at' => $row->created_at?->toIso8601String()];
            if (count($out) >= $limit) {
                break;
            }
        }

        return $this->ok(['results' => $out, 'popular' => array_values((array) Settings::get('search.popular_fallback', []))]);
    }

    /** DELETE /v2/search/recent[?q=] (jwt.auth) — hides from "recent" (anonymous counts stay for insights). */
    public function clearRecent(Request $r): JsonResponse
    {
        $u = $r->attributes->get('authUser');
        $q = SearchQuery::where('user_id', $u->id);
        if ($r->query('q')) {
            $q->where('q_norm', Search::normalize((string) $r->query('q')));
        }
        $n = $q->update(['hidden' => true, 'user_id' => null]);

        return $this->ok(['cleared' => $n]);
    }

    // ------------------------------------------------------------------ SEO for the SPA

    /** GET /v2/seo/meta?path=/p/about&locale=bn — meta for client-side head updates + redirect hint. */
    public function meta(Request $r): JsonResponse
    {
        $path = (string) $r->query('path', '/');
        if (strlen($path) > 500) {
            return $this->fail('Path too long', 422);
        }
        $redirect = Seo::redirectFor($path);
        if ($redirect) {
            Seo::hitRedirect($redirect);

            return $this->ok(['redirect' => ['to' => $redirect->to_path, 'code' => (int) $redirect->status_code]]);
        }
        $m = Seo::resolve($path, Locales::fromRequest($r));
        unset($m['snapshot']);

        return $this->ok($m)->header('Cache-Control', 'public, max-age=60');
    }

    /** GET /v2/seo/tournaments?game= — public upcoming list for the public tournaments/game pages. */
    public function upcoming(Request $r): JsonResponse
    {
        $game = $r->query('game') ? (int) $r->query('game') : null;

        return $this->ok(Seo::upcoming($game, 40))->header('Cache-Control', 'public, max-age=30');
    }
}
