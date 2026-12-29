<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('bac_agent_preferences', function(Blueprint $t){
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('agent_id');
            $t->primary(['customer_id','agent_id']);
            foreach (['favorite','blocked','watch'] as $flag) $t->boolean($flag)->default(false);
        });
    }
    public function down(): void { Schema::dropIfExists('bac_agent_preferences'); }
};
