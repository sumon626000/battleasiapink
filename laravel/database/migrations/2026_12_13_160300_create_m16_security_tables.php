<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Module 16 — login attempts, recovery codes, 2FA challenges, OTPs, security events, data rights, locations. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('login_attempts')) {
            Schema::create('login_attempts', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('email', 191)->nullable();
                $table->boolean('success')->default(false);
                $table->string('reason', 40);          // ok|bad_password|unknown_user|disabled|locked|2fa_required|2fa_failed|throttled
                $table->string('ip', 64)->nullable();
                $table->string('ip_masked', 64)->nullable();
                $table->text('user_agent')->nullable();
                $table->string('device_type', 20)->nullable();
                $table->string('os', 40)->nullable();
                $table->string('browser', 40)->nullable();
                $table->string('country', 8)->nullable();
                $table->string('sid', 64)->nullable();
                $table->boolean('is_demo')->default(false);
                $table->timestamp('created_at')->nullable();
                $table->index(['user_id', 'created_at'], 'login_attempts_user_created_idx');
                $table->index(['email', 'created_at'], 'login_attempts_email_created_idx');
            });
        }

        if (! Schema::hasTable('user_recovery_codes')) {
            Schema::create('user_recovery_codes', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id');
                $table->string('code_hash');
                $table->timestamp('used_at')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['user_id', 'used_at'], 'user_recovery_codes_user_used_idx');
            });
        }

        if (! Schema::hasTable('two_factor_challenges')) {
            Schema::create('two_factor_challenges', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('token_hash', 64)->unique('two_factor_challenges_token_uq');
                $table->unsignedBigInteger('user_id');
                $table->unsignedInteger('attempts')->default(0);
                $table->string('client', 20)->nullable();
                $table->string('ip', 64)->nullable();
                $table->timestamp('expires_at');
                $table->timestamp('consumed_at')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index('user_id', 'two_factor_challenges_user_idx');
            });
        }

        if (! Schema::hasTable('account_otps')) {
            // phone verification + email change one-time codes (hashed)
            Schema::create('account_otps', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id');
                $table->string('purpose', 20);    // phone|email_change
                $table->string('target', 191);    // phone (digits with country code) or new email
                $table->string('code_hash');
                $table->unsignedInteger('attempts')->default(0);
                $table->timestamp('expires_at');
                $table->timestamp('consumed_at')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['user_id', 'purpose'], 'account_otps_user_purpose_idx');
            });
        }

        if (! Schema::hasTable('security_events')) {
            Schema::create('security_events', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id');
                $table->string('type', 60);
                $table->string('severity', 10)->default('info'); // info|warning|critical
                $table->string('sid', 64)->nullable();
                $table->string('ip_masked', 64)->nullable();
                $table->json('meta')->nullable();
                $table->boolean('is_demo')->default(false);
                $table->timestamp('created_at')->nullable();
                $table->index(['user_id', 'created_at'], 'security_events_user_created_idx');
                $table->index(['type', 'created_at'], 'security_events_type_created_idx');
            });
        }

        if (! Schema::hasTable('data_export_requests')) {
            Schema::create('data_export_requests', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id');
                $table->string('status', 20)->default('pending'); // pending|processing|ready|failed|expired
                $table->string('file_path')->nullable();
                $table->unsignedBigInteger('file_size')->nullable();
                $table->string('error', 255)->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->unsignedInteger('download_count')->default(0);
                $table->timestamps();
                $table->index(['user_id', 'created_at'], 'data_export_requests_user_idx');
                $table->index('status', 'data_export_requests_status_idx');
            });
        }

        if (! Schema::hasTable('account_deletion_requests')) {
            Schema::create('account_deletion_requests', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id');
                $table->string('status', 20)->default('pending'); // pending|approved|rejected|cancelled|completed
                $table->text('reason')->nullable();
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->string('review_note', 500)->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->boolean('is_demo')->default(false);
                $table->timestamps();
                $table->index(['user_id', 'status'], 'account_deletion_requests_user_idx');
                $table->index('status', 'account_deletion_requests_status_idx');
            });
        }

        if (! Schema::hasTable('location_areas')) {
            Schema::create('location_areas', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('country', 2);
                $table->string('type', 10);       // region|city
                $table->unsignedBigInteger('parent_id')->nullable(); // city -> region
                $table->string('name', 100);
                $table->unsignedInteger('sort')->default(0);
                $table->boolean('active')->default(true);
                $table->timestamps();
                $table->index(['country', 'type'], 'location_areas_country_type_idx');
                $table->index('parent_id', 'location_areas_parent_idx');
            });
        }
    }

    public function down(): void
    {
        foreach (['login_attempts', 'user_recovery_codes', 'two_factor_challenges', 'account_otps', 'security_events',
            'data_export_requests', 'account_deletion_requests', 'location_areas'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
