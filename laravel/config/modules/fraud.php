<?php

// Module 20 — Fraud & risk center. Read with Settings::get('fraud.<key>'). Shared IP / device signals alone never
// trigger an automatic ban: there is no automatic ban at all; scores only rank the review queue, and an IP-only score
// is capped below the "review" level.
$w = function (string $key, string $label, int $default, string $help = '') {
    return ['key' => "w_{$key}", 'type' => 'int', 'label' => $label, 'default' => $default, 'min' => 0, 'max' => 100, 'group' => 'Signal weights', 'help' => $help];
};

return [
    'label' => 'Fraud & risk center',
    'description' => 'Risk signal weights, thresholds and windows for the unified fraud queue. Staff decide; nothing is banned automatically.',
    'group' => 'Money',
    'order' => 90,
    'can_disable' => false,
    'permission' => 'fraud.act',
    'fields' => [
        ['key' => 'level_watch', 'type' => 'int', 'label' => 'Score for "watch"', 'default' => 15, 'min' => 1, 'max' => 100, 'group' => 'Thresholds'],
        ['key' => 'level_review', 'type' => 'int', 'label' => 'Score for "review"', 'default' => 35, 'min' => 1, 'max' => 100, 'group' => 'Thresholds'],
        ['key' => 'level_high', 'type' => 'int', 'label' => 'Score for "high"', 'default' => 60, 'min' => 1, 'max' => 100, 'group' => 'Thresholds'],
        ['key' => 'ip_only_cap', 'type' => 'int', 'label' => 'Max score from IP signals alone', 'default' => 14, 'min' => 0, 'max' => 100, 'group' => 'Thresholds', 'locked' => false,
            'help' => 'Same-IP alone is not a ban reason (CGNAT, cafés, CDN). Without any non-IP signal the score never exceeds this value.'],
        ['key' => 'window_days', 'type' => 'int', 'label' => 'Signal window (days)', 'default' => 30, 'min' => 1, 'max' => 365, 'group' => 'Windows'],
        ['key' => 'failed_login_threshold', 'type' => 'int', 'label' => 'Failed sign-ins (24 h) to flag', 'default' => 8, 'min' => 1, 'max' => 1000, 'group' => 'Windows'],
        ['key' => 'country_hop_threshold', 'type' => 'int', 'label' => 'Distinct sign-in countries to flag', 'default' => 3, 'min' => 2, 'max' => 50, 'group' => 'Windows'],
        ['key' => 'shared_ip_max_users', 'type' => 'int', 'label' => 'Ignore IPs shared by more than N accounts', 'default' => 15, 'min' => 2, 'max' => 1000, 'group' => 'Windows',
            'help' => 'IPs used by many accounts (carrier NAT, CDN edge) are treated as public and ignored.'],
        $w('failed_logins', 'Many failed sign-ins', 10),
        $w('suspicious_login', 'Suspicious sign-in alert (M16)', 10),
        $w('country_hop', 'Sign-ins from many countries', 10),
        $w('reported_session', '"This wasn\'t me" session report (M16)', 15),
        $w('locked', 'Account currently locked (M16)', 10),
        $w('shared_device', 'Device shared with another account (per account)', 12, 'Real device ids only (X-Device-Id sent by the apps). Browser/OS fingerprints and IP+UA fallbacks are ignored.'),
        $w('shared_phone', 'Phone shared with another account (per account)', 20),
        $w('shared_uid', 'Game UID shared with another account (per account)', 20),
        $w('shared_payment', 'Payment account shared with another account (per account)', 20),
        $w('shared_ip', 'IP shared with another account (per account)', 3, 'Weak signal; capped by "Max score from IP signals alone".'),
        $w('mission_held', 'Held / rejected mission claims (M03, each)', 6),
        $w('wallet_hold', 'Wallet security holds (M06, each)', 6),
        $w('referral_flag', 'Referral risk flags (M10, scaled by flag weight)', 1, 'Points = flag weight x this factor / 10.'),
        $w('open_case', 'Open fraud case', 10),
        ['key' => 'per_signal_cap', 'type' => 'int', 'label' => 'Max points from one signal', 'default' => 40, 'min' => 1, 'max' => 100, 'group' => 'Thresholds'],
        ['key' => 'queue_min_level', 'type' => 'select', 'label' => 'Show in risk queue from level', 'default' => 'watch',
            'options' => ['watch' => 'Watch', 'review' => 'Review', 'high' => 'High'], 'group' => 'Thresholds'],
        ['key' => 'lock_requires_password', 'type' => 'bool', 'label' => 'Locking/unlocking from a case needs the admin password', 'default' => true, 'group' => 'Actions', 'locked' => true],
        ['key' => 'notify_user_on_hold', 'type' => 'bool', 'label' => 'Tell the player when a wallet hold / verification is required', 'default' => true, 'group' => 'Actions'],
    ],
];
