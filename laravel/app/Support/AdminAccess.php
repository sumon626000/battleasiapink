<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Foundation (M00) — permission check for admin endpoints (route group already behind `jwt.admin`).
 * role_type "admin" (super admin) passes every check; other staff roles need the key in role_permissions.
 *
 *   if ($deny = AdminAccess::deny($request, 'settings.edit')) return $deny;
 */
class AdminAccess
{
    public static function allows(?User $user, string $permission): bool
    {
        if (! $user || ! $user->isAdminRole()) {
            return false;
        }
        if ($user->role_type === 'admin') {
            return true;
        }
        $perms = (array) ($user->role_permissions ?: []);

        return in_array($permission, $perms, true) || in_array('*', $perms, true);
    }

    /** Returns a 403 JSON response when the authenticated admin lacks $permission, otherwise null. */
    public static function deny(Request $request, string $permission): ?JsonResponse
    {
        $user = $request->attributes->get('authUser');
        if (self::allows($user instanceof User ? $user : null, $permission)) {
            return null;
        }

        return response()->json(['status' => false, 'message' => 'Forbidden: missing permission '.$permission], 403);
    }

    public static function actorId(Request $request): ?int
    {
        $id = $request->attributes->get('userId');

        return $id !== null ? (int) $id : null;
    }
}
