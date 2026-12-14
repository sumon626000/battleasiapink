<?php

namespace App\Support\M20;

use App\Http\Controllers\Api\M16\AccountController;
use App\Models\FraudHold;
use App\Models\User;
use App\Support\Audit;
use App\Support\Events;
use App\Support\M16\SecurityLog;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Module 20 — fraud case management. Every change writes an append-only fraud_case_events row and an audit row.
 *
 * Actions (all need a reason; staff decide, nothing is automatic):
 *  hold_wallet / release_wallet          fraud_holds kind=wallet  -> M06 holds every withdrawal/transfer, M03 holds claims
 *  require_verification / clear_verification  fraud_holds kind=verification (same effect + the player is asked to verify)
 *  lock_account / unlock_account         M16 lock (sessions revoked, sign-in 423) — admin password required
 *  rescore                               recompute the stored risk score
 */
class Cases
{
    public const STATUSES = ['open', 'investigating', 'actioned', 'closed', 'dismissed'];

    public const SEVERITIES = ['low', 'medium', 'high', 'critical'];

    public const ACTIONS = ['hold_wallet', 'release_wallet', 'require_verification', 'clear_verification', 'lock_account', 'unlock_account', 'rescore'];

    public static function number(int $id): string
    {
        return 'FC-'.$id;
    }

    public static function event(int $caseId, ?int $actor, string $type, ?string $body = null, ?string $action = null, array $meta = []): void
    {
        DB::table('fraud_case_events')->insert(['case_id' => $caseId, 'actor_id' => $actor, 'type' => $type, 'action' => $action,
            'body' => $body, 'meta' => $meta ? json_encode($meta) : null, 'created_at' => now()]);
    }

    /** @return array{0: ?object, 1: ?string} [case, error] */
    public static function open(int $userId, string $title, ?string $summary, string $severity, ?int $actor): array
    {
        $user = DB::table('users')->where('id', $userId)->first(['id', 'email', 'role_type']);
        if (! $user) {
            return [null, 'User not found'];
        }
        $risk = Risk::store($userId);
        $id = DB::transaction(function () use ($userId, $title, $summary, $severity, $actor, $risk, $user) {
            $id = DB::table('fraud_cases')->insertGetId([
                'user_id' => $userId, 'status' => 'open', 'severity' => $severity, 'title' => $title, 'summary' => $summary,
                'risk_score' => $risk['score'], 'risk_snapshot' => json_encode(['level' => $risk['level'], 'signals' => $risk['signals'], 'explanation' => $risk['explanation']]),
                'opened_by' => $actor, 'assigned_to' => $actor, 'is_demo' => Demo::isDemoEmail($user->email),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('fraud_cases')->where('id', $id)->update(['case_number' => self::number($id)]);
            self::event($id, $actor, 'opened', $summary, null, ['score' => $risk['score'], 'level' => $risk['level']]);

            return $id;
        });
        Audit::log($actor, 'fraud.case_opened', 'fraud_case', (string) $id, [], ['user_id' => $userId, 'severity' => $severity, 'title' => $title], $summary);
        Risk::store($userId); // open case is itself a signal

        return [DB::table('fraud_cases')->where('id', $id)->first(), null];
    }

    /**
     * Run an action. Returns [httpStatus, payload].
     *
     * @return array{0:int, 1:array<string,mixed>}
     */
    public static function act(object $case, string $action, string $reason, int $actor, Request $request): array
    {
        $uid = (int) $case->user_id;
        $u = User::find($uid);
        if (! $u) {
            return [404, ['status' => false, 'message' => 'User not found']];
        }
        $ref = $case->case_number ?: self::number((int) $case->id);
        $notify = (bool) Settings::get('fraud.notify_user_on_hold', true) && ! Demo::isDemoEmail($u->email);
        $result = [];

        switch ($action) {
            case 'hold_wallet':
            case 'require_verification':
                $kind = $action === 'hold_wallet' ? 'wallet' : 'verification';
                $created = DB::transaction(function () use ($uid, $kind, $ref, $reason, $actor) {
                    DB::table('users')->where('id', $uid)->lockForUpdate()->first(['id']);
                    if (FraudHold::where('user_id', $uid)->where('kind', $kind)->where('status', 'open')->exists()) {
                        return null;
                    }

                    return FraudHold::create(['user_id' => $uid, 'kind' => $kind, 'status' => 'open', 'created_by' => $actor,
                        'reason' => mb_substr($ref.': '.$reason, 0, 250)]);
                });
                if (! $created) {
                    return [409, ['status' => false, 'message' => $kind === 'wallet' ? 'Wallet is already on hold' : 'Verification is already required']];
                }
                $result = ['holdId' => (string) $created->id];
                if ($notify) {
                    self::emit($kind === 'wallet' ? 'fraud.wallet_hold' : 'fraud.verification_required', $uid, $ref, "fraud:{$ref}:{$kind}:{$created->id}");
                }
                break;

            case 'release_wallet':
            case 'clear_verification':
                $kind = $action === 'release_wallet' ? 'wallet' : 'verification';
                $n = FraudHold::where('user_id', $uid)->where('kind', $kind)->where('status', 'open')->update(['status' => 'released', 'updated_at' => now()]);
                if (! $n) {
                    return [409, ['status' => false, 'message' => $kind === 'wallet' ? 'No wallet hold to release' : 'No verification requirement to clear']];
                }
                $result = ['released' => $n];
                if ($notify && ! FraudHold::where('user_id', $uid)->whereIn('kind', ['wallet', 'verification'])->where('status', 'open')->exists()) {
                    self::emit('fraud.review_cleared', $uid, $ref, "fraud:{$ref}:cleared:".now()->timestamp);
                }
                break;

            case 'lock_account':
                if ($u->locked_at) {
                    return [409, ['status' => false, 'message' => 'Account is already locked']];
                }
                AccountController::lockUser($u, $ref.': '.$reason, $actor);
                break;

            case 'unlock_account':
                if (! $u->locked_at) {
                    return [409, ['status' => false, 'message' => 'Account is not locked']];
                }
                DB::table('users')->where('id', $uid)->update(['locked_at' => null, 'locked_reason' => null]);
                SecurityLog::event($uid, 'account_unlocked', 'warning', ['by' => 'staff', 'case' => $ref], $request);
                Audit::log($actor, 'account.unlocked', 'user', (string) $uid, ['locked' => true], ['locked' => false], $ref.': '.$reason);
                self::emit('account.recovered', $uid, $ref, null, ['time' => now()->toDayDateTimeString().' UTC']);
                break;

            case 'rescore':
                break;

            default:
                return [422, ['status' => false, 'message' => 'Unknown action', 'errors' => ['action' => 'One of '.implode(', ', self::ACTIONS)]]];
        }

        $risk = Risk::store($uid);
        $result['score'] = $risk['score'];
        $result['level'] = $risk['level'];
        $before = ['status' => $case->status];
        $newStatus = in_array($action, ['hold_wallet', 'require_verification', 'lock_account'], true) && in_array($case->status, ['open', 'investigating'], true)
            ? 'actioned' : $case->status;
        DB::table('fraud_cases')->where('id', $case->id)->update(['status' => $newStatus, 'risk_score' => $risk['score'], 'updated_at' => now()]);
        self::event((int) $case->id, $actor, 'action', $reason, $action, $result);
        Audit::log($actor, 'fraud.'.$action, 'fraud_case', (string) $case->id, $before, ['status' => $newStatus, 'user_id' => $uid] + $result, $reason);

        return [200, ['status' => true, 'message' => self::doneMessage($action), 'data' => $result]];
    }

    private static function doneMessage(string $a): string
    {
        return [
            'hold_wallet' => 'Wallet on hold: withdrawals, transfers and reward claims now wait for review',
            'release_wallet' => 'Wallet hold released',
            'require_verification' => 'Verification required: the player was asked to contact support',
            'clear_verification' => 'Verification requirement cleared',
            'lock_account' => 'Account locked and signed out everywhere',
            'unlock_account' => 'Account unlocked',
            'rescore' => 'Risk score recomputed',
        ][$a] ?? 'Done';
    }

    private static function emit(string $event, int $uid, string $ref, ?string $key, array $extra = []): void
    {
        try {
            Events::emit($event, $uid, array_merge(['reference' => $ref], $extra), $key);
        } catch (Throwable $e) {
            Log::warning('M20 notify failed: '.$e->getMessage());
        }
    }

    /** Current restrictions on a user (for the case header). */
    public static function restrictions(int $uid): array
    {
        $holds = FraudHold::where('user_id', $uid)->where('status', 'open')->get(['id', 'kind', 'reason', 'created_at']);
        $u = DB::table('users')->where('id', $uid)->first(['locked_at', 'locked_reason']);

        return [
            'walletHold' => $holds->firstWhere('kind', 'wallet') !== null,
            'verificationRequired' => $holds->firstWhere('kind', 'verification') !== null,
            'locked' => (bool) ($u->locked_at ?? false),
            'lockedReason' => $u->locked_reason ?? null,
            'openHolds' => $holds->map(fn ($h) => ['id' => (string) $h->id, 'kind' => $h->kind, 'reason' => $h->reason, 'createdAt' => (string) $h->created_at])->values(),
        ];
    }
}
