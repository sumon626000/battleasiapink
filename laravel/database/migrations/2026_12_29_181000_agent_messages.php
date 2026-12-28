<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('agent_manual_messages',function(Blueprint $t){
            $t->id();
            $t->unsignedBigInteger('order_id')->index();
            $t->unsignedBigInteger('sender_id');
            $t->string('role',10);
            $t->text('body');
            $t->timestamp('created_at');
        });
    }
    public function down(): void { Schema::dropIfExists('agent_manual_messages'); }
};
