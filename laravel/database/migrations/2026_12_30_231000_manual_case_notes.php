<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('agent_manual_orders', function(Blueprint $table){
            $table->string('dispute_reason', 300)->nullable();
            $table->string('resolution_note', 180)->nullable();
        });
    }
    public function down(): void {
        Schema::table('agent_manual_orders', fn(Blueprint $table)=>$table->dropColumn(['dispute_reason','resolution_note']));
    }
};
