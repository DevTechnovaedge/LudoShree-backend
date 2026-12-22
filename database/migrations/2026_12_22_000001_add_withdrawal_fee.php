<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('site_settings', 'withdrawal_fee')) {
                $table->decimal('withdrawal_fee', 12, 2)->default(0);
            }
        });

        Schema::table('transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('transactions', 'txn_fee')) {
                $table->decimal('txn_fee', 12, 2)->nullable();
            }
            if (! Schema::hasColumn('transactions', 'final_amount')) {
                $table->decimal('final_amount', 12, 2)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            if (Schema::hasColumn('site_settings', 'withdrawal_fee')) {
                $table->dropColumn('withdrawal_fee');
            }
        });
    }
};
