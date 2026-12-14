<?php

namespace App\Support\M17;

use App\Models\TranslationOverride;
use Illuminate\Support\Facades\Cache;

/**
 * Module 17 — translation manager. Bundled strings come from each web app's `src/locales/*.json`
 * (dev: read straight from the sibling app folders; production: copies in `resources/i18n/<app>/` made by `ba:i18n-sync`).
 * Overrides live in `translation_overrides` and are served to the apps at runtime (no rebuild).
 */
class Translations
{
    public const APPS = ['player' => 'battleasia.gg', 'shop' => 'shop.battleasia.gg', 'admin' => 'admin.battleasia.gg'];

    public static function sourceDir(string $app): ?string
    {
        $folder = self::APPS[$app] ?? null;
        if (! $folder) {
            return null;
        }
        foreach ([env('I18N_SOURCE_ROOT') ? rtrim((string) env('I18N_SOURCE_ROOT'), '/')."/{$folder}/src/locales" : null,
            base_path("../{$folder}/src/locales"), resource_path("i18n/{$app}")] as $dir) {
            if ($dir && is_file("{$dir}/en.json")) {
                return $dir;
            }
        }

        return null;
    }

    /** @return array<string,string> */
    public static function bundled(string $app, string $locale): array
    {
        $dir = self::sourceDir($app);
        $file = $dir ? "{$dir}/{$locale}.json" : null;
        if (! $file || ! is_file($file)) {
            return [];
        }
        $key = 'm17:i18n:bundle:'.$app.':'.$locale.':'.filemtime($file);

        return Cache::remember($key, 3600, function () use ($file) {
            $d = json_decode((string) file_get_contents($file), true);

            return is_array($d) ? array_map('strval', array_filter($d, 'is_scalar')) : [];
        });
    }

    public static function version(string $app, string $locale): int
    {
        return (int) Cache::get("m17:i18n:ver:{$app}:{$locale}", 1);
    }

    public static function bump(string $app, string $locale): void
    {
        Cache::forever("m17:i18n:ver:{$app}:{$locale}", self::version($app, $locale) + 1);
    }

    /** @return array<string,string> */
    public static function overrides(string $app, string $locale): array
    {
        return Cache::remember("m17:i18n:ovr:{$app}:{$locale}:v".self::version($app, $locale), 600,
            fn () => TranslationOverride::where('app', $app)->where('locale', $locale)->pluck('value', 'key')->map(fn ($v) => (string) $v)->all());
    }

    /** Coverage for one app+locale. */
    public static function stats(string $app, string $locale): array
    {
        $en = self::bundled($app, 'en');
        $loc = $locale === 'en' ? $en : self::bundled($app, $locale);
        $ovr = self::overrides($app, $locale);
        $missing = 0;
        foreach ($en as $k => $v) {
            if (trim((string) ($ovr[$k] ?? $loc[$k] ?? '')) === '') {
                $missing++;
            }
        }
        $total = count($en);

        return ['app' => $app, 'locale' => $locale, 'total' => $total, 'bundled' => count(array_intersect_key($loc, $en)),
            'overrides' => count($ovr), 'missing' => $missing, 'coverage' => $total ? round(($total - $missing) / $total * 100, 1) : 100.0];
    }

    /** Placeholders ({0}, {name}, {{var}}) of a source string must survive in a translation. */
    public static function placeholderError(string $source, string $value): ?string
    {
        preg_match_all('/\{\{?\s*[\w.]+\s*\}?\}/', $source, $a);
        preg_match_all('/\{\{?\s*[\w.]+\s*\}?\}/', $value, $b);
        $x = $a[0];
        $y = $b[0];
        sort($x);
        sort($y);

        return $x === $y ? null : 'Keep the placeholders '.implode(' ', array_unique($a[0])).' exactly';
    }
}
