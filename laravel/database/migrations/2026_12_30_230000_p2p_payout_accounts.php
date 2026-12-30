<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bac_agent_markets', function (Blueprint $table) {
            $table->string('payout_methods', 512)->nullable();
        });
        Schema::create('p2p_payout_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->char('country', 2);
            $table->string('method', 40);
            $table->text('details');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->index(['user_id','country']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('p2p_payout_accounts');
        Schema::table('bac_agent_markets', fn (Blueprint $table) => $table->dropColumn('payout_methods'));
    }
};
