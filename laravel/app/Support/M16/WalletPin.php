<?php

namespace App\Support\M16;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Module 16B / 06 — wallet PIN for withdraw + transfer. Only enforced when the user has set a PIN; behaviour for users
 * without a PIN is unchanged. PIN from body `walletPin` (or `pin`) or header `X-Wallet-Pin`.
 */
class WalletPin
{
    public static function has(User $user): bool
    {
        return ! empty($user->wallet_pin_hash);
    }

    /** Call at the start of withdraw/transfer. Returns null when the operation may proceed. */
    public static function guard(Request $request, User $user): ?JsonResponse
    {
        $fresh = User::find($user->id);
        if (! $fresh || ! self::has($fresh)) {
            return null;
        }
        if ($fresh->wallet_pin_locked_until && $fresh->wallet_pin_locked_until->isFuture()) {
            return response()->json(['status' => false, 'pinRequired' => true, 'pinLocked' => true,
                'message' => 'Wallet PIN locked after too many wrong attempts. Try again later.',
                'lockedUntil' => $fresh->wallet_pin_locked_until->toIso8601String()], 423);
        }
        $pin = (string) ($request->input('walletPin') ?? $request->input('pin') ?? $request->header('X-Wallet-Pin', ''));
        if ($pin === '') {
            return response()->json(['status' => false, 'pinRequired' => true, 'message' => \App\Support\LegacyClient::isApk($request)
                ? 'A wallet PIN is set on this account. Use battleasia.gg to withdraw or transfer, or update the app.' // old APK cannot send a PIN
                : 'Enter your wallet PIN to continue'], 403);
        }
        if (! Hash::check($pin, $fresh->wallet_pin_hash)) {
            $max = (int) Settings::get('account_security.wallet_pin_max_attempts', 5);
            // atomic increment so parallel wrong guesses are all counted
            DB::table('users')->where('id', $user->id)->increment('wallet_pin_failed');
            $failed = (int) DB::table('users')->where('id', $user->id)->value('wallet_pin_failed');
            $locked = $failed >= $max;
            if ($locked) {
                DB::table('users')->where('id', $user->id)->update([
                    'wallet_pin_locked_until' => now()->addMinutes((int) Settings::get('account_security.wallet_pin_lock_minutes', 30)),
                    'wallet_pin_failed' => 0,
                ]);
                SecurityLog::event((int) $user->id, 'wallet_pin_locked', 'critical', [], $request);
            }

            return response()->json(['status' => false, 'pinRequired' => true, 'pinInvalid' => true, 'pinLocked' => $locked,
                'attemptsLeft' => $locked ? 0 : max(0, $max - $failed),
                'message' => $locked ? 'Wallet PIN locked after too many wrong attempts.' : 'Incorrect wallet PIN'], $locked ? 423 : 403);
        }
        if ((int) $fresh->wallet_pin_failed > 0) {
            DB::table('users')->where('id', $user->id)->update(['wallet_pin_failed' => 0]);
        }

        return null;
    }

    public static function validFormat(string $pin): bool
    {
        $len = (int) Settings::get('account_security.wallet_pin_length', 6);
        if (! preg_match('/^\d{'.$len.'}$/', $pin)) {
            return false;
        }
        // reject trivially guessable PINs
        if (count(array_unique(str_split($pin))) === 1) {
            return false;
        }

        return ! str_contains('0123456789012345', $pin) && ! str_contains('9876543210987654', $pin);
    }
}
