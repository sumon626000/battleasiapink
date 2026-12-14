<?php

namespace App\Http\Controllers\Api\M00;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Foundation (M00) — Settings Hub admin API (jwt.admin + settings.view / settings.edit). */
class SettingsHubController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'settings.view')) {
            return $deny;
        }
        $modules = [];
        foreach (Settings::schemas() as $module => $schema) {
            $modules[] = $this->payload($module, $schema);
        }

        return response()->json(['status' => true, 'data' => ['modules' => $modules, 'types' => Settings::TYPES]]);
    }

    public function show(Request $request, string $module): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'settings.view')) {
            return $deny;
        }
        $schema = Settings::schema($module);
        if (! $schema) {
            return response()->json(['status' => false, 'message' => 'Settings module not found'], 404);
        }

        return response()->json(['status' => true, 'data' => $this->payload($module, $schema)]);
    }

    public function update(Request $request, string $module): JsonResponse
    {
        $schema = Settings::schema($module);
        if (! $schema) {
            return response()->json(['status' => false, 'message' => 'Settings module not found'], 404);
        }
        if ($deny = AdminAccess::deny($request, $schema['permission'])) {
            return $deny;
        }
        $values = $request->input('values');
        $reason = trim((string) $request->input('reason', ''));
        $errors = [];
        if (! is_array($values) || $values === []) {
            $errors['values'] = 'Send the changed settings as an object in "values"';
        }
        if (mb_strlen($reason) < 3) {
            $errors['reason'] = 'A change reason (at least 3 characters) is required';
        }
        if ($errors) {
            return $this->invalid($errors);
        }
        try {
            $res = Settings::update($module, $values, $reason, AdminAccess::actorId($request));
        } catch (ValidationException $e) {
            return $this->invalid(array_map(fn ($m) => is_array($m) ? (string) ($m[0] ?? '') : (string) $m, $e->errors()));
        }

        return response()->json([
            'status' => true,
            'message' => $res['changed'] ? 'Settings saved' : 'No changes',
            'data' => $this->payload($module, $schema) + ['changed' => $res['changed']],
        ]);
    }

    public function versions(Request $request, string $module): JsonResponse
    {
        if ($deny = AdminAccess::deny($request, 'settings.view')) {
            return $deny;
        }
        if (! Settings::has($module)) {
            return response()->json(['status' => false, 'message' => 'Settings module not found'], 404);
        }
        $limit = max(1, min(200, (int) $request->query('limit', 50)));
        $rows = Settings::versions($module, $limit);
        $names = User::whereIn('id', array_filter(array_column($rows, 'actorId')))->get(['id', 'username', 'display_name'])
            ->mapWithKeys(fn ($u) => [(string) $u->id => $u->display_name ?: $u->username]);
        foreach ($rows as &$r) {
            $r['actorName'] = $r['actorId'] ? ($names[$r['actorId']] ?? null) : null;
        }
        unset($r);

        return response()->json(['status' => true, 'data' => ['module' => $module, 'current' => Settings::version($module), 'results' => $rows]]);
    }

    public function rollback(Request $request, string $module, string $version): JsonResponse
    {
        $schema = Settings::schema($module);
        if (! $schema) {
            return response()->json(['status' => false, 'message' => 'Settings module not found'], 404);
        }
        if ($deny = AdminAccess::deny($request, $schema['permission'])) {
            return $deny;
        }
        $reason = trim((string) $request->input('reason', ''));
        if (mb_strlen($reason) < 3) {
            return $this->invalid(['reason' => 'A rollback reason (at least 3 characters) is required']);
        }
        try {
            $res = Settings::rollback($module, (int) $version, "Rollback to v{$version}: {$reason}", AdminAccess::actorId($request));
        } catch (ValidationException $e) {
            return $this->invalid(array_map(fn ($m) => is_array($m) ? (string) ($m[0] ?? '') : (string) $m, $e->errors()));
        }

        return response()->json([
            'status' => true,
            'message' => $res['changed'] ? "Rolled back to v{$version}" : 'Already matches that version',
            'data' => $this->payload($module, $schema) + ['changed' => $res['changed']],
        ]);
    }

    private function payload(string $module, array $schema): array
    {
        $saved = Settings::saved($module);
        $admin = Settings::adminValues($module);

        return [
            'module' => $module,
            'label' => $schema['label'],
            'description' => $schema['description'],
            'group' => $schema['group'],
            'icon' => $schema['icon'],
            'canDisable' => $schema['canDisable'],
            'permission' => $schema['permission'],
            'enabled' => Settings::enabled($module),
            'fields' => $schema['fields'],
            'values' => $admin['values'],
            'secretsSet' => (object) $admin['secretsSet'],
            'version' => $saved['version'],
            'updatedAt' => $saved['updated_at'],
            'updatedBy' => $saved['updated_by'] ? (string) $saved['updated_by'] : null,
        ];
    }

    private function invalid(array $errors): JsonResponse
    {
        return response()->json(['status' => false, 'message' => (string) reset($errors), 'errors' => $errors], 422);
    }
}
