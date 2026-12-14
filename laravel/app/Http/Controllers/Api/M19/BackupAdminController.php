<?php

namespace App\Http\Controllers\Api\M19;

use App\Http\Controllers\Controller;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M19\Backup;
use App\Support\M19\BackupCrypto;
use App\Support\M19\DbDump;
use App\Support\M19\Health;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Module 19 — backups: list, run now (sync or next cron minute), verify, pin, signed download, delete. Permission `system.backup`. */
class BackupAdminController extends Controller
{
    use Responds;

    public const QUEUE_KEY = 'm19:backup-requested';

    /** GET /v3/system/backups?status&demo&page */
    public function index(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.backup')) {
            return $deny;
        }
        $q = DB::table('system_backups')->when(! $request->boolean('demo'), fn ($q) => $q->where('is_demo', false));
        $status = (string) $request->query('status', '');
        if (in_array($status, ['ok', 'failed', 'deleted', 'running'], true)) {
            $q->where('status', $status);
        }
        $per = min(100, max(5, (int) $request->query('perPage', 20)));
        $page = max(1, (int) $request->query('page', 1));
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('created_at')->forPage($page, $per)->get();
        $names = DB::table('users')->whereIn('id', $rows->pluck('created_by')->filter()->unique()->all())->pluck('username', 'id');
        $results = $rows->map(fn ($r) => Backup::serialize($r) + ['createdByName' => $r->created_by ? ($names[$r->created_by] ?? null) : null]);
        $restores = DB::table('system_restores')->orderByDesc('created_at')->limit(10)->get()->map(fn ($x) => [
            'id' => (int) $x->id, 'backupUuid' => $x->backup_uuid, 'status' => $x->status, 'target' => $x->target,
            'restoredDb' => (bool) $x->restored_db, 'restoredFiles' => (bool) $x->restored_files, 'safetyBackupUuid' => $x->safety_backup_uuid,
            'operator' => $x->operator, 'durationMs' => $x->duration_ms !== null ? (int) $x->duration_ms : null, 'detail' => $x->detail,
            'isDemo' => (bool) $x->is_demo, 'createdAt' => $x->created_at ? Carbon::parse($x->created_at)->toIso8601String() : null,
        ]);
        $okRows = DB::table('system_backups')->where('status', 'ok')->where('is_demo', false);

        return $this->ok([
            'results' => $results, 'total' => $total, 'page' => $page, 'lastPage' => max(1, (int) ceil($total / $per)),
            'restores' => $restores,
            'queued' => Cache::get(self::QUEUE_KEY),
            'running' => DB::table('system_backups')->where('status', 'running')->where('is_demo', false)->exists(),
            'stats' => ['okCount' => (clone $okRows)->count(), 'storedBytes' => (int) (clone $okRows)->sum('total_bytes'),
                'lastOkAt' => ($v = (clone $okRows)->max('finished_at')) ? Carbon::parse($v)->toIso8601String() : null],
            'config' => [
                'schedule' => Settings::get('system.backup_schedule'), 'time' => Settings::get('system.backup_time'),
                'timezone' => Settings::get('core.default_timezone', 'Asia/Dhaka'),
                'keepCount' => Settings::get('system.backup_keep_count'), 'keepDays' => Settings::get('system.backup_keep_days'),
                'encrypt' => (bool) Settings::get('system.backup_encrypt'), 'includeFiles' => (bool) Settings::get('system.backup_include_files'),
                'encryptionAvailable' => BackupCrypto::available(), 'dumpDriver' => DbDump::plannedDriver(),
                'dbDriver' => DB::connection()->getDriverName(), 'dirLabel' => self::dirLabel(),
                'dirWritable' => is_writable(Backup::dir()),
            ],
        ]);
    }

    /** POST /v3/system/backups {reason, includeFiles?, mode: now|queue} */
    public function store(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.backup')) {
            return $deny;
        }
        $reason = $this->reason($request);
        if ($reason === null) {
            return $this->fail('A reason is required', 422, ['reason' => 'Required']);
        }
        $actor = AdminAccess::actorId($request);
        $files = $request->has('includeFiles') ? $request->boolean('includeFiles') : null;
        if ($request->input('mode') === 'queue') {
            Cache::put(self::QUEUE_KEY, ['actorId' => $actor, 'note' => $reason, 'files' => $files, 'at' => now()->toIso8601String()], 86400);
            Audit::log($actor, 'system.backup.queued', 'system', 'backup', [], ['includeFiles' => $files], $reason);

            return $this->ok(['queued' => true], 202);
        }
        try {
            $row = Backup::run(['trigger' => 'manual', 'actorId' => $actor, 'note' => $reason, 'files' => $files]);
        } catch (Throwable $e) {
            return $this->fail($e->getMessage(), 409, [], 'backup_running');
        }
        if ($row->status !== 'ok') {
            return $this->fail('Backup failed: '.$row->error, 500, [], 'backup_failed') ;
        }

        return $this->ok(Backup::serialize($row), 201);
    }

    /** POST /v3/system/backups/{id}/verify */
    public function verify(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.backup')) {
            return $deny;
        }
        $r = DB::table('system_backups')->find((int) $id);
        if (! $r || $r->is_demo) {
            return $this->fail('Backup not found', 404);
        }
        if ($r->status !== 'ok') {
            return $this->fail('Only completed backups can be verified', 409);
        }
        @set_time_limit(0);
        $res = Backup::verify($r, AdminAccess::actorId($request));

        return $this->ok(Backup::serialize(DB::table('system_backups')->find($r->id)) + ['problems' => $res['problems']]);
    }

    /** POST /v3/system/backups/{id}/link {file} -> short-lived signed URL */
    public function link(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.backup')) {
            return $deny;
        }
        $r = DB::table('system_backups')->find((int) $id);
        $file = (string) $request->input('file', '');
        if (! $r || $r->is_demo || $r->status !== 'ok' || ! Backup::filePath($r, $file)) {
            return $this->fail('Backup file not found', 404);
        }
        $actor = (int) AdminAccess::actorId($request);
        Audit::log($actor, 'system.backup.link_created', 'system_backup', $r->uuid, [], ['file' => $file]);

        return $this->ok(Backup::signedUrl($r, $file, $actor));
    }

    /** POST /v3/system/backups/{id}/pin {pinned, reason} */
    public function pin(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.backup')) {
            return $deny;
        }
        $r = DB::table('system_backups')->find((int) $id);
        if (! $r || $r->is_demo || $r->status !== 'ok') {
            return $this->fail('Backup not found', 404);
        }
        $pinned = $request->boolean('pinned');
        DB::table('system_backups')->where('id', $r->id)->update(['pinned' => $pinned, 'updated_at' => now()]);
        Audit::log(AdminAccess::actorId($request), 'system.backup.pinned', 'system_backup', $r->uuid, ['pinned' => (bool) $r->pinned], ['pinned' => $pinned], $this->reason($request, false));

        return $this->ok(Backup::serialize(DB::table('system_backups')->find($r->id)));
    }

    /** DELETE /v3/system/backups/{id} {reason, confirm: <uuid first 8>} — super admin only (destructive). */
    public function destroy(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'system.backup')) {
            return $deny;
        }
        $user = $request->attributes->get('authUser');
        if (! $user || $user->role_type !== 'admin') {
            return $this->fail('Only a super admin can delete backups', 403);
        }
        $r = DB::table('system_backups')->find((int) $id);
        if (! $r || $r->is_demo) {
            return $this->fail('Backup not found', 404);
        }
        $reason = $this->reason($request);
        if ($reason === null) {
            return $this->fail('A reason is required', 422, ['reason' => 'Required']);
        }
        if ((string) $request->input('confirm') !== substr((string) $r->uuid, 0, 8)) {
            return $this->fail('Type the backup code to confirm', 422, ['confirm' => 'Must match '.substr((string) $r->uuid, 0, 8)]);
        }
        if ($r->status === 'running') {
            return $this->fail('A running backup cannot be deleted', 409);
        }
        if ($r->status === 'ok' && $r->pinned) {
            return $this->fail('Unpin the backup first', 409);
        }
        $okCount = DB::table('system_backups')->where('status', 'ok')->where('is_demo', false)->count();
        if ($r->status === 'ok' && $okCount <= 1) {
            return $this->fail('This is the only good backup — it cannot be deleted', 409);
        }
        Backup::deleteFiles($r, AdminAccess::actorId($request), $reason);
        Health::forget();

        return $this->ok(Backup::serialize(DB::table('system_backups')->find($r->id)));
    }

    private static function dirLabel(): string
    {
        $dir = (string) config('system_ops.backup_dir');
        $base = base_path();
        if (str_starts_with($dir, $base)) {
            return '<laravel>'.substr($dir, strlen($base));
        }
        $home = (string) getenv('HOME');

        return $home !== '' && str_starts_with($dir, $home) ? '~'.substr($dir, strlen($home)) : $dir;
    }
}
