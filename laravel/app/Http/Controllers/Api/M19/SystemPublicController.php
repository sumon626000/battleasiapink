<?php

namespace App\Http\Controllers\Api\M19;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M19\Backup;
use App\Support\M19\Health;
use App\Support\M19\Maintenance;
use App\Support\M19\Releases;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Module 19 — public endpoints: health, maintenance status, app version, APK download, signed backup download. */
class SystemPublicController extends Controller
{
    use Responds;

    /** GET /api/v2/health — minimal, no secrets/versions/paths. 503 when the database is unreachable. */
    public function health(): JsonResponse
    {
        $s = Health::publicStatus();

        return response()->json($s, $s['status'] === 'down' ? 503 : 200, ['Cache-Control' => 'no-store']);
    }

    /** GET /api/v2/system/status — maintenance banner data (active + upcoming windows, localized message). */
    public function status(Request $request): JsonResponse
    {
        return response()->json(['status' => true, 'data' => Maintenance::publicStatus($request)], 200, ['Cache-Control' => 'public, max-age=20']);
    }

    /** GET /api/v2/app/version?versionCode=&device= */
    public function version(Request $request): JsonResponse
    {
        return response()->json(['status' => true, 'data' => Releases::versionInfo($request)], 200, ['Cache-Control' => 'no-store']);
    }

    /** GET /api/v2/app/download[/{code}] — streams a published APK (latest full-rollout by default). */
    public function download(Request $request, ?string $code = null)
    {
        $r = $code !== null
            ? DB::table('app_releases')->where('version_code', (int) $code)->where('status', 'published')->where('is_demo', false)->first()
            : Releases::latest(null);
        $path = $r ? Releases::path($r) : null;
        if (! $path) {
            // Fallback: legacy manually-uploaded APK (pre-M19), if any.
            $legacy = storage_path('app/uploads/app/BattleAsia.apk');
            if ($code === null && is_file($legacy)) {
                return response()->download($legacy, 'BattleAsia.apk', ['Content-Type' => 'application/vnd.android.package-archive']);
            }

            return $this->fail('No app release is available', 404);
        }

        return response()->download($path, 'BattleAsia-v'.preg_replace('/[^0-9A-Za-z._-]/', '', (string) $r->version_name).'.apk', [
            'Content-Type' => 'application/vnd.android.package-archive',
            'X-Content-Type-Options' => 'nosniff',
            'X-Checksum-Sha256' => (string) $r->sha256,
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    /** GET /api/v2/system/backup-files/{id}/{file}?exp&a&sig — signed (HMAC, short-lived, admin-bound); permission re-checked. */
    public function backupFile(Request $request, string $id, string $file)
    {
        $exp = (int) $request->query('exp', 0);
        $adminId = (int) $request->query('a', 0);
        $sig = (string) $request->query('sig', '');
        if (! $exp || ! $adminId || $sig === '' || ! hash_equals(Backup::signature((int) $id, $file, $exp, $adminId), $sig)) {
            return $this->fail('Invalid link', 403);
        }
        if ($exp < time()) {
            return $this->fail('This download link has expired. Create a new one from the Backups page.', 410, [], 'link_expired');
        }
        $admin = User::find($adminId);
        if (! $admin || ! $admin->status || ! AdminAccess::allows($admin, 'system.backup')) {
            return $this->fail('Forbidden', 403);
        }
        $row = DB::table('system_backups')->find((int) $id);
        $path = $row && $row->status === 'ok' ? Backup::filePath($row, $file) : null;
        if (! $path) {
            return $this->fail('Backup file not found', 404);
        }
        Audit::log($adminId, 'system.backup.downloaded', 'system_backup', $row->uuid, [], ['file' => $file], null, ['ip' => $request->ip()]);

        return response()->download($path, 'battleasia-'.$row->folder.'-'.$file, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
