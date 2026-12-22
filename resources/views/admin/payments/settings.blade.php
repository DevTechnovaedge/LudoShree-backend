@extends('admin.app')

@section('content')
@php
    $cards = [
        'imbpay' => [
            'title' => 'IMB Pay',
            'badge' => 'New',
            'copy' => 'User pays on the IMB page. Coins are added only after IMB confirms the same amount.',
        ],
        'upigateway' => [
            'title' => 'UPI Gateway',
            'badge' => 'ekqr',
            'copy' => 'User pays with the existing UPI Gateway checkout.',
        ],
        'cashfree' => [
            'title' => 'Cashfree',
            'badge' => 'Cards and UPI',
            'copy' => 'User pays on the Cashfree checkout.',
        ],
        'rozarpay' => [
            'title' => 'Razorpay',
            'badge' => 'Cards and UPI',
            'copy' => 'User pays on the Razorpay checkout.',
        ],
        'manually' => [
            'title' => 'Manual UPI',
            'badge' => 'Admin approval',
            'copy' => 'User uploads a payment screenshot. Coins are added after admin approval.',
        ],
    ];
    $enabledNow = old('enabled_gateways', $enabled);
    $defaultNow = old('default_gateway', $defaultGateway);
    $preselectNow = old('preselect_payment_gateway', ($preselectDefault ?? true) ? '1' : '0') === '1';
@endphp
<section class="content pay-page">
    <div class="container-fluid">
        <div class="pay-hero">
            <div>
                <div class="pay-kicker">Deposits</div>
                <h2>Payment methods</h2>
                <p>Turn on every method users can pay with. The default method is what the current app uses. The new app lets the user choose.</p>
            </div>
            <div class="pay-hero-stat">
                <strong>{{ count($enabled) }}</strong>
                <span>on right now</span>
                <small>Default: {{ \App\Services\PaymentGatewayCatalog::label($defaultGateway) }}</small>
            </div>
        </div>

        @if(session()->has('back_msg'))
            <div class="alert alert-success">{{ session()->get('back_msg') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif

        <form method="post" action="{{ url('admin/payment-settings') }}" id="pay-settings-form" enctype="multipart/form-data">
            @csrf

            <div class="pay-steps">
                <div><b>1</b><span>Paste the key</span></div>
                <div><b>2</b><span>Turn on one or more methods</span></div>
                <div><b>3</b><span>Pick the default</span></div>
                <div><b>4</b><span>Save</span></div>
            </div>

            <div class="pay-preview">
                <div class="pay-preview-head">
                    <strong>Users choose from</strong>
                    <span>The app shows every method that is On, in this order.</span>
                </div>
                <div class="pay-preview-list" id="pay-preview-list">
                    @foreach($cards as $id => $card)
                        <span class="pay-chip {{ in_array($id, $enabledNow, true) ? '' : 'pay-hidden' }}" data-preview="{{ $id }}">
                            {{ $card['title'] }}
                            <em class="{{ $defaultNow === $id ? '' : 'pay-hidden' }}">Default</em>
                        </span>
                    @endforeach
                    <span class="pay-chip-empty {{ count($enabledNow) ? 'pay-hidden' : '' }}" id="pay-preview-empty">Turn on at least one method</span>
                </div>
            </div>

            <label class="pay-preselect" for="preselect_payment_gateway">
                <input type="hidden" name="preselect_payment_gateway" value="0">
                <input type="checkbox" id="preselect_payment_gateway" name="preselect_payment_gateway" value="1" {{ $preselectNow ? 'checked' : '' }}>
                <span>
                    <strong>Pre-select the default method in the app</strong>
                    <small>On: Add Coins opens with the default method already selected. Off: no method is selected and the user must pick one before paying. Older app versions always use the default method.</small>
                </span>
            </label>

            <div class="pay-grid">
                @foreach($cards as $id => $card)
                    @php
                        $isOn = in_array($id, $enabledNow, true);
                        $isDefault = $defaultNow === $id;
                        $isReady = (bool) ($ready[$id] ?? false);
                    @endphp
                    <article class="pay-card {{ $isOn ? 'is-on' : '' }} {{ $id === 'imbpay' ? 'is-imb' : '' }}" data-gateway="{{ $id }}">
                        <div class="pay-card-top">
                            <div class="pay-mark">{{ strtoupper(substr($card['title'], 0, 1)) }}</div>
                            <div class="pay-card-title">
                                <h3>{{ $card['title'] }}</h3>
                                <span class="pay-pill">{{ $card['badge'] }}</span>
                            </div>
                            <label class="pay-switch">
                                <input type="checkbox" name="enabled_gateways[]" value="{{ $id }}" {{ $isOn ? 'checked' : '' }}>
                                <span></span>
                                <em>{{ $isOn ? 'On' : 'Off' }}</em>
                            </label>
                        </div>
                        <p class="pay-copy">{{ $card['copy'] }}</p>
                        <div class="pay-ready {{ $isReady ? 'ok' : 'need' }}">
                            {{ $isReady ? 'Ready to use' : 'Paste the key below, then turn this on' }}
                        </div>

                        @if($id === 'imbpay')
                            <label class="pay-label" for="imbpay_api_token">IMB Pay API token</label>
                            <input type="password" class="form-control" id="imbpay_api_token" name="imbpay_api_token" autocomplete="new-password" placeholder="{{ $imbSaved ? 'Saved: '.$imbMask.' — paste a new token to replace it' : 'Paste token from IMB API Account Settings' }}">
                            <div class="pay-webhook">
                                <span>Webhook URL for the IMB dashboard</span>
                                <div class="pay-webhook-row">
                                    <code id="imb-webhook">{{ $webhookUrl }}</code>
                                    <button type="button" class="btn btn-sm btn-light" id="copy-webhook">Copy</button>
                                </div>
                            </div>
                        @elseif($id === 'upigateway')
                            <label class="pay-label" for="upigateway_api_key">UPI Gateway API key</label>
                            <input type="password" class="form-control" id="upigateway_api_key" name="upigateway_api_key" autocomplete="new-password" placeholder="{{ filled($setting->upigateway_api_key) ? 'Saved — paste a new key to replace it' : 'Paste UPI Gateway key' }}">
                        @elseif($id === 'cashfree')
                            <label class="pay-label" for="cashfree_api_key">Cashfree API key</label>
                            <input type="password" class="form-control mb-2" id="cashfree_api_key" name="cashfree_api_key" autocomplete="new-password" placeholder="{{ filled($setting->cashfree_api_key) ? 'Saved — paste a new key to replace it' : 'Paste Cashfree key' }}">
                            <label class="pay-label" for="cashfree_api_secret">Cashfree API secret</label>
                            <input type="password" class="form-control" id="cashfree_api_secret" name="cashfree_api_secret" autocomplete="new-password" placeholder="{{ filled($setting->cashfree_api_secret) ? 'Saved — paste a new secret to replace it' : 'Paste Cashfree secret' }}">
                        @elseif($id === 'rozarpay')
                            <label class="pay-label" for="rozarpay_api_key">Razorpay API key</label>
                            <input type="password" class="form-control mb-2" id="rozarpay_api_key" name="rozarpay_api_key" autocomplete="new-password" placeholder="{{ filled($setting->rozarpay_api_key) ? 'Saved — paste a new key to replace it' : 'Paste Razorpay key' }}">
                            <label class="pay-label" for="rozarpay_api_secret">Razorpay API secret</label>
                            <input type="password" class="form-control" id="rozarpay_api_secret" name="rozarpay_api_secret" autocomplete="new-password" placeholder="{{ filled($setting->rozarpay_api_secret) ? 'Saved — paste a new secret to replace it' : 'Paste Razorpay secret' }}">
                        @else
                            <label class="pay-label" for="upi_id">UPI ID shown to users</label>
                            <input type="text" class="form-control mb-2" id="upi_id" name="upi_id" maxlength="100" placeholder="example@upi" value="{{ old('upi_id', $setting->upi_id) }}">
                            <label class="pay-label" for="deposit_scanner_image">QR code image</label>
                            <div class="pay-qr">
                                @if(filled($setting->deposit_scanner_img))
                                    <a href="{{ $setting->deposit_scanner_img_url }}" target="_blank" rel="noopener">
                                        <img src="{{ $setting->deposit_scanner_img_url }}" alt="Current UPI QR">
                                    </a>
                                @endif
                                <div>
                                    <input type="file" class="form-control" id="deposit_scanner_image" name="deposit_scanner_image" accept="image/*">
                                    <small>{{ filled($setting->deposit_scanner_img) ? 'Leave empty to keep the current QR.' : 'Upload the QR users scan to pay.' }}</small>
                                </div>
                            </div>
                        @endif

                        <label class="pay-default">
                            <input type="radio" name="default_gateway" value="{{ $id }}" {{ $isDefault ? 'checked' : '' }}>
                            <span>Default for current app</span>
                        </label>
                    </article>
                @endforeach
            </div>

            <div class="pay-savebar">
                <div>
                    <strong>Save before leaving</strong>
                    <span>A blank key field keeps the saved key. The saved key is never shown in full.</span>
                </div>
                <button type="submit" class="btn btn-success btn-lg px-4">Save payment methods</button>
            </div>
        </form>
    </div>
</section>
@endsection

@section('style')
<style>
    .pay-page { padding-bottom: 28px; }
    .pay-hero {
        margin-top: 18px;
        margin-bottom: 16px;
        padding: 22px 24px;
        border-radius: 18px;
        background: linear-gradient(135deg, #12352c 0%, #1f7a4d 58%, #2f9e68 100%);
        color: #fff;
        display: flex;
        justify-content: space-between;
        gap: 16px;
        align-items: center;
    }
    .pay-kicker { letter-spacing: .08em; text-transform: uppercase; font-size: 12px; opacity: .8; }
    .pay-hero h2 { margin: 4px 0 6px; font-weight: 700; }
    .pay-hero p { margin: 0; max-width: 640px; opacity: .92; }
    .pay-hero-stat {
        min-width: 150px;
        background: rgba(255,255,255,.14);
        border-radius: 14px;
        padding: 12px 14px;
        text-align: center;
    }
    .pay-hero-stat strong { display: block; font-size: 28px; line-height: 1; }
    .pay-hero-stat span, .pay-hero-stat small { display: block; }
    .pay-hero-stat small { margin-top: 4px; opacity: .85; }
    .pay-steps { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 16px; }
    .pay-steps div {
        background: #fff;
        border: 1px solid #e6ece8;
        border-radius: 999px;
        padding: 6px 12px;
        display: flex;
        gap: 8px;
        align-items: center;
        font-size: 13px;
    }
    .pay-steps b {
        width: 22px; height: 22px; border-radius: 50%;
        background: #1f7a4d; color: #fff;
        display: inline-flex; align-items: center; justify-content: center;
        font-size: 12px;
    }
    .pay-preview {
        background: #fff;
        border: 1px solid #e4ebe6;
        border-radius: 16px;
        padding: 12px 16px;
        margin-bottom: 16px;
        display: flex;
        gap: 14px;
        align-items: center;
        flex-wrap: wrap;
    }
    .pay-preview-head strong { display: block; font-size: 14px; }
    .pay-preview-head span { font-size: 12px; color: #5c6b64; }
    .pay-preview-list { display: flex; flex-wrap: wrap; gap: 8px; flex: 1; justify-content: flex-end; }
    .pay-chip {
        background: #12352c; color: #fff; border-radius: 999px; padding: 6px 12px; font-size: 13px; font-weight: 700;
        display: inline-flex; align-items: center; gap: 6px;
    }
    .pay-chip em { font-style: normal; font-size: 10px; background: #e0b51e; color: #12352c; border-radius: 999px; padding: 1px 7px; }
    .pay-hidden { display: none !important; }
    .pay-chip-empty { color: #9a6700; font-size: 13px; font-weight: 700; }
    .pay-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
    .pay-card {
        background: #fff;
        border: 1px solid #e4ebe6;
        border-radius: 16px;
        padding: 16px;
        box-shadow: 0 8px 20px rgba(18, 53, 44, .04);
    }
    .pay-card.is-imb { border-color: #1f7a4d; }
    .pay-card.is-on { background: #f4fbf7; border-color: #1f7a4d; }
    .pay-card-top { display: flex; gap: 10px; align-items: center; }
    .pay-mark {
        width: 42px; height: 42px; border-radius: 12px;
        background: #e7f6ee; color: #146c43;
        display: flex; align-items: center; justify-content: center;
        font-weight: 800;
    }
    .pay-card-title { flex: 1; }
    .pay-card-title h3 { margin: 0; font-size: 18px; font-weight: 700; }
    .pay-pill { display: inline-block; margin-top: 2px; font-size: 11px; background: #eef3f0; border-radius: 999px; padding: 1px 8px; color: #3d5248; }
    .pay-copy { color: #5c6b64; font-size: 13px; margin: 10px 0 8px; min-height: 38px; }
    .pay-ready { font-size: 12px; font-weight: 700; margin-bottom: 10px; }
    .pay-ready.ok { color: #146c43; }
    .pay-ready.need { color: #9a6700; }
    .pay-label { font-size: 12px; font-weight: 700; margin-bottom: 4px; }
    .pay-webhook { margin-top: 10px; background: #f7faf8; border-radius: 10px; padding: 8px 10px; }
    .pay-webhook span { display: block; font-size: 12px; color: #5c6b64; margin-bottom: 4px; }
    .pay-webhook-row { display: flex; gap: 8px; align-items: center; }
    .pay-webhook code { flex: 1; font-size: 12px; word-break: break-all; color: #12352c; }
    .pay-qr { display: flex; gap: 10px; align-items: flex-start; }
    .pay-qr img { width: 64px; height: 64px; object-fit: contain; border: 1px solid #e4ebe6; border-radius: 10px; background: #fff; }
    .pay-qr > div { flex: 1; min-width: 0; }
    .pay-qr small { display: block; margin-top: 4px; color: #5c6b64; font-size: 12px; }
    .pay-preselect { display: flex; gap: 12px; align-items: flex-start; margin: 0 0 16px; padding: 14px 16px; border: 1px solid #d9dee7; border-radius: 10px; background: #fff; cursor: pointer; }
    .pay-preselect input[type=checkbox] { width: 18px; height: 18px; margin-top: 2px; }
    .pay-preselect strong { display: block; font-size: 14px; }
    .pay-preselect small { display: block; color: #6b7280; font-size: 12px; margin-top: 2px; }
    .pay-default { display: flex; gap: 8px; align-items: center; margin: 12px 0 0; cursor: pointer; font-size: 13px; font-weight: 600; }
    .pay-switch { display: flex; align-items: center; gap: 6px; margin: 0; cursor: pointer; }
    .pay-switch input { position: absolute; opacity: 0; }
    .pay-switch span {
        width: 42px; height: 24px; border-radius: 999px; background: #cfd8d3; position: relative; display: inline-block;
    }
    .pay-switch span:after {
        content: ""; position: absolute; width: 18px; height: 18px; border-radius: 50%; background: #fff; top: 3px; left: 3px; transition: left .15s ease;
    }
    .pay-switch input:checked + span { background: #1f7a4d; }
    .pay-switch input:checked + span:after { left: 21px; }
    .pay-switch em { font-style: normal; font-size: 12px; font-weight: 700; min-width: 22px; }
    .pay-savebar {
        margin-top: 16px;
        background: #fff;
        border: 1px solid #e4ebe6;
        border-radius: 16px;
        padding: 14px 16px;
        display: flex;
        justify-content: space-between;
        gap: 12px;
        align-items: center;
    }
    .pay-savebar span { display: block; color: #5c6b64; font-size: 13px; }
    @media (max-width: 900px) {
        .pay-grid { grid-template-columns: 1fr; }
        .pay-hero, .pay-savebar { flex-direction: column; align-items: stretch; }
    }
</style>
@endsection

@section('script')
<script>
    function syncPayCards() {
        document.querySelectorAll('.pay-card').forEach(function (card) {
            var box = card.querySelector('input[type=checkbox]');
            var state = card.querySelector('.pay-switch em');
            var on = box && box.checked;
            card.classList.toggle('is-on', on);
            if (state) state.textContent = on ? 'On' : 'Off';
        });
        syncPreview();
    }
    function syncPreview() {
        var anyOn = false;
        var checkedDefault = document.querySelector('.pay-card input[type=radio]:checked');
        var defaultId = checkedDefault ? checkedDefault.value : '';
        document.querySelectorAll('.pay-card').forEach(function (card) {
            var id = card.getAttribute('data-gateway');
            var box = card.querySelector('input[type=checkbox]');
            var chip = document.querySelector('[data-preview="' + id + '"]');
            if (!chip) return;
            var on = box && box.checked;
            anyOn = anyOn || on;
            chip.classList.toggle('pay-hidden', !on);
            var badge = chip.querySelector('em');
            if (badge) badge.classList.toggle('pay-hidden', id !== defaultId);
        });
        var empty = document.getElementById('pay-preview-empty');
        if (empty) empty.classList.toggle('pay-hidden', anyOn);
    }
    document.querySelectorAll('.pay-card input[type=checkbox]').forEach(function (input) {
        input.addEventListener('change', syncPayCards);
    });
    document.querySelectorAll('.pay-card input[type=radio]').forEach(function (input) {
        input.addEventListener('change', function () {
            var card = input.closest('.pay-card');
            var box = card ? card.querySelector('input[type=checkbox]') : null;
            if (box && !box.checked) {
                box.checked = true;
            }
            syncPayCards();
        });
    });
    var copyBtn = document.getElementById('copy-webhook');
    if (copyBtn) {
        copyBtn.addEventListener('click', function () {
            var text = document.getElementById('imb-webhook').textContent.trim();
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text);
            }
            copyBtn.textContent = 'Copied';
            setTimeout(function () { copyBtn.textContent = 'Copy'; }, 1500);
        });
    }
    syncPayCards();
</script>
@endsection
