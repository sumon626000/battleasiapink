<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('agent_manual_messages',function(Blueprint $t){
            $t->string('attachment_type',12)->nullable();
            $t->boolean('is_proof')->default(false);
            $t->longText('attachment')->nullable();
        });
        Schema::create('agent_thread_reads',function(Blueprint $t){
            $t->unsignedBigInteger('order_id');
            $t->string('role',10);
            $t->unsignedBigInteger('last_id');
            $t->primary(['order_id','role']);
        });
    }
    public function down(): void {
        Schema::dropIfExists('agent_thread_reads');
        Schema::table('agent_manual_messages',fn(Blueprint $t)=>$t->dropColumn(['attachment_type','is_proof','attachment']));
    }
};
