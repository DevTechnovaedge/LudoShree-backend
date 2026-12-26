<?php

namespace Tests\Feature;

use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsAdminTestDatabase;
use Tests\TestCase;

class AppForceUpdateTest extends TestCase
{
    use BuildsAdminTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.api_key' => 'force-update-test-key',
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

    public function test_settings_page_shows_version_and_force_update_after_a_double_encoded_save(): void
    {
        $admin = $this->makeAdmin();
        DB::table('site_settings')->update([
            'app_details' => json_encode(json_encode([
                'app_version' => '1.7.6',
                'is_force_update' => 1,
            ])),
        ]);
        Cache::flush();

        $setting = SiteSetting::first();
        $this->assertSame('1.7.6', $setting->requiredAppVersion());
        $this->assertTrue($setting->forceUpdateEnabled());

        $html = $this->actingAs($admin, 'admin')
            ->get('/admin/sitesettings')
            ->assertOk()
            ->assertSee('value="1.7.6"', false)
            ->getContent();

        $this->assertMatchesRegularExpression('/<option value="1"[^>]*selected/', $html);
        $this->assertDoesNotMatchRegularExpression('/<option value="0"[^>]*selected/', $html);
    }

    public function test_force_update_off_is_not_treated_as_on_when_saved_as_zero(): void
    {
        DB::table('site_settings')->update([
            'app_details' => json_encode([
                'app_version' => ' 1.7.7+14 ',
                'is_force_update' => '0',
            ]),
        ]);
        Cache::flush();

        $setting = SiteSetting::query()->first();
        $this->assertSame('1.7.7', $setting->requiredAppVersion());
        $this->assertFalse($setting->forceUpdateEnabled());
    }

    public function test_download_page_tells_the_user_to_install_the_apk(): void
    {
        DB::table('site_settings')->update([
            'app_details' => json_encode([
                'app_version' => '1.7.7',
                'is_force_update' => 1,
            ]),
        ]);
        Cache::flush();

        $this->get('/download-apk')
            ->assertOk()
            ->assertSee('Install the latest Ludo Shree 1.7.7')
            ->assertSee('Downloading the file does not update the app.')
            ->assertSee('download-apk/file', false)
            ->assertSee('Tap')
            ->assertSee('Install');

        $this->get('/download-apk/file')
            ->assertOk()
            ->assertHeader('content-disposition');
    }

    public function test_home_api_returns_the_normalized_required_version(): void
    {
        if (! Schema::hasTable('sliders')) {
            Schema::create('sliders', function ($table) {
                $table->id();
                $table->string('name')->nullable();
                $table->string('code')->nullable();
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('slider_images')) {
            Schema::create('slider_images', function ($table) {
                $table->id();
                $table->unsignedBigInteger('slider_id')->nullable();
                $table->string('mobile_image')->nullable();
                $table->string('slider_url')->nullable();
                $table->unsignedTinyInteger('slider_for')->nullable();
                $table->unsignedTinyInteger('status')->default(1);
                $table->integer('sort_order')->default(0);
                $table->timestamps();
            });
        }

        DB::table('site_settings')->update([
            'app_details' => json_encode(json_encode([
                'app_version' => '1.7.7+14',
                'is_force_update' => '1',
            ])),
        ]);
        Cache::flush();

        $user = User::query()->create([
            'name' => 'Player',
            'mobile' => '9876501234',
            'status' => 1,
            'is_mobile_verified' => 1,
        ]);

        $this->actingAs($user, 'api')
            ->getJson('/api/home', ['Api-Key' => 'force-update-test-key'])
            ->assertOk()
            ->assertJsonPath('app_version', '1.7.7')
            ->assertJsonPath('is_force_update', true);
    }
}
