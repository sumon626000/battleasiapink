<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Module 06: delete ONLY demo wallet rows (is_demo = true). Demo rows never moved money, so no ledger rows exist. */
class M06DemoCleanup extends Command
{
    protected $signature = 'ba:m06-demo-cleanup';

    protected $description = 'Module 06 — remove demo wallet records (is_demo rows only)';

    public function handle(): int
    {
        $n = [];
        foreach (['wallet_holds', 'wallet_promo_redemptions', 'wallet_promo_codes', 'deposit_histories', 'withdrawal_histories', 'user_transfer_histories',
            'shop_items', 'payment_channels', 'wallet_rate_snapshots', 'wallet_currencies'] as $t) {
            $n[$t] = DB::table($t)->where('is_demo', true)->delete();
        }
        $this->info('m06 demo cleanup: '.json_encode($n));

        return self::SUCCESS;
    }
}
