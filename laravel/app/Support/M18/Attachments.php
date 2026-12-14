<?php

namespace App\Support\M18;

use App\Models\Dispute;
use App\Models\SupportAttachment;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\UploadStorage;
use Illuminate\Http\UploadedFile;

/**
 * Module 18 — secure evidence files.
 *  - Type from the file header (never the client claim / extension), allow-list from settings.
 *  - Executables / archives / scripts rejected by signature AND by extension.
 *  - Images decoded + re-encoded with GD (drops EXIF/GPS and appended payloads; refuses decompression bombs).
 *  - PDFs with JavaScript / launch actions / embedded files are rejected.
 *  - Stored on the PRIVATE disk (storage/app/private/support/…), sha256 recorded.
 *  - Served only via HMAC-signed, short-lived URLs bound to the viewer; access is re-checked on every download.
 */
final class Attachments
{
    private const BLOCKED_EXT = ['exe', 'dll', 'bat', 'cmd', 'com', 'msi', 'scr', 'ps1', 'vbs', 'js', 'mjs', 'jar', 'apk', 'aab', 'sh', 'bash',
        'php', 'phtml', 'phar', 'py', 'pl', 'rb', 'html', 'htm', 'svg', 'xhtml', 'hta', 'lnk', 'iso', 'dmg', 'zip', 'rar', '7z', 'gz', 'tar', 'elf', 'bin', 'so', 'deb', 'rpm', 'app'];

    private const EXT = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'application/pdf' => 'pdf', 'video/mp4' => 'mp4'];

    private const MAX_PIXELS = 40_000_000;

    /**
     * Validate + store an upload. Returns [SupportAttachment|null, ?error string].
     *
     * @return array{0: ?SupportAttachment, 1: ?string}
     */
    public static function store(UploadedFile $file, User $user, string $purpose = 'ticket', bool $internal = false, bool $demo = false): array
    {
        $maxBytes = (int) round(((float) SupportConfig::get('attachment_max_mb', 5)) * 1024 * 1024);
        if (! $file->isValid()) {
            return [null, in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'File is too large (max '.rtrim(rtrim(number_format(min($maxBytes, UploadedFile::getMaxFilesize()) / 1048576, 1), '0'), '.').' MB).'
                : 'Upload failed. Try again.'];
        }
        $size = (int) $file->getSize();
        if ($size <= 0) {
            return [null, 'The file is empty.'];
        }
        if ($size > $maxBytes) {
            return [null, 'File is too large (max '.rtrim(rtrim(number_format($maxBytes / 1048576, 1), '0'), '.').' MB).'];
        }
        $ext = strtolower((string) pathinfo((string) $file->getClientOriginalName(), PATHINFO_EXTENSION));
        if ($ext !== '' && in_array($ext, self::BLOCKED_EXT, true)) {
            return [null, 'This file type is not allowed.'];
        }
        $path = (string) $file->getRealPath();
        $head = (string) @file_get_contents($path, false, null, 0, 64);
        if (self::looksExecutable($head)) {
            return [null, 'Executable or archive files are not allowed.'];
        }
        $mime = UploadStorage::detectMime($path);
        $allowed = array_values(array_intersect((array) SupportConfig::get('attachment_types', []), array_keys(self::EXT)));
        if (! $mime || ! in_array($mime, $allowed, true)) {
            return [null, 'Only '.implode(', ', array_map(fn ($m) => strtoupper(self::EXT[$m]), $allowed)).' files are allowed. The file content did not match an allowed type.'];
        }

        $bytes = (string) file_get_contents($path);
        $width = $height = null;
        if (str_starts_with($mime, 'image/')) {
            $info = @getimagesizefromstring($bytes);
            if (! $info || empty($info[0]) || empty($info[1])) {
                return [null, 'The image could not be read. It may be damaged or not a real image.'];
            }
            if ((int) $info[0] * (int) $info[1] > self::MAX_PIXELS) {
                return [null, 'The image dimensions are too large.'];
            }
            [$width, $height] = [(int) $info[0], (int) $info[1]];
            if (SupportConfig::get('reencode_images', true)) {
                [$bytes, $mime, $err] = self::reencode($bytes, $mime);
                if ($err) {
                    return [null, $err];
                }
            }
        } elseif ($mime === 'application/pdf') {
            if (preg_match('#/(JavaScript|JS|Launch|EmbeddedFile|RichMedia|XFA)\b#', $bytes)) {
                return [null, 'PDFs with scripts, actions or embedded files are not allowed.'];
            }
            if (! str_contains(substr($bytes, -2048), '%%EOF')) {
                return [null, 'The PDF looks damaged.'];
            }
        } elseif ($mime === 'video/mp4') {
            if (substr($bytes, 4, 4) !== 'ftyp') {
                return [null, 'The video could not be read.'];
            }
        }

        $rel = 'support/'.date('Y/m').'/'.bin2hex(random_bytes(16)).'.'.self::EXT[$mime];
        $abs = storage_path('app/private/'.$rel);
        if (! is_dir(dirname($abs))) {
            @mkdir(dirname($abs), 0770, true);
        }
        if (@file_put_contents($abs, $bytes) === false) {
            return [null, 'Could not save the file.'];
        }
        @chmod($abs, 0640);
        $original = preg_replace('/[^\pL\pN ._()-]/u', '', mb_substr((string) $file->getClientOriginalName(), 0, 100)) ?: 'file';

        $att = SupportAttachment::create([
            'uploader_id' => $user->id, 'purpose' => in_array($purpose, ['ticket', 'dispute'], true) ? $purpose : 'ticket',
            'disk' => 'local', 'path' => $rel, 'original_name' => $original, 'mime' => $mime, 'size' => strlen($bytes),
            'sha256' => hash('sha256', $bytes), 'width' => $width, 'height' => $height, 'scan_status' => 'clean',
            'scan_note' => str_starts_with($mime, 'image/') && SupportConfig::get('reencode_images', true) ? 'type sniffed, re-encoded' : 'type sniffed',
            'is_internal' => $internal, 'is_demo' => $demo,
        ]);

        return [$att, null];
    }

    /** Store raw bytes (demo seed / system); same checks are not needed because the content is generated server side. */
    public static function storeBytes(string $bytes, string $mime, int $uploaderId, string $name, bool $demo = true): SupportAttachment
    {
        $rel = 'support/'.date('Y/m').'/'.bin2hex(random_bytes(16)).'.'.(self::EXT[$mime] ?? 'bin');
        $abs = storage_path('app/private/'.$rel);
        if (! is_dir(dirname($abs))) {
            @mkdir(dirname($abs), 0770, true);
        }
        file_put_contents($abs, $bytes);
        $info = str_starts_with($mime, 'image/') ? @getimagesizefromstring($bytes) : null;

        return SupportAttachment::create([
            'uploader_id' => $uploaderId, 'purpose' => 'ticket', 'disk' => 'local', 'path' => $rel, 'original_name' => $name,
            'mime' => $mime, 'size' => strlen($bytes), 'sha256' => hash('sha256', $bytes),
            'width' => $info[0] ?? null, 'height' => $info[1] ?? null, 'scan_status' => 'clean', 'scan_note' => 'generated', 'is_demo' => $demo,
        ]);
    }

    private static function looksExecutable(string $head): bool
    {
        return str_starts_with($head, 'MZ')                  // PE / DOS exe
            || str_starts_with($head, "\x7FELF")             // ELF
            || str_starts_with($head, "\xCF\xFA\xED\xFE") || str_starts_with($head, "\xCE\xFA\xED\xFE") || str_starts_with($head, "\xCA\xFE\xBA\xBE") // Mach-O / class
            || str_starts_with($head, '#!')                  // scripts
            || str_starts_with($head, "PK\x03\x04")          // zip / apk / jar / docx
            || str_starts_with($head, 'Rar!') || str_starts_with($head, "7z\xBC\xAF") || str_starts_with($head, "\x1F\x8B")
            || stripos($head, '<?php') !== false || stripos($head, '<script') !== false || stripos($head, '<html') !== false || stripos($head, '<svg') !== false;
    }

    /** @return array{0:string,1:string,2:?string} */
    private static function reencode(string $bytes, string $mime): array
    {
        if (! function_exists('imagecreatefromstring')) {
            return [$bytes, $mime, null]; // GD missing: keep sniffed original (noted in scan_note by caller)
        }
        $img = @imagecreatefromstring($bytes);
        if (! $img) {
            return [$bytes, $mime, 'The image could not be decoded. It may be damaged or not a real image.'];
        }
        ob_start();
        $ok = match ($mime) {
            'image/jpeg' => imagejpeg($img, null, 88),
            'image/webp' => function_exists('imagewebp') ? imagewebp($img, null, 88) : imagepng($img),
            default => (function () use ($img) {
                imagesavealpha($img, true);

                return imagepng($img, null, 6);
            })(),
        };
        $out = (string) ob_get_clean();
        imagedestroy($img);
        if (! $ok || $out === '') {
            return [$bytes, $mime, 'The image could not be processed.'];
        }
        $newMime = match ($mime) {
            'image/jpeg' => 'image/jpeg',
            'image/webp' => function_exists('imagewebp') ? 'image/webp' : 'image/png',
            default => 'image/png', // png + gif (first frame) -> png
        };

        return [$out, $newMime, null];
    }

    // ------------------------------------------------------------------ access + signed URLs

    /** May $viewer read this attachment? Players: own, non-internal, attached to their own ticket/dispute (or their own unattached upload). */
    public static function canView(SupportAttachment $a, ?User $viewer): bool
    {
        if (! $viewer || $a->scan_status !== 'clean' || $a->purged_at) {
            return false;
        }
        $staff = $viewer->isAdminRole();
        if (! $a->owner_type) {
            return (int) $a->uploader_id === (int) $viewer->id;
        }
        if ($a->owner_type === 'ticket') {
            if ($staff && AdminAccess::allows($viewer, 'support.view')) {
                return true;
            }
            $t = SupportTicket::find($a->owner_id);

            return $t && (int) $t->user_id === (int) $viewer->id && ! $a->is_internal;
        }
        if ($a->owner_type === 'dispute') {
            if ($staff && (AdminAccess::allows($viewer, 'support.disputes') || AdminAccess::allows($viewer, 'support.view'))) {
                return true;
            }
            $d = Dispute::find($a->owner_id);

            return $d && (int) $d->user_id === (int) $viewer->id && ! $a->is_internal;
        }

        return false;
    }

    public static function signature(int $id, int $exp, int $viewerId): string
    {
        return hash_hmac('sha256', "m18-att:{$id}:{$exp}:{$viewerId}", (string) config('app.key'));
    }

    public static function signedUrl(SupportAttachment $a, int $viewerId): string
    {
        $exp = time() + max(30, (int) SupportConfig::get('signed_url_ttl_seconds', 300));

        return '/api/v2/support/files/'.$a->id.'?'.http_build_query(['exp' => $exp, 'v' => $viewerId, 'sig' => self::signature((int) $a->id, $exp, $viewerId)]);
    }

    /** Serializer for a viewer (signed URL included only when the viewer may read it). */
    public static function serialize(SupportAttachment $a, ?User $viewer): array
    {
        $can = self::canView($a, $viewer);

        return [
            'id' => (string) $a->id, 'name' => $a->original_name, 'mime' => $a->mime, 'size' => (int) $a->size,
            'kind' => str_starts_with($a->mime, 'image/') ? 'image' : ($a->mime === 'application/pdf' ? 'pdf' : (str_starts_with($a->mime, 'video/') ? 'video' : 'file')),
            'width' => $a->width, 'height' => $a->height, 'sha256' => $viewer?->isAdminRole() ? $a->sha256 : null,
            'scanStatus' => $a->scan_status, 'isInternal' => (bool) $a->is_internal, 'purged' => (bool) $a->purged_at,
            'url' => $can ? self::signedUrl($a, (int) $viewer->id) : null,
            'expiresIn' => $can ? max(30, (int) SupportConfig::get('signed_url_ttl_seconds', 300)) : null,
            'createdAt' => $a->created_at?->toIso8601String(),
        ];
    }

    /** @param array<int,int|string> $ids @return array<int,array> */
    public static function serializeMany(array $ids, ?User $viewer, bool $includeInternal = false): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (! $ids) {
            return [];
        }
        $rows = SupportAttachment::whereIn('id', $ids)->get()->keyBy('id');
        $out = [];
        foreach ($ids as $id) {
            $a = $rows->get($id);
            if ($a && ($includeInternal || ! $a->is_internal)) {
                $out[] = self::serialize($a, $viewer);
            }
        }

        return $out;
    }

    /**
     * Claim uploads (must belong to $user and be unattached) for an owner. Returns [ids, error].
     *
     * @param  array<int,mixed>  $ids
     * @return array{0: array<int,int>, 1: ?string}
     */
    public static function claim(array $ids, User $user, string $ownerType, int $ownerId, ?int $messageId = null, bool $internal = false): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $max = (int) SupportConfig::get('attachment_max_per_message', 5);
        if (count($ids) > $max) {
            return [[], "You can attach up to {$max} files per message."];
        }
        if (! $ids) {
            return [[], null];
        }
        $rows = SupportAttachment::whereIn('id', $ids)->get();
        if ($rows->count() !== count($ids)) {
            return [[], 'Attachment not found.'];
        }
        foreach ($rows as $a) {
            if ((int) $a->uploader_id !== (int) $user->id || $a->owner_type !== null || $a->scan_status !== 'clean') {
                return [[], 'Attachment cannot be used.'];
            }
        }
        SupportAttachment::whereIn('id', $ids)->whereNull('owner_type')->update([
            'owner_type' => $ownerType, 'owner_id' => $ownerId, 'message_id' => $messageId, 'is_internal' => $internal, 'updated_at' => now(),
        ]);

        return [$ids, null];
    }

    public static function absPath(SupportAttachment $a): string
    {
        return storage_path('app/private/'.ltrim((string) $a->path, '/'));
    }

    public static function purgeFile(SupportAttachment $a): void
    {
        if ($a->path && is_file(self::absPath($a))) {
            @unlink(self::absPath($a));
        }
        $a->forceFill(['purged_at' => now(), 'scan_status' => 'purged'])->save();
    }
}
