<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('bac_agents',function(Blueprint $t){
            $t->text('application')->nullable();
            $t->string('language',40)->nullable();
            $t->unsignedSmallInteger('commission_bps')->default(0);
            $t->unsignedInteger('daily_limit')->default(0);
            $t->unsignedInteger('stock')->default(0);
            $t->unsignedInteger('version')->default(1);
        });
        Schema::create('bac_agent_orders',function(Blueprint $t){
            $t->id();
            $t->foreignId('agent_id')->constrained('bac_agents');
            $t->unsignedBigInteger('customer_id')->index();
            $t->uuid('request_id')->unique();
            $t->string('side',4);
            $t->unsignedInteger('amount');
            $t->unsignedInteger('commission_units');
            $t->string('status',20);
            $t->string('resolution')->nullable();
            $t->unsignedTinyInteger('rating')->nullable();
            $t->timestamp('expires_at');
            $t->timestamp('settled_at')->nullable();
            $t->timestamps();
            $t->index(['agent_id','status','created_at']);
        });
        Schema::create('bac_agent_messages',function(Blueprint $t){
            $t->id();
            $t->foreignId('agent_id')->constrained('bac_agents');
            $t->foreignId('order_id')->nullable()->constrained('bac_agent_orders');
            $t->unsignedBigInteger('sender_id');
            $t->string('role',12);
            $t->boolean('private')->default(false);
            $t->text('body');
            $t->timestamps();
            $t->index(['agent_id','order_id','id']);
        });
        Schema::create('bac_agent_trials',function(Blueprint $t){
            $t->unsignedBigInteger('user_id')->primary();
            $t->unsignedInteger('balance')->default(1000);
        });
    }
    public function down(): void {
        foreach (['messages','orders','trials'] as $table) Schema::dropIfExists('bac_agent_'.$table);
        Schema::table('bac_agents',fn(Blueprint $t)=>$t->dropColumn(['application','language','commission_bps','daily_limit','stock','version']));
    }
};
