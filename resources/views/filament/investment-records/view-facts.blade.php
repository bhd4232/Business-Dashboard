@php
    use App\Models\Investment;
    use App\Support\MoneyFormatter;

    $record = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Amount') }}</span>
        <b>{{ MoneyFormatter::screenCurrency((float) $record->amount, 'BDT') }}</b>
        <small>{{ __('Capital') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Payment method') }}</span>
        <b>{{ __(Investment::PAYMENT_METHODS[$record->payment_method] ?? $record->payment_method) }}</b>
        <small>{{ __('Payment') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Invested at') }}</span>
        <b>{{ $record->invested_at?->localFormat('d M Y') ?: '—' }}</b>
        <small>{{ __('Investment date') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Security instruments') }}</span>
        <b>{{ \App\Support\BanglaDigits::numberFormat($record->securityInstruments()->count()) }}</b>
        <small>{{ __('Contract') }}</small>
    </div>
</div>
