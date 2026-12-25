@extends('admin.app')

@section('content')
@php
    $open = (int) old('all_withdrawal_status', $availability->isOpen() ? 1 : 0) === 1;
    $upi = (int) old('withdrawal_upi_enabled', $availability->upiEnabled() ? 1 : 0) === 1;
    $bank = (int) old('withdrawal_bank_enabled', $availability->bankEnabled() ? 1 : 0) === 1;
@endphp
<section class="content">
    <div class="container-fluid">
        <div class="wd-set">
            <div class="wd-set-head">
                <div>
                    <h3>Withdrawal settings</h3>
                    <p>These options control new withdrawal requests. Requests already waiting are not changed.</p>
                </div>
                <a href="{{ url('admin/transactions?filter=pending-withdrawals') }}" class="btn btn-outline-success btn-sm">Withdrawal requests</a>
            </div>

            @if(session()->has('back_msg'))
                <div class="alert alert-success">{{ session()->get('back_msg') }}</div>
            @endif
            @if($errors->any())
                <div class="alert alert-danger">{{ $errors->first() }}</div>
            @endif

            <form method="post" action="{{ url('admin/withdrawal-settings') }}">
                @csrf

                <div class="wd-set-card">
                    <h4>Withdrawals</h4>
                    <label class="wd-check">
                        <input type="checkbox" name="all_withdrawal_status" value="1" id="all_withdrawal_status" {{ $open ? 'checked' : '' }}>
                        <span>
                            <b>Allow withdrawal requests</b>
                            <small>Untick to pause new requests. Users will see the message below.</small>
                        </span>
                    </label>
                    <div class="form-group mb-0" id="withdrawal-remark-wrap" {{ $open ? 'hidden' : '' }}>
                        <label for="withdrawal_closed_remark">Message users see while withdrawals are off</label>
                        <input type="text" class="form-control" id="withdrawal_closed_remark" name="withdrawal_closed_remark" maxlength="300" placeholder="e.g. Bank maintenance till 6 PM" value="{{ old('withdrawal_closed_remark', $availability->remark()) }}">
                    </div>
                </div>

                <div class="wd-set-card">
                    <h4>Withdrawal methods</h4>
                    <p class="wd-set-help">Tick what users can use. At least one must stay ticked.</p>
                    <label class="wd-check">
                        <input type="checkbox" name="withdrawal_upi_enabled" value="1" {{ $upi ? 'checked' : '' }}>
                        <span>
                            <b>UPI</b>
                            <small>Users can withdraw to a saved UPI ID.</small>
                        </span>
                    </label>
                    <label class="wd-check">
                        <input type="checkbox" name="withdrawal_bank_enabled" value="1" {{ $bank ? 'checked' : '' }}>
                        <span>
                            <b>Bank account</b>
                            <small>Users can withdraw to a saved bank account.</small>
                        </span>
                    </label>
                </div>

                <div class="wd-set-card">
                    <h4>Amount and fee</h4>
                    <div class="row">
                        <div class="col-md-3 form-group">
                            <label for="minimum_withdrawal_limit">Minimum (₹)</label>
                            <input type="number" min="0" step="any" class="form-control" id="minimum_withdrawal_limit" name="minimum_withdrawal_limit" value="{{ old('minimum_withdrawal_limit', $setting->minimum_withdrawal_limit) }}">
                        </div>
                        <div class="col-md-3 form-group">
                            <label for="maximum_withdrawal_limit">Maximum (₹)</label>
                            <input type="number" min="0" step="any" class="form-control" id="maximum_withdrawal_limit" name="maximum_withdrawal_limit" value="{{ old('maximum_withdrawal_limit', $setting->maximum_withdrawal_limit) }}">
                        </div>
                        <div class="col-md-3 form-group">
                            <label for="without_kyc_withdrawal_limit">Without KYC (₹)</label>
                            <input type="number" min="0" step="any" class="form-control" id="without_kyc_withdrawal_limit" name="without_kyc_withdrawal_limit" value="{{ old('without_kyc_withdrawal_limit', $setting->without_kyc_withdrawal_limit) }}">
                        </div>
                        <div class="col-md-3 form-group">
                            <label for="withdrawal_fee">Fee per request (₹)</label>
                            <input type="number" min="0" step="0.01" class="form-control" id="withdrawal_fee" name="withdrawal_fee" value="{{ old('withdrawal_fee', \App\Services\WithdrawalFee::money((float) $fee)) }}">
                            <small class="text-muted">0 means no fee.</small>
                        </div>
                    </div>
                    <a href="{{ url('admin/kyc-settings') }}">KYC rules for withdrawal are on KYC Settings.</a>
                </div>

                <button type="submit" class="btn btn-success">Save withdrawal settings</button>
            </form>
        </div>
    </div>
</section>
<style>
    .wd-set { max-width: 860px; margin: 18px auto 40px; }
    .wd-set-head { display: flex; justify-content: space-between; gap: 12px; align-items: flex-start; margin-bottom: 16px; }
    .wd-set-head h3 { margin: 0 0 4px; }
    .wd-set-head p, .wd-set-help { margin: 0; color: #5c6b64; }
    .wd-set-card { background: #fff; border: 1px solid #d7eadf; border-radius: 14px; padding: 16px 18px; margin-bottom: 14px; }
    .wd-set-card h4 { margin: 0 0 10px; font-size: 17px; }
    .wd-check { display: flex; gap: 10px; align-items: flex-start; margin: 0 0 12px; cursor: pointer; }
    .wd-check input { width: 18px; height: 18px; margin-top: 3px; }
    .wd-check b { display: block; }
    .wd-check small { display: block; color: #5c6b64; font-weight: 500; }
</style>
<script>
    (function () {
        var box = document.getElementById('all_withdrawal_status');
        var wrap = document.getElementById('withdrawal-remark-wrap');
        if (!box || !wrap) return;
        box.addEventListener('change', function () { wrap.hidden = box.checked; });
    })();
</script>
@endsection
