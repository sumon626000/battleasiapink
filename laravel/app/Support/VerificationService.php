<?php

namespace App\Support;

use App\Mail\PasswordResetCodeMail;
use App\Mail\VerificationCodeMail;
use App\Models\User;
use App\Models\VerificationCode;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * 6-digit email OTP codes for signup / reset (mirrors the Node flow).
 * Codes expire in 15 minutes; max 5 attempts per code.
 */
class VerificationService
{
    public const TTL_MINUTES = 15;

    public const MAX_ATTEMPTS = 5;

    public static function save(string $email, string $type): void
    {
        $email = strtolower(trim($email));
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        VerificationCode::where('email', $email)->where('type', $type)->delete();
        VerificationCode::create([
            'email' => $email,
            'code' => $code,
            'type' => $type,
            'attempts' => 0,
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);

        self::deliver($email, $type, $code);
    }

    /**
     * @return array{ok: bool, status?: int, message?: string}
     */
    public static function check(string $email, string $type, string $code, bool $consume): array
    {
        $email = strtolower(trim($email));
        $row = VerificationCode::where('email', $email)
            ->where('type', $type)
            ->orderByDesc('id')
            ->first();

        if (! $row) {
            return ['ok' => false, 'status' => 400, 'message' => 'Invalid or expired verification code'];
        }
        if ($row->expires_at->isPast()) {
            $row->delete();

            return ['ok' => false, 'status' => 400, 'message' => 'Invalid or expired verification code'];
        }
        if ((int) $row->attempts >= self::MAX_ATTEMPTS) {
            return ['ok' => false, 'status' => 429, 'message' => 'Too many attempts. Request a new code.'];
        }

        if (! hash_equals($row->code, trim($code))) {
            $row->increment('attempts');

            return ['ok' => false, 'status' => 400, 'message' => 'Invalid or expired verification code'];
        }

        if ($consume) {
            VerificationCode::where('email', $email)->where('type', $type)->delete();
        }

        return ['ok' => true];
    }

    private static function deliver(string $email, string $type, string $code): void
    {
        if (config('battleasia.log_auth_codes')) {
            Log::info("[auth-code] type={$type} email={$email} code={$code}");
        }

        try {
            $name = User::where('email', $email)->value('display_name') ?: null;
            $mailable = $type === 'reset'
                ? new PasswordResetCodeMail($code, $name, self::TTL_MINUTES)
                : new VerificationCodeMail($code, $name, self::TTL_MINUTES);
            Mail::to($email)->send($mailable);
        } catch (Throwable $e) {
            Log::warning('verification mail failed: '.$e->getMessage());
        }
    }
}
