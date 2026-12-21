<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\ApiSathiKey;
use App\Services\KycPolicy;
use App\Services\QuickEkycKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class KycSettingController extends Controller
{
    public function index()
    {
        $this->authorize('permissions', ['site_settings', 'view']);

        $sitesetting = SiteSetting::firstOrFail();
        $kyc = app(KycPolicy::class);
        $pendingCount = 0;
        if (Schema::hasTable('users') && Schema::hasColumn('users', 'kyc_status')) {
            $pendingCount = User::query()->where('kyc_status', 3)->count();
        }

        return view('admin.kyc.settings', [
            'sitesetting' => $sitesetting,
            'method' => $kyc->method(),
            'kycEnabled' => $kyc->enabled(),
            'pendingCount' => $pendingCount,
            'quickEkycSaved' => QuickEkycKey::masked() !== '',
            'apiSathiSaved' => ApiSathiKey::masked() !== '',
            'quickEkycMask' => QuickEkycKey::masked(),
            'apiSathiMask' => ApiSathiKey::masked(),
        ]);
    }

    public function update(Request $request)
    {
        $this->authorize('permissions', ['site_settings', 'edit']);

        $sitesetting = SiteSetting::firstOrFail();
        $method = strtolower(trim((string) $request->input('kyc_method', '')));
        if (! in_array($method, [KycPolicy::METHOD_QUICKEKYC, KycPolicy::METHOD_APISATHI, KycPolicy::METHOD_MANUAL], true)) {
            return back()->withInput()->withErrors(['kyc_method' => 'Choose QuickeKYC, API Sathi, or Manual KYC.']);
        }

        $update = [];
        foreach (['kyc_enabled', 'kyc_show_in_profile', 'kyc_required_for_deposit', 'kyc_required_for_withdrawal'] as $flag) {
            if (Schema::hasColumn('site_settings', $flag)) {
                $update[$flag] = $request->boolean($flag) ? 1 : 0;
            }
        }
        if (Schema::hasColumn('site_settings', 'kyc_method')) {
            $update['kyc_method'] = $method;
        }
        if (Schema::hasColumn('site_settings', 'kyc_manual_enabled')) {
            $update['kyc_manual_enabled'] = $method === KycPolicy::METHOD_MANUAL ? 1 : 0;
        }

        $quickKey = trim((string) $request->input('quickekyc_api_key', ''));
        if ($quickKey !== '') {
            if (! QuickEkycKey::looksValid($quickKey)) {
                return back()->withInput()->withErrors(['quickekyc_api_key' => 'QuickeKYC key can use letters, numbers, dot, dash, or underscore.']);
            }
            if (Schema::hasColumn('site_settings', 'quickekyc_api_key')) {
                $update['quickekyc_api_key'] = $quickKey;
            }
        }

        $apiSathiKey = trim((string) $request->input('apisathi_api_key', ''));
        if ($apiSathiKey !== '') {
            if (! ApiSathiKey::looksValid($apiSathiKey)) {
                return back()->withInput()->withErrors(['apisathi_api_key' => 'API Sathi key must start with live_ or test_.']);
            }
            if (Schema::hasColumn('site_settings', 'apisathi_api_key')) {
                $update['apisathi_api_key'] = $apiSathiKey;
            }
        }

        $sitesetting->update($update);
        Cache::forget('site_setting');

        return redirect('admin/kyc-settings')->with('back_msg', 'KYC settings saved. The app will use the selected method.');
    }
}
