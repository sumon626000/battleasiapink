<?php

namespace App\Support\M16;

use Illuminate\Support\Facades\DB;

/** Module 16A — permanent unique 10-digit account number (first digit 1-9, never reused). */
class AccountNumber
{
    public static function generate(): string
    {
        for ($i = 0; $i < 20; $i++) {
            $n = (string) random_int(1000000000, 9999999999);
            if (! DB::table('users')->where('account_number', $n)->exists()) {
                return $n;
            }
        }

        throw new \RuntimeException('Could not allocate an account number');
    }
}
