<?php

// Module 01 — tournament / match lifecycle events. Emitted by App\Support\M01\Tournament and `ba:match-reminders`.
// Pass `cta_url` (https) in the emit data to deep-link a specific match.
$cta = 'https://battleasia.gg/user/play';

return [
    'tournament.joined' => [
        'category' => 'tournament', 'essential' => false, 'label' => 'Registration confirmed',
        'variables' => ['match', 'game', 'start_time', 'entry_fee', 'uid', 'ign'],
        'samples' => ['match' => 'Erangel Classic Solo', 'game' => 'PUBG Mobile', 'start_time' => 'Dec 14, 8:00 PM', 'entry_fee' => '25 BAC', 'uid' => '5123456789', 'ign' => 'AceBD'],
        'default_subject' => 'You are in: {{match}}',
        'default_body' => "Hi {{name}}, you joined {{match}} ({{game}}) starting {{start_time}}. Entry: {{entry_fee}}. Playing as {{ign}} (UID {{uid}}).",
        'cta_url' => $cta, 'cta_label' => 'Open match',
    ],
    'tournament.reminder' => [
        'category' => 'tournament', 'essential' => false, 'label' => 'Match starting soon',
        'variables' => ['match', 'game', 'minutes', 'start_time'],
        'samples' => ['match' => 'Erangel Classic Solo', 'game' => 'PUBG Mobile', 'minutes' => '15', 'start_time' => 'Dec 14, 8:00 PM'],
        'default_subject' => '{{match}} starts in {{minutes}} min',
        'default_body' => "Hi {{name}}, {{match}} ({{game}}) starts in {{minutes}} minutes at {{start_time}}. Be ready to enter the room.",
        'cta_url' => $cta, 'cta_label' => 'Open match',
    ],
    'tournament.room_ready' => [
        'category' => 'tournament', 'essential' => false, 'label' => 'Room ID released',
        'variables' => ['match', 'game', 'start_time'],
        'samples' => ['match' => 'Erangel Classic Solo', 'game' => 'PUBG Mobile', 'start_time' => 'Dec 14, 8:00 PM'],
        'default_subject' => 'Room is ready: {{match}}',
        'default_body' => "Hi {{name}}, the room ID and password for {{match}} are now visible in the match page. The match starts {{start_time}}.",
        'cta_url' => $cta, 'cta_label' => 'Get room ID',
    ],
    'tournament.result_published' => [
        'category' => 'tournament', 'essential' => false, 'label' => 'Result published',
        'variables' => ['match', 'game', 'placement', 'kills'],
        'samples' => ['match' => 'Erangel Classic Solo', 'game' => 'PUBG Mobile', 'placement' => '#3', 'kills' => '5'],
        'default_subject' => 'Results are out: {{match}}',
        'default_body' => "Hi {{name}}, results for {{match}} are published. You placed {{placement}} with {{kills}} kills.",
        'cta_url' => $cta, 'cta_label' => 'View results',
    ],
    'tournament.prize_credited' => [
        'category' => 'tournament', 'essential' => true, 'label' => 'Prize credited',
        'variables' => ['match', 'amount'],
        'samples' => ['match' => 'Erangel Classic Solo', 'amount' => '500 BAC'],
        'default_subject' => 'Prize credited: {{amount}}',
        'default_body' => "Congratulations {{name}}! {{amount}} from {{match}} was credited to your wallet.",
        'cta_url' => 'https://battleasia.gg/user/wallet', 'cta_label' => 'View wallet',
    ],
    'tournament.cancelled' => [
        'category' => 'tournament', 'essential' => true, 'label' => 'Match cancelled',
        'variables' => ['match', 'game'],
        'samples' => ['match' => 'Erangel Classic Solo', 'game' => 'PUBG Mobile'],
        'default_subject' => 'Match cancelled: {{match}}',
        'default_body' => "Hi {{name}}, {{match}} ({{game}}) was cancelled. Paid entry fees are refunded to your wallet.",
        'cta_url' => $cta, 'cta_label' => 'Find another match',
    ],
    'tournament.refund' => [
        'category' => 'tournament', 'essential' => true, 'label' => 'Entry fee refunded',
        'variables' => ['match', 'amount', 'reason'],
        'samples' => ['match' => 'Erangel Classic Solo', 'amount' => '25 BAC', 'reason' => 'Match cancelled'],
        'default_subject' => 'Refund: {{amount}} for {{match}}',
        'default_body' => "Hi {{name}}, {{amount}} entry fee for {{match}} was refunded to your wallet ({{reason}}).",
        'cta_url' => 'https://battleasia.gg/user/wallet', 'cta_label' => 'View wallet',
    ],
    'tournament.proof_reviewed' => [
        'category' => 'tournament', 'essential' => false, 'label' => 'Result proof reviewed',
        'variables' => ['match', 'status', 'reason'],
        'samples' => ['match' => 'Erangel Classic Solo', 'status' => 'Verified', 'reason' => ''],
        'default_subject' => 'Your proof for {{match}}: {{status}}',
        'default_body' => "Hi {{name}}, your result proof for {{match}} is now {{status}}. {{reason}}",
        'cta_url' => $cta, 'cta_label' => 'View proof',
    ],
    'tournament.dispute_opened' => [
        'category' => 'tournament', 'essential' => true, 'label' => 'Dispute received',
        'variables' => ['match', 'reference'],
        'samples' => ['match' => 'Erangel Classic Solo', 'reference' => 'D-12'],
        'default_subject' => 'Dispute {{reference}} received',
        'default_body' => "Hi {{name}}, we received your dispute {{reference}} for {{match}}. Our team will review it and reply.",
        'cta_url' => $cta, 'cta_label' => 'View match',
    ],
];
