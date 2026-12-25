<?php

namespace Tests\Feature;

use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsAdminTestDatabase;
use Tests\TestCase;

class WithdrawalFeeAdminTest extends TestCase
{
    use BuildsAdminTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.api_key' => 'fee-admin-test-key',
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

    public function test_admin_sets_the_withdrawal_fee_in_settings(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->post('/admin/withdrawal-settings', $this->withdrawalForm(['withdrawal_fee' => '10']))
            ->assertRedirect('/admin/withdrawal-settings')
            ->assertSessionHasNoErrors();

        Cache::flush();
        $this->assertEquals(10, (float) SiteSetting::first()->withdrawal_fee);
    }

    public function test_fee_must_be_less_than_the_minimum_withdrawal_and_not_negative(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->from('/admin/withdrawal-settings')
            ->post('/admin/withdrawal-settings', $this->withdrawalForm(['withdrawal_fee' => '100']))
            ->assertSessionHasErrors('withdrawal_fee');

        $this->actingAs($admin, 'admin')
            ->from('/admin/withdrawal-settings')
            ->post('/admin/withdrawal-settings', $this->withdrawalForm(['withdrawal_fee' => '-5']))
            ->assertSessionHasErrors('withdrawal_fee');

        Cache::flush();
        $this->assertEquals(0, (float) SiteSetting::first()->withdrawal_fee);
    }

    public function test_admin_can_tick_upi_bank_or_both_on_the_withdrawal_page(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->get('/admin/withdrawal-settings')
            ->assertOk()
            ->assertSee('Withdrawal settings')
            ->assertSee('UPI')
            ->assertSee('Bank account');

        $this->actingAs($admin, 'admin')
            ->post('/admin/withdrawal-settings', $this->withdrawalForm([
                'withdrawal_upi_enabled' => '1',
                'withdrawal_bank_enabled' => null,
            ]))
            ->assertRedirect('/admin/withdrawal-settings');

        Cache::flush();
        $setting = SiteSetting::first();
        $this->assertSame(1, (int) $setting->withdrawal_upi_enabled);
        $this->assertSame(0, (int) $setting->withdrawal_bank_enabled);

        $this->actingAs($admin, 'admin')
            ->from('/admin/withdrawal-settings')
            ->post('/admin/withdrawal-settings', $this->withdrawalForm([
                'withdrawal_upi_enabled' => null,
                'withdrawal_bank_enabled' => null,
            ]))
            ->assertSessionHasErrors('withdrawal_upi_enabled');

        $this->actingAs($admin, 'admin')
            ->put('/admin/sitesettings/1', [
                'site_name' => 'Ludo Shree',
                'withdrawal_fee' => '25',
                'withdrawal_upi_enabled' => '1',
                'withdrawal_bank_enabled' => '1',
                'withdrawal_methods_present' => '1',
            ])
            ->assertRedirect();

        Cache::flush();
        $setting = SiteSetting::first();
        $this->assertEquals(0, (float) $setting->withdrawal_fee);
        $this->assertSame(0, (int) $setting->withdrawal_bank_enabled);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function withdrawalForm(array $overrides = []): array
    {
        return array_filter(array_merge([
            'all_withdrawal_status' => '1',
            'withdrawal_upi_enabled' => '1',
            'withdrawal_bank_enabled' => '1',
            'minimum_withdrawal_limit' => '100',
            'maximum_withdrawal_limit' => '100000',
            'without_kyc_withdrawal_limit' => '0',
            'withdrawal_fee' => '0',
        ], $overrides), fn ($value) => $value !== null);
    }

    public function test_withdrawal_list_shows_amount_fee_and_final_payout(): void
    {
        $admin = $this->makeAdmin();
        DB::table('site_settings')->update(['withdrawal_fee' => 10]);
        Cache::flush();

        $user = User::query()->create(['name' => 'Sonu', 'mobile' => '9876543210', 'status' => 1]);
        DB::table('users')->where('id', $user->id)->update(['uid' => 'LS54514500', 'win_wallet_amount' => 50]);
        DB::table('transactions')->insert([
            [
                'txn_id' => 'TXN_NEWFEE01',
                'user_id' => $user->id,
                'transfer_type' => 'withdrawal',
                'amount' => 1196,
                'txn_fee' => 10,
                'final_amount' => 1186,
                'payment_info' => 'UPI ID : sonu@upi',
                'status' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'txn_id' => 'TXN_OLDREQ01',
                'user_id' => $user->id,
                'transfer_type' => 'withdrawal',
                'amount' => 500,
                'txn_fee' => null,
                'final_amount' => null,
                'payment_info' => 'UPI ID : sonu@upi',
                'status' => 0,
                'created_at' => now()->subHour(),
                'updated_at' => now()->subHour(),
            ],
        ]);

        $this->actingAs($admin, 'admin')
            ->get('/admin/transactions?filter=pending-withdrawals')
            ->assertOk()
            ->assertSee('TxnFee')
            ->assertSee('Final (send)')
            ->assertSee('Withdrawal fee');

        $rows = $this->actingAs($admin, 'admin')
            ->getJson('/admin/transactions?filter=pending-withdrawals&draw=1&start=0&length=10', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('data');

        $byTxn = collect($rows)->keyBy('txn_id');
        $this->assertSame('₹ 10', $byTxn['TXN_NEWFEE01']['txn_fee_view']);
        $this->assertStringContainsString('₹ 1186', $byTxn['TXN_NEWFEE01']['final_amount_view']);
        $this->assertStringContainsString("data-final='1186'", $byTxn['TXN_NEWFEE01']['status_view']);

        $this->assertSame('₹ 0', $byTxn['TXN_OLDREQ01']['txn_fee_view']);
        $this->assertStringContainsString('₹ 500', $byTxn['TXN_OLDREQ01']['final_amount_view']);
    }

    public function test_deposit_list_has_no_fee_columns(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->get('/admin/transactions?filter=deposit-requests')
            ->assertOk()
            ->assertDontSee('TxnFee')
            ->assertDontSee('Final (send)');
    }
}
