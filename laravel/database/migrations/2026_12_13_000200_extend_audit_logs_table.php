<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foundation (M00) — additive audit columns (before/after/reason/ip/user agent/correlation id).
 * Existing rows and the existing IntegrityController audit list keep working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('audit_logs', 'before')) {
                $table->json('before')->nullable();
            }
            if (! Schema::hasColumn('audit_logs', 'after')) {
                $table->json('after')->nullable();
            }
            if (! Schema::hasColumn('audit_logs', 'reason')) {
                $table->string('reason', 1000)->nullable();
            }
            if (! Schema::hasColumn('audit_logs', 'ip')) {
                $table->string('ip', 64)->nullable();
            }
            if (! Schema::hasColumn('audit_logs', 'user_agent')) {
                $table->string('user_agent', 500)->nullable();
            }
            if (! Schema::hasColumn('audit_logs', 'correlation_id')) {
                $table->string('correlation_id', 64)->nullable();
            }
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index(['entity_type', 'entity_id'], 'audit_logs_entity_idx');
            $table->index(['actor_id', 'created_at'], 'audit_logs_actor_created_idx');
            $table->index(['action'], 'audit_logs_action_idx');
            $table->index(['created_at'], 'audit_logs_created_idx');
            $table->index(['correlation_id'], 'audit_logs_correlation_idx');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('audit_logs_entity_idx');
            $table->dropIndex('audit_logs_actor_created_idx');
            $table->dropIndex('audit_logs_action_idx');
            $table->dropIndex('audit_logs_created_idx');
            $table->dropIndex('audit_logs_correlation_idx');
            $table->dropColumn(['before', 'after', 'reason', 'ip', 'user_agent', 'correlation_id']);
        });
    }
};
