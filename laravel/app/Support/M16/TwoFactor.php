<?php

namespace App\Support\M16;

use App\Models\TwoFactorChallenge;
use App\Models\User;
use App\Models\UserRecoveryCode;
use App\Support\Settings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

/** Module 16B — TOTP 2FA state, recovery codes (hashed, single-use) and sign-in challenges. */
class TwoFactor
{
    public static function enabled(User $user): bool
    {
        return (bool) $user->two_factor_enabled_at && ! empty($user->two_factor_secret);
    }

    public static function secret(User $user, bool $pending = false): ?string
    {
        $enc = $pending ? $user->two_factor_pending_secret : $user->two_factor_secret;
        if (! $enc) {
            return null;
        }
        try {
            return Crypt::decryptString($enc);
        } catch (Throwable) {
            return null;
        }
    }

    /** Verify a TOTP code against the confirmed secret with replay prevention (atomic step bump). */
    public static function verifyTotp(User $user, string $code): bool
    {
        $secret = self::secret($user);
        if (! $secret) {
            return false;
        }
        $step = Totp::verify($secret, $code, $user->two_factor_last_step !== null ? (int) $user->two_factor_last_step : null);
        if ($step === null) {
            return false;
        }
        // Atomic: only one request may consume this step (simultaneous replay protection).
        $ok = DB::table('users')->where('id', $user->id)
            ->where(fn ($q) => $q->whereNull('two_factor_last_step')->orWhere('two_factor_last_step', '<', $step))
            ->update(['two_factor_last_step' => $step]);
        if ($ok) {
            $user->two_factor_last_step = $step;
        }

        return (bool) $ok;
    }

    /** Consume a recovery code (single use, atomic). */
    public static function useRecoveryCode(User $user, string $code): bool
    {
        $code = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $code));
        if (strlen($code) < 8) {
            return false;
        }
        foreach (UserRecoveryCode::where('user_id', $user->id)->whereNull('used_at')->get() as $row) {
            if (Hash::check($code, $row->code_hash)) {
                return UserRecoveryCode::whereKey($row->id)->whereNull('used_at')->update(['used_at' => now()]) === 1;
            }
        }

        return false;
    }

    /** TOTP or recovery code. Returns 'totp' | 'recovery' | null. */
    public static function verifyAny(User $user, string $code): ?string
    {
        $digits = preg_replace('/\s+/', '', $code);
        if (preg_match('/^\d{6}$/', $digits)) {
            return self::verifyTotp($user, $digits) ? 'totp' : null;
        }

        return self::useRecoveryCode($user, $code) ? 'recovery' : null;
    }

    /** @return array<int,string> plaintext codes (shown ONCE); stored hashed. Replaces the previous set. */
    public static function regenerateCodes(User $user): array
    {
        $count = (int) Settings::get('account_security.recovery_code_count', 10);
        $codes = [];
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $raw = strtolower(Str::random(5).Str::random(5));
            $raw = preg_replace('/[^a-z0-9]/', 'x', $raw);
            $codes[] = substr($raw, 0, 5).'-'.substr($raw, 5, 5);
            $rows[] = ['user_id' => $user->id, 'code_hash' => Hash::make($raw, ['rounds' => 10]), 'created_at' => now()];
        }
        DB::transaction(function () use ($user, $rows) {
            UserRecoveryCode::where('user_id', $user->id)->delete();
            UserRecoveryCode::insert($rows);
            DB::table('users')->where('id', $user->id)->update(['recovery_codes_generated_at' => now()]);
        });
        $user->recovery_codes_generated_at = now();

        return $codes;
    }

    public static function remainingCodes(User $user): int
    {
        return UserRecoveryCode::where('user_id', $user->id)->whereNull('used_at')->count();
    }

    /** Create a short-lived single-use sign-in challenge. Returns the plaintext token. */
    public static function createChallenge(User $user, ?string $client, ?string $ip): string
    {
        $token = Str::random(64);
        TwoFactorChallenge::create([
            'token_hash' => hash('sha256', $token),
            'user_id' => $user->id,
            'attempts' => 0,
            'client' => $client,
            'ip' => $ip,
            'expires_at' => now()->addMinutes((int) Settings::get('account_security.challenge_ttl_minutes', 5)),
            'created_at' => now(),
        ]);
        // housekeeping: drop this user's stale challenges
        TwoFactorChallenge::where('user_id', $user->id)->where('expires_at', '<', now()->subDay())->delete();

        return $token;
    }

    public static function findChallenge(string $token): ?TwoFactorChallenge
    {
        if (strlen($token) < 20) {
            return null;
        }

        return TwoFactorChallenge::where('token_hash', hash('sha256', $token))->first();
    }

    public static function disable(User $user): void
    {
        DB::transaction(function () use ($user) {
            DB::table('users')->where('id', $user->id)->update([
                'two_factor_secret' => null, 'two_factor_pending_secret' => null, 'two_factor_enabled_at' => null,
                'two_factor_last_step' => null, 'recovery_codes_generated_at' => null,
            ]);
            UserRecoveryCode::where('user_id', $user->id)->delete();
        });
        $user->refresh();
    }
}
