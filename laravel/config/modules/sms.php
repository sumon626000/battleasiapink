<?php

// Module 16 — SMS provider for phone verification OTPs (App\Support\Sms). Read with Settings::get('sms.<key>').
return [
    'label' => 'SMS provider',
    'description' => 'Driver and credentials used to send phone verification codes. "log" writes codes to the server log (development only).',
    'group' => 'Accounts',
    'order' => 12,
    'can_disable' => false,
    'fields' => [
        ['key' => 'driver', 'type' => 'select', 'label' => 'SMS driver', 'options' => ['log' => 'Log only (development)', 'bulksmsbd' => 'BulkSMSBD'], 'default' => 'log'],
        ['key' => 'bulksmsbd_url', 'type' => 'string', 'label' => 'BulkSMSBD API URL', 'group' => 'BulkSMSBD', 'format' => 'url', 'default' => 'http://bulksmsbd.net/api/smsapi'],
        ['key' => 'bulksmsbd_api_key', 'type' => 'string', 'label' => 'BulkSMSBD API key', 'group' => 'BulkSMSBD', 'secret' => true, 'default' => ''],
        ['key' => 'bulksmsbd_sender_id', 'type' => 'string', 'label' => 'BulkSMSBD sender ID', 'group' => 'BulkSMSBD', 'secret' => true, 'default' => ''],
        ['key' => 'otp_template', 'type' => 'string', 'label' => 'OTP message', 'max_length' => 160,
            'help' => 'Use {{code}} and {{minutes}}. Never include anything else secret.', 'default' => 'Your BattleAsia verification code is {{code}}. It expires in {{minutes}} minutes.'],
    ],
];
