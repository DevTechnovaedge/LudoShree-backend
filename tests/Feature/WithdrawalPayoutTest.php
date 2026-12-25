<?php

namespace Tests\Feature;

use App\Models\GameChallenge\Transaction;
use App\Models\User;
use App\Services\WithdrawalDestination;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WithdrawalPayoutTest extends TestCase
{
    private string $originalDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDatabase = (string) config('database.connections.mysql.database');
        $this->prepareDatabase();
        config(['app.api_key' => 'withdraw-test-key']);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        config(['database.connections.mysql.database' => $this->originalDatabase]);
        DB::purge('mysql');
        DB::reconnect('mysql');
        Cache::flush();

        parent::tearDown();
    }

    public function test_user_can_save_a_upi_id(): void
    {
        $user = $this->user();

        $this->save($user, ['type' => 'upi', 'upi_id' => 'ravi@okhdfcbank'])
            ->assertOk()->assertJson(['status' => true]);

        $this->assertSame('ravi@okhdfcbank', DB::table('financial_details')->where('user_id', $user->id)->value('upi_id'));

        $this->actingAs($user, 'api')->getJson('/api/financial/list', ['Api-Key' => 'withdraw-test-key'])
            ->assertOk()
            ->assertJsonPath('upi.upi_id', 'ravi@okhdfcbank');
    }

    public function test_invalid_upi_id_is_rejected(): void
    {
        $user = $this->user();

        $this->save($user, ['type' => 'upi', 'upi_id' => 'not a upi id'])
            ->assertOk()->assertJson(['status' => false]);

        $this->assertSame(0, DB::table('financial_details')->count());
    }

    public function test_saving_again_updates_only_the_users_own_row(): void
    {
        $other = $this->user();
        $user = $this->user();
        $this->save($other, ['type' => 'upi', 'upi_id' => 'other@upi'])->assertOk();
        $otherRowId = (int) DB::table('financial_details')->where('user_id', $other->id)->value('id');

        // The app sends the user id as "id"; that must never pick another user's row.
        $this->save($user, ['id' => $otherRowId, 'type' => 'upi', 'upi_id' => 'mine@upi'])->assertJson(['status' => true]);
        $this->save($user, ['id' => $user->id, 'type' => 'upi', 'upi_id' => 'mine2@upi'])->assertJson(['status' => true]);

        $this->assertSame('other@upi', DB::table('financial_details')->where('id', $otherRowId)->value('upi_id'));
        $this->assertSame(1, DB::table('financial_details')->where('user_id', $user->id)->count());
        $this->assertSame('mine2@upi', DB::table('financial_details')->where('user_id', $user->id)->value('upi_id'));
    }

    public function test_upi_withdrawal_creates_a_pending_request_and_debits_once(): void
    {
        $user = $this->user(500);
        $this->save($user, ['type' => 'upi', 'upi_id' => 'ravi@okhdfcbank'])->assertOk();
        $upi = $this->saved($user, 'upi');

        $response = $this->withdraw($user, 200, $upi);

        $response->assertOk()->assertJson(['status' => true]);
        $txn = DB::table('transactions')->where('transfer_type', 'withdrawal')->first();
        $this->assertSame(0, (int) $txn->status);
        $this->assertSame('UPI ID : ravi@okhdfcbank', $txn->payment_info);
        $this->assertEquals(300, (float) DB::table('users')->where('id', $user->id)->value('win_wallet_amount'));
        $this->assertSame(1, DB::table('wallet')->where('type', 'debit')->where('status', 0)->count());
    }

    public function test_bank_withdrawal_still_works(): void
    {
        $user = $this->user(500);
        $this->save($user, [
            'type' => 'bank_account',
            'account_name' => 'Ravi Kumar',
            'account_number' => '123456789012',
            'ifsc_code' => 'hdfc0001234',
        ])->assertJson(['status' => true]);

        $this->withdraw($user, 150, $this->saved($user, 'bank_account'))->assertJson(['status' => true]);

        $info = (string) DB::table('transactions')->where('transfer_type', 'withdrawal')->value('payment_info');
        $this->assertStringContainsString('Account Number : 123456789012', $info);
        $this->assertStringContainsString('IFSC Code : HDFC0001234', $info);
        $this->assertEquals(350, (float) DB::table('users')->where('id', $user->id)->value('win_wallet_amount'));
    }

    public function test_upi_withdrawal_without_a_saved_upi_is_rejected_without_debit(): void
    {
        $user = $this->user(500);

        $this->withdraw($user, 200, ['type' => 'upi', 'upi_id' => 'ghost@upi'])
            ->assertOk()->assertJson(['status' => false]);

        $this->assertSame(0, DB::table('transactions')->count());
        $this->assertEquals(500, (float) DB::table('users')->where('id', $user->id)->value('win_wallet_amount'));
    }

    public function test_withdrawal_to_details_that_differ_from_the_saved_ones_is_rejected(): void
    {
        $user = $this->user(500);
        $this->save($user, ['type' => 'upi', 'upi_id' => 'ravi@okhdfcbank'])->assertOk();
        $upi = $this->saved($user, 'upi');
        $upi['upi_id'] = 'someone-else@upi';

        $this->withdraw($user, 200, $upi)->assertJson(['status' => false]);

        $this->assertSame(0, DB::table('transactions')->count());
        $this->assertEquals(500, (float) DB::table('users')->where('id', $user->id)->value('win_wallet_amount'));
    }

    public function test_upi_request_shows_the_upi_id_and_never_the_bank_account(): void
    {
        $user = $this->user(500);
        $this->save($user, [
            'type' => 'bank_account',
            'account_name' => 'Ravi Kumar',
            'account_number' => '123456789012',
            'ifsc_code' => 'HDFC0001234',
        ])->assertOk();
        $this->save($user, ['type' => 'upi', 'upi_id' => 'ravi@okhdfcbank'])->assertOk();
        $this->withdraw($user, 200, $this->saved($user, 'upi'))->assertJson(['status' => true]);

        $txn = Transaction::where('transfer_type', 'withdrawal')->firstOrFail();
        $details = app(WithdrawalDestination::class)->describe($txn);

        $this->assertSame('upi', $details['payout_method']);
        $this->assertSame('ravi@okhdfcbank', $details['upi_id']);
        $this->assertNull($details['account_number']);
    }

    public function test_admin_can_pause_withdrawals_with_a_remark_and_resume_them(): void
    {
        Schema::table('site_settings', function ($table) {
            $table->string('withdrawal_closed_remark', 300)->nullable();
        });
        Cache::flush();

        $user = $this->user(500);
        $this->save($user, ['type' => 'upi', 'upi_id' => 'ravi@okhdfcbank'])->assertOk();

        app(\App\Services\WithdrawalAvailability::class)->pause('Bank maintenance till 6 PM');

        $this->withdraw($user, 200, $this->saved($user, 'upi'))
            ->assertOk()
            ->assertJson([
                'status' => false,
                'message' => 'Withdrawals are temporarily closed: Bank maintenance till 6 PM',
            ]);
        $this->assertSame(0, DB::table('transactions')->count());
        $this->assertEquals(500, (float) DB::table('users')->where('id', $user->id)->value('win_wallet_amount'));

        $this->actingAs($user, 'api')->getJson('/api/financial/list', ['Api-Key' => 'withdraw-test-key'])
            ->assertOk()
            ->assertJsonPath('withdrawals_open', false)
            ->assertJsonPath('withdrawal_closed_message', 'Withdrawals are temporarily closed: Bank maintenance till 6 PM');

        app(\App\Services\WithdrawalAvailability::class)->resume();

        $this->withdraw($user, 200, $this->saved($user, 'upi'))->assertJson(['status' => true]);
        $this->assertNull(DB::table('site_settings')->value('withdrawal_closed_remark'));
    }

    public function test_admin_can_allow_upi_bank_or_both_withdrawals(): void
    {
        Schema::table('site_settings', function ($table) {
            $table->unsignedTinyInteger('withdrawal_upi_enabled')->default(1);
            $table->unsignedTinyInteger('withdrawal_bank_enabled')->default(1);
        });
        Cache::flush();

        $user = $this->user(800);
        $this->save($user, ['type' => 'upi', 'upi_id' => 'ravi@okhdfcbank'])->assertOk();
        $this->save($user, [
            'type' => 'bank_account',
            'account_name' => 'Ravi Kumar',
            'account_number' => '123456789012',
            'ifsc_code' => 'HDFC0001234',
        ])->assertOk();

        $availability = app(\App\Services\WithdrawalAvailability::class);
        $this->assertTrue($availability->saveMethods(false, true)['ok']);
        Cache::flush();

        $this->actingAs($user, 'api')->getJson('/api/financial/list', ['Api-Key' => 'withdraw-test-key'])
            ->assertOk()
            ->assertJsonPath('withdrawal_upi_enabled', false)
            ->assertJsonPath('withdrawal_bank_enabled', true);

        $this->withdraw($user, 200, $this->saved($user, 'upi'))
            ->assertOk()
            ->assertJson([
                'status' => false,
                'message' => 'UPI withdrawals are turned off. Withdraw to your bank account instead.',
            ]);
        $this->assertSame(0, DB::table('transactions')->count());

        $this->withdraw($user, 200, $this->saved($user, 'bank_account'))->assertJson(['status' => true]);
        $this->assertSame(1, DB::table('transactions')->count());

        $this->assertFalse($availability->saveMethods(false, false)['ok']);
        $this->assertTrue($availability->upiEnabled() === false);
        $this->assertTrue($availability->bankEnabled());

        $this->assertTrue($availability->saveChoice('upi')['ok']);
        $this->assertSame('upi', $availability->methodsChoice());
        $this->assertFalse($availability->saveChoice('none')['ok']);
        Cache::flush();
        $this->save($user, [
            'type' => 'bank_account',
            'account_name' => 'Ravi Kumar',
            'account_number' => '123456789012',
            'ifsc_code' => 'HDFC0001234',
        ])->assertJson([
            'status' => false,
            'message' => 'Bank withdrawals are turned off. Withdraw to your UPI ID instead.',
        ]);
        $this->withdraw($user, 200, $this->saved($user, 'bank_account'))
            ->assertJson(['status' => false]);
        $this->withdraw($user, 200, $this->saved($user, 'upi'))->assertJson(['status' => true]);
    }

    public function test_turning_withdrawals_off_requires_a_user_message(): void
    {
        $availability = app(\App\Services\WithdrawalAvailability::class);

        $this->assertFalse($availability->remarkIsUsable(''));
        $this->assertFalse($availability->remarkIsUsable('  '));
        $this->assertFalse($availability->remarkIsUsable('no'));
        $this->assertTrue($availability->remarkIsUsable('Bank maintenance till 6 PM'));
        $this->assertSame('Bank maintenance till 6 PM', $availability->cleanRemark("  Bank   maintenance till 6 PM  "));
    }

    public function test_bank_request_details_are_still_parsed(): void
    {
        $txn = new Transaction();
        $txn->payment_info = 'Account Name : Ravi <br> Account Number :  123456789012 <br> IFSC Code : HDFC0001234';
        $txn->user_id = null;

        $details = app(WithdrawalDestination::class)->describe($txn);

        $this->assertSame('bank_account', $details['payout_method']);
        $this->assertSame('123456789012', $details['account_number']);
        $this->assertSame('HDFC0001234', $details['ifsc_code']);
        $this->assertNull($details['upi_id']);
    }

    public function test_withdrawal_fee_is_stored_and_the_user_is_told_what_they_receive(): void
    {
        $this->setFee(10);
        $user = $this->user(500);
        $this->save($user, ['type' => 'upi', 'upi_id' => 'ravi@okhdfcbank'])->assertOk();

        $this->withdraw($user, 200, $this->saved($user, 'upi'))
            ->assertOk()
            ->assertJson([
                'status' => true,
                'message' => 'Withdrawal requested. ₹10 fee applies, you will receive ₹190 within 10-15 mins.',
            ]);

        $txn = DB::table('transactions')->where('transfer_type', 'withdrawal')->first();
        $this->assertEquals(200, (float) $txn->amount);
        $this->assertEquals(10, (float) $txn->txn_fee);
        $this->assertEquals(190, (float) $txn->final_amount);
        $this->assertEquals(300, (float) DB::table('users')->where('id', $user->id)->value('win_wallet_amount'));
        $this->assertEquals(200, (float) DB::table('wallet')->where('transaction_id', $txn->id)->value('amount'));

        $this->actingAs($user, 'api')->getJson('/api/financial/list', ['Api-Key' => 'withdraw-test-key'])
            ->assertOk()
            ->assertJsonPath('withdrawal_fee', 10);
    }

    public function test_changing_the_fee_later_does_not_change_an_existing_request(): void
    {
        $this->setFee(10);
        $user = $this->user(500);
        $this->save($user, ['type' => 'upi', 'upi_id' => 'ravi@okhdfcbank'])->assertOk();
        $this->withdraw($user, 200, $this->saved($user, 'upi'))->assertJson(['status' => true]);

        $this->setFee(25);

        $txn = Transaction::query()->where('transfer_type', 'withdrawal')->firstOrFail();
        $payout = app(\App\Services\WithdrawalFee::class)->forTransaction($txn);
        $this->assertSame(['amount' => 200.0, 'fee' => 10.0, 'final' => 190.0], $payout);
    }

    public function test_requests_from_before_the_fee_pay_out_in_full(): void
    {
        $this->setFee(10);

        $old = new Transaction();
        $old->amount = 500;
        $old->txn_fee = null;
        $old->final_amount = 0;

        $this->assertSame(
            ['amount' => 500.0, 'fee' => 0.0, 'final' => 500.0],
            app(\App\Services\WithdrawalFee::class)->forTransaction($old)
        );
    }

    public function test_amount_must_be_more_than_the_fee(): void
    {
        $this->setFee(10);
        DB::table('site_settings')->update(['minimum_withdrawal_limit' => 0]);
        Cache::flush();
        $user = $this->user(500);
        $this->save($user, ['type' => 'upi', 'upi_id' => 'ravi@okhdfcbank'])->assertOk();

        $this->withdraw($user, 10, $this->saved($user, 'upi'))
            ->assertOk()
            ->assertJson(['status' => false, 'message' => 'Amount must be more than the ₹10 withdrawal fee.']);

        $this->assertSame(0, DB::table('transactions')->count());
        $this->assertEquals(500, (float) DB::table('users')->where('id', $user->id)->value('win_wallet_amount'));
    }

    public function test_cashier_sees_the_payout_and_a_reject_refunds_the_full_amount(): void
    {
        $this->setFee(10);
        $user = $this->user(500);
        $this->save($user, ['type' => 'upi', 'upi_id' => 'ravi@okhdfcbank'])->assertOk();
        $this->withdraw($user, 200, $this->saved($user, 'upi'))->assertJson(['status' => true]);
        $txnId = (int) DB::table('transactions')->value('id');

        $cashier = $this->user();
        DB::table('users')->where('id', $cashier->id)->update(['is_cashier' => 1]);
        $cashier->refresh();

        $this->actingAs($cashier, 'api')->getJson('/api/cashier/withdrawals?status=pending', ['Api-Key' => 'withdraw-test-key'])
            ->assertOk()
            ->assertJsonPath('data.0.amount', 200)
            ->assertJsonPath('data.0.txn_fee', 10)
            ->assertJsonPath('data.0.final_amount', 190);

        $this->actingAs($cashier, 'api')->postJson('/api/cashier/withdrawal-action', [
            'id' => $txnId,
            'actionType' => 'reject',
            'remark' => 'Wrong UPI',
        ], ['Api-Key' => 'withdraw-test-key'])->assertOk()->assertJson(['status' => true]);

        $this->assertEquals(500, (float) DB::table('users')->where('id', $user->id)->value('win_wallet_amount'));
    }

    public function test_no_fee_keeps_the_old_message_and_full_payout(): void
    {
        $this->setFee(0);
        $user = $this->user(500);
        $this->save($user, ['type' => 'upi', 'upi_id' => 'ravi@okhdfcbank'])->assertOk();

        $this->withdraw($user, 200, $this->saved($user, 'upi'))
            ->assertJson(['status' => true, 'message' => 'Withdrawal amount will be reflected within 10-15 mins']);

        $txn = DB::table('transactions')->first();
        $this->assertEquals(0, (float) $txn->txn_fee);
        $this->assertEquals(200, (float) $txn->final_amount);
    }

    private function setFee(float $fee): void
    {
        if (! Schema::hasColumn('site_settings', 'withdrawal_fee')) {
            Schema::table('site_settings', function ($table) {
                $table->decimal('withdrawal_fee', 12, 2)->default(0);
            });
        }
        if (! Schema::hasColumn('transactions', 'txn_fee')) {
            Schema::table('transactions', function ($table) {
                $table->decimal('txn_fee', 12, 2)->nullable();
                $table->decimal('final_amount', 12, 2)->nullable();
            });
        }
        DB::table('site_settings')->update(['withdrawal_fee' => $fee]);
        Cache::flush();
    }

    private function save(User $user, array $body)
    {
        return $this->actingAs($user, 'api')->postJson('/api/financial/store', $body + ['id' => $user->id], [
            'Api-Key' => 'withdraw-test-key',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function saved(User $user, string $type): array
    {
        return (array) DB::table('financial_details')->where('user_id', $user->id)->where('type', $type)->first();
    }

    private function withdraw(User $user, float $amount, array $paymentInfo)
    {
        return $this->actingAs($user, 'api')->postJson('/api/transfer', [
            'transfer_type' => 'withdrawal',
            'amount' => $amount,
            'payment_info' => json_encode($paymentInfo),
        ], ['Api-Key' => 'withdraw-test-key']);
    }

    private function user(float $win = 0): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Withdraw User',
            'email' => 'wd'.uniqid().'@example.com',
            'password' => 'secret',
            'mobile' => '98'.random_int(10000000, 99999999),
            'status' => 1,
            'is_mobile_verified' => 1,
            'kyc_status' => 1,
            'withdrawal_status' => 1,
            'game_wallet_amount' => 0,
            'win_wallet_amount' => $win,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return User::withoutGlobalScopes()->findOrFail($id);
    }

    private function prepareDatabase(): void
    {
        $database = 'laravel_withdraw_test';
        DB::statement('CREATE DATABASE IF NOT EXISTS `'.$database.'`');
        config(['database.connections.mysql.database' => $database]);
        DB::purge('mysql');
        DB::reconnect('mysql');

        foreach (['financial_details', 'wallet', 'transactions', 'commission_history', 'administrators', 'roles', 'game_challenges', 'notifications', 'site_settings', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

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
            $table->unsignedTinyInteger('withdrawal_status')->default(1);
            $table->unsignedTinyInteger('is_cashier')->default(0);
            $table->unsignedBigInteger('refer_by')->nullable();
            $table->decimal('game_wallet_amount', 12, 2)->default(0);
            $table->decimal('win_wallet_amount', 12, 2)->default(0);
            $table->string('fcm_device_token')->nullable();
            $table->timestamps();
        });

        Schema::create('site_settings', function ($table) {
            $table->id();
            $table->unsignedTinyInteger('all_withdrawal_status')->default(1);
            $table->decimal('minimum_withdrawal_limit', 12, 2)->default(100);
            $table->decimal('maximum_withdrawal_limit', 12, 2)->default(100000);
            $table->decimal('without_kyc_withdrawal_limit', 12, 2)->default(0);
            $table->unsignedTinyInteger('kyc_enabled')->default(0);
            $table->timestamps();
        });

        Schema::create('financial_details', function ($table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('type');
            $table->string('account_name')->nullable();
            $table->string('account_number')->nullable();
            $table->string('ifsc_code')->nullable();
            $table->string('upi_id')->nullable();
            $table->unsignedTinyInteger('is_default')->default(0);
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('transactions', function ($table) {
            $table->id();
            $table->string('txn_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('transfer_type')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->decimal('total_balance', 12, 2)->nullable();
            $table->text('payment_info')->nullable();
            $table->string('remark')->nullable();
            $table->unsignedTinyInteger('status')->default(0);
            $table->timestamps();
        });

        Schema::create('wallet', function ($table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('transaction_id')->nullable();
            $table->unsignedBigInteger('game_challenge_id')->nullable();
            $table->string('type')->nullable();
            $table->string('wallet_type')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->decimal('total_balance', 12, 2)->nullable();
            $table->decimal('win_and_game_total_amount', 12, 2)->nullable();
            $table->string('remark')->nullable();
            $table->unsignedTinyInteger('status')->default(0);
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
            'all_withdrawal_status' => 1,
            'minimum_withdrawal_limit' => 100,
            'maximum_withdrawal_limit' => 100000,
            'without_kyc_withdrawal_limit' => 0,
            'kyc_enabled' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
