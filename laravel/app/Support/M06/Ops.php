<?php

namespace App\Support\M06;

use App\Models\BalanceHistory;
use App\Models\DepositHistory;
use App\Models\User;
use App\Models\UserTransferHistory;
use App\Models\WalletHold;
use App\Models\WithdrawalHistory;
use App\Support\Ledger;
use App\Support\M16\WalletPin;
use App\Support\Settings;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Module 06 — player money operations (deposit request, withdrawal, cancel, transfer). The legacy controller
 * actions delegate here so every client (web, shop, APK) gets the same rules: server-side quote (rate + fee + limits
 * snapshot), idempotency keys, DB transaction + row locks, suspicious-transaction holds, ledger + balance history,
 * and wallet.* events. Response shapes are supersets of the legacy ones.
 */
class Ops
{
    private static function fail(string $message, int $status, array $errors = [], array $extra = []): JsonResponse
    {
        return response()->json(['status' => false, 'message' => $message] + ($errors ? ['errors' => $errors] : []) + $extra, $status);
    }

    private static function idemKey(Request $r): ?string
    {
        $k = trim((string) $r->header('Idempotency-Key', ''));

        return $k !== '' ? mb_substr($k, 0, 100) : null;
    }

    private static function isUniqueViolation(QueryException $e): bool
    {
        $state = (string) ($e->errorInfo[0] ?? $e->getCode());

        return $state === '23505' || $state === '23000';
    }

    // ------------------------------------------------------------------ deposits

    public static function submitDeposit(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('authUser');
        $txn = trim((string) $request->input('transaction_id', ''));
        $coin = round((float) $request->input('coin_amount', 0), 2);
        $pkgId = $request->input('shop_item_id') ?: $request->input('package_id');
        $claimedPay = $request->input('payment_amount');
        $channelRef = (string) ($request->input('channel_id') ?: $request->input('payment_channel', ''));
        $hdrKey = self::idemKey($request);
        $idemKey = $hdrKey ?: ($txn ? 'dep:'.$txn : null);

        if (! $txn || ($coin <= 0 && ! $pkgId && ! ((float) $claimedPay > 0))) {
            return self::fail('Transaction id and amount are required', 400);
        }
        if (mb_strlen($txn) > 120) {
            return self::fail('Transaction id is too long', 422, ['transaction_id' => 'Max 120 characters']);
        }

        // replay (same key or same TxID by the same user) -> the original row; TxID of someone else -> 409
        $existing = DepositHistory::where('transaction_id', $txn)
            ->when($idemKey, fn ($q) => $q->orWhere('idempotency_key', $idemKey))->first();
        if ($existing) {
            if ((int) $existing->user_id !== (int) $user->id) {
                return self::fail('This transaction ID has already been submitted', 409);
            }

            return response()->json(['status' => true, 'message' => 'Already submitted', 'data' => Present::deposit($existing)]);
        }

        $in = ['currency' => (string) $request->input('payment_currency', $request->input('currency', '')), 'channel' => $channelRef,
            'coupon' => (string) $request->input('coupon_code', '')];
        if ($pkgId) {
            $in['packageId'] = $pkgId;
        } elseif ($coin > 0) {
            $in['bac'] = $coin;
            $in['_custom'] = true;
        } else {
            $in['amount'] = $claimedPay;
            $in['_custom'] = true;
        }
        $q = Quote::deposit($in, $user, true);
        if (! $q['ok']) {
            return self::fail((string) reset($q['errors']), 422, $q['errors'], ['quote' => Quote::public($q)]);
        }
        $ch = $q['_channel'];
        if (!$ch) {
            return self::fail('Choose an active payment method.', 422);
        }
        $dest = Channels::destination($ch);
        if (blank($dest?->wallet_address)) {
            return self::fail('Payment destination unavailable. Select another method.',422);
        }

        try {
            $row = DB::transaction(function () use ($user, $txn, $idemKey, $q, $request, $coin, $claimedPay, $ch, $dest) {
                User::whereKey($user->id)->lockForUpdate()->first(); // serialize this user's deposit requests
                $agentId = null;
                if ($request->filled('agent_code')) {
                    $code = $request->input('agent_code');
                    if (!$q['_package'] || !is_string($code) || !preg_match('/^[A-Z0-9]{12}$/iD', $code)) {
                        throw new \RuntimeException('AGENT');
                    }
                    $agentId = DB::table('bac_agents')->where('code', strtoupper($code))
                        ->whereIn('user_id',AgentAccess::eligible())->where('status', 'approved')->where('country', strtoupper((string)$user->country))
                        ->whereIn('country',DB::table('bac_agent_markets')->where('enabled',true)->select('country'))
                        ->whereExists(function ($q) {
                            $q->selectRaw('1')->from('users')->whereColumn('users.id','bac_agents.user_id')
                                ->where('users.email_verified',1)->whereNotNull('users.phone_verified_at')
                                ->whereNotNull('users.two_factor_enabled_at')->whereRaw('UPPER(users.country) = bac_agents.country');
                        })
                        ->where('user_id', '<>', $user->id)->lockForUpdate()->value('id');
                    if (!$agentId) {
                        throw new \RuntimeException('AGENT');
                    }
                }
                $maxPending = (int) Settings::get('wallet.deposit_max_pending', 0);
                if ($maxPending > 0 && DepositHistory::where('user_id', $user->id)->where('status', 'pending')->count() >= $maxPending) {
                    throw new \RuntimeException('TOO_MANY_PENDING');
                }
                $dep = DepositHistory::create([
                    'user_id' => $user->id,
                    'transaction_id' => $txn,
                    'coin_amount' => $q['grossBac'],
                    'bonus_coins' => $q['bonusBac'],
                    'payment_currency' => $q['currency'],
                    'payment_amount' => $q['payTotal'] ?? ($claimedPay !== null && $claimedPay !== '' ? round((float) $claimedPay, 2) : null),
                    'payment_channel' => (string)$ch->id,
                    'channel_id' => $ch?->id,
                    'from_address' => mb_substr((string) $request->input('from_address', ''), 0, 190) ?: null,
                    'to_wallet_address' => $dest->wallet_address,
                    'coupon_code' => $q['coupon']['code'] ?? null,
                    'coupon_kind' => $q['coupon']['source'] ?? null,
                    'coupon_value' => $q['coupon']['bonus'] ?? null,
                    'promo_code_id' => ($q['coupon']['source'] ?? '') === 'promo' ? ($q['_promo']['id'] ?? null) : null,
                    'shop_item_id' => $q['_package']?->id,
                    'fee_bac' => $q['feeBac'],
                    'rate_snapshot' => $q['rate'],
                    'fee_snapshot' => Quote::feeSnapshot($q),
                    'client_meta' => ['agentId' => $agentId, 'claimedCoin' => $coin ?: null, 'claimedPayment' => $claimedPay !== null && $claimedPay !== '' ? (float) $claimedPay : null,
                        'ua' => mb_substr((string) $request->userAgent(), 0, 160)],
                    'status' => 'pending',
                    'idempotency_key' => $idemKey,
                ]);
                if ($q['_promo'] && ! Promo::reserve($q['_promo'], $dep)) {
                    throw new \RuntimeException('COUPON');
                }
                WalletEvents::emit('wallet.deposit_pending', (int) $user->id, [
                    'amount' => Money::bac($q['grossBac']), 'reference' => Money::ref('deposit', $dep->id),
                    'channel' => $ch?->channel_name ?: (string) $dep->payment_channel,
                ], 'deposit:'.$dep->id.':pending', 'deposit', $dep->id);

                return $dep;
            });
        } catch (\RuntimeException $e) {
            return match ($e->getMessage()) {
                'AGENT' => self::fail('Agent code is invalid or unavailable for this pack and country.', 422),
                'TOO_MANY_PENDING' => self::fail('You have too many deposits waiting for review. Please wait for them to be processed.', 429),
                'COUPON' => self::fail('This coupon can no longer be used', 422, ['coupon' => 'This coupon can no longer be used']),
                default => throw $e,
            };
        } catch (QueryException $e) {
            if (! self::isUniqueViolation($e)) {
                throw $e;
            }
            $dup = DepositHistory::where('transaction_id', $txn)->when($idemKey, fn ($q2) => $q2->orWhere('idempotency_key', $idemKey))->first();
            if ($dup && (int) $dup->user_id === (int) $user->id) {
                return response()->json(['status' => true, 'message' => 'Already submitted', 'data' => Present::deposit($dup)]);
            }

            return self::fail('This transaction ID has already been submitted', 409);
        }

        return response()->json(['status' => true, 'message' => 'Deposit submitted for review', 'data' => Present::deposit($row)]);
    }

    // ------------------------------------------------------------------ withdrawals

    public static function submitWithdrawal(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('authUser');
        $coin = round((float) $request->input('coin_amount', 0), 2);
        $walletType = trim((string) $request->input('wallet_type', ''));
        $walletAddress = trim((string) $request->input('wallet_address', ''));
        $currencyType = strtoupper(trim((string) $request->input('currency_type', '')));
        $idemKey = self::idemKey($request);

        if ($coin <= 0 || ! $walletType || ! $walletAddress) {
            return self::fail('Amount, wallet type and address are required', 400);
        }
        if (mb_strlen($walletAddress) > 190) {
            return self::fail('Wallet address is too long', 422, ['wallet_address' => 'Max 190 characters']);
        }
        // Module 16: wallet PIN (only enforced when the user has set one)
        if ($pinDeny = WalletPin::guard($request, $user)) {
            return $pinDeny;
        }
        if ($idemKey) {
            $dup = WithdrawalHistory::where('idempotency_key', $idemKey)->first();
            if ($dup) {
                if ((int) $dup->user_id !== (int) $user->id) {
                    return self::fail('Duplicate request key', 409);
                }

                return response()->json(['status' => true, 'message' => 'Already submitted', 'data' => Present::withdrawal($dup)]);
            }
        }
        $fresh = User::find($user->id);
        $q = Quote::withdraw(['bac' => $coin, 'channel' => $request->input('channel_id') ?: $walletType, 'currency' => $currencyType], $fresh, true);
        if (! $q['ok']) {
            if (($q['errors']['amount'] ?? '') === 'Insufficient balance') {
                return self::fail('Insufficient balance', 400);
            }

            return self::fail((string) reset($q['errors']), 422, $q['errors'], ['quote' => Quote::public($q)]);
        }
        $ch = $q['_channel'];

        try {
            [$row, $hold] = DB::transaction(function () use ($user, $coin, $walletType, $walletAddress, $currencyType, $idemKey, $q, $ch, $request) {
                $u = User::whereKey($user->id)->lockForUpdate()->first();
                $maxOpen = (int) Settings::get('wallet.withdraw_max_open', 0);
                if ($maxOpen > 0 && WithdrawalHistory::where('user_id', $u->id)->whereIn('status', ['pending', 'processing', 'on_hold'])->count() >= $maxOpen) {
                    throw new \RuntimeException('OPEN_LIMIT');
                }
                $daily = (float) Settings::get('wallet.withdraw_daily_max_bac', 0);
                if ($daily > 0) {
                    $used = (float) WithdrawalHistory::where('user_id', $u->id)->whereIn('status', ['pending', 'processing', 'on_hold', 'completed'])
                        ->where('created_at', '>=', now()->startOfDay())->sum('coin_amount');
                    if ($used + $coin > $daily + 0.001) {
                        throw new \RuntimeException('DAILY');
                    }
                }
                if ((float) $u->balance < $coin) {
                    throw new \RuntimeException('INSUFFICIENT');
                }
                $reasons = Holds::evaluate($u, 'withdrawal', $coin, $request);
                $before = (float) $u->balance;
                $u->balance = Money::r($before - $coin);
                $u->save();

                $w = WithdrawalHistory::create([
                    'user_id' => $u->id, 'coin_amount' => $coin, 'wallet_type' => $walletType,
                    'wallet_address' => $walletAddress, 'currency_type' => $currencyType ?: ($q['currency'] ?: null),
                    'currency_amount' => $q['payoutAmount'], 'channel_id' => $ch?->id,
                    'fee_bac' => $q['feeBac'], 'net_bac' => $q['netBac'],
                    'rate_snapshot' => $q['rate'], 'fee_snapshot' => Quote::feeSnapshot($q),
                    'status' => $reasons ? 'on_hold' : 'pending', 'idempotency_key' => $idemKey,
                ]);
                $hold = null;
                if ($reasons) {
                    $hold = Holds::place($u, 'withdrawal', (int) $w->id, $coin, $reasons);
                    $w->hold_id = $hold->id;
                    $w->save();
                }

                Ledger::transfer(Ledger::userWallet($u->id), 'platform:reserve', $coin, $u->id, 'withdraw', (string) $w->id, $idemKey ?: 'withdraw-req-'.$w->id);
                BalanceHistory::create([
                    'user_id' => $u->id, 'amount' => -$coin, 'type' => 'withdraw',
                    'balance_before' => $before, 'balance_after' => $u->balance,
                    'detail' => ['withdrawalId' => (string) $w->id, 'hold' => true, 'reason' => 'withdrawal_request',
                        'reference' => Money::ref('withdrawal', $w->id), 'onHold' => (bool) $reasons],
                ]);
                $vars = ['amount' => Money::bac($coin), 'reference' => Money::ref('withdrawal', $w->id), 'channel' => $ch?->channel_name ?: $walletType];
                WalletEvents::emit('wallet.withdrawal_requested', (int) $u->id, $vars, 'withdrawal:'.$w->id.':requested', 'withdrawal', $w->id);
                if ($hold) {
                    WalletEvents::emit('wallet.hold_placed', (int) $u->id, $vars + ['kind' => 'withdrawal'], 'hold:'.$hold->id.':placed', 'withdrawal', $w->id);
                }

                return [$w, $hold];
            });
        } catch (\RuntimeException $e) {
            return match ($e->getMessage()) {
                'INSUFFICIENT' => self::fail('Insufficient balance', 400),
                'OPEN_LIMIT' => self::fail('You already have a withdrawal in progress', 409),
                'DAILY' => self::fail('Daily withdrawal limit reached', 422, ['amount' => 'Daily withdrawal limit reached']),
                default => throw $e,
            };
        } catch (QueryException $e) {
            if ($idemKey && self::isUniqueViolation($e) && ($dup = WithdrawalHistory::where('idempotency_key', $idemKey)->where('user_id', $user->id)->first())) {
                return response()->json(['status' => true, 'message' => 'Already submitted', 'data' => Present::withdrawal($dup)]);
            }
            throw $e;
        }

        return response()->json([
            'status' => true,
            'message' => $hold ? 'Withdrawal placed on hold for a security review' : 'Withdrawal requested',
            'data' => Present::withdrawal($row, false, $hold),
        ]);
    }

    public static function cancelWithdrawal(Request $request, string $id): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        try {
            $row = DB::transaction(function () use ($user, $id) {
                $w = WithdrawalHistory::where('id', $id)->where('user_id', $user->id)->lockForUpdate()->first();
                if (! $w) {
                    throw new \RuntimeException('NOT_FOUND');
                }
                if (! in_array($w->status, ['pending', 'on_hold'], true) || $w->is_demo) {
                    throw new \RuntimeException('NOT_CANCELLABLE');
                }
                $u = User::whereKey($user->id)->lockForUpdate()->first();
                $before = (float) $u->balance;
                $u->balance = Money::r($before + (float) $w->coin_amount);
                $u->save();

                $w->status = 'rejected';
                $w->rejection_reason = 'cancelled_by_user';
                $w->save();
                if ($w->hold_id) {
                    WalletHold::whereKey($w->hold_id)->where('status', 'on_hold')->update(['status' => 'cancelled', 'review_note' => 'Cancelled by the user', 'updated_at' => now()]);
                }

                Ledger::transfer('platform:reserve', Ledger::userWallet($u->id), (float) $w->coin_amount, $u->id, 'withdraw_cancel', (string) $w->id, 'withdraw-cancel-'.$w->id);
                BalanceHistory::create([
                    'user_id' => $u->id, 'amount' => (float) $w->coin_amount, 'type' => 'refund',
                    'balance_before' => $before, 'balance_after' => $u->balance,
                    'detail' => ['withdrawalId' => (string) $w->id, 'cancelled' => true, 'reason' => 'withdrawal_cancelled', 'reference' => Money::ref('withdrawal', $w->id)],
                ]);

                return [$w, (float) $u->balance];
            });
        } catch (\RuntimeException $e) {
            return match ($e->getMessage()) {
                'NOT_FOUND' => self::fail('Not found', 404),
                'NOT_CANCELLABLE' => self::fail('Cannot cancel this withdrawal', 400),
                default => throw $e,
            };
        }

        return response()->json(['status' => true, 'message' => 'Withdrawal cancelled', 'data' => Present::withdrawal($row[0]) + ['balance' => $row[1]]]);
    }

    // ------------------------------------------------------------------ transfers

    public static function transferSettings(): array
    {
        return [
            'enabled' => (bool) Settings::get('wallet.transfers_enabled', true),
            'feePercent' => (float) Settings::get('wallet.transfer_fee_percent', 0),
            'minAmount' => (float) Settings::get('wallet.transfer_min_bac', 1),
            'maxAmount' => (float) Settings::get('wallet.transfer_max_bac', 0),
            'dailyMaxAmount' => (float) Settings::get('wallet.transfer_daily_max_bac', 0),
        ];
    }

    public static function transfer(Request $request): JsonResponse
    {
        /** @var User $sender */
        $sender = $request->attributes->get('authUser');
        $amount = round((float) $request->input('amount', 0), 2);
        $note = mb_substr(trim((string) $request->input('note', '')), 0, 200);
        $recipientId = $request->input('recipientId');
        // Web + app send `recipientUsername` (Node contract); keep `username` as an alias.
        $username = trim((string) ($request->input('recipientUsername') ?? $request->input('username', '')));
        $idemKey = self::idemKey($request);
        $cfg = self::transferSettings();

        if ($amount <= 0) {
            return self::fail('Amount must be greater than zero', 400);
        }
        if (! $cfg['enabled']) {
            return self::fail('Transfers are temporarily disabled', 403);
        }
        if ($amount < $cfg['minAmount']) {
            return self::fail('Minimum transfer is '.Money::bac($cfg['minAmount']), 400);
        }
        if ($cfg['maxAmount'] > 0 && $amount > $cfg['maxAmount']) {
            return self::fail('Maximum transfer is '.Money::bac($cfg['maxAmount']), 400);
        }
        $recipient = $recipientId
            ? User::find($recipientId)
            : ($username ? User::where('username', $username)->first() : null);
        if (! $recipient) {
            return self::fail('Recipient not found', 404);
        }
        if ((string) $recipient->id === (string) $sender->id) {
            return self::fail('You cannot send coins to yourself', 400);
        }
        // Module 16: wallet PIN (only enforced when the sender has set one)
        if ($pinDeny = WalletPin::guard($request, $sender)) {
            return $pinDeny;
        }
        $scopedKey = $idemKey ? 'u'.$sender->id.':'.$idemKey : null;
        if ($scopedKey && ($dup = UserTransferHistory::where('idempotency_key', $scopedKey)->first())) {
            return self::transferReplay($dup, $sender);
        }
        $fee = Money::r($amount * $cfg['feePercent'] / 100);
        $total = Money::r($amount + $fee);

        try {
            $res = DB::transaction(function () use ($sender, $recipient, $amount, $fee, $total, $note, $scopedKey, $cfg, $request) {
                // lock both rows in id order (no deadlock between opposite transfers)
                $ids = [(int) $sender->id, (int) $recipient->id];
                sort($ids);
                $locked = User::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $s = $locked[(int) $sender->id];
                $r = $locked[(int) $recipient->id];

                if ($cfg['dailyMaxAmount'] > 0) {
                    $used = (float) UserTransferHistory::where('sender_id', $s->id)->whereIn('status', ['completed', 'on_hold'])
                        ->where('created_at', '>=', now()->startOfDay())->sum('amount');
                    if ($used + $amount > $cfg['dailyMaxAmount'] + 0.001) {
                        throw new \RuntimeException('DAILY');
                    }
                }
                if ((float) $s->balance < $total) {
                    throw new \RuntimeException('INSUFFICIENT');
                }
                $reasons = Holds::evaluate($s, 'transfer', $amount, $request);

                $sBefore = (float) $s->balance;
                $s->balance = Money::r($sBefore - $total);
                $s->save();

                $t = UserTransferHistory::create([
                    'sender_id' => $s->id, 'recipient_id' => $r->id, 'amount' => $amount,
                    'fee_amount' => $fee, 'fee_percent' => $cfg['feePercent'], 'total_debited' => $total,
                    'note' => $note ?: null, 'status' => $reasons ? 'on_hold' : 'completed', 'idempotency_key' => $scopedKey,
                ]);
                BalanceHistory::create([
                    'user_id' => $s->id, 'amount' => -$total, 'type' => 'transfer_out',
                    'balance_before' => $sBefore, 'balance_after' => $s->balance,
                    'detail' => ['to' => (string) $r->id, 'transferId' => (string) $t->id, 'fee' => $fee,
                        'reference' => Money::ref('transfer', $t->id), 'onHold' => (bool) $reasons],
                ]);

                $hold = null;
                if ($reasons) {
                    $hold = Holds::place($s, 'transfer', (int) $t->id, $amount, $reasons);
                    $t->hold_id = $hold->id;
                    $t->save();
                    Ledger::transfer(Ledger::userWallet($s->id), 'platform:hold', $total, $s->id, 'transfer_hold', (string) $t->id, 'xfer-hold-'.$t->id);
                    WalletEvents::emit('wallet.hold_placed', (int) $s->id, ['amount' => Money::bac($amount), 'reference' => Money::ref('transfer', $t->id), 'kind' => 'transfer'],
                        'hold:'.$hold->id.':placed', 'transfer', $t->id);
                } else {
                    self::settleTransfer($t, $s, $r);
                }

                return ['balance' => (float) $s->balance, 'transfer' => $t, 'hold' => $hold];
            });
        } catch (\RuntimeException $e) {
            return match ($e->getMessage()) {
                'INSUFFICIENT' => self::fail('Insufficient balance', 400),
                'DAILY' => self::fail('Daily transfer limit reached', 400),
                default => throw $e,
            };
        } catch (QueryException $e) {
            if ($scopedKey && self::isUniqueViolation($e) && ($dup = UserTransferHistory::where('idempotency_key', $scopedKey)->first())) {
                return self::transferReplay($dup, $sender);
            }
            throw $e;
        }
        $t = $res['transfer'];

        return response()->json([
            'status' => true,
            'message' => $res['hold'] ? 'Transfer placed on hold for a security review' : 'Sent',
            'data' => ['balance' => $res['balance'], 'transferId' => (string) $t->id, 'reference' => Money::ref('transfer', $t->id),
                'status' => $t->status, 'held' => (bool) $res['hold'], 'amount' => $amount, 'feeAmount' => $fee, 'totalDebited' => $total,
                'hold' => $res['hold'] ? Holds::serialize($res['hold']) : null],
        ]);
    }

    private static function transferReplay(UserTransferHistory $t, User $sender): JsonResponse
    {
        if ((int) $t->sender_id !== (int) $sender->id) {
            return self::fail('Duplicate request key', 409);
        }

        return response()->json(['status' => true, 'message' => 'Already sent', 'data' => [
            'balance' => (float) User::whereKey($sender->id)->value('balance'), 'transferId' => (string) $t->id,
            'reference' => Money::ref('transfer', $t->id), 'status' => $t->status, 'held' => $t->status === 'on_hold',
            'amount' => (float) $t->amount, 'feeAmount' => (float) $t->fee_amount, 'totalDebited' => (float) $t->total_debited, 'replayed' => true,
        ]]);
    }

    /**
     * Move the money of a (new or released) transfer to the recipient. Caller holds row locks on both users.
     * $fromHold = funds sit in platform:hold (released hold) instead of the sender wallet.
     */
    public static function settleTransfer(UserTransferHistory $t, User $s, User $r, bool $fromHold = false): void
    {
        $src = $fromHold ? 'platform:hold' : Ledger::userWallet($s->id);
        Ledger::transfer($src, Ledger::userWallet($r->id), (float) $t->amount, (int) $s->id, 'transfer', (string) $t->id, 'xfer-'.$t->id);
        if ((float) $t->fee_amount > 0) {
            Ledger::transfer($src, 'platform:fees', (float) $t->fee_amount, (int) $s->id, 'transfer_fee', (string) $t->id, 'xfer-fee-'.$t->id);
        }
        $rBefore = (float) $r->balance;
        $r->balance = Money::r($rBefore + (float) $t->amount);
        $r->save();
        BalanceHistory::create([
            'user_id' => $r->id, 'amount' => (float) $t->amount, 'type' => 'transfer_in',
            'balance_before' => $rBefore, 'balance_after' => $r->balance,
            'detail' => ['from' => (string) $s->id, 'transferId' => (string) $t->id, 'reference' => Money::ref('transfer', $t->id)],
        ]);
        $ref = Money::ref('transfer', $t->id);
        WalletEvents::emit('wallet.transfer_sent', (int) $s->id, ['amount' => Money::bac($t->amount), 'fee' => Money::bac($t->fee_amount), 'to' => (string) $r->username, 'reference' => $ref],
            'transfer:'.$t->id.':sent', 'transfer', $t->id);
        WalletEvents::emit('wallet.transfer_received', (int) $r->id, ['amount' => Money::bac($t->amount), 'from' => (string) $s->username, 'reference' => $ref],
            'transfer:'.$t->id.':received', 'transfer', $t->id);
    }
}
