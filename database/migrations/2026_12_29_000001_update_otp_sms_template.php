<?php

use App\Services\SmsService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One-time switch of the admin OTP / SMS settings to the latest VB HTTP template.
 * Later edits made in admin are kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('site_settings')) {
            return;
        }

        Schema::table('site_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('site_settings', 'sms_otp_provider')) {
                $table->string('sms_otp_provider')->nullable();
            }
            if (! Schema::hasColumn('site_settings', 'sms_vb_api_url_template')) {
                $table->text('sms_vb_api_url_template')->nullable();
            }
        });

        $template = SmsService::defaultVbUrlTemplate();

        if (DB::getDriverName() === 'mysql') {
            $column = DB::selectOne(
                'SELECT CHARACTER_MAXIMUM_LENGTH AS len FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                ['site_settings', 'sms_vb_api_url_template']
            );
            if ($column && $column->len !== null && (int) $column->len < strlen($template)) {
                DB::statement('ALTER TABLE site_settings MODIFY sms_vb_api_url_template TEXT NULL');
            }
        }

        foreach (DB::table('site_settings')->get(['id', 'sms_otp_provider', 'sms_vb_api_url_template']) as $row) {
            $this->report('OTP settings before: '.$this->describe($row->sms_otp_provider, $row->sms_vb_api_url_template, $template));
        }

        DB::table('site_settings')->update([
            'sms_otp_provider' => SmsService::OTP_PROVIDER_VB_HTTP,
            'sms_vb_api_url_template' => $template,
        ]);
        Cache::forget('site_setting');

        foreach (DB::table('site_settings')->get(['id', 'sms_otp_provider', 'sms_vb_api_url_template']) as $row) {
            if ($row->sms_otp_provider !== SmsService::OTP_PROVIDER_VB_HTTP || $row->sms_vb_api_url_template !== $template) {
                throw new RuntimeException('The OTP SMS template was not saved.');
            }
            $this->report('OTP settings after: '.$this->describe($row->sms_otp_provider, $row->sms_vb_api_url_template, $template));
        }
    }

    public function down(): void
    {
        // The previous admin value is not restored.
    }

    /** Summary for the deploy log without the API key or phone number. */
    private function describe(?string $provider, ?string $url, string $expected): string
    {
        $url = trim((string) $url);
        $params = $this->params($url);
        $wanted = $this->params($expected);

        return json_encode([
            'provider' => $provider,
            'host' => $url === '' ? null : parse_url($url, PHP_URL_HOST),
            'path' => $url === '' ? null : parse_url($url, PHP_URL_PATH),
            'params' => array_keys($params),
            'same_apikey' => isset($params['apikey']) && $params['apikey'] === $wanted['apikey'],
            'senderid' => $params['senderid'] ?? null,
            'templateid' => $params['templateid'] ?? null,
            'message' => $params['message'] ?? null,
        ], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function params(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);

        return array_map(fn ($v) => is_string($v) ? $v : '', $params);
    }

    private function report(string $line): void
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            fwrite(STDOUT, PHP_EOL.$line.PHP_EOL);
        }
    }
};
