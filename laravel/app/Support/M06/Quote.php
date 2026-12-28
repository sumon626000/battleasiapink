<?php

namespace App\Support\M06;

use App\Models\DepositHistory;
use App\Models\PaymentChannel;
use App\Models\ShopItem;
use App\Models\User;
use App\Models\WithdrawalHistory;
use App\Support\Settings;

/**
 * Module 06 — the ONE calculator used by the public calculator endpoint AND by deposit / withdrawal submission, so
 * what the user is shown is exactly what is stored. All fees and limits are in BAC; fiat amounts derive from the rate.
 *
 * Deposit: gross BAC (package amount | requested BAC | fiat amount x rate) + package bonus + coupon bonus = credited.
 *          Pay amount = gross x (1 - package discount%) / rate; channel fee (BAC) is added on top of the pay amount.
 * Withdraw: debit = requested BAC; fee = channel fixed + (channel % + platform %) of debit; net = debit - fee;
 *          payout = net / rate.
 */
class Quote
{
    public static function packageAvailable(ShopItem $p): bool
    {
        if (! $p->is_active || ($p->status && $p->status === 'soldout')) {
            return false;
        }
        if ($p->active_from && $p->active_from->isFuture()) {
            return false;
        }

        return ! ($p->active_until && $p->active_until->isPast());
    }

    public static function packageUses(ShopItem $p, int $userId): int
    {
        return DepositHistory::where('user_id', $userId)->where('shop_item_id', $p->id)
            ->whereIn('status', ['pending', 'on_hold', 'completed'])->count();
    }

    private static function limits(string $dir, ?PaymentChannel $ch): array
    {
        $min = (float) Settings::get($dir === 'deposit' ? 'wallet.deposit_min_bac' : 'wallet.withdraw_min_bac', 0);
        $max = (float) Settings::get($dir === 'deposit' ? 'wallet.deposit_max_bac' : 'wallet.withdraw_max_bac', 0);
        if ($ch) {
            $min = max($min, (float) $ch->min_bac);
            if ((float) $ch->max_bac > 0) {
                $max = $max > 0 ? min($max, (float) $ch->max_bac) : (float) $ch->max_bac;
            }
        }

        return ['minBac' => Money::r($min), 'maxBac' => Money::r($max)];
    }

    private static function channelWarnings(?PaymentChannel $ch): array
    {
        $w = [];
        if (! $ch) {
            return $w;
        }
        if ($ch->network) {
            $w[] = ['code' => 'network', 'message' => 'Send only on the '.$ch->network.' network. Funds sent on another network are lost.'];
        }
        if ($ch->warning_text) {
            $w[] = ['code' => 'channel', 'message' => (string) $ch->warning_text];
        }
        if ((int) $ch->est_confirm_minutes > 0) {
            $w[] = ['code' => 'eta', 'message' => 'Estimated confirmation: about '.(int) $ch->est_confirm_minutes.' minutes after review.'];
        }

        return $w;
    }

    /**
     * @param array{currency?:string, channel?:mixed, amount?:mixed, bac?:mixed, packageId?:mixed, coupon?:string} $in
     * @param bool $strict false = legacy submission (APK): a missing rate is a warning, not an error.
     */
    public static function deposit(array $in, ?User $user, bool $strict = true): array
    {
        $errors = [];
        $warnings = [];
        $ch = isset($in['channel']) && $in['channel'] !== '' ? Channels::resolve($in['channel']) : null;
        if (isset($in['channel']) && $in['channel'] !== '' && ! $ch) {
            $errors['channel'] = 'Unknown payment channel';
        } elseif ($ch && (! $ch->enabled || $ch->is_demo || ! Channels::supports($ch, 'deposit'))) {
            $errors['channel'] = 'This payment channel is not available for deposits';
        } elseif ($ch && $user && ! Channels::availableIn($ch, $user->country)) {
            $errors['channel'] = 'This payment method is unavailable for your account country.';
        }
        if (! Settings::get('wallet.deposits_enabled', true)) {
            $errors['amount'] = 'Deposits are temporarily disabled';
        }

        $code = strtoupper(trim((string) ($in['currency'] ?? '')));
        if ($code === '' && $ch && $ch->currency_code) {
            $code = strtoupper($ch->currency_code);
        }
        if ($code === '') {
            $code = strtoupper((string) Settings::get('wallet.base_currency', 'BDT'));
        }
        if ($ch && $ch->currency_code && strtoupper($ch->currency_code) !== $code) {
            $errors['currency'] = $ch->channel_name.' accepts '.strtoupper($ch->currency_code).' only';
        }
        $cur = Rates::currency($code);
        if ($cur && ! $cur->enabled) {
            $errors['currency'] = $code.' is not available';
        }
        $rate = Rates::current($code);
        $bpu = $rate ? (float) $rate->bac_per_unit : 0.0;
        if ($bpu <= 0) {
            if ($strict) {
                $errors['currency'] = 'No exchange rate is set for '.$code;
            } else {
                $warnings[] = ['code' => 'rate', 'message' => 'No exchange rate for '.$code.'; the amount will be verified manually.'];
            }
        }

        $pkg = null;
        $discount = 0.0;
        $pkgBonus = 0.0;
        $gross = 0.0;
        $pay = null;
        if (! empty($in['packageId'])) {
            $pkg = ShopItem::find($in['packageId']);
            if (! $pkg || ! self::packageAvailable($pkg)) {
                $errors['package'] = 'This package is not available';
                $pkg = null;
            } else {
                if ($user && (int) $pkg->per_user_limit > 0 && self::packageUses($pkg, (int) $user->id) >= (int) $pkg->per_user_limit) {
                    $errors['package'] = 'You have reached the limit for this package';
                }
                $gross = Money::r((float) $pkg->amount);
                $discount = max(0, min(100, (float) $pkg->discount_percent));
                $pkgBonus = Money::r((float) ($pkg->bonus_bac ?? 0));
                if ($bpu > 0) {
                    $pay = Rates::roundFiat($gross * (1 - $discount / 100) / $bpu, $cur);
                }
            }
        } elseif (isset($in['bac']) && $in['bac'] !== '' && $in['bac'] !== null) {
            $gross = Money::r((float) $in['bac']);
            if ($bpu > 0) {
                $pay = Rates::roundFiat($gross / $bpu, $cur);
            }
        } elseif (isset($in['amount']) && $in['amount'] !== '' && $in['amount'] !== null) {
            $amt = (float) $in['amount'];
            if ($bpu > 0) {
                $pay = Rates::roundFiat($amt, $cur);
                $gross = Money::r($pay * $bpu);
            } elseif ($strict) {
                $errors['amount'] = $errors['amount'] ?? 'Amount cannot be converted';
            }
        }
        if (! $pkg && ! isset($errors['package']) && ! empty($in['_custom']) && ! Settings::get('wallet.deposit_allow_custom_amount', true)) {
            $errors['package'] = 'Choose a package';
        }

        if ($gross <= 0 && ! isset($errors['package'])) {
            $errors['amount'] = $errors['amount'] ?? 'Enter an amount';
        }
        $lim = self::limits('deposit', $ch);
        if ($gross > 0 && $gross < $lim['minBac']) {
            $errors['amount'] = 'Minimum deposit is '.Money::bac($lim['minBac']);
        }
        if ($gross > 0 && $lim['maxBac'] > 0 && $gross > $lim['maxBac']) {
            $errors['amount'] = 'Maximum deposit is '.Money::bac($lim['maxBac']);
        }

        $fee = 0.0;
        if ($ch && $gross > 0) {
            $fee = Money::r((float) $ch->fee_fixed_bac + $gross * (float) $ch->fee_percent / 100);
        }
        $feeFiat = $bpu > 0 && $fee > 0 ? Rates::roundFiat($fee / $bpu, $cur) : 0.0;

        $promo = null;
        $couponBonus = 0.0;
        if (! empty($in['coupon'])) {
            $promo = Promo::check((string) $in['coupon'], $user ? (int) $user->id : null, $gross);
            if (! $promo['ok']) {
                $errors['coupon'] = $promo['message'];
                $promo = null;
            } else {
                $couponBonus = (float) $promo['bonus'];
            }
        }

        $warnings = array_merge($warnings, self::channelWarnings($ch));
        if ($pkg && $pkg->active_until) {
            $warnings[] = ['code' => 'package_window', 'message' => 'Offer ends '.Money::when($pkg->active_until, $user).'.'];
        }
        $bonus = Money::r($pkgBonus + $couponBonus);

        return [
            'ok' => ! $errors,
            'errors' => $errors,
            'warnings' => $warnings,
            'direction' => 'deposit',
            'currency' => $code,
            'currencyDecimals' => $cur ? (int) $cur->decimals : 2,
            'currencySymbol' => $cur?->symbol,
            'rate' => Rates::snapshot($rate, $cur),
            'channel' => $ch ? Channels::serialize($ch, true) : null,
            'package' => $pkg ? Packages::serialize($pkg, null) : null,
            'coupon' => $promo ? ['code' => $promo['code'], 'kind' => $promo['kind'], 'value' => $promo['value'], 'bonus' => $promo['bonus'], 'label' => $promo['label'], 'source' => $promo['source']] : null,
            'grossBac' => $gross,
            'discountPercent' => $discount,
            'packageBonusBac' => $pkgBonus,
            'couponBonusBac' => Money::r($couponBonus),
            'bonusBac' => $bonus,
            'feeBac' => $fee,
            'creditBac' => Money::r($gross + $bonus),
            'payAmount' => $pay,
            'feeAmount' => $feeFiat,
            'payTotal' => $pay !== null ? Rates::roundFiat($pay + $feeFiat, $cur) : null,
            'limits' => $lim,
            'estConfirmMinutes' => $ch ? (int) $ch->est_confirm_minutes : 0,
            'quotedAt' => now()->toIso8601String(),
            '_channel' => $ch,
            '_package' => $pkg,
            '_promo' => $promo,
        ];
    }

    /** @param array{currency?:string, channel?:mixed, bac?:mixed} $in */
    public static function withdraw(array $in, ?User $user, bool $strict = true): array
    {
        $errors = [];
        $warnings = [];
        $ch = isset($in['channel']) && $in['channel'] !== '' ? Channels::resolve($in['channel']) : null;
        if ($strict && isset($in['channel']) && $in['channel'] !== '' && ! $ch) {
            $errors['channel'] = 'Unknown payment channel';
        } elseif ($ch && (! $ch->enabled || $ch->is_demo || ! Channels::supports($ch, 'withdraw') || ($user && ! Channels::availableIn($ch, $user->country)))) {
            $errors['channel'] = 'This payment channel is not available for withdrawals';
        }
        if (! Settings::get('wallet.withdrawals_enabled', true)) {
            $errors['amount'] = 'Withdrawals are temporarily disabled';
        }
        $code = strtoupper(trim((string) ($in['currency'] ?? '')));
        if ($code === '' && $ch && $ch->currency_code) {
            $code = strtoupper($ch->currency_code);
        }
        if ($code === '') {
            $code = strtoupper((string) Settings::get('wallet.base_currency', 'BDT'));
        }
        if ($strict && $ch && $ch->currency_code && strtoupper($ch->currency_code) !== $code) {
            $errors['currency'] = $ch->channel_name.' pays out in '.strtoupper($ch->currency_code).' only';
        }
        $cur = Rates::currency($code);
        $rate = Rates::current($code);
        $bpu = $rate ? (float) $rate->bac_per_unit : 0.0;
        if ($bpu <= 0) {
            if ($strict) {
                $errors['currency'] = 'No exchange rate is set for '.$code;
            } else {
                $warnings[] = ['code' => 'rate', 'message' => 'No exchange rate for '.$code.'; the payout will be calculated manually.'];
            }
        }

        $bac = Money::r((float) ($in['bac'] ?? 0));
        $lim = self::limits('withdraw', $ch);
        $balance = $user ? Money::r((float) $user->balance) : 0.0;
        $daily = (float) Settings::get('wallet.withdraw_daily_max_bac', 0);
        $usedToday = $user ? Money::r((float) WithdrawalHistory::where('user_id', $user->id)
            ->whereIn('status', ['pending', 'processing', 'on_hold', 'completed'])
            ->where('created_at', '>=', now()->startOfDay())->sum('coin_amount')) : 0.0;
        $lim['dailyMaxBac'] = Money::r($daily);
        $lim['dailyUsedBac'] = $usedToday;
        $lim['dailyRemainingBac'] = $daily > 0 ? Money::r(max(0, $daily - $usedToday)) : null;
        $lim['balanceBac'] = $balance;

        if ($bac <= 0) {
            $errors['amount'] = $errors['amount'] ?? 'Enter an amount';
        } else {
            if ($bac < $lim['minBac']) {
                $errors['amount'] = 'Minimum withdrawal is '.Money::bac($lim['minBac']);
            } elseif ($lim['maxBac'] > 0 && $bac > $lim['maxBac']) {
                $errors['amount'] = 'Maximum withdrawal is '.Money::bac($lim['maxBac']);
            } elseif ($daily > 0 && $usedToday + $bac > $daily) {
                $errors['amount'] = 'Daily withdrawal limit reached ('.Money::bac(max(0, $daily - $usedToday)).' left today)';
            } elseif ($user && $bac > $balance) {
                $errors['amount'] = 'Insufficient balance';
            }
        }

        $pct = (float) Settings::get('wallet.withdraw_fee_percent', 0) + ($ch ? (float) $ch->fee_percent : 0);
        $fee = $bac > 0 ? Money::r(($ch ? (float) $ch->fee_fixed_bac : 0) + $bac * $pct / 100) : 0.0;
        if ($bac > 0 && $fee >= $bac) {
            $errors['amount'] = 'Amount does not cover the fee ('.Money::bac($fee).')';
        }
        $net = Money::r(max(0, $bac - $fee));
        $payout = $bpu > 0 ? Rates::roundFiat($net / $bpu, $cur) : null;

        return [
            'ok' => ! $errors,
            'errors' => $errors,
            'warnings' => array_merge($warnings, self::channelWarnings($ch)),
            'direction' => 'withdraw',
            'currency' => $code,
            'currencyDecimals' => $cur ? (int) $cur->decimals : 2,
            'currencySymbol' => $cur?->symbol,
            'rate' => Rates::snapshot($rate, $cur),
            'channel' => $ch ? Channels::serialize($ch) : null,
            'grossBac' => $bac,
            'feeBac' => $fee,
            'feePercent' => $pct,
            'netBac' => $net,
            'payoutAmount' => $payout,
            'limits' => $lim,
            'estConfirmMinutes' => $ch ? (int) $ch->est_confirm_minutes : 0,
            'quotedAt' => now()->toIso8601String(),
            '_channel' => $ch,
        ];
    }

    /** Strip internal keys for JSON. */
    public static function public(array $q): array
    {
        $out = array_filter($q, fn ($k) => ! str_starts_with((string) $k, '_'), ARRAY_FILTER_USE_KEY);
        $out['errors'] = $out['errors'] ?: new \stdClass; // always a JSON object

        return $out;
    }

    public static function feeSnapshot(array $q): array
    {
        $ch = $q['_channel'] ?? null;

        return [
            'feeBac' => $q['feeBac'] ?? 0,
            'feeAmount' => $q['feeAmount'] ?? null,
            'feePercent' => $q['feePercent'] ?? ($ch ? (float) $ch->fee_percent : 0),
            'feeFixedBac' => $ch ? (float) $ch->fee_fixed_bac : 0,
            'channelFeePercent' => $ch ? (float) $ch->fee_percent : 0,
            'platformFeePercent' => $q['direction'] === 'withdraw' ? (float) Settings::get('wallet.withdraw_fee_percent', 0) : 0,
            'discountPercent' => $q['discountPercent'] ?? 0,
            'packageBonusBac' => $q['packageBonusBac'] ?? 0,
            'couponBonusBac' => $q['couponBonusBac'] ?? 0,
            'payAmount' => $q['payAmount'] ?? null,
            'payTotal' => $q['payTotal'] ?? null,
            'payoutAmount' => $q['payoutAmount'] ?? null,
            'netBac' => $q['netBac'] ?? null,
            'network' => $ch?->network,
            'channel' => $ch?->channel_name,
            'quotedAt' => $q['quotedAt'] ?? null,
        ];
    }
}
