<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Module 01 — per-game UID / IGN for each player.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_game_identities', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('game_id')->nullable();
            $table->string('game_key', 20); // pubg|freefire|cod|mlbb|valorant
            $table->string('uid', 64);
            $table->string('ign', 64);
            $table->string('status', 20)->default('active'); // active|verified|rejected
            $table->timestamp('verified_at')->nullable();
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->unsignedInteger('change_count')->default(0);
            $table->timestamp('last_changed_at')->nullable();
            $table->string('source', 20)->default('player'); // player|legacy|admin|demo
            $table->boolean('is_demo')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'game_key'], 'ugi_user_game_unique');
            $table->unique(['game_key', 'uid'], 'ugi_game_uid_unique');
            $table->index('user_id', 'ugi_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_game_identities');
    }
};
