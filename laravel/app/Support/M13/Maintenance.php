<?php

namespace App\Support\M13;

use App\Models\User;
use App\Support\Audit;
use App\Support\Events;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Module 13 — scheduled storage housekeeping (run every 15 min by `ba:storage-maintain`, each step self-throttled):
 * log rotation, metrics retention, trash purge, scheduled orphan scan / cleanup and disk threshold alerts.
 * Backup creation + retention belong to Module 19 (system_backups); this module only measures their size.
 */
final class Maintenance
{
    public static function tick(bool $force = false): array
    {
        $out = [];
        $out['rotate'] = self::rotateLogs();
        $out['prune'] = self::pruneSamples();
        $out['purge'] = OrphanScanner::purge('schedule');
        $out['scan'] = self::scheduledScan($force);
        $out['disk'] = self::diskAlert();

        return $out;
    }

    /** Rotate storage/logs/laravel.log above the size limit; keep the newest N rotated files. */
    public static function rotateLogs(): array
    {
        $log = storage_path('logs/laravel.log');
        $max = max(1, (int) MediaPipeline::s('log_max_mb', 20)) * 1024 * 1024;
        $keep = max(1, (int) MediaPipeline::s('log_keep', 7));
        $rotated = false;
        clearstatcache();
        if (is_file($log) && filesize($log) > $max) {
            $dest = storage_path('logs/laravel-'.now()->format('Ymd-His').'.log');
            if (@rename($log, $dest)) {
                @touch($log);
                @chmod($log, 0664);
                $rotated = true;
                if (function_exists('gzopen')) {
                    $in = @fopen($dest, 'rb');
                    $gz = @gzopen($dest.'.gz', 'wb6');
                    if ($in && $gz) {
                        while (! feof($in)) {
                            gzwrite($gz, (string) fread($in, 1 << 20));
                        }
                        fclose($in);
                        gzclose($gz);
                        @unlink($dest);
                    }
                }
            }
        }
        $files = array_merge(glob(storage_path('logs/laravel-*.log.gz')) ?: [], glob(storage_path('logs/laravel-*.log')) ?: []);
        // only our rotated files (laravel-YYYYmmdd-His), never daily-channel files (laravel-YYYY-mm-dd.log)
        $files = array_values(array_filter($files, fn ($f) => (bool) preg_match('/laravel-\d{8}-\d{6}\.log(\.gz)?$/', $f)));
        rsort($files);
        $deleted = 0;
        foreach (array_slice($files, $keep) as $old) {
            @unlink($old) && $deleted++;
        }
        if ($rotated) {
            DB::table('storage_jobs')->insert(['kind' => 'rotate', 'dry_run' => false, 'status' => 'ok', 'trigger' => 'schedule',
                'stats' => json_encode(['deleted' => $deleted, 'limitMb' => $max >> 20]), 'started_at' => now(), 'finished_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }

        return ['rotated' => $rotated, 'deleted' => $deleted];
    }

    public static function pruneSamples(): int
    {
        $days = max(1, (int) MediaPipeline::s('metrics_retention_days', 14));
        try {
            return DB::table('perf_samples')->where('created_at', '<', now()->subDays($days))->limit(5000)->delete();
        } catch (Throwable) {
            // MySQL supports DELETE ... LIMIT; other engines: plain delete
            return DB::table('perf_samples')->where('created_at', '<', now()->subDays($days))->delete();
        }
    }

    /** Daily / weekly scan at 03:30 (app timezone). Cleanup only when enabled; otherwise a dry-run scan. */
    public static function scheduledScan(bool $force): ?array
    {
        $schedule = (string) MediaPipeline::s('cleanup_schedule', 'daily');
        if ($schedule === 'off' && ! $force) {
            return null;
        }
        $key = 'm13:last-scheduled-scan';
        $last = Cache::get($key);
        $now = now();
        $due = $force || (
            $now->format('H:i') >= '03:30'
            && (! $last || $now->diffInHours(\Illuminate\Support\Carbon::parse($last)) >= ($schedule === 'weekly' ? 24 * 7 - 1 : 23))
            && ($schedule !== 'weekly' || $now->isSunday())
        );
        if (! $due) {
            return null;
        }
        Cache::forever($key, $now->toIso8601String());
        $res = OrphanScanner::run((bool) MediaPipeline::s('orphan_cleanup', false), 'schedule');
        StorageReport::get(true);

        return $res['stats'];
    }

    /** Warn admins (in-app, once per day) when the configured used-% threshold is crossed. */
    public static function diskAlert(): array
    {
        Cache::forget('m13:disk-state');
        $d = StorageReport::diskState();
        if (! $d['warn'] && ! $d['blockUploads']) {
            return $d;
        }
        $day = now()->format('Ymd');
        if (Cache::add('m13:disk-alert:'.$day, 1, 86400)) {
            Log::warning('M13 storage threshold reached', $d);
            Audit::log(null, 'storage.threshold', 'storage', null, [], $d, null);
            try {
                foreach (User::where('role_type', 'admin')->limit(20)->pluck('id') as $id) {
                    Events::emit('performance.storage_warning', (int) $id, [
                        'used_percent' => (string) ($d['usedPercent'] ?? '?'),
                        'uploads_paused' => $d['blockUploads'] ? 'yes' : 'no',
                        'entity_type' => 'storage', 'entity_id' => $day,
                    ], 'storage-warning:'.$day.':'.$id);
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $d;
    }
}
