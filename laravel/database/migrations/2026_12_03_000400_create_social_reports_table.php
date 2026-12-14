<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_reports', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('reporter_id')->nullable()->index();
            $table->string('target_type')->nullable();   // feed | reel | user | comment
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('reason')->nullable();
            $table->text('details')->nullable();
            $table->string('status')->default('open');    // open | reviewing | resolved
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_reports');
    }
};
