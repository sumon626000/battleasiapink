<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoleController extends Controller
{
    public const ALL_PERMISSIONS = [
        'users.view', 'users.create', 'users.edit', 'users.delete', 'users.balance',
        'roles.view', 'roles.edit',
        'matches.view', 'matches.create', 'matches.edit', 'matches.delete', 'matches.result',
        'payments.view', 'payments.manage',
        'shop.view', 'shop.create', 'shop.edit', 'shop.delete',
        'notifications.send',
        'feed.view', 'feed.manage',
        'customer-support.view',
        'engagement.view', 'engagement.edit',
        'integrity.view', 'integrity.manage',
        'settings.view', 'settings.edit', 'audit.view', 'notifications.templates',
        'xp.view', 'xp.edit', 'xp.adjust',
        'notices.view', 'notices.manage',
        'account-security.view', 'account-security.manage', 'account-data.manage', 'account-security.staff-sessions', 'account-security.staff-2fa-reset', // W4 staff sessions + 2FA reset
        'wallet.config', 'wallet.holds', // Module 06
        'covers.view', 'covers.edit', 'covers.moderate', 'covers.grant', // M12
        'missions.view', 'missions.edit', 'missions.review', 'spin.view', 'spin.edit', 'spin.grant', // M03/M05
        'lfg.view', 'lfg.moderate', // M07
        'support.view', 'support.reply', 'support.assign', 'support.disputes', 'support.decide', 'support.refund', 'support.manage', // M18
        'referral.view', 'referral.manage', 'referral.review', 'referral.finance', // M10
        'cms.view', 'cms.edit', 'cms.publish', 'seo.view', 'seo.edit', 'translations.view', 'translations.edit', // M17
        'system.health', 'system.backup', 'system.maintenance', 'system.releases', // M19
        'analytics.view', 'fraud.view', 'fraud.act', // M20
        'performance.view', 'performance.manage', // M13
        'marketplace.view', 'marketplace.catalog', 'marketplace.inventory', 'marketplace.fulfil', 'marketplace.refund', 'marketplace.reports', 'marketplace.codes', 'marketplace.settings', // M11
    ];

    public function index(): JsonResponse
    {
        $roles = Role::orderByDesc('level')->get()->map(fn ($r) => $this->serialize($r));

        return response()->json(['status' => true, 'data' => $roles]);
    }

    public function show(string $id): JsonResponse
    {
        $role = Role::find($id);
        if (! $role) {
            return response()->json(['status' => false, 'message' => 'Role not found'], 404);
        }

        return response()->json(['status' => true, 'data' => $this->serialize($role)]);
    }

    public function store(Request $request): JsonResponse
    {
        $role = Role::create([
            'name' => (string) $request->input('name'),
            'description' => (string) $request->input('description', ''),
            'type' => (string) $request->input('type', 'official'),
            'parent_id' => $request->input('parentId'),
            'permissions' => (array) $request->input('permissions', []),
            'level' => (int) $request->input('level', 0),
        ]);

        return response()->json(['status' => true, 'data' => $this->serialize($role)]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $role = Role::find($id);
        if (! $role) {
            return response()->json(['status' => false, 'message' => 'Role not found'], 404);
        }
        $role->fill($request->only(['name', 'description', 'type', 'level']));
        if ($request->has('permissions')) {
            $role->permissions = (array) $request->input('permissions');
        }
        if ($request->has('parentId')) {
            $role->parent_id = $request->input('parentId');
        }
        $role->save();

        return response()->json(['status' => true, 'data' => $this->serialize($role)]);
    }

    public function destroy(string $id): JsonResponse
    {
        Role::where('id', $id)->delete();

        return response()->json(['status' => true, 'message' => 'Role deleted']);
    }

    public function permissions(): JsonResponse
    {
        return response()->json(['status' => true, 'data' => self::ALL_PERMISSIONS]);
    }

    private function serialize(Role $r): array
    {
        return [
            'id' => (string) $r->id,
            '_id' => (string) $r->id,
            'name' => $r->name,
            'description' => $r->description,
            'type' => $r->type,
            'level' => $r->level,
            'permissions' => $r->permissions ?: [],
            'parent' => $r->parent_id ? (string) $r->parent_id : null,
            'createdAt' => $r->created_at?->toIso8601String(),
            'updatedAt' => $r->updated_at?->toIso8601String(),
        ];
    }
}
