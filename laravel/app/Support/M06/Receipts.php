<?php

namespace App\Support\M06;

use App\Models\BalanceHistory;
use App\Models\DepositHistory;
use App\Models\ShopOrder;
use App\Models\User;
use App\Models\UserTransferHistory;
use App\Models\WithdrawalHistory;
use App\Support\Settings;

/**
 * Module 06 — digital receipts. Structured data (the web renders a printable page; print-to-PDF from the browser).
 * Times are formatted in the VIEWER's timezone (Module 16 `users.timezone`, else core.default_timezone) and the ISO
 * value is included too. $viewer null = admin (sees any receipt; formatted in the owner's timezone).
 */
class Receipts
{
    public static function build(string $kind, string $id, ?User $viewer, bool $admin = false): ?array
    {
        $kind = strtolower($kind);
        if ($kind === 'market') { // Module 11 — gaming shop order receipt (same document shape)
            return \App\Support\M11\MarketReceipts::build($id, $viewer, $admin);
        }
        $row = match ($kind) {
            'deposit' => DepositHistory::find($id),
            'withdrawal' => WithdrawalHistory::find($id),
            'transfer' => UserTransferHistory::find($id),
            'order' => ShopOrder::find($id),
            'balance', 'game', 'reward' => BalanceHistory::find($id),
            default => null,
        };
        if (! $row) {
            return null;
        }
        $ownerId = $kind === 'transfer' ? (int) $row->sender_id : (int) $row->user_id;
        if (! $admin) {
            $vid = (int) $viewer?->id;
            $allowed = $kind === 'transfer' ? in_array($vid, [(int) $row->sender_id, (int) $row->recipient_id], true) : $vid === $ownerId;
            if (! $allowed) {
                return null;
            }
        }
        $tzUser = $admin ? User::find($ownerId) : $viewer;
        $owner = User::find($ownerId);
        $when = fn ($t) => $t ? ['iso' => $t->toIso8601String(), 'local' => Money::when($t, $tzUser)] : null;
        $lines = [];
        $line = function (string $label, $value, string $type = 'text') use (&$lines) {
            if ($value !== null && $value !== '') {
                $lines[] = ['label' => $label, 'value' => $value, 'type' => $type];
            }
        };

        $out = [
            'kind' => $kind === 'game' || $kind === 'reward' ? 'balance' : $kind,
            'id' => (string) $row->id,
            'reference' => Money::ref($kind === 'game' || $kind === 'reward' ? 'balance' : $kind, $row->id),
            'status' => $row->status ?? 'completed',
            'createdAt' => $when($row->created_at),
            'processedAt' => $when($row->processed_at ?? null),
            'timezone' => Money::tz($tzUser),
            'locale' => Money::locale($tzUser),
            'account' => $owner ? ['username' => $owner->username, 'accountNumber' => $owner->account_number] : null,
            'footer' => (string) Settings::get('wallet.receipt_footer', ''),
            'issuedAt' => $when(now()),
        ];

        if ($row instanceof DepositHistory) {
            $p = Present::deposit($row);
            $out += ['title' => 'Deposit receipt', 'amountBac' => $p['creditBac'], 'txid' => $row->transaction_id];
            $line('Channel', $p['channelName']);
            $line('Network', $row->fee_snapshot['network'] ?? null);
            $line('Coins', (float) $row->coin_amount, 'bac');
            $line('Bonus', (float) $row->bonus_coins > 0 ? (float) $row->bonus_coins : null, 'bac');
            $line('Coupon', $row->coupon_code);
            $line('Fee', (float) $row->fee_bac > 0 ? (float) $row->fee_bac : null, 'bac');
            $line('Total credited', $p['creditBac'], 'bac');
            $line('Amount paid', $row->payment_amount !== null ? number_format((float) $row->payment_amount, (int) ($row->rate_snapshot['decimals'] ?? 2)).' '.$row->payment_currency : null);
            $line('Exchange rate', $row->rate_snapshot ? '1 '.$row->rate_snapshot['currency'].' = '.rtrim(rtrim(number_format((float) $row->rate_snapshot['bacPerUnit'], 6), '0'), '.').' BAC' : null);
            $line('Rate effective', $row->rate_snapshot['effectiveAt'] ?? null, 'time');
            $line('From', $row->from_address);
            $line('Paid to', $row->to_wallet_address);
            $line('Transaction ID', $row->transaction_id, 'txid');
            $line('Reason', $row->status === 'rejected' ? $row->rejection_reason : null);
        } elseif ($row instanceof WithdrawalHistory) {
            $p = Present::withdrawal($row);
            $out += ['title' => 'Withdrawal receipt', 'amountBac' => -1 * (float) $row->coin_amount, 'txid' => $row->transaction_hash];
            $line('Channel', $p['channelName']);
            $line('Network', $row->fee_snapshot['network'] ?? null);
            $line('Amount', (float) $row->coin_amount, 'bac');
            $line('Fee', (float) $row->fee_bac > 0 ? (float) $row->fee_bac : null, 'bac');
            $line('Net', $p['netBac'], 'bac');
            $line('Payout', $row->currency_amount !== null ? number_format((float) $row->currency_amount, (int) ($row->rate_snapshot['decimals'] ?? 2)).' '.$row->currency_type : null);
            $line('Exchange rate', $row->rate_snapshot ? '1 '.$row->rate_snapshot['currency'].' = '.rtrim(rtrim(number_format((float) $row->rate_snapshot['bacPerUnit'], 6), '0'), '.').' BAC' : null);
            $line('Pay to', $row->wallet_address);
            $line('Payout transaction ID', $row->transaction_hash, 'txid');
            $line('Security hold', $p['hold'] ? ucfirst(str_replace('_', ' ', $p['hold']['status'])) : null);
            $line('Reason', $row->status === 'rejected' ? ($row->rejection_reason === 'cancelled_by_user' ? 'Cancelled by you' : $row->rejection_reason) : null);
        } elseif ($row instanceof UserTransferHistory) {
            $names = User::whereIn('id', [$row->sender_id, $row->recipient_id])->pluck('username', 'id');
            $incoming = ! $admin && $viewer && (int) $viewer->id === (int) $row->recipient_id;
            $out += ['title' => 'Transfer receipt', 'amountBac' => $incoming ? (float) $row->amount : -1 * (float) $row->total_debited, 'txid' => Money::ref('transfer', $row->id)];
            $line('From', '@'.($names[$row->sender_id] ?? '—'));
            $line('To', '@'.($names[$row->recipient_id] ?? '—'));
            $line('Amount', (float) $row->amount, 'bac');
            if (! $incoming) {
                $line('Fee', (float) $row->fee_amount, 'bac');
                $line('Total debited', (float) $row->total_debited, 'bac');
            }
            $line('Note', $row->note);
            $line('Reference', Money::ref('transfer', $row->id), 'txid');
        } elseif ($row instanceof ShopOrder) {
            $out += ['title' => 'Shop order receipt', 'amountBac' => (float) $row->amount, 'txid' => Money::ref('order', $row->id)];
            $line('Coins', (float) $row->amount, 'bac');
            $line('Price', (float) $row->price);
            $line('Payment method', $row->payment_method);
            $line('Reference', Money::ref('order', $row->id), 'txid');
        } else {
            $d = (array) ($row->detail ?? []);
            $out += ['title' => 'Wallet activity receipt', 'amountBac' => (float) $row->amount, 'txid' => Money::ref('balance', $row->id), 'status' => 'completed'];
            $line('Activity', Timeline::label((string) $row->type, (string) ($d['reason'] ?? $row->type), (string) ($d['note'] ?? '')));
            $line('Amount', (float) $row->amount, 'bac');
            $line('Balance before', (float) $row->balance_before, 'bac');
            $line('Balance after', (float) $row->balance_after, 'bac');
            $line('Match', isset($d['matchId']) ? '#'.$d['matchId'] : null);
            $line('Reference', Money::ref('balance', $row->id), 'txid');
        }
        $out['lines'] = $lines;

        return $out;
    }
}
