<?php

namespace Database\Seeders;

use App\Models\DepositHistory;
use App\Models\User;
use App\Models\UserTransferHistory;
use App\Models\WalletHold;
use App\Models\WalletPromoCode;
use App\Models\WithdrawalHistory;
use App\Support\M06\Money;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Module 06 — DEMO ONLY (SEED_DEMO=true). Writes wallet HISTORY rows for the demo players
 * (demo-player-NN@battleasia.demo) flagged is_demo = true: deposits, withdrawals, transfers, open holds and a promo
 * code. Demo rows never move money (no ledger / balance changes) and every money action on them is blocked, so they
 * are excluded from admin financial totals unless "show demo" is on. Idempotent (replaces previous demo rows).
 *   SEED_DEMO=true php artisan db:seed --class=M06WalletDemoSeeder --force
 * Cleanup: php artisan ba:m06-demo-cleanup
 */
class M06WalletDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! filter_var(env('SEED_DEMO', getenv('SEED_DEMO') ?: false), FILTER_VALIDATE_BOOLEAN)) {
            $this->command?->warn('M06WalletDemoSeeder skipped (set SEED_DEMO=true).');

            return;
        }
        $players = User::where('email', 'like', 'demo-player-%@battleasia.demo')->orderBy('id')->limit(12)->get();
        if ($players->count() < 4) {
            $this->command?->warn('Need the demo players first (DemoPlayersSeeder).');

            return;
        }
        DB::transaction(function () use ($players) {
            foreach (['wallet_holds', 'wallet_promo_redemptions', 'wallet_promo_codes', 'deposit_histories', 'withdrawal_histories', 'user_transfer_histories'] as $t) {
                DB::table($t)->where('is_demo', true)->delete();
            }
            WalletPromoCode::create(['code' => 'DEMO-WELCOME', 'kind' => 'bonus_percent', 'value' => 5, 'max_bonus_bac' => 250, 'max_uses' => 500,
                'per_user_limit' => 1, 'used_count' => 7, 'enabled' => true, 'note' => 'Demo promo code', 'is_demo' => true]);
            $ch = [1 => ['bKash', 'bkash', 'BDT'], 2 => ['Nagad', 'nagad', 'BDT'], 3 => ['USDT', 'usdt_trc20', 'USDT']];
            $rate = ['BDT' => 1.0, 'USDT' => 122.0];
            $i = 0;
            foreach ($players as $n => $p) {
                foreach ([1000, 500, 2500] as $k => $bac) {
                    $i++;
                    $cid = (($n + $k) % 3) + 1;
                    [$cname, , $cur] = $ch[$cid];
                    $status = ($i % 9 === 0) ? 'rejected' : 'completed';
                    $at = now()->subDays(($i * 3) % 14)->subMinutes($i * 17);
                    DepositHistory::create(['user_id' => $p->id, 'transaction_id' => 'DEMO-DEP-'.str_pad((string) $i, 5, '0', STR_PAD_LEFT),
                        'coin_amount' => $bac, 'bonus_coins' => $bac >= 2500 ? 100 : 0, 'payment_currency' => $cur,
                        'payment_amount' => round($bac / $rate[$cur], 2), 'payment_channel' => (string) $cid, 'channel_id' => $cid,
                        'status' => $status, 'rejection_reason' => $status === 'rejected' ? 'Demo: payment not found' : null,
                        'processed_at' => $at->copy()->addMinutes(25), 'fee_bac' => 0,
                        'rate_snapshot' => ['currency' => $cur, 'bacPerUnit' => $rate[$cur], 'source' => 'seed'], 'fee_snapshot' => ['channel' => $cname],
                        'is_demo' => true, 'created_at' => $at, 'updated_at' => $at]);
                }
            }
            $holdReasons = [
                [['rule' => 'amount_threshold', 'detail' => 'Amount 12,000.00 BAC is at least 10,000.00 BAC']],
                [['rule' => 'new_device', 'detail' => 'Device first seen within the last 24 hours'], ['rule' => 'first_withdrawal', 'detail' => 'First withdrawal on this account']],
                [['rule' => 'recent_security_change', 'detail' => 'email changed within the last 48 hours']],
            ];
            foreach ($players->take(8) as $n => $p) {
                $status = ['completed', 'completed', 'rejected', 'on_hold', 'on_hold', 'on_hold', 'pending', 'completed'][$n];
                $amt = [800, 1500, 300, 12000, 600, 900, 400, 2000][$n];
                $at = now()->subDays($n)->subHours($n * 2);
                $w = WithdrawalHistory::create(['user_id' => $p->id, 'coin_amount' => $amt, 'wallet_type' => $n % 2 ? 'nagad' : 'bkash',
                    'wallet_address' => '017'.str_pad((string) (10000000 + $n), 8, '0', STR_PAD_LEFT), 'currency_type' => 'BDT', 'currency_amount' => $amt,
                    'channel_id' => $n % 2 ? 2 : 1, 'fee_bac' => 0, 'net_bac' => $amt, 'status' => $status === 'pending' ? 'rejected' : $status,
                    'rejection_reason' => $status === 'rejected' || $status === 'pending' ? 'Demo: wrong number' : null,
                    'transaction_hash' => $status === 'completed' ? 'DEMO-PAY-'.($n + 1) : null,
                    'rate_snapshot' => ['currency' => 'BDT', 'bacPerUnit' => 1, 'source' => 'seed'], 'is_demo' => true, 'created_at' => $at, 'updated_at' => $at]);
                if ($status === 'on_hold') {
                    $h = WalletHold::create(['user_id' => $p->id, 'subject_type' => 'withdrawal', 'subject_id' => $w->id, 'amount' => $amt,
                        'reasons' => $holdReasons[$n - 3], 'status' => 'on_hold', 'is_demo' => true, 'created_at' => $at, 'updated_at' => $at]);
                    $w->hold_id = $h->id;
                    $w->save();
                }
            }
            for ($k = 0; $k < 6; $k++) {
                $s = $players[$k];
                $r = $players[($k + 3) % $players->count()];
                $amt = [50, 120, 300, 75, 5000, 40][$k];
                $at = now()->subDays($k + 1);
                $t = UserTransferHistory::create(['sender_id' => $s->id, 'recipient_id' => $r->id, 'amount' => $amt, 'fee_amount' => 0, 'fee_percent' => 0,
                    'total_debited' => $amt, 'note' => 'Demo transfer', 'status' => $k === 4 ? 'on_hold' : 'completed', 'is_demo' => true,
                    'created_at' => $at, 'updated_at' => $at]);
                if ($k === 4) {
                    $h = WalletHold::create(['user_id' => $s->id, 'subject_type' => 'transfer', 'subject_id' => $t->id, 'amount' => $amt,
                        'reasons' => [['rule' => 'velocity', 'detail' => '6 withdrawals/transfers in the last 60 minutes']], 'status' => 'on_hold', 'is_demo' => true,
                        'created_at' => $at, 'updated_at' => $at]);
                    $t->hold_id = $h->id;
                    $t->save();
                }
            }
        });
        $this->command?->info('M06 demo wallet rows seeded ('.Money::bac(0).' moved — history only).');
    }
}
