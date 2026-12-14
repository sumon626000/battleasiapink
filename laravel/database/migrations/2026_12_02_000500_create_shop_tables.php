<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->decimal('amount', 20, 2)->default(0);        // BAC coins granted
            $table->string('badge')->nullable();                 // "Popular" | "Best value"
            $table->decimal('price', 20, 2)->default(0);         // fiat price
            $table->decimal('original_price', 20, 2)->nullable();
            $table->unsignedInteger('discount_percent')->default(0);
            $table->string('symbol')->default('BAC');
            $table->json('payment_options')->nullable();         // ["bkash","nagad","crypto"]
            $table->string('image')->default('');
            $table->boolean('is_active')->default(true);
            $table->string('status')->default('available');      // available | soldout
            $table->timestamps();
            $table->index('is_active');
        });

        Schema::create('shop_orders', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('item_id')->nullable()->index();
            $table->decimal('amount', 20, 2)->default(0);
            $table->decimal('price', 20, 2)->default(0);
            $table->string('payment_method')->nullable();
            $table->string('status')->default('pending');        // pending | completed | cancelled
            $table->timestamps();
        });

        Schema::create('shop_coupons', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('code')->unique();
            $table->string('kind')->default('off');              // off | bonus
            $table->decimal('value', 20, 2)->default(0);
            $table->decimal('min_coins', 20, 2)->default(0);
            $table->unsignedInteger('max_uses')->default(0);
            $table->unsignedInteger('used_count')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_items');
        Schema::dropIfExists('shop_orders');
        Schema::dropIfExists('shop_coupons');
    }
};
