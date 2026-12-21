<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;

class SiteSettingController extends Controller
{
    public $permission_key              =   "site_settings";

    public function index()
    { 
        $this->authorize('permissions', [$this->permission_key, 'view']);

        $sitesetting = SiteSetting::first();

        // return $sitesetting;
        $sitesetting->address       =   json_decode($sitesetting->address);
        $sitesetting->socialLinks   =   $sitesetting->socialLinks;

        return view("admin.sitesettings.edit",compact('sitesetting'));
    }

    public function update(Request $request, $id)
    {
        $this->authorize('permissions', [$this->permission_key, 'edit']);

        $sitesetting = SiteSetting::findOrFail($id);

            $request['logo']                        =  uploadFile('site_logo', 'site');
            $request['apk_file']                    =  uploadFile('site_apk_file', 'site/apk');
            $request['fav_icon']                    =  uploadFile('site_fav_icon', 'site');
            $request['deposit_scanner_img']         =  uploadFile('site_deposit_scanner_img', 'site/deposit-scanner');
    
            
        $request->validate([
            'site_name'=>'required'
        ]);

        $update_array = $request->all();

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

        unset($update_array['imbpay_api_token'], $update_array['enabled_payment_gateways']);
        $newImbToken = trim((string) $request->input('imbpay_api_token', ''));
        if ($newImbToken !== '') {
            if (! \App\Services\ImbPayService::tokenLooksValid($newImbToken)) {
                return back()->withInput()->withErrors(['imbpay_api_token' => 'IMB Pay token can use letters, numbers, dot, dash, or underscore.']);
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('site_settings', 'imbpay_api_token')) {
                $update_array['imbpay_api_token'] = $newImbToken;
            }
        }

        $sitesetting->update($update_array);
        Cache::forget('site_setting');

        $savedGateway = strtolower(trim((string) ($update_array['payment_gateway'] ?? '')));
        if ($savedGateway !== '') {
            app(\App\Services\PaymentGatewayCatalog::class)->rememberDefault($savedGateway);
            Cache::forget('site_setting');
        }

        return redirect()->route('admin::sitesettings.index')->with('back_msg', "Site Setting updated successfully.");
    }


}