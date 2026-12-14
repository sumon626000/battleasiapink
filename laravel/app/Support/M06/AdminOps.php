<?php

namespace App\Support\M06;

use App\Models\BalanceHistory;
use App\Models\DepositHistory;
use App\Models\User;
use App\Models\UserTransferHistory;
use App\Models\WalletHold;
use App\Models\WithdrawalHistory;
use App\Support\Audit;
use App\Support\Ledger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Module 06 — admin money state machine. The legacy admin endpoints (`/api/v4/payments/...`) delegate here.
 * Every transition: DB transaction + row lock on the record (and user), status precondition (so a repeated
 * approve/complete/reject is a 409, never a second credit), ledger idempotency keys, audit row, wallet.* event.
 *
 * Deposit:    pending -> completed (credit coin + bonus) | rejected (coupon released). rejected -> completed allowed
 *             (correction; coupon bonus is not re-granted).
 * Withdrawal: on_hold -> pending (hold released) | rejected (refund) ; pending -> processing -> completed ;
 *             pending|processing|on_hold -> rejected (refund).
 * Transfer:   on_hold -> completed (credit recipient) | rejected (refund sender).
 * Demo rows (is_demo) never move money.
 */
class AdminOps
{
    private static function json(mixed $out, callable $ok): JsonResponse
    {
        if (is_string($out)) {
            [$status, $msg] = match ($out) {
                'notfound' => [404, 'Not found'],
                'nouser' => [404, 'User not found'],
                'already' => [409, 'Already completed'],
                'done' => [409, 'Already finalized'],
                'state' => [409, 'This record is not in a state that allows this action'],
                'demo' => [409, 'Demo record — money actions are disabled'],
                default => [400, $out],
            };

            return response()->json(['status' => false, 'message' => $msg], $status);
        }

        return response()->json(['status' => true, 'data' => $ok($out)]);
    }

    private static function actor(Request $r): int
    {
        return (int) $r->attributes->get('userId');
    }

    // ---------------------------------------------------------------- deposits

    public static function approveDeposit(Request $request, string $id): JsonResponse
    {
        $adminId = self::actor($request);
        $out = DB::transaction(function () use ($id, $adminId, $request) {
            $dep = DepositHistory::whereKey($id)->lockForUpdate()->first();
            if (! $dep) {
                return 'notfound';
            }
            if ($dep->status === 'completed') {
                return 'already';
            }
            if ($dep->is_demo) {
                return 'demo';
            }
            if (! in_array($dep->status, ['pending', 'rejected'], true)) {
                return 'state';
            }
            $user = User::whereKey($dep->user_id)->lockForUpdate()->first();
            if (! $user) {
                return 'nouser';
            }
            $wasRejected = $dep->status === 'rejected';
            $bonus = (float) ($dep->bonus_coins ?? 0);
            if ($wasRejected && $dep->coupon_code) {
                $bonus = max(0, $bonus - (float) ($dep->fee_snapshot['couponBonusBac'] ?? $dep->coupon_value ?? 0));
            }
            $credit = Money::r((float) $dep->coin_amount + $bonus);
            $before = (float) $user->balance;
            $user->balance = Money::r($before + $credit);
            $user->save();

            $dep->status = 'completed';
            $dep->processed_at = now();
            $dep->processed_by = $adminId;
            $dep->save();

            Ledger::transfer('platform:deposits', Ledger::userWallet($user->id), $credit, (int) $user->id, 'deposit', (string) $dep->id, 'deposit-approve-'.$dep->id);
            BalanceHistory::create([
                'user_id' => $user->id, 'amount' => $credit, 'type' => 'deposit',
                'balance_before' => $before, 'balance_after' => $user->balance,
                'performed_by' => $adminId, 'detail' => ['depositId' => (string) $dep->id, 'reference' => Money::ref('deposit', $dep->id),
                    'coin' => (float) $dep->coin_amount, 'bonus' => $bonus],
            ]);
            if (! $wasRejected) {
                Promo::consume($dep);
            }
            Audit::log($adminId, 'wallet.deposit_approved', 'deposit', (string) $dep->id, ['status' => $wasRejected ? 'rejected' : 'pending'],
                ['status' => 'completed', 'credit' => $credit], (string) $request->input('reason', '') ?: null, ['userId' => (int) $user->id]);
            WalletEvents::emit('wallet.deposit_credited', (int) $user->id, [
                'amount' => Money::bac($credit), 'bonus' => Money::bac($bonus), 'reference' => Money::ref('deposit', $dep->id),
                'balance' => Money::bac($user->balance),
            ], 'deposit:'.$dep->id.':credited', 'deposit', $dep->id);

            return $dep;
        });
        if ($out instanceof DepositHistory) {
            // Module 10: single-level deposit commission for the direct inviter (idempotent per deposit, never throws)
            \App\Support\M10\Referral::hookDeposit((int) $out->user_id, (float) $out->coin_amount, (string) $out->id, 'manual');
        }

        return self::json($out, fn ($d) => Present::deposit($d, true));
    }

    public static function rejectDeposit(Request $request, string $id): JsonResponse
    {
        $adminId = self::actor($request);
        $reason = mb_substr(trim((string) $request->input('reason', '')), 0, 250);
        $out = DB::transaction(function () use ($id, $adminId, $reason) {
            $dep = DepositHistory::whereKey($id)->lockForUpdate()->first();
            if (! $dep) {
                return 'notfound';
            }
            if ($dep->status === 'completed') {
                return 'already';
            }
            if ($dep->status === 'rejected') {
                return 'done';
            }
            $dep->status = 'rejected';
            $dep->rejection_reason = $reason;
            $dep->processed_at = now();
            $dep->processed_by = $adminId;
            $dep->save();
            Promo::release($dep);
            Audit::log($adminId, 'wallet.deposit_rejected', 'deposit', (string) $dep->id, ['status' => 'pending'], ['status' => 'rejected'], $reason ?: null, ['userId' => (int) $dep->user_id]);
            if (! $dep->is_demo) {
                WalletEvents::emit('wallet.deposit_rejected', (int) $dep->user_id, [
                    'amount' => Money::bac($dep->coin_amount), 'reference' => Money::ref('deposit', $dep->id), 'reason' => $reason ?: 'Payment could not be verified',
                ], 'deposit:'.$dep->id.':rejected', 'deposit', $dep->id);
            }

            return $dep;
        });

        return self::json($out, fn ($d) => Present::deposit($d, true));
    }

    // ---------------------------------------------------------------- withdrawals

    public static function processWithdrawal(Request $request, string $id): JsonResponse
    {
        $adminId = self::actor($request);
        $out = DB::transaction(function () use ($id, $adminId) {
            $w = WithdrawalHistory::whereKey($id)->lockForUpdate()->first();
            if (! $w) {
                return 'notfound';
            }
            if ($w->status === 'on_hold') {
                return 'Review the security hold first (Wallet → Holds)';
            }
            if ($w->status === 'pending') { // legacy: other states are a no-op 200
                $w->status = 'processing';
                $w->processed_at = now();
                $w->processed_by = $adminId;
                $w->save();
                Audit::log($adminId, 'wallet.withdrawal_processing', 'withdrawal', (string) $w->id, ['status' => 'pending'], ['status' => 'processing']);
                if (! $w->is_demo) {
                    WalletEvents::emit('wallet.withdrawal_processing', (int) $w->user_id, ['amount' => Money::bac($w->coin_amount), 'reference' => Money::ref('withdrawal', $w->id)],
                        'withdrawal:'.$w->id.':processing', 'withdrawal', $w->id);
                }
            }

            return $w;
        });

        return self::json($out, fn ($w) => Present::withdrawal($w, true));
    }

    public static function completeWithdrawal(Request $request, string $id): JsonResponse
    {
        $adminId = self::actor($request);
        $hash = mb_substr(trim((string) $request->input('transaction_hash', '')), 0, 190);
        $out = DB::transaction(function () use ($id, $adminId, $hash) {
            $w = WithdrawalHistory::whereKey($id)->lockForUpdate()->first();
            if (! $w) {
                return 'notfound';
            }
            if ($w->status === 'on_hold') {
                return 'Review the security hold first (Wallet → Holds)';
            }
            if (in_array($w->status, ['pending', 'processing'], true)) {
                if ($w->is_demo) {
                    return 'demo';
                }
                // Funds were held (debited) at request time; completing moves the reserve out: net to payouts, fee to fees.
                $fee = Money::r(min((float) ($w->fee_bac ?? 0), (float) $w->coin_amount));
                $net = Money::r((float) $w->coin_amount - $fee);
                Ledger::transfer('platform:reserve', 'platform:payouts', $net, (int) $w->user_id, 'withdraw', (string) $w->id, 'withdraw-complete-'.$w->id);
                if ($fee > 0) {
                    Ledger::transfer('platform:reserve', 'platform:fees', $fee, (int) $w->user_id, 'withdraw_fee', (string) $w->id, 'withdraw-fee-'.$w->id);
                }
                $prev = $w->status;
                $w->status = 'completed';
                $w->transaction_hash = $hash !== '' ? $hash : $w->transaction_hash;
                $w->processed_at = now();
                $w->processed_by = $adminId;
                $w->save();
                Audit::log($adminId, 'wallet.withdrawal_completed', 'withdrawal', (string) $w->id, ['status' => $prev], ['status' => 'completed', 'txid' => $w->transaction_hash, 'net' => $net, 'fee' => $fee]);
                WalletEvents::emit('wallet.withdrawal_successful', (int) $w->user_id, ['amount' => Money::bac($w->coin_amount), 'reference' => Money::ref('withdrawal', $w->id),
                    'txid' => (string) ($w->transaction_hash ?: '—')], 'withdrawal:'.$w->id.':successful', 'withdrawal', $w->id);
            }

            return $w;
        });

        return self::json($out, fn ($w) => Present::withdrawal($w, true));
    }

    /** Refund a reserved withdrawal (caller holds the row lock). */
    private static function refundWithdrawal(WithdrawalHistory $w, int $adminId, string $reason, string $ledgerType): void
    {
        $user = User::whereKey($w->user_id)->lockForUpdate()->first();
        if ($user) {
            $before = (float) $user->balance;
            $user->balance = Money::r($before + (float) $w->coin_amount);
            $user->save();
            Ledger::transfer('platform:reserve', Ledger::userWallet($user->id), (float) $w->coin_amount, (int) $user->id, $ledgerType, (string) $w->id, 'withdraw-reject-'.$w->id);
            BalanceHistory::create([
                'user_id' => $user->id, 'amount' => (float) $w->coin_amount, 'type' => 'refund',
                'balance_before' => $before, 'balance_after' => $user->balance,
                'performed_by' => $adminId, 'detail' => ['withdrawalId' => (string) $w->id, 'reason' => 'withdrawal_rejected_refund', 'reference' => Money::ref('withdrawal', $w->id)],
            ]);
        }
        $w->status = 'rejected';
        $w->rejection_reason = $reason;
        $w->processed_at = now();
        $w->processed_by = $adminId;
        $w->save();
        WalletEvents::emit('wallet.withdrawal_rejected', (int) $w->user_id, ['amount' => Money::bac($w->coin_amount), 'reference' => Money::ref('withdrawal', $w->id),
            'reason' => $reason ?: 'Not specified'], 'withdrawal:'.$w->id.':rejected', 'withdrawal', $w->id);
    }

    public static function rejectWithdrawal(Request $request, string $id): JsonResponse
    {
        $adminId = self::actor($request);
        $reason = mb_substr(trim((string) $request->input('reason', '')), 0, 250);
        $out = DB::transaction(function () use ($id, $adminId, $reason) {
            $w = WithdrawalHistory::whereKey($id)->lockForUpdate()->first();
            if (! $w) {
                return 'notfound';
            }
            if (in_array($w->status, ['completed', 'rejected'], true)) {
                return 'done';
            }
            if ($w->is_demo) {
                return 'demo';
            }
            $prev = $w->status;
            self::refundWithdrawal($w, $adminId, $reason, 'withdraw_refund');
            if ($w->hold_id) {
                WalletHold::whereKey($w->hold_id)->where('status', 'on_hold')->update(['status' => 'rejected', 'reviewed_by' => $adminId,
                    'reviewed_at' => now(), 'review_note' => $reason ?: 'Withdrawal rejected', 'updated_at' => now()]);
            }
            Audit::log($adminId, 'wallet.withdrawal_rejected', 'withdrawal', (string) $w->id, ['status' => $prev], ['status' => 'rejected', 'refund' => (float) $w->coin_amount], $reason ?: null);

            return $w;
        });

        return self::json($out, fn ($w) => Present::withdrawal($w, true));
    }

    // ---------------------------------------------------------------- holds

    /** POST /api/v3/wallet/holds/{id}/release|reject  {reason} */
    public static function reviewHold(Request $request, string $id, bool $release): JsonResponse
    {
        $adminId = self::actor($request);
        $reason = trim((string) $request->input('reason', ''));
        if (mb_strlen($reason) < 3) {
            return response()->json(['status' => false, 'message' => 'A reason is required', 'errors' => ['reason' => 'A reason is required']], 422);
        }
        $reason = mb_substr($reason, 0, 250);
        $out = DB::transaction(function () use ($id, $adminId, $reason, $release) {
            $h = WalletHold::whereKey($id)->lockForUpdate()->first();
            if (! $h) {
                return 'notfound';
            }
            if ($h->status !== 'on_hold') {
                return 'done';
            }
            $vars = ['amount' => Money::bac($h->amount), 'reference' => Money::ref($h->subject_type, $h->subject_id), 'kind' => $h->subject_type];

            if ($h->subject_type === 'withdrawal') {
                $w = WithdrawalHistory::whereKey($h->subject_id)->lockForUpdate()->first();
                if (! $w || $w->status !== 'on_hold') {
                    return 'state';
                }
                if ($release) {
                    $w->status = 'pending'; // joins the normal payout queue; money stays reserved
                    $w->save();
                } elseif ($h->is_demo) {
                    $w->status = 'rejected';
                    $w->rejection_reason = $reason;
                    $w->save();
                } else {
                    self::refundWithdrawal($w, $adminId, $reason, 'withdraw_hold_refund');
                }
            } else {
                $t = UserTransferHistory::whereKey($h->subject_id)->lockForUpdate()->first();
                if (! $t || $t->status !== 'on_hold') {
                    return 'state';
                }
                if ($h->is_demo) {
                    $t->status = $release ? 'completed' : 'rejected';
                    $t->save();
                } else {
                    $ids = [(int) $t->sender_id, (int) $t->recipient_id];
                    sort($ids);
                    $users = User::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                    $s = $users[(int) $t->sender_id] ?? null;
                    $r = $users[(int) $t->recipient_id] ?? null;
                    if (! $s) {
                        return 'nouser';
                    }
                    if ($release && $r) {
                        $t->status = 'completed';
                        $t->save();
                        Ops::settleTransfer($t, $s, $r, true);
                    } else {
                        $before = (float) $s->balance;
                        $s->balance = Money::r($before + (float) $t->total_debited);
                        $s->save();
                        Ledger::transfer('platform:hold', Ledger::userWallet($s->id), (float) $t->total_debited, (int) $s->id, 'transfer_refund', (string) $t->id, 'xfer-refund-'.$t->id);
                        BalanceHistory::create([
                            'user_id' => $s->id, 'amount' => (float) $t->total_debited, 'type' => 'refund',
                            'balance_before' => $before, 'balance_after' => $s->balance, 'performed_by' => $adminId,
                            'detail' => ['transferId' => (string) $t->id, 'reason' => 'transfer_rejected_refund', 'reference' => Money::ref('transfer', $t->id)],
                        ]);
                        $t->status = 'rejected';
                        $t->save();
                        WalletEvents::emit('wallet.refund', (int) $s->id, $vars + ['amount' => Money::bac($t->total_debited), 'reason' => $reason, 'balance' => Money::bac($s->balance)],
                            'transfer:'.$t->id.':refund', 'transfer', $t->id);
                    }
                }
            }

            $h->status = $release ? 'released' : 'rejected';
            $h->reviewed_by = $adminId;
            $h->reviewed_at = now();
            $h->review_note = $reason;
            $h->save();
            Audit::log($adminId, $release ? 'wallet.hold_released' : 'wallet.hold_rejected', 'wallet_hold', (string) $h->id,
                ['status' => 'on_hold'], ['status' => $h->status, 'subject' => $h->subject_type.':'.$h->subject_id], $reason, ['userId' => (int) $h->user_id, 'demo' => (bool) $h->is_demo]);
            if ($release && ! $h->is_demo) {
                WalletEvents::emit('wallet.hold_released', (int) $h->user_id, $vars, 'hold:'.$h->id.':released', $h->subject_type, $h->subject_id);
            }

            return $h;
        });

        return self::json($out, fn ($h) => Holds::serialize($h, true));
    }
}
