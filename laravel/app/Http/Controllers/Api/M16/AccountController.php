<?php

namespace App\Http\Controllers\Api\M16;

use App\Http\Controllers\Controller;
use App\Models\LocationArea;
use App\Models\User;
use App\Support\Audit;
use App\Support\Events;
use App\Support\M16\AccountSessions;
use App\Support\M16\AuthFlow;
use App\Support\M16\Device;
use App\Support\M16\Mask;
use App\Support\M16\PasswordPolicy;
use App\Support\M16\PersonalInfo;
use App\Support\M16\ProfileCompletion;
use App\Support\M16\SecurityLog;
use App\Support\M16\SecurityStatus;
use App\Support\M16\TwoFactor;
use App\Support\Settings;
use App\Support\Sms;
use App\Support\UserSerializer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Module 16A — account overview, personal info, completion, username, privacy, password, lock. */
class AccountController extends Controller
{
    private function me(Request $request): User
    {
        return User::findOrFail($request->attributes->get('authUser')->id);
    }

    // GET /api/v2/account/overview
    public function overview(Request $request): JsonResponse
    {
        return response()->json(['status' => true, 'data' => $this->overviewData($this->me($request))]);
    }

    public function overviewData(User $u): array
    {
        $c = ProfileCompletion::compute($u);
        $cooldown = (int) Settings::get('profile.username_cooldown_days', 30);
        $nextAt = $u->username_changed_at ? $u->username_changed_at->copy()->addDays($cooldown) : null;
        $enabled = (bool) Settings::get('profile.username_change_enabled', true);

        return [
            'account' => [
                'accountNumber' => (string) $u->account_number,
                'username' => $u->username,
                'displayName' => $u->display_name ?: '',
                'avatar' => $u->avatar ?: '',
                'registeredAt' => optional($u->created_at)->toIso8601String(),
                'status' => $u->locked_at ? 'locked' : ($u->status ? 'active' : 'disabled'),
                'passwordChangedAt' => optional($u->password_changed_at)->toIso8601String(),
            ],
            'contacts' => [
                'email' => Mask::email((string) $u->email),
                'emailVerified' => (bool) $u->email_verified,
                'phone' => Mask::phone((string) $u->country_code, (string) $u->mobile_no),
                'phoneVerified' => ProfileCompletion::phoneVerified($u),
                'smsAvailable' => Sms::available(),
            ],
            'personal' => PersonalInfo::personal($u),
            'privacy' => PersonalInfo::visibility($u),
            'completion' => $c + [
                'completedAt' => optional($u->profile_completed_at)->toIso8601String(),
                'reward' => [
                    'xp' => ProfileCompletion::xpAmount(),
                    'bacEnabled' => (bool) Settings::get('profile.reward_bac_enabled', false),
                    'bac' => (float) Settings::get('profile.reward_bac', 0),
                    'granted' => (bool) $u->profile_reward_granted_at,
                    'grantedAt' => optional($u->profile_reward_granted_at)->toIso8601String(),
                ],
            ],
            'security' => (function () use ($u) {
                $s = SecurityStatus::build($u);

                return ['completed' => $s['completed'], 'total' => $s['total'], 'percent' => $s['percent']];
            })(),
            'username' => [
                'enabled' => $enabled,
                'cooldownDays' => $cooldown,
                'changedAt' => optional($u->username_changed_at)->toIso8601String(),
                'nextChangeAt' => $nextAt && $nextAt->isFuture() ? $nextAt->toIso8601String() : null,
                'canChange' => $enabled && (! $nextAt || ! $nextAt->isFuture()),
            ],
            'options' => [
                'genders' => array_values((array) Settings::get('profile.gender_options', [])),
                'languages' => array_values((array) Settings::get('profile.languages', [])),
            ],
        ];
    }

    // GET /api/v2/account/locations?country=BD  (public)
    public function locations(Request $request): JsonResponse
    {
        $country = strtoupper((string) $request->query('country', ''));
        $data = ['regions' => preg_match('/^[A-Z]{2}$/', $country) ? PersonalInfo::regions($country) : []];
        if (! $request->boolean('regionsOnly')) {
            $data['countries'] = collect(PersonalInfo::countries())->map(fn ($v, $k) => ['code' => $k, 'name' => $v[0], 'dial' => $v[1]])->values();
            $data['countriesWithRegions'] = LocationArea::where('type', 'region')->where('active', true)->distinct()->pluck('country')->values();
        }

        return response()->json(['status' => true, 'data' => $data])->header('Cache-Control', 'public, max-age=300');
    }

    // PUT /api/v2/account/profile
    public function updateProfile(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $errors = [];
        $changes = [];
        $str = fn (string $k) => trim(preg_replace('/\s+/', ' ', (string) $request->input($k, '')));

        foreach (['firstName' => 'first_name', 'lastName' => 'last_name'] as $in => $col) {
            if ($request->exists($in)) {
                $v = $str($in);
                if ($v !== '' && (mb_strlen($v) > 60 || ! preg_match("/^[\p{L}\p{M}][\p{L}\p{M} .'\-]*$/u", $v))) {
                    $errors[$in] = 'Use letters only (max 60).';
                } else {
                    $changes[$col] = $v === '' ? null : $v;
                }
            }
        }
        $country = $request->exists('country') ? strtoupper($str('country')) : (string) $u->country;
        if ($request->exists('country')) {
            if ($country !== '' && ! isset(PersonalInfo::countries()[$country])) {
                $errors['country'] = 'Choose a valid country.';
            } else {
                $changes['country'] = $country ?: null;
            }
        }
        $regionRows = $country !== '' ? LocationArea::where('country', $country)->where('type', 'region')->where('active', true)->get() : collect();
        $region = $request->exists('region') ? $str('region') : (string) $u->region;
        $regionRow = null;
        if ($request->exists('region') || $request->exists('country')) {
            if ($region !== '' && $regionRows->isNotEmpty()) {
                $regionRow = $regionRows->first(fn ($r) => strcasecmp($r->name, $region) === 0);
                if (! $regionRow) {
                    $errors['region'] = 'Choose a region from the list.';
                } else {
                    $region = $regionRow->name;
                }
            } elseif (mb_strlen($region) > 100) {
                $errors['region'] = 'Too long.';
            }
            if (! isset($errors['region'])) {
                $changes['region'] = $region === '' ? null : $region;
            }
        } elseif ($region !== '' && $regionRows->isNotEmpty()) {
            $regionRow = $regionRows->first(fn ($r) => strcasecmp($r->name, $region) === 0);
        }
        if ($request->exists('city') || $request->exists('region') || $request->exists('country')) {
            $city = $request->exists('city') ? $str('city') : (string) $u->city;
            $cityRows = $regionRow ? LocationArea::where('parent_id', $regionRow->id)->where('type', 'city')->where('active', true)->get() : collect();
            if ($city !== '' && $cityRows->isNotEmpty()) {
                $match = $cityRows->first(fn ($c) => strcasecmp($c->name, $city) === 0);
                if (! $match) {
                    $errors['city'] = 'Choose a city from the list.';
                } else {
                    $city = $match->name;
                }
            } elseif (mb_strlen($city) > 100) {
                $errors['city'] = 'Too long.';
            }
            if (! isset($errors['city'])) {
                $changes['city'] = $city === '' ? null : $city;
            }
        }
        if ($request->exists('gender')) {
            $g = $str('gender');
            if ($g !== '' && ! in_array($g, (array) Settings::get('profile.gender_options', []), true)) {
                $errors['gender'] = 'Choose a valid option.';
            } else {
                $changes['gender'] = $g ?: null;
            }
        }
        if ($request->exists('timezone')) {
            $tz = $str('timezone');
            if ($tz !== '' && ! in_array($tz, timezone_identifiers_list(), true)) {
                $errors['timezone'] = 'Choose a valid timezone.';
            } else {
                $changes['timezone'] = $tz ?: null;
            }
        }
        if ($request->exists('language')) {
            $lang = $str('language');
            if ($lang !== '' && ! in_array($lang, (array) Settings::get('profile.languages', []), true)) {
                $errors['language'] = 'Choose a valid language.';
            } else {
                $changes['language'] = $lang ?: null;
            }
        }
        if ($errors) {
            return response()->json(['status' => false, 'message' => 'Please fix the highlighted fields', 'errors' => $errors], 422);
        }

        $changed = [];
        foreach ($changes as $col => $v) {
            if ((string) $u->{$col} !== (string) $v) {
                $changed[] = $col;
                $u->{$col} = $v;
            }
        }
        if ($changed) {
            $u->save();
            SecurityLog::event((int) $u->id, 'profile_updated', 'info', ['fields' => $changed], $request);
        }
        $reward = ProfileCompletion::sync($u->fresh());

        return response()->json(['status' => true, 'message' => $changed ? 'Profile saved' : 'No changes', 'reward' => $reward,
            'data' => $this->overviewData($u->fresh())]);
    }

    // PUT /api/v2/account/privacy  {name, location, gender}
    public function updatePrivacy(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $fields = PersonalInfo::visibility($u);
        foreach (array_keys($fields) as $k) {
            if ($request->exists($k)) {
                $v = (string) $request->input($k);
                if (! in_array($v, PersonalInfo::VIS, true)) {
                    return response()->json(['status' => false, 'message' => 'Invalid visibility', 'errors' => [$k => 'Use public, followers or private']], 422);
                }
                $fields[$k] = $v;
            }
        }
        $privacy = (array) ($u->privacy ?? []);
        $privacy['fields'] = $fields;
        $u->privacy = $privacy;
        $u->save();

        return response()->json(['status' => true, 'data' => ['privacy' => $fields]]);
    }

    // PUT /api/v2/account/username {username}
    public function updateUsername(Request $request): JsonResponse
    {
        $u = $this->me($request);
        if (! (bool) Settings::get('profile.username_change_enabled', true)) {
            return response()->json(['status' => false, 'message' => 'Username changes are disabled'], 403);
        }
        $new = trim((string) $request->input('username', ''));
        if (! preg_match('/^[A-Za-z0-9_.]{3,20}$/', $new)) {
            return response()->json(['status' => false, 'message' => '3–20 letters, numbers, dot or underscore', 'errors' => ['username' => 'Invalid username']], 422);
        }
        if ($new === $u->username) {
            return response()->json(['status' => false, 'message' => 'That is already your username', 'errors' => ['username' => 'Same as current']], 422);
        }
        $cooldown = (int) Settings::get('profile.username_cooldown_days', 30);
        if ($u->username_changed_at && $u->username_changed_at->copy()->addDays($cooldown)->isFuture()) {
            return response()->json(['status' => false, 'message' => 'You can change your username again on '.$u->username_changed_at->copy()->addDays($cooldown)->toDateString(),
                'nextChangeAt' => $u->username_changed_at->copy()->addDays($cooldown)->toIso8601String()], 429);
        }
        if (User::whereRaw('LOWER(username) = ?', [strtolower($new)])->where('id', '!=', $u->id)->exists()) {
            return response()->json(['status' => false, 'message' => 'Username already taken', 'errors' => ['username' => 'Taken']], 409);
        }
        $old = $u->username;
        try {
            $u->username = $new;
            $u->username_changed_at = now();
            $u->save();
        } catch (Throwable) {
            return response()->json(['status' => false, 'message' => 'Username already taken'], 409);
        }
        SecurityLog::event((int) $u->id, 'username_changed', 'info', ['from' => $old, 'to' => $new], $request);

        return response()->json(['status' => true, 'user' => UserSerializer::serialize($u), 'data' => $this->overviewData($u)]);
    }

    // POST /api/v2/account/password {currentPassword, newPassword, code?}
    public function changePassword(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $current = (string) $request->input('currentPassword', '');
        $new = (string) $request->input('newPassword', '');
        if ($current === '' || $new === '') {
            return response()->json(['status' => false, 'message' => 'Current and new password are required'], 422);
        }
        if (! Hash::check($current, $u->password)) {
            SecurityLog::event((int) $u->id, 'reauth_failed', 'warning', ['action' => 'change_password'], $request);

            return response()->json(['status' => false, 'message' => 'Current password is incorrect', 'errors' => ['currentPassword' => 'Incorrect']], 403);
        }
        if (TwoFactor::enabled($u) && ! TwoFactor::verifyTotp($u, (string) $request->input('code', ''))) {
            return response()->json(['status' => false, 'message' => 'Enter a valid authenticator code', 'reauthRequired' => true, 'reauthMethod' => 'totp',
                'errors' => ['code' => 'Invalid code']], 403);
        }
        if (Hash::check($new, $u->password)) {
            return response()->json(['status' => false, 'message' => 'Choose a password you have not used here', 'errors' => ['newPassword' => 'Same as current']], 422);
        }
        $policy = PasswordPolicy::check($new, $u->username, $u->email);
        if (! $policy['ok']) {
            return response()->json(['status' => false, 'message' => $policy['errors'][0], 'errors' => ['newPassword' => implode(' ', $policy['errors'])], 'policy' => $policy['rules']], 422);
        }

        $sid = (string) $request->attributes->get('sid', '');
        DB::transaction(function () use ($u, $new) {
            $u->password = Hash::make($new);
            $u->password_changed_at = now();
            $u->password_strength_ok = true;
            $u->token_version = $u->tokenVersion() + 1; // invalidates every token (legacy ones too)
            $u->save();
        });
        $revoked = AccountSessions::revokeAll($u, $sid ?: null, 'password_changed');
        // Keep the current device signed in with fresh tokens.
        $pair = $sid ? AccountSessions::refresh($sid, $u->fresh()) : null;
        if (! $pair) {
            $started = AccountSessions::start($u->fresh(), $request, ['silent' => true]);
            $pair = ['accessToken' => $started['accessToken'], 'refreshToken' => $started['refreshToken']];
        }
        SecurityLog::event((int) $u->id, 'password_changed', 'warning', ['otherSessionsRevoked' => $revoked], $request);
        try {
            Events::emit('account.password_changed', (int) $u->id, ['time' => now()->toDayDateTimeString().' UTC', 'ip' => Device::maskIp($request->ip())]);
        } catch (Throwable $e) {
            Log::warning('password changed event failed: '.$e->getMessage());
        }

        return AuthFlow::cookies(response()->json([
            'status' => true, 'message' => 'Password changed. Other devices were signed out.', 'otherSessionsRevoked' => $revoked,
            'token' => $pair['accessToken'], 'refreshToken' => $pair['refreshToken'],
            'session' => ['accessToken' => $pair['accessToken'], 'refreshToken' => $pair['refreshToken']],
        ]), $pair['accessToken'], $pair['refreshToken']);
    }

    // PUT /api/v2/account/preferences {loginAlerts}
    public function updatePreferences(Request $request): JsonResponse
    {
        $u = $this->me($request);
        if ($request->exists('loginAlerts')) {
            $u->login_alerts = $request->boolean('loginAlerts');
            $u->save();
            SecurityLog::event((int) $u->id, $u->login_alerts ? 'login_alerts_on' : 'login_alerts_off', 'info', [], $request);
        }

        return response()->json(['status' => true, 'data' => SecurityStatus::build($u)]);
    }

    // POST /api/v2/account/devices/reviewed
    public function devicesReviewed(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $u->devices_reviewed_at = now();
        $u->save();
        SecurityLog::event((int) $u->id, 'devices_reviewed', 'info', [], $request);

        return response()->json(['status' => true, 'data' => SecurityStatus::build($u)]);
    }

    // POST /api/v2/account/lock {reason?}  — emergency lock: signs out everywhere; unlock via password reset.
    public function lock(Request $request): JsonResponse
    {
        $u = $this->me($request);
        $reason = mb_substr(trim((string) $request->input('reason', 'Locked by account owner')), 0, 120) ?: 'Locked by account owner';
        self::lockUser($u, $reason, null);

        $res = response()->json(['status' => true, 'message' => 'Account locked. Reset your password to unlock it.']);
        foreach ([config('battleasia.cookie.access'), config('battleasia.cookie.refresh')] as $name) {
            $res->withCookie(cookie()->forget($name, '/'));
        }

        return $res;
    }

    public static function lockUser(User $u, string $reason, ?int $actorId): void
    {
        DB::table('users')->where('id', $u->id)->update([
            'locked_at' => now(), 'locked_reason' => $reason, 'token_version' => $u->tokenVersion() + 1,
        ]);
        AccountSessions::revokeAll($u, null, 'account_locked', $actorId);
        SecurityLog::event((int) $u->id, 'account_locked', 'critical', ['by' => $actorId ? 'staff' : 'owner'], request());
        Audit::log($actorId ?? (int) $u->id, 'account.locked', 'user', (string) $u->id, ['locked' => false], ['locked' => true], $reason);
        try {
            Events::emit('account.locked', (int) $u->id, ['time' => now()->toDayDateTimeString().' UTC', 'reason' => $reason]);
        } catch (Throwable $e) {
            Log::warning('account locked event failed: '.$e->getMessage());
        }
    }
}
