<?php

namespace App\Support\M06;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;

final class OrderPayout
{
    public static function methods(object $agent, ?string $allowed): array
    {
        $names = preg_split('/[,;|\r\n]+/', (string)$agent->methods);
        $names = array_map(fn($name)=>mb_strtolower(trim($name)), $names);
        return array_values(array_filter(explode(',', (string)$allowed),
            fn($name)=>$name !== '' && in_array(mb_strtolower($name), $names, true)));
    }

    public static function check(object $agent, string $method): void
    {
        $allowed = DB::table('bac_agent_markets')->where('country',$agent->country)
            ->where('enabled',1)->lockForUpdate()->value('payout_methods');
        abort_unless(in_array($method, self::methods($agent,$allowed),true),422,'Select an available payment method.');
    }

    public static function snapshot(int $seller, string $country, string $method, int $id): string
    {
        $account = DB::table('p2p_payout_accounts')->where('user_id',$seller)
            ->where('country',$country)->where('method',$method)->where('id',$id)
            ->lockForUpdate()->first();
        abort_unless($account && $account->method === $method,422,'Select your saved receiving account.');
        return Crypt::encrypt(Crypt::decrypt($account->details));
    }
}
