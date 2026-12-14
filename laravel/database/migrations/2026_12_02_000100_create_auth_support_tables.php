<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Email OTP codes: signup | reset | admin_login
        Schema::create('verification_codes', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('email')->index();
            $table->string('code');
            $table->string('type'); // signup | reset | admin_login
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->index(['email', 'type']);
        });

        // Login sessions (mirrors Mongo Session + LoginHistory for later admin listing)
        Schema::create('login_sessions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->index();
            $table->string('username')->nullable();
            $table->string('email')->nullable();
            $table->string('role')->nullable();
            $table->boolean('status')->default(true);
            $table->string('avatar')->nullable();
            $table->string('ip')->nullable();
            $table->string('country')->nullable();
            $table->text('useragent')->nullable();
            $table->timestamp('expiration')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_codes');
        Schema::dropIfExists('login_sessions');
    }
};
