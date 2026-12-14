<?php

namespace App\Http\Controllers\Api\M13;

use App\Http\Controllers\Controller;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M13\MediaOptimizer;
use App\Support\M13\MediaPipeline;
use App\Support\M13\OrphanScanner;
use App\Support\M13\StorageReport;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Module 13 — admin "Performance & storage" center (13.4): measured storage, compression savings, processing failures,
 * queue health, API latency, real-user page performance vs budgets, cleanup history, and safe actions
 * (scan / cleanup / restore / optimize / cache clear) — every action needs a reason and is audited.
 * Settings themselves are edited through the Settings Hub (module `performance`).
 */
class PerformanceAdminController extends Controller
{
    private function deny(Request $r, string $perm): ?JsonResponse
    {
        return AdminAccess::deny($r, $perm);
    }

    private function reason(Request $r): ?string
    {
        $reason = trim((string) $r->input('reason', ''));

        return mb_strlen($reason) >= 3 ? mb_substr($reason, 0, 500) : null;
    }

    private function needReason(): JsonResponse
    {
        return response()->json(['status' => false, 'message' => 'A reason is required', 'errors' => ['reason' => 'At least 3 characters']], 422);
    }

    /** GET /api/v3/performance/overview */
    public function overview(Request $r): JsonResponse
    {
        if ($deny = $this->deny($r, 'performance.view')) {
            return $deny;
        }
        $report = StorageReport::get((bool) $r->boolean('refresh'));
        $s = Settings::module('performance');

        return response()->json(['status' => true, 'data' => [
            'disk' => StorageReport::diskState(),
            'storage' => $report,
            'failures' => $this->failures(),
            'queue' => $this->queue(),
            'api' => $this->apiLatency((int) $r->query('hours', 24)),
            'vitals' => $this->vitals((int) $r->query('days', 7)),
            'budgets' => $this->budgets($s),
            'jobs' => $this->recentJobs(15),
            'cache' => ['driver' => (string) config('cache.default'), 'httpCache' => (bool) ($s['http_cache'] ?? true),
                'publicTtl' => (int) ($s['public_cache_ttl'] ?? 30), 'microcache' => (int) ($s['server_microcache_seconds'] ?? 10)],
            'media' => ['widths' => MediaPipeline::widths(), 'evidenceFolders' => array_values((array) ($s['evidence_folders'] ?? [])),
                'gd' => function_exists('imagewebp'), 'avif' => function_exists('imageavif'), 'imagick' => extension_loaded('imagick'),
                'uploadMax' => ini_get('upload_max_filesize'), 'postMax' => ini_get('post_max_size')],
            'serverTime' => now()->toIso8601String(),
        ]]);
    }

    private function failures(): array
    {
        try {
            $since = now()->subDays(7);

            return [
                'last7d' => (int) DB::table('media_failures')->where('created_at', '>=', $since)->count(),
                'byStage' => DB::table('media_failures')->where('created_at', '>=', $since)->select('stage', DB::raw('count(*) as n'))->groupBy('stage')
                    ->pluck('n', 'stage')->map(fn ($n) => (int) $n)->all(),
                'recent' => DB::table('media_failures')->orderByDesc('id')->limit(20)->get()->map(fn ($f) => [
                    'id' => (int) $f->id, 'folder' => $f->folder, 'userId' => $f->user_id ? (int) $f->user_id : null, 'stage' => $f->stage,
                    'reason' => $f->reason, 'mime' => $f->mime, 'bytes' => $f->bytes ? (int) $f->bytes : null, 'at' => (string) $f->created_at,
                ])->all(),
            ];
        } catch (Throwable) {
            return ['last7d' => 0, 'byStage' => [], 'recent' => []];
        }
    }

    private function queue(): array
    {
        $out = ['pending' => null, 'oldestSeconds' => null, 'failed' => null, 'outboxPending' => null, 'outboxFailed' => null];
        try {
            if (Schema::hasTable('jobs')) {
                $out['pending'] = (int) DB::table('jobs')->count();
                $oldest = DB::table('jobs')->min('created_at');
                $out['oldestSeconds'] = $oldest ? max(0, time() - (int) $oldest) : 0;
            }
            if (Schema::hasTable('failed_jobs')) {
                $out['failed'] = (int) DB::table('failed_jobs')->count();
            }
            if (Schema::hasTable('notification_outbox') && Schema::hasColumn('notification_outbox', 'status')) {
                $out['outboxPending'] = (int) DB::table('notification_outbox')->where('status', 'pending')->count();
                $out['outboxFailed'] = (int) DB::table('notification_outbox')->where('status', 'failed')->count();
            }
        } catch (Throwable) {
            // partial
        }

        return $out;
    }

    private static function pct(array $values, float $p): ?float
    {
        if (! $values) {
            return null;
        }
        sort($values);
        $idx = (int) ceil($p * count($values)) - 1;

        return round((float) $values[max(0, min(count($values) - 1, $idx))], 3);
    }

    private function apiLatency(int $hours): array
    {
        $hours = max(1, min(24 * 14, $hours));
        $rows = DB::table('perf_samples')->where('kind', 'api')->where('created_at', '>=', now()->subHours($hours))
            ->orderByDesc('id')->limit(20000)->get(['name', 'method', 'status', 'value', 'bytes']);
        $all = [];
        $by = [];
        $errors = 0;
        foreach ($rows as $x) {
            $all[] = (float) $x->value;
            $k = $x->method.' '.$x->name;
            $by[$k]['v'][] = (float) $x->value;
            $by[$k]['b'][] = (int) $x->bytes;
            if ((int) $x->status >= 500) {
                $errors++;
            }
        }
        $routes = [];
        foreach ($by as $k => $d) {
            $routes[] = ['route' => $k, 'count' => count($d['v']), 'p50' => self::pct($d['v'], 0.5), 'p95' => self::pct($d['v'], 0.95),
                'avgBytes' => (int) round(array_sum($d['b']) / max(1, count($d['b'])))];
        }
        usort($routes, fn ($a, $b) => ($b['p95'] ?? 0) <=> ($a['p95'] ?? 0));

        return ['hours' => $hours, 'samples' => count($all), 'samplePercent' => (int) Settings::get('performance.api_sample_percent', 5),
            'p50' => self::pct($all, 0.5), 'p75' => self::pct($all, 0.75), 'p95' => self::pct($all, 0.95), 'errors5xx' => $errors,
            'slowest' => array_slice($routes, 0, 15)];
    }

    private function vitals(int $days): array
    {
        $days = max(1, min(60, $days));
        $rows = DB::table('perf_samples')->where('kind', 'vital')->where('created_at', '>=', now()->subDays($days))
            ->orderByDesc('id')->limit(30000)->get(['name', 'value', 'app', 'page', 'device']);
        $by = [];
        $pages = [];
        foreach ($rows as $x) {
            $by[$x->name][] = (float) $x->value;
            $by[$x->name.'|'.$x->device][] = (float) $x->value;
            if ($x->name === 'LCP') {
                $pages[$x->app.' '.$x->page][] = (float) $x->value;
            }
        }
        $metrics = [];
        foreach (['LCP', 'INP', 'CLS', 'FCP', 'TTFB'] as $m) {
            $metrics[$m] = ['p75' => self::pct($by[$m] ?? [], 0.75), 'count' => count($by[$m] ?? []),
                'mobileP75' => self::pct($by[$m.'|mobile'] ?? [], 0.75), 'desktopP75' => self::pct($by[$m.'|desktop'] ?? [], 0.75)];
        }
        $pageRows = [];
        foreach ($pages as $k => $v) {
            $pageRows[] = ['page' => $k, 'lcpP75' => self::pct($v, 0.75), 'count' => count($v)];
        }
        usort($pageRows, fn ($a, $b) => ($b['lcpP75'] ?? 0) <=> ($a['lcpP75'] ?? 0));

        return ['days' => $days, 'samples' => count($rows), 'metrics' => $metrics, 'pages' => array_slice($pageRows, 0, 12)];
    }

    private function budgets(array $s): array
    {
        return [
            'lcpMs' => (int) ($s['budget_lcp_ms'] ?? 2500), 'inpMs' => (int) ($s['budget_inp_ms'] ?? 200), 'cls' => (float) ($s['budget_cls'] ?? 0.1),
            'initialKb' => (int) ($s['budget_initial_kb'] ?? 500), 'apiP95Ms' => (int) ($s['budget_api_p95_ms'] ?? 800),
            'images' => [
                'avatar' => (int) ($s['budget_avatar_kb'] ?? 80), 'post' => (int) ($s['budget_post_kb'] ?? 300), 'product' => (int) ($s['budget_product_kb'] ?? 150),
                'banner' => (int) ($s['budget_banner_kb'] ?? 350), 'homeBanner' => (int) ($s['budget_home_banner_kb'] ?? 450), 'logo' => (int) ($s['budget_logo_kb'] ?? 80),
            ],
            'lab' => Cache::get('m13:lab-report'), // optional: last tools/perf report posted by an admin (see measure script)
        ];
    }

    private function recentJobs(int $limit): array
    {
        return DB::table('storage_jobs')->orderByDesc('id')->limit($limit)->get()->map(fn ($j) => [
            'id' => (int) $j->id, 'kind' => $j->kind, 'batch' => $j->batch, 'dryRun' => (bool) $j->dry_run, 'status' => $j->status,
            'trigger' => $j->trigger, 'actorId' => $j->actor_id ? (int) $j->actor_id : null, 'stats' => $j->stats ? json_decode((string) $j->stats, true) : null,
            'error' => $j->error, 'startedAt' => (string) $j->started_at, 'finishedAt' => $j->finished_at ? (string) $j->finished_at : null,
        ])->all();
    }

    /** GET /api/v3/performance/jobs?kind= */
    public function jobs(Request $r): JsonResponse
    {
        if ($deny = $this->deny($r, 'performance.view')) {
            return $deny;
        }

        return response()->json(['status' => true, 'data' => ['results' => $this->recentJobs(50)]]);
    }

    /** GET /api/v3/performance/storage/files?status=orphan|trashed|active&folder=&page= */
    public function files(Request $r): JsonResponse
    {
        if ($deny = $this->deny($r, 'performance.view')) {
            return $deny;
        }
        $status = in_array($r->query('status'), ['orphan', 'trashed', 'active', 'purged'], true) ? (string) $r->query('status') : 'orphan';
        $q = DB::table('media_assets')->where('status', $status);
        if ($folder = $r->query('folder')) {
            $q->where('folder', (string) $folder);
        }
        $limit = max(1, min(100, (int) $r->query('limit', 50)));
        $page = max(1, (int) $r->query('page', 1));
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('id')->offset(($page - 1) * $limit)->limit($limit)->get();

        return response()->json(['status' => true, 'data' => [
            'total' => $total, 'page' => $page, 'limit' => $limit,
            'results' => $rows->map(fn ($a) => [
                'id' => (int) $a->id, 'path' => $a->path, 'folder' => $a->folder, 'profile' => $a->profile, 'kind' => $a->kind, 'mime' => $a->mime,
                'bytes' => (int) $a->bytes, 'originalBytes' => (int) $a->original_bytes, 'width' => $a->width, 'height' => $a->height,
                'ownerId' => $a->owner_id ? (int) $a->owner_id : null, 'status' => $a->status, 'protected' => (bool) $a->protected,
                'orphanSince' => $a->orphan_since ? (string) $a->orphan_since : null, 'trashedAt' => $a->trashed_at ? (string) $a->trashed_at : null,
                'batch' => $a->trash_path ? explode('/', (string) $a->trash_path)[0] : null,
                'url' => $status === 'trashed' || $status === 'purged' ? null : '/api/uploads/'.$a->path, 'createdAt' => (string) $a->created_at,
            ])->all(),
        ]]);
    }

    /** POST /api/v3/performance/storage/scan {apply: bool, reason} — dry-run scan or cleanup to trash. */
    public function scan(Request $r): JsonResponse
    {
        if ($deny = $this->deny($r, 'performance.manage')) {
            return $deny;
        }
        if (! ($reason = $this->reason($r))) {
            return $this->needReason();
        }
        if (! Cache::add('m13:scan-lock', 1, 300)) {
            return response()->json(['status' => false, 'message' => 'A scan is already running'], 409);
        }
        try {
            $res = OrphanScanner::run($r->boolean('apply'), 'admin', AdminAccess::actorId($r), $reason);
            StorageReport::get(true);
        } finally {
            Cache::forget('m13:scan-lock');
        }

        return response()->json(['status' => true, 'message' => $r->boolean('apply') ? 'Cleanup finished' : 'Scan finished (dry run)',
            'data' => ['jobId' => $res['jobId'], 'stats' => $res['stats'], 'candidates' => array_slice($res['candidates'], 0, 100)]]);
    }

    /** POST /api/v3/performance/storage/restore {batch?|assetId?, reason} */
    public function restore(Request $r): JsonResponse
    {
        if ($deny = $this->deny($r, 'performance.manage')) {
            return $deny;
        }
        if (! ($reason = $this->reason($r))) {
            return $this->needReason();
        }
        $batch = $r->input('batch');
        $id = $r->input('assetId');
        if ((! is_string($batch) || ! preg_match('/^c\d{14}-[a-z0-9]{4}$/', $batch)) && ! is_numeric($id)) {
            return response()->json(['status' => false, 'message' => 'Give a cleanup batch or an asset id', 'errors' => ['batch' => 'invalid']], 422);
        }
        $res = OrphanScanner::restore(is_string($batch) ? $batch : null, is_numeric($id) ? (int) $id : null, 'admin', AdminAccess::actorId($r), $reason);
        StorageReport::get(true);

        return response()->json(['status' => true, 'message' => "Restored {$res['restored']} file(s)", 'data' => $res]);
    }

    /** POST /api/v3/performance/media/optimize {apply: bool, folder?, limit?, reason} */
    public function optimize(Request $r): JsonResponse
    {
        if ($deny = $this->deny($r, 'performance.manage')) {
            return $deny;
        }
        if (! ($reason = $this->reason($r))) {
            return $this->needReason();
        }
        $folder = $r->input('folder');
        if ($folder !== null && $folder !== '' && ! preg_match('/^[A-Za-z0-9_-]{1,40}$/', (string) $folder)) {
            return response()->json(['status' => false, 'message' => 'Invalid folder', 'errors' => ['folder' => 'invalid']], 422);
        }
        if (! Cache::add('m13:optimize-lock', 1, 900)) {
            return response()->json(['status' => false, 'message' => 'An optimisation is already running'], 409);
        }
        try {
            $res = MediaOptimizer::run($r->boolean('apply'), $folder ?: null, max(1, min(300, (int) $r->input('limit', 100))), 'admin', AdminAccess::actorId($r), $reason);
            StorageReport::get(true);
        } finally {
            Cache::forget('m13:optimize-lock');
        }

        return response()->json(['status' => true, 'message' => $r->boolean('apply') ? 'Optimisation finished (originals backed up)' : 'Dry run finished',
            'data' => ['jobId' => $res['jobId'], 'stats' => $res['stats'], 'items' => array_slice($res['items'], 0, 100)]]);
    }

    /** POST /api/v3/performance/media/optimize/restore {batch, reason} */
    public function optimizeRestore(Request $r): JsonResponse
    {
        if ($deny = $this->deny($r, 'performance.manage')) {
            return $deny;
        }
        if (! ($reason = $this->reason($r))) {
            return $this->needReason();
        }
        try {
            $res = MediaOptimizer::restore((string) $r->input('batch', ''), 'admin', AdminAccess::actorId($r), $reason);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => false, 'message' => $e->getMessage(), 'errors' => ['batch' => 'invalid']], 422);
        }

        return response()->json(['status' => true, 'message' => "Restored {$res['restored']} original(s)", 'data' => $res]);
    }

    /** POST /api/v3/performance/cache/clear {target: app|views|variants|report, reason} */
    public function clearCache(Request $r): JsonResponse
    {
        if ($deny = $this->deny($r, 'performance.manage')) {
            return $deny;
        }
        if (! ($reason = $this->reason($r))) {
            return $this->needReason();
        }
        $target = (string) $r->input('target', '');
        if (! in_array($target, ['app', 'views', 'variants', 'report'], true)) {
            return response()->json(['status' => false, 'message' => 'Unknown cache target', 'errors' => ['target' => 'app|views|variants|report']], 422);
        }
        $stats = [];
        switch ($target) {
            case 'app':
                Cache::flush();
                Settings::forget();
                $stats['flushed'] = true;
                break;
            case 'views':
                Artisan::call('view:clear');
                $stats['views'] = true;
                break;
            case 'variants':
                $before = StorageReport::dirSize(MediaPipeline::variantRoot());
                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(MediaPipeline::variantRoot(), \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
                foreach ($it as $f) {
                    $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
                }
                $stats = ['files' => $before['files'], 'bytes' => $before['bytes']];
                break;
            case 'report':
                StorageReport::get(true);
                Cache::forget('m13:disk-state');
                $stats['report'] = true;
                break;
        }
        $actor = AdminAccess::actorId($r);
        $job = DB::table('storage_jobs')->insertGetId(['kind' => 'cache_clear', 'dry_run' => false, 'status' => 'ok', 'trigger' => 'admin', 'actor_id' => $actor,
            'stats' => json_encode(['target' => $target] + $stats), 'started_at' => now(), 'finished_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        Audit::log($actor, 'performance.cache_cleared', 'cache', $target, [], ['target' => $target] + $stats, $reason, ['jobId' => $job]);

        return response()->json(['status' => true, 'message' => 'Cache cleared: '.$target, 'data' => ['target' => $target, 'stats' => $stats, 'jobId' => $job]]);
    }

    /** POST /api/v3/performance/lab-report {report: {...}} — store the latest lab/bundle measurement (tools/perf) for the dashboard. */
    public function labReport(Request $r): JsonResponse
    {
        if ($deny = $this->deny($r, 'performance.manage')) {
            return $deny;
        }
        $report = $r->input('report');
        if (! is_array($report) || strlen((string) json_encode($report)) > 65536) {
            return response()->json(['status' => false, 'message' => 'report must be a JSON object under 64 KB'], 422);
        }
        Cache::forever('m13:lab-report', ['at' => now()->toIso8601String(), 'report' => $report]);
        Audit::log(AdminAccess::actorId($r), 'performance.lab_report', 'performance', null, [], ['keys' => array_keys($report)]);

        return response()->json(['status' => true, 'message' => 'Saved']);
    }
}
