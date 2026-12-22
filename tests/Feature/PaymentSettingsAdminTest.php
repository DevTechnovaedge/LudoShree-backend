<?php

namespace Tests\Feature;

use App\Models\Administrator;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PaymentSettingsAdminTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.api_key' => 'pay-admin-test-key',
            'database.connections.mysql.database' => 'laravel_kyc_test',
        ]);
        DB::purge('mysql');
        DB::reconnect('mysql');

        $this->prepareSchema();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        config(['database.connections.mysql.database' => env('DB_DATABASE', 'laravel')]);
        DB::purge('mysql');
        Cache::flush();

        parent::tearDown();
    }

    public function test_admin_can_turn_on_several_gateways_and_the_app_lists_all_of_them(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->post('/admin/payment-settings', [
                'enabled_gateways' => ['imbpay', 'upigateway', 'manually'],
                'default_gateway' => 'upigateway',
                'imbpay_api_token' => 'imb_token_1234567890',
                'upigateway_api_key' => 'upi-key-123',
            ])
            ->assertRedirect('/admin/payment-settings')
            ->assertSessionHasNoErrors();

        Cache::flush();
        $setting = SiteSetting::first();
        $this->assertSame('upigateway', $setting->payment_gateway);
        $this->assertSame(['imbpay', 'upigateway', 'manually'], $setting->enabled_payment_gateways);

        $this->actingAs($admin, 'admin')
            ->get('/admin/payment-settings')
            ->assertOk()
            ->assertSee('Users choose from')
            ->assertSee('IMB Pay')
            ->assertSee('UPI Gateway')
            ->assertSee('Manual UPI')
            ->assertDontSee('imb_token_1234567890')
            ->assertDontSee('upi-key-123');

        $user = User::query()->create([
            'name' => 'Payer',
            'mobile' => '9876543210',
            'status' => 1,
        ]);
        $this->actingAs($user, 'api')
            ->getJson('/api/wallet-history', ['Api-Key' => 'pay-admin-test-key'])
            ->assertOk()
            ->assertJsonPath('payment_gateway', 'upigateway')
            ->assertJsonCount(3, 'payment_gateways')
            ->assertJsonPath('payment_gateways.0.id', 'imbpay')
            ->assertJsonPath('payment_gateways.1.id', 'upigateway')
            ->assertJsonPath('payment_gateways.2.id', 'manually');
    }

    public function test_a_gateway_without_its_key_cannot_be_turned_on(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->post('/admin/payment-settings', [
                'enabled_gateways' => ['manually', 'cashfree'],
                'default_gateway' => 'manually',
            ])
            ->assertSessionHasErrors('enabled_gateways');

        Cache::flush();
        $this->assertNull(SiteSetting::first()->enabled_payment_gateways);
    }

    private function makeAdmin(): Administrator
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

    private function prepareSchema(): void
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
                $table->string('payment_gateway')->nullable();
                $table->text('enabled_payment_gateways')->nullable();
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
        DB::table('modules')->insert(['id' => 1, 'module_name' => 'Site Settings', 'module_code' => 'site_settings', 'status' => 1]);
        DB::table('role_rights')->insert([
            'role_id' => 1, 'module_id' => 1, 'rr_create' => 1, 'rr_edit' => 1, 'rr_delete' => 1, 'rr_view' => 1,
        ]);
    }
}
