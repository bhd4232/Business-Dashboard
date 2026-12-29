@php
    use App\Models\SupplierPayment;
    use App\Support\MoneyFormatter;

    $payment = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Amount') }}</span>
        <b>{{ MoneyFormatter::screenCurrency((float) $payment->amount, 'BDT') }}</b>
        <small>{{ __('Paid out') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Account') }}</span>
        <b>{{ $payment->account?->name ?: '—' }}</b>
        <small>{{ __(SupplierPayment::METHODS[$payment->method] ?? $payment->method) }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Date') }}</span>
        <b>{{ \App\Support\LocalTime::date($payment->payment_date, '—') }}</b>
        <small>{{ __('Payment date') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Reference') }}</span>
        <b>{{ $payment->reference ?: '—' }}</b>
        <small>{{ __('Payment reference') }}</small>
    </div>
</div>
