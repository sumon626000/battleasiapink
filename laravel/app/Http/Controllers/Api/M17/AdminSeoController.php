<?php

namespace App\Http\Controllers\Api\M17;

use App\Http\Controllers\Controller;
use App\Models\SeoPage;
use App\Models\SeoRedirect;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M17\Locales;
use App\Support\M17\Markdown;
use App\Support\M17\Seo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Module 17 — admin SEO: per-route metadata, redirect rules, render preview, robots/sitemap preview, search insights. */
class AdminSeoController extends Controller
{
    private function ok(mixed $data, int $code = 200): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $data], $code);
    }

    private function fail(string $message, int $code = 400, array $errors = []): JsonResponse
    {
        return response()->json(['status' => false, 'message' => $message] + ($errors ? ['errors' => $errors] : []), $code);
    }

    private function pageOut(SeoPage $p): array
    {
        return ['id' => (string) $p->id, 'path' => $p->path, 'label' => $p->label, 'meta' => (object) ($p->meta ?? []), 'canonical' => $p->canonical,
            'ogImage' => $p->og_image, 'noindex' => (bool) $p->noindex, 'inSitemap' => (bool) $p->in_sitemap, 'changefreq' => $p->changefreq,
            'priority' => $p->priority, 'updatedAt' => $p->updated_at?->toIso8601String()];
    }

    private function redirectOut(SeoRedirect $x): array
    {
        return ['id' => (string) $x->id, 'from' => $x->from_path, 'to' => $x->to_path, 'code' => (int) $x->status_code, 'active' => (bool) $x->is_active,
            'hits' => (int) $x->hits, 'lastHitAt' => $x->last_hit_at?->toIso8601String(), 'note' => $x->note, 'updatedAt' => $x->updated_at?->toIso8601String()];
    }

    /** Public routes admins can tune (shown as suggestions in the editor). */
    private function knownRoutes(): array
    {
        $routes = ['/', '/tournaments', '/help', '/support', '/privacy-policy', '/terms-and-conditions'];
        foreach (DB::table('cms_entries')->whereIn('type', ['page', 'game', 'legal'])->where('status', 'published')->get(['type', 'key']) as $e) {
            $routes[] = \App\Support\M17\Cms::urlFor((new \App\Models\CmsEntry)->forceFill(['type' => $e->type, 'key' => $e->key]));
        }

        return array_values(array_unique(array_filter($routes)));
    }

    // ------------------------------------------------------------------ pages

    /** GET /v3/seo/pages */
    public function pages(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'seo.view')) {
            return $deny;
        }

        return $this->ok(['results' => SeoPage::orderBy('path')->get()->map(fn ($p) => $this->pageOut($p)), 'knownRoutes' => $this->knownRoutes(),
            'locales' => Locales::enabled()]);
    }

    private function validatePage(Request $r, ?SeoPage $p, array &$errors): array
    {
        $a = [];
        if ($r->exists('path') || ! $p) {
            $path = Seo::normalizePath((string) $r->input('path', ''));
            if (! preg_match('#^/[A-Za-z0-9/_\-.]*$#', $path) || strlen($path) > 191) {
                $errors['path'] = 'Use a site path like /tournaments';
            } elseif (SeoPage::where('path', $path)->when($p, fn ($q) => $q->where('id', '!=', $p->id))->exists()) {
                $errors['path'] = 'This path already has an entry';
            }
            $a['path'] = $path;
        }
        if ($r->exists('label')) {
            $a['label'] = mb_substr(trim(strip_tags((string) $r->input('label'))), 0, 120) ?: null;
        }
        if ($r->exists('meta')) {
            $meta = [];
            foreach ((array) $r->input('meta') as $loc => $row) {
                if (! in_array($loc, Locales::ALL, true) || ! is_array($row)) {
                    continue;
                }
                $t = trim(strip_tags((string) ($row['title'] ?? '')));
                $d = trim(strip_tags((string) ($row['description'] ?? '')));
                if (mb_strlen($t) > 160) {
                    $errors["meta.{$loc}.title"] = 'Title max 160 characters';
                }
                if (mb_strlen($d) > 320) {
                    $errors["meta.{$loc}.description"] = 'Description max 320 characters';
                }
                if ($t !== '' || $d !== '') {
                    $meta[$loc] = array_filter(['title' => $t, 'description' => $d]);
                }
            }
            $a['meta'] = $meta;
        }
        foreach (['canonical' => 'canonical', 'ogImage' => 'og_image'] as $in => $col) {
            if ($r->exists($in)) {
                $v = trim((string) $r->input($in, ''));
                if ($v !== '' && ! Markdown::safeUrl($v)) {
                    $errors[$in] = 'Must be an internal path or https:// link';
                }
                $a[$col] = $v ?: null;
            }
        }
        if ($r->exists('noindex')) {
            $a['noindex'] = (bool) $r->boolean('noindex');
        }
        if ($r->exists('inSitemap')) {
            $a['in_sitemap'] = (bool) $r->boolean('inSitemap');
        }
        if ($r->exists('changefreq')) {
            $v = $r->input('changefreq');
            if ($v !== null && $v !== '' && ! in_array($v, ['always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never'], true)) {
                $errors['changefreq'] = 'Invalid change frequency';
            }
            $a['changefreq'] = $v ?: null;
        }
        if ($r->exists('priority')) {
            $v = $r->input('priority');
            if ($v !== null && $v !== '' && (! is_numeric($v) || $v < 0 || $v > 1)) {
                $errors['priority'] = 'Priority is 0.0 – 1.0';
            }
            $a['priority'] = ($v === null || $v === '') ? null : round((float) $v, 1);
        }

        return $a;
    }

    /** POST /v3/seo/pages */
    public function storePage(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'seo.edit')) {
            return $deny;
        }
        $errors = [];
        $a = $this->validatePage($r, null, $errors);
        if ($errors) {
            return $this->fail('Validation failed', 422, $errors);
        }
        $p = SeoPage::create($a + ['updated_by' => AdminAccess::actorId($r)]);
        Audit::log(AdminAccess::actorId($r), 'seo.page_created', 'seo_page', (string) $p->id, [], $a, $r->input('reason'));
        Seo::bump();

        return $this->ok($this->pageOut($p), 201);
    }

    /** PUT /v3/seo/pages/{id} */
    public function updatePage(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'seo.edit')) {
            return $deny;
        }
        $p = SeoPage::find($id);
        if (! $p) {
            return $this->fail('Not found', 404);
        }
        $errors = [];
        $a = $this->validatePage($r, $p, $errors);
        if ($errors) {
            return $this->fail('Validation failed', 422, $errors);
        }
        $before = $p->only(array_keys($a));
        $p->fill($a + ['updated_by' => AdminAccess::actorId($r)])->save();
        Audit::log(AdminAccess::actorId($r), 'seo.page_updated', 'seo_page', (string) $p->id, $before, $a, $r->input('reason'));
        Seo::bump();

        return $this->ok($this->pageOut($p));
    }

    /** DELETE /v3/seo/pages/{id} */
    public function deletePage(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'seo.edit')) {
            return $deny;
        }
        $p = SeoPage::find($id);
        if (! $p) {
            return $this->fail('Not found', 404);
        }
        Audit::log(AdminAccess::actorId($r), 'seo.page_deleted', 'seo_page', (string) $p->id, $this->pageOut($p), [], $r->input('reason'));
        $p->delete();
        Seo::bump();

        return $this->ok(['deleted' => true]);
    }

    // ------------------------------------------------------------------ redirects

    /** GET /v3/seo/redirects?q= */
    public function redirects(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'seo.view')) {
            return $deny;
        }
        $q = SeoRedirect::query();
        if ($t = trim((string) $r->query('q', ''))) {
            $like = '%'.mb_strtolower($t).'%';
            $q->where(fn ($w) => $w->whereRaw('LOWER(from_path) LIKE ?', [$like])->orWhereRaw('LOWER(to_path) LIKE ?', [$like]));
        }

        return $this->ok(['results' => $q->orderBy('from_path')->limit(1000)->get()->map(fn ($x) => $this->redirectOut($x))]);
    }

    private function validateRedirect(Request $r, ?SeoRedirect $x, array &$errors): array
    {
        $a = [];
        if ($r->exists('from') || ! $x) {
            $from = Seo::normalizePath((string) $r->input('from', ''));
            if ($from === '/' || ! preg_match('#^/[A-Za-z0-9/_\-.%]*$#', $from) || strlen($from) > 191) {
                $errors['from'] = 'Use an old site path like /old-page (not the home page)';
            } elseif (preg_match('#^/(api|uploads|admin|__seo)(/|$)#', $from)) {
                $errors['from'] = 'System paths cannot be redirected';
            } elseif (SeoRedirect::where('from_path', $from)->when($x, fn ($q) => $q->where('id', '!=', $x->id))->exists()) {
                $errors['from'] = 'A redirect for this path already exists';
            }
            $a['from_path'] = $from;
        }
        if ($r->exists('to') || ! $x) {
            $to = trim((string) $r->input('to', ''));
            if (! Markdown::safeUrl($to) || strlen($to) > 500 || str_starts_with($to, 'mailto:')) {
                $errors['to'] = 'Target must be a site path (/new-page) or an https:// link';
            }
            $a['to_path'] = $to;
        }
        $from = $a['from_path'] ?? $x?->from_path;
        $to = $a['to_path'] ?? $x?->to_path;
        if ($from && $to && Seo::normalizePath((string) parse_url($to, PHP_URL_PATH)) === $from && ! str_starts_with($to, 'http')) {
            $errors['to'] = 'A redirect cannot point to itself';
        }
        // loop check: following existing rules from the target must not come back to `from`
        if ($from && $to && ! str_starts_with($to, 'http') && ! isset($errors['to'])) {
            $seen = [$from => true];
            $cur = Seo::normalizePath($to);
            for ($i = 0; $i < 10; $i++) {
                if (isset($seen[$cur])) {
                    $errors['to'] = 'This would create a redirect loop';
                    break;
                }
                $seen[$cur] = true;
                $next = SeoRedirect::where('from_path', $cur)->where('is_active', true)->when($x, fn ($q) => $q->where('id', '!=', $x->id))->value('to_path');
                if (! $next || str_starts_with($next, 'http')) {
                    break;
                }
                $cur = Seo::normalizePath($next);
            }
        }
        if ($r->exists('code')) {
            $c = (int) $r->input('code');
            if (! in_array($c, [301, 302, 307, 308], true)) {
                $errors['code'] = 'Use 301, 302, 307 or 308';
            }
            $a['status_code'] = $c;
        }
        if ($r->exists('active')) {
            $a['is_active'] = (bool) $r->boolean('active');
        }
        if ($r->exists('note')) {
            $a['note'] = mb_substr(trim(strip_tags((string) $r->input('note'))), 0, 300) ?: null;
        }

        return $a;
    }

    /** POST /v3/seo/redirects {from,to,code?,active?,note?} */
    public function storeRedirect(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'seo.edit')) {
            return $deny;
        }
        $errors = [];
        $a = $this->validateRedirect($r, null, $errors);
        if ($errors) {
            return $this->fail('Validation failed', 422, $errors);
        }
        $x = SeoRedirect::create($a + ['created_by' => AdminAccess::actorId($r), 'updated_by' => AdminAccess::actorId($r)]);
        Audit::log(AdminAccess::actorId($r), 'seo.redirect_created', 'seo_redirect', (string) $x->id, [], $a, $r->input('reason'));

        return $this->ok($this->redirectOut($x->refresh()), 201);
    }

    /** PUT /v3/seo/redirects/{id} */
    public function updateRedirect(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'seo.edit')) {
            return $deny;
        }
        $x = SeoRedirect::find($id);
        if (! $x) {
            return $this->fail('Not found', 404);
        }
        $errors = [];
        $a = $this->validateRedirect($r, $x, $errors);
        if ($errors) {
            return $this->fail('Validation failed', 422, $errors);
        }
        $before = $x->only(array_keys($a));
        $x->fill($a + ['updated_by' => AdminAccess::actorId($r)])->save();
        Audit::log(AdminAccess::actorId($r), 'seo.redirect_updated', 'seo_redirect', (string) $x->id, $before, $a, $r->input('reason'));

        return $this->ok($this->redirectOut($x));
    }

    /** DELETE /v3/seo/redirects/{id} */
    public function deleteRedirect(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'seo.edit')) {
            return $deny;
        }
        $x = SeoRedirect::find($id);
        if (! $x) {
            return $this->fail('Not found', 404);
        }
        Audit::log(AdminAccess::actorId($r), 'seo.redirect_deleted', 'seo_redirect', (string) $x->id, $this->redirectOut($x), [], $r->input('reason'));
        $x->delete();

        return $this->ok(['deleted' => true]);
    }

    // ------------------------------------------------------------------ previews

    /** GET /v3/seo/preview?path=&locale= — resolved meta + head tags + crawler snapshot (what Google / link previews see). */
    public function preview(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'seo.view')) {
            return $deny;
        }
        $path = (string) $r->query('path', '/');
        $locale = Locales::normalize((string) $r->query('locale', '')) ?? Locales::default();
        $redirect = Seo::redirectFor($path);
        $m = Seo::resolve($path, $locale);

        return $this->ok(['meta' => $m, 'head' => Seo::headTags($m), 'snapshot' => Seo::snapshotHtml($m),
            'redirect' => $redirect ? $this->redirectOut($redirect) : null]);
    }

    /** GET /v3/seo/robots-sitemap — current robots.txt + sitemap.xml text */
    public function robotsSitemap(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'seo.view')) {
            return $deny;
        }
        $base = Seo::base();
        $host = parse_url($base, PHP_URL_HOST) ?: 'battleasia.gg';
        $xml = Seo::sitemap();

        return $this->ok(['robots' => Seo::robots($host), 'sitemap' => $xml, 'urlCount' => substr_count($xml, '<url>'),
            'indexPath' => Seo::indexPath() ? 'found' : 'missing']);
    }

    /** POST /v3/seo/flush — clear sitemap / meta caches. */
    public function flush(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'seo.edit')) {
            return $deny;
        }
        Seo::bump();
        \App\Support\M17\Cms::bump();
        Audit::log(AdminAccess::actorId($r), 'seo.cache_flushed');

        return $this->ok(['flushed' => true]);
    }

    /** GET /v3/search/insights?days=30 */
    public function insights(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'seo.view')) {
            return $deny;
        }
        $days = max(1, min(365, (int) $r->query('days', 30)));
        $since = now()->subDays($days);
        $base = DB::table('search_queries')->where('created_at', '>=', $since);
        $top = (clone $base)->select('q_norm', DB::raw('count(*) as n'), DB::raw('max(results) as results'))->groupBy('q_norm')->orderByDesc('n')->limit(30)->get();
        $zero = (clone $base)->where('results', 0)->select('q_norm', DB::raw('count(*) as n'))->groupBy('q_norm')->orderByDesc('n')->limit(30)->get();
        $byType = (clone $base)->select('type', DB::raw('count(*) as n'))->groupBy('type')->pluck('n', 'type');
        $total = (clone $base)->count();
        $zeroCount = (clone $base)->where('results', 0)->count();

        return $this->ok(['days' => $days, 'total' => $total, 'zeroResults' => $zeroCount,
            'zeroRate' => $total ? round($zeroCount / $total * 100, 1) : 0, 'top' => $top, 'zero' => $zero, 'byType' => $byType]);
    }
}
