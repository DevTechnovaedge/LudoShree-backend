<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin can allow UPI withdrawals, bank withdrawals, or both.
 * Existing sites keep both methods on.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('site_settings')) {
            return;
        }

        Schema::table('site_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('site_settings', 'withdrawal_upi_enabled')) {
                $table->unsignedTinyInteger('withdrawal_upi_enabled')->default(1);
            }
            if (! Schema::hasColumn('site_settings', 'withdrawal_bank_enabled')) {
                $table->unsignedTinyInteger('withdrawal_bank_enabled')->default(1);
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('site_settings')) {
            return;
        }

        Schema::table('site_settings', function (Blueprint $table) {
            foreach (['withdrawal_upi_enabled', 'withdrawal_bank_enabled'] as $column) {
                if (Schema::hasColumn('site_settings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
