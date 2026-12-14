<?php

namespace App\Support\M06;

use App\Models\ShopItem;
use App\Models\User;
use App\Models\WalletCurrency;
use App\Models\WalletRateSnapshot;

/** Module 06 — BAC bundles (existing `shop_items`, extended with bonus / window / per-user limit). */
class Packages
{
    public static function serialize(ShopItem $p, ?User $user, ?WalletRateSnapshot $rate = null, ?WalletCurrency $cur = null, bool $admin = false): array
    {
        $amount = (float) $p->amount;
        $discount = max(0, min(100, (float) $p->discount_percent));
        $bonus = (float) ($p->bonus_bac ?? 0);
        $out = [
            'id' => (string) $p->id,
            '_id' => (string) $p->id,
            'title' => $p->title ?: number_format($amount).' BAC',
            'amount' => $amount,
            'bonusBac' => $bonus,
            'totalBac' => Money::r($amount + $bonus),
            'discountPercent' => $discount,
            'badge' => $p->badge,
            'image' => $p->image ?: '',
            'price' => (float) $p->price,
            'originalPrice' => $p->original_price !== null ? (float) $p->original_price : null,
            'paymentOptions' => $p->payment_options ?: [],
            'activeFrom' => $p->active_from?->toIso8601String(),
            'activeUntil' => $p->active_until?->toIso8601String(),
            'perUserLimit' => (int) $p->per_user_limit,
            'available' => Quote::packageAvailable($p),
        ];
        if ($user && (int) $p->per_user_limit > 0) {
            $used = Quote::packageUses($p, (int) $user->id);
            $out['usedByMe'] = $used;
            $out['remainingForMe'] = max(0, (int) $p->per_user_limit - $used);
        }
        if ($rate && (float) $rate->bac_per_unit > 0) {
            $bpu = (float) $rate->bac_per_unit;
            $out['quote'] = [
                'currency' => $rate->currency_code,
                'payAmount' => Rates::roundFiat($amount * (1 - $discount / 100) / $bpu, $cur),
                'listAmount' => Rates::roundFiat($amount / $bpu, $cur),
            ];
        }
        if ($admin) {
            $out += [
                'isActive' => (bool) $p->is_active,
                'status' => $p->status ?: 'available',
                'symbol' => $p->symbol ?: 'BAC',
                'sortOrder' => (int) $p->sort_order,
                'isDemo' => (bool) $p->is_demo,
                'updatedAt' => $p->updated_at?->toIso8601String(),
            ];
        }

        return $out;
    }
}
