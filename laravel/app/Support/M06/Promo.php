<?php

namespace App\Support\M06;

use App\Models\DepositHistory;
use App\Models\WalletPromoCode;
use App\Models\WalletPromoRedemption;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module 06 — deposit coupons. Two sources, both granting BONUS BAC (never a price cut, so "product-wise discount
 * only" stays true): admin promo codes (`wallet_promo_codes`) and personal reward coupons from Module 3
 * (`user_coupons`, scope `wallet` or `shop`, guarded with Schema::hasTable).
 */
class Promo
{
    /**
     * Validate a code for a user + gross BAC. Returns ['ok'=>true, 'source'=>'promo'|'user_coupon', 'id', 'code',
     * 'kind', 'value', 'bonus', 'label'] or ['ok'=>false, 'message'].
     */
    public static function check(string $code, ?int $userId, float $grossBac): array
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return ['ok' => false, 'message' => 'Enter a coupon code'];
        }
        $p = WalletPromoCode::whereRaw('UPPER(code) = ?', [$code])->first();
        if ($p) {
            if (! $p->enabled) {
                return ['ok' => false, 'message' => 'This code is not active'];
            }
            if ($p->starts_at && $p->starts_at->isFuture()) {
                return ['ok' => false, 'message' => 'This code is not active yet'];
            }
            if ($p->ends_at && $p->ends_at->isPast()) {
                return ['ok' => false, 'message' => 'This code has expired'];
            }
            if ($p->max_uses > 0 && $p->used_count >= $p->max_uses) {
                return ['ok' => false, 'message' => 'This code has been fully used'];
            }
            if ($grossBac > 0 && $p->min_bac > 0 && $grossBac < $p->min_bac) {
                return ['ok' => false, 'message' => 'Minimum '.Money::bac($p->min_bac).' for this code'];
            }
            if ($userId && $p->per_user_limit > 0) {
                $used = WalletPromoRedemption::where('promo_code_id', $p->id)->where('user_id', $userId)->whereIn('status', ['reserved', 'consumed'])->count();
                if ($used >= $p->per_user_limit) {
                    return ['ok' => false, 'message' => 'You have already used this code'];
                }
            }
            $bonus = $p->kind === 'bonus_fixed' ? (float) $p->value : round($grossBac * (float) $p->value / 100, 2);
            if ($p->max_bonus_bac > 0) {
                $bonus = min($bonus, (float) $p->max_bonus_bac);
            }

            return ['ok' => true, 'source' => 'promo', 'id' => (int) $p->id, 'code' => $p->code, 'kind' => $p->kind,
                'value' => (float) $p->value, 'bonus' => max(0, round($bonus, 2)),
                'label' => $p->kind === 'bonus_fixed' ? '+'.Money::bac($p->value).' bonus' : '+'.rtrim(rtrim(number_format((float) $p->value, 2), '0'), '.').'% bonus BAC'];
        }

        if ($userId && Schema::hasTable('user_coupons')) {
            $c = DB::table('user_coupons')->whereRaw('UPPER(code) = ?', [$code])->first();
            // One coupon system: Module 3/10 reward coupons (scope `shop`, the BAC Gaming Shop = package top-ups) and
            // `wallet` coupons are both redeemed here, as bonus BAC on a deposit.
            if ($c && (int) $c->user_id === $userId && in_array(($c->scope ?? 'shop'), ['wallet', 'shop'], true)) {
                if (($c->status ?? '') !== 'active') {
                    return ['ok' => false, 'message' => 'This coupon was already used or is no longer valid'];
                }
                if ($c->expires_at && now()->greaterThan($c->expires_at)) {
                    return ['ok' => false, 'message' => 'This coupon has expired'];
                }
                if ($grossBac > 0 && (float) $c->min_spend > 0 && $grossBac < (float) $c->min_spend) {
                    return ['ok' => false, 'message' => 'Minimum '.Money::bac((float) $c->min_spend).' for this coupon'];
                }
                $bonus = ($c->type ?? 'percent') === 'fixed' ? (float) $c->value : round($grossBac * (float) $c->value / 100, 2);
                $cap = (float) \App\Support\Settings::get('wallet.reward_coupon_max_bonus_bac', 500);
                if ($cap > 0) {
                    $bonus = min($bonus, $cap);
                }

                return ['ok' => true, 'source' => 'user_coupon', 'id' => (int) $c->id, 'code' => $c->code, 'kind' => ($c->type ?? 'percent') === 'fixed' ? 'bonus_fixed' : 'bonus_percent',
                    'value' => (float) $c->value, 'bonus' => max(0, round($bonus, 2)), 'label' => (string) ($c->title ?: 'Reward coupon')];
            }
            if ($c && (int) $c->user_id === $userId) {
                return ['ok' => false, 'message' => 'This coupon can only be used in the Gaming Shop'];
            }
        }

        return ['ok' => false, 'message' => 'Invalid coupon code'];
    }

    /**
     * Reserve the code for a deposit (inside the deposit transaction). Re-checks limits under a row lock.
     * Returns false when the code can no longer be used.
     */
    public static function reserve(array $promo, DepositHistory $dep): bool
    {
        if ($promo['source'] === 'promo') {
            $p = WalletPromoCode::whereKey($promo['id'])->lockForUpdate()->first();
            if (! $p || ($p->max_uses > 0 && $p->used_count >= $p->max_uses)) {
                return false;
            }
            if ($p->per_user_limit > 0) {
                $used = WalletPromoRedemption::where('promo_code_id', $p->id)->where('user_id', $dep->user_id)->whereIn('status', ['reserved', 'consumed'])->count();
                if ($used >= $p->per_user_limit) {
                    return false;
                }
            }
            $p->used_count = $p->used_count + 1;
            $p->save();
            WalletPromoRedemption::create(['promo_code_id' => $p->id, 'user_id' => $dep->user_id, 'deposit_id' => $dep->id,
                'bonus_bac' => $promo['bonus'], 'status' => 'reserved', 'is_demo' => (bool) $dep->is_demo]);

            return true;
        }
        // personal coupon: atomic active -> used
        $n = DB::table('user_coupons')->where('id', $promo['id'])->where('status', 'active')
            ->update(['status' => 'used', 'used_at' => now(), 'used_ref' => 'deposit:'.$dep->id, 'updated_at' => now()]);

        return $n === 1;
    }

    /** Deposit approved -> redemption consumed. */
    public static function consume(DepositHistory $dep): void
    {
        WalletPromoRedemption::where('deposit_id', $dep->id)->where('status', 'reserved')->update(['status' => 'consumed', 'updated_at' => now()]);
    }

    /** Deposit rejected -> give the code back (promo use count + personal coupon). */
    public static function release(DepositHistory $dep): void
    {
        $reds = WalletPromoRedemption::where('deposit_id', $dep->id)->where('status', 'reserved')->get();
        foreach ($reds as $r) {
            $r->status = 'released';
            $r->save();
            WalletPromoCode::whereKey($r->promo_code_id)->where('used_count', '>', 0)->decrement('used_count');
        }
        if ($dep->coupon_kind === 'user_coupon' && Schema::hasTable('user_coupons')) {
            DB::table('user_coupons')->where('used_ref', 'deposit:'.$dep->id)->where('status', 'used')
                ->update(['status' => 'active', 'used_at' => null, 'used_ref' => null, 'updated_at' => now()]);
        }
    }
}
