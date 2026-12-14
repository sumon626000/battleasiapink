<?php

// Module 19 — System health, backup, maintenance & APK release. Read with Settings::get('system.<key>').
return [
    'label' => 'System health, backup & maintenance',
    'description' => 'Monitoring thresholds, alert recipients, backup schedule/retention, maintenance behaviour and APK update policy.',
    'group' => 'Platform',
    'order' => 5,
    'can_disable' => false,
    'permission' => 'system.maintenance',
    'fields' => [
        // ---- Health thresholds ----
        ['key' => 'db_latency_warn_ms', 'type' => 'int', 'label' => 'DB latency warning (ms)', 'group' => 'Health thresholds', 'default' => 250, 'min' => 10, 'max' => 10000],
        ['key' => 'cache_latency_warn_ms', 'type' => 'int', 'label' => 'Cache latency warning (ms)', 'group' => 'Health thresholds', 'default' => 200, 'min' => 10, 'max' => 10000],
        ['key' => 'disk_quota_gb', 'type' => 'decimal', 'label' => 'Hosting disk quota (GB)', 'group' => 'Health thresholds', 'scale' => 1,
            'help' => 'Your plan\'s storage quota. Used to compute "% of quota used". 0 = unknown (only free disk space is checked).', 'default' => 0, 'min' => 0, 'max' => 10000],
        ['key' => 'disk_warn_percent', 'type' => 'int', 'label' => 'Disk usage warning (%)', 'group' => 'Health thresholds', 'default' => 80, 'min' => 10, 'max' => 99],
        ['key' => 'disk_fail_percent', 'type' => 'int', 'label' => 'Disk usage critical (%)', 'group' => 'Health thresholds', 'default' => 92, 'min' => 10, 'max' => 100],
        ['key' => 'outbox_backlog_warn', 'type' => 'int', 'label' => 'Email outbox backlog warning', 'group' => 'Health thresholds',
            'help' => 'Queued emails waiting longer than 10 minutes.', 'default' => 50, 'min' => 1, 'max' => 100000],
        ['key' => 'outbox_failed_warn', 'type' => 'int', 'label' => 'Failed emails (24h) warning', 'group' => 'Health thresholds', 'default' => 10, 'min' => 1, 'max' => 100000],
        ['key' => 'queue_backlog_warn', 'type' => 'int', 'label' => 'Queued jobs warning', 'group' => 'Health thresholds', 'default' => 100, 'min' => 1, 'max' => 100000],
        ['key' => 'failed_jobs_warn', 'type' => 'int', 'label' => 'Failed jobs (24h) warning', 'group' => 'Health thresholds', 'default' => 1, 'min' => 1, 'max' => 100000],
        ['key' => 'scheduler_stale_minutes', 'type' => 'int', 'label' => 'Scheduler stale after (minutes)', 'group' => 'Health thresholds',
            'help' => 'If no scheduled task has run for this long the cron (`php artisan schedule:run` every minute) is probably not configured.', 'default' => 5, 'min' => 2, 'max' => 1440],
        ['key' => 'error_rate_warn', 'type' => 'int', 'label' => 'Log errors per hour warning', 'group' => 'Health thresholds', 'default' => 20, 'min' => 1, 'max' => 100000],
        ['key' => 'error_rate_fail', 'type' => 'int', 'label' => 'Log errors per hour critical', 'group' => 'Health thresholds', 'default' => 200, 'min' => 1, 'max' => 1000000],
        ['key' => 'log_tail_kb', 'type' => 'int', 'label' => 'Log bytes scanned (KB)', 'group' => 'Health thresholds',
            'help' => 'How much of the end of the log file is scanned for the error rate.', 'default' => 1024, 'min' => 64, 'max' => 16384],
        ['key' => 'snapshot_retention_days', 'type' => 'int', 'label' => 'Keep health history (days)', 'group' => 'Health thresholds', 'default' => 30, 'min' => 1, 'max' => 365],

        // ---- Alerts ----
        ['key' => 'alerts_enabled', 'type' => 'bool', 'label' => 'Send health alerts', 'group' => 'Alerts', 'default' => true],
        ['key' => 'alert_recipients', 'type' => 'list', 'item_type' => 'email', 'label' => 'Alert recipients (admin emails)', 'group' => 'Alerts',
            'help' => 'Admin/staff accounts (by email) that receive alerts by email + in-app. Empty = every super admin.', 'default' => [], 'max' => 20],
        ['key' => 'alert_cooldown_minutes', 'type' => 'int', 'label' => 'Alert cooldown (minutes)', 'group' => 'Alerts',
            'help' => 'The same open problem is re-notified at most once per cooldown.', 'default' => 120, 'min' => 5, 'max' => 10080],
        ['key' => 'alert_on_warning', 'type' => 'bool', 'label' => 'Alert on warnings too', 'group' => 'Alerts',
            'help' => 'Off = only critical problems notify.', 'default' => false],
        ['key' => 'alert_on_resolve', 'type' => 'bool', 'label' => 'Notify when a problem resolves', 'group' => 'Alerts', 'default' => true],

        // ---- Backups ----
        ['key' => 'backup_schedule', 'type' => 'select', 'label' => 'Automatic backups', 'group' => 'Backups',
            'options' => ['off' => 'Off', 'daily' => 'Daily', 'twice_daily' => 'Twice a day', 'weekly' => 'Weekly (Sunday)'], 'default' => 'daily'],
        ['key' => 'backup_time', 'type' => 'string', 'label' => 'Backup time (HH:MM, default timezone)', 'group' => 'Backups', 'default' => '04:15', 'max_length' => 5,
            'placeholder' => '04:15'], // W3: moved off the M13 03:30 orphan-scan minute
        ['key' => 'backup_include_files', 'type' => 'bool', 'label' => 'Include uploads + private files', 'group' => 'Backups', 'default' => true],
        ['key' => 'backup_encrypt', 'type' => 'bool', 'label' => 'Encrypt backups with the app key', 'group' => 'Backups',
            'help' => 'AES-256-GCM using a key derived from APP_KEY. Keep a copy of APP_KEY somewhere safe — without it encrypted backups cannot be restored.', 'default' => false],
        ['key' => 'backup_keep_count', 'type' => 'int', 'label' => 'Keep at least / at most N backups', 'group' => 'Backups',
            'help' => 'Newest N successful backups are kept; older ones are deleted once they are also older than the retention days. Pinned backups are never deleted.', 'default' => 7, 'min' => 1, 'max' => 200],
        ['key' => 'backup_keep_days', 'type' => 'int', 'label' => 'Retention (days)', 'group' => 'Backups', 'default' => 14, 'min' => 1, 'max' => 3650],
        ['key' => 'backup_max_age_hours', 'type' => 'int', 'label' => 'Alert when last good backup is older than (hours)', 'group' => 'Backups', 'default' => 30, 'min' => 1, 'max' => 2000],
        ['key' => 'backup_link_minutes', 'type' => 'int', 'label' => 'Download link lifetime (minutes)', 'group' => 'Backups', 'default' => 5, 'min' => 1, 'max' => 60],

        // ---- Maintenance ----
        ['key' => 'maintenance_bypass_roles', 'type' => 'list', 'item_type' => 'string', 'label' => 'Roles that bypass maintenance', 'group' => 'Maintenance',
            'options' => ['admin' => 'Super admin', 'official' => 'Official (staff)', 'agent' => 'Agent'], 'default' => ['admin', 'official', 'agent'], 'max' => 3],
        ['key' => 'maintenance_allow_ips', 'type' => 'list', 'item_type' => 'string', 'label' => 'Allow-listed IPs', 'group' => 'Maintenance',
            'help' => 'Exact IPs that always pass maintenance (e.g. the office). Uses the client IP Laravel sees.', 'default' => [], 'max' => 50],
        ['key' => 'maintenance_retry_after', 'type' => 'int', 'label' => 'Retry-After (seconds)', 'group' => 'Maintenance', 'default' => 300, 'min' => 30, 'max' => 86400],
        ['key' => 'read_only_block_all_writes', 'type' => 'bool', 'label' => 'Read-only mode blocks every write', 'group' => 'Maintenance',
            'help' => 'Off = read-only only blocks money/order endpoints (wallet, shop, match join, rewards). On = every player write except sign-in.', 'default' => false],
        ['key' => 'announce_hours', 'type' => 'int', 'label' => 'Announce upcoming maintenance (hours before)', 'group' => 'Maintenance', 'default' => 48, 'min' => 0, 'max' => 720, 'public' => true],
        ['key' => 'default_message', 'type' => 'text', 'label' => 'Default maintenance message', 'group' => 'Maintenance',
            'default' => 'Battle Asia is under scheduled maintenance. Your balance and orders are safe — please check back shortly.', 'max_length' => 500],

        // ---- APK releases ----
        ['key' => 'apk_package_name', 'type' => 'string', 'label' => 'Expected Android package name', 'group' => 'APK releases',
            'help' => 'Uploads whose AndroidManifest declares a different package are rejected. Empty = do not check.', 'default' => 'net.battleasia.app', 'max_length' => 120],
        ['key' => 'apk_require_signed', 'type' => 'bool', 'label' => 'Require a signed APK', 'group' => 'APK releases', 'default' => true],
        ['key' => 'apk_max_mb', 'type' => 'int', 'label' => 'Max APK size (MB)', 'group' => 'APK releases', 'default' => 200, 'min' => 1, 'max' => 2000],
        ['key' => 'update_prompt_enabled', 'type' => 'bool', 'label' => 'App update prompts', 'group' => 'APK releases',
            'help' => 'Off = the version endpoint never asks the app to update (emergency switch).', 'default' => true, 'public' => true],
    ],
];
