<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

/**
 * Local uploads directory helpers (parity with Node `api/src/utils/uploads-path.ts`
 * and the validation in `api/src/routes/v1/files.ts`).
 *
 * Layout: <uploads root>/<folder>/<random name>.<ext>, served at /api/uploads/<folder>/<file>.
 */
final class UploadStorage
{
    public const APK_FILE_NAME = 'BattleAsia.apk';

    public const ALLOWED_MIME = [
        'image/jpeg', 'image/png', 'image/webp', 'image/gif',
        'video/mp4', 'video/webm',
        'audio/webm', 'audio/mpeg', 'audio/mp3', 'audio/mp4', 'audio/aac', 'audio/x-m4a', 'audio/ogg',
        'application/pdf',
    ];

    private const SAFE_EXT = ['.jpg', '.jpeg', '.png', '.webp', '.gif', '.mp4', '.webm', '.pdf', '.mp3', '.m4a', '.aac', '.ogg'];

    private const CONTENT_TYPES = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp',
        'gif' => 'image/gif', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon', 'avif' => 'image/avif',
        'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime',
        'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'aac' => 'audio/aac', 'ogg' => 'audio/ogg', 'wav' => 'audio/wav',
        'pdf' => 'application/pdf', 'json' => 'application/json', 'txt' => 'text/plain; charset=UTF-8',
        'apk' => 'application/vnd.android.package-archive', 'zip' => 'application/zip',
    ];

    /** Absolute uploads root (created on demand). */
    public static function root(): string
    {
        $configured = (string) config('battleasia.uploads.root', 'storage/app/uploads');
        $root = str_starts_with($configured, '/') ? $configured : base_path($configured);
        $root = rtrim($root, '/');
        if (! is_dir($root)) {
            @mkdir($root, 0775, true);
        }

        return $root;
    }

    /** Same rule as Node: strip everything but [A-Za-z0-9_-], max 40 chars, default "support". */
    public static function sanitizeFolder(?string $folder): string
    {
        $clean = substr(preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $folder) ?? '', 0, 40);

        return $clean !== '' ? $clean : 'support';
    }

    /** Absolute directory for a folder (created on demand). */
    public static function folderDir(string $folder): string
    {
        $dir = self::root().'/'.self::sanitizeFolder($folder);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir;
    }

    /** `<timestamp ms>-<random>.<safe ext>` – never derived from user-controlled names beyond the extension. */
    public static function randomFileName(string $originalName): string
    {
        $ext = strtolower(substr('.'.pathinfo($originalName, PATHINFO_EXTENSION), 0, 10));
        $safeExt = in_array($ext, self::SAFE_EXT, true) ? $ext : '.bin';

        return (int) floor(microtime(true) * 1000).'-'.bin2hex(random_bytes(4)).$safeExt;
    }

    /** Public URL for a stored file; relative unless CDN_URL is configured. */
    public static function publicUrl(string $folder, string $fileName): string
    {
        $path = '/api/uploads/'.self::sanitizeFolder($folder).'/'.$fileName;
        $cdn = rtrim((string) config('battleasia.uploads.cdn_url', ''), '/');

        return $cdn !== '' ? $cdn.$path : $path;
    }

    /** Upload size limit in bytes for a folder (reels/stories get the large media limit). */
    public static function maxBytes(string $folder): int
    {
        $mb = in_array($folder, ['reels', 'stories'], true)
            ? (int) config('battleasia.uploads.media_max_mb', 100)
            : (int) config('battleasia.uploads.max_mb', 5);

        return max($mb, 1) * 1024 * 1024;
    }

    /**
     * Resolve `/uploads/x/y`, `/api/uploads/x/y` or `x/y` to an absolute file inside the root.
     * Returns null for traversal, non-files, or anything outside the uploads root.
     */
    public static function resolve(string $relative): ?string
    {
        $raw = str_replace('\\', '/', trim($relative));
        foreach (['/api/uploads/', '/uploads/'] as $prefix) {
            if (str_starts_with($raw, $prefix)) {
                $raw = substr($raw, strlen($prefix));
                break;
            }
        }
        $raw = ltrim($raw, '/');
        if ($raw === '' || str_contains($raw, "\0") || str_contains($raw, '..')) {
            return null;
        }
        foreach (explode('/', $raw) as $segment) {
            if ($segment === '' || $segment === '.' || str_starts_with($segment, '.')) {
                return null;
            }
        }

        $root = realpath(self::root());
        $target = realpath($root.'/'.$raw);
        if ($root === false || $target === false || ! is_file($target)) {
            return null;
        }
        if (! str_starts_with($target, $root.'/')) {
            return null;
        }

        return $target;
    }

    /** Content-Type for a stored file, by extension first then finfo. */
    public static function contentType(string $absolutePath): string
    {
        $ext = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));
        if (isset(self::CONTENT_TYPES[$ext])) {
            return self::CONTENT_TYPES[$ext];
        }
        $detected = function_exists('mime_content_type') ? @mime_content_type($absolutePath) : false;

        return $detected ?: 'application/octet-stream';
    }

    /** Sniff the real type from the file header (same signatures as the Node API). */
    public static function detectMime(string $absolutePath): ?string
    {
        $fh = @fopen($absolutePath, 'rb');
        if (! $fh) {
            return null;
        }
        $b = (string) fread($fh, 16);
        fclose($fh);
        $len = strlen($b);
        $at = fn (int $i) => $i < $len ? ord($b[$i]) : -1;

        if ($len >= 12 && substr($b, 0, 4) === 'RIFF' && substr($b, 8, 4) === 'WEBP') {
            return 'image/webp';
        }
        if ($at(0) === 0xFF && $at(1) === 0xD8 && $at(2) === 0xFF) {
            return 'image/jpeg';
        }
        if ($at(0) === 0x89 && $at(1) === 0x50 && $at(2) === 0x4E && $at(3) === 0x47) {
            return 'image/png';
        }
        if ($at(0) === 0x47 && $at(1) === 0x49 && $at(2) === 0x46) {
            return 'image/gif';
        }
        if ($at(0) === 0x25 && $at(1) === 0x50 && $at(2) === 0x44 && $at(3) === 0x46) {
            return 'application/pdf';
        }
        if ($at(0) === 0x49 && $at(1) === 0x44 && $at(2) === 0x33) {
            return 'audio/mpeg';
        }
        if ($at(0) === 0xFF && in_array($at(1), [0xFB, 0xF3, 0xF2], true)) {
            return 'audio/mpeg';
        }
        if ($at(0) === 0x4F && $at(1) === 0x67 && $at(2) === 0x67 && $at(3) === 0x53) {
            return 'audio/ogg';
        }
        if ($len >= 8 && substr($b, 4, 4) === 'ftyp') {
            return 'video/mp4';
        }
        if ($at(0) === 0x1A && $at(1) === 0x45 && $at(2) === 0xDF && $at(3) === 0xA3) {
            return 'video/webm';
        }

        return null;
    }

    /**
     * Validate declared vs sniffed type. Returns an error message or null when OK.
     * Mirrors `validateUploadedFile` in the Node API (audio-in-mp4/webm containers allowed).
     */
    public static function validate(UploadedFile $file): ?string
    {
        $declared = strtolower(trim(explode(';', (string) $file->getClientMimeType())[0]));
        if (! in_array($declared, self::ALLOWED_MIME, true)) {
            return 'Unsupported file type';
        }

        $detected = self::detectMime($file->getRealPath());
        if (! $detected || ! in_array($detected, self::ALLOWED_MIME, true)) {
            return 'File content does not match an allowed type';
        }

        $audioContainer =
            ($detected === 'video/mp4' && in_array($declared, ['audio/mp4', 'audio/aac', 'audio/x-m4a'], true)) ||
            ($detected === 'video/webm' && $declared === 'audio/webm') ||
            ($detected === 'audio/mpeg' && $declared === 'audio/mp3');
        if ($detected !== $declared && ! ($detected === 'image/jpeg' && $declared === 'image/jpg') && ! $audioContainer) {
            return 'File content does not match declared type';
        }

        return null;
    }

    /** Human message for PHP upload errors (ini limits etc.). */
    public static function uploadErrorMessage(UploadedFile $file): string
    {
        return match ($file->getError()) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'File too large',
            UPLOAD_ERR_PARTIAL => 'File was only partially uploaded',
            UPLOAD_ERR_NO_FILE => 'No file uploaded',
            default => 'Upload failed',
        };
    }
}
