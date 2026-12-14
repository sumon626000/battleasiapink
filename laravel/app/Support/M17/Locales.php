<?php

namespace App\Support\M17;

use App\Support\Settings;
use Illuminate\Http\Request;

/** Module 17 — active locales, fallback, RTL and request locale resolution. */
class Locales
{
    public const ALL = ['en', 'bn', 'hi', 'ur', 'zh'];

    /** @return list<string> */
    public static function enabled(): array
    {
        $list = array_values(array_intersect(self::ALL, (array) Settings::get('localization.enabled_locales', self::ALL)));
        if (! in_array('en', $list, true)) {
            array_unshift($list, 'en'); // English is the source language and always available
        }

        return $list;
    }

    public static function default(): string
    {
        $d = (string) Settings::get('localization.default_locale', 'en');

        return in_array($d, self::enabled(), true) ? $d : 'en';
    }

    public static function fallback(): string
    {
        $f = (string) Settings::get('localization.fallback_locale', 'en');

        return in_array($f, self::ALL, true) ? $f : 'en';
    }

    /** @return list<string> */
    public static function rtl(): array
    {
        return array_values(array_intersect(self::ALL, (array) Settings::get('localization.rtl_locales', ['ur'])));
    }

    public static function isRtl(string $locale): bool
    {
        return in_array($locale, self::rtl(), true);
    }

    public static function normalize(?string $raw): ?string
    {
        $l = strtolower(substr(trim((string) $raw), 0, 2));

        return in_array($l, self::enabled(), true) ? $l : null;
    }

    /** ?locale= / ?lang= query, else Accept-Language, else default. */
    public static function fromRequest(Request $r): string
    {
        foreach ([$r->query('locale'), $r->query('lang')] as $q) {
            if (is_string($q) && ($l = self::normalize($q))) {
                return $l;
            }
        }
        foreach (explode(',', (string) $r->header('Accept-Language', '')) as $part) {
            if ($l = self::normalize(trim(explode(';', $part)[0]))) {
                return $l;
            }
        }

        return self::default();
    }

    /** ?lang= / ?locale= only (crawlers: the URL decides the language, matching canonical/hreflang), else default. */
    public static function fromQuery(Request $r): string
    {
        foreach ([$r->query('lang'), $r->query('locale')] as $q) {
            if (is_string($q) && ($l = self::normalize($q))) {
                return $l;
            }
        }

        return self::default();
    }

    /** Locale chain for content fallback: requested → fallback → en. */
    public static function chain(string $locale): array
    {
        return array_values(array_unique([$locale, self::fallback(), 'en']));
    }
}
