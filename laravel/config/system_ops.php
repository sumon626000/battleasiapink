<?php

// Module 19 — infrastructure config (NOT business settings; those live in config/modules/system.php / Settings Hub).
// Paths and binaries are deployment details, so they come from .env and are never editable from the admin UI.
return [
    // Shown on the health dashboard + /api/v2/health. Set APP_VERSION in .env at deploy time (e.g. "w3-2026-12-20").
    'app_version' => env('APP_VERSION', 'dev'),

    // Where `ba:backup` writes archives. Must be OUTSIDE the web root. Production suggestion:
    // BACKUP_DIR=/home/<user>/battleasia-backups (survives code redeploys). Default: storage/app/private/m19-backups.
    'backup_dir' => env('BACKUP_DIR', storage_path('app/private/m19-backups')),

    // Versioned APK store (private; the public download endpoint streams from here).
    'release_dir' => env('APK_RELEASE_DIR', storage_path('app/private/m19-releases')),

    // Optional explicit binary paths (else looked up on PATH). Empty/missing = PHP fallback exporter.
    'mysqldump_bin' => env('MYSQLDUMP_BIN', ''),
    'mysql_bin' => env('MYSQL_BIN', ''),
    'pg_dump_bin' => env('PG_DUMP_BIN', ''),
    'psql_bin' => env('PSQL_BIN', ''),

    // Directories included in the "files" archive (relative to storage/app). Backups/releases dirs are always excluded.
    'backup_file_roots' => ['uploads', 'private', 'public'],

    // Storage directories measured on the health dashboard (label => absolute path).
    'disk_paths' => [
        'uploads' => storage_path('app/uploads'),
        'private' => storage_path('app/private'),
        'logs' => storage_path('logs'),
        'framework' => storage_path('framework'),
    ],

    // Module-level maintenance: which API paths belong to each module (Str::is patterns, relative to the host root).
    'module_paths' => [
        'wallet' => ['api/v4/payments/*', 'api/v2/wallet/*', 'api/v2/users/transfer', 'api/v2/users/tip', 'api/v2/users/withdrawable-amount', 'api/v2/users/premium/*'],
        'shop' => ['api/v3/shop/*', 'api/v4/shop/*', 'api/v2/shop/*', 'api/v2/market/*'], // + M11 gaming marketplace (player)
        'tournament' => ['api/v2/games/*', 'api/v2/m01/*', 'api/v2/matches/*'],
        'rewards' => ['api/v2/engagement/*', 'api/v2/missions*', 'api/v2/spin*', 'api/v2/referral*', 'api/v2/covers*', 'api/v2/xp*'],
        'community' => ['api/v2/lfg*', 'api/v2/squads*', 'api/v2/feed*', 'api/v2/social*'],
        'support' => ['api/v2/support*', 'api/v2/customer-support*', 'api/v2/help*'],
    ],

    // Read-only mode: write requests (POST/PUT/PATCH/DELETE) to these paths are refused; reads keep working.
    'read_only_paths' => [
        'api/v4/payments/*', 'api/v2/wallet/*', 'api/v2/users/transfer', 'api/v2/users/tip', 'api/v2/users/premium/*',
        'api/v3/shop/*', 'api/v4/shop/*', 'api/v2/shop/*',
        'api/v2/games/matches/*/join', 'api/v2/games/matches/*/leave',
        'api/v2/engagement/*', 'api/v2/missions/*', 'api/v2/spin/*', 'api/v2/referral/*',
        'api/v2/covers/*/purchase', 'api/v2/covers/*/claim', 'api/v2/marketplace/*', 'api/v2/market/*',
    ],

    // Always reachable during maintenance (health/status/version/APK download, admin sign-in, static uploads, signed backup files).
    'maintenance_exempt_paths' => [
        'up', 'api/v2/health', 'api/v2/system/status', 'api/v2/app/*', 'api/v2/settings/public',
        'api/v3/users/auth/*', 'api/uploads/*', 'api/v2/system/backup-files/*', 'api/v2/app-settings/app-download',
    ],

    // Writes that stay allowed even when read-only mode blocks every write (sign in/out, token refresh).
    'read_only_allowed_writes' => [
        'api/v2/users/signin', 'api/v2/users/signin/*', 'api/v2/users/refresh', 'api/v2/users/logout', 'api/v2/wallet/quote',
    ],
];
