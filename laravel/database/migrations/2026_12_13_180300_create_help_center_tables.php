<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Module 18 / Module 07 "Help center" — admin-editable FAQ / help articles. English lives in title/body;
// other locales in `translations` (JSON stored as TEXT so LIKE search works on MySQL and Postgres).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_categories', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('slug', 64)->unique('help_categories_slug_uq');
            $table->string('title', 120);
            $table->string('description', 300)->nullable();
            $table->string('icon', 32)->default('help');
            $table->string('support_category', 40)->nullable(); // default ticket category for "Still need help?"
            $table->text('translations')->nullable();
            $table->integer('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('help_articles', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('slug', 120)->unique('help_articles_slug_uq');
            $table->string('title', 200);
            $table->text('body');
            $table->string('excerpt', 300)->nullable();
            $table->string('tags', 300)->nullable();
            $table->text('translations')->nullable();
            $table->text('search_text')->nullable(); // lower-cased title/body/tags of every locale
            $table->boolean('is_published')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->integer('sort')->default(0);
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('helpful_yes')->default(0);
            $table->unsignedInteger('helpful_no')->default(0);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->index(['category_id', 'is_published'], 'help_articles_cat_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_articles');
        Schema::dropIfExists('help_categories');
    }
};
