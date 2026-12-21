<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('site_settings', 'kyc_method')) {
                $table->string('kyc_method', 20)->nullable();
            }
            if (! Schema::hasColumn('site_settings', 'quickekyc_api_key')) {
                $table->text('quickekyc_api_key')->nullable();
            }
        });

        if (! Schema::hasColumn('site_settings', 'kyc_method')) {
            return;
        }

        $manualOn = Schema::hasColumn('site_settings', 'kyc_manual_enabled');
        DB::table('site_settings')->orderBy('id')->each(function ($row) use ($manualOn) {
            $method = trim((string) ($row->kyc_method ?? ''));
            if (in_array($method, ['quickekyc', 'apisathi', 'manual'], true)) {
                return;
            }

            $next = ($manualOn && (int) ($row->kyc_manual_enabled ?? 0) === 1) ? 'manual' : 'quickekyc';
            DB::table('site_settings')->where('id', $row->id)->update(['kyc_method' => $next]);
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            foreach (['kyc_method', 'quickekyc_api_key'] as $column) {
                if (Schema::hasColumn('site_settings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
