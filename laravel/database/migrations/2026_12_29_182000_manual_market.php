<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('bac_agent_markets',fn(Blueprint $t)=>$t->boolean('manual_trading')->default(false));
    }
    public function down(): void {
        Schema::table('bac_agent_markets',fn(Blueprint $t)=>$t->dropColumn('manual_trading'));
    }
};
