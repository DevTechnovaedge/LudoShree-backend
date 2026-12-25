<?php

namespace Tests\Concerns;

use App\Models\Administrator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Minimal admin panel schema for feature tests that sign in as an admin.
 * Runs against the laravel_kyc_test database set up by the test class.
 */
trait BuildsAdminTestDatabase
{
    protected function makeAdmin(): Administrator
    {
        return Administrator::query()->create([
            'name' => 'Pay Admin',
            'role_id' => 1,
            'username' => 'payadmin',
            'email' => 'pay-admin@example.com',
            'mobile' => '9999999999',
            'password' => 'secret',
            'status' => 1,
        ]);
    }

    protected function prepareSchema(): void
    {
        $tables = [
            'users' => function ($table) {
                $table->id();
                $table->string('uid')->nullable();
                $table->string('name')->nullable();
                $table->string('email')->nullable();
                $table->string('mobile')->nullable();
                $table->string('password')->nullable();
                $table->string('profile')->nullable();
                $table->string('fcm_device_token')->nullable();
                $table->string('refer_code')->nullable();
                $table->unsignedBigInteger('refer_by')->nullable();
                $table->decimal('win_wallet_amount', 12, 2)->default(0);
                $table->decimal('game_wallet_amount', 12, 2)->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->unsignedTinyInteger('is_mobile_verified')->default(1);
                $table->unsignedTinyInteger('kyc_status')->default(0);
                $table->unsignedTinyInteger('is_cashier')->default(0);
                $table->timestamps();
            },
            'site_settings' => function ($table) {
                $table->id();
                $table->string('site_name')->nullable();
                $table->text('theme')->nullable();
                $table->text('app_details')->nullable();
                $table->text('socialLinks')->nullable();
                $table->string('logo')->nullable();
                $table->string('fav_icon')->nullable();
                $table->string('apk_file')->nullable();
                $table->unsignedTinyInteger('all_withdrawal_status')->default(1);
                $table->decimal('minimum_withdrawal_limit', 12, 2)->default(100);
                $table->decimal('maximum_withdrawal_limit', 12, 2)->default(100000);
                $table->decimal('withdrawal_fee', 12, 2)->default(0);
                $table->decimal('without_kyc_withdrawal_limit', 12, 2)->default(0);
                $table->string('withdrawal_closed_remark', 300)->nullable();
                $table->unsignedTinyInteger('withdrawal_upi_enabled')->default(1);
                $table->unsignedTinyInteger('withdrawal_bank_enabled')->default(1);
                $table->string('payment_gateway')->nullable();
                $table->text('enabled_payment_gateways')->nullable();
                $table->boolean('preselect_payment_gateway')->default(true);
                $table->text('imbpay_api_token')->nullable();
                $table->string('cashfree_api_key')->nullable();
                $table->string('cashfree_api_secret')->nullable();
                $table->string('rozarpay_api_key')->nullable();
                $table->string('rozarpay_api_secret')->nullable();
                $table->string('upigateway_api_key')->nullable();
                $table->string('upi_id')->nullable();
                $table->string('deposit_scanner_img')->nullable();
                $table->decimal('minimum_deposit_amount', 12, 2)->nullable();
                $table->decimal('maximum_deposit_amount', 12, 2)->nullable();
                $table->timestamps();
            },
            'transactions' => function ($table) {
                $table->id();
                $table->string('txn_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('transfer_type')->nullable();
                $table->decimal('amount', 12, 2)->default(0);
                $table->decimal('total_balance', 12, 2)->nullable();
                $table->string('payment_info')->nullable();
                $table->decimal('txn_fee', 12, 2)->nullable();
                $table->decimal('final_amount', 12, 2)->nullable();
                $table->string('remark')->nullable();
                $table->string('deposit_screenshot')->nullable();
                $table->unsignedTinyInteger('status')->default(0);
                $table->timestamps();
            },
            'wallet' => function ($table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedBigInteger('transaction_id')->nullable();
                $table->string('type')->nullable();
                $table->string('wallet_type')->nullable();
                $table->decimal('amount', 12, 2)->default(0);
                $table->decimal('total_balance', 12, 2)->nullable();
                $table->decimal('win_and_game_total_amount', 12, 2)->nullable();
                $table->string('remark')->nullable();
                $table->unsignedTinyInteger('status')->default(0);
                $table->timestamps();
            },
            'administrators' => function ($table) {
                $table->id();
                $table->string('name')->nullable();
                $table->unsignedBigInteger('role_id')->nullable();
                $table->string('username')->nullable();
                $table->string('email')->nullable();
                $table->string('mobile')->nullable();
                $table->string('password')->nullable();
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamps();
            },
            'roles' => function ($table) {
                $table->id();
                $table->string('name')->nullable();
            },
            'modules' => function ($table) {
                $table->id();
                $table->string('module_name')->nullable();
                $table->string('module_code')->nullable();
                $table->unsignedTinyInteger('status')->default(1);
            },
            'role_rights' => function ($table) {
                $table->id();
                $table->unsignedBigInteger('role_id')->nullable();
                $table->unsignedBigInteger('module_id')->nullable();
                $table->unsignedTinyInteger('rr_create')->default(0);
                $table->unsignedTinyInteger('rr_edit')->default(0);
                $table->unsignedTinyInteger('rr_delete')->default(0);
                $table->unsignedTinyInteger('rr_view')->default(0);
            },
            'game_challenges' => function ($table) {
                $table->id();
                $table->unsignedTinyInteger('status')->nullable();
                $table->string('roomcode')->nullable();
                $table->unsignedBigInteger('challenger_id')->nullable();
                $table->unsignedBigInteger('opponent_id')->nullable();
                $table->unsignedTinyInteger('challenger_status')->nullable();
                $table->unsignedTinyInteger('opponent_status')->nullable();
                $table->softDeletes();
                $table->timestamps();
            },
            'commission_history' => function ($table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedBigInteger('refer_by')->nullable();
                $table->decimal('refer_commission_amount', 12, 2)->default(0);
                $table->timestamps();
            },
        ];

        foreach ($tables as $name => $definition) {
            Schema::dropIfExists($name);
            Schema::create($name, $definition);
        }

        DB::table('site_settings')->insert([
            'id' => 1,
            'site_name' => 'Ludo Shree',
            'payment_gateway' => 'manually',
            'minimum_deposit_amount' => 1,
            'maximum_deposit_amount' => 10000,
        ]);
        DB::table('roles')->insert(['id' => 1, 'name' => 'Super Admin']);
        DB::table('modules')->insert([
            ['id' => 1, 'module_name' => 'Site Settings', 'module_code' => 'site_settings', 'status' => 1],
            ['id' => 2, 'module_name' => 'Transactions', 'module_code' => 'transactions', 'status' => 1],
        ]);
        DB::table('role_rights')->insert([
            ['role_id' => 1, 'module_id' => 1, 'rr_create' => 1, 'rr_edit' => 1, 'rr_delete' => 1, 'rr_view' => 1],
            ['role_id' => 1, 'module_id' => 2, 'rr_create' => 1, 'rr_edit' => 1, 'rr_delete' => 1, 'rr_view' => 1],
        ]);
    }
}
