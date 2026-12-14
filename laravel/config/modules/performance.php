<?php

// Module 13 — Global performance & smart storage. Auto-discovered by the Settings Hub ("Performance & storage").
// Values here are only DEFAULTS; admins edit them live (Admin → System → Performance & storage, or the Settings Hub).
// Safety minimums are `locked`: evidence/receipt folders are never re-encoded or deleted, private responses are never
// publicly cached, and critical wallet/order/tournament data is never slowed down by data-saver mode.
return [
    'label' => 'Performance & storage',
    'description' => 'Media pipeline (WebP, budgets, responsive sizes), quotas, storage cleanup, caching, data-saver and performance budgets.',
    'group' => 'Platform',
    'order' => 6,
    'can_disable' => false,
    'enabled_default' => true,
    'permission' => 'performance.manage',
    'fields' => [
        // ---- media pipeline ----
        ['key' => 'media_optimize', 'type' => 'bool', 'label' => 'Optimize uploaded images', 'group' => 'Media pipeline', 'default' => true,
            'help' => 'Re-encode still images to WebP (metadata stripped, orientation fixed, resized to the profile maximum, quality stepped down to the size budget). Evidence folders are never re-encoded.'],
        ['key' => 'upload_formats', 'type' => 'list', 'item_type' => 'string', 'label' => 'Accepted image formats', 'group' => 'Media pipeline', 'public' => true,
            'default' => ['jpeg', 'png', 'webp', 'gif'], 'options' => ['jpeg', 'png', 'webp', 'gif'],
            'help' => 'Real file content is checked (magic bytes + decoder); the file name and declared type are ignored. SVG/HTML/executables are always rejected.'],
        ['key' => 'image_max_kb', 'type' => 'int', 'label' => 'Max image upload (KB)', 'group' => 'Media pipeline', 'public' => true, 'default' => 8192, 'min' => 256, 'max' => 51200,
            'help' => 'Before optimisation. Also limited by the server PHP upload limit.'],
        ['key' => 'image_max_px', 'type' => 'int', 'label' => 'Max image dimension accepted (px)', 'group' => 'Media pipeline', 'default' => 8000, 'min' => 1000, 'max' => 12000],
        ['key' => 'webp_quality', 'type' => 'int', 'label' => 'WebP quality', 'group' => 'Media pipeline', 'default' => 82, 'min' => 40, 'max' => 100],
        ['key' => 'min_quality', 'type' => 'int', 'label' => 'Lowest quality allowed when meeting a budget', 'group' => 'Media pipeline', 'default' => 58, 'min' => 30, 'max' => 95,
            'help' => 'Visual-quality floor: below this the image is downsized instead (down to the profile minimum), so text and evidence stay readable.'],
        ['key' => 'responsive_widths', 'type' => 'list', 'item_type' => 'int', 'label' => 'Responsive widths (px) for srcset', 'group' => 'Media pipeline', 'public' => true,
            'default' => [160, 320, 480, 640, 960, 1280], 'max' => 10, 'help' => 'Thumbnails are generated on first request (?w=) and cached on disk. Only these widths are produced.'],
        ['key' => 'animated_max_kb', 'type' => 'int', 'label' => 'Animated media budget (KB)', 'group' => 'Media pipeline', 'default' => 3072, 'min' => 100, 'max' => 20480,
            'help' => 'Animated GIFs are sanitised (metadata removed) but cannot be re-encoded on this host; larger ones are rejected.'],
        ['key' => 'evidence_folders', 'type' => 'list', 'item_type' => 'string', 'label' => 'Evidence / mandatory-record folders', 'group' => 'Media pipeline', 'locked' => true,
            'default' => ['proofs', 'support', 'evidence', 'receipts', 'disputes', 'kyc', 'app'],
            'help' => 'Originals are kept byte-for-byte, never re-encoded, never counted as orphans and never deleted by cleanup. Locked (spec 13.2).'],

        // ---- size budgets (spec 13.1 targets, not guarantees) ----
        ['key' => 'budget_avatar_kb', 'type' => 'int', 'label' => 'Avatar budget (KB)', 'group' => 'Image budgets', 'default' => 80, 'min' => 10, 'max' => 2000],
        ['key' => 'budget_avatar_px', 'type' => 'int', 'label' => 'Avatar max size (px)', 'group' => 'Image budgets', 'default' => 512, 'min' => 96, 'max' => 2048],
        ['key' => 'budget_post_kb', 'type' => 'int', 'label' => 'Feed / story image budget (KB)', 'group' => 'Image budgets', 'default' => 300, 'min' => 30, 'max' => 4000],
        ['key' => 'budget_post_px', 'type' => 'int', 'label' => 'Feed / story image max width (px)', 'group' => 'Image budgets', 'default' => 1600, 'min' => 480, 'max' => 4096],
        ['key' => 'budget_product_kb', 'type' => 'int', 'label' => 'Product image budget (KB)', 'group' => 'Image budgets', 'default' => 150, 'min' => 20, 'max' => 2000],
        ['key' => 'budget_product_px', 'type' => 'int', 'label' => 'Product image max width (px)', 'group' => 'Image budgets', 'default' => 1200, 'min' => 256, 'max' => 4096],
        ['key' => 'budget_banner_kb', 'type' => 'int', 'label' => 'Tournament banner budget (KB)', 'group' => 'Image budgets', 'default' => 350, 'min' => 30, 'max' => 4000],
        ['key' => 'budget_home_banner_kb', 'type' => 'int', 'label' => 'Homepage / notice banner budget (KB)', 'group' => 'Image budgets', 'default' => 450, 'min' => 30, 'max' => 4000],
        ['key' => 'budget_banner_px', 'type' => 'int', 'label' => 'Banner max width (px)', 'group' => 'Image budgets', 'default' => 1920, 'min' => 640, 'max' => 4096],
        ['key' => 'budget_logo_kb', 'type' => 'int', 'label' => 'Logo / icon budget (KB)', 'group' => 'Image budgets', 'default' => 80, 'min' => 10, 'max' => 1000],
        ['key' => 'budget_image_kb', 'type' => 'int', 'label' => 'Other images budget (KB)', 'group' => 'Image budgets', 'default' => 300, 'min' => 30, 'max' => 4000],

        // ---- quotas & disk safety ----
        ['key' => 'user_quota_mb', 'type' => 'int', 'label' => 'Storage quota per player (MB, 0 = unlimited)', 'group' => 'Quotas & disk', 'default' => 200, 'min' => 0, 'max' => 100000,
            'help' => 'Counts the player\'s stored uploads (after optimisation). Evidence uploads (match proofs, support) never count and are never blocked.'],
        ['key' => 'daily_upload_limit', 'type' => 'int', 'label' => 'Uploads per player per day (0 = unlimited)', 'group' => 'Quotas & disk', 'default' => 60, 'min' => 0, 'max' => 10000],
        ['key' => 'storage_capacity_gb', 'type' => 'int', 'label' => 'Hosting plan storage (GB, 0 = use disk stats)', 'group' => 'Quotas & disk', 'default' => 0, 'min' => 0, 'max' => 100000,
            'help' => 'Shared hosting reports the whole server disk to PHP. Enter the plan quota (hPanel → Disk usage) for accurate percentages.'],
        ['key' => 'warn_used_percent', 'type' => 'int', 'label' => 'Warn admins at used (%)', 'group' => 'Quotas & disk', 'default' => 80, 'min' => 50, 'max' => 99],
        ['key' => 'block_used_percent', 'type' => 'int', 'label' => 'Stop non-essential uploads at used (%)', 'group' => 'Quotas & disk', 'default' => 95, 'min' => 60, 'max' => 99,
            'help' => 'Avatars, feed and story uploads are refused above this. Evidence, support and admin uploads keep working.'],
        ['key' => 'min_free_mb', 'type' => 'int', 'label' => 'Always keep free (MB)', 'group' => 'Quotas & disk', 'default' => 500, 'min' => 50, 'max' => 100000],

        // ---- cleanup & retention ----
        ['key' => 'orphan_cleanup', 'type' => 'bool', 'label' => 'Automatic orphan cleanup', 'group' => 'Cleanup & retention', 'default' => false,
            'help' => 'Off = orphans are only detected and listed (dry run). On = orphans older than the grace period are moved to the recoverable trash by the scheduler.'],
        ['key' => 'cleanup_schedule', 'type' => 'select', 'label' => 'Scan / cleanup schedule', 'group' => 'Cleanup & retention', 'default' => 'daily',
            'options' => ['daily' => 'Daily (03:30)', 'weekly' => 'Weekly (Sunday 03:30)', 'off' => 'Off (manual only)']],
        ['key' => 'orphan_grace_days', 'type' => 'int', 'label' => 'Grace period before an orphan can be removed (days)', 'group' => 'Cleanup & retention', 'default' => 7, 'min' => 2, 'max' => 365,
            'help' => 'Minimum 2 days (uploads made just before a post is saved are never touched).'],
        ['key' => 'trash_retention_days', 'type' => 'int', 'label' => 'Keep trashed files recoverable for (days)', 'group' => 'Cleanup & retention', 'default' => 30, 'min' => 7, 'max' => 365],
        ['key' => 'log_max_mb', 'type' => 'int', 'label' => 'Rotate laravel.log above (MB)', 'group' => 'Cleanup & retention', 'default' => 20, 'min' => 1, 'max' => 2048],
        ['key' => 'log_keep', 'type' => 'int', 'label' => 'Rotated logs to keep', 'group' => 'Cleanup & retention', 'default' => 7, 'min' => 1, 'max' => 100],
        ['key' => 'metrics_retention_days', 'type' => 'int', 'label' => 'Keep performance samples (days)', 'group' => 'Cleanup & retention', 'default' => 14, 'min' => 1, 'max' => 180],

        // ---- delivery & caching ----
        ['key' => 'http_cache', 'type' => 'bool', 'label' => 'ETag + short public caching on public endpoints', 'group' => 'Caching & delivery', 'default' => true,
            'help' => 'Public, viewer-independent endpoints get Cache-Control public + ETag (304 when unchanged). Signed-in / private responses are never publicly cached (locked rule).'],
        ['key' => 'public_cache_ttl', 'type' => 'int', 'label' => 'Public endpoint cache TTL (s)', 'group' => 'Caching & delivery', 'default' => 30, 'min' => 0, 'max' => 3600],
        ['key' => 'server_microcache_seconds', 'type' => 'int', 'label' => 'Server micro-cache for guest requests (s, 0 = off)', 'group' => 'Caching & delivery', 'default' => 10, 'min' => 0, 'max' => 300],
        ['key' => 'never_cache_private', 'type' => 'bool', 'label' => 'Never publicly cache private / wallet / account responses', 'group' => 'Caching & delivery', 'default' => true, 'locked' => true],
        ['key' => 'media_cache_days', 'type' => 'int', 'label' => 'Browser/CDN cache for uploaded media (days)', 'group' => 'Caching & delivery', 'default' => 30, 'min' => 0, 'max' => 365],
        ['key' => 'cdn_url', 'type' => 'string', 'label' => 'Media CDN base URL (optional)', 'group' => 'Caching & delivery', 'default' => '', 'format' => 'url', 'nullable' => true, 'public' => true,
            'help' => 'E.g. https://cdn.battleasia.gg — used for uploaded media URLs when set. The CDN_URL env value wins if present.'],

        // ---- data saver / low-end devices ----
        ['key' => 'default_data_mode', 'type' => 'select', 'label' => 'Default data mode', 'group' => 'Data saver', 'public' => true, 'default' => 'auto',
            'options' => ['auto' => 'Auto (follow the device / network)', 'saver' => 'Data saver', 'high' => 'High quality']],
        ['key' => 'lite_auto', 'type' => 'bool', 'label' => 'Auto lite mode on low-end devices', 'group' => 'Data saver', 'public' => true, 'default' => true,
            'help' => 'Devices with ≤ 2 GB RAM or ≤ 2 CPU cores get lighter effects (no blur/large shadows/heavy animation) unless the player chooses otherwise.'],
        ['key' => 'saver_poll_multiplier', 'type' => 'int', 'label' => 'Data saver: slow non-critical polling by (×)', 'group' => 'Data saver', 'public' => true, 'default' => 3, 'min' => 1, 'max' => 10,
            'help' => 'Live counters/feeds refresh this many times less often. Wallet, orders and tournament state are critical and are never slowed.'],
        ['key' => 'saver_image_width', 'type' => 'int', 'label' => 'Data saver: max image width requested (px)', 'group' => 'Data saver', 'public' => true, 'default' => 640, 'min' => 160, 'max' => 1280],
        ['key' => 'saver_autoplay', 'type' => 'bool', 'label' => 'Data saver: allow video / animated autoplay', 'group' => 'Data saver', 'public' => true, 'default' => false],

        // ---- measurement & budgets ----
        ['key' => 'api_sample_percent', 'type' => 'int', 'label' => 'API latency sampling (%)', 'group' => 'Measurement & budgets', 'default' => 5, 'min' => 0, 'max' => 100],
        ['key' => 'vitals_sample_percent', 'type' => 'int', 'label' => 'Real-user web vitals sampling (%)', 'group' => 'Measurement & budgets', 'public' => true, 'default' => 10, 'min' => 0, 'max' => 100],
        ['key' => 'budget_lcp_ms', 'type' => 'int', 'label' => 'Budget: LCP p75 (ms)', 'group' => 'Measurement & budgets', 'default' => 2500, 'min' => 500, 'max' => 10000],
        ['key' => 'budget_inp_ms', 'type' => 'int', 'label' => 'Budget: INP p75 (ms)', 'group' => 'Measurement & budgets', 'default' => 200, 'min' => 50, 'max' => 2000],
        ['key' => 'budget_cls', 'type' => 'decimal', 'label' => 'Budget: CLS p75', 'group' => 'Measurement & budgets', 'default' => 0.1, 'min' => 0, 'max' => 1],
        ['key' => 'budget_initial_kb', 'type' => 'int', 'label' => 'Budget: initial mobile transfer (KB)', 'group' => 'Measurement & budgets', 'default' => 500, 'min' => 100, 'max' => 5000],
        ['key' => 'budget_api_p95_ms', 'type' => 'int', 'label' => 'Budget: API p95 (ms)', 'group' => 'Measurement & budgets', 'default' => 800, 'min' => 50, 'max' => 10000],
    ],
];
