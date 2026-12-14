<?php

namespace App\Support\M16;

use App\Models\DataExportRequest;
use App\Models\LoginSession;
use App\Models\User;
use App\Support\Audit;
use App\Support\Events;
use App\Support\Settings;
use App\Support\UserSerializer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Module 16 — data export builder (scheduler) + account anonymisation (never deletes ledger/financial rows). */
class DataRights
{
    private const DISK = 'local';

    /** user-owned tables exported as-is (minus secret-ish columns) */
    private const TABLES = [
        'balance_histories' => 'user_id', 'deposit_histories' => 'user_id', 'withdrawal_histories' => 'user_id',
        'match_participants' => 'user_id', 'shop_orders' => 'user_id', 'xp_events' => 'user_id',
        'notification_preferences' => 'user_id', 'user_game_identities' => 'user_id', 'security_events' => 'user_id',
        'login_attempts' => 'user_id', 'kyc_records' => 'user_id', 'support_conversations' => 'user_id',
    ];

    private const DROP = ['/hash/', '/secret/', '/token/', '/password/', '/^code$/', '/otp/', '/card/', '/cvv/'];

    /** Process pending exports (called by `ba:m16-data`). Returns number processed. */
    public static function processExports(int $limit = 5): int
    {
        $n = 0;
        foreach (DataExportRequest::where('status', 'pending')->orderBy('id')->limit($limit)->get() as $req) {
            if (DataExportRequest::whereKey($req->id)->where('status', 'pending')->update(['status' => 'processing', 'updated_at' => now()]) !== 1) {
                continue;
            }
            try {
                $user = User::find($req->user_id);
                if (! $user) {
                    throw new \RuntimeException('user missing');
                }
                $json = json_encode(self::build($user), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
                $path = 'private/m16-exports/'.$user->id.'-'.$req->id.'-'.bin2hex(random_bytes(8)).'.json';
                Storage::disk(self::DISK)->put($path, $json);
                $hours = (int) Settings::get('account_security.export_link_hours', 48);
                $req->update(['status' => 'ready', 'file_path' => $path, 'file_size' => strlen($json), 'completed_at' => now(), 'expires_at' => now()->addHours($hours)]);
                SecurityLog::event((int) $user->id, 'data_export_ready', 'info', [], null);
                try {
                    Events::emit('account.data_export_ready', (int) $user->id, ['expires' => $req->expires_at->toDayDateTimeString().' UTC'], "export:{$req->id}:ready");
                } catch (Throwable $e) {
                    Log::warning('export ready event failed: '.$e->getMessage());
                }
            } catch (Throwable $e) {
                Log::error('data export failed: '.$e->getMessage());
                $req->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 250)]);
            }
            $n++;
        }

        return $n;
    }

    /** Expire old export files. */
    public static function expireExports(): int
    {
        $n = 0;
        foreach (DataExportRequest::where('status', 'ready')->where('expires_at', '<', now())->get() as $req) {
            if ($req->file_path) {
                Storage::disk(self::DISK)->delete($req->file_path);
            }
            $req->update(['status' => 'expired', 'file_path' => null]);
            $n++;
        }

        return $n;
    }

    public static function build(User $u): array
    {
        $out = [
            'exportedAt' => now()->toIso8601String(),
            'format' => 'battleasia-account-export/v1',
            'account' => UserSerializer::serialize($u) + [
                'accountNumber' => $u->account_number,
                'personal' => PersonalInfo::personal($u),
                'privacy' => $u->privacy,
                'phoneVerified' => ProfileCompletion::phoneVerified($u),
                'twoFactorEnabled' => TwoFactor::enabled($u),
                'walletPinSet' => WalletPin::has($u),
            ],
            'sessions' => LoginSession::where('user_id', $u->id)->orderByDesc('id')->limit(500)->get()
                ->map(fn ($s) => AccountSessions::serialize($s))->all(),
            'transfers' => Schema::hasTable('user_transfer_histories')
                ? DB::table('user_transfer_histories')->where('sender_id', $u->id)->orWhere('recipient_id', $u->id)->orderByDesc('id')->limit(5000)->get()->all() : [],
        ];
        foreach (self::TABLES as $table => $col) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $out[$table] = DB::table($table)->where($col, $u->id)->orderByDesc('id')->limit(5000)->get()
                ->map(function ($row) {
                    $row = (array) $row;
                    foreach (array_keys($row) as $k) {
                        foreach (self::DROP as $re) {
                            if (preg_match($re, $k)) {
                                unset($row[$k]);
                                break;
                            }
                        }
                    }

                    return $row;
                })->all();
        }

        return $out;
    }

    /**
     * Anonymise personal fields; keeps ledger, balances, payments, match results and audit rows (linked by id only).
     */
    public static function anonymize(User $u, ?int $actorId, string $reason): void
    {
        DB::transaction(function () use ($u, $actorId, $reason) {
            $before = ['email' => Mask::email((string) $u->email), 'username' => $u->username];
            DB::table('users')->where('id', $u->id)->update([
                'email' => "deleted-{$u->id}@deleted.battleasia.invalid",
                'username' => "deleted_{$u->id}",
                'display_name' => '', 'avatar' => '', 'cover_url' => '', 'bio' => '', 'website' => '',
                'twitter_link' => '', 'facebook_link' => '', 'instagram_link' => '', 'mobile_no' => '', 'pubg_id' => '',
                'first_name' => null, 'last_name' => null, 'region' => null, 'city' => null, 'gender' => null,
                'date_of_birth' => null, 'fcm' => null, 'google_id' => null, 'discord_id' => null,
                'two_factor_secret' => null, 'two_factor_pending_secret' => null, 'two_factor_enabled_at' => null,
                'wallet_pin_hash' => null, 'phone_verified_number' => null, 'phone_verified_at' => null,
                'password' => bcrypt(bin2hex(random_bytes(24))), 'status' => false, 'token_version' => $u->tokenVersion() + 1,
                'locked_at' => now(), 'locked_reason' => 'account deleted', 'updated_at' => now(),
            ]);
            DB::table('user_recovery_codes')->where('user_id', $u->id)->delete();
            DB::table('login_sessions')->where('user_id', $u->id)->update([
                'revoked_at' => now(), 'revoked_reason' => 'account_deleted', 'status' => false,
                'username' => "deleted_{$u->id}", 'email' => null, 'avatar' => null, 'useragent' => null, 'ip' => null,
            ]);
            DB::table('login_attempts')->where('user_id', $u->id)->update(['email' => null, 'ip' => null, 'user_agent' => null]);
            if (Schema::hasTable('match_participants')) {
                DB::table('match_participants')->where('user_id', $u->id)->update(['username' => "deleted_{$u->id}", 'email' => null, 'avatar' => '']);
            }
            Audit::log($actorId, 'account.anonymized', 'user', (string) $u->id, $before, ['anonymized' => true], $reason);
        });
    }
}
