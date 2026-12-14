<?php

// Module 16 — account/security events (the four base account.* events live in account.php, foundation).
// Never pass secrets (codes, PINs, passwords, TOTP secrets) as variables.
$sec = 'https://battleasia.gg/user/account/security';
$ses = 'https://battleasia.gg/user/account/sessions';

return [
    'account.two_factor_enabled' => [
        'category' => 'account', 'essential' => true, 'label' => 'Two-factor enabled',
        'variables' => ['name', 'time', 'ip'],
        'default_subject' => 'Two-factor authentication is now on',
        'default_body' => "Hi {{name}}, two-factor authentication was turned on for your account on {{time}} (IP {{ip}}).\n\nKeep your recovery codes somewhere safe. If this wasn't you, contact support immediately.",
        'cta_url' => $sec, 'cta_label' => 'Review security',
    ],
    'account.two_factor_disabled' => [
        'category' => 'account', 'essential' => true, 'label' => 'Two-factor disabled',
        'variables' => ['name', 'time', 'ip'],
        'default_subject' => 'Two-factor authentication was turned off',
        'default_body' => "Hi {{name}}, two-factor authentication was turned off for your account on {{time}} (IP {{ip}}).\n\nIf this wasn't you, change your password and contact support.",
        'cta_url' => $sec, 'cta_label' => 'Secure my account',
    ],
    'account.recovery_codes_regenerated' => [
        'category' => 'account', 'essential' => true, 'label' => 'Recovery codes regenerated',
        'variables' => ['name', 'time'],
        'default_subject' => 'New recovery codes were generated',
        'default_body' => 'Hi {{name}}, a new set of recovery codes was generated on {{time}}. Your old codes no longer work.',
        'cta_url' => $sec, 'cta_label' => 'Review security',
    ],
    'account.wallet_pin_changed' => [
        'category' => 'account', 'essential' => true, 'label' => 'Wallet PIN changed',
        'variables' => ['name', 'action', 'time'],
        'default_subject' => 'Your wallet PIN was {{action}}',
        'default_body' => "Hi {{name}}, your wallet PIN was {{action}} on {{time}}.\n\nIf this wasn't you, lock your account and contact support.",
        'cta_url' => $sec, 'cta_label' => 'Review security',
    ],
    'account.phone_changed' => [
        'category' => 'account', 'essential' => true, 'label' => 'Phone number verified/changed',
        'variables' => ['name', 'phone', 'time'],
        'default_subject' => 'Your phone number was verified',
        'default_body' => 'Hi {{name}}, the phone number {{phone}} was verified on your account on {{time}}.',
        'cta_url' => $sec, 'cta_label' => 'Review security',
    ],
    'account.email_changed' => [
        'category' => 'account', 'essential' => true, 'label' => 'Email address changed',
        'variables' => ['name', 'email', 'time'],
        'default_subject' => 'Your email address was changed',
        'default_body' => "Hi {{name}}, your account email was changed to {{email}} on {{time}}.\n\nIf this wasn't you, contact support immediately.",
        'cta_url' => $sec, 'cta_label' => 'Review security',
    ],
    'account.profile_completed' => [
        'category' => 'account', 'essential' => false, 'label' => 'Profile completed',
        'variables' => ['name', 'reward'],
        'default_subject' => 'Your profile is 100% complete',
        'default_body' => 'Nice work {{name}}! Your profile is complete. {{reward}}',
        'cta_url' => 'https://battleasia.gg/user/account/profile', 'cta_label' => 'View profile',
    ],
    'account.locked' => [
        'category' => 'account', 'essential' => true, 'label' => 'Account locked',
        'variables' => ['name', 'time', 'reason'],
        'default_subject' => 'Your Battle Asia account was locked',
        'default_body' => "Hi {{name}}, your account was locked on {{time}} ({{reason}}). All sessions were signed out.\n\nTo unlock it, reset your password with the link below or contact support.",
        'cta_url' => 'https://battleasia.gg/auth/forgot-password', 'cta_label' => 'Reset password',
    ],
    'account.recovered' => [
        'category' => 'account', 'essential' => true, 'label' => 'Account recovered / unlocked',
        'variables' => ['name', 'time'],
        'default_subject' => 'Your Battle Asia account was unlocked',
        'default_body' => 'Hi {{name}}, your account was unlocked on {{time}}. Review your sessions and security settings.',
        'cta_url' => $ses, 'cta_label' => 'Review sessions',
    ],
    'account.suspicious_login' => [
        'category' => 'account', 'essential' => true, 'label' => 'Suspicious sign-in attempts',
        'variables' => ['name', 'count', 'ip', 'time'],
        'default_subject' => 'Failed sign-in attempts on your account',
        'default_body' => "Hi {{name}}, we blocked {{count}} failed sign-in attempts to your account (last from IP {{ip}} on {{time}}).\n\nIf this wasn't you, consider turning on two-factor authentication.",
        'cta_url' => $sec, 'cta_label' => 'Turn on 2FA',
    ],
    'account.unknown_device_reported' => [
        'category' => 'account', 'essential' => true, 'label' => 'Unknown device reported',
        'variables' => ['name', 'device', 'time'],
        'default_subject' => 'You reported an unknown device',
        'default_body' => 'Hi {{name}}, you reported {{device}} as unknown on {{time}}. We signed it out. Change your password now to be safe.',
        'cta_url' => $sec, 'cta_label' => 'Change password',
    ],
    'account.data_export_ready' => [
        'category' => 'account', 'essential' => true, 'label' => 'Data export ready',
        'variables' => ['name', 'expires'],
        'default_subject' => 'Your Battle Asia data export is ready',
        'default_body' => 'Hi {{name}}, your data export is ready to download until {{expires}}. Sign in to download it.',
        'cta_url' => 'https://battleasia.gg/user/account/privacy', 'cta_label' => 'Download export',
    ],
    'account.deletion_requested' => [
        'category' => 'account', 'essential' => true, 'label' => 'Account deletion requested',
        'variables' => ['name', 'time'],
        'default_subject' => 'We received your account deletion request',
        'default_body' => 'Hi {{name}}, we received your request to delete your account on {{time}}. Our team will review it. You can cancel it any time before it is processed.',
        'cta_url' => 'https://battleasia.gg/user/account/privacy', 'cta_label' => 'View request',
    ],
    'account.deletion_reviewed' => [
        'category' => 'account', 'essential' => true, 'label' => 'Account deletion reviewed',
        'variables' => ['name', 'status', 'note'],
        'default_subject' => 'Your account deletion request was {{status}}',
        'default_body' => 'Hi {{name}}, your account deletion request was {{status}}. {{note}}',
    ],
];
