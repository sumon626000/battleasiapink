<?php

namespace App\Http\Controllers\Api\M16;

use App\Http\Controllers\Controller;
use App\Mail\VerificationCodeMail;
use App\Models\AccountOtp;
use App\Models\User;
use App\Support\Events;
use App\Support\M16\Device;
use App\Support\M16\Mask;
use App\Support\M16\PersonalInfo;
use App\Support\M16\ProfileCompletion;
use App\Support\M16\SecurityLog;
use App\Support\M16\SecurityStatus;
use App\Support\M16\StepUp;
use App\Support\M16\Totp;
use App\Support\M16\TwoFactor;
use App\Support\M16\WalletPin;
use App\Support\Settings;
use App\Support\Sms;
use App\Support\UserSerializer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/** Module 16B — security dashboard + 2FA, recovery codes, wallet PIN, phone and email verification. */
class SecurityController extends Controller
{
    private function me(Request $request): User
    {
        return User::findOrFail($request->attributes->get('authUser')->id);
    }

    private function emit(string $event, User $u, array $data = [], ?string $key = null): void
    {
        try {
            Events::emit($event, (int) $u->id, $data + ['time' => now()->toDayDateTimeString().' UTC'], $key);
        } catch (Throwable $e) {
            Log::warning("{$event} emit failed: ".$e->getMessage());
        }
    }

    // GET /api/v2/account/security
    public function show(Request $request): JsonResponse
    {
        $u = $this->me($request);

        return response()->json(['status' => true, 'data' => SecurityStatus::build($u) + ['stepUpActive' => StepUp::active($request, $u)]]);
    }

    // POST /api/v2/account/security/step-up {password|code}
    public function stepUp(Request $request): JsonResponse
    {
        $u = $this->me($request);
        if ($deny = StepUp::require($request, $u, true)) {
            return $deny;
        }

        return response()->json(['status' => true, 'message' => 'Confirmed', 'windowMinutes' => (int) Settings::get('account_security.stepup_window_minutes', 5)]);
    }

    // ---------------------------------------------------------------- 2FA

    // POST /api/v2/account/2fa/setup  (step-up)
    public function twoFactorSetup(Request $request): JsonResponse
    {
        $u = $this->me($request);
        if (TwoFactor::enabled($u)) {
            return response()->json(['status' => false, 'message' => 'Two-factor is already on'], 409);
        }
        if (! (bool) Settings::get('account_security.two_factor_allowed', true)) {
            return response()->json(['status' => false, 'message' => 'Two-factor enrollment is currently disabled'], 403);
        }
        if ($deny = StepUp::require($request, $u)) {
            return $deny;
        }
        $secret = Totp::generateSecret();
        $u->two_factor_pending_secret = Crypt::encryptString($secret);
        $u->save();
        $issuer = (string) Settings::get('account_security.totp_issuer', 'BattleAsia');

        return response()->json(['status' => true, 'data' => [
            'secret' => $secret, // shown only to the owner during enrollment
            'otpauthUri' => Totp::uri($secret, (string) $u->email, $issuer),
            'issuer' => $issuer,
            'account' => (string) $u->email,
        ]]);
    }

    // POST /api/v2/account/2fa/confirm {code}
    public function twoFactorConfirm(Request $request): JsonResponse
    {
        $u = $this->me($request);
        if (TwoFactor::enabled($u)) {
            return response()->json(['status' => false, 'message' => 'Two-factor is already on'], 409);
        }
        $secret = TwoFactor::secret($u, true);
        if (! $secret) {
            return response()->json(['status' => false, 'message' => 'Start the setup first'], 409);
        }
        $step = Totp::verify($secret, (string) $request->input('code', ''));
        if ($step === null) {
            return response()->json(['status' => false, 'message' => 'That code is not valid. Check the time on your phone and try again.', 'errors' => ['code' => 'Invalid code']], 422);
        }
        DB::table('users')->where('id', $u->id)->update([
            'two_factor_secret' => Crypt::encryptString($secret), 'two_factor_pending_secret' => null,
            'two_factor_enabled_at' => now(), 'two_factor_last_step' => $step,
        ]);
        $u->refresh();
        $codes = TwoFactor::regenerateCodes($u);
        SecurityLog::event((int) $u->id, 'two_factor_enabled', 'warning', [], $request);
        $this->emit('account.two_factor_enabled', $u, ['ip' => Device::maskIp($request->ip())]);
        StepUp::forget($request, $u);

        return response()->json(['status' => true, 'message' => 'Two-factor authentication is on', 'data' => [
            'recoveryCodes' => $codes, 'security' => SecurityStatus::build($u->fresh()),
        ]]);
    }

    // POST /api/v2/account/2fa/disable {password, code}  — always both: password AND (TOTP or recovery code)
    public function twoFactorDisable(Request $request): JsonResponse
    {
        $u = $this->me($request);
        if (! TwoFactor::enabled($u)) {
            return response()->json(['status' => false, 'message' => 'Two-factor is not on'], 409);
        }
        $limiter = 'm16:2fa-disable:'.$u->id;
        if (RateLimiter::tooManyAttempts($limiter, 5)) {
            return response()->json(['status' => false, 'message' => 'Too many attempts. Try again later.', 'retryAfter' => RateLimiter::availableIn($limiter)], 429);
        }
        if (! Hash::check((string) $request->input('password', ''), $u->password)) {
            RateLimiter::hit($limiter, 900);

            return response()->json(['status' => false, 'message' => 'Incorrect password', 'reauthRequired' => true, 'errors' => ['password' => 'Incorrect']], 403);
        }
        $method = TwoFactor::verifyAny($u, (string) $request->input('code', ''));
        if (! $method) {
            RateLimiter::hit($limiter, 900);

            return response()->json(['status' => false, 'message' => 'Invalid authenticator or recovery code', 'reauthRequired' => true, 'errors' => ['code' => 'Invalid code']], 403);
        }
        RateLimiter::clear($limiter);
        TwoFactor::disable($u);
        StepUp::forget($request, $u);
        SecurityLog::event((int) $u->id, 'two_factor_disabled', 'critical', ['via' => $method], $request);
        $this->emit('account.two_factor_disabled', $u, ['ip' => Device::maskIp($request->ip())]);

        return response()->json(['status' => true, 'message' => 'Two-factor authentication is off', 'data' => SecurityStatus::build($u->fresh())]);
    }

    // GET /api/v2/account/recovery-codes  (counts only — codes are never shown again)
    public function recoveryStatus(Request $request): JsonResponse
    {
        $u = $this->me($request);

        return response()->json(['status' => true, 'data' => [
            'remaining' => TwoFactor::remainingCodes($u),
            'total' => (int) Settings::get('account_security.recovery_code_count', 10),
            'generatedAt' => optional($u->recovery_codes_generated_at)->toIso8601String(),
        ]]);
    }

    // POST /api/v2/account/recovery-codes/regenerate  (step-up)
    public function recoveryRegenerate(Request $request): JsonResponse
    {
        $u = $this->me($request);
        if (! TwoFactor::enabled($u)) {
            return response()->json(['status' => false, 'message' => 'Turn on two-factor first'], 409);
        }
        if ($deny = StepUp::require($request, $u)) {
            return $deny;
        }
        $codes = TwoFactor::regenerateCodes($u);
        SecurityLog::event((int) $u->id, 'recovery_codes_regenerated', 'warning', [], $request);
        $this->emit('account.recovery_codes_regenerated', $u);

        return response()->json(['status' => true, 'data' => ['recoveryCodes' => $codes]]);
    }

    // ---------------------------------------------------------------- wallet PIN

    // POST /api/v2/account/wallet-pin {pin, pinConfirm}  (step-up) — set or change
    public function pinSet(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $had = WalletPin::has($u);
        if (! $had && ! (bool) Settings::get('account_security.wallet_pin_enabled', true)) {
            return response()->json(['status' => false, 'message' => 'Wallet PIN is currently unavailable'], 403);
        }
        $pin = (string) $request->input('pin', '');
        $len = (int) Settings::get('account_security.wallet_pin_length', 6);
        if (! WalletPin::validFormat($pin)) {
            return response()->json(['status' => false, 'message' => "Use {$len} digits that are not all the same or in sequence", 'errors' => ['pin' => 'Invalid PIN']], 422);
        }
        if ($request->exists('pinConfirm') && (string) $request->input('pinConfirm') !== $pin) {
            return response()->json(['status' => false, 'message' => 'PINs do not match', 'errors' => ['pinConfirm' => 'Mismatch']], 422);
        }
        if ($deny = StepUp::require($request, $u)) {
            return $deny;
        }
        DB::table('users')->where('id', $u->id)->update([
            'wallet_pin_hash' => Hash::make($pin), 'wallet_pin_set_at' => now(), 'wallet_pin_failed' => 0, 'wallet_pin_locked_until' => null,
        ]);
        $action = $had ? 'changed' : 'set';
        SecurityLog::event((int) $u->id, 'wallet_pin_'.$action, 'warning', [], $request);
        $this->emit('account.wallet_pin_changed', $u, ['action' => $action]);

        return response()->json(['status' => true, 'message' => $had ? 'Wallet PIN changed' : 'Wallet PIN set', 'data' => SecurityStatus::build($u->fresh())]);
    }

    // DELETE /api/v2/account/wallet-pin  (step-up)
    public function pinRemove(Request $request): JsonResponse
    {
        $u = $this->me($request);
        if (! WalletPin::has($u)) {
            return response()->json(['status' => false, 'message' => 'No wallet PIN is set'], 409);
        }
        if ($deny = StepUp::require($request, $u)) {
            return $deny;
        }
        DB::table('users')->where('id', $u->id)->update(['wallet_pin_hash' => null, 'wallet_pin_set_at' => null, 'wallet_pin_failed' => 0, 'wallet_pin_locked_until' => null]);
        SecurityLog::event((int) $u->id, 'wallet_pin_removed', 'critical', [], $request);
        $this->emit('account.wallet_pin_changed', $u, ['action' => 'removed']);

        return response()->json(['status' => true, 'message' => 'Wallet PIN removed', 'data' => SecurityStatus::build($u->fresh())]);
    }

    // ---------------------------------------------------------------- phone

    // POST /api/v2/account/phone/send {countryCode, mobileNo}  (step-up when replacing a verified phone)
    public function phoneSend(Request $request): JsonResponse
    {
        $u = $this->me($request);
        if (! Sms::available()) {
            return response()->json(['status' => false, 'smsUnavailable' => true, 'message' => 'Phone verification is currently unavailable'], 503);
        }
        $cc = preg_replace('/\D/', '', (string) $request->input('countryCode', $u->country_code));
        $mobile = ltrim(preg_replace('/\D/', '', (string) $request->input('mobileNo', $u->mobile_no)), '0');
        if (strlen($cc) < 1 || strlen($cc) > 4 || strlen($mobile) < 6 || strlen($mobile) > 14) {
            return response()->json(['status' => false, 'message' => 'Enter a valid phone number', 'errors' => ['mobileNo' => 'Invalid']], 422);
        }
        $target = $cc.$mobile;
        if (ProfileCompletion::phoneVerified($u) && $u->phone_verified_number !== $target) {
            if ($deny = StepUp::require($request, $u)) {
                return $deny;
            }
        }
        if (ProfileCompletion::phoneVerified($u) && $u->phone_verified_number === $target) {
            return response()->json(['status' => false, 'message' => 'This number is already verified'], 409);
        }
        if (User::where('phone_verified_number', $target)->where('id', '!=', $u->id)->exists()) {
            return response()->json(['status' => false, 'message' => 'This number is already verified on another account', 'errors' => ['mobileNo' => 'In use']], 409);
        }
        if ($wait = $this->otpThrottle($u, 'phone')) {
            return $wait;
        }
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $ttl = (int) Settings::get('account_security.phone_otp_ttl_minutes', 10);
        AccountOtp::where('user_id', $u->id)->where('purpose', 'phone')->whereNull('consumed_at')->delete();
        AccountOtp::create(['user_id' => $u->id, 'purpose' => 'phone', 'target' => $target, 'code_hash' => Hash::make($code),
            'attempts' => 0, 'expires_at' => now()->addMinutes($ttl), 'created_at' => now()]);
        $msg = str_replace(['{{code}}', '{{minutes}}'], [$code, (string) $ttl], (string) Settings::get('sms.otp_template', 'Your BattleAsia verification code is {{code}}.'));
        $sent = Sms::send($target, $msg);
        if (! $sent['ok']) {
            return response()->json(['status' => false, 'message' => 'We could not send the SMS. Try again later.'], 502);
        }

        return response()->json(['status' => true, 'message' => 'Code sent', 'data' => [
            'to' => Mask::phone($cc, $mobile), 'expiresIn' => $ttl * 60, 'resendIn' => (int) Settings::get('account_security.phone_otp_resend_seconds', 60),
        ]]);
    }

    // POST /api/v2/account/phone/verify {code}
    public function phoneVerify(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $otp = $this->checkOtp($u, 'phone', (string) $request->input('code', ''));
        if ($otp instanceof JsonResponse) {
            return $otp;
        }
        $target = $otp->target;
        if (User::where('phone_verified_number', $target)->where('id', '!=', $u->id)->exists()) {
            return response()->json(['status' => false, 'message' => 'This number is already verified on another account'], 409);
        }
        $countries = PersonalInfo::countries();
        // Split country code back out: prefer the user's current dial code when it prefixes the target.
        $cc = preg_replace('/\D/', '', (string) $u->country_code);
        if ($cc === '' || ! str_starts_with($target, $cc)) {
            $cc = '';
            foreach ($countries as $c) {
                $d = preg_replace('/\D/', '', $c[1]);
                if ($d !== '' && str_starts_with($target, $d) && strlen($d) > strlen($cc)) {
                    $cc = $d;
                }
            }
        }
        $mobile = substr($target, strlen($cc));
        $previous = $u->phone_verified_number;
        DB::table('users')->where('id', $u->id)->update([
            'country_code' => $cc, 'mobile_no' => $mobile, 'phone_verified_number' => $target, 'phone_verified_at' => now(),
        ]);
        $u->refresh();
        SecurityLog::event((int) $u->id, $previous ? 'phone_changed' : 'phone_verified', 'warning', ['phone' => Mask::phone($cc, $mobile)], $request);
        $this->emit('account.phone_changed', $u, ['phone' => Mask::phone($cc, $mobile)]);
        $reward = ProfileCompletion::sync($u);

        return response()->json(['status' => true, 'message' => 'Phone number verified', 'reward' => $reward, 'data' => SecurityStatus::build($u->fresh())]);
    }

    // ---------------------------------------------------------------- email

    // POST /api/v2/account/email/change {newEmail}  (step-up)
    public function emailChange(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $new = strtolower(trim((string) $request->input('newEmail', '')));
        if (! filter_var($new, FILTER_VALIDATE_EMAIL) || mb_strlen($new) > 191) {
            return response()->json(['status' => false, 'message' => 'Enter a valid email address', 'errors' => ['newEmail' => 'Invalid']], 422);
        }
        if ($new === strtolower((string) $u->email)) {
            return response()->json(['status' => false, 'message' => 'That is already your email', 'errors' => ['newEmail' => 'Same']], 422);
        }
        if (User::whereRaw('LOWER(email) = ?', [$new])->exists()) {
            return response()->json(['status' => false, 'message' => 'This email is already used by another account', 'errors' => ['newEmail' => 'In use']], 409);
        }
        if ($deny = StepUp::require($request, $u)) {
            return $deny;
        }
        if ($wait = $this->otpThrottle($u, 'email_change')) {
            return $wait;
        }
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $ttl = (int) Settings::get('account_security.email_change_ttl_minutes', 15);
        AccountOtp::where('user_id', $u->id)->where('purpose', 'email_change')->whereNull('consumed_at')->delete();
        AccountOtp::create(['user_id' => $u->id, 'purpose' => 'email_change', 'target' => $new, 'code_hash' => Hash::make($code),
            'attempts' => 0, 'expires_at' => now()->addMinutes($ttl), 'created_at' => now()]);
        if (config('battleasia.log_auth_codes')) {
            Log::info("[auth-code] type=email_change email={$new} code={$code}");
        }
        try {
            Mail::to($new)->send(new VerificationCodeMail($code, $u->display_name ?: $u->username, $ttl));
        } catch (Throwable $e) {
            Log::warning('email change mail failed: '.$e->getMessage());
        }

        return response()->json(['status' => true, 'message' => 'We sent a code to your new email', 'data' => ['to' => Mask::email($new), 'expiresIn' => $ttl * 60]]);
    }

    // POST /api/v2/account/email/verify {code}
    public function emailVerify(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $otp = $this->checkOtp($u, 'email_change', (string) $request->input('code', ''));
        if ($otp instanceof JsonResponse) {
            return $otp;
        }
        $new = $otp->target;
        if (User::whereRaw('LOWER(email) = ?', [$new])->where('id', '!=', $u->id)->exists()) {
            return response()->json(['status' => false, 'message' => 'This email is already used by another account'], 409);
        }
        $old = (string) $u->email;
        DB::table('users')->where('id', $u->id)->update(['email' => $new, 'email_verified' => true]);
        $u->refresh();
        SecurityLog::event((int) $u->id, 'email_changed', 'critical', ['from' => Mask::email($old), 'to' => Mask::email($new)], $request);
        $this->emit('account.email_changed', $u, ['email' => Mask::email($new)]);
        // Notice to the previous (verified) address as well — no secrets.
        try {
            Mail::raw('Your Battle Asia account email was changed to '.Mask::email($new).' on '.now()->toDayDateTimeString()." UTC.\n\nIf this wasn't you, contact support immediately.", function ($m) use ($old) {
                $m->to($old)->subject('Your Battle Asia email address was changed');
            });
        } catch (Throwable $e) {
            Log::warning('old email notice failed: '.$e->getMessage());
        }
        ProfileCompletion::sync($u);

        return response()->json(['status' => true, 'message' => 'Email changed', 'data' => SecurityStatus::build($u->fresh()),
            'user' => UserSerializer::serialize($u->fresh())]);
    }

    // ---------------------------------------------------------------- helpers

    private function otpThrottle(User $u, string $purpose): ?JsonResponse
    {
        $resend = (int) Settings::get('account_security.phone_otp_resend_seconds', 60);
        $last = AccountOtp::where('user_id', $u->id)->where('purpose', $purpose)->orderByDesc('id')->first();
        if ($last && $last->created_at && $last->created_at->gt(now()->subSeconds($resend))) {
            $wait = $resend - (int) $last->created_at->diffInSeconds(now());

            return response()->json(['status' => false, 'message' => "Please wait {$wait}s before requesting another code", 'retryAfter' => max(1, $wait)], 429)->header('Retry-After', (string) max(1, $wait));
        }
        $key = "m16:otp-send:{$purpose}:{$u->id}";
        if (RateLimiter::tooManyAttempts($key, (int) Settings::get('account_security.otp_send_per_hour', 5))) {
            return response()->json(['status' => false, 'message' => 'Too many codes requested. Try again later.', 'retryAfter' => RateLimiter::availableIn($key)], 429);
        }
        RateLimiter::hit($key, 3600);

        return null;
    }

    private function checkOtp(User $u, string $purpose, string $code): AccountOtp|JsonResponse
    {
        $otp = AccountOtp::where('user_id', $u->id)->where('purpose', $purpose)->whereNull('consumed_at')->orderByDesc('id')->first();
        if (! $otp || $otp->expires_at->isPast()) {
            return response()->json(['status' => false, 'message' => 'Code expired. Request a new one.'], 410);
        }
        $max = (int) Settings::get('account_security.otp_max_attempts', 5);
        if ((int) $otp->attempts >= $max) {
            return response()->json(['status' => false, 'message' => 'Too many attempts. Request a new code.'], 429);
        }
        if (! preg_match('/^\d{6}$/', trim($code)) || ! Hash::check(trim($code), $otp->code_hash)) {
            AccountOtp::whereKey($otp->id)->increment('attempts');

            return response()->json(['status' => false, 'message' => 'Incorrect code', 'attemptsLeft' => max(0, $max - (int) $otp->attempts - 1), 'errors' => ['code' => 'Incorrect']], 422);
        }
        if (AccountOtp::whereKey($otp->id)->whereNull('consumed_at')->update(['consumed_at' => now()]) !== 1) {
            return response()->json(['status' => false, 'message' => 'Code already used'], 410);
        }

        return $otp;
    }
}
