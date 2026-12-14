<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 06 — Global BAC Coin & Wallet. New tables (currencies, rate snapshots, promo codes + redemptions, wallet holds)
 * and additive columns on the existing wallet tables (rate/fee snapshots, holds, idempotency, demo flags) and channels
 * (country/currency/network/limits/fees/ETA/warnings). Portable MySQL + Postgres. Never touches existing data.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('wallet_currencies')) {
            Schema::create('wallet_currencies', function (Blueprint $t) {
                $t->id();
                $t->string('code', 10)->unique('wallet_currencies_code_uq');
                $t->string('name', 60);
                $t->string('symbol', 10)->default('');
                $t->unsignedTinyInteger('decimals')->default(2);
                $t->boolean('enabled')->default(true);
                $t->json('countries')->nullable();          // ISO2 list; empty = everywhere
                $t->boolean('auto_rate')->default(false);   // allow optional FX auto-refresh for this currency
                $t->integer('sort')->default(0);
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('wallet_rate_snapshots')) {
            Schema::create('wallet_rate_snapshots', function (Blueprint $t) {
                $t->id();
                $t->string('currency_code', 10);
                $t->decimal('bac_per_unit', 20, 8);         // BAC received for 1 unit of the currency
                $t->string('source', 20)->default('manual'); // manual | auto | seed
                $t->timestamp('effective_at');
                $t->unsignedBigInteger('created_by')->nullable();
                $t->string('reason', 255)->nullable();
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->index(['currency_code', 'effective_at'], 'wallet_rates_cur_eff_idx');
            });
        }

        if (! Schema::hasTable('wallet_promo_codes')) {
            Schema::create('wallet_promo_codes', function (Blueprint $t) {
                $t->id();
                $t->string('code', 40)->unique('wallet_promo_code_uq');
                $t->string('kind', 20)->default('bonus_percent'); // bonus_percent | bonus_fixed
                $t->decimal('value', 20, 2)->default(0);
                $t->decimal('min_bac', 20, 2)->default(0);
                $t->decimal('max_bonus_bac', 20, 2)->default(0);  // 0 = no cap
                $t->integer('max_uses')->default(0);              // 0 = unlimited
                $t->integer('per_user_limit')->default(1);        // 0 = unlimited
                $t->integer('used_count')->default(0);
                $t->timestamp('starts_at')->nullable();
                $t->timestamp('ends_at')->nullable();
                $t->boolean('enabled')->default(true);
                $t->string('note', 255)->nullable();
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('wallet_promo_redemptions')) {
            Schema::create('wallet_promo_redemptions', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('promo_code_id');
                $t->unsignedBigInteger('user_id');
                $t->unsignedBigInteger('deposit_id');
                $t->decimal('bonus_bac', 20, 2)->default(0);
                $t->string('status', 20)->default('reserved'); // reserved | consumed | released
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->unique(['promo_code_id', 'deposit_id'], 'wallet_promo_red_dep_uq');
                $t->index(['promo_code_id', 'user_id'], 'wallet_promo_red_user_idx');
            });
        }

        if (! Schema::hasTable('wallet_holds')) {
            Schema::create('wallet_holds', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('user_id');
                $t->string('subject_type', 20);              // withdrawal | transfer
                $t->unsignedBigInteger('subject_id');
                $t->decimal('amount', 20, 2)->default(0);
                $t->json('reasons')->nullable();             // [{rule, detail}]
                $t->string('status', 20)->default('on_hold'); // on_hold | released | rejected | cancelled
                $t->unsignedBigInteger('reviewed_by')->nullable();
                $t->timestamp('reviewed_at')->nullable();
                $t->string('review_note', 500)->nullable();
                $t->boolean('is_demo')->default(false);
                $t->timestamps();
                $t->unique(['subject_type', 'subject_id'], 'wallet_holds_subject_uq');
                $t->index(['status', 'created_at'], 'wallet_holds_status_idx');
                $t->index('user_id', 'wallet_holds_user_idx');
            });
        }

        Schema::table('payment_channels', function (Blueprint $t) {
            $add = fn (string $c) => ! Schema::hasColumn('payment_channels', $c);
            if ($add('code')) {
                $t->string('code', 40)->nullable();
            }
            if ($add('kind')) {
                $t->string('kind', 20)->default('mobile'); // mobile | crypto | bank | card | other
            }
            if ($add('direction')) {
                $t->string('direction', 10)->default('both'); // deposit | withdraw | both
            }
            if ($add('countries')) {
                $t->json('countries')->nullable();
            }
            if ($add('currency_code')) {
                $t->string('currency_code', 10)->nullable();
            }
            if ($add('network')) {
                $t->string('network', 30)->nullable();
            }
            if ($add('min_bac')) {
                $t->decimal('min_bac', 20, 2)->default(0);
            }
            if ($add('max_bac')) {
                $t->decimal('max_bac', 20, 2)->default(0); // 0 = no channel cap
            }
            if ($add('fee_fixed_bac')) {
                $t->decimal('fee_fixed_bac', 20, 2)->default(0);
            }
            if ($add('fee_percent')) {
                $t->decimal('fee_percent', 8, 3)->default(0);
            }
            if ($add('est_confirm_minutes')) {
                $t->integer('est_confirm_minutes')->default(0);
            }
            if ($add('warning_text')) {
                $t->text('warning_text')->nullable();
            }
            if ($add('instructions')) {
                $t->text('instructions')->nullable();
            }
            if ($add('sort')) {
                $t->integer('sort')->default(0);
            }
            if ($add('is_demo')) {
                $t->boolean('is_demo')->default(false);
            }
        });

        Schema::table('shop_items', function (Blueprint $t) {
            $add = fn (string $c) => ! Schema::hasColumn('shop_items', $c);
            if ($add('title')) {
                $t->string('title', 80)->nullable();
            }
            if ($add('bonus_bac')) {
                $t->decimal('bonus_bac', 20, 2)->default(0);
            }
            if ($add('active_from')) {
                $t->timestamp('active_from')->nullable();
            }
            if ($add('active_until')) {
                $t->timestamp('active_until')->nullable();
            }
            if ($add('per_user_limit')) {
                $t->integer('per_user_limit')->default(0); // 0 = unlimited
            }
            if ($add('sort_order')) {
                $t->integer('sort_order')->default(0);
            }
            if ($add('is_demo')) {
                $t->boolean('is_demo')->default(false);
            }
        });

        Schema::table('deposit_histories', function (Blueprint $t) {
            $add = fn (string $c) => ! Schema::hasColumn('deposit_histories', $c);
            if ($add('channel_id')) {
                $t->unsignedBigInteger('channel_id')->nullable();
            }
            if ($add('fee_bac')) {
                $t->decimal('fee_bac', 20, 2)->default(0);
            }
            if ($add('rate_snapshot')) {
                $t->json('rate_snapshot')->nullable();
            }
            if ($add('fee_snapshot')) {
                $t->json('fee_snapshot')->nullable();
            }
            if ($add('promo_code_id')) {
                $t->unsignedBigInteger('promo_code_id')->nullable();
            }
            if ($add('client_meta')) {
                $t->json('client_meta')->nullable();
            }
            if ($add('is_demo')) {
                $t->boolean('is_demo')->default(false);
            }
        });

        Schema::table('withdrawal_histories', function (Blueprint $t) {
            $add = fn (string $c) => ! Schema::hasColumn('withdrawal_histories', $c);
            if ($add('channel_id')) {
                $t->unsignedBigInteger('channel_id')->nullable();
            }
            if ($add('fee_bac')) {
                $t->decimal('fee_bac', 20, 2)->default(0);
            }
            if ($add('net_bac')) {
                $t->decimal('net_bac', 20, 2)->nullable();
            }
            if ($add('rate_snapshot')) {
                $t->json('rate_snapshot')->nullable();
            }
            if ($add('fee_snapshot')) {
                $t->json('fee_snapshot')->nullable();
            }
            if ($add('hold_id')) {
                $t->unsignedBigInteger('hold_id')->nullable();
            }
            if ($add('is_demo')) {
                $t->boolean('is_demo')->default(false);
            }
        });

        Schema::table('user_transfer_histories', function (Blueprint $t) {
            $add = fn (string $c) => ! Schema::hasColumn('user_transfer_histories', $c);
            if ($add('idempotency_key')) {
                $t->string('idempotency_key', 120)->nullable()->unique('user_transfer_idem_uq');
            }
            if ($add('hold_id')) {
                $t->unsignedBigInteger('hold_id')->nullable();
            }
            if ($add('is_demo')) {
                $t->boolean('is_demo')->default(false);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_holds');
        Schema::dropIfExists('wallet_promo_redemptions');
        Schema::dropIfExists('wallet_promo_codes');
        Schema::dropIfExists('wallet_rate_snapshots');
        Schema::dropIfExists('wallet_currencies');
        $drop = function (string $table, array $cols) {
            $have = array_values(array_filter($cols, fn ($c) => Schema::hasColumn($table, $c)));
            if ($have) {
                Schema::table($table, function (Blueprint $t) use ($have, $table) {
                    if ($table === 'user_transfer_histories' && in_array('idempotency_key', $have, true)) {
                        $t->dropUnique('user_transfer_idem_uq');
                    }
                    $t->dropColumn($have);
                });
            }
        };
        $drop('payment_channels', ['code', 'kind', 'direction', 'countries', 'currency_code', 'network', 'min_bac', 'max_bac', 'fee_fixed_bac', 'fee_percent', 'est_confirm_minutes', 'warning_text', 'instructions', 'sort', 'is_demo']);
        $drop('shop_items', ['title', 'bonus_bac', 'active_from', 'active_until', 'per_user_limit', 'sort_order', 'is_demo']);
        $drop('deposit_histories', ['channel_id', 'fee_bac', 'rate_snapshot', 'fee_snapshot', 'promo_code_id', 'client_meta', 'is_demo']);
        $drop('withdrawal_histories', ['channel_id', 'fee_bac', 'net_bac', 'rate_snapshot', 'fee_snapshot', 'hold_id', 'is_demo']);
        $drop('user_transfer_histories', ['idempotency_key', 'hold_id', 'is_demo']);
    }
};
