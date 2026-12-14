<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Module 19 — system health, backups, maintenance windows, APK releases. Portable MySQL + PostgreSQL.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('scheduler_heartbeats')) {
            Schema::create('scheduler_heartbeats', function (Blueprint $t) {
                $t->id();
                $t->string('task', 191)->unique();          // normalised command, e.g. "ba:outbox"
                $t->string('expression', 64)->nullable();   // cron expression
                $t->timestamp('last_started_at')->nullable();
                $t->timestamp('last_finished_at')->nullable();
                $t->timestamp('last_skipped_at')->nullable();
                $t->integer('last_duration_ms')->nullable();
                $t->integer('last_exit_code')->nullable();
                $t->string('last_error', 500)->nullable();
                $t->unsignedInteger('run_count')->default(0);
                $t->unsignedInteger('fail_count')->default(0);
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('system_health_snapshots')) {
            Schema::create('system_health_snapshots', function (Blueprint $t) {
                $t->id();
                $t->string('status', 16);                   // ok|warn|fail
                $t->json('checks')->nullable();             // [{key,status,value}]
                $t->integer('duration_ms')->default(0);
                $t->boolean('is_demo')->default(false);
                $t->timestamp('created_at')->nullable()->index('m19_snap_created_idx');
            });
        }

        if (! Schema::hasTable('system_alerts')) {
            Schema::create('system_alerts', function (Blueprint $t) {
                $t->id();
                $t->string('check_key', 64);
                $t->string('severity', 16);                 // warn|fail
                $t->string('status', 16)->default('open');  // open|resolved
                $t->string('title', 191);
                $t->string('detail', 1000)->nullable();
                $t->timestamp('first_seen_at')->nullable();
                $t->timestamp('last_seen_at')->nullable();
                $t->timestamp('last_notified_at')->nullable();
                $t->unsignedInteger('notify_count')->default(0);
                $t->timestamp('resolved_at')->nullable();
                $t->unsignedBigInteger('acknowledged_by')->nullable();
                $t->timestamp('acknowledged_at')->nullable();
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->index(['check_key', 'status'], 'm19_alert_key_status_idx');
                $t->index('first_seen_at', 'm19_alert_first_seen_idx');
            });
        }

        if (! Schema::hasTable('system_backups')) {
            Schema::create('system_backups', function (Blueprint $t) {
                $t->id();
                $t->string('uuid', 40)->unique();
                $t->string('folder', 191)->nullable();      // directory name under the backup dir
                $t->string('status', 16)->default('running'); // running|ok|failed|deleted
                $t->string('trigger', 16)->default('manual'); // schedule|manual|cli|pre_restore
                $t->string('driver', 24)->nullable();       // mysqldump|pg_dump|php
                $t->string('db_connection', 24)->nullable();
                $t->boolean('include_files')->default(true);
                $t->boolean('encrypted')->default(false);
                $t->boolean('pinned')->default(false);
                $t->json('files')->nullable();              // [{name,kind,size,sha256}]
                $t->unsignedBigInteger('total_bytes')->default(0);
                $t->timestamp('started_at')->nullable();
                $t->timestamp('finished_at')->nullable();
                $t->integer('duration_ms')->nullable();
                $t->string('error', 1000)->nullable();
                $t->timestamp('verified_at')->nullable();
                $t->string('verify_status', 16)->nullable(); // ok|failed
                $t->string('verify_detail', 500)->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->string('note', 191)->nullable();
                $t->boolean('is_demo')->default(false);
                $t->timestamp('deleted_files_at')->nullable();
                $t->timestamps();
                $t->index(['status', 'created_at'], 'm19_backup_status_created_idx');
            });
        }

        if (! Schema::hasTable('system_restores')) {
            Schema::create('system_restores', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('backup_id')->nullable();
                $t->string('backup_uuid', 40)->nullable();
                $t->string('status', 16);                   // ok|failed
                $t->string('target', 191)->nullable();      // database / files target
                $t->boolean('restored_db')->default(false);
                $t->boolean('restored_files')->default(false);
                $t->string('safety_backup_uuid', 40)->nullable();
                $t->string('operator', 120)->nullable();    // OS user running the CLI
                $t->integer('duration_ms')->nullable();
                $t->string('detail', 1000)->nullable();
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('maintenance_windows')) {
            Schema::create('maintenance_windows', function (Blueprint $t) {
                $t->id();
                $t->string('title', 191);
                $t->string('mode', 16)->default('full');    // full|read_only|modules
                $t->json('modules')->nullable();            // for mode=modules
                $t->json('messages')->nullable();           // {en:'..', bn:'..'}
                $t->timestamp('starts_at')->nullable();
                $t->timestamp('ends_at')->nullable();       // null = until ended manually
                $t->boolean('announce')->default(true);     // banner before it starts
                $t->json('allow_ips')->nullable();
                $t->timestamp('ended_at')->nullable();      // ended early by an admin
                $t->timestamp('cancelled_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->index(['starts_at', 'ends_at'], 'm19_mw_window_idx');
            });
        }

        if (! Schema::hasTable('app_releases')) {
            Schema::create('app_releases', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('version_code');
                $t->string('version_name', 40);
                $t->string('status', 16)->default('draft'); // draft|published|withdrawn
                $t->json('changelog')->nullable();          // {en:'..', bn:'..'}
                $t->unsignedInteger('min_supported_code')->default(0);
                $t->boolean('force_update')->default(false);
                $t->unsignedTinyInteger('rollout_percent')->default(100);
                $t->string('file_name', 191)->nullable();
                $t->unsignedBigInteger('file_size')->default(0);
                $t->string('sha256', 64)->nullable();
                $t->string('package_name', 191)->nullable();
                $t->unsignedInteger('manifest_version_code')->nullable();
                $t->string('manifest_version_name', 60)->nullable();
                $t->unsignedInteger('min_sdk')->nullable();
                $t->string('signature_scheme', 40)->nullable(); // v1|v2+|v1+v2+|none
                $t->json('inspection')->nullable();
                $t->timestamp('published_at')->nullable();
                $t->timestamp('withdrawn_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('published_by')->nullable();
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->index(['status', 'version_code'], 'm19_rel_status_code_idx');
            });
        }
    }

    public function down(): void
    {
        foreach (['app_releases', 'maintenance_windows', 'system_restores', 'system_backups', 'system_alerts', 'system_health_snapshots', 'scheduler_heartbeats'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
