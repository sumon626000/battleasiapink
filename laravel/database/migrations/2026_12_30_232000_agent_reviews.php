<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        foreach(['agent_manual_orders','bac_agent_orders'] as $name) {
            Schema::table($name,function(Blueprint $t) use($name){
                if($name==='agent_manual_orders') $t->unsignedTinyInteger('rating')->nullable();
                $t->string('review_text',300)->nullable();
                $t->string('agent_reply',300)->nullable();
                $t->boolean('text_public')->default(false);
                $t->timestamp('rated_at')->nullable();
                $t->index(['agent_id','status','rating']);
            });
        }
    }
    public function down(): void {
        foreach(['agent_manual_orders','bac_agent_orders'] as $name) {
            Schema::table($name,function(Blueprint $t) use($name){
                $t->dropIndex(['agent_id','status','rating']);
                $t->dropColumn(['review_text','agent_reply','text_public','rated_at']);
                if($name==='agent_manual_orders') $t->dropColumn('rating');
            });
        }
    }
};
