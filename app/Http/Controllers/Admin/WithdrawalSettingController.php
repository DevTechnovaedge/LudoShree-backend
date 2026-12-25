<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Services\WithdrawalAvailability;
use App\Services\WithdrawalFee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class WithdrawalSettingController extends Controller
{
    public function index(WithdrawalAvailability $availability, WithdrawalFee $fee)
    {
        $this->authorize('permissions', ['site_settings', 'view']);

        return view('admin.withdrawals.settings', [
            'setting' => SiteSetting::firstOrFail(),
            'availability' => $availability,
            'fee' => $fee->current(),
        ]);
    }

    public function update(Request $request, WithdrawalAvailability $availability)
    {
        $this->authorize('permissions', ['site_settings', 'edit']);

        $setting = SiteSetting::firstOrFail();
        $open = $request->boolean('all_withdrawal_status');
        $remark = $availability->cleanRemark((string) $request->input('withdrawal_closed_remark', ''));

        if (! $open && ! $availability->remarkIsUsable($remark)) {
            return back()->withInput()->withErrors([
                'withdrawal_closed_remark' => 'Write the message users will see before turning withdrawals off. It must be 3 to 300 characters.',
            ]);
        }

        $upi = $request->boolean('withdrawal_upi_enabled');
        $bank = $request->boolean('withdrawal_bank_enabled');
        if (! $upi && ! $bank) {
            return back()->withInput()->withErrors([
                'withdrawal_upi_enabled' => 'Tick UPI, bank, or both. At least one withdrawal method must stay on.',
            ]);
        }

        $request->validate([
            'minimum_withdrawal_limit' => ['required', 'numeric', 'min:0'],
            'maximum_withdrawal_limit' => ['required', 'numeric', 'min:0'],
            'without_kyc_withdrawal_limit' => ['required', 'numeric', 'min:0'],
            'withdrawal_fee' => ['required', 'numeric', 'min:0', 'max:100000'],
        ], [
            'withdrawal_fee.required' => 'Enter the withdrawal fee. Use 0 for no fee.',
            'withdrawal_fee.min' => 'The withdrawal fee cannot be negative.',
        ]);

        $minimum = (float) $request->input('minimum_withdrawal_limit');
        $maximum = (float) $request->input('maximum_withdrawal_limit');
        $fee = round((float) $request->input('withdrawal_fee'), 2);
        if ($maximum > 0 && $minimum > $maximum) {
            return back()->withInput()->withErrors(['maximum_withdrawal_limit' => 'Maximum withdrawal must be at least the minimum withdrawal.']);
        }
        if ($fee > 0 && $minimum > 0 && $fee >= $minimum) {
            return back()->withInput()->withErrors(['withdrawal_fee' => 'The withdrawal fee must be less than the minimum withdrawal (₹'.WithdrawalFee::money($minimum).').']);
        }

        $methods = $availability->saveMethods($upi, $bank);
        if (! $methods['ok']) {
            return back()->withInput()->withErrors(['withdrawal_upi_enabled' => $methods['message']]);
        }

        if ($open) {
            $availability->resume();
        } else {
            $availability->pause($remark);
        }

        $update = [
            'minimum_withdrawal_limit' => $minimum,
            'maximum_withdrawal_limit' => $maximum,
            'without_kyc_withdrawal_limit' => (float) $request->input('without_kyc_withdrawal_limit'),
        ];
        if (Schema::hasColumn('site_settings', 'withdrawal_fee')) {
            $update['withdrawal_fee'] = $fee;
        }

        $setting->refresh()->forceFill($update)->save();
        Cache::forget('site_setting');

        return redirect('admin/withdrawal-settings')->with('back_msg', 'Withdrawal settings saved.');
    }
}
