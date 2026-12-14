<?php

// W4 — admin / staff account security events (admin.battleasia.gg). Essential: users cannot opt out.
// Never pass secrets (codes, passwords, TOTP secrets) as variables.
$sec = 'https://admin.battleasia.gg/account/security';

return [
    'admin.two_factor_enabled' => [
        'category' => 'account', 'essential' => true, 'label' => 'Admin 2FA enabled',
        'variables' => ['name', 'time', 'ip'],
        'default_subject' => 'Two-factor authentication is on for your staff account',
        'default_body' => "Hi {{name}}, two-factor authentication was turned on for your Battle Asia staff account on {{time}} (IP {{ip}}). Other admin sessions were signed out.\n\nKeep your recovery codes somewhere safe. If this wasn't you, contact a super admin immediately.",
        'cta_url' => $sec, 'cta_label' => 'Review admin security',
    ],
    'admin.two_factor_disabled' => [
        'category' => 'account', 'essential' => true, 'label' => 'Admin 2FA disabled',
        'variables' => ['name', 'time', 'ip'],
        'default_subject' => 'Two-factor authentication was turned off for your staff account',
        'default_body' => "Hi {{name}}, two-factor authentication was turned off for your Battle Asia staff account on {{time}} (IP {{ip}}).\n\nIf this wasn't you, contact a super admin immediately.",
        'cta_url' => $sec, 'cta_label' => 'Secure my account',
    ],
    'admin.two_factor_reset' => [
        'category' => 'account', 'essential' => true, 'label' => 'Admin 2FA reset by a super admin',
        'variables' => ['name', 'time', 'by'],
        'default_subject' => 'Your staff two-factor authentication was reset',
        'default_body' => "Hi {{name}}, two-factor authentication on your Battle Asia staff account was reset by {{by}} on {{time}}. All your sessions were signed out.\n\nSign in again and set up your authenticator. If you did not ask for this, contact a super admin.",
        'cta_url' => $sec, 'cta_label' => 'Set up 2FA',
    ],
    'admin.recovery_codes_regenerated' => [
        'category' => 'account', 'essential' => true, 'label' => 'Admin recovery codes regenerated',
        'variables' => ['name', 'time'],
        'default_subject' => 'New admin recovery codes were generated',
        'default_body' => 'Hi {{name}}, a new set of recovery codes was generated for your staff account on {{time}}. Your old codes no longer work.',
        'cta_url' => $sec, 'cta_label' => 'Review admin security',
    ],
    'admin.new_device_login' => [
        'category' => 'account', 'essential' => true, 'label' => 'Admin sign-in from a new device',
        'variables' => ['name', 'device', 'location', 'ip', 'time', 'method'],
        'default_subject' => 'New device signed in to the Battle Asia admin panel',
        'default_body' => "Hi {{name}}, your staff account signed in to the admin panel from a new device: {{device}} ({{location}}, IP {{ip}}) on {{time}} using {{method}}.\n\nIf this wasn't you, sign that session out and change your password now.",
        'cta_url' => $sec, 'cta_label' => 'Review admin sessions',
    ],
    'admin.session_revoked' => [
        'category' => 'account', 'essential' => true, 'label' => 'Admin session signed out by a super admin',
        'variables' => ['name', 'device', 'time', 'by'],
        'default_subject' => 'An admin session on your staff account was signed out',
        'default_body' => 'Hi {{name}}, your admin session on {{device}} was signed out by {{by}} on {{time}}.',
        'cta_url' => $sec, 'cta_label' => 'Review admin sessions',
    ],
    'admin.login_lockout' => [
        'category' => 'account', 'essential' => true, 'label' => 'Admin account temporarily locked',
        'variables' => ['name', 'count', 'minutes', 'ip', 'time'],
        'default_subject' => 'Your staff account was temporarily locked',
        'default_body' => "Hi {{name}}, there were {{count}} failed sign-in attempts on your Battle Asia staff account (last from IP {{ip}}) so admin sign-in is blocked for {{minutes}} minutes ({{time}}).\n\nIf this wasn't you, tell a super admin and change your password.",
        'cta_url' => $sec, 'cta_label' => 'Review admin security',
    ],
];
