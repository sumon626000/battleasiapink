<?php

namespace App\Http\Controllers\Api\M00;

use App\Http\Controllers\Controller;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Support\Events;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Foundation (M00) — player notification preferences (jwt.auth, own rows only).
 * Essential (security / transaction) events are always delivered regardless of these switches.
 */
class NotificationPreferenceController extends Controller
{
    private const DIGESTS = ['instant', 'daily', 'weekly'];

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('authUser');

        return response()->json(['status' => true, 'data' => $this->payload($user)]);
    }

    public function update(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('authUser');
        $errors = [];
        $prefs = $request->input('preferences', []);
        if (! is_array($prefs)) {
            $errors['preferences'] = 'preferences must be a list';
            $prefs = [];
        }
        $clean = [];
        foreach (array_values($prefs) as $i => $p) {
            $cat = is_array($p) ? ($p['category'] ?? null) : null;
            $chan = is_array($p) ? ($p['channel'] ?? null) : null;
            if (! in_array($cat, Events::CATEGORIES, true) || ! in_array($chan, Events::CHANNELS, true)) {
                $errors["preferences.{$i}"] = 'Unknown category or channel';

                continue;
            }
            $digest = $p['digest'] ?? 'instant';
            if (! in_array($digest, self::DIGESTS, true)) {
                $errors["preferences.{$i}.digest"] = 'digest must be instant, daily or weekly';

                continue;
            }
            $clean[] = ['category' => $cat, 'channel' => $chan, 'enabled' => filter_var($p['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN), 'digest' => $digest];
        }
        $global = [];
        if ($request->has('quietHours')) {
            $qh = $request->input('quietHours');
            if ($qh === null) {
                $global['quiet_hours_start'] = null;
                $global['quiet_hours_end'] = null;
            } elseif (is_array($qh) && $this->hhmm($qh['start'] ?? null) && $this->hhmm($qh['end'] ?? null)) {
                $global['quiet_hours_start'] = $qh['start'];
                $global['quiet_hours_end'] = $qh['end'];
            } else {
                $errors['quietHours'] = 'quietHours must be {start:"HH:MM", end:"HH:MM"} or null';
            }
        }
        if ($request->has('timezone')) {
            $tz = $request->input('timezone');
            if ($tz !== null && ! in_array($tz, timezone_identifiers_list(), true)) {
                $errors['timezone'] = 'Unknown timezone';
            } else {
                $global['timezone'] = $tz;
            }
        }
        if ($request->has('locale')) {
            $loc = $request->input('locale');
            if ($loc !== null && ! in_array($loc, ['en', 'bn', 'hi', 'ur', 'zh'], true)) {
                $errors['locale'] = 'Unsupported language';
            } else {
                $global['locale'] = $loc;
            }
        }
        if ($errors) {
            return response()->json(['status' => false, 'message' => (string) reset($errors), 'errors' => $errors], 422);
        }
        DB::transaction(function () use ($user, $clean, $global) {
            foreach ($clean as $p) {
                NotificationPreference::updateOrCreate(
                    ['user_id' => $user->id, 'category' => $p['category'], 'channel' => $p['channel']],
                    ['enabled' => $p['enabled'], 'digest' => $p['digest']]
                );
            }
            if ($global) {
                NotificationPreference::updateOrCreate(['user_id' => $user->id, 'category' => '_global', 'channel' => '_all'], $global + ['enabled' => true]);
            }
        });

        return response()->json(['status' => true, 'message' => 'Preferences saved', 'data' => $this->payload($user)]);
    }

    private function payload(User $user): array
    {
        $rows = NotificationPreference::where('user_id', $user->id)->get();
        $byKey = $rows->keyBy(fn ($r) => $r->category.'|'.$r->channel);
        $global = $byKey['_global|_all'] ?? null;
        $essential = [];
        foreach (Events::catalog() as $def) {
            if ($def['essential']) {
                $essential[$def['category']][] = ['event' => $def['event'], 'label' => $def['label']];
            }
        }
        $categories = [];
        foreach (Events::CATEGORIES as $cat) {
            $channels = [];
            foreach (Events::CHANNELS as $chan) {
                $r = $byKey[$cat.'|'.$chan] ?? null;
                $channels[$chan] = [
                    'enabled' => $r ? (bool) $r->enabled : Events::defaultEnabled($cat),
                    'digest' => $r?->digest ?? 'instant',
                    'available' => $chan !== 'push',
                ];
            }
            $categories[] = [
                'key' => $cat,
                'label' => Events::CATEGORY_LABELS[$cat],
                'consentRequired' => $cat === 'marketing',
                'essentialEvents' => $essential[$cat] ?? [],
                'channels' => $channels,
            ];
        }

        return [
            'categories' => $categories,
            'channels' => Events::CHANNELS,
            'quietHours' => $global && $global->quiet_hours_start ? ['start' => $global->quiet_hours_start, 'end' => $global->quiet_hours_end] : null,
            'timezone' => $global?->timezone,
            'locale' => $global?->locale,
            'note' => 'Essential security and transaction notices are always delivered.',
        ];
    }

    private function hhmm(mixed $v): bool
    {
        return is_string($v) && (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v);
    }
}
