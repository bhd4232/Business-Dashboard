@php
    $d = \App\Filament\Resources\Vouchers\Support\VoucherViewData::for($getLivewire()->getRecord());
@endphp

<div class="zz-pv zz-vd-facts">
    <div class="zz-vd-fact">
        <span>{{ __('Account') }}</span>
        <b>{{ $d['account'] }}</b>
        <small>{{ __('Received in') }}</small>
    </div>
    <div class="zz-vd-fact">
        <span>{{ __('Submitted') }}</span>
        <b>{{ $d['submitter'] ?: '—' }}</b>
        <small>{{ $d['date'] ?: '—' }}</small>
    </div>
    <div class="zz-vd-fact">
        <span>{{ __('Confirmed via') }}</span>
        <b>{{ $d['confirmation'] ?: '—' }}</b>
        @if ($d['paymentMethod'])
            <small>{{ __('Payment') }}: {{ $d['paymentMethod'] }}</small>
        @endif
    </div>
    <div class="zz-vd-fact">
        <span>{{ __('Reference') }}</span>
        <b>{{ $d['transactionId'] ?: '—' }}</b>
        <small>{{ __('Transaction / Reference ID') }}</small>
    </div>
</div>
