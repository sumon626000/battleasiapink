<?php

namespace App\Support;

use App\Models\ModuleSetting;
use App\Models\ModuleSettingVersion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * Foundation (M00) — Settings Hub.
 *
 * Every module declares its admin-editable business settings in `config/modules/<module>.php`:
 *
 *   return [
 *       'label' => 'Missions', 'description' => '...', 'group' => 'Engagement',
 *       'fields' => [
 *           ['key' => 'daily_limit', 'type' => 'int', 'label' => 'Daily limit', 'default' => 5, 'min' => 0, 'max' => 50],
 *       ],
 *   ];
 *
 * and reads them with `Settings::get('missions.daily_limit', 5)`, `Settings::module('missions')`,
 * `Settings::enabled('missions')`. Every module automatically gets a public bool field `enabled`.
 *
 * Field keys: key, type (bool|int|decimal|string|text|select|json|list), label, help, default, min, max, options,
 * group, public (exposed on GET /api/v2/settings/public), locked (read-only in the hub), secret (encrypted at
 * rest, masked in the admin API), nullable, max_length, item_type (list: string|int|decimal|email), format
 * (string: email|url), placeholder.
 */
class Settings
{
    public const TYPES = ['bool', 'int', 'decimal', 'string', 'text', 'select', 'json', 'list'];

    private const CACHE_PREFIX = 'ba:settings-hub:';

    private const SECRET_PREFIX = 'enc:';

    public const CLEAR_SECRET = '__clear__';

    /** @var array<string,array<string,mixed>> raw schemas registered in code */
    private static array $registered = [];

    /** @var array<string,array<string,mixed>>|null normalized schemas (memo) */
    private static ?array $schemas = null;

    /** @var array<string,array{data:array<string,mixed>,version:int}> saved rows (memo) */
    private static array $memo = [];

    // ------------------------------------------------------------------ registry

    /** Register (or override) a module schema from code, e.g. in a service provider's boot(). */
    public static function register(string $module, array $schema): void
    {
        self::assertModuleKey($module);
        self::$registered[$module] = $schema;
        self::$schemas = null;
    }

    /** @return array<string,array<string,mixed>> module => normalized schema (sorted by group, order, label) */
    public static function schemas(): array
    {
        if (self::$schemas !== null) {
            return self::$schemas;
        }
        $raw = [];
        foreach (glob(config_path('modules/*.php')) ?: [] as $file) {
            $module = basename($file, '.php');
            if (! preg_match('/^[a-z][a-z0-9_]{0,63}$/', $module)) {
                continue;
            }
            try {
                $schema = require $file;
            } catch (Throwable $e) {
                Log::error("Settings hub: failed to load {$file}", ['error' => $e->getMessage()]);

                continue;
            }
            if (is_array($schema)) {
                $raw[$module] = $schema;
            }
        }
        foreach (self::$registered as $module => $schema) {
            $raw[$module] = $schema;
        }
        $out = [];
        foreach ($raw as $module => $schema) {
            $out[$module] = self::normalizeSchema($module, $schema);
        }
        uasort($out, fn ($a, $b) => [$a['group'], $a['order'], $a['label']] <=> [$b['group'], $b['order'], $b['label']]);

        return self::$schemas = $out;
    }

    public static function schema(string $module): ?array
    {
        return self::schemas()[$module] ?? null;
    }

    public static function has(string $module): bool
    {
        return isset(self::schemas()[$module]);
    }

    /** @return array<string,mixed> key => default value */
    public static function defaults(string $module): array
    {
        $schema = self::schema($module);
        if (! $schema) {
            return [];
        }
        $out = [];
        foreach ($schema['fields'] as $f) {
            $out[$f['key']] = $f['default'];
        }

        return $out;
    }

    // ------------------------------------------------------------------ reads

    /** Effective values (defaults merged with saved values, secrets decrypted). Unknown module => []. */
    public static function module(string $module): array
    {
        $schema = self::schema($module);
        if (! $schema) {
            return [];
        }
        $saved = self::saved($module)['data'];
        $out = [];
        foreach ($schema['fields'] as $f) {
            $k = $f['key'];
            $v = array_key_exists($k, $saved) ? $saved[$k] : $f['default'];
            if ($f['secret']) {
                $v = self::decryptSecret($v);
            }
            $out[$k] = $v;
        }

        return $out;
    }

    /**
     * "module.key" (or "module.key.nested" for json fields). Returns $default when the module/key is unknown
     * or the stored value is null.
     */
    public static function get(string $path, mixed $default = null): mixed
    {
        $parts = explode('.', $path, 2);
        if (count($parts) < 2) {
            throw new InvalidArgumentException('Settings::get expects "module.key", got '.$path);
        }
        [$module, $key] = $parts;
        $values = self::module($module);
        if ($values === []) {
            return $default;
        }
        if (array_key_exists($key, $values)) {
            return $values[$key] ?? $default;
        }

        return data_get($values, $key, $default);
    }

    /** Module-level kill switch (the auto-added `enabled` field). Unknown modules are treated as enabled. */
    public static function enabled(string $module): bool
    {
        if (! self::has($module)) {
            return true;
        }

        return (bool) (self::module($module)['enabled'] ?? true);
    }

    public static function version(string $module): int
    {
        return self::saved($module)['version'];
    }

    /** @return array{data:array<string,mixed>,version:int,updated_at:?string,updated_by:?int} raw stored row */
    public static function saved(string $module): array
    {
        if (isset(self::$memo[$module])) {
            return self::$memo[$module];
        }
        try {
            $row = Cache::rememberForever(self::CACHE_PREFIX.$module, function () use ($module) {
                $m = ModuleSetting::where('module', $module)->first();

                return [
                    'data' => $m?->data ?? [],
                    'version' => (int) ($m?->version ?? 0),
                    'updated_at' => $m?->updated_at?->toIso8601String(),
                    'updated_by' => $m?->updated_by ? (int) $m->updated_by : null,
                ];
            });
        } catch (Throwable $e) {
            // Table missing (fresh install) or cache down: fall back to defaults instead of breaking callers.
            Log::warning('Settings hub read failed, using defaults', ['module' => $module, 'error' => $e->getMessage()]);
            $row = ['data' => [], 'version' => 0, 'updated_at' => null, 'updated_by' => null];
        }

        return self::$memo[$module] = $row;
    }

    /** @return array<string,array<string,mixed>> module => {field => value} for fields flagged public (+ enabled) */
    public static function publicValues(): array
    {
        $out = [];
        foreach (self::schemas() as $module => $schema) {
            $public = array_filter($schema['fields'], fn ($f) => $f['public'] && ! $f['secret']);
            if (! $public) {
                continue;
            }
            $values = self::module($module);
            foreach ($public as $f) {
                $out[$module][$f['key']] = $values[$f['key']] ?? null;
            }
        }

        return $out;
    }

    /** Values for the admin API: secrets masked (empty string) with a `secretsSet` map. */
    public static function adminValues(string $module): array
    {
        $schema = self::schema($module);
        $values = self::module($module);
        $secrets = [];
        foreach ($schema['fields'] ?? [] as $f) {
            if ($f['secret']) {
                $secrets[$f['key']] = ($values[$f['key']] ?? '') !== '' && $values[$f['key']] !== null;
                $values[$f['key']] = '';
            }
        }

        return ['values' => $values, 'secretsSet' => $secrets];
    }

    /** Drop cached values (all modules when null). */
    public static function forget(?string $module = null): void
    {
        if ($module === null) {
            foreach (array_keys(self::schemas()) as $m) {
                Cache::forget(self::CACHE_PREFIX.$m);
            }
            self::$memo = [];

            return;
        }
        Cache::forget(self::CACHE_PREFIX.$module);
        unset(self::$memo[$module]);
    }

    // ------------------------------------------------------------------ validation

    /**
     * Validate + coerce a (partial) set of values against the module schema.
     *
     * @return array{0:array<string,mixed>,1:array<string,string>} [clean values, errors keyed by field]
     */
    public static function validate(string $module, array $values): array
    {
        $schema = self::schema($module);
        if (! $schema) {
            return [[], ['module' => 'Unknown settings module '.$module]];
        }
        $fields = [];
        foreach ($schema['fields'] as $f) {
            $fields[$f['key']] = $f;
        }
        $clean = [];
        $errors = [];
        foreach ($values as $key => $value) {
            $f = $fields[$key] ?? null;
            if (! $f) {
                $errors[$key] = 'Unknown setting';

                continue;
            }
            if ($f['secret'] && ($value === null || $value === '')) {
                continue; // blank secret = keep the stored one
            }
            if ($f['secret'] && $value === self::CLEAR_SECRET) {
                $clean[$key] = '';

                continue;
            }
            [$ok, $coerced, $err] = self::coerce($f, $value);
            if (! $ok) {
                $errors[$key] = $err;

                continue;
            }
            $clean[$key] = $coerced;
        }

        return [$clean, $errors];
    }

    /** @return array{0:bool,1:mixed,2:?string} */
    private static function coerce(array $f, mixed $v): array
    {
        if ($v === null) {
            return $f['nullable'] ? [true, null, null] : [false, null, 'Value is required'];
        }
        $min = $f['min'];
        $max = $f['max'];
        switch ($f['type']) {
            case 'bool':
                if (is_bool($v)) {
                    return [true, $v, null];
                }
                $b = filter_var($v, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

                return $b === null ? [false, null, 'Must be true or false'] : [true, $b, null];

            case 'int':
                if (is_bool($v) || filter_var($v, FILTER_VALIDATE_INT) === false) {
                    return [false, null, 'Must be a whole number'];
                }
                $n = (int) $v;
                if ($min !== null && $n < $min) {
                    return [false, null, "Must be at least {$min}"];
                }
                if ($max !== null && $n > $max) {
                    return [false, null, "Must be at most {$max}"];
                }

                return [true, $n, null];

            case 'decimal':
                if (is_bool($v) || ! is_numeric($v)) {
                    return [false, null, 'Must be a number'];
                }
                $n = (float) $v;
                if (! is_finite($n)) {
                    return [false, null, 'Must be a finite number'];
                }
                if ($min !== null && $n < $min) {
                    return [false, null, "Must be at least {$min}"];
                }
                if ($max !== null && $n > $max) {
                    return [false, null, "Must be at most {$max}"];
                }
                if ($f['scale'] !== null) {
                    $n = round($n, (int) $f['scale']);
                }

                return [true, $n, null];

            case 'string':
            case 'text':
                if (! is_scalar($v) || is_bool($v)) {
                    return [false, null, 'Must be text'];
                }
                $s = $f['type'] === 'string' ? trim((string) $v) : (string) $v;
                $limit = $f['max_length'] ?? ($f['type'] === 'string' ? 255 : 20000);
                if (mb_strlen($s) > $limit) {
                    return [false, null, "Must be at most {$limit} characters"];
                }
                if ($min !== null && mb_strlen($s) < $min) {
                    return [false, null, "Must be at least {$min} characters"];
                }
                if ($s !== '' && $f['format'] === 'email' && ! filter_var($s, FILTER_VALIDATE_EMAIL)) {
                    return [false, null, 'Must be a valid email address'];
                }
                if ($s !== '' && $f['format'] === 'url' && ! preg_match('#^https?://#i', $s)) {
                    return [false, null, 'Must be an http(s) URL'];
                }
                if ($s !== '' && $f['format'] === 'timezone' && ! in_array($s, timezone_identifiers_list(), true)) {
                    return [false, null, 'Must be a valid timezone (e.g. Asia/Dhaka)'];
                }

                return [true, $s, null];

            case 'select':
                $allowed = array_map(fn ($o) => (string) $o['value'], $f['options']);
                if (! is_scalar($v) || ! in_array((string) $v, $allowed, true)) {
                    return [false, null, 'Must be one of: '.implode(', ', $allowed)];
                }
                foreach ($f['options'] as $o) {
                    if ((string) $o['value'] === (string) $v) {
                        return [true, $o['value'], null];
                    }
                }

                return [false, null, 'Invalid option'];

            case 'json':
                if (is_string($v)) {
                    $decoded = json_decode($v, true);
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        return [false, null, 'Must be valid JSON'];
                    }
                    $v = $decoded;
                }
                if (! is_array($v)) {
                    return [false, null, 'Must be a JSON object or array'];
                }

                return [true, $v, null];

            case 'list':
                if (is_string($v)) {
                    $v = preg_split('/[\r\n,]+/', $v) ?: [];
                }
                if (! is_array($v)) {
                    return [false, null, 'Must be a list'];
                }
                $items = [];
                foreach (array_values($v) as $i => $item) {
                    if (! is_scalar($item) || is_bool($item)) {
                        return [false, null, 'Item '.($i + 1).' must be a plain value'];
                    }
                    $item = is_string($item) ? trim($item) : $item;
                    if ($item === '') {
                        continue;
                    }
                    switch ($f['item_type']) {
                        case 'int':
                            if (filter_var($item, FILTER_VALIDATE_INT) === false) {
                                return [false, null, "Item '{$item}' must be a whole number"];
                            }
                            $item = (int) $item;
                            break;
                        case 'decimal':
                            if (! is_numeric($item)) {
                                return [false, null, "Item '{$item}' must be a number"];
                            }
                            $item = (float) $item;
                            break;
                        case 'email':
                            $item = strtolower((string) $item);
                            if (! filter_var($item, FILTER_VALIDATE_EMAIL)) {
                                return [false, null, "Item '{$item}' must be an email address"];
                            }
                            break;
                        default:
                            $item = (string) $item;
                            if (mb_strlen($item) > ($f['max_length'] ?? 255)) {
                                return [false, null, 'Item is too long'];
                            }
                    }
                    if ($f['options']) {
                        $allowed = array_map(fn ($o) => (string) $o['value'], $f['options']);
                        if (! in_array((string) $item, $allowed, true)) {
                            return [false, null, "Item '{$item}' is not an allowed option"];
                        }
                    }
                    $items[] = $item;
                }
                $items = array_values(array_unique($items, SORT_REGULAR));
                if ($min !== null && count($items) < $min) {
                    return [false, null, "Needs at least {$min} item(s)"];
                }
                if ($max !== null && count($items) > $max) {
                    return [false, null, "At most {$max} item(s)"];
                }

                return [true, $items, null];
        }

        return [false, null, 'Unsupported type'];
    }

    // ------------------------------------------------------------------ writes

    /**
     * Validate and save a partial set of values as a new version (audited). Throws ValidationException (422)
     * on unknown keys, invalid values or attempts to change locked fields.
     *
     * @return array{version:int,changed:array<int,string>}
     */
    public static function update(string $module, array $values, string $reason, ?int $actorId, string $action = 'settings.updated', ?int $rolledBackFrom = null): array
    {
        $schema = self::schema($module);
        if (! $schema) {
            throw ValidationException::withMessages(['module' => 'Unknown settings module '.$module]);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A change reason is required']);
        }
        [$clean, $errors] = self::validate($module, $values);
        $fields = [];
        foreach ($schema['fields'] as $f) {
            $fields[$f['key']] = $f;
        }
        $current = self::module($module);
        foreach ($clean as $k => $v) {
            if ($fields[$k]['locked'] && $v !== $current[$k]) {
                $errors[$k] = 'This setting is locked and cannot be changed';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $result = DB::transaction(function () use ($module, $clean, $fields, $reason, $actorId, $action, $rolledBackFrom) {
            $row = ModuleSetting::where('module', $module)->lockForUpdate()->first()
                ?? new ModuleSetting(['module' => $module, 'data' => [], 'version' => 0]);
            $stored = $row->data ?? [];
            $defaults = self::defaults($module);
            $changed = [];
            $before = [];
            $after = [];
            foreach ($clean as $k => $v) {
                $old = array_key_exists($k, $stored) ? $stored[$k] : $defaults[$k];
                if ($fields[$k]['secret']) {
                    $oldPlain = self::decryptSecret($old);
                    if ($oldPlain === $v) {
                        continue;
                    }
                    $stored[$k] = $v === '' ? '' : self::SECRET_PREFIX.Crypt::encryptString((string) $v);
                    $before[$k] = $oldPlain ? '***' : '';
                    $after[$k] = $v === '' ? '' : '***';
                    $changed[] = $k;

                    continue;
                }
                if ($old === $v) {
                    continue;
                }
                $stored[$k] = $v;
                $before[$k] = $old;
                $after[$k] = $v;
                $changed[] = $k;
            }
            if (! $changed) {
                return ['version' => (int) $row->version, 'changed' => []];
            }
            $row->data = $stored;
            $row->version = (int) $row->version + 1;
            $row->updated_by = $actorId;
            $row->save();
            ModuleSettingVersion::create([
                'module' => $module,
                'version' => $row->version,
                'data' => $stored,
                'changed_keys' => $changed,
                'reason' => Str::limit($reason, 500, ''),
                'actor_id' => $actorId,
                'rolled_back_from' => $rolledBackFrom,
            ]);
            Audit::log($actorId, $action, 'module_settings', $module, $before, $after, $reason, ['version' => $row->version]);

            return ['version' => (int) $row->version, 'changed' => $changed];
        });

        self::forget($module);

        return $result;
    }

    /**
     * Restore the values of a previous version (0 = schema defaults) as a NEW version. Keys no longer in the
     * schema are dropped; values that no longer validate fall back to the current default.
     *
     * @return array{version:int,changed:array<int,string>}
     */
    public static function rollback(string $module, int $version, string $reason, ?int $actorId): array
    {
        if (! self::has($module)) {
            throw ValidationException::withMessages(['module' => 'Unknown settings module '.$module]);
        }
        if ($version === 0) {
            $target = [];
        } else {
            $v = ModuleSettingVersion::where('module', $module)->where('version', $version)->first();
            if (! $v) {
                throw ValidationException::withMessages(['version' => 'Version not found']);
            }
            $target = $v->data ?? [];
        }
        $schema = self::schema($module);
        $values = [];
        foreach ($schema['fields'] as $f) {
            $k = $f['key'];
            if ($f['locked']) {
                continue;
            }
            $raw = array_key_exists($k, $target) ? $target[$k] : $f['default'];
            if ($f['secret']) {
                $plain = self::decryptSecret($raw);
                $values[$k] = ($plain === '' || $plain === null) ? self::CLEAR_SECRET : $plain;

                continue;
            }
            [$ok, $coerced] = self::coerce($f, $raw);
            $values[$k] = $ok ? $coerced : $f['default'];
        }

        return self::update($module, $values, $reason, $actorId, 'settings.rolled_back', $version);
    }

    /**
     * Version history with per-version changes ({key, from, to}); secrets masked.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function versions(string $module, int $limit = 50): array
    {
        $schema = self::schema($module);
        if (! $schema) {
            return [];
        }
        $secret = [];
        foreach ($schema['fields'] as $f) {
            if ($f['secret']) {
                $secret[$f['key']] = true;
            }
        }
        $defaults = self::defaults($module);
        $rows = ModuleSettingVersion::where('module', $module)->orderByDesc('version')->limit($limit)->get()->reverse()->values();
        $prev = [];
        if ($rows->isNotEmpty() && $rows[0]->version > 1) {
            $prev = ModuleSettingVersion::where('module', $module)->where('version', '<', $rows[0]->version)
                ->orderByDesc('version')->first()?->data ?? [];
        }
        $out = [];
        foreach ($rows as $r) {
            $data = $r->data ?? [];
            $changes = [];
            foreach ((array) ($r->changed_keys ?? []) as $k) {
                $from = array_key_exists($k, $prev) ? $prev[$k] : ($defaults[$k] ?? null);
                $to = array_key_exists($k, $data) ? $data[$k] : ($defaults[$k] ?? null);
                if (isset($secret[$k])) {
                    $from = self::decryptSecret($from) ? '***' : '';
                    $to = self::decryptSecret($to) ? '***' : '';
                }
                $changes[] = ['key' => $k, 'from' => $from, 'to' => $to];
            }
            $out[] = [
                'version' => (int) $r->version,
                'changes' => $changes,
                'reason' => $r->reason,
                'actorId' => $r->actor_id ? (string) $r->actor_id : null,
                'rolledBackFrom' => $r->rolled_back_from,
                'createdAt' => $r->created_at?->toIso8601String(),
            ];
            $prev = $data;
        }

        return array_reverse($out);
    }

    // ------------------------------------------------------------------ internals

    private static function assertModuleKey(string $module): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]{0,63}$/', $module)) {
            throw new InvalidArgumentException("Invalid settings module key '{$module}' (use lower_snake_case)");
        }
    }

    private static function decryptSecret(mixed $v): mixed
    {
        if (is_string($v) && str_starts_with($v, self::SECRET_PREFIX)) {
            try {
                return Crypt::decryptString(substr($v, strlen(self::SECRET_PREFIX)));
            } catch (Throwable) {
                return '';
            }
        }

        return $v;
    }

    private static function normalizeSchema(string $module, array $schema): array
    {
        $fields = [];
        $seen = [];
        $hasEnabled = false;
        foreach ((array) ($schema['fields'] ?? []) as $raw) {
            if (! is_array($raw) || empty($raw['key']) || ! preg_match('/^[a-z][a-z0-9_]{0,63}$/', (string) $raw['key'])) {
                Log::warning("Settings hub: invalid field in module {$module}", ['field' => $raw]);

                continue;
            }
            $f = self::normalizeField($raw);
            if (isset($seen[$f['key']])) {
                continue;
            }
            $seen[$f['key']] = true;
            if ($f['key'] === 'enabled') {
                $hasEnabled = true;
            }
            $fields[] = $f;
        }
        $canDisable = (bool) ($schema['can_disable'] ?? true);
        if (! $hasEnabled) {
            array_unshift($fields, self::normalizeField([
                'key' => 'enabled',
                'type' => 'bool',
                'label' => 'Module enabled',
                'help' => $canDisable
                    ? 'Master switch for this module. When off, its player-facing features are hidden/blocked.'
                    : 'This module is mandatory (security / financial integrity) and cannot be disabled.',
                'default' => (bool) ($schema['enabled_default'] ?? true),
                'group' => 'General',
                'public' => true,
                'locked' => ! $canDisable,
            ]));
        }

        return [
            'module' => $module,
            'label' => (string) ($schema['label'] ?? Str::headline($module)),
            'description' => (string) ($schema['description'] ?? ''),
            'group' => (string) ($schema['group'] ?? 'General'),
            'icon' => $schema['icon'] ?? null,
            'order' => (int) ($schema['order'] ?? 100),
            'canDisable' => $canDisable,
            'permission' => (string) ($schema['permission'] ?? 'settings.edit'),
            'fields' => $fields,
        ];
    }

    private static function normalizeField(array $raw): array
    {
        $type = in_array($raw['type'] ?? 'string', self::TYPES, true) ? ($raw['type'] ?? 'string') : 'string';
        $options = [];
        foreach ((array) ($raw['options'] ?? []) as $k => $o) {
            if (is_array($o)) {
                $options[] = ['value' => $o['value'] ?? $k, 'label' => (string) ($o['label'] ?? ($o['value'] ?? $k))];
            } elseif (is_int($k)) {
                $options[] = ['value' => $o, 'label' => (string) $o];
            } else {
                $options[] = ['value' => $k, 'label' => (string) $o];
            }
        }
        $default = $raw['default'] ?? match ($type) {
            'bool' => false,
            'int' => 0,
            'decimal' => 0.0,
            'select' => $options[0]['value'] ?? null,
            'json', 'list' => [],
            default => '',
        };

        return [
            'key' => (string) $raw['key'],
            'type' => $type,
            'label' => (string) ($raw['label'] ?? Str::headline((string) $raw['key'])),
            'help' => (string) ($raw['help'] ?? ''),
            'default' => $default,
            'min' => isset($raw['min']) ? $raw['min'] + 0 : null,
            'max' => isset($raw['max']) ? $raw['max'] + 0 : null,
            'scale' => isset($raw['scale']) ? (int) $raw['scale'] : null,
            'options' => $options,
            'group' => (string) ($raw['group'] ?? 'General'),
            'public' => (bool) ($raw['public'] ?? false),
            'locked' => (bool) ($raw['locked'] ?? false),
            'secret' => (bool) ($raw['secret'] ?? false),
            'nullable' => (bool) ($raw['nullable'] ?? false),
            'max_length' => isset($raw['max_length']) ? (int) $raw['max_length'] : null,
            'item_type' => (string) ($raw['item_type'] ?? 'string'),
            'format' => $raw['format'] ?? null,
            'placeholder' => $raw['placeholder'] ?? null,
        ];
    }
}
