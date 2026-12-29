<?php

namespace Tests\Feature;

use App\Services\SmsService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsAdminTestDatabase;
use Tests\TestCase;

class OtpSmsTemplateTest extends TestCase
{
    use BuildsAdminTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.mysql.database' => 'laravel_kyc_test']);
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

    private function migrate(): void
    {
        (require database_path('migrations/2026_12_29_000001_update_otp_sms_template.php'))->up();
    }

    private function assertLatestTemplateSent(): void
    {
        Http::fake(['*' => Http::response(['status' => 'true'])]);
        sms()->sendOTP('9111111111', 123456);

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $q);

            return parse_url($request->url(), PHP_URL_HOST) === 'sms.textifydigitals.in'
                && parse_url($request->url(), PHP_URL_PATH) === '/vb/apikey.php'
                && ($q['senderid'] ?? null) === 'JLPORT'
                && ($q['templateid'] ?? null) === '1407169296535224939'
                && ($q['number'] ?? null) === '9111111111'
                && ($q['message'] ?? null) === 'Your OTP IS 123456 . Please enter this to verify your mobile. Thank You ORBIT';
        });
    }

    public function test_migration_replaces_admin_settings_and_otp_uses_latest_template(): void
    {
        Schema::table('site_settings', function ($table) {
            $table->string('sms_otp_provider')->nullable();
            $table->string('sms_vb_api_url_template', 200)->nullable();
        });
        DB::table('site_settings')->update([
            'sms_otp_provider' => 'fast2sms',
            'sms_vb_api_url_template' => 'https://old.example/vb/apikey.php?number=1&message={var}',
        ]);
        site_setting();

        $this->migrate();

        $this->assertLatestTemplateSent();
        $html = $this->actingAs($this->makeAdmin(), 'admin')->get('/admin/sitesettings')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="vb_http"\s+selected/', $html);
        $this->assertStringContainsString(e(SmsService::defaultVbUrlTemplate()), $html);
    }

    public function test_blank_admin_template_falls_back_to_latest_template(): void
    {
        $this->migrate();
        DB::table('site_settings')->update(['sms_vb_api_url_template' => null]);
        Cache::flush();

        $this->assertLatestTemplateSent();
    }
}
