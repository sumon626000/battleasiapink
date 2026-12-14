<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module 16 — account/profile/security columns on users (additive) + permanent 10-digit account number backfill.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'account_number')) {
                $table->string('account_number', 10)->nullable();
            }
            // personal info (16A)
            if (! Schema::hasColumn('users', 'first_name')) {
                $table->string('first_name', 60)->nullable();
                $table->string('last_name', 60)->nullable();
                $table->string('country', 2)->nullable();
                $table->string('region', 100)->nullable();
                $table->string('city', 100)->nullable();
                $table->string('gender', 20)->nullable();
                $table->string('timezone', 64)->nullable();
                $table->string('language', 10)->nullable();
                $table->timestamp('profile_completed_at')->nullable();
                $table->timestamp('profile_reward_granted_at')->nullable();
            }
            // security (16B)
            if (! Schema::hasColumn('users', 'password_changed_at')) {
                $table->timestamp('password_changed_at')->nullable();
                $table->boolean('password_strength_ok')->nullable();
                $table->text('two_factor_secret')->nullable();          // encrypted (Crypt), confirmed secret
                $table->text('two_factor_pending_secret')->nullable();  // encrypted, enrollment in progress
                $table->timestamp('two_factor_enabled_at')->nullable();
                $table->unsignedBigInteger('two_factor_last_step')->nullable(); // TOTP replay prevention
                $table->timestamp('recovery_codes_generated_at')->nullable();
                $table->string('wallet_pin_hash')->nullable();
                $table->timestamp('wallet_pin_set_at')->nullable();
                $table->unsignedInteger('wallet_pin_failed')->default(0);
                $table->timestamp('wallet_pin_locked_until')->nullable();
                $table->string('phone_verified_number', 32)->nullable();
                $table->timestamp('phone_verified_at')->nullable();
                $table->boolean('login_alerts')->default(true);
                $table->timestamp('devices_reviewed_at')->nullable();
                $table->timestamp('locked_at')->nullable();
                $table->string('locked_reason', 120)->nullable();
            }
        });

        // Backfill unique 10-digit account numbers (first digit 1-9) for every existing user.
        $taken = DB::table('users')->whereNotNull('account_number')->pluck('account_number')->flip()->all();
        DB::table('users')->whereNull('account_number')->orderBy('id')->select('id')->chunkById(500, function ($rows) use (&$taken) {
            foreach ($rows as $row) {
                do {
                    $n = (string) random_int(1000000000, 9999999999);
                } while (isset($taken[$n]));
                $taken[$n] = true;
                DB::table('users')->where('id', $row->id)->update(['account_number' => $n]);
            }
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unique('account_number', 'users_account_number_uq');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_account_number_uq');
            $table->dropColumn([
                'account_number', 'first_name', 'last_name', 'country', 'region', 'city', 'gender', 'timezone', 'language',
                'profile_completed_at', 'profile_reward_granted_at', 'password_changed_at', 'password_strength_ok',
                'two_factor_secret', 'two_factor_pending_secret', 'two_factor_enabled_at', 'two_factor_last_step',
                'recovery_codes_generated_at', 'wallet_pin_hash', 'wallet_pin_set_at', 'wallet_pin_failed',
                'wallet_pin_locked_until', 'phone_verified_number', 'phone_verified_at', 'login_alerts',
                'devices_reviewed_at', 'locked_at', 'locked_reason',
            ]);
        });
    }
};
