<?php

namespace Database\Seeders;

use App\Models\BusinessWallet;
use App\Models\CoinRate;
use App\Models\PaymentChannel;
use Illuminate\Database\Seeder;

/**
 * Payment channels + business wallets.
 *
 * Production-safe: channels and wallets are created DISABLED with a placeholder
 * address. The merchant must set the real bKash/Nagad/USDT number in
 * Admin → Payments → Wallets and enable the channel. Re-running the seeder never
 * overwrites an address or the enabled flag an admin has changed.
 */
class WalletSeeder extends Seeder
{
    public const PLACEHOLDER_SUFFIX = 'SET-NUMBER-IN-ADMIN';

    /** Fake numbers an earlier version of this seeder inserted — never let players pay these. */
    private const LEGACY_PLACEHOLDERS = ['01700000000', '01800000000'];

    public function run(): void
    {
        CoinRate::updateOrCreate(
            ['region' => 'BD', 'currency' => 'BDT'],
            ['rate' => 1, 'is_active' => true]
        );

        $channels = [
            ['channel_name' => 'bKash', 'description' => 'bKash mobile banking', 'icon' => '/assets/images/bkash.png', 'currency' => 'BDT'],
            ['channel_name' => 'Nagad', 'description' => 'Nagad mobile banking', 'icon' => '/assets/images/nagad.png', 'currency' => 'BDT'],
            ['channel_name' => 'USDT', 'description' => 'USDT (TRC20)', 'icon' => '/assets/pay/usdt.png', 'currency' => 'USDT'],
        ];

        foreach ($channels as $c) {
            $channel = PaymentChannel::firstOrNew(['channel_name' => $c['channel_name']]);
            $channel->description = $c['description'];
            $channel->icon = $channel->icon ?: $c['icon'];
            if (! $channel->exists) {
                $channel->enabled = false; // admin enables once the real number is set
            }
            $channel->save();

            $wallet = BusinessWallet::firstOrNew([
                'channel_id' => $channel->id,
                'currency_type' => $c['currency'],
            ]);
            if (! $wallet->exists || in_array($wallet->wallet_address, self::LEGACY_PLACEHOLDERS, true)) {
                $wallet->wallet_address = strtoupper($c['channel_name']).'-'.self::PLACEHOLDER_SUFFIX;
                $wallet->enabled = false;
                $wallet->save();

                if ($channel->enabled) {
                    $channel->enabled = false;
                    $channel->save();
                }
            }
        }
    }
}
