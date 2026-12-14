<?php

namespace App\Support;

use App\Models\User;

/**
 * Mirrors the Node `serializeUser` output shape so the existing React
 * frontend consumes it unchanged. ids are strings; dates are ISO-8601.
 */
class UserSerializer
{
    public static function serialize(User $user): array
    {
        $id = (string) $user->id;
        $premiumActive = $user->isPremiumActive();

        return [
            '_id' => $id,
            'id' => $id,
            'email' => $user->email,
            'username' => $user->username,
            'status' => (bool) $user->status,
            'avatar' => $user->avatar ?: '',
            'balance' => (float) ($user->balance ?? 0),
            'pubgId' => $user->pubg_id ?: '',
            'gameServer' => $user->game_server ?: '',
            'countryCode' => $user->country_code ?: '',
            'mobileNo' => $user->mobile_no ?: '',
            'referralCode' => $user->referral_code ?: '',
            'usernameChangedAt' => self::iso($user->username_changed_at),
            'bio' => $user->bio ?: '',
            'coverUrl' => $user->cover_url ?: '',
            'website' => $user->website ?: '',
            'twitterLink' => $user->twitter_link ?: '',
            'facebookLink' => $user->facebook_link ?: '',
            'instagramLink' => $user->instagram_link ?: '',
            'emailVerified' => (bool) $user->email_verified,
            'kycStatus' => $user->kyc_status ?: 'none',
            'isVerified' => $premiumActive || (bool) $user->email_verified,
            'dateOfBirth' => self::iso($user->date_of_birth),
            'muteWords' => $user->mute_words ?: [],
            'cosmeticId' => $user->cosmetic_id ?: '',
            'themeKey' => $user->theme_key ?: null, // M02: chosen color theme (null = admin default)
            'isPremium' => $premiumActive,
            'premiumSince' => self::iso($user->premium_since),
            'premiumExpiresAt' => self::iso($user->premium_expires_at),
            'roleName' => $user->role_name ?: 'Player',
            'role' => [
                'id' => $user->role_ref ? (string) $user->role_ref : null,
                '_id' => $user->role_ref ? (string) $user->role_ref : null,
                'type' => $user->role_type ?: 'player',
                'name' => $user->role_name ?: 'Player',
                'permissions' => $user->role_permissions ?: [],
            ],
            // Module 16 (additive)
            'accountNumber' => (string) ($user->account_number ?? ''),
            'twoFactorEnabled' => (bool) $user->two_factor_enabled_at,
            'createdAt' => self::iso($user->created_at),
            'updatedAt' => self::iso($user->updated_at),
        ];
    }

    private static function iso($value): ?string
    {
        if (! $value) {
            return null;
        }

        return $value->toIso8601String();
    }
}
