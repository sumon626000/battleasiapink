<?php

namespace App\Support\M13;

use App\Support\Audit;
use App\Support\Media;
use App\Support\UploadStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Module 13 — "optimize existing media through a backed-up, reversible migration" (13.1).
 *
 * Re-compresses legacy uploads IN PLACE, keeping the same URL and the same format (JPEG stays JPEG, PNG stays PNG,
 * WebP stays WebP) so every stored reference, the APK and cached pages keep working. Only images above their profile
 * budget or maximum dimension are touched, and the result replaces the file only when it is smaller.
 * The original is copied first to storage/app/private/m13-media-backup/<batch>/<path>; `restore(<batch>)` puts the
 * originals back. Evidence folders and M12 cover folders (already optimised by M12) are skipped.
 */
final class MediaOptimizer
{
    private const SKIP_FOLDERS = ['covers', 'cover-uploads'];

    public static function backupRoot(): string
    {
        $dir = storage_path('app/private/m13-media-backup');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir;
    }

    public static function run(bool $apply, ?string $onlyFolder = null, int $limit = 500, string $trigger = 'cli', ?int $actorId = null, ?string $reason = null): array
    {
        @set_time_limit(900);
        $batch = 'o'.now()->format('YmdHis').'-'.Str::lower(Str::random(4));
        $job = DB::table('storage_jobs')->insertGetId(['kind' => 'optimize', 'dry_run' => ! $apply, 'status' => 'running', 'trigger' => $trigger,
            'actor_id' => $actorId, 'batch' => $apply ? $batch : null, 'started_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $stats = ['scanned' => 0, 'candidates' => 0, 'optimized' => 0, 'skippedNoGain' => 0, 'failed' => 0, 'bytesBefore' => 0, 'bytesAfter' => 0, 'batch' => $apply ? $batch : null];
        $items = [];
        $root = UploadStorage::root();
        try {
            foreach (glob($root.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
                $folder = basename($dir);
                if ($folder[0] === '_' || $folder === 'app' || in_array($folder, self::SKIP_FOLDERS, true) || MediaPipeline::isEvidence($folder)) {
                    continue;
                }
                if ($onlyFolder !== null && $onlyFolder !== $folder) {
                    continue;
                }
                $profile = MediaPipeline::profileFor($folder);
                $budget = MediaPipeline::budget($profile);
                foreach (glob($dir.'/*') ?: [] as $abs) {
                    if (! is_file($abs) || $stats['candidates'] >= $limit) {
                        continue;
                    }
                    $fmt = Media::sniff($abs);
                    if (! in_array($fmt, ['jpeg', 'png', 'webp'], true)) {
                        continue;
                    }
                    $stats['scanned']++;
                    $bytes = (int) filesize($abs);
                    $size = @getimagesize($abs);
                    if (! is_array($size)) {
                        continue;
                    }
                    $maxSide = max((int) $size[0], (int) $size[1]);
                    $over = $bytes > $budget['budget_kb'] * 1024 || (int) $size[0] > $budget['max_px'];
                    if (! $over) {
                        continue;
                    }
                    $stats['candidates']++;
                    $path = $folder.'/'.basename($abs);
                    $item = ['path' => $path, 'format' => $fmt, 'before' => $bytes, 'width' => (int) $size[0], 'height' => (int) $size[1]];
                    if (! $apply) {
                        $items[] = $item;

                        continue;
                    }
                    try {
                        $blob = self::encodeSame($abs, $fmt, $budget);
                        if ($blob === null || strlen($blob) >= $bytes) {
                            $stats['skippedNoGain']++;
                            $item['result'] = 'no_gain';
                            $items[] = $item;

                            continue;
                        }
                        $backup = self::backupRoot().'/'.$batch.'/'.$path;
                        @mkdir(dirname($backup), 0775, true);
                        if (! @copy($abs, $backup) || filesize($backup) !== $bytes) {
                            throw new \RuntimeException('backup failed');
                        }
                        Media::writeAtomic($abs, $blob);
                        foreach (glob(MediaPipeline::variantRoot().'/'.$path.'.w*.webp') ?: [] as $v) {
                            @unlink($v);
                        }
                        $after = strlen($blob);
                        $dims = @getimagesizefromstring($blob);
                        $stats['optimized']++;
                        $stats['bytesBefore'] += $bytes;
                        $stats['bytesAfter'] += $after;
                        $item += ['after' => $after, 'result' => 'optimized', 'maxSide' => $maxSide];
                        $items[] = $item;
                        MediaPipeline::record($path, ['folder' => $folder, 'profile' => $profile, 'mime' => Media::FORMATS[$fmt], 'kind' => 'image',
                            'bytes' => $after, 'original_bytes' => $bytes, 'width' => $dims[0] ?? null, 'height' => $dims[1] ?? null,
                            'sha256' => hash_file('sha256', $abs) ?: null, 'source' => 'optimize', 'meta' => ['optimizeBatch' => $batch]]);
                    } catch (Throwable $e) {
                        $stats['failed']++;
                        MediaPipeline::fail($folder, null, 'optimize', $path.': '.$e->getMessage(), Media::FORMATS[$fmt] ?? null, $bytes);
                    }
                }
            }
            if ($apply && $items) {
                @file_put_contents(self::backupRoot().'/'.$batch.'/manifest.json', json_encode(['batch' => $batch, 'at' => now()->toIso8601String(), 'items' => $items], JSON_PRETTY_PRINT));
            }
            DB::table('storage_jobs')->where('id', $job)->update(['status' => 'ok', 'stats' => json_encode($stats + ['items' => array_slice($items, 0, 100)]),
                'finished_at' => now(), 'updated_at' => now()]);
            Audit::log($actorId, $apply ? 'storage.optimize' : 'storage.optimize_dry_run', 'storage_job', (string) $job, [], $stats, $reason, ['trigger' => $trigger]);
        } catch (Throwable $e) {
            DB::table('storage_jobs')->where('id', $job)->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 2000), 'finished_at' => now(), 'updated_at' => now()]);
            throw $e;
        }

        return ['jobId' => $job, 'stats' => $stats, 'items' => $items];
    }

    /** Re-encode keeping the format. Returns null when GD cannot write that format. */
    private static function encodeSame(string $abs, string $fmt, array $budget): ?string
    {
        $img = Media::load($abs);
        $img = Media::fit($img, $budget['max_px'], $budget['max_px'] * 3);
        $target = $budget['budget_kb'] * 1024;
        $q = (int) MediaPipeline::s('webp_quality', 82);
        $minQ = (int) MediaPipeline::s('min_quality', 58);
        $enc = function (int $quality) use ($img, $fmt): string {
            ob_start();
            match ($fmt) {
                'jpeg' => imagejpeg($img, null, $quality),
                'png' => imagepng($img, null, 9),
                'webp' => imagewebp($img, null, $quality),
            };

            return (string) ob_get_clean();
        };
        if ($fmt === 'jpeg' && function_exists('imageinterlace')) {
            imageinterlace($img, true); // progressive JPEG
        }
        $blob = $enc($q);
        while ($fmt !== 'png' && strlen($blob) > $target && $q - 8 >= $minQ) {
            $q -= 8;
            $blob = $enc($q);
        }

        return $blob;
    }

    public static function restore(string $batch, string $trigger = 'cli', ?int $actorId = null, ?string $reason = null): array
    {
        if (! preg_match('/^o\d{14}-[a-z0-9]{4}$/', $batch)) {
            throw new \InvalidArgumentException('Unknown batch');
        }
        $dir = self::backupRoot().'/'.$batch;
        if (! is_dir($dir)) {
            throw new \InvalidArgumentException('Backup batch not found');
        }
        $restored = 0;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (! $f->isFile() || $f->getFilename() === 'manifest.json') {
                continue;
            }
            $rel = substr($f->getPathname(), strlen($dir) + 1);
            $dest = UploadStorage::root().'/'.$rel;
            if (! is_dir(dirname($dest))) {
                continue;
            }
            Media::writeAtomic($dest, (string) file_get_contents($f->getPathname()));
            foreach (glob(MediaPipeline::variantRoot().'/'.$rel.'.w*.webp') ?: [] as $v) {
                @unlink($v);
            }
            $bytes = (int) filesize($dest);
            DB::table('media_assets')->where('path', $rel)->update(['bytes' => $bytes, 'original_bytes' => $bytes, 'sha256' => hash_file('sha256', $dest) ?: null, 'updated_at' => now()]);
            $restored++;
        }
        $job = DB::table('storage_jobs')->insertGetId(['kind' => 'restore', 'batch' => $batch, 'dry_run' => false, 'status' => 'ok', 'trigger' => $trigger,
            'actor_id' => $actorId, 'stats' => json_encode(['restored' => $restored, 'of' => 'optimize']), 'started_at' => now(), 'finished_at' => now(),
            'created_at' => now(), 'updated_at' => now()]);
        Audit::log($actorId, 'storage.optimize_restore', 'storage_job', (string) $job, [], ['batch' => $batch, 'restored' => $restored], $reason);

        return ['restored' => $restored, 'jobId' => $job];
    }
}
