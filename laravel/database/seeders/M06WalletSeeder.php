<?php

namespace Database\Seeders;

use App\Models\PaymentChannel;
use App\Models\WalletCurrency;
use App\Models\WalletRateSnapshot;
use App\Support\Audit;
use App\Support\M06\Rates;
use Illuminate\Database\Seeder;

/**
 * Module 06 — REFERENCE data (safe in production, idempotent, never overwrites admin edits):
 *  - currencies BDT, USD, USDT, INR, PKR, NPR, LKR (only created when missing)
 *  - an initial rate snapshot ONLY for BDT (1 BAC) and for currencies that already have a legacy coin_rates rate
 *    (source "seed"); currencies without a real rate get no snapshot (admin sets it under Wallet → Currencies)
 *  - never writes to coin_rates, never changes an existing currency / snapshot / channel value
 *  - fills ONLY the Module-06 columns added by 2026_12_13_060100 (code/kind/currency/network/ETA/warning/sort) of the
 *    existing bKash / Nagad / USDT channels while they still hold the migration default. Legacy columns
 *    (channel_name, description, icon, enabled) and business wallets are never touched; channels are never enabled.
 *   php artisan db:seed --class=M06WalletSeeder --force
 */
class M06WalletSeeder extends Seeder
{
    public function run(): void
    {
        $cur = [
            // code, name, symbol, decimals, countries, sort, initial BAC per unit
            ['BDT', 'Bangladeshi Taka', '৳', 2, ['BD'], 1, 1],
            ['USD', 'US Dollar', '$', 2, [], 2, 122],
            ['USDT', 'Tether (USDT)', '₮', 2, [], 3, 122],
            ['INR', 'Indian Rupee', '₹', 2, ['IN'], 4, 1.42],
            ['PKR', 'Pakistani Rupee', '₨', 2, ['PK'], 5, 0.43],
            ['NPR', 'Nepalese Rupee', 'रू', 2, ['NP'], 6, 0.89],
            ['LKR', 'Sri Lankan Rupee', 'Rs', 2, ['LK'], 7, 0.41],
        ];
        foreach ($cur as [$code, $name, $sym, $dec, $countries, $sort, $bpu]) {
            // legacy coin_rates value (currency per 1 BAC) when one exists — read only, coin_rates is never written here
            $legacy = (float) (\App\Models\CoinRate::where('currency', $code)->where('rate', '>', 0)->value('rate') ?? 0);
            $known = $code === 'BDT' || $legacy > 0;
            // Insert-if-missing only. A currency without a real (legacy) rate gets NO snapshot, so a placeholder rate can
            // never price a real deposit/withdrawal: the new web flow (strict quote) refuses it until the admin sets a rate
            // under Wallet → Currencies, while legacy APK submissions (non-strict) keep working exactly as before
            // (accepted with "amount verified manually"). $bpu is only the suggested value shown in this file.
            WalletCurrency::firstOrCreate(['code' => $code], ['name' => $name, 'symbol' => $sym, 'decimals' => $dec, 'countries' => $countries,
                'enabled' => true, 'auto_rate' => $code !== 'BDT', 'sort' => $sort]);
            if ($known && ! WalletRateSnapshot::where('currency_code', $code)->exists()) {
                $value = $legacy > 0 ? round(1 / $legacy, 8) : $bpu;
                // direct snapshot insert (NOT Rates::set) so the legacy coin_rates table is left untouched
                WalletRateSnapshot::create(['currency_code' => $code, 'bac_per_unit' => $value, 'source' => 'seed',
                    'effective_at' => now(), 'created_by' => null, 'reason' => $legacy > 0 ? 'Initial seed from legacy coin_rates' : 'Initial seed (BDT base = 1 BAC)']);
                Audit::log(null, 'wallet.rate_set', 'wallet_rate', $code, [], ['currency' => $code, 'bacPerUnit' => $value, 'source' => 'seed'], 'M06WalletSeeder initial rate');
            }
        }
        Rates::forget();

        $meta = [
            'bkash' => ['kind' => 'mobile', 'currency_code' => 'BDT', 'countries' => ['BD'], 'est_confirm_minutes' => 30, 'sort' => 1,
                'warning_text' => 'Use "Send Money" to the number shown and enter the bKash TrxID exactly.'],
            'nagad' => ['kind' => 'mobile', 'currency_code' => 'BDT', 'countries' => ['BD'], 'est_confirm_minutes' => 30, 'sort' => 2,
                'warning_text' => 'Use "Send Money" to the number shown and enter the Nagad TxnID exactly.'],
            'usdt' => ['kind' => 'crypto', 'currency_code' => 'USDT', 'countries' => [], 'network' => 'TRC20', 'est_confirm_minutes' => 20, 'sort' => 3,
                'warning_text' => 'Send USDT on TRON (TRC20) only. Other networks (ERC20, BEP20) cannot be recovered.'],
        ];
        foreach (PaymentChannel::all() as $c) {
            $n = strtolower((string) $c->channel_name);
            $key = str_contains($n, 'bkash') ? 'bkash' : (str_contains($n, 'nagad') ? 'nagad' : (str_contains($n, 'usdt') || str_contains($n, 'crypto') ? 'usdt' : null));
            if (! $key) {
                continue;
            }
            $code = $key === 'usdt' ? 'usdt_trc20' : $key;
            if (! $c->code && ! PaymentChannel::where('code', $code)->exists()) {
                $c->code = $code;
            }
            foreach ($meta[$key] as $col => $val) {
                $empty = $c->{$col} === null || $c->{$col} === '' || $c->{$col} === [] || ($col === 'kind' && $c->{$col} === 'mobile') || ($col === 'est_confirm_minutes' && (int) $c->{$col} === 0) || ($col === 'sort' && (int) $c->{$col} === 0);
                if ($empty) {
                    $c->{$col} = $val;
                }
            }
            $c->save();
        }
    }
}
