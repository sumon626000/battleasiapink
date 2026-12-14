<?php

namespace App\Support\M19;

use App\Models\AppSettings;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Module 19 — APK release management.
 * Status: draft -> published -> withdrawn (rollback = withdraw the newest; the previous published release becomes latest).
 * Staged rollout: a release with rollout_percent < 100 is offered only to devices whose stable bucket (crc32 of the
 * device id / user id, 0-99) is below the percentage; everyone else is offered the newest 100% release.
 * min_supported_code / force_update come from the newest published release (any rollout).
 */
class Releases
{
    public static function dir(): string
    {
        $dir = rtrim((string) config('system_ops.release_dir'), '/');
        if (! is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        if (is_dir($dir) && ! is_file($dir.'/.htaccess')) {
            @file_put_contents($dir.'/.htaccess', "Require all denied\nDeny from all\n");
        }

        return $dir;
    }

    public static function path(object $r): ?string
    {
        if (! $r->file_name || ! preg_match('/^[0-9]+-[a-f0-9]{12}\.apk$/', (string) $r->file_name)) {
            return null;
        }
        $p = self::dir().'/'.$r->file_name;

        return is_file($p) ? $p : null;
    }

    private static function published()
    {
        return DB::table('app_releases')->where('status', 'published')->where('is_demo', false)->whereNotNull('file_name');
    }

    /** Newest published release, optionally honouring staged rollout for $bucket (0-99). */
    public static function latest(?int $bucket = null): ?object
    {
        foreach (self::published()->orderByDesc('version_code')->limit(20)->get() as $r) {
            $pct = (int) $r->rollout_percent;
            if ($pct >= 100 || ($bucket !== null && $bucket < $pct)) {
                return $r;
            }
        }

        return null;
    }

    public static function bucket(?string $seed): ?int
    {
        $seed = trim((string) $seed);

        return $seed === '' ? null : (int) (crc32($seed) % 100);
    }

    /** Response for GET /api/v2/app/version (Flutter app + web). */
    public static function versionInfo(Request $request): array
    {
        $current = (int) ($request->query('versionCode') ?? $request->query('build') ?? $request->header('X-App-Build') ?? 0);
        $seed = (string) ($request->query('device') ?: $request->header('X-Device-Id', ''));
        $bucket = self::bucket($seed);
        $latest = self::latest($bucket);
        $newest = self::published()->orderByDesc('version_code')->first();
        $locale = Maintenance::requestLocale($request);
        $prompts = (bool) Settings::get('system.update_prompt_enabled', true);
        $minSupported = $newest ? (int) $newest->min_supported_code : 0;
        $forceFlag = $latest ? (bool) $latest->force_update : false;

        $updateAvailable = $prompts && $latest && $current > 0 && (int) $latest->version_code > $current;
        // Mandatory when below the minimum supported build, or the offered release is flagged force-update.
        // Never mandatory without a downloadable release to move to (no "blocking without a safe alternative").
        $mustUpdate = $prompts && $latest && $current > 0 && ((int) $latest->version_code > $current) && ($current < $minSupported || $forceFlag);

        return [
            'platform' => 'android',
            'currentVersionCode' => $current ?: null,
            'latest' => $latest ? self::publicRelease($latest, $locale) : null,
            'minSupportedVersionCode' => $minSupported,
            'updateAvailable' => (bool) $updateAvailable,
            'mustUpdate' => (bool) $mustUpdate,
            'forceUpdate' => (bool) $mustUpdate,        // alias for older clients
            'promptsEnabled' => $prompts,
            'downloadUrl' => $latest ? self::downloadUrl($latest) : null,
            'serverTime' => now()->toIso8601String(),
        ];
    }

    public static function downloadUrl(object $r): string
    {
        return '/api/v2/app/download/'.(int) $r->version_code;
    }

    public static function changelog(object $r, string $locale): string
    {
        $c = (array) json_decode((string) $r->changelog, true);

        return (string) ($c[$locale] ?? $c['en'] ?? (reset($c) ?: ''));
    }

    public static function publicRelease(object $r, string $locale = 'en'): array
    {
        return [
            'versionCode' => (int) $r->version_code,
            'versionName' => $r->version_name,
            'changelog' => self::changelog($r, $locale),
            'fileSize' => (int) $r->file_size,
            'sha256' => $r->sha256,
            'minSdk' => $r->min_sdk !== null ? (int) $r->min_sdk : null,
            'forceUpdate' => (bool) $r->force_update,
            'publishedAt' => $r->published_at ? Carbon::parse($r->published_at)->toIso8601String() : null,
            'downloadUrl' => self::downloadUrl($r),
        ];
    }

    public static function serialize(object $r): array
    {
        $iso = fn ($v) => $v ? Carbon::parse($v)->toIso8601String() : null;

        return [
            'id' => (int) $r->id, 'versionCode' => (int) $r->version_code, 'versionName' => $r->version_name, 'status' => $r->status,
            'changelog' => (array) json_decode((string) $r->changelog, true) ?: (object) [], 'minSupportedCode' => (int) $r->min_supported_code,
            'forceUpdate' => (bool) $r->force_update, 'rolloutPercent' => (int) $r->rollout_percent, 'fileName' => $r->file_name,
            'fileSize' => (int) $r->file_size, 'sha256' => $r->sha256, 'packageName' => $r->package_name,
            'manifestVersionCode' => $r->manifest_version_code !== null ? (int) $r->manifest_version_code : null,
            'manifestVersionName' => $r->manifest_version_name, 'minSdk' => $r->min_sdk !== null ? (int) $r->min_sdk : null,
            'signatureScheme' => $r->signature_scheme, 'inspection' => (array) json_decode((string) $r->inspection, true),
            'publishedAt' => $iso($r->published_at), 'withdrawnAt' => $iso($r->withdrawn_at), 'createdBy' => $r->created_by ? (int) $r->created_by : null,
            'publishedBy' => $r->published_by ? (int) $r->published_by : null, 'isDemo' => (bool) $r->is_demo, 'createdAt' => $iso($r->created_at),
            'fileAvailable' => self::path($r) !== null, 'downloadUrl' => $r->status === 'published' && ! $r->is_demo ? self::downloadUrl($r) : null,
        ];
    }

    /**
     * Keep the legacy "App download" setting (landing pages, /api/v2/app-settings/app-download) pointing at the latest
     * full-rollout release. No-op when nothing is published (the legacy manual upload keeps working).
     */
    public static function syncLegacy(): void
    {
        try {
            $latest = self::latest(null);
            if (! $latest) {
                return;
            }
            $settings = AppSettings::global();
            $data = $settings->data ?? [];
            $current = (array) data_get($data, 'appDownload', []);
            data_set($data, 'appDownload', array_merge($current, [
                'enabled' => true,
                'downloadUrl' => '/api/v2/app/download',
                'fileName' => 'BattleAsia-v'.$latest->version_name.'.apk',
                'fileSize' => (int) $latest->file_size,
                'version' => (string) $latest->version_name,
                'versionCode' => (int) $latest->version_code,
                'sha256' => $latest->sha256,
                'updatedAt' => now()->toISOString(),
            ]));
            $settings->data = $data;
            $settings->save();
        } catch (Throwable) {
        }
    }
}
