{{--
    Create purchase, last step (owner request 2026-11-05, design Option B): one line per step with a Change link that jumps
    back to it (the wizard's own Alpine `step` / `getSteps()`), so the owner can check everything before pressing Create.
    Reads the form state through the page (CreatePurchase::formSummary()). CSS: theme.css (.zz-pw-*).
--}}
@php
    $d = $getLivewire()->formSummary();
    $rows = [
        [
            'step' => 0,
            'label' => __('Supplier'),
            'value' => $d['supplier'] ?: null,
            'empty' => __('No supplier chosen yet'),
        ],
        [
            'step' => 0,
            'label' => __('Date and number'),
            'value' => trim($d['date'].' · '.$d['number'], ' ·') ?: null,
            'empty' => __('Not set'),
        ],
        [
            'step' => 1,
            'label' => __('Items'),
            'value' => $d['itemCount'] > 0
                ? __(':count products', ['count' => $d['itemCount']]).' · '.__(':count pcs', ['count' => \App\Support\BanglaDigits::numberFormat($d['pieces'])]).' · '.$d['subtotal']
                : null,
            'empty' => __('No products added yet'),
        ],
        [
            'step' => 2,
            'label' => __('China to BD costs'),
            'value' => $d['costTotal'].' ('.__(':count costs', ['count' => $d['costLines']]).')',
            'empty' => null,
        ],
    ];
    $needsTrade = count($d['tradeMissing']) > 0;
@endphp

<div class="zz-pv zz-pw-review">
    <h3 class="zz-pw-title">{{ __('Check and create') }}</h3>

    <ul class="zz-pw-rows">
        @foreach ($rows as $row)
            <li class="zz-pw-row">
                <div class="zz-pw-row-main">
                    <span class="zz-pw-row-label">{{ $row['label'] }}</span>
                    @if ($row['value'])
                        <span class="zz-pw-row-value">{{ $row['value'] }}</span>
                    @else
                        <span class="zz-pw-row-value zz-pw-bad">{{ $row['empty'] }}</span>
                    @endif
                </div>
                <button type="button" class="zz-pw-change" x-on:click="step = getSteps()[{{ $row['step'] }}]">{{ __('Change') }}</button>
            </li>
        @endforeach

        <li class="zz-pw-row">
            <div class="zz-pw-row-main">
                <span class="zz-pw-row-label">{{ __('Trade documents') }}</span>
                @if ($needsTrade)
                    <span class="zz-pw-row-value zz-pw-warn">{{ __('CI and PL need :fields', ['fields' => implode(', ', $d['tradeMissing'])]) }}</span>
                @else
                    <span class="zz-pw-row-value zz-pw-ok">{{ __('Ready for PI, CI and PL') }}</span>
                @endif
            </div>
            <button type="button" class="zz-pw-change" x-on:click="step = getSteps()[3]">{{ $needsTrade ? __('Fill in') : __('Change') }}</button>
        </li>

        @if ($d['hasNote'])
            <li class="zz-pw-row">
                <div class="zz-pw-row-main">
                    <span class="zz-pw-row-label">{{ __('Note') }}</span>
                    <span class="zz-pw-row-value">{{ \Illuminate\Support\Str::limit($d['note'], 140) }}</span>
                </div>
            </li>
        @endif
    </ul>

    <div class="zz-pw-sum">
        <div><span>{{ __('Items') }}</span><b>{{ $d['subtotal'] }}</b></div>
        <div><span>{{ __('China to BD costs') }}</span><b>{{ $d['costTotal'] }}</b></div>
        <div><span>{{ __('Discount') }}</span><b>- {{ $d['discount'] }}</b></div>
        <div><span>{{ __('VAT') }}</span><b>+ {{ $d['vat'] }}</b></div>
        <div class="zz-pw-sum-total"><span>{{ __('Total') }}</span><b>{{ $d['total'] }}</b></div>
    </div>

    <div class="zz-pw-paid" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $d['paidPercent'] }}" aria-label="{{ __('Paid share') }}">
        <i style="width: {{ $d['paidPercent'] }}%"></i>
    </div>
    <div class="zz-pw-paid-text">
        <span>{{ __(':percent% paid', ['percent' => \App\Support\BanglaDigits::localize((string) $d['paidPercent'])]) }} &middot; {{ __('Paid') }} {{ $d['paid'] }}</span>
        <span>{{ __('Due') }} <b>{{ $d['due'] }}</b></span>
    </div>
    <p class="zz-pw-landed">{{ __('Landed cost total') }} {{ $d['landed'] }}</p>
</div>
