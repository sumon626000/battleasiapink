<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('bac_agent_trial_credits', function(Blueprint $t){
            $t->id();
            $t->foreignId('agent_id')->constrained('bac_agents');
            $t->foreignId('order_id')->unique()->constrained('bac_agent_orders');
            $t->unsignedBigInteger('units');
            $t->unsignedBigInteger('reviewer');
            $t->timestamp('created_at');
        });
    }
    public function down(): void { Schema::dropIfExists('bac_agent_trial_credits'); }
};
