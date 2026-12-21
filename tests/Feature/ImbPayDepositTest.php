<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ImbPayDepositTest extends TestCase
{
    private string $originalDatabase;

    /** @var array<string, mixed>|null */
    private ?array $statusBody = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDatabase = (string) config('database.connections.mysql.database');
        $this->prepareDatabase();
        config(['app.api_key' => 'pay-test-key']);
        Cache::flush();
        $this->installHttpFake();
    }

    protected function tearDown(): void
    {
        config(['database.connections.mysql.database' => $this->originalDatabase]);
        DB::purge('mysql');
        DB::reconnect('mysql');
        Cache::flush();

        parent::tearDown();
    }

    public function test_old_app_deposit_uses_the_default_imb_gateway_and_does_not_credit_yet(): void
    {
        $this->fakeCreate();
        $user = $this->user();

        $response = $this->actingAs($user, 'api')->postJson('/api/deposit-request', [
            'amount' => 100,
        ], ['Api-Key' => 'pay-test-key']);

        $response->assertOk()->assertJson(['status' => true]);
        $this->assertNotEmpty($response->json('redirect_url'));
        $this->assertSame(0, (int) DB::table('transactions')->value('status'));
        $this->assertEquals(0, (float) DB::table('users')->where('id', $user->id)->value('game_wallet_amount'));
    }

    public function test_webhook_does_not_credit_until_status_api_confirms_payment(): void
    {
        $this->fakeCreate();
        $this->statusBody = [
            'status' => 'PENDING',
            'result' => [
                'txnStatus' => 'CREATED',
                'amount' => 100,
            ],
        ];

        $user = $this->user();
        $txnId = $this->startDeposit($user);

        Http::fake([
            'https://api.imbpay.in/v2/check-order-status' => Http::response([
                'status' => 'PENDING',
                'result' => [
                    'txnStatus' => 'CREATED',
                    'orderId' => $txnId,
                    'amount' => 100,
                ],
            ], 200),
        ]);

        $this->post('/imbpay/webhook', [
            'status' => 'SUCCESS',
            'order_id' => $txnId,
            'result' => [
                'txnStatus' => 'COMPLETED',
                'orderId' => $txnId,
                'amount' => 100,
                'utr' => '423776207603',
            ],
        ])->assertOk();

        $this->assertSame(0, (int) DB::table('transactions')->where('txn_id', $txnId)->value('status'));
        $this->assertEquals(0, (float) DB::table('users')->where('id', $user->id)->value('game_wallet_amount'));
    }

    public function test_confirmed_payment_credits_the_wallet_only_once(): void
    {
        $this->fakeCreate();
        $user = $this->user();
        $txnId = $this->startDeposit($user);

        $this->fakeStatus($this->paidBody($txnId, 100));

        $this->post('/imbpay/webhook', [
            'status' => 'SUCCESS',
            'order_id' => $txnId,
        ])->assertOk();

        $this->post('/imbpay/webhook', [
            'status' => 'SUCCESS',
            'order_id' => $txnId,
        ])->assertOk();

        $this->assertSame(1, (int) DB::table('transactions')->where('txn_id', $txnId)->value('status'));
        $this->assertEquals(100, (float) DB::table('users')->where('id', $user->id)->value('game_wallet_amount'));
        $this->assertSame(1, (int) DB::table('wallet')->where('transaction_id', DB::table('transactions')->where('txn_id', $txnId)->value('id'))->value('status'));
    }

    public function test_amount_mismatch_does_not_credit(): void
    {
        $this->fakeCreate();
        $user = $this->user();
        $txnId = $this->startDeposit($user);

        $this->fakeStatus($this->paidBody($txnId, 40));

        $this->actingAs($user, 'api')->postJson('/api/transaction-status', [
            'txn_id' => $txnId,
        ], ['Api-Key' => 'pay-test-key'])->assertOk();

        $this->assertSame(0, (int) DB::table('transactions')->where('txn_id', $txnId)->value('status'));
        $this->assertEquals(0, (float) DB::table('users')->where('id', $user->id)->value('game_wallet_amount'));
    }

    public function test_failed_payment_marks_the_deposit_failed_without_crediting(): void
    {
        $this->fakeCreate();
        $user = $this->user();
        $txnId = $this->startDeposit($user);

        $this->fakeStatus([
            'status' => 'FAILD',
            'result' => [
                'txnStatus' => 'FAILED',
                'status' => 'FAILD',
                'orderId' => $txnId,
                'amount' => 100,
            ],
        ]);

        $status = $this->actingAs($user, 'api')->postJson('/api/transaction-status', [
            'txn_id' => $txnId,
        ], ['Api-Key' => 'pay-test-key']);

        $status->assertOk()->assertJsonPath('data.status', 2);
        $this->assertEquals(0, (float) DB::table('users')->where('id', $user->id)->value('game_wallet_amount'));
    }

    public function test_disabled_gateway_choice_is_rejected_before_an_order_is_created(): void
    {
        Http::fake();
        $user = $this->user();

        $response = $this->actingAs($user, 'api')->postJson('/api/deposit-request', [
            'amount' => 100,
            'payment_gateway' => 'cashfree',
        ], ['Api-Key' => 'pay-test-key']);

        $response->assertOk()->assertJson(['status' => false]);
        $this->assertSame(0, DB::table('transactions')->count());
        Http::assertNothingSent();
    }

    public function test_wallet_history_keeps_the_default_gateway_and_lists_enabled_methods(): void
    {
        DB::table('site_settings')->update([
            'payment_gateway' => 'imbpay',
            'enabled_payment_gateways' => json_encode(['manually', 'imbpay']),
        ]);
        Cache::flush();

        $user = $this->user();
        $response = $this->actingAs($user, 'api')->getJson('/api/wallet-history', [
            'Api-Key' => 'pay-test-key',
        ]);

        $response->assertOk()
            ->assertJsonPath('payment_gateway', 'imbpay')
            ->assertJsonPath('payment_gateways.0.id', 'manually')
            ->assertJsonPath('payment_gateways.1.id', 'imbpay');
    }

    public function test_failed_order_create_does_not_credit(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'https://api.imbpay.in/v2/create-order' => Http::response([
                'status' => 'false',
                'message' => 'Order_id Already Exist',
            ], 200),
        ]);

        $user = $this->user();
        $response = $this->actingAs($user, 'api')->postJson('/api/deposit-request', [
            'amount' => 50,
        ], ['Api-Key' => 'pay-test-key']);

        $response->assertOk()->assertJson(['status' => false]);
        $this->assertSame(2, (int) DB::table('transactions')->value('status'));
        $this->assertEquals(0, (float) DB::table('users')->where('id', $user->id)->value('game_wallet_amount'));
    }

    private function startDeposit(User $user): string
    {
        $response = $this->actingAs($user, 'api')->postJson('/api/deposit-request', [
            'amount' => 100,
        ], ['Api-Key' => 'pay-test-key']);

        $response->assertOk()->assertJson(['status' => true]);

        return (string) $response->json('txn_id');
    }

    private function fakeCreate(): void
    {
        $this->statusBody = null;
    }

    /**
     * @param  array<string, mixed>  $statusBody
     */
    private function fakeStatus(array $statusBody): void
    {
        $this->statusBody = $statusBody;
    }

    private function installHttpFake(): void
    {
        Http::fake(function ($request) {
            if (str_contains($request->url(), 'check-order-status')) {
                return Http::response($this->statusBody ?? ['status' => 'ERROR', 'message' => 'status not stubbed'], 200);
            }

            return $this->createResponse($request);
        });
    }

    private function createResponse($request)
    {
        // Live IMB ignores JSON bodies on create-order and answers this way.
        if (! $request->isForm() && ! $request->isMultipart()) {
            return Http::response(['status' => false, 'message' => 'Please Enter Amount Data'], 200);
        }

        $orderId = (string) ($request['order_id'] ?? '');

        return Http::response([
            'status' => true,
            'message' => 'Order Created Successfully',
            'result' => [
                'orderId' => $orderId,
                'payment_url' => 'https://ekqr.live/pay-test',
            ],
        ], 200);
    }

    /**
     * @return array<string, mixed>
     */
    private function paidBody(string $txnId, float $amount): array
    {
        return [
            'status' => 'COMPLETED',
            'message' => 'Transaction Successfully',
            'result' => [
                'txnStatus' => 'COMPLETED',
                'status' => 'SUCCESS',
                'orderId' => $txnId,
                'amount' => $amount,
                'utr' => '423776207603',
            ],
        ];
    }

    private function user(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Pay User',
            'email' => 'pay'.uniqid().'@example.com',
            'password' => 'secret',
            'mobile' => '9876543210',
            'status' => 1,
            'is_mobile_verified' => 1,
            'game_wallet_amount' => 0,
            'win_wallet_amount' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return User::withoutGlobalScopes()->findOrFail($id);
    }

    private function prepareDatabase(): void
    {
        $database = 'laravel_pay_test';
        DB::statement('CREATE DATABASE IF NOT EXISTS `'.$database.'`');
        config(['database.connections.mysql.database' => $database]);
        DB::purge('mysql');
        DB::reconnect('mysql');

        Schema::dropIfExists('gateway_payments');
        Schema::dropIfExists('wallet');
        Schema::dropIfExists('transactions');
        Schema::dropIfExists('commission_history');
        Schema::dropIfExists('commission_histories');
        Schema::dropIfExists('administrators');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('game_challenges');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('site_settings');
        Schema::dropIfExists('users');

        Schema::create('users', function ($table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('mobile')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->unsignedTinyInteger('is_mobile_verified')->default(1);
            $table->string('uid')->nullable();
            $table->string('refer_code')->nullable();
            $table->string('profile')->nullable();
            $table->unsignedTinyInteger('kyc_status')->default(0);
            $table->unsignedTinyInteger('is_cashier')->default(0);
            $table->unsignedBigInteger('refer_by')->nullable();
            $table->decimal('game_wallet_amount', 12, 2)->default(0);
            $table->decimal('win_wallet_amount', 12, 2)->default(0);
            $table->string('fcm_device_token')->nullable();
            $table->timestamps();
        });

        Schema::create('site_settings', function ($table) {
            $table->id();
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
        });

        Schema::create('transactions', function ($table) {
            $table->id();
            $table->string('txn_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('transfer_type')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->decimal('total_balance', 12, 2)->nullable();
            $table->string('payment_info')->nullable();
            $table->string('deposit_screenshot')->nullable();
            $table->unsignedTinyInteger('status')->default(0);
            $table->timestamps();
        });

        Schema::create('wallet', function ($table) {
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
        });

        Schema::create('gateway_payments', function ($table) {
            $table->id();
            $table->unsignedBigInteger('transaction_id')->nullable();
            $table->string('provider')->nullable();
            $table->string('client_txn_id')->nullable();
            $table->string('gateway_order_id')->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->string('currency')->nullable();
            $table->string('status')->nullable();
            $table->string('gateway_raw_status')->nullable();
            $table->string('utr')->nullable();
            $table->text('last_payload_excerpt')->nullable();
            $table->timestamp('webhook_received_at')->nullable();
            $table->timestamps();
        });

        Schema::create('game_challenges', function ($table) {
            $table->id();
            $table->unsignedBigInteger('challenger_id')->nullable();
            $table->unsignedBigInteger('opponent_id')->nullable();
            $table->unsignedBigInteger('winner_id')->nullable();
            $table->unsignedTinyInteger('status')->default(0);
            $table->unsignedTinyInteger('challenger_status')->nullable();
            $table->unsignedTinyInteger('opponent_status')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('commission_history', function ($table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('refer_by')->nullable();
            $table->decimal('refer_commission_amount', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('administrators', function ($table) {
            $table->id();
            $table->string('mobile')->nullable();
            $table->unsignedBigInteger('role_id')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('roles', function ($table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function ($table) {
            $table->id();
            $table->string('user_ids')->nullable();
            $table->string('title')->nullable();
            $table->text('content')->nullable();
            $table->string('notification_type')->nullable();
            $table->timestamps();
        });

        DB::table('site_settings')->insert([
            'payment_gateway' => 'imbpay',
            'enabled_payment_gateways' => json_encode(['imbpay']),
            'imbpay_api_token' => 'testtokenimbpay123456',
            'minimum_deposit_amount' => 1,
            'maximum_deposit_amount' => 100000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
