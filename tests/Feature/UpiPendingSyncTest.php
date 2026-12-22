<?php

namespace Tests\Feature;

use App\Http\Controllers\PaymentGateway\UpiGatewayController;
use App\Models\GameChallenge\Wallet;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

/**
 * Production slowed down when pending UPI deposit syncs piled up: each run
 * updated wallet rows by an integer transaction id against a VARCHAR column,
 * which scans and locks the whole wallet table, so runs never finished.
 */
class UpiPendingSyncTest extends TestCase
{
    private string $originalDatabase;

    /** @var list<string> */
    private array $checked = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDatabase = (string) config('database.connections.mysql.database');
        $this->prepareDatabase();
        Cache::flush();

        $this->checked = [];
        $gateway = Mockery::mock(UpiGatewayController::class);
        $gateway->shouldReceive('syncStatus')->andReturnUsing(function ($txnId) {
            $this->checked[] = (string) $txnId;
        });
        $this->app->instance(UpiGatewayController::class, $gateway);
    }

    protected function tearDown(): void
    {
        config(['database.connections.mysql.database' => $this->originalDatabase]);
        DB::purge('mysql');
        DB::reconnect('mysql');
        Cache::flush();

        parent::tearDown();
    }

    public function test_wallet_lookup_by_transaction_uses_the_index(): void
    {
        $query = Wallet::whereTransactionId(42);
        $this->assertSame(['42'], $query->getBindings());

        $plan = DB::selectOne('EXPLAIN UPDATE wallet SET status = status WHERE transaction_id = ?', $query->getBindings());
        $this->assertSame('idx_wallet_transaction_id', $plan->key);

        $plan = DB::selectOne('EXPLAIN UPDATE wallet SET status = status WHERE transaction_id = ?', [42]);
        $this->assertNotSame('idx_wallet_transaction_id', $plan->key, 'Integer binding should show why the cast matters');
    }

    public function test_wallet_update_by_transaction_still_updates_the_right_row(): void
    {
        DB::table('wallet')->insert([
            ['user_id' => 1, 'transaction_id' => '7', 'status' => 0],
            ['user_id' => 1, 'transaction_id' => '70', 'status' => 0],
        ]);

        Wallet::whereTransactionId(7)->update(['status' => 1]);

        $this->assertSame(1, (int) DB::table('wallet')->where('transaction_id', '7')->value('status'));
        $this->assertSame(0, (int) DB::table('wallet')->where('transaction_id', '70')->value('status'));
    }

    public function test_a_second_run_does_nothing_while_one_is_running(): void
    {
        $this->pending('TXN_FRESH', now()->subMinutes(2));

        $lock = Cache::lock('upi:sync-pending-deposits', 120);
        $this->assertTrue($lock->get());

        Artisan::call('upi:sync-pending-deposits');
        $this->assertSame([], $this->checked);

        $lock->release();
        Artisan::call('upi:sync-pending-deposits');
        $this->assertSame(['TXN_FRESH'], $this->checked);
    }

    public function test_fresh_orders_are_checked_every_run_and_old_ones_back_off(): void
    {
        $this->pending('TXN_OLD', now()->subHours(3));
        $this->pending('TXN_FRESH', now()->subMinutes(2));
        $this->pending('TXN_SETTLED', now()->subMinutes(1), 1);

        Artisan::call('upi:sync-pending-deposits');
        $this->assertSame(['TXN_FRESH', 'TXN_OLD'], $this->checked);

        $this->checked = [];
        Artisan::call('upi:sync-pending-deposits');
        $this->assertSame(['TXN_FRESH'], $this->checked);
    }

    private function pending(string $txnId, $createdAt, int $status = 0): void
    {
        DB::table('transactions')->insert([
            'txn_id' => $txnId,
            'user_id' => 1,
            'transfer_type' => 'deposit',
            'amount' => 100,
            'payment_info' => 'UPI Gateway',
            'status' => $status,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    private function prepareDatabase(): void
    {
        $database = 'laravel_upi_sync_test';
        DB::statement('CREATE DATABASE IF NOT EXISTS `'.$database.'`');
        config(['database.connections.mysql.database' => $database]);
        DB::purge('mysql');
        DB::reconnect('mysql');

        Schema::dropIfExists('gateway_payments');
        Schema::dropIfExists('wallet');
        Schema::dropIfExists('transactions');

        Schema::create('transactions', function ($table) {
            $table->id();
            $table->string('txn_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('transfer_type')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->text('payment_info')->nullable();
            $table->unsignedTinyInteger('status')->default(0);
            $table->timestamps();
        });

        // Mirrors production: transaction_id is VARCHAR with its own index.
        Schema::create('wallet', function ($table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('transaction_id')->nullable();
            $table->unsignedTinyInteger('status')->default(0);
            $table->string('remark')->nullable();
            $table->timestamps();
            $table->index('transaction_id', 'idx_wallet_transaction_id');
        });
        // EXPLAIN only picks the index once the table is big enough to matter.
        DB::table('wallet')->insert(array_map(fn ($i) => ['user_id' => 1, 'transaction_id' => (string) (1000 + $i), 'status' => 1], range(1, 300)));
        DB::statement('ANALYZE TABLE wallet');

        Schema::create('gateway_payments', function ($table) {
            $table->id();
            $table->unsignedBigInteger('transaction_id')->nullable();
            $table->string('provider')->nullable();
            $table->timestamps();
        });
    }
}
