<?php

namespace App\Http\Controllers\Api\M17;

use App\Http\Controllers\Controller;
use App\Models\CmsEntry;
use App\Models\CmsEntryEvent;
use App\Models\CmsRevision;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M17\Cms;
use App\Support\M17\Locales;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Module 17 — admin CMS: entries, drafts (revisions), preview links, publish/schedule/archive/restore/rollback, history. */
class AdminCmsController extends Controller
{
    private function ok(mixed $data, int $code = 200): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $data], $code);
    }

    private function fail(string $message, int $code = 400, array $errors = []): JsonResponse
    {
        return response()->json(['status' => false, 'message' => $message] + ($errors ? ['errors' => $errors] : []), $code);
    }

    private function reason(Request $r, bool $required = true): array
    {
        $reason = trim((string) $r->input('reason', ''));
        if ($required && mb_strlen($reason) < 3) {
            return [null, $this->fail('A reason is required', 422, ['reason' => 'Write a short reason (min 3 characters)'])];
        }

        return [mb_substr($reason, 0, 300) ?: null, null];
    }

    private function names(array $ids): array
    {
        return User::whereIn('id', array_filter(array_unique($ids)))->get(['id', 'username', 'display_name'])
            ->mapWithKeys(fn ($u) => [$u->id => $u->display_name ?: $u->username])->all();
    }

    private function summary(CmsEntry $e, array $versions, array $names = []): array
    {
        $live = $e->status === 'published' && (! $e->unpublish_at || $e->unpublish_at->isFuture());

        return ['id' => (string) $e->id, 'type' => $e->type, 'key' => $e->key, 'title' => $e->title, 'status' => $e->status, 'live' => $live,
            'placement' => $e->placement, 'sort' => (int) $e->sort, 'url' => Cms::urlFor($e),
            'draftVersion' => $versions[$e->draft_revision_id] ?? null, 'publishedVersion' => $versions[$e->published_revision_id] ?? null,
            'scheduledVersion' => $versions[$e->scheduled_revision_id] ?? null, 'hasUnpublishedChanges' => (bool) $e->draft_revision_id,
            'publishAt' => $e->publish_at?->toIso8601String(), 'unpublishAt' => $e->unpublish_at?->toIso8601String(),
            'publishedAt' => $e->published_at?->toIso8601String(), 'archivedAt' => $e->archived_at?->toIso8601String(),
            'updatedAt' => $e->updated_at?->toIso8601String(), 'updatedBy' => $names[$e->updated_by] ?? null, 'isDemo' => (bool) $e->is_demo];
    }

    private function versionsOf(iterable $entries): array
    {
        $ids = [];
        foreach ($entries as $e) {
            array_push($ids, $e->draft_revision_id, $e->published_revision_id, $e->scheduled_revision_id);
        }

        return CmsRevision::whereIn('id', array_filter($ids))->pluck('version', 'id')->all();
    }

    /** GET /v3/cms/types */
    public function types(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'cms.view')) {
            return $deny;
        }
        $out = [];
        foreach (Cms::types() as $k => $t) {
            $out[] = ['type' => $k, 'label' => $t['label'], 'description' => $t['description'] ?? '', 'fields' => $t['fields'],
                'keys' => $t['keys'] ?? null, 'keyPattern' => $t['key_pattern'], 'placements' => $t['placements'] ?? null,
                'url' => $t['url'] ?? null, 'urlMap' => $t['url_map'] ?? null];
        }

        return $this->ok(['types' => $out, 'locales' => Locales::enabled(), 'allLocales' => Locales::ALL, 'defaultLocale' => Locales::default(),
            'seoFields' => array_keys(Cms::SEO_FIELDS), 'previewBase' => rtrim((string) Settings::get('seo.base_url', 'https://battleasia.gg'), '/'),
            'canPublish' => AdminAccess::allows($r->attributes->get('authUser'), 'cms.publish'),
            'canEdit' => AdminAccess::allows($r->attributes->get('authUser'), 'cms.edit')]);
    }

    /** GET /v3/cms/entries?type=&status=&q=&placement= */
    public function index(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'cms.view')) {
            return $deny;
        }
        $deletedLike = '%--deleted-%';
        $keyCol = \Illuminate\Support\Facades\DB::getQueryGrammar()->wrap('key');
        $q = CmsEntry::query()->whereRaw($keyCol.' NOT LIKE ?', [$deletedLike]); // soft-deleted entries stay only in the audit trail
        if ($t = (string) $r->query('type', '')) {
            $q->where('type', $t);
        }
        if ($s = (string) $r->query('status', '')) {
            $s === 'changes' ? $q->whereNotNull('draft_revision_id') : $q->where('status', $s);
        }
        if ($p = (string) $r->query('placement', '')) {
            $q->where('placement', $p);
        }
        if ($term = trim((string) $r->query('q', ''))) {
            $like = '%'.mb_strtolower(str_replace(['%', '_'], ['\\%', '\\_'], $term)).'%';
            $q->where(fn ($w) => $w->whereRaw('LOWER(title) LIKE ?', [$like])->orWhereRaw('LOWER('.\Illuminate\Support\Facades\DB::getQueryGrammar()->wrap('key').') LIKE ?', [$like]));
        }
        $rows = $q->orderBy('type')->orderBy('sort')->orderByDesc('updated_at')->limit(500)->get();
        $versions = $this->versionsOf($rows);
        $names = $this->names($rows->pluck('updated_by')->all());
        $counts = CmsEntry::whereRaw($keyCol.' NOT LIKE ?', [$deletedLike])->selectRaw('type, status, count(*) as n')->groupBy('type', 'status')->get()
            ->groupBy('type')->map(fn ($g) => $g->pluck('n', 'status'));
        $changes = CmsEntry::whereRaw($keyCol.' NOT LIKE ?', [$deletedLike])->whereNotNull('draft_revision_id')
            ->selectRaw('type, count(*) as n')->groupBy('type')->pluck('n', 'type');
        foreach ($changes as $type => $n) {
            $counts[$type] = collect($counts[$type] ?? [])->put('changes', (int) $n);
        }

        return $this->ok(['results' => $rows->map(fn ($e) => $this->summary($e, $versions, $names))->values(), 'counts' => $counts]);
    }

    /** GET /v3/cms/entries/{id} — summary + editable draft (or published) content + history. */
    public function show(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'cms.view')) {
            return $deny;
        }
        $e = CmsEntry::find($id);
        if (! $e) {
            return $this->fail('Not found', 404);
        }
        $editId = $e->draft_revision_id ?: ($e->published_revision_id ?: $e->scheduled_revision_id);
        $edit = $editId ? CmsRevision::find($editId) : null;
        $pub = $e->published_revision_id ? CmsRevision::find($e->published_revision_id) : null;
        $revs = CmsRevision::where('entry_id', $e->id)->orderByDesc('version')->limit(100)->get(['id', 'version', 'note', 'rolled_back_from', 'created_by', 'created_at']);
        $events = CmsEntryEvent::where('entry_id', $e->id)->orderByDesc('id')->limit(100)->get();
        $names = $this->names(array_merge($revs->pluck('created_by')->all(), $events->pluck('actor_id')->all(), [$e->updated_by]));
        $versions = $this->versionsOf([$e]);

        return $this->ok($this->summary($e, $versions, $names) + [
            'content' => (object) ($edit?->content ?? []), 'seo' => (object) ($edit?->seo ?? []), 'editVersion' => $edit?->version,
            'publishedContent' => $pub ? (object) $pub->content : null,
            'revisions' => $revs->map(fn ($v) => ['id' => (string) $v->id, 'version' => (int) $v->version, 'note' => $v->note,
                'rolledBackFrom' => $v->rolled_back_from, 'by' => $names[$v->created_by] ?? null, 'at' => $v->created_at?->toIso8601String(),
                'isPublished' => $v->id === $e->published_revision_id, 'isDraft' => $v->id === $e->draft_revision_id, 'isScheduled' => $v->id === $e->scheduled_revision_id]),
            'history' => $events->map(fn ($ev) => ['action' => $ev->action, 'version' => $ev->version, 'reason' => $ev->reason,
                'by' => $ev->actor_id ? ($names[$ev->actor_id] ?? '#'.$ev->actor_id) : 'System', 'at' => $ev->created_at?->toIso8601String()]),
        ]);
    }

    /** GET /v3/cms/entries/{id}/revisions/{version} — full content of one version (diff / restore preview). */
    public function revision(Request $r, string $id, int $version): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'cms.view')) {
            return $deny;
        }
        $rev = CmsRevision::where('entry_id', $id)->where('version', $version)->first();

        return $rev ? $this->ok(['version' => $rev->version, 'content' => (object) $rev->content, 'seo' => (object) ($rev->seo ?? []), 'note' => $rev->note,
            'at' => $rev->created_at?->toIso8601String()]) : $this->fail('Not found', 404);
    }

    private function metaAttrs(Request $r, string $type, ?CmsEntry $e, array &$errors): array
    {
        $def = Cms::type($type);
        $a = [];
        if ($r->exists('title') || ! $e) {
            $title = trim(strip_tags((string) $r->input('title', '')));
            if ($title === '' || mb_strlen($title) > 160) {
                $errors['title'] = 'Admin title is required (max 160)';
            }
            $a['title'] = $title;
        }
        if ($r->exists('key') || ! $e) {
            $key = strtolower(trim((string) $r->input('key', '')));
            if (! Cms::validKey($type, $key)) {
                $errors['key'] = ! empty($def['keys']) ? 'Key must be one of: '.implode(', ', $def['keys']) : 'Use lowercase letters, numbers and dashes (2–80)';
            } elseif (CmsEntry::where('type', $type)->where('key', $key)->when($e, fn ($q) => $q->where('id', '!=', $e->id))->exists()) {
                $errors['key'] = 'This key is already used';
            }
            $a['key'] = $key;
        }
        if ($r->exists('placement') || (! $e && $type === 'banner')) {
            $p = $r->input('placement');
            if (! empty($def['placements'])) {
                if (! is_string($p) || ! array_key_exists($p, $def['placements'])) {
                    $errors['placement'] = 'Choose a placement';
                }
                $a['placement'] = $p;
            } else {
                $a['placement'] = null;
            }
        }
        if ($r->exists('sort')) {
            $a['sort'] = max(-1000, min(1000, (int) $r->input('sort')));
        }
        if ($r->exists('unpublishAt')) {
            $v = $r->input('unpublishAt');
            if ($v === null || $v === '') {
                $a['unpublish_at'] = null;
            } else {
                try {
                    $a['unpublish_at'] = Carbon::parse((string) $v);
                } catch (\Throwable) {
                    $errors['unpublishAt'] = 'Invalid date';
                }
            }
        }

        return $a;
    }

    /** POST /v3/cms/entries {type,key,title,placement?,sort?,unpublishAt?,content,seo,note?} */
    public function store(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'cms.edit')) {
            return $deny;
        }
        $type = (string) $r->input('type', '');
        if (! Cms::type($type)) {
            return $this->fail('Validation failed', 422, ['type' => 'Unknown type']);
        }
        $errors = [];
        $attrs = $this->metaAttrs($r, $type, null, $errors);
        [$content, $seo, $cErrors] = Cms::validate($type, $r->input('content'), $r->input('seo'));
        $errors += $cErrors;
        if ($errors) {
            return $this->fail('Validation failed', 422, $errors);
        }
        $e = Cms::create($attrs + ['type' => $type], $content, $seo, AdminAccess::actorId($r), $r->input('note'));

        return $this->show($r, (string) $e->id)->setStatusCode(201);
    }

    /** PUT /v3/cms/entries/{id} {title?,key?,placement?,sort?,unpublishAt?,content?,seo?,note?} — content saves a new draft revision. */
    public function update(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'cms.edit')) {
            return $deny;
        }
        $e = CmsEntry::find($id);
        if (! $e) {
            return $this->fail('Not found', 404);
        }
        $errors = [];
        $attrs = $this->metaAttrs($r, $e->type, $e, $errors);
        $content = $seo = null;
        if ($r->exists('content')) {
            [$content, $seo, $cErrors] = Cms::validate($e->type, $r->input('content'), $r->input('seo'));
            $errors += $cErrors;
        }
        if ($errors) {
            return $this->fail('Validation failed', 422, $errors);
        }
        $actor = AdminAccess::actorId($r);
        if ($attrs) {
            $before = array_intersect_key($e->only(array_keys($attrs)), $attrs);
            $e->fill($attrs + ['updated_by' => $actor])->save();
            Audit::log($actor, 'cms.meta_updated', 'cms_entry', (string) $e->id, $before, $attrs);
            Cms::bump();
        }
        if ($content !== null) {
            $editId = $e->draft_revision_id ?: $e->published_revision_id;
            $cur = $editId ? CmsRevision::find($editId) : null;
            if (! $cur || json_encode($cur->content) !== json_encode($content) || json_encode($cur->seo ?? []) !== json_encode($seo)) {
                Cms::saveDraft($e, $content, $seo, $r->input('note'), $actor);
            }
        }

        return $this->show($r, (string) $e->id);
    }

    /** POST /v3/cms/entries/{id}/publish {reason, version?} */
    public function publish(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'cms.publish')) {
            return $deny;
        }
        $e = CmsEntry::find($id);
        if (! $e) {
            return $this->fail('Not found', 404);
        }
        [$reason, $err] = $this->reason($r);
        if ($err) {
            return $err;
        }
        $revId = null;
        if ($r->filled('version')) {
            $revId = CmsRevision::where('entry_id', $e->id)->where('version', (int) $r->input('version'))->value('id');
            if (! $revId) {
                return $this->fail('Unknown version', 404);
            }
        } elseif (! $e->draft_revision_id && $e->status === 'published') {
            return $this->fail('No unpublished changes', 409);
        }
        try {
            Cms::publish($e, $revId, $reason, AdminAccess::actorId($r));
        } catch (\InvalidArgumentException $ex) {
            return $this->fail($ex->getMessage(), 409);
        }

        return $this->show($r, $id);
    }

    /** POST /v3/cms/entries/{id}/schedule {at, reason} */
    public function schedule(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'cms.publish')) {
            return $deny;
        }
        $e = CmsEntry::find($id);
        if (! $e) {
            return $this->fail('Not found', 404);
        }
        [$reason, $err] = $this->reason($r);
        if ($err) {
            return $err;
        }
        try {
            $at = Carbon::parse((string) $r->input('at'));
        } catch (\Throwable) {
            return $this->fail('Validation failed', 422, ['at' => 'Pick a date and time']);
        }
        if ($at->lte(now()->addMinute())) {
            return $this->fail('Validation failed', 422, ['at' => 'Pick a time in the future']);
        }
        if ($e->unpublish_at && $at->gte($e->unpublish_at)) {
            return $this->fail('Validation failed', 422, ['at' => 'Must be before the end of the display window']);
        }
        if (! $e->draft_revision_id && ! $e->published_revision_id) {
            return $this->fail('Nothing to schedule', 409);
        }
        Cms::schedule($e, $at, $reason, AdminAccess::actorId($r));

        return $this->show($r, $id);
    }

    /** POST /v3/cms/entries/{id}/unschedule {reason} */
    public function unschedule(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'cms.publish')) {
            return $deny;
        }
        $e = CmsEntry::find($id);
        if (! $e || ! $e->scheduled_revision_id) {
            return $this->fail('Nothing scheduled', 404);
        }
        [$reason, $err] = $this->reason($r, false);
        Cms::unschedule($e, $reason, AdminAccess::actorId($r));

        return $this->show($r, $id);
    }

    /** POST /v3/cms/entries/{id}/archive {reason} */
    public function archive(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'cms.publish')) {
            return $deny;
        }
        $e = CmsEntry::find($id);
        if (! $e) {
            return $this->fail('Not found', 404);
        }
        if ($e->status === 'archived') {
            return $this->fail('Already archived', 409);
        }
        [$reason, $err] = $this->reason($r);
        if ($err) {
            return $err;
        }
        Cms::archive($e, $reason, AdminAccess::actorId($r));

        return $this->show($r, $id);
    }

    /** POST /v3/cms/entries/{id}/restore {reason} */
    public function restore(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'cms.publish')) {
            return $deny;
        }
        $e = CmsEntry::find($id);
        if (! $e || $e->status !== 'archived') {
            return $this->fail('Only archived entries can be restored', 409);
        }
        [$reason, $err] = $this->reason($r);
        if ($err) {
            return $err;
        }
        Cms::restore($e, $reason, AdminAccess::actorId($r));

        return $this->show($r, $id);
    }

    /** POST /v3/cms/entries/{id}/rollback/{version} {reason} */
    public function rollback(Request $r, string $id, int $version): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'cms.publish')) {
            return $deny;
        }
        $e = CmsEntry::find($id);
        if (! $e) {
            return $this->fail('Not found', 404);
        }
        [$reason, $err] = $this->reason($r);
        if ($err) {
            return $err;
        }
        try {
            Cms::rollback($e, $version, $reason, AdminAccess::actorId($r));
        } catch (\InvalidArgumentException $ex) {
            return $this->fail($ex->getMessage(), 404);
        }

        return $this->show($r, $id);
    }

    /** POST /v3/cms/entries/{id}/preview {version?} -> {token, url, expiresInMinutes} */
    public function previewLink(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'cms.view')) {
            return $deny;
        }
        $e = CmsEntry::find($id);
        if (! $e) {
            return $this->fail('Not found', 404);
        }
        $rev = $r->filled('version')
            ? CmsRevision::where('entry_id', $e->id)->where('version', (int) $r->input('version'))->first()
            : CmsRevision::find($e->draft_revision_id ?: ($e->scheduled_revision_id ?: $e->published_revision_id));
        if (! $rev) {
            return $this->fail('Nothing to preview', 404);
        }
        $token = Cms::previewToken($e, $rev);
        $base = rtrim((string) Settings::get('seo.base_url', 'https://battleasia.gg'), '/');
        $url = Cms::urlFor($e) ?? ($e->type === 'banner' ? ($e->placement === 'play_top' ? '/user/play' : '/') : ($e->type === 'faq' || $e->type === 'footer' ? '/' : '/'));
        Audit::log(AdminAccess::actorId($r), 'cms.preview_link', 'cms_entry', (string) $e->id, [], ['version' => $rev->version]);

        return $this->ok(['token' => $token, 'path' => $url.(str_contains($url, '?') ? '&' : '?').'cmsPreview='.$token, 'base' => $base,
            'version' => $rev->version, 'expiresInMinutes' => (int) Settings::get('cms.preview_ttl_minutes', 60)]);
    }

    /** DELETE /v3/cms/entries/{id} {reason} — only never-published entries; published ones are archived instead. */
    public function destroy(Request $r, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'cms.publish')) {
            return $deny;
        }
        $e = CmsEntry::find($id);
        if (! $e) {
            return $this->fail('Not found', 404);
        }
        $wasPublished = $e->published_revision_id || CmsEntryEvent::where('entry_id', $e->id)->whereIn('action', ['published', 'auto_published'])->exists();
        if ($wasPublished && $e->status !== 'archived') {
            return $this->fail('Published content cannot be deleted — archive it first', 409);
        }
        [$reason, $err] = $this->reason($r);
        if ($err) {
            return $err;
        }
        Audit::log(AdminAccess::actorId($r), $wasPublished ? 'cms.deleted_archived' : 'cms.deleted_draft', 'cms_entry', (string) $e->id, ['type' => $e->type, 'key' => $e->key, 'title' => $e->title], [], $reason);
        $e->status = 'archived';
        $e->archived_at = $e->archived_at ?: now();
        $e->published_revision_id = null;
        $e->scheduled_revision_id = null;
        $e->publish_at = null;
        $e->key = mb_substr($e->key.'--deleted-'.$e->id, 0, 120); // frees the key; revisions/events stay for the audit trail
        $e->save();

        return $this->ok(['deleted' => true]);
    }
}
