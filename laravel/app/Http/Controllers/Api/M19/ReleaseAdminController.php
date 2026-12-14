<?php

namespace App\Http\Controllers\Api\M19;

use App\Http\Controllers\Controller;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M19\ApkInspector;
use App\Support\M19\Releases;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Module 19 — APK releases. Permission `system.releases`.
 * Upload is chunked (works under any PHP upload_max_filesize): POST uploads -> POST uploads/{id}/chunk (repeat) -> POST releases {uploadId,…}.
 * A small APK can also be sent in one request as multipart `apk` to POST releases.
 */
class ReleaseAdminController extends Controller
{
    use Responds;

    private const LOCALES = ['en', 'bn', 'hi', 'ur', 'zh'];

    /** GET /v3/system/releases?demo=1 */
    public function index(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.releases')) {
            return $deny;
        }
        $rows = DB::table('app_releases')->when(! $request->boolean('demo'), fn ($q) => $q->where('is_demo', false))
            ->orderByDesc('version_code')->orderByDesc('id')->limit(200)->get();
        $latest = Releases::latest(null);

        return $this->ok([
            'releases' => $rows->map(fn ($r) => Releases::serialize($r)),
            'latestVersionCode' => $latest ? (int) $latest->version_code : null,
            'versionPreview' => Releases::versionInfo(new Request(['versionCode' => 1])),
            'settings' => [
                'packageName' => Settings::get('system.apk_package_name'), 'requireSigned' => (bool) Settings::get('system.apk_require_signed'),
                'maxMb' => (int) Settings::get('system.apk_max_mb', 200), 'promptsEnabled' => (bool) Settings::get('system.update_prompt_enabled', true),
            ],
            'chunkBytes' => self::chunkBytes(),
            'locales' => self::LOCALES,
        ]);
    }

    /** POST /v3/system/releases/uploads {fileName, size} -> {uploadId, chunkBytes} */
    public function startUpload(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.releases')) {
            return $deny;
        }
        $size = (int) $request->input('size', 0);
        $max = (int) Settings::get('system.apk_max_mb', 200) * 1048576;
        if ($size <= 0 || $size > $max) {
            return $this->fail('File size must be between 1 byte and '.($max / 1048576).' MB', 422, ['file' => 'Too large or empty']);
        }
        if (! str_ends_with(strtolower((string) $request->input('fileName', '')), '.apk')) {
            return $this->fail('Choose an .apk file', 422, ['file' => 'Must be an .apk']);
        }
        $this->cleanupIncoming();
        $id = Str::lower(Str::random(24));
        $dir = $this->incomingDir();
        file_put_contents($dir.'/'.$id.'.part', '');
        Cache::put('m19:upload:'.$id, ['admin' => (int) AdminAccess::actorId($request), 'size' => $size, 'received' => 0, 'next' => 0], 86400);

        return $this->ok(['uploadId' => $id, 'chunkBytes' => self::chunkBytes()], 201);
    }

    /** POST /v3/system/releases/uploads/{id}/chunk?index=n (multipart `chunk`) */
    public function chunk(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.releases')) {
            return $deny;
        }
        $meta = $this->uploadMeta($request, $id);
        if (! $meta) {
            return $this->fail('Upload not found or expired — start again', 404);
        }
        $index = (int) $request->query('index', $request->input('index', -1));
        if ($index !== $meta['next']) {
            return $this->fail('Unexpected chunk '.$index.' (expected '.$meta['next'].')', 409, [], 'chunk_order');
        }
        $file = $request->file('chunk');
        if (! $file || ! $file->isValid()) {
            return $this->fail('Chunk missing or rejected by the server', 422, ['chunk' => 'Required']);
        }
        $len = (int) $file->getSize();
        if ($len <= 0 || $len > self::chunkBytes() || $meta['received'] + $len > $meta['size']) {
            return $this->fail('Chunk size is invalid', 422, ['chunk' => 'Invalid size']);
        }
        $out = fopen($this->incomingDir().'/'.$id.'.part', 'ab');
        $in = fopen($file->getRealPath(), 'rb');
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
        $meta['received'] += $len;
        $meta['next']++;
        Cache::put('m19:upload:'.$id, $meta, 86400);

        return $this->ok(['received' => $meta['received'], 'size' => $meta['size'], 'complete' => $meta['received'] === $meta['size']]);
    }

    /** POST /v3/system/releases {uploadId | apk(file), versionName?, versionCode?, changelog{}, minSupportedCode, forceUpdate, rolloutPercent, reason} -> draft */
    public function store(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.releases')) {
            return $deny;
        }
        $actor = AdminAccess::actorId($request);
        $tmp = null;
        $uploadId = (string) $request->input('uploadId', '');
        if ($uploadId !== '') {
            $meta = $this->uploadMeta($request, $uploadId);
            if (! $meta) {
                return $this->fail('Upload not found or expired — start again', 404);
            }
            if ($meta['received'] !== $meta['size']) {
                return $this->fail('Upload is incomplete ('.$meta['received'].' of '.$meta['size'].' bytes)', 409);
            }
            $tmp = $this->incomingDir().'/'.$uploadId.'.part';
        } elseif ($request->hasFile('apk')) {
            $f = $request->file('apk');
            if (! $f->isValid()) {
                return $this->fail('Upload rejected by the server (file too large for one request?) — use the chunked uploader', 422, ['file' => 'Rejected']);
            }
            if ((int) $f->getSize() > (int) Settings::get('system.apk_max_mb', 200) * 1048576) {
                return $this->fail('APK is too large', 422, ['file' => 'Too large']);
            }
            $tmp = $f->getRealPath();
        } else {
            return $this->fail('Upload an APK first', 422, ['file' => 'Required']);
        }

        $insp = ApkInspector::inspect($tmp);
        $errors = [];
        if (! $insp['ok']) {
            $errors['file'] = implode('; ', $insp['errors']);
        }
        $expectedPkg = trim((string) Settings::get('system.apk_package_name', ''));
        if ($insp['ok'] && $expectedPkg !== '' && $insp['package'] !== $expectedPkg) {
            $errors['file'] = 'Package "'.($insp['package'] ?? '?').'" does not match the expected "'.$expectedPkg.'"';
        }
        if ($insp['ok'] && (bool) Settings::get('system.apk_require_signed', true) && ! $insp['signed']) {
            $errors['file'] = 'The APK is not signed (build with the release keystore)';
        }
        $code = $request->filled('versionCode') ? (int) $request->input('versionCode') : ($insp['versionCode'] ?? 0);
        if ($insp['versionCode'] !== null && $request->filled('versionCode') && (int) $request->input('versionCode') !== $insp['versionCode']) {
            $errors['versionCode'] = 'Does not match the APK (manifest versionCode '.$insp['versionCode'].')';
        }
        if ($code < 1) {
            $errors['versionCode'] = 'Version code is required';
        }
        $name = trim((string) ($request->input('versionName') ?: ($insp['versionName'] ?? '')));
        if ($name === '' || mb_strlen($name) > 40) {
            $errors['versionName'] = 'Version name is required (max 40)';
        }
        if ($code > 0 && DB::table('app_releases')->where('version_code', $code)->where('is_demo', false)->where('status', '!=', 'withdrawn')->exists()) {
            $errors['versionCode'] = 'A release with version code '.$code.' already exists';
        }
        $latest = Releases::latest(null);
        if ($code > 0 && $latest && $code <= (int) $latest->version_code) {
            $errors['versionCode'] = 'Must be higher than the live release ('.$latest->version_code.') — Android cannot install a lower version over a higher one';
        }
        [$fields, $fieldErrors] = $this->metaFields($request, null, $code);
        $errors += $fieldErrors;
        if ($errors) {
            // A chunked upload is kept (same uploadId) so the admin can fix the details and retry without re-uploading.
            return response()->json(['status' => false, 'message' => 'The release could not be created', 'code' => 'invalid_release', 'errors' => $errors, 'inspection' => $insp], 422);
        }

        $sha = hash_file('sha256', $tmp);
        $fileName = $code.'-'.substr($sha, 0, 12).'.apk';
        $dest = Releases::dir().'/'.$fileName;
        if ($uploadId !== '') {
            rename($tmp, $dest);
            Cache::forget('m19:upload:'.$uploadId);
        } else {
            copy($tmp, $dest);
        }
        @chmod($dest, 0640);
        $now = now();
        $id = DB::table('app_releases')->insertGetId($fields + [
            'version_code' => $code, 'version_name' => $name, 'status' => 'draft', 'file_name' => $fileName, 'file_size' => (int) filesize($dest),
            'sha256' => $sha, 'package_name' => $insp['package'], 'manifest_version_code' => $insp['versionCode'], 'manifest_version_name' => $insp['versionName'],
            'min_sdk' => $insp['minSdk'], 'signature_scheme' => $insp['signatureScheme'], 'inspection' => json_encode($insp),
            'created_by' => $actor, 'is_demo' => false, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $row = DB::table('app_releases')->find($id);
        Audit::log($actor, 'system.release.uploaded', 'app_release', (string) $id, [], ['versionCode' => $code, 'versionName' => $name, 'sha256' => $sha, 'size' => (int) $row->file_size], $this->reason($request, false));

        return $this->ok(Releases::serialize($row), 201);
    }

    /** PUT /v3/system/releases/{id} {versionName?, changelog, minSupportedCode, forceUpdate, rolloutPercent, reason} */
    public function update(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.releases')) {
            return $deny;
        }
        $r = DB::table('app_releases')->find((int) $id);
        if (! $r || $r->is_demo) {
            return $this->fail('Release not found', 404);
        }
        if ($r->status === 'withdrawn') {
            return $this->fail('Withdrawn releases cannot be edited', 409);
        }
        [$fields, $errors] = $this->metaFields($request, $r, (int) $r->version_code);
        if ($request->filled('versionName')) {
            $vn = trim((string) $request->input('versionName'));
            if ($vn === '' || mb_strlen($vn) > 40) {
                $errors['versionName'] = 'Max 40 characters';
            } else {
                $fields['version_name'] = $vn;
            }
        }
        if ($r->status === 'published' && $this->reason($request) === null) {
            $errors['reason'] = 'A reason is required to change a live release';
        }
        if ($errors) {
            return $this->fail('Please fix the highlighted fields', 422, $errors);
        }
        $before = Releases::serialize($r);
        DB::table('app_releases')->where('id', $r->id)->update($fields + ['updated_at' => now()]);
        $after = Releases::serialize(DB::table('app_releases')->find($r->id));
        Audit::log(AdminAccess::actorId($request), 'system.release.updated', 'app_release', (string) $r->id,
            array_intersect_key($before, array_flip(['versionName', 'changelog', 'minSupportedCode', 'forceUpdate', 'rolloutPercent'])),
            array_intersect_key($after, array_flip(['versionName', 'changelog', 'minSupportedCode', 'forceUpdate', 'rolloutPercent'])), $this->reason($request, false));
        if ($r->status === 'published') {
            Releases::syncLegacy();
        }

        return $this->ok($after);
    }

    /** POST /v3/system/releases/{id}/publish {reason} */
    public function publish(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.releases')) {
            return $deny;
        }
        $r = DB::table('app_releases')->find((int) $id);
        if (! $r || $r->is_demo) {
            return $this->fail('Release not found', 404);
        }
        $reason = $this->reason($request);
        if ($reason === null) {
            return $this->fail('A reason is required', 422, ['reason' => 'Required']);
        }
        if ($r->status !== 'draft') {
            return $this->fail('Only drafts can be published', 409);
        }
        $path = Releases::path($r);
        if (! $path || ! hash_equals((string) $r->sha256, (string) hash_file('sha256', $path))) {
            return $this->fail('The stored APK is missing or its checksum changed — upload it again', 409, [], 'file_integrity');
        }
        $latest = Releases::latest(null);
        if ($latest && (int) $r->version_code <= (int) $latest->version_code) {
            return $this->fail('A newer or equal version ('.$latest->version_code.') is already live', 409);
        }
        DB::table('app_releases')->where('id', $r->id)->update(['status' => 'published', 'published_at' => now(), 'published_by' => AdminAccess::actorId($request), 'updated_at' => now()]);
        Releases::syncLegacy();
        $row = DB::table('app_releases')->find($r->id);
        Audit::log(AdminAccess::actorId($request), 'system.release.published', 'app_release', (string) $r->id, ['status' => 'draft'], ['status' => 'published', 'versionCode' => (int) $r->version_code, 'rolloutPercent' => (int) $r->rollout_percent, 'forceUpdate' => (bool) $r->force_update], $reason);

        return $this->ok(Releases::serialize($row));
    }

    /** POST /v3/system/releases/{id}/withdraw {reason} — rollback: the previous published release becomes the offered one. */
    public function withdraw(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.releases')) {
            return $deny;
        }
        $r = DB::table('app_releases')->find((int) $id);
        if (! $r || $r->is_demo) {
            return $this->fail('Release not found', 404);
        }
        $reason = $this->reason($request);
        if ($reason === null) {
            return $this->fail('A reason is required', 422, ['reason' => 'Required']);
        }
        if ($r->status !== 'published') {
            return $this->fail('Only published releases can be withdrawn', 409);
        }
        DB::table('app_releases')->where('id', $r->id)->update(['status' => 'withdrawn', 'withdrawn_at' => now(), 'updated_at' => now()]);
        Releases::syncLegacy();
        $now = Releases::latest(null);
        Audit::log(AdminAccess::actorId($request), 'system.release.withdrawn', 'app_release', (string) $r->id, ['status' => 'published'], ['status' => 'withdrawn', 'nowOffered' => $now ? (int) $now->version_code : null], $reason);

        return $this->ok(Releases::serialize(DB::table('app_releases')->find($r->id)) + ['nowOffered' => $now ? (int) $now->version_code : null]);
    }

    /** DELETE /v3/system/releases/{id} {reason} — drafts only (removes the stored file). */
    public function destroy(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.releases')) {
            return $deny;
        }
        $r = DB::table('app_releases')->find((int) $id);
        if (! $r || $r->is_demo) {
            return $this->fail('Release not found', 404);
        }
        if ($r->status !== 'draft') {
            return $this->fail('Only drafts can be deleted — withdraw a published release instead', 409);
        }
        $p = Releases::path($r);
        if ($p) {
            @unlink($p);
        }
        DB::table('app_releases')->where('id', $r->id)->delete();
        Audit::log(AdminAccess::actorId($request), 'system.release.draft_deleted', 'app_release', (string) $r->id, Releases::serialize($r), [], $this->reason($request, false));

        return $this->ok(['deleted' => true]);
    }

    // ------------------------------------------------------------------ helpers

    /** @return array{0:array,1:array} */
    private function metaFields(Request $request, ?object $existing, int $code): array
    {
        $errors = [];
        $fields = [];
        if ($request->has('changelog') || ! $existing) {
            $raw = $request->input('changelog', []);
            if (is_string($raw)) {
                $decoded = json_decode($raw, true);
                $raw = is_array($decoded) ? $decoded : ['en' => $raw];
            }
            $log = [];
            foreach ((array) $raw as $loc => $text) {
                $text = trim(strip_tags((string) $text));
                if ($text === '') {
                    continue;
                }
                if (! in_array($loc, self::LOCALES, true)) {
                    $errors['changelog'] = 'Unknown language '.$loc;
                } elseif (mb_strlen($text) > 4000) {
                    $errors['changelog.'.$loc] = 'Max 4000 characters';
                }
                $log[$loc] = $text;
            }
            $fields['changelog'] = json_encode((object) $log);
        }
        if ($request->has('minSupportedCode') || ! $existing) {
            $min = (int) $request->input('minSupportedCode', 0);
            if ($min < 0 || $min > $code) {
                $errors['minSupportedCode'] = 'Must be between 0 and this release\'s version code ('.$code.')';
            }
            $fields['min_supported_code'] = $min;
        }
        if ($request->has('forceUpdate') || ! $existing) {
            $fields['force_update'] = $request->boolean('forceUpdate');
        }
        if ($request->has('rolloutPercent') || ! $existing) {
            $pct = (int) $request->input('rolloutPercent', 100);
            if ($pct < 1 || $pct > 100) {
                $errors['rolloutPercent'] = '1 to 100';
            }
            $fields['rollout_percent'] = $pct;
        }

        return [$fields, $errors];
    }

    private static function chunkBytes(): int
    {
        // Stay below the smallest common upload_max_filesize (2M) so chunking works on any host.
        $limit = self::iniBytes((string) ini_get('upload_max_filesize'));
        $post = self::iniBytes((string) ini_get('post_max_size'));
        $cap = min($limit ?: PHP_INT_MAX, $post ?: PHP_INT_MAX) - 65536;

        return (int) max(262144, min(8 * 1048576, $cap));
    }

    private static function iniBytes(string $v): int
    {
        $v = trim($v);
        if ($v === '' || $v === '-1' || $v === '0') {
            return 0;
        }
        $n = (int) $v;

        return match (strtolower(substr($v, -1))) {
            'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n,
        };
    }

    private function incomingDir(): string
    {
        $d = Releases::dir().'/.incoming';
        if (! is_dir($d)) {
            @mkdir($d, 0750, true);
        }

        return $d;
    }

    private function uploadMeta(Request $request, string $id): ?array
    {
        if (! preg_match('/^[a-z0-9]{24}$/', $id)) {
            return null;
        }
        $meta = Cache::get('m19:upload:'.$id);
        if (! is_array($meta) || (int) $meta['admin'] !== (int) AdminAccess::actorId($request) || ! is_file($this->incomingDir().'/'.$id.'.part')) {
            return null;
        }

        return $meta;
    }

    private function cleanupIncoming(): void
    {
        foreach (glob($this->incomingDir().'/*.part') ?: [] as $f) {
            if (@filemtime($f) < time() - 86400) {
                @unlink($f);
            }
        }
    }
}
