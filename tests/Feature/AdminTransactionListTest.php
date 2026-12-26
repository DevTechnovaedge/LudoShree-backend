<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsAdminTestDatabase;
use Tests\TestCase;

class AdminTransactionListTest extends TestCase
{
    use BuildsAdminTestDatabase;

    private int $queries = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.api_key' => 'transaction-list-test-key',
            'database.connections.mysql.database' => 'laravel_kyc_test',
        ]);
        DB::purge('mysql');
        DB::reconnect('mysql');

        $this->prepareSchema();
        Cache::flush();

        DB::listen(function () {
            $this->queries++;
        });
    }

    protected function tearDown(): void
    {
        config(['database.connections.mysql.database' => env('DB_DATABASE', 'laravel')]);
        DB::purge('mysql');
        Cache::flush();

        parent::tearDown();
    }

    public function test_deposit_list_returns_one_page_and_keeps_rows_when_a_user_is_missing(): void
    {
        $admin = $this->makeAdmin();
        $visible = User::query()->create(['name' => 'Asha', 'mobile' => '9000000001', 'status' => 1]);
        DB::table('users')->where('id', $visible->id)->update(['uid' => 'LS1001']);

        $hidden = User::query()->create(['name' => 'Hidden', 'mobile' => '9000000002', 'status' => 1]);
        DB::table('users')->where('id', $hidden->id)->update(['uid' => 'LS1002', 'is_mobile_verified' => 0]);

        $rows = [];
        for ($i = 1; $i <= 24; $i++) {
            $rows[] = [
                'txn_id' => 'DEP'.$i,
                'user_id' => $visible->id,
                'transfer_type' => 'deposit',
                'amount' => 100 + $i,
                'payment_info' => 'UPI',
                'status' => 1,
                'created_at' => now()->subMinutes($i),
                'updated_at' => now()->subMinutes($i),
            ];
        }
        $rows[] = [
            'txn_id' => 'DEP-HIDDEN',
            'user_id' => $hidden->id,
            'transfer_type' => 'deposit',
            'amount' => 50,
            'payment_info' => 'UPI',
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        $rows[] = [
            'txn_id' => 'DEP-PENDING',
            'user_id' => $visible->id,
            'transfer_type' => 'deposit',
            'amount' => 20,
            'payment_info' => 'UPI',
            'status' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        DB::table('transactions')->insert($rows);

        $this->actingAs($admin, 'admin');

        $before = $this->queries;
        $response = $this->getJson(
            '/admin/transactions?filter=deposits&draw=1&start=0&length=10',
            ['X-Requested-With' => 'XMLHttpRequest']
        )->assertOk();
        $queries = $this->queries - $before;

        $payload = $response->json();
        $this->assertSame(25, (int) $payload['recordsTotal']);
        $this->assertCount(10, $payload['data']);
        $this->assertSame('DEP-HIDDEN', $payload['data'][0]['txn_id']);
        $this->assertStringContainsString('LS1002', $payload['data'][0]['user_details']);
        $this->assertArrayNotHasKey('game_play_count', $payload['data'][0]['user'] ?? []);
        $this->assertLessThanOrEqual(20, $queries, "Deposit list ran {$queries} queries");

        $search = $this->getJson(
            '/admin/transactions?filter=deposits&draw=2&start=0&length=10&search[value]=DEP-HIDDEN',
            ['X-Requested-With' => 'XMLHttpRequest']
        )->assertOk()->json();

        $this->assertSame(1, (int) $search['recordsFiltered']);
        $this->assertSame('DEP-HIDDEN', $search['data'][0]['txn_id']);
    }

    public function test_withdrawal_list_returns_one_page(): void
    {
        $admin = $this->makeAdmin();
        $user = User::query()->create(['name' => 'Ravi', 'mobile' => '9000000003', 'status' => 1]);
        DB::table('users')->where('id', $user->id)->update(['uid' => 'LS1003', 'win_wallet_amount' => 80]);

        $rows = [];
        for ($i = 1; $i <= 15; $i++) {
            $rows[] = [
                'txn_id' => 'WD'.$i,
                'user_id' => $user->id,
                'transfer_type' => 'withdrawal',
                'amount' => 200,
                'txn_fee' => 0,
                'final_amount' => 200,
                'payment_info' => 'UPI ID : ravi@upi',
                'status' => 1,
                'created_at' => now()->subMinutes($i),
                'updated_at' => now()->subMinutes($i),
            ];
        }
        DB::table('transactions')->insert($rows);

        $payload = $this->actingAs($admin, 'admin')
            ->getJson(
                '/admin/transactions?filter=withdrawals&draw=1&start=0&length=10',
                ['X-Requested-With' => 'XMLHttpRequest']
            )
            ->assertOk()
            ->json();

        $this->assertSame(15, (int) $payload['recordsTotal']);
        $this->assertCount(10, $payload['data']);
        $this->assertStringContainsString('LS1003', $payload['data'][0]['user_details']);
        $this->assertArrayHasKey('txn_fee_view', $payload['data'][0]);
    }
}
