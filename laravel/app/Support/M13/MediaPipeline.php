<?php

namespace App\Support\M13;

use App\Models\User;
use App\Support\Media;
use App\Support\Settings;
use App\Support\UploadStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Module 13 — one media pipeline for every generic upload (POST /api/v1/files/upload/{folder}) and for module
 * uploads that opt in (squad logos). Reuses App\Support\Media (M12): magic-byte + decoder validation, polyglot guard,
 * EXIF orientation, metadata strip, WebP re-encode with quality step-down to a size budget, sanitised GIFs.
 *
 *  - Folder → profile (avatar/post/product/banner/home_banner/logo/image/evidence) decides max size + budget.
 *  - Evidence folders (locked setting) keep the original bytes (validated only) — receipts/proofs stay authentic.
 *  - Quotas + daily limit + disk guard are checked before anything is written ("upload reservation").
 *  - Dedup: the same bytes uploaded again by the same owner into the same folder return the existing file.
 *  - Every stored file is recorded in media_assets; every rejection in media_failures.
 *  - Writes are atomic (Media::writeAtomic / rename).
 */
final class MediaPipeline
{
    /** Folder name → profile. Unknown image folders use "image". */
    public const PROFILES = [
        'avatar' => 'avatar', 'avatars' => 'avatar', 'profile' => 'avatar',
        'social' => 'post', 'feed' => 'post', 'posts' => 'post', 'stories' => 'post', 'reels' => 'post', 'chat' => 'post', 'messages' => 'post',
        'shop' => 'product', 'products' => 'product', 'marketplace' => 'product', 'market' => 'product', 'listings' => 'product',
        'matches' => 'banner', 'tournaments' => 'banner', 'banners' => 'banner',
        'notice' => 'home_banner', 'notices' => 'home_banner', 'home' => 'home_banner', 'cms' => 'home_banner', 'pages' => 'home_banner',
        'squads' => 'logo', 'logos' => 'logo', 'games' => 'logo', 'icons' => 'logo', 'channels' => 'logo',
    ];

    /** Non-essential profiles: refused first when the disk is nearly full. */
    private const NON_ESSENTIAL = ['avatar', 'post'];

    public static function s(string $key, mixed $default = null): mixed
    {
        return Settings::get('performance.'.$key, $default);
    }

    public static function profileFor(string $folder): string
    {
        if (self::isEvidence($folder)) {
            return 'evidence';
        }

        return self::PROFILES[strtolower($folder)] ?? 'image';
    }

    public static function isEvidence(string $folder): bool
    {
        $list = array_map('strtolower', (array) self::s('evidence_folders', ['proofs', 'support', 'evidence', 'receipts', 'disputes', 'kyc', 'app']));

        return in_array(strtolower($folder), $list, true);
    }

    /** @return array{max_px:int,budget_kb:int} */
    public static function budget(string $profile): array
    {
        return match ($profile) {
            'avatar' => ['max_px' => (int) self::s('budget_avatar_px', 512), 'budget_kb' => (int) self::s('budget_avatar_kb', 80)],
            'post' => ['max_px' => (int) self::s('budget_post_px', 1600), 'budget_kb' => (int) self::s('budget_post_kb', 300)],
            'product' => ['max_px' => (int) self::s('budget_product_px', 1200), 'budget_kb' => (int) self::s('budget_product_kb', 150)],
            'banner' => ['max_px' => (int) self::s('budget_banner_px', 1920), 'budget_kb' => (int) self::s('budget_banner_kb', 350)],
            'home_banner' => ['max_px' => (int) self::s('budget_banner_px', 1920), 'budget_kb' => (int) self::s('budget_home_banner_kb', 450)],
            'logo' => ['max_px' => (int) self::s('budget_avatar_px', 512), 'budget_kb' => (int) self::s('budget_logo_kb', 80)],
            default => ['max_px' => (int) self::s('budget_banner_px', 1920), 'budget_kb' => (int) self::s('budget_image_kb', 300)],
        };
    }

    /** Is this a raster image by content (what the pipeline can process)? */
    public static function isImage(string $path): bool
    {
        return Media::sniff($path) !== null;
    }

    /**
     * Quota / daily limit / disk guard. Throws RuntimeException (user-safe message) with code = HTTP status.
     * Evidence and admin uploads are never blocked by quotas; only by an actually full disk.
     */
    public static function reserve(?User $user, string $folder, int $bytes): void
    {
        $profile = self::profileFor($folder);
        $isAdmin = $user && $user->isAdminRole();
        $essential = $isAdmin || $profile === 'evidence' || ! in_array($profile, self::NON_ESSENTIAL, true);

        $disk = StorageReport::diskState();
        if ($disk['free'] !== null && $disk['free'] < $bytes + 20 * 1024 * 1024) {
            throw new RuntimeException('Storage is full right now. Please try again later.', 507);
        }
        if (! $essential && $disk['blockUploads']) {
            throw new RuntimeException('Uploads are paused while we free up storage. Please try again later.', 507);
        }
        if (! $user || $isAdmin || $profile === 'evidence') {
            return;
        }
        $daily = (int) self::s('daily_upload_limit', 60);
        if ($daily > 0) {
            $today = DB::table('media_assets')->where('owner_id', $user->id)->where('source', 'upload')->where('protected', false)
                ->where('created_at', '>=', now()->startOfDay())->count();
            if ($today >= $daily) {
                throw new RuntimeException("Daily upload limit reached ({$daily}). Try again tomorrow.", 429);
            }
        }
        $quotaMb = (int) self::s('user_quota_mb', 200);
        if ($quotaMb > 0) {
            $used = (int) DB::table('media_assets')->where('owner_id', $user->id)->where('status', 'active')
                ->where('protected', false)->sum('bytes');
            if ($used + $bytes > $quotaMb * 1024 * 1024) {
                throw new RuntimeException('Your storage quota ('.$quotaMb.' MB) is full. Delete old posts or media to upload more.', 413);
            }
        }
    }

    /**
     * Validate + optimise + store one uploaded file into an uploads folder.
     * Non-image types (video/audio/pdf) are validated by the caller's existing rules and stored as-is (recorded).
     *
     * @return array{url:string,filename:string,size:int,mimetype:string,width:?int,height:?int,originalSize:int,optimized:bool,deduplicated:bool,profile:string}
     */
    public static function store(UploadedFile $file, string $folder, ?User $user): array
    {
        $folder = UploadStorage::sanitizeFolder($folder);
        $src = (string) $file->getRealPath();
        $origBytes = (int) $file->getSize();
        $profile = self::profileFor($folder);
        try {
            self::reserve($user, $folder, $origBytes);
        } catch (RuntimeException $e) {
            self::fail($folder, $user?->id, $e->getCode() === 507 ? 'disk' : 'quota', $e->getMessage(), $file->getClientMimeType(), $origBytes);
            throw $e;
        }

        $isImage = self::isImage($src);
        $info = null;
        if ($isImage) {
            $maxPx = (int) self::s('image_max_px', 8000);
            try {
                $info = Media::inspect($src, [
                    'formats' => (array) self::s('upload_formats', ['jpeg', 'png', 'webp', 'gif']),
                    'max_bytes' => (int) self::s('image_max_kb', 8192) * 1024,
                    'max_width' => $maxPx, 'max_height' => $maxPx,
                    'allow_animated' => true,
                    'max_animated_bytes' => (int) self::s('animated_max_kb', 3072) * 1024,
                    'max_frames' => 300, 'max_duration_ms' => 30000,
                ]);
            } catch (RuntimeException $e) {
                self::fail($folder, $user?->id, 'validate', $e->getMessage(), $file->getClientMimeType(), $origBytes);
                throw new RuntimeException($e->getMessage(), 422);
            }
        }

        $origSha = hash_file('sha256', $src) ?: null;
        if ($user && $origSha) {
            $dup = DB::table('media_assets')->where('owner_id', $user->id)->where('folder', $folder)
                ->where('original_sha256', $origSha)->where('status', 'active')->orderByDesc('id')->first();
            if ($dup && UploadStorage::resolve($dup->path)) {
                $name = basename($dup->path);

                return [
                    'url' => UploadStorage::publicUrl($folder, $name), 'filename' => $name, 'size' => (int) $dup->bytes,
                    'mimetype' => (string) $dup->mime, 'width' => $dup->width ? (int) $dup->width : null, 'height' => $dup->height ? (int) $dup->height : null,
                    'originalSize' => $origBytes, 'optimized' => (int) $dup->bytes !== (int) $dup->original_bytes, 'deduplicated' => true, 'profile' => (string) $dup->profile,
                ];
            }
        }

        $dir = UploadStorage::folderDir($folder);
        $optimize = $isImage && $profile !== 'evidence' && (bool) self::s('media_optimize', true) && ! ($info['animated'] ?? false);
        $kind = $isImage ? (($info['animated'] ?? false) ? 'animated' : 'image') : self::kindOfMime((string) UploadStorage::detectMime($src));
        $width = $info['width'] ?? null;
        $height = $info['height'] ?? null;

        try {
            if ($optimize) {
                $b = self::budget($profile);
                $name = self::newName('webp');
                $out = Media::encodeWebp($src, $dir.'/'.$name, [
                    'max_width' => $b['max_px'], 'max_height' => $b['max_px'] * ($profile === 'avatar' || $profile === 'logo' ? 1 : 2),
                    'quality' => (int) self::s('webp_quality', 82), 'min_quality' => (int) self::s('min_quality', 58),
                    'target_bytes' => $b['budget_kb'] * 1024,
                ]);
                // Never make a file bigger: keep a smaller already-optimal WebP original (still re-encoded = stripped).
                $mime = 'image/webp';
                $bytes = (int) $out['bytes'];
                $width = $out['width'];
                $height = $out['height'];
            } elseif ($isImage && ($info['animated'] ?? false)) {
                $name = self::newName('gif');
                $out = Media::sanitizeGif($src, $dir.'/'.$name);
                $mime = 'image/gif';
                $bytes = (int) $out['bytes'];
            } else {
                // Evidence / non-image / optimisation off: keep original bytes (safe random name, sniffed extension).
                $ext = self::extForMime((string) (UploadStorage::detectMime($src) ?? ''), (string) $file->getClientOriginalName());
                $name = self::newName($ext);
                $file->move($dir, $name);
                $mime = (string) (UploadStorage::detectMime($dir.'/'.$name) ?? $file->getClientMimeType());
                $bytes = (int) filesize($dir.'/'.$name);
            }
        } catch (Throwable $e) {
            self::fail($folder, $user?->id, 'encode', $e->getMessage(), $file->getClientMimeType(), $origBytes);
            throw new RuntimeException($e instanceof RuntimeException ? $e->getMessage() : 'Upload failed', 422);
        }

        self::record($folder.'/'.$name, [
            'folder' => $folder, 'owner_id' => $user?->id, 'mime' => $mime, 'kind' => $kind, 'profile' => $profile,
            'bytes' => $bytes, 'original_bytes' => $origBytes, 'width' => $width, 'height' => $height,
            'sha256' => hash_file('sha256', $dir.'/'.$name) ?: null, 'original_sha256' => $origSha,
            'protected' => $profile === 'evidence', 'source' => 'upload',
        ]);

        return [
            'url' => UploadStorage::publicUrl($folder, $name), 'filename' => $name, 'size' => $bytes, 'mimetype' => $mime,
            'width' => $width, 'height' => $height, 'originalSize' => $origBytes, 'optimized' => $optimize,
            'deduplicated' => false, 'profile' => $profile,
        ];
    }

    /** Insert or update the media_assets row for a stored file (never throws — bookkeeping must not break uploads). */
    public static function record(string $path, array $attrs): void
    {
        try {
            $now = now();
            $row = $attrs + ['updated_at' => $now];
            if (isset($row['meta']) && is_array($row['meta'])) {
                $row['meta'] = json_encode($row['meta']);
            }
            $exists = DB::table('media_assets')->where('path', $path)->exists();
            if ($exists) {
                DB::table('media_assets')->where('path', $path)->update($row);
            } else {
                DB::table('media_assets')->insert($row + ['path' => $path, 'status' => 'active', 'created_at' => $now]);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function fail(?string $folder, ?int $userId, string $stage, string $reason, ?string $mime, ?int $bytes): void
    {
        try {
            DB::table('media_failures')->insert([
                'folder' => $folder, 'user_id' => $userId, 'stage' => $stage, 'reason' => mb_substr($reason, 0, 250),
                'mime' => $mime ? mb_substr($mime, 0, 60) : null, 'bytes' => $bytes, 'created_at' => now(),
            ]);
        } catch (Throwable) {
            // bookkeeping only
        }
    }

    public static function newName(string $ext): string
    {
        return (int) floor(microtime(true) * 1000).'-'.bin2hex(random_bytes(4)).'.'.$ext;
    }

    public static function kindOfMime(string $mime): string
    {
        return match (true) {
            str_starts_with($mime, 'image/') => 'image',
            str_starts_with($mime, 'video/') => 'video',
            str_starts_with($mime, 'audio/') => 'audio',
            $mime === 'application/pdf' => 'document',
            default => 'other',
        };
    }

    private static function extForMime(string $mime, string $clientName): string
    {
        $map = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'video/mp4' => 'mp4',
            'video/webm' => 'webm', 'application/pdf' => 'pdf', 'audio/mpeg' => 'mp3', 'audio/ogg' => 'ogg'];
        if (isset($map[$mime])) {
            // mp4 container may carry audio (m4a/aac) — keep the client's audio extension when it is a safe one
            $clientExt = strtolower(pathinfo($clientName, PATHINFO_EXTENSION));
            if ($mime === 'video/mp4' && in_array($clientExt, ['m4a', 'aac'], true)) {
                return $clientExt;
            }
            if ($mime === 'video/webm' && $clientExt === 'webm') {
                return 'webm';
            }

            return $map[$mime];
        }

        return ltrim(substr(UploadStorage::randomFileName($clientName), -5), '.-0123456789') ?: 'bin';
    }

    // ------------------------------------------------------------------ responsive variants

    /** Allowed responsive widths (sorted, deduped, sane). */
    public static function widths(): array
    {
        $w = array_values(array_unique(array_filter(array_map('intval', (array) self::s('responsive_widths', [160, 320, 480, 640, 960, 1280])), fn ($x) => $x >= 32 && $x <= 4096)));
        sort($w);

        return $w ?: [320, 640, 1280];
    }

    /** Snap a requested width up to the nearest allowed width (or the largest one). */
    public static function snapWidth(int $requested): int
    {
        $ws = self::widths();
        foreach ($ws as $w) {
            if ($w >= $requested) {
                return $w;
            }
        }

        return (int) end($ws);
    }

    /**
     * Path to a (cached) WebP variant of an uploads file at the given width, generating it on first use.
     * Returns null when the source is not a still raster image or is already narrower than the width.
     */
    public static function variant(string $absSource, int $width): ?string
    {
        $root = realpath(UploadStorage::root());
        if ($root === false || ! str_starts_with($absSource, $root.'/')) {
            return null;
        }
        $fmt = Media::sniff($absSource);
        if ($fmt === null || ($fmt === 'gif' && (Media::gifInfo($absSource)['frames'] ?? 1) > 1)) {
            return null;
        }
        $size = @getimagesize($absSource);
        if (! is_array($size) || (int) $size[0] <= $width) {
            return null;
        }
        $rel = substr($absSource, strlen($root) + 1);
        $dest = self::variantRoot().'/'.dirname($rel).'/'.basename($rel).'.w'.$width.'.webp';
        if (is_file($dest) && filemtime($dest) >= filemtime($absSource)) {
            return $dest;
        }
        if (! is_dir(dirname($dest))) {
            @mkdir(dirname($dest), 0775, true);
        }
        $lock = @fopen($dest.'.lock', 'c');
        try {
            if ($lock) {
                flock($lock, LOCK_EX);
            }
            if (! is_file($dest) || filemtime($dest) < filemtime($absSource)) {
                Media::encodeWebp($absSource, $dest, ['max_width' => $width, 'max_height' => $width * 4,
                    'quality' => min(80, (int) self::s('webp_quality', 82)), 'min_quality' => 50]);
            }
        } catch (Throwable $e) {
            self::fail(explode('/', $rel)[0] ?? null, null, 'variant', $e->getMessage(), null, null);

            return null;
        } finally {
            if ($lock) {
                flock($lock, LOCK_UN);
                fclose($lock);
                @unlink($dest.'.lock');
            }
        }

        return is_file($dest) ? $dest : null;
    }

    /** Variants live outside the uploads folders so they never count as orphans or user quota. */
    public static function variantRoot(): string
    {
        $dir = storage_path('app/m13-variants');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir;
    }
}
