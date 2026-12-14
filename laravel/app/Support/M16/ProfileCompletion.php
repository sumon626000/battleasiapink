<?php

namespace App\Support\M16;

use App\Models\BalanceHistory;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Support\Audit;
use App\Support\Events;
use App\Support\Ledger;
use App\Support\Settings;
use App\Support\Xp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Module 16A — server-computed profile completion % (admin-configurable fields/weights) + one-time reward. */
class ProfileCompletion
{
    public const LABELS = [
        'avatar' => 'Profile photo', 'display_name' => 'Display name', 'bio' => 'Bio', 'first_name' => 'First name',
        'last_name' => 'Last name', 'country' => 'Country', 'region' => 'Region', 'city' => 'City', 'gender' => 'Gender',
        'timezone' => 'Timezone', 'language' => 'Language', 'game_uid' => 'Game UID', 'email_verified' => 'Verified email',
        'phone_verified' => 'Verified phone',
    ];

    /** XP shown/granted for completion (0 when disabled). Amount comes from Module 4's `xp.profile_complete_xp`. */
    public static function xpAmount(): int
    {
        if (! (bool) Settings::get('profile.reward_xp_enabled', true)) {
            return 0;
        }

        return max(0, (int) Settings::get('xp.profile_complete_xp', 50));
    }

    public static function done(User $u, string $key): bool
    {
        return match ($key) {
            'avatar' => trim((string) $u->avatar) !== '',
            'display_name' => trim((string) $u->display_name) !== '',
            'bio' => trim((string) $u->bio) !== '',
            'first_name', 'last_name', 'country', 'region', 'city', 'gender', 'timezone', 'language' => trim((string) $u->{$key}) !== '',
            'game_uid' => trim((string) $u->pubg_id) !== '',
            'email_verified' => (bool) $u->email_verified,
            'phone_verified' => self::phoneVerified($u),
            default => false,
        };
    }

    public static function phoneVerified(User $u): bool
    {
        $current = preg_replace('/\D/', '', (string) $u->country_code.(string) $u->mobile_no);

        return $u->phone_verified_at !== null && $u->phone_verified_number !== null && $current !== ''
            && $u->phone_verified_number === $current;
    }

    /** @return array{percent:int,items:array<int,array<string,mixed>>,missing:array<int,string>,complete:bool} */
    public static function compute(User $u): array
    {
        $fields = Settings::get('profile.completion_fields', []);
        $items = [];
        $total = 0;
        $got = 0;
        foreach ((array) $fields as $f) {
            $key = (string) ($f['key'] ?? '');
            if (! isset(self::LABELS[$key])) {
                continue;
            }
            $w = max(0, (int) ($f['weight'] ?? 0));
            $done = self::done($u, $key);
            $items[] = ['key' => $key, 'label' => self::LABELS[$key], 'weight' => $w, 'required' => (bool) ($f['required'] ?? $w > 0), 'done' => $done];
            $total += $w;
            $got += $done ? $w : 0;
        }
        $percent = $total > 0 ? (int) floor($got * 100 / $total) : 100;
        $missing = array_values(array_map(fn ($i) => $i['key'], array_filter($items, fn ($i) => ! $i['done'] && $i['weight'] > 0)));

        return ['percent' => $percent, 'items' => $items, 'missing' => $missing, 'complete' => $percent >= 100];
    }

    /**
     * Mark completion + grant the one-time reward (idempotent: XP key + ledger idempotency key + users column guard).
     * Call after any profile/verification change. Returns the reward granted now (or null).
     */
    public static function sync(User $u): ?array
    {
        $c = self::compute($u);
        if (! $c['complete'] || $u->profile_reward_granted_at) {
            if ($c['complete'] && ! $u->profile_completed_at) {
                DB::table('users')->where('id', $u->id)->whereNull('profile_completed_at')->update(['profile_completed_at' => now()]);
            }

            return null;
        }
        $xp = self::xpAmount();
        $bacOn = (bool) Settings::get('profile.reward_bac_enabled', false);
        $bac = $bacOn ? round((float) Settings::get('profile.reward_bac', 0), 2) : 0.0;
        $granted = null;
        try {
            $granted = DB::transaction(function () use ($u, $xp, $bac) {
                // Guard row: only the first request flips profile_reward_granted_at.
                $flipped = DB::table('users')->where('id', $u->id)->whereNull('profile_reward_granted_at')
                    ->update(['profile_reward_granted_at' => now(), 'profile_completed_at' => $u->profile_completed_at ?? now()]);
                if (! $flipped) {
                    return null;
                }
                $out = ['xp' => 0, 'bac' => 0.0];
                if ($xp > 0) {
                    // Module 4 owns the amount/caps for the `profile_complete` source.
                    $out['xp'] = method_exists(Xp::class, 'earn')
                        ? Xp::earn((int) $u->id, 'profile.completed', "profile.completed:{$u->id}", ['module' => 16])
                        : (Xp::award((int) $u->id, 'profile.completed', $xp, "profile.completed:{$u->id}", ['module' => 16])->wasRecentlyCreated ? $xp : 0);
                }
                if ($bac > 0) {
                    $key = "profile.completed.bac:{$u->id}";
                    if (! LedgerEntry::where('idempotency_key', $key)->exists()) {
                        $locked = User::whereKey($u->id)->lockForUpdate()->first();
                        $before = (float) $locked->balance;
                        $locked->balance = $before + $bac;
                        $locked->save();
                        Ledger::transfer('platform:reserve', Ledger::userWallet($u->id), $bac, (int) $u->id, 'profile_reward', (string) $u->id, $key);
                        BalanceHistory::create([
                            'user_id' => $u->id, 'amount' => $bac, 'type' => 'profile_reward',
                            'balance_before' => $before, 'balance_after' => $locked->balance,
                            'detail' => ['reason' => 'Profile completion reward'],
                        ]);
                        $out['bac'] = $bac;
                    }
                }
                Audit::log(null, 'profile.completion_reward', 'user', (string) $u->id, [], $out, null, ['module' => 16]);

                return $out;
            });
        } catch (Throwable $e) {
            Log::error('profile completion reward failed: '.$e->getMessage());

            return null;
        }
        if ($granted !== null) {
            $u->refresh();
            $parts = [];
            if ($granted['xp'] > 0) {
                $parts[] = "+{$granted['xp']} XP";
            }
            if ($granted['bac'] > 0) {
                $parts[] = '+'.rtrim(rtrim(number_format($granted['bac'], 2, '.', ''), '0'), '.').' BAC';
            }
            try {
                Events::emit('account.profile_completed', (int) $u->id, [
                    'reward' => $parts ? 'Reward credited: '.implode(' and ', $parts).'.' : '',
                ], "profile.completed:{$u->id}");
            } catch (Throwable $e) {
                Log::warning('profile completed event failed: '.$e->getMessage());
            }
            SecurityLog::event((int) $u->id, 'profile_completed', 'info', $granted);
        }

        return $granted;
    }
}
