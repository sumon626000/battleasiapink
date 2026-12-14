<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Module 16 — real, revocable sessions: sid claim lives on login_sessions. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('login_sessions', function (Blueprint $table) {
            if (! Schema::hasColumn('login_sessions', 'sid')) {
                $table->string('sid', 64)->nullable();
                $table->string('client', 20)->nullable();        // web|shop|app|admin
                $table->string('device_type', 20)->nullable();   // mobile|tablet|desktop|app
                $table->string('os', 40)->nullable();
                $table->string('browser', 40)->nullable();
                $table->string('device_hash', 64)->nullable();
                $table->string('ip_masked', 64)->nullable();
                $table->string('city', 100)->nullable();
                $table->string('location_source', 20)->nullable(); // header|profile
                $table->timestamp('first_login_at')->nullable();
                $table->timestamp('last_active_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->string('revoked_reason', 120)->nullable();
                $table->unsignedBigInteger('revoked_by')->nullable();
                $table->timestamp('trusted_at')->nullable();
                $table->timestamp('reported_at')->nullable();
                $table->boolean('is_demo')->default(false);
            }
        });
        Schema::table('login_sessions', function (Blueprint $table) {
            $table->unique('sid', 'login_sessions_sid_uq');
            $table->index(['user_id', 'revoked_at'], 'login_sessions_user_revoked_idx');
            $table->index(['user_id', 'device_hash'], 'login_sessions_user_device_idx');
        });
    }

    public function down(): void
    {
        Schema::table('login_sessions', function (Blueprint $table) {
            $table->dropUnique('login_sessions_sid_uq');
            $table->dropIndex('login_sessions_user_revoked_idx');
            $table->dropIndex('login_sessions_user_device_idx');
            $table->dropColumn(['sid', 'client', 'device_type', 'os', 'browser', 'device_hash', 'ip_masked', 'city',
                'location_source', 'first_login_at', 'last_active_at', 'revoked_at', 'revoked_reason', 'revoked_by',
                'trusted_at', 'reported_at', 'is_demo']);
        });
    }
};
