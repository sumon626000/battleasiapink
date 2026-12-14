<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kyc_records', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->unique();
            $table->date('date_of_birth')->nullable();
            $table->string('status')->default('pending'); // none|pending|approved|rejected
            $table->unsignedBigInteger('reviewer')->nullable();
            $table->timestamps();
        });

        Schema::create('fraud_holds', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->index();
            $table->string('kind'); // transfer|withdraw|join
            $table->string('status')->default('open'); // open|released
            $table->string('reason')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('disputes', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('match_id')->nullable();
            $table->unsignedBigInteger('conversation_id')->nullable();
            $table->string('status')->default('open'); // open|reviewing|resolved|rejected
            $table->string('subject')->nullable();
            $table->timestamps();
        });

        Schema::create('match_reports', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('match_id')->index();
            $table->unsignedBigInteger('reporter_id')->nullable();
            $table->string('reason')->nullable();
            $table->string('status')->default('open'); // open|reviewing|resolved
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action');
            $table->string('entity_type')->nullable();
            $table->string('entity_id')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kyc_records');
        Schema::dropIfExists('fraud_holds');
        Schema::dropIfExists('disputes');
        Schema::dropIfExists('match_reports');
        Schema::dropIfExists('audit_logs');
    }
};
