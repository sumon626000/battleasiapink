<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('agent_manual_orders', function (Blueprint $t) {
            $t->string('payout_method',40)->nullable();
            $t->text('payout_snapshot')->nullable();
        });
        Schema::table('bac_agent_orders', fn(Blueprint $t) => $t->string('trial_method',40)->nullable());
    }

    public function down(): void
    {
        Schema::table('bac_agent_orders', fn(Blueprint $t) => $t->dropColumn('trial_method'));
        Schema::table('agent_manual_orders', fn(Blueprint $t) => $t->dropColumn(['payout_method','payout_snapshot']));
    }
};
