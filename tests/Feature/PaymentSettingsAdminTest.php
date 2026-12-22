<?php

namespace Tests\Feature;

use App\Models\Administrator;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsAdminTestDatabase;
use Tests\TestCase;

class PaymentSettingsAdminTest extends TestCase
{
    use BuildsAdminTestDatabase;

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

    public function test_admin_can_stop_the_app_from_preselecting_the_default_method(): void
    {
        $admin = $this->makeAdmin();
        $user = User::query()->create(['name' => 'Payer', 'mobile' => '9876543210', 'status' => 1]);

        $this->actingAs($user, 'api')
            ->getJson('/api/wallet-history', ['Api-Key' => 'pay-admin-test-key'])
            ->assertOk()
            ->assertJsonPath('preselect_payment_gateway', true);

        $this->actingAs($admin, 'admin')
            ->get('/admin/payment-settings')
            ->assertOk()
            ->assertSee('Pre-select the default method in the app');

        // The form sends the hidden 0 plus the ticked methods.
        $this->actingAs($admin, 'admin')
            ->post('/admin/payment-settings', [
                'enabled_gateways' => ['upigateway', 'manually'],
                'default_gateway' => 'upigateway',
                'upigateway_api_key' => 'upi-key-123',
                'preselect_payment_gateway' => '0',
            ])
            ->assertRedirect('/admin/payment-settings')
            ->assertSessionHasNoErrors();

        Cache::flush();
        $this->actingAs($user, 'api')
            ->getJson('/api/wallet-history', ['Api-Key' => 'pay-admin-test-key'])
            ->assertOk()
            ->assertJsonPath('preselect_payment_gateway', false)
            ->assertJsonPath('payment_gateway', 'upigateway');

        $this->actingAs($admin, 'admin')
            ->post('/admin/payment-settings', [
                'enabled_gateways' => ['upigateway', 'manually'],
                'default_gateway' => 'upigateway',
                'preselect_payment_gateway' => '1',
            ])
            ->assertSessionHasNoErrors();

        Cache::flush();
        $this->actingAs($user, 'api')
            ->getJson('/api/wallet-history', ['Api-Key' => 'pay-admin-test-key'])
            ->assertJsonPath('preselect_payment_gateway', true);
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
}
