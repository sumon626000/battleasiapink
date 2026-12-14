<?php

namespace App\Support\M03;

use App\Models\User;
use App\Models\UserEngagementState;
use App\Support\M16\ProfileCompletion;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Module 03 — mission goal types, computed on read from real data (match participants, results, identities,
 * verification flags). Computing from source tables (instead of event counters) means no missed hooks and no
 * double counting; claims re-compute inside the claim transaction.
 */
class Goals
{
    /** key => [label, unit, windowed (respects daily/weekly window), help] */
    public const TYPES = [
        'matches_joined' => ['Matches joined', 'matches', true, 'Join tournaments / matches.'],
        'matches_completed' => ['Matches played', 'matches', true, 'Matches whose result was published.'],
        'kills' => ['Kills', 'kills', true, 'Kills from published results.'],
        'wins' => ['Wins (#1)', 'wins', true, 'Placement #1 in a published result.'],
        'squad_matches' => ['Squad / duo matches', 'matches', true, 'Played duo or squad matches.'],
        'first_win' => ['First win', 'win', false, 'Lifetime: win any match once.'],
        'identity_verified' => ['Game UID verified', 'UID', false, 'A game identity (Module 1) verified by staff.'],
        'kyc_verified' => ['KYC verified', 'KYC', false, 'KYC approved.'],
        'email_verified' => ['Email verified', 'email', false, 'Email address verified.'],
        'phone_verified' => ['Phone verified', 'phone', false, 'Mobile number verified by OTP.'],
        'profile_completion' => ['Profile completion %', '%', false, 'Profile completion percentage (target = %).'],
        'referrals' => ['Verified referrals', 'friends', true, 'Invited players who verified their email.'],
        'streak_days' => ['Daily streak', 'days', false, 'Current daily check-in streak.'],
    ];

    /** Boolean-like goals always have target 1 (profile completion uses % target). */
    public const BINARY = ['first_win', 'identity_verified', 'kyc_verified', 'email_verified', 'phone_verified'];

    public static function catalog(): array
    {
        $out = [];
        foreach (self::TYPES as $k => [$label, $unit, $windowed, $help]) {
            $out[] = ['key' => $k, 'label' => $label, 'unit' => $unit, 'windowed' => $windowed, 'binary' => in_array($k, self::BINARY, true), 'help' => $help];
        }

        return $out;
    }

    /**
     * Current value of a goal for a user inside [start, end) (null = lifetime). Never throws (returns 0 on error).
     */
    public static function value(User $u, string $type, ?Carbon $start, ?Carbon $end, array $params = []): int
    {
        try {
            return max(0, self::compute($u, $type, $start, $end, $params));
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }

    private static function participants(User $u, array $params)
    {
        $q = DB::table('match_participants as p')->join('matches as m', 'm.id', '=', 'p.match_id')->where('p.user_id', $u->id);
        if (! empty($params['gameId'])) {
            $q->where('m.game_id', (int) $params['gameId']);
        }
        if (isset($params['minEntryFee']) && (float) $params['minEntryFee'] > 0) {
            $q->where('m.entry_fee', '>=', (float) $params['minEntryFee']);
        }

        return $q;
    }

    private static function completed($q, ?Carbon $start, ?Carbon $end)
    {
        $q->where('m.status', 'complete');
        $at = DB::raw('COALESCE(m.results_published_at, m.ended_at, m.updated_at)');
        if ($start) {
            $q->where($at, '>=', $start);
        }
        if ($end) {
            $q->where($at, '<', $end);
        }

        return $q;
    }

    private static function compute(User $u, string $type, ?Carbon $start, ?Carbon $end, array $params): int
    {
        switch ($type) {
            case 'matches_joined':
                $q = self::participants($u, $params);
                if ($start) {
                    $q->where('p.joined_at', '>=', $start);
                }
                if ($end) {
                    $q->where('p.joined_at', '<', $end);
                }

                return (int) $q->count();
            case 'matches_completed':
                return (int) self::completed(self::participants($u, $params), $start, $end)->count();
            case 'kills':
                return (int) self::completed(self::participants($u, $params), $start, $end)->sum('p.kills');
            case 'wins':
                return (int) self::completed(self::participants($u, $params), $start, $end)->where('p.placement', 1)->count();
            case 'squad_matches':
                return (int) self::completed(self::participants($u, $params), $start, $end)->whereIn('m.team_type', ['duo', 'squad'])->count();
            case 'first_win':
                return self::completed(self::participants($u, $params), null, null)->where('p.placement', 1)->exists() ? 1 : 0;
            case 'identity_verified':
                return DB::table('user_game_identities')->where('user_id', $u->id)->where('status', 'verified')->exists() ? 1 : 0;
            case 'kyc_verified':
                return in_array((string) $u->kyc_status, ['approved', 'verified'], true) ? 1 : 0;
            case 'email_verified':
                return $u->email_verified ? 1 : 0;
            case 'phone_verified':
                return ProfileCompletion::phoneVerified($u) ? 1 : 0;
            case 'profile_completion':
                return (int) ProfileCompletion::compute($u)['percent'];
            case 'referrals':
                $q = DB::table('users')->where('referred_by', $u->id)->where('email_verified', true);
                if ($start) {
                    $q->where('created_at', '>=', $start);
                }
                if ($end) {
                    $q->where('created_at', '<', $end);
                }

                return (int) $q->count();
            case 'streak_days':
                $s = UserEngagementState::where('user_id', $u->id)->first();
                if (! $s || ! $s->last_streak_claim_at) {
                    return 0;
                }

                // A streak is alive only if the last check-in was today or yesterday.
                return $s->last_streak_claim_at->gte(now()->subDays(1)->startOfDay()) ? (int) $s->streak : 0;
        }

        return 0;
    }

    /** Verified-account condition checks. Returns list of unmet condition keys. */
    public static function unmetConditions(User $u, array $conditions): array
    {
        $unmet = [];
        foreach ((array) ($conditions['verified'] ?? []) as $c) {
            $ok = match ($c) {
                'email' => (bool) $u->email_verified,
                'phone' => ProfileCompletion::phoneVerified($u),
                'identity' => DB::table('user_game_identities')->where('user_id', $u->id)->where('status', 'verified')->exists(),
                'kyc' => in_array((string) $u->kyc_status, ['approved', 'verified'], true),
                default => true,
            };
            if (! $ok) {
                $unmet[] = $c;
            }
        }
        $age = (int) ($conditions['minAccountAgeDays'] ?? 0);
        if ($age > 0 && $u->created_at && $u->created_at->gt(now()->subDays($age))) {
            $unmet[] = 'account_age';
        }
        $lvl = (int) ($conditions['minLevel'] ?? 0);
        if ($lvl > 1) {
            $level = (int) (DB::table('user_levels')->where('user_id', $u->id)->value('level') ?? 1);
            if ($level < $lvl) {
                $unmet[] = 'level';
            }
        }

        return $unmet;
    }

    public const CONDITION_LABELS = [
        'email' => 'Verify your email', 'phone' => 'Verify your phone', 'identity' => 'Verify a game UID', 'kyc' => 'Complete KYC',
        'account_age' => 'Account too new', 'level' => 'Reach the required level',
    ];
}
