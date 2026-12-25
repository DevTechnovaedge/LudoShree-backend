@php
    $methodChoice = old('withdrawal_methods', $withdrawalAvailability->methodsChoice());
    $methodOptions = [
        'both' => ['title' => 'UPI and bank', 'hint' => 'Users can choose either one.'],
        'upi' => ['title' => 'UPI only', 'hint' => 'Bank withdrawal stays hidden.'],
        'bank' => ['title' => 'Bank only', 'hint' => 'UPI withdrawal stays hidden.'],
    ];
@endphp
<div class="wd-choice">
    <div class="wd-choice-head">
        <strong>How can users withdraw?</strong>
        <span>Pick one. The app shows only that option.</span>
    </div>
    <div class="wd-choice-grid" role="radiogroup" aria-label="Withdrawal methods">
        @foreach($methodOptions as $value => $option)
            <label class="wd-choice-card {{ $methodChoice === $value ? 'is-selected' : '' }}">
                <input type="radio" name="withdrawal_methods" value="{{ $value }}" {{ $methodChoice === $value ? 'checked' : '' }}>
                <b>{{ $option['title'] }}</b>
                <small>{{ $option['hint'] }}</small>
            </label>
        @endforeach
    </div>
</div>
<style>
    .wd-choice { margin: 14px 0 4px; }
    .wd-choice-head { margin-bottom: 10px; }
    .wd-choice-head strong { display: block; font-size: 15px; color: #12352c; }
    .wd-choice-head span { color: #5c6b64; font-size: 13px; }
    .wd-choice-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; }
    .wd-choice-card { display: block; margin: 0; padding: 12px 14px; border: 1px solid #d5e3db; border-radius: 12px; background: #fff; cursor: pointer; }
    .wd-choice-card input { position: absolute; opacity: 0; pointer-events: none; }
    .wd-choice-card b { display: block; font-size: 15px; color: #12352c; }
    .wd-choice-card small { display: block; margin-top: 2px; color: #5c6b64; font-weight: 500; }
    .wd-choice-card.is-selected { border-color: #1f7a4d; background: #f3faf6; box-shadow: 0 0 0 2px rgba(31, 122, 77, .15); }
    @media (max-width: 767px) { .wd-choice-grid { grid-template-columns: 1fr; } }
</style>
<script>
    document.querySelectorAll('.wd-choice-card input').forEach(function (input) {
        input.addEventListener('change', function () {
            document.querySelectorAll('.wd-choice-card').forEach(function (card) {
                var radio = card.querySelector('input');
                card.classList.toggle('is-selected', !!(radio && radio.checked));
            });
        });
    });
</script>
