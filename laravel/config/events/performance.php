<?php

// Module 13 — performance & storage events (admin-facing).
return [
    'performance.storage_warning' => [
        'category' => 'system',
        'essential' => true,
        'label' => 'Storage threshold reached',
        'variables' => ['used_percent', 'uploads_paused'],
        'default_subject' => 'BattleAsia storage is {{used_percent}}% full',
        'samples' => ['used_percent' => '82.5', 'uploads_paused' => 'no'],
        'in_app_title' => 'Storage {{used_percent}}% full',
        'in_app_body' => 'Non-essential uploads paused: {{uploads_paused}}. Open Performance & storage.',
        'cta_url' => 'https://admin.battleasia.gg/system/performance', 'cta_label' => 'Open Performance & storage',
        'default_body' => 'Server storage has reached {{used_percent}}% of capacity. Non-essential uploads paused: {{uploads_paused}}. Review Admin → System → Performance & storage (cleanup, backups, logs).',
    ],
];
