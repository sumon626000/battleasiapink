<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('bac_agents', function(Blueprint $t){
            $t->string('methods',120)->nullable();
            $t->unsignedInteger('fixed_bac')->default(0);
            $t->unsignedInteger('tier_min')->default(0);
            $t->unsignedSmallInteger('tier_bps')->default(0);
            $t->timestamp('active_at')->nullable();
        });
        Schema::table('bac_agent_orders', function(Blueprint $t){
            $t->timestamp('completed_at')->nullable();
            $t->timestamp('requested_at')->nullable();
            $t->mediumText('proof')->nullable();
        });
    }
    public function down(): void {
        Schema::table('bac_agent_orders',fn(Blueprint $t)=>$t->dropColumn(['completed_at','requested_at','proof']));
        Schema::table('bac_agents',fn(Blueprint $t)=>$t->dropColumn(['methods','fixed_bac','tier_min','tier_bps','active_at']));
    }
};
