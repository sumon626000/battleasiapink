<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 04 (Level & XP). `user_levels` = materialised per-user state derived from the append-only `xp_events`
 * ledger (xp_total = SUM(xp_events.amount)). `level`/`highest_level` never decrease. Portable MySQL + Postgres.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_levels')) {
            Schema::create('user_levels', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id')->unique('user_levels_user_uq');
                $table->bigInteger('xp_total')->default(0);
                $table->unsignedInteger('level')->default(1);
                $table->string('rank_key', 40)->default('rookie');
                $table->unsignedInteger('highest_level')->default(1);
                $table->timestamp('level_up_at')->nullable();
                $table->timestamps();
                $table->index(['xp_total'], 'user_levels_xp_total_idx');
            });
        }

        Schema::table('xp_events', function (Blueprint $table) {
            if (! Schema::hasColumn('xp_events', 'source')) {
                $table->string('source', 40)->nullable()->after('reason');
            }
            if (! Schema::hasColumn('xp_events', 'is_demo')) {
                $table->boolean('is_demo')->default(false)->after('meta');
            }
        });
        if (! $this->hasIndex('xp_events', 'xp_events_user_source_created_idx')) {
            Schema::table('xp_events', function (Blueprint $table) {
                $table->index(['user_id', 'source', 'created_at'], 'xp_events_user_source_created_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_levels');
        if ($this->hasIndex('xp_events', 'xp_events_user_source_created_idx')) {
            Schema::table('xp_events', fn (Blueprint $t) => $t->dropIndex('xp_events_user_source_created_idx'));
        }
        Schema::table('xp_events', function (Blueprint $table) {
            foreach (['source', 'is_demo'] as $c) {
                if (Schema::hasColumn('xp_events', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }

    private function hasIndex(string $table, string $name): bool
    {
        foreach (Schema::getIndexes($table) as $idx) {
            if (($idx['name'] ?? '') === $name) {
                return true;
            }
        }

        return false;
    }
};
