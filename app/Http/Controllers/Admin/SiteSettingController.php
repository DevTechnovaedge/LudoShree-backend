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
            $request['apk_file']                    =  uploadFile('site_apk_file', 'site/apk');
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
        $update_array = $request->except(array_merge(self::PAYMENT_FIELDS, [
            'withdrawal_methods_present',
            'withdrawal_upi_enabled',
            'withdrawal_bank_enabled',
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

        if ($request->boolean('withdrawal_methods_present')) {
            $availability = app(\App\Services\WithdrawalAvailability::class);
            $choice = strtolower(trim((string) $request->input('withdrawal_methods', '')));
            $methods = $choice !== ''
                ? $availability->saveChoice($choice)
                : $availability->saveMethods(
                    $request->boolean('withdrawal_upi_enabled'),
                    $request->boolean('withdrawal_bank_enabled')
                );
            if (! $methods['ok']) {
                return back()->withInput()->withErrors(['withdrawal_upi_enabled' => $methods['message']]);
            }
        }

        $sitesetting->update($update_array);
        Cache::forget('site_setting');

        return redirect()->route('admin::sitesettings.index')->with('back_msg', "Site Setting updated successfully.");
    }


}