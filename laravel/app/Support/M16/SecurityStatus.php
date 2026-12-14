<?php

namespace App\Support\M16;

use App\Models\User;
use App\Support\Settings;
use App\Support\Sms;

/** Module 16B — security checklist derived only from server records (never from client toggles). */
class SecurityStatus
{
    public const LABELS = [
        'strong_password' => 'Strong password', 'recovery_codes' => 'Recovery codes', 'two_factor' => 'Two-factor authentication',
        'phone' => 'Phone verification', 'email' => 'Email verification', 'wallet_pin' => 'Wallet PIN',
        'login_alerts' => 'Login alerts', 'device_review' => 'Device review',
    ];

    /** @return array<string,mixed> */
    public static function build(User $u): array
    {
        $applicable = (array) Settings::get('account_security.checklist_items', array_keys(self::LABELS));
        $reviewDays = (int) Settings::get('account_security.device_review_days', 90);
        $twoFa = TwoFactor::enabled($u);
        $codesLeft = $twoFa || $u->recovery_codes_generated_at ? TwoFactor::remainingCodes($u) : 0;
        $items = [];
        foreach (array_keys(self::LABELS) as $key) {
            if (! in_array($key, $applicable, true)) {
                continue;
            }
            [$status, $detail, $action] = match ($key) {
                'strong_password' => $u->password_strength_ok === null
                    ? ['unknown', 'Update your password so we can check its strength', 'change_password']
                    : ($u->password_strength_ok ? ['done', $u->password_changed_at ? 'Last changed '.$u->password_changed_at->toDateString() : 'Meets the password policy', 'change_password']
                        : ['todo', 'Your password does not meet the current policy', 'change_password']),
                'recovery_codes' => ! $twoFa
                    ? ['todo', 'Available after you turn on two-factor authentication', 'two_factor']
                    : ($codesLeft > 0 ? ['done', "{$codesLeft} unused codes left", 'recovery_codes'] : ['todo', 'All recovery codes used — generate a new set', 'recovery_codes']),
                'two_factor' => $twoFa ? ['done', 'Authenticator app enabled', 'two_factor'] : ['todo', 'Protect sign-in with an authenticator app', 'two_factor'],
                'phone' => ProfileCompletion::phoneVerified($u) ? ['done', 'Verified', 'phone']
                    : (Sms::available() ? ['todo', 'Verify your phone number', 'phone'] : ['unavailable', 'Phone verification is currently unavailable', 'phone']),
                'email' => $u->email_verified ? ['done', 'Verified', 'email'] : ['todo', 'Verify your email address', 'email'],
                'wallet_pin' => WalletPin::has($u) ? ['done', 'Required for withdraw and transfer', 'wallet_pin']
                    : ((bool) Settings::get('account_security.wallet_pin_enabled', true) ? ['todo', 'Add a PIN for withdraw and transfer', 'wallet_pin'] : ['unavailable', 'Wallet PIN is turned off', 'wallet_pin']),
                'login_alerts' => $u->login_alerts !== false ? ['done', 'You get an alert for new-device sign-ins', 'login_alerts'] : ['todo', 'Turn on new-device sign-in alerts', 'login_alerts'],
                'device_review' => $u->devices_reviewed_at && $u->devices_reviewed_at->gte(now()->subDays($reviewDays))
                    ? ['done', 'Reviewed '.$u->devices_reviewed_at->toDateString(), 'sessions'] : ['todo', 'Review your signed-in devices', 'sessions'],
            };
            $items[] = ['key' => $key, 'label' => self::LABELS[$key], 'status' => $status, 'done' => $status === 'done', 'detail' => $detail, 'action' => $action];
        }
        $counted = array_values(array_filter($items, fn ($i) => $i['status'] !== 'unavailable'));
        $done = count(array_filter($counted, fn ($i) => $i['done']));

        return [
            'completed' => $done,
            'total' => count($counted),
            'percent' => count($counted) ? (int) floor($done * 100 / count($counted)) : 100,
            'items' => $items,
            'note' => 'A complete checklist improves your protection but is not a guarantee of security.',
            'twoFactor' => [
                'enabled' => $twoFa,
                'enabledAt' => optional($u->two_factor_enabled_at)->toIso8601String(),
                'allowed' => (bool) Settings::get('account_security.two_factor_allowed', true),
                'pending' => ! $twoFa && ! empty($u->two_factor_pending_secret),
                'recoveryCodesLeft' => $codesLeft,
                'recoveryCodesGeneratedAt' => optional($u->recovery_codes_generated_at)->toIso8601String(),
            ],
            'walletPin' => [
                'set' => WalletPin::has($u),
                'setAt' => optional($u->wallet_pin_set_at)->toIso8601String(),
                'length' => (int) Settings::get('account_security.wallet_pin_length', 6),
                'featureEnabled' => (bool) Settings::get('account_security.wallet_pin_enabled', true),
                'lockedUntil' => $u->wallet_pin_locked_until && $u->wallet_pin_locked_until->isFuture() ? $u->wallet_pin_locked_until->toIso8601String() : null,
            ],
            'phone' => [
                'verified' => ProfileCompletion::phoneVerified($u),
                'masked' => Mask::phone((string) $u->country_code, (string) $u->mobile_no),
                'smsAvailable' => Sms::available(),
            ],
            'email' => ['verified' => (bool) $u->email_verified, 'masked' => Mask::email((string) $u->email)],
            'loginAlerts' => $u->login_alerts !== false,
            'devicesReviewedAt' => optional($u->devices_reviewed_at)->toIso8601String(),
            'passwordChangedAt' => optional($u->password_changed_at)->toIso8601String(),
            'passwordPolicy' => PasswordPolicy::rules(),
            'locked' => (bool) $u->locked_at,
        ];
    }
}
