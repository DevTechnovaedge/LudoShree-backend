<?php

namespace Tests\Feature;

use App\Models\Administrator;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\ApiSathiDigilockerService;
use App\Services\KycPolicy;
use App\Services\QuickEkycAadhaarService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class KycFlowTest extends TestCase
{
    private const AADHAAR = '234567891234';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.api_key' => 'kyc-test-key',
            'database.connections.mysql.database' => 'laravel_kyc_test',
        ]);
        DB::purge('mysql');
        DB::reconnect('mysql');

        $this->ensurePassportKeys();
        $this->prepareSchema();
        $this->resetRows();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        config(['database.connections.mysql.database' => env('DB_DATABASE', 'laravel')]);
        DB::purge('mysql');
        parent::tearDown();
    }

    public function test_app_payload_follows_the_selected_method(): void
    {
        $user = $this->makeUser();

        foreach (['quickekyc', 'apisathi', 'manual'] as $method) {
            $this->saveSettings(['kyc_method' => $method, 'kyc_manual_enabled' => $method === 'manual' ? 1 : 0]);
            $payload = app(KycPolicy::class)->appPayload($user);

            $this->assertSame($method, $payload['method']);
            $this->assertSame($method === 'manual', $payload['manual_allowed']);
        }
    }

    public function test_kyc_off_skips_deposit_and_withdrawal_blocks(): void
    {
        $user = $this->makeUser();
        $this->saveSettings([
            'kyc_enabled' => 0,
            'kyc_required_for_deposit' => 1,
            'kyc_required_for_withdrawal' => 1,
        ]);

        $policy = app(KycPolicy::class);
        $this->assertNull($policy->depositBlockMessage($user));
        $this->assertNull($policy->withdrawalBlockMessage($user, 500));
        $this->assertFalse($policy->appPayload($user)['enabled']);
    }

    public function test_required_kyc_blocks_deposit_and_withdrawal_until_approved(): void
    {
        $user = $this->makeUser(['kyc_status' => 3]);
        $this->saveSettings([
            'kyc_required_for_deposit' => 1,
            'kyc_required_for_withdrawal' => 1,
        ]);

        $policy = app(KycPolicy::class);
        $this->assertSame(
            'KYC is under review. Please wait for admin approval before deposit.',
            $policy->depositBlockMessage($user)
        );
        $this->assertSame(
            'KYC is under review. Please wait for admin approval before withdrawal.',
            $policy->withdrawalBlockMessage($user, 100)
        );

        $user->kyc_status = 1;
        $this->assertNull($policy->depositBlockMessage($user));
        $this->assertNull($policy->withdrawalBlockMessage($user, 100));
    }

    public function test_withdrawal_limit_still_applies_when_kyc_is_not_required(): void
    {
        $user = $this->makeUser();
        $this->saveSettings([
            'kyc_required_for_withdrawal' => 0,
            'without_kyc_withdrawal_limit' => 200,
        ]);

        $policy = app(KycPolicy::class);
        $this->assertNull($policy->withdrawalBlockMessage($user, 200));
        $this->assertSame('Without kyc withdrawal limit amount is 200', $policy->withdrawalBlockMessage($user, 201));
    }

    public function test_only_the_selected_method_can_start_kyc(): void
    {
        $user = $this->makeUser();
        $this->saveSettings(['kyc_method' => 'manual', 'kyc_manual_enabled' => 1]);

        $this->actingAsApi($user)
            ->postJson('/api/update-kyc', ['document_type_id' => 1, 'document_id' => self::AADHAAR])
            ->assertOk()
            ->assertJson(['status' => false, 'message' => 'Manual KYC is on. Upload Aadhaar photos instead.']);

        $this->actingAsApi($user)
            ->postJson('/api/start-digilocker-kyc')
            ->assertOk()
            ->assertJson(['status' => false, 'message' => 'Manual KYC is on. Upload Aadhaar photos instead.']);

        $this->saveSettings(['kyc_method' => 'quickekyc', 'kyc_manual_enabled' => 0]);
        Storage::fake('public');

        $this->actingAsApi($user)
            ->post('/api/submit-manual-kyc', [
                'document_id' => self::AADHAAR,
                'kyc_document_front' => UploadedFile::fake()->create('front.jpg', 20, 'image/jpeg'),
                'kyc_document_back' => UploadedFile::fake()->create('back.jpg', 20, 'image/jpeg'),
            ])
            ->assertOk()
            ->assertJson(['status' => false, 'message' => 'Manual KYC is currently turned off.']);
    }

    public function test_otp_send_and_verify_approves_only_a_matching_aadhaar(): void
    {
        $user = $this->makeUser([
            'kyc_document_front' => 'kept-front.jpg',
            'kyc_document_back' => 'kept-back.jpg',
        ]);
        $this->saveSettings(['kyc_method' => 'quickekyc', 'quickekyc_api_key' => 'quickekyc-key']);
        $this->fakeOtpService(self::AADHAAR);

        $this->actingAsApi($user)
            ->postJson('/api/update-kyc', ['document_type_id' => 1, 'document_id' => self::AADHAAR])
            ->assertOk()
            ->assertJson(['status' => true, 'aadhar_card_kyc_request_id' => '100000']);

        $user->refresh();
        $this->assertSame('kept-front.jpg', $user->kyc_document_front);
        $this->assertSame('kept-back.jpg', $user->kyc_document_back);
        $this->assertSame('100000', (string) $user->aadhar_kyc_request_id);
        $this->assertSame(0, (int) $user->kyc_status);

        $this->actingAsApi($user)
            ->postJson('/api/verify-aadhar-card-otp', [
                'aadhar_card_kyc_request_id' => '999',
                'otp' => '123456',
            ])
            ->assertOk()
            ->assertJson(['status' => false, 'message' => 'Please request a new Aadhaar OTP.']);

        $this->actingAsApi($user)
            ->postJson('/api/verify-aadhar-card-otp', [
                'aadhar_card_kyc_request_id' => '100000',
                'otp' => '123456',
            ])
            ->assertOk()
            ->assertJson(['status' => true, 'message' => 'Congratulations, kyc verified!']);

        $user->refresh();
        $this->assertSame(1, (int) $user->kyc_status);
        $this->assertNull($user->aadhar_kyc_request_id);
    }

    public function test_failed_otp_does_not_approve_kyc(): void
    {
        $user = $this->makeUser([
            'document_id' => self::AADHAAR,
            'aadhar_kyc_request_id' => '100000',
        ]);
        $this->saveSettings(['kyc_method' => 'quickekyc', 'quickekyc_api_key' => 'quickekyc-key']);
        $this->app->instance(QuickEkycAadhaarService::class, new class extends QuickEkycAadhaarService
        {
            public function submitOtp(string $requestId, string $otp): object
            {
                return (object) [
                    'status' => true,
                    'data' => (object) [
                        'status' => 'error',
                        'message' => 'Invalid OTP',
                    ],
                ];
            }
        });

        $this->actingAsApi($user)
            ->postJson('/api/verify-aadhar-card-otp', [
                'aadhar_card_kyc_request_id' => '100000',
                'otp' => '000000',
            ])
            ->assertOk()
            ->assertJson(['status' => false, 'message' => 'Invalid OTP']);

        $this->assertSame(0, (int) $user->fresh()->kyc_status);
    }

    public function test_otp_cannot_approve_an_aadhaar_already_used_by_digilocker(): void
    {
        $this->makeUser([
            'kyc_status' => 1,
            'document_id' => 'XXXXXXXX1234',
        ]);
        $user = $this->makeUser();
        $this->saveSettings(['kyc_method' => 'quickekyc', 'quickekyc_api_key' => 'quickekyc-key']);
        $this->fakeOtpService(self::AADHAAR);

        $this->actingAsApi($user)
            ->postJson('/api/update-kyc', ['document_type_id' => 1, 'document_id' => self::AADHAAR])
            ->assertOk()
            ->assertJson(['status' => false]);

        $this->assertSame(0, (int) $user->fresh()->kyc_status);
    }

    public function test_manual_submit_waits_for_admin_and_reject_allows_another_submit(): void
    {
        Storage::fake('public');
        $user = $this->makeUser();
        $admin = $this->makeAdmin();
        $this->saveSettings(['kyc_method' => 'manual', 'kyc_manual_enabled' => 1]);

        $this->actingAsApi($user)
            ->post('/api/submit-manual-kyc', [
                'document_id' => self::AADHAAR,
                'kyc_document_front' => UploadedFile::fake()->create('front.jpg', 20, 'image/jpeg'),
                'kyc_document_back' => UploadedFile::fake()->create('back.jpg', 20, 'image/jpeg'),
            ])
            ->assertOk()
            ->assertJson(['status' => true, 'kyc_under_review' => true]);

        $user->refresh();
        $this->assertSame(3, (int) $user->kyc_status);

        $this->actingAs($admin, 'admin')
            ->post('/admin/kyc-manual/'.$user->id.'/reject', ['remark' => 'Photo is unclear'])
            ->assertRedirect();

        $user->refresh();
        $this->assertSame(2, (int) $user->kyc_status);
        $this->assertSame('Photo is unclear', $user->kyc_review_remark);

        $this->actingAsApi($user)
            ->post('/api/submit-manual-kyc', [
                'document_id' => self::AADHAAR,
                'kyc_document_front' => UploadedFile::fake()->create('front.jpg', 20, 'image/jpeg'),
                'kyc_document_back' => UploadedFile::fake()->create('back.jpg', 20, 'image/jpeg'),
            ])
            ->assertOk()
            ->assertJson(['status' => true, 'kyc_under_review' => true]);

        $this->actingAs($admin, 'admin')
            ->post('/admin/kyc-manual/'.$user->id.'/approve')
            ->assertRedirect();

        $this->assertSame(1, (int) $user->fresh()->kyc_status);
    }

    public function test_manual_approve_requires_both_photos_and_a_unique_aadhaar(): void
    {
        $admin = $this->makeAdmin();
        $this->makeUser(['kyc_status' => 1, 'document_id' => self::AADHAAR]);
        $pending = $this->makeUser([
            'kyc_status' => 3,
            'document_id' => self::AADHAAR,
            'kyc_document_front' => 'front.jpg',
            'kyc_document_back' => 'back.jpg',
        ]);

        $this->actingAs($admin, 'admin')
            ->from('/admin/kyc-manual')
            ->post('/admin/kyc-manual/'.$pending->id.'/approve')
            ->assertRedirect('/admin/kyc-manual');

        $this->assertSame(3, (int) $pending->fresh()->kyc_status);

        $missingPhotos = $this->makeUser([
            'kyc_status' => 3,
            'document_id' => '345678912345',
        ]);

        $this->actingAs($admin, 'admin')
            ->post('/admin/kyc-manual/'.$missingPhotos->id.'/approve')
            ->assertRedirect();

        $this->assertSame(3, (int) $missingPhotos->fresh()->kyc_status);
    }

    public function test_digilocker_pending_does_not_approve_and_verified_result_does(): void
    {
        $user = $this->makeUser(['mobile' => '9876543210']);
        $this->saveSettings([
            'kyc_method' => 'apisathi',
            'kyc_manual_enabled' => 0,
            'apisathi_api_key' => 'live_testsathi1',
        ]);

        Http::fake([
            'https://apisathi.in/gw/v1/aadhaar-digilocker-init-v1/' => Http::response([
                'verified' => true,
                'transaction_id' => '873585497344017339',
                'kyc_url' => 'https://digilocker.example/start',
            ], 200),
            'https://apisathi.in/gw/v1/aadhaar-digilocker-fetch-v1/' => Http::sequence()
                ->push(['error' => ['message' => 'The given transaction id for digilocker is not success']], 422)
                ->push([
                    'verified' => false,
                    'status' => 's',
                    'masked_aadhaar' => 'XXXXXXXX1234',
                    'name' => 'RAHUL VERMA',
                ], 200)
                ->push([
                    'verified' => true,
                    'status' => 's',
                    'masked_aadhaar' => 'XXXXXXXX1234',
                    'name' => 'RAHUL VERMA',
                ], 200),
        ]);

        $this->actingAsApi($user)
            ->postJson('/api/start-digilocker-kyc')
            ->assertOk()
            ->assertJson([
                'status' => true,
                'kyc_url' => 'https://digilocker.example/start',
                'transaction_id' => '873585497344017339',
            ]);

        $this->actingAsApi($user)
            ->postJson('/api/fetch-digilocker-kyc')
            ->assertOk()
            ->assertJson(['status' => true, 'kyc_pending' => true]);
        $this->assertSame(0, (int) $user->fresh()->kyc_status);

        $this->actingAsApi($user)
            ->postJson('/api/fetch-digilocker-kyc')
            ->assertOk()
            ->assertJson(['status' => false]);
        $this->assertSame(0, (int) $user->fresh()->kyc_status);

        $this->actingAsApi($user)
            ->postJson('/api/fetch-digilocker-kyc')
            ->assertOk()
            ->assertJson(['status' => true, 'message' => 'Congratulations, kyc verified!']);

        $user->refresh();
        $this->assertSame(1, (int) $user->kyc_status);
        $this->assertSame('XXXXXXXX1234', $user->document_id);
    }

    public function test_digilocker_rejects_an_aadhaar_already_verified_with_the_full_number(): void
    {
        $this->makeUser(['kyc_status' => 1, 'document_id' => self::AADHAAR]);
        $user = $this->makeUser([
            'mobile' => '9876543210',
            'aadhar_kyc_request_id' => '873585497344017339',
        ]);
        $this->saveSettings([
            'kyc_method' => 'apisathi',
            'apisathi_api_key' => 'live_testsathi1',
        ]);

        Http::fake([
            'https://apisathi.in/gw/v1/aadhaar-digilocker-fetch-v1/' => Http::response([
                'verified' => true,
                'masked_aadhaar' => 'XXXXXXXX1234',
                'name' => 'RAHUL VERMA',
            ], 200),
        ]);

        $this->actingAsApi($user)
            ->postJson('/api/fetch-digilocker-kyc')
            ->assertOk()
            ->assertJson(['status' => false, 'message' => 'This Aadhaar is already approved for another user.']);

        $this->assertSame(0, (int) $user->fresh()->kyc_status);
    }

    public function test_admin_can_save_each_method_and_a_blank_key_keeps_the_saved_key(): void
    {
        $admin = $this->makeAdmin();
        $this->saveSettings([
            'kyc_method' => 'quickekyc',
            'quickekyc_api_key' => 'saved-quick-key',
            'apisathi_api_key' => 'live_savedkey1',
        ]);

        $this->actingAs($admin, 'admin')
            ->get('/admin/kyc-settings')
            ->assertOk()
            ->assertSee('QuickeKYC')
            ->assertSee('API Sathi')
            ->assertSee('Manual KYC')
            ->assertDontSee('saved-quick-key')
            ->assertDontSee('live_savedkey1');

        foreach (['apisathi', 'manual', 'quickekyc'] as $method) {
            $this->actingAs($admin, 'admin')
                ->post('/admin/kyc-settings', [
                    'kyc_method' => $method,
                    'kyc_enabled' => '1',
                    'kyc_show_in_profile' => '1',
                ])
                ->assertRedirect('/admin/kyc-settings');

            Cache::flush();
            $setting = SiteSetting::first();
            $this->assertSame($method, $setting->kyc_method);
            $this->assertSame($method === 'manual' ? 1 : 0, (int) $setting->kyc_manual_enabled);
            $this->assertSame('saved-quick-key', $setting->quickekyc_api_key);
            $this->assertSame('live_savedkey1', $setting->apisathi_api_key);
        }
    }

    public function test_admin_cannot_turn_on_an_automatic_method_without_its_key(): void
    {
        $admin = $this->makeAdmin();
        $this->saveSettings([
            'kyc_method' => 'manual',
            'kyc_manual_enabled' => 1,
            'quickekyc_api_key' => null,
            'apisathi_api_key' => null,
        ]);
        putenv('QUICKY_EKYC_API');
        putenv('API_SATHI_KEY');
        $_ENV['QUICKY_EKYC_API'] = '';
        $_ENV['API_SATHI_KEY'] = '';
        $_SERVER['QUICKY_EKYC_API'] = '';
        $_SERVER['API_SATHI_KEY'] = '';

        $this->actingAs($admin, 'admin')
            ->from('/admin/kyc-settings')
            ->post('/admin/kyc-settings', [
                'kyc_method' => 'quickekyc',
                'kyc_enabled' => '1',
            ])
            ->assertRedirect('/admin/kyc-settings')
            ->assertSessionHasErrors('quickekyc_api_key');

        $this->actingAs($admin, 'admin')
            ->from('/admin/kyc-settings')
            ->post('/admin/kyc-settings', [
                'kyc_method' => 'apisathi',
                'kyc_enabled' => '1',
                'apisathi_api_key' => 'live_newkey99',
            ])
            ->assertRedirect('/admin/kyc-settings');

        Cache::flush();
        $this->assertSame('apisathi', SiteSetting::first()->kyc_method);
        $this->assertSame('live_newkey99', SiteSetting::first()->apisathi_api_key);
    }

    public function test_digilocker_service_treats_an_unfinished_transaction_as_pending(): void
    {
        $this->saveSettings(['apisathi_api_key' => 'live_testsathi1']);
        Http::fake([
            'https://apisathi.in/gw/v1/aadhaar-digilocker-fetch-v1/' => Http::response([
                'error' => ['message' => 'The given transaction id for digilocker is not success'],
            ], 422),
        ]);

        $result = app(ApiSathiDigilockerService::class)->fetch('873585497344017339');

        $this->assertFalse($result['ok']);
        $this->assertTrue($result['pending']);
    }

    private function actingAsApi(User $user)
    {
        return $this->actingAs($user, 'api')->withHeader('Api-Key', 'kyc-test-key');
    }

    private function fakeOtpService(string $aadhaar): void
    {
        $masked = 'XXXXXXXX'.substr($aadhaar, -4);
        $this->app->instance(QuickEkycAadhaarService::class, new class($masked) extends QuickEkycAadhaarService
        {
            public function __construct(private string $masked)
            {
            }

            public function generateOtp(string $aadhaarNumber): object
            {
                return (object) [
                    'status' => true,
                    'data' => (object) [
                        'status' => 'success',
                        'request_id' => 100000,
                    ],
                ];
            }

            public function submitOtp(string $requestId, string $otp): object
            {
                return (object) [
                    'status' => true,
                    'data' => (object) [
                        'status' => 'success',
                        'data' => (object) [
                            'full_name' => 'RAHUL VERMA',
                            'aadhaar_number' => $this->masked,
                            'dob' => '1990-04-12',
                        ],
                    ],
                ];
            }
        });
    }

    private function makeUser(array $overrides = []): User
    {
        $id = (int) DB::table('users')->max('id') + 1;

        return User::query()->create(array_merge([
            'uid' => 'KYC'.$id.uniqid(),
            'name' => 'KYC User',
            'email' => 'kyc'.$id.uniqid().'@example.com',
            'mobile' => '9876543210',
            'password' => 'secret',
            'status' => 1,
            'is_mobile_verified' => 1,
            'kyc_status' => 0,
        ], $overrides));
    }

    private function makeAdmin(): Administrator
    {
        return Administrator::query()->create([
            'name' => 'KYC Admin',
            'role_id' => 1,
            'username' => 'kycadmin',
            'email' => 'kyc-admin@example.com',
            'mobile' => '9999999999',
            'password' => 'secret',
            'status' => 1,
        ]);
    }

    private function saveSettings(array $values): void
    {
        SiteSetting::query()->where('id', 1)->update($values);
        Cache::forget('site_setting');
    }

    private function resetRows(): void
    {
        DB::table('users')->delete();
        DB::table('administrators')->delete();
        DB::table('role_rights')->delete();
        DB::table('modules')->delete();
        DB::table('roles')->delete();
        DB::table('document_types')->delete();
        DB::table('game_challenges')->delete();
        DB::table('commission_history')->delete();

        DB::table('roles')->insert(['id' => 1, 'name' => 'Super Admin']);
        DB::table('modules')->insert([
            ['id' => 1, 'module_name' => 'Site Settings', 'module_code' => 'site_settings', 'status' => 1],
            ['id' => 2, 'module_name' => 'All Users', 'module_code' => 'all_users', 'status' => 1],
            ['id' => 3, 'module_name' => 'KYC Pending', 'module_code' => 'kyc_pending_users', 'status' => 1],
        ]);
        DB::table('role_rights')->insert([
            ['role_id' => 1, 'module_id' => 1, 'rr_create' => 1, 'rr_edit' => 1, 'rr_delete' => 1, 'rr_view' => 1],
            ['role_id' => 1, 'module_id' => 2, 'rr_create' => 1, 'rr_edit' => 1, 'rr_delete' => 1, 'rr_view' => 1],
            ['role_id' => 1, 'module_id' => 3, 'rr_create' => 1, 'rr_edit' => 1, 'rr_delete' => 1, 'rr_view' => 1],
        ]);
        DB::table('document_types')->insert(['id' => 1, 'name' => 'Aadhaar']);

        SiteSetting::query()->updateOrCreate(['id' => 1], [
            'site_name' => 'LudoShree',
            'theme' => json_encode([
                'bg_color_one' => '#123456',
                'bg_color_two' => '#123456',
                'bg_text_color_one' => '#ffffff',
            ]),
            'app_details' => json_encode(['app_version' => '1', 'is_force_update' => '0']),
            'kyc_enabled' => 1,
            'kyc_show_in_profile' => 1,
            'kyc_required_for_deposit' => 0,
            'kyc_required_for_withdrawal' => 0,
            'kyc_manual_enabled' => 0,
            'kyc_method' => 'quickekyc',
            'without_kyc_withdrawal_limit' => 0,
            'quickekyc_api_key' => 'quickekyc-key',
            'apisathi_api_key' => 'live_testsathi1',
        ]);
    }

    private function ensurePassportKeys(): void
    {
        if (is_file(storage_path('oauth-private.key')) && is_file(storage_path('oauth-public.key'))) {
            return;
        }

        $this->artisan('passport:keys', ['--force' => true])->assertSuccessful();
    }

    private function prepareSchema(): void
    {
        Schema::dropIfExists('users');
        Schema::create('users', function ($table) {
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
            $table->unsignedBigInteger('document_type_id')->nullable();
            $table->string('document_id')->nullable();
            $table->string('kyc_document_front')->nullable();
            $table->string('kyc_document_back')->nullable();
            $table->text('aadhaar_card_details')->nullable();
            $table->string('aadhar_kyc_request_id')->nullable();
            $table->string('kyc_method', 20)->nullable();
            $table->timestamp('kyc_submitted_at')->nullable();
            $table->string('kyc_review_remark')->nullable();
            $table->unsignedTinyInteger('is_cashier')->default(0);
            $table->timestamps();
        });

        Schema::dropIfExists('site_settings');
        Schema::create('site_settings', function ($table) {
            $table->id();
            $table->string('site_name')->nullable();
            $table->text('theme')->nullable();
            $table->text('app_details')->nullable();
            $table->text('socialLinks')->nullable();
            $table->string('logo')->nullable();
            $table->string('fav_icon')->nullable();
            $table->string('apk_file')->nullable();
            $table->string('deposit_scanner_img')->nullable();
            $table->string('deposit_issue_support_mobile')->nullable();
            $table->string('game_play_issue_support_mobile')->nullable();
            $table->string('telegram_support')->nullable();
            $table->string('email')->nullable();
            $table->text('important_notification')->nullable();
            $table->string('without_kyc_withdrawal_limit')->nullable();
            $table->unsignedTinyInteger('kyc_enabled')->nullable();
            $table->unsignedTinyInteger('kyc_show_in_profile')->nullable();
            $table->unsignedTinyInteger('kyc_required_for_deposit')->nullable();
            $table->unsignedTinyInteger('kyc_required_for_withdrawal')->nullable();
            $table->unsignedTinyInteger('kyc_manual_enabled')->nullable();
            $table->string('kyc_method', 20)->nullable();
            $table->text('quickekyc_api_key')->nullable();
            $table->text('apisathi_api_key')->nullable();
            $table->timestamps();
        });

        foreach ([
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
            'document_types' => function ($table) {
                $table->id();
                $table->string('name')->nullable();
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
        ] as $name => $definition) {
            Schema::dropIfExists($name);
            Schema::create($name, $definition);
        }
    }
}
