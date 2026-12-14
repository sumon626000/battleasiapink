<?php

namespace App\Http\Controllers\Api\M16;

use App\Http\Controllers\Controller;
use App\Models\AccountDeletionRequest;
use App\Models\DataExportRequest;
use App\Models\User;
use App\Support\Audit;
use App\Support\Events;
use App\Support\M16\SecurityLog;
use App\Support\M16\StepUp;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Module 16 — data rights: export (async via scheduler, owner-only expiring download) + deletion request. */
class DataRightsController extends Controller
{
    private function me(Request $request): User
    {
        return User::findOrFail($request->attributes->get('authUser')->id);
    }

    private function exportRow(DataExportRequest $r): array
    {
        return [
            'id' => (string) $r->id, 'status' => $r->status === 'ready' && $r->expires_at && $r->expires_at->isPast() ? 'expired' : $r->status,
            'fileSize' => $r->file_size, 'requestedAt' => optional($r->created_at)->toIso8601String(),
            'completedAt' => optional($r->completed_at)->toIso8601String(), 'expiresAt' => optional($r->expires_at)->toIso8601String(),
        ];
    }

    private function deletionRow(?AccountDeletionRequest $r): ?array
    {
        return $r ? [
            'id' => (string) $r->id, 'status' => $r->status, 'reason' => $r->reason, 'reviewNote' => $r->review_note,
            'requestedAt' => optional($r->created_at)->toIso8601String(), 'reviewedAt' => optional($r->reviewed_at)->toIso8601String(),
        ] : null;
    }

    // GET /api/v2/account/data
    public function show(Request $request): JsonResponse
    {
        $u = $this->me($request);

        return response()->json(['status' => true, 'data' => [
            'exports' => DataExportRequest::where('user_id', $u->id)->orderByDesc('id')->limit(10)->get()->map(fn ($r) => $this->exportRow($r)),
            'deletion' => $this->deletionRow(AccountDeletionRequest::where('user_id', $u->id)->orderByDesc('id')->first()),
            'deletionEnabled' => (bool) Settings::get('account_security.deletion_requests_enabled', true),
            'retentionNotice' => (string) Settings::get('account_security.retention_notice', ''),
            'exportLinkHours' => (int) Settings::get('account_security.export_link_hours', 48),
        ]]);
    }

    // POST /api/v2/account/data/export  (step-up)
    public function requestExport(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $cool = (int) Settings::get('account_security.export_cooldown_hours', 24);
        $recent = DataExportRequest::where('user_id', $u->id)->where('created_at', '>=', now()->subHours($cool))
            ->whereIn('status', ['pending', 'processing', 'ready'])->orderByDesc('id')->first();
        if ($recent) {
            return response()->json(['status' => false, 'message' => "You can request one export every {$cool} hours.", 'data' => $this->exportRow($recent)], 429);
        }
        if ($deny = StepUp::require($request, $u)) {
            return $deny;
        }
        $r = DataExportRequest::create(['user_id' => $u->id, 'status' => 'pending']);
        SecurityLog::event((int) $u->id, 'data_export_requested', 'info', [], $request);

        return response()->json(['status' => true, 'message' => 'Export requested. It will be ready in a few minutes.', 'data' => $this->exportRow($r)], 202);
    }

    // GET /api/v2/account/data/exports/{id}/download  — owner only, not expired
    public function download(Request $request, string $id): Response
    {
        $uid = $request->attributes->get('authUser')->id;
        $r = ctype_digit($id) ? DataExportRequest::whereKey((int) $id)->where('user_id', $uid)->first() : null;
        if (! $r) {
            return response()->json(['status' => false, 'message' => 'Export not found'], 404);
        }
        if ($r->status !== 'ready' || ! $r->file_path || ($r->expires_at && $r->expires_at->isPast())) {
            return response()->json(['status' => false, 'message' => 'This export is not available (pending or expired)'], 410);
        }
        if (! Storage::disk('local')->exists($r->file_path)) {
            return response()->json(['status' => false, 'message' => 'Export file missing'], 410);
        }
        $r->increment('download_count');

        return response(Storage::disk('local')->get($r->file_path), 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="battleasia-data-export-'.$r->id.'.json"',
            'Cache-Control' => 'no-store',
        ]);
    }

    // POST /api/v2/account/data/deletion {reason}  (step-up)
    public function requestDeletion(Request $request): JsonResponse
    {
        $u = $this->me($request);
        if (! (bool) Settings::get('account_security.deletion_requests_enabled', true)) {
            return response()->json(['status' => false, 'message' => 'Deletion requests are currently handled by support'], 403);
        }
        if (AccountDeletionRequest::where('user_id', $u->id)->where('status', 'pending')->exists()) {
            return response()->json(['status' => false, 'message' => 'You already have a pending request'], 409);
        }
        if ($deny = StepUp::require($request, $u)) {
            return $deny;
        }
        $r = AccountDeletionRequest::create(['user_id' => $u->id, 'status' => 'pending', 'reason' => mb_substr(trim((string) $request->input('reason', '')), 0, 1000) ?: null]);
        SecurityLog::event((int) $u->id, 'deletion_requested', 'critical', [], $request);
        Audit::log((int) $u->id, 'account.deletion_requested', 'account_deletion_request', (string) $r->id, [], ['status' => 'pending']);
        try {
            Events::emit('account.deletion_requested', (int) $u->id, ['time' => now()->toDayDateTimeString().' UTC'], "deletion:{$r->id}:requested");
        } catch (Throwable $e) {
            Log::warning('deletion event failed: '.$e->getMessage());
        }

        return response()->json(['status' => true, 'message' => 'Deletion request submitted for review', 'data' => $this->deletionRow($r)], 201);
    }

    // DELETE /api/v2/account/data/deletion  — cancel own pending request
    public function cancelDeletion(Request $request): JsonResponse
    {
        $uid = $request->attributes->get('authUser')->id;
        $r = AccountDeletionRequest::where('user_id', $uid)->where('status', 'pending')->first();
        if (! $r) {
            return response()->json(['status' => false, 'message' => 'No pending request'], 404);
        }
        $r->update(['status' => 'cancelled']);
        SecurityLog::event((int) $uid, 'deletion_cancelled', 'info', [], $request);
        Audit::log((int) $uid, 'account.deletion_cancelled', 'account_deletion_request', (string) $r->id, ['status' => 'pending'], ['status' => 'cancelled']);

        return response()->json(['status' => true, 'data' => $this->deletionRow($r)]);
    }
}
