<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('agent_identity_reviews',function(Blueprint $t){
            $t->id();
            $t->unsignedBigInteger('agent_id')->unique();
            $t->string('country',2);
            $t->date('dob');
            $t->string('kind',20);
            $t->string('status',16);
            $t->uuid('revision');
            $t->longText('document')->nullable();
            $t->unsignedBigInteger('reviewer')->nullable();
            $t->timestamps();
        });
        Schema::create('agent_manual_orders',function(Blueprint $t){
            $t->id();
            $t->uuid('request_id')->unique();
            $t->unsignedBigInteger('agent_id')->index();
            $t->unsignedBigInteger('customer_id')->index();
            $t->unsignedBigInteger('seller_id');
            $t->unsignedBigInteger('buyer_id');
            $t->string('side',4);
            $t->unsignedInteger('amount');
            $t->string('currency',8);
            $t->decimal('price',18,2);
            $t->decimal('commission',14,2);
            $t->string('status',16)->index();
            $t->string('payment_hash',64)->nullable()->unique();
            $t->text('payment_ref')->nullable();
            $t->unsignedBigInteger('reviewer')->nullable();
            $t->timestamp('settled_at')->nullable();
            $t->timestamp('expires_at');
            $t->timestamps();
        });
    }
    public function down(): void {
        if (DB::table('agent_manual_orders')->exists()) throw new RuntimeException('Retain wallet history.');
        Schema::dropIfExists('agent_manual_orders');
        Schema::dropIfExists('agent_identity_reviews');
    }
};
