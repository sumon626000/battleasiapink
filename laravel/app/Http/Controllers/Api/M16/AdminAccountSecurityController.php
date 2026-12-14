<?php

namespace App\Http\Controllers\Api\M16;

use App\Http\Controllers\Controller;
use App\Models\AccountDeletionRequest;
use App\Models\LocationArea;
use App\Models\LoginAttempt;
use App\Models\LoginSession;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\Events;
use App\Support\M16\AccountSessions;
use App\Support\M16\DataRights;
use App\Support\M16\Mask;
use App\Support\M16\ProfileCompletion;
use App\Support\M16\SecurityLog;
use App\Support\M16\SecurityStatus;
use App\Support\M16\StepUp;
use App\Support\M16\TwoFactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Module 16 — admin: per-user security summary, sessions, login history, revoke (reason + audit), lock/unlock,
 * 2FA/PIN reset for account recovery, deletion request review, location list editor.
 * Staff never see secrets (TOTP secret, recovery codes, PIN, passwords) and cannot mark contacts verified.
 */
class AdminAccountSecurityController extends Controller
{
    private function reason(Request $request): ?string
    {
        $r = trim((string) $request->input('reason', ''));

        return mb_strlen($r) >= 3 ? mb_substr($r, 0, 500) : null;
    }

    private function needReason(): JsonResponse
    {
        return response()->json(['status' => false, 'message' => 'A reason is required', 'errors' => ['reason' => 'Required (min 3 characters)']], 422);
    }

    /**
     * W4: acting on a STAFF account (admin/official/agent) from the player-security tools also needs
     * account-security.staff-sessions or .staff-2fa-reset, and only a super admin may act on a super admin.
     */
    private function staffTargetGuard(Request $request, string $id): ?JsonResponse
    {
        $t = $this->user($id);
        if (! $t || ! $t->isAdminRole()) {
            return null;
        }
        $actor = $request->attributes->get('authUser');
        if ($t->role_type === 'admin' && (! $actor instanceof User || $actor->role_type !== 'admin')) {
            return response()->json(['status' => false, 'message' => 'Only a super admin can manage a super admin account'], 403);
        }
        if (AdminAccess::allows($actor instanceof User ? $actor : null, 'account-security.staff-sessions')
            || AdminAccess::allows($actor instanceof User ? $actor : null, 'account-security.staff-2fa-reset')) {
            return null;
        }

        return response()->json(['status' => false, 'message' => 'Forbidden: managing staff accounts needs account-security.staff-sessions'], 403);
    }

    private function user(string $id): ?User
    {
        return ctype_digit($id) ? User::find((int) $id) : null;
    }

    // GET /api/v3/account-security/users/{id}
    public function summary(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'account-security.view')) {
            return $deny;
        }
        $u = $this->user($id);
        if (! $u) {
            return response()->json(['status' => false, 'message' => 'User not found'], 404);
        }
        $sec = SecurityStatus::build($u);
        unset($sec['passwordPolicy']);
        $c = ProfileCompletion::compute($u);

        return response()->json(['status' => true, 'data' => [
            'user' => ['id' => (string) $u->id, 'username' => $u->username, 'accountNumber' => $u->account_number,
                'email' => Mask::email((string) $u->email), 'status' => $u->locked_at ? 'locked' : ($u->status ? 'active' : 'disabled'),
                'lockedAt' => optional($u->locked_at)->toIso8601String(), 'lockedReason' => $u->locked_reason],
            'security' => $sec,
            'completion' => ['percent' => $c['percent'], 'missing' => $c['missing'], 'rewardGrantedAt' => optional($u->profile_reward_granted_at)->toIso8601String()],
            'activeSessions' => AccountSessions::active($u)->count(),
            'failedLogins24h' => LoginAttempt::where('user_id', $u->id)->where('success', false)->where('reason', '!=', '2fa_required')->where('created_at', '>=', now()->subDay())->count(),
        ]]);
    }

    // GET /api/v3/account-security/users/{id}/sessions?include=revoked
    public function sessions(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'account-security.view')) {
            return $deny;
        }
        $u = $this->user($id);
        if (! $u) {
            return response()->json(['status' => false, 'message' => 'User not found'], 404);
        }
        $q = LoginSession::where('user_id', $u->id)->orderByDesc('id');
        if ($request->query('include') !== 'revoked') {
            $q->whereNull('revoked_at');
        }
        $rows = $q->limit(200)->get()->map(function ($s) {
            $row = AccountSessions::serialize($s, null, true);
            $row['expired'] = ! $s->revoked_at && AccountSessions::isExpired($s);

            return $row;
        });

        return response()->json(['status' => true, 'data' => ['results' => $rows]]);
    }

    // POST /api/v3/account-security/users/{id}/sessions/{sessionId}/revoke {reason}
    public function revoke(Request $request, string $id, string $sessionId): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'account-security.manage')) {
            return $deny;
        }
        if (! ($reason = $this->reason($request))) {
            return $this->needReason();
        }
        if ($deny = $this->staffTargetGuard($request, $id)) {
            return $deny;
        }
        $s = ctype_digit($sessionId) ? LoginSession::whereKey((int) $sessionId)->where('user_id', $id)->first() : null;
        if (! $s) {
            return response()->json(['status' => false, 'message' => 'Session not found'], 404);
        }
        if ($s->revoked_at) {
            return response()->json(['status' => false, 'message' => 'Session already revoked'], 409);
        }
        $actor = AdminAccess::actorId($request);
        AccountSessions::revoke($s, 'staff: '.mb_substr($reason, 0, 100), $actor);
        AccountSessions::audit($actor, 'account_security.session_revoked', $s, $reason);

        return response()->json(['status' => true, 'message' => 'Session revoked']);
    }

    // POST /api/v3/account-security/users/{id}/sessions/revoke-all {reason}
    public function revokeAll(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'account-security.manage')) {
            return $deny;
        }
        if (! ($reason = $this->reason($request))) {
            return $this->needReason();
        }
        if ($deny = $this->staffTargetGuard($request, $id)) {
            return $deny;
        }
        $u = $this->user($id);
        if (! $u) {
            return response()->json(['status' => false, 'message' => 'User not found'], 404);
        }
        $actor = AdminAccess::actorId($request);
        $n = AccountSessions::revokeAll($u, null, 'staff: '.mb_substr($reason, 0, 100), $actor);
        $u->token_version = $u->tokenVersion() + 1;
        $u->save();
        Audit::log($actor, 'account_security.sessions_revoked_all', 'user', (string) $u->id, [], ['revoked' => $n], $reason);
        try {
            Events::emit('account.session_revoked', (int) $u->id, ['device' => 'all devices (by support)', 'time' => now()->toDayDateTimeString().' UTC']);
        } catch (Throwable $e) {
            Log::warning('revoke-all notify failed: '.$e->getMessage());
        }

        return response()->json(['status' => true, 'message' => "Revoked {$n} session(s)", 'revoked' => $n]);
    }

    // GET /api/v3/account-security/users/{id}/login-history?page&status
    public function loginHistory(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'account-security.view')) {
            return $deny;
        }
        $q = LoginAttempt::where('user_id', $id);
        if ($request->query('status') === 'failed') {
            $q->where('success', false);
        } elseif ($request->query('status') === 'success') {
            $q->where('success', true);
        }
        $p = $q->orderByDesc('id')->paginate(min(100, max(10, (int) $request->query('perPage', 25))));

        return response()->json(['status' => true, 'data' => [
            'results' => collect($p->items())->map(fn ($a) => [
                'id' => (string) $a->id, 'success' => (bool) $a->success, 'reason' => $a->reason, 'ip' => $a->ip, 'ipMasked' => $a->ip_masked,
                'deviceType' => $a->device_type, 'os' => $a->os, 'browser' => $a->browser, 'country' => $a->country,
                'isDemo' => (bool) $a->is_demo, 'createdAt' => optional($a->created_at)->toIso8601String(),
            ]),
            'page' => $p->currentPage(), 'total' => $p->total(), 'lastPage' => $p->lastPage(),
        ]]);
    }

    // GET /api/v3/account-security/users/{id}/events?page
    public function events(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'account-security.view')) {
            return $deny;
        }
        $p = SecurityEvent::where('user_id', $id)->orderByDesc('id')->paginate(min(100, max(10, (int) $request->query('perPage', 25))));

        return response()->json(['status' => true, 'data' => [
            'results' => collect($p->items())->map(fn ($e) => ['id' => (string) $e->id, 'type' => $e->type, 'severity' => $e->severity,
                'ip' => $e->ip_masked, 'meta' => $e->meta, 'createdAt' => optional($e->created_at)->toIso8601String()]),
            'page' => $p->currentPage(), 'total' => $p->total(), 'lastPage' => $p->lastPage(),
        ]]);
    }

    // POST /api/v3/account-security/users/{id}/lock|unlock {reason, password}
    public function lock(Request $request, string $id): JsonResponse
    {
        return $this->lockToggle($request, $id, true);
    }

    public function unlock(Request $request, string $id): JsonResponse
    {
        return $this->lockToggle($request, $id, false);
    }

    private function lockToggle(Request $request, string $id, bool $lock): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'account-security.manage')) {
            return $deny;
        }
        if (! ($reason = $this->reason($request))) {
            return $this->needReason();
        }
        if ($deny = $this->staffTargetGuard($request, $id)) {
            return $deny;
        }
        $admin = User::find(AdminAccess::actorId($request));
        if ($deny = StepUp::require($request, $admin, true)) {
            return $deny;
        }
        $u = $this->user($id);
        if (! $u) {
            return response()->json(['status' => false, 'message' => 'User not found'], 404);
        }
        if ($lock) {
            if ($u->locked_at) {
                return response()->json(['status' => false, 'message' => 'Already locked'], 409);
            }
            AccountController::lockUser($u, $reason, (int) $admin->id);
        } else {
            if (! $u->locked_at) {
                return response()->json(['status' => false, 'message' => 'Not locked'], 409);
            }
            DB::table('users')->where('id', $u->id)->update(['locked_at' => null, 'locked_reason' => null]);
            SecurityLog::event((int) $u->id, 'account_unlocked', 'warning', ['by' => 'staff'], $request);
            Audit::log((int) $admin->id, 'account.unlocked', 'user', (string) $u->id, ['locked' => true], ['locked' => false], $reason);
            try {
                Events::emit('account.recovered', (int) $u->id, ['time' => now()->toDayDateTimeString().' UTC']);
            } catch (Throwable $e) {
                Log::warning('unlock notify failed: '.$e->getMessage());
            }
        }

        return response()->json(['status' => true, 'message' => $lock ? 'Account locked' : 'Account unlocked']);
    }

    // POST /api/v3/account-security/users/{id}/reset-2fa {reason, password} — recovery after verified identity
    public function reset2fa(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'account-security.manage')) {
            return $deny;
        }
        if (! ($reason = $this->reason($request))) {
            return $this->needReason();
        }
        if ($deny = $this->staffTargetGuard($request, $id)) {
            return $deny;
        }
        $admin = User::find(AdminAccess::actorId($request));
        if ($deny = StepUp::require($request, $admin, true)) {
            return $deny;
        }
        $u = $this->user($id);
        if (! $u || ! TwoFactor::enabled($u)) {
            return response()->json(['status' => false, 'message' => 'Two-factor is not enabled for this user'], 409);
        }
        TwoFactor::disable($u);
        AccountSessions::revokeAll($u, null, 'staff: 2fa reset', (int) $admin->id);
        SecurityLog::event((int) $u->id, 'two_factor_reset_by_staff', 'critical', [], $request);
        Audit::log((int) $admin->id, 'account_security.2fa_reset', 'user', (string) $u->id, ['twoFactor' => true], ['twoFactor' => false], $reason);
        try {
            Events::emit('account.two_factor_disabled', (int) $u->id, ['time' => now()->toDayDateTimeString().' UTC', 'ip' => 'support team']);
        } catch (Throwable $e) {
            Log::warning('2fa reset notify failed: '.$e->getMessage());
        }

        return response()->json(['status' => true, 'message' => 'Two-factor reset; all sessions signed out']);
    }

    // POST /api/v3/account-security/users/{id}/reset-wallet-pin {reason, password}
    public function resetPin(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'account-security.manage')) {
            return $deny;
        }
        if (! ($reason = $this->reason($request))) {
            return $this->needReason();
        }
        if ($deny = $this->staffTargetGuard($request, $id)) {
            return $deny;
        }
        $admin = User::find(AdminAccess::actorId($request));
        if ($deny = StepUp::require($request, $admin, true)) {
            return $deny;
        }
        $u = $this->user($id);
        if (! $u || ! $u->wallet_pin_hash) {
            return response()->json(['status' => false, 'message' => 'No wallet PIN set for this user'], 409);
        }
        DB::table('users')->where('id', $u->id)->update(['wallet_pin_hash' => null, 'wallet_pin_set_at' => null, 'wallet_pin_failed' => 0, 'wallet_pin_locked_until' => null]);
        SecurityLog::event((int) $u->id, 'wallet_pin_reset_by_staff', 'critical', [], $request);
        Audit::log((int) $admin->id, 'account_security.wallet_pin_reset', 'user', (string) $u->id, ['pinSet' => true], ['pinSet' => false], $reason);
        try {
            Events::emit('account.wallet_pin_changed', (int) $u->id, ['action' => 'reset by support', 'time' => now()->toDayDateTimeString().' UTC']);
        } catch (Throwable $e) {
            Log::warning('pin reset notify failed: '.$e->getMessage());
        }

        return response()->json(['status' => true, 'message' => 'Wallet PIN removed']);
    }

    // GET /api/v3/account-security/deletion-requests?status=pending
    public function deletionRequests(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'account-data.manage')) {
            return $deny;
        }
        $q = AccountDeletionRequest::query()->orderByDesc('id');
        if ($s = $request->query('status')) {
            $q->where('status', $s);
        }
        $p = $q->paginate(25);
        $users = User::whereIn('id', collect($p->items())->pluck('user_id'))->get()->keyBy('id');

        return response()->json(['status' => true, 'data' => [
            'results' => collect($p->items())->map(fn ($r) => [
                'id' => (string) $r->id, 'userId' => (string) $r->user_id, 'username' => $users[$r->user_id]->username ?? null,
                'accountNumber' => $users[$r->user_id]->account_number ?? null,
                'status' => $r->status, 'reason' => $r->reason, 'reviewNote' => $r->review_note, 'isDemo' => (bool) $r->is_demo,
                'requestedAt' => optional($r->created_at)->toIso8601String(), 'reviewedAt' => optional($r->reviewed_at)->toIso8601String(),
            ]),
            'counts' => AccountDeletionRequest::selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
            'page' => $p->currentPage(), 'total' => $p->total(), 'lastPage' => $p->lastPage(),
        ]]);
    }

    // POST /api/v3/account-security/deletion-requests/{id}/approve|reject {reason, password}
    public function approveDeletion(Request $request, string $id): JsonResponse
    {
        return $this->reviewDeletion($request, $id, true);
    }

    public function rejectDeletion(Request $request, string $id): JsonResponse
    {
        return $this->reviewDeletion($request, $id, false);
    }

    private function reviewDeletion(Request $request, string $id, bool $approve): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'account-data.manage')) {
            return $deny;
        }
        if (! ($reason = $this->reason($request))) {
            return $this->needReason();
        }
        $admin = User::find(AdminAccess::actorId($request));
        if ($approve && ($deny = StepUp::require($request, $admin, true))) {
            return $deny;
        }
        $r = ctype_digit($id) ? AccountDeletionRequest::find((int) $id) : null;
        if (! $r || $r->status !== 'pending') {
            return response()->json(['status' => false, 'message' => 'No pending request with this id'], 404);
        }
        $u = User::find($r->user_id);
        if (! $u) {
            return response()->json(['status' => false, 'message' => 'User not found'], 404);
        }
        if ($u->isAdminRole()) {
            return response()->json(['status' => false, 'message' => 'Staff accounts cannot be deleted this way'], 422);
        }
        // Notify before anonymising (the email address is removed by anonymisation).
        try {
            Events::emit('account.deletion_reviewed', (int) $u->id, ['status' => $approve ? 'approved' : 'rejected',
                'note' => $approve ? 'Your personal details have been removed. Financial records are retained as required by law.' : $reason], "deletion:{$r->id}:reviewed");
            if ($approve) {
                Events::drain(20);
            }
        } catch (Throwable $e) {
            Log::warning('deletion review notify failed: '.$e->getMessage());
        }
        $r->update(['status' => $approve ? 'completed' : 'rejected', 'reviewed_by' => $admin->id, 'review_note' => $reason,
            'reviewed_at' => now(), 'completed_at' => $approve ? now() : null]);
        Audit::log((int) $admin->id, $approve ? 'account.deletion_approved' : 'account.deletion_rejected', 'account_deletion_request', (string) $r->id,
            ['status' => 'pending'], ['status' => $r->status], $reason, ['userId' => (string) $u->id]);
        if ($approve) {
            DataRights::anonymize($u, (int) $admin->id, $reason);
        }

        return response()->json(['status' => true, 'message' => $approve ? 'Account anonymised' : 'Request rejected']);
    }

    // ---------------------------------------------------------------- locations editor

    // GET /api/v3/account-security/locations?country=BD
    public function locations(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'account-security.view')) {
            return $deny;
        }
        $country = strtoupper((string) $request->query('country', 'BD'));
        $rows = LocationArea::where('country', $country)->orderBy('type')->orderBy('sort')->orderBy('name')->get();

        return response()->json(['status' => true, 'data' => [
            'country' => $country,
            'countries' => LocationArea::distinct()->pluck('country')->values(),
            'results' => $rows->map(fn ($r) => ['id' => (string) $r->id, 'country' => $r->country, 'type' => $r->type,
                'parentId' => $r->parent_id ? (string) $r->parent_id : null, 'name' => $r->name, 'sort' => $r->sort, 'active' => (bool) $r->active]),
        ]]);
    }

    // POST /api/v3/account-security/locations {country, type, parentId?, name, sort?, active?, reason}
    public function storeLocation(Request $request): JsonResponse
    {
        return $this->saveLocation($request, null);
    }

    // PUT /api/v3/account-security/locations/{id}
    public function updateLocation(Request $request, string $id): JsonResponse
    {
        $row = ctype_digit($id) ? LocationArea::find((int) $id) : null;
        if (! $row) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }

        return $this->saveLocation($request, $row);
    }

    private function saveLocation(Request $request, ?LocationArea $row): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'account-security.manage')) {
            return $deny;
        }
        if (! ($reason = $this->reason($request))) {
            return $this->needReason();
        }
        $name = trim((string) $request->input('name', $row->name ?? ''));
        $country = strtoupper((string) $request->input('country', $row->country ?? ''));
        $type = (string) $request->input('type', $row->type ?? 'region');
        $parentId = $request->input('parentId', $row->parent_id ?? null);
        $errors = [];
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = 'Required (max 100)';
        }
        if (! preg_match('/^[A-Z]{2}$/', $country)) {
            $errors['country'] = 'ISO country code';
        }
        if (! in_array($type, ['region', 'city'], true)) {
            $errors['type'] = 'region or city';
        }
        if ($type === 'city') {
            $parent = $parentId ? LocationArea::where('id', $parentId)->where('type', 'region')->where('country', $country)->first() : null;
            if (! $parent) {
                $errors['parentId'] = 'Choose the region';
            }
        } else {
            $parentId = null;
        }
        if ($errors) {
            return response()->json(['status' => false, 'message' => 'Invalid location', 'errors' => $errors], 422);
        }
        $before = $row ? $row->only(['name', 'type', 'parent_id', 'active', 'sort']) : [];
        $data = ['country' => $country, 'type' => $type, 'parent_id' => $parentId, 'name' => $name,
            'sort' => (int) $request->input('sort', $row->sort ?? 0), 'active' => $request->has('active') ? $request->boolean('active') : ($row->active ?? true)];
        $row ? $row->update($data) : ($row = LocationArea::create($data));
        Audit::log(AdminAccess::actorId($request), $before ? 'locations.updated' : 'locations.created', 'location_area', (string) $row->id, $before, $row->only(array_keys($data)), $reason);

        return response()->json(['status' => true, 'data' => ['id' => (string) $row->id]]);
    }

    // DELETE /api/v3/account-security/locations/{id} {reason} — soft (deactivate)
    public function deleteLocation(Request $request, string $id): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'account-security.manage')) {
            return $deny;
        }
        if (! ($reason = $this->reason($request))) {
            return $this->needReason();
        }
        $row = ctype_digit($id) ? LocationArea::find((int) $id) : null;
        if (! $row) {
            return response()->json(['status' => false, 'message' => 'Not found'], 404);
        }
        $row->update(['active' => false]);
        Audit::log(AdminAccess::actorId($request), 'locations.deactivated', 'location_area', (string) $row->id, ['active' => true], ['active' => false], $reason);

        return response()->json(['status' => true]);
    }
}
