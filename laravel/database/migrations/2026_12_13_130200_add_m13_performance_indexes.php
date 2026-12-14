<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Module 13 — indexes for the hottest read paths found in the N+1/EXPLAIN audit (progress/M13-performance.md).
// Guarded with hasIndex so re-running (or a module that already added one) is harmless. Portable MySQL + PostgreSQL.
return new class extends Migration
{
    private const INDEXES = [
        // public dashboard / live summary / next tournament: status filter + schedule ordering
        ['matches', ['status', 'match_schedule'], 'matches_status_schedule_m13_idx'],
        // feed list: status + visibility filter, newest first
        ['feeds', ['status', 'visibility', 'created_at'], 'feeds_status_vis_created_m13_idx'],
        // feed by author (profile tab): author + status, newest
        ['feeds', ['author_id', 'status'], 'feeds_author_status_m13_idx'],
        // comments page per post, oldest/newest first
        ['feed_comments', ['feed_id', 'created_at'], 'feed_comments_feed_created_m13_idx'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as [$table, $cols, $name]) {
            if (! Schema::hasTable($table) || Schema::hasIndex($table, $name)) {
                continue;
            }
            foreach ($cols as $c) {
                if (! Schema::hasColumn($table, $c)) {
                    continue 2;
                }
            }
            Schema::table($table, fn (Blueprint $t) => $t->index($cols, $name));
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as [$table, , $name]) {
            if (Schema::hasTable($table) && Schema::hasIndex($table, $name)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
            }
        }
    }
};
