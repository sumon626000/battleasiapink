<?php

namespace App\Support\M10;

use App\Models\Ambassador;
use App\Models\ReferralCampaign;
use App\Models\ReferralClick;
use App\Models\ReferralCode;
use App\Models\ReferralEvent;
use App\Models\ReferralEventLog;
use App\Models\User;
use App\Support\Events;
use App\Support\M16\Device;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Module 10 — referral identity (codes, links, clicks), attribution at sign-up and the one-line hooks other flows call.
 * The qualification / reward engine lives in ReferralEngine; risk scoring in ReferralRisk.
 */
class Referral
{
    public const STAGES = ['registered', 'verified', 'qualified', 'review', 'credited'];

    /** Effective module settings (merged defaults + Settings Hub). */
    public static function cfg(?string $key = null, mixed $default = null): mixed
    {
        $all = Settings::module('referral');

        return $key === null ? $all : ($all[$key] ?? $default);
    }

    public static function on(?string $feature = null): bool
    {
        if (! Settings::enabled('referral')) {
            return false;
        }

        return $feature === null ? true : (bool) self::cfg($feature, true);
    }

    // ------------------------------------------------------------------ codes

    /** Generate a unique primary code in the admin-configured format. */
    public static function generateCode(string $username = ''): string
    {
        $format = (string) self::cfg('code_format', 'username');
        $len = max(6, min(16, (int) self::cfg('code_length', 10)));
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) self::cfg('code_prefix', '')));
        $alpha = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $head = $prefix;
            if ($format === 'username') {
                $head .= strtoupper(substr(preg_replace('/[^a-zA-Z0-9]/', '', $username), 0, 4)) ?: 'BA';
            }
            $need = max(2, $len - strlen($head));
            $tail = '';
            for ($i = 0; $i < $need; $i++) {
                $tail .= $format === 'numeric' ? (string) random_int(0, 9) : $alpha[random_int(0, strlen($alpha) - 1)];
            }
            $code = $head.$tail;
            if (! self::codeTaken($code)) {
                return $code;
            }
        }

        return $prefix.strtoupper(bin2hex(random_bytes(5)));
    }

    public static function codeTaken(string $code, ?int $exceptUserId = null): bool
    {
        $lc = strtolower($code);
        $q = User::whereRaw('LOWER(referral_code) = ?', [$lc]);
        if ($exceptUserId) {
            $q->where('id', '!=', $exceptUserId);
        }
        if ($q->exists()) {
            return true;
        }

        return ReferralCode::where('code_lc', $lc)->whereIn('status', ['pending', 'active'])->exists();
    }

    /** Make sure a user has a primary code (old accounts may have an empty one). */
    public static function ensureCode(User $user): string
    {
        if (! empty($user->referral_code)) {
            return (string) $user->referral_code;
        }
        $code = self::generateCode((string) $user->username);
        User::whereKey($user->id)->where(function ($q) {
            $q->whereNull('referral_code')->orWhere('referral_code', '');
        })->update(['referral_code' => $code]);
        $user->referral_code = User::whereKey($user->id)->value('referral_code');

        return (string) $user->referral_code;
    }

    /**
     * Resolve what a visitor typed / clicked to a referrer.
     * Order: active custom/ambassador code → primary code (case-insensitive) → username (Node parity: links used ?ref=username).
     *
     * @return array{user:User,code:string,kind:string,ambassador_id:?int,campaign_id:?int}|null
     */
    public static function resolve(?string $input): ?array
    {
        $input = trim((string) $input);
        if ($input === '' || strlen($input) > 60) {
            return null;
        }
        $lc = strtolower($input);

        $row = ReferralCode::where('code_lc', $lc)->where('status', 'active')->first();
        if ($row && (! $row->expires_at || $row->expires_at->isFuture())) {
            $u = User::find($row->user_id);
            if ($u && $u->status) {
                $amb = $row->ambassador_id ? Ambassador::find($row->ambassador_id) : null;
                if ($row->kind === 'ambassador' && (! $amb || $amb->status !== 'active')) {
                    // paused / revoked ambassador: fall back to a plain referral by the same user
                    return ['user' => $u, 'code' => $row->code, 'kind' => 'code', 'ambassador_id' => null, 'campaign_id' => null];
                }

                return ['user' => $u, 'code' => $row->code, 'kind' => $row->kind === 'ambassador' ? 'ambassador' : 'code',
                    'ambassador_id' => $amb?->id, 'campaign_id' => $amb?->campaign_id];
            }
        }

        $u = User::whereRaw('LOWER(referral_code) = ?', [$lc])->first();
        if (! $u && preg_match('/^[A-Za-z0-9_.\-]{2,40}$/', $input)) {
            $u = User::whereRaw('LOWER(username) = ?', [$lc])->first();
        }
        if (! $u || ! $u->status) {
            return null;
        }

        return ['user' => $u, 'code' => (string) ($u->referral_code ?: $u->username), 'kind' => 'code', 'ambassador_id' => null, 'campaign_id' => null];
    }

    /** Eligibility of an inviter / invitee pair by country and inviter tier (Settings Hub "Eligibility"). */
    public static function eligibility(User $referrer, ?User $invitee = null): ?string
    {
        $countries = array_values(array_filter(array_map(fn ($c) => strtoupper(trim((string) $c)), (array) self::cfg('eligible_countries', []))));
        if ($countries && $invitee) {
            $iso = strtoupper((string) ($invitee->country ?? ''));
            $dial = preg_replace('/\D/', '', (string) ($invitee->country_code ?? ''));
            if (! in_array($iso, $countries, true) && ! ($dial !== '' && in_array($dial, $countries, true))) {
                return 'Country not eligible for the referral program';
            }
        }
        $minLevel = (int) self::cfg('min_referrer_level', 0);
        if ($minLevel > 0) {
            $level = 1;
            try {
                $level = (int) (\App\Support\Xp::summary((int) $referrer->id)['level'] ?? 1);
            } catch (Throwable) {
            }
            if ($level < $minLevel) {
                return "Inviter must reach level {$minLevel}";
            }
        }

        return null;
    }

    /** Highest-priority active campaign that matches the pair (or the ambassador's campaign). */
    public static function campaignFor(User $referrer, ?User $invitee, ?int $preferred = null): ?ReferralCampaign
    {
        if (! self::on('campaigns_enabled')) {
            return null;
        }
        $now = now();
        $q = ReferralCampaign::where('status', 'active')
            ->where(fn ($w) => $w->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>', $now))
            ->orderByDesc('priority')->orderBy('id');
        if ($preferred) {
            $c = (clone $q)->whereKey($preferred)->first();
            if ($c) {
                return $c;
            }
        }
        $isAmbassador = Ambassador::where('user_id', $referrer->id)->where('status', 'active')->exists();
        foreach ($q->limit(50)->get() as $c) {
            $a = (array) ($c->audience ?? []);
            if (! empty($a['ambassadorOnly']) && ! $isAmbassador) {
                continue;
            }
            $countries = array_map('strtoupper', (array) ($a['countries'] ?? []));
            if ($countries && $invitee) {
                $iso = strtoupper((string) ($invitee->country ?? ''));
                $dial = preg_replace('/\D/', '', (string) ($invitee->country_code ?? ''));
                if (! in_array($iso, $countries, true) && ! in_array($dial, $countries, true)) {
                    continue;
                }
            }
            $minLevel = (int) ($a['minReferrerLevel'] ?? 0);
            if ($minLevel > 0) {
                try {
                    if ((int) (\App\Support\Xp::summary((int) $referrer->id)['level'] ?? 1) < $minLevel) {
                        continue;
                    }
                } catch (Throwable) {
                }
            }
            if ($c->budget_total > 0 && $c->budget_used >= $c->budget_total) {
                continue;
            }

            return $c;
        }

        return null;
    }

    // ------------------------------------------------------------------ hashing helpers

    public static function hashIp(?string $ip): ?string
    {
        if (! $ip) {
            return null;
        }

        return hash_hmac('sha256', $ip, (string) config('app.key'));
    }

    public static function visitorHash(Request $request): string
    {
        return hash_hmac('sha256', ($request->ip() ?? '').'|'.substr((string) $request->userAgent(), 0, 200), (string) config('app.key'));
    }

    public static function deviceHash(Request $request): string
    {
        return Device::hash(Device::parse($request->userAgent(), $request->header('X-Client')));
    }

    // ------------------------------------------------------------------ clicks

    /** Record a unique daily visitor for a code (POST /v2/referral/click). */
    public static function click(Request $request, string $codeInput, ?string $target = null): ?ReferralClick
    {
        if (! self::on('codes_enabled')) {
            return null;
        }
        $r = self::resolve($codeInput);
        if (! $r) {
            return null;
        }
        $vh = self::visitorHash($request);
        $day = now(self::tz())->toDateString();
        $code = strtoupper(substr($r['code'], 0, 40));
        DB::table('referral_clicks')->insertOrIgnore([
            'referrer_id' => $r['user']->id, 'code' => $code, 'ambassador_id' => $r['ambassador_id'], 'campaign_id' => $r['campaign_id'],
            'target' => $target ? substr($target, 0, 60) : null, 'visitor_hash' => $vh, 'day' => $day, 'created_at' => now(),
        ]);

        return ReferralClick::where('code', $code)->where('visitor_hash', $vh)->where('day', $day)->first();
    }

    // ------------------------------------------------------------------ attribution

    /** Validate a sign-up code before the user exists (AuthController::signup). Returns the referrer id or null. */
    public static function referrerIdForSignup(?string $input, string $email = '', string $username = ''): ?int
    {
        try {
            if (! self::on('codes_enabled')) {
                // legacy behaviour: exact primary code still links the account
                return $input ? User::where('referral_code', trim($input))->value('id') : null;
            }
            $r = self::resolve($input);
            if (! $r) {
                return null;
            }
            $u = $r['user'];
            if (strtolower((string) $u->email) === strtolower($email) || strtolower((string) $u->username) === strtolower($username)) {
                return null; // self-referral
            }

            return (int) $u->id;
        } catch (Throwable $e) {
            Log::warning('referral signup resolve failed: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Create the journey row after a sign-up that set users.referred_by. Never throws.
     * $source: code|link|deeplink|late|legacy.
     */
    public static function onSignup(User $user, ?string $codeInput, ?Request $request = null, string $source = 'code', ?string $deepLink = null): ?ReferralEvent
    {
        try {
            if (! $user->referred_by || ! Schema::hasTable('referral_events')) {
                return null;
            }
            if (ReferralEvent::where('referred_user_id', $user->id)->exists()) {
                return ReferralEvent::where('referred_user_id', $user->id)->first();
            }
            $referrer = User::find($user->referred_by);
            if (! $referrer) {
                return null;
            }
            $r = $codeInput ? self::resolve($codeInput) : null;
            if ($r && (int) $r['user']->id !== (int) $referrer->id) {
                $r = null;
            }
            $ambassadorId = $r['ambassador_id'] ?? null;
            $campaign = self::campaignFor($referrer, $user, $r['campaign_id'] ?? null);
            $required = (int) ($campaign?->qualify_matches ?? self::cfg('qualify_matches', 3));

            $clickId = null;
            if ($request) {
                $vh = self::visitorHash($request);
                $since = (int) self::cfg('link_expiry_days', 30);
                $click = ReferralClick::where('referrer_id', $referrer->id)->where('visitor_hash', $vh)->whereNull('converted_user_id')
                    ->when($since > 0, fn ($q) => $q->where('day', '>=', now()->subDays($since)->toDateString()))
                    ->orderByDesc('id')->first();
                if ($click) {
                    $click->converted_user_id = $user->id;
                    $click->save();
                    $clickId = $click->id;
                    if ($source === 'code') {
                        $source = 'link';
                    }
                }
            }
            if ($ambassadorId) {
                $source = 'ambassador';
            }

            $event = ReferralEvent::create([
                'referrer_id' => $referrer->id,
                'referred_user_id' => $user->id,
                'code_used' => substr((string) ($r['code'] ?? $codeInput ?? ''), 0, 40),
                'source' => $deepLink ? 'deeplink' : $source,
                'ambassador_id' => $ambassadorId,
                'campaign_id' => $campaign?->id,
                'click_id' => $clickId,
                'stage' => 'registered',
                'status' => 'pending',
                'status_reason' => 'Waiting for verification',
                'matches_required' => $required,
                'signup_ip_hash' => $request ? self::hashIp($request->ip()) : null,
                'signup_device_hash' => $request ? self::deviceHash($request) : null,
                'country' => $user->country ?: ($user->country_code ?: null),
                'deep_link' => $deepLink ? substr($deepLink, 0, 60) : null,
                'expires_at' => now()->addDays(max(1, (int) self::cfg('attribution_days', 30))),
                'next_check_at' => now(),
            ]);
            self::log($event, null, 'registered', null, 'pending', 'Signed up with code '.$event->code_used, null);

            if ($why = self::eligibility($referrer, $user)) {
                ReferralEngine::setStatus($event, 'rejected', $why, null);
            } else {
                Events::emit('referral.joined', (int) $referrer->id, [
                    'friend' => (string) $user->username, 'matches_required' => (string) $required,
                    'entity_type' => 'referral_event', 'entity_id' => (string) $event->id,
                ], "referral:{$event->id}:joined");
            }

            return $event;
        } catch (Throwable $e) {
            Log::warning('referral onSignup failed: '.$e->getMessage());

            return null;
        }
    }

    /** Apply a code once after sign-up (within `late_apply_hours`). The referrer can never be changed afterwards. */
    public static function applyLate(User $user, string $input, Request $request): array
    {
        $hours = (int) self::cfg('late_apply_hours', 72);
        if ($hours <= 0) {
            return [false, 'Codes can only be entered at sign-up', 403];
        }
        if ($user->referred_by) {
            return [false, 'Your inviter is already set and cannot be changed', 409];
        }
        if ($user->created_at && $user->created_at->lt(now()->subHours($hours))) {
            return [false, "Codes can only be entered within {$hours} hours of sign-up", 403];
        }
        $r = self::resolve($input);
        if (! $r) {
            return [false, 'Invalid referral code', 422];
        }
        if ((int) $r['user']->id === (int) $user->id) {
            return [false, 'You cannot use your own code', 422];
        }
        if ((int) $r['user']->referred_by === (int) $user->id) {
            return [false, 'You cannot use the code of a player you invited', 422];
        }
        $updated = User::whereKey($user->id)->whereNull('referred_by')->update(['referred_by' => $r['user']->id]);
        if (! $updated) {
            return [false, 'Your inviter is already set and cannot be changed', 409];
        }
        $user->referred_by = $r['user']->id;
        $event = self::onSignup($user, $input, $request, 'late');
        if ($event) {
            ReferralEngine::evaluate($event->id);
        }

        return [true, 'Referral code applied', 200];
    }

    // ------------------------------------------------------------------ hooks (one line in other flows, never throw)

    /** Account state changed (email verified, UID saved/verified, phone verified). */
    public static function hookUser(int $userId): void
    {
        try {
            $id = ReferralEvent::where('referred_user_id', $userId)->whereIn('status', ['pending'])->value('id');
            if ($id) {
                ReferralEngine::evaluate((int) $id);
            }
        } catch (Throwable $e) {
            Log::warning('referral hookUser failed: '.$e->getMessage());
        }
    }

    /** A match was completed / results distributed: re-check every referred participant. */
    public static function hookMatchCompleted(int|string $matchId): void
    {
        try {
            $userIds = DB::table('match_participants')->where('match_id', $matchId)->pluck('user_id')->all();
            if (! $userIds) {
                return;
            }
            $ids = ReferralEvent::whereIn('referred_user_id', $userIds)->where('status', 'pending')->pluck('id');
            foreach ($ids as $id) {
                ReferralEngine::evaluate((int) $id);
            }
        } catch (Throwable $e) {
            Log::warning('referral hookMatchCompleted failed: '.$e->getMessage());
        }
    }

    /** Approved deposit → single-level commission for the direct inviter (existing behaviour, now admin-configurable). */
    public static function hookDeposit(int $userId, float $amount, string $depositId, string $source = 'manual'): void
    {
        try {
            ReferralEngine::depositCommission($userId, $amount, $depositId, $source);
        } catch (Throwable $e) {
            Log::warning('referral hookDeposit failed: '.$e->getMessage());
        }
    }

    // ------------------------------------------------------------------ misc

    public static function log(ReferralEvent $e, ?string $fromStage, ?string $toStage, ?string $fromStatus, ?string $toStatus, ?string $reason, ?int $actorId): void
    {
        ReferralEventLog::create([
            'event_id' => $e->id, 'from_stage' => $fromStage, 'to_stage' => $toStage, 'from_status' => $fromStatus, 'to_status' => $toStatus,
            'reason' => $reason ? mb_substr($reason, 0, 255) : null, 'actor_id' => $actorId, 'created_at' => now(),
        ]);
    }

    public static function inviteLink(string $code, ?string $to = null): string
    {
        $base = rtrim((string) config('battleasia.player_url', 'https://battleasia.gg'), '/');

        return $base.'/r/'.rawurlencode($code).($to ? '?to='.rawurlencode($to) : '');
    }

    public static function maskName(?string $name): string
    {
        $n = (string) $name;
        if (mb_strlen($n) <= 3) {
            return $n;
        }

        return mb_substr($n, 0, 2).str_repeat('•', min(4, mb_strlen($n) - 3)).mb_substr($n, -1);
    }

    public static function tz(): string
    {
        $tz = (string) self::cfg('leaderboard_timezone', 'Asia/Dhaka');

        return in_array($tz, timezone_identifiers_list(), true) ? $tz : 'UTC';
    }

    public static function periodStart(string $period): ?Carbon
    {
        $now = now(self::tz());

        return match ($period) {
            'daily' => $now->copy()->startOfDay()->utc(),
            'weekly' => $now->copy()->startOfWeek()->utc(),
            'monthly' => $now->copy()->startOfMonth()->utc(),
            default => null,
        };
    }
}
