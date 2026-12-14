<?php

namespace App\Support\M16;

use App\Models\User;
use Illuminate\Http\Request;

/** Module 16C — light user-agent parsing, IP masking and approximate location (no paid geo-IP). */
class Device
{
    /** @return array{device_type:string,os:string,browser:string,client:string} */
    public static function parse(?string $ua, ?string $clientHint = null): array
    {
        $ua = (string) $ua;
        $l = strtolower($ua);

        $client = in_array($clientHint, ['web', 'shop', 'app', 'admin'], true) ? $clientHint : 'web';
        if ($clientHint === null && (str_contains($l, 'dart/') || str_contains($l, 'okhttp') || str_contains($l, 'battleasia-app'))) {
            $client = 'app';
        }

        $os = 'Unknown OS';
        if (str_contains($l, 'android')) {
            $os = 'Android';
        } elseif (str_contains($l, 'iphone') || str_contains($l, 'ipad') || str_contains($l, 'ios')) {
            $os = 'iOS';
        } elseif (str_contains($l, 'windows')) {
            $os = 'Windows';
        } elseif (str_contains($l, 'mac os') || str_contains($l, 'macintosh')) {
            $os = 'macOS';
        } elseif (str_contains($l, 'cros')) {
            $os = 'ChromeOS';
        } elseif (str_contains($l, 'linux')) {
            $os = 'Linux';
        }

        $browser = 'Unknown browser';
        if ($client === 'app') {
            $browser = 'BattleAsia app';
        } elseif (str_contains($l, 'edg/')) {
            $browser = 'Edge';
        } elseif (str_contains($l, 'opr/') || str_contains($l, 'opera')) {
            $browser = 'Opera';
        } elseif (str_contains($l, 'samsungbrowser')) {
            $browser = 'Samsung Internet';
        } elseif (str_contains($l, 'firefox') || str_contains($l, 'fxios')) {
            $browser = 'Firefox';
        } elseif (str_contains($l, 'headlesschrome')) {
            $browser = 'Headless Chrome';
        } elseif (str_contains($l, 'chrome') || str_contains($l, 'crios')) {
            $browser = 'Chrome';
        } elseif (str_contains($l, 'safari')) {
            $browser = 'Safari';
        } elseif (str_starts_with($l, 'curl')) {
            $browser = 'curl';
        }

        $type = 'desktop';
        if ($client === 'app') {
            $type = 'app';
        } elseif (str_contains($l, 'ipad') || str_contains($l, 'tablet')) {
            $type = 'tablet';
        } elseif (str_contains($l, 'mobi') || str_contains($l, 'android') || str_contains($l, 'iphone')) {
            $type = 'mobile';
        }

        return ['device_type' => $type, 'os' => $os, 'browser' => $browser, 'client' => $client];
    }

    public static function hash(array $d): string
    {
        return hash('sha256', implode('|', [$d['client'] ?? '', $d['device_type'] ?? '', $d['os'] ?? '', $d['browser'] ?? '']));
    }

    public static function maskIp(?string $ip): string
    {
        if (! $ip) {
            return '';
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $p = explode('.', $ip);

            return "{$p[0]}.{$p[1]}.*.*";
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $p = explode(':', $ip);

            return implode(':', array_slice($p, 0, 3)).':****';
        }

        return '***';
    }

    /**
     * Approximate location. Uses an edge/CDN country header when present (Cloudflare CF-IPCountry etc.), else the
     * user's profile country. Never proof of identity.
     *
     * @return array{country:?string,city:?string,source:string}
     */
    public static function location(Request $request, ?User $user = null): array
    {
        foreach (['CF-IPCountry', 'X-Country-Code', 'X-Vercel-IP-Country', 'CloudFront-Viewer-Country'] as $h) {
            $v = strtoupper(trim((string) $request->header($h, '')));
            if (preg_match('/^[A-Z]{2}$/', $v) && $v !== 'XX' && $v !== 'T1') {
                $city = trim((string) ($request->header('CF-IPCity') ?? $request->header('X-Vercel-IP-City') ?? ''));

                return ['country' => $v, 'city' => $city !== '' ? mb_substr(urldecode($city), 0, 100) : null, 'source' => 'header'];
            }
        }
        $country = $user?->country ?: null;
        if (! $country && $user && preg_match('/^[A-Za-z]{2}$/', (string) $user->country_code)) {
            $country = strtoupper((string) $user->country_code);
        }

        return ['country' => $country ? strtoupper($country) : null, 'city' => $user?->city ?: null, 'source' => 'profile'];
    }

    public static function label(array $d): string
    {
        return trim(($d['os'] ?? 'Unknown').' · '.($d['browser'] ?? 'Unknown'));
    }
}
