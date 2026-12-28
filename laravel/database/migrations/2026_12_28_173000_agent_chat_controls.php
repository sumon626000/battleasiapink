<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('bac_agent_messages',function(Blueprint $t){
            $t->timestamp('seen_at')->nullable();
        });
        Schema::table('bac_agent_orders',function(Blueprint $t){
            $t->boolean('chat_locked')->default(false);
        });
    }
    public function down(): void {
        Schema::table('bac_agent_messages',fn(Blueprint $t)=>$t->dropColumn('seen_at'));
        Schema::table('bac_agent_orders',fn(Blueprint $t)=>$t->dropColumn('chat_locked'));
    }
};
