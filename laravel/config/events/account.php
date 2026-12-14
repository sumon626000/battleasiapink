<?php

// Foundation (M00) — account events. Emit with Events::emit('account.welcome', $userId, [...], $idempotencyKey).
// Variables are substituted as {{name}} in subject/body (HTML-escaped in email bodies).
return [
    'account.welcome' => [
        'category' => 'account',
        'essential' => false,
        'label' => 'Welcome',
        'variables' => ['name'],
        'default_subject' => 'Welcome to Battle Asia, {{name}}!',
        'default_body' => "Your account is ready. Complete your profile, join your first match and start earning BAC rewards.",
        'cta_url' => 'https://battleasia.gg/user/play',
        'cta_label' => 'Play your first match',
    ],
    'account.password_changed' => [
        'category' => 'account',
        'essential' => true,
        'label' => 'Password changed',
        'variables' => ['name', 'time', 'ip'],
        'default_subject' => 'Your Battle Asia password was changed',
        'default_body' => "Hi {{name}}, your password was changed on {{time}} from IP {{ip}}.\n\nIf this wasn't you, reset your password immediately and contact support.",
        'cta_url' => 'https://battleasia.gg/auth/forgot-password',
        'cta_label' => 'Secure my account',
    ],
    'account.new_device_login' => [
        'category' => 'account',
        'essential' => true,
        'label' => 'New device sign-in',
        'variables' => ['name', 'device', 'location', 'ip', 'time'],
        'default_subject' => 'New sign-in to your Battle Asia account',
        'default_body' => "Hi {{name}}, we noticed a sign-in from a new device: {{device}} ({{location}}, IP {{ip}}) on {{time}}.\n\nIf this was you, no action is needed. Otherwise sign out that session and change your password.",
        'cta_url' => 'https://battleasia.gg/user/account/profile',
        'cta_label' => 'Review sessions',
    ],
    'account.session_revoked' => [
        'category' => 'account',
        'essential' => true,
        'label' => 'Session signed out',
        'variables' => ['name', 'device', 'time'],
        'default_subject' => 'A session was signed out of your account',
        'default_body' => "Hi {{name}}, the session on {{device}} was signed out on {{time}}.",
        'cta_url' => 'https://battleasia.gg/user/account/profile',
        'cta_label' => 'Review sessions',
    ],
];
