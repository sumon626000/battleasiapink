<?php

namespace App\Http\Controllers\Api\M17;

use App\Http\Controllers\Controller;
use App\Models\TranslationOverride;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\M17\Locales;
use App\Support\M17\Translations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Module 17 — translation manager: coverage, missing keys, DB overrides (no rebuild), import/export. */
class AdminTranslationsController extends Controller
{
    private function ok(mixed $data, int $code = 200): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $data], $code);
    }

    private function fail(string $message, int $code = 400, array $errors = []): JsonResponse
    {
        return response()->json(['status' => false, 'message' => $message] + ($errors ? ['errors' => $errors] : []), $code);
    }

    private function check(string $app, string $locale): ?JsonResponse
    {
        if (! isset(Translations::APPS[$app]) || ! in_array($locale, Locales::ALL, true)) {
            return $this->fail('Unknown app or language', 404);
        }
        if (! Translations::sourceDir($app)) {
            return $this->fail('Locale source files for this app are not available on the server (run ba:i18n-sync before deploy)', 409);
        }

        return null;
    }

    /** GET /v3/translations/summary */
    public function summary(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'translations.view')) {
            return $deny;
        }
        $rows = [];
        foreach (array_keys(Translations::APPS) as $app) {
            if (! Translations::sourceDir($app)) {
                continue;
            }
            foreach (Locales::ALL as $l) {
                $rows[] = Translations::stats($app, $l) + ['enabled' => in_array($l, Locales::enabled(), true), 'rtl' => Locales::isRtl($l)];
            }
        }

        return $this->ok(['results' => $rows, 'apps' => array_keys(Translations::APPS), 'locales' => Locales::ALL, 'enabled' => Locales::enabled(),
            'canEdit' => AdminAccess::allows($r->attributes->get('authUser'), 'translations.edit')]);
    }

    /** GET /v3/translations?app=player&locale=bn&filter=all|missing|overridden|untranslated&q=&page=&perPage= */
    public function index(Request $r): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'translations.view')) {
            return $deny;
        }
        $app = (string) $r->query('app', 'player');
        $locale = (string) $r->query('locale', 'bn');
        if ($err = $this->check($app, $locale)) {
            return $err;
        }
        $en = Translations::bundled($app, 'en');
        $loc = $locale === 'en' ? $en : Translations::bundled($app, $locale);
        $ovr = Translations::overrides($app, $locale);
        $filter = (string) $r->query('filter', 'all');
        $term = mb_strtolower(trim((string) $r->query('q', '')));
        $rows = [];
        foreach ($en as $k => $src) {
            $b = $loc[$k] ?? null;
            $o = $ovr[$k] ?? null;
            $eff = $o ?? $b;
            $missing = trim((string) $eff) === '';
            $same = ! $missing && $locale !== 'en' && $eff === $src && preg_match('/\p{L}{3,}/u', $src);
            if ($filter === 'missing' && ! $missing) {
                continue;
            }
            if ($filter === 'overridden' && $o === null) {
                continue;
            }
            if ($filter === 'untranslated' && ! $missing && ! $same) {
                continue;
            }
            if ($term !== '' && ! str_contains(mb_strtolower($k.' '.$src.' '.$eff), $term)) {
                continue;
            }
            $rows[] = ['key' => $k, 'source' => $src, 'bundled' => $b, 'override' => $o, 'effective' => $eff, 'missing' => $missing, 'sameAsSource' => (bool) $same];
        }
        $per = max(10, min(200, (int) $r->query('perPage', 50)));
        $total = count($rows);
        $pages = max(1, (int) ceil($total / $per));
        $page = min(max(1, (int) $r->query('page', 1)), $pages);

        return $this->ok(['results' => array_slice($rows, ($page - 1) * $per, $per), 'total' => $total, 'page' => $page, 'pages' => $pages, 'perPage' => $per,
            'stats' => Translations::stats($app, $locale)]);
    }

    /** PUT /v3/translations/{app}/{locale} {key, value, reason?} — upsert one override (empty value = remove). */
    public function upsert(Request $r, string $app, string $locale): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'translations.edit')) {
            return $deny;
        }
        if ($err = $this->check($app, $locale)) {
            return $err;
        }
        $key = (string) $r->input('key', '');
        $en = Translations::bundled($app, 'en');
        if (! array_key_exists($key, $en)) {
            return $this->fail('Validation failed', 422, ['key' => 'Unknown key for this app']);
        }
        $value = (string) $r->input('value', '');
        if (mb_strlen($value) > 5000) {
            return $this->fail('Validation failed', 422, ['value' => 'At most 5000 characters']);
        }
        if (preg_match('/<\s*script|javascript:|on\w+\s*=/i', $value)) {
            return $this->fail('Validation failed', 422, ['value' => 'Scripts and event handlers are not allowed']);
        }
        if (trim($value) !== '' && ($pe = Translations::placeholderError($en[$key], $value))) {
            return $this->fail('Validation failed', 422, ['value' => $pe]);
        }
        $actor = AdminAccess::actorId($r);
        $row = TranslationOverride::where('app', $app)->where('locale', $locale)->where('key', $key)->first();
        $before = $row ? ['value' => $row->value] : [];
        if (trim($value) === '') {
            $row?->delete();
            Audit::log($actor, 'translations.override_removed', 'translation', "{$app}:{$locale}:{$key}", $before, [], $r->input('reason'));
        } else {
            TranslationOverride::updateOrCreate(['app' => $app, 'locale' => $locale, 'key' => $key], ['value' => $value, 'updated_by' => $actor]);
            Audit::log($actor, 'translations.override_saved', 'translation', "{$app}:{$locale}:{$key}", $before, ['value' => $value], $r->input('reason'));
        }
        Translations::bump($app, $locale);
        if ($app === 'player') {
            \App\Support\M17\Seo::bump();
        }

        return $this->ok(['key' => $key, 'override' => trim($value) === '' ? null : $value, 'stats' => Translations::stats($app, $locale)]);
    }

    /** POST /v3/translations/{app}/{locale}/import {values:{key:value}, reason} — bulk overrides (unknown keys / bad placeholders reported, not saved). */
    public function import(Request $r, string $app, string $locale): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'translations.edit')) {
            return $deny;
        }
        if ($err = $this->check($app, $locale)) {
            return $err;
        }
        $values = $r->input('values');
        if (! is_array($values) || ! $values || count($values) > 5000) {
            return $this->fail('Validation failed', 422, ['values' => 'Send an object of key → text (max 5000)']);
        }
        $reason = trim((string) $r->input('reason', ''));
        if (mb_strlen($reason) < 3) {
            return $this->fail('Validation failed', 422, ['reason' => 'A reason is required']);
        }
        $en = Translations::bundled($app, 'en');
        $saved = 0;
        $skipped = [];
        $actor = AdminAccess::actorId($r);
        foreach ($values as $k => $v) {
            $k = (string) $k;
            if (! array_key_exists($k, $en) || ! is_scalar($v) || trim((string) $v) === '' || mb_strlen((string) $v) > 5000) {
                $skipped[$k] = 'unknown key or empty/too long';

                continue;
            }
            if (preg_match('/<\s*script|javascript:|on\w+\s*=/i', (string) $v)) {
                $skipped[$k] = 'scripts not allowed';

                continue;
            }
            if ($pe = Translations::placeholderError($en[$k], (string) $v)) {
                $skipped[$k] = $pe;

                continue;
            }
            TranslationOverride::updateOrCreate(['app' => $app, 'locale' => $locale, 'key' => $k], ['value' => (string) $v, 'updated_by' => $actor]);
            $saved++;
        }
        Translations::bump($app, $locale);
        Audit::log($actor, 'translations.imported', 'translation', "{$app}:{$locale}", [], ['saved' => $saved, 'skipped' => count($skipped)], $reason);

        return $this->ok(['saved' => $saved, 'skipped' => (object) array_slice($skipped, 0, 200, true), 'stats' => Translations::stats($app, $locale)]);
    }

    /** GET /v3/translations/{app}/{locale}/export?filter=missing|all|overrides — JSON for translators. */
    public function export(Request $r, string $app, string $locale): JsonResponse
    {
        if ($deny = AdminAccess::deny($r, 'translations.view')) {
            return $deny;
        }
        if ($err = $this->check($app, $locale)) {
            return $err;
        }
        $en = Translations::bundled($app, 'en');
        $loc = Translations::bundled($app, $locale);
        $ovr = Translations::overrides($app, $locale);
        $filter = (string) $r->query('filter', 'missing');
        $out = [];
        foreach ($en as $k => $src) {
            $eff = $ovr[$k] ?? $loc[$k] ?? '';
            if ($filter === 'missing' && trim((string) $eff) === '') {
                $out[$k] = $src; // English source to translate
            } elseif ($filter === 'overrides' && isset($ovr[$k])) {
                $out[$k] = $ovr[$k];
            } elseif ($filter === 'all') {
                $out[$k] = $eff !== '' ? $eff : $src;
            }
        }

        return response()->json($out, 200, ['Content-Disposition' => "attachment; filename=\"{$app}-{$locale}-{$filter}.json\""], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
}
