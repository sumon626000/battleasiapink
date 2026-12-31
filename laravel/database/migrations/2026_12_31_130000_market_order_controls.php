<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('bac_agent_markets',function(Blueprint $t){
            $t->unsignedSmallInteger('accept_minutes')->default(15);
            $t->unsignedSmallInteger('payment_minutes')->default(30);
            $t->unsignedSmallInteger('review_minutes')->default(30);
            $t->unsignedSmallInteger('trial_minutes')->default(15);
            $t->unsignedSmallInteger('market_bps')->nullable();
        });
        Schema::table('agent_manual_orders',function(Blueprint $t){
            $t->unsignedSmallInteger('payment_minutes')->default(30);
            $t->unsignedSmallInteger('review_minutes')->default(30);
        });
        Schema::table('agent_manual_messages',function(Blueprint $t){
            $t->char('proof_hash',64)->nullable()->unique();
            $t->timestamp('delivered_at')->nullable();
        });
        Schema::table('bac_agent_messages',fn(Blueprint $t)=>$t->timestamp('delivered_at')->nullable());
    }
    public function down(): void {
        Schema::table('bac_agent_messages',fn(Blueprint $t)=>$t->dropColumn('delivered_at'));
        Schema::table('agent_manual_messages',fn(Blueprint $t)=>$t->dropColumn(['proof_hash','delivered_at']));
        Schema::table('agent_manual_orders',fn(Blueprint $t)=>$t->dropColumn(['payment_minutes','review_minutes']));
        Schema::table('bac_agent_markets',fn(Blueprint $t)=>$t->dropColumn(['accept_minutes','payment_minutes','review_minutes','trial_minutes','market_bps']));
    }
};
