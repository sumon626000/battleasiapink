<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foundation (M00) — Settings Hub storage.
 * module_settings: current saved values per module (merged with schema defaults at read time).
 * module_settings_versions: immutable history used for diff + rollback.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('module_settings')) {
            Schema::create('module_settings', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('module', 64)->unique();
                $table->json('data')->nullable();
                $table->unsignedInteger('version')->default(0);
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('module_settings_versions')) {
            Schema::create('module_settings_versions', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('module', 64);
                $table->unsignedInteger('version');
                $table->json('data')->nullable();
                $table->json('changed_keys')->nullable();
                $table->string('reason', 500)->nullable();
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->unsignedInteger('rolled_back_from')->nullable();
                $table->timestamp('created_at')->nullable();
                $table->unique(['module', 'version'], 'module_settings_versions_module_version_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('module_settings_versions');
        Schema::dropIfExists('module_settings');
    }
};
