<?php

namespace App\Support\M13;

use App\Support\UploadStorage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Module 13 — measured storage usage (13.2 dashboard): capacity/free, uploads per folder, image variants, database,
 * backups, cache, logs, temp files, trash. Directory walks are cached (10 min) because shared hosting disks are slow.
 */
final class StorageReport
{
    private const CACHE_KEY = 'm13:storage-report';

    public static function get(bool $refresh = false): array
    {
        if ($refresh) {
            Cache::forget(self::CACHE_KEY);
        }

        $report = Cache::remember(self::CACHE_KEY, 600, fn () => self::build());
        $report['assets'] = self::assetStats(); // cheap indexed queries: always fresh

        return $report;
    }

    /** Cheap disk state used by the upload guard (cached 60 s). */
    public static function diskState(): array
    {
        return Cache::remember('m13:disk-state', 60, function () {
            $path = storage_path();
            $free = @disk_free_space($path);
            $total = @disk_total_space($path);
            $capGb = (int) MediaPipeline::s('storage_capacity_gb', 0);
            $used = null;
            $capacity = $total !== false ? (int) $total : null;
            if ($capGb > 0) {
                // Plan quota: "used" = what this account stores (app dirs + DB), measured by the last full report.
                $capacity = $capGb * 1024 * 1024 * 1024;
                $last = Cache::get(self::CACHE_KEY);
                $used = $last['accountBytes'] ?? null;
                $free = $used !== null ? max(0, $capacity - $used) : ($free === false ? null : $free);
            } elseif ($total !== false && $free !== false) {
                $used = (int) $total - (int) $free;
            }
            $pct = ($capacity && $used !== null) ? round($used * 100 / $capacity, 1) : null;
            $minFree = (int) MediaPipeline::s('min_free_mb', 500) * 1024 * 1024;

            return [
                'capacity' => $capacity, 'free' => $free === false ? null : (int) $free, 'used' => $used, 'usedPercent' => $pct,
                'warn' => $pct !== null && $pct >= (int) MediaPipeline::s('warn_used_percent', 80),
                'blockUploads' => ($pct !== null && $pct >= (int) MediaPipeline::s('block_used_percent', 95)) || ($free !== false && $free !== null && $free < $minFree),
                'source' => $capGb > 0 ? 'plan' : 'disk',
            ];
        });
    }

    /** @return array{bytes:int,files:int} */
    public static function dirSize(string $dir, int $maxFiles = 200000): array
    {
        $bytes = 0;
        $files = 0;
        if (! is_dir($dir)) {
            return ['bytes' => 0, 'files' => 0];
        }
        try {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile()) {
                    $bytes += $f->getSize();
                    if (++$files >= $maxFiles) {
                        break;
                    }
                }
            }
        } catch (Throwable) {
            // unreadable subtree
        }

        return ['bytes' => $bytes, 'files' => $files];
    }

    public static function databaseBytes(): array
    {
        try {
            $driver = DB::connection()->getDriverName();
            if ($driver === 'mysql' || $driver === 'mariadb') {
                $rows = DB::select('SELECT table_name AS t, (data_length + index_length) AS b, table_rows AS r FROM information_schema.tables WHERE table_schema = DATABASE()');
            } elseif ($driver === 'pgsql') {
                $rows = DB::select("SELECT relname AS t, pg_total_relation_size(relid) AS b, n_live_tup AS r FROM pg_stat_user_tables");
            } elseif ($driver === 'sqlite') {
                $file = DB::connection()->getDatabaseName();

                return ['bytes' => is_file($file) ? (int) filesize($file) : 0, 'tables' => []];
            } else {
                return ['bytes' => 0, 'tables' => []];
            }
            $tables = [];
            $sum = 0;
            foreach ($rows as $r) {
                $r = (array) $r;
                $r = array_change_key_case($r, CASE_LOWER);
                $b = (int) ($r['b'] ?? 0);
                $sum += $b;
                $tables[] = ['table' => (string) $r['t'], 'bytes' => $b, 'rows' => (int) ($r['r'] ?? 0)];
            }
            usort($tables, fn ($a, $b) => $b['bytes'] <=> $a['bytes']);

            return ['bytes' => $sum, 'tables' => array_slice($tables, 0, 12)];
        } catch (Throwable) {
            return ['bytes' => 0, 'tables' => []];
        }
    }

    private static function build(): array
    {
        $t0 = microtime(true);
        $root = UploadStorage::root();
        $folders = [];
        $uploads = 0;
        $uploadFiles = 0;
        foreach (glob($root.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $name = basename($dir);
            $s = self::dirSize($dir);
            $uploads += $s['bytes'];
            $uploadFiles += $s['files'];
            $folders[] = ['folder' => $name, 'bytes' => $s['bytes'], 'files' => $s['files'], 'profile' => MediaPipeline::profileFor($name),
                'evidence' => MediaPipeline::isEvidence($name)];
        }
        usort($folders, fn ($a, $b) => $b['bytes'] <=> $a['bytes']);

        $cat = [];
        $cat['uploads'] = ['bytes' => $uploads, 'files' => $uploadFiles];
        $cat['variants'] = self::dirSize(storage_path('app/m13-variants'));
        $private = self::dirSize(storage_path('app/private'));
        $trash = self::dirSize(storage_path('app/private/m13-trash'));
        $mediaBackup = self::dirSize(storage_path('app/private/m13-media-backup'));
        $cat['private'] = ['bytes' => max(0, $private['bytes'] - $trash['bytes'] - $mediaBackup['bytes']), 'files' => max(0, $private['files'] - $trash['files'] - $mediaBackup['files'])];
        $cat['trash'] = $trash;
        $cat['mediaBackups'] = $mediaBackup;
        $cat['backups'] = self::backups();
        if (! empty($cat['backups']['inPrivate'])) {
            $cat['private']['bytes'] = max(0, $cat['private']['bytes'] - $cat['backups']['bytes']);
        }
        $cat['cache'] = self::dirSize(storage_path('framework/cache'));
        $cat['logs'] = self::dirSize(storage_path('logs'));
        $views = self::dirSize(storage_path('framework/views'));
        $sessions = self::dirSize(storage_path('framework/sessions'));
        $tmp = self::dirSize(storage_path('app/tmp'));
        $cat['temp'] = ['bytes' => $views['bytes'] + $sessions['bytes'] + $tmp['bytes'], 'files' => $views['files'] + $sessions['files'] + $tmp['files']];
        $db = self::databaseBytes();
        $cat['database'] = ['bytes' => $db['bytes'], 'files' => count($db['tables'])];
        $cat['objectStorage'] = ['bytes' => 0, 'files' => 0, 'note' => 'Not configured (all media is on local disk).'];

        $account = 0;
        foreach (['uploads', 'variants', 'private', 'trash', 'mediaBackups', 'cache', 'logs', 'temp', 'database'] as $k) {
            $account += (int) $cat[$k]['bytes'];
        }
        $account += (int) $cat['backups']['bytes']; // private was reduced by it when the backup dir sits inside it

        $assets = self::assetStats();

        return [
            'generatedAt' => now()->toIso8601String(),
            'scanMs' => (int) round((microtime(true) - $t0) * 1000),
            'accountBytes' => $account,
            'categories' => $cat,
            'folders' => $folders,
            'tables' => $db['tables'],
            'assets' => $assets,
        ];
    }

    private static function backups(): array
    {
        $bytes = 0;
        $files = 0;
        $inside = false;
        $where = null;
        try {
            if (Schema::hasTable('system_backups')) {
                $col = Schema::hasColumn('system_backups', 'total_bytes') ? 'total_bytes' : (Schema::hasColumn('system_backups', 'size_bytes') ? 'size_bytes' : null);
                if ($col) {
                    $bytes = (int) DB::table('system_backups')->where('status', 'ok')->sum($col);
                    $files = (int) DB::table('system_backups')->where('status', 'ok')->count();
                }
            }
        } catch (Throwable) {
            // M19 not migrated
        }
        foreach (array_filter([(string) config('system_ops.backup_dir', ''), storage_path('app/backups'), storage_path('app/private/backups'), storage_path('backups')]) as $dir) {
            if (is_dir($dir)) {
                $s = self::dirSize($dir);
                if ($s['bytes'] > $bytes) {
                    $bytes = $s['bytes'];
                    $files = $s['files'];
                    $inside = str_starts_with($dir, storage_path());
                    $where = $dir;
                }
            }
        }

        return ['bytes' => $bytes, 'files' => $files, 'insideStorage' => $inside, 'inPrivate' => $where !== null && str_starts_with($where, storage_path('app/private'))];
    }

    public static function assetStats(): array
    {
        try {
            $q = DB::table('media_assets');
            $active = (clone $q)->where('status', 'active');
            $saved = (int) (clone $active)->where('original_bytes', '>', 0)->sum(DB::raw('original_bytes - bytes'));

            return [
                'tracked' => (int) (clone $q)->count(),
                'active' => (int) (clone $active)->count(),
                'orphans' => (int) (clone $q)->where('status', 'orphan')->count(),
                'orphanBytes' => (int) (clone $q)->where('status', 'orphan')->sum('bytes'),
                'trashed' => (int) (clone $q)->where('status', 'trashed')->count(),
                'storedBytes' => (int) (clone $active)->sum('bytes'),
                'originalBytes' => (int) (clone $active)->where('original_bytes', '>', 0)->sum('original_bytes'),
                'savedBytes' => max(0, $saved),
                'optimized' => (int) (clone $active)->whereColumn('bytes', '<', 'original_bytes')->count(),
                'byProfile' => DB::table('media_assets')->where('status', 'active')->select('profile', DB::raw('count(*) as n'), DB::raw('sum(bytes) as b'))
                    ->groupBy('profile')->get()->map(fn ($r) => ['profile' => $r->profile ?? 'unknown', 'files' => (int) $r->n, 'bytes' => (int) $r->b])->all(),
            ];
        } catch (Throwable) {
            return [];
        }
    }
}
