<?php

namespace App\Support\M19;

use App\Models\User;
use App\Support\Jwt;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Module 19 — maintenance windows (scheduled or immediate), modes:
 *   full      — every player/shop/APK API call gets a 503 JSON (admins/staff/allow-listed IPs pass)
 *   read_only — reads keep working; writes to money/order endpoints (or every write, per setting) get 503
 *   modules   — only the selected modules' endpoints get 503 (config system_ops.module_paths)
 * Demo windows (is_demo) are listed in admin only and never enforced. State is cached 15 s and busted on every change.
 */
class Maintenance
{
    public const MODES = ['full', 'read_only', 'modules'];

    private const CACHE_KEY = 'm19:maintenance:state';

    public static function modules(): array
    {
        return array_keys((array) config('system_ops.module_paths', []));
    }

    public static function forget(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
            Cache::forget(self::CACHE_KEY.':upcoming');
        } catch (Throwable) {
        }
    }

    /** Current enforced state. */
    public static function state(): array
    {
        $off = ['active' => false, 'mode' => null, 'modules' => [], 'windowId' => null, 'title' => null, 'messages' => [],
            'startsAt' => null, 'endsAt' => null, 'allowIps' => []];
        try {
            $state = Cache::remember(self::CACHE_KEY, 15, function () use ($off) {
                $rows = self::liveQuery()->orderBy('starts_at')->get();
                if ($rows->isEmpty()) {
                    return $off + ['nextChangeAt' => self::nextStart()];
                }
                $rank = ['full' => 3, 'read_only' => 2, 'modules' => 1];
                $main = $rows->sortByDesc(fn ($r) => $rank[$r->mode] ?? 0)->first();
                $modules = [];
                $ips = [];
                $ends = [];
                foreach ($rows as $r) {
                    $modules = array_merge($modules, (array) json_decode((string) $r->modules, true));
                    $ips = array_merge($ips, (array) json_decode((string) $r->allow_ips, true));
                    $ends[] = $r->ends_at;
                }
                $endsAt = in_array(null, $ends, true) ? null : max($ends);

                return [
                    'active' => true,
                    'mode' => $main->mode,
                    'modules' => array_values(array_unique($modules)),
                    'windowId' => (int) $main->id,
                    'title' => $main->title,
                    'messages' => (array) json_decode((string) $main->messages, true),
                    'startsAt' => Carbon::parse($main->starts_at)->toIso8601String(),
                    'endsAt' => $endsAt ? Carbon::parse($endsAt)->toIso8601String() : null,
                    'allowIps' => array_values(array_unique(array_filter(array_map('strval', $ips)))),
                    'nextChangeAt' => $endsAt ? Carbon::parse($endsAt)->toIso8601String() : null,
                ];
            });
        } catch (Throwable) {
            return $off;
        }
        // The cache may hold a state across a boundary (start/end) for up to 15 s — re-evaluate when it is crossed.
        if (! empty($state['nextChangeAt']) && Carbon::parse($state['nextChangeAt'])->lte(now())) {
            self::forget();

            return self::stateUncachedOnce($off);
        }

        return $state;
    }

    private static function stateUncachedOnce(array $off): array
    {
        static $depth = 0;
        if ($depth > 0) {
            return $off;
        }
        $depth++;
        try {
            return self::state();
        } finally {
            $depth--;
        }
    }

    private static function liveQuery()
    {
        $now = now();

        return DB::table('maintenance_windows')
            ->where('is_demo', false)->whereNull('cancelled_at')->whereNull('ended_at')
            ->where('starts_at', '<=', $now)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now));
    }

    private static function nextStart(): ?string
    {
        $v = DB::table('maintenance_windows')->where('is_demo', false)->whereNull('cancelled_at')->whereNull('ended_at')
            ->where('starts_at', '>', now())->min('starts_at');

        return $v ? Carbon::parse($v)->toIso8601String() : null;
    }

    /** Announced windows starting within `announce_hours`. */
    public static function upcoming(): array
    {
        try {
            return Cache::remember(self::CACHE_KEY.':upcoming', 30, function () {
                $hours = (int) Settings::get('system.announce_hours', 48);
                if ($hours <= 0) {
                    return [];
                }

                return DB::table('maintenance_windows')->where('is_demo', false)->where('announce', true)
                    ->whereNull('cancelled_at')->whereNull('ended_at')
                    ->where('starts_at', '>', now())->where('starts_at', '<=', now()->addHours($hours))
                    ->orderBy('starts_at')->limit(3)->get()
                    ->map(fn ($r) => [
                        'id' => (int) $r->id, 'title' => $r->title, 'mode' => $r->mode,
                        'modules' => (array) json_decode((string) $r->modules, true),
                        'messages' => (array) json_decode((string) $r->messages, true),
                        'startsAt' => Carbon::parse($r->starts_at)->toIso8601String(),
                        'endsAt' => $r->ends_at ? Carbon::parse($r->ends_at)->toIso8601String() : null,
                    ])->all();
            });
        } catch (Throwable) {
            return [];
        }
    }

    public static function message(array $messages, ?string $locale): string
    {
        $locale = strtolower(substr((string) $locale, 0, 2));
        foreach ([$locale, 'en'] as $l) {
            if ($l !== '' && ! empty($messages[$l]) && is_string($messages[$l])) {
                return $messages[$l];
            }
        }
        foreach ($messages as $m) {
            if (is_string($m) && trim($m) !== '') {
                return $m;
            }
        }

        return (string) Settings::get('system.default_message', 'Battle Asia is under maintenance. Please check back shortly.');
    }

    public static function requestLocale(Request $request): string
    {
        $l = (string) ($request->query('lang') ?: $request->header('X-Locale') ?: $request->header('Accept-Language', 'en'));

        return strtolower(substr(trim($l), 0, 2)) ?: 'en';
    }

    /** Public status for banners (player web, shop, APK). */
    public static function publicStatus(Request $request): array
    {
        $s = self::state();
        $locale = self::requestLocale($request);
        $core = (bool) Settings::get('core.maintenance_mode', false);

        return [
            'active' => (bool) $s['active'],
            'mode' => $s['mode'],
            'modules' => $s['modules'],
            'message' => $s['active'] ? self::message($s['messages'], $locale) : null,
            'startsAt' => $s['startsAt'],
            'endsAt' => $s['endsAt'],
            'windowId' => $s['windowId'],
            'upcoming' => array_map(fn ($u) => [
                'id' => $u['id'], 'mode' => $u['mode'], 'modules' => $u['modules'],
                'message' => self::message($u['messages'], $locale), 'startsAt' => $u['startsAt'], 'endsAt' => $u['endsAt'],
            ], self::upcoming()),
            // Legacy Settings Hub switch core.maintenance_mode = banner only (never blocks requests).
            'notice' => $core ? ['message' => (string) Settings::get('core.maintenance_message', '')] : null,
            'serverTime' => now()->toIso8601String(),
        ];
    }

    // ------------------------------------------------------------------ request gate

    /** Returns a 503 response when this request must be refused, else null. */
    public static function gate(Request $request): ?JsonResponse
    {
        $s = self::state();
        if (! $s['active']) {
            return null;
        }
        $path = ltrim($request->path(), '/');
        if ($request->isMethod('OPTIONS') || Str::is((array) config('system_ops.maintenance_exempt_paths', []), $path)) {
            return null;
        }

        $method = strtoupper($request->method());
        $isWrite = ! in_array($method, ['GET', 'HEAD', 'OPTIONS'], true);
        $blocked = false;
        $code = 'maintenance';
        if ($s['mode'] === 'full') {
            $blocked = true;
        } elseif ($s['mode'] === 'read_only') {
            if ($isWrite && ! Str::is((array) config('system_ops.read_only_allowed_writes', []), $path)) {
                $blocked = (bool) Settings::get('system.read_only_block_all_writes', false)
                    || Str::is((array) config('system_ops.read_only_paths', []), $path);
            }
            $code = 'read_only';
        } elseif ($s['mode'] === 'modules') {
            $map = (array) config('system_ops.module_paths', []);
            foreach ($s['modules'] as $mod) {
                if (! empty($map[$mod]) && Str::is((array) $map[$mod], $path)) {
                    $blocked = true;
                    $code = 'module_maintenance';
                    break;
                }
            }
        }
        if (! $blocked || self::bypass($request, $s)) {
            return null;
        }

        $retry = (int) Settings::get('system.maintenance_retry_after', 300);
        if ($s['endsAt']) {
            $retry = (int) max(30, min($retry, (int) ceil(Carbon::parse($s['endsAt'])->diffInSeconds(now(), true))));
        }
        $message = self::message($s['messages'], self::requestLocale($request));
        if ($code === 'read_only') {
            $message = trim($message.' '.'(Payments, orders and rewards are paused during maintenance; browsing still works.)');
        }

        return response()->json([
            'success' => false,
            'status' => false,
            'code' => $code,
            'message' => $message,
            'maintenance' => ['mode' => $s['mode'], 'modules' => $s['modules'], 'startsAt' => $s['startsAt'], 'endsAt' => $s['endsAt'], 'retryAfter' => $retry],
        ], 503, ['Retry-After' => (string) $retry, 'Cache-Control' => 'no-store']);
    }

    private static function bypass(Request $request, array $s): bool
    {
        $ip = (string) $request->ip();
        $ips = array_merge((array) Settings::get('system.maintenance_allow_ips', []), (array) $s['allowIps']);
        if ($ip !== '' && in_array($ip, array_map('strval', $ips), true)) {
            return true;
        }
        $user = self::userFromRequest($request);
        if (! $user || ! $user->isAdminRole()) {
            return false;
        }
        // W3 lock-out guard: super admins always pass, and every staff role can always reach the admin API
        // (v3/*), so a mis-saved bypass list can never stop staff from ending the window.
        if ($user->role_type === 'admin' || str_starts_with(ltrim($request->path(), '/'), 'api/v3/')) {
            return true;
        }
        $roles = (array) Settings::get('system.maintenance_bypass_roles', ['admin', 'official', 'agent']);

        return in_array($user->role_type, $roles, true);
    }

    /** Light JWT resolution (same token sources as JwtAuth/JwtAdmin). Only runs while maintenance is active. */
    private static function userFromRequest(Request $request): ?User
    {
        try {
            $header = (string) $request->header('Authorization', '');
            $token = $header !== '' ? (str_starts_with($header, 'Bearer ') ? substr($header, 7) : $header) : null;
            $token = $token ?: ($request->cookie(config('battleasia.cookie.admin_access')) ?: $request->cookie(config('battleasia.cookie.access')));
            if (! $token) {
                return null;
            }
            $p = Jwt::verify((string) $token);
            if (! $p || empty($p['userId']) || ($p['typ'] ?? null) === 'refresh') {
                return null;
            }
            $u = User::find($p['userId']);
            if (! $u || ! $u->status) {
                return null;
            }
            if (isset($p['ver']) && (int) $p['ver'] !== $u->tokenVersion()) {
                return null;
            }

            return $u;
        } catch (Throwable) {
            return null;
        }
    }

    // ------------------------------------------------------------------ admin serialisation

    public static function serialize(object $r): array
    {
        $now = now();
        $starts = $r->starts_at ? Carbon::parse($r->starts_at) : null;
        $ends = $r->ends_at ? Carbon::parse($r->ends_at) : null;
        $status = 'scheduled';
        if ($r->cancelled_at) {
            $status = 'cancelled';
        } elseif ($r->ended_at || ($ends && $ends->lte($now))) {
            $status = 'completed';
        } elseif ($starts && $starts->lte($now)) {
            $status = 'active';
        }

        return [
            'id' => (int) $r->id,
            'title' => $r->title,
            'mode' => $r->mode,
            'modules' => (array) json_decode((string) $r->modules, true),
            'messages' => (array) json_decode((string) $r->messages, true) ?: (object) [],
            'startsAt' => $starts?->toIso8601String(),
            'endsAt' => $ends?->toIso8601String(),
            'announce' => (bool) $r->announce,
            'allowIps' => (array) json_decode((string) $r->allow_ips, true),
            'endedAt' => $r->ended_at ? Carbon::parse($r->ended_at)->toIso8601String() : null,
            'cancelledAt' => $r->cancelled_at ? Carbon::parse($r->cancelled_at)->toIso8601String() : null,
            'status' => $status,
            'isDemo' => (bool) $r->is_demo,
            'createdBy' => $r->created_by ? (int) $r->created_by : null,
            'createdAt' => $r->created_at ? Carbon::parse($r->created_at)->toIso8601String() : null,
        ];
    }
}
