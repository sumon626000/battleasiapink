<?php

// Module 06 — Global BAC Coin & Wallet. Every business rule (limits, fees, hold rules, FX refresh) is editable in the
// Settings Hub; these are only defaults. Per-channel limits/fees live on the channel (admin Wallet -> Channels).
return [
    'label' => 'BAC wallet',
    'description' => 'Deposits, withdrawals, transfers, fees, limits, suspicious-transaction holds and exchange rates.',
    'group' => 'Money',
    'order' => 10,
    'can_disable' => false,
    'permission' => 'wallet.config',
    'fields' => [
        // ---- deposits ----
        ['key' => 'deposits_enabled', 'type' => 'bool', 'label' => 'Deposits enabled', 'default' => true, 'public' => true, 'group' => 'Deposits'],
        ['key' => 'deposit_min_bac', 'type' => 'decimal', 'label' => 'Minimum deposit (BAC)', 'default' => 50, 'min' => 0, 'max' => 10000000, 'scale' => 2, 'public' => true, 'group' => 'Deposits'],
        ['key' => 'deposit_max_bac', 'type' => 'decimal', 'label' => 'Maximum deposit (BAC, 0 = no limit)', 'default' => 100000, 'min' => 0, 'max' => 100000000, 'scale' => 2, 'public' => true, 'group' => 'Deposits'],
        ['key' => 'deposit_max_pending', 'type' => 'int', 'label' => 'Max pending deposits per user (0 = no limit)', 'default' => 5, 'min' => 0, 'max' => 100, 'group' => 'Deposits'],
        ['key' => 'deposit_allow_custom_amount', 'type' => 'bool', 'label' => 'Allow custom amounts (not only packages)', 'default' => true, 'public' => true, 'group' => 'Deposits'],
        ['key' => 'reward_coupon_max_bonus_bac', 'type' => 'decimal', 'label' => 'Max bonus from one reward coupon (BAC, 0 = no cap)', 'default' => 500, 'min' => 0, 'max' => 100000000, 'scale' => 2, 'group' => 'Deposits',
            'help' => 'Caps the bonus BAC a personal reward coupon (missions, spin, referral) adds to one top-up. Platform promo codes use their own max bonus.'],

        // ---- withdrawals ----
        ['key' => 'withdrawals_enabled', 'type' => 'bool', 'label' => 'Withdrawals enabled', 'default' => true, 'public' => true, 'group' => 'Withdrawals'],
        ['key' => 'withdraw_min_bac', 'type' => 'decimal', 'label' => 'Minimum withdrawal (BAC)', 'default' => 100, 'min' => 0, 'max' => 10000000, 'scale' => 2, 'public' => true, 'group' => 'Withdrawals'],
        ['key' => 'withdraw_max_bac', 'type' => 'decimal', 'label' => 'Maximum withdrawal (BAC, 0 = no limit)', 'default' => 50000, 'min' => 0, 'max' => 100000000, 'scale' => 2, 'public' => true, 'group' => 'Withdrawals'],
        ['key' => 'withdraw_daily_max_bac', 'type' => 'decimal', 'label' => 'Daily withdrawal total per user (BAC, 0 = no limit)', 'default' => 100000, 'min' => 0, 'max' => 100000000, 'scale' => 2, 'public' => true, 'group' => 'Withdrawals'],
        ['key' => 'withdraw_max_open', 'type' => 'int', 'label' => 'Open withdrawals per user (pending/processing/on hold; 0 = no limit)', 'default' => 1, 'min' => 0, 'max' => 50, 'group' => 'Withdrawals'],
        ['key' => 'withdraw_fee_percent', 'type' => 'decimal', 'label' => 'Platform withdrawal fee % (added to the channel fee)', 'default' => 0, 'min' => 0, 'max' => 50, 'scale' => 3, 'public' => true, 'group' => 'Withdrawals'],

        // ---- transfers ----
        ['key' => 'transfers_enabled', 'type' => 'bool', 'label' => 'Player-to-player transfers enabled', 'default' => true, 'public' => true, 'group' => 'Transfers'],
        ['key' => 'transfer_fee_percent', 'type' => 'decimal', 'label' => 'Transfer fee % (paid by sender)', 'default' => 0, 'min' => 0, 'max' => 50, 'scale' => 3, 'public' => true, 'group' => 'Transfers'],
        ['key' => 'transfer_min_bac', 'type' => 'decimal', 'label' => 'Minimum transfer (BAC)', 'default' => 1, 'min' => 0, 'max' => 10000000, 'scale' => 2, 'public' => true, 'group' => 'Transfers'],
        ['key' => 'transfer_max_bac', 'type' => 'decimal', 'label' => 'Maximum transfer (BAC, 0 = no limit)', 'default' => 0, 'min' => 0, 'max' => 100000000, 'scale' => 2, 'public' => true, 'group' => 'Transfers'],
        ['key' => 'transfer_daily_max_bac', 'type' => 'decimal', 'label' => 'Daily transfer total per user (BAC, 0 = no limit)', 'default' => 0, 'min' => 0, 'max' => 100000000, 'scale' => 2, 'group' => 'Transfers'],

        // ---- suspicious-transaction holds ----
        ['key' => 'holds_enabled', 'type' => 'bool', 'label' => 'Suspicious-transaction holds enabled', 'default' => true, 'group' => 'Holds'],
        ['key' => 'hold_applies_to', 'type' => 'list', 'item_type' => 'string', 'label' => 'Apply hold rules to', 'options' => ['withdrawal' => 'Withdrawals', 'transfer' => 'Transfers'], 'default' => ['withdrawal', 'transfer'], 'group' => 'Holds'],
        ['key' => 'hold_amount_threshold_bac', 'type' => 'decimal', 'label' => 'Hold when amount is at least (BAC, 0 = off)', 'default' => 10000, 'min' => 0, 'max' => 100000000, 'scale' => 2, 'group' => 'Holds'],
        ['key' => 'hold_velocity_count', 'type' => 'int', 'label' => 'Velocity: hold when the user made at least this many withdrawals/transfers… (0 = off)', 'default' => 5, 'min' => 0, 'max' => 1000, 'group' => 'Holds'],
        ['key' => 'hold_velocity_minutes', 'type' => 'int', 'label' => '…within this many minutes', 'default' => 60, 'min' => 1, 'max' => 10080, 'group' => 'Holds'],
        ['key' => 'hold_new_device_hours', 'type' => 'int', 'label' => 'Hold when the current device was first seen within N hours (0 = off)', 'default' => 24, 'min' => 0, 'max' => 720, 'group' => 'Holds'],
        ['key' => 'hold_recent_change_hours', 'type' => 'int', 'label' => 'Hold after a recent email/phone/PIN/password change within N hours (0 = off)', 'default' => 48, 'min' => 0, 'max' => 720, 'group' => 'Holds'],
        ['key' => 'hold_recent_change_events', 'type' => 'list', 'item_type' => 'string', 'label' => 'Security changes that count as "recent change"',
            'options' => ['email_changed' => 'Email changed', 'phone_verified' => 'Phone changed/verified', 'wallet_pin_changed' => 'Wallet PIN changed', 'wallet_pin_set' => 'Wallet PIN set', 'wallet_pin_removed' => 'Wallet PIN removed', 'password_changed' => 'Password changed', 'password_reset' => 'Password reset', 'two_factor_disabled' => '2FA disabled'],
            'default' => ['email_changed', 'phone_verified', 'wallet_pin_changed', 'wallet_pin_removed', 'password_reset', 'two_factor_disabled'], 'group' => 'Holds'],
        ['key' => 'hold_first_withdrawal', 'type' => 'bool', 'label' => "Hold a user's first withdrawal", 'default' => true, 'group' => 'Holds'],

        // ---- rates ----
        ['key' => 'base_currency', 'type' => 'string', 'label' => 'Base currency code (anchor for auto FX)', 'default' => 'BDT', 'max_length' => 10, 'public' => true, 'group' => 'Rates'],
        ['key' => 'fx_auto_refresh', 'type' => 'bool', 'label' => 'Auto-refresh rates from an FX source (off = manual only)', 'default' => false, 'group' => 'Rates',
            'help' => 'Only currencies marked "auto rate" are refreshed. Each change is a new audited rate snapshot.'],
        ['key' => 'fx_source_url', 'type' => 'string', 'nullable' => true, 'label' => 'FX source URL (JSON with rates keyed by currency, base = base currency)', 'default' => '', 'max_length' => 300, 'placeholder' => 'https://open.er-api.com/v6/latest/BDT', 'group' => 'Rates'],
        ['key' => 'fx_refresh_minutes', 'type' => 'int', 'label' => 'Auto-refresh interval (minutes)', 'default' => 60, 'min' => 15, 'max' => 10080, 'group' => 'Rates'],
        ['key' => 'fx_max_change_percent', 'type' => 'decimal', 'label' => 'Skip auto updates that move a rate more than this % (safety)', 'default' => 10, 'min' => 0.1, 'max' => 100, 'scale' => 2, 'group' => 'Rates'],

        // ---- shortcuts / display ----
        ['key' => 'quick_join_game_ids', 'type' => 'list', 'item_type' => 'int', 'label' => 'Quick-join games on the wallet (empty = first five active games)', 'default' => [], 'max' => 10, 'group' => 'Display'],
        ['key' => 'receipt_footer', 'type' => 'text', 'label' => 'Receipt footer text', 'default' => 'BAC is an in-platform coin. Keep this receipt for support requests.', 'group' => 'Display'],
    ],
];
