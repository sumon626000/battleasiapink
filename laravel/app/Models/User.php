<?php

namespace App\Models;

use App\Support\Realtime;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use Notifiable;

    protected $table = 'users';

    /** Push a live balance-updated event whenever a user's wallet balance changes. */
    protected static function booted(): void
    {
        // Module 16: every account gets a permanent unique 10-digit account number.
        static::creating(function (User $user): void {
            if (empty($user->account_number)) {
                $user->account_number = \App\Support\M16\AccountNumber::generate();
            }
        });
        static::updated(function (User $user): void {
            if ($user->wasChanged('balance')) {
                Realtime::balance($user->id, (float) $user->balance);
            }
        });
    }

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_pending_secret', 'wallet_pin_hash'];

    protected function casts(): array
    {
        return [
            'status' => 'boolean',
            'email_verified' => 'boolean',
            'is_premium' => 'boolean',
            'balance' => 'float',
            'token_version' => 'integer',
            'role_permissions' => 'array',
            'privacy' => 'array',
            'mute_words' => 'array',
            'fcm' => 'array',
            'date_of_birth' => 'date',
            'username_changed_at' => 'datetime',
            'premium_since' => 'datetime',
            'premium_expires_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'fcm_updated_at' => 'datetime',
            // Module 16 (account & security)
            'profile_completed_at' => 'datetime',
            'profile_reward_granted_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'password_strength_ok' => 'boolean',
            'two_factor_enabled_at' => 'datetime',
            'recovery_codes_generated_at' => 'datetime',
            'wallet_pin_set_at' => 'datetime',
            'wallet_pin_locked_until' => 'datetime',
            'wallet_pin_failed' => 'integer',
            'phone_verified_at' => 'datetime',
            'login_alerts' => 'boolean',
            'devices_reviewed_at' => 'datetime',
            'locked_at' => 'datetime',
        ];
    }

    public function tokenVersion(): int
    {
        return (int) ($this->token_version ?? 0);
    }

    public function isPremiumActive(): bool
    {
        if (! $this->is_premium) {
            return false;
        }
        if (! $this->premium_expires_at) {
            return true;
        }

        return $this->premium_expires_at->getTimestamp() > now()->getTimestamp();
    }

    public function isAdminRole(): bool
    {
        return in_array($this->role_type, ['admin', 'official', 'agent'], true);
    }
}
