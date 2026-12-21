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
            if (! Schema::hasColumn('site_settings', 'enabled_payment_gateways')) {
                $table->text('enabled_payment_gateways')->nullable();
            }
            if (! Schema::hasColumn('site_settings', 'imbpay_api_token')) {
                $table->text('imbpay_api_token')->nullable();
            }
        });

        if (Schema::hasColumn('site_settings', 'enabled_payment_gateways')) {
            DB::table('site_settings')->orderBy('id')->each(function ($row) {
                $saved = trim((string) ($row->enabled_payment_gateways ?? ''));
                if ($saved !== '') {
                    return;
                }

                $current = strtolower(trim((string) ($row->payment_gateway ?? '')));
                if ($current === '') {
                    $current = 'manually';
                }

                DB::table('site_settings')->where('id', $row->id)->update([
                    'enabled_payment_gateways' => json_encode([$current]),
                ]);
            });
        }

        if (! Schema::hasTable('gateway_payments')) {
            Schema::create('gateway_payments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('transaction_id')->nullable()->index();
                $table->string('provider', 40)->nullable();
                $table->string('client_txn_id', 80)->nullable()->index();
                $table->string('gateway_order_id', 120)->nullable()->index();
                $table->decimal('amount', 12, 2)->nullable();
                $table->string('currency', 8)->default('INR');
                $table->string('status', 20)->nullable();
                $table->string('gateway_raw_status', 40)->nullable();
                $table->string('utr', 64)->nullable();
                $table->text('last_payload_excerpt')->nullable();
                $table->timestamp('webhook_received_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            foreach (['enabled_payment_gateways', 'imbpay_api_token'] as $column) {
                if (Schema::hasColumn('site_settings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
