<?php

namespace App\Support;

/**
 * Module 02 — User color themes. Eight fixed theme keys; admins edit the name, colour codes, enable flag and the
 * default via the Settings Hub (`themes` module). Everything served to clients goes through {@see resolved()} so a
 * malformed hub edit can never inject arbitrary CSS: every colour is re-validated as `#rrggbb` and falls back to the
 * shipped palette.
 */
class Themes
{
    public const KEYS = ['violet', 'blue', 'cyan', 'emerald', 'orange', 'rose', 'crimson', 'gold'];

    public const COLOR_FIELDS = ['primary', 'primary_2', 'primary_3', 'accent', 'highlight', 'border'];

    /** Minimum white-on-primary contrast accepted on save (WCAG AA large text / UI components). */
    public const MIN_CONTRAST = 3.0;

    /** Shipped palettes — every primary keeps >= 4.5:1 (WCAG AA) with white button text. */
    public static function defaults(): array
    {
        $p = fn (string $key, string $name, string $primary, string $p2, string $p3, string $accent, string $highlight) => [
            'key' => $key, 'name' => $name, 'primary' => $primary, 'primary_2' => $p2, 'primary_3' => $p3,
            'accent' => $accent, 'highlight' => $highlight, 'border' => $primary, 'enabled' => true,
        ];

        return [
            $p('violet', 'Royal Violet', '#7a2bf5', '#9b30e8', '#b388ff', '#b04cf2', '#efe6ff'),
            $p('blue', 'Ocean Blue', '#2459e0', '#2d6ae6', '#9dbbff', '#4f8cff', '#e5edff'),
            $p('cyan', 'Arctic Cyan', '#0b7285', '#0c7f94', '#7fdcec', '#0e8aa0', '#ddf4f8'),
            $p('emerald', 'Emerald', '#047857', '#08865f', '#7fe0bd', '#10a374', '#dff5ec'),
            $p('orange', 'Blaze Orange', '#c2410c', '#c9470d', '#ffb78a', '#e25f1a', '#ffece1'),
            $p('rose', 'Rose Pink', '#be185d', '#d0246f', '#f9a8d4', '#e5468c', '#fde6f0'),
            $p('crimson', 'Crimson', '#b91c1c', '#cf2a2a', '#fca5a5', '#e5484d', '#fde7e7'),
            $p('gold', 'Royal Gold', '#8a5a00', '#9f6c00', '#f5c84c', '#b47e00', '#fdf1d4'),
        ];
    }

    public static function featureEnabled(): bool
    {
        return Settings::enabled('themes');
    }

    /**
     * Sanitised list of all 8 themes in canonical order (saved values merged over the shipped palette).
     *
     * @return array<int,array{key:string,name:string,primary:string,primary_2:string,primary_3:string,accent:string,highlight:string,border:string,enabled:bool}>
     */
    public static function all(): array
    {
        $saved = Settings::get('themes.themes', []);
        $byKey = [];
        if (is_array($saved)) {
            foreach ($saved as $row) {
                if (is_array($row) && isset($row['key']) && is_string($row['key'])) {
                    $byKey[$row['key']] = $row;
                }
            }
        }
        $out = [];
        foreach (self::defaults() as $def) {
            $row = $byKey[$def['key']] ?? [];
            $theme = $def;
            $name = isset($row['name']) && is_string($row['name']) ? trim(strip_tags($row['name'])) : '';
            if ($name !== '' && mb_strlen($name) <= 30) {
                $theme['name'] = $name;
            }
            foreach (self::COLOR_FIELDS as $f) {
                if (isset($row[$f]) && self::isHex($row[$f])) {
                    $theme[$f] = strtolower($row[$f]);
                }
            }
            if (array_key_exists('enabled', $row)) {
                $theme['enabled'] = filter_var($row['enabled'], FILTER_VALIDATE_BOOLEAN);
            }
            $out[] = $theme;
        }
        // The default theme is always enabled.
        $default = self::defaultKey();
        foreach ($out as &$t) {
            if ($t['key'] === $default) {
                $t['enabled'] = true;
            }
        }

        return $out;
    }

    /** Effective default key: the configured one when known, else violet. */
    public static function defaultKey(): string
    {
        $key = (string) Settings::get('themes.default_theme', 'violet');

        return in_array($key, self::KEYS, true) ? $key : 'violet';
    }

    /** @return array<int,string> keys a user may select right now */
    public static function enabledKeys(): array
    {
        if (! self::featureEnabled()) {
            return [self::defaultKey()];
        }

        return array_values(array_map(fn ($t) => $t['key'], array_filter(self::all(), fn ($t) => $t['enabled'])));
    }

    /** Key that should actually be shown for a user's stored choice. */
    public static function effectiveKey(?string $userKey): string
    {
        if ($userKey && in_array($userKey, self::enabledKeys(), true)) {
            return $userKey;
        }

        return self::defaultKey();
    }

    /** Public payload (guests + players): feature flag, default, enabled themes. */
    public static function publicPayload(): array
    {
        $enabled = self::featureEnabled();
        $themes = array_values(array_filter(self::all(), fn ($t) => $enabled ? $t['enabled'] : $t['key'] === self::defaultKey()));

        return [
            'enabled' => $enabled,
            'defaultTheme' => self::defaultKey(),
            'allowGuestChoice' => (bool) Settings::get('themes.allow_guest_choice', true),
            'themes' => array_map(fn ($t) => [
                'key' => $t['key'], 'name' => $t['name'], 'primary' => $t['primary'], 'primary2' => $t['primary_2'],
                'primary3' => $t['primary_3'], 'accent' => $t['accent'], 'highlight' => $t['highlight'], 'border' => $t['border'],
            ], $themes),
        ];
    }

    public static function isHex(mixed $v): bool
    {
        return is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) === 1;
    }

    /** WCAG 2.x contrast ratio between two #rrggbb colours. */
    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);
        [$hi, $lo] = $la > $lb ? [$la, $lb] : [$lb, $la];

        return round(($hi + 0.05) / ($lo + 0.05), 2);
    }

    private static function luminance(string $hex): float
    {
        $c = [];
        foreach ([1, 3, 5] as $i) {
            $v = hexdec(substr($hex, $i, 2)) / 255;
            $c[] = $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }

        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    }

    /**
     * Validate an admin-submitted theme list. Returns [clean list in canonical order, errors keyed `themes.<i>.<field>`].
     *
     * @return array{0:array<int,array<string,mixed>>,1:array<string,string>}
     */
    public static function validateList(mixed $list): array
    {
        if (! is_array($list) || ! array_is_list($list)) {
            return [[], ['themes' => 'Send the themes as a list']];
        }
        $errors = [];
        $byKey = [];
        foreach ($list as $i => $row) {
            if (! is_array($row)) {
                $errors["themes.$i"] = 'Each theme must be an object';

                continue;
            }
            $key = $row['key'] ?? null;
            if (! is_string($key) || ! in_array($key, self::KEYS, true)) {
                $errors["themes.$i.key"] = 'Unknown theme key (allowed: '.implode(', ', self::KEYS).')';

                continue;
            }
            if (isset($byKey[$key])) {
                $errors["themes.$i.key"] = "Duplicate theme {$key}";

                continue;
            }
            $name = is_string($row['name'] ?? null) ? trim(strip_tags($row['name'])) : '';
            if ($name === '' || mb_strlen($name) > 30) {
                $errors["themes.$i.name"] = 'Name is required (max 30 characters)';
            }
            $clean = ['key' => $key, 'name' => $name];
            foreach (self::COLOR_FIELDS as $f) {
                $v = $row[$f] ?? null;
                if (! self::isHex($v)) {
                    $errors["themes.$i.$f"] = 'Must be a #rrggbb colour';

                    continue;
                }
                $clean[$f] = strtolower($v);
            }
            if (isset($clean['primary']) && self::contrast($clean['primary'], '#ffffff') < self::MIN_CONTRAST) {
                $errors["themes.$i.primary"] = 'White text on this primary colour is unreadable (contrast '
                    .self::contrast($clean['primary'], '#ffffff').':1, need at least '.self::MIN_CONTRAST.':1)';
            }
            $enabled = filter_var($row['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($enabled === null) {
                $errors["themes.$i.enabled"] = 'Must be true or false';
            }
            $clean['enabled'] = (bool) $enabled;
            $byKey[$key] = $clean;
        }
        foreach (self::KEYS as $k) {
            if (! isset($byKey[$k]) && ! $errors) {
                $errors['themes'] = "All eight themes are required (missing {$k})";
            }
        }
        $ordered = [];
        foreach (self::KEYS as $k) {
            if (isset($byKey[$k])) {
                $ordered[] = $byKey[$k];
            }
        }

        return [$ordered, $errors];
    }

    /** Admin view: every theme with contrast diagnostics. */
    public static function adminList(): array
    {
        return array_map(fn ($t) => $t + [
            'contrast' => [
                'whiteOnPrimary' => self::contrast($t['primary'], '#ffffff'),
                'whiteOnPrimary2' => self::contrast($t['primary_2'], '#ffffff'),
                'primaryOnHighlight' => self::contrast($t['primary'], $t['highlight']),
            ],
        ], self::all());
    }
}
