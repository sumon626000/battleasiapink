<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('debit_account');
            $table->string('credit_account');
            $table->decimal('amount', 20, 2);
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('ref_type')->nullable();
            $table->string('ref_id')->nullable();
            $table->string('idempotency_key')->nullable()->unique();
            $table->unsignedBigInteger('reversal_of')->nullable();
            $table->timestamps();
            $table->index(['ref_type', 'ref_id']);
        });

        Schema::create('balance_histories', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->index();
            $table->decimal('amount', 20, 2);
            $table->string('type'); // deposit | withdraw | transfer_in | transfer_out | match | premium | refund
            $table->decimal('balance_before', 20, 2)->default(0);
            $table->decimal('balance_after', 20, 2)->default(0);
            $table->unsignedBigInteger('performed_by')->nullable();
            $table->json('detail')->nullable();
            $table->timestamps();
        });

        Schema::create('deposit_histories', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->index();
            $table->string('transaction_id')->unique();
            $table->decimal('coin_amount', 20, 2)->default(0);
            $table->string('payment_currency')->nullable();
            $table->decimal('payment_amount', 20, 2)->nullable();
            $table->string('from_address')->nullable();
            $table->string('payment_channel')->nullable();
            $table->string('to_wallet_address')->nullable();
            $table->string('status')->default('pending'); // pending | completed | rejected
            $table->timestamp('processed_at')->nullable();
            $table->unsignedBigInteger('processed_by')->nullable();
            $table->string('rejection_reason')->nullable();
            $table->string('coupon_code')->nullable();
            $table->string('coupon_kind')->nullable();
            $table->decimal('coupon_value', 20, 2)->nullable();
            $table->decimal('bonus_coins', 20, 2)->default(0);
            $table->unsignedBigInteger('shop_item_id')->nullable();
            $table->string('idempotency_key')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('withdrawal_histories', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->index();
            $table->decimal('coin_amount', 20, 2);
            $table->string('wallet_type');
            $table->string('wallet_address');
            $table->string('currency_type')->nullable();
            $table->decimal('currency_amount', 20, 2)->nullable();
            $table->string('status')->default('pending'); // pending | processing | completed | rejected
            $table->timestamp('processed_at')->nullable();
            $table->unsignedBigInteger('processed_by')->nullable();
            $table->string('transaction_hash')->nullable();
            $table->string('idempotency_key')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('payment_channels', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('channel_name');
            $table->string('description')->nullable();
            $table->string('icon')->nullable();
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('business_wallets', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('channel_id')->nullable();
            $table->string('wallet_address');
            $table->string('currency_type')->nullable();
            $table->boolean('enabled')->default(true);
            $table->string('qr_code')->nullable();
            $table->timestamps();
        });

        Schema::create('coin_rates', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('region');
            $table->string('currency');
            $table->decimal('rate', 20, 4)->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['region', 'currency']);
        });

        Schema::create('user_transfer_histories', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('sender_id')->index();
            $table->unsignedBigInteger('recipient_id')->index();
            $table->decimal('amount', 20, 2);
            $table->decimal('fee_amount', 20, 2)->default(0);
            $table->decimal('fee_percent', 20, 2)->default(0);
            $table->decimal('total_debited', 20, 2);
            $table->string('note')->nullable();
            $table->string('status')->default('completed');
            $table->timestamps();
        });

        Schema::create('referral_histories', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('referrer_id')->index();
            $table->unsignedBigInteger('referred_user_id')->index();
            $table->decimal('deposit_amount', 20, 2)->default(0);
            $table->decimal('commission_rate', 20, 2)->default(10);
            $table->decimal('commission_amount', 20, 2)->default(0);
            $table->string('deposit_source')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'referral_histories', 'user_transfer_histories', 'coin_rates', 'business_wallets',
            'payment_channels', 'withdrawal_histories', 'deposit_histories', 'balance_histories', 'ledger_entries',
        ] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
