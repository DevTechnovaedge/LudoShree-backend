@extends('admin.app')

@section('content')
<section class="content">
    <div class="container-fluid">
        <div class="card mt-4">
            <div class="card-header bg-theme d-flex justify-content-between align-items-center">
                <h5 class="m-0 text-white">KYC Settings</h5>
                <a href="{{ url('admin/kyc-manual') }}" class="btn btn-light btn-sm">Manual review{{ $pendingCount ? ' ('.$pendingCount.')' : '' }}</a>
            </div>
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <h4 class="mb-1">Manage KYC</h4>
                        <p class="text-muted mb-0">Choose the method users will see, save the provider key, and set when KYC is required.</p>
                    </div>
                </div>
                @if(session()->has('back_msg'))
                    <div class="alert alert-success">{{ session()->get('back_msg') }}</div>
                @endif
                @if($errors->any())
                    <div class="alert alert-danger">{{ $errors->first() }}</div>
                @endif

                <div class="alert {{ $kycEnabled ? 'alert-success' : 'alert-warning' }}">
                    @if($kycEnabled)
                        KYC is on. Users see only the method selected below.
                    @else
                        KYC is off. Users are not asked to verify, and deposit or withdrawal KYC checks are skipped.
                    @endif
                </div>

                <form method="post" action="{{ url('admin/kyc-settings') }}">
                    @csrf

                    <h6 class="mb-3">1. Choose one KYC method</h6>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="kyc-method-card {{ old('kyc_method', $method) === 'quickekyc' ? 'is-selected' : '' }}" for="kyc_method_quickekyc">
                                <input type="radio" name="kyc_method" id="kyc_method_quickekyc" value="quickekyc" {{ old('kyc_method', $method) === 'quickekyc' ? 'checked' : '' }}>
                                <span class="kyc-method-name">QuickeKYC</span>
                                <span class="kyc-method-tag">Automatic OTP</span>
                                <span class="kyc-method-copy">User enters Aadhaar. OTP goes to the Aadhaar-linked mobile. A correct OTP approves KYC.</span>
                                <span class="kyc-method-status">{{ $quickEkycSaved ? 'Key saved' : 'Key not saved' }}</span>
                            </label>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="kyc-method-card {{ old('kyc_method', $method) === 'apisathi' ? 'is-selected' : '' }}" for="kyc_method_apisathi">
                                <input type="radio" name="kyc_method" id="kyc_method_apisathi" value="apisathi" {{ old('kyc_method', $method) === 'apisathi' ? 'checked' : '' }}>
                                <span class="kyc-method-name">API Sathi</span>
                                <span class="kyc-method-tag">DigiLocker</span>
                                <span class="kyc-method-copy">User opens DigiLocker and verifies Aadhaar there. The app does not ask for an API Sathi OTP.</span>
                                <span class="kyc-method-status">{{ $apiSathiSaved ? 'Key saved' : 'Key not saved' }}</span>
                            </label>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="kyc-method-card {{ old('kyc_method', $method) === 'manual' ? 'is-selected' : '' }}" for="kyc_method_manual">
                                <input type="radio" name="kyc_method" id="kyc_method_manual" value="manual" {{ old('kyc_method', $method) === 'manual' ? 'checked' : '' }}>
                                <span class="kyc-method-name">Manual KYC</span>
                                <span class="kyc-method-tag">Admin review</span>
                                <span class="kyc-method-copy">User uploads Aadhaar front and back photos. KYC stays pending until admin approves.</span>
                                <span class="kyc-method-status">{{ $pendingCount }} waiting</span>
                            </label>
                        </div>
                    </div>

                    <h6 class="mt-2 mb-3">2. Save the key for the automatic methods</h6>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="quickekyc_api_key">QuickeKYC key</label>
                                <input type="password" class="form-control" id="quickekyc_api_key" name="quickekyc_api_key" autocomplete="new-password" placeholder="{{ $quickEkycSaved ? 'Saved: '.$quickEkycMask.' — paste a new key to replace it' : 'Paste QuickeKYC key' }}">
                                <small class="text-muted">Needed when QuickeKYC is selected. Leave blank to keep the saved key.</small>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="apisathi_api_key">API Sathi key</label>
                                <input type="password" class="form-control" id="apisathi_api_key" name="apisathi_api_key" autocomplete="new-password" placeholder="{{ $apiSathiSaved ? 'Saved: '.$apiSathiMask.' — paste a new key to replace it' : 'Paste live_ or test_ key' }}">
                                <small class="text-muted">Needed when API Sathi is selected. Leave blank to keep the saved key.</small>
                            </div>
                        </div>
                    </div>

                    <h6 class="mt-2 mb-3">3. When KYC is required</h6>
                    <div class="kyc-rule-list">
                        <label class="kyc-rule">
                            <input type="checkbox" name="kyc_enabled" value="1" {{ (int) old('kyc_enabled', $sitesetting->kyc_enabled ?? 1) === 1 ? 'checked' : '' }}>
                            <span><strong>KYC enabled</strong><small>Turn this off to hide KYC and skip deposit and withdrawal KYC checks.</small></span>
                        </label>
                        <label class="kyc-rule">
                            <input type="checkbox" name="kyc_show_in_profile" value="1" {{ (int) old('kyc_show_in_profile', $sitesetting->kyc_show_in_profile ?? 1) === 1 ? 'checked' : '' }}>
                            <span><strong>Show KYC in Profile</strong><small>Users can start verification from the Profile screen.</small></span>
                        </label>
                        <label class="kyc-rule">
                            <input type="checkbox" name="kyc_required_for_deposit" value="1" {{ (int) old('kyc_required_for_deposit', $sitesetting->kyc_required_for_deposit ?? 0) === 1 ? 'checked' : '' }}>
                            <span><strong>Require KYC before deposit</strong><small>Deposit stays blocked until KYC is approved.</small></span>
                        </label>
                        <label class="kyc-rule">
                            <input type="checkbox" name="kyc_required_for_withdrawal" value="1" {{ (int) old('kyc_required_for_withdrawal', $sitesetting->kyc_required_for_withdrawal ?? 0) === 1 ? 'checked' : '' }}>
                            <span><strong>Require KYC before every withdrawal</strong><small>If this is off, the existing without-KYC withdrawal limit still applies.</small></span>
                        </label>
                    </div>

                    <button type="submit" class="btn btn-success mt-3 px-4">Save KYC settings</button>
                </form>
            </div>
        </div>
    </div>
</section>
@endsection

@section('style')
<style>
    .kyc-method-card {
        display: block;
        height: 100%;
        border: 1px solid #dee2e6;
        border-radius: 12px;
        padding: 16px;
        cursor: pointer;
        background: #fff;
    }
    .kyc-method-card input { margin-right: 6px; }
    .kyc-method-card.is-selected {
        border-color: #28a745;
        box-shadow: 0 0 0 2px rgba(40, 167, 69, 0.15);
        background: #f4fbf6;
    }
    .kyc-method-name { display: block; font-size: 18px; font-weight: 700; margin-top: 8px; }
    .kyc-method-tag { display: inline-block; margin: 6px 0; padding: 2px 8px; border-radius: 999px; background: #eef2f5; font-size: 12px; }
    .kyc-method-copy { display: block; color: #6c757d; font-size: 13px; line-height: 1.4; min-height: 56px; }
    .kyc-method-status { display: block; margin-top: 8px; font-size: 12px; font-weight: 700; }
    .kyc-rule-list { border: 1px solid #dee2e6; border-radius: 12px; overflow: hidden; }
    .kyc-rule { display: flex; gap: 12px; align-items: flex-start; margin: 0; padding: 12px 14px; border-bottom: 1px solid #eee; cursor: pointer; }
    .kyc-rule:last-child { border-bottom: 0; }
    .kyc-rule small { display: block; color: #6c757d; font-weight: 400; }
</style>
@endsection

@section('script')
<script>
    document.querySelectorAll('.kyc-method-card input').forEach(function (input) {
        input.addEventListener('change', function () {
            document.querySelectorAll('.kyc-method-card').forEach(function (card) {
                card.classList.toggle('is-selected', card.contains(input) && input.checked);
            });
        });
    });
</script>
@endsection
