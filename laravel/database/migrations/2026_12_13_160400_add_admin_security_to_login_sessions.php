<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * W4 (Module 16 follow-up) — admin/staff sessions reuse login_sessions with client = 'admin'.
 * mfa_method records how the admin session was established: password | totp | recovery | refresh_upgrade.
 * Additive + portable (MySQL/Postgres), explicit short index name.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('login_sessions', 'mfa_method')) {
            Schema::table('login_sessions', function (Blueprint $table) {
                $table->string('mfa_method', 20)->nullable();
            });
        }
        Schema::table('login_sessions', function (Blueprint $table) {
            $table->index(['client', 'revoked_at'], 'login_sessions_client_revoked_idx');
        });
    }

    public function down(): void
    {
        Schema::table('login_sessions', function (Blueprint $table) {
            $table->dropIndex('login_sessions_client_revoked_idx');
        });
        if (Schema::hasColumn('login_sessions', 'mfa_method')) {
            Schema::table('login_sessions', function (Blueprint $table) {
                $table->dropColumn('mfa_method');
            });
        }
    }
};
