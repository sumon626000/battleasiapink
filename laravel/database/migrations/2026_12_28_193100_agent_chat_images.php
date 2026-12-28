<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('bac_agent_messages',fn(Blueprint $t)=>$t->mediumText('image')->nullable());
    }
    public function down(): void {
        Schema::table('bac_agent_messages',fn(Blueprint $t)=>$t->dropColumn('image'));
    }
};
