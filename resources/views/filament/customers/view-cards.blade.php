{{-- Customer page, the three cards under the money cards: contact, account and the success / risk score (owner request 2026-11-06). --}}
@php
    $d = \App\Filament\Resources\Customers\Support\CustomerViewData::for($getLivewire()->getRecord());
    $risk = $d['risk'];
@endphp

<div class="zz-pv zz-cv-cards">
    {{-- contact --}}
    <section class="zz-cv-card">
        <h3 class="zz-cv-h"><x-filament::icon icon="heroicon-o-identification" class="zz-cv-i" />{{ __('Contact') }}</h3>
        <dl class="zz-cv-kv">
            <div><dt>{{ __('Phone') }}</dt><dd>{{ $d['phone'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Email') }}</dt><dd>{{ $d['email'] ?: '—' }}</dd></div>
            <div><dt>{{ __('Customer Address') }}</dt><dd class="zz-cv-wrap">{{ $d['address'] ?: '—' }}</dd></div>
        </dl>
    </section>

    {{-- account --}}
    <section class="zz-cv-card">
        <h3 class="zz-cv-h"><x-filament::icon icon="heroicon-o-banknotes" class="zz-cv-i" />{{ __('Balance') }}</h3>
        <div class="zz-cv-due {{ $d['dueRaw'] > 0 ? 'zz-cv-due-owes' : '' }}">
            {{-- Below zero the shop holds the customer's money: say "credit", never a minus due. --}}
            <small>{{ $d['dueRaw'] < 0 ? __('Customer credit') : __('Current due') }}</small>
            <b>{{ $d['dueRaw'] < 0 ? $d['creditNet'] : $d['due'] }}</b>
        </div>
        @if ($d['paidPercent'] !== null)
            <div class="zz-pw-paid" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $d['paidPercent'] }}" aria-label="{{ __('Total paid') }}"><i style="width: {{ $d['paidPercent'] }}%"></i></div>
            <p class="zz-cv-meter-text">{{ __(':percent% of the goods taken is paid', ['percent' => \App\Support\BanglaDigits::localize((string) $d['paidPercent'])]) }}</p>
        @endif
        <dl class="zz-cv-kv">
            <div><dt>{{ __('Opening Balance') }}</dt><dd>{{ $d['opening'] }}</dd></div>
            @if ($d['creditRaw'] != 0)
                <div><dt>{{ __('Paid above order totals (credit)') }}</dt><dd>{{ $d['credit'] }}</dd></div>
            @endif
            <div><dt>{{ __('Orders') }}</dt><dd>{{ \App\Support\BanglaDigits::numberFormat($d['orders']) }}</dd></div>
        </dl>
    </section>

    {{-- risk --}}
    <section class="zz-cv-card">
        <h3 class="zz-cv-h"><x-filament::icon icon="heroicon-o-shield-check" class="zz-cv-i" />{{ __('Customer Success & Risk Score') }}</h3>
        @if ($risk['evaluated'])
            <div class="zz-cv-score">
                <b>{{ $risk['score'] }}</b>
                <span class="zz-pe-chip zz-pe-chip-{{ $risk['tone'] }}">{{ $risk['label'] }}</span>
            </div>
            <div class="zz-cv-ratios">
                @foreach ([['Success Ratio', 'success', 'ok'], ['Return Ratio', 'return', 'warn'], ['Cancel Ratio', 'cancel', 'bad']] as [$label, $key, $tone])
                    <div class="zz-cv-ratio">
                        <div><span>{{ __($label) }}</span><b>{{ \App\Support\BanglaDigits::localize(rtrim(rtrim(number_format((float) $risk[$key], 2), '0'), '.')) }}%</b></div>
                        <div class="zz-cv-bar"><i class="zz-cv-bar-{{ $tone }}" style="width: {{ max(0, min(100, $risk[$key])) }}%"></i></div>
                    </div>
                @endforeach
            </div>
            <p class="zz-cv-meter-text">{{ __('Last Evaluated') }}: {{ $risk['at'] ?? __('Never') }}</p>
        @else
            <p class="zz-cv-empty">{{ __('Not evaluated') }}</p>
        @endif
    </section>
</div>
