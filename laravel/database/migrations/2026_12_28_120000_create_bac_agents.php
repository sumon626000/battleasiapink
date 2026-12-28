<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('bac_agents', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->unique();
            $t->string('business', 100);
            $t->char('country', 2);
            $t->string('code', 16)->nullable()->unique();
            $t->string('status', 16)->default('pending')->index();
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->string('verification_ref', 80)->nullable();
            $t->string('reason', 250)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bac_agents');
    }
};
