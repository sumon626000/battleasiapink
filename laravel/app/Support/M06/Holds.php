<?php

namespace App\Support\M06;

use App\Models\LoginSession;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Models\UserTransferHistory;
use App\Models\WalletHold;
use App\Models\WithdrawalHistory;
use App\Support\Settings;
use Illuminate\Http\Request;

/**
 * Module 06 — suspicious-transaction hold rules (all configurable in Settings Hub `wallet.hold_*`).
 * evaluate() returns the list of matched rules; an empty list means "no hold". Call inside the money transaction,
 * after the user row is locked, so velocity counts are consistent.
 */
class Holds
{
    /** @return list<array{rule:string, detail:string}> */
    public static function evaluate(User $u, string $kind, float $amount, ?Request $request): array
    {
        // Module 20: a staff fraud-case hold (fraud_holds kind wallet|verification) always holds withdrawals/transfers.
        $fraud = in_array($kind, ['withdrawal', 'transfer'], true) ? self::fraudCaseHold($u) : [];
        if (! Settings::get('wallet.holds_enabled', true)) {
            return $fraud;
        }
        $applies = (array) Settings::get('wallet.hold_applies_to', ['withdrawal', 'transfer']);
        if (! in_array($kind, $applies, true)) {
            return $fraud;
        }
        $out = $fraud;

        $threshold = (float) Settings::get('wallet.hold_amount_threshold_bac', 0);
        if ($threshold > 0 && $amount >= $threshold) {
            $out[] = ['rule' => 'amount_threshold', 'detail' => 'Amount '.Money::bac($amount).' is at least '.Money::bac($threshold)];
        }

        $vCount = (int) Settings::get('wallet.hold_velocity_count', 0);
        if ($vCount > 0) {
            $mins = max(1, (int) Settings::get('wallet.hold_velocity_minutes', 60));
            $since = now()->subMinutes($mins);
            $n = WithdrawalHistory::where('user_id', $u->id)->where('created_at', '>=', $since)->count()
                + UserTransferHistory::where('sender_id', $u->id)->where('created_at', '>=', $since)->count();
            if ($n >= $vCount) {
                $out[] = ['rule' => 'velocity', 'detail' => $n.' withdrawals/transfers in the last '.$mins.' minutes'];
            }
        }

        $devHours = (int) Settings::get('wallet.hold_new_device_hours', 0);
        $sid = $request ? (string) $request->attributes->get('sid', '') : '';
        if ($devHours > 0 && $sid !== '') {
            $s = LoginSession::where('sid', $sid)->where('user_id', $u->id)->first();
            if ($s && $s->device_hash) {
                $cut = now()->subHours($devHours);
                $first = LoginSession::where('user_id', $u->id)->where('device_hash', $s->device_hash)
                    ->min('created_at');
                $older = LoginSession::where('user_id', $u->id)->where('device_hash', '!=', $s->device_hash)
                    ->where('created_at', '<', $cut)->exists();
                if ($first && \Illuminate\Support\Carbon::parse($first)->gte($cut) && $older) {
                    $out[] = ['rule' => 'new_device', 'detail' => 'Device first seen within the last '.$devHours.' hours'];
                }
            }
        }

        $chHours = (int) Settings::get('wallet.hold_recent_change_hours', 0);
        $types = (array) Settings::get('wallet.hold_recent_change_events', []);
        if ($chHours > 0 && $types) {
            $ev = SecurityEvent::where('user_id', $u->id)->whereIn('type', $types)
                ->where('created_at', '>=', now()->subHours($chHours))->orderByDesc('id')->first();
            if ($ev) {
                $out[] = ['rule' => 'recent_security_change', 'detail' => str_replace('_', ' ', (string) $ev->type).' within the last '.$chHours.' hours'];
            }
        }

        if ($kind === 'withdrawal' && Settings::get('wallet.hold_first_withdrawal', false)) {
            $done = WithdrawalHistory::where('user_id', $u->id)->where('status', 'completed')->exists();
            if (! $done) {
                $out[] = ['rule' => 'first_withdrawal', 'detail' => 'First withdrawal on this account'];
            }
        }

        return $out;
    }

    /** Module 20 — open staff holds from the fraud center. @return list<array{rule:string, detail:string}> */
    private static function fraudCaseHold(User $u): array
    {
        try {
            $h = \App\Models\FraudHold::where('user_id', $u->id)->where('status', 'open')->whereIn('kind', ['wallet', 'verification'])->orderBy('id')->first();
        } catch (\Throwable) {
            return [];
        }

        return $h ? [['rule' => 'fraud_review', 'detail' => $h->kind === 'verification' ? 'Account verification required by staff' : 'Account under staff review']] : [];
    }

    public static function place(User $u, string $kind, int $subjectId, float $amount, array $reasons, bool $demo = false): WalletHold
    {
        return WalletHold::create([
            'user_id' => $u->id, 'subject_type' => $kind, 'subject_id' => $subjectId,
            'amount' => Money::r($amount), 'reasons' => $reasons, 'status' => 'on_hold', 'is_demo' => $demo,
        ]);
    }

    public static function serialize(WalletHold $h, bool $admin = false): array
    {
        $out = [
            'id' => (string) $h->id,
            'reference' => Money::ref('hold', $h->id),
            'kind' => $h->subject_type,
            'subjectId' => (string) $h->subject_id,
            'subjectReference' => Money::ref($h->subject_type, $h->subject_id),
            'amount' => (float) $h->amount,
            'status' => $h->status,
            'reasons' => $h->reasons ?: [],
            'reviewedAt' => $h->reviewed_at?->toIso8601String(),
            'createdAt' => $h->created_at?->toIso8601String(),
        ];
        if ($admin) {
            $out += ['userId' => (string) $h->user_id, 'reviewedBy' => $h->reviewed_by ? (string) $h->reviewed_by : null,
                'reviewNote' => $h->review_note, 'isDemo' => (bool) $h->is_demo];
        }

        return $out;
    }
}
