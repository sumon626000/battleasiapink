<?php

namespace App\Http\Controllers\Api\M02;

use App\Http\Controllers\Controller;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\Settings;
use App\Support\Themes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Module 02 — user color themes (public list, player preference, validated admin editor on top of the Settings Hub). */
class ThemeController extends Controller
{
    // ---- GET /api/v2/themes (public) ----
    public function index(): JsonResponse
    {
        return response()->json(['status' => true, 'data' => Themes::publicPayload()])
            ->header('Cache-Control', 'public, max-age=30');
    }

    // ---- GET /api/v2/users/me/theme (jwt.auth) ----
    public function mine(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');

        return response()->json(['status' => true, 'data' => [
            'themeKey' => $user->theme_key ?: null,
            'effectiveTheme' => Themes::effectiveKey($user->theme_key),
        ]]);
    }

    // ---- PUT /api/v2/users/me/theme {themeKey} (jwt.auth) — null/"" resets to the admin default ----
    public function update(Request $request): JsonResponse
    {
        $user = $request->attributes->get('authUser');
        if (! Themes::featureEnabled()) {
            return response()->json(['status' => false, 'message' => 'Color themes are currently disabled'], 403);
        }
        $key = $request->input('themeKey', $request->input('theme_key'));
        if ($key !== null && ! is_string($key)) {
            return $this->invalid(['themeKey' => 'Must be a theme key']);
        }
        $key = $key === null ? null : strtolower(trim($key));
        if ($key === '') {
            $key = null;
        }
        if ($key !== null && ! in_array($key, Themes::enabledKeys(), true)) {
            return $this->invalid(['themeKey' => 'Unknown or disabled theme']);
        }
        $before = $user->theme_key ?: null;
        if ($before !== $key) {
            $user->theme_key = $key;
            $user->save();
            Audit::log((int) $user->id, 'user.theme_changed', 'user', (string) $user->id, ['theme_key' => $before], ['theme_key' => $key]);
        }

        return response()->json([
            'status' => true,
            'message' => $before === $key ? 'No changes' : 'Theme saved',
            'data' => ['themeKey' => $key, 'effectiveTheme' => Themes::effectiveKey($key)],
        ]);
    }

    // ---- GET /api/v3/themes (jwt.admin + settings.view) ----
    public function adminIndex(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'settings.view')) {
            return $deny;
        }

        return response()->json(['status' => true, 'data' => $this->adminPayload()]);
    }

    // ---- PUT /api/v3/themes {enabled?, defaultTheme?, allowGuestChoice?, themes?, reason} (jwt.admin + settings.edit) ----
    public function adminUpdate(Request $request): JsonResponse
    {
        $schema = Settings::schema('themes');
        if ($deny = AdminAccess::deny($request, $schema['permission'] ?? 'settings.edit')) {
            return $deny;
        }
        $reason = trim((string) $request->input('reason', ''));
        $errors = [];
        $values = [];
        if (mb_strlen($reason) < 3) {
            $errors['reason'] = 'A change reason (at least 3 characters) is required';
        }
        if ($request->has('enabled')) {
            $values['enabled'] = $request->input('enabled');
        }
        if ($request->has('allowGuestChoice')) {
            $values['allow_guest_choice'] = $request->input('allowGuestChoice');
        }
        $themes = null;
        if ($request->has('themes')) {
            [$themes, $themeErrors] = Themes::validateList($request->input('themes'));
            $errors += $themeErrors;
            $values['themes'] = $themes;
        }
        $default = $request->has('defaultTheme') ? $request->input('defaultTheme') : Themes::defaultKey();
        if (! is_string($default) || ! in_array($default, Themes::KEYS, true)) {
            $errors['defaultTheme'] = 'Unknown theme key';
        } else {
            if ($request->has('defaultTheme')) {
                $values['default_theme'] = $default;
            }
            $list = $themes ?? Themes::all();
            foreach ($list as $t) {
                if ($t['key'] === $default && empty($t['enabled'])) {
                    $errors['defaultTheme'] = 'The default theme must stay enabled';
                }
            }
        }
        if (! $values && ! $errors) {
            $errors['values'] = 'Nothing to save';
        }
        if ($errors) {
            return $this->invalid($errors);
        }
        try {
            $res = Settings::update('themes', $values, $reason, AdminAccess::actorId($request));
        } catch (ValidationException $e) {
            return $this->invalid(array_map(fn ($m) => is_array($m) ? (string) ($m[0] ?? '') : (string) $m, $e->errors()));
        }

        return response()->json([
            'status' => true,
            'message' => $res['changed'] ? 'Color themes saved' : 'No changes',
            'data' => $this->adminPayload() + ['changed' => $res['changed']],
        ]);
    }

    private function adminPayload(): array
    {
        return [
            'enabled' => Themes::featureEnabled(),
            'defaultTheme' => Themes::defaultKey(),
            'allowGuestChoice' => (bool) Settings::get('themes.allow_guest_choice', true),
            'themes' => Themes::adminList(),
            'shipped' => Themes::defaults(),
            'minContrast' => Themes::MIN_CONTRAST,
            'version' => Settings::version('themes'),
        ];
    }

    private function invalid(array $errors): JsonResponse
    {
        return response()->json(['status' => false, 'message' => (string) reset($errors), 'errors' => $errors], 422);
    }
}
