<?php

namespace App\Support\M06;

use App\Models\DepositHistory;
use App\Models\PaymentChannel;
use App\Models\UserTransferHistory;
use App\Models\WalletHold;
use App\Models\WithdrawalHistory;

/**
 * Module 06 — serializers. Each is a SUPERSET of the fields the legacy controllers returned (APK + web keep working);
 * Module 06 only adds keys.
 */
class Present
{
    private static array $chNames = [];

    private static function channelName(?int $id, ?string $raw): ?string
    {
        if ($id) {
            if (! array_key_exists($id, self::$chNames)) {
                self::$chNames[$id] = PaymentChannel::whereKey($id)->value('channel_name');
            }

            return self::$chNames[$id] ?: $raw;
        }

        return $raw;
    }

    public static function deposit(DepositHistory $r, bool $admin = false): array
    {
        $out = [
            'id' => (string) $r->id,
            '_id' => (string) $r->id,
            'transactionId' => $r->transaction_id,
            'coinAmount' => (float) $r->coin_amount,
            'paymentChannel' => $r->payment_channel,
            'fromAddress' => $r->from_address,
            'status' => $r->status,
            'bonusCoins' => (float) $r->bonus_coins,
            'createdAt' => $r->created_at?->toIso8601String(),
            // Module 06
            'reference' => Money::ref('deposit', $r->id),
            'channelId' => $r->channel_id ? (string) $r->channel_id : null,
            'channelName' => self::channelName($r->channel_id ? (int) $r->channel_id : null, $r->payment_channel),
            'creditBac' => Money::r((float) $r->coin_amount + (float) $r->bonus_coins),
            'feeBac' => (float) ($r->fee_bac ?? 0),
            'paymentCurrency' => $r->payment_currency,
            'paymentAmount' => $r->payment_amount !== null ? (float) $r->payment_amount : null,
            'toWalletAddress' => $r->to_wallet_address,
            'couponCode' => $r->coupon_code,
            'packageId' => $r->shop_item_id ? (string) $r->shop_item_id : null,
            'rate' => $r->rate_snapshot,
            'fee' => $r->fee_snapshot,
            'rejectionReason' => $r->rejection_reason,
            'processedAt' => $r->processed_at?->toIso8601String(),
        ];
        if ($admin) {
            $out += ['userId' => (string) $r->user_id, 'processedBy' => $r->processed_by ? (string) $r->processed_by : null,
                'clientMeta' => $r->client_meta, 'isDemo' => (bool) $r->is_demo];
        }

        return $out;
    }

    public static function withdrawal(WithdrawalHistory $r, bool $admin = false, ?WalletHold $hold = null): array
    {
        if (! $hold && $r->hold_id) {
            $hold = WalletHold::find($r->hold_id);
        }
        $out = [
            'id' => (string) $r->id,
            '_id' => (string) $r->id,
            'coinAmount' => (float) $r->coin_amount,
            'walletType' => $r->wallet_type,
            'walletAddress' => $r->wallet_address,
            'currencyType' => $r->currency_type,
            'status' => $r->status,
            'transactionHash' => $r->transaction_hash,
            'createdAt' => $r->created_at?->toIso8601String(),
            // Module 06
            'reference' => Money::ref('withdrawal', $r->id),
            'channelId' => $r->channel_id ? (string) $r->channel_id : null,
            'channelName' => self::channelName($r->channel_id ? (int) $r->channel_id : null, $r->wallet_type),
            'feeBac' => (float) ($r->fee_bac ?? 0),
            'netBac' => $r->net_bac !== null ? (float) $r->net_bac : (float) $r->coin_amount,
            'payoutAmount' => $r->currency_amount !== null ? (float) $r->currency_amount : null,
            'rate' => $r->rate_snapshot,
            'fee' => $r->fee_snapshot,
            'rejectionReason' => $r->rejection_reason,
            'processedAt' => $r->processed_at?->toIso8601String(),
            'hold' => $hold ? Holds::serialize($hold, $admin) : null,
        ];
        if ($admin) {
            $out += ['userId' => (string) $r->user_id, 'processedBy' => $r->processed_by ? (string) $r->processed_by : null, 'isDemo' => (bool) $r->is_demo];
        }

        return $out;
    }

    public static function transfer(UserTransferHistory $r, ?string $me, array $names = []): array
    {
        $isSender = $me !== null && (string) $r->sender_id === $me;
        $sender = (string) ($names[$r->sender_id] ?? '');
        $recipient = (string) ($names[$r->recipient_id] ?? '');

        return [
            '_id' => (string) $r->id,
            'id' => (string) $r->id,
            'direction' => $isSender ? 'sent' : 'received',
            'senderId' => (string) $r->sender_id,
            'senderUsername' => $sender,
            'recipientId' => (string) $r->recipient_id,
            'recipientUsername' => $recipient,
            'counterpartyUsername' => $isSender ? $recipient : $sender,
            'amount' => (float) $r->amount,
            'feeAmount' => (float) $r->fee_amount,
            'feePercent' => (float) $r->fee_percent,
            'totalDebited' => (float) $r->total_debited,
            'note' => $r->note ?: '',
            'status' => $r->status,
            'createdAt' => $r->created_at?->toIso8601String(),
            'reference' => Money::ref('transfer', $r->id),
            'held' => $r->status === 'on_hold',
        ];
    }
}
