<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Foundation (M00) — XP event log stub (Module 4 adds levels/ranks on top). Never mixed with BAC. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('xp_events')) {
            Schema::create('xp_events', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id');
                $table->integer('amount');
                $table->string('reason', 100);
                $table->string('idempotency_key', 150)->nullable()->unique('xp_events_idempotency_key_uq');
                $table->json('meta')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['user_id', 'created_at'], 'xp_events_user_created_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('xp_events');
    }
};
