<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('withdrawal_histories', function (Blueprint $table) {
            if (! Schema::hasColumn('withdrawal_histories', 'rejection_reason')) {
                $table->string('rejection_reason')->nullable()->after('status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('withdrawal_histories', function (Blueprint $table) {
            $table->dropColumn('rejection_reason');
        });
    }
};
