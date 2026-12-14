<?php

// Module 19 — operational alerts sent to admins (email + in-app). Essential: staff cannot opt out of these.
return [
    'system.health_alert' => [
        'category' => 'system',
        'essential' => true,
        'label' => 'System health alert (admins)',
        'variables' => ['severity', 'title', 'detail', 'time', 'dashboard_url'],
        'samples' => ['severity' => 'CRITICAL', 'title' => 'Scheduler is not running', 'detail' => 'No scheduled task has run for 42 minutes.', 'time' => 'Dec 13, 2026 09:00', 'dashboard_url' => 'https://admin.battleasia.gg/system/health'],
        'default_subject' => '[{{severity}}] {{title}}',
        'default_body' => "Hi {{name}},\n\n{{app_name}} health check raised a {{severity}} alert at {{time}}:\n\n{{title}}\n{{detail}}\n\nOpen the health dashboard: {{dashboard_url}}\n\nYou will not be notified again about this problem until the cooldown passes or it is resolved.",
        'channels' => ['in_app', 'email'],
        'cta_url' => 'https://admin.battleasia.gg/system/health',
        'cta_label' => 'Open health dashboard',
    ],
    'system.health_resolved' => [
        'category' => 'system',
        'essential' => true,
        'label' => 'System health alert resolved (admins)',
        'variables' => ['title', 'time', 'dashboard_url'],
        'samples' => ['title' => 'Scheduler is not running', 'time' => 'Dec 13, 2026 09:20', 'dashboard_url' => 'https://admin.battleasia.gg/system/health'],
        'default_subject' => 'Resolved: {{title}}',
        'default_body' => "Hi {{name}},\n\nThe problem \"{{title}}\" was resolved at {{time}}.\n\nHealth dashboard: {{dashboard_url}}",
        'channels' => ['in_app', 'email'],
        'cta_url' => 'https://admin.battleasia.gg/system/health',
        'cta_label' => 'Open health dashboard',
    ],
];
