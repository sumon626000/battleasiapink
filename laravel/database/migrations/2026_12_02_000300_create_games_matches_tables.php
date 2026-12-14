<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('games', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('package_name')->default('');
            $table->string('image')->default('');
            $table->string('logo')->default('');
            $table->boolean('can_create_challenge')->default(true);
            $table->string('status')->default('active');
            $table->boolean('coming_soon')->default(false);
            $table->string('id_prefix')->default('');
            $table->text('rules')->nullable();
            $table->timestamps();
        });

        Schema::create('matches', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('game_id');
            $table->string('game_mode')->default('classic'); // classic | tdm
            $table->string('room_id')->default('');
            $table->string('password')->default('');
            $table->string('match_name')->default('');
            $table->string('match_url')->default('');
            $table->timestamp('match_schedule')->nullable();
            $table->string('kill_rate_type')->default('automatic'); // automatic | manual
            $table->decimal('entry_fee', 20, 2)->default(0);
            $table->unsignedInteger('total_player')->default(0);
            $table->string('team_type')->default('solo');
            $table->decimal('per_kill', 20, 2)->default(0);
            $table->string('match_type')->default('free'); // free | paid
            $table->string('map')->default('');
            $table->string('banner')->default('');
            $table->string('prize_description')->default('');
            $table->string('match_sponsor')->default('');
            $table->text('match_description')->nullable();
            $table->text('match_private_description')->nullable();
            $table->text('result_description')->nullable();
            $table->json('result_screenshots')->nullable();
            $table->boolean('premium_only')->default(false);
            $table->decimal('platform_fee_percent', 8, 2)->default(5);
            $table->string('status')->default('active'); // active | deactive | start | complete | cancel
            $table->json('results')->nullable();
            $table->boolean('winnings_distributed')->default(false);
            $table->boolean('entries_refunded')->default(false);
            $table->timestamps();

            $table->index('game_id');
            $table->index('status');
        });

        Schema::create('match_participants', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('match_id');
            $table->unsignedBigInteger('user_id');
            $table->string('username')->default('');
            $table->string('email')->nullable();
            $table->string('avatar')->default('');
            $table->string('pubg_id')->default('');
            $table->decimal('entry_fee', 20, 2)->default(0);
            $table->integer('placement')->nullable();
            $table->integer('kills')->default(0);
            $table->integer('points')->default(0);
            $table->boolean('ready')->default(false);
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();

            $table->unique(['match_id', 'user_id']);
            $table->index('match_id');
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_participants');
        Schema::dropIfExists('matches');
        Schema::dropIfExists('games');
    }
};
