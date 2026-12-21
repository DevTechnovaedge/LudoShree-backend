<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('site_settings', 'kyc_enabled')) {
                $table->boolean('kyc_enabled')->default(1);
            }
            if (! Schema::hasColumn('site_settings', 'kyc_show_in_profile')) {
                $table->boolean('kyc_show_in_profile')->default(1);
            }
            if (! Schema::hasColumn('site_settings', 'kyc_required_for_deposit')) {
                $table->boolean('kyc_required_for_deposit')->default(0);
            }
            if (! Schema::hasColumn('site_settings', 'kyc_required_for_withdrawal')) {
                $table->boolean('kyc_required_for_withdrawal')->default(0);
            }
        });

        if (! Schema::hasColumn('users', 'aadhar_kyc_request_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('aadhar_kyc_request_id', 64)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            foreach (['kyc_enabled', 'kyc_show_in_profile', 'kyc_required_for_deposit', 'kyc_required_for_withdrawal'] as $column) {
                if (Schema::hasColumn('site_settings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        if (Schema::hasColumn('users', 'aadhar_kyc_request_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('aadhar_kyc_request_id');
            });
        }
    }
};
