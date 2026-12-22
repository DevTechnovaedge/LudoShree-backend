<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Services\ImbPayService;
use App\Services\PaymentGatewayCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class PaymentSettingController extends Controller
{
    private const SECRET_COLUMNS = [
        'cashfree_api_key',
        'cashfree_api_secret',
        'rozarpay_api_key',
        'rozarpay_api_secret',
        'upigateway_api_key',
        'imbpay_api_token',
    ];

    public function index(PaymentGatewayCatalog $catalog)
    {
        $this->authorize('permissions', ['site_settings', 'view']);

        $setting = SiteSetting::firstOrFail();

        return view('admin.payments.settings', [
            'setting' => $setting,
            'gateways' => PaymentGatewayCatalog::ids(),
            'enabled' => $catalog->enabledIds(),
            'defaultGateway' => $catalog->defaultId(),
            'preselectDefault' => $catalog->preselectsDefault(),
            'ready' => collect(PaymentGatewayCatalog::ids())->mapWithKeys(
                fn (string $id) => [$id => $catalog->isReady($id)]
            ),
            'imbSaved' => ImbPayService::maskToken($setting->imbpay_api_token ?? null) !== '',
            'imbMask' => ImbPayService::maskToken($setting->imbpay_api_token ?? null),
            'webhookUrl' => url('imbpay/webhook'),
        ]);
    }

    public function update(Request $request)
    {
        $this->authorize('permissions', ['site_settings', 'edit']);

        $setting = SiteSetting::firstOrFail();
        $enabled = $request->input('enabled_gateways', []);
        if (! is_array($enabled)) {
            $enabled = [];
        }
        $enabled = array_values(array_unique(array_filter(array_map(
            fn ($id) => is_string($id) ? strtolower(trim($id)) : '',
            $enabled
        ))));

        $default = strtolower(trim((string) $request->input('default_gateway', '')));

        if ($enabled === []) {
            return back()->withInput()->withErrors(['enabled_gateways' => 'Turn on at least one payment method.']);
        }
        foreach ($enabled as $id) {
            if (! in_array($id, PaymentGatewayCatalog::ids(), true)) {
                return back()->withInput()->withErrors(['enabled_gateways' => 'Unknown payment method.']);
            }
        }
        if (! in_array($default, $enabled, true)) {
            return back()->withInput()->withErrors(['default_gateway' => 'The default method must be one of the enabled methods. Older app versions use the default.']);
        }

        $request->validate([
            'upi_id' => ['nullable', 'string', 'max:100'],
            'deposit_scanner_image' => ['nullable', 'image', 'max:4096'],
        ], [
            'deposit_scanner_image.image' => 'The Manual UPI QR must be an image.',
            'deposit_scanner_image.max' => 'The Manual UPI QR image must be under 4 MB.',
        ]);

        $postedToken = trim((string) $request->input('imbpay_api_token', ''));
        if ($postedToken !== '' && ! ImbPayService::tokenLooksValid($postedToken)) {
            return back()->withInput()->withErrors(['imbpay_api_token' => 'IMB Pay token can use letters, numbers, dot, dash, or underscore.']);
        }

        $effective = [];
        $writes = [];
        foreach (self::SECRET_COLUMNS as $column) {
            $posted = trim((string) $request->input($column, ''));
            $saved = trim((string) ($setting->{$column} ?? ''));
            $effective[$column] = $posted !== '' ? $posted : $saved;
            if ($posted !== '') {
                $writes[$column] = $posted;
            }
        }

        foreach ($enabled as $id) {
            if (! $this->readyWith($id, $effective)) {
                return back()->withInput()->withErrors([
                    'enabled_gateways' => PaymentGatewayCatalog::label($id).' needs its API credentials before it can be turned on.',
                ]);
            }
        }

        $update = ['payment_gateway' => $default];
        if ($request->has('preselect_payment_gateway') && Schema::hasColumn('site_settings', 'preselect_payment_gateway')) {
            $update['preselect_payment_gateway'] = $request->boolean('preselect_payment_gateway');
        }
        if (Schema::hasColumn('site_settings', 'enabled_payment_gateways')) {
            $update['enabled_payment_gateways'] = $enabled;
        }
        foreach ($writes as $column => $value) {
            if (Schema::hasColumn('site_settings', $column)) {
                $update[$column] = $value;
            }
        }
        if ($request->has('upi_id')) {
            $update['upi_id'] = trim((string) $request->input('upi_id', ''));
        }
        if ($request->hasFile('deposit_scanner_image')) {
            $update['deposit_scanner_img'] = uploadFile('deposit_scanner_image', 'site/deposit-scanner');
        }

        $setting->update($update);
        Cache::forget('site_setting');

        $note = ($update['preselect_payment_gateway'] ?? true)
            ? 'The app pre-selects the default method.'
            : 'The app shows no method selected; users pick one.';

        return redirect('admin/payment-settings')->with('back_msg', 'Payment methods saved. '.$note.' Older app versions keep using the default method.');
    }

    /**
     * @param  array<string, string>  $secrets
     */
    private function readyWith(string $id, array $secrets): bool
    {
        return match ($id) {
            PaymentGatewayCatalog::MANUAL => true,
            PaymentGatewayCatalog::CASHFREE => $secrets['cashfree_api_key'] !== '' && $secrets['cashfree_api_secret'] !== '',
            PaymentGatewayCatalog::RAZORPAY => $secrets['rozarpay_api_key'] !== '' && $secrets['rozarpay_api_secret'] !== '',
            PaymentGatewayCatalog::UPI => $secrets['upigateway_api_key'] !== '',
            PaymentGatewayCatalog::IMB => $secrets['imbpay_api_token'] !== '',
            default => false,
        };
    }
}
