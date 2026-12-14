<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * W1 integration — detects the live Android APK (Flutter, dart:io HTTP client) that predates the Wave 1 modules.
 * Used ONLY to pick clearer server messages for flows the old app cannot complete (2FA step, wallet PIN). Security
 * behaviour never depends on this check.
 */
class LegacyClient
{
    public static function isApk(Request $request): bool
    {
        if ($request->hasHeader('X-Client')) {
            return false; // newer clients identify themselves
        }
        $ua = (string) $request->userAgent();

        return str_starts_with($ua, 'Dart/') || str_contains($ua, '(dart:io)');
    }
}
