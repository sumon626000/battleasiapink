<?php

namespace App\Support\M17;

use App\Models\CmsEntry;
use App\Models\CmsEntryEvent;
use App\Models\CmsRevision;
use App\Support\Audit;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Module 17 — CMS engine: typed content per locale, immutable revisions, draft → preview → publish/schedule → archive,
 * rollback (= new revision copied from an old one, then published), per-locale fallback, public cache with a version stamp.
 */
class Cms
{
    public const SEO_FIELDS = ['title' => 160, 'description' => 320, 'image' => 500, 'canonical' => 500];

    public static function types(): array
    {
        return (array) config('m17_cms_types', []);
    }

    public static function type(string $type): ?array
    {
        return self::types()[$type] ?? null;
    }

    // ------------------------------------------------------------------ cache

    public static function cacheVersion(): int
    {
        return (int) Cache::get('m17:cms:ver', 1);
    }

    public static function bump(): void
    {
        Cache::forever('m17:cms:ver', self::cacheVersion() + 1);
        Cache::forget('m17:sitemap');
    }

    // ------------------------------------------------------------------ validation

    /** @return array{0:mixed,1:?string} [clean value, error] */
    private static function cleanField(array $f, mixed $v): array
    {
        $type = $f['type'];
        if ($type === 'list') {
            if ($v === null || $v === '') {
                return [[], null];
            }
            if (! is_array($v) || ! array_is_list($v)) {
                return [null, 'must be a list'];
            }
            if (isset($f['max']) && count($v) > $f['max']) {
                return [null, "at most {$f['max']} items"];
            }
            $items = [];
            foreach ($v as $i => $row) {
                if (! is_array($row)) {
                    return [null, 'item '.($i + 1).' is invalid'];
                }
                $clean = [];
                foreach ($f['fields'] as $sub) {
                    [$cv, $err] = self::cleanField($sub, $row[$sub['key']] ?? null);
                    if ($err) {
                        return [null, 'item '.($i + 1).' '.$sub['label'].': '.$err];
                    }
                    $clean[$sub['key']] = $cv;
                }
                $items[] = $clean;
            }

            return [$items, null];
        }
        if ($type === 'int') {
            if ($v === null || $v === '') {
                return [null, null];
            }
            if (! is_numeric($v) || (int) $v != $v) {
                return [null, 'must be a whole number'];
            }
            $v = (int) $v;
            if (isset($f['min']) && $v < $f['min']) {
                return [null, "must be at least {$f['min']}"];
            }

            return [$v, null];
        }
        if (! is_scalar($v) && $v !== null) {
            return [null, 'must be text'];
        }
        $s = trim((string) $v);
        // strip control chars except newlines/tabs
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
        if ($s === '') {
            return ['', null];
        }
        $max = $f['max'] ?? match ($type) { 'markdown', 'text' => 20000, default => 500 };
        if (mb_strlen($s) > $max) {
            return [null, "must be at most {$max} characters"];
        }
        switch ($type) {
            case 'string':
                return [preg_replace('/\s+/u', ' ', strip_tags($s)), null];
            case 'text':
            case 'markdown':
                return [str_replace(["\r\n", "\r"], "\n", $s), null]; // escaped at render time
            case 'url':
            case 'image':
                return Markdown::safeUrl($s) ? [$s, null] : [null, 'must be an internal path (/…) or an https:// link'];
            case 'select':
                return array_key_exists($s, $f['options'] ?? []) ? [$s, null] : [null, 'is not an allowed option'];
            case 'date':
                return preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) && strtotime($s) ? [$s, null] : [null, 'must be YYYY-MM-DD'];
        }

        return [$s, null];
    }

    /**
     * Validate {locale:{field:value}} content + {locale:{title,description,image,canonical,noindex}} seo.
     * Required fields are required in English only (other locales fall back field by field).
     *
     * @return array{0:array,1:array,2:array<string,string>} [content, seo, errors]
     */
    public static function validate(string $type, mixed $content, mixed $seo): array
    {
        $def = self::type($type);
        $errors = [];
        $outC = [];
        $outS = [];
        $content = is_array($content) ? $content : [];
        $seo = is_array($seo) ? $seo : [];
        foreach ($content as $loc => $vals) {
            if (! in_array($loc, Locales::ALL, true)) {
                $errors["content.{$loc}"] = 'Unknown language';

                continue;
            }
            if (! is_array($vals)) {
                $errors["content.{$loc}"] = 'Must be an object';

                continue;
            }
            $row = [];
            foreach ($def['fields'] as $f) {
                [$cv, $err] = self::cleanField($f, $vals[$f['key']] ?? null);
                if ($err) {
                    $errors["content.{$loc}.{$f['key']}"] = $f['label'].' '.$err;

                    continue;
                }
                if ($cv !== null && $cv !== '' && $cv !== []) {
                    $row[$f['key']] = $cv;
                }
            }
            if ($row) {
                $outC[$loc] = $row;
            }
        }
        foreach ($def['fields'] as $f) {
            if (! empty($f['required']) && empty($outC['en'][$f['key']]) && ! isset($errors["content.en.{$f['key']}"])) {
                $errors["content.en.{$f['key']}"] = $f['label'].' is required (English)';
            }
        }
        foreach ($seo as $loc => $vals) {
            if (! in_array($loc, Locales::ALL, true) || ! is_array($vals)) {
                continue;
            }
            $row = [];
            foreach (self::SEO_FIELDS as $k => $max) {
                $v = trim((string) ($vals[$k] ?? ''));
                if ($v === '') {
                    continue;
                }
                if (mb_strlen($v) > $max) {
                    $errors["seo.{$loc}.{$k}"] = "SEO {$k} must be at most {$max} characters";

                    continue;
                }
                if (in_array($k, ['image', 'canonical'], true) && ! Markdown::safeUrl($v)) {
                    $errors["seo.{$loc}.{$k}"] = "SEO {$k} must be an internal path or https:// link";

                    continue;
                }
                $row[$k] = strip_tags($v);
            }
            if (! empty($vals['noindex'])) {
                $row['noindex'] = true;
            }
            if ($row) {
                $outS[$loc] = $row;
            }
        }

        return [$outC, $outS, $errors];
    }

    public static function validKey(string $type, string $key): bool
    {
        $def = self::type($type);
        if (! $def || ! preg_match('/^'.$def['key_pattern'].'$/', $key)) {
            return false;
        }

        return empty($def['keys']) || in_array($key, $def['keys'], true);
    }

    // ------------------------------------------------------------------ workflow

    private static function event(CmsEntry $e, string $action, ?CmsRevision $rev, ?string $reason, ?int $actor): void
    {
        CmsEntryEvent::create(['entry_id' => $e->id, 'revision_id' => $rev?->id, 'version' => $rev?->version, 'action' => $action,
            'reason' => $reason ? mb_substr($reason, 0, 300) : null, 'actor_id' => $actor, 'created_at' => now()]);
    }

    public static function newRevision(CmsEntry $e, array $content, array $seo, ?string $note, ?int $actor, ?int $rolledBackFrom = null): CmsRevision
    {
        $next = (int) CmsRevision::where('entry_id', $e->id)->max('version') + 1;

        return CmsRevision::create(['entry_id' => $e->id, 'version' => $next, 'content' => $content, 'seo' => $seo,
            'note' => $note ? mb_substr($note, 0, 300) : null, 'rolled_back_from' => $rolledBackFrom, 'created_by' => $actor, 'created_at' => now()]);
    }

    public static function create(array $attrs, array $content, array $seo, ?int $actor, ?string $note = null): CmsEntry
    {
        return DB::transaction(function () use ($attrs, $content, $seo, $actor, $note) {
            $e = CmsEntry::create($attrs + ['status' => 'draft', 'created_by' => $actor, 'updated_by' => $actor]);
            $rev = self::newRevision($e, $content, $seo, $note ?: 'Created', $actor);
            $e->draft_revision_id = $rev->id;
            $e->save();
            self::event($e, 'created', $rev, $note, $actor);
            Audit::log($actor, 'cms.created', 'cms_entry', (string) $e->id, [], ['type' => $e->type, 'key' => $e->key, 'version' => $rev->version]);

            return $e;
        });
    }

    public static function saveDraft(CmsEntry $e, array $content, array $seo, ?string $note, ?int $actor): CmsRevision
    {
        return DB::transaction(function () use ($e, $content, $seo, $note, $actor) {
            $rev = self::newRevision($e, $content, $seo, $note, $actor);
            $e->draft_revision_id = $rev->id;
            $e->updated_by = $actor;
            $e->save();
            self::event($e, 'saved', $rev, $note, $actor);
            Audit::log($actor, 'cms.draft_saved', 'cms_entry', (string) $e->id, [], ['version' => $rev->version], $note);

            return $rev;
        });
    }

    /** Publish the given revision (default: current draft, else re-publish the published one). */
    public static function publish(CmsEntry $e, ?int $revisionId, ?string $reason, ?int $actor, string $action = 'published'): CmsRevision
    {
        return DB::transaction(function () use ($e, $revisionId, $reason, $actor, $action) {
            $e = CmsEntry::whereKey($e->id)->lockForUpdate()->first();
            $revId = $revisionId ?: ($e->draft_revision_id ?: $e->published_revision_id);
            $rev = $revId ? CmsRevision::where('entry_id', $e->id)->whereKey($revId)->first() : null;
            if (! $rev) {
                throw new \InvalidArgumentException('Nothing to publish');
            }
            $before = ['status' => $e->status, 'published_version' => $e->published_revision_id ? CmsRevision::find($e->published_revision_id)?->version : null];
            $e->published_revision_id = $rev->id;
            $e->draft_revision_id = null;
            if ($e->scheduled_revision_id === $rev->id || $action === 'auto_published') {
                $e->scheduled_revision_id = null;
                $e->publish_at = null;
            }
            $e->status = 'published';
            $e->published_at = now();
            $e->archived_at = null;
            $e->search_text = self::searchText($e->type, (array) $rev->content);
            $e->updated_by = $actor ?? $e->updated_by;
            $e->save();
            self::event($e, $action, $rev, $reason, $actor);
            Audit::log($actor, 'cms.'.$action, 'cms_entry', (string) $e->id, $before, ['status' => 'published', 'published_version' => $rev->version], $reason, ['type' => $e->type, 'key' => $e->key]);
            DB::afterCommit(fn () => self::bump());

            return $rev;
        });
    }

    public static function schedule(CmsEntry $e, Carbon $at, ?string $reason, ?int $actor): CmsRevision
    {
        return DB::transaction(function () use ($e, $at, $reason, $actor) {
            $revId = $e->draft_revision_id ?: $e->published_revision_id;
            $rev = CmsRevision::where('entry_id', $e->id)->whereKey($revId)->firstOrFail();
            $e->scheduled_revision_id = $rev->id;
            $e->publish_at = $at;
            if ($e->status === 'draft' || $e->status === 'archived') {
                $e->status = 'scheduled';
            }
            $e->updated_by = $actor;
            $e->save();
            self::event($e, 'scheduled', $rev, $reason, $actor);
            Audit::log($actor, 'cms.scheduled', 'cms_entry', (string) $e->id, [], ['version' => $rev->version, 'publish_at' => $at->toIso8601String()], $reason);

            return $rev;
        });
    }

    public static function unschedule(CmsEntry $e, ?string $reason, ?int $actor): void
    {
        $was = $e->publish_at?->toIso8601String();
        $e->scheduled_revision_id = null;
        $e->publish_at = null;
        if ($e->status === 'scheduled') {
            $e->status = $e->published_revision_id ? 'published' : 'draft';
        }
        $e->updated_by = $actor;
        $e->save();
        self::event($e, 'unscheduled', null, $reason, $actor);
        Audit::log($actor, 'cms.unscheduled', 'cms_entry', (string) $e->id, ['publish_at' => $was], [], $reason);
    }

    public static function archive(CmsEntry $e, ?string $reason, ?int $actor, string $action = 'archived'): void
    {
        $before = $e->status;
        $e->status = 'archived';
        $e->archived_at = now();
        $e->scheduled_revision_id = null;
        $e->publish_at = null;
        $e->updated_by = $actor ?? $e->updated_by;
        $e->save();
        self::event($e, $action, null, $reason, $actor);
        Audit::log($actor, 'cms.'.$action, 'cms_entry', (string) $e->id, ['status' => $before], ['status' => 'archived'], $reason);
        self::bump();
    }

    public static function restore(CmsEntry $e, ?string $reason, ?int $actor): void
    {
        $e->status = $e->published_revision_id ? 'published' : 'draft';
        $e->archived_at = null;
        if ($e->unpublish_at && $e->unpublish_at->isPast()) {
            $e->unpublish_at = null; // re-opened window
        }
        $e->updated_by = $actor;
        $e->save();
        self::event($e, 'restored', null, $reason, $actor);
        Audit::log($actor, 'cms.restored', 'cms_entry', (string) $e->id, ['status' => 'archived'], ['status' => $e->status], $reason);
        self::bump();
    }

    /** Rollback = copy an old version into a new revision and publish it (history is never rewritten). */
    public static function rollback(CmsEntry $e, int $version, ?string $reason, ?int $actor): CmsRevision
    {
        $old = CmsRevision::where('entry_id', $e->id)->where('version', $version)->first();
        if (! $old) {
            throw new \InvalidArgumentException('Unknown version');
        }

        return DB::transaction(function () use ($e, $old, $reason, $actor) {
            $rev = self::newRevision($e, (array) $old->content, (array) ($old->seo ?? []), 'Rollback to v'.$old->version, $actor, $old->version);
            self::event($e, 'rolled_back', $rev, $reason, $actor);

            return self::publish($e->refresh(), $rev->id, $reason, $actor);
        });
    }

    /** Scheduler: publish due schedules, end banner windows. Idempotent. @return array{published:int,unpublished:int} */
    public static function tick(): array
    {
        $pub = 0;
        $unpub = 0;
        foreach (CmsEntry::whereNotNull('scheduled_revision_id')->where('publish_at', '<=', now())->limit(100)->get() as $e) {
            try {
                self::publish($e, $e->scheduled_revision_id, 'Scheduled publish', null, 'auto_published');
                $pub++;
            } catch (\Throwable $ex) {
                report($ex);
            }
        }
        foreach (CmsEntry::where('status', 'published')->whereNotNull('unpublish_at')->where('unpublish_at', '<=', now())->limit(100)->get() as $e) {
            self::archive($e, 'Display window ended', null, 'auto_unpublished');
            $unpub++;
        }

        return ['published' => $pub, 'unpublished' => $unpub];
    }

    // ------------------------------------------------------------------ output

    public static function searchText(string $type, array $content): string
    {
        $parts = [];
        array_walk_recursive($content, function ($v) use (&$parts) {
            if (is_string($v) && ! preg_match('#^(https://|/)\S*$#', $v)) {
                $parts[] = $v;
            }
        });

        return mb_strtolower(mb_substr(Markdown::plain(implode(' ', $parts)), 0, 60000));
    }

    /** Merge content field by field along the locale chain; adds `<field>_html` for markdown fields. */
    public static function localize(string $type, array $content, array $seo, string $locale): array
    {
        $def = self::type($type) ?? ['fields' => []];
        $chain = Locales::chain($locale);
        $out = [];
        $used = 'en';
        foreach ($def['fields'] as $f) {
            $val = null;
            foreach ($chain as $l) {
                $v = $content[$l][$f['key']] ?? null;
                if ($v !== null && $v !== '' && $v !== []) {
                    $val = $v;
                    if ($l === $locale) {
                        $used = $locale;
                    }
                    break;
                }
            }
            $val ??= $f['default'] ?? ($f['type'] === 'list' ? [] : '');
            $out[$f['key']] = $val;
            if ($f['type'] === 'markdown') {
                $out[$f['key'].'_html'] = Markdown::render((string) $val);
            }
            if ($f['type'] === 'list') {
                foreach ($f['fields'] as $sub) {
                    if ($sub['type'] === 'markdown') {
                        foreach ($out[$f['key']] as $i => $row) {
                            $out[$f['key']][$i][$sub['key'].'_html'] = Markdown::render((string) ($row[$sub['key']] ?? ''));
                        }
                    }
                }
            }
        }
        $s = [];
        foreach ($chain as $l) {
            foreach ((array) ($seo[$l] ?? []) as $k => $v) {
                $s[$k] ??= $v;
            }
        }

        return ['fields' => $out, 'seo' => $s, 'locale' => $used];
    }

    public static function urlFor(CmsEntry $e): ?string
    {
        $def = self::type($e->type) ?? [];
        if (isset($def['url_map'][$e->key])) {
            return $def['url_map'][$e->key];
        }

        return isset($def['url']) ? str_replace('{key}', $e->key, $def['url']) : null;
    }

    public static function out(CmsEntry $e, CmsRevision $rev, string $locale): array
    {
        $loc = self::localize($e->type, (array) $rev->content, (array) ($rev->seo ?? []), $locale);

        return ['id' => (string) $e->id, 'type' => $e->type, 'key' => $e->key, 'placement' => $e->placement, 'sort' => (int) $e->sort,
            'version' => (int) $rev->version, 'url' => self::urlFor($e), 'locale' => $loc['locale'], 'fields' => $loc['fields'], 'seo' => $loc['seo'],
            'publishedAt' => $e->published_at?->toIso8601String(), 'updatedAt' => ($rev->created_at ?? $e->updated_at)?->toIso8601String()];
    }

    private static function live($q)
    {
        return $q->where('status', 'published')->whereNotNull('published_revision_id')
            ->where(fn ($w) => $w->whereNull('unpublish_at')->orWhere('unpublish_at', '>', now()));
    }

    public static function publicEntry(string $type, string $key, string $locale): ?array
    {
        if (! Settings::enabled('cms')) {
            return null;
        }
        $ck = "m17:cms:{$type}:{$key}:{$locale}:v".self::cacheVersion();

        $hit = Cache::remember($ck, 300, function () use ($type, $key, $locale) {
            $e = self::live(CmsEntry::where('type', $type)->where('key', $key))->first();
            $rev = $e ? CmsRevision::find($e->published_revision_id) : null;

            return $e && $rev ? self::out($e, $rev, $locale) : false;
        });

        return $hit ?: null;
    }

    public static function publicList(string $type, ?string $placement, string $locale): array
    {
        if (! Settings::enabled('cms')) {
            return [];
        }
        $ck = "m17:cms:list:{$type}:".($placement ?: '-').":{$locale}:v".self::cacheVersion();

        // short TTL: banner windows end on their own time even without a publish
        return Cache::remember($ck, 60, function () use ($type, $placement, $locale) {
            $q = self::live(CmsEntry::where('type', $type));
            if ($placement) {
                $q->where('placement', $placement);
            }
            $rows = $q->orderBy('sort')->orderByDesc('published_at')->limit(50)->get();
            $revs = CmsRevision::whereIn('id', $rows->pluck('published_revision_id'))->get()->keyBy('id');
            if ($type === 'banner') {
                $rows = $rows->take((int) Settings::get('cms.max_banners_per_placement', 3));
            }

            return $rows->filter(fn ($e) => isset($revs[$e->published_revision_id]))
                ->map(fn ($e) => self::out($e, $revs[$e->published_revision_id], $locale))->values()->all();
        });
    }

    // ------------------------------------------------------------------ preview tokens

    public static function previewToken(CmsEntry $e, CmsRevision $rev): string
    {
        $exp = time() + 60 * (int) Settings::get('cms.preview_ttl_minutes', 60);
        $payload = $e->id.'.'.$rev->id.'.'.$exp;

        return rtrim(strtr(base64_encode($payload), '+/', '-_'), '=').'.'.substr(hash_hmac('sha256', 'cms-preview|'.$payload, (string) config('app.key')), 0, 32);
    }

    /** @return array{0:CmsEntry,1:CmsRevision}|null */
    public static function verifyPreview(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }
        $payload = base64_decode(strtr($parts[0], '-_', '+/'), true);
        if (! $payload || ! preg_match('/^(\d+)\.(\d+)\.(\d+)$/', $payload, $m)) {
            return null;
        }
        $sig = substr(hash_hmac('sha256', 'cms-preview|'.$payload, (string) config('app.key')), 0, 32);
        if (! hash_equals($sig, $parts[1]) || (int) $m[3] < time()) {
            return null;
        }
        $e = CmsEntry::find($m[1]);
        $rev = $e ? CmsRevision::where('entry_id', $e->id)->whereKey($m[2])->first() : null;

        return $e && $rev ? [$e, $rev] : null;
    }
}
