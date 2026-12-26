<?php

namespace Tests\Feature;

use App\Models\Administrator;
use App\Models\SiteSetting;
use App\Services\ApkRelease;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Concerns\BuildsAdminTestDatabase;
use Tests\TestCase;
use ZipArchive;

class AdminApkUploadTest extends TestCase
{
    use BuildsAdminTestDatabase;

    private string $temp;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.mysql.database' => 'laravel_kyc_test']);
        DB::purge('mysql');
        DB::reconnect('mysql');
        $this->prepareSchema();
        Cache::flush();

        $this->temp = sys_get_temp_dir().'/apk-test-'.bin2hex(random_bytes(6));
        mkdir($this->temp, 0775, true);
        config(['filesystems.apk_releases_root' => $this->temp.'/releases']);

        DB::table('site_settings')->update([
            'app_details' => json_encode(['app_version' => '1.7.7', 'is_force_update' => 1]),
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->temp);
        config(['database.connections.mysql.database' => env('DB_DATABASE', 'laravel')]);
        DB::purge('mysql');
        Cache::flush();
        parent::tearDown();
    }

    private function fixture(string $version = '1.7.8'): string
    {
        $source = public_path('assets/apk/merifactory.apk');
        $handle = fopen($source, 'rb');
        $size = filesize($source);
        fseek($handle, $size - 65557);
        $tail = stream_get_contents($handle);
        $eocd = strrpos($tail, "PK\x05\x06");
        $cd = unpack('V', substr($tail, $eocd + 16, 4))[1];
        fseek($handle, $cd - 24);
        $blockSize = unpack('P', fread($handle, 8))[1];
        fseek($handle, $cd - $blockSize - 8);
        $signing = fread($handle, $blockSize + 8);
        fclose($handle);

        $zip = new ZipArchive;
        $zip->open($source);
        $manifest = $zip->getFromName('AndroidManifest.xml');
        $zip->close();

        $current = trim(file_get_contents(public_path('assets/apk/APP_VERSION')));
        $manifest = str_replace(
            [$current, mb_convert_encoding($current, 'UTF-16LE', 'UTF-8')],
            [$version, mb_convert_encoding($version, 'UTF-16LE', 'UTF-8')],
            $manifest
        );

        $path = $this->temp.'/'.bin2hex(random_bytes(4)).'.apk';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('AndroidManifest.xml', $manifest);
        $zip->addFromString('classes.dex', str_repeat('x', 2 * 1024 * 1024 + 123));
        $zip->close();

        $data = file_get_contents($path);
        $end = strrpos($data, "PK\x05\x06");
        $central = unpack('V', substr($data, $end + 16, 4))[1];
        $footer = substr($data, $end);
        $footer = substr_replace($footer, pack('V', $central + strlen($signing)), 16, 4);
        file_put_contents($path, substr($data, 0, $central).$signing.substr($data, $central, $end - $central).$footer);

        return $path;
    }

    private function upload(string $path): string
    {
        $start = $this->postJson('/admin/apk-uploads', [
            'filename' => 'latest.apk',
            'size' => filesize($path),
        ])->assertOk()->json();

        $handle = fopen($path, 'rb');
        for ($i = 0; $i < $start['chunks']; $i++) {
            $part = $this->temp.'/chunk-'.$i;
            file_put_contents($part, fread($handle, $start['chunk_size']));
            $this->post('/admin/apk-uploads/'.$start['id'].'/chunks', [
                'index' => $i,
                'chunk' => new UploadedFile($part, 'chunk.bin', 'application/octet-stream', null, true),
            ], ['Accept' => 'application/json'])->assertOk();
        }
        fclose($handle);

        return $start['id'];
    }

    public function test_admin_uploads_apk_in_parts_and_users_download_it(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin');
        $path = $this->fixture('1.7.8');

        $this->get('/admin/sitesettings')->assertOk()->assertSee('apk-upload-progress', false);

        $id = $this->upload($path);
        $this->postJson("/admin/apk-uploads/$id/finish")->assertOk()->assertJsonPath('version', '1.7.8');

        // Uploading alone does not replace the public download until settings are saved.
        $this->assertNull(app(ApkRelease::class)->activeUpload());

        $this->put('/admin/sitesettings/1', [
            'site_name' => 'Ludo Shree',
            'apk_upload_id' => $id,
            'app_details' => ['app_version' => '9.9.9', 'is_force_update' => '1'],
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin::sitesettings.index'));

        $setting = SiteSetting::first();
        $this->assertSame('1.7.8', $setting->requiredAppVersion());
        $this->assertTrue($setting->forceUpdateEnabled());
        $active = app(ApkRelease::class)->activeUpload($setting);
        $this->assertNotNull($active);
        $this->assertSame(hash_file('sha256', $path), hash_file('sha256', $active['path']));

        $download = $this->get('/download-apk/file')->assertOk();
        $this->assertSame($active['path'], $download->baseResponse->getFile()->getPathname());
        $this->get('/download-apk')->assertOk()->assertSee('Install the latest Ludo Shree 1.7.8');
        $this->assertSame('1.7.8', trim($this->get('/download-apk/version')->getContent()));

        // Saving other settings keeps the uploaded APK.
        $this->put('/admin/sitesettings/1', [
            'site_name' => 'Ludo Shree',
            'app_details' => ['app_version' => '1.7.8', 'is_force_update' => '0'],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $setting = SiteSetting::first();
        $this->assertSame($active['file'], app(ApkRelease::class)->activeUpload($setting)['file']);
        $this->assertFalse($setting->forceUpdateEnabled());
    }

    public function test_incomplete_invalid_and_older_uploads_do_not_replace_current_apk(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin');

        $start = $this->postJson('/admin/apk-uploads', ['filename' => 'latest.apk', 'size' => 100])->assertOk()->json();
        $this->postJson('/admin/apk-uploads/'.$start['id'].'/finish')->assertStatus(422);

        $invalid = $this->temp.'/invalid.apk';
        file_put_contents($invalid, str_repeat('a', 100));
        $id = $this->upload($invalid);
        $this->postJson("/admin/apk-uploads/$id/finish")->assertStatus(422);

        $older = $this->upload($this->fixture('1.7.5'));
        $this->postJson("/admin/apk-uploads/$older/finish")->assertStatus(422);
        $this->put('/admin/sitesettings/1', [
            'site_name' => 'Ludo Shree',
            'apk_upload_id' => $older,
        ])->assertSessionHasErrors('site_apk_file');

        $this->assertNull(app(ApkRelease::class)->activeUpload());
        $this->assertSame('1.7.7', SiteSetting::first()->requiredAppVersion());
        $download = $this->get('/download-apk/file')->assertOk();
        $this->assertSame(public_path('assets/apk/merifactory.apk'), $download->baseResponse->getFile()->getPathname());
    }

    public function test_only_authorized_admin_can_upload_apk(): void
    {
        $this->postJson('/admin/apk-uploads', ['filename' => 'latest.apk', 'size' => 100])->assertUnauthorized();

        $admin = $this->makeAdmin();
        $this->actingAs($admin, 'admin');
        $start = $this->postJson('/admin/apk-uploads', ['filename' => 'latest.apk', 'size' => 100])->assertOk()->json();

        $other = Administrator::query()->create([
            'name' => 'Other Admin',
            'role_id' => 1,
            'username' => 'otheradmin',
            'email' => 'other-admin@example.com',
            'mobile' => '9999999998',
            'password' => 'secret',
            'status' => 1,
        ]);
        $this->actingAs($other, 'admin');
        $this->postJson('/admin/apk-uploads/'.$start['id'].'/finish')->assertForbidden();

        DB::table('role_rights')->where('module_id', 1)->update(['rr_edit' => 0]);
        Cache::flush();
        $this->postJson('/admin/apk-uploads', ['filename' => 'latest.apk', 'size' => 100])->assertForbidden();
    }

    public function test_oversized_settings_request_shows_a_readable_error(): void
    {
        $this->call('POST', '/admin/sitesettings/1', [], [], [], [
            'CONTENT_LENGTH' => 100 * 1024 * 1024,
            'CONTENT_TYPE' => 'multipart/form-data; boundary=test',
        ])->assertStatus(413)->assertSee('Return to app settings');
    }
}
