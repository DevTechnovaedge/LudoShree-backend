<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;

class SiteSettingController extends Controller
{
    public $permission_key              =   "site_settings";

    private const PAYMENT_FIELDS = [
        'payment_gateway',
        'enabled_payment_gateways',
        'imbpay_api_token',
        'cashfree_api_key',
        'cashfree_api_secret',
        'rozarpay_api_key',
        'rozarpay_api_secret',
        'upigateway_api_key',
        'upi_id',
        'deposit_scanner_img',
        'site_deposit_scanner_img',
        'old_site_deposit_scanner_img',
    ];

    public function index()
    { 
        $this->authorize('permissions', [$this->permission_key, 'view']);

        $sitesetting = SiteSetting::first();

        // return $sitesetting;
        $sitesetting->address       =   json_decode($sitesetting->address);
        $sitesetting->socialLinks   =   $sitesetting->socialLinks;
        $sitesetting->app_details   =   $sitesetting->normalizedAppDetails();

        $catalog = app(\App\Services\PaymentGatewayCatalog::class);
        $payments = [
            'default' => \App\Services\PaymentGatewayCatalog::label($catalog->defaultId()),
            'enabled' => array_map(
                fn (string $id) => \App\Services\PaymentGatewayCatalog::label($id),
                $catalog->enabledIds()
            ),
        ];

        return view("admin.sitesettings.edit",compact('sitesetting', 'payments'));
    }

    public function update(Request $request, $id)
    {
        $this->authorize('permissions', [$this->permission_key, 'edit']);

        $sitesetting = SiteSetting::findOrFail($id);

            $request['logo']                        =  uploadFile('site_logo', 'site');
            $request->merge(['apk_file' => $sitesetting->apk_file]);
            $request['fav_icon']                    =  uploadFile('site_fav_icon', 'site');
    
            
        $request->validate([
            'site_name'=>'required'
        ]);

        // Turning withdrawals off needs the message users will see in the app.
        $availability = app(\App\Services\WithdrawalAvailability::class);
        $withdrawalRemark = $availability->cleanRemark((string) $request->input('withdrawal_closed_remark', ''));
        if ($request->has('all_withdrawal_status') && (string) $request->input('all_withdrawal_status') === '0' && ! $availability->remarkIsUsable($withdrawalRemark)) {
            return back()->withInput()->withErrors(['withdrawal_closed_remark' => 'Write the message users will see before turning withdrawals off. It must be 3 to 300 characters.']);
        }

        if ($request->has('withdrawal_fee')) {
            $request->validate([
                'withdrawal_fee' => ['required', 'numeric', 'min:0', 'max:100000'],
            ], [
                'withdrawal_fee.required' => 'Enter the withdrawal fee. Use 0 for no fee.',
                'withdrawal_fee.numeric' => 'The withdrawal fee must be a number.',
                'withdrawal_fee.min' => 'The withdrawal fee cannot be negative.',
            ]);
            $fee = round((float) $request->input('withdrawal_fee'), 2);
            $minimum = (float) $request->input('minimum_withdrawal_limit', $sitesetting->minimum_withdrawal_limit ?? 0);
            if ($fee > 0 && $minimum > 0 && $fee >= $minimum) {
                return back()->withInput()->withErrors(['withdrawal_fee' => 'The withdrawal fee must be less than the minimum withdrawal (₹'.\App\Services\WithdrawalFee::money($minimum).').']);
            }
        }

        // Deposit methods, their keys, the manual UPI ID and the QR image are
        // saved only on the Payment Methods page. Ignoring them here stops an
        // old open Settings tab from changing the default gateway or wiping keys.
        // Withdrawal limits, fee, pause, and methods are saved only on
        // Withdrawal Settings. An old Settings tab must not change them.
        $update_array = $request->except(array_merge(self::PAYMENT_FIELDS, [
            'withdrawal_methods_present',
            'withdrawal_upi_enabled',
            'withdrawal_bank_enabled',
            'minimum_withdrawal_limit',
            'maximum_withdrawal_limit',
            'without_kyc_withdrawal_limit',
            'withdrawal_fee',
            'all_withdrawal_status',
            'withdrawal_closed_remark',
        ]));
        if (! \Illuminate\Support\Facades\Schema::hasColumn('site_settings', 'withdrawal_fee')) {
            unset($update_array['withdrawal_fee']);
        } elseif (array_key_exists('withdrawal_fee', $update_array)) {
            $update_array['withdrawal_fee'] = round((float) $update_array['withdrawal_fee'], 2);
        }
        if (! \Illuminate\Support\Facades\Schema::hasColumn('site_settings', 'withdrawal_closed_remark')) {
            unset($update_array['withdrawal_closed_remark']);
        } elseif ($request->has('all_withdrawal_status')) {
            $update_array['withdrawal_closed_remark'] = (string) $request->input('all_withdrawal_status') === '0'
                ? mb_substr($withdrawalRemark, 0, 300)
                : null;
        } else {
            unset($update_array['withdrawal_closed_remark']);
        }

        // Unchecked boxes are absent from the form post. Only apply them when
        // the KYC section was actually submitted, so an older cached form
        // cannot turn these flags off by accident.
        if ($request->boolean('kyc_settings_present')) {
            foreach (['kyc_enabled', 'kyc_show_in_profile', 'kyc_required_for_deposit', 'kyc_required_for_withdrawal'] as $flag) {
                $update_array[$flag] = $request->boolean($flag) ? 1 : 0;
            }

            $method = strtolower(trim((string) $request->input('kyc_method', '')));
            if (! in_array($method, ['quickekyc', 'apisathi', 'manual'], true)) {
                return back()->withInput()->withErrors(['kyc_method' => 'Choose QuickeKYC, API Sathi, or Manual KYC.']);
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('site_settings', 'kyc_method')) {
                $update_array['kyc_method'] = $method;
            } else {
                unset($update_array['kyc_method']);
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('site_settings', 'kyc_manual_enabled')) {
                $update_array['kyc_manual_enabled'] = $method === 'manual' ? 1 : 0;
            } else {
                unset($update_array['kyc_manual_enabled']);
            }
        }
        unset($update_array['kyc_settings_present'], $update_array['kyc_method_choice']);

        // A blank password field means "keep the saved key". Never write the
        // key into the page, logs, or the app response.
        $newApiSathiKey = trim((string) $request->input('apisathi_api_key', ''));
        unset($update_array['apisathi_api_key']);
        if ($newApiSathiKey !== '') {
            if (! \App\Services\ApiSathiKey::looksValid($newApiSathiKey)) {
                return back()->withInput()->withErrors(['apisathi_api_key' => 'API Sathi key must start with live_ or test_.']);
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('site_settings', 'apisathi_api_key')) {
                $update_array['apisathi_api_key'] = $newApiSathiKey;
            }
        }

        $newQuickEkycKey = trim((string) $request->input('quickekyc_api_key', ''));
        unset($update_array['quickekyc_api_key']);
        if ($newQuickEkycKey !== '') {
            if (! \App\Services\QuickEkycKey::looksValid($newQuickEkycKey)) {
                return back()->withInput()->withErrors(['quickekyc_api_key' => 'QuickeKYC key can use letters, numbers, dot, dash, or underscore.']);
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('site_settings', 'quickekyc_api_key')) {
                $update_array['quickekyc_api_key'] = $newQuickEkycKey;
            }
        }

        $apks = app(\App\Services\ApkRelease::class);
        $uploadPath = null;
        $uploadDir = null;
        $info = null;

        if ($request->filled('apk_upload_id')) {
            $request->validate(['apk_upload_id' => ['required', 'string', 'regex:/^[a-f0-9]{32}$/']]);
            $uploadId = (string) $request->input('apk_upload_id');
            $info = $apks->finish($uploadId);
            $uploadDir = $apks->uploadDir($uploadId);
            $uploadPath = $uploadDir.'/assembled.apk';
        } elseif ($request->files->has('site_apk_file')) {
            $file = $request->file('site_apk_file');
            if (! $file instanceof \Illuminate\Http\UploadedFile || ! $file->isValid()) {
                $apks->fail('The APK upload did not complete. Please select the APK and try again.');
            }
            if (strtolower($file->getClientOriginalExtension()) !== 'apk' || $file->getSize() > \App\Services\ApkRelease::MAX_BYTES) {
                $apks->fail('Please upload an APK file no larger than 300 MB.');
            }
            $uploadPath = $file->getRealPath();
            $info = $apks->inspect($uploadPath);
        }

        unset($update_array['apk_upload_id'], $update_array['site_apk_file'], $update_array['old_site_apk_file']);
        $update_array['apk_file'] = $sitesetting->apk_file;

        $currentDetails = (array) $sitesetting->normalizedAppDetails();
        $details = array_key_exists('app_details', $update_array) && is_array($update_array['app_details'])
            ? $update_array['app_details']
            : $currentDetails;

        // Only the server decides which uploaded APK is active.
        unset($details['uploaded_apk']);
        if (! empty($currentDetails['uploaded_apk'])) {
            $details['uploaded_apk'] = $currentDetails['uploaded_apk'];
        }

        $published = null;
        if ($uploadPath && $info) {
            $apks->assertNotDowngrade($info);
            $published = $apks->publish($uploadPath, $info);
            $details['uploaded_apk'] = $published;
            // Use the version inside the APK so users are never required to install
            // a version that differs from the download.
            $details['app_version'] = $info['version'];
        }

        if ($published || array_key_exists('app_details', $update_array)) {
            $update_array['app_details'] = $details;
        }

        try {
            if (! $sitesetting->update($update_array)) {
                throw new \RuntimeException('Site settings could not be saved.');
            }
        } catch (\Throwable $e) {
            if ($published) {
                @unlink($apks->root().'/published/'.$published['file']);
            }
            throw $e;
        }
        Cache::forget('site_setting');

        if ($published) {
            if ($uploadDir) {
                \Illuminate\Support\Facades\File::deleteDirectory($uploadDir);
            }
            $previous = (array) ($currentDetails['uploaded_apk'] ?? []);
            foreach (glob($apks->root().'/published/admin-*.apk') ?: [] as $old) {
                $name = basename($old);
                if ($name !== $published['file'] && $name !== ($previous['file'] ?? null) && filemtime($old) < time() - 86400) {
                    @unlink($old);
                }
            }
        }

        return redirect()->route('admin::sitesettings.index')->with('back_msg', "Site Setting updated successfully.");
    }


}