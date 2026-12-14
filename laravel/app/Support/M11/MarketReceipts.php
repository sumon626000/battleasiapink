<?php

namespace App\Support\M11;

use App\Models\MarketOrder;
use App\Models\MarketOrderItem;
use App\Models\User;
use App\Support\M06\Money;
use App\Support\Settings;

/**
 * Module 11 — order invoice / refund receipt in the Module 06 receipt shape (rendered by the shop + admin receipt views).
 * Codes are never printed. Account fields are masked.
 */
final class MarketReceipts
{
    public static function build(string $id, ?User $viewer, bool $admin = false): ?array
    {
        $o = ctype_digit($id) ? MarketOrder::find((int) $id) : null;
        if (! $o || (! $admin && (int) $viewer?->id !== (int) $o->user_id)) {
            return null;
        }
        $owner = User::find($o->user_id);
        $tzUser = $admin ? $owner : $viewer;
        $when = fn ($t) => $t ? ['iso' => $t->toIso8601String(), 'local' => Money::when($t, $tzUser)] : null;
        $lines = [];
        foreach (MarketOrderItem::where('order_id', $o->id)->orderBy('id')->get() as $it) {
            $label = $it->variant_name.' × '.$it->quantity.' ('.str_replace('_', ' ', $it->status).')';
            $lines[] = ['label' => $label, 'value' => (float) $it->total_bac, 'type' => 'bac'];
            foreach (Catalog::maskFields($it->account_fields) as $f) {
                $lines[] = ['label' => '  '.$f['label'], 'value' => $f['value'], 'type' => 'text'];
            }
            if ((float) $it->refunded_bac > 0) {
                $lines[] = ['label' => '  Refunded', 'value' => (float) $it->refunded_bac, 'type' => 'bac'];
            }
        }
        $lines[] = ['label' => 'List price', 'value' => (float) $o->subtotal_bac, 'type' => 'bac'];
        if ((float) $o->discount_bac > 0) {
            $lines[] = ['label' => 'Product discounts', 'value' => (float) $o->discount_bac, 'type' => 'bac'];
        }
        $lines[] = ['label' => 'Paid', 'value' => (float) $o->total_bac, 'type' => 'bac'];
        if ((float) $o->refunded_bac > 0) {
            $lines[] = ['label' => 'Total refunded', 'value' => (float) $o->refunded_bac, 'type' => 'bac'];
        }
        $lines[] = ['label' => 'Payment', 'value' => str_replace('_', ' ', (string) $o->payment_status), 'type' => 'text'];
        if ($o->ledger_entry_id) {
            $lines[] = ['label' => 'Ledger reference', 'value' => 'L-'.$o->ledger_entry_id, 'type' => 'txid'];
        }

        return [
            'kind' => 'market', 'id' => (string) $o->id, 'reference' => $o->order_no, 'status' => $o->status,
            'title' => (float) $o->refunded_bac > 0 ? 'Gaming shop invoice & refund' : 'Gaming shop invoice',
            'amountBac' => -round((float) $o->total_bac - (float) $o->refunded_bac, 2),
            'createdAt' => $when($o->created_at), 'processedAt' => $when($o->completed_at),
            'timezone' => Money::tz($tzUser), 'locale' => Money::locale($tzUser),
            'account' => $owner ? ['username' => $owner->username, 'accountNumber' => $owner->account_number] : null,
            'footer' => (string) Settings::get('wallet.receipt_footer', ''), 'issuedAt' => $when(now()),
            'lines' => $lines,
        ];
    }
}
