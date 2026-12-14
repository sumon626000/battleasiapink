<?php

namespace App\Support;

use App\Models\LedgerEntry;

/**
 * Minimal double-entry ledger. Each call writes one LedgerEntry recording a
 * movement from debit_account to credit_account. Call inside a DB::transaction.
 * An idempotency key makes a movement replay-safe (dup returns the existing row).
 *
 * Account strings: user:{id}:wallet, platform:reserve, platform:fees, platform:prize.
 */
class Ledger
{
    public static function transfer(
        string $debitAccount,
        string $creditAccount,
        float $amount,
        ?int $userId = null,
        ?string $refType = null,
        ?string $refId = null,
        ?string $idempotencyKey = null,
    ): LedgerEntry {
        if ($idempotencyKey) {
            $existing = LedgerEntry::where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing;
            }
        }

        return LedgerEntry::create([
            'debit_account' => $debitAccount,
            'credit_account' => $creditAccount,
            'amount' => round($amount, 2),
            'user_id' => $userId,
            'ref_type' => $refType,
            'ref_id' => $refId,
            'idempotency_key' => $idempotencyKey,
        ]);
    }

    public static function userWallet(int|string $userId): string
    {
        return "user:{$userId}:wallet";
    }
}
