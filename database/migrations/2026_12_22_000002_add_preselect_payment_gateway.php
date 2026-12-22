<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether the app pre-selects the default payment method in Add Coins.
 * Default on, which is how the app behaved before this setting existed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('site_settings') && ! Schema::hasColumn('site_settings', 'preselect_payment_gateway')) {
            Schema::table('site_settings', function (Blueprint $table) {
                $table->boolean('preselect_payment_gateway')->default(true);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('site_settings') && Schema::hasColumn('site_settings', 'preselect_payment_gateway')) {
            Schema::table('site_settings', function (Blueprint $table) {
                $table->dropColumn('preselect_payment_gateway');
            });
        }
    }
};
