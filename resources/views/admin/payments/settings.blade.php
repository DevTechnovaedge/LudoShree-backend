@extends('admin.app')

@section('content')
<section class="content">
    <div class="container-fluid">
        <div class="card mt-4">
            <div class="card-header bg-theme">
                <h5 class="m-0 text-white">Payment Gateways</h5>
            </div>
            <div class="card-body">
                <h4 class="mb-1">Manage deposit methods</h4>
                <p class="text-muted">Turn on every method you want available. Older app versions keep using the default method. The new app lets the user pick from the methods that are on.</p>

                @if(session()->has('back_msg'))
                    <div class="alert alert-success">{{ session()->get('back_msg') }}</div>
                @endif
                @if($errors->any())
                    <div class="alert alert-danger">{{ $errors->first() }}</div>
                @endif

                <div class="alert alert-info">
                    IMB Pay webhook URL (paste this in the IMB dashboard):
                    <strong>{{ $webhookUrl }}</strong>
                    <div class="small mt-1">The wallet is credited only after IMB confirms the order amount. A webhook alone does not add coins.</div>
                </div>

                <form method="post" action="{{ url('admin/payment-settings') }}">
                    @csrf

                    <div class="row">
                        @foreach($gateways as $id)
                            @php
                                $isOn = in_array($id, old('enabled_gateways', $enabled), true);
                                $isDefault = old('default_gateway', $defaultGateway) === $id;
                            @endphp
                            <div class="col-md-6 col-xl-4 mb-3">
                                <div class="pay-card {{ $isOn ? 'is-on' : '' }}">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <div class="pay-name">{{ \App\Services\PaymentGatewayCatalog::label($id) }}</div>
                                            <div class="pay-state">{{ $ready[$id] ? 'Ready' : 'Needs credentials' }}</div>
                                        </div>
                                        <label class="mb-0">
                                            <input type="checkbox" name="enabled_gateways[]" value="{{ $id }}" {{ $isOn ? 'checked' : '' }}>
                                            On
                                        </label>
                                    </div>
                                    <label class="pay-default mt-3 mb-0">
                                        <input type="radio" name="default_gateway" value="{{ $id }}" {{ $isDefault ? 'checked' : '' }}>
                                        Default for older apps
                                    </label>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <h6 class="mt-2">Credentials</h6>
                    <p class="text-muted small">Leave a field blank to keep the saved value. Saved secrets are not shown again.</p>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="imbpay_api_token">IMB Pay API token</label>
                                <input type="password" class="form-control" id="imbpay_api_token" name="imbpay_api_token" autocomplete="new-password" placeholder="{{ $imbSaved ? 'Saved: '.$imbMask.' — paste a new token to replace it' : 'Paste the token from IMB API Account Settings' }}">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="upigateway_api_key">UPI Gateway API key</label>
                                <input type="password" class="form-control" id="upigateway_api_key" name="upigateway_api_key" autocomplete="new-password" placeholder="{{ filled($setting->upigateway_api_key) ? 'Saved — paste a new key to replace it' : 'Paste UPI Gateway key' }}">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="cashfree_api_key">Cashfree API key</label>
                                <input type="password" class="form-control" id="cashfree_api_key" name="cashfree_api_key" autocomplete="new-password" placeholder="{{ filled($setting->cashfree_api_key) ? 'Saved — paste a new key to replace it' : 'Paste Cashfree key' }}">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="cashfree_api_secret">Cashfree API secret</label>
                                <input type="password" class="form-control" id="cashfree_api_secret" name="cashfree_api_secret" autocomplete="new-password" placeholder="{{ filled($setting->cashfree_api_secret) ? 'Saved — paste a new secret to replace it' : 'Paste Cashfree secret' }}">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="rozarpay_api_key">Razorpay API key</label>
                                <input type="password" class="form-control" id="rozarpay_api_key" name="rozarpay_api_key" autocomplete="new-password" placeholder="{{ filled($setting->rozarpay_api_key) ? 'Saved — paste a new key to replace it' : 'Paste Razorpay key' }}">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="rozarpay_api_secret">Razorpay API secret</label>
                                <input type="password" class="form-control" id="rozarpay_api_secret" name="rozarpay_api_secret" autocomplete="new-password" placeholder="{{ filled($setting->rozarpay_api_secret) ? 'Saved — paste a new secret to replace it' : 'Paste Razorpay secret' }}">
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-success px-4">Save payment methods</button>
                </form>
            </div>
        </div>
    </div>
</section>
@endsection

@section('style')
<style>
    .pay-card { border: 1px solid #dee2e6; border-radius: 12px; padding: 16px; background: #fff; min-height: 132px; }
    .pay-card.is-on { border-color: #28a745; background: #f4fbf6; }
    .pay-name { font-size: 18px; font-weight: 700; }
    .pay-state { font-size: 12px; font-weight: 700; color: #6c757d; margin-top: 4px; }
    .pay-default { display: block; font-size: 13px; cursor: pointer; }
</style>
@endsection

@section('script')
<script>
    function syncPayCards() {
        document.querySelectorAll('.pay-card').forEach(function (card) {
            var box = card.querySelector('input[type=checkbox]');
            card.classList.toggle('is-on', box && box.checked);
        });
    }
    document.querySelectorAll('.pay-card input').forEach(function (input) {
        input.addEventListener('change', syncPayCards);
    });
    syncPayCards();
</script>
@endsection
