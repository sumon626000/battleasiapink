<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::table('bac_agents',function(Blueprint $t){
   foreach(['p2p_enabled','can_buy','can_sell','available','holiday'] as $key)$t->boolean($key)->default(false);
   $t->string('public_bio',180)->nullable();
   $t->string('work_zone',64)->default('UTC');
   $t->char('opens',5)->default('00:00');
   $t->char('closes',5)->default('00:00');
   $t->unsignedInteger('order_cap')->default(100);
   $t->unsignedInteger('deposit_required')->default(0);
   $t->unsignedInteger('deposit_verified')->default(0);
   $t->string('deposit_reference',80)->nullable();
  });
 }
 public function down():void {
  Schema::table('bac_agents',fn(Blueprint $t)=>$t->dropColumn(['p2p_enabled','can_buy','can_sell','available','holiday','public_bio','work_zone','opens','closes','order_cap','deposit_required','deposit_verified','deposit_reference']));
 }
};