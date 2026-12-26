@extends('admin.app')

@section('content')
@php
    $s = $sitesetting;
    $sections = [
        'general' => 'General',
        'app' => 'App',
        'payments' => 'Payments',
        'rules' => 'Game & wallet',
        'features' => 'Switches',
        'support' => 'Support',
        'otp' => 'OTP / SMS',
        'content' => 'App content',
        'more' => 'Address & more',
    ];
@endphp
<section class="content set-page">
    <div class="container-fluid">
        <div class="set-hero">
            <div>
                <div class="set-kicker">Admin</div>
                <h2>Settings</h2>
                <p>Everything for the site and app in one place. Payment methods and KYC have their own pages, linked below.</p>
            </div>
            <div class="set-hero-links">
                <a href="{{ url('admin/payment-settings') }}">Payment methods</a>
                <a href="{{ url('admin/kyc-settings') }}">KYC settings</a>
            </div>
        </div>

        @if(session()->has('back_msg'))
            <div class="alert alert-success set-alert">{!! strip_tags(session()->get('back_msg'), '<b><strong>') !!}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger set-alert">{{ $errors->first() }}</div>
        @endif

        <nav class="set-nav" aria-label="Settings sections">
            @foreach($sections as $anchor => $label)
                <a href="#set-{{ $anchor }}">{{ $label }}</a>
            @endforeach
        </nav>

        <form method="post" action="{{ route('admin::sitesettings.update', $s->id) }}" enctype="multipart/form-data" id="site-settings-form">
            @csrf
            @method('PUT')

            {{-- General --}}
            <div class="set-card" id="set-general">
                <div class="set-card-head">
                    <h3>General</h3>
                    <p>Name, logo, contact details and colours.</p>
                </div>
                <div class="row">
                    <div class="col-md-4 form-group">
                        <label for="site_name">Site name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="site_name" name="site_name" required placeholder="Ludo Shree" value="{{ old('site_name', $s->site_name) }}">
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="mobile">Mobile</label>
                        <input type="text" class="form-control" id="mobile" name="mobile" placeholder="10-digit number" value="{{ old('mobile', $s->mobile) }}">
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="email">Email</label>
                        <input type="text" class="form-control" id="email" name="email" placeholder="support@example.com" value="{{ old('email', $s->email) }}">
                    </div>

                    <div class="col-md-4 form-group">
                        <label for="logo">Logo</label>
                        <div class="set-file">
                            @if(filled($s->logo))
                                <a href="{{ asset('storage/site').'/'.$s->logo }}" target="_blank" rel="noopener"><img src="{{ asset('storage/site').'/'.$s->logo }}" alt="Current logo"></a>
                                <input type="hidden" name="old_site_logo" value="{{ $s->logo }}">
                            @endif
                            <input type="file" class="form-control" name="site_logo" id="logo" accept="image/*">
                        </div>
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="fav-icon">Favicon</label>
                        <div class="set-file">
                            @if(filled($s->fav_icon))
                                <a href="{{ asset('storage/site').'/'.$s->fav_icon }}" target="_blank" rel="noopener"><img src="{{ asset('storage/site').'/'.$s->fav_icon }}" alt="Current favicon"></a>
                                <input type="hidden" name="old_site_fav_icon" value="{{ $s->fav_icon }}">
                            @endif
                            <input type="file" class="form-control" name="site_fav_icon" id="fav-icon" accept="image/*">
                        </div>
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="theme_type">Theme</label>
                        <select class="form-control" id="theme_type" name="theme_type">
                            <option value="" disabled selected>Choose...</option>
                            <option value="light_mode" {{ old('theme_type', $s->theme_type ?? '') == 'light_mode' ? 'selected' : '' }}>Light</option>
                            <option value="dark_mode" {{ old('theme_type', $s->theme_type ?? '') == 'dark_mode' ? 'selected' : '' }}>Dark</option>
                        </select>
                    </div>

                    <div class="col-12">
                        <label class="d-block">Admin colours</label>
                        <div class="set-colors">
                            <label><input type="color" name="theme[bg_color_one]" value="{{ site_setting()->theme->bg_color_one ?? '#ffffff' }}"> Background 1</label>
                            <label><input type="color" name="theme[bg_color_two]" value="{{ site_setting()->theme->bg_color_two ?? '#ffffff' }}"> Background 2</label>
                            <label><input type="color" name="theme[bg_text_color_one]" value="{{ site_setting()->theme->bg_text_color_one ?? '#ffffff' }}"> Text</label>
                        </div>
                    </div>
                </div>
            </div>

            {{-- App --}}
            <div class="set-card" id="set-app">
                <div class="set-card-head">
                    <h3>App</h3>
                    <p>Version users must have, and the APK download.</p>
                </div>
                <div class="row">
                    <div class="col-md-4 form-group">
                        <label for="app_version">App version</label>
                        <input type="text" class="form-control" id="app_version" name="app_details[app_version]" placeholder="e.g. 1.0.12" value="{{ $s->app_details->app_version ?? '' }}">
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="force_update">Force update</label>
                        <select class="form-control" id="force_update" name="app_details[is_force_update]">
                            <option value="1" @selected(($s->app_details->is_force_update ?? 0) == 1)>Yes — old versions must update</option>
                            <option value="0" @selected(($s->app_details->is_force_update ?? 0) == 0)>No — update is optional</option>
                        </select>
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="apk_file">APK file</label>
                        <input type="file" class="form-control" name="site_apk_file" id="apk_file" accept=".apk">
                        <input type="hidden" name="apk_upload_id" id="apk_upload_id" value="{{ old('apk_upload_id') }}">
                        <small class="form-text text-muted">Up to 300 MB. The app version is read automatically from the APK when you save.</small>
                        <div id="apk-upload-status" role="status" aria-live="polite" style="margin-top:6px;font-size:13px;"></div>
                        <progress id="apk-upload-progress" max="100" value="0" style="width:100%;display:none;"></progress>
                        <a href="{{ url('download-apk/file') }}" target="_blank" rel="noopener" class="set-link">Download current APK</a>
                    </div>
                </div>
            </div>

            {{-- Payments --}}
            <div class="set-card set-card-accent" id="set-payments">
                <div class="set-card-head">
                    <h3>Payments</h3>
                    <p>Deposit limits are set here. Gateways, keys, UPI ID and QR are on the Payment methods page.</p>
                </div>
                <div class="set-pay">
                    <div class="set-pay-info">
                        <div><span>Default for current app</span><strong>{{ $payments['default'] }}</strong></div>
                        <div>
                            <span>Turned on</span>
                            <div class="set-chips">
                                @foreach($payments['enabled'] as $label)
                                    <em>{{ $label }}</em>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    <a href="{{ url('admin/payment-settings') }}" class="btn btn-success">Manage payment methods</a>
                </div>
                <div class="row mt-3">
                    <div class="col-md-6 form-group">
                        <label for="minimum_deposit_amount">Minimum deposit (₹)</label>
                        <input type="number" min="0" step="any" class="form-control" id="minimum_deposit_amount" name="minimum_deposit_amount" value="{{ old('minimum_deposit_amount', $s->minimum_deposit_amount) }}">
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="maximum_deposit_amount">Maximum deposit (₹)</label>
                        <input type="number" min="0" step="any" class="form-control" id="maximum_deposit_amount" name="maximum_deposit_amount" value="{{ old('maximum_deposit_amount', $s->maximum_deposit_amount) }}">
                    </div>
                </div>
            </div>

            {{-- Game & wallet --}}
            <div class="set-card" id="set-rules">
                <div class="set-card-head">
                    <h3>Game &amp; wallet</h3>
                    <p>Game amounts, withdrawals, penalty, cashback and referral.</p>
                </div>
                <div class="set-sub">Game</div>
                <div class="row">
                    <div class="col-md-4 form-group">
                        <label for="minimum_game_play_amount">Minimum game amount (₹)</label>
                        <input type="number" min="0" step="any" class="form-control" id="minimum_game_play_amount" name="minimum_game_play_amount" value="{{ old('minimum_game_play_amount', $s->minimum_game_play_amount) }}">
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="maximum_game_play_amount">Maximum game amount (₹)</label>
                        <input type="number" min="0" step="any" class="form-control" id="maximum_game_play_amount" name="maximum_game_play_amount" value="{{ old('maximum_game_play_amount', $s->maximum_game_play_amount) }}">
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="penalty_amount">Penalty amount (₹)</label>
                        <input type="number" min="0" step="any" class="form-control" id="penalty_amount" name="penalty_amount" value="{{ old('penalty_amount', $s->penalty_amount) }}">
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="minimum_win_amount">Minimum win amount (₹)</label>
                        <input type="number" min="0" step="any" class="form-control" id="minimum_win_amount" name="minimum_win_amount" value="{{ old('minimum_win_amount', $s->minimum_win_amount) }}">
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="win_to_game_cashback_percentage">Win → game cashback (%)</label>
                        <input type="number" min="0" max="100" step="any" class="form-control" id="win_to_game_cashback_percentage" name="win_to_game_cashback_percentage" value="{{ old('win_to_game_cashback_percentage', $s->win_to_game_cashback_percentage) }}">
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="refer_to">Referral bonus goes to</label>
                        <select class="form-control" id="refer_to" name="refer_to">
                            <option value="" disabled selected>Choose...</option>
                            <option value="win_amount" {{ old('refer_to', $s->refer_to ?? '') == 'win_amount' ? 'selected' : '' }}>Win wallet</option>
                            <option value="game_amount" {{ old('refer_to', $s->refer_to ?? '') == 'game_amount' ? 'selected' : '' }}>Game wallet</option>
                        </select>
                    </div>
                </div>
                <div class="set-shortcut">
                    <div>
                        <strong>Withdrawal</strong>
                        <span>Methods, limits, fee, and the pause message are on the Withdrawal Settings page.</span>
                    </div>
                    <a href="{{ url('admin/withdrawal-settings') }}" class="btn btn-outline-success btn-sm">Open withdrawal settings</a>
                </div>
            </div>

            {{-- Switches --}}
            <div class="set-card" id="set-features">
                <div class="set-card-head">
                    <h3>Switches</h3>
                    <p>Green means on for every user. Red means off.</p>
                </div>
                @php
                    $switches = [
                        ['id' => 'lk_room_code_validation', 'name' => 'lk_room_code_validation', 'label' => 'Ludo King room code check', 'hint' => 'Checks the room code on Ludo King before saving it.', 'value' => (int) old('lk_room_code_validation', $s->lk_room_code_validation ?? 1), 'placeholder' => false],
                        ['id' => 'ulta_ludo', 'name' => 'ulta_ludo_status', 'label' => 'Ulta Ludo', 'hint' => 'Shows the Ulta Ludo game mode.', 'value' => old('ulta_ludo_status', $s->ulta_ludo_status ?? ''), 'placeholder' => true],
                        ['id' => 'all_refer', 'name' => 'all_refer_status', 'label' => 'Referral', 'hint' => 'Gives referral bonus to users.', 'value' => old('all_refer_status', $s->all_refer_status ?? ''), 'placeholder' => true],
                    ];
                @endphp
                <div class="set-switches">
                    @foreach($switches as $sw)
                        @php
                            $isOn = $sw['value'] !== '' && $sw['value'] !== null && (int) $sw['value'] === 1;
                            $isOff = $sw['value'] !== '' && $sw['value'] !== null && (int) $sw['value'] === 0;
                        @endphp
                        <div class="set-switch {{ $isOn ? 'on' : ($isOff ? 'off' : '') }}">
                            <label for="{{ $sw['id'] }}">{{ $sw['label'] }}</label>
                            <small>{{ $sw['hint'] }}</small>
                            <select class="form-control set-status" id="{{ $sw['id'] }}" name="{{ $sw['name'] }}">
                                @if($sw['placeholder'])
                                    <option value="" disabled {{ ! $isOn && ! $isOff ? 'selected' : '' }}>Choose...</option>
                                @endif
                                <option value="1" {{ $isOn ? 'selected' : '' }}>On</option>
                                <option value="0" {{ $isOff ? 'selected' : '' }}>Off</option>
                            </select>
                        </div>
                    @endforeach
                </div>
                <div class="set-shortcut">
                    <div>
                        <strong>KYC</strong>
                        <span>KYC method, provider keys, and deposit or withdrawal rules are on the KYC Settings page.</span>
                    </div>
                    <a href="{{ url('admin/kyc-settings') }}" class="btn btn-outline-success btn-sm">Open KYC settings</a>
                </div>
            </div>

            {{-- Support --}}
            <div class="set-card" id="set-support">
                <div class="set-card-head">
                    <h3>Support</h3>
                    <p>Contacts shown to users in the app.</p>
                </div>
                <div class="row">
                    <div class="col-md-4 form-group">
                        <label for="whatsapp_support">WhatsApp support</label>
                        <input type="text" class="form-control" id="whatsapp_support" name="whatsapp_support" value="{{ old('whatsapp_support', $s->whatsapp_support) }}">
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="deposit_issue_support_mobile">Deposit issue mobile</label>
                        <input type="text" class="form-control" id="deposit_issue_support_mobile" name="deposit_issue_support_mobile" value="{{ old('deposit_issue_support_mobile', $s->deposit_issue_support_mobile) }}">
                    </div>
                    <div class="col-md-4 form-group">
                        <label for="game_play_issue_support_mobile">Game issue mobile</label>
                        <input type="text" class="form-control" id="game_play_issue_support_mobile" name="game_play_issue_support_mobile" value="{{ old('game_play_issue_support_mobile', $s->game_play_issue_support_mobile) }}">
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="telegram_support">Telegram support</label>
                        <input type="text" class="form-control" id="telegram_support" name="telegram_support" value="{{ old('telegram_support', $s->telegram_support) }}">
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="youtube_help_video">YouTube help video</label>
                        <input type="text" class="form-control" id="youtube_help_video" name="youtube_help_video" placeholder="https://youtube.com/..." value="{{ old('youtube_help_video', $s->youtube_help_video) }}">
                    </div>
                </div>
            </div>

            {{-- OTP --}}
            <div class="set-card" id="set-otp">
                <div class="set-card-head">
                    <h3>OTP / SMS</h3>
                    <p>How login OTPs are sent.</p>
                </div>
                <div class="row">
                    <div class="col-md-4 form-group">
                        <label for="sms_otp_provider">OTP provider</label>
                        <select name="sms_otp_provider" id="sms_otp_provider" class="form-control">
                            <option value="fast2sms" {{ ($s->sms_otp_provider ?? 'fast2sms') == 'fast2sms' ? 'selected' : '' }}>Fast2SMS</option>
                            <option value="vb_http" {{ ($s->sms_otp_provider ?? '') == 'vb_http' ? 'selected' : '' }}>VB HTTP (custom URL)</option>
                        </select>
                        <small class="text-muted">Fast2SMS uses the key in the server <code>.env</code>.</small>
                    </div>
                    <div class="col-md-8 form-group" id="vb-template-group">
                        <label for="sms_vb_api_url_template">VB HTTP URL template</label>
                        <input type="text" class="form-control" name="sms_vb_api_url_template" id="sms_vb_api_url_template"
                            placeholder="https://.../vb/apikey.php?apikey=...&number=8104057472&message=Your%20OTP%20IS%20{var}"
                            value="{{ $s->sms_vb_api_url_template ?? '' }}">
                        <small class="text-muted">The value after <code>number=</code> becomes the user's mobile, and <code>{var}</code> becomes the OTP. Everything else is sent exactly as saved.</small>
                    </div>
                </div>
            </div>

            {{-- Content --}}
            <div class="set-card" id="set-content">
                <div class="set-card-head">
                    <h3>App content</h3>
                    <p>Text pages and the notice shown in the app.</p>
                </div>
                <details class="set-fold" open>
                    <summary>Important notification</summary>
                    <textarea class="form-control ckeditor" name="important_notification">{{ old('important_notification', $s->important_notification) }}</textarea>
                </details>
                <details class="set-fold">
                    <summary>Rules</summary>
                    <textarea class="form-control ckeditor" name="rules">{{ old('rules', $s->rules) }}</textarea>
                </details>
                <details class="set-fold">
                    <summary>Privacy policy</summary>
                    <textarea class="form-control ckeditor" name="privacy_policy">{{ old('privacy_policy', $s->privacy_policy) }}</textarea>
                </details>
            </div>

            {{-- Address & more --}}
            <div class="set-card" id="set-more">
                <div class="set-card-head">
                    <h3>Address &amp; more</h3>
                    <p>Rarely changed. Open a section to edit it.</p>
                </div>
                <details class="set-fold">
                    <summary>Address</summary>
                    <div class="row">
                        <div class="form-group col-md-6">
                            <label for="streetAddress">Street address</label>
                            <input type="text" class="form-control" id="streetAddress" name="address[streetAddress]" value="{{ old('address.streetAddress', $s->address->streetAddress ?? '') }}">
                        </div>
                        <div class="form-group col-md-6">
                            <label for="addressLocality">Locality</label>
                            <input type="text" class="form-control" id="addressLocality" name="address[addressLocality]" value="{{ old('address.addressLocality', $s->address->addressLocality ?? '') }}">
                        </div>
                        <div class="form-group col-md-6">
                            <label for="addressRegion">Region / state</label>
                            <input type="text" class="form-control" id="addressRegion" name="address[addressRegion]" value="{{ old('address.addressRegion', $s->address->addressRegion ?? '') }}">
                        </div>
                        <div class="form-group col-md-6">
                            <label for="postalCode">Postal code</label>
                            <input type="text" class="form-control" id="postalCode" name="address[postalCode]" value="{{ old('address.postalCode', $s->address->postalCode ?? '') }}">
                        </div>
                    </div>
                </details>
                <details class="set-fold">
                    <summary>Social links</summary>
                    <div class="row">
                        @foreach(['facebook' => 'Facebook', 'twitter' => 'Twitter', 'youtube' => 'YouTube', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn'] as $key => $label)
                            <div class="form-group col-md-6">
                                <label for="{{ $key }}">{{ $label }}</label>
                                <input type="url" class="form-control" id="{{ $key }}" name="socialLinks[{{ $key }}]" placeholder="https://" value="{{ old('socialLinks.'.$key, $s->socialLinks->{$key} ?? '') }}">
                            </div>
                        @endforeach
                    </div>
                </details>
                <details class="set-fold">
                    <summary>Website text</summary>
                    <div class="form-group">
                        <label for="header_line">Header line</label>
                        <input type="text" class="form-control" id="header_line" name="header_line" value="{{ old('header_line', $s->header_line) }}">
                    </div>
                    <div class="form-group">
                        <label for="top_header_text">Top header text</label>
                        <textarea class="form-control" id="top_header_text" name="top_header_text" rows="3">{{ old('top_header_text', $s->top_header_text) }}</textarea>
                    </div>
                    <div class="form-group">
                        <label for="footer_text">Footer text</label>
                        <textarea class="form-control" id="footer_text" name="footer_text" rows="3">{{ old('footer_text', $s->footer_text) }}</textarea>
                    </div>
                    <div class="form-group">
                        <label for="disclaimer">Disclaimer</label>
                        <textarea class="form-control" id="disclaimer" name="disclaimer" rows="6">{{ old('disclaimer', $s->disclaimer) }}</textarea>
                    </div>
                </details>
                <details class="set-fold">
                    <summary>Custom CSS / JS (advanced)</summary>
                    <div class="form-group">
                        <label for="custom_css">Custom CSS</label>
                        <textarea class="form-control set-code" id="custom_css" name="custom_css" rows="8">{{ old('custom_css', $s->custom_css) }}</textarea>
                    </div>
                    <div class="form-group">
                        <label for="custom_js">Custom JS</label>
                        <textarea class="form-control set-code" id="custom_js" name="custom_js" rows="8">{{ old('custom_js', $s->custom_js) }}</textarea>
                    </div>
                </details>
            </div>

            <div class="set-savebar">
                <div>
                    <strong>Save settings</strong>
                    <span>Payment methods are saved on their own page.</span>
                </div>
                <button type="submit" class="btn btn-success btn-lg px-4">Save settings</button>
            </div>
        </form>
    </div>
</section>
@endsection

@section('style')
<style>
    .set-page { padding-bottom: 96px; }
    .set-hero {
        margin-top: 18px; margin-bottom: 14px; padding: 22px 24px; border-radius: 18px;
        background: linear-gradient(135deg, #1b2a4a 0%, #2f4d8a 55%, #3f6fc2 100%);
        color: #fff; display: flex; justify-content: space-between; gap: 16px; align-items: center;
    }
    .set-kicker { letter-spacing: .08em; text-transform: uppercase; font-size: 12px; opacity: .8; }
    .set-hero h2 { margin: 4px 0 6px; font-weight: 700; }
    .set-hero p { margin: 0; max-width: 620px; opacity: .92; }
    .set-hero-links { display: flex; flex-direction: column; gap: 8px; }
    .set-hero-links a {
        background: rgba(255,255,255,.16); color: #fff; border-radius: 10px; padding: 8px 14px;
        font-weight: 600; text-align: center; white-space: nowrap;
    }
    .set-hero-links a:hover { background: rgba(255,255,255,.26); color: #fff; text-decoration: none; }
    .set-alert { border-radius: 12px; }
    .set-nav {
        position: sticky; top: 0; z-index: 20; display: flex; gap: 6px; overflow-x: auto;
        padding: 10px 2px; margin-bottom: 6px; background: #f4f6f9;
    }
    .set-nav a {
        flex: 0 0 auto; padding: 6px 14px; border-radius: 999px; background: #fff; border: 1px solid #e3e8f0;
        color: #2f4d8a; font-size: 13px; font-weight: 600;
    }
    .set-nav a:hover, .set-nav a.active { background: #2f4d8a; color: #fff; text-decoration: none; }
    .set-card {
        background: #fff; border: 1px solid #e3e8f0; border-radius: 16px; padding: 18px 20px 6px;
        margin-bottom: 14px; box-shadow: 0 8px 20px rgba(27, 42, 74, .04); scroll-margin-top: 64px;
    }
    .set-card-accent { border-color: #1f7a4d; background: #f6fbf8; }
    .set-card-head { margin-bottom: 12px; }
    .set-card-head h3 { margin: 0; font-size: 18px; font-weight: 700; }
    .set-card-head p { margin: 2px 0 0; color: #66728a; font-size: 13px; }
    .set-card label { font-size: 13px; font-weight: 600; color: #2b3445; }
    .set-sub { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: #8a94a8; margin: 4px 0 8px; }
    .set-file { display: flex; gap: 10px; align-items: center; }
    .set-file img { width: 44px; height: 44px; object-fit: contain; border: 1px solid #e3e8f0; border-radius: 10px; background: #fff; }
    .set-link { display: inline-block; margin-top: 6px; font-size: 13px; }
    .set-colors { display: flex; flex-wrap: wrap; gap: 14px; margin-bottom: 14px; }
    .set-colors label { display: flex; align-items: center; gap: 8px; font-weight: 500; background: #f7f9fc; border-radius: 10px; padding: 6px 10px; margin: 0; }
    .set-colors input[type=color] { width: 34px; height: 26px; border: 0; padding: 0; background: none; }
    .set-pay { display: flex; justify-content: space-between; align-items: center; gap: 12px; background: #fff; border: 1px solid #d7eadf; border-radius: 12px; padding: 12px 14px; }
    .set-pay-info { display: flex; flex-wrap: wrap; gap: 24px; }
    .set-pay-info span { display: block; font-size: 12px; color: #66728a; }
    .set-pay-info strong { font-size: 16px; color: #146c43; }
    .set-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 2px; }
    .set-chips em { font-style: normal; font-size: 12px; font-weight: 600; background: #e7f6ee; color: #146c43; border-radius: 999px; padding: 2px 10px; }
    .set-switches { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin-bottom: 14px; }
    .set-switch { border: 1px solid #e3e8f0; border-radius: 12px; padding: 12px; background: #fafbfd; }
    .set-switch label { display: block; margin-bottom: 2px; }
    .set-switch small { display: block; color: #66728a; min-height: 32px; margin-bottom: 8px; }
    .set-switch.on { border-color: #1f7a4d; background: #f3faf6; }
    .set-switch.on .set-status { border-color: #1f7a4d; color: #146c43; font-weight: 700; }
    .set-switch.off { border-color: #e0a3a3; background: #fdf6f6; }
    .set-switch.off .set-status { border-color: #c0392b; color: #a93226; font-weight: 700; }
    .set-shortcut { display: flex; justify-content: space-between; align-items: center; gap: 12px; border: 1px dashed #cdd5e3; border-radius: 12px; padding: 12px 14px; margin-bottom: 14px; }
    .set-shortcut span { display: block; color: #66728a; font-size: 13px; }
    .set-fold { border: 1px solid #e3e8f0; border-radius: 12px; padding: 0 14px; margin-bottom: 12px; background: #fff; }
    .set-fold > summary { cursor: pointer; padding: 12px 0; font-weight: 700; color: #2b3445; }
    .set-fold[open] { padding-bottom: 12px; }
    .set-code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; }
    .set-savebar {
        position: sticky; bottom: 0; z-index: 20; margin-top: 8px; background: #fff; border: 1px solid #e3e8f0;
        border-radius: 16px; padding: 12px 16px; display: flex; justify-content: space-between; gap: 12px; align-items: center;
        box-shadow: 0 -6px 20px rgba(27, 42, 74, .08);
    }
    .set-savebar span { display: block; color: #66728a; font-size: 13px; }
    .set-savebar.dirty { border-color: #1f7a4d; }
    .set-savebar.dirty strong:after { content: " — unsaved changes"; color: #b26a00; font-weight: 600; }
    @media (max-width: 1100px) { .set-switches { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 768px) {
        .set-hero, .set-pay, .set-shortcut, .set-savebar { flex-direction: column; align-items: stretch; }
        .set-hero-links { flex-direction: row; }
        .set-switches { grid-template-columns: 1fr; }
        .set-card { padding: 14px 14px 4px; }
    }
</style>
@endsection

@section('script')
<script>
    (function () {
        document.querySelectorAll('.set-status').forEach(function (select) {
            select.addEventListener('change', function () {
                var box = select.closest('.set-switch');
                box.classList.toggle('on', select.value === '1');
                box.classList.toggle('off', select.value === '0');
            });
        });

        var withdrawalSelect = document.getElementById('all_withdrawal');
        var remarkGroup = document.getElementById('withdrawal-remark-group');
        var remarkInput = document.getElementById('withdrawal_closed_remark');
        var remarkError = document.getElementById('withdrawal-remark-error');
        function syncWithdrawalRemark() {
            var off = withdrawalSelect && withdrawalSelect.value === '0';
            if (remarkGroup) remarkGroup.style.display = off ? '' : 'none';
            if (remarkInput) remarkInput.required = !!off;
        }
        if (withdrawalSelect) withdrawalSelect.addEventListener('change', syncWithdrawalRemark);
        syncWithdrawalRemark();

        var provider = document.getElementById('sms_otp_provider');
        var vbGroup = document.getElementById('vb-template-group');
        function syncProvider() {
            if (provider && vbGroup) vbGroup.style.opacity = provider.value === 'vb_http' ? '1' : '.55';
        }
        if (provider) provider.addEventListener('change', syncProvider);
        syncProvider();

        var form = document.getElementById('site-settings-form');
        var bar = document.querySelector('.set-savebar');
        var saving = false;
        function markDirty() { if (bar) bar.classList.add('dirty'); }
        if (form) {
            form.addEventListener('input', markDirty);
            form.addEventListener('change', markDirty);
            form.addEventListener('submit', function (event) {
                var message = remarkInput ? remarkInput.value.trim() : '';
                if (withdrawalSelect && withdrawalSelect.value === '0' && message.length < 3) {
                    event.preventDefault();
                    syncWithdrawalRemark();
                    if (remarkError) remarkError.hidden = false;
                    if (remarkInput) remarkInput.focus();
                    return;
                }
                if (remarkError) remarkError.hidden = true;

                var apkInput = document.getElementById('apk_file');
                var apk = apkInput && apkInput.files ? apkInput.files[0] : null;
                if (apk && !apkReady) {
                    event.preventDefault();
                    if (!apkUploading) uploadApk(apk);
                    return;
                }
                if (apkUploading) {
                    event.preventDefault();
                    return;
                }
                saving = true;
            });
        }

        var apkUploading = false;
        var apkReady = false;
        var apkInput = document.getElementById('apk_file');
        var apkStatus = document.getElementById('apk-upload-status');
        var apkProgress = document.getElementById('apk-upload-progress');
        var apkSave = form ? form.querySelector('button[type="submit"]') : null;

        function setApkStatus(text, error) {
            apkStatus.textContent = text;
            apkStatus.style.color = error ? '#b42318' : '#1f7a4d';
        }

        async function apkRequest(url, body) {
            var response = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': form.querySelector('input[name="_token"]').value,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: body
            });
            var data = null;
            try { data = await response.json(); } catch (e) {}
            if (!response.ok) {
                var message = data && data.errors ? Object.values(data.errors)[0][0] : (data && data.message);
                if (response.status === 401 || response.status === 419 || response.redirected) {
                    message = 'Your admin session expired. Refresh the page and sign in again.';
                }
                var error = new Error(message || 'APK upload failed (HTTP ' + response.status + '). Please try again.');
                error.retryable = response.status >= 500 || response.status === 429;
                throw error;
            }
            if (!data) throw new Error('The server returned an unexpected response. Refresh the page and try again.');
            return data;
        }

        async function uploadApk(apk) {
            if (!/\.apk$/i.test(apk.name)) {
                setApkStatus('Please select an .apk file.', true);
                return;
            }
            if (!apk.size || apk.size > 300 * 1024 * 1024) {
                setApkStatus('Please select an APK file no larger than 300 MB.', true);
                return;
            }

            apkUploading = true;
            apkInput.disabled = true;
            if (apkSave) apkSave.disabled = true;
            apkProgress.style.display = 'block';
            apkProgress.value = 0;
            setApkStatus('Starting APK upload…', false);

            try {
                var base = @json(url('admin/apk-uploads'));
                var startBody = new FormData();
                startBody.append('filename', apk.name);
                startBody.append('size', apk.size);
                var upload = await apkRequest(base, startBody);
                var next = 0;
                var completed = 0;
                var failed = false;

                async function worker() {
                  try {
                    while (!failed && next < upload.chunks) {
                        var index = next++;
                        var start = index * upload.chunk_size;
                        var blob = apk.slice(start, Math.min(start + upload.chunk_size, apk.size));
                        for (var attempt = 1; ; attempt++) {
                            if (failed) return;
                            try {
                                var body = new FormData();
                                body.append('index', index);
                                body.append('chunk', blob, 'chunk.bin');
                                await apkRequest(base + '/' + upload.id + '/chunks', body);
                                break;
                            } catch (error) {
                                if (attempt >= 3 || error.retryable === false) throw error;
                                await new Promise(function (resolve) { setTimeout(resolve, attempt * 1000); });
                            }
                        }
                        completed++;
                        var percent = Math.round(completed * 100 / upload.chunks);
                        apkProgress.value = percent;
                        setApkStatus('Uploading APK… ' + percent + '%', false);
                    }
                  } catch (error) {
                    failed = true;
                    throw error;
                  }
                }

                await Promise.all([worker(), worker(), worker()]);
                setApkStatus('Checking APK…', false);
                var info = await apkRequest(base + '/' + upload.id + '/finish', new FormData());
                document.getElementById('apk_upload_id').value = upload.id;
                document.getElementById('app_version').value = info.version;
                setApkStatus('APK ' + info.version + ' uploaded. Saving settings…', false);
                apkReady = true;
                apkUploading = false;
                // Disabled file inputs are excluded from the final form submission.
                apkInput.disabled = true;
                if (apkSave) apkSave.disabled = false;
                form.requestSubmit();
            } catch (error) {
                apkUploading = false;
                apkReady = false;
                saving = false;
                apkInput.disabled = false;
                if (apkSave) apkSave.disabled = false;
                document.getElementById('apk_upload_id').value = '';
                apkProgress.style.display = 'none';
                setApkStatus(error.message || 'APK upload failed. Please try again.', true);
            }
        }

        if (apkInput) {
            apkInput.addEventListener('change', function () {
                document.getElementById('apk_upload_id').value = '';
                apkReady = false;
                setApkStatus('', false);
                apkProgress.style.display = 'none';
            });
        }

        window.addEventListener('pageshow', function (event) {
            if (event.persisted) {
                apkUploading = false;
                apkReady = false;
                saving = false;
                if (apkInput) apkInput.disabled = false;
                if (apkSave) apkSave.disabled = false;
            }
        });
        window.addEventListener('beforeunload', function (e) {
            if (!saving && bar && bar.classList.contains('dirty')) {
                e.preventDefault();
                e.returnValue = '';
            }
        });

        var links = Array.prototype.slice.call(document.querySelectorAll('.set-nav a'));
        if ('IntersectionObserver' in window) {
            var observer = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (!entry.isIntersecting) return;
                    links.forEach(function (a) {
                        a.classList.toggle('active', a.getAttribute('href') === '#' + entry.target.id);
                    });
                });
            }, { rootMargin: '-30% 0px -60% 0px' });
            document.querySelectorAll('.set-card[id]').forEach(function (card) { observer.observe(card); });
        }
    })();
</script>
@endsection
