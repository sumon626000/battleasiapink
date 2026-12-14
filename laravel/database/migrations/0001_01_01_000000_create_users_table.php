<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('email')->unique();
            $table->string('username')->unique();
            $table->string('display_name')->default('');
            $table->string('password');
            $table->boolean('status')->default(true);

            // profile
            $table->string('avatar')->default('');
            $table->string('cover_url')->default('');
            $table->string('bio', 500)->default('');
            $table->string('website')->default('');
            $table->string('twitter_link')->default('');
            $table->string('facebook_link')->default('');
            $table->string('instagram_link')->default('');
            $table->json('privacy')->nullable();

            // wallet (BAC coins)
            $table->decimal('balance', 20, 2)->default(0);

            // role (embedded, mirrors the Mongo user.role subdoc)
            $table->string('role_type')->default('player'); // admin|official|agent|player
            $table->string('role_name')->default('Player');
            $table->json('role_permissions')->nullable();
            $table->unsignedBigInteger('role_ref')->nullable();

            // gameplay identity
            $table->string('pubg_id')->default('');
            $table->string('game_server')->default('');
            $table->string('country_code')->default('');
            $table->string('mobile_no')->default('');

            // referrals
            $table->string('referral_code')->default('');
            $table->unsignedBigInteger('referred_by')->nullable();

            // auth / verification
            $table->timestamp('username_changed_at')->nullable();
            $table->boolean('email_verified')->default(false);
            $table->string('google_id')->nullable()->unique();
            $table->string('discord_id')->nullable()->unique();
            $table->unsignedInteger('token_version')->default(0);

            // kyc / misc
            $table->string('kyc_status')->default('none');
            $table->date('date_of_birth')->nullable();
            $table->json('fcm')->nullable();
            $table->timestamp('fcm_updated_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->json('mute_words')->nullable();
            $table->string('cosmetic_id')->default('');

            // premium
            $table->boolean('is_premium')->default(false);
            $table->timestamp('premium_since')->nullable();
            $table->timestamp('premium_expires_at')->nullable();

            $table->timestamps();

            $table->index('referred_by');
            $table->index('role_type');
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
