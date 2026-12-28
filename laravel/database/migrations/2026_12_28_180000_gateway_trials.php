<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('gateway_trials', function(Blueprint $t){
            $t->uuid('id')->primary();
            $t->unsignedBigInteger('actor_id');
            $t->char('country',2);
            $t->char('currency',3);
            $t->unsignedBigInteger('amount_minor');
            $t->unsignedTinyInteger('decimals');
            $t->unsignedInteger('bac');
            $t->unsignedBigInteger('rate_id');
            $t->string('status',12)->default('pending');
            $t->uuid('event_id')->nullable()->unique();
            $t->timestamp('expires_at');
            $t->timestamps();
            $t->index(['actor_id','created_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('gateway_trials'); }
};
