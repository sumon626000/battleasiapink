<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSettings;
use App\Models\LoginSession;
use App\Models\ReferralHistory;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminUsersExtController extends Controller
{
    // ---- GET /v3/users/histories (login history) ----
    public function histories(): JsonResponse
    {
        $rows = LoginSession::orderByDesc('id')->limit(200)->get()->map(fn ($s) => [
            'id' => (string) $s->id,
            'username' => $s->username,
            'email' => $s->email,
            'ip' => $s->ip,
            'country' => $s->country,
            'useragent' => $s->useragent,
            'createdAt' => optional($s->created_at)->toIso8601String(),
        ]);

        return response()->json(['status' => true, 'data' => ['results' => $rows]]);
    }

    // ---- GET /v3/users/sessions ----
    public function sessions(): JsonResponse
    {
        $rows = LoginSession::orderByDesc('id')->limit(200)->get()->map(fn ($s) => [
            'id' => (string) $s->id,
            'username' => $s->username,
            'email' => $s->email,
            'ip' => $s->ip,
            'useragent' => $s->useragent,
            'expiration' => optional($s->expiration)->toIso8601String(),
            'createdAt' => optional($s->created_at)->toIso8601String(),
        ]);

        return response()->json(['status' => true, 'data' => ['results' => $rows]]);
    }

    public function deleteAllSessions(Request $request): JsonResponse
    {
        // W4: wiping every session (incl. all staff) is super-admin only, and audited.
        $actor = $request->attributes->get('authUser');
        if (! $actor instanceof User || $actor->role_type !== 'admin') {
            return response()->json(['status' => false, 'message' => 'Only a super admin can sign out every session'], 403);
        }
        $n = LoginSession::query()->delete();
        \App\Support\Audit::log((int) $actor->id, 'admin_security.sessions_deleted_all', 'login_session', null, [], ['deleted' => $n]);

        return response()->json(['status' => true]);
    }

    public function deleteUserSessions(Request $request, string $userId): JsonResponse
    {
        $target = User::find($userId);
        if ($target && $target->isAdminRole() && ($deny = \App\Support\M16\AdminSecurity::denyStaffTarget($request, $target, 'account-security.staff-sessions'))) {
            return $deny; // W4: staff sessions need the staff-sessions permission (super admin for a super admin)
        }
        $n = LoginSession::where('user_id', $userId)->delete();
        if ($target && $target->isAdminRole()) {
            \App\Support\Audit::log(\App\Support\AdminAccess::actorId($request), 'admin_security.staff_sessions_deleted', 'user', (string) $userId, [], ['deleted' => $n]);
        }

        return response()->json(['status' => true]);
    }

    public function deleteSession(Request $request, string $id): JsonResponse
    {
        $row = LoginSession::find($id);
        $target = $row ? User::find($row->user_id) : null;
        if ($target && $target->isAdminRole() && (string) $target->id !== (string) \App\Support\AdminAccess::actorId($request)
            && ($deny = \App\Support\M16\AdminSecurity::denyStaffTarget($request, $target, 'account-security.staff-sessions'))) {
            return $deny; // W4
        }
        LoginSession::whereKey($id)->delete();
        if ($target && $target->isAdminRole()) {
            \App\Support\Audit::log(\App\Support\AdminAccess::actorId($request), 'admin_security.staff_session_deleted', 'login_session', (string) $id, [], ['userId' => (string) $target->id]);
        }

        return response()->json(['status' => true]);
    }

    // ---- Referral history ----
    public function referralHistory(): JsonResponse
    {
        $rows = ReferralHistory::orderByDesc('id')->limit(200)->get()->map(function ($r) {
            $referred = User::find($r->referred_user_id);
            $referrer = User::find($r->referrer_id);

            return [
                'id' => (string) $r->id,
                'username' => $referred?->username,
                'referredBy' => $referrer?->username,
                'amount' => (float) $r->commission_amount,
                'depositAmount' => (float) $r->deposit_amount,
                'status' => $r->status,
                'createdAt' => optional($r->created_at)->toIso8601String(),
            ];
        });

        return response()->json(['status' => true, 'data' => ['results' => $rows]]);
    }

    public function referralHistoryStats(): JsonResponse
    {
        return response()->json(['status' => true, 'data' => [
            'totalReferrals' => ReferralHistory::count(),
            'totalCommission' => (float) ReferralHistory::sum('commission_amount'),
        ]]);
    }

    // ---- Settings (stored on the global AppSettings row) ----
    public function referralSettingsDetails(): JsonResponse
    {
        // Module 10: the commission rate now lives in the Settings Hub (`referral.commission_rate`); legacy shape kept.
        return response()->json(['status' => true, 'data' => [
            'referralSettings' => ['commissionRate' => (float) \App\Support\Settings::get('referral.commission_rate', 10)],
        ]]);
    }

    public function referralSettingsUpdate(Request $request): JsonResponse
    {
        if ($deny = \App\Support\AdminAccess::deny($request, 'referral.manage')) {
            return $deny;
        }
        $rate = (float) $request->input('commissionRate', 10);
        try {
            \App\Support\Settings::update('referral', ['commission_rate' => $rate], (string) ($request->input('reason') ?: 'Commission rate changed (legacy referral settings page)'),
                \App\Support\AdminAccess::actorId($request), 'referral.settings_updated');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['status' => false, 'message' => 'Commission rate must be between 0 and 100'], 422);
        }
        $this->setKey('referralSettings', ['commissionRate' => $rate]);

        return response()->json(['status' => true, 'data' => ['referralSettings' => ['commissionRate' => (float) \App\Support\Settings::get('referral.commission_rate', 10)]]]);
    }

    public function transferSettingsDetails(): JsonResponse
    {
        // Module 06: single source of truth = Settings Hub `wallet.transfer_*` (this page is a shortcut to it).
        return response()->json(['status' => true, 'data' => ['transferSettings' => \App\Support\M06\Ops::transferSettings()]]);
    }

    public function transferSettingsUpdate(Request $request): JsonResponse
    {
        // Module 06: writes through the Settings Hub (validated, versioned, audited).
        $values = [];
        foreach (['enabled' => 'transfers_enabled', 'feePercent' => 'transfer_fee_percent', 'minAmount' => 'transfer_min_bac', 'maxAmount' => 'transfer_max_bac'] as $in => $key) {
            if ($request->has($in)) {
                $values[$key] = $in === 'enabled' ? filter_var($request->input($in), FILTER_VALIDATE_BOOLEAN) : (float) $request->input($in);
            }
        }
        try {
            if ($values) {
                \App\Support\Settings::update('wallet', $values, (string) ($request->input('reason') ?: 'Updated from the Transfer settings page'), (int) $request->attributes->get('userId'));
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['status' => false, 'message' => 'Invalid transfer settings', 'errors' => $e->errors()], 422);
        }

        return response()->json(['status' => true, 'data' => ['transferSettings' => \App\Support\M06\Ops::transferSettings()]]);
    }

    public function premiumDetails(): JsonResponse
    {
        return response()->json(['status' => true, 'data' => [
            'premium' => AppSettings::get('premium', ['premiumDuration' => 30, 'premiumPrice' => 0]),
        ]]);
    }

    public function premiumUpdate(Request $request): JsonResponse
    {
        $this->setKey('premium', [
            'premiumDuration' => (int) $request->input('premiumDuration', 30),
            'premiumPrice' => (float) $request->input('premiumPrice', 0),
        ]);

        return response()->json(['status' => true, 'data' => ['premium' => AppSettings::get('premium')]]);
    }

    public function availableParents(): JsonResponse
    {
        return $this->roleList();
    }

    public function availableChildren(): JsonResponse
    {
        return $this->roleList();
    }

    private function roleList(): JsonResponse
    {
        $rows = Role::orderBy('level')->get()->map(fn ($r) => [
            'id' => (string) $r->id,
            '_id' => (string) $r->id,
            'name' => $r->name,
            'type' => $r->type,
            'level' => (int) ($r->level ?? 0),
        ]);

        return response()->json(['status' => true, 'data' => $rows]);
    }

    private function setKey(string $key, $value): void
    {
        $settings = AppSettings::global();
        $data = $settings->data ?? [];
        data_set($data, $key, $value);
        $settings->data = $data;
        $settings->save();
    }
}
