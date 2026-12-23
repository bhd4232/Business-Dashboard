@php
    use App\Support\BanglaDigits;

    $t = \App\Filament\Resources\Resellers\Support\ResellerTeamViewData::for($getLivewire()->getRecord());
@endphp

<div class="zz-pv zz-pd-grid">
    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-user-group" class="zz-pd-hi" />
            {{ __('Team') }}
            <x-info-tip :text="__('Who brought this reseller in is written once, with their application, and cannot be changed.')" />
        </h3>
        <dl class="zz-pd-kv">
            <div>
                <dt>{{ __('In the team of') }}</dt>
                <dd>@if ($t['referrerUrl'])<a href="{{ $t['referrerUrl'] }}">{{ $t['referrer'] }}</a>@else{{ $t['referrer'] ?: __('Nobody') }}@endif</dd>
            </div>
            @if ($t['joined'])
                <div><dt>{{ __('Joined') }}</dt><dd>{{ $t['joined'] }}</dd></div>
            @endif
            <div>
                <dt>{{ __('Team leader') }}</dt>
                <dd>
                    @if ($t['blocked'])
                        {{ __('Blocked since :date', ['date' => $t['blockedAt']]) }}
                    @elseif ($t['leads'])
                        {{ __('Since :date', ['date' => $t['since']]) }}
                    @else
                        {{ __('No') }}
                    @endif
                </dd>
            </div>
            @if ($t['reason'])
                <div><dt>{{ __('Reason') }}</dt><dd>{{ $t['reason'] }}</dd></div>
            @endif
            @if ($t['code'])
                <div><dt>{{ __('Referral code') }}</dt><dd>{{ $t['code'] }}</dd></div>
            @endif
        </dl>
    </section>

    @if ($t['leads'])
        <section class="zz-pd-card">
            <h3 class="zz-pd-h">
                <x-filament::icon icon="heroicon-o-banknotes" class="zz-pd-hi" />
                {{ __('Their team') }}
            </h3>
            <dl class="zz-pd-kv">
                <div><dt>{{ __('Members') }}</dt><dd>{{ BanglaDigits::number($t['figures']['members']) }} · {{ __(':count active', ['count' => BanglaDigits::number($t['figures']['active'])]) }}</dd></div>
                <div><dt>{{ __('Waiting for delivery') }}</dt><dd>{{ $t['figures']['pending'] }}</dd></div>
                <div><dt>{{ __('Earned') }}</dt><dd>{{ $t['figures']['earned'] }}</dd></div>
                <div><dt>{{ __('On hold') }}</dt><dd>{{ $t['figures']['held'] }}</dd></div>
            </dl>
        </section>
    @endif

    @if ($t['signs'] !== [])
        <section class="zz-pd-card">
            <h3 class="zz-pd-h">
                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="zz-pd-hi" />
                {{ __('Worth a look') }}
                <x-info-tip :text="__('Signs that two resellers may be the same person. A family or a shared office looks the same, so ask before you decide. Nothing is refused because of them.')" />
            </h3>
            <dl class="zz-pd-kv">
                @foreach ($t['signs'] as $sign => $names)
                    <div><dt>{{ $sign }}</dt><dd>{{ $names }}</dd></div>
                @endforeach
            </dl>
        </section>
    @endif
</div>
