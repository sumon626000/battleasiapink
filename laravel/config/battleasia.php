<?php

return [
    'jwt_secret' => env('JWT_SECRET', 'change-me-dev-secret'),
    'jwt_access_ttl' => (int) env('JWT_ACCESS_TTL', 900),      // 15m
    'jwt_refresh_ttl' => (int) env('JWT_REFRESH_TTL', 604800), // 7d

    'log_auth_codes' => filter_var(env('LOG_AUTH_CODES', false), FILTER_VALIDATE_BOOL),

    'admin' => [
        'email' => env('ADMIN_EMAIL', 'admin@battleasia.gg'),
        'username' => env('ADMIN_USERNAME', 'admin'),
        'password' => env('ADMIN_PASSWORD', 'ChangeMe123!'),
    ],

    'cookie' => [
        'access' => 'battleasia_token',
        'refresh' => 'battleasia_refresh',
        'admin_access' => 'webet_token',
        'admin_refresh' => 'webet_refresh',
    ],

    'valid_game_servers' => ['europe', 'asia', 'south-america', 'middle-east', 'krjp'],

    // File uploads (parity with Node api/src/routes/v1/files.ts + /uploads static).
    'uploads' => [
        // Absolute path or path relative to the Laravel base dir.
        'root' => env('UPLOADS_ROOT', 'storage/app/uploads'),
        // Optional absolute CDN/origin prefix for returned URLs; empty = relative "/api/uploads/...".
        'cdn_url' => env('CDN_URL', ''),
        'max_mb' => (int) env('UPLOAD_MAX_MB', 5),
        'media_max_mb' => (int) env('UPLOAD_MEDIA_MAX_MB', 100), // reels / stories
        'apk_max_mb' => max((int) env('APP_APK_MAX_MB', 500), 50),
        'cache_seconds' => (int) env('UPLOADS_CACHE_SECONDS', 604800),
    ],

    'realtime' => [
        'url' => env('REALTIME_URL', 'http://127.0.0.1:5051'),
        'secret' => env('REALTIME_EMIT_SECRET', 'rt-internal-secret'),
    ],

    // Client-IP safety for IP-based anti-abuse rules (App\Support\ClientIp). Production sits behind Hostinger's CDN
    // (hcdn) and mobile carriers use CGNAT, so one address can carry many real players. An IP seen on more distinct
    // accounts than this in the last 24 h (login sessions) is treated as shared and ignored by IP rules.
    'risk_shared_ip_users' => (int) env('RISK_SHARED_IP_USERS', 15),

    // Reverse proxies whose X-Forwarded-For is trusted (App\Http\Middleware\TrustProxiesFromConfig). Empty = none.
    'trusted_proxies' => (string) env('TRUSTED_PROXIES', ''),
];
