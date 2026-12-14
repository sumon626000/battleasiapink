<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Module 02 — the player's chosen color theme (null = follow the admin default). Additive, nullable. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'theme_key')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('theme_key', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'theme_key')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('theme_key');
            });
        }
    }
};
